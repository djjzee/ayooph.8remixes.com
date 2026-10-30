<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/_bootstrap.php';
require_once dirname(__DIR__,4).'/vendor/_accounts.php';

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
$stmt = $pdo->prepare("SELECT u.id FROM users u LEFT JOIN vendor_staff s ON s.user_id=u.id
    JOIN vendors v ON v.user_id=u.id OR v.id=s.vendor_id
    WHERE u.role='vendor' AND (u.email=? OR u.phone=?) LIMIT 1");
$stmt->execute([strtolower($identifier), $identifier]);
$id=$stmt->fetchColumn();
$user=$id ? vendorAccount($pdo,(int)$id) : null;

if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    ayooJson(['success' => false, 'message' => 'Invalid vendor login credentials.'], 401);
}
if ((string)$user['status'] !== 'active') {
    $appStmt = $pdo->prepare("SELECT status,review_note FROM partner_applications WHERE user_id = ? AND partner_type = 'vendor' LIMIT 1");
    $appStmt->execute([(int)$user['id']]);
    $application=$appStmt->fetch(PDO::FETCH_ASSOC)?:[];$applicationStatus=(string)($application['status']??'pending');
    if ($applicationStatus === 'rejected') {
        ayooJson(['success' => false, 'message' => 'Your vendor application was rejected. Please contact AYOO support.'], 403);
    }
    if ((string)$user['status'] === 'suspended') {
        ayooJson(['success' => false, 'message' => 'This vendor account is suspended.'], 403);
    }
    if ($applicationStatus === 'changes_requested') {
        $reason=trim((string)($application['review_note']??''));
        ayooJson(['success'=>false,'message'=>'AYOO requested changes to your vendor application.'.($reason!==''?' Reason: '.$reason:' Please contact AYOO support.')],403);
    }
    ayooJson(['success' => false, 'message' => 'Your vendor application is pending admin approval.'], 403);
}

$token = ayooIssueToken($pdo, (int)$user['id']);
ayooJson([
    'success' => true,
    'message' => 'Vendor login successful.',
    'data' => [
        'token' => $token,
        'vendor' => [
            'user_id' => (int)$user['id'],
            'vendor_id' => (int)$user['vendor_id'],
            'name' => (string)$user['name'],
            'email' => $user['email'] !== null ? (string)$user['email'] : null,
            'phone' => $user['phone'] !== null ? (string)$user['phone'] : null,
            'business_name' => (string)$user['business_name'],
            'business_type' => (string)$user['business_type'],
            'address' => (string)($user['address'] ?? ''),
            'is_open' => (int)$user['is_open'] === 1,
            'account_role' => (string)$user['account_role'],
            'must_change_password' => (bool)$user['must_change_password'],
        ],
    ],
]);
