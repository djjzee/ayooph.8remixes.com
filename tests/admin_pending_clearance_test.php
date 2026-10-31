<?php
declare(strict_types=1);
// Isolated SQLite regression: pending TEST orders remain unposted; price
// mismatches are flagged, not added to AYOO posted income.
$GLOBALS['mode']=0;
function ayooFinancialLivemode():int{return (int)$GLOBALS['mode'];}
function adminTableExists(PDO $pdo,string $t):bool{return false;}
function ayooSpCents(mixed $x):int{return (int)round((float)$x*100);}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_finance.php';
require_once dirname(__DIR__).'/admin/_test_earnings_preview.php';
function chk(bool $ok,string $msg):void{
 if(!$ok){fwrite(STDERR,"FAILED $msg\n");exit(1);}echo "PASS $msg\n";
}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE ayoo_sp_schema_versions(schema_version INTEGER)');
$db->exec('INSERT INTO ayoo_sp_schema_versions VALUES(2)');
$db->exec('CREATE TABLE orders(id INTEGER,status TEXT,payment_status TEXT,financial_livemode INTEGER,delivery_fee TEXT,rider_earning TEXT,tip_amount TEXT,updated_at TEXT)');
$db->exec('CREATE TABLE ayoo_sp_orders(order_id INTEGER,execution_mode TEXT,financial_state TEXT,estimated_cents INTEGER,actual_cents INTEGER,handling_cents INTEGER,original_total_cents INTEGER,final_total_cents INTEGER,developer_share_bp INTEGER,secure_fee_cents INTEGER,settled_at_utc TEXT)');
$insertO=$db->prepare('INSERT INTO orders VALUES(?,?,?,?,?,?,?,?)');
$insertS=$db->prepare('INSERT INTO ayoo_sp_orders VALUES(?,?,?,?,?,?,?,?,?,?,?)');
function fixture(PDOStatement $o,PDOStatement $s,int $id,int $estimated,int $original,int $actual,int $storedFee,int $final):void{
 $o->execute([$id,'delivered','paid',0,'53.00','46.00','0.00','2026-10-31 12:16:25']);
 $s->execute([$id,'secure_v3','awaiting_clearance',$estimated,$actual,$storedFee,$original,$final,0,0,null]);
}
// Same cents and historical 20%-instead-of-10% issue as the SQL dump.
fixture($insertO,$insertS,139,7700,13770,7700,1540,14540);
fixture($insertO,$insertS,140,22900,30490,22900,4580,32780);
fixture($insertO,$insertS,141,19300,26530,19300,1930,26530);
fixture($insertO,$insertS,142,22900,30490,22900,2290,30490);
$p=adminSmartPabiliPendingPreview($db);
chk(!$p['error'] && $p['count']===4,'Four TEST delivered orders appear in pending clearance');
chk($p['valid_count']===2 && $p['review_count']===2,'Prior 20% fee mismatches excluded from potential net');
chk($p['handling_cents']===4220,'Only correct checkout fees included in forecast');
chk($p['customer_total_cents']===57020,'Valid candidate totals, not duplicate rider amounts');
$start=new DateTimeImmutable('2026-10-31 00:00:00',new DateTimeZone('Asia/Manila'));
$end=$start->modify('+1 day');
$period=adminSmartPabiliPendingPreviewPeriod($p,$start,$end);
chk($period['count']===4 && $period['review_count']===2,'Reports date filter keeps mismatches visible');
chk($period['potential_net_cents']===$p['potential_net_cents'],'Dashboard and Reports share one read-only forecast');
chk($db->query("SELECT COUNT(*) FROM ayoo_sp_orders WHERE settled_at_utc IS NOT NULL")->fetchColumn()===0,'No fake settlement or posted income created');
echo "All pending TEST clearance checks passed.\n";
