<?php
declare(strict_types=1);
require_once __DIR__ . '/_command_center.php';
require_once __DIR__.'/_private_contacts.php';
adminContactAccess(adminDb(),requireAdmin(),'command_center_feed.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$admin=requireAdminPermission('commandcenter.view');
$pdo=adminDb();
try{
    echo json_encode([
        'ok'=>true,
        'generated_at'=>date(DATE_ATOM),
        'summary'=>ccSummary($pdo),
        'alerts'=>ccAlerts($pdo),
        'riders'=>ccLiveRiders($pdo,true),
        'bookings'=>ccUnifiedBookings($pdo,($_GET['map']??'')==='1'?null:80,true),
        'vendors'=>ccMapVendors($pdo),
        'map_entities'=>($_GET['map']??'')==='1'?ayooMapEntities($pdo,true,true):[],
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_NUMERIC_CHECK);
}catch(Throwable $e){
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>'Unable to load Command Center live data.'],JSON_UNESCAPED_SLASHES);
}
