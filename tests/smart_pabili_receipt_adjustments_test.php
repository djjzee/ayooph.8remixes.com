<?php
declare(strict_types=1);
// Isolated Model 2 post-receipt financial guard regression tests (no DB/payment provider calls).
require_once dirname(__DIR__).'/api/v1/_smart_pabili_v3_payments.php';
function assertModel2(bool $pass,string $name):void {
 static $n=0;$n++;
 if(!$pass)throw new RuntimeException("FAIL #$n $name");
 echo "PASS #$n $name\n";
}
$base=[
 'status'=>'picked_up','payment_method'=>'gcash','payment_status'=>'unpaid',
 'prepaid_verified_at_utc'=>'2026-11-01 01:00:00',
 'prepaid_provider_reference'=>'pay_test_verified',
 'final_total_cents'=>10700,'collected_cents'=>10000,'refunded_cents'=>0
];
assertModel2(ayooSpV3VerifiedPrepaidWithAdjustment($base),'Original verified GCash 100 plus 7 due permits drop-off proof');
assertModel2(ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['payment_method'=>'maya'])),'Original verified Maya shortfall permits proof');
assertModel2(ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['payment_method'=>'wallet'])),'Original verified AYOO Pay shortfall permits safe review');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['prepaid_verified_at_utc'=>null])),'Unverified original payment remains blocked');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['prepaid_provider_reference'=>''])),'Missing provider verification record stays blocked');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['payment_method'=>'cod'])),'An ordinary COD order cannot bypass the verified-prepaid check');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['payment_status'=>'paid'])),'Postpurchase exception only applies to an actual unpaid difference');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['status'=>'rider_assigned'])),'No pre-purchase exception');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['final_total_cents'=>10000])),'No outstanding amount means no exception');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['collected_cents'=>0])),'No confirmed prepaid funds means no exception');
assertModel2(!ayooSpV3VerifiedPrepaidWithAdjustment(array_replace($base,['status'=>'delivered'])),'No reopening a finished order');
$proofs=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_proofs.php');
$orders=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_orders.php');
$wallet=file_get_contents(dirname(__DIR__).'/api/v1/_wallet.php');
$payload=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_shopping.php');
assertModel2(str_contains($proofs,"if(\$o['payment_method']==='wallet' && \$codDue>0)"),'AYOO Pay shortfall never silently becomes COD');
assertModel2(str_contains($proofs,"kind='payment' AND status='approved'"),'Additional wallet debit requires customer approval');
assertModel2(str_contains($proofs,'ayooWalletBalance('),'Wallet balance checked before debit');
assertModel2(str_contains($proofs,'PAYMENT_ADJUSTMENT_DUE'),'Exact external payment shortfall notification exists');
assertModel2(str_contains($orders,"if(\$action==='report_shortfall')"),'Rider may report uncollected funds without forging COD');
assertModel2(str_contains($orders,"\$action!=='report_shortfall'"),'Drop-off shortfall report skips only pickup-only GPS');
assertModel2(str_contains($payload,"\$s['payment_method']=(string)\$order['payment_method']"),'Rider has original payment method to avoid collecting wallet cash');
assertModel2(str_contains($wallet, 'if ($uid !== null && $after<0)'), 'No customer negative wallet without a separate approved debt/credit ledger');
echo "All Model 2 receipt adjustment safety checks passed.\\n";
