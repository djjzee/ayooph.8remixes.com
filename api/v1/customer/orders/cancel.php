<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_bootstrap.php';
require_once dirname(__DIR__,2).'/_order_conversation.php';
require_once dirname(__DIR__,2).'/_wallet.php';
require_once dirname(__DIR__,2).'/_catalog.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);
if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput();$no=trim((string)($in['order_no']??''));$reason=trim((string)($in['reason']??'Cancelled by customer.'));
if($no==='')ayooJson(['success'=>false,'message'=>'Order number required.'],422);
try{
 $pdo->beginTransaction();
 $q=$pdo->prepare('SELECT id,status,vendor_id FROM orders WHERE order_no=? AND customer_id=? LIMIT 1 FOR UPDATE');$q->execute([$no,(int)$user['id']]);$o=$q->fetch();
 if(!$o){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Order not found.'],404);}
 require_once dirname(__DIR__,2).'/_smart_pabili.php';
 if(ayooSpIsOrder($pdo,(int)$o['id'])){$result=ayooPabiliCancel($pdo,(int)$o['id'],(int)$user['id'],(int)$user['id'],$reason);$pdo->commit();ayooJson(['success'=>true,'message'=>$result['review_required']?'Cancellation requested. Store payment or purchase needs review.':'Order cancelled. Paid refunds go to AYOO Pay; your items can be restored to the cart.','data'=>$result]);}
 if(!in_array((string)$o['status'],['pending','accepted'],true)){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'This order can no longer be cancelled because preparation has started.'],409);}
 if(ayooCatalogReady($pdo))ayooCatalogRestoreOrderStock($pdo,(int)$o['id'],'customer-cancel:'.(int)$o['id']);
 else{$items=$pdo->prepare('SELECT product_id,quantity FROM order_items WHERE order_id=?');$items->execute([(int)$o['id']]);$restore=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+?,is_available=1 WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');foreach($items->fetchAll() as $i)if($i['product_id']!==null)$restore->execute([(int)$i['quantity'],(int)$i['product_id'],(int)$o['vendor_id']]);}
 $pdo->prepare("UPDATE orders SET status='cancelled',updated_at=NOW() WHERE id=?")->execute([(int)$o['id']]);
 $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'cancelled',?,?)")
   ->execute([(int)$o['id'],(int)$user['id'],$reason!==''?$reason:'Cancelled by customer before preparation started.']);
 ayooOrderStatusSystemMessage($pdo,(int)$o['id'],'cancelled');
 ayooWalletRefundCancelledOrder($pdo,(int)$o['id']);
 $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[AYOO customer cancel] '.$e->getMessage());ayooJson(['success'=>false,'message'=>'Unable to cancel order.'],500);}
ayooJson(['success'=>true,'message'=>'Order cancelled.']);
