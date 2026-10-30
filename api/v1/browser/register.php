<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
}

function ayooBrowserNormalizePhone(string $raw): string
{
    $v = preg_replace('/[^0-9+]/','',$raw) ?? '';
    if (str_starts_with($v,'09') && strlen($v) === 11) return '+63'.substr($v,1);
    if (str_starts_with($v,'639') && strlen($v) === 12) return '+'.$v;
    if (str_starts_with($v,'+639') && strlen($v) === 13) return $v;
    return $v;
}

$in = ayooInput();
$firstName = trim((string)($in['first_name'] ?? ''));
$lastName = trim((string)($in['last_name'] ?? ''));
$email = strtolower(trim((string)($in['email'] ?? '')));
$phoneRaw = trim((string)($in['phone'] ?? ''));
$phone = ayooBrowserNormalizePhone($phoneRaw);
$address = trim((string)($in['address'] ?? ''));
$lat = isset($in['latitude']) && is_numeric($in['latitude']) ? (float)$in['latitude'] : null;
$lng = isset($in['longitude']) && is_numeric($in['longitude']) ? (float)$in['longitude'] : null;

if (mb_strlen($firstName) < 2) ayooJson(['success'=>false,'message'=>'Enter your first name.'],422);
if (mb_strlen($lastName) < 2) ayooJson(['success'=>false,'message'=>'Enter your last name.'],422);
if ($email !== '' && !filter_var($email,FILTER_VALIDATE_EMAIL)) ayooJson(['success'=>false,'message'=>'Enter a valid email address or leave it blank.'],422);
if (!preg_match('/^\+639\d{9}$/',$phone)) ayooJson(['success'=>false,'message'=>'Enter a valid Philippine cellphone number, e.g. 09171234567.'],422);
if ($address === '' || $lat === null || $lng === null) ayooJson(['success'=>false,'message'=>'Choose an exact delivery address from Google suggestions first.'],422);
if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) ayooJson(['success'=>false,'message'=>'Invalid delivery coordinates.'],422);

$pdo = ayooDb();
$phoneAlt = str_starts_with($phone,'+63') ? '0'.substr($phone,3) : $phone;
$checkSql = "SELECT id,email,phone FROM users WHERE role='customer' AND ((phone IS NOT NULL AND phone IN (?,?))" . ($email !== '' ? " OR (email IS NOT NULL AND email=?)" : '') . ") LIMIT 1";
$check = $pdo->prepare($checkSql);
$params = [$phone,$phoneAlt];
if ($email !== '') $params[] = $email;
$check->execute($params);
if ($check->fetch()) {
    ayooJson(['success'=>false,'message'=>'May existing AYOO customer account na gamit ang cellphone/email na ito. Mag-login muna sa existing account bago mag-checkout.'],409);
}

$fullName = trim($firstName.' '.$lastName);
try {
    $pdo->beginTransaction();
    $randomPassword = bin2hex(random_bytes(24));
    $stmt = $pdo->prepare("INSERT INTO users(role,name,email,phone,password_hash,status) VALUES('customer',?,?,?,?, 'active')");
    $stmt->execute([$fullName,$email !== '' ? $email : null,$phone,password_hash($randomPassword,PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();

    $addr = $pdo->prepare('INSERT INTO user_addresses(user_id,label,address_text,latitude,longitude,is_default) VALUES(?,?,?,?,?,1)');
    $addr->execute([$userId,'Delivery',$address,$lat,$lng]);

    $token = ayooIssueToken($pdo,$userId);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    ayooJson(['success'=>false,'message'=>'Unable to create browser customer account.'],500);
}

ayooJson(['success'=>true,'message'=>'Registration complete.','data'=>[
    'token'=>$token,
    'user'=>['id'=>$userId,'name'=>$fullName,'email'=>$email !== '' ? $email : null,'phone'=>$phone],
]],201);
