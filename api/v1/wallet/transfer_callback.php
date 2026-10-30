<?php
declare(strict_types=1);
require_once __DIR__.'/_common.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$reference=(string)($_GET['reference']??'');$token=(string)($_GET['token']??'');$cfg=ayooPaymongoSettings();
if($cfg['secret_key']===''||!hash_equals(hash_hmac('sha256',$reference,$cfg['secret_key']),$token))ayooJson(['success'=>false,'message'=>'Invalid callback.'],401);
try{
 $pdo=ayooDb();$st=$pdo->prepare('SELECT * FROM ayoo_wallet_withdrawals WHERE reference=?');$st->execute([$reference]);$w=$st->fetch();if(!$w)throw new RuntimeException('Unknown withdrawal.');
 // A callback is only a signal: query PayMongo for authoritative status.
 if(empty($w['transfer_id'])){
  $in=json_decode(file_get_contents('php://input')?:'',true);$resource=$in['data']['data']??$in['data']??$in;$tid=(string)($resource['id']??'');
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$tid))throw new RuntimeException('Transfer ID unavailable.');
  $json=ayooPaymongoApi('GET','/v2/transfers/'.rawurlencode($tid));$t=$json['data']['attributes']??$json['data']??[];
  if(($t['reference_number']??'')!==$reference||(int)($t['amount']??0)!==(int)$w['amount_cents'])throw new RuntimeException('Transfer reference mismatch.');
  $pdo->prepare("UPDATE ayoo_wallet_withdrawals SET transfer_id=?,status='pending' WHERE id=? AND status='dispatching' AND transfer_id IS NULL")->execute([$tid,(int)$w['id']]);
 }
 ayooWalletReconcileWithdrawal($pdo,(int)$w['id']);ayooJson(['success'=>true]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>'Transfer reconciliation failed.'],500);}
