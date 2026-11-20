<?php
declare(strict_types=1);
function cashlessAssert(bool $v,string $name):void{if(!$v)throw new RuntimeException('Cashless prepaid guard: '.$name);}
$root=dirname(__DIR__);
$status=file_get_contents($root.'/api/v1/rider/orders/status.php');
$proof=file_get_contents($root.'/api/v1/_smart_pabili_v3_proofs.php');
$topup=file_get_contents($root.'/api/v1/rider/finance/cod-topup.php');
$wallet=file_get_contents($root.'/api/v1/_wallet_paymongo.php');
$withdraw=file_get_contents($root.'/api/v1/wallet/withdraw.php');
cashlessAssert(str_contains($status,"'prepaid_cash_forbidden:"),'Prepaid cash must be rejected at delivery');
cashlessAssert(str_contains($status,"'prepaid_adjustment_pending:"),'No prepaid COD shortfall collection');
cashlessAssert(str_contains($status,"$"."customerCreditSelected"),'Customer-approved credit still supported');
cashlessAssert(str_contains($proof,"(string)$"."o['payment_method']==='cod'?$"."codDue:0"),'No COD reservation on prepaid shortfalls');
cashlessAssert(str_contains($proof,'Online payment adjustment needed'),'Customer notification is cashless');
cashlessAssert(!str_contains($proof,"'Please prepare ₱'"),'No instruction to hand cash to rider');
cashlessAssert(str_contains($topup,"'pass_on_fees'=>false"),'AYOO pays incoming COD payment processing');
cashlessAssert(str_contains($wallet,"'topup-fee:'") && str_contains($wallet,"Top-up processing fee paid by AYOO"),'AYOO ledger pays incoming processing fee');
cashlessAssert(str_contains($wallet,"'withdrawal-fee:'") && str_contains($wallet,"Withdrawal processing fee paid by AYOO"),'AYOO ledger pays outward GCash transfer fee');
cashlessAssert(str_contains($withdraw,"'user_transaction_fee_cents'=>0"),'No rider fee pass through');
echo "Cashless online orders, GCash-only rider payouts and AYOO-absorbed fees static guards passed.\n";
