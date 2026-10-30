<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_phase6_paymongo.php';
try{
 if(ayooEnvironmentIsTest())throw new RuntimeException('Production vendor payout job cannot run in TEST mode.');
 ayooP6Assert();$pdo=require dirname(__DIR__).'/config/database.php';$settings=ayooPhase1Settings($pdo);
 $local=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));$hour=max(0,min(23,(int)($settings['vendor_payout_cutoff_hour']??11)));
 foreach($pdo->query("SELECT id FROM ayoo_phase6_payout_batches WHERE party_type='vendor' AND status IN ('processing','dispatching') AND provider_transfer_id IS NOT NULL ORDER BY id LIMIT 500")->fetchAll(PDO::FETCH_COLUMN) as $batchId){try{ayooP6ReconcileVendorBatch($pdo,(int)$batchId);}catch(Throwable $e){error_log('[AYOO payout reconcile '.(int)$batchId.'] '.$e->getMessage());}}
 if((int)$local->format('G')<$hour){fwrite(STDOUT,json_encode(['status'=>'waiting','next_hour_pht'=>$hour]).PHP_EOL);exit(0);}
 $last=0;do{$q=$pdo->prepare("SELECT o.id FROM orders o LEFT JOIN ayoo_phase6_settlements s ON s.service='order' AND s.service_id=o.id AND s.party_type='vendor' WHERE o.id>? AND o.status='delivered' AND o.payment_status='paid' AND s.id IS NULL ORDER BY o.id LIMIT 500");$q->execute([$last]);$ids=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));foreach($ids as $id){$last=$id;try{ayooP6AccrueOrder($pdo,$id);}catch(Throwable $e){error_log('[AYOO payout accrual '.$id.'] '.$e->getMessage());}}}while(count($ids)===500);
 $after=0;do{$r=ayooP6Refresh($pdo,500,$after);$after=$r['last_id'];}while($r['processed']===500);
 if(($settings['vendor_settlement_enabled']??'1')!=='1'){fwrite(STDOUT,json_encode(['status'=>'queue_updated','automatic_payout'=>'disabled','reason'=>'vendor_settlements_disabled']).PHP_EOL);exit(0);}
 if(($settings['automatic_real_money_payout']??'0')!=='1'){fwrite(STDOUT,json_encode(['status'=>'queue_updated','automatic_payout'=>'disabled']).PHP_EOL);exit(0);}
 $date=$local->format('Ymd');$results=[];
 $vendors=$pdo->query("SELECT DISTINCT s.party_id FROM ayoo_phase6_settlements s JOIN ayoo_vendor_payout_accounts a ON a.vendor_id=s.party_id AND a.status='verified' WHERE s.party_type='vendor' AND s.status='eligible' AND s.eligible_at_utc<=UTC_TIMESTAMP(6) ORDER BY s.party_id")->fetchAll(PDO::FETCH_COLUMN);
 foreach($vendors as $vendor){$vendorId=(int)$vendor;$key='vendor-daily-'.$date.'-'.$vendorId;$q=$pdo->prepare("SELECT id,status FROM ayoo_phase6_payout_batches WHERE party_type='vendor' AND party_id=? AND request_key=?");$q->execute([$vendorId,$key]);if($q->fetch())continue;
  $q=$pdo->prepare("SELECT id FROM ayoo_phase6_settlements WHERE party_type='vendor' AND party_id=? AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6) ORDER BY id");$q->execute([$vendorId]);$settlementIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));if(!$settlementIds)continue;
  try{$batch=ayooP6RequestBatch($pdo,'vendor',$vendorId,$settlementIds,0,'admin',$key,'paymongo_live');$results[]=ayooP6DispatchVendorBatch($pdo,(int)$batch['id']);}catch(Throwable $e){$results[]=['vendor_id'=>$vendorId,'status'=>'held_or_retry','reason'=>mb_substr($e->getMessage(),0,180)];}
 }
 fwrite(STDOUT,json_encode(['status'=>'completed','date_pht'=>$date,'results'=>$results],JSON_UNESCAPED_SLASHES).PHP_EOL);
}catch(Throwable $e){fwrite(STDERR,'Daily LIVE vendor payout failed: '.mb_substr($e->getMessage(),0,500).PHP_EOL);exit(1);}
