<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$userId = (int)$ctx['user']['id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $v = $ctx['vendor'];
    ayooJson(['success' => true, 'data' => ['profile' => [
        'business_name' => (string)$v['business_name'], 'business_type' => (string)$v['business_type'], 'address' => (string)($v['address'] ?? ''),
        'subtitle' => (string)$v['subtitle'], 'opening_time' => $v['opening_time'] !== null ? substr((string)$v['opening_time'],0,5) : null,
        'closing_time' => $v['closing_time'] !== null ? substr((string)$v['closing_time'],0,5) : null,
        'minimum_order' => (float)$v['minimum_order'], 'preparation_minutes' => (int)$v['preparation_minutes'],
        'poster_url'=>!empty($v['poster_path'])?'/'.ltrim($v['poster_path'],'/'):null,'logo_url'=>!empty($v['logo_path'])?'/'.ltrim($v['logo_path'],'/'):null,'banner_url'=>!empty($v['banner_path'])?'/'.ltrim($v['banner_path'],'/'):null,
        'profile_photo' => !empty($ctx['user']['profile_photo']) ? '/' . ltrim((string)$ctx['user']['profile_photo'],'/') : null,
        'latitude' => $v['latitude'] !== null ? (float)$v['latitude'] : null, 'longitude' => $v['longitude'] !== null ? (float)$v['longitude'] : null,
        'is_open' => (int)$v['is_open'] === 1,
    ]]]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$in = ayooInput();
$businessName = trim((string)($in['business_name'] ?? ''));
$businessType = strtolower(trim((string)($in['business_type'] ?? 'food')));
$address = trim((string)($in['address'] ?? ''));
$subtitle = trim((string)($in['subtitle'] ?? ''));
$opening = trim((string)($in['opening_time'] ?? ''));
$closing = trim((string)($in['closing_time'] ?? ''));
$minimum = isset($in['minimum_order']) && is_numeric($in['minimum_order']) ? round((float)$in['minimum_order'],2) : 0.0;
$prep = isset($in['preparation_minutes']) ? (int)$in['preparation_minutes'] : 20;
$latitude = isset($in['latitude']) && is_numeric($in['latitude']) ? (float)$in['latitude'] : null;
$longitude = isset($in['longitude']) && is_numeric($in['longitude']) ? (float)$in['longitude'] : null;
if ($businessName === '' || $address === '') ayooJson(['success' => false, 'message' => 'Store name and address are required.'], 422);
if (!in_array($businessType, ['food','mart','pharmacy','other'], true)) ayooJson(['success' => false, 'message' => 'Invalid business type.'], 422);
if ($minimum < 0) ayooJson(['success' => false, 'message' => 'Minimum order cannot be negative.'], 422);
if ($prep < 1 || $prep > 240) ayooJson(['success' => false, 'message' => 'Preparation time must be 1 to 240 minutes.'], 422);
if ($latitude === null || $longitude === null || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) ayooJson(['success' => false, 'message' => 'Set a valid store map pin.'], 422);
$timePattern = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';
if ($opening !== '' && !preg_match($timePattern, $opening)) ayooJson(['success' => false, 'message' => 'Opening time must use HH:MM format.'], 422);
if ($closing !== '' && !preg_match($timePattern, $closing)) ayooJson(['success' => false, 'message' => 'Closing time must use HH:MM format.'], 422);
$deliveryMinutes = $prep . '-' . min(300, $prep + 10) . ' mins';
try {
    $pdo->beginTransaction();
    ayooSoVendorProfileGuard($pdo,$vendorId,$in);
    $stmt = $pdo->prepare('UPDATE vendors SET business_name=?, business_type=?, address=?, latitude=?, longitude=? WHERE id=?');
    $stmt->execute([$businessName, $businessType, $address, $latitude, $longitude, $vendorId]);
    $stmt = $pdo->prepare("INSERT INTO vendor_profiles (vendor_id, subtitle, delivery_minutes, opening_time, closing_time, minimum_order, preparation_minutes)
                           VALUES (?, ?, ?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE subtitle=VALUES(subtitle), delivery_minutes=VALUES(delivery_minutes), opening_time=VALUES(opening_time), closing_time=VALUES(closing_time), minimum_order=VALUES(minimum_order), preparation_minutes=VALUES(preparation_minutes)");
    $stmt->execute([$vendorId, $subtitle, $deliveryMinutes, $opening !== '' ? $opening . ':00' : null, $closing !== '' ? $closing . ':00' : null, $minimum, $prep]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    ayooJson(['success' => false, 'message' => ($e instanceof RuntimeException&&!($e instanceof PDOException))?$e->getMessage():'Unable to save store profile.'], ($e instanceof RuntimeException&&!($e instanceof PDOException))?409:500);
}
ayooJson(['success' => true, 'message' => 'Store profile updated.']);
