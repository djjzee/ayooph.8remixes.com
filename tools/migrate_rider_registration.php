<?php
declare(strict_types=1);
// Local command-line upgrade; never exposed as a web route.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/environment.php';
$base = require dirname(__DIR__) . '/config/config.php';
$databases = ['test' => $base['db']];
try { $databases['live'] = ayooEnvironmentDatabaseConfig('live', $base['db']); } catch (Throwable $e) {}
$seen = [];
foreach ($databases as $mode => $db) {
    if (!in_array($db['host'], ['localhost', '127.0.0.1', '::1'], true)) { echo "$mode: skipped remote database\n"; continue; }
    if (isset($seen[$db['database']])) continue;
    $seen[$db['database']] = true;
    $pdo = ayooEnvironmentPdo($db);
    $columns = $pdo->query('SHOW COLUMNS FROM rider_verification_documents')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['profile_image' => 'VARCHAR(255) NULL', 'address' => 'TEXT NULL', 'latitude' => 'DECIMAL(10,7) NULL', 'longitude' => 'DECIMAL(10,7) NULL'] as $name => $definition) {
        if (!in_array($name, $columns, true)) $pdo->exec("ALTER TABLE rider_verification_documents ADD COLUMN `$name` $definition");
    }
    echo "$mode: rider registration schema ready\n";
}
