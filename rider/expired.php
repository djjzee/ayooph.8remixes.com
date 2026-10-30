<?php
declare(strict_types=1);
require_once __DIR__ . '/_portal.php';
if (riderSignedIn()) {
    $check = ayooDb()->prepare("SELECT t.id FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>NOW() AND u.status='active' AND u.role='rider' LIMIT 1");
    $check->execute([hash('sha256', (string)$_SESSION['rider_token'])]);
    if ($check->fetchColumn()) { header('Location: ./'); exit; }
}
unset($_SESSION['rider_token']);
$_SESSION['rider_login_error'] = 'Your session expired or account access changed. Please sign in again.';
header('Location: ./');
