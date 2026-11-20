<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/_order_conversation.php';
require_once dirname(__DIR__, 2) . '/_phase4_handover.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_pabili_rider_cash.php';
require_once dirname(__DIR__,2).'/_order_receipt.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
require_once dirname(__DIR__,2).'/_customer_push.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$userId = (int)$ctx['user']['id'];
$in = ayooInput();
$orderId = (int)($in['order_id'] ?? 0);
$newStatus = trim((string)($in['status'] ?? ''));
$customerCreditSelected=($in['customer_credit']??false)===true;
$confirmedCodCents=null;if(array_key_exists('cod_amount',$in)&&$in['cod_amount']!==null&&$in['cod_amount']!==''){try{$confirmedCodCents=ayooP5Money($in['cod_amount']);}catch(Throwable $e){ayooJson(['success'=>false,'message'=>'Enter the exact cash amount received.'],422);}}
if($customerCreditSelected && $newStatus!=='delivered')ayooJson(['success'=>false,'message'=>'Customer Credit is only allowed at final delivery.'],422);
if ($orderId <= 0 || $newStatus === '') {
    ayooJson(['success' => false, 'message' => 'Order and status are required.'], 422);
}

$stmt = $pdo->prepare('SELECT o.id,o.customer_id,o.rider_id,o.status,o.payment_method,o.payment_status,o.total,
    o.delivery_latitude,o.delivery_longitude,r.current_latitude rider_latitude,r.current_longitude rider_longitude,
    TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds
    FROM orders o JOIN riders r ON r.id=o.rider_id WHERE o.id = ? AND o.rider_id = ? LIMIT 1');
$stmt->execute([$orderId, $riderId]);
$order = $stmt->fetch();
if (!$order) {
    ayooJson(['success' => false, 'message' => 'Delivery not found.'], 404);
}

$isShopping=ayooSpIsOrder($pdo,$orderId);
$isSecureShopping=$isShopping&&ayooSpV3Order($pdo,$orderId);
if($isShopping&&$newStatus==='picked_up')ayooJson(['success'=>false,'message'=>'Complete the shopping checklist, approvals and receipt reconciliation first.'],409);
$current = (string)$order['status'];
$transitions = [
    'rider_assigned' => ['picked_up'],
    'picked_up' => ['on_the_way', 'delivered'],
    'on_the_way' => ['delivered'],
];
$allowed = $transitions[$current] ?? [];
if (!in_array($newStatus, $allowed, true)) {
    ayooJson([
        'success' => false,
        'message' => 'This status change is not allowed.',
        'data' => ['current_status' => $current, 'allowed_statuses' => $allowed],
    ], 409);
}

if ($newStatus === 'delivered' && !$isSecureShopping) {
    $gpsAge = $order['gps_age_seconds'] === null ? null : (int)$order['gps_age_seconds'];
    $coordinatesAvailable = $order['delivery_latitude'] !== null && $order['delivery_longitude'] !== null
        && $order['rider_latitude'] !== null && $order['rider_longitude'] !== null;
    $distance = $coordinatesAvailable ? ayooPhase4DistanceMeters(
        (float)$order['rider_latitude'], (float)$order['rider_longitude'],
        (float)$order['delivery_latitude'], (float)$order['delivery_longitude']
    ) : null;
    if ($gpsAge === null || $gpsAge > 60 || $distance === null || $distance > 100.0) {
        ayooJson([
            'success' => false,
            'message' => 'You are not at the delivery location yet. Move within 100 meters of the drop-off point and try again.',
            'data' => ['distance_meters' => $distance === null ? null : round($distance, 1), 'gps_age_seconds' => $gpsAge],
        ], 409);
    }
}

$handoverConfirmation=null;
$shoppingCodDue=0;
try {
    $pdo->beginTransaction();
    ayooRiderSessionFence($pdo,$riderId);
    $stateLock=$pdo->prepare('SELECT status FROM orders WHERE id=? AND rider_id=? FOR UPDATE');$stateLock->execute([$orderId,$riderId]);if($stateLock->fetchColumn()!==$current)throw new RuntimeException('Booking changed. Refresh and retry.');
    ayooSharedBeforeStatus($pdo,$riderId,$orderId,$newStatus);
    if($isSecureShopping){
        $locked=$pdo->prepare('SELECT status FROM orders WHERE id=? AND rider_id=? FOR UPDATE');$locked->execute([$orderId,$riderId]);
        if($locked->fetchColumn()!==$current)throw new RuntimeException('Booking changed. Refresh and retry.');
        if($newStatus==='delivered'){
            ayooSpV3DropoffGps($pdo,$order);if(!ayooSpV3HasProof($pdo,$orderId,'dropoff_package'))throw new RuntimeException('Capture the package drop-off photo before completing delivery.');
            $money=$pdo->prepare('SELECT final_total_cents,collected_cents,refunded_cents FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$money->execute([$orderId]);$shopping=$money->fetch(PDO::FETCH_ASSOC);if(!$shopping||$shopping['final_total_cents']===null)throw new RuntimeException('Final customer total is unavailable.');
            $shoppingCodDue=ayooSpV3CodDue($shopping,(int)$shopping['final_total_cents']);
            // E-wallet/prepaid customers must never be charged cash by the rider.
            // Missing price adjustments require verified online settlement or
            // independently customer-approved Credit (TEST pilot only).
            if((string)$order['payment_method']!=='cod'){
                if($confirmedCodCents!==null && $confirmedCodCents>0)
                    throw new RuntimeException('prepaid_cash_forbidden: Do not collect cash for an online-paid order.');
                if($shoppingCodDue>0&&!$customerCreditSelected)
                    throw new RuntimeException('prepaid_adjustment_pending: Customer must settle the difference online or approve eligible Customer Credit. No rider cash collection.');
            }
            require_once dirname(__DIR__,2).'/_customer_credit.php';
            if($customerCreditSelected){
                if($confirmedCodCents!==null||$order['payment_method']==='cod')throw new RuntimeException('Customer Credit cannot be combined with rider cash collection or COD.');
                ayooCustomerCreditIssue($pdo,$orderId,$riderId,(int)$order['customer_id'],$shoppingCodDue);
                ayooSpV3SyncCodReservation($pdo,$orderId,$riderId,$userId,0);
            }else{
                ayooCustomerCreditCloseOffer($pdo,$orderId);
                ayooSpV3SyncCodReservation($pdo,$orderId,$riderId,$userId,$shoppingCodDue);
                if($shoppingCodDue>0){
                    if($confirmedCodCents!==$shoppingCodDue)throw new RuntimeException('Confirm exact cash received: '.ayooP5Php($shoppingCodDue));
                    ayooP5Collect($pdo,'order',$orderId,$riderId,$userId,ayooP5Php($shoppingCodDue));
                    // COD + personally funded store: rider retains both retail
                    // advance and earned cash; only AYOO net remains in Phase 5.
                    // Record the offset atomically with COD RECEIVED, never as a
                    // second Finance cashout. Prepaid flow is unchanged.
                    if($order['payment_method']==='cod')
                        ayooSpCashApplyCodOffset($pdo,$orderId,$riderId,$userId,$shoppingCodDue);
                    $pdo->prepare('UPDATE ayoo_sp_orders SET rider_cod_confirmed_at_utc=COALESCE(rider_cod_confirmed_at_utc,UTC_TIMESTAMP(6)),collected_cents=collected_cents+? WHERE order_id=?')->execute([$shoppingCodDue,$orderId]);
                }
            }
        }
    }
    if((ayooPhase4Enabled()||ayooSharedRequiresHandover($pdo,$orderId))&&!$isShopping) {
        $locked=$pdo->prepare('SELECT status FROM orders WHERE id=? AND rider_id=? FOR UPDATE');
        $locked->execute([$orderId,$riderId]);
        $latest=$locked->fetchColumn();
        if($latest===false || (string)$latest!==$current) throw new RuntimeException('Booking changed. Refresh and retry.');
        if($newStatus==='picked_up')$handoverConfirmation=ayooPhase4ConfirmByRider($pdo,$orderId,$riderId,$userId);
        if(in_array($newStatus,['on_the_way','delivered'],true) && !ayooPhase4HasHandover($pdo,$orderId,$riderId)) throw new RuntimeException('Vendor pickup handover is not yet confirmed.');
    }
    if ($current === 'picked_up' && $newStatus === 'delivered') {
        $pdo->prepare("INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,'on_the_way',?,'Delivery start recorded automatically before drop-off completion.')")
            ->execute([$orderId,$userId]);
        ayooOrderStatusSystemMessage($pdo,$orderId,'on_the_way');
        ayooPushOrderMilestone($pdo,(int)$order['customer_id'],$orderId,$riderId,'on_the_way');
    }
    $update = $isSecureShopping&&$newStatus==='delivered'?$pdo->prepare("UPDATE orders SET status=?,payment_status='paid' WHERE id=? AND rider_id=?"):$pdo->prepare('UPDATE orders SET status = ? WHERE id = ? AND rider_id = ?');
    $update->execute([$newStatus, $orderId, $riderId]);
    $pdo->prepare('INSERT INTO order_status_history (order_id, status, actor_user_id, note) VALUES (?, ?, ?, ?)')
        ->execute([$orderId, $newStatus, $userId, 'Status updated by rider.']);
    ayooOrderStatusSystemMessage($pdo, $orderId, $newStatus);
    if($newStatus==='picked_up')ayooPushOrderMilestone($pdo,(int)$order['customer_id'],$orderId,$riderId,'picked_up');
    if($newStatus==='picked_up'&&is_array($handoverConfirmation)){
        require_once dirname(__DIR__,2).'/_phase6_settlement.php';
        if(ayooP6Enabled())try{ayooP6RecordVendorHandoverPending($pdo,$orderId,(int)$handoverConfirmation['vendor_id']);}catch(Throwable $ignored){}
    }

    $mergedOrders=[];
    if(ayooDeliveryMergeReady($pdo) && in_array($newStatus,['picked_up','on_the_way','delivered'],true)) {
        $childCurrent=$newStatus==='picked_up'?'rider_assigned':($newStatus==='on_the_way'?'picked_up':($current==='picked_up'?'picked_up':'on_the_way'));
        $children=$pdo->prepare('SELECT id,customer_id,status,payment_method,payment_status,total FROM orders WHERE delivery_parent_order_id=? AND rider_id=? AND status=? FOR UPDATE');
        $children->execute([$orderId,$riderId,$childCurrent]);
        $mergedOrders=$children->fetchAll(PDO::FETCH_ASSOC);
        foreach($mergedOrders as $child) {
            $childId=(int)$child['id'];
            if($newStatus==='picked_up'&&is_array($handoverConfirmation)&&ayooPhase4SchemaReady($pdo)){
                $pdo->prepare('UPDATE ayoo_phase4_pickup_state SET rider_id=?,handed_by_user_id=?,bag_count=?,handed_at=UTC_TIMESTAMP() WHERE order_id=? AND vendor_id=? AND handed_at IS NULL')
                    ->execute([$riderId,(int)$handoverConfirmation['vendor_user_id'],(int)$handoverConfirmation['bag_count'],$childId,(int)$handoverConfirmation['vendor_id']]);
                $pdo->prepare("INSERT INTO ayoo_phase4_pickup_events(order_id,vendor_id,actor_user_id,event_type,rider_id,details_json) VALUES(?,?,?,'handed',?,?)")
                    ->execute([$childId,(int)$handoverConfirmation['vendor_id'],$userId,$riderId,json_encode(['merged_with'=>$orderId,'confirmation'=>'vendor_request_plus_rider_gps'],JSON_THROW_ON_ERROR)]);
            }
            $pdo->prepare('UPDATE orders SET status=? WHERE id=? AND rider_id=? AND status=?')->execute([$newStatus,$childId,$riderId,$childCurrent]);
            $pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)')->execute([$childId,$newStatus,$userId,'Status followed the merged same-store delivery.']);
            ayooOrderStatusSystemMessage($pdo,$childId,$newStatus);
            if($newStatus==='picked_up')ayooPushOrderMilestone($pdo,(int)$child['customer_id'],$childId,$riderId,'picked_up');
            if($newStatus==='picked_up'&&is_array($handoverConfirmation)){
                require_once dirname(__DIR__,2).'/_phase6_settlement.php';
                if(ayooP6Enabled())try{ayooP6RecordVendorHandoverPending($pdo,$childId,(int)$handoverConfirmation['vendor_id']);}catch(Throwable $ignored){}
            }
        }
    }

    ayooSharedAfterStatus($pdo,$riderId,$orderId,$newStatus);
    if ($newStatus === 'delivered') {
        $completed=array_merge([$order],$mergedOrders);
        foreach($completed as $completedOrder) {
            $completedId=(int)$completedOrder['id'];
            ayooEnsureOrderReceipt($pdo,$completedId,(int)$completedOrder['customer_id']);
            // Delivery and physical cash collection are separate rider confirmations.
            // A COD order stays financially pending until the explicit COD receipt.
            if (!$isShopping && !ayooP5Enabled() && (string)$completedOrder['payment_method'] === 'cod' && (string)$completedOrder['payment_status'] === 'unpaid') {
                $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=? AND rider_id=?")->execute([$completedId,$riderId]);
            }
            if(!ayooP5Enabled() && !ayooOrderReceiptReady($pdo)){require_once dirname(__DIR__,2).'/_wallet.php';ayooWalletSettle($pdo,'order',$completedId);}
        }
        $activated=ayooSmartDispatchActivateQueued($pdo,'order',$orderId,$riderId);
        $pdo->prepare('UPDATE riders SET online_status=? WHERE id=?')->execute([$activated?'busy':ayooRiderIdleStatus($pdo,$riderId),$riderId]);
        if(!$activated&&ayooSmartDispatchReady($pdo))$pdo->prepare('UPDATE riders SET dispatch_available_since=NOW() WHERE id=?')->execute([$riderId]);
    }
    if($newStatus!=='delivered' && !ayooP5Enabled() && !ayooPhase4Enabled() && !ayooOrderReceiptReady($pdo)){require_once dirname(__DIR__,2).'/_wallet.php';ayooWalletSettle($pdo,'order',$orderId);}
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    ayooJson(['success' => false, 'message' => $e instanceof RuntimeException?$e->getMessage():'Unable to update the delivery right now.'], $e instanceof RuntimeException?409:500);
}

ayooJson([
    'success' => true,
    'message' => 'Delivery status updated.',
    'data' => [
        'order_id' => $orderId,
        'status' => $newStatus,
        'status_label' => ayooRiderStatusLabel($newStatus),
    ],
]);
