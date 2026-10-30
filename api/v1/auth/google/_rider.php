<?php
declare(strict_types=1);
require_once __DIR__.'/_google.php';

function ayooGoogleRiderReady(PDO $pdo):bool {
 try{$pdo->query('SELECT proof_hash FROM rider_google_enrollments LIMIT 0');$pdo->query('SELECT google_subject,user_id,role FROM google_role_identities LIMIT 0');return true;}catch(PDOException $e){return false;}
}
function ayooGoogleRiderEnrollment(PDO $pdo,string $proof,bool $lock=false):array {
 if(!preg_match('/^[a-f0-9]{64}$/D',$proof))throw new RuntimeException('Continue with Google again to verify your rider registration.');
 $q=$pdo->prepare('SELECT * FROM rider_google_enrollments WHERE proof_hash=? AND consumed_user_id IS NULL AND expires_at>UTC_TIMESTAMP()'.($lock?' FOR UPDATE':''));$q->execute([hash('sha256',$proof)]);$row=$q->fetch(PDO::FETCH_ASSOC);
 if(!$row)throw new RuntimeException('Google rider registration expired. Your draft is kept; return to login and continue with Google again.');
 $profile=json_decode($row['profile_json'],true,512,JSON_THROW_ON_ERROR);if(($profile['subject']??'')!==$row['google_subject']||($profile['email']??'')!==$row['email'])throw new RuntimeException('Google registration could not be verified.');return $profile;
}
function ayooGoogleRiderCreateEnrollment(PDO $pdo,array $profile):string {
 if(!ayooGoogleRiderReady($pdo))throw new RuntimeException('Google rider registration needs SQL patch 055. Please contact AYOO support.');
 $proof=bin2hex(random_bytes(32));$pdo->prepare('DELETE FROM rider_google_enrollments WHERE expires_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) LIMIT 100')->execute();
 $pdo->prepare('INSERT INTO rider_google_enrollments(proof_hash,google_subject,email,profile_json,expires_at) VALUES(?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE))')->execute([hash('sha256',$proof),$profile['subject'],$profile['email'],json_encode($profile,JSON_THROW_ON_ERROR)]);return $proof;
}
function ayooGoogleRiderConsumeEnrollment(PDO $pdo,string $proof,int $userId):void {
 if(!$pdo->inTransaction())throw new LogicException('Registration transaction required.');$profile=ayooGoogleRiderEnrollment($pdo,$proof,true);
 $q=$pdo->prepare("SELECT 1 FROM users WHERE id=? AND role='rider' AND LOWER(email)=?");$q->execute([$userId,$profile['email']]);if(!$q->fetchColumn())throw new RuntimeException('Google registration account mismatch.');
 $pdo->prepare("INSERT INTO google_role_identities(google_subject,user_id,role) VALUES(?,?,'rider')")->execute([$profile['subject'],$userId]);
 $pdo->prepare("UPDATE rider_google_enrollments SET consumed_user_id=?,profile_json='{}' WHERE proof_hash=? AND consumed_user_id IS NULL")->execute([$userId,hash('sha256',$proof)]);
}
function ayooGoogleRiderResolve(PDO $pdo,array $profile):?array {
 if(!ayooGoogleRiderReady($pdo))throw new RuntimeException('Google rider sign-in needs SQL patch 055. Please contact AYOO support.');
 $q=$pdo->prepare("SELECT u.* FROM google_role_identities i JOIN users u ON u.id=i.user_id WHERE i.google_subject=? AND i.role='rider' AND u.role='rider'");$q->execute([$profile['subject']]);$user=$q->fetch(PDO::FETCH_ASSOC);$linked=(bool)$user;
 if(!$user){$q=$pdo->prepare("SELECT * FROM users WHERE role='rider' AND LOWER(email)=? LIMIT 1");$q->execute([$profile['email']]);$user=$q->fetch(PDO::FETCH_ASSOC);}
 if(!$user)return null;
 if($user['status']==='suspended')throw new RuntimeException('This rider account is suspended. Contact AYOO support.');
 $q=$pdo->prepare("SELECT status FROM partner_applications WHERE user_id=? AND partner_type='rider' LIMIT 1");$q->execute([(int)$user['id']]);$application=(string)$q->fetchColumn();
 if($application==='rejected')throw new RuntimeException('Your rider application was rejected. Contact AYOO support.');
 if($application==='changes_requested')throw new RuntimeException('AYOO requested changes to your rider application. Contact AYOO support.');
 if($user['status']!=='active'||$application==='pending')throw new RuntimeException('Your rider application is pending admin approval.');
 $q=$pdo->prepare('SELECT id FROM riders WHERE user_id=?');$q->execute([(int)$user['id']]);if(!$q->fetchColumn())throw new RuntimeException('Rider account details are unavailable. Contact AYOO support.');
 if(!$linked){
  // Google is authoritative for Gmail / Workspace, not arbitrary third-party mailboxes.
  if(!str_ends_with($profile['email'],'@gmail.com')&&($profile['hosted_domain']??'')==='')throw new RuntimeException('Use your rider email and AYOO password to sign in to this existing account.');
  try{$pdo->prepare("INSERT INTO google_role_identities(google_subject,user_id,role) VALUES(?,?,'rider')")->execute([$profile['subject'],(int)$user['id']]);}
  catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1062)throw $e;$q=$pdo->prepare("SELECT user_id FROM google_role_identities WHERE google_subject=? AND role='rider'");$q->execute([$profile['subject']]);if((int)$q->fetchColumn()!==(int)$user['id'])throw new RuntimeException('This rider account is linked to another Google identity. Use email and password.');}
 }
 return $user;
}
function ayooGoogleRiderAuthenticate(PDO $pdo,array $profile):array {
 $user=ayooGoogleRiderResolve($pdo,$profile);
 if(!$user)return ['registration_required'=>true,'google_registration_token'=>ayooGoogleRiderCreateEnrollment($pdo,$profile),'email'=>$profile['email'],'first_name'=>$profile['first_name'],'last_name'=>$profile['last_name']];
 $q=$pdo->prepare('SELECT id rider_id,online_status,vehicle_type,vehicle_plate FROM riders WHERE user_id=?');$q->execute([(int)$user['id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
 return ['token'=>ayooIssueToken($pdo,(int)$user['id']),'rider'=>['user_id'=>(int)$user['id'],'rider_id'=>(int)$r['rider_id'],'name'=>$user['name'],'email'=>$user['email'],'phone'=>$user['phone'],'online_status'=>$r['online_status'],'vehicle_type'=>$r['vehicle_type'],'vehicle_plate'=>$r['vehicle_plate']]];
}
