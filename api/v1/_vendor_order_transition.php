<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili.php';
require_once __DIR__.'/_fulfillment.php';
require_once __DIR__.'/_order_conversation.php';
require_once __DIR__.'/_phase2_delivery.php';
require_once __DIR__.'/_phase4_handover.php';
require_once __DIR__.'/_delivery_merge.php';
require_once __DIR__.'/_phase5_cod.php';
require_once __DIR__.'/_catalog.php';
/** Existing canonical vendor lifecycle; delivery pickup remains rider-owned. */
function ayooVendorAllowedTransitions(array $order):array {
    return match((string)($order['status']??'')) {
        'pending'=>['accepted','cancelled'],
        'accepted'=>['preparing','cancelled'],
        'preparing'=>['ready_for_pickup'],
        'ready_for_pickup'=>(($order['fulfillment_method']??'delivery')==='pickup'?['delivered']:[]),
        default=>[],
    };
}
/** Both API and session portal use the SAME locked transaction and financial hooks. */
function ayooVendorTransitionOrder(PDO $pdo,int $vendorId,int $userId,int $orderId,string $newStatus,string $reason=''):array {
    if($orderId<=0)throw new InvalidArgumentException('Order is required.');
    if($newStatus==='cancelled'&&($reason===''||mb_strlen($reason)>180))throw new InvalidArgumentException('Choose a cancellation reason.');
    try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id,status,fulfillment_method,scheduled_for,fulfillment_release_at,payment_status,payment_method,total,delivery_parent_order_id,rider_id FROM orders WHERE id=? AND vendor_id=? LIMIT 1 FOR UPDATE');
    $stmt->execute([$orderId,$vendorId]);
    $order = $stmt->fetch();
    if (!$order) throw new OutOfBoundsException('Order not found for this vendor.');
    ayooSpAssertVendorOrder($pdo,$orderId);
    ayooAssertFulfillmentTransition($order,$newStatus);
    $current = (string)$order['status'];
    $allowed = ayooVendorAllowedTransitions($order);
    if (!in_array($newStatus,$allowed,true)) throw new RuntimeException('This order was already handled or the transition is no longer allowed. Refresh orders.');
    if ($newStatus === 'cancelled') {
        if(ayooCatalogReady($pdo))ayooCatalogRestoreOrderStock($pdo,$orderId,'vendor-cancel:'.$orderId);
        else{$items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id=? AND product_id IS NOT NULL');$items->execute([$orderId]);$restock = $pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+?, is_available=1 WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');foreach ($items->fetchAll() as $item) $restock->execute([(int)$item['quantity'],(int)$item['product_id'],$vendorId]);}
    }
    $update = $pdo->prepare('UPDATE orders SET status=? WHERE id=? AND vendor_id=?');
    $update->execute([$newStatus,$orderId,$vendorId]);
    if($newStatus==='ready_for_pickup' && ($order['fulfillment_method']??'delivery')==='delivery' && ayooPhase4Enabled()) ayooPhase4RecordReady($pdo,$orderId,$vendorId,$userId);
    if($newStatus==='ready_for_pickup' && ($order['fulfillment_method']??'delivery')==='delivery' && ayooPhase2Enabled() && empty($order['delivery_parent_order_id'])) {
       $pdo->prepare('INSERT IGNORE INTO ayoo_phase2_dispatch(order_id,first_offer_at) SELECT order_id,UTC_TIMESTAMP() FROM ayoo_phase2_order_financials WHERE order_id=?')->execute([$orderId]);
    }
    if($newStatus==='ready_for_pickup' && !empty($order['delivery_parent_order_id']) && ayooDeliveryMergeReady($pdo)) {
        $parentStmt=$pdo->prepare('SELECT id,status,rider_id FROM orders WHERE id=? AND delivery_parent_order_id IS NULL FOR UPDATE');
        $parentStmt->execute([(int)$order['delivery_parent_order_id']]);
        $parent=$parentStmt->fetch(PDO::FETCH_ASSOC);
        if(!$parent || !in_array((string)$parent['status'],['ready_for_pickup','rider_assigned'],true)) {
            $pdo->prepare('UPDATE orders SET delivery_parent_order_id=NULL WHERE id=?')->execute([$orderId]);
        } elseif((string)$parent['status']==='rider_assigned' && (int)$parent['rider_id']>0) {
            $parentRiderId=(int)$parent['rider_id'];
            if(ayooP5Enabled() && (string)$order['payment_method']==='cod') ayooP5Reserve($pdo,'order',$orderId,$parentRiderId,$order['total'],$userId);
            $pdo->prepare("UPDATE orders SET rider_id=?,status='rider_assigned' WHERE id=? AND status='ready_for_pickup'")->execute([$parentRiderId,$orderId]);
            $newStatus='rider_assigned';
        }
    }
    $history = $pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)');
    $history->execute([$orderId,$newStatus,$userId,$newStatus==='cancelled'?'Cancelled by store: '.$reason:(!empty($order['delivery_parent_order_id'])?'Follow-up order joined the existing same-store delivery.':'Status updated by vendor.')]);
    ayooOrderStatusSystemMessage($pdo,$orderId,$newStatus,$newStatus==='cancelled'?$reason:null);
    if(in_array($newStatus,['cancelled','delivered'],true))require_once __DIR__.'/_wallet.php';
    if($newStatus==='cancelled')ayooWalletRefundCancelledOrder($pdo,$orderId);
    if($newStatus==='delivered')ayooWalletSettle($pdo,'order',$orderId);
    $pdo->commit();

    } catch(Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
    return ['order_id'=>$orderId,'status'=>$newStatus];
}
