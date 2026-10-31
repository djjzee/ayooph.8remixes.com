<?php
declare(strict_types=1);

// Isolated read-only TEST dashboard simulator; no live DB or payment provider.
$GLOBALS['mode']=0;
function ayooFinancialLivemode():int{return (int)$GLOBALS['mode'];}
function adminTableExists(PDO $p,string $table):bool{return false;}
function ayooSpCents(mixed $amount):int {
 if(!is_numeric($amount)||(float)$amount<0)throw new RuntimeException('Invalid amount');
 return (int)round(((float)$amount)*100);
}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_finance.php';
require_once dirname(__DIR__).'/admin/_test_earnings_preview.php';
function ensure(bool $ok,string $msg):void{
 if(!$ok){fwrite(STDERR,"FAILED: $msg\n");exit(1);}
 echo "PASS: $msg\n";
}
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('CONCAT',static fn(...$a)=>implode('',$a),-1);
$pdo->exec('CREATE TABLE ayoo_sp_schema_versions(schema_version INTEGER)');
$pdo->exec('INSERT INTO ayoo_sp_schema_versions VALUES(2)');
$pdo->exec("CREATE TABLE orders(id INTEGER,status TEXT,payment_status TEXT,financial_livemode INTEGER,delivery_fee TEXT,rider_earning TEXT,tip_amount TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE ayoo_sp_orders(order_id INTEGER,execution_mode TEXT,financial_state TEXT,settlement_json TEXT,actual_cents INTEGER,handling_cents INTEGER,final_total_cents INTEGER,developer_share_bp INTEGER,secure_fee_cents INTEGER,settled_at_utc TEXT)");
$pdo->exec("CREATE TABLE ayoo_wallet_events(event_key TEXT,livemode INTEGER)");
$insertOrder=$pdo->prepare('INSERT INTO orders VALUES(?,?,?,?,?,?,?,?)');
$insertSp=$pdo->prepare('INSERT INTO ayoo_sp_orders VALUES(?,?,?,?,?,?,?,?,?,?)');
function makeOrder(PDOStatement $o,PDOStatement $s,int $id,int $retail,int $handling,int $total,string $delivery,string $rider,string $state='test_reconciled',?string $json=null,string $deliveredAt='2026-10-30 14:20:00'):void {
 $o->execute([$id,'delivered','paid',0,$delivery,$rider,'0.00',$deliveredAt]);
 $s->execute([$id,'secure_v3',$state,$json,$retail,$handling,$total,0,0,'2026-10-31 01:00:00']);
}
makeOrder($insertOrder,$insertSp,134,45500,9100,59900,'53.00','46.00');
makeOrder($insertOrder,$insertSp,131,42200,8440,56740,'61.00','54.00','test_reconciled',null,'2026-10-31 08:43:50');
$preview=adminTestEarningsPreview($pdo);
ensure($preview['count']===2,'Two unposted TEST simulations included');
ensure($preview['gross_cents']===18940,'Handling plus rider commission equals PHP 189.40');
ensure($preview['handling_cents']===17540,'TEST handling estimate PHP 175.40');
ensure($preview['rider_commission_cents']===1400,'TEST rider commissions PHP 14.00');
ensure($preview['customer_total_cents']===116640,'TEST customer order totals sum PHP 1,166.40');
ensure($preview['retail_cents']===87700,'TEST store retail purchase costs PHP 877.00');
ensure($preview['delivery_fee_cents']===11400,'Gross rider delivery fees PHP 114.00');
ensure($preview['rider_earning_cents']===10000,'TEST rider earnings PHP 100.00');
ensure($preview['retail_cents']+$preview['handling_cents']+$preview['delivery_fee_cents']+$preview['tip_cents']===$preview['customer_total_cents'],'Retail, handling and delivery reconcile to total');
ensure($preview['estimated_net_cents']===18940,'Net estimate without additional recorded costs');
$tz=new DateTimeZone('Asia/Manila');
$fri=new DateTimeImmutable('2026-10-30 00:00:00',$tz);
$sat=new DateTimeImmutable('2026-10-31 00:00:00',$tz);
$sun=new DateTimeImmutable('2026-11-01 00:00:00',$tz);
$yesterday=adminTestEarningsPreviewPeriod($preview,$fri,$sat);
$today=adminTestEarningsPreviewPeriod($preview,$sat,$sun);
$week=adminTestEarningsPreviewPeriod($preview,new DateTimeImmutable('2026-10-26 00:00:00',$tz),$sun);
$month=adminTestEarningsPreviewPeriod($preview,new DateTimeImmutable('2026-10-01 00:00:00',$tz),$sun);
ensure($yesterday['count']===1&&$yesterday['estimated_net_cents']===9800,'Yesterday Oct 30 uses delivery event, PHP 98.00');
ensure($today['count']===1&&$today['estimated_net_cents']===9140,'Today Oct 31 has PHP 91.40');
ensure($week['count']===2&&$week['estimated_net_cents']===18940,'This week aggregates both dates');
ensure($month['count']===2&&$month['estimated_net_cents']===18940,'This month aggregates both dates');
ensure($yesterday['customer_total_cents']===59900&&$yesterday['retail_cents']===45500,'Reports date filter includes correct Oct 30 TEST money flow');
ensure($today['customer_total_cents']===56740&&$today['retail_cents']===42200,'Reports date filter includes correct Oct 31 TEST money flow');
ensure($month['customer_total_cents']===116640&&count($month['rows'])===2,'Monthly detailed TEST reports include both orders');
ensure($month['rider_commission_cents']+$month['handling_cents']===$month['gross_cents'],'Gross commission and fees reconcile in period reports');
ensure($today['gross_cents']===$today['estimated_net_cents'],'Period gross/net consistent with zero recorded deductions');
ensure($yesterday['count']+$today['count']===$preview['count'],'No daily double counting');

ensure((int)$pdo->query("SELECT COUNT(*) FROM ayoo_wallet_events")->fetchColumn()===0,'Read-only estimate does not post ledger money');
makeOrder($insertOrder,$insertSp,135,42200,8440,50000,'61.00','54.00');
$p=adminTestEarningsPreview($pdo);ensure($p['count']===2&&$p['skipped']===1,'Inconsistent amounts explicitly omitted');
$pdo->exec("INSERT INTO ayoo_wallet_events VALUES('sp:v3:settlement:134',0)");
$p=adminTestEarningsPreview($pdo);ensure($p['count']===1,'Already journal-posted order excluded from simulated estimate');
$GLOBALS['mode']=1;$p=adminTestEarningsPreview($pdo);
ensure($p['count']===0&&$p['gross_cents']===0,'LIVE dashboard never shows TEST simulation');
$GLOBALS['mode']=0;
$bad=['id'=>11,'financial_livemode'=>0,'financial_state'=>'test_reconciled','status'=>'delivered',
 'payment_status'=>'paid','settlement_json'=>null,'actual_cents'=>42200,'handling_cents'=>8440,
 'final_total_cents'=>56740,'delivery_fee'=>'61.00','rider_earning'=>'54.00','tip_amount'=>'0.00',
 'pickup_expense'=>'0','developer_share_bp'=>0,'secure_fee_cents'=>0];
ensure(adminTestEarningsPreviewRow($bad)['gross_cents']===9140,'Pure estimated allocation preserves commission arithmetic');
$bad['developer_share_bp']=null;
ensure(adminTestEarningsPreviewRow($bad)===null,'Unknown developer share is never assumed zero');
$bad['developer_share_bp']=0;$bad['tip_amount']='NaN';
ensure(adminTestEarningsPreviewRow($bad)===null,'Invalid tip is rejected');
echo "TEST earnings preview read-only regression checks passed.\n";
