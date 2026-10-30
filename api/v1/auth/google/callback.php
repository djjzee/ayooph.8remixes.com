<?php
declare(strict_types=1);
require __DIR__.'/_google.php';
// Rider web OAuth has its own session-bound state and role-specific enrollment.
if(str_starts_with((string)($_GET['state']??''),'rider_')){require dirname(__DIR__,4).'/rider/google_callback.php';exit;}
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
$state=(string)($_GET['state']??'');$channel='web';$pdo=ayooDb();
try{
 if(!preg_match('/^[a-f0-9]{64}$/',$state))throw new RuntimeException('Google sign-in request expired.');
 $pdo->beginTransaction();$st=$pdo->prepare("SELECT * FROM customer_google_flows WHERE state_hash=? FOR UPDATE");$st->execute([hash('sha256',$state)]);$flow=$st->fetch();if(!$flow)throw new RuntimeException('Google sign-in request expired.');$channel=$flow['channel'];if($flow['stage']!=='pending'||strtotime($flow['expires_at'].' UTC')<=time())throw new RuntimeException('Google sign-in request expired.');
 $pdo->prepare("UPDATE customer_google_flows SET stage='verifying' WHERE state_hash=?")->execute([$flow['state_hash']]);$pdo->commit();
 if(isset($_GET['error']))throw new RuntimeException('Google sign-in was cancelled.');$code=(string)($_GET['code']??'');if($code==='')throw new RuntimeException('Google sign-in was not completed.');$cfg=ayooGoogleConfig();if(!ayooGoogleReady($cfg))throw new RuntimeException('Google sign-in is not configured.');
 $result=ayooGoogleHttp('https://oauth2.googleapis.com/token',['client_id'=>$cfg['client_id'],'client_secret'=>$cfg['client_secret'],'redirect_uri'=>$cfg['redirect_uri'],'grant_type'=>'authorization_code','code'=>$code,'code_verifier'=>$flow['server_verifier']]);
 $profile=ayooGoogleVerifyIdToken((string)($result['id_token']??''),$cfg['client_id'],$flow['nonce']);
 $pdo->beginTransaction();$user=ayooGoogleFindCustomer($pdo,$profile);$handoff=bin2hex(random_bytes(32));
 $pdo->prepare("UPDATE customer_google_flows SET stage='verified',server_verifier='',nonce='',profile_json=?,user_id=?,handoff_hash=?,expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 MINUTE) WHERE state_hash=? AND stage='verifying'")->execute([json_encode($profile),$user?(int)$user['id']:null,hash('sha256',$handoff),$flow['state_hash']]);$pdo->commit();
 header('Content-Type: text/html; charset=utf-8');header('Location: '.($channel==='android'?'ayoo-customer://auth/google?code=':'/customer/login.php?google_code=').rawurlencode($handoff),true,302);exit;
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$message=($e instanceof RuntimeException&&!$e instanceof PDOException)?$e->getMessage():'Google sign-in could not be completed. Please try again.';header('Content-Type: text/html; charset=utf-8');header('Location: '.($channel==='android'?'ayoo-customer://auth/google?error=':'/customer/login.php?google_error=').rawurlencode($message),true,302);exit;}
