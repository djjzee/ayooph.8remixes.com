<?php
declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

try {
    /** @var PDO $pdo */
    $pdo = require dirname(__DIR__, 2) . '/config/database.php';
    $pdo->query('SELECT 1');

    $config = require dirname(__DIR__, 2) . '/config/config.php';
    ayooJson([
        'ok' => true,
        'service' => 'AYOO API',
        'environment' => $config['app_env'],
        'database' => 'connected',
        'time' => gmdate('c'),
    ]);
} catch (Throwable $e) {
    ayooJson([
        'ok' => false,
        'service' => 'AYOO API',
        'database' => 'disconnected',
        'message' => 'Database connection failed',
    ], 500);
}
