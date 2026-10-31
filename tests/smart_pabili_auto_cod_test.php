<?php
declare(strict_types=1);
$flag='0';$mode=0;$tests=0;
function ayooEnv(string $name,string $default=''):string {global $flag;return $name==='AYOO_V3_AUTO_COD_TEST_ENABLED'?$flag:$default;}
function ayooFinancialLivemode():int {global $mode;return $mode;}
function ayooP5Money(mixed $x):int {return (int)round(((float)$x)*100);}
function ayooSpCents(mixed $x):int {return ayooP5Money($x);}
function ayooSpV2StorePaid(PDO $pdo,int $id):bool {$q=$pdo->prepare('SELECT 1 FROM test_store_paid WHERE order_id=?');$q->execute([$id]);return (bool)$q->fetchColumn();}
function ayooSpV3HasProof(PDO $pdo,int $id,string $kind,bool $reviewed=false):bool {
 $q=$pdo->prepare('SELECT 1 FROM test_proofs WHERE order_id=? AND kind=?');
 $q->execute([$id,$kind]);return (bool)$q->fetchColumn();
}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_cod_readiness.php';
function verify(bool $value,string $message):void {
 global $tests;$tests++;
 if(!$value){fwrite(STDERR,"FAIL: $message\n");exit(1);}
 echo "PASS: $message\n";
}
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('CONCAT',fn(...$v)=>implode('',$v),-1);
$pdo->sqliteCreateFunction('CHAR_LENGTH',fn($v)=>strlen((string)$v),1);
foreach([
 "CREATE TABLE ayoo_phase5_cod_obligations(id INT,service TEXT,service_id INT,rider_id INT,approved_amount TEXT,outstanding_amount TEXT,state TEXT)",
 "CREATE TABLE ayoo_phase5_cod_remittances(id INT,rider_id INT,status TEXT,request_key TEXT,transaction_reference TEXT)",
 "CREATE TABLE ayoo_wallet_topups(reference TEXT,request_key TEXT,status TEXT,livemode INT,payment_id TEXT)",
 "CREATE TABLE ayoo_phase5_cod_allocations(remittance_id INT,obligation_id INT,allocated_amount TEXT)",
 "CREATE TABLE ayoo_sp_v3_incidents(order_id INT,status TEXT)",
 "CREATE TABLE ayoo_order_receipts(order_id INT,status TEXT)",
 "CREATE TABLE order_issues(order_id INT,status TEXT)",
 "CREATE TABLE test_store_paid(order_id INT)",
 "CREATE TABLE test_proofs(order_id INT,kind TEXT)"
] as $sql)$pdo->exec($sql);
$pdo->exec("INSERT INTO ayoo_phase5_cod_obligations VALUES(11,'order',131,3,'567.40','0.00','settled')");
$pdo->exec("INSERT INTO ayoo_phase5_cod_remittances VALUES(21,3,'confirmed','gateway-COD-123','pi_TEST123')");
$pdo->exec("INSERT INTO ayoo_wallet_topups VALUES('COD-123','codremit_3_test','paid',0,'pi_TEST123')");
$pdo->exec("INSERT INTO ayoo_phase5_cod_allocations VALUES(21,11,'567.40')");
$pdo->exec("INSERT INTO test_store_paid VALUES(131)");
foreach(['receipt','pickup_items','dropoff_package'] as $kind)$pdo->prepare("INSERT INTO test_proofs VALUES(131,?)")->execute([$kind]);
$order=['id'=>131,'rider_id'=>3,'payment_method'=>'cod','status'=>'delivered','payment_status'=>'paid',
        'financial_livemode'=>0,'actual_cents'=>42200,'handling_cents'=>8440,'final_total_cents'=>56740,
        'collected_cents'=>56740,'refunded_cents'=>0,'delivery_fee'=>'61.00','tip_amount'=>'0.00',
        'rider_cod_confirmed_at_utc'=>'2026-10-30 08:43:50','settled_at_utc'=>null];
verify(!ayooSpAutoCodTestEnabled(),'TEST flag is OFF by default');
verify(!ayooSpAutoCodReady($pdo,$order),'No posting while default OFF');
$flag='1';
verify(ayooSpAutoCodTestEnabled(),'TEST flag explicitly enabled');
verify(ayooSpAutoCodReady($pdo,$order),'Paid COD and uploaded proofs eligible without customer rating or review');
$noRating=$order;$noRating['customer_received_at_utc']=null;
verify(ayooSpAutoCodReady($pdo,$noRating),'Missing customer acknowledgment does not block verified delivery');
$mode=1;verify(!ayooSpAutoCodTestEnabled(),'Feature disabled in LIVE mode even if enabled in env');
verify(!ayooSpAutoCodReady($pdo,$order),'TEST payments never post into LIVE');$mode=0;
$pending=$order;$pending['payment_status']='unpaid';verify(!ayooSpAutoCodReady($pdo,$pending),'Unpaid order held');
$notCollected=$order;$notCollected['rider_cod_confirmed_at_utc']=null;verify(!ayooSpAutoCodReady($pdo,$notCollected),'Missing rider collection held');
$wrongTotal=$order;$wrongTotal['final_total_cents']=50000;verify(!ayooSpAutoCodReady($pdo,$wrongTotal),'Amount mismatch held');
$alreadySettled=$order;$alreadySettled['settled_at_utc']='2026-10-30 23:52:02';
verify(!ayooSpAutoCodReady($pdo,$alreadySettled),'Previously settled legacy record never re-posted');
$pdo->exec("DELETE FROM ayoo_phase5_cod_allocations");
verify(!ayooSpAutoCodReady($pdo,$order),'Zero allocated COD remittance held');
$pdo->exec("INSERT INTO ayoo_phase5_cod_allocations VALUES(21,11,'500.00')");
verify(!ayooSpAutoCodReady($pdo,$order),'Partial remittance held');
$pdo->exec("UPDATE ayoo_phase5_cod_allocations SET allocated_amount='567.40'");
$pdo->exec("UPDATE ayoo_phase5_cod_remittances SET status='pending'");
verify(!ayooSpAutoCodReady($pdo,$order),'Unconfirmed GCash payment held');
$pdo->exec("UPDATE ayoo_phase5_cod_remittances SET status='confirmed',request_key='manual-test'");
verify(!ayooSpAutoCodReady($pdo,$order),'Manual/unverified payment is not gateway verified');
$pdo->exec("UPDATE ayoo_phase5_cod_remittances SET request_key='gateway-COD-123'");
$pdo->exec("UPDATE ayoo_wallet_topups SET status='pending'");
verify(!ayooSpAutoCodReady($pdo,$order),'A gateway request without a paid PayMongo topup is held');
$pdo->exec("UPDATE ayoo_wallet_topups SET status='paid',payment_id='pi_DIFFERENT'");
verify(!ayooSpAutoCodReady($pdo,$order),'Provider payment ID mismatch is held');
$pdo->exec("UPDATE ayoo_wallet_topups SET payment_id='pi_TEST123',request_key='codremit_77_other'");
verify(!ayooSpAutoCodReady($pdo,$order),'Wrong rider COD topup is held');
$pdo->exec("UPDATE ayoo_wallet_topups SET request_key='codremit_3_test',livemode=1");
verify(!ayooSpAutoCodReady($pdo,$order),'LIVE topup cannot fund TEST order earnings');
$pdo->exec("UPDATE ayoo_wallet_topups SET livemode=0");
verify(ayooSpAutoCodReady($pdo,$order),'Fully provider-confirmed and linked test COD passes');
$pdo->exec("DELETE FROM test_proofs WHERE kind='receipt'");
verify(!ayooSpAutoCodReady($pdo,$order),'Missing receipt holds earnings');
$pdo->exec("INSERT INTO test_proofs VALUES(131,'receipt')");
$pdo->exec("INSERT INTO ayoo_order_receipts VALUES(131,'not_received')");
verify(!ayooSpAutoCodReady($pdo,$order),'Customer not-received dispute holds');
$pdo->exec("DELETE FROM ayoo_order_receipts");
$pdo->exec("INSERT INTO order_issues VALUES(131,'open')");
verify(!ayooSpAutoCodReady($pdo,$order),'Open complaint holds');
$pdo->exec("DELETE FROM order_issues");
$pdo->exec("INSERT INTO ayoo_sp_v3_incidents VALUES(131,'open')");
verify(!ayooSpAutoCodReady($pdo,$order),'Open V3 incident holds');
$pdo->exec("DELETE FROM ayoo_sp_v3_incidents");
verify(ayooSpAutoCodReady($pdo,$order),'Eligible after holds resolved');
echo "Completed $tests auto COD TEST readiness checks.\n";
