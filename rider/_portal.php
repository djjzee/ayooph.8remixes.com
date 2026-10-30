<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/api/v1/_bootstrap.php';

// _bootstrap.php defaults to an API-only CSP that intentionally blocks every
// browser asset. The Rider portal is an HTML application, so give it a strict
// self-hosted policy that still permits its CSS, JS, images and address iframe.
header_remove('Content-Security-Policy');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https://quickchart.io; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self' data:; connect-src 'self'; frame-src 'self'; form-action 'self' https://accounts.google.com; base-uri 'self'; object-src 'none'; frame-ancestors 'none'");

session_name('ayoo_rider_portal_' . ayooEnvironmentMode());
session_start([
    'cookie_httponly' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);
header('Cache-Control: private, no-store');
header('Referrer-Policy: same-origin');
if (empty($_SESSION['rider_csrf'])) $_SESSION['rider_csrf'] = bin2hex(random_bytes(24));

function riderH(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function riderValidateCsrf(string $token): void
{
    if ($token === '' || !hash_equals((string)$_SESSION['rider_csrf'], $token)) {
        ayooJson(['success' => false, 'message' => 'Session changed. Refresh this page and try again.'], 403);
    }
}

function riderSignedIn(): bool
{
    return !empty($_SESSION['rider_token']);
}
