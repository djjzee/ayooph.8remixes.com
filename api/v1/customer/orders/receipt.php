<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_bootstrap.php';
require_once dirname(__DIR__,2).'/_order_receipt.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();
$user=ayooAuthUser($pdo);
if (($user['role']??'') !== 'customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
if (!ayooOrderReceiptReady($pdo)) ayooJson(['success'=>false,'message'=>'Delivery confirmation is not available until the approved database update is applied.'],503);

$in=ayooInput();
$no=trim((string)($in['order_no']??''));
$action=trim((string)($in['action']??''));
$rating=(int)($in['rating']??0);
$comment=trim((string)($in['comment']??''));
$reason=trim((string)($in['reason']??''));
$note=trim((string)($in['note']??''));
if ($no==='' || !in_array($action,['received','not_received'],true)) ayooJson(['success'=>false,'message'=>'Choose Order Received or Not Received.'],422);
if ($action==='received' && ($rating<1 || $rating>5)) ayooJson(['success'=>false,'message'=>'Please choose a rating from 1 to 5 stars.'],422);
if (mb_strlen($comment)>1000 || mb_strlen($note)>1000) ayooJson(['success'=>false,'message'=>'Your note is too long.'],422);
$reasons=['Rider has not arrived','Order is missing','Wrong drop-off','Order is incomplete or damaged','Unable to contact rider','Other delivery problem'];
if ($action==='not_received' && !in_array($reason,$reasons,true)) ayooJson(['success'=>false,'message'=>'Choose what happened to the delivery.'],422);

try {
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT id,customer_id,vendor_id,status FROM orders WHERE order_no=? AND customer_id=? LIMIT 1 FOR UPDATE');
    $q->execute([$no,(int)$user['id']]);
    $order=$q->fetch(PDO::FETCH_ASSOC);
    if (!$order) throw new RuntimeException('ORDER_NOT_FOUND');
    if ((string)$order['status']!=='delivered') throw new RuntimeException('ORDER_NOT_DELIVERED');
    ayooEnsureOrderReceipt($pdo,(int)$order['id'],(int)$user['id']);
    $q=$pdo->prepare('SELECT status FROM ayoo_order_receipts WHERE order_id=? FOR UPDATE');
    $q->execute([(int)$order['id']]);
    $current=(string)$q->fetchColumn();
    if ($current==='received') throw new RuntimeException('ALREADY_RECEIVED');

    if ($action==='received') {
        require_once dirname(__DIR__,2).'/_smart_pabili.php';
        if(ayooSpIsOrder($pdo,(int)$order['id']))ayooSpTestCodConfirm($pdo,(int)$order['id'],'customer',(int)$user['id']);
        $pdo->prepare("UPDATE ayoo_order_receipts SET status='received',not_received_reason=NULL,customer_note=?,responded_at=UTC_TIMESTAMP() WHERE order_id=?")
            ->execute([$comment!==''?$comment:null,(int)$order['id']]);
        $pdo->prepare('INSERT INTO order_reviews (order_id,customer_id,vendor_id,rating,comment) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment),updated_at=CURRENT_TIMESTAMP')
            ->execute([(int)$order['id'],(int)$user['id'],(int)$order['vendor_id'],$rating,$comment!==''?$comment:null]);
        $avg=$pdo->prepare('SELECT AVG(rating) FROM order_reviews WHERE vendor_id=?');
        $avg->execute([(int)$order['vendor_id']]);
        $pdo->prepare('UPDATE vendor_profiles SET rating=? WHERE vendor_id=?')->execute([round((float)$avg->fetchColumn(),2),(int)$order['vendor_id']]);
        // Receipt is the customer's confirmation only. Financial posting runs
        // after commit, once the independent payment/COD evidence is present.
    } else {
        $safeMessage=$reason.($note!==''?': '.$note:'');
        $pdo->prepare("UPDATE ayoo_order_receipts SET status='not_received',not_received_reason=?,customer_note=?,responded_at=UTC_TIMESTAMP() WHERE order_id=?")
            ->execute([$reason,$note!==''?$note:null,(int)$order['id']]);
        $existing=$pdo->prepare("SELECT id FROM order_issues WHERE order_id=? AND customer_id=? AND category='Delivery not received' AND status='open' LIMIT 1");
        $existing->execute([(int)$order['id'],(int)$user['id']]);
        if (!$existing->fetchColumn()) $pdo->prepare("INSERT INTO order_issues (order_id,customer_id,category,message) VALUES (?,?,'Delivery not received',?)")
            ->execute([(int)$order['id'],(int)$user['id'],$safeMessage]);
    }
    $pdo->commit();
    if($action==='received'){
        require_once dirname(__DIR__,2).'/_phase6_settlement.php';
        if(ayooP6Enabled()){
            try{
                $q=$pdo->prepare('SELECT payment_method,payment_status FROM orders WHERE id=?');$q->execute([(int)$order['id']]);$paid=$q->fetch(PDO::FETCH_ASSOC);
                if($paid && $paid['payment_status']==='paid')ayooP6AccrueOrder($pdo,(int)$order['id'],(int)$user['id']);
            }catch(Throwable $settlementError){error_log('[AYOO receipt settlement] order '.(int)$order['id'].' '.$settlementError->getMessage());}
        }else{
            require_once dirname(__DIR__,2).'/_wallet.php';
            ayooWalletSettle($pdo,'order',(int)$order['id']);
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $code=$e->getMessage();
    if ($code==='ORDER_NOT_FOUND') ayooJson(['success'=>false,'message'=>'Order not found.'],404);
    if ($code==='ORDER_NOT_DELIVERED') ayooJson(['success'=>false,'message'=>'The rider must mark this order delivered first.'],409);
    if ($code==='ALREADY_RECEIVED') ayooJson(['success'=>false,'message'=>'This order was already confirmed received.'],409);
    ayooJson(['success'=>false,'message'=>'Unable to save your delivery response right now.'],500);
}

ayooJson(['success'=>true,'message'=>$action==='received'?'Thank you. Your order was confirmed received.':'AYOO support was notified. Your order was not cancelled or refunded automatically.','data'=>['receipt_status'=>$action]]);
