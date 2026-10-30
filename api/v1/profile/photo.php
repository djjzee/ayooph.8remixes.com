<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_image.php';
@ini_set('display_errors', '0');

$pdo = ayooDb();
$user = ayooAuthUser($pdo);
$userId = (int)($user['id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function ayooProfilePhotoUrl(?string $stored): ?string {
    $stored = trim((string)$stored);
    return $stored === '' ? null : '/' . ltrim($stored, '/');
}

function ayooProfilePhotoStorage(): array {
    $root = dirname(__DIR__, 3);
    $profiles = $root . '/uploads/profiles';
    if (!is_dir($profiles)) @mkdir($profiles, 0775, true);
    if (is_dir($profiles) && is_writable($profiles)) return [$profiles, 'uploads/profiles/'];
    $uploads = $root . '/uploads';
    if (is_dir($uploads) && is_writable($uploads)) return [$uploads, 'uploads/'];
    ayooJson(['success'=>false,'message'=>'Profile photo storage is not writable on the live server.'],500);
}

if ($method === 'GET') {
    ayooJson(['success'=>true,'data'=>['profile_photo'=>ayooProfilePhotoUrl($user['profile_photo'] ?? null)]]);
}
if ($method !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
if (($user['role'] ?? '') === 'rider') ayooJson(['success'=>false,'message'=>'Your verified rider picture can only be changed by AYOO administration.'],403);

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
    $input = ayooInput();
    $binary = ayooImageBytesFromBase64((string)($input['image_base64'] ?? ''), 8 * 1024 * 1024, 'Profile photo');
    if ($binary === null) ayooJson(['success'=>false,'message'=>'Choose a profile photo first.'],422);
} else {
    if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) ayooJson(['success'=>false,'message'=>'Choose a profile photo first.'],422);
    $binary = ayooUploadedImageBytes($_FILES['photo'], 8 * 1024 * 1024, 'Profile photo');
}

[$uploadDir, $relativePrefix] = ayooProfilePhotoStorage();
$name = ayooSaveWebpImage($binary, $uploadDir, 'profile_user_' . $userId, 720, 78, 'Profile photo');
$relative = $relativePrefix . $name;
$old = trim((string)($user['profile_photo'] ?? ''));
try {
    $stmt = $pdo->prepare('UPDATE users SET profile_photo=? WHERE id=?');
    $stmt->execute([$relative, $userId]);
} catch (Throwable $e) {
    @unlink($uploadDir . '/' . $name);
    ayooJson(['success'=>false,'message'=>'The WebP photo was saved, but the database could not be updated.'],500);
}
if ($old !== '' && str_starts_with($old, 'uploads/') && $old !== $relative) {
    $oldFile = dirname(__DIR__, 3) . '/' . ltrim($old, '/');
    if (is_file($oldFile)) @unlink($oldFile);
}
ayooJson(['success'=>true,'message'=>'Profile photo optimized to WebP.','data'=>['profile_photo'=>ayooProfilePhotoUrl($relative)]]);
