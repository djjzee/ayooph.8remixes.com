<?php
declare(strict_types=1);
require_once __DIR__ . '/_command_center.php';

// The Command Center must never invoke billable Google Routes.
// The live map now renders its own clearly labeled GPS links.
// Keep this authenticated endpoint as a safe response for browsers with stale JS caches.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
requireAdminPermission('commandcenter.view');
http_response_code(410);
echo json_encode([
    'ok'=>false,
    'error'=>'Road routing for the Command Center is disabled until self-hosted routing is configured.',
    'code'=>'COMMAND_CENTER_ROAD_ROUTING_DISABLED',
],JSON_UNESCAPED_SLASHES);
