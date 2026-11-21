<?php
declare(strict_types=1);
/**
 * Production finance-control route retired.
 * Any legacy clients attempting reset, fake-fund creation or mode switching
 * are rejected before loading the database or performing side effects.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
http_response_code(403);
echo json_encode([
 'success'=>false,
 'message'=>'Production controls are read-only. Financial resets and payment-mode changes are disabled.'
],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
exit;
