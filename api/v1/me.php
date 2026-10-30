<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';
$pdo = ayooDb();
$user = ayooAuthUser($pdo);
$stmt = $pdo->prepare('SELECT label, address_text, latitude, longitude, is_default FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, id ASC');
$stmt->execute([(int)$user['id']]);
ayooJson(['success' => true, 'data' => ['user' => ayooCustomerPayload($user), 'addresses' => $stmt->fetchAll()]]);
