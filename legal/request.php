<?php
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$type = strtolower(trim((string)($_POST['request_type'] ?? '')));
$returnPath = $type === 'deletion' ? '../delete-account/' : '../privacy/';

// Honeypot for basic bot/spam filtering.
if (trim((string)($_POST['website'] ?? '')) !== '') {
    header('Location: ' . $returnPath . '?status=sent', true, 303);
    exit;
}

$name = trim((string)($_POST['name'] ?? ''));
$email = strtolower(trim((string)($_POST['email'] ?? '')));
$phone = trim((string)($_POST['phone'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));
$confirmDelete = (string)($_POST['confirm_delete'] ?? '') === '1';

$validType = in_array($type, ['privacy', 'deletion'], true);
$validName = mb_strlen($name) >= 2 && mb_strlen($name) <= 120;
$validEmail = $email === '' || (mb_strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL));
$validPhone = $phone === '' || (mb_strlen($phone) <= 30 && preg_match('/^[0-9+() .-]{7,30}$/', $phone));
$hasContact = $email !== '' || $phone !== '';
$validMessage = mb_strlen($message) <= 4000;

if (!$validType || !$validName || !$validEmail || !$validPhone || !$validMessage || !$hasContact || ($type === 'deletion' && !$confirmDelete)) {
    header('Location: ' . $returnPath . '?status=error', true, 303);
    exit;
}

try {
    /** @var PDO $pdo */
    $pdo = require dirname(__DIR__) . '/config/database.php';
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS privacy_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_type ENUM('privacy','deletion') NOT NULL,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NULL,
            phone VARCHAR(30) NULL,
            message TEXT NULL,
            status ENUM('new','processing','completed','rejected') NOT NULL DEFAULT 'new',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_privacy_requests_type_status_created (request_type,status,created_at),
            KEY idx_privacy_requests_email (email),
            KEY idx_privacy_requests_phone (phone)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $stmt = $pdo->prepare('INSERT INTO privacy_requests (request_type,name,email,phone,message) VALUES (?,?,?,?,?)');
    $stmt->execute([
        $type,
        $name,
        $email !== '' ? $email : null,
        $phone !== '' ? $phone : null,
        $message !== '' ? $message : null,
    ]);

    header('Location: ' . $returnPath . '?status=sent', true, 303);
    exit;
} catch (Throwable $e) {
    error_log('AYOO privacy request error: ' . $e->getMessage());
    header('Location: ' . $returnPath . '?status=error', true, 303);
    exit;
}
