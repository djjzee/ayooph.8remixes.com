<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_phone.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$in = ayooInput();
$identifier = trim((string)($in['identifier'] ?? ''));
$password = (string)($in['password'] ?? '');
if ($identifier === '' || $password === '') ayooJson(['success' => false, 'message' => 'Email/phone and password are required.'], 422);

$pdo = ayooDb();
$phones=ayooMobileLoginVariants($identifier);
$placeholders=implode(',',array_fill(0,count($phones),'?'));
$stmt = $pdo->prepare("SELECT id, role, name, email, phone, password_hash, status FROM users WHERE role = 'customer' AND (email = ? OR phone IN ($placeholders)) LIMIT 1");
$stmt->execute([strtolower($identifier),...$phones]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    ayooJson(['success' => false, 'message' => 'Invalid login credentials.'], 401);
}
if ($user['status'] !== 'active') ayooJson(['success' => false, 'message' => 'This account is not active.'], 403);

$token = ayooIssueToken($pdo, (int)$user['id']);
ayooJson(['success' => true, 'message' => 'Login successful.', 'data' => ['token' => $token, 'user' => ayooCustomerPayload($user)]]);
