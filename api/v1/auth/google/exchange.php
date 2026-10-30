<?php
declare(strict_types=1);
require __DIR__.'/_google.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$in=ayooInput();$code=(string)($in['code']??'');$verifier=(string)($in['code_verifier']??'');if(!preg_match('/^[a-f0-9]{64}$/',$code)||!preg_match('/^[A-Za-z0-9._~-]{43,128}$/',$verifier))ayooJson(['success'=>false,'message'=>'Invalid Google sign-in response.'],422);
$pdo=ayooDb();try{
 $pdo->beginTransaction();$st=$pdo->prepare("SELECT * FROM customer_google_flows WHERE handoff_hash=? AND stage='verified' AND expires_at>UTC_TIMESTAMP() FOR UPDATE");$st->execute([hash('sha256',$code)]);$flow=$st->fetch();if(!$flow||!hash_equals($flow['client_challenge'],ayooGoogleChallenge($verifier)))throw new RuntimeException('Google sign-in expired. Please try again.');
 if($flow['user_id']){$st=$pdo->prepare("SELECT * FROM users WHERE id=? AND role='customer' AND status='active'");$st->execute([(int)$flow['user_id']]);$user=$st->fetch();if(!$user)throw new RuntimeException('An active Customer account is required.');$token=ayooIssueToken($pdo,(int)$user['id']);$pdo->prepare("UPDATE customer_google_flows SET stage='consumed',handoff_hash=NULL,profile_json=NULL WHERE state_hash=?")->execute([$flow['state_hash']]);$pdo->commit();ayooJson(['success'=>true,'data'=>['token'=>$token,'user'=>ayooCustomerPayload($user)]]);}
 $profile=json_decode($flow['profile_json'],true);$proof=bin2hex(random_bytes(32));$pdo->prepare("UPDATE customer_google_flows SET stage='enrollment',handoff_hash=NULL,enrollment_hash=?,expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE) WHERE state_hash=?")->execute([hash('sha256',$proof),$flow['state_hash']]);$pdo->commit();
 ayooJson(['success'=>true,'data'=>['registration_required'=>true,'google_registration_token'=>$proof,'first_name'=>$profile['first_name'],'last_name'=>$profile['last_name'],'email'=>$profile['email']]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>($e instanceof RuntimeException&&!$e instanceof PDOException)?$e->getMessage():'Google sign-in could not be completed.'],401);}
