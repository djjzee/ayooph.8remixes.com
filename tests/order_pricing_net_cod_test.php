<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_order_pricing_breakdown.php';
require_once dirname(__DIR__).'/api/v1/_cod_allocation_policy.php';
function check(bool $ok,string $description):void{
 if(!$ok){fwrite(STDERR,"FAIL: ".$description."\n");exit(1);}
 echo "PASS: ".$description."\n";
}
$example=['subtotal'=>'422.00','delivery_fee'=>'51.00','tip_amount'=>'0',
  'discount_amount'=>'0','total'=>'1011.00'];
$unknown=ayooOrderPricingBreakdown($example);
check(!$unknown['reconciled']&&$unknown['difference_cents']===53800,
    '₱538 difference must be visible as unexplained, not invented commission');
$explained=ayooOrderPricingBreakdown($example,53800);
check($explained['reconciled']&&$explained['service_fee_cents']===53800,
    'Real recorded ₱538 Smart Pabili handling fee can explain total');
check($explained['high_service_fee'],'Exceptionally high service fee warns Admin/customer');
$actualStore=ayooOrderPricingBreakdown($example,0,96000);
check($actualStore['reconciled']&&$actualStore['store_adjustment_cents']===53800
    &&$actualStore['service_fee_cents']===0,
    '₱538 can be an actual cashier adjustment (₱422 estimate to ₱960 actual), not a fake AYOO fee');
$split=ayooOrderPricingBreakdown($example,11600,84400);
check($split['reconciled']&&$split['store_adjustment_cents']===42200&&$split['service_fee_cents']===11600,
    'Actual store adjustment and recorded service fee are itemized independently');

$normal=ayooOrderPricingBreakdown([
  'subtotal'=>422,'delivery_fee'=>51,'tip_amount'=>0,
  'discount_amount'=>0,'total'=>473],0);
check($normal['reconciled']&&$normal['service_fee_cents']===0,
    '₱422 items + ₱51 delivery equals ₱473 without extra charges');
$fees=ayooOrderPricingBreakdown([
  'subtotal'=>422,'delivery_fee'=>51,'tip_amount'=>20,
  'discount_amount'=>10,'total'=>533],50_00);
check($fees['reconciled']&&$fees['service_fee_cents']===5000,
    'Discount, tip, and recorded service charge reconcile exactly');
check(ayooCodNetCollectedCents(101100,4400)===96700,
    '₱1,011 actually collected minus ₱44 rider earning = ₱967 owed AYOO');
check(ayooCodNetCollectedCents(47300,4400)===42900,
    '₱473 actually collected minus ₱44 earning = ₱429 owed AYOO');
check(ayooCodNetCollectedCents(0,4400)===0,
    'Fully prepaid customer has no cash remittance');
check(ayooCodNetCollectedCents(1500,4400)===0,
    'Small partial COD cannot make net remittance negative');
$bad=false;try{ayooCodNetCollectedCents(-1,4400);}catch(InvalidArgumentException $e){$bad=true;}
check($bad,'Negative COD cash rejected');
if(extension_loaded('pdo_sqlite')){
 $pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $pdo->exec('CREATE TABLE orders(id INT PRIMARY KEY,total REAL,rider_earning REAL)');
 $pdo->exec('INSERT INTO orders VALUES(10,1011,44)');
 check(ayooCodNetExposure($pdo,'order',10,'1011.00')==='967.00',
    'Database-backed COD uses true gross cash minus earnings');
 check(ayooCodNetExposure($pdo,'order',10,'473.00')==='429.00',
    'Partial order-specific COD uses approved due, not old full order total');
}
echo "Pricing and retained COD tests passed. No financial records changed.\n";
