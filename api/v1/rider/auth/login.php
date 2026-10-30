<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/_bootstrap.php';
require_once dirname(__DIR__, 2) . '/_phone.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$in = ayooInput();
$identifier = trim((string)($in['identifier'] ?? ''));
$password = (string)($in['password'] ?? '');
if ($identifier === '' || $password === '') {
    ayooJson(['success' => false, 'message' => 'Email/phone and password are required.'], 422);
}

$pdo = ayooDb();
$stmt = $pdo->prepare(
    "SELECT u.id, u.role, u.name, u.email, u.phone, u.password_hash, u.status,
            r.id AS rider_id, r.online_status, r.vehicle_type, r.vehicle_plate
     FROM users u
     JOIN riders r ON r.user_id = u.id
     WHERE u.role = 'rider' AND (LOWER(u.email) = ? OR u.phone IN (?, ?, ?, ?))
     LIMIT 1"
);
$stmt->execute([strtolower($identifier), ...ayooMobileLoginVariants($identifier)]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    ayooJson(['success' => false, 'message' => 'Invalid rider login credentials.'], 401);
}
if ((string)$user['status'] !== 'active') {
    $appStmt = $pdo->prepare("SELECT status,review_note FROM partner_applications WHERE user_id = ? AND partner_type = 'rider' LIMIT 1");
    $appStmt->execute([(int)$user['id']]);
    $application=$appStmt->fetch(PDO::FETCH_ASSOC)?:[];$applicationStatus=(string)($application['status']??'pending');
    if ($applicationStatus === 'rejected') {
        ayooJson(['success' => false, 'message' => 'Your rider application was rejected. Please contact AYOO support.'], 403);
    }
    if ((string)$user['status'] === 'suspended') {
        ayooJson(['success' => false, 'message' => 'This rider account is suspended.'], 403);
    }
    if ($applicationStatus === 'changes_requested') {
        $reason=trim((string)($application['review_note']??''));
        ayooJson(['success'=>false,'message'=>'AYOO requested changes to your rider application.'.($reason!==''?' Reason: '.$reason:' Please contact AYOO support.')],403);
    }
    ayooJson(['success' => false, 'message' => 'Your rider application is pending admin approval.'], 403);
}

$token = ayooIssueToken($pdo, (int)$user['id']);
if((string)$user['online_status']==='online'){
    $pdo->prepare("UPDATE riders SET online_status='offline' WHERE id=?")->execute([(int)$user['rider_id']]);
    $user['online_status']='offline';
}
ayooJson([
    'success' => true,
    'message' => 'Rider login successful.',
    'data' => [
        'token' => $token,
        'rider' => [
            'user_id' => (int)$user['id'],
            'rider_id' => (int)$user['rider_id'],
            'name' => (string)$user['name'],
            'email' => $user['email'] !== null ? (string)$user['email'] : null,
            'phone' => $user['phone'] !== null ? (string)$user['phone'] : null,
            'online_status' => (string)$user['online_status'],
            'vehicle_type' => $user['vehicle_type'] !== null ? (string)$user['vehicle_type'] : null,
            'vehicle_plate' => $user['vehicle_plate'] !== null ? (string)$user['vehicle_plate'] : null,
        ],
    ],
]);
