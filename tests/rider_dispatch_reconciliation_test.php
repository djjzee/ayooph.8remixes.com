<?php
declare(strict_types=1);
// Isolated in-memory DB regression tests for the COD eligibility gate.
// Does NOT connect to the AYOO production environment and never changes real orders.
if(!extension_loaded('pdo_sqlite')){fwrite(STDERR,"ERROR: pdo_sqlite is required for the dispatch regression suite.\n");exit(1);}
$mode=0; $storePaid=true;
function ayooFinancialLivemode():int {return (int)$GLOBALS['mode'];}
function ayooSpV2StorePaid(PDO $pdo,int $order):bool {return (bool)$GLOBALS['storePaid'];}
function ayooSpV3HasProof(PDO $pdo,int $order,string $kind,bool $reviewed=false):bool {
    $q=$pdo->prepare("SELECT 1 FROM ayoo_sp_v3_proofs WHERE order_id=? AND kind=? AND state IN ('uploaded','reviewed') LIMIT 1");
    $q->execute([$order,$kind]);
    return (bool)$q->fetchColumn();
}
require_once dirname(__DIR__).'/api/v1/_smart_dispatch_reconciliation.php';

$pdo=new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$schema=[
    'CREATE TABLE orders(id INTEGER PRIMARY KEY,rider_id INT,financial_livemode INT,payment_method TEXT,payment_status TEXT,status TEXT)',
    'CREATE TABLE ayoo_sp_orders(order_id INT,execution_mode TEXT,actual_cents INT,final_total_cents INT,collected_cents INT,refunded_cents INT,rider_cod_confirmed_at_utc TEXT,settled_at_utc TEXT)',
    'CREATE TABLE ayoo_phase5_cod_obligations(id INTEGER PRIMARY KEY AUTOINCREMENT,service TEXT,service_id INT,rider_id INT,state TEXT,outstanding_amount NUMERIC)',
    'CREATE TABLE ayoo_order_receipts(order_id INT,status TEXT)',
    'CREATE TABLE ayoo_sp_v3_incidents(order_id INT,status TEXT)',
    'CREATE TABLE ayoo_sp_v3_proofs(order_id INT,kind TEXT,state TEXT)'
];
foreach($schema as $query)$pdo->exec($query);
$pdo->exec("INSERT INTO orders VALUES(131,3,0,'cod','paid','delivered')");
$pdo->exec("INSERT INTO ayoo_sp_orders VALUES(131,'secure_v3',42200,56740,56740,0,'2026-10-30 08:43:50',NULL)");
$pdo->exec("INSERT INTO ayoo_phase5_cod_obligations(service,service_id,rider_id,state,outstanding_amount) VALUES('order',131,3,'settled',0)");
$pdo->exec("INSERT INTO ayoo_order_receipts VALUES(131,'waiting')");
$pdo->exec("INSERT INTO ayoo_sp_v3_proofs VALUES(131,'receipt','uploaded'),(131,'pickup_items','uploaded'),(131,'dropoff_package','uploaded')");
$check=function():bool{return ayooSmartDispatchHasShoppingRisk($GLOBALS['pdo'],3,'order',999);};
$assert=function(bool $expected,string $name)use($check):void{
    static $number=0; $number++;
    $actual=$check();if($actual!==$expected)throw new RuntimeException("FAIL #$number $name: risk=".($actual?'true':'false')." expected=".($expected?'true':'false'));
    echo "PASS #$number $name\n";
};
$assert(false,'Verified full COD remittance, proof uploads, paid store, no customer rating: next job eligible');
// The COD ledger, not a global settlement timestamp, owns the capacity
// reservation. Collected/partial obligations count against available capacity
// and overdue checks run in the separate Phase 5 new-booking gate.
$pdo->exec("UPDATE ayoo_phase5_cod_obligations SET state='collected',outstanding_amount=567.40");
$assert(false,'Collected COD exposure is capacity-reserved, not globally blocked');
$pdo->exec("UPDATE ayoo_phase5_cod_obligations SET state='partial',outstanding_amount=200.00");
$assert(false,'Partial COD remittance leaves reserved exposure; other capacity remains usable');
$pdo->exec("UPDATE ayoo_phase5_cod_obligations SET state='reserved'");
$assert(true,'Unconfirmed COD collection still blocks');
$pdo->exec("UPDATE ayoo_phase5_cod_obligations SET state='disputed'");
$assert(true,'Disputed COD still blocks even with remaining capacity');
$pdo->exec("UPDATE ayoo_phase5_cod_obligations SET state='settled',outstanding_amount=2");
$assert(true,'Settled ledger with nonzero outstanding is invalid and blocks');
$pdo->exec("UPDATE ayoo_phase5_cod_obligations SET outstanding_amount=0");
$storePaid=false;
$assert(true,'Unverified store purchase still blocks');
$storePaid=true;
$pdo->exec("UPDATE ayoo_sp_v3_proofs SET state='rejected' WHERE kind='receipt'");
$assert(true,'Rejected receipt proof still blocks');
$pdo->exec("UPDATE ayoo_sp_v3_proofs SET state='uploaded' WHERE kind='receipt'");
$pdo->exec("DELETE FROM ayoo_sp_v3_proofs WHERE kind='pickup_items'");
$assert(true,'Missing pickup photo still blocks');
$pdo->exec("INSERT INTO ayoo_sp_v3_proofs VALUES(131,'pickup_items','uploaded')");
$pdo->exec("UPDATE ayoo_order_receipts SET status='not_received'");
$assert(true,'Customer reported not received still blocks');
$pdo->exec("UPDATE ayoo_order_receipts SET status='waiting'");
$pdo->exec("INSERT INTO ayoo_sp_v3_incidents VALUES(131,'open')");
$assert(true,'Open investigation still blocks');
$pdo->exec("DELETE FROM ayoo_sp_v3_incidents");
$pdo->exec("UPDATE ayoo_sp_orders SET collected_cents=56739");
$assert(true,'Collected total mismatch blocks');
$pdo->exec("UPDATE ayoo_sp_orders SET collected_cents=56740,rider_cod_confirmed_at_utc=NULL");
$assert(true,'Missing rider COD confirmation blocks');
$pdo->exec("UPDATE ayoo_sp_orders SET rider_cod_confirmed_at_utc='2026-10-30 08:43:50'");
$pdo->exec("UPDATE orders SET payment_status='unpaid'");
$assert(false,'Stale unpaid flag alone cannot block COD when receipt, cash and obligation are independently verified');
$pdo->exec("UPDATE orders SET payment_status='paid'");
$pdo->exec("UPDATE ayoo_sp_orders SET execution_mode='operational'");
$assert(true,'Legacy operational shopping advances still require separate fund reconciliation');
$pdo->exec("UPDATE ayoo_sp_orders SET execution_mode='secure_v3'");
$pdo->exec("UPDATE orders SET payment_method='wallet',payment_status='unpaid'");
$assert(true,'Unpaid wallet order still blocks because no COD ledger backs the risk');
$pdo->exec("UPDATE orders SET payment_status='paid'");
$assert(false,'Fully prepaid shopping with purchase and delivery proof does not block new job');
$pdo->exec("UPDATE orders SET payment_method='cod'");
$mode=1;
$assert(false,'Old TEST order does not block LIVE rider job');
$mode=0;
$pdo->exec("UPDATE ayoo_sp_orders SET settled_at_utc='2026-10-30 09:00:00'");
$assert(false,'Fully settled order no longer needs a hold');
$pdo->exec("UPDATE ayoo_sp_orders SET settled_at_utc=NULL");
$assert(false,'Cleared TEST COD still eligible without customer rating');
$pdo->exec("DELETE FROM ayoo_phase5_cod_obligations");
$assert(true,'Delivered COD with no reservation ledger never bypasses financial controls');
echo "All reconciliation eligibility regression tests passed.\n";
