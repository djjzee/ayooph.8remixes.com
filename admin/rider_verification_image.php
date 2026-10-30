<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';
requireAdminPermission('riders.view');
$pdo = adminDb();
$userId = (int)($_GET['user_id'] ?? 0);
$type = (string)($_GET['type'] ?? '');
$columns = [
    'profile' => 'profile_image',
    'or' => 'or_image', 'cr' => 'cr_image',
    'motor_back' => 'motor_back_image', 'motor_front' => 'motor_front_image', 'motor_side' => 'motor_side_image',
    'license_front' => 'license_front_image', 'license_back' => 'license_back_image', 'license_selfie' => 'license_selfie_image',
];
if ($userId <= 0 || !isset($columns[$type])) { http_response_code(404); exit; }
try {
    $stmt = $pdo->prepare('SELECT ' . $columns[$type] . ' AS image_path FROM rider_verification_documents WHERE user_id=? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
} catch (Throwable $e) { http_response_code(404); exit; }
$relative = trim((string)($row['image_path'] ?? ''));
if ($relative === '' || !str_starts_with($relative, 'uploads/private_rider_verification/')) { http_response_code(404); exit; }
$root = dirname(__DIR__);
$file = $root . '/' . $relative;
$realRoot = realpath($root . '/uploads/private_rider_verification');
$realFile = realpath($file);
if ($realRoot === false || $realFile === false || !str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR) || !is_file($realFile)) { http_response_code(404); exit; }
header('Content-Type: image/webp');
header('Content-Length: ' . filesize($realFile));
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
readfile($realFile);
