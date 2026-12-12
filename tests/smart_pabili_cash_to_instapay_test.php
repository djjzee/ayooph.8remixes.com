<?php
declare(strict_types=1);

// Isolated eligibility test. No provider calls or production connections.
function ayooEnv(string $key,string $default=''):string {return $GLOBALS['env'][$key]??$default;}
function ayooIpLiveSelected():bool {return true;}
function ayooFinancialLivemode():int {return 1;}
function ayooSpCents(mixed $amount):int {return (int)round((float)$amount*100);}
function ayooSpV3CanCheckout(PDO $pdo):bool {return true;}
function ayooSpV3Settings(PDO $pdo):array {return ['fee_reserve'=>1000,'personal_cap'=>30000,'pilot_areas'=>'Test'];}
function ayooIpLiveRecipientEligible(PDO $pdo,array $recipient):bool {return true;}
function ayooIpVerifiedSeller(PDO $pdo,int $vendor,string $fingerprint):array {return [];}
function ayooSpCashClaimed(PDO $pdo,int $order):bool {return $GLOBALS['claimed'];}
function ayooSpV2PaidByFloat(PDO $pdo,int $order):bool {return false;}

require_once dirname(__DIR__).'/api/v1/_smart_pabili_v3_orders.php';
$env=[
    'AYOO_V3_LIVE_COD_BOOKING_SCOPE'=>'1',
    'AYOO_V3_LIVE_COD_PILOT_ENABLED'=>'1',
    'AYOO_V3_LIVE_COD_PILOT_MAX_CENTS'=>'2500',
];
$claimed=false;
$order=['id'=>215,'vendor_id'=>189,'rider_id'=>3,'status'=>'rider_assigned','payment_status'=>'unpaid',
    'financial_livemode'=>1,'subtotal'=>'20.00','payment_method'=>'cod',
    'prepaid_provider_reference'=>'live-cod-rider-cash:no-customer-prepayment'];
$db=new PDO('sqlite::memory:');
$db->exec("
 CREATE TABLE ayoo_sp_v3_stores(vendor_id INTEGER, enabled INTEGER, frozen INTEGER, pilot_area TEXT);
 CREATE TABLE ayoo_sp_v3_recipients(vendor_id INTEGER, kind TEXT, status TEXT, fingerprint TEXT);
 CREATE TABLE ayoo_sp_orders(order_id INTEGER, state TEXT, actual_cents INTEGER, receipt_path TEXT);
 CREATE TABLE ayoo_sp_purchase_funding(order_id INTEGER, state TEXT);
 CREATE TABLE ayoo_sp_v3_attempts(order_id INTEGER);
 CREATE TABLE ayoo_sp_requests(order_id INTEGER, status TEXT);
 INSERT INTO ayoo_sp_v3_stores VALUES(189,1,0,'Test');
 INSERT INTO ayoo_sp_v3_recipients VALUES(189,'personal_gcash','approved','fixture');
 INSERT INTO ayoo_sp_orders VALUES(215,'shopping',NULL,NULL);
 INSERT INTO ayoo_sp_purchase_funding VALUES(215,'awaiting_advance');
");
$assertSwitch=static function(bool $expected,string $label)use($db,$order):void {
    if(ayooSpV3CashCodCanSwitchToInstapay($db,$order)!==$expected)throw new RuntimeException($label);
};
$assertSwitch(false,'₱20 and ₱10 fee exceed a ₱25 cap');
$env['AYOO_V3_LIVE_COD_PILOT_MAX_CENTS']='3000';
$assertSwitch(true,'An unpaid assigned booking can use AYOO Funds after the ₱30 cap is available');
$claimed=true;
$assertSwitch(false,'A cash claim prevents switching');
$claimed=false;
$db->exec("INSERT INTO ayoo_sp_requests VALUES(215,'pending')");
$assertSwitch(false,'An unresolved customer decision prevents switching');
$db->exec("UPDATE ayoo_sp_requests SET status='approved'");
$db->exec('INSERT INTO ayoo_sp_v3_attempts VALUES(215)');
$assertSwitch(false,'Any prior transfer attempt prevents switching');
echo "PASS: Existing COD can switch only with an eligible seller, sufficient cap and no prior purchase.\n";
