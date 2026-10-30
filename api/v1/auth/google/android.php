<?php
declare(strict_types=1);
require __DIR__.'/_google.php';
require_once dirname(__DIR__,4).'/vendor/_accounts.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$in=ayooInput();$token=trim((string)($in['id_token']??''));$role=(string)($in['role']??'');
if($token===''||!in_array($role,['customer','vendor','rider'],true)) ayooJson(['success'=>false,'message'=>'Invalid Google sign-in request.'],422);
try{
 $cfg=ayooGoogleConfig();$audience=$cfg['client_id'];
 if($audience===''||!str_ends_with($audience,'.apps.googleusercontent.com')) throw new RuntimeException('Google sign-in is not configured.');
 // Android tokens retain the web audience and identify the package-specific
 // OAuth client as azp. The verifier accepts clients from this Cloud project.
 $profile=ayooGoogleVerifyIdToken($token,$audience);
 $pdo=ayooDb();
 if($role==='rider'){require_once __DIR__.'/_rider.php';ayooJson(['success'=>true,'data'=>ayooGoogleRiderAuthenticate($pdo,$profile)]);}
 if($role==='customer'){
  $user=ayooGoogleFindCustomer($pdo,$profile);
  if(!$user) {
   $proof=ayooGoogleCreateEnrollment($pdo,$profile);
   ayooJson(['success'=>true,'data'=>['registration_required'=>true,'google_registration_token'=>$proof,'email'=>$profile['email'],'first_name'=>$profile['first_name'],'last_name'=>$profile['last_name']]]);
  }
  $fresh=$pdo->prepare("SELECT * FROM users WHERE id=? AND role='customer' AND status='active'");$fresh->execute([(int)$user['id']]);$user=$fresh->fetch();
  if(!$user) throw new RuntimeException('An active AYOO Customer account is required.');
  ayooJson(['success'=>true,'data'=>['token'=>ayooIssueToken($pdo,(int)$user['id']),'user'=>ayooCustomerPayload($user)]]);
 }
 $st=$pdo->prepare('SELECT u.* FROM google_role_identities i JOIN users u ON u.id=i.user_id WHERE i.google_subject=? AND i.role=? LIMIT 1');$st->execute([$profile['subject'],$role]);$user=$st->fetch();
 if(!$user) {
  $existing=$pdo->prepare('SELECT * FROM users WHERE role=? AND LOWER(email)=? LIMIT 1');$existing->execute([$role,$profile['email']]);$existing=$existing->fetch();
  if(!$existing) ayooJson(['success'=>true,'data'=>['registration_required'=>true,'email'=>$profile['email'],'first_name'=>$profile['first_name'],'last_name'=>$profile['last_name']]]);
  if(($existing['status']??'')==='pending') throw new RuntimeException('Your '.ucfirst($role).' application is pending admin approval.');
  if(($existing['status']??'')!=='active') throw new RuntimeException('Your '.ucfirst($role).' account is not approved or is unavailable.');
  try{$pdo->prepare('INSERT INTO google_role_identities(google_subject,user_id,role) VALUES(?,?,?)')->execute([$profile['subject'],(int)$existing['id'],$role]);}
  catch(PDOException $e){throw new RuntimeException('This account already uses a different Google identity. Sign in with your password for help linking it.');}
  $user=$existing;
 }
 if(!$user) throw new RuntimeException('This Google account is not linked to an AYOO '.ucfirst($role).' account. Sign in with your password to link it.');
 if(($user['status']??'')!=='active') throw new RuntimeException('Your '.ucfirst($role).' account is not approved or is unavailable.');
 $data=['token'=>ayooIssueToken($pdo,(int)$user['id'])];
 if($role==='vendor'){
  $account=vendorAccount($pdo,(int)$user['id']);
  if(!$account) throw new RuntimeException('Vendor account details are unavailable.');
  $data['vendor']=['user_id'=>(int)$account['id'],'vendor_id'=>(int)$account['vendor_id'],'name'=>(string)$account['name'],'email'=>$account['email']!==null?(string)$account['email']:null,'phone'=>$account['phone']!==null?(string)$account['phone']:null,'business_name'=>(string)$account['business_name'],'business_type'=>(string)$account['business_type'],'address'=>(string)($account['address']??''),'is_open'=>(int)$account['is_open']===1,'account_role'=>(string)$account['account_role'],'must_change_password'=>(bool)$account['must_change_password']];
 } else {
  $r=$pdo->prepare('SELECT r.id rider_id,r.online_status,r.vehicle_type,r.vehicle_plate FROM riders r WHERE r.user_id=? LIMIT 1');$r->execute([(int)$user['id']]);$rider=$r->fetch();
  if(!$rider) throw new RuntimeException('Rider account details are unavailable.');
  $data['rider']=['user_id'=>(int)$user['id'],'rider_id'=>(int)$rider['rider_id'],'name'=>(string)$user['name'],'email'=>$user['email']!==null?(string)$user['email']:null,'phone'=>$user['phone']!==null?(string)$user['phone']:null,'online_status'=>(string)$rider['online_status'],'vehicle_type'=>$rider['vehicle_type']!==null?(string)$rider['vehicle_type']:null,'vehicle_plate'=>$rider['vehicle_plate']!==null?(string)$rider['vehicle_plate']:null];
 }
 ayooJson(['success'=>true,'data'=>$data]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException?$e->getMessage():'Google sign-in could not be completed.'],401);}
