<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_phase5_cod.php';
$count=0;
function p5assert(bool $v,string $name):void {global $count;if(!$v)throw new RuntimeException('FAIL '.$name);$count++;echo "PASS $name\n";}
function p5fails(callable $f,string $name):void {try{$f();$failed=false;}catch(InvalidArgumentException|RuntimeException|LogicException $e){$failed=true;}p5assert($failed,$name);}
class P5MockDb extends PDO {
 public array $account=[], $ob=[], $rem=[], $audit=[], $alloc=[], $incident=[], $settings=[], $walletReserve=[];
 public string $riderStatus='active';public int $legacy=0,$confirmedLegacy=0;
 private bool $in=false;private array $snapshot=[];private int $last=0;
 public function __construct(){ $this->settings=ayooPhase1DefaultValues();}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new P5MockStmt($this,$query);}
 public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{return new P5MockStmt($this,$query,true);}
 public function beginTransaction():bool{$this->snapshot=unserialize(serialize([$this->account,$this->ob,$this->rem,$this->audit,$this->alloc,$this->incident]));$this->in=true;return true;}
 public function rollBack():bool{[$this->account,$this->ob,$this->rem,$this->audit,$this->alloc,$this->incident]=$this->snapshot;$this->in=false;return true;}
 public function commit():bool{$this->in=false;return true;}
 public function inTransaction():bool{return $this->in;}
 public function lastInsertId(?string $name=null):string|false{return (string)$this->last;}
 public function nextId():int{return ++$this->last;}
}
class P5MockStmt extends PDOStatement {
 public mixed $value=false;public int $rows=0;private int $cursor=0;
 public function __construct(private P5MockDb $db,private string $sql,bool $run=false){if($run)$this->execute();}
 public function execute(?array $params=null):bool {
    $d=$this->db;$a=$params??[];$s=$this->sql;$this->value=false;$this->rows=0;$this->cursor=0;
    if(str_contains($s,'SELECT setting_key,default_value')){$this->value=[];foreach($d->settings as $k=>$v)$this->value[]=['setting_key'=>$k,'default_value'=>$v];}
    elseif(str_contains($s,'SELECT setting_key,setting_value'))$this->value=[];
    elseif(str_starts_with($s,"SHOW TABLES LIKE 'ayoo_wallet_accounts'"))$this->value='ayoo_wallet_accounts';
    elseif(str_starts_with($s,'SELECT balance_cents FROM ayoo_wallet_accounts WHERE account_key='))$this->value=$d->walletReserve[$a[0]]??false;
    elseif(str_starts_with($s,'INSERT IGNORE INTO ayoo_phase5_rider_cod_accounts')){$d->account[$a[0]]??=['rider_id'=>$a[0],'limit_override'=>null,'manual_restricted'=>0,'restriction_reason'=>null];$this->rows=1;}
    elseif(str_starts_with($s,'SELECT * FROM ayoo_phase5_rider_cod_accounts'))$this->value=$d->account[$a[0]]??false;
    elseif(str_starts_with($s,'SELECT COALESCE(SUM(CASE WHEN state')){
       $out=0;$col=0;$over=0;$next=null;$oldest=null;
       foreach($d->ob as $o)if($o['rider_id']==$a[0]){
         $b=ayooP5Money($o['outstanding_amount']);
         if(!in_array($o['state'],['released','settled'],true))$out+=$b;
         if($o['collected_at_utc']!==null && !in_array($o['state'],['released','settled'],true))$col+=$b;
         if($o['collected_at_utc']!==null && $b>0){$next=$next===null?$o['due_at_utc']:min($next,$o['due_at_utc']);$oldest=$oldest===null?$o['collected_at_utc']:min($oldest,$o['collected_at_utc']);if($o['due_at_utc']<gmdate('Y-m-d H:i:s'))$over+=$b;}
       }
       $this->value=['exposure'=>ayooP5Php($out),'collected'=>ayooP5Php($col),'overdue'=>ayooP5Php($over),'next_due'=>$next,'oldest_collection'=>$oldest];
    }
    elseif(str_contains($s,"FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND status='pending'")){
       $tot=0;foreach($d->rem as $o)if($o['rider_id']==$a[0] && $o['status']==='pending')$tot+=ayooP5Money($o['amount']);$this->value=ayooP5Php($tot);
    }
    elseif(str_contains($s,'SELECT COUNT(*) FROM ayoo_phase5_cod_incidents'))$this->value=0;
    elseif(str_contains($s,'SELECT COALESCE(SUM(x.amount),0)'))$this->value=ayooP5Php($d->legacy);
    elseif(str_contains($s,'FROM rider_cod_remittances WHERE rider_id='))$this->value=ayooP5Php($d->confirmedLegacy);
    elseif(str_contains($s,'SELECT u.status FROM riders'))$this->value=$d->riderStatus;
    elseif(str_contains($s,'SELECT * FROM ayoo_phase5_cod_obligations WHERE service=? AND service_id=?')){
       foreach($d->ob as $o)if($o['service']===$a[0] && $o['service_id']===$a[1]){$this->value=$o;break;}
    }
    elseif(str_starts_with($s,'INSERT INTO ayoo_phase5_cod_obligations')){
       $id=$d->nextId();$d->ob[$id]=['id'=>$id,'service'=>$a[0],'service_id'=>$a[1],'rider_id'=>$a[2],'approved_amount'=>$a[3],'outstanding_amount'=>$a[4],'state'=>'reserved','reserved_at_utc'=>gmdate('Y-m-d H:i:s'),'collected_at_utc'=>null,'due_at_utc'=>null,'released_at_utc'=>null];$this->rows=1;
    }
    elseif(str_starts_with($s,'UPDATE ayoo_phase5_cod_obligations SET rider_id=')){$o=&$d->ob[$a[3]];$o['rider_id']=$a[0];$o['approved_amount']=$a[1];$o['outstanding_amount']=$a[2];$o['state']='reserved';$o['collected_at_utc']=null;$o['due_at_utc']=null;$this->rows=1;}
    elseif(str_starts_with($s,'INSERT INTO ayoo_phase5_cod_audit')){$d->audit[]=$a;$this->rows=1;}
    elseif(str_starts_with($s,'SELECT handed_at FROM ayoo_phase4'))$this->value=false;
    elseif(str_contains($s,"state='released'")){$d->ob[$a[0]]['outstanding_amount']='0.00';$d->ob[$a[0]]['state']='released';$this->rows=1;}
    elseif(str_contains($s,"state='collected',collected_at_utc")){$d->ob[$a[1]]['state']='collected';$d->ob[$a[1]]['collected_at_utc']=gmdate('Y-m-d H:i:s');$d->ob[$a[1]]['due_at_utc']=gmdate('Y-m-d H:i:s',time()+$a[0]*3600);$this->rows=1;}
    elseif(str_starts_with($s,'SELECT * FROM ayoo_phase5_cod_remittances WHERE rider_id=? AND request_key=')){
       foreach($d->rem as $rem)if($rem['rider_id']==$a[0]&&$rem['request_key']===$a[1]){$this->value=$rem;break;}
    }
    elseif(str_starts_with($s,'INSERT INTO ayoo_phase5_cod_remittances(')){$id=$d->nextId();$d->rem[$id]=['id'=>$id,'rider_id'=>$a[0],'amount'=>$a[1],'method'=>$a[2],'transaction_reference'=>$a[3],'request_key'=>$a[4],'rider_note'=>$a[5],'status'=>'pending'];$this->rows=1;}
    elseif(str_starts_with($s,'SELECT rider_id FROM ayoo_phase5_cod_remittances WHERE id='))$this->value=$d->rem[$a[0]]['rider_id']??false;
    elseif(str_starts_with($s,'SELECT * FROM ayoo_phase5_cod_remittances WHERE id='))$this->value=$d->rem[$a[0]]??false;
    elseif(str_starts_with($s,'SELECT * FROM ayoo_phase5_cod_obligations WHERE rider_id=')){
       $this->value=array_values(array_filter($d->ob,static fn($o)=>$o['rider_id']===$a[0] && in_array($o['state'],['collected','partial','disputed','investigation'],true) && ayooP5Money($o['outstanding_amount'])>0));usort($this->value,static fn($x,$y)=>strcmp((string)$x['due_at_utc'],(string)$y['due_at_utc'])?:($x['id']<=>$y['id']));
    }
    elseif(str_starts_with($s,'INSERT INTO ayoo_phase5_cod_allocations')){$d->alloc[]=[$a[0],$a[1],$a[2]];$this->rows=1;}
    elseif(str_starts_with($s,'UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=')){$d->ob[$a[2]]['outstanding_amount']=$a[0];$d->ob[$a[2]]['state']=$a[1];$this->rows=1;}
    elseif(str_starts_with($s,'UPDATE ayoo_phase5_cod_remittances SET status=')){$d->rem[$a[3]]['status']=$a[0];$this->rows=1;}
    elseif(str_starts_with($s,'UPDATE ayoo_phase5_cod_obligations SET approved_amount=')){$d->ob[$a[2]]['approved_amount']=$a[0];$d->ob[$a[2]]['outstanding_amount']=$a[1];$this->rows=1;}
    else throw new RuntimeException('Mock cannot interpret SQL '.substr($s,0,150));
    return true;
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {
   if(is_array($this->value) && array_is_list($this->value))return $this->value[$this->cursor++]??false;
   return $this->cursor++===0?$this->value:false;
 }
 public function fetchColumn(int $column=0):mixed {$v=$this->fetch();if($v===false)return false;if(is_array($v))return array_values($v)[$column]??false;return $v;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {if(is_array($this->value)&&array_is_list($this->value))return $this->value;return $this->value===false?[]:[$this->value];}
 public function rowCount():int{return $this->rows;}
}

p5assert(ayooP5Money('580.00')===58000,'Full COD includes ₱580 total in centavos');
p5assert(ayooP5Php(58000)==='580.00','Centavo-safe PHP formatting');
foreach(['-1','100.001','1e4','1.111','nan'] as $bad)p5fails(fn()=>ayooP5Money($bad),'Invalid amount rejects '.$bad);
p5assert(ayooP5LimitCents(['rider_cod_limit'=>'2000'],['limit_override'=>null])===200000,'Default COD cap ₱2000');
p5assert(ayooP5LimitCents(['rider_cod_limit'=>'2000'],['limit_override'=>'3000.00'])===300000,'Rider override cap ₱3000');
$db=new P5MockDb();
p5assert(ayooP5Summary($db,9)['available_cod_capacity']==='0.00','Missing reserve account never creates phantom COD capacity');
$db->walletReserve['rider-cod-reserve:9']=200000;$db->walletReserve['rider-cod-reserve:10']=200000;$db->beginTransaction();
$s=ayooP5Reserve($db,'order',1,9,'800.00',109);p5assert($s['active_cod_exposure']==='800.00'&&$s['available_cod_capacity']==='1200.00','First ₱800 acceptance reserves capacity');
$s=ayooP5Reserve($db,'order',2,9,'700.00',109);p5assert($s['active_cod_exposure']==='1500.00'&&$s['available_cod_capacity']==='500.00','Second ₱700 acceptance gives ₱500 capacity');
p5fails(fn()=>ayooP5Reserve($db,'order',3,9,'700.00',109),'Third ₱700 acceptance refused with ₱500 capacity');
p5assert(count($db->ob)===2,'Rejected third booking creates no obligation');
$db->commit();p5assert(count($db->audit)===2,'One audit event per accepted COD booking');
$db->beginTransaction();$s=ayooP5Collect($db,'order',1,9,109,'800.00');$db->commit();p5assert($s['collected_cod_outstanding']==='800.00'&&$s['active_cod_exposure']==='1500.00','Collection converts exposure without double counting');
p5assert($s['next_due_utc']!==null,'Collection starts 24-hour deadline');
p5fails(function()use($db){$db->beginTransaction();try{ayooP5Collect($db,'order',1,9,109,'800.00');}finally{$db->rollBack();}},'Duplicate collection blocked');
$db->beginTransaction();$key='11111111-1111-4111-8111-111111111111';$rem=ayooP5Submit($db,9,'300.00','gcash','TEST-REF-001',$key,'Test deposit',109);$db->commit();
p5assert($rem['status']==='pending','Submission awaiting actual receipt');
p5assert(ayooP5Summary($db,9)['collected_cod_outstanding']==='800.00','Pending submission does not erase collected outstanding');
p5assert(ayooP5Summary($db,9)['requestable_remittance']==='500.00','Pending amount reserved against duplicate requests');
$db->beginTransaction();$again=ayooP5Submit($db,9,'300.00','gcash','TEST-REF-001',$key,'Test deposit',109);$db->commit();p5assert($again['id']===$rem['id'],'Identical request key idempotent');
p5assert(count($db->rem)===1,'Retry did not duplicate remittance');
p5fails(function()use($db,$key){$db->beginTransaction();try{ayooP5Submit($db,9,'301.00','gcash','TEST-REF-001',$key,'Changed',109);}finally{$db->rollBack();}},'Request key cannot be repurposed for different amount');
p5fails(function()use($db){$db->beginTransaction();try{ayooP5Review($db,3,8,true,'');}finally{$db->rollBack();}},'Missing verified receipt note refused');
$db->beginTransaction();$s=ayooP5Review($db,$rem['id'],8,true,'Manually verified in bank TEST statement.');$db->commit();
p5assert($s['collected_cod_outstanding']==='500.00'&&$s['active_cod_exposure']==='1200.00','Verified partial remittance releases only ₱300 liability');
p5assert(count($db->alloc)===1&&$db->alloc[0][2]==='300.00','Payment allocation persisted once');
p5fails(function()use($db,$rem){$db->beginTransaction();try{ayooP5Review($db,$rem['id'],8,true,'Again');}finally{$db->rollBack();}},'Repeat approval refused');
$db->beginTransaction();$s=ayooP5Collect($db,'order',2,9,109,'700.00');$db->commit();p5assert($s['collected_cod_outstanding']==='1200.00','Second store/order creates separate collection obligation');
$db->beginTransaction();$r2=ayooP5Submit($db,9,'1200.00','cash','','22222222-2222-4222-8222-222222222222','Office cash',109);$db->commit();
$db->beginTransaction();$s=ayooP5Review($db,$r2['id'],8,true,'Cash counted at AYOO TEST counter');$db->commit();
p5assert($s['collected_cod_outstanding']==='0.00'&&$s['active_cod_exposure']==='0.00','Full verified remittance releases full COD exposure');
p5assert(count($db->alloc)===3,'Oldest-due-first allocation covers multiple delivery obligations');
p5assert(count($db->rem)===2,'No duplicate confirmation postings');
$db->beginTransaction();$s=ayooP5Reserve($db,'pharmacy',91,9,'500.00',109);$db->commit();
p5assert($s['available_cod_capacity']==='1500.00','Other service COD also uses same rider cap');
$db->beginTransaction();ayooP5Release($db,'pharmacy',91,9,109);$db->commit();p5assert(ayooP5Summary($db,9)['active_cod_exposure']==='0.00','Legitimate pre-pickup release restores capacity');
$db->beginTransaction();$s=ayooP5Reserve($db,'pharmacy',91,10,'500.00',110);$db->commit();p5assert($s['active_cod_exposure']==='500.00','Reassignment after release allowed with new rider accountability');
$db->beginTransaction();ayooP5Collect($db,'pharmacy',91,10,110,'500.00');$db->commit();
p5fails(function()use($db){$db->beginTransaction();try{ayooP5Release($db,'pharmacy',91,10,110);}finally{$db->rollBack();}},'Collected cash can never be silently released');
$db->ob[array_key_first(array_filter($db->ob,fn($o)=>$o['rider_id']===10))]['due_at_utc']='2026-01-01 00:00:00';
$s=ayooP5Summary($db,10);p5assert($s['cod_restricted'] && $s['overdue_amount']==='500.00','Overdue collected COD triggers restriction');
p5fails(fn()=>ayooP5CheckOffer($db,10,'100.00'),'Overdue rider blocked for new COD');
$db->legacy=90000;$s=ayooP5Summary($db,9);p5assert($s['cod_restricted']&&$s['available_cod_capacity']==='1100.00','Unreconciled legacy exposure included and new COD restricted');
p5fails(fn()=>ayooP5CheckOffer($db,9,'100.00'),'Unreconciled legacy COD blocks new risk');
$root=dirname(__DIR__);$read=fn($file)=>(string)file_get_contents($root.'/'.$file);
p5assert(str_contains($read('api/v1/rider/orders/accept.php'),'ayooP5Reserve') && str_contains($read('api/v1/rider/pharmacy/accept.php'),'ayooP5Reserve') && str_contains($read('api/v1/rider/pabili/accept.php'),'ayooP5Reserve'),'All three services share a locked COD reservation engine');
p5assert(str_contains($read('api/v1/rider/orders/cod-received.php'),'ayooP5Collect') && !str_contains($read('api/v1/rider/orders/status.php'),'ayooP5Collect') && str_contains($read('api/v1/rider/pharmacy/status.php'),'ayooP5Collect') && str_contains($read('api/v1/rider/pabili/status.php'),'ayooP5Collect'),'Food COD requires separate rider cash confirmation; other services retain existing collection');
p5assert(str_contains($read('api/v1/_phase5_cod.php'),'FOR UPDATE') && str_contains($read('api/v1/_phase5_cod.php'),'ayooP5LockAccount'),'Row locking is implemented for COD financial mutations');
p5assert(str_contains($read('database/039_phase5_cod_accountability_test.sql'),'uq_p5_one_cod_obligation_per_delivery') && !preg_match('/^\s*(USE|DROP|DELETE|TRUNCATE|ALTER|UPDATE)\b/mi',$read('database/039_phase5_cod_accountability_test.sql')),'Schema additive and one obligation per store order');
p5assert(!str_contains($read('api/v1/_phase5_cod.php'),'ayooWalletPost') && !str_contains($read('api/v1/_phase5_cod.php'),'ayooWalletSettle'),'COD engine creates no wallet funds or provider settlements');
p5assert(str_contains($read('api/v1/rider/orders/accept.php'),"if(\$approvedTotal===false)\$approvedTotal=\$order['total']"),'Android-origin orders retain compatible backend-approved COD totals');
p5assert(!str_contains($read('api/v1/_phase5_cod.php'),'($settings[\'block_over_limit_cod\']??\'1\')===\'1\''),'COD maximum remains strict even when optional limit toggle is disabled');
p5assert(str_contains($read('admin/actions.php'),"p5_cod_incident_resolve")&&str_contains($read('admin/cod.php'),"p5_cod_incident_resolve"),'Admin incident resolution exists and requires an authorized action');
p5assert(str_contains($read('admin/actions.php'),"'cod_liability_written_off'=>false"),'Incident resolution cannot automatically write off financial obligation');
echo "ALL {$count} PHASE 5 TESTS PASSED\n";
