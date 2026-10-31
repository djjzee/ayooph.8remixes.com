<?php
declare(strict_types=1);
/** COD credit exposure, customer collection and verified remittance ledger. */
require_once __DIR__.'/_phase1_financial.php';
require_once __DIR__.'/_cod_allocation_policy.php';
function ayooP5Enabled():bool{return (ayooEnvironmentIsTest() && ayooEnv('AYOO_PHASE5_COD_ENABLED','1')==='1')||(function_exists('ayooDb')&&ayooCodCreditMode(ayooDb()));}
function ayooP5Money(mixed $value):int {return ayooP3Money((string)$value);}
function ayooP5Php(int $c):string{return number_format($c/100,2,'.','');}
function ayooP5Settings(PDO $pdo):array {$s=ayooPhase1Settings($pdo);$p=ayooCodCreditPolicy($pdo);if(($p['allocation_mode']??'')==='credit_limit')$s['rider_cod_limit']=$p['default_limit'];return $s;}
function ayooP5Audit(PDO $pdo,int $riderId,string $event,?int $obligationId,?int $remittanceId,string $role,?int $actor,array $data=[]):void {
 $pdo->prepare('INSERT INTO ayoo_phase5_cod_audit(rider_id,obligation_id,remittance_id,actor_role,actor_user_id,action,payload_json) VALUES(?,?,?,?,?,?,?)')
     ->execute([$riderId,$obligationId,$remittanceId,$role,$actor,$event,json_encode($data,JSON_THROW_ON_ERROR)]);
}
/** Called inside caller's transaction. Locks the same rider account row used by every accepting endpoint. */
function ayooP5LockAccount(PDO $pdo,int $riderId):array {
 if(!$pdo->inTransaction())throw new LogicException('COD account mutation requires a transaction.');
 $pdo->prepare('INSERT IGNORE INTO ayoo_phase5_rider_cod_accounts(rider_id) VALUES(?)')->execute([$riderId]);
 $q=$pdo->prepare('SELECT * FROM ayoo_phase5_rider_cod_accounts WHERE rider_id=? FOR UPDATE');$q->execute([$riderId]);
 $row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new RuntimeException('Rider COD account is unavailable.');return $row;
}
function ayooP5LimitCents(array $settings,array $account):int {
 return ayooP5Money($account['limit_override']!==null?$account['limit_override']:($settings['rider_cod_limit']??'2000'));
}
/** Normal rider approval is sufficient; genuine manual Finance restrictions stay intact. */
function ayooP5ApproveCodAccount(PDO $pdo,int $riderId):void {
 $pdo->prepare('INSERT IGNORE INTO ayoo_phase5_rider_cod_accounts(rider_id) VALUES(?)')->execute([$riderId]);
 $pdo->prepare("UPDATE ayoo_phase5_rider_cod_accounts SET manual_restricted=0,restriction_reason=NULL,restricted_by=NULL,restricted_at_utc=NULL WHERE rider_id=? AND restriction_reason='COD disabled after initial approval; separate Admin activation required.'")->execute([$riderId]);
}
function ayooP5Summary(PDO $pdo,int $riderId,?array $settings=null,?array $account=null):array {
 $settings??=ayooP5Settings($pdo);
 if($account===null){$q=$pdo->prepare('SELECT * FROM ayoo_phase5_rider_cod_accounts WHERE rider_id=?');$q->execute([$riderId]);$account=$q->fetch(PDO::FETCH_ASSOC)?:['limit_override'=>null,'manual_restricted'=>0,'restriction_reason'=>null];}
 $limit=ayooP5LimitCents($settings,$account);
 $q=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN state NOT IN ('released','settled') THEN outstanding_amount ELSE 0 END),0) exposure,COALESCE(SUM(CASE WHEN collected_at_utc IS NULL AND state='reserved' THEN outstanding_amount ELSE 0 END),0) reserved,COALESCE(SUM(CASE WHEN collected_at_utc IS NOT NULL AND state NOT IN ('released','settled') THEN outstanding_amount ELSE 0 END),0) collected,COALESCE(SUM(CASE WHEN collected_at_utc IS NOT NULL AND due_at_utc<UTC_TIMESTAMP(6) AND outstanding_amount>0 THEN outstanding_amount ELSE 0 END),0) overdue,MIN(CASE WHEN collected_at_utc IS NOT NULL AND outstanding_amount>0 THEN due_at_utc ELSE NULL END) next_due,MIN(CASE WHEN collected_at_utc IS NOT NULL AND outstanding_amount>0 THEN collected_at_utc ELSE NULL END) oldest_collection FROM ayoo_phase5_cod_obligations WHERE rider_id=?");
 $q->execute([$riderId]);$row=$q->fetch(PDO::FETCH_ASSOC)?:[];
 $q=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND status='pending'");$q->execute([$riderId]);$pending=ayooP5Money($q->fetchColumn()?:'0');
 $q=$pdo->prepare("SELECT COUNT(*) FROM ayoo_phase5_cod_incidents WHERE rider_id=? AND status IN('open','investigating')");$q->execute([$riderId]);$incidents=(int)$q->fetchColumn();
 // Unmigrated historical COD remains part of the rider's exposure and reduces
 // available capacity. It must not become phantom capacity, but it also must
 // not hard-lock an otherwise eligible rider when the configured limit covers
 // both the legacy balance and the new booking.
 $legacyQ=$pdo->prepare("SELECT COALESCE(SUM(x.amount),0) FROM (
   SELECT o.total amount FROM orders o LEFT JOIN ayoo_phase5_cod_obligations b ON b.service='order' AND b.service_id=o.id WHERE o.rider_id=? AND o.payment_method='cod' AND o.status IN('rider_assigned','picked_up','on_the_way','delivered') AND b.id IS NULL
   UNION ALL SELECT p.total FROM pabili_requests p LEFT JOIN ayoo_phase5_cod_obligations b ON b.service='pabili' AND b.service_id=p.id WHERE p.rider_id=? AND p.payment_method='cod' AND p.status IN('rider_assigned','arrived_at_shop','purchased','on_the_way','delivered') AND b.id IS NULL
   UNION ALL SELECT ph.total FROM pharmacy_requests ph LEFT JOIN ayoo_phase5_cod_obligations b ON b.service='pharmacy' AND b.service_id=ph.id WHERE ph.rider_id=? AND ph.payment_method='cod' AND ph.status IN('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way','delivered') AND b.id IS NULL
 ) x");$legacyQ->execute([$riderId,$riderId,$riderId]);$legacyGross=ayooP5Money($legacyQ->fetchColumn()?:'0');
 $legacyQ=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM rider_cod_remittances WHERE rider_id=? AND status='confirmed'");$legacyQ->execute([$riderId]);$legacyPaid=ayooP5Money($legacyQ->fetchColumn()?:'0');
 $legacyOutstanding=max(0,$legacyGross-$legacyPaid);
 $exposure=ayooP5Money($row['exposure']??'0')+$legacyOutstanding;$collected=ayooP5Money($row['collected']??'0');$overdue=ayooP5Money($row['overdue']??'0');
 // A missing reserve row is not funded capacity; never infer cash from a limit.
 $funded=0;
 try{if($pdo->query("SHOW TABLES LIKE 'ayoo_wallet_accounts'")->fetchColumn()){$q=$pdo->prepare("SELECT balance_cents FROM ayoo_wallet_accounts WHERE account_key=?");$q->execute(['rider-cod-reserve:'.$riderId]);$saved=$q->fetchColumn();if($saved!==false)$funded=max(0,(int)$saved);}}catch(Throwable $ignored){}
 $credit=ayooCodCreditMode($pdo);$base=$credit?$limit:min($limit,$funded);
 $manual=(int)($account['manual_restricted']??0)===1&&!($credit&&ayooCodLegacyActivationBlock($account['restriction_reason']??null));
 $legacyRestricted=!$credit&&$legacyOutstanding>0;
 $restricted=$manual || $legacyRestricted || ($incidents>0 && ($settings['cod_auto_restrict']??'1')==='1') || ($overdue>0 && ($settings['cod_auto_restrict']??'1')==='1' && ($settings['block_overdue_cod']??'1')==='1');
 return ['allocation_mode'=>$credit?'credit_limit':'funded_reserve','cod_limit'=>ayooP5Php($limit),'funded_cod_reserve'=>ayooP5Php(min($limit,$funded)),'cod_reserve_gap'=>ayooP5Php($credit?0:max(0,$limit-$funded)),'active_cod_exposure'=>ayooP5Php($exposure),'reserved_cod_exposure'=>ayooP5Php(ayooP5Money($row['reserved']??'0')),'collected_cod_outstanding'=>ayooP5Php($collected),'available_cod_capacity'=>ayooP5Php(max(0,$base-$exposure)),'overdue_amount'=>ayooP5Php($overdue),'pending_remittances'=>ayooP5Php($pending),'requestable_remittance'=>ayooP5Php(max(0,$collected-$pending)),'next_due_utc'=>$row['next_due']??null,'oldest_collection_utc'=>$row['oldest_collection']??null,'cod_restricted'=>$restricted,'restriction_reason'=>$manual?(string)($account['restriction_reason']?:'Manual COD restriction'):($legacyRestricted?'Previous COD needs reconciliation':($incidents>0?'Financial incident under review':($overdue>0?'Overdue COD remittance':null))),'legacy_unreconciled_cod'=>ayooP5Php($legacyOutstanding),'incident_count'=>$incidents,'near_limit'=>$limit>0 && $exposure*100 >= $base*max(0,min(100,(int)($settings['cod_warning_threshold_pct']??80)))];
}
/** Read-only offer validation; only Reserve can authorize and allocate funds. */
function ayooP5CheckOffer(PDO $pdo,int $riderId,mixed $amount,?array $settings=null):array {
 $settings??=ayooP5Settings($pdo);$amountC=ayooP5Money($amount);
 $s=ayooP5Summary($pdo,$riderId,$settings);$reason=ayooP5OfferBlockReason($settings,$s,$amountC);if($reason!==null)throw new RuntimeException($reason);return $s;
}
/** Pure shared rule for job presentation and authoritative acceptance. Amounts are centavos. */
function ayooP5OfferBlockReason(array $settings,array $summary,int $amount):?string {
 if(($settings['cod_enabled']??'1')!=='1')return 'COD orders are temporarily disabled.';
 if($amount<=0||$amount>ayooP5Money($settings['cod_max_order_amount']??'10000'))return 'COD order exceeds allowed amount.';
 if($summary['cod_restricted'])return 'COD bookings restricted: '.($summary['restriction_reason']??'Account review');
 if(($settings['block_overdue_cod']??'1')==='1'&&ayooP5Money($summary['overdue_amount'])>0)return 'Overdue COD remittance; new COD bookings are restricted.';
 $available=ayooP5Money($summary['available_cod_capacity']);return $amount>$available?ayooCodAllocationError($available,$amount):null;
}
/** A locked account and a locked delivery row are required, within the same transaction. */
function ayooP5Reserve(PDO $pdo,string $service,int $serviceId,int $riderId,mixed $approvedAmount,int $actorId,?array $lockedAccount=null):array {
 if(!in_array($service,['order','pabili','pharmacy'],true)||$serviceId<1||$riderId<1)throw new InvalidArgumentException('Invalid COD booking.');
 if(!$pdo->inTransaction())throw new LogicException('COD reservation requires transaction.');
 $account=$lockedAccount??ayooP5LockAccount($pdo,$riderId);
 $settings=ayooP5Settings($pdo);$amount=ayooP5Money($approvedAmount);$required=ayooP5Money(ayooCodNetExposure($pdo,$service,$serviceId,$approvedAmount));
 $q=$pdo->prepare('SELECT u.status FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=?');$q->execute([$riderId]);if($q->fetchColumn()!=='active')throw new RuntimeException('Rider account is not active.');
 $summary=ayooP5Summary($pdo,$riderId,$settings,$account);
 if(($settings['cod_enabled']??'1')!=='1'||$amount<=0||$amount>ayooP5Money($settings['cod_max_order_amount']??'10000'))throw new RuntimeException('COD disabled or amount exceeds configured maximum.');
 if($summary['cod_restricted']||(($settings['block_overdue_cod']??'1')==='1'&&ayooP5Money($summary['overdue_amount'])>0))throw new RuntimeException('Outstanding COD restriction or overdue remittance.');
 if($required>ayooP5Money($summary['available_cod_capacity']))throw new RuntimeException(ayooCodAllocationError(ayooP5Money($summary['available_cod_capacity']),$required));
 $q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_obligations WHERE service=? AND service_id=? FOR UPDATE');$q->execute([$service,$serviceId]);$old=$q->fetch(PDO::FETCH_ASSOC);
 if($old){
   if($old['state']!=='released')throw new RuntimeException('COD exposure already reserved or financially unresolved.');
   $pdo->prepare("UPDATE ayoo_phase5_cod_obligations SET rider_id=?,approved_amount=?,outstanding_amount=?,state='reserved',reserved_at_utc=UTC_TIMESTAMP(6),collected_at_utc=NULL,due_at_utc=NULL,released_at_utc=NULL WHERE id=?")
     ->execute([$riderId,ayooP5Php($amount),ayooP5Php($required),(int)$old['id']]);$id=(int)$old['id'];
 }else{
   $pdo->prepare("INSERT INTO ayoo_phase5_cod_obligations(service,service_id,rider_id,approved_amount,outstanding_amount,state,reserved_at_utc) VALUES(?,?,?,?,?,'reserved',UTC_TIMESTAMP(6))")
     ->execute([$service,$serviceId,$riderId,ayooP5Php($amount),ayooP5Php($required)]);$id=(int)$pdo->lastInsertId();
 }
 ayooP5Audit($pdo,$riderId,'cod.reserved',$id,null,'rider',$actorId,['service'=>$service,'service_id'=>$serviceId,'customer_cod'=>ayooP5Php($amount),'net_remittance'=>ayooP5Php($required)]);
 return ayooP5Summary($pdo,$riderId,$settings,$account);
}
function ayooP5Release(PDO $pdo,string $service,int $serviceId,int $riderId,int $actorId):void {
 if(!$pdo->inTransaction())throw new LogicException('COD release requires transaction.');
 $q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_obligations WHERE service=? AND service_id=? FOR UPDATE');$q->execute([$service,$serviceId]);$ob=$q->fetch(PDO::FETCH_ASSOC);
 if(!$ob||$ob['state']!=='reserved'||(int)$ob['rider_id']!==$riderId)throw new RuntimeException('COD liability cannot be released after collection or pickup.');
 if($service==='order'){$q=$pdo->prepare('SELECT handed_at FROM ayoo_phase4_pickup_state WHERE order_id=?');$q->execute([$serviceId]);if(($handed=$q->fetchColumn())!==false && $handed!==null)throw new RuntimeException('Verified handover prevents COD exposure release.');}
 $pdo->prepare("UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=0,state='released',released_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([(int)$ob['id']]);
 ayooP5Audit($pdo,$riderId,'cod.released',(int)$ob['id'],null,'rider',$actorId,['service'=>$service,'service_id'=>$serviceId]);
}
/** Delivery completion signals customer-paid COD, NEVER AYOO receipt. */
function ayooP5Collect(PDO $pdo,string $service,int $serviceId,int $riderId,int $actorId,mixed $confirmedAmount):array {
 if(!$pdo->inTransaction())throw new LogicException('Collection requires transaction.');
 $q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_obligations WHERE service=? AND service_id=? FOR UPDATE');$q->execute([$service,$serviceId]);$ob=$q->fetch(PDO::FETCH_ASSOC);
 if(!$ob||(int)$ob['rider_id']!==$riderId||$ob['state']!=='reserved')throw new RuntimeException('COD collection is not reserved for this rider or was already recorded.');
 $customerAmount=ayooP5Money($confirmedAmount);$netAmount=ayooP5Money(ayooCodNetExposure($pdo,$service,$serviceId,$confirmedAmount));
 if($customerAmount!==ayooP5Money($ob['approved_amount']))throw new RuntimeException('COD amount changed; Admin review is required.');
 // Update older RESERVED (never collected/remitted) obligations created by
 // the gross-only implementation. Confirming collection must not make the
 // rider pay AYOO their own delivery earning a second time.
 if(ayooP5Money($ob['outstanding_amount'])!==$netAmount){
   $pdo->prepare("UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=? WHERE id=? AND state='reserved'")
       ->execute([ayooP5Php($netAmount),(int)$ob['id']]);
   ayooP5Audit($pdo,$riderId,'cod.net_liability_corrected',(int)$ob['id'],null,'system',null,[
       'prior_outstanding'=>$ob['outstanding_amount'],'net_outstanding'=>ayooP5Php($netAmount)]);
 }
 $hours=(int)(ayooP5Settings($pdo)['remittance_deadline_hours']??24);if($hours<1||$hours>100000)throw new RuntimeException('Invalid COD deadline configuration.');
 $pdo->prepare("UPDATE ayoo_phase5_cod_obligations SET state='collected',collected_at_utc=UTC_TIMESTAMP(6),due_at_utc=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL ? HOUR) WHERE id=?")
     ->execute([$hours,(int)$ob['id']]);
 ayooP5Audit($pdo,$riderId,'cod.customer_collected',(int)$ob['id'],null,'rider',$actorId,['customer_amount'=>ayooP5Php($customerAmount),'net_cod_responsibility'=>ayooP5Php($netAmount),'rider_earning_retained'=>ayooP5Php(max(0,$customerAmount-$netAmount)),'deadline_hours'=>$hours,'ayoo_funds_received'=>false]);
 return ayooP5Summary($pdo,$riderId);
}
function ayooP5Submit(PDO $pdo,int $riderId,mixed $amount,string $method,string $reference,string $requestKey,string $note,int $actorId):array {
 if(!$pdo->inTransaction())throw new LogicException('Submission requires transaction.');
 $account=ayooP5LockAccount($pdo,$riderId);$amountC=ayooP5Money($amount);
 if($amountC<1)throw new InvalidArgumentException('Remittance amount must exceed zero.');
 if(!in_array($method,['cash','bank','gcash','maya','other'],true))throw new InvalidArgumentException('Unsupported remittance method.');
 if($reference!=='' && strlen($reference)>140)throw new InvalidArgumentException('Reference too long.');
 if(!preg_match('/^[A-Za-z0-9._:-]{12,100}$/D',$requestKey))throw new InvalidArgumentException('Invalid remittance request key.');
 $q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND request_key=?');$q->execute([$riderId,$requestKey]);$existing=$q->fetch(PDO::FETCH_ASSOC);
 if($existing){if(ayooP5Money($existing['amount'])!==$amountC||$existing['method']!==$method||($existing['transaction_reference']??'')!==$reference)throw new RuntimeException('Idempotency key has conflicting submission details.');return $existing;}
 $s=ayooP5Summary($pdo,$riderId,null,$account);if($amountC>ayooP5Money($s['requestable_remittance']))throw new RuntimeException('Submitted remittance exceeds collected outstanding not already pending.');
 $pdo->prepare("INSERT INTO ayoo_phase5_cod_remittances(rider_id,amount,method,transaction_reference,request_key,rider_note) VALUES(?,?,?,?,?,?)")
     ->execute([$riderId,ayooP5Php($amountC),$method,$reference!==''?$reference:null,$requestKey,$note!==''?$note:null]);$id=(int)$pdo->lastInsertId();
 ayooP5Audit($pdo,$riderId,'remittance.submitted',null,$id,'rider',$actorId,['amount'=>ayooP5Php($amountC),'method'=>$method,'funds_received'=>false]);
 return ['id'=>$id,'amount'=>ayooP5Php($amountC),'status'=>'pending'];
}
/** Confirm a provider-verified COD payment immediately; any race-condition excess is returned by the caller to AYOO Pay. */
function ayooP5ConfirmGatewayPayment(PDO $pdo,int $riderId,int $amountC,string $reference,string $requestKey):array {
 if(!$pdo->inTransaction())throw new LogicException('Gateway COD confirmation requires a transaction.');
 ayooP5LockAccount($pdo,$riderId);$q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND request_key=? FOR UPDATE');$q->execute([$riderId,$requestKey]);$existing=$q->fetch(PDO::FETCH_ASSOC);
 if($existing)return ['remittance_id'=>(int)$existing['id'],'allocated'=>ayooP5Money($existing['amount']),'excess'=>max(0,$amountC-ayooP5Money($existing['amount']))];
 $summary=ayooP5Summary($pdo,$riderId);$allocated=min(max(0,$amountC),ayooP5Money($summary['requestable_remittance']));$remittanceId=null;
 if($allocated>0){
  $pdo->prepare("INSERT INTO ayoo_phase5_cod_remittances(rider_id,amount,method,transaction_reference,request_key,status,rider_note,admin_note,reviewed_at_utc) VALUES(?,?,'other',?,?,'confirmed','Pay COD Balance','Verified automatically through PayMongo',UTC_TIMESTAMP(6))")
      ->execute([$riderId,ayooP5Php($allocated),$reference,$requestKey]);$remittanceId=(int)$pdo->lastInsertId();$left=$allocated;
  $q=$pdo->prepare("SELECT * FROM ayoo_phase5_cod_obligations WHERE rider_id=? AND state IN ('collected','partial') AND outstanding_amount>0 ORDER BY due_at_utc ASC,id ASC FOR UPDATE");$q->execute([$riderId]);
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $ob){if($left<=0)break;$balance=ayooP5Money($ob['outstanding_amount']);$used=min($left,$balance);$new=$balance-$used;
   $pdo->prepare('INSERT INTO ayoo_phase5_cod_allocations(remittance_id,obligation_id,allocated_amount) VALUES(?,?,?)')->execute([$remittanceId,(int)$ob['id'],ayooP5Php($used)]);
   $pdo->prepare('UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=?,state=? WHERE id=?')->execute([ayooP5Php($new),$new===0?'settled':'partial',(int)$ob['id']]);
   ayooP5Audit($pdo,$riderId,'gateway.remittance_confirmed',(int)$ob['id'],$remittanceId,'system',null,['amount'=>ayooP5Php($used),'provider'=>'paymongo']);$left-=$used;
  }
  if($left!==0)throw new RuntimeException('Verified COD payment did not fully reconcile.');
 }
 return ['remittance_id'=>$remittanceId,'allocated'=>$allocated,'excess'=>max(0,$amountC-$allocated)];
}
/** Admin confirms ONLY after independent verification of actual receipt of funds. */
function ayooP5Review(PDO $pdo,int $id,int $adminId,bool $confirm,string $note):array {
 if(!$pdo->inTransaction())throw new LogicException('COD approval requires transaction.');
 // Remittance is read first for rider identity; rider account is then locked before financial mutation.
 $q=$pdo->prepare('SELECT rider_id FROM ayoo_phase5_cod_remittances WHERE id=?');$q->execute([$id]);$riderId=(int)$q->fetchColumn();if($riderId<1)throw new RuntimeException('Remittance not found.');
 ayooP5LockAccount($pdo,$riderId);
 $q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_remittances WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||$r['status']!=='pending')throw new RuntimeException('Remittance was already reviewed.');
 if($confirm){
   if(trim($note)==='')throw new RuntimeException('Enter a bank/cash receipt verification note before confirming actual funds.');
   $remaining=ayooP5Money($r['amount']);
   $q=$pdo->prepare("SELECT * FROM ayoo_phase5_cod_obligations WHERE rider_id=? AND state IN ('collected','partial','disputed','investigation') AND outstanding_amount>0 ORDER BY due_at_utc ASC,id ASC FOR UPDATE");$q->execute([$riderId]);
   foreach($q->fetchAll(PDO::FETCH_ASSOC) as $ob){if($remaining<=0)break;$balance=ayooP5Money($ob['outstanding_amount']);$allocation=min($remaining,$balance);$new=$balance-$allocation;
      $pdo->prepare('INSERT INTO ayoo_phase5_cod_allocations(remittance_id,obligation_id,allocated_amount) VALUES(?,?,?)')->execute([$id,(int)$ob['id'],ayooP5Php($allocation)]);
      $pdo->prepare('UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=?,state=? WHERE id=?')->execute([ayooP5Php($new),$new===0?'settled':($ob['state']==='investigation'?'investigation':($ob['state']==='disputed'?'disputed':'partial')),(int)$ob['id']]);
      ayooP5Audit($pdo,$riderId,'remittance.allocated',(int)$ob['id'],$id,'admin',$adminId,['amount'=>ayooP5Php($allocation),'remaining'=>ayooP5Php($new)]);$remaining-=$allocation;
   }
   if($remaining!==0)throw new RuntimeException('Verified remittance exceeds remaining collected COD. Reject or reconcile before approval.');
 }
 $pdo->prepare('UPDATE ayoo_phase5_cod_remittances SET status=?,admin_note=?,reviewed_at_utc=UTC_TIMESTAMP(6),reviewed_by=? WHERE id=? AND status=\'pending\'')
     ->execute([$confirm?'confirmed':'rejected',$note,$adminId,$id]);
 ayooP5Audit($pdo,$riderId,$confirm?'remittance.verified':'remittance.rejected',null,$id,'admin',$adminId,['amount'=>$r['amount'],'receipt_checked'=>$confirm,'note'=>$note]);
 return ayooP5Summary($pdo,$riderId);
}

/** Reprice an uncollected Pabili reservation only within customer's initial approved ceiling. */
function ayooP5AdjustReserved(PDO $pdo,string $service,int $serviceId,int $riderId,mixed $newAmount,int $actorId):void {
 if(!$pdo->inTransaction())throw new LogicException('COD adjustment requires transaction.');
 $locked=ayooP5LockAccount($pdo,$riderId);
 $q=$pdo->prepare('SELECT * FROM ayoo_phase5_cod_obligations WHERE service=? AND service_id=? FOR UPDATE');$q->execute([$service,$serviceId]);$ob=$q->fetch(PDO::FETCH_ASSOC);
 if(!$ob||(int)$ob['rider_id']!==$riderId||$ob['state']!=='reserved')throw new RuntimeException('Cannot change a collected/unassigned COD obligation.');
 $current=ayooP5Money($ob['approved_amount']);$new=ayooP5Money($newAmount);
 if($new<=0||$new>$current)throw new RuntimeException('Pabili COD purchase exceeds the customer-approved budget; obtain a revised customer authorization.');
 if($new===$current)return;
 $pdo->prepare('UPDATE ayoo_phase5_cod_obligations SET approved_amount=?,outstanding_amount=? WHERE id=?')->execute([ayooP5Php($new),ayooP5Php($new),(int)$ob['id']]);
 ayooP5Audit($pdo,$riderId,'cod.approved_amount_reduced',(int)$ob['id'],null,'rider',$actorId,['before'=>ayooP5Php($current),'after'=>ayooP5Php($new)]);
}
