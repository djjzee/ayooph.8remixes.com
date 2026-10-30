<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_phase4_handover.php';
$pass=0;
function p4ok(bool $cond,string $name): void {global $pass;if(!$cond)throw new RuntimeException('FAIL: '.$name);$pass++;echo 'PASS '.$name."\n";}
function p4reject(callable $fn,string $name):void {$rejected=false;try{$fn();}catch(InvalidArgumentException|RuntimeException $e){$rejected=true;}p4ok($rejected,$name);}
$o=['id'=>101,'order_no'=>'AY-261010-AB1234','vendor_id'=>9,'rider_id'=>55,'status'=>'rider_assigned','fulfillment_method'=>'delivery'];
ayooPhase4ValidateHandover($o,9,55,2);p4ok(true,'Current assignment + valid state allowed');
p4reject(fn()=>ayooPhase4ValidateHandover($o,8,55,2),'Wrong vendor refused');
p4reject(fn()=>ayooPhase4ValidateHandover($o,9,54,2),'Previous rider refused');
p4reject(fn()=>ayooPhase4ValidateHandover($o,9,0,2),'Rider ID missing refused');
p4reject(fn()=>ayooPhase4ValidateHandover([...$o,'status'=>'cancelled'],9,55,2),'Cancelled refused');
p4reject(fn()=>ayooPhase4ValidateHandover([...$o,'status'=>'picked_up'],9,55,2),'Already picked up refused');
p4reject(fn()=>ayooPhase4ValidateHandover([...$o,'status'=>'preparing'],9,55,2),'Preparing refused');
p4reject(fn()=>ayooPhase4ValidateHandover([...$o,'status'=>'ready_for_pickup'],9,55,2),'No assigned rider status refused');
p4reject(fn()=>ayooPhase4ValidateHandover([...$o,'fulfillment_method'=>'pickup'],9,55,2),'Customer pickup cannot use rider handover');
p4reject(fn()=>ayooPhase4ValidateHandover([...$o,'rider_id'=>null],9,55,2),'Unassigned order refused');
p4reject(fn()=>ayooPhase4ValidateHandover($o,9,55,0),'Empty bag count refused');
p4reject(fn()=>ayooPhase4ValidateHandover($o,9,55,100),'Bag count max enforced');
ayooPhase4ValidateHandover($o,9,55,99);p4ok(true,'Maximum permitted bags accepted');
p4ok(ayooPhase4OrderNo($o)==='AY-261010-AB1234','Existing order number preserved');
p4reject(fn()=>ayooPhase4OrderNo(['order_no'=>'']),'Order number missing rejected');
p4ok(ayooPhase4CheckoutReference('Browser multi-store checkout WEB-261010143312-A1B2. Other items')==='WEB-261010143312-A1B2','Parent checkout reference extracted');
p4ok(ayooPhase4CheckoutReference('No checkout reference')===null,'No invented parent reference');

// Transactional memory simulator verifies code paths without a MySQL driver (not a database lock test).
class P4DB extends PDO {
    public array $order;
    public array $pickup;
    public array $events=[],$history=[],$messages=[];
    private bool $in=false;
    private ?array $before=null;
    public function __construct(array $o){$this->order=$o;$this->pickup=['order_id'=>$o['id'],'vendor_id'=>$o['vendor_id'],'ready_at'=>'2026-10-10 00:00:00','ready_by_user_id'=>100,'handed_at'=>null,'rider_id'=>null,'bag_count'=>null,'handed_by_user_id'=>null];}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new P4Stmt($this,$query);}
    public function beginTransaction():bool{$this->before=unserialize(serialize([$this->order,$this->pickup,$this->events,$this->history,$this->messages]));$this->in=true;return true;}
    public function commit():bool{$this->in=false;$this->before=null;return true;}
    public function rollBack():bool{if($this->before){[$this->order,$this->pickup,$this->events,$this->history,$this->messages]=$this->before;}$this->in=false;return true;}
    public function inTransaction():bool{return $this->in;}
}
class P4Stmt extends PDOStatement {
    private mixed $value=false;
    private int $count=0;
    public function __construct(private P4DB $db, private string $sql){}
    public function execute(?array $params=null):bool {
        $sql=$this->sql;$args=$params??[];$o=&$this->db->order;$p=&$this->db->pickup;$this->value=false;$this->count=0;
        if(str_starts_with($sql,'SELECT id,order_no,vendor_id,rider_id,status,fulfillment_method FROM orders')){$this->value=((int)$args[0]===$o['id'] && (int)$args[1]===$o['vendor_id'])?$o:false;}
        elseif(str_starts_with($sql,'SELECT rider_id FROM ayoo_phase4_pickup_state')){$this->value=((int)$args[0]===$o['id'] && $p['handed_at']!==null)?['rider_id'=>$p['rider_id']]:false;}
        elseif(str_starts_with($sql,'SELECT ready_at FROM ayoo_phase4_pickup_state')){$this->value=((int)$args[0]===$o['id'] && (int)$args[1]===$o['vendor_id'] && $p['ready_at']!==null)?['ready_at'=>$p['ready_at']]:false;}
        elseif(str_starts_with($sql,'UPDATE ayoo_phase4_pickup_state')){if($p['handed_at']===null && (int)$args[3]===$o['id'] && (int)$args[4]===$o['vendor_id']){$p['handed_at']='2026-10-10 00:02:00';$p['rider_id']=(int)$args[0];$p['handed_by_user_id']=(int)$args[1];$p['bag_count']=(int)$args[2];$this->count=1;}}
        elseif(str_starts_with($sql,'UPDATE orders SET status=')){if((int)$args[0]===$o['id'] && (int)$args[1]===$o['vendor_id'] && (int)$args[2]===$o['rider_id'] && $o['status']==='rider_assigned'){$o['status']='picked_up';$this->count=1;}}
        elseif(str_starts_with($sql,'SELECT u.name FROM riders')){$this->value=['name'=>'Test Rider'];}
        elseif(str_starts_with($sql,'INSERT INTO ayoo_phase4_pickup_events')){$this->db->events[]=['event'=>'handed','rider_id'=>$args[3]];$this->count=1;}
        elseif(str_starts_with($sql,'INSERT INTO order_status_history')){$this->db->history[]=['status'=>'picked_up','actor'=>$args[1]];$this->count=1;}
        elseif(str_starts_with($sql,'SELECT o.id,o.order_no,o.status,o.payment_method')){$this->value=[...$o,'payment_method'=>'cod','payment_status'=>'unpaid','total'=>580,'delivery_address'=>'Test','business_name'=>'Demo Store','rider_name'=>'Test Rider'];}
        elseif(str_starts_with($sql,'INSERT IGNORE INTO order_messages')){$this->db->messages[]=$args;$this->count=1;}
        else throw new RuntimeException('Unexpected mock SQL: '.substr($sql,0,130));
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->value;}
    public function fetchColumn(int $column=0):mixed{return $this->value===false?false:array_values((array)$this->value)[$column];}
    public function rowCount():int{return $this->count;}
}
$db=new P4DB($o);$db->beginTransaction();$result=ayooPhase4ConfirmHandover($db,101,9,200,55,3);$db->commit();
p4ok($result['order_no']==='AY-261010-AB1234' && $result['bag_count']===3,'Successful handover retains reference and bag quantity');
p4ok($db->order['status']==='picked_up','Handover changes legacy order status atomically');
p4ok($db->pickup['rider_id']===55 && $db->pickup['handed_by_user_id']===200,'Audit state retains verified rider and authenticated vendor staff');
p4ok(count($db->events)===1 && count($db->history)===1,'One append-only event + legacy history status');
p4ok(count($db->messages)===1,'Customer conversation message enqueued');
p4reject(fn()=>ayooPhase4ConfirmHandover($db,101,9,200,55,3),'Double pickup confirmation refused');
p4ok(count($db->events)===1,'Double pickup creates no new events');
foreach ([['vendor_id',10,9,55,'Cross-vendor'],['rider_id',56,9,55,'Reassignment'],['status','cancelled',9,55,'Cancellation']] as $case) {
    [$key,$value,$vid,$rid,$name]=$case;
    $target=new P4DB([...$o,$key=>$value]);$target->beginTransaction();
    p4reject(fn()=>ayooPhase4ConfirmHandover($target,101,$vid,200,$rid,2),$name.' rejected inside transaction');
    $target->rollBack();
    p4ok($target->pickup['handed_at']===null && count($target->events)===0 && $target->order['status']!== 'picked_up',$name.' cannot cause partial write');
}
$broken=new P4DB($o);$broken->pickup['ready_at']=null;$broken->beginTransaction();p4reject(fn()=>ayooPhase4ConfirmHandover($broken,101,9,200,55,1),'Missing verified vendor READY refused');$broken->rollBack();p4ok($broken->pickup['handed_at']===null,'No handover written on missing READY');

$root=dirname(__DIR__);$read=static fn(string $x)=>(string)file_get_contents($root.'/'.$x);
$source=$read('api/v1/rider/orders/status.php');$vendor=$read('vendor/action.php');$admin=$read('admin/actions.php');$sql=$read('database/038_phase4_handover_test.sql');
p4ok(str_contains($source,"$".'newStatus'."==='picked_up'") && str_contains($source,'ayooPhase4HasHandover'),'Legacy rider picked_up blocked and ON_THE_WAY needs release');
p4ok(str_contains($vendor,'vendorValidateCsrf') && str_contains($vendor,'ayooPhase4ConfirmHandover'),'Vendor handover requires existing CSRF and vendor session');
p4ok(str_contains($admin,'Admin cannot bypass pickup verification'),'Admin pickup override bypass blocked');
p4ok(str_contains($sql,'PRIMARY KEY') && str_contains($sql,'FOREIGN KEY') && !preg_match('/^\s*(USE|DROP|DELETE|TRUNCATE)\s/mi',$sql),'Migration additive with unique order and referenced data');
p4ok(!str_contains($read('api/v1/_phase4_handover.php'),'ayooWalletSettle'),'Handover engine does not invoke wallets or settlement');
p4ok(str_contains($read('api/v1/rider/_rider.php'),'pickup_reference') && str_contains($read('api/v1/rider/orders/accept.php'),"'order_no'"),'Rider API keeps original order number');
echo "ALL $pass PHASE 4 CHECKS PASSED\n";
