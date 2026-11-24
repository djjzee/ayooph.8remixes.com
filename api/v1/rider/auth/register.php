<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/_bootstrap.php';
require_once dirname(__DIR__, 2) . '/_image.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$in = ayooInput();
$name = trim((string)($in['name'] ?? ''));
if (array_key_exists('first_name', $in) || array_key_exists('last_name', $in)) {
    $firstName = trim((string)($in['first_name'] ?? ''));
    $lastName = trim((string)($in['last_name'] ?? ''));
    $middleName = trim((string)($in['middle_name'] ?? ''));
    if ($firstName === '' || $lastName === '') ayooJson(['success'=>false,'message'=>'Firstname and Lastname are required.'],422);
    $name = implode(' ', array_filter([$firstName, $middleName, $lastName], static fn($part) => $part !== ''));
}
if (mb_strlen($name) > 120) ayooJson(['success'=>false,'message'=>'Your combined name must be 120 characters or shorter.'],422);
$email = strtolower(trim((string)($in['email'] ?? '')));
$googleProfile=null;
$googleProof=trim((string)($in['google_registration_token']??''));
if($googleProof!==''){
    require_once dirname(__DIR__,2).'/auth/google/_rider.php';
    try{$googleProfile=ayooGoogleRiderEnrollment(ayooDb(),$googleProof);$email=$googleProfile['email'];}
    catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Google registration is unavailable. Continue with Google again.'],401);}
}elseif(trim((string)($in['google_id_token']??''))!=='') {
    require_once dirname(__DIR__,2).'/auth/google/_google.php';
    try {
        $googleConfig=ayooGoogleConfig();
        $googleProfile=ayooGoogleVerifyIdToken((string)$in['google_id_token'],$googleConfig['client_id']);
        $email=$googleProfile['email'];
    } catch(Throwable $e) { ayooJson(['success'=>false,'message'=>'Google verification expired or failed. Return to login and continue with Google again.'],401); }
}
$phoneDigits = preg_replace('/\D/', '', (string)($in['phone'] ?? ''));
if (str_starts_with($phoneDigits, '63') && strlen($phoneDigits) === 12) $phoneDigits = substr($phoneDigits, 2);
if (str_starts_with($phoneDigits, '0') && strlen($phoneDigits) === 11) $phoneDigits = substr($phoneDigits, 1);
if (!preg_match('/^9[0-9]{9}$/', $phoneDigits)) ayooJson(['success'=>false,'message'=>'Enter a valid +63 mobile number with 10 digits starting with 9.'],422);
$phone = '+63' . $phoneDigits;
$password = (string)($in['password'] ?? '');
$vehicleType = ucfirst(strtolower(trim((string)($in['vehicle_type'] ?? 'Motorcycle'))));
if (!in_array($vehicleType, ['Motorcycle','Bicycle'], true)) ayooJson(['success'=>false,'message'=>'Choose Motorcycle or Bicycle.'],422);
$bicycle = $vehicleType === 'Bicycle';
$vehiclePlate = strtoupper(preg_replace('/[\s-]+/', '', trim((string)($in['vehicle_plate'] ?? ''))));
if ($bicycle) $vehiclePlate = '';
if (!$bicycle && !preg_match('/^[A-Z0-9]{1,6}$/', $vehiclePlate)) ayooJson(['success'=>false,'message'=>'Plate number must contain 1 to 6 letters or numbers.'],422);
$verification = is_array($in['verification'] ?? null) ? $in['verification'] : [];
$affiliation=$in['affiliation']??'direct';
$operatorCode=$in['operator_code']??'';
if(!is_string($affiliation)||!in_array($affiliation,['direct','operator'],true)||!is_string($operatorCode)||($affiliation==='direct'&&trim($operatorCode)!==''))ayooJson(['success'=>false,'message'=>'Choose Direct AYOO or an authorized operator.'],422);
$operator=null;
if($affiliation==='operator'){
    require_once dirname(__DIR__,2).'/_operators.php';
    try{$operator=ayooOperatorFind(ayooDb(),$operatorCode);}
    catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Operator verification is temporarily unavailable.'],422);}
}


$address = trim((string)($in['address'] ?? ''));
$latitude = filter_var($in['service_latitude'] ?? null, FILTER_VALIDATE_FLOAT);
$longitude = filter_var($in['service_longitude'] ?? null, FILTER_VALIDATE_FLOAT);
require_once dirname(__DIR__, 2) . '/_service_area.php';
if ($address === '' || strlen($address) > 2000 || $latitude === false || $longitude === false || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
    ayooJson(['success' => false, 'message' => 'Choose a valid address and map pin.'], 422);
}
$documentFields = [
    'profile_image' => 'your picture',
    'or_image' => 'OR photo',
    'cr_image' => 'CR photo',
    'motor_back_image' => 'back of motorcycle photo',
    'motor_front_image' => 'front of motorcycle photo',
    'motor_side_image' => 'side of motorcycle photo',
    'license_front_image' => 'front of driver license',
    'license_back_image' => 'back of driver license',
    'license_selfie_image' => 'selfie holding driver license',
];

if ($bicycle) {
    // Existing private image slots are reused, interpreted by verified vehicle type.
    unset($documentFields['or_image'],$documentFields['cr_image']);
    $documentFields['motor_back_image']='back of bicycle photo';
    $documentFields['motor_front_image']='front of bicycle photo';
    $documentFields['motor_side_image']='side of bicycle photo';
    $documentFields['license_front_image']='front of government-issued valid ID';
    $documentFields['license_back_image']='back of same valid ID';
    $documentFields['license_selfie_image']='selfie holding valid ID';
}
if ($name === '' || $email === '' || $phone === '' || $password === '' || $vehicleType === '' || (!$bicycle && $vehiclePlate === '')) {
    ayooJson(['success' => false, 'message' => 'Complete the required personal and vehicle details.'], 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    ayooJson(['success' => false, 'message' => 'Enter a valid email address.'], 422);
}
if (strlen($password) < 8) {
    ayooJson(['success' => false, 'message' => 'Password must be at least 8 characters.'], 422);
}
foreach ($documentFields as $key => $label) {
    if (trim((string)($verification[$key] ?? '')) === '') {
        ayooJson(['success' => false, 'message' => 'Please add the required ' . $label . '.'], 422);
    }
}

/** Accept browser/mobile photos and convert before starting the transaction. */
function riderRegistrationWebp(string $encoded, string $label): string
{
    $encoded = trim($encoded);
    if (str_contains($encoded, ',')) {
        [, $encoded] = array_pad(explode(',', $encoded, 2), 2, '');
    }
    $binary = base64_decode($encoded, true);
    if ($binary === false || $binary === '') {
        throw new RuntimeException($label . ' is invalid.');
    }
    if (strlen($binary) > 3 * 1024 * 1024) {
        throw new RuntimeException($label . ' is too large. Please retake or choose a smaller image.');
    }
    return ayooWebpBytes($binary, 1800, 82, $label);
}

$decodedDocuments = [];
try {
    foreach ($documentFields as $key => $label) {
        $decodedDocuments[$key] = riderRegistrationWebp((string)$verification[$key], $label);
    }
} catch (Throwable $e) {
    ayooJson(['success' => false, 'message' => $e->getMessage()], 422);
}

$pdo = ayooDb();
$verificationColumnsStmt = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rider_verification_documents'");
$verificationColumns = array_fill_keys($verificationColumnsStmt->fetchAll(PDO::FETCH_COLUMN), true);
$schemaColumns = static function(PDO $pdo, string $table): array {
    $stmt = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
    $stmt->execute([$table]);
    return array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
};
$userColumns = $schemaColumns($pdo, 'users');
$riderColumns = $schemaColumns($pdo, 'riders');
$applicationColumns = $schemaColumns($pdo, 'partner_applications');
$googleIdentityColumns = $schemaColumns($pdo, 'google_role_identities');
$requiredVerificationColumns = ['user_id','application_id','or_image','cr_image','motor_back_image','motor_front_image','motor_side_image','license_front_image','license_back_image','license_selfie_image'];
if($bicycle)$requiredVerificationColumns[]='profile_image';
foreach ($requiredVerificationColumns as $requiredColumn) {
    if (!isset($verificationColumns[$requiredColumn])) {
        ayooJson(['success'=>false,'message'=>'Rider applications are temporarily unavailable while the server is being updated. Please try again shortly.'],503);
    }
}
foreach ([['riders',$riderColumns,'user_id'],['riders',$riderColumns,'vehicle_type'],['partner_applications',$applicationColumns,'vehicle_type'],['partner_applications',$applicationColumns,'user_id']] as [$table,$columns,$requiredColumn]) {
    if (!isset($columns[$requiredColumn])) ayooJson(['success'=>false,'message'=>'Rider applications are temporarily unavailable while the server is being updated. Please try again shortly.'],503);
}
if ($googleProfile !== null && !$googleIdentityColumns) {
    ayooJson(['success'=>false,'message'=>'Google rider registration needs the website database repair update. Please ask AYOO support to apply migration 054.'],503);
}
$exists = $pdo->prepare("SELECT id FROM users WHERE role='rider' AND (email = ? OR phone IN (?, ?, ?, ?)) LIMIT 1");
$exists->execute([$email, $phone, '0' . $phoneDigits, $phoneDigits, '63' . $phoneDigits]);
if ($exists->fetch()) {
    ayooJson(['success' => false, 'message' => 'That email or phone number already has a Rider account.'], 409);
}

$storageRoot = dirname(__DIR__, 4) . '/uploads/private_rider_verification';
if (!is_dir($storageRoot) && !@mkdir($storageRoot, 0775, true) && !is_dir($storageRoot)) {
    ayooJson(['success' => false, 'message' => 'Unable to create rider verification storage on the server.'], 500);
}
if (!is_writable($storageRoot)) {
    ayooJson(['success' => false, 'message' => 'Rider verification storage is not writable on the server.'], 500);
}

$savedFiles = [];
try {
    $pdo->beginTransaction();
    if($operator!==null)$operator=ayooOperatorFind($pdo,$operatorCode,true);
    if($googleProof!==''){
        $lockedProfile=ayooGoogleRiderEnrollment($pdo,$googleProof,true);
        if($lockedProfile['email']!==$email||$lockedProfile['subject']!==$googleProfile['subject'])throw new RuntimeException('Google registration identity changed. Continue with Google again.');
    }

    $stmt = $pdo->prepare(
        "INSERT INTO users (role, name, email, phone, password_hash, status)
         VALUES ('rider', ?, ?, ?, ?, 'pending')"
    );
    $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();
    if($googleProof!==''){
        ayooGoogleRiderConsumeEnrollment($pdo,$googleProof,$userId);
    }elseif ($googleProfile !== null) {
        $pdo->prepare("INSERT INTO google_role_identities (google_subject,user_id,role) VALUES (?,?,'rider')")->execute([$googleProfile['subject'],$userId]);
    }

    // A public profile copy is helpful but must never block the application.
    if (isset($userColumns['profile_photo'])) {
        $profileDir = dirname(__DIR__, 4) . '/uploads/profiles';
        if ((is_dir($profileDir) || @mkdir($profileDir, 0775, true)) && is_writable($profileDir)) {
            $profileFilename = 'profile_user_' . $userId . '_registration.webp';
            $profileAbsolute = $profileDir . '/' . $profileFilename;
            if (@file_put_contents($profileAbsolute, $decodedDocuments['profile_image'], LOCK_EX) !== false) {
                @chmod($profileAbsolute, 0644);$savedFiles[] = $profileAbsolute;
                $pdo->prepare('UPDATE users SET profile_photo=? WHERE id=?')->execute(['uploads/profiles/' . $profileFilename, $userId]);
            }
        }
    }

    $insertCompatible = static function(PDO $pdo, string $table, array $values, array $availableColumns): int {
        $values = array_filter($values, static fn($value, $column) => isset($availableColumns[$column]), ARRAY_FILTER_USE_BOTH);
        $columns = implode(',', array_map(static fn($column) => '`'.$column.'`', array_keys($values)));
        $placeholders = implode(',', array_fill(0, count($values), '?'));
        $pdo->prepare("INSERT INTO `$table` ($columns) VALUES ($placeholders)")->execute(array_values($values));
        return (int)$pdo->lastInsertId();
    };
    $riderId = $insertCompatible($pdo, 'riders', [
        'user_id'=>$userId,'vehicle_type'=>$vehicleType,'vehicle_plate'=>$vehiclePlate,'online_status'=>'offline'
    ], $riderColumns);

    $applicationId = $insertCompatible($pdo, 'partner_applications', [
        'user_id'=>$userId,'partner_type'=>'rider','status'=>'pending','vehicle_type'=>$vehicleType,'vehicle_plate'=>$vehiclePlate
    ], $applicationColumns);

    if($operator!==null)$pdo->prepare('INSERT INTO ayoo_operator_riders (rider_id,operator_id,application_id) VALUES(?,?,?)')->execute([$riderId,(int)$operator['id'],$applicationId]);

    $relativePaths = [];
    foreach ($decodedDocuments as $key => $binary) {
        try { $suffix = bin2hex(random_bytes(5)); }
        catch (Throwable $e) { $suffix = str_replace('.', '', uniqid('', true)); }
        $safeKey = preg_replace('/[^A-Za-z0-9_-]+/', '_', $key) ?: 'document';
        $filename = 'rider_' . $userId . '_' . $safeKey . '_' . date('Ymd_His') . '_' . $suffix . '.webp';
        $absolute = $storageRoot . '/' . $filename;
        if (@file_put_contents($absolute, $binary, LOCK_EX) === false || !is_file($absolute)) {
            throw new RuntimeException('Unable to save rider verification photos on the server.');
        }
        @chmod($absolute, 0640);
        $savedFiles[] = $absolute;
        $relativePaths[$key] = 'uploads/private_rider_verification/' . $filename;
    }

    $documentValues = [
        'user_id'=>$userId,'application_id'=>$applicationId,
        'or_image'=>$relativePaths['or_image']??'','cr_image'=>$relativePaths['cr_image']??'',
        'motor_back_image'=>$relativePaths['motor_back_image'],'motor_front_image'=>$relativePaths['motor_front_image'],'motor_side_image'=>$relativePaths['motor_side_image'],
        'license_front_image'=>$relativePaths['license_front_image'],'license_back_image'=>$relativePaths['license_back_image'],'license_selfie_image'=>$relativePaths['license_selfie_image'],
        'profile_image'=>$relativePaths['profile_image'],'address'=>$address,'latitude'=>$latitude,'longitude'=>$longitude,
    ];
    // Migration 030 added the final four fields. Keep applications working on
    // older databases while the idempotent repair migration is being applied.
    $documentValues = array_filter($documentValues, static fn($value, $column) => isset($verificationColumns[$column]), ARRAY_FILTER_USE_BOTH);
    $documentColumnSql = implode(',', array_map(static fn($column) => '`'.$column.'`', array_keys($documentValues)));
    $documentPlaceholderSql = implode(',', array_fill(0, count($documentValues), '?'));
    $pdo->prepare("INSERT INTO rider_verification_documents ($documentColumnSql) VALUES ($documentPlaceholderSql)")
        ->execute(array_values($documentValues));

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach ($savedFiles as $file) if (is_file($file)) @unlink($file);
    error_log('AYOO rider registration failed: '.$e->getMessage());
    $driverCode = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
    $reference = $driverCode > 0 ? 'RREG-DB-'.$driverCode : 'RREG-SERVER';
    $message = $driverCode === 1062
        ? 'This email or phone is already used by another AYOO role, but the website database still has legacy account indexes. Apply migration 054, then submit again.'
        : 'Unable to submit the rider application right now. Your details were not saved; please try again.';
    ayooJson([
        'success' => false,
        'message' => $message.' Reference: '.$reference
    ], 500);
}

ayooJson([
    'success' => true,
    'message' => 'Rider application and verification photos submitted. Please wait for AYOO admin approval before logging in.',
    'data' => ['status' => 'pending'],
], 201);
