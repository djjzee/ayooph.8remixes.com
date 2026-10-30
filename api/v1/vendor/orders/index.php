<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__,2).'/_phase4_handover.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
require_once dirname(__DIR__,2).'/_order_display.php';
require_once dirname(__DIR__,2).'/_vendor_order_facts.php';
require_once dirname(__DIR__,2).'/_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$statusFilter = trim((string)($_GET['status'] ?? ''));

$dispatchReady=ayooSmartDispatchReady($pdo);$dispatchSelect=$dispatchReady?", da.state dispatch_state,da.pickup_eta_seconds dispatch_pickup_eta_seconds":"";$dispatchJoin=$dispatchReady?" LEFT JOIN ayoo_dispatch_assignments da ON da.service='order' AND da.service_id=o.id AND da.state IN('queued','active')":"";
$sql = "SELECT o.fulfillment_method,o.scheduled_for,o.fulfillment_release_at,o.id, o.order_no, o.display_order_number, o.status, o.payment_method, o.payment_status,
               o.subtotal, o.delivery_fee, o.total, o.platform_commission_rate, o.platform_commission, o.delivery_address, o.notes, o.created_at,
               u.name AS customer_name, u.phone AS customer_phone, u.email AS customer_email,
               r.id AS assigned_rider_id, ru.name AS assigned_rider_name, ru.profile_photo AS assigned_rider_photo, r.vehicle_plate AS assigned_rider_plate {$dispatchSelect}
        FROM orders o
        JOIN users u ON u.id = o.customer_id
        LEFT JOIN riders r ON r.id=o.rider_id LEFT JOIN users ru ON ru.id=r.user_id
        {$dispatchJoin}
        WHERE o.vendor_id = ? AND ".ayooSpPartnerPredicate($pdo)." AND ".ayooTrashPredicate($pdo,'order','o');
$params = [$vendorId];
if ($statusFilter !== '') {
    $allowed = ['pending','accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way','delivered','cancelled'];
    if (!in_array($statusFilter, $allowed, true)) {
        ayooJson(['success' => false, 'message' => 'Invalid order status filter.'], 422);
    }
    $sql .= ' AND o.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY o.created_at DESC, o.id DESC LIMIT 150';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$catalogItemColumns=ayooCatalogReady($pdo)?',oi.variant_id,oi.configuration_signature,oi.configuration_summary,oi.configuration_snapshot,oi.quantity_decimal,oi.unit_price_minor,oi.line_total_minor':'';
$itemStmt = $pdo->prepare('SELECT oi.id AS order_item_id, oi.product_id, oi.item_name, oi.unit_price, oi.quantity, oi.line_total'.$catalogItemColumns.', p.image_url FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id = ? ORDER BY oi.id ASC');
$orders = [];
$facts=ayooVendorOrderFactsBatch($pdo,$vendorId,array_column($rows,'id'));
foreach ($rows as $row) {
    $itemStmt->execute([(int)$row['id']]);
    $items = [];
    foreach ($itemStmt->fetchAll() as $item) {
        $items[] = array_merge([
            'id' => (int)$item['order_item_id'],
            'product_id' => $item['product_id'] !== null ? (int)$item['product_id'] : null,
            'name' => (string)$item['item_name'],
            'unit_price' => (float)$item['unit_price'],
            'quantity' => (int)$item['quantity'],
            'line_total' => (float)$item['line_total'],
            'image_url' => $item['image_url'] !== null ? (string)$item['image_url'] : null,
        ],ayooCatalogOrderItemPayload($item));
    }
    $payload = ayooVendorOrderPayload($row, $items);
    $payload['display_order_no']=ayooOrderDisplayNumber($pdo,(int)$row['id']);
    $payload['assigned_rider'] = $row['assigned_rider_id']===null?null:['id'=>(int)$row['assigned_rider_id'],'name'=>$row['assigned_rider_name'],'photo_url'=>!empty($row['assigned_rider_photo'])&&str_starts_with(ltrim((string)$row['assigned_rider_photo'],'/'),'uploads/')?'/'.ltrim((string)$row['assigned_rider_photo'],'/'):null,'vehicle_plate'=>$row['assigned_rider_plate']];
    $payload['dispatch_state']=$row['dispatch_state']??null;$payload['rider_completing_previous_delivery']=($row['dispatch_state']??null)==='queued';$payload['estimated_pickup_seconds']=isset($row['dispatch_pickup_eta_seconds'])?(int)$row['dispatch_pickup_eta_seconds']:null;
    $payload['total_items']=array_sum(array_column($items,'quantity'));
    $final=array_merge($payload,$facts[(int)$row['id']]??[]);
    $final=array_merge($final,ayooSharedVendorFacts($pdo,(int)$row['id'],(int)($row['assigned_rider_id']??0)));
    $orders[]=$final;
}

ayooJson(['success' => true, 'data' => ['orders' => $orders]]);
