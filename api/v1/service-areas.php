<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_service_area.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
if (!ayooServiceCitiesTableReady($pdo)) {
    ayooJson([
        'success' => false,
        'message' => 'Service Cities is not installed yet. Import database/021_service_cities.sql.',
    ], 503);
}

$role = strtolower(trim((string)($_GET['role'] ?? '')));
if ($role !== '' && !in_array($role, ['customer','vendor','rider'], true)) {
    ayooJson(['success' => false, 'message' => 'Invalid role.'], 422);
}

$latRaw = $_GET['lat'] ?? null;
$lngRaw = $_GET['lng'] ?? null;
if ($latRaw !== null || $lngRaw !== null) {
    if ($latRaw === null || $lngRaw === null || !is_numeric((string)$latRaw) || !is_numeric((string)$lngRaw)) {
        ayooJson(['success' => false, 'message' => 'Both lat and lng are required.'], 422);
    }
    $lat = (float)$latRaw; $lng = (float)$lngRaw;
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        ayooJson(['success' => false, 'message' => 'Invalid coordinates.'], 422);
    }
    $city = ayooFindServiceCityByPoint($pdo, $lat, $lng, $role !== '' ? $role : null, true);
    ayooJson([
        'success' => true,
        'data' => [
            'available' => $city !== null,
            'role' => $role !== '' ? $role : null,
            'latitude' => $lat,
            'longitude' => $lng,
            'city' => $city ? ayooServiceCityPublicRow($city, false) : null,
            'message' => $city ? 'This location is inside an active AYOO service city.' : 'AYOO is not available at this location yet.',
        ],
    ]);
}

$where = ['is_active=1'];
if ($role !== '') {
    $col = ayooServiceRoleColumn($role);
    if ($col !== null) $where[] = $col . '=1';
}
$st = $pdo->query('SELECT * FROM service_cities WHERE ' . implode(' AND ', $where) . ' ORDER BY city_name ASC');
$includeBoundary = ((string)($_GET['include_boundary'] ?? '0')) === '1';
$cities = array_map(static fn(array $row) => ayooServiceCityPublicRow($row, $includeBoundary), $st->fetchAll(PDO::FETCH_ASSOC));
$version = '';
foreach ($cities as $c) if ((string)$c['updated_at'] > $version) $version = (string)$c['updated_at'];
ayooJson([
    'success' => true,
    'data' => [
        'cities' => $cities,
        'count' => count($cities),
        'role' => $role !== '' ? $role : null,
        'version' => $version,
    ],
]);
