<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';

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

try {
$pdo->beginTransaction();
ayooRiderSessionFence($pdo,$riderId,(int)$ctx['user']['token_id'],$status==='online');
if ($status === 'online') {
    $identityRequired=ayooRiderIdentityEnabled($pdo);
    if($identityRequired)ayooRiderRequireDailyIdentity($pdo,$riderId);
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
    ayooRiderActivateSession($pdo,$riderId,(int)$ctx['user']['token_id'],($_SERVER['HTTP_X_AYOO_SHARED_TRIP']??'')==='1');
    if($identityRequired)ayooRiderConsumeOnlineIdentityGrant($pdo,$riderId);
    $pdo->prepare('UPDATE riders SET current_latitude=?,current_longitude=?,last_location_at=NOW() WHERE id=?')->execute([$lat,$lng,$riderId]);
}

$storedStatus = $status === 'online' && $hasActiveBooking ? 'busy' : $status;
$stmt = $pdo->prepare('UPDATE riders SET online_status = ? WHERE id = ?');
$stmt->execute([$storedStatus, $riderId]);
if(ayooSmartDispatchReady($pdo) && $storedStatus==='online')$pdo->prepare('UPDATE riders SET dispatch_available_since=COALESCE(dispatch_available_since,NOW()) WHERE id=?')->execute([$riderId]);
try {
    if ($storedStatus === 'offline') {
        $pdo->prepare('DELETE FROM rider_presence WHERE rider_id=?')->execute([$riderId]);
    } else {
        $pdo->prepare('INSERT INTO rider_presence(rider_id,last_seen_at) VALUES(?,NOW()) ON DUPLICATE KEY UPDATE last_seen_at=NOW()')->execute([$riderId]);
    }
} catch (Throwable $ignored) {
    // rider_presence is optional; online state and live GPS remain authoritative.
}

$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Unable to change rider availability.'],(int)$e->getCode()===401?401:409);}

// Optional fleet attendance, outside the committed rider operation.
try { $operatorActivity=dirname(__DIR__,2).'/_operator_portal.php'; if(is_file($operatorActivity)){require_once $operatorActivity;opPortalObserve($pdo,$riderId,true);} } catch(Throwable $ignored) {}

ayooJson([
    'success' => true,
    'message' => $status === 'online' ? 'You are now online.' : 'You are now offline. Your active delivery remains open.',
    'data' => [
        'online_status' => $storedStatus,
        'face_recognition_enabled' => ayooRiderIdentityEnabled($pdo),
        'eligibility' => $status === 'online' ? array_merge($eligibility, ['online_status'=>$storedStatus]) : [
            'eligible'=>false,'reason'=>'rider_offline','message'=>'Rider is Offline.','online_status'=>'offline'
        ],
    ],
]);
