<?php
declare(strict_types=1);
require_once __DIR__ . '/_portal.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Location: ./'); exit; }
riderValidateCsrf((string)($_POST['csrf'] ?? ''));
if (riderSignedIn()) {
    ayooDb()->prepare('DELETE FROM api_tokens WHERE token_hash=?')->execute([hash('sha256', (string)$_SESSION['rider_token'])]);
}
$_SESSION = [];
session_regenerate_id(true);
header('Location: ./');
