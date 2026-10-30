<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$in = ayooInput();
$status = trim((string)($in['online_status'] ?? ''));
if (!in_array($status, ['online', 'offline'], true)) {
    ayooJson(['success' => false, 'message' => 'Online status must be online or offline.'], 422);
}

$activeOrderStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE rider_id = ? AND status IN ('rider_assigned','picked_up','on_the_way')");
$activeOrderStmt->execute([$riderId]);
$activePabiliStmt = $pdo->prepare("SELECT COUNT(*) FROM pabili_requests WHERE rider_id = ? AND status IN ('rider_assigned','arrived_at_shop','purchased','on_the_way')");
$activePabiliStmt->execute([$riderId]);
$activePharmacyStmt = $pdo->prepare("SELECT COUNT(*) FROM pharmacy_requests WHERE rider_id = ? AND status IN ('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way')");
$activePharmacyStmt->execute([$riderId]);
$hasActiveBooking = (int)$activeOrderStmt->fetchColumn() > 0
    || (int)$activePabiliStmt->fetchColumn() > 0
    || (int)$activePharmacyStmt->fetchColumn() > 0;

if ($status === 'online') {
    $lat = filter_var($in['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($in['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) ayooJson(['success'=>false,'message'=>'Allow GPS access to go online.'],422);
    $eligibility = ayooRiderEligibility($pdo, [
        'rider_id'=>$riderId,
        'online_status'=>'online',
        'current_latitude'=>$lat,
        'current_longitude'=>$lng,
        'gps_age_seconds'=>0,
    ], true);
    if (!$eligibility['eligible']) ayooJson(['success'=>false,'message'=>$eligibility['message'],'data'=>['eligibility'=>$eligibility]],422);
    $pdo->prepare('UPDATE riders SET current_latitude=?,current_longitude=?,last_location_at=NOW() WHERE id=?')->execute([$lat,$lng,$riderId]);
}

$storedStatus = $status === 'online' && $hasActiveBooking ? 'busy' : $status;
$stmt = $pdo->prepare('UPDATE riders SET online_status = ? WHERE id = ?');
$stmt->execute([$storedStatus, $riderId]);

ayooJson([
    'success' => true,
    'message' => $status === 'online' ? 'You are now online.' : 'You are now offline. Your active delivery remains open.',
    'data' => [
        'online_status' => $storedStatus,
        'eligibility' => $status === 'online' ? array_merge($eligibility, ['online_status'=>$storedStatus]) : [
            'eligible'=>false,'reason'=>'rider_offline','message'=>'Rider is Offline.','online_status'=>'offline'
        ],
    ],
]);
