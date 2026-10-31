<?php
declare(strict_types=1);
if(!extension_loaded('pdo_sqlite'))throw new RuntimeException('PDO SQLite required');
$GLOBALS['test_mode']=0;
$GLOBALS['pilot_enabled']='0';
function ayooFinancialLivemode():int{return $GLOBALS['test_mode'];}
function ayooEnv(string $key,string $default=''):string{return $GLOBALS['pilot_enabled']??$default;}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_order_gcash.php';
class TestDb extends PDO {
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
}
function must(bool $yes,string $message):void {
    if(!$yes){fwrite(STDERR,"FAIL: $message\n");exit(1);}
    echo "PASS: $message\n";
}
function ayooWalletPost(PDO $pdo,string $key,array $deltas,string $description):bool {
    must($pdo->inTransaction(),'Ledger must be transactional');
    must(array_sum($deltas)===0,'Ledger entry must balance');
    $q=$pdo->prepare('SELECT id FROM ayoo_wallet_events WHERE event_key=? AND livemode=0');
    $q->execute([$key]);if($q->fetchColumn())return false;
    $pdo->prepare('INSERT INTO ayoo_wallet_events(event_key,livemode) VALUES (?,0)')->execute([$key]);
    foreach($deltas as $account=>$amount){
        $pdo->prepare('INSERT INTO mock_ledger VALUES(?,?,?)')->execute([$key,$account,$amount]);
    }
    return true;
}
$pdo=new TestDb('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('UTC_TIMESTAMP',fn($precision=0)=>'2026-10-31 00:00:00',1);
$pdo->exec('CREATE TABLE orders(id INTEGER PRIMARY KEY,customer_id INT,status TEXT,payment_method TEXT,financial_livemode INT,payment_status TEXT)');
$pdo->exec('CREATE TABLE ayoo_sp_orders(order_id INT,execution_mode TEXT,final_total_cents INT,collected_cents INT,refunded_cents INT,settled_at_utc TEXT,updated_at_utc TEXT)');
$pdo->exec('CREATE TABLE ayoo_wallet_events(id INTEGER PRIMARY KEY,event_key TEXT UNIQUE,livemode INT)');
$pdo->exec('CREATE TABLE mock_ledger(event_key TEXT,account_key TEXT,amount_cents INT)');
function addOrder(TestDb $pdo,int $id,int $customer,int $total,string $status='picked_up'):void {
    $pdo->prepare("INSERT INTO orders VALUES(?,?,?,'cod',0,'unpaid')")->execute([$id,$customer,$status]);
    $pdo->prepare("INSERT INTO ayoo_sp_orders(order_id,execution_mode,final_total_cents,collected_cents,refunded_cents) VALUES(?,'secure_v3',?,0,0)")->execute([$id,$total]);
}
function pay(TestDb $pdo,int $orderId,int $amount,int $customer,int $ref):array {
    $topup=['reference'=>'ORDERPAY-'.$ref,'request_key'=>'orderpay_'.$orderId.'_02a179aefc452e909a','user_id'=>$customer,'livemode'=>0,'amount_cents'=>$amount];
    $pdo->beginTransaction();try{$result=ayooSpOrderGcashApply($pdo,$topup,$amount);$pdo->commit();return $result;}
    catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function collected(TestDb $pdo,int $id):int {
    $q=$pdo->prepare('SELECT collected_cents FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);return (int)$q->fetchColumn();
}
addOrder($pdo,131,14,64100);
$p=pay($pdo,131,50000,14,1);
must($p['applied_cents']===50000&&$p['cod_due_cents']===14100,'Partial ₱500 paid, ₱141 rider residual');
must(collected($pdo,131)===50000,'Partial provider payment credited once');
$p=pay($pdo,131,50000,14,1);
must(!empty($p['already_applied'])&&collected($pdo,131)===50000,'Same payment replay does not duplicate collected balance');
$p=pay($pdo,131,14100,14,2);
must($p['cod_due_cents']===0&&collected($pdo,131)===64100,'Second verified payment clears outstanding balance');
$q=$pdo->query("SELECT payment_status FROM orders WHERE id=131");
must($q->fetchColumn()==='paid','Fully paid TEST order status marked paid');
addOrder($pdo,132,14,64100);
$p=pay($pdo,132,70000,14,3);
must($p['applied_cents']===64100&&$p['wallet_credit_cents']===5900,'Overpayment ₱59 enters AYOO Pay not order');
must(collected($pdo,132)===64100,'Overpayment does not inflate collected order balance');
addOrder($pdo,133,14,64100,'delivered');
$p=pay($pdo,133,64100,14,4);
must($p['applied_cents']===0&&$p['wallet_credit_cents']===64100,'Late payment on already delivered order returned fully to AYOO Pay');
must(collected($pdo,133)===0,'Closed order cannot be rewritten as paid');
addOrder($pdo,134,14,64100);
$p=pay($pdo,134,64100,15,5);
must($p['wallet_credit_cents']===64100&&collected($pdo,134)===0,'Wrong customer cannot fund someone else order');
$sum=(int)$pdo->query('SELECT COALESCE(SUM(amount_cents),0) FROM mock_ledger')->fetchColumn();
must($sum===0,'All simulated provider receipt journal postings balance');
$GLOBALS['test_mode']=1;
try{pay($pdo,134,64100,14,6);throw new RuntimeException('LIVE payment unexpectedly accepted');}
catch(RuntimeException $e){must(str_contains($e->getMessage(),'mode'),'LIVE mode rejected despite valid TEST topup');}
$GLOBALS['test_mode']=0;
must(!$pdo->inTransaction(),'No transaction left open after duplicate or rejected payment');
echo "Order-linked TEST GCash SQL accounting checks passed. No external money sent.\n";
