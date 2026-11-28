<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_smart_pabili.php';
require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_fulfillment.php';
require_once dirname(__DIR__) . '/_order_display.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$user = ayooAuthUser($pdo);
if (($user['role'] ?? '') !== 'customer') {
    ayooJson(['success' => false, 'message' => 'Customer account required.'], 403);
}
if(ayooPabiliFlowReady($pdo)){
 $pending=$pdo->prepare("SELECT id FROM orders WHERE customer_id=? AND financial_livemode=? AND fulfillment_mode='smart_pabili' AND status='ready_for_pickup' AND rider_id IS NULL ORDER BY id LIMIT 30");$pending->execute([(int)$user['id'],ayooFinancialLivemode()]);foreach($pending->fetchAll(PDO::FETCH_COLUMN) as $id){try{ayooPabiliMaintain($pdo,(int)$id);}catch(Throwable $maintenanceError){error_log('[AYOO order maintenance] order_id='.(int)$id.' '.$maintenanceError->getMessage());}}
}

function ayooOrderStatusLabel(string $status): string
{
    return match ($status) {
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
}

$stmt = $pdo->prepare(
    "SELECT o.fulfillment_method,o.scheduled_for,o.fulfillment_release_at,o.id, o.order_no, o.display_order_number,o.status,o.rider_id, o.payment_method, o.payment_status,
            o.subtotal, o.delivery_fee, o.total, o.delivery_address, o.created_at,
            v.business_name AS store_name,
            COALESCE(vp.delivery_minutes, '20-30 mins') AS delivery_minutes,
            (SELECT TRIM(SUBSTRING(osh.note, LOCATE(':',osh.note)+1)) FROM order_status_history osh WHERE osh.order_id=o.id AND osh.status='cancelled' AND osh.note LIKE 'Cancelled by store:%' ORDER BY osh.id DESC LIMIT 1) AS cancellation_reason
     FROM orders o
     JOIN vendors v ON v.id = o.vendor_id
     LEFT JOIN vendor_profiles vp ON vp.vendor_id = v.id
     WHERE o.customer_id = ? AND ".ayooTrashPredicate($pdo,'order','o')."
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT 100"
);
$stmt->execute([(int)$user['id']]);

$orders = [];
foreach ($stmt->fetchAll() as $row) {
    $status = (string)$row['status'];
    $eta = match ($status) {
        'delivered' => 'Completed',
        'cancelled' => 'Cancelled',
        default => (string)$row['delivery_minutes'],
    };
    $orders[] = [
        ...ayooFulfillmentPayload($row),
        'id' => (int)$row['id'],
        'order_no' => (string)$row['order_no'],
        'display_order_no' => $row['display_order_number']!==null?str_pad((string)(int)$row['display_order_number'],4,'0',STR_PAD_LEFT):ayooOrderDisplayNumber($pdo,(int)$row['id']),
        'store_name' => (string)$row['store_name'],
        'status' => $status,
        'status_label' => ayooSpStatusLabel($pdo,(int)$row['id'])??($row['fulfillment_method']==='pickup'&&$status==='ready_for_pickup'?'Ready for customer pickup':($row['fulfillment_method']==='pickup'&&$status==='delivered'?'Collected':ayooOrderStatusLabel($status))),
        'rider_id' => $row['rider_id']!==null?(int)$row['rider_id']:null,
        'tracking_available' => $row['fulfillment_method']==='delivery' && $row['rider_id']!==null && in_array($status,['rider_assigned','picked_up','on_the_way'],true),
        'payment_method' => (string)$row['payment_method'],
        'payment_status' => (string)$row['payment_status'],
        'subtotal' => (float)$row['subtotal'],
        'delivery_fee' => (float)$row['delivery_fee'],
        'total' => (float)$row['total'],
        'delivery_address' => (string)$row['delivery_address'],
        'eta' => $eta,
        'created_at' => (string)$row['created_at'],
        'cancellation_reason' => $row['cancellation_reason'] !== null ? (string)$row['cancellation_reason'] : null,
    ];
}

ayooJson(['success' => true, 'data' => ['orders' => $orders]]);
