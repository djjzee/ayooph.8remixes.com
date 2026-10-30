<?php
// Browser Maps keys are public; never expose the private server configuration.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$config = require dirname(__DIR__, 3) . '/config/google_maps.php';
echo json_encode(['key' => $config['api_key'] ?? ''], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
