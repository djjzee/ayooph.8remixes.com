<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/_order_conversation.php';
require_once dirname(__DIR__, 2) . '/_delivery_automation.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$riderUserId = (int)$ctx['user']['id'];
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
    // A valid authenticated Rider app that is actively publishing foreground
    // GPS is the current phone. Repair stale online-session ownership left by
    // a previous login/app install before accepting this heartbeat.
    $currentTokenId=(int)$ctx['user']['token_id'];
    if(ayooLifecycleTable($pdo,'ayoo_rider_online_sessions')){
        $ownerStmt=$pdo->prepare('SELECT token_id FROM ayoo_rider_online_sessions WHERE rider_id=? FOR UPDATE');
        $ownerStmt->execute([$riderId]);$ownerTokenId=(int)$ownerStmt->fetchColumn();
        if($ownerTokenId!==$currentTokenId)ayooRiderActivateSession($pdo,$riderId,$currentTokenId,true);
        else ayooRiderSessionFence($pdo,$riderId,$currentTokenId);
    }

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
    $automation=ayooAutomateFoodDeliveryByGps($pdo,$riderId,$riderUserId,(float)$latitude,(float)$longitude,$in);
    // Optional metadata is accepted without changing the Rider app's existing GPS contract.
    // Legacy coordinate-only fixes keep maps working but cannot trigger accuracy-sensitive pushes.
    $pushSavepoint = false;
    try {
        $pdo->exec('SAVEPOINT customer_push_gps'); $pushSavepoint = true;
        require_once dirname(__DIR__, 2) . '/_customer_push.php';
        ayooPushProximity($pdo, $riderId, (float)$latitude, (float)$longitude, $in);
        $pdo->exec('RELEASE SAVEPOINT customer_push_gps');
    } catch (Throwable $pushError) {
        if ($pushSavepoint) $pdo->exec('ROLLBACK TO SAVEPOINT customer_push_gps');
        error_log('[AYOO customer proximity] ' . get_class($pushError));
    }
    if ($orderId !== null && ((string)($activeOrder['status'] ?? '') === 'on_the_way' || in_array($orderId,$automation['delivery_started_order_ids'],true))) {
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
    // Keep the optional app-presence record in sync for installations that use
    // it. Live maps rely on the fresher GPS timestamp and do not require this.
    try {
        $pdo->prepare('INSERT INTO rider_presence(rider_id,last_seen_at) VALUES(?,NOW()) ON DUPLICATE KEY UPDATE last_seen_at=NOW()')->execute([$riderId]);
    } catch (Throwable $ignored) {
        // Older installations may not have the optional presence table yet.
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    ayooJson(['success' => false, 'message' => (int)$e->getCode()===401?$e->getMessage():'Unable to save rider location.'], (int)$e->getCode()===401?401:500);
}

// Optional fleet attendance, outside the committed rider operation.
try { $operatorActivity=dirname(__DIR__,2).'/_operator_portal.php'; if(is_file($operatorActivity)){require_once $operatorActivity;opPortalObserve($pdo,$riderId,false);} } catch(Throwable $ignored) {}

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
        'automation' => $automation,
    ],
]);
