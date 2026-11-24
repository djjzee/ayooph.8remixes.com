<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/_order_conversation.php';
require_once dirname(__DIR__, 2) . '/_phase2_dispatch.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$userId = (int)$ctx['user']['id'];
$in = ayooInput();
$orderId = (int)($in['order_id'] ?? 0);
if(ayooCodCreditMode($pdo)){require_once dirname(__DIR__,2).'/_rider_jobs_board.php';ayooRiderBoardAcceptResponse($pdo,$ctx,'order',$orderId);}
if(ayooIsBicycleRider($ctx['rider']))ayooJson(['success'=>false,'message'=>'Bicycle deliveries require an eligible Smart Dispatch offer.'],409);
ayooRiderAssertJobArea($pdo, $ctx['rider']);
if(ayooSpIsOrder($pdo,$orderId))ayooJson(['success'=>false,'message'=>'Shop & Deliver requires a funded Smart Dispatch offer.'],409);
if ($orderId <= 0) {
    ayooJson(['success' => false, 'message' => 'Order is required.'], 422);
}
if(ayooSmartDispatchReady($pdo) && ayooSmartDispatchSettings($pdo)['enabled']){
    ayooJson(['success'=>false,'message'=>'Use the active Smart Dispatch offer to accept this delivery.'],409);
}

$phase2Offer=null;$phase2Financial=null;
if(ayooPhase2Enabled()){
 try{
  $elig=$pdo->prepare("SELECT f.rider_base_earning,o.id,o.payment_method,o.total,v.latitude vendor_latitude,v.longitude vendor_longitude FROM ayoo_phase2_order_financials f JOIN orders o ON o.id=f.order_id JOIN vendors v ON v.id=o.vendor_id WHERE o.id=? AND o.status='ready_for_pickup' AND o.rider_id IS NULL LIMIT 1");
  $elig->execute([$orderId]);$phase2Financial=$elig->fetch(PDO::FETCH_ASSOC)?:null;
  if($phase2Financial)$phase2Offer=ayooPhase2Offer($pdo,$phase2Financial,$ctx['rider'],ayooPhase2Settings($pdo));
 }catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
}
try {
    $pdo->beginTransaction();

    $riderStmt = $pdo->prepare('SELECT id rider_id,online_status,last_location_at,current_latitude,current_longitude,TIMESTAMPDIFF(SECOND,last_location_at,NOW()) gps_age_seconds FROM riders WHERE id = ? FOR UPDATE');
    $riderStmt->execute([$riderId]);
    $rider = $riderStmt->fetch();
    $lockedEligibility = $rider ? ayooRiderEligibility($pdo, $rider, true) : null;
    if (!$rider || !$lockedEligibility['eligible']) {
        $pdo->rollBack();
        ayooJson(['success' => false, 'message' => $lockedEligibility['message'] ?? 'Rider profile is unavailable.', 'data'=>['eligibility'=>$lockedEligibility]], 409);
    }

    $activeStmt = $pdo->prepare("SELECT id FROM orders WHERE rider_id = ? AND status IN ('rider_assigned','picked_up','on_the_way') LIMIT 1 FOR UPDATE");
    $activeStmt->execute([$riderId]);
    if ($activeStmt->fetch()) {
        $pdo->rollBack();
        ayooJson(['success' => false, 'message' => 'Finish your active delivery first.'], 409);
    }

    $activePabiliStmt = $pdo->prepare("SELECT id FROM pabili_requests WHERE rider_id = ? AND status IN ('rider_assigned','arrived_at_shop','purchased','on_the_way') LIMIT 1 FOR UPDATE");
    $activePabiliStmt->execute([$riderId]);
    if ($activePabiliStmt->fetch()) {
        $pdo->rollBack();
        ayooJson(['success' => false, 'message' => 'Finish your active Pabili delivery first.'], 409);
    }

    $activePharmacyStmt = $pdo->prepare("SELECT id FROM pharmacy_requests WHERE rider_id = ? AND status IN ('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way') LIMIT 1 FOR UPDATE");
    $activePharmacyStmt->execute([$riderId]);
    if ($activePharmacyStmt->fetch()) {
        $pdo->rollBack();
        ayooJson(['success' => false, 'message' => 'Finish your active pharmacy delivery first.'], 409);
    }

    $orderStmt = $pdo->prepare('SELECT id, order_no, status, rider_id, fulfillment_method, fulfillment_release_at, payment_method, total FROM orders WHERE id = ? LIMIT 1 FOR UPDATE');
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch();
    if (!$order) {
        $pdo->rollBack();
        ayooJson(['success' => false, 'message' => 'Order not found.'], 404);
    }
    if ((string)$order['status'] !== 'ready_for_pickup' || $order['rider_id'] !== null || $order['fulfillment_method']!=='delivery' || !ayooFulfillmentPayload($order)['can_prepare']) {
        $pdo->rollBack();
        ayooJson(['success' => false, 'message' => 'This delivery is no longer available.'], 409);
    }

    if($phase2Offer!==null){
        $locked=$pdo->prepare('SELECT rider_base_earning,pickup_distance_meters FROM ayoo_phase2_order_financials WHERE order_id=? FOR UPDATE');
        $locked->execute([$orderId]);$financial=$locked->fetch();
        if(!$financial||$financial['pickup_distance_meters']!==null)throw new RuntimeException('Pickup incentive was already assigned.');
        if(abs((float)$rider['current_latitude']-(float)$ctx['rider']['current_latitude'])>0.0002 || abs((float)$rider['current_longitude']-(float)$ctx['rider']['current_longitude'])>0.0002)throw new RuntimeException('Rider location changed; refresh nearby orders.');
        // Re-check eligibility against locked rider data before confirming.
        ayooPhase2CodCheck($pdo,ayooPhase2Settings($pdo),$ctx['rider'],$phase2Financial);
    }
    if(ayooP5Enabled() && (string)$order['payment_method']==='cod'){
        $approved=$pdo->prepare('SELECT customer_total FROM ayoo_phase3_order_financials WHERE order_id=?');$approved->execute([$orderId]);
        $approvedTotal=$approved->fetchColumn();
        // Android's legacy order creation computes and stores orders.total server-side,
        // but does not create the browser-only Phase 3 snapshot. Reuse the confirmed
        // backend order total in that compatible branch, never a browser amount.
        if($approvedTotal===false)$approvedTotal=$order['total'];
        if(ayooP5Money($approvedTotal)!==ayooP5Money($order['total']))throw new RuntimeException('Inconsistent approved COD snapshot.');
        ayooP5Reserve($pdo,'order',$orderId,$riderId,$approvedTotal,$userId);
    } elseif(ayooP5Enabled() && (string)$order['payment_method']!=='cod' && (ayooP5Settings($pdo)['cod_allow_prepaid_when_restricted']??'1')!=='1'){
        if(ayooP5Summary($pdo,$riderId)['cod_restricted'])throw new RuntimeException('Rider financial review restricts new bookings.');
    }
    $update = $pdo->prepare("UPDATE orders SET rider_id = ?, status = 'rider_assigned' WHERE id = ? AND rider_id IS NULL AND status = 'ready_for_pickup'");
    $update->execute([$riderId, $orderId]);
    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        ayooJson(['success' => false, 'message' => 'Another rider already accepted this delivery.'], 409);
    }
    $mergedChildren=ayooDeliveryMergeAssignReadyChildren($pdo,$orderId,$riderId,$userId);

    if($phase2Offer!==null){
        $earnings=number_format((ayooP3Money((string)$financial['rider_base_earning'])+ayooP3Money((string)$phase2Offer['incentive']))/100,2,'.','');
        $pdo->prepare('UPDATE orders SET rider_earning=? WHERE id=?')->execute([$earnings,$orderId]);
        $pdo->prepare("INSERT INTO ayoo_phase2_operating_expenses(order_id,expense_type,amount) VALUES(?,'rider_pickup_distance',?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)")->execute([$orderId,$phase2Offer['incentive']]);
        $pdo->prepare('UPDATE ayoo_phase2_order_financials SET pickup_distance_meters=?,pickup_eta_seconds=?,pickup_incentive=? WHERE order_id=? AND pickup_distance_meters IS NULL')
            ->execute([$phase2Offer['distance_meters'],$phase2Offer['pickup_eta_seconds'],$phase2Offer['incentive'],$orderId]);
    }
    $pdo->prepare("UPDATE riders SET online_status = 'busy' WHERE id = ?")->execute([$riderId]);
    $pdo->prepare('INSERT INTO order_status_history (order_id, status, actor_user_id, note) VALUES (?, ?, ?, ?)')
        ->execute([$orderId, 'rider_assigned', $userId, 'Delivery accepted by rider.']);
    $pdo->prepare("INSERT INTO rider_job_events (rider_id,order_id,event_type,reason) VALUES (?,?,'accepted',NULL) ON DUPLICATE KEY UPDATE reason=VALUES(reason)")
        ->execute([$riderId,$orderId]);
    ayooOrderStatusSystemMessage($pdo, $orderId, 'rider_assigned');

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    ayooJson(['success' => false, 'message' => $phase2Offer!==null ? 'Unable to confirm current route or COD eligibility. Refresh offers and retry.' : 'Unable to accept this delivery right now.'], 409);
}

ayooJson([
    'success' => true,
    'message' => 'Delivery accepted.',
    'data' => ['order_id' => $orderId, 'order_no' => (string)($order['order_no'] ?? ''), 'pickup_reference' => (string)($order['order_no'] ?? ''), 'status' => 'rider_assigned', 'status_label' => 'Rider assigned', 'merged_order_count'=>1+count($mergedChildren)],
]);
