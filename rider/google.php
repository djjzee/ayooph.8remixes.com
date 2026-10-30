<?php
declare(strict_types=1);
require_once __DIR__.'/_portal.php';require_once dirname(__DIR__).'/api/v1/auth/google/_rider.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Location: ./');exit;}
riderValidateCsrf((string)($_POST['csrf']??''));
try{
 if(riderSignedIn()){header('Location: ./');exit;}
 $cfg=ayooGoogleConfig();if(!ayooGoogleReady($cfg))throw new RuntimeException('Google sign-in is not configured. You can still use your rider email or mobile number.');
 if(!ayooGoogleRiderReady(ayooDb()))throw new RuntimeException('Google rider sign-in needs SQL patch 055. Please contact AYOO support.');
 $state='rider_'.bin2hex(random_bytes(32));$verifier=ayooGoogleB64(random_bytes(48));$nonce=bin2hex(random_bytes(32));
 $_SESSION['rider_google_oauth']=['state'=>$state,'verifier'=>$verifier,'nonce'=>$nonce,'expires'=>time()+600];unset($_SESSION['rider_google_registration']);
 $url='https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$cfg['client_id'],'redirect_uri'=>$cfg['redirect_uri'],'response_type'=>'code','scope'=>'openid email profile','state'=>$state,'nonce'=>$nonce,'code_challenge'=>ayooGoogleChallenge($verifier),'code_challenge_method'=>'S256','prompt'=>'select_account']);
 header('Referrer-Policy: no-referrer');header('Location: '.$url,true,303);exit;
}catch(Throwable $e){$_SESSION['rider_login_error']=$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Google sign-in could not start. Please try again.';header('Location: ./',true,303);exit;}
