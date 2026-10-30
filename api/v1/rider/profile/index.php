<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$userId = (int)$ctx['user']['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function ayooRiderPublicProfilePhoto(PDO $pdo,int $userId,?string $current): ?string {
    $current=trim((string)$current);
    if($current!=='')return '/'.ltrim($current,'/');
    $q=$pdo->prepare('SELECT profile_image FROM rider_verification_documents WHERE user_id=? ORDER BY id DESC LIMIT 1');
    $q->execute([$userId]);$private=trim((string)($q->fetchColumn()?:''));
    if($private===''||!str_starts_with($private,'uploads/private_rider_verification/'))return null;
    $root=dirname(__DIR__,4);$source=$root.'/'.ltrim($private,'/');$dir=$root.'/uploads/profiles';
    if(!is_file($source)||(!is_dir($dir)&&!@mkdir($dir,0775,true))||!is_writable($dir))return null;
    $name='profile_user_'.$userId.'_registration.webp';$target=$dir.'/'.$name;
    if(!is_file($target)&&!@copy($source,$target))return null;
    $relative='uploads/profiles/'.$name;$pdo->prepare('UPDATE users SET profile_photo=? WHERE id=? AND role=\'rider\'')->execute([$relative,$userId]);
    return '/'.$relative;
}

function ayooRiderRating(PDO $pdo,int $riderId): array {
    try{$q=$pdo->prepare('SELECT COALESCE(SUM(rv.rating),0) rating_sum,COUNT(*) rating_count FROM order_reviews rv JOIN orders ro ON ro.id=rv.order_id WHERE ro.rider_id=?');
    $q->execute([$riderId]);$row=$q->fetch()?:[];$count=(int)($row['rating_count']??0);
    return ['rating'=>$count>0?round(((float)$row['rating_sum']+50.0)/($count+10),1):5.0,'rating_count'=>$count];}catch(Throwable $ignored){return ['rating'=>5.0,'rating_count'=>0];}
}

if ($method === 'GET') {
    $stmt = $pdo->prepare(
        "SELECT r.id rider_id,r.online_status,r.vehicle_type,r.vehicle_plate,r.gcash_name,r.gcash_number,
                u.id user_id,u.name,u.email,u.phone,u.status
         FROM riders r JOIN users u ON u.id=r.user_id
         WHERE r.id=? LIMIT 1"
    );
    $stmt->execute([$riderId]);
    $row = $stmt->fetch();
    $rating=ayooRiderRating($pdo,$riderId);
    ayooJson(['success'=>true,'data'=>['profile'=>[
        'user_id'=>(int)$row['user_id'],
        'rider_id'=>(int)$row['rider_id'],
        'name'=>(string)$row['name'],
        'email'=>$row['email'] !== null ? (string)$row['email'] : null,
        'phone'=>$row['phone'] !== null ? (string)$row['phone'] : null,
        'profile_photo'=>ayooRiderPublicProfilePhoto($pdo,$userId,$ctx['user']['profile_photo']??null),
        'online_status'=>(string)$row['online_status'],
        'vehicle_type'=>$row['vehicle_type'] !== null ? (string)$row['vehicle_type'] : null,
        'vehicle_plate'=>$row['vehicle_plate'] !== null ? (string)$row['vehicle_plate'] : null,
        'gcash_name'=>$row['gcash_name'] !== null ? (string)$row['gcash_name'] : null,
        'gcash_number'=>$row['gcash_number'] !== null ? (string)$row['gcash_number'] : null,
        'account_status'=>(string)$row['status'],
        'rating'=>$rating['rating'],'rating_count'=>$rating['rating_count'],
    ]]]);
}

if ($method !== 'POST') {
    ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
}

$in = ayooInput();
$gcashName = trim((string)($in['gcash_name'] ?? ''));
$gcashNumber = trim((string)($in['gcash_number'] ?? ''));
$gcashDigits = preg_replace('/\D+/', '', $gcashNumber) ?? '';

if (($gcashName === '') xor ($gcashNumber === '')) ayooJson(['success'=>false,'message'=>'Enter both GCash account name and number, or leave both blank.'],422);
if ($gcashNumber !== '' && (strlen($gcashDigits) < 10 || strlen($gcashDigits) > 15)) ayooJson(['success'=>false,'message'=>'Enter a valid GCash mobile number.'],422);
if (mb_strlen($gcashName) > 120 || mb_strlen($gcashNumber) > 30) ayooJson(['success'=>false,'message'=>'GCash account details are too long.'],422);

try {
    $pdo->prepare('UPDATE riders SET gcash_name=?,gcash_number=? WHERE id=?')
        ->execute([$gcashName !== '' ? $gcashName : null,$gcashNumber !== '' ? $gcashNumber : null,$riderId]);
} catch (Throwable $e) {
    ayooJson(['success'=>false,'message'=>'Unable to update rider profile.'],500);
}

$rating=ayooRiderRating($pdo,$riderId);
ayooJson(['success'=>true,'message'=>'GCash account updated.','data'=>['profile'=>[
    'user_id'=>$userId,'rider_id'=>$riderId,'name'=>(string)$ctx['rider']['name'],
    'email'=>$ctx['rider']['email']!==null?(string)$ctx['rider']['email']:null,'phone'=>$ctx['rider']['phone']!==null?(string)$ctx['rider']['phone']:null,
    'profile_photo'=>ayooRiderPublicProfilePhoto($pdo,$userId,$ctx['user']['profile_photo']??null),
    'online_status'=>(string)$ctx['rider']['online_status'],
    'vehicle_type'=>$ctx['rider']['vehicle_type']!==null?(string)$ctx['rider']['vehicle_type']:null,'vehicle_plate'=>$ctx['rider']['vehicle_plate']!==null?(string)$ctx['rider']['vehicle_plate']:null,
    'gcash_name'=>$gcashName !== '' ? $gcashName : null,'gcash_number'=>$gcashNumber !== '' ? $gcashNumber : null,
    'account_status'=>(string)$ctx['rider']['account_status'],'rating'=>$rating['rating'],'rating_count'=>$rating['rating_count']
]]]);
