<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__.'/../api/v1/_bootstrap.php';
/** @var PDO $pdo */
$pdo = require __DIR__.'/../config/database.php';
require_once __DIR__.'/../api/v1/_smart_dispatch.php';

try {
    ayooSmartDispatchTick($pdo);
    fwrite(STDOUT, '['.gmdate('c')."] Smart Dispatch tick completed.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '['.gmdate('c').'] Smart Dispatch tick failed: '.$e->getMessage()."\n");
    exit(1);
}
