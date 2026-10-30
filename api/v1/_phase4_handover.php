<?php
declare(strict_types=1);
/** Phase 4: delivery handover is enabled only for TEST data. Not an order-number login. */
require_once dirname(__DIR__, 2) . '/config/environment.php';
require_once __DIR__.'/_delivery_merge.php';

function ayooPhase4Enabled(): bool { return ayooEnvironmentIsTest(); }

/** Phase 4 remains unavailable until the current environment has its schema. */
function ayooPhase4SchemaReady(PDO $pdo,?int $sharedOrderId=null): bool {
    if (!ayooPhase4Enabled()&&!($sharedOrderId&&function_exists('ayooSharedRequiresHandover')&&ayooSharedRequiresHandover($pdo,$sharedOrderId))) return false;
    try {
        $count=$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('ayoo_phase4_pickup_state','ayoo_phase4_pickup_events')")->fetchColumn();
        return (int)$count===2;
    } catch (Throwable $e) {
        return false;
    }
}

/** Stable existing order number; no secondary or bearer-token style pickup code. */
function ayooPhase4OrderNo(array $order): string {
    $orderNo = trim((string)($order['order_no'] ?? ''));
    if ($orderNo === '') throw new RuntimeException('Order reference missing.');
    return $orderNo;
}

/** Only for independently fulfilled DELIVERY orders; customer self-pickup stays on legacy flow. */
function ayooPhase4ValidateHandover(array $o, int $vendorId, int $expectedRiderId, int $bagCount): void {
    if ((int)($o['vendor_id'] ?? 0) !== $vendorId) throw new RuntimeException('Not authorized for this store order.');
    if (($o['fulfillment_method'] ?? '') !== 'delivery') throw new RuntimeException('Customer-pickup orders do not require a rider handover.');
    if (($o['status'] ?? '') !== 'rider_assigned') throw new RuntimeException('Order is not ready with an active assigned rider.');
    if ($expectedRiderId <= 0 || (int)($o['rider_id'] ?? 0) !== $expectedRiderId) throw new RuntimeException('Rider assignment changed. Refresh and verify the new rider before handover.');
    if ($bagCount < 1 || $bagCount > 99) throw new InvalidArgumentException('Bag count must be between 1 and 99.');
}

/** Called inside an already open transaction while the corresponding orders row is FOR UPDATE locked. */
function ayooPhase4RecordReady(PDO $pdo, int $orderId, int $vendorId, int $userId): void {
    if (!ayooPhase4SchemaReady($pdo)) return;
    $pdo->prepare('INSERT INTO ayoo_phase4_pickup_state(order_id,vendor_id,ready_at,ready_by_user_id) VALUES(?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE order_id=order_id')
        ->execute([$orderId,$vendorId,$userId]);
    $pdo->prepare("INSERT INTO ayoo_phase4_pickup_events(order_id,vendor_id,actor_user_id,event_type,details_json) VALUES(?,?,?,'ready',NULL)")
        ->execute([$orderId,$vendorId,$userId]);
}

/**
 * Vendor-side acknowledgement only. This deliberately does NOT change the
 * order status: the assigned rider must confirm physical possession at the
 * rider app before the delivery route can switch to the customer.
 */
function ayooPhase4RequestHandover(PDO $pdo,int $orderId,int $vendorId,int $vendorUserId,int $expectedRiderId,int $bagCount):array {
 require_once __DIR__.'/_smart_pabili.php';ayooSpAssertVendorOrder($pdo,$orderId);
    if(!$pdo->inTransaction())throw new LogicException('Handover request requires an active transaction.');
    if(!ayooPhase4SchemaReady($pdo,$orderId))throw new RuntimeException('Vendor handover database setup is incomplete. Ask Admin to apply the Phase 4 schema patch.');
    $stmt=$pdo->prepare('SELECT id,order_no,vendor_id,rider_id,status,fulfillment_method FROM orders WHERE id=? AND vendor_id=? FOR UPDATE');
    $stmt->execute([$orderId,$vendorId]);$order=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$order)throw new RuntimeException('Order not found for this vendor.');
    ayooPhase4ValidateHandover($order,$vendorId,$expectedRiderId,$bagCount);
    if(!ayooPhase4Enabled()&&ayooSharedRequiresHandover($pdo,$orderId))$pdo->prepare('INSERT IGNORE INTO ayoo_phase4_pickup_state(order_id,vendor_id,ready_at,ready_by_user_id) VALUES(?,?,UTC_TIMESTAMP(),?)')->execute([$orderId,$vendorId,$vendorUserId]);
    $ready=$pdo->prepare('SELECT ready_at,handed_at,rider_id,handed_by_user_id,bag_count FROM ayoo_phase4_pickup_state WHERE order_id=? AND vendor_id=? FOR UPDATE');
    $ready->execute([$orderId,$vendorId]);$state=$ready->fetch(PDO::FETCH_ASSOC);
    if(!$state||empty($state['ready_at']))throw new RuntimeException('Vendor must mark the order READY FOR PICKUP first.');
    if(!empty($state['handed_at']))throw new RuntimeException('This order was already confirmed as picked up.');
    if((int)($state['rider_id']??0)===$expectedRiderId && (int)($state['handed_by_user_id']??0)===$vendorUserId && (int)($state['bag_count']??0)===$bagCount){
        return ['order_id'=>$orderId,'order_no'=>ayooPhase4OrderNo($order),'status'=>'rider_assigned','status_label'=>'Handed to rider — waiting for Order Pickup','rider_id'=>$expectedRiderId,'bag_count'=>$bagCount,'handover_requested'=>true];
    }
    $pdo->prepare('UPDATE ayoo_phase4_pickup_state SET rider_id=?,handed_by_user_id=?,bag_count=?,handed_at=NULL WHERE order_id=? AND vendor_id=?')
        ->execute([$expectedRiderId,$vendorUserId,$bagCount,$orderId,$vendorId]);
    $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'rider_assigned',?,'Vendor marked the order handed to the assigned rider; awaiting rider Order Pickup confirmation.')")
        ->execute([$orderId,$vendorUserId]);
    return ['order_id'=>$orderId,'order_no'=>ayooPhase4OrderNo($order),'status'=>'rider_assigned','status_label'=>'Handed to rider — waiting for Order Pickup','rider_id'=>$expectedRiderId,'bag_count'=>$bagCount,'handover_requested'=>true];
}

function ayooPhase4DistanceMeters(float $aLat,float $aLng,float $bLat,float $bLng):float {
    $r=6371000.0;$dLat=deg2rad($bLat-$aLat);$dLng=deg2rad($bLng-$aLng);
    $h=sin($dLat/2)**2+cos(deg2rad($aLat))*cos(deg2rad($bLat))*sin($dLng/2)**2;
    return 2*$r*atan2(sqrt($h),sqrt(max(0.0,1-$h)));
}

/** Called inside the rider status transaction after the order row is locked. */
function ayooPhase4ConfirmByRider(PDO $pdo,int $orderId,int $riderId,int $riderUserId):array {
    if(!ayooPhase4SchemaReady($pdo,$orderId))throw new RuntimeException('Pickup confirmation database setup is incomplete.');
    $q=$pdo->prepare("SELECT o.id,o.order_no,o.vendor_id,o.rider_id,o.status,o.fulfillment_method,v.latitude vendor_latitude,v.longitude vendor_longitude,
      r.current_latitude rider_latitude,r.current_longitude rider_longitude,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds
      FROM orders o JOIN vendors v ON v.id=o.vendor_id JOIN riders r ON r.id=o.rider_id WHERE o.id=? AND o.rider_id=? LIMIT 1");
    $q->execute([$orderId,$riderId]);$order=$q->fetch(PDO::FETCH_ASSOC);
    if(!$order||$order['status']!=='rider_assigned'||$order['fulfillment_method']!=='delivery')throw new RuntimeException('This delivery is not waiting for pickup confirmation.');
    $stateQ=$pdo->prepare('SELECT rider_id,handed_by_user_id,bag_count,handed_at FROM ayoo_phase4_pickup_state WHERE order_id=? AND vendor_id=? FOR UPDATE');
    $stateQ->execute([$orderId,(int)$order['vendor_id']]);$state=$stateQ->fetch(PDO::FETCH_ASSOC);
    if(!$state||(int)($state['rider_id']??0)!==$riderId||empty($state['handed_by_user_id'])||(int)($state['bag_count']??0)<1)throw new RuntimeException('Vendor has not confirmed the handover yet. Ask the vendor to tap HANDED TO RIDER.');
    if(!empty($state['handed_at']))throw new RuntimeException('Pickup was already confirmed.');
    // The vendor's HANDED TO RIDER action authorizes pickup. GPS distance is
    // recorded when available, but it does not block the rider's confirmation.
    $meters=null;
    if($order['vendor_latitude']!==null&&$order['vendor_longitude']!==null&&$order['rider_latitude']!==null&&$order['rider_longitude']!==null)$meters=ayooPhase4DistanceMeters((float)$order['rider_latitude'],(float)$order['rider_longitude'],(float)$order['vendor_latitude'],(float)$order['vendor_longitude']);
    $up=$pdo->prepare('UPDATE ayoo_phase4_pickup_state SET handed_at=UTC_TIMESTAMP() WHERE order_id=? AND vendor_id=? AND rider_id=? AND handed_at IS NULL');
    $up->execute([$orderId,(int)$order['vendor_id'],$riderId]);if($up->rowCount()!==1)throw new RuntimeException('Pickup confirmation changed. Refresh and retry.');
    $details=json_encode(['order_no'=>ayooPhase4OrderNo($order),'bag_count'=>(int)$state['bag_count'],'confirmation'=>'vendor_handed_plus_rider_pickup','distance_meters'=>$meters===null?null:round($meters,1)],JSON_THROW_ON_ERROR);
    $pdo->prepare("INSERT INTO ayoo_phase4_pickup_events(order_id,vendor_id,actor_user_id,event_type,rider_id,details_json) VALUES(?,?,?,'handed',?,?)")
        ->execute([$orderId,(int)$order['vendor_id'],$riderUserId,$riderId,$details]);
    return ['distance_meters'=>$meters===null?null:round($meters,1),'bag_count'=>(int)$state['bag_count'],'vendor_id'=>(int)$order['vendor_id'],'vendor_user_id'=>(int)$state['handed_by_user_id']];
}

/** Must be executed in the SAME transaction and on a locked orders row; one handover per store order. */
function ayooPhase4ConfirmHandover(PDO $pdo, int $orderId, int $vendorId, int $vendorUserId, int $expectedRiderId, int $bagCount): array {
 require_once __DIR__.'/_smart_pabili.php';ayooSpAssertVendorOrder($pdo,$orderId);
    if (!ayooPhase4SchemaReady($pdo)) throw new RuntimeException('Vendor handover database setup is incomplete. Ask Admin to apply the Phase 4 schema patch.');
    $stmt=$pdo->prepare('SELECT id,order_no,vendor_id,rider_id,status,fulfillment_method FROM orders WHERE id=? AND vendor_id=? FOR UPDATE');
    $stmt->execute([$orderId,$vendorId]);
    $order=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) throw new RuntimeException('Order not found for this vendor.');
    // A repeat click must not emit duplicate history or another handover event.
    $already=$pdo->prepare('SELECT rider_id FROM ayoo_phase4_pickup_state WHERE order_id=? AND handed_at IS NOT NULL LIMIT 1');
    $already->execute([$orderId]);
    if ($already->fetchColumn() !== false) throw new RuntimeException('This order was already handed to a rider.');
    ayooPhase4ValidateHandover($order,$vendorId,$expectedRiderId,$bagCount);
    $ready=$pdo->prepare('SELECT ready_at FROM ayoo_phase4_pickup_state WHERE order_id=? AND vendor_id=? AND ready_at IS NOT NULL LIMIT 1 FOR UPDATE');
    $ready->execute([$orderId,$vendorId]);
    if (!$ready->fetch()) throw new RuntimeException('Vendor must mark the order READY FOR PICKUP first.');
    // Database constraint order_id PRIMARY KEY; all changes are atomic and serialized by row lock.
    $update=$pdo->prepare('UPDATE ayoo_phase4_pickup_state SET rider_id=?,handed_by_user_id=?,handed_at=UTC_TIMESTAMP(),bag_count=? WHERE order_id=? AND vendor_id=? AND handed_at IS NULL');
    $update->execute([$expectedRiderId,$vendorUserId,$bagCount,$orderId,$vendorId]);
    if($update->rowCount()!==1) throw new RuntimeException('This order has already been handed over.');
    $status=$pdo->prepare("UPDATE orders SET status='picked_up' WHERE id=? AND vendor_id=? AND rider_id=? AND status='rider_assigned'");
    $status->execute([$orderId,$vendorId,$expectedRiderId]);
    if($status->rowCount()!==1) throw new RuntimeException('Rider assignment or order status changed.');
    $riderNameStmt=$pdo->prepare('SELECT u.name FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=? LIMIT 1');
    $riderNameStmt->execute([$expectedRiderId]);
    $riderName=(string)($riderNameStmt->fetchColumn()?:'');
    $pdo->prepare("INSERT INTO ayoo_phase4_pickup_events(order_id,vendor_id,actor_user_id,event_type,rider_id,details_json) VALUES(?,?,?,'handed',?,?)")
        ->execute([$orderId,$vendorId,$vendorUserId,$expectedRiderId,json_encode(['order_no'=>ayooPhase4OrderNo($order),'bag_count'=>$bagCount],JSON_THROW_ON_ERROR)]);
    $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'picked_up',?,'Vendor verified current rider and physically handed over food/bags.')")
        ->execute([$orderId,$vendorUserId]);
    require_once __DIR__.'/_order_conversation.php';
    ayooOrderStatusSystemMessage($pdo,$orderId,'picked_up');
    require_once __DIR__.'/_phase6_settlement.php';
    if(ayooP6Enabled()){
        try{ayooP6RecordVendorHandoverPending($pdo,$orderId,$vendorId);}catch(Throwable $e){error_log('[AYOO vendor pending handover '.$orderId.'] '.$e->getMessage());}
    }
    $mergedCount=1;
    if(ayooDeliveryMergeReady($pdo)) {
        $children=$pdo->prepare("SELECT id,order_no FROM orders WHERE delivery_parent_order_id=? AND vendor_id=? AND rider_id=? AND status='rider_assigned' FOR UPDATE");
        $children->execute([$orderId,$vendorId,$expectedRiderId]);
        foreach($children->fetchAll(PDO::FETCH_ASSOC) as $child) {
            $childId=(int)$child['id'];
            $pdo->prepare('INSERT INTO ayoo_phase4_pickup_state(order_id,vendor_id,ready_at,ready_by_user_id) VALUES(?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE order_id=order_id')->execute([$childId,$vendorId,$vendorUserId]);
            $pdo->prepare('UPDATE ayoo_phase4_pickup_state SET rider_id=?,handed_by_user_id=?,handed_at=UTC_TIMESTAMP(),bag_count=? WHERE order_id=? AND vendor_id=? AND handed_at IS NULL')->execute([$expectedRiderId,$vendorUserId,$bagCount,$childId,$vendorId]);
            $pdo->prepare("UPDATE orders SET status='picked_up' WHERE id=? AND rider_id=? AND status='rider_assigned'")->execute([$childId,$expectedRiderId]);
            $pdo->prepare("INSERT INTO ayoo_phase4_pickup_events(order_id,vendor_id,actor_user_id,event_type,rider_id,details_json) VALUES(?,?,?,'handed',?,?)")->execute([$childId,$vendorId,$vendorUserId,$expectedRiderId,json_encode(['order_no'=>(string)$child['order_no'],'bag_count'=>$bagCount,'merged_with'=>$orderId],JSON_THROW_ON_ERROR)]);
            $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'picked_up',?,'Follow-up order included in the verified same-store rider handover.')")->execute([$childId,$vendorUserId]);
            ayooOrderStatusSystemMessage($pdo,$childId,'picked_up');
            if(ayooP6Enabled()){
                try{ayooP6RecordVendorHandoverPending($pdo,$childId,$vendorId);}catch(Throwable $e){error_log('[AYOO vendor pending handover '.$childId.'] '.$e->getMessage());}
            }
            $mergedCount++;
        }
    }
    return ['order_id'=>$orderId,'order_no'=>ayooPhase4OrderNo($order),'status'=>'picked_up','status_label'=>'Picked up','rider_id'=>$expectedRiderId,'rider_name'=>$riderName,'bag_count'=>$bagCount,'merged_order_count'=>$mergedCount];
}

/** The vendor event, not the rider UI's status request, is the release authorization. */
function ayooPhase4HasHandover(PDO $pdo,int $orderId,int $riderId): bool {
    if (!ayooPhase4SchemaReady($pdo,$orderId)) return false;
    $st=$pdo->prepare('SELECT 1 FROM ayoo_phase4_pickup_state WHERE order_id=? AND rider_id=? AND handed_at IS NOT NULL LIMIT 1');
    $st->execute([$orderId,$riderId]);
    return (bool)$st->fetchColumn();
}

function ayooPhase4CheckoutReference(?string $notes): ?string {
    return preg_match('/\bWEB-[0-9]{6,14}-[A-Z0-9]{4,}\b/',(string)$notes,$m)?$m[0]:null;
}
