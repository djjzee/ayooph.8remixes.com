<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_vendor.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$in = ayooInput();

$latitude = isset($in['latitude']) ? (float)$in['latitude'] : null;
$longitude = isset($in['longitude']) ? (float)$in['longitude'] : null;
$address = trim((string)($in['address'] ?? ''));

if ($address === '') {
    ayooJson(['success' => false, 'message' => 'Store address is required.'], 422);
}
if ($latitude === null || $longitude === null) {
    ayooJson(['success' => false, 'message' => 'Latitude and longitude are required.'], 422);
}
if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
    ayooJson(['success' => false, 'message' => 'Invalid store coordinates.'], 422);
}

$stmt = $pdo->prepare('UPDATE vendors SET address = ?, latitude = ?, longitude = ? WHERE id = ?');
$stmt->execute([$address, $latitude, $longitude, $vendorId]);

ayooJson([
    'success' => true,
    'message' => 'Store pickup location saved.',
    'data' => [
        'vendor_id' => $vendorId,
        'address' => $address,
        'latitude' => $latitude,
        'longitude' => $longitude,
    ],
]);
