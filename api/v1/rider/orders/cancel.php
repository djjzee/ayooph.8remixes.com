<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/_order_conversation.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_phase7_integrity.php';
require_once dirname(__DIR__,2).'/_phase2_delivery.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$riderId=(int)$ctx['rider']['rider_id'];$userId=(int)$ctx['user']['id'];$in=ayooInput();
$orderId=(int)($in['order_id']??0);$reason=trim((string)($in['reason']??''));
if(ayooSpIsOrder($pdo,$orderId)){
 try{$pdo->beginTransaction();ayooRiderSessionFence($pdo,$riderId);ayooPabiliRiderRelease($pdo,$orderId,$riderId,$userId,$reason);$pdo->commit();ayooJson(['success'=>true,'message'=>'Booking released. Finding another rider; customer payment retained.']);}
 catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Unable to release this booking.'],409);}
}
if($orderId<=0) ayooJson(['success'=>false,'message'=>'Order is required.'],422);
try{
    $pdo->beginTransaction();
    ayooRiderSessionFence($pdo,$riderId);
    $st=$pdo->prepare('SELECT o.id,o.status,u.name rider_name FROM orders o JOIN riders r ON r.id=o.rider_id JOIN users u ON u.id=r.user_id WHERE o.id=? AND o.rider_id=? FOR UPDATE');$st->execute([$orderId,$riderId]);$order=$st->fetch();
    if(!$order){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'Delivery not found.'],404);}
    if(ayooSharedRequiresHandover($pdo,$orderId)&&ayooSharedHandoverStarted($pdo,$orderId))throw new RuntimeException('Pickup handover is already in progress. Contact AYOO before releasing this booking.');
    if((string)$order['status']!=='rider_assigned'){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'You can only release a delivery before pickup.'],409);}
    $merged=[];
    if(ayooDeliveryMergeReady($pdo)){
      $children=$pdo->prepare("SELECT id,payment_method FROM orders WHERE delivery_parent_order_id=? AND rider_id=? AND status='rider_assigned' FOR UPDATE");
      $children->execute([$orderId,$riderId]);$merged=$children->fetchAll(PDO::FETCH_ASSOC);
    }
    if(ayooP5Enabled()){
      $cod=$pdo->prepare('SELECT payment_method FROM orders WHERE id=?');$cod->execute([$orderId]);
      if($cod->fetchColumn()==='cod')ayooP5Release($pdo,'order',$orderId,$riderId,$userId);
    }
    if(ayooPhase2Enabled()) ayooP7ClearUnpickedPickup($pdo,$orderId);
    ayooSmartDispatchHandleActiveFailure($pdo,'order',$orderId,$riderId,$userId);
    $pdo->prepare("UPDATE orders SET rider_id=NULL,status='ready_for_pickup' WHERE id=? AND rider_id=? AND status='rider_assigned'")->execute([$orderId,$riderId]);
    foreach($merged as $child){
      $childId=(int)$child['id'];
      if(ayooP5Enabled() && (string)$child['payment_method']==='cod')ayooP5Release($pdo,'order',$childId,$riderId,$userId);
      if(ayooPhase2Enabled())ayooP7ClearUnpickedPickup($pdo,$childId);
      $pdo->prepare("UPDATE orders SET rider_id=NULL,status='ready_for_pickup' WHERE id=? AND rider_id=? AND status='rider_assigned'")->execute([$childId,$riderId]);
      $pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)')->execute([$childId,'ready_for_pickup',$userId,'Merged delivery was released by the rider before pickup.']);
      ayooOrderRiderReleasedMessage($pdo,$childId,$riderId,(string)($order['rider_name']??''));
    }
    ayooSharedReconcile($pdo,$riderId);
    $pdo->prepare('UPDATE riders SET online_status=? WHERE id=?')->execute([ayooRiderIdleStatus($pdo,$riderId),$riderId]);
    $pdo->prepare("INSERT INTO rider_job_events (rider_id,order_id,event_type,reason) VALUES (?,?,'cancelled',?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)")->execute([$riderId,$orderId,$reason!==''?$reason:null]);
    $pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)')->execute([$orderId,'ready_for_pickup',$userId,$reason!==''?'Rider released delivery: '.$reason:'Rider released delivery before pickup.']);
    ayooOrderRiderReleasedMessage($pdo,$orderId,$riderId,(string)($order['rider_name']??''));
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Unable to release this delivery.'],(int)$e->getCode()===401?401:409);}
ayooJson(['success'=>true,'message'=>'Delivery released and returned to available jobs.']);
