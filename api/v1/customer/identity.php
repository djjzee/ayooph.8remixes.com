<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__).'/_image.php';
require_once dirname(__DIR__).'/_service_policy.php';
$pdo=ayooDb();$user=ayooAuthUser($pdo);if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$uid=(int)$user['id'];
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
 $st=$pdo->prepare('SELECT verification_status,review_note,created_at,updated_at,id_front_path,id_back_path,selfie_with_id_path FROM customer_identity_documents WHERE user_id=? LIMIT 1');$st->execute([$uid]);$row=$st->fetch();
 ayooJson(['success'=>true,'data'=>['status'=>ayooCustomerIdentityStatus($pdo,$uid),'submitted'=>!!$row,'complete'=>(!empty($row['id_front_path'])&&!empty($row['id_back_path'])&&!empty($row['selfie_with_id_path'])),'review_note'=>$row['review_note']??null,'updated_at'=>$row['updated_at']??null]]);
}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
if(ayooCustomerIdentityStatus($pdo,$uid)==='approved')ayooJson(['success'=>true,'message'=>'Your account is already verified for COD.','data'=>['status'=>'approved']]);
$in=ayooInput();$images=[];foreach(['id_front'=>'Valid ID front','id_back'=>'Valid ID back','selfie_with_id'=>'Selfie holding your Valid ID'] as $key=>$label){$bytes=ayooImageBytesFromBase64((string)($in[$key.'_base64']??''),6*1024*1024,$label);if($bytes===null)ayooJson(['success'=>false,'message'=>'Upload all three required verification photos.'],422);$images[$key]=[$bytes,$label];}
$root=dirname(__DIR__,3);$dir=$root.'/uploads/private_customer_ids';ayooEnsureImageDirectory($dir);$saved=[];
try{foreach($images as $key=>[$bytes,$label]){$name=ayooSaveWebpImage($bytes,$dir,'customer_'.$uid.'_'.$key,1800,82,$label);$saved[$key]='uploads/private_customer_ids/'.$name;}
 $pdo->beginTransaction();$old=$pdo->prepare('SELECT id_front_path,id_back_path,selfie_with_id_path FROM customer_identity_documents WHERE user_id=? FOR UPDATE');$old->execute([$uid]);$previous=$old->fetch();
 $pdo->prepare("INSERT INTO customer_identity_documents(user_id,id_front_path,id_back_path,selfie_with_id_path,verification_status,reviewed_by,reviewed_at,review_note) VALUES(?,?,?,?,'pending',NULL,NULL,NULL) ON DUPLICATE KEY UPDATE id_front_path=VALUES(id_front_path),id_back_path=VALUES(id_back_path),selfie_with_id_path=VALUES(selfie_with_id_path),verification_status='pending',reviewed_by=NULL,reviewed_at=NULL,review_note=NULL")->execute([$uid,$saved['id_front'],$saved['id_back'],$saved['selfie_with_id']]);$pdo->commit();
 if($previous)foreach($previous as $path)if(is_string($path)&&str_starts_with($path,'uploads/private_customer_ids/')){@unlink($root.'/'.$path);}
 ayooJson(['success'=>true,'message'=>'Verification submitted. COD will be enabled after Admin approval.','data'=>['status'=>'pending']]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();foreach($saved as $path)@unlink($root.'/'.$path);ayooJson(['success'=>false,'message'=>'Unable to save verification photos. Confirm migration 045 is installed.'],500);}
