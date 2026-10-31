<?php
declare(strict_types=1);
if(!extension_loaded('pdo_sqlite'))throw new RuntimeException('pdo_sqlite extension is required.');
$GLOBALS['ayoo_test_mode']=0;
function ayooFinancialLivemode():int{return $GLOBALS['ayoo_test_mode'];}
function ayooPaymentIsTest():bool{return $GLOBALS['ayoo_test_mode']===0;}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_test_fund.php';
function expect(bool $okay,string $label):void {
    if(!$okay){fwrite(STDERR,'FAIL: '.$label."\n");exit(1);}
    echo 'PASS: '.$label."\n";
}
function expectFailure(callable $fn,string $label):void {
    $caught=false;try{$fn();}catch(Throwable $e){$caught=true;}
    expect($caught,$label);
}
$db=new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE system_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT)");
$db->exec("CREATE TABLE ayoo_sp_v3_attempts (order_id INTEGER, livemode INTEGER, amount_cents INTEGER,fee_cents INTEGER,status TEXT)");
$db->exec("CREATE TABLE ayoo_sp_v3_reservations (order_id INTEGER,livemode INTEGER,amount_cents INTEGER,fee_cents INTEGER,state TEXT)");
$db->exec("CREATE TABLE ayoo_sp_purchase_float_transactions (order_id INTEGER,livemode INTEGER,amount_cents INTEGER,type TEXT,status TEXT)");
$empty=ayooSpTestFundStatus($db);
expect(!$empty['configured']&&$empty['available_cents']===0,'No implicit ₱1,000,000 or fake credit before owner sets budget');
expect(ayooSpTestFundParse('50000.00')===5000000,'₱50,000 converts precisely to centavos');
expect(ayooSpTestFundParse('50.5')===5050,'One decimal means ten centavos');
expect(ayooSpTestFundParse('0')===0,'Allow zero budget when no funds committed');
expectFailure(fn()=>ayooSpTestFundParse('50000.001'),'Reject fractions below one centavo');
expectFailure(fn()=>ayooSpTestFundParse('-100'),'Reject negative value');
expectFailure(fn()=>ayooSpTestFundParse('10000000.01'),'Hard ₱10 million budget cap');
$db->exec("INSERT INTO system_settings VALUES('ayoo_sandbox_purchase_fund_cents','5000000')");
$f=ayooSpTestFundAvailable($db);
expect($f['available_cents']===5000000&&$f['spent_cents']===0,'Start with ₱50,000 fully spendable');
$db->exec("INSERT INTO ayoo_sp_v3_reservations VALUES(131,0,1000000,2000,'held')");
$f=ayooSpTestFundAvailable($db);
expect($f['reserved_cents']===1002000&&$f['available_cents']===3998000,'Reservation + QR fee reduce available funds exactly once');
$db->exec("INSERT INTO ayoo_sp_v3_attempts VALUES(131,0,1000000,2000,'succeeded')");
$db->exec("UPDATE ayoo_sp_v3_reservations SET state='submitted' WHERE order_id=131");
$f=ayooSpTestFundAvailable($db);
expect($f['spent_cents']===1002000&&$f['reserved_cents']===0&&$f['available_cents']===3998000,'Provider success moves money from reserved to spent without double charge');
$db->exec("INSERT INTO ayoo_sp_v3_reservations VALUES(132,0,150000,0,'held')");
$db->exec("INSERT INTO ayoo_sp_purchase_float_transactions VALUES(133,0,50000,'purchase','recorded')");
$db->exec("INSERT INTO ayoo_sp_v3_reservations VALUES(133,0,50000,0,'submitted')");
$f=ayooSpTestFundAvailable($db);
expect($f['spent_cents']===1052000&&$f['reserved_cents']===150000&&$f['available_cents']===3798000,'Catalog TEST orders and floating purchases share the same budget');
$db->exec("INSERT INTO ayoo_sp_v3_attempts VALUES(134,1,2000000,0,'succeeded')");
$db->exec("INSERT INTO ayoo_sp_v3_reservations VALUES(134,1,2000000,0,'held')");
$f=ayooSpTestFundAvailable($db);
expect($f['available_cents']===3798000,'LIVE money never affects virtual Sandbox balance');
$db->exec("INSERT INTO ayoo_sp_v3_attempts VALUES(135,0,300000,0,'failed')");
$f=ayooSpTestFundAvailable($db);
expect($f['available_cents']===3798000,'Failed provider outgoing does not count as spent');
$db->exec("UPDATE system_settings SET setting_value='1000000' WHERE setting_key='ayoo_sandbox_purchase_fund_cents'");
$f=ayooSpTestFundAvailable($db);
expect($f['shortfall_cents']===202000&&$f['available_cents']===0,'Fund cannot silently go negative; explicit shortfall');
$GLOBALS['ayoo_test_mode']=1;
expectFailure(fn()=>ayooSpTestFundAvailable($db),'LIVE mode cannot read virtual fund as real spendable cash');
echo "Sandbox Purchase Fund regression tests passed; no real money moved.\n";
