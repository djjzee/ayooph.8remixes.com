<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/environment.php';
$base = require dirname(__DIR__) . '/config/config.php';
if (ayooEnvironmentMode() !== 'test' || !in_array($base['db']['host'], ['127.0.0.1', 'localhost'], true)) throw new RuntimeException('This test requires the local TEST database.');
$pdo = ayooEnvironmentPdo($base['db']);
$action = $argv[1] ?? '';
$suffix = $argv[2] ?? '';
if (!preg_match('/^[a-f0-9]{12}$/', $suffix)) throw new RuntimeException('Invalid test suffix');
$email = 'rider-qa-' . $suffix . '@example.invalid';
$key = 'rider-registration-qa-' . $suffix;
if ($action === 'setup') {
    $boundary = json_encode(['type'=>'Polygon','coordinates'=>[[[9,-61],[11,-61],[11,-59],[9,-59],[9,-61]]]]);
    $stmt = $pdo->prepare('INSERT INTO service_cities (city_key,city_name,boundary_geojson,is_active,allow_customers,allow_vendors,allow_riders) VALUES (?, ?, ?, 1, 1, 1, 1)');
    $stmt->execute([$key, 'Registration QA fixture', $boundary]);
    $image = imagecreatetruecolor(64, 64);
    ob_start(); imagepng($image); $bytes = ob_get_clean(); imagedestroy($image);
    echo json_encode(['email'=>$email,'image'=>base64_encode($bytes)]);
} elseif ($action === 'verify') {
    $stmt = $pdo->prepare('SELECT v.*,u.status,u.name,u.phone,r.vehicle_plate FROM rider_verification_documents v JOIN users u ON u.id=v.user_id JOIN riders r ON r.user_id=u.id WHERE u.email=?');
    $stmt->execute([$email]); $row = $stmt->fetch();
    if (!$row || $row['name'] !== 'Registration Test QA' || !preg_match('/^\+639[0-9]{9}$/', $row['phone']) || $row['vehicle_plate'] !== 'QA1234' || $row['status'] !== 'pending' || $row['address'] !== 'QA registration address' || (float)$row['latitude'] !== -58.0 || (float)$row['longitude'] !== 10.0) throw new RuntimeException('Registration data did not persist');
    foreach (['profile_image','or_image','cr_image','license_front_image','license_back_image','license_selfie_image','motor_front_image','motor_back_image','motor_side_image'] as $field) {
        $file = dirname(__DIR__) . '/' . $row[$field];
        $info = getimagesize($file);
        if (!str_ends_with($file, '.webp') || ($info['mime'] ?? '') !== 'image/webp') throw new RuntimeException('Expected actual WebP for ' . $field);
    }
    echo 'PASS: pending application, separate names, +63 phone, uppercase plate, address coordinates and nine actual WebP files';
} elseif ($action === 'activate') {
    $st=$pdo->prepare("SELECT id FROM users WHERE email=?");$st->execute([$email]);$id=(int)$st->fetchColumn();
    if(!$id)throw new RuntimeException('QA account missing');
    $pdo->prepare("UPDATE users SET status='active' WHERE id=?")->execute([$id]);
    $token=bin2hex(random_bytes(32));$pdo->prepare('INSERT INTO api_tokens(user_id,token_hash,expires_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))')->execute([$id,hash('sha256',$token)]);
    echo json_encode(['token'=>$token]);
} elseif ($action === 'busy') {
    $pdo->prepare("UPDATE riders r JOIN users u ON u.id=r.user_id SET r.online_status='busy' WHERE u.email=?")->execute([$email]);
} elseif ($action === 'idle' || $action === 'idle-online') {
    require_once dirname(__DIR__).'/api/v1/rider/_rider.php';
    $st=$pdo->prepare('SELECT r.id FROM riders r JOIN users u ON u.id=r.user_id WHERE u.email=?');$st->execute([$email]);
    if(ayooRiderIdleStatus($pdo,(int)$st->fetchColumn())!==($action==='idle-online'?'online':'offline'))throw new RuntimeException('Post-booking GPS availability failed');
    echo $action==='idle-online'?'PASS: service-area rider may receive the next booking':'PASS: busy rider may finish outside; post-booking availability is offline';
} elseif ($action === 'customer') {
    $st=$pdo->prepare("SELECT id FROM users WHERE email=?");$st->execute([$email]);$id=(int)$st->fetchColumn();
    $pdo->prepare("UPDATE users SET role='customer' WHERE id=?")->execute([$id]);
} elseif ($action === 'cleanup') {
    $stmt = $pdo->prepare('SELECT v.* FROM rider_verification_documents v JOIN users u ON u.id=v.user_id WHERE u.email=?');
    $stmt->execute([$email]); $row = $stmt->fetch();
    if ($row) {
        $root = realpath(dirname(__DIR__) . '/uploads/private_rider_verification');
        foreach ($row as $field => $relative) if (str_ends_with($field, '_image') && is_string($relative)) {
            $file = realpath(dirname(__DIR__) . '/' . $relative);
            if ($root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR)) { chmod($file, 0660); if (!unlink($file)) throw new RuntimeException('Unable to remove QA image'); }
        }
    }
    $pdo->prepare('DELETE FROM rider_locations WHERE rider_id IN (SELECT r.id FROM riders r JOIN users u ON u.id=r.user_id WHERE u.email=?)')->execute([$email]);
    foreach (['api_tokens','rider_verification_documents','partner_applications','riders'] as $table) {
        $stmt = $pdo->prepare("DELETE FROM `$table` WHERE user_id IN (SELECT id FROM users WHERE email=?)"); $stmt->execute([$email]);
    }
    $stmt = $pdo->prepare('DELETE FROM users WHERE email=?'); $stmt->execute([$email]);
    $stmt = $pdo->prepare('DELETE FROM service_cities WHERE city_key=?'); $stmt->execute([$key]);
    echo 'QA fixture cleaned';
}
