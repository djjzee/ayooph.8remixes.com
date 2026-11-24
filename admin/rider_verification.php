<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';
require_once __DIR__.'/_private_contacts.php';
adminContactAccess(adminDb(),requireAdmin(),'rider_verification.php');

$admin = requireAdminPermission('riders.view');
$pdo = adminDb();
$userId = (int)($_GET['user_id'] ?? 0);
if ($userId <= 0) { http_response_code(404); exit('Rider not found.'); }
try {
    $stmt = $pdo->prepare("SELECT u.id user_id,u.name,u.email,u.phone,u.status account_status,r.vehicle_type,r.vehicle_plate,r.online_status,pa.id application_id,pa.status application_status,pa.review_note application_note,pa.submitted_at,rvd.* FROM users u JOIN riders r ON r.user_id=u.id LEFT JOIN partner_applications pa ON pa.user_id=u.id AND pa.partner_type='rider' LEFT JOIN rider_verification_documents rvd ON rvd.user_id=u.id WHERE u.id=? AND u.role='rider' LIMIT 1");
    $stmt->execute([$userId]);
    $rider = $stmt->fetch();
} catch (Throwable $e) {
    http_response_code(500);
    exit('Import database/015_rider_verification.sql first.');
}
if (!$rider) { http_response_code(404); exit('Rider not found.'); }
$csrf=csrfToken();
$operatorLabel='Direct AYOO';
if(is_file(dirname(__DIR__).'/api/v1/_operators.php')){require_once dirname(__DIR__).'/api/v1/_operators.php';if(ayooOperatorReady($pdo)){$opq=$pdo->prepare('SELECT o.display_name,o.city FROM ayoo_operator_riders ar JOIN ayoo_operators o ON o.id=ar.operator_id JOIN riders r ON r.id=ar.rider_id WHERE r.user_id=?');$opq->execute([$userId]);if($op=$opq->fetch(PDO::FETCH_ASSOC))$operatorLabel=$op['display_name'].' · '.$op['city'];}}


$faceEnrollment = null;
try {
    $faceStmt = $pdo->prepare("SELECT rfp.enrollment_up_image,rfp.enrollment_down_image,rfp.enrolled_at FROM riders r LEFT JOIN rider_face_profiles rfp ON rfp.rider_id=r.id WHERE r.user_id=? LIMIT 1");
    $faceStmt->execute([$userId]);
    $faceEnrollment = $faceStmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $ignored) {
    $faceEnrollment = null;
}

$documents = [
    'profile' => ['Your picture', 'Rider photo', 'profile_image'],
    'or' => ['OR','Official Receipt', 'or_image'],
    'cr' => ['CR','Certificate of Registration', 'cr_image'],
    'motor_front' => ['Front Motorcycle','Front view of motorcycle', 'motor_front_image'],
    'motor_back' => ['Back Motorcycle','Back view of motorcycle', 'motor_back_image'],
    'motor_side' => ['Side Motorcycle','Side view of motorcycle', 'motor_side_image'],
    'license_front' => ["Driver's License — Front",'Front side of license', 'license_front_image'],
    'license_back' => ["Driver's License — Back",'Back side of license', 'license_back_image'],
    'license_selfie' => ['Selfie + License','Rider holding the driver license', 'license_selfie_image'],
];
$bicycle = strtolower(trim((string)$rider['vehicle_type'])) === 'bicycle';
if($bicycle){
    unset($documents['or'],$documents['cr']);
    $documents['motor_front']=['Front Bicycle','Front view of bicycle','motor_front_image'];
    $documents['motor_back']=['Back Bicycle','Back view of bicycle','motor_back_image'];
    $documents['motor_side']=['Side Bicycle','Side view of bicycle','motor_side_image'];
    $documents['license_front']=['Valid ID — Front','Government-issued valid ID','license_front_image'];
    $documents['license_back']=['Valid ID — Back','Back of same ID','license_back_image'];
    $documents['license_selfie']=['Selfie + Valid ID','Rider holding the same valid ID','license_selfie_image'];
}
$facePoses = [
    'up' => ['Up pose', 'Enrollment liveness photo', 'enrollment_up_image'],
    'down' => ['Down pose', 'Enrollment liveness photo', 'enrollment_down_image'],
];
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rider Verification · AYOO Admin</title><link rel="stylesheet" href="assets/admin.css?v=27"><link rel="stylesheet" href="assets/rider-verification.css?v=3"></head>
<body class="verification-page"><main class="verification-shell">
<div class="verification-top"><div><span class="verify-kicker">AYOO RIDER VERIFICATION</span><h1><?=e($rider['name'])?></h1><?php if(adminHasPermission("calls.initiate",$admin)): ?><a class="btn primary" href="calls.php?recipient_id=<?= $userId ?>">Call Rider</a><?php endif; ?><p>Review the rider details and all submitted verification images before approval.</p></div><a class="btn ghost" href="index.php?section=riders">← Back to Riders</a></div>
<section class="panel verify-summary"><div><small>Affiliation</small><b><?=e($operatorLabel)?></b></div><div><small>Application</small><b>#<?=e((string)($rider['application_id'] ?? '—'))?> · <?=e(statusLabel((string)($rider['application_status'] ?? 'not submitted')))?></b></div><div><small>Email</small><b><?=e($rider['email'] ?: '—')?></b></div><div><small>Phone</small><b><?=e($rider['phone'] ?: '—')?></b></div><div><small>Vehicle</small><b><?=e($rider['vehicle_type'] ?: '—')?> · <?=e($rider['vehicle_plate'] ?: '—')?></b></div><div><small>Address</small><b><?=e((string)($rider['address'] ?? '—'))?></b></div><div><small>Account</small><b><?=e(statusLabel((string)$rider['account_status']))?></b></div><div><small>Submitted</small><b><?=e($rider['submitted_at'] ? date('M d, Y h:i A',strtotime((string)$rider['submitted_at'])) : '—')?></b></div></section>
<div class="verify-grid">
<?php foreach($documents as $type=>$meta): $has=trim((string)($rider[$meta[2]]??''))!==''; ?>
<section class="panel verify-card"><div class="verify-card-head"><div><h2><?=e($meta[0])?></h2><p><?=e($meta[1])?></p></div><span class="badge <?=$has?'success':'danger'?>"><?=$has?'Submitted':'Missing'?></span></div><?php if($has):?><a class="verify-image" href="rider_verification_image.php?user_id=<?=$userId?>&type=<?=e($type)?>"><img class="admin-click-image" data-admin-image src="rider_verification_image.php?user_id=<?=$userId?>&type=<?=e($type)?>" alt="<?=e($meta[0])?>" loading="lazy"></a><a class="row-link verify-open" href="rider_verification_image.php?user_id=<?=$userId?>&type=<?=e($type)?>" target="_blank">Open full image ↗</a><?php else:?><div class="verify-missing">No image submitted.</div><?php endif;?></section>
<?php endforeach; ?>
</div>
<section class="panel" style="margin-top:24px"><span class="verify-kicker">FACE ENROLLMENT</span><h2>Registered rider face</h2><p>These two private look-up and look-down images were captured only during the rider's first face registration. Daily attendance checks are not saved as images.</p><?php if(!empty($faceEnrollment['enrolled_at'])):?><small>Enrolled <?=e(date('M d, Y h:i A',strtotime((string)$faceEnrollment['enrolled_at'])))?></small><?php endif;?></section>
<div class="verify-grid">
<?php foreach($facePoses as $pose=>$meta): $hasFace=trim((string)($faceEnrollment[$meta[2]]??''))!==''; ?>
<section class="panel verify-card"><div class="verify-card-head"><div><h2><?=e($meta[0])?></h2><p><?=e($meta[1])?></p></div><span class="badge <?=$hasFace?'success':'danger'?>"><?=$hasFace?'Captured':'Missing'?></span></div><?php if($hasFace):?><a class="verify-image" href="rider_face_enrollment_image.php?user_id=<?=$userId?>&pose=<?=e($pose)?>"><img class="admin-click-image" data-admin-image src="rider_face_enrollment_image.php?user_id=<?=$userId?>&pose=<?=e($pose)?>" alt="<?=e($meta[0])?>" loading="lazy"></a><a class="row-link verify-open" href="rider_face_enrollment_image.php?user_id=<?=$userId?>&pose=<?=e($pose)?>" target="_blank">Open full image ↗</a><?php else:?><div class="verify-missing">No enrollment image captured.</div><?php endif;?></section>
<?php endforeach; ?>
</div>
<?php if(!empty($rider['application_note'])):?><p class="notice"><?=e((string)$rider['application_note'])?></p><?php endif;?>
<?php if(in_array((string)($rider['application_status']??''),['pending','changes_requested'],true)&&(int)($rider['application_id']??0)>0&&adminHasPermission('riders.manage',$admin)):?><section class="panel review-panel"><span class="verify-kicker">APPLICATION DECISION</span><h2>Review rider application</h2><p><?=$bicycle?'Approve only after checking the bicycle, valid ID and identity images.':'Approve only after checking the motorcycle, OR/CR, license and face-enrollment images.'?> Request Changes for correctable documents.</p><form method="post" action="actions.php" class="review-form"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="partner_application"><input type="hidden" name="application_id" value="<?=(int)$rider['application_id']?>"><input type="hidden" name="return_to" value="rider_verification.php?user_id=<?=$userId?>"><input name="review_note" maxlength="500" placeholder="Required reason for Request Changes or Reject"><button class="btn primary" name="decision" value="approve">Approve · COD disabled</button><button class="btn ghost" name="decision" value="request_changes">Request Changes</button><button class="btn danger" name="decision" value="reject">Reject</button></form></section><?php endif;?>
<?php if((string)($rider['application_status']??'')==='approved'&&adminHasPermission('riders.manage',$admin)):?><section class="panel review-panel"><span class="verify-kicker">ACCOUNT CONTROL</span><h2><?=$rider['account_status']==='suspended'?'Restore rider account':'Suspend rider account'?></h2><form method="post" action="actions.php" class="review-form"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="action" value="user_status"><input type="hidden" name="user_id" value="<?=$userId?>"><input type="hidden" name="status" value="<?=$rider['account_status']==='suspended'?'active':'suspended'?>"><input type="hidden" name="return_to" value="rider_verification.php?user_id=<?=$userId?>"><button class="btn <?=$rider['account_status']==='suspended'?'primary':'danger'?>"><?=$rider['account_status']==='suspended'?'Restore Account':'Suspend Account'?></button></form></section><?php endif;?>
<p class="verify-private">Verification and face-enrollment images are private and are served only after an AYOO Admin login.</p>
</main><script src="assets/admin.js?v=7"></script></body></html>
