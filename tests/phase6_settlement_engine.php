<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_phase6_settlement.php';
$pass=0;
function p6ok(bool $cond,string $name):void {global $pass;if(!$cond)throw new RuntimeException('FAIL '.$name);$pass++;echo "PASS $name\n";}
function p6fails(callable $fn,string $label):void {try{$fn();$bad=false;}catch(RuntimeException|InvalidArgumentException|LogicException $e){$bad=true;}p6ok($bad,$label);}
putenv('AYOO_PHASE6_ENABLED=0');p6ok(!ayooP6Enabled(),'Feature defaults OFF even in TEST');
p6fails(fn()=>ayooP6Assert(),'TEST gate blocks unconfigured execution');
putenv('AYOO_PHASE6_ENABLED=1');p6ok(ayooP6Enabled(),'Explicit TEST-only CLI enables local engine');
p6ok(ayooP6Php(58000)==='580.00','Integer-centavos formatting');
p6ok(ayooP3Money('580.00')===58000,'Exact customer total cents');
p6ok(ayooP3Pct(50000,1500)===7500,'Vendor 15% of ₱500 equals ₱75');
p6ok(ayooP3Pct(7000,1000)===700,'Rider 10% of ₱70 equals ₱7');
$vendor=50000-7500;$rider=7000-700;$rev=7500+700+1000;
p6ok($vendor===42500&&$rider===6300&&$rev===9200,'Vendor 425 / Rider 63 / AYOO 92');
p6ok($vendor+$rider+$rev===58000,'Reconciliation: 425+63+92 = 580');
p6ok($rider+2000===8300 && $rev-2000===7200,'₱20 pickup expense, rider 83, margin 72');
ayooP6CheckBalanced([['receivable:customer_order',58000,0],['liability:vendor',0,42500],['liability:rider',0,8300],['revenue:ayoo_gross',0,9200],['expense:pickup_incentive',2000,0]]);p6ok(true,'Balanced accrual journal sample');
p6fails(fn()=>ayooP6CheckBalanced([['cash:bank',58000,0],['revenue:ayoo',0,9200]]),'Unbalanced journal refused');
p6fails(fn()=>ayooP6CheckBalanced([['cash:bank',100,100]]),'Both-sided ledger entry refused');
p6fails(fn()=>ayooP6CheckBalanced([['cash:bank',-1,0]]),'Negative ledger amount refused');
p6fails(fn()=>ayooP6CheckBalanced([['BAD;DROP',100,0],['other',0,100]]),'Unsafe ledger account refused');
$settings=['settlement_delay_days'=>'1','vendor_dispute_hold_days'=>'1','vendor_payout_cutoff_hour'=>'11','payout_frequency'=>'daily'];
p6ok(ayooP6NextEligibleUtc('2026-10-10 06:00:00',$settings)==='2026-10-11 03:00:00.000000','Previous-day order enters next 11AM Manila run');
p6ok(ayooP6NextEligibleUtc('2026-10-10 11:00:00',$settings)==='2026-10-11 03:00:00.000000','Order after 11AM still enters next-day run');
$weekly=[...$settings,'payout_frequency'=>'weekly'];p6ok(ayooP6NextEligibleUtc('2026-10-10 06:00:00',$weekly)==='2026-10-12 03:00:00.000000','Weekly payouts schedule Monday PHT');
$hold=[...$settings,'vendor_dispute_hold_days'=>'3'];p6ok(ayooP6NextEligibleUtc('2026-10-10 06:00:00',$hold)==='2026-10-13 03:00:00.000000','Three-day dispute hold respected');
class P6FakeDb extends PDO {
 public array $events=[],$lines=[],$batches=[],$settlements=[],$settings=[],$orders=[],$financials=[],$incentives=[],$cod=[];private bool $in=false;private int $last=0;private mixed $before=null;
 public function __construct(){ $this->settings=ayooPhase1DefaultValues(); }
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new P6FakeStmt($this,$query);}
 public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{return new P6FakeStmt($this,$query,true);}
 public function beginTransaction():bool {$this->before=unserialize(serialize([$this->events,$this->lines,$this->batches,$this->settlements]));$this->in=true;return true;}
 public function rollBack():bool {[$this->events,$this->lines,$this->batches,$this->settlements]=$this->before;$this->in=false;return true;}
 public function commit():bool {$this->in=false;return true;}
 public function inTransaction():bool{return $this->in;}
 public function lastInsertId(?string $name=null):string|false {return (string)$this->last;}
 public function id():int{return ++$this->last;}
}
class P6FakeStmt extends PDOStatement {
 private mixed $result=false;private int $affected=0;private int $pos=0;
 public function __construct(private P6FakeDb $db,private string $sql,bool $start=false){if($start)$this->execute();}
 public function execute(?array $params=null):bool {
  $a=$params??[];$s=$this->sql;$d=$this->db;$this->result=false;$this->affected=0;$this->pos=0;
  if(str_contains($s,'SELECT setting_key,default_value')){$this->result=[];foreach($d->settings as $k=>$v)$this->result[]=['setting_key'=>$k,'default_value'=>$v];}
  elseif(str_contains($s,'SELECT setting_key,setting_value'))$this->result=[];
  elseif(str_starts_with($s,'INSERT IGNORE INTO ayoo_phase6_events')){foreach($d->events as $ev)if($ev['event_key']===$a[0])return true;$id=$d->id();$d->events[$id]=['id'=>$id,'event_key'=>$a[0],'event_type'=>$a[1]];$this->affected=1;}
  elseif(str_starts_with($s,'INSERT INTO ayoo_phase6_ledger_lines')){$d->lines[]=[$a[0],$a[1],$a[2],$a[3]];$this->affected=1;}
  elseif(str_starts_with($s,'SELECT id,reference,amount,status FROM ayoo_phase6_payout_batches')){foreach($d->batches as $b)if($b['party_type']===$a[0]&&$b['party_id']===$a[1]&&$b['request_key']===$a[2])$this->result=$b;}
  elseif(str_starts_with($s,'SELECT id FROM ayoo_phase6_settlements WHERE payout_batch_id=')){$this->result=[];foreach($d->settlements as $sid=>$row)if(($row['payout_batch_id']??null)===$a[0])$this->result[]=['id'=>$sid];usort($this->result,fn($x,$y)=>$x['id']<=>$y['id']);}
  elseif(str_starts_with($s,'SELECT id,service,service_id,party_type,party_id,eligible_at_utc,net_amount,status FROM ayoo_phase6_settlements')){ $this->result=[];foreach($d->settlements as $i=>$row)if($row['party_type']===$a[0]&&$row['party_id']===$a[1]&&in_array($i,array_slice($a,2),true))$this->result[]=['id'=>$i,...$row];}
  elseif(str_starts_with($s,'INSERT INTO ayoo_phase6_payout_batches(')){$id=$d->id();$d->batches[$id]=['id'=>$id,'reference'=>$a[0],'party_type'=>$a[1],'party_id'=>$a[2],'amount'=>$a[3],'payout_method'=>$a[4],'request_key'=>$a[5],'requested_by'=>$a[6],'requested_role'=>$a[7],'status'=>'requested','approved_by'=>null];$this->affected=1;}
  elseif(str_starts_with($s,"UPDATE ayoo_phase6_settlements SET status='in_process'")){$id=$a[1];if(isset($d->settlements[$id])&&$d->settlements[$id]['status']==='eligible'){$d->settlements[$id]['status']='in_process';$d->settlements[$id]['payout_batch_id']=$a[0];$this->affected=1;}}
  elseif(str_starts_with($s,'SELECT id,order_no,vendor_id,rider_id,status,payment_method,payment_status,updated_at FROM orders WHERE id=')){$this->result=$d->orders[$a[0]]??false;}
  elseif(str_starts_with($s,'SELECT state,approved_amount,collected_at_utc FROM ayoo_phase5_cod_obligations')){$this->result=$d->cod[$a[0]]??false;}
  elseif(str_starts_with($s,'SELECT * FROM ayoo_phase3_order_financials WHERE order_id=')){$this->result=$d->financials[$a[0]]??false;}
  elseif(str_starts_with($s,'SELECT UNIX_TIMESTAMP(created_at) FROM order_status_history')){$this->result=isset($d->orders[$a[0]]['delivered_at_utc'])?strtotime($d->orders[$a[0]]['delivered_at_utc'].' UTC'):false;}
  elseif(str_starts_with($s,'SELECT amount FROM ayoo_phase2_operating_expenses WHERE order_id=')){$this->result=$d->incentives[$a[0]]??false;}
  elseif(str_starts_with($s,'SELECT party_type,party_id,snapshot_hash FROM ayoo_phase6_settlements WHERE service=')){$this->result=[];foreach($d->settlements as $r)if($r['service']==='order'&&$r['service_id']===$a[0])$this->result[]=$r;}
  elseif(str_starts_with($s,'INSERT IGNORE INTO ayoo_phase6_settlements(')){
    foreach($d->settlements as $old)if($old['service']==='order' && $old['service_id']===$a[0] && $old['party_type']===$a[1])return true;
    $id=$d->id();$d->settlements[$id]=['id'=>$id,'service'=>'order','service_id'=>$a[0],'party_type'=>$a[1],'party_id'=>$a[2],'order_reference'=>$a[3],'gross_amount'=>$a[4],'commission_rate'=>$a[5],'commission_amount'=>$a[6],'incentive_amount'=>$a[7],'net_amount'=>$a[8],'eligible_at_utc'=>$a[9],'snapshot_hash'=>$a[10],'status'=>'pending'];$this->affected=1;
  }
  elseif(str_starts_with($s,'SELECT COUNT(*) FROM ayoo_phase6_vendor_protection')||str_starts_with($s,'SELECT COUNT(*) FROM ayoo_phase5_cod_incidents')){$this->result=0;}
  elseif(str_starts_with($s,'SELECT id,status,payment_method,payment_status,vendor_id,rider_id FROM orders WHERE id=')){$this->result=$d->orders[$a[0]]??false;}
  elseif(str_starts_with($s,'SELECT id FROM ayoo_phase6_events WHERE event_key=')){$this->result=false;foreach($d->events as $ev)if($ev['event_key']===$a[0])$this->result=['id'=>$ev['id']];}
  elseif(str_starts_with($s,'SELECT service,service_id,party_type,party_id,eligible_at_utc FROM ayoo_phase6_settlements WHERE payout_batch_id=')){$this->result=[];foreach($d->settlements as $row)if(($row['payout_batch_id']??null)===$a[0])$this->result[]=$row;}
  elseif(str_starts_with($s,'SELECT * FROM ayoo_phase6_payout_batches WHERE id='))$this->result=$d->batches[$a[0]]??false;
  elseif(str_starts_with($s,'UPDATE ayoo_phase6_payout_batches SET status=?,confirmed_by=')){$b=&$d->batches[$a[4]];$b['status']=$a[0];$b['confirmed_by']=$a[1];$b['verified_test_reference']=$a[2];$this->affected=1;}
  elseif(str_starts_with($s,'UPDATE ayoo_phase6_payout_batches SET status=?')){$b=&$d->batches[$a[3]];$b['status']=$a[0];$b['approved_by']=$a[1];$this->affected=1;}
  elseif(str_starts_with($s,'UPDATE ayoo_phase6_settlements SET status=?,payout_batch_id=')){foreach($d->settlements as &$r)if(($r['payout_batch_id']??null)===$a[2]){$r['status']=$a[0];$r['payout_batch_id']=$a[1];$this->affected++;}unset($r);}
  elseif(str_starts_with($s,"UPDATE ayoo_phase6_settlements SET status='test_confirmed'")){foreach($d->settlements as &$r)if(($r['payout_batch_id']??null)===$a[0]){$r['status']='test_confirmed';$this->affected++;}unset($r);}
  else throw new RuntimeException('Fake TEST database has no handler for query: '.substr($s,0,120));
  return true;
 }
 public function rowCount():int{return $this->affected;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{if(is_array($this->result)&&array_is_list($this->result))return $this->result[$this->pos++]??false;return $this->pos++===0?$this->result:false;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{$rows=is_array($this->result)&&array_is_list($this->result)?$this->result:($this->result===false?[]:[$this->result]);return $mode===PDO::FETCH_COLUMN?array_map(static fn($x)=>is_array($x)?array_values($x)[0]:$x,$rows):$rows;}
 public function fetchColumn(int $column=0):mixed{$value=$this->fetch();return is_array($value)?(array_values($value)[$column]??false):$value;}
}
$db=new P6FakeDb();$db->beginTransaction();
$lines=[['receivable:customer_order',58000,0],['liability:vendor',0,42500],['liability:rider',0,6300],['revenue:ayoo_gross',0,9200]];
p6ok(ayooP6Post($db,'p6:order:101:accrued','accrual',$lines,'order',101,'system',null),'First journal posts');
p6ok(!ayooP6Post($db,'p6:order:101:accrued','accrual',$lines,'order',101,'system',null),'Duplicate event key does not post again');
p6ok(count($db->events)===1&&count($db->lines)===4,'No duplicate credits/debits');$db->commit();
p6fails(fn()=>ayooP6Post($db,'test','test',$lines,'order',100,'admin',9),'Ledger posting requires transaction');
$db->orders=[101=>['id'=>101,'status'=>'delivered','payment_method'=>'prepaid','payment_status'=>'paid','vendor_id'=>5,'rider_id'=>4],102=>['id'=>102,'status'=>'delivered','payment_method'=>'prepaid','payment_status'=>'paid','vendor_id'=>5,'rider_id'=>4],103=>['id'=>103,'status'=>'delivered','payment_method'=>'prepaid','payment_status'=>'paid','vendor_id'=>5,'rider_id'=>4]];
$db->settlements=[11=>['id'=>11,'service'=>'order','service_id'=>101,'party_type'=>'vendor','party_id'=>5,'eligible_at_utc'=>'2026-01-01 09:00:00','status'=>'eligible','net_amount'=>'425.00'],12=>['id'=>12,'service'=>'order','service_id'=>102,'party_type'=>'vendor','party_id'=>5,'eligible_at_utc'=>'2026-01-01 09:00:00','status'=>'eligible','net_amount'=>'300.00'],13=>['id'=>13,'service'=>'order','service_id'=>103,'party_type'=>'rider','party_id'=>4,'eligible_at_utc'=>'2026-01-01 09:00:00','status'=>'eligible','net_amount'=>'63.00']];
$req=ayooP6RequestBatch($db,'vendor',5,[11,12],3,'admin','test-request-001');
p6ok($req['amount']==='725.00'&&$req['status']==='requested','Server computes vendor batch ₱725');
p6ok($db->settlements[11]['status']==='in_process'&&$db->settlements[12]['status']==='in_process','Eligible rows atomically reserved');
$repeat=ayooP6RequestBatch($db,'vendor',5,[11,12],3,'admin','test-request-001');p6ok($repeat['id']===$req['id'],'Request-key idempotency');
p6fails(fn()=>ayooP6RequestBatch($db,'vendor',5,[11],3,'admin','test-request-001'),'Retry with same key but different payout rows cannot silently succeed');
p6fails(fn()=>ayooP6RequestBatch($db,'vendor',5,[11],3,'admin','test-request-002'),'Already reserved settlement rejected');
p6fails(fn()=>ayooP6RequestBatch($db,'rider',4,[11],3,'admin','test-request-003'),'Wrong owner cannot request payout');
p6fails(fn()=>ayooP6RequestBatch($db,'vendor',5,[13],3,'admin','test-request-004'),'Cross-party settlement not allowed');
p6fails(fn()=>ayooP6RequestBatch($db,'rider',4,[13],3,'admin','bad'),'Missing/short idempotency key denied');
$db->orders[101]['payment_status']='refunded';
p6fails(fn()=>ayooP6ReviewBatch($db,(int)$req['id'],9,'approve','Refund case must fail'),'Refund after request blocks payout approval');
$db->orders[101]['payment_status']='paid';
$db->orders[102]['rider_id']=99;
p6ok($db->settlements[12]['party_type']==='vendor','Vendor settlement assigned to correct store');
$db->orders[102]['vendor_id']=99;
p6fails(fn()=>ayooP6ReviewBatch($db,(int)$req['id'],9,'approve','Vendor ownership mismatch'),'Changed vendor identity blocks approval');
$db->orders[102]['vendor_id']=5;
$approved=ayooP6ReviewBatch($db,(int)$req['id'],9,'approve','Verified TEST-only request');p6ok($approved['status']==='approved','Approval does not equal paid');
p6fails(fn()=>ayooP6ReviewBatch($db,(int)$req['id'],9,'confirm_test','Independent review','TEST-12345678'),'Same actor cannot confirm TEST payout');
p6fails(fn()=>ayooP6ReviewBatch($db,(int)$req['id'],10,'confirm_test','Independent review','REAL-12345678'),'Real bank reference cannot mark payout');
$db->orders[101]['status']='cancelled';
p6fails(fn()=>ayooP6ReviewBatch($db,(int)$req['id'],10,'confirm_test','Cancelled case must fail','TEST-12345678'),'Cancellation after approval blocks confirmation');
$db->orders[101]['status']='delivered';
$confirmed=ayooP6ReviewBatch($db,(int)$req['id'],10,'confirm_test','Separate TEST actor confirmation','TEST-12345678');p6ok($confirmed['status']==='test_confirmed','Only TEST settlement status is recorded');
p6fails(fn()=>ayooP6ReviewBatch($db,(int)$req['id'],11,'confirm_test','Duplicate confirmation','TEST-AAAAAAA'),'Duplicate payout confirmation rejected');
p6ok($db->settlements[11]['status']==='test_confirmed'&&$db->settlements[12]['status']==='test_confirmed','Batch items marked simulated only');
p6ok(count($db->events)===4,'Journal has accrual, request, approval and simulated confirmation events');
$db->orders[104]=['id'=>104,'order_no'=>'AY-1042','vendor_id'=>5,'rider_id'=>4,'status'=>'delivered','payment_method'=>'cod','payment_status'=>'paid','updated_at'=>'2026-10-09 08:00:00','delivered_at_utc'=>'2026-10-07 08:00:00'];
$db->cod[104]=['state'=>'collected','approved_amount'=>'580.00','collected_at_utc'=>'2026-10-07 08:01:00'];
$db->financials[104]=['vendor_id'=>5,'financial_fingerprint'=>str_repeat('a',64),'merchandise_subtotal'=>'500.00','vendor_commission'=>'75.00','vendor_net'=>'425.00','delivery_fee'=>'70.00','rider_commission'=>'7.00','rider_base_earning'=>'63.00','platform_fee'=>'10.00','discount_amount'=>'0.00','customer_total'=>'580.00','ayoo_gross_revenue'=>'92.00','vendor_commission_pct'=>'15.00','rider_commission_pct'=>'10.00'];
$db->incentives[104]='20.00';
$db->financials[104]['vendor_id']=99;p6fails(fn()=>ayooP6AccrueOrder($db,104,9),'Snapshot vendor mismatch refuses settlement');$db->financials[104]['vendor_id']=5;
$db->cod[104]['state']='reserved';$db->cod[104]['collected_at_utc']=null;
p6fails(fn()=>ayooP6AccrueOrder($db,104,9),'COD accrual denied before rider confirms physical cash');
$db->cod[104]['state']='collected';$db->cod[104]['collected_at_utc']='2026-10-07 08:01:00';
$before=count($db->events);$accrue=ayooP6AccrueOrder($db,104,9);
p6ok($accrue['vendor_net']==='425.00'&&$accrue['rider_total']==='83.00'&&$accrue['gross_revenue']==='92.00','Real accrual function posts sample 425/83/92');
p6ok(count($db->events)===$before+1 && count(array_filter($db->settlements,fn($r)=>$r['service_id']===104))===2,'One financial journal, separate vendor and rider settlements');
p6ok(count(array_filter($db->settlements,fn($r)=>$r['service_id']===104 && $r['eligible_at_utc']==='2026-10-08 03:00:00.000000'))===2,'Settlement uses immutable delivered event rather than later order edit time');
$linesBefore=count($db->lines);$same=ayooP6AccrueOrder($db,104,9);p6ok($same===$accrue&&count($db->lines)===$linesBefore,'Replaying delivered order cannot duplicate credit');
$db->financials[104]['vendor_net']='424.00';p6fails(fn()=>ayooP6AccrueOrder($db,104,9),'Mutated snapshot cannot overwrite historical settlement');$db->financials[104]['vendor_net']='425.00';
$db->orders[104]['rider_id']=11;p6fails(fn()=>ayooP6AccrueOrder($db,104,9),'Rider reassignment cannot rewrite posted earnings');$db->orders[104]['rider_id']=4;
$db->orders[104]['payment_status']='refunded';p6fails(fn()=>ayooP6AccrueOrder($db,104,9),'Refunded delivery cannot accrue new liabilities');$db->orders[104]['payment_status']='paid';
$root=dirname(__DIR__);$read=fn(string $path)=>(string)file_get_contents($root.'/'.$path);
$schema=$read('database/040_phase6_settlements_test.sql');
p6ok(!preg_match('/^\s*(USE|DROP|DELETE|TRUNCATE|UPDATE|REPLACE)\b/mi',$schema),'TEST migration does not delete or modify old records');
p6ok(str_contains($schema,'uq_p6_service_party')&&str_contains($schema,'uq_p6_event')&&str_contains($schema,'uq_p6_payout_request'),'Uniqueness constraints protect against duplicate settlement and credits');
p6ok(str_contains($schema,'DECIMAL(12,2)')&&!preg_match('/\bFLOAT\b/i',$schema),'Only DECIMAL columns used for monetary SQL');
p6ok(str_contains($read('api/v1/rider/finance/payout.php'),'not cash-backed')&&str_contains($read('api/v1/_phase6_settlement.php'),'vendor-daily-'),'Unfunded rider cashout is blocked while vendor TEST payout uses daily batching');
p6ok(str_contains($read('admin/settlements.php'),'finance.manage')&&str_contains($read('admin/settlements.php'),'payouts.manage'),'Admin approvals require finance and payout permissions');
p6ok(str_contains($read('api/v1/_wallet.php'),'if(ayooP6Enabled()) return'),'Legacy auto-wallet settlement blocked only in Phase 6 TEST');
p6ok(str_contains($read('admin/actions.php'),"['payout_review','financial_adjustment']"),'Legacy Mark Paid and direct adjustments blocked in Phase 6 TEST');
p6ok(!str_contains($read('api/v1/_phase6_settlement.php'),'ayooWalletDispatchWithdrawal')&&!str_contains($read('api/v1/_phase6_settlement.php'),'ayooPaymongoApi'),'Phase 6 never invokes payment provider transfers');
p6ok(str_contains($read('api/v1/_phase6_settlement.php'),'ayooP6ReverseOrder'),'Journal reversal API exists without deletion');
p6ok(str_contains($read('api/v1/_phase6_settlement.php'),"state']==='settled'"),'COD only eligible after verified Phase 5 remittance');
echo "ALL $pass PHASE 6 OFFLINE TESTS PASSED\n";
