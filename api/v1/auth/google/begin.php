<?php
declare(strict_types=1);
require __DIR__.'/_google.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$cfg=ayooGoogleConfig();if(!ayooGoogleReady($cfg))ayooJson(['success'=>false,'message'=>'Google sign-in is not available yet. Continue with email or phone.'],503);
$in=ayooInput();$channel=(string)($in['channel']??'android');$challenge=(string)($in['code_challenge']??'');
if($channel==='web'&&isset($in['code_verifier'])&&preg_match('/^[A-Za-z0-9._~-]{43,128}$/',(string)$in['code_verifier']))$challenge=ayooGoogleChallenge($in['code_verifier']);
if(!in_array($channel,['android','web'],true)||!preg_match('/^[A-Za-z0-9_-]{43}$/',$challenge))ayooJson(['success'=>false,'message'=>'Invalid Google sign-in request.'],422);
$state=bin2hex(random_bytes(32));$nonce=bin2hex(random_bytes(32));$serverVerifier=ayooGoogleB64(random_bytes(48));$pdo=ayooDb();
try{$pdo->prepare("INSERT INTO customer_google_flows(state_hash,channel,client_challenge,server_verifier,nonce,expires_at) VALUES(?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE))")->execute([hash('sha256',$state),$channel,$challenge,$serverVerifier,$nonce]);$pdo->exec('DELETE FROM customer_google_flows WHERE expires_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) LIMIT 100');}catch(Throwable $e){error_log('AYOO Google auth schema unavailable.');ayooJson(['success'=>false,'message'=>'Google sign-in is temporarily unavailable. Continue with email or phone.'],503);}
$url='https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$cfg['client_id'],'redirect_uri'=>$cfg['redirect_uri'],'response_type'=>'code','scope'=>'openid email profile','state'=>$state,'nonce'=>$nonce,'code_challenge'=>ayooGoogleChallenge($serverVerifier),'code_challenge_method'=>'S256','prompt'=>'select_account']);
ayooJson(['success'=>true,'data'=>['authorization_url'=>$url]]);
