<?php
declare(strict_types=1);
require_once __DIR__.'/_paymongo.php';require_once dirname(__DIR__,2).'/_smart_pabili.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false],405);
$raw=file_get_contents('php://input')?:'';if(strlen($raw)>1000000)ayooJson(['success'=>false],413);$payload=json_decode($raw,true);$envelope=$payload['data']??$payload;$attrs=$envelope['attributes']??[];$live=$attrs['livemode']??null;
if(!is_bool($live)||$live!==(ayooFinancialLivemode()===1))ayooJson(['success'=>false],403);
$cfg=ayooPaymongoWebhookSettings('outgoing',$live);$signature=(string)($_SERVER['HTTP_PAYMONGO_SIGNATURE']??'');if(!ayooPaymongoVerifySignature($raw,$signature,$cfg))ayooJson(['success'=>false],401);
$event=(string)($envelope['id']??'');$type=(string)($attrs['type']??'');if(!preg_match('/^[A-Za-z0-9_-]{5,120}$/D',$event)||!in_array($type,['qr.paid','qr.expired','transfer.outward.successful','transfer.outward.failed'],true))ayooJson(['success'=>true,'ignored'=>true]);
$pdo=ayooDb();if(!ayooSpV3Ready($pdo))ayooJson(['success'=>true,'ignored'=>true]);
$resource=$attrs['data']??[];$r=$resource['attributes']??$resource;$meta=$r['metadata']??[];if(!is_array($meta))$meta=[];
$qrId=(string)($resource['id']??$r['id']??'');$transferId=(string)($meta['transfer_id']??$r['transfer_id']??'');
$reference=(string)($meta['reference_number']??$r['reference_number']??'');
// Match the exact PayMongo QR ID or transfer ID first. The event is only a
// wake-up; the worker still GETs the QR and transfer before ledger settlement.
$clauses=[];$params=[];
if(preg_match('/^qr_[A-Za-z0-9_-]{6,120}$/D',$qrId)){$clauses[]='provider_qr_id=?';$params[]=$qrId;}
if(preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$transferId)){$clauses[]='provider_id=?';$params[]=$transferId;}
if(preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',(string)($resource['id']??''))){$clauses[]='provider_id=?';$params[]=(string)$resource['id'];}
if(preg_match('/^AYM2[A-F0-9]{20}$/D',$reference)){$clauses[]='reference_number=?';$params[]=$reference;}
if(!$clauses)ayooJson(['success'=>true,'ignored'=>true]);
$q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_attempts WHERE livemode=? AND simulated=0 AND sandbox=0 AND ('.implode(' OR ',$clauses).') ORDER BY id DESC LIMIT 2');
$q->execute(array_merge([$live?1:0],$params));$matches=$q->fetchAll(PDO::FETCH_ASSOC);
if(count($matches)!==1)ayooJson(['success'=>true,'ignored'=>true]);$a=$matches[0];
if(preg_match('/^qr_[A-Za-z0-9_-]{6,120}$/D',$qrId)&&empty($a['provider_qr_id'])){$pdo->prepare("UPDATE ayoo_sp_v3_attempts SET provider_qr_id=?,provider_status='pending' WHERE id=? AND status IN('submitting','pending','unknown_status')")->execute([$qrId,(int)$a['id']]);$a['provider_qr_id']=$qrId;}
if(preg_match('/^tr_[A-Za-z0-9_-]{6,120}$/D',$transferId)&&empty($a['provider_id'])){$pdo->prepare("UPDATE ayoo_sp_v3_attempts SET provider_id=?,provider_status='pending' WHERE id=? AND status IN('submitting','pending','unknown_status')")->execute([$transferId,(int)$a['id']]);$a['provider_id']=$transferId;}
$insert=$pdo->prepare('INSERT IGNORE INTO ayoo_sp_v3_webhooks(event_id,attempt_id,payload_hash) VALUES(?,?,?)');$insert->execute([$event,(int)$a['id'],hash('sha256',$raw)]);
if($insert->rowCount()<1)ayooJson(['success'=>true,'duplicate'=>true]);
try{$result=ayooSpV3ProviderPoll($pdo,$a);$pdo->beginTransaction();ayooSpV3Result($pdo,(int)$a['id'],$result);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();}
ayooJson(['success'=>true,'status'=>'reconciliation_scheduled'],202);
