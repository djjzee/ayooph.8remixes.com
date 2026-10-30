<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';

$pdo = ayooDb();
$user = ayooAuthUser($pdo);
$stmt = $pdo->prepare('DELETE FROM api_tokens WHERE id = ?');
$stmt->execute([(int)$user['token_id']]);
ayooJson(['success' => true, 'message' => 'Logged out.']);
