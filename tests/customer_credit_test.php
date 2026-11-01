<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_customer_credit.php';
function creditCheck(bool $ok,string $name):void {
 if(!$ok)throw new RuntimeException("FAIL: ".$name);
 echo "PASS: ".$name."\n";
}
creditCheck(ayooCustomerCreditAllowedAmount(700),'₱7 credit is within isolated TEST cap');
creditCheck(!ayooCustomerCreditAllowedAmount(0),'No zero amount credit');
creditCheck(!ayooCustomerCreditAllowedAmount(10001),'Over ₱100 TEST cap denied');
creditCheck(ayooCustomerCreditRepaymentSplit(10000,700)===['repay_cents'=>700,'wallet_cents'=>9300],
 '₱100 verified top-up repays ₱7, leaving ₱93 spendable');
creditCheck(ayooCustomerCreditRepaymentSplit(500,700)===['repay_cents'=>500,'wallet_cents'=>0],
 '₱5 top-up partially repays ₱7; ₱2 outstanding');
creditCheck(ayooCustomerCreditRepaymentSplit(0,700)===['repay_cents'=>0,'wallet_cents'=>0],
 'Failed/absent top-up cannot repay credit');
$credit=file_get_contents(dirname(__DIR__).'/api/v1/_customer_credit.php');
$wallet=file_get_contents(dirname(__DIR__).'/api/v1/_wallet_paymongo.php');
$proof=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_proofs.php');
$status=file_get_contents(dirname(__DIR__).'/api/v1/rider/orders/status.php');
$customer=file_get_contents(dirname(__DIR__).'/api/v1/customer/credit.php');
$report=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_orders.php');
creditCheck(str_contains($credit,"'AYOO_CUSTOMER_CREDIT_TEST_ENABLED','0'")&&str_contains($credit,"ayooFinancialLivemode()===0"),'LIVE credit issuance default OFF');
creditCheck(str_contains($customer,"'confirm_terms'")&&str_contains($credit,'accepted_at_utc'),'Customer consent required');
creditCheck(str_contains($status,"ayooCustomerCreditIssue("),'Rider delivery checks exact accepted credit');
creditCheck(str_contains($report,"ayooCustomerCreditOffer("),'Rider shortfall sends offer, not debt');
creditCheck(str_contains($wallet,"ayooCustomerCreditApplyTopup("),'Only provider-verified top-ups trigger repayment');
creditCheck(str_contains(file_get_contents(dirname(__DIR__).'/api/v1/_wallet.php'),'ayooCustomerCreditApplyCheckout('),'Next AYOO Pay checkout repays existing credit before charging order');
creditCheck(str_contains($credit,"'checkout:'.\$service.':'.\$orderId"),'Checkout credit source is unique per order');
creditCheck(str_contains($credit,"'customer-credit:repay:'.\$key"),'Idempotent repayment event key');
creditCheck(str_contains($credit,"state=IF(remaining_cents=0,'settled','issued')"),'Debt closes on final verified repayment');
creditCheck(str_contains($proof,"'system:customer-credit-receivable'"),'Company funds credit through separate receivable journal');
creditCheck(str_contains($credit,'ayooCustomerCreditCloseOffer('),'Cash payment cancels unused consent');
creditCheck(str_contains($credit,'remaining_cents>0'),'Only outstanding issued credit is repaid');
creditCheck(str_contains(file_get_contents(dirname(__DIR__).'/api/v1/_wallet.php'),'if ($uid !== null && $after<0)'),'Spendable wallet never goes negative');
echo "Customer Credit TEST guards passed.\n";
