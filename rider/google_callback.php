<?php
declare(strict_types=1);
require_once __DIR__.'/_portal.php';require_once dirname(__DIR__).'/api/v1/auth/google/_rider.php';
header('Referrer-Policy: no-referrer');
try{
 $flow=$_SESSION['rider_google_oauth']??[];unset($_SESSION['rider_google_oauth']);$state=(string)($_GET['state']??'');
 if(!preg_match('/^rider_[a-f0-9]{64}$/D',$state)||!hash_equals((string)($flow['state']??''),$state)||($flow['expires']??0)<=time())throw new RuntimeException('Google sign-in expired. Continue with Google again.');
 if(isset($_GET['error']))throw new RuntimeException('Google sign-in was cancelled.');$code=(string)($_GET['code']??'');if($code==='')throw new RuntimeException('Google sign-in was not completed.');
 $cfg=ayooGoogleConfig();if(!ayooGoogleReady($cfg))throw new RuntimeException('Google sign-in is not configured.');
 $tokens=ayooGoogleHttp('https://oauth2.googleapis.com/token',['client_id'=>$cfg['client_id'],'client_secret'=>$cfg['client_secret'],'redirect_uri'=>$cfg['redirect_uri'],'grant_type'=>'authorization_code','code'=>$code,'code_verifier'=>$flow['verifier']]);
 $profile=ayooGoogleVerifyIdToken((string)($tokens['id_token']??''),$cfg['client_id'],$flow['nonce']);$pdo=ayooDb();$data=ayooGoogleRiderAuthenticate($pdo,$profile);
 session_regenerate_id(true);$_SESSION['rider_csrf']=bin2hex(random_bytes(24));
 if(!empty($data['registration_required'])){$_SESSION['rider_google_registration']=$data;header('Location: /rider/?view=register',true,303);exit;}
 if(riderSignedIn())$pdo->prepare('DELETE FROM api_tokens WHERE token_hash=?')->execute([hash('sha256',(string)$_SESSION['rider_token'])]);
 $_SESSION['rider_token']=$data['token'];unset($_SESSION['rider_google_registration']);header('Location: /rider/',true,303);exit;
}catch(Throwable $e){$_SESSION['rider_login_error']=$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Google sign-in could not be completed. Please try again.';header('Location: /rider/',true,303);exit;}
