<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__) . '/_identity.php';
require_once dirname(__DIR__,2) . '/_image.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$riderId=(int)$ctx['rider']['rider_id'];$in=ayooInput();
$challengeId=strtolower(trim((string)($in['challenge_id']??'')));$steps=$in['completed_steps']??null;$duration=(int)($in['duration_ms']??0);$enrollmentImages=$in['enrollment_images']??null;
if(!preg_match('/^[a-f0-9]{32}$/D',$challengeId)||!is_array($steps)||$steps!==['up','down']||$duration<1200||$duration>120000)ayooJson(['success'=>false,'message'=>'Complete the look up and look down movements in order.'],422);
try{
    if((int)($in['embedding_version']??0)!==3)throw new RuntimeException('Update the AYOO Rider app before using secure face verification.');
    $candidate=ayooRiderIdentityEmbedding($in['identity_embedding']??null);
    $pdo->beginTransaction();
    $st=$pdo->prepare('SELECT * FROM rider_identity_challenges WHERE challenge_id=? AND rider_id=? AND used_at IS NULL AND expires_at>=UTC_TIMESTAMP(6) FOR UPDATE');$st->execute([$challengeId,$riderId]);$challenge=$st->fetch(PDO::FETCH_ASSOC);
    if(!$challenge)throw new RuntimeException('Face verification expired. Start a new scan.');
    if((string)$challenge['challenge_steps']!==implode(',',$steps))throw new RuntimeException('Face movement challenge did not match. Start a new scan.');
    $mode=(string)$challenge['challenge_mode'];$distance=null;
    $profile=$pdo->prepare('SELECT template_ciphertext,template_version FROM rider_face_profiles WHERE rider_id=? FOR UPDATE');$profile->execute([$riderId]);$saved=$profile->fetch(PDO::FETCH_ASSOC);
    if($mode==='enroll'){
        if($saved&&(int)($saved['template_version']??0)===3)throw new RuntimeException('A rider face is already enrolled. Start a normal verification.');
        if(!is_array($enrollmentImages))throw new RuntimeException('Complete all enrollment face photos before continuing.');
        $savedImages=[];$imageDirectory=dirname(__DIR__,4).'/storage/private/rider-face-enrollment';
        foreach(['up','down'] as $pose){
            $bytes=ayooImageBytesFromBase64(isset($enrollmentImages[$pose])?(string)$enrollmentImages[$pose]:null,2*1024*1024,'Enrollment '.ucfirst($pose).' photo');
            if($bytes===null)throw new RuntimeException('Enrollment '.ucfirst($pose).' photo is missing.');
            $savedImages[$pose]=ayooSaveWebpImage($bytes,$imageDirectory,'rider_'.$riderId.'_'.$pose,960,82,'Enrollment '.ucfirst($pose).' photo');
        }
        if($saved){
            $pdo->prepare('UPDATE rider_face_profiles SET template_ciphertext=?,template_version=3,enrollment_left_image=NULL,enrollment_right_image=NULL,enrollment_up_image=?,enrollment_down_image=?,enrolled_at=UTC_TIMESTAMP(6),updated_at=UTC_TIMESTAMP(6) WHERE rider_id=?')->execute([ayooRiderIdentityEncrypt($candidate),$savedImages['up'],$savedImages['down'],$riderId]);
        }else{
            $pdo->prepare('INSERT INTO rider_face_profiles(rider_id,template_ciphertext,template_version,enrollment_up_image,enrollment_down_image,enrolled_at,updated_at) VALUES(?,?,3,?,?,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))')->execute([$riderId,ayooRiderIdentityEncrypt($candidate),$savedImages['up'],$savedImages['down']]);
        }
    }else{
        if(!$saved)throw new RuntimeException('No enrolled rider face was found. Start enrollment again.');
        if((int)($saved['template_version']??0)!==3)throw new RuntimeException('Your old face profile must be registered again before going Online.');
        $similarity=ayooRiderIdentitySimilarity(ayooRiderIdentityDecrypt((string)$saved['template_ciphertext']),$candidate);
        if(!is_finite($similarity)||$similarity<0.72)throw new RuntimeException('This face does not match the registered rider. Use the registered rider’s face in bright, even lighting.');
        $distance=1.0-$similarity;
    }
    $pdo->prepare('UPDATE rider_identity_challenges SET used_at=UTC_TIMESTAMP(6) WHERE challenge_id=?')->execute([$challengeId]);
    $pdo->prepare("INSERT INTO rider_daily_identity_checks(rider_id,verified_date,challenge_id,verification_mode,liveness_score,face_distance,verified_at) VALUES(?,DATE(CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+08:00')),?,?,1.0000,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE challenge_id=VALUES(challenge_id),verification_mode=VALUES(verification_mode),liveness_score=VALUES(liveness_score),face_distance=VALUES(face_distance),verified_at=VALUES(verified_at)")->execute([$riderId,$challengeId,$mode==='enroll'?'enroll':'match',$distance]);
    $pdo->commit();
    ayooJson(['success'=>true,'message'=>$mode==='enroll'?'Face registered. Driver identity verified for today.':'Driver identity verified.','data'=>['verified'=>true,'mode'=>$mode,'verified_date'=>(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d')]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
