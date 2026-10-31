<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_bootstrap.php';
require_once dirname(__DIR__,2).'/_wallet_paymongo.php';
require_once dirname(__DIR__,2).'/_smart_pabili_order_gcash.php';

$method=(string)($_SERVER['REQUEST_METHOD']??'');
if(!in_array($method,['GET','POST'],true))ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$customer=ayooAuthUser($pdo);
if(($customer['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
if($method==='GET'){
    // Read-only capability query so production customers never see an
    // unavailable TEST-payment button.
    if(!ayooSpOrderGcashEnabled())ayooJson(['success'=>true,'data'=>['enabled'=>false]]);
    $id=(int)($_GET['order_id']??0);
    $q=$pdo->prepare("SELECT o.status,o.payment_method,o.financial_livemode,
                        s.execution_mode,s.final_total_cents,s.collected_cents,
                        s.refunded_cents,s.settled_at_utc
            FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
            WHERE o.id=? AND o.customer_id=? AND o.financial_livemode=0");
    $q->execute([$id,(int)$customer['id']]);$o=$q->fetch(PDO::FETCH_ASSOC);
    $enabled=$o && ($o['payment_method']??'')==='cod'
        && ($o['execution_mode']??'')==='secure_v3'
        && in_array($o['status'],['picked_up','on_the_way'],true)
        && $o['settled_at_utc']===null && $o['final_total_cents']!==null
        && (int)$o['final_total_cents']
             -((int)$o['collected_cents']-(int)$o['refunded_cents'])>=100;
    ayooJson(['success'=>true,'data'=>['enabled'=>(bool)$enabled]]);
}
if(!ayooSpOrderGcashEnabled())ayooJson(['success'=>false,'message'=>'Order-linked GCash TEST pilot is not active.'],503);
$input=ayooInput();
$id=(int)($input['order_id']??0);
$key=(string)($input['request_key']??'');
if($id<1||!preg_match('/^[A-Za-z0-9_-]{16,72}$/D',$key))
    ayooJson(['success'=>false,'message'=>'Order and unique payment request key are required.'],422);

$lock='ayoo-orderpay-'.(int)$id;
$locked=false;
$response=null;$error=null;
try{
    $cfg=ayooPaymongoSettings(false);
    ayooPaymongoAssertConfigured($cfg);
    $q=$pdo->prepare('SELECT GET_LOCK(?,3)');$q->execute([$lock]);
    $locked=(int)$q->fetchColumn()===1;
    if(!$locked)throw new RuntimeException('Another GCash payment is being prepared. Refresh and retry.');
    // The payment method and final total must be confirmed from the actual
    // order, not an arbitrary amount or price submitted by the Customer App.
    $pdo->beginTransaction();
    $q=$pdo->prepare("SELECT o.id,o.customer_id,o.status,o.payment_method,o.financial_livemode,
                      s.execution_mode,s.final_total_cents,s.collected_cents,s.refunded_cents,s.settled_at_utc
              FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id
              WHERE o.id=? AND o.customer_id=? AND o.financial_livemode=0 FOR UPDATE");
    $q->execute([$id,(int)$customer['id']]);$order=$q->fetch(PDO::FETCH_ASSOC);
    if(!$order || ($order['payment_method']??'')!=='cod'
        || ($order['execution_mode']??'')!=='secure_v3'
        || !in_array($order['status'],['picked_up','on_the_way'],true)
        || $order['settled_at_utc']!==null || $order['final_total_cents']===null)
        throw new RuntimeException('This order is not eligible for GCash balance payment.');
    $remaining=max(0,(int)$order['final_total_cents']
        -max(0,(int)$order['collected_cents']-(int)$order['refunded_cents']));
    if($remaining<100)throw new RuntimeException('No payment is needed. Refresh the order.');

    $requestKey='orderpay_'.$id.'_'.$key;
    $check=$pdo->prepare('SELECT * FROM ayoo_wallet_topups WHERE request_key=? AND user_id=? AND livemode=0 LIMIT 1');
    $check->execute([$requestKey,(int)$customer['id']]);$topup=$check->fetch(PDO::FETCH_ASSOC);
    if(!$topup){
        $pending=$pdo->prepare("SELECT * FROM ayoo_wallet_topups
               WHERE user_id=? AND livemode=0 AND request_key LIKE ?
                  AND reference LIKE 'ORDERPAY-%' AND status IN ('pending','created')
               LIMIT 1");
        $pending->execute([(int)$customer['id'],'orderpay_'.$id.'_%']);
        $pendingTopup=$pending->fetch(PDO::FETCH_ASSOC);
        if($pendingTopup){
            // Reopening Order Details / restarting Android must reuse the
            // original pending PayMongo transaction, never charge twice.
            $topup=$pendingTopup;
        }else{
            // One outstanding payment can be initiated at once; no arbitrary
            // overpayment can be requested by the client.
            $amount=(int)($input['amount_cents']??$remaining);
            if($amount<100 || $amount>$remaining)
                throw new RuntimeException('Pay ₱1.00 or more, up to the verified remaining balance.');
            $reference='ORDERPAY-'.bin2hex(random_bytes(12));
            $pdo->prepare("INSERT INTO ayoo_wallet_topups
                 (reference,user_id,amount_cents,livemode,request_key,status)
                 VALUES(?,?,?,0,?,'pending')")
                ->execute([$reference,(int)$customer['id'],$amount,$requestKey]);
            $topup=['reference'=>$reference,'amount_cents'=>$amount];
        }
    }
    $pdo->commit();
    if(($topup['status']??'')==='paid'){
        $response=['success'=>true,'data'=>[
            'order_id'=>$id,'reference'=>$topup['reference'],'status'=>'paid',
            'already_processed'=>true,'livemode'=>0
        ]];
    }else{
        // No payment state is inferred until provider polling/webhook verifies.
        $returnUrl=ayooPaymongoAppUrl().'/wallet/app-return.php?reference='
            .rawurlencode((string)$topup['reference']);
        $payment=ayooStartDirectTopup($pdo,$topup,$customer,$returnUrl,$cfg);
        $response=['success'=>true,'data'=>[
            'order_id'=>$id,'reference'=>$topup['reference'],
            'amount_cents'=>(int)$topup['amount_cents'],
            'checkout_url'=>$payment['checkout_url']??null,
            'status'=>$payment['status']??'pending',
            'livemode'=>0,
            'status_endpoint'=>'wallet/status.php?reference='.rawurlencode((string)$topup['reference'])
        ]];
    }
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    $error=$e;
}finally{
    // Never call ayooJson() (which exits) while holding a named DB lock.
    if($locked){try{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}catch(Throwable $ignore){}}
}
if($error)ayooJson(['success'=>false,'message'=>$error->getMessage()],409);
ayooJson($response??['success'=>false,'message'=>'Payment not initialized.'],$response?200:500);
