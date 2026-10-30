<?php
declare(strict_types=1);
/** Prepares one consolidated TEST payout request per vendor/day. Never dispatches funds. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_phase6_settlement.php';
try{
 ayooP6Assert();
 $pdo=require dirname(__DIR__).'/config/database.php';
 $settings=ayooPhase1Settings($pdo);
 if(($settings['payout_frequency']??'daily')!=='daily'||($settings['vendor_settlement_enabled']??'1')!=='1'){
  fwrite(STDOUT,json_encode(['status'=>'skipped','reason'=>'Daily vendor settlement disabled']).PHP_EOL);exit(0);
 }
 $local=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));
 $hour=max(0,min(23,(int)($settings['vendor_payout_cutoff_hour']??11)));
 if((int)$local->format('G')<$hour){fwrite(STDOUT,json_encode(['status'=>'waiting','next_hour_pht'=>$hour]).PHP_EOL);exit(0);}
 // A delayed run catches up safely, including confirmations made from LAN clients.
 $lastOrder=0;
 do{
  $missing=$pdo->prepare("SELECT o.id FROM orders o JOIN ayoo_phase3_order_financials f ON f.order_id=o.id LEFT JOIN ayoo_phase6_settlements s ON s.service='order' AND s.service_id=o.id AND s.party_type='vendor' WHERE o.id>? AND o.status='delivered' AND o.payment_status='paid' AND s.id IS NULL ORDER BY o.id LIMIT 500");
  $missing->execute([$lastOrder]);$orderIds=array_map('intval',$missing->fetchAll(PDO::FETCH_COLUMN));
  foreach($orderIds as $id){$lastOrder=$id;try{ayooP6AccrueOrder($pdo,$id);}catch(Throwable $e){error_log('[AYOO daily accrual '.$id.'] '.$e->getMessage());}}
 }while(count($orderIds)===500);
 $after=0;do{$refresh=ayooP6Refresh($pdo,500,$after);$after=$refresh['last_id'];}while($refresh['processed']===500);
 $date=$local->format('Ymd');$results=[];
 $vendors=$pdo->query("SELECT DISTINCT party_id FROM ayoo_phase6_settlements WHERE party_type='vendor' AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6) ORDER BY party_id")->fetchAll(PDO::FETCH_COLUMN);
 foreach($vendors as $vendor){
  $vendorId=(int)$vendor;$key='vendor-daily-'.$date.'-'.$vendorId;
  $old=$pdo->prepare("SELECT id FROM ayoo_phase6_payout_batches WHERE party_type='vendor' AND party_id=? AND request_key=?");$old->execute([$vendorId,$key]);
  if($old->fetchColumn())continue;
  $q=$pdo->prepare("SELECT id FROM ayoo_phase6_settlements WHERE party_type='vendor' AND party_id=? AND status='eligible' AND eligible_at_utc<=UTC_TIMESTAMP(6) ORDER BY id");$q->execute([$vendorId]);$ids=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
  if(!$ids)continue;
  try{$results[]=ayooP6RequestBatch($pdo,'vendor',$vendorId,$ids,0,'admin',$key,'manual_test');}
  catch(Throwable $e){$results[]=['vendor_id'=>$vendorId,'status'=>'held_or_retry','reason'=>mb_substr($e->getMessage(),0,180)];}
 }
 fwrite(STDOUT,json_encode(['status'=>'test_batches_prepared','date_pht'=>$date,'results'=>$results],JSON_UNESCAPED_SLASHES).PHP_EOL);
}catch(Throwable $e){fwrite(STDERR,'Daily TEST vendor payout failed: '.mb_substr($e->getMessage(),0,500).PHP_EOL);exit(1);}
