<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';
requireAdminPermission('riders.view');
$pdo = adminDb();
$userId = (int)($_GET['user_id'] ?? 0);
$pose = strtolower(trim((string)($_GET['pose'] ?? '')));
$columns = [
    'up' => 'enrollment_up_image',
    'down' => 'enrollment_down_image',
];
if ($userId <= 0 || !isset($columns[$pose])) { http_response_code(404); exit; }
try {
    $stmt = $pdo->prepare('SELECT rfp.' . $columns[$pose] . ' AS image_name FROM riders r JOIN rider_face_profiles rfp ON rfp.rider_id=r.id WHERE r.user_id=? LIMIT 1');
    $stmt->execute([$userId]);
    $imageName = trim((string)$stmt->fetchColumn());
} catch (Throwable $e) {
    http_response_code(404); exit;
}
if ($imageName === '' || basename($imageName) !== $imageName) { http_response_code(404); exit; }
$directory = dirname(__DIR__) . '/storage/private/rider-face-enrollment';
$realRoot = realpath($directory);
$realFile = realpath($directory . '/' . $imageName);
if ($realRoot === false || $realFile === false || !str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR) || !is_file($realFile)) { http_response_code(404); exit; }
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($realFile) ?: 'image/webp';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($realFile));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($realFile);
