<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_bootstrap.php';
require_once dirname(__DIR__,2).'/_wallet.php';
require_once dirname(__DIR__,2).'/_customer_rider_tip_boost.php';

if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);
if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput();$no=trim((string)($in['order_no']??''));
$tipRaw=$in['tip_amount']??null;
if($no===''||!in_array((string)$tipRaw,['10','20','30','40','50'],true))
    ayooJson(['success'=>false,'message'=>'Choose one rider tip: ₱10, ₱20, ₱30, ₱40 or ₱50.'],422);
$tipCents=(int)$tipRaw*100;
$expectedFee=$in['expected_fee_cents']??null;
if(!is_int($expectedFee)||$expectedFee<0||$expectedFee>5000)
    ayooJson(['success'=>false,'message'=>'Review the current AYOO tip service fee before confirming.'],422);
try {
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT * FROM orders WHERE order_no=? AND customer_id=? LIMIT 1 FOR UPDATE');
    $q->execute([$no,(int)$user['id']]);$o=$q->fetch(PDO::FETCH_ASSOC);
    if(!$o){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Order not found.'],404);}
    if(!ayooCustomerTipBoostAllowed($pdo,$o)){
        $pdo->rollBack();
        ayooJson(['success'=>false,'message'=>'Rider-tip boost is unavailable for this order or was already applied. Refresh Order Details.'],409);
    }
    $rate=ayooCustomerTipBoostRate($pdo);
    $feeCents=ayooCustomerTipBoostFeeCents($tipCents,$rate);
    if($expectedFee!==$feeCents){
        $pdo->rollBack();
        ayooJson(['success'=>false,'message'=>'The AYOO fee changed. Refresh the tip quote before paying.'],409);
    }
    $chargeCents=$tipCents+$feeCents;
    $id=(int)$o['id'];
    // One affirmative customer tap authorizes precisely this tip + separately
    // disclosed AYOO fee. Prepaid GCash/Maya/other payments are not silently debited.
    if((string)$o['payment_method']==='wallet'){
        $exists=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=? AND livemode=? LIMIT 1');
        $exists->execute(['charge:order:'.$id,ayooFinancialLivemode()]);
        if(!$exists->fetchColumn())throw new RuntimeException('Original AYOO Pay payment not found.');
        ayooWalletAdjustCharge($pdo,(int)$user['id'],$id,$chargeCents);
    }
    $tip=$tipCents/100;$fee=$feeCents/100;$charge=$chargeCents/100;
    $pdo->prepare('UPDATE orders SET tip_amount=tip_amount+?,rider_earning=rider_earning+?,total=total+?,updated_at=NOW() WHERE id=? AND rider_id IS NULL AND status=?')
        ->execute([$tip,$tip,$charge,$id,'ready_for_pickup']);
    // Smart Pabili operational settlement reconciles handling+delivery+tip.
    // Extra AYOO commission is a handling-fee adjustment, not a rider deduction.
    if(($o['fulfillment_mode']??'')==='smart_pabili'){
        $sql='UPDATE ayoo_sp_orders SET handling_cents=handling_cents+?,original_total_cents=original_total_cents+?';
        if((string)$o['payment_method']==='wallet')$sql.=',collected_cents=collected_cents+?';
        $sql.=' WHERE order_id=?';
        $args=[$feeCents,$chargeCents];
        if((string)$o['payment_method']==='wallet')$args[]=$chargeCents;
        $args[]=$id;
        $pdo->prepare($sql)->execute($args);
    }
    // Keep the existing optional reporting snapshots in sync with the order
    // adjustment. These are the same additive financial fields used by follow-up orders.
    try {
        $pdo->prepare('UPDATE ayoo_phase2_order_financials SET platform_fee=platform_fee+? WHERE order_id=?')
            ->execute([$fee,$id]);
    }catch(PDOException $ignored){}
    try {
        $pdo->prepare('UPDATE ayoo_phase3_order_financials SET platform_fee=platform_fee+?,customer_total=customer_total+?,ayoo_gross_revenue=ayoo_gross_revenue+? WHERE order_id=?')
            ->execute([$fee,$charge,$fee,$id]);
    }catch(PDOException $ignored){}
    $note='AYOO dispatch tip boost: rider ₱'.number_format($tip,2,'.','').'; service fee ₱'.number_format($fee,2,'.','').'; customer charge ₱'.number_format($charge,2,'.','');
    $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'ready_for_pickup',?,?)")
        ->execute([$id,(int)$user['id'],$note]);
    $pdo->commit();
    ayooJson(['success'=>true,'message'=>'Rider tip added to your existing order.','data'=>[
        'tip_added'=>$tip,'ayoo_tip_service_fee'=>$fee,'charged_amount'=>$charge,
        'tip_amount'=>round((float)$o['tip_amount']+$tip,2),
        'rider_earning'=>round((float)$o['rider_earning']+$tip,2),
        'total'=>round((float)$o['total']+$charge,2)
    ]]);
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    if($e instanceof RuntimeException && !($e instanceof PDOException))
        ayooJson(['success'=>false,'message'=>$e->getMessage()],409);
    error_log('[AYOO rider tip boost] '.$e->getMessage());
    ayooJson(['success'=>false,'message'=>'Unable to add the tip. No changes were applied.'],500);
}
