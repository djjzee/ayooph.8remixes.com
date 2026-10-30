<?php
declare(strict_types=1);
/** TEST-only ledger for expected settlement liabilities, never actual funded wallets. */
require_once dirname(__DIR__,2).'/config/environment.php';
require_once __DIR__.'/_phase1_financial.php';
require_once __DIR__.'/_phase5_cod.php';
require_once __DIR__.'/_order_receipt.php';
require_once __DIR__.'/_wallet.php';
require_once __DIR__.'/_financial_mode.php';
function ayooP6Enabled():bool {
 if(ayooEnv('AYOO_PHASE6_ENABLED','0')!=='1')return false;
 if(!ayooPaymentIsTest())return ayooEnv('AYOO_PHASE6_LIVE_ENABLED','0')==='1';
 if(PHP_SAPI==='cli')return true;
 $local=in_array((string)($_SERVER['REMOTE_ADDR']??''),['127.0.0.1','::1'],true) && in_array(strtolower(explode(':',(string)($_SERVER['SERVER_NAME']??''))[0]),['localhost','127.0.0.1','ayoo.test'],true);
 return $local || ayooEnv('AYOO_PHASE6_REMOTE_TEST_ENABLED','0')==='1';
}
function ayooP6Assert():void {if(!ayooP6Enabled())throw new RuntimeException('AYOO settlement engine is disabled for this environment.');}
function ayooP6Php(int $c):string {return number_format($c/100,2,'.','');}
function ayooP6CheckBalanced(array $lines):void {
 $debits=0;$credits=0;
 foreach($lines as $line){if(count($line)!==3 || !is_string($line[0]) || !preg_match('/^[a-z0-9:_-]{2,100}$/D',$line[0]) || !is_int($line[1])||!is_int($line[2])||min($line[1],$line[2])<0||($line[1]>0)==($line[2]>0))throw new InvalidArgumentException('Invalid ledger line.');$debits+=$line[1];$credits+=$line[2];}
 if($debits!==$credits||$debits<=0)throw new LogicException('Ledger event is not balanced.');
}
/** Must be invoked inside a transaction. Immutable: event keys and journal entries are never edited. */
function ayooP6Post(PDO $pdo,string $key,string $type,array $lines,string $service,?int $serviceId,string $role,?int $actor,array $data=[]):bool {
 ayooP6Assert();if(!$pdo->inTransaction())throw new LogicException('Posting requires an active transaction.');
 ayooP6CheckBalanced($lines);
 $q=$pdo->prepare('INSERT IGNORE INTO ayoo_phase6_events(event_key,event_type,service,service_id,actor_role,actor_id,metadata_json,livemode) VALUES(?,?,?,?,?,?,?,?)');
 $q->execute([$key,$type,$service,$serviceId,$role,$actor,json_encode($data,JSON_THROW_ON_ERROR),ayooFinancialLivemode()]);
 if(!$q->rowCount())return false;
 $event=(int)$pdo->lastInsertId();$q=$pdo->prepare('INSERT INTO ayoo_phase6_ledger_lines(event_id,account_code,debit,credit) VALUES(?,?,?,?)');
 foreach($lines as [$code,$debit,$credit])$q->execute([$event,$code,ayooP6Php($debit),ayooP6Php($credit)]);
 return true;
}
/** Evaluate a confirmed order's payment source; no unverified COD is treated as cash. */
function ayooP6PaymentEligible(PDO $pdo,array $order):bool {
 if((string)$order['status']!=='delivered'||(string)$order['payment_status']==='refunded')return false;
 if(ayooOrderReceiptReady($pdo)){ $receipt=ayooOrderReceipt($pdo,(int)($order['order_id']??$order['id'])); if(($receipt['status']??'waiting')!=='received')return false; }
 if((string)$order['payment_method']!=='cod')return (string)$order['payment_status']==='paid';
 $q=$pdo->prepare("SELECT state,outstanding_amount FROM ayoo_phase5_cod_obligations WHERE service='order' AND service_id=?");$q->execute([(int)$order['id']]);$ob=$q->fetch(PDO::FETCH_ASSOC);
 return $ob && $ob['state']==='settled' && ayooP3Money((string)$ob['outstanding_amount'])===0;
}
/** A previous-day delivery first enters the next 11 AM Manila payout window. */
function ayooP6NextEligibleUtc(string $deliveredUtc,array $settings):string {
 $manila=new DateTimeZone('Asia/Manila');
 $utc=new DateTimeZone('UTC');
 $delivered=new DateTimeImmutable($deliveredUtc,$utc);
 $days=max(0,min(365,max((int)($settings['settlement_delay_days']??1),(int)($settings['vendor_dispute_hold_days']??1))));
 $hour=max(0,min(23,(int)($settings['vendor_payout_cutoff_hour']??11)));
 $local=$delivered->setTimezone($manila)->setTime(0,0,0);
 $cutoff=$local->modify('+'.max(1,$days).' days')->setTime($hour,0,0);
 if(($settings['payout_frequency']??'daily')==='weekly'){
  while($cutoff->format('N')!=='1')$cutoff=$cutoff->modify('+1 day');
 }
 return $cutoff->setTimezone($utc)->format('Y-m-d H:i:s.u');
}
/** Snapshot pending vendor earnings at physical handover without implying funding. */
function ayooP6RecordVendorHandoverPending(PDO $pdo,int $orderId,int $vendorId):void {
 ayooP6Assert();if(!$pdo->inTransaction())throw new LogicException('Handover snapshot requires a transaction.');
 $q=$pdo->prepare("INSERT IGNORE INTO ayoo_phase6_vendor_pending(order_id,vendor_id,order_reference,net_amount,livemode,financial_fingerprint) SELECT o.id,o.vendor_id,o.order_no,f.vendor_net,o.financial_livemode,f.financial_fingerprint FROM orders o JOIN ayoo_phase3_order_financials f ON f.order_id=o.id AND f.vendor_id=o.vendor_id WHERE o.id=? AND o.vendor_id=? AND o.financial_livemode=? AND o.status='picked_up'");
 $q->execute([$orderId,$vendorId,ayooFinancialLivemode()]);
}
/** From immutable Phase 3 snapshot only. Runs once per delivered order; replay is idempotent. */
function ayooP6AccrueOrder(PDO $pdo,int $orderId,int $actorId=0):array {
 require_once __DIR__.'/_smart_pabili.php';
 if(ayooSpIsOrder($pdo,$orderId)){
  if(!ayooSpOperationalOrder($pdo,$orderId))throw new RuntimeException('Isolated purchasing tests do not post settlement money.');
  $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
  try{$settled=ayooSpTrySettle($pdo,$orderId);if($own)$pdo->commit();return ['order_id'=>$orderId,'settled'=>$settled,'vendor_net'=>'0.00'];}
  catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 ayooP6Assert();if($orderId<1)throw new InvalidArgumentException('Invalid order.');
 $pdo->beginTransaction();
 try{
  $q=$pdo->prepare('SELECT id,order_no,vendor_id,rider_id,status,payment_method,payment_status,updated_at,financial_livemode FROM orders WHERE id=? FOR UPDATE');$q->execute([$orderId]);$o=$q->fetch(PDO::FETCH_ASSOC);
  if(!$o||$o['status']!=='delivered'||$o['payment_status']!=='paid'||(int)$o['financial_livemode']!==ayooFinancialLivemode())throw new RuntimeException('Only delivered paid orders from the active payment mode may accrue earnings.');
  if(ayooOrderReceiptReady($pdo)){ $receipt=ayooOrderReceipt($pdo,$orderId); if(($receipt['status']??'waiting')!=='received')throw new RuntimeException('Customer receipt confirmation is required before settlement accrual.'); }
  if($o['payment_method']==='cod'){
   $cod=$pdo->prepare("SELECT state,approved_amount,collected_at_utc FROM ayoo_phase5_cod_obligations WHERE service='order' AND service_id=? AND rider_id=? FOR UPDATE");$cod->execute([$orderId,(int)$o['rider_id']]);$ob=$cod->fetch(PDO::FETCH_ASSOC);
   if(!$ob||$ob['collected_at_utc']===null||!in_array($ob['state'],['collected','partial','settled'],true))throw new RuntimeException('Rider COD receipt confirmation is required before settlement accrual.');
  }
  $q=$pdo->prepare('SELECT * FROM ayoo_phase3_order_financials WHERE order_id=?');$q->execute([$orderId]);$f=$q->fetch(PDO::FETCH_ASSOC);
  if(!$f)throw new RuntimeException('Order has no Phase 3 immutable financial snapshot; send legacy order for manual finance review.');
  if((int)($f['vendor_id']??0)!==(int)$o['vendor_id'])throw new RuntimeException('Order owner no longer matches immutable vendor financial snapshot; manual review required.');
  $q=$pdo->prepare('SELECT amount FROM ayoo_phase2_operating_expenses WHERE order_id=?');$q->execute([$orderId]);$incentive=ayooP3Money((string)($q->fetchColumn()?:'0'));
  $gross=ayooP3Money((string)$f['merchandise_subtotal']);$vendorComm=ayooP3Money((string)$f['vendor_commission']);$vendorNet=ayooP3Money((string)$f['vendor_net']);
  $delivery=ayooP3Money((string)$f['delivery_fee']);$riderComm=ayooP3Money((string)$f['rider_commission']);$riderBase=ayooP3Money((string)$f['rider_base_earning']);$platform=ayooP3Money((string)$f['platform_fee']);
  $discount=ayooP3Money((string)$f['discount_amount']);$customer=ayooP3Money((string)$f['customer_total']);$revenue=ayooP3Money((string)$f['ayoo_gross_revenue']);
  if($gross!==$vendorNet+$vendorComm||$delivery!==$riderBase+$riderComm||$revenue!==$vendorComm+$riderComm+$platform||$customer+$discount!==$vendorNet+$riderBase+$revenue)throw new RuntimeException('Order snapshot does not reconcile (or includes unsupported tip); manual finance review required.');
  if($o['rider_id']===null&&$riderBase+$incentive>0)throw new RuntimeException('Missing assigned rider on delivery.');
  $delivered=$pdo->prepare("SELECT UNIX_TIMESTAMP(created_at) FROM order_status_history WHERE order_id=? AND status='delivered' ORDER BY id ASC LIMIT 1");
  $delivered->execute([$orderId]);$deliveredUnix=$delivered->fetchColumn();
  if($deliveredUnix===false || (int)$deliveredUnix<=0)throw new RuntimeException('No verified delivery status event; settlement requires manual historical review.');
  $settings=ayooPhase1Settings($pdo);$eligible=ayooP6NextEligibleUtc(gmdate('Y-m-d H:i:s',(int)$deliveredUnix),$settings);
  $hash=hash('sha256',json_encode([$f['financial_fingerprint'],$gross,$vendorComm,$vendorNet,$delivery,$riderComm,$riderBase,$platform,$discount,$customer,$revenue,$incentive,(int)$o['rider_id']],JSON_THROW_ON_ERROR));
  $prior=$pdo->prepare('SELECT party_type,party_id,snapshot_hash FROM ayoo_phase6_settlements WHERE service=\'order\' AND service_id=? FOR UPDATE');$prior->execute([$orderId]);foreach($prior->fetchAll(PDO::FETCH_ASSOC) as $old){if($old['snapshot_hash']!==$hash||($old['party_type']==='rider' && (int)$old['party_id']!==(int)$o['rider_id']))throw new RuntimeException('Historical settlement was already snapshotted to another rider or rate; investigate manually.');}
  $row=$pdo->prepare("INSERT IGNORE INTO ayoo_phase6_settlements(service,service_id,party_type,party_id,order_reference,gross_amount,commission_rate,commission_amount,incentive_amount,net_amount,eligible_at_utc,snapshot_hash,livemode) VALUES('order',?,?,?,?,?,?,?,?,?,?,?,?)");
  $row->execute([$orderId,'vendor',(int)$o['vendor_id'],(string)$o['order_no'],ayooP6Php($gross),(string)$f['vendor_commission_pct'],ayooP6Php($vendorComm),'0.00',ayooP6Php($vendorNet),$eligible,$hash,ayooFinancialLivemode()]);
  if($o['rider_id']!==null){$row->execute([$orderId,'rider',(int)$o['rider_id'],(string)$o['order_no'],ayooP6Php($delivery),(string)$f['rider_commission_pct'],ayooP6Php($riderComm),ayooP6Php($incentive),ayooP6Php($riderBase+$incentive),$eligible,$hash,ayooFinancialLivemode()]);}
  // Convert payable debits to credits below (receivable and expenses are debits).
  $lines=[['receivable:customer_order',$customer,0]];if($vendorNet>0)$lines[]=['liability:vendor',0,$vendorNet];
  if($riderBase+$incentive>0)$lines[]=['liability:rider',0,$riderBase+$incentive];
  if($revenue>0)$lines[]=['revenue:ayoo_gross',0,$revenue];
  if($discount>0)$lines[]=['expense:discount',$discount,0];
  if($incentive>0)$lines[]=['expense:pickup_incentive',$incentive,0];
  ayooP6Post($pdo,'p6:order:'.$orderId.':accrued','order_accrued',$lines,'order',$orderId,'admin',$actorId,['snapshot'=>$hash,'cod'=>$o['payment_method']==='cod']);
  if($o['rider_id']!==null && $riderBase+$incentive>0 && ayooWalletReady($pdo)){
   $allocation=ayooWalletCreditRiderSettlement($pdo,(int)$o['rider_id'],$riderBase+$incentive,'order',$orderId);
   $cashout=max(0,(int)($allocation['cashout']??0));
   $codOffset=max(0,(int)($allocation['cod_offset']??0));
   if($codOffset>0)ayooP6Post($pdo,'p6:order:'.$orderId.':rider-cod-offset','rider_cod_earnings_offset',[['liability:rider',$codOffset,0],['receivable:customer_order',0,$codOffset]],'order',$orderId,'system',null,['rider_id'=>(int)$o['rider_id'],'remittance_id'=>$allocation['remittance_id']??null]);
   $pdo->prepare("UPDATE ayoo_phase6_settlements SET net_amount=?,status=IF(?=0,'paid',status),hold_reason=IF(?=0,'Applied in full to collected COD',hold_reason) WHERE service='order' AND service_id=? AND party_type='rider' AND party_id=? AND status IN('pending','eligible','paid')")
       ->execute([ayooP6Php($cashout),$cashout,$cashout,$orderId,(int)$o['rider_id']]);
  }
  $pdo->commit();return ['order_id'=>$orderId,'order_no'=>$o['order_no'],'vendor_net'=>ayooP6Php($vendorNet),'rider_total'=>ayooP6Php($riderBase+$incentive),'gross_revenue'=>ayooP6Php($revenue),'pickup_expense'=>ayooP6Php($incentive)];
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
/** Transition pending -> eligible or held; NEVER undo an approved payout automatically. */
function ayooP6Refresh(PDO $pdo,int $limit=100,int $afterId=0):array {
 ayooP6Assert();$q=$pdo->prepare("SELECT s.id,s.service,s.service_id,s.eligible_at_utc,s.status,s.party_type,s.party_id,o.status order_status,o.payment_method,o.payment_status,o.id order_id FROM ayoo_phase6_settlements s JOIN orders o ON s.service='order' AND o.id=s.service_id WHERE s.status IN ('pending','eligible','held') AND s.id>? ORDER BY s.id LIMIT ".max(1,min(500,$limit)));$q->execute([$afterId]);$updated=0;$lastId=$afterId;$settings=ayooPhase1Settings($pdo);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $s){$lastId=(int)$s['id'];$hold=ayooP6HoldReason($pdo,$s);$rev=$pdo->prepare('SELECT id FROM ayoo_phase6_events WHERE event_key=?');$rev->execute(['p6:order:'.$s['service_id'].':reversal']);$reversed=(bool)$rev->fetchColumn();$good=!$reversed && ayooP6PaymentEligible($pdo,$s)&&strcmp(gmdate('Y-m-d H:i:s'),(string)$s['eligible_at_utc'])>=0;
  $status=($reversed||$hold!==null)?'held':((($s['party_type']??null)==='vendor' && ($settings['vendor_settlement_enabled']??'1')!=='1')?'held':($good?'eligible':(($s['order_status']!=='delivered'||$s['payment_status']==='refunded')?'held':'pending')));
  $pdo->prepare("UPDATE ayoo_phase6_settlements SET status=?,hold_reason=? WHERE id=? AND status IN ('pending','eligible','held')")->execute([$status,$status==='held'?($reversed?'Reversed journal, manual investigation':($hold??'Unpaid, disabled, cancelled, or refunded')):null,(int)$s['id']]);$updated++;
 }
 return ['processed'=>$updated,'last_id'=>$lastId];
}
function ayooP6Summary(PDO $pdo,string $party,int $id):array {
 ayooP6Assert();if(!in_array($party,['vendor','rider'],true)||$id<1)throw new InvalidArgumentException('Invalid party.');
 $q=$pdo->prepare("SELECT status,COALESCE(SUM(net_amount),0) php,COUNT(*) n FROM ayoo_phase6_settlements WHERE party_type=? AND party_id=? AND livemode=? GROUP BY status");$q->execute([$party,$id,ayooFinancialLivemode()]);$states=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $s)$states[$s['status']]=['amount'=>(string)$s['php'],'count'=>(int)$s['n']];
 $q=$pdo->prepare('SELECT id,reference,amount,status,payout_method,requested_at_utc,confirmed_at_utc FROM ayoo_phase6_payout_batches WHERE party_type=? AND party_id=? AND livemode=? ORDER BY id DESC LIMIT 40');$q->execute([$party,$id,ayooFinancialLivemode()]);
 return ['states'=>$states,'payout_history'=>$q->fetchAll(PDO::FETCH_ASSOC),'available_for_request'=>$states['eligible']['amount']??'0.00','funded_wallet_balance'=>'not_inferred_from_settlements','cod_exposure_not_offset'=>false,'earnings_auto_offset_enabled'=>true];
}
/** Risk holds do not zero out partner debts and must be investigated separately. */
function ayooP6HoldReason(PDO $pdo,array $settlement):?string {
 if(($settlement['party_type']??'')==='vendor'){
  $q=$pdo->prepare("SELECT COUNT(*) FROM ayoo_phase6_vendor_protection WHERE service='order' AND service_id=? AND status IN ('under_review','approved_unfunded')");$q->execute([(int)$settlement['service_id']]);
  if((int)$q->fetchColumn()>0)return 'Vendor protection claim unresolved/unfunded';
 }elseif(($settlement['party_type']??'')==='rider'){
  $q=$pdo->prepare("SELECT COUNT(*) FROM ayoo_phase5_cod_incidents WHERE rider_id=? AND status IN ('open','investigating')");$q->execute([(int)$settlement['party_id']]);
  if((int)$q->fetchColumn()>0)return 'Rider COD or fraud incident is under investigation';
 }
 return null;
}
/** Payment and ownership are rechecked before ANY reservation or approval. */
function ayooP6AssertPayable(PDO $pdo,array $settlement):void {
 if(($settlement['service']??'')!=='order')throw new RuntimeException('Other service types require manually verified financial snapshots before Phase 6 payout.');
 $q=$pdo->prepare('SELECT id,status,payment_method,payment_status,vendor_id,rider_id,financial_livemode FROM orders WHERE id=? FOR UPDATE');$q->execute([(int)$settlement['service_id']]);$order=$q->fetch(PDO::FETCH_ASSOC);
 if(!$order||(int)$order['financial_livemode']!==ayooFinancialLivemode()||!ayooP6PaymentEligible($pdo,$order))throw new RuntimeException('Order payment/COD remittance no longer qualifies for a payout.');
 if((string)($settlement['party_type']??'')==='vendor' && (int)$order['vendor_id']!==(int)$settlement['party_id'] || (string)($settlement['party_type']??'')==='rider' && (int)$order['rider_id']!==(int)$settlement['party_id'])throw new RuntimeException('Vendor/rider assignment changed; hold for investigation.');
 if(strcmp(gmdate('Y-m-d H:i:s'),(string)$settlement['eligible_at_utc'])<0)throw new RuntimeException('Configured settlement delay has not elapsed.');
 if($hold=ayooP6HoldReason($pdo,$settlement))throw new RuntimeException($hold);
 if($settlement['party_type']==='vendor' && (ayooPhase1Settings($pdo)['vendor_settlement_enabled']??'1')!=='1')throw new RuntimeException('Vendor settlements are disabled in System Settings.');
 $q=$pdo->prepare('SELECT id FROM ayoo_phase6_events WHERE event_key=?');$q->execute(['p6:order:'.$settlement['service_id'].':reversal']);if($q->fetchColumn())throw new RuntimeException('Order journal has been reversed.');
}
/** No submitted amount is trusted: sum locked eligible rows on server. */
function ayooP6RequestBatch(PDO $pdo,string $party,int $partyId,array $settlementIds,int $actorId,string $role,string $requestKey,string $method='manual_test'):array {
 ayooP6Assert();$dailySystem=$party==='vendor'&&$role==='admin'&&$actorId===0&&in_array($method,['manual_test','paymongo_live'],true)&&preg_match('/^vendor-daily-[0-9]{8}-'.preg_quote((string)$partyId,'/').'$/D',$requestKey);
 if(!in_array($party,['vendor','rider'],true)||!in_array($role,['vendor','rider','admin'],true)||!in_array($method,['manual_test','bank_test','ewallet_test','paymongo_live'],true)||$partyId<1||($actorId<1&&!$dailySystem)||!preg_match('/^[A-Za-z0-9_-]{8,100}$/D',$requestKey))throw new InvalidArgumentException('Invalid payout request.');
 if(($method==='paymongo_live')!==(!ayooPaymentIsTest()))throw new RuntimeException('Payout method does not match the active payment provider TEST/LIVE mode.');
 if($party==='vendor'&&$role==='vendor')throw new RuntimeException('Vendor earnings use the daily consolidated payout schedule.');
 $ids=array_values(array_unique(array_map('intval',$settlementIds)));sort($ids,SORT_NUMERIC);if(!$ids||count($ids)>5000||min($ids)<1)throw new InvalidArgumentException('Select eligible settlements.');
 $pdo->beginTransaction();try{
  if($party==='rider'&&$role==='rider'&&ayooP5Enabled()){
   $account=ayooP5LockAccount($pdo,$partyId);$cod=ayooP5Summary($pdo,$partyId,null,$account);
   $q=$pdo->prepare("SELECT COUNT(*) FROM ayoo_phase5_cod_obligations b JOIN orders o ON o.id=b.service_id WHERE b.rider_id=? AND b.service='order' AND o.status='delivered' AND b.state='reserved'");$q->execute([$partyId]);
   if($cod['cod_restricted']||ayooP5Money($cod['collected_cod_outstanding'])>0||ayooP5Money($cod['legacy_unreconciled_cod'])>0||ayooP5Money($cod['cod_reserve_gap'])>0||(int)$q->fetchColumn()>0)throw new RuntimeException('Settle collected COD and restore the COD allocation before rider cashout.');
  }
  $q=$pdo->prepare('SELECT id,reference,amount,status FROM ayoo_phase6_payout_batches WHERE party_type=? AND party_id=? AND request_key=? AND livemode=? FOR UPDATE');$q->execute([$party,$partyId,$requestKey,ayooFinancialLivemode()]);if($old=$q->fetch(PDO::FETCH_ASSOC)){
   // Same request key is safe to retry only with the SAME linked settlement set.
   $previous=$pdo->prepare('SELECT id FROM ayoo_phase6_settlements WHERE payout_batch_id=? ORDER BY id FOR UPDATE');
   $previous->execute([(int)$old['id']]);$existingIds=array_map('intval',$previous->fetchAll(PDO::FETCH_COLUMN));
   if($existingIds!==$ids)throw new RuntimeException('Request key was already used for a different payout selection.');
   $pdo->commit();return $old;
  }
  $in=implode(',',array_fill(0,count($ids),'?'));$q=$pdo->prepare("SELECT id,service,service_id,party_type,party_id,eligible_at_utc,net_amount,status FROM ayoo_phase6_settlements WHERE party_type=? AND party_id=? AND livemode=? AND id IN ($in) ORDER BY id FOR UPDATE");$q->execute([$party,$partyId,ayooFinancialLivemode(),...$ids]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
  if(count($rows)!==count($ids))throw new RuntimeException('Requested settlement is not owned by this account.');$total=0;foreach($rows as $r){if($r['status']!=='eligible')throw new RuntimeException('Settlement is not eligible or already reserved.');ayooP6AssertPayable($pdo,$r);$total+=ayooP3Money((string)$r['net_amount']);}
  $settings=ayooPhase1Settings($pdo);$min=ayooP3Money((string)($settings[$party==='vendor'?'vendor_min_payout_php':'rider_min_payout_php']??'0'));if($total<=0||$total<$min)throw new RuntimeException('Amount is below minimum eligible payout.');
  $ref=($method==='paymongo_live'?'P6-L-':'P6-T-').strtoupper(bin2hex(random_bytes(10)));$q=$pdo->prepare("INSERT INTO ayoo_phase6_payout_batches(reference,party_type,party_id,amount,payout_method,request_key,requested_by,requested_role,livemode) VALUES(?,?,?,?,?,?,?,?,?)");$q->execute([$ref,$party,$partyId,ayooP6Php($total),$method,$requestKey,$actorId,$role,ayooFinancialLivemode()]);$bid=(int)$pdo->lastInsertId();
  $q=$pdo->prepare("UPDATE ayoo_phase6_settlements SET status='in_process',payout_batch_id=? WHERE id=? AND status='eligible'");foreach($ids as $sid){$q->execute([$bid,$sid]);if($q->rowCount()!==1)throw new RuntimeException('Settlement reserved by another request.');}
  ayooP6Post($pdo,'p6:batch:'.$bid.':requested','payout_requested',[['memo:requests',$total,0],['memo:requests_clearing',0,$total]],'batch',$bid,$role,$actorId,['party'=>$party,'party_id'=>$partyId]);
  $pdo->commit();return ['id'=>$bid,'reference'=>$ref,'amount'=>ayooP6Php($total),'status'=>'requested'];
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function ayooP6ReviewBatch(PDO $pdo,int $batchId,int $adminId,string $decision,string $note,string $testReference=''):array {
 ayooP6Assert();if(!ayooPaymentIsTest())throw new RuntimeException('Simulated TEST payout review is unavailable while payment provider is LIVE.');if($adminId<1||$batchId<1||!in_array($decision,['approve','reject','confirm_test'],true)||strlen($note)<8||strlen($note)>500)throw new InvalidArgumentException('Review needs an authorized administrator and a reason.');
 $pdo->beginTransaction();try{
  $q=$pdo->prepare('SELECT * FROM ayoo_phase6_payout_batches WHERE id=? FOR UPDATE');$q->execute([$batchId]);$b=$q->fetch(PDO::FETCH_ASSOC);if(!$b)throw new RuntimeException('Payout batch not found.');
  if(in_array($decision,['approve','confirm_test'],true)){
    $pay=$pdo->prepare('SELECT service,service_id,party_type,party_id,eligible_at_utc FROM ayoo_phase6_settlements WHERE payout_batch_id=? FOR UPDATE');$pay->execute([$batchId]);$items=$pay->fetchAll(PDO::FETCH_ASSOC);if(!$items)throw new RuntimeException('Payout batch has no linked settlement entries.');foreach($items as $item)ayooP6AssertPayable($pdo,$item);
  }
  if($decision==='approve'||$decision==='reject'){
   if($b['status']!=='requested')throw new RuntimeException('Only requested batches may be reviewed.');
   $new=$decision==='approve'?'approved':'rejected';$pdo->prepare('UPDATE ayoo_phase6_payout_batches SET status=?,approved_by=?,review_note=?,approved_at_utc=UTC_TIMESTAMP(6) WHERE id=?')->execute([$new,$adminId,$note,$batchId]);
   $pdo->prepare('UPDATE ayoo_phase6_settlements SET status=?,payout_batch_id=? WHERE payout_batch_id=?')->execute([$new==='rejected'?'eligible':'approved',$new==='rejected'?null:$batchId,$batchId]);
  }else{
   if($b['status']!=='approved'||(int)$b['approved_by']===$adminId)throw new RuntimeException('TEST confirmation requires an independently approved batch and different finance actor.');
   if(!preg_match('/^TEST-[A-Za-z0-9_-]{6,110}$/D',$testReference))throw new RuntimeException('Use a unique TEST reference, not an actual bank/payment reference.');
   $new='test_confirmed';$pdo->prepare('UPDATE ayoo_phase6_payout_batches SET status=?,confirmed_by=?,verified_test_reference=?,review_note=?,confirmed_at_utc=UTC_TIMESTAMP(6) WHERE id=?')->execute([$new,$adminId,$testReference,$note,$batchId]);
   $pdo->prepare("UPDATE ayoo_phase6_settlements SET status='test_confirmed' WHERE payout_batch_id=? AND status='approved'")->execute([$batchId]);
   $amount=ayooP3Money((string)$b['amount']);$liability=$b['party_type']==='vendor'?'liability:vendor':'liability:rider';
   // Simulated clearing only, NOT bank cash. It cannot be confused with provider settlement.
   ayooP6Post($pdo,'p6:batch:'.$batchId.':test_confirmed','payout_test_confirmed',[[$liability,$amount,0],['clearing:simulated_disbursement',0,$amount]],'batch',$batchId,'admin',$adminId,['test_reference'=>$testReference,'NO_REAL_FUNDS'=>true]);
  }
  $amount=ayooP3Money((string)$b['amount']);if($decision!=='confirm_test')ayooP6Post($pdo,'p6:batch:'.$batchId.':'.$decision,'payout_'.$decision,[['memo:review',$amount,0],['memo:review_clearing',0,$amount]],'batch',$batchId,'admin',$adminId,['note'=>$note]);
  $pdo->commit();return ['id'=>$batchId,'status'=>$new];
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Administrative accounting reversal only. NEVER starts a payment provider refund. */
function ayooP6ReverseOrder(PDO $pdo,int $orderId,int $adminId,string $reason):void {
 ayooP6Assert();if($orderId<1||$adminId<1||strlen(trim($reason))<10)throw new InvalidArgumentException('Order and detailed reversal reason required.');
 $pdo->beginTransaction();try{
  $q=$pdo->prepare('SELECT id FROM orders WHERE id=? FOR UPDATE');$q->execute([$orderId]);if(!$q->fetchColumn())throw new RuntimeException('Order not found.');
  $q=$pdo->prepare("SELECT status FROM ayoo_phase6_settlements WHERE service='order' AND service_id=? FOR UPDATE");$q->execute([$orderId]);$states=$q->fetchAll(PDO::FETCH_COLUMN);
  if(!$states)throw new RuntimeException('Order has no accrued Phase 6 settlement.');
  foreach($states as $status)if(in_array($status,['in_process','approved','test_confirmed'],true))throw new RuntimeException('Payout reserved/approved/confirmed. Manual finance dispute resolution required.');
  $q=$pdo->prepare('SELECT id FROM ayoo_phase6_events WHERE event_key=?');$q->execute(['p6:order:'.$orderId.':accrued']);$event=(int)$q->fetchColumn();if(!$event)throw new RuntimeException('Accrual event missing.');
  $q=$pdo->prepare('SELECT account_code,debit,credit FROM ayoo_phase6_ledger_lines WHERE event_id=? ORDER BY id');$q->execute([$event]);$lines=[];
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $line)$lines[]=[$line['account_code'],ayooP3Money((string)$line['credit']),ayooP3Money((string)$line['debit'])];
  if(!ayooP6Post($pdo,'p6:order:'.$orderId.':reversal','order_reversed',$lines,'order',$orderId,'admin',$adminId,['reason'=>$reason]))throw new RuntimeException('Order was already reversed.');
  $pdo->prepare("UPDATE ayoo_phase6_settlements SET status='held',hold_reason=? WHERE service='order' AND service_id=?")->execute([mb_substr($reason,0,255),$orderId]);
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
