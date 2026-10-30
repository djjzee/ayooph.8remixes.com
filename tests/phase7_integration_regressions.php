<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_phase7_integrity.php';
require_once dirname(__DIR__).'/api/v1/browser/payments/_paymongo.php';
$pass=0;
function p7pass(bool $test,string $name):void{global $pass;if(!$test)throw new RuntimeException('FAIL: '.$name);$pass++;echo "PASS $name\n";}
function p7reject(callable $fn,string $name):void{$caught=false;try{$fn();}catch(RuntimeException|LogicException|InvalidArgumentException $e){$caught=true;}p7pass($caught,$name);}
class P7FakeDB extends PDO {
 public array $order=['id'=>88,'status'=>'rider_assigned','rider_id'=>12,'rider_earning'=>'83.00'];
 public array $pickup=['handed_at'=>null];
 public array $finance=['rider_base_earning'=>'63.00','pickup_distance_meters'=>4000,'pickup_eta_seconds'=>550,'pickup_incentive'=>'20.00'];
 public array $expense=['amount'=>'20.00'];
 private bool $txn=false;
 public function __construct(){}
 public function prepare(string $sql,array $opts=[]):PDOStatement|false{return new P7Stmt($this,$sql);}
 public function beginTransaction():bool{$this->txn=true;return true;}
 public function commit():bool{$this->txn=false;return true;}
 public function rollBack():bool{$this->txn=false;return true;}
 public function inTransaction():bool{return $this->txn;}
}
class P7Stmt extends PDOStatement {
 private mixed $result=false;
 public function __construct(private P7FakeDB $db,private string $sql){}
 public function execute(?array $params=null):bool{
  $s=$this->sql;$d=$this->db;$this->result=false;
  if(str_starts_with($s,'SELECT status,rider_id FROM orders'))$this->result=($params[0]===$d->order['id'])?$d->order:false;
  elseif(str_starts_with($s,'SELECT 1 FROM ayoo_phase4_pickup_state'))$this->result=$d->pickup['handed_at']!==null?1:false;
  elseif(str_starts_with($s,'SELECT rider_base_earning FROM ayoo_phase2_order_financials'))$this->result=$d->finance['rider_base_earning'];
  elseif(str_starts_with($s,'UPDATE ayoo_phase2_order_financials')){ $d->finance['pickup_distance_meters']=null;$d->finance['pickup_eta_seconds']=null;$d->finance['pickup_incentive']='0.00'; }
  elseif(str_starts_with($s,'UPDATE ayoo_phase2_operating_expenses'))$d->expense['amount']='0.00';
  elseif(str_starts_with($s,'UPDATE orders SET rider_earning'))$d->order['rider_earning']=$params[0];
  else throw new RuntimeException('Unknown test SQL: '.$s);
  return true;
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->result;}
 public function fetchColumn(int $column=0):mixed{return is_array($this->result)?(array_values($this->result)[$column]??false):$this->result;}
}
$db=new P7FakeDB();p7reject(fn()=>ayooP7ClearUnpickedPickup($db,88),'Release fix requires open transaction');
$db->beginTransaction();ayooP7ClearUnpickedPickup($db,88);$db->commit();
p7pass($db->finance['pickup_distance_meters']===null,'Pre-pickup release clears old rider distance');
p7pass($db->finance['pickup_eta_seconds']===null,'Pre-pickup release clears old ETA');
p7pass($db->finance['pickup_incentive']==='0.00','Pre-pickup release removes old unpaid incentive');
p7pass($db->expense['amount']==='0.00','AYOO operating expense reset without deleting history row');
p7pass($db->order['rider_earning']==='63.00','Order rider earnings restore frozen base amount');
$db2=new P7FakeDB();$db2->order['status']='picked_up';$db2->beginTransaction();p7reject(fn()=>ayooP7ClearUnpickedPickup($db2,88),'Pickup already completed cannot reset money');$db2->rollBack();
$db2=new P7FakeDB();$db2->pickup['handed_at']='2026-10-10 02:00:00';$db2->beginTransaction();p7reject(fn()=>ayooP7ClearUnpickedPickup($db2,88),'Verified vendor handover prevents incentive reset');$db2->rollBack();
$db2=new P7FakeDB();$db2->order['rider_id']=null;$db2->beginTransaction();p7reject(fn()=>ayooP7ClearUnpickedPickup($db2,88),'Unassigned order cannot reset allocation');$db2->rollBack();
$root=dirname(__DIR__);$read=static fn($p)=>(string)file_get_contents($root.'/'.$p);
$cancel=$read('api/v1/rider/orders/cancel.php');$accept=$read('api/v1/rider/orders/accept.php');$finance=$read('api/v1/_phase6_settlement.php');$webhook=$read('api/v1/browser/payments/webhook.php');$signature=$read('api/v1/browser/payments/_paymongo.php');
p7pass(strpos($cancel,'ayooP7ClearUnpickedPickup($pdo,$orderId)')<strpos($cancel,"UPDATE orders SET rider_id=NULL"),'Stale incentives reset before rider assignment is cleared');
p7pass(str_contains($accept,'UPDATE amount=VALUES(amount)'),'Rider reassignment refreshes operating expense');
p7pass(str_contains($accept,'ayooP3Money(')&&str_contains($accept,'rider_base_earning'),'Rider payout recomputes in integer-centavo arithmetic');
p7pass(str_contains($finance,"SELECT UNIX_TIMESTAMP(created_at) FROM order_status_history WHERE order_id=? AND status='delivered'")&&!str_contains($finance,'ayooP6NextEligibleUtc((string)$o[\'updated_at\']'),'Immutable delivered status drives settlement eligibility');
p7pass(str_contains($finance,'No verified delivery status event'),'Legacy missing delivery event held for manual review');
p7pass(str_contains($webhook,'if (ayooEnvironmentIsTest() && $livemode)'),'TEST rejects live provider events');
p7pass(str_contains($webhook,"(bool)\$session['livemode'] !== \$livemode"),'Payment intent must match stored payment session mode');
$cfg=['livemode'=>false,'webhook_secret'=>'test-fake-key'];$raw='{"data":{"id":"evt_test"}}';$ts=(string)time();$sig=hash_hmac('sha256',$ts.'.'.$raw,'test-fake-key');
p7pass(ayooPaymongoVerifySignature($raw,'t='.$ts.',te='.$sig,$cfg),'Current signed TEST event accepted');
p7pass(!ayooPaymongoVerifySignature($raw,'t=non_numeric,te='.hash_hmac('sha256','non_numeric.'.$raw,'test-fake-key'),$cfg),'Non-numeric signed timestamp rejected');
p7pass(!ayooPaymongoVerifySignature($raw,'t=1,te='.hash_hmac('sha256','1.'.$raw,'test-fake-key'),$cfg),'Stale signed event rejected');
p7pass(!ayooPaymongoVerifySignature($raw.'tampered','t='.$ts.',te='.$sig,$cfg),'Altered signed payload rejected');
p7pass(!str_contains($read('api/v1/rider/orders/status.php'),'ayooP5Collect')&&str_contains($read('api/v1/rider/orders/cod-received.php'),'ayooP5Collect')&&!str_contains($read('api/v1/rider/orders/cod-received.php'),'ayooP5Review'),'COD collection requires separate rider confirmation and does not settle remittance');
p7pass(str_contains($read('api/v1/wallet/withdraw.php'),'cod_reserve_gap')&&str_contains($read('api/v1/wallet/withdraw.php'),'collected_cod_outstanding'),'Cash-backed wallet withdrawal checks COD debt and allocation');
p7pass(str_contains($read('api/v1/rider/finance/payout.php'),'not cash-backed'),'TEST accounting-only rider earnings cannot be withdrawn');
p7pass(str_contains($read('api/v1/_phase4_handover.php'),'FOR UPDATE')&&str_contains($read('api/v1/_phase4_handover.php'),'ayooPhase4ValidateHandover'),'Vendor handover still requires locked-order authorization');
p7pass(!str_contains($finance,'ayooPaymongoApi(')&&!str_contains($finance,'ayooWalletDispatchWithdrawal'),'TEST settlement still cannot initiate real payment');
echo "ALL $pass PHASE 7 OFFLINE REGRESSION TESTS PASSED\n";
