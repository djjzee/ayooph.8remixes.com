<?php
declare(strict_types=1);
// No production connection or financial writes. Run: php tests/smart_pabili_checkout_fee_consistency_test.php
function ayooSpCents(mixed $value):int {return (int)round((float)$value*100);}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_v2.php';
function verifyFee(bool $ok,string $message):void {
 if(!$ok){fwrite(STDERR,'FAIL: '.$message."\n");exit(1);}
 echo 'PASS: '.$message."\n";
}
$pdo=(new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
// The uninitialized PDO deliberately causes V2's config loader to use its
// 20% default; this proves the second config cannot replace checkout's 10%.
$order=['id'=>5,'payment_method'=>'cod','delivery_fee'=>'53.00','tip_amount'=>'0.00'];
$shopping=['estimated_cents'=>22900,'original_total_cents'=>30490,
 'handling_cents'=>4580,'collected_cents'=>0,'refunded_cents'=>0];
verifyFee(ayooSpV2CheckoutHandling($order,$shopping)===2290,'Checkout-approved fee survives an old 20% rider markup');
$p=ayooSpV2Pricing($pdo,$order,$shopping,22900);
verifyFee($p['markup_cents']===2290&&$p['customer_total_cents']===30490
 &&$p['cod_due_cents']===30490&&$p['markup_basis_points']===1000,
 '₱229 + ₱22.90 Service fee + ₱53 delivery = ₱304.90, not ₱327.80');
$p=ayooSpV2Pricing($pdo,$order,$shopping,20000);
verifyFee($p['customer_total_cents']===27590&&$p['markup_cents']===2290,
 'Actual lower cashier price changes merchandise only; no second fee');
$prepaid=$shopping;$prepaid['collected_cents']=30490;
$p=ayooSpV2Pricing($pdo,$order,$prepaid,20000);
verifyFee($p['cod_due_cents']===0&&$p['refund_to_ayoo_pay_cents']===2900,
 'Prepaid order does not create duplicate cash collection and refunds unused money');
$legacy=['handling_cents'=>2290,'collected_cents'=>0,'refunded_cents'=>0];
verifyFee(ayooSpV2CheckoutHandling($order,$legacy)===2290,
 'Old orders without checkout snapshot retain their recorded fee, not a new rate');
$invalid=$shopping;$invalid['original_total_cents']=25000;
$rejected=false;try{ayooSpV2CheckoutHandling($order,$invalid);}catch(RuntimeException $e){$rejected=true;}
verifyFee($rejected,'Inconsistent original totals fail closed, not silently repriced');
echo "All Smart Pabili checkout/COD fee regression checks passed.\n";
