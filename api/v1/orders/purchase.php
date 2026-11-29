<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';require_once dirname(__DIR__).'/_smart_pabili_shopping.php';
$pdo=ayooDb();$user=ayooAuthUser($pdo);if($user['role']!=='rider')ayooJson(['success'=>false,'message'=>'Assigned rider required.'],403);
$method=$_SERVER['REQUEST_METHOD']??'';if(!in_array($method,['GET','POST'],true))ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$in=$method==='POST'?ayooInput():$_GET;$id=(int)($in['order_id']??0);$actor=(int)$user['id'];
try{
 if(!ayooSpV3Ready($pdo))throw new RuntimeException('Secure Model 2 migration is not installed.');
 if(!ayooSpV3Simulator($pdo)&&($_SERVER['HTTPS']??'')!=='on'&&(int)($_SERVER['SERVER_PORT']??0)!==443)throw new RuntimeException('Secure HTTPS connection required.');
 $pdo->beginTransaction();$q=$pdo->prepare("SELECT o.* FROM orders o JOIN riders r ON r.id=o.rider_id JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=? AND r.user_id=? AND o.financial_livemode=? AND s.execution_mode='secure_v3' FOR UPDATE");$q->execute([$id,$actor,ayooFinancialLivemode()]);$order=$q->fetch(PDO::FETCH_ASSOC);if(!$order)throw new RuntimeException('Order not found.');
 $action=(string)($in['action']??'status');$data=[];$device=(string)($in['device_hash']??'');
 if($method==='GET'||in_array($action,['status','refresh'],true))$data=ayooSpV3Payload($pdo,$id,'rider');
 elseif($action==='inspect_qr')$data=ayooSpV3InspectQr($pdo,$id,$actor,$device,(string)($in['qr_string']??''));
 elseif($action==='authorize')$data=ayooSpV3Authorize($pdo,$id,$actor,$device,(string)($in['qr_string']??''),!empty($in['merchant_confirmed']));
 elseif($action==='confirm')$data=ayooSpV3Confirm($pdo,$id,$actor,$device,(string)($in['authorization_id']??''),(string)($in['authorization_token']??''));
 elseif($action==='proof_challenge')$data=ayooSpV3ProofChallenge($pdo,$id,$actor,$device,(string)($in['kind']??''));
 elseif($action==='proof_upload')$data=ayooSpV3Upload($pdo,$id,$actor,$device,$in);
 elseif($action==='purchase_float'){ayooSpRequireRequestKey($in);$data=ayooSpV2UseFloat($pdo,$order,$actor,(string)$in['request_key']);}
 elseif($action==='rider_ewallet_paid'){ayooSpRequireRequestKey($in);if(!in_array($in['provider']??'', ['gcash','maya'],true))throw new RuntimeException('Select a valid personal e-wallet.');$data=ayooSpCashDeclare($pdo,$id,$actor,$device,(string)$in['request_key'],(string)($in['provider']??''),(string)($in['payment_reference']??''));}
 elseif($action==='rider_cash_paid'){ayooSpRequireRequestKey($in);$data=ayooSpCashDeclare($pdo,$id,$actor,$device,(string)$in['request_key']);}
 elseif($action==='incident')$data=['incident_id'=>ayooSpV3Incident($pdo,$id,$actor,(string)($in['kind']??'purchase_problem'),(string)($in['note']??'Rider requests controlled review.'))];
 else throw new RuntimeException('Unknown purchase action.');
 $pdo->commit();
 if($method==='POST'&&($action==='refresh'||($action==='confirm'&&(ayooSpSandboxOrder($pdo,$id)||ayooSpCatalogTestOrder($pdo,$id))))&&(ayooSpV3Simulator($pdo)||ayooSpSandboxOrder($pdo,$id)||ayooSpCatalogTestOrder($pdo,$id))){
  $q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1');$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if($a){if($a['status']==='queued')ayooSpV3Work($pdo,(int)$a['id']);else{try{$r=ayooSpV3ProviderPoll($pdo,$a);$pdo->beginTransaction();ayooSpV3Result($pdo,(int)$a['id'],$r);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();}}}
  $data=ayooSpV3Payload($pdo,$id,'rider');
 }
 ayooJson(['success'=>true,'data'=>$data]);
}catch(Throwable $e){
 if($pdo->inTransaction())$pdo->rollBack();$business=$e instanceof RuntimeException&&!($e instanceof PDOException);
 if(ayooSpV3Ready($pdo))try{$pdo->prepare('INSERT INTO ayoo_sp_v3_risk_events(order_id,actor_id,rule_key,severity,details_json) VALUES(?,?,?,?,?)')->execute([$id?:null,$actor,mb_substr(explode(':',$business?$e->getMessage():'internal_error')[0],0,64),'review',json_encode(['action'=>$in['action']??'status'],JSON_THROW_ON_ERROR)]);}catch(Throwable $ignored){}
 if(!$business)error_log('[AYOO secure purchase] '.$e->getMessage());ayooJson(['success'=>false,'message'=>$business?$e->getMessage():'Purchase is held for safe review.'],409);
}
