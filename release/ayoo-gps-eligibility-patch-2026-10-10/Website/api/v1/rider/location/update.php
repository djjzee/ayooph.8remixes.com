<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/_order_conversation.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$onlineStatus = (string)$ctx['rider']['online_status'];

$in = ayooInput();
if (!array_key_exists('latitude', $in) || !array_key_exists('longitude', $in)) {
    ayooJson(['success' => false, 'message' => 'Latitude and longitude are required.'], 422);
}

$latitude = filter_var($in['latitude'], FILTER_VALIDATE_FLOAT);
$longitude = filter_var($in['longitude'], FILTER_VALIDATE_FLOAT);

if ($latitude === false || $longitude === false || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
    ayooJson(['success' => false, 'message' => 'Invalid rider coordinates.'], 422);
}

$activeStmt = $pdo->prepare(
    "SELECT id,status
     FROM orders
     WHERE rider_id = ? AND status IN ('rider_assigned','picked_up','on_the_way')
     ORDER BY updated_at DESC, id DESC
     LIMIT 1"
);
$activeStmt->execute([$riderId]);
$activeOrder = $activeStmt->fetch();
$orderId = $activeOrder ? (int)$activeOrder['id'] : null;

try {
    $pdo->beginTransaction();

    $update = $pdo->prepare(
        'UPDATE riders
         SET current_latitude = ?, current_longitude = ?, last_location_at = NOW()
         WHERE id = ?'
    );
    $update->execute([$latitude, $longitude, $riderId]);

    $insert = $pdo->prepare(
        'INSERT INTO rider_locations (rider_id, order_id, latitude, longitude)
         VALUES (?, ?, ?, ?)'
    );
    $insert->execute([$riderId, $orderId, $latitude, $longitude]);
    if ($orderId !== null && (string)($activeOrder['status'] ?? '') === 'on_the_way') {
        ayooOrderNearDeliveryMessage($pdo, $orderId, (float)$latitude, (float)$longitude);
    }

    require_once dirname(__DIR__, 2) . '/_service_area.php';
    $eligibilityRow = [
        'rider_id' => $riderId,
        'online_status' => $onlineStatus,
        'current_latitude' => $latitude,
        'current_longitude' => $longitude,
        'gps_age_seconds' => 0,
    ];
    $eligibility = ayooRiderEligibility($pdo, $eligibilityRow, false);
    if (in_array($onlineStatus, ['online','busy'], true) && !$eligibility['eligible']) {
        $pdo->prepare("UPDATE riders SET online_status='offline' WHERE id=? AND online_status='online'")->execute([$riderId]);
        if ($onlineStatus === 'online') $onlineStatus = 'offline';
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    ayooJson(['success' => false, 'message' => 'Unable to save rider location.'], 500);
}

ayooJson([
    'success' => true,
    'message' => 'Rider location updated.',
    'data' => [
        'rider_id' => $riderId,
        'order_id' => $orderId,
        'latitude' => (float)$latitude,
        'longitude' => (float)$longitude,
        'online_status' => $onlineStatus,
        'recorded_at' => (string)$pdo->query('SELECT NOW()')->fetchColumn(),
        'eligibility' => $eligibility,
    ],
]);
