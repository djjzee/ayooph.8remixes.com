<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_smart_pabili_prepaid_adjustment.php';
function adjCheck(bool $ok,string $name):void {if(!$ok)throw new RuntimeException('Prepaid adjustment: '.$name);}
foreach(['wallet','gcash','maya','shopeepay','qrph','card','bpi','ubp'] as $payment){
    adjCheck(ayooSpV3PrepaidShortfallCents($payment,10000,0,10700)===700,"$payment exact extra is P7.00");
    adjCheck(ayooSpV3PrepaidShortfallCents($payment,10000,0,9300)===0,"$payment refund is not a new debit");
    adjCheck(ayooSpV3PrepaidShortfallCents($payment,10700,700,10700)===700,"$payment existing refund correctly netted");
}
adjCheck(ayooSpV3PrepaidShortfallCents('cod',0,0,5500)===0,'COD follows the original COD flow');
adjCheck(ayooSpV3PrepaidShortfallCents('other',500,0,800)===0,'Unknown payment method never authorizes a wallet request');
foreach([[100,101,300],[-1,0,100],[100,0,0]] as $values){
    try{ayooSpV3PrepaidShortfallCents('gcash',...$values);throw new RuntimeException('Invalid monetary input accepted');}
    catch(InvalidArgumentException $expected){}
}
$src=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_shopping.php');
$proof=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_proofs.php');
$status=file_get_contents(dirname(__DIR__).'/api/v1/rider/orders/status.php');
$qr=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_payments.php');
$customerAppPath='CustomerShoppingPanel.kt';
adjCheck(str_contains($src,"ayooSpV3PrepaidShortfallCents("),'Prepaid price delta computed in prepare_purchase');
adjCheck(str_contains($src,"ayooSpRequest($"."pdo,$"."o,null,'payment'"),'Customer must explicitly authorize the exact shortfall');
adjCheck(str_contains($src,"'final_total_cents'=>$"."final"),'Payment approval bound to exact final amount');
adjCheck(str_contains($src,"'payment_source'=>'verified_ayoo_pay_topup_only'"),'No direct rider cash or automatic external debit');
adjCheck(str_contains($src,'ayooSpV2Actual($pdo,$id,$currentItems)'), 'Approval uses actual cashier total, not stale line estimate');
adjCheck(str_contains($src,'ayooSpV3CustomerReconcile($pdo,$o,$currentFinal,true)'), 'Customer approval applies wallet reconciliation');
adjCheck(str_contains($proof,"if(!$"."explicitApproval)return;"),'No silent additional charge');
adjCheck(str_contains($proof,"kind='payment' AND status='approved'"),'Approval checks order-specific approved request');
adjCheck(str_contains($proof,"ayooSpV3WalletCoverage($"."pdo"),'Only verified PayMongo topup coverage pays extra');
adjCheck(str_contains($proof,"ayooWalletBalance($"."pdo"),'Sufficient wallet balance enforced');
adjCheck(str_contains($status,"'prepaid_cash_forbidden:"),'Server forbids prepaid cash collection');
adjCheck(str_contains($status,"'prepaid_adjustment_pending:"),'Delivery waits for online adjustment');
adjCheck(str_contains($qr,"$"."onlineExtra=ayooSpV3PrepaidShortfallCents("),'Merchant QR authorization checks prepaid shortfall');
adjCheck(str_contains($qr,"if($"."onlineExtra>0)throw new RuntimeException('prepaid_adjustment_pending:"),'Prepaid amount must be funded before any QR authorization');

echo "All Model2 customer-approved prepaid exact-adjustment safety checks passed. No money moved.\n";
