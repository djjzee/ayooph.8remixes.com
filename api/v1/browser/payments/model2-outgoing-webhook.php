<?php
declare(strict_types=1);
require_once __DIR__.'/_paymongo.php';require_once dirname(__DIR__,2).'/_smart_pabili.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false],405);
$raw=file_get_contents('php://input')?:'';if(strlen($raw)>1000000)ayooJson(['success'=>false],413);$payload=json_decode($raw,true);$envelope=$payload['data']??$payload;$attrs=$envelope['attributes']??[];$live=$attrs['livemode']??null;
if(!is_bool($live)||$live!==(ayooFinancialLivemode()===1))ayooJson(['success'=>false],403);
$cfg=ayooPaymongoWebhookSettings('outgoing',$live);$signature=(string)($_SERVER['HTTP_PAYMONGO_SIGNATURE']??'');if(!ayooPaymongoVerifySignature($raw,$signature,$cfg))ayooJson(['success'=>false],401);
$event=(string)($envelope['id']??'');$type=(string)($attrs['type']??'');if(!preg_match('/^[A-Za-z0-9_-]{5,120}$/D',$event)||!in_array($type,['qr.paid','qr.expired','transfer.outward.successful','transfer.outward.failed'],true))ayooJson(['success'=>true,'ignored'=>true]);
$pdo=ayooDb();if(!ayooSpV3Ready($pdo))ayooJson(['success'=>true,'ignored'=>true]);$resource=$attrs['data']??[];$r=$resource['attributes']??$resource;$reference=(string)($r['reference_number']??'');
// Signature is necessary but not sufficient. Inbound checkout events never post
// outgoing money. The callback is only a wake-up for authoritative provider polling.
$q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_attempts WHERE reference_number=? AND livemode=? AND simulated=0');$q->execute([$reference,$live?1:0]);$a=$q->fetch(PDO::FETCH_ASSOC);
if(!$a&&ayooSpSandboxReady($pdo)){
 $ids=ayooSpSandboxIdentifiers(['data'=>$resource]);
 if($ids['transfer']||$ids['qr']){$q=$pdo->prepare('SELECT * FROM ayoo_sp_v3_attempts WHERE sandbox=1 AND livemode=0 AND simulated=0 AND (provider_transfer_id=? OR sandbox_qr_id=?)');$q->execute([$ids['transfer'],$ids['qr']]);$matches=$q->fetchAll(PDO::FETCH_ASSOC);if(count($matches)===1&&!$live)$a=$matches[0];}
}
if(!$a)ayooJson(['success'=>true,'ignored'=>true]);
$pdo->prepare('INSERT IGNORE INTO ayoo_sp_v3_webhooks(event_id,attempt_id,payload_hash) VALUES(?,?,?)')->execute([$event,(int)$a['id'],hash('sha256',$raw)]);
try{$result=ayooSpV3ProviderPoll($pdo,$a);$pdo->beginTransaction();ayooSpV3Result($pdo,(int)$a['id'],$result);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();}
ayooJson(['success'=>true,'status'=>'reconciliation_scheduled'],202);
