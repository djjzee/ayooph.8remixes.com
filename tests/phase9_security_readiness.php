<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = 0;

function phase9Assert(bool $condition, string $message): void
{
    global $checks;
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$bootstrap = file_get_contents($root . '/api/v1/_bootstrap.php');
$htaccess = file_get_contents($root . '/.htaccess');
$migration = file_get_contents($root . '/database/042_phase9_security_readiness.sql');
$delivery = file_get_contents($root . '/api/v1/_phase2_delivery.php');

phase9Assert(is_string($bootstrap), 'API bootstrap is readable');
phase9Assert(!str_contains($bootstrap, "Access-Control-Allow-Origin: *"), 'Bearer API does not emit wildcard CORS');
phase9Assert(str_contains($bootstrap, 'ayooApplyApiRateLimit'), 'Shared API rate limiter is installed');
phase9Assert(str_contains($bootstrap, 'Content-Security-Policy'), 'API security headers are installed');
phase9Assert(is_string($htaccess) && str_contains($htaccess, '\\.env(?:\\..*)?'), 'Environment variants are denied by Apache');
phase9Assert(is_string($migration) && str_contains($migration, 'CREATE TABLE IF NOT EXISTS api_rate_limits'), 'Rate-limit migration is retryable');
phase9Assert(str_contains($migration, 'open_fingerprint'), 'Open operational events have a real deduplication key');
phase9Assert(is_string($delivery) && str_contains($delivery, 'VALUES(?, ?,UTC_TIMESTAMP(),?,?,?,?,?,?,?)'), 'Delivery financial insert placeholder contract is corrected');

echo "Phase 9 security/readiness checks passed: {$checks}\n";
