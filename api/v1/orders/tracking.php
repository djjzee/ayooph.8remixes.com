<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_phase2_delivery.php';
require_once dirname(__DIR__) . '/_rider_eligibility.php';
require_once dirname(__DIR__) . '/_order_display.php';
require_once dirname(__DIR__) . '/_smart_dispatch.php';
require_once dirname(__DIR__) . '/_live_route.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$user = ayooAuthUser($pdo);
if (($user['role'] ?? '') !== 'customer') {
    ayooJson(['success' => false, 'message' => 'Customer account required.'], 403);
}

$orderNo = trim((string)($_GET['order_no'] ?? ''));
if ($orderNo === '') {
    ayooJson(['success' => false, 'message' => 'Order number is required.'], 422);
}

$stmt = $pdo->prepare(
    "SELECT o.id, o.order_no, o.status, o.delivery_address,
            COALESCE(cl.latitude,o.delivery_latitude) AS delivery_latitude,
            COALESCE(cl.longitude,o.delivery_longitude) AS delivery_longitude, o.updated_at,
            v.business_name AS vendor_name, v.address AS vendor_address,
            v.latitude AS vendor_latitude, v.longitude AS vendor_longitude,
            r.id AS rider_id, r.online_status AS rider_online_status,
            r.current_latitude AS rider_latitude,
            r.current_longitude AS rider_longitude,
            r.last_location_at,
            ru.name AS rider_name, ru.phone AS rider_phone,
            (SELECT TRIM(SUBSTRING(osh.note, LOCATE(':',osh.note)+1)) FROM order_status_history osh WHERE osh.order_id=o.id AND osh.status='cancelled' AND osh.note LIKE 'Cancelled by store:%' ORDER BY osh.id DESC LIMIT 1) AS cancellation_reason
     FROM orders o
     JOIN vendors v ON v.id = o.vendor_id
     LEFT JOIN riders r ON r.id = o.rider_id
     LEFT JOIN users ru ON ru.id = r.user_id
     LEFT JOIN user_live_locations cl ON cl.user_id=o.customer_id AND cl.role='customer' AND cl.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
     WHERE o.customer_id = ? AND (o.order_no = ? OR CAST(o.id AS CHAR) = ?) AND ".ayooTrashPredicate($pdo,'order','o')."
     LIMIT 1"
);
$stmt->execute([(int)$user['id'], $orderNo, $orderNo]);
$row = $stmt->fetch();

if (!$row) {
    ayooJson(['success' => false, 'message' => 'Order not found.'], 404);
}

$row=ayooSoOverlayOrderRow($pdo,$row);
$status = (string)$row['status'];
$dispatch=null;if(ayooSmartDispatchReady($pdo)){$dq=$pdo->prepare("SELECT state,pickup_eta_seconds FROM ayoo_dispatch_assignments WHERE service='order' AND service_id=? AND state IN('queued','active') LIMIT 1");$dq->execute([(int)$row['id']]);$dispatch=$dq->fetch(PDO::FETCH_ASSOC)?:null;}
$isQueued=($dispatch['state']??null)==='queued';
if ($row['rider_id'] === null || (!in_array($status, ['rider_assigned','picked_up','on_the_way'], true)&&!$isQueued)) {
    ayooJson(['success'=>false,'message'=>'Live tracking becomes available after the vendor marks the order Ready for pickup and a rider accepts it.'],409);
}
$statusLabel = $isQueued?'Rider reserved â€” completing a previous delivery':match ($status) {
    'pending' => 'Pending',
    'accepted' => 'Accepted',
    'preparing' => 'Preparing',
    'ready_for_pickup' => 'Ready for pickup',
    'rider_assigned' => 'Rider assigned',
    'picked_up' => 'Picked up',
    'on_the_way' => 'On the way',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled',
    default => ucwords(str_replace('_', ' ', $status)),
};

$rider = null;
if ($row['rider_id'] !== null) {
    $lastLocationAt = $row['last_location_at'] !== null ? (string)$row['last_location_at'] : null;
    $gpsAge = ayooRiderGpsAgeSeconds($pdo, (int)$row['rider_id']);
    $fresh = $gpsAge !== null && $gpsAge <= 30;

    $rider = [
        'id' => (int)$row['rider_id'],
        'name' => $row['rider_name'] !== null ? (string)$row['rider_name'] : 'AYOO Rider',
        'phone' => $row['rider_phone'] !== null ? (string)$row['rider_phone'] : null,
        'online_status' => $row['rider_online_status'] !== null ? (string)$row['rider_online_status'] : 'offline',
        'latitude' => !$isQueued&&$row['rider_latitude'] !== null ? (float)$row['rider_latitude'] : null,
        'longitude' => !$isQueued&&$row['rider_longitude'] !== null ? (float)$row['rider_longitude'] : null,
        'last_location_at' => $lastLocationAt,
        'location_fresh' => !$isQueued&&$fresh,
        'location_age_seconds' => $gpsAge,
    ];
}

$dispatchNotice=$isQueued?'Your rider is completing a previous delivery. Live pickup tracking will begin after that delivery is completed.':null;
if(ayooPhase2Enabled()&&$status==='ready_for_pickup'&&$row['rider_id']===null){
 try{
  $q=$pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,d.first_offer_at,UTC_TIMESTAMP()) seconds_waiting FROM ayoo_phase2_dispatch d JOIN ayoo_phase2_order_financials f ON f.order_id=d.order_id WHERE d.order_id=?');
  $q->execute([(int)$row['id']]);$elapsed=$q->fetchColumn();
  if($elapsed!==false)$dispatchNotice=(int)$elapsed>=ayooPhase2NoRiderSeconds(ayooPhase2Settings($pdo))?'No rider has accepted yet. AYOO Admin has been alerted to review this delivery. Your confirmed delivery fee will not increase.':'Finding an available rider. The search will gradually expand within the configured radius. Your confirmed delivery fee will not increase.';
 }catch(Throwable $ignored){}
}

require_once dirname(__DIR__).'/_shared_trip.php';
$sharedDelivery=ayooSharedCustomer($pdo,(int)$row['id']);if($sharedDelivery)$dispatchNotice=$sharedDelivery['message'];
$liveRoute = null;
if (!$isQueued && $row['rider_id'] !== null && in_array($status, ['rider_assigned','picked_up','on_the_way'], true)) {
    try {
        $liveRoute = ayooSharedLiveRoute($pdo, 'order', (int)$row['id'], (int)$row['rider_id']);
    } catch (Throwable $ignored) {
        // Tracking still returns live pins while Google Routes is temporarily unavailable.
    }
}

ayooJson([
    'success' => true,
    'data' => [
        'order' => [
            'id' => (int)$row['id'],
            'order_no' => (string)$row['order_no'],
            'display_order_no' => ayooOrderDisplayNumber($pdo, (int)$row['id']),
            'status' => $status,
            'status_label' => ayooSpStatusLabel($pdo,(int)$row['id'])??$statusLabel,
            'dispatch_state' => $dispatch['state']??null,
            'rider_completing_previous_delivery' => $isQueued,
            'estimated_pickup_seconds' => isset($dispatch['pickup_eta_seconds'])?(int)$dispatch['pickup_eta_seconds']:null,
            'updated_at' => (string)$row['updated_at'],
            'cancellation_reason' => $row['cancellation_reason'] !== null ? (string)$row['cancellation_reason'] : null,
        ],
        'vendor' => [
            'name' => (string)$row['vendor_name'],
            'address' => $row['vendor_address'] !== null ? (string)$row['vendor_address'] : '',
            'latitude' => $row['vendor_latitude'] !== null ? (float)$row['vendor_latitude'] : null,
            'longitude' => $row['vendor_longitude'] !== null ? (float)$row['vendor_longitude'] : null,
        ],
        'delivery' => [
            'address' => (string)$row['delivery_address'],
            'latitude' => $row['delivery_latitude'] !== null ? (float)$row['delivery_latitude'] : null,
            'longitude' => $row['delivery_longitude'] !== null ? (float)$row['delivery_longitude'] : null,
        ],
        'rider' => $rider,
        'live_route' => $liveRoute,
        'dispatch_notice' => $dispatchNotice,
        'shared_delivery' => $sharedDelivery,
        'refresh_after_seconds' => 5,
    ],
]);
