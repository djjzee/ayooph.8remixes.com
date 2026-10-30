<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/_bootstrap.php';
require_once dirname(__DIR__, 2) . '/_service_area.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$in = ayooInput();
$name = trim((string)($in['name'] ?? ''));
$email = strtolower(trim((string)($in['email'] ?? '')));
$googleProfile = null;
if (trim((string)($in['google_id_token'] ?? '')) !== '') {
    require_once dirname(__DIR__, 2) . '/auth/google/_google.php';
    try {
        $googleConfig = ayooGoogleConfig();
        $googleProfile = ayooGoogleVerifyIdToken((string)$in['google_id_token'], $googleConfig['client_id']);
        $email = $googleProfile['email'];
    } catch (Throwable $e) {
        ayooJson(['success'=>false,'message'=>'Google verification expired or failed. Return to login and continue with Google again.'],401);
    }
}
$phone = trim((string)($in['phone'] ?? ''));
$password = (string)($in['password'] ?? '');
$businessName = trim((string)($in['business_name'] ?? ''));
$businessType = strtolower(trim((string)($in['business_type'] ?? 'food')));
$address = trim((string)($in['address'] ?? ''));
$latitude = isset($in['latitude']) && is_numeric($in['latitude']) ? (float)$in['latitude'] : null;
$longitude = isset($in['longitude']) && is_numeric($in['longitude']) ? (float)$in['longitude'] : null;

if ($name === '' || $email === '' || $phone === '' || $password === '' || $businessName === '' || $address === '') {
    ayooJson(['success' => false, 'message' => 'Name, email, phone, password, business name and address are required.'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) ayooJson(['success' => false, 'message' => 'Enter a valid email address.'], 422);
if (strlen($password) < 8) ayooJson(['success' => false, 'message' => 'Password must be at least 8 characters.'], 422);
if (!in_array($businessType, ['food', 'mart', 'pharmacy', 'other'], true)) ayooJson(['success' => false, 'message' => 'Invalid business type.'], 422);
if ($latitude === null || $longitude === null || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
    ayooJson(['success' => false, 'message' => 'Set your exact store pickup GPS pin before submitting.'], 422);
}

$pdo = ayooDb();
if (!ayooFindServiceCityByPoint($pdo, $latitude, $longitude, 'vendor', true)) {
    ayooJson(['success'=>false,'message'=>'Your store pin is outside the active AYOO Vendor service cities.'],422);
}
$exists = $pdo->prepare("SELECT id FROM users WHERE role='vendor' AND (email = ? OR phone = ?) LIMIT 1");
$exists->execute([$email, $phone]);
if ($exists->fetch()) ayooJson(['success' => false, 'message' => 'That email or phone number already has a Vendor account.'], 409);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO users (role, name, email, phone, password_hash, status) VALUES ('vendor', ?, ?, ?, ?, 'pending')");
    $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();
    if ($googleProfile !== null) {
        $pdo->prepare("INSERT INTO google_role_identities (google_subject,user_id,role) VALUES (?,?,'vendor')")
            ->execute([$googleProfile['subject'], $userId]);
    }

    $stmt = $pdo->prepare("INSERT INTO vendors (user_id, business_name, business_type, address, latitude, longitude, is_open) VALUES (?, ?, ?, ?, ?, ?, 0)");
    $stmt->execute([$userId, $businessName, $businessType, $address, $latitude, $longitude]);
    $vendorId = (int)$pdo->lastInsertId();

    $stmt = $pdo->prepare("INSERT INTO vendor_profiles (vendor_id, subtitle, delivery_minutes, minimum_order, preparation_minutes) VALUES (?, '', '20-30 mins', 0, 20) ON DUPLICATE KEY UPDATE vendor_id = VALUES(vendor_id)");
    $stmt->execute([$vendorId]);

    $stmt = $pdo->prepare("INSERT INTO partner_applications (user_id, partner_type, status) VALUES (?, 'vendor', 'pending')");
    $stmt->execute([$userId]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    ayooJson(['success' => false, 'message' => 'Unable to submit vendor application. Make sure migrations 005 and 006 are imported.'], 500);
}

ayooJson(['success' => true, 'message' => 'Vendor application submitted. Please wait for AYOO admin approval before logging in.', 'data' => ['status' => 'pending']], 201);
