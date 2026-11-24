<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_smart_pabili_v3_orders.php';
function cashRouteCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS: ".$label."\n";}
$marker=['financial_livemode'=>1,'payment_method'=>'cod','prepaid_provider_reference'=>'live-cod-rider-cash:no-customer-prepayment'];
cashRouteCheck(ayooSpV3LiveCashCodOrder($marker),'Only server-created live cash COD marker selects rider-funded COD');
foreach([['financial_livemode'=>0],['payment_method'=>'gcash'],['prepaid_provider_reference'=>'live-cod-pilot:no-customer-prepayment'],['prepaid_provider_reference'=>'']] as $bad){
 cashRouteCheck(!ayooSpV3LiveCashCodOrder(array_replace($marker,$bad)),'Reject non-live, online, QR pilot or unmarked order');
}
$read=static fn(string $p):string=>(string)file_get_contents(dirname(__DIR__).'/'.$p);
$orders=$read('api/v1/_smart_pabili_v3_orders.php');
$checkout=$read('api/v1/_smart_pabili.php');
$catalog=$read('api/v1/_pabili_catalog.php');
$qr=$read('api/v1/_smart_pabili_v3_payments.php');
$gate=$read('api/v1/_smart_pabili_v3.php');
$web=$read('assets/landing.js');
cashRouteCheck(str_contains($catalog,'ayooSpV3CashCheckoutReady($p,$vendor,$amount)'),'Cash capability checked before outgoing QR preflight');
cashRouteCheck(str_contains($orders,'ayooSpCashReady($pdo)')&&str_contains($orders,'model2_enabled')&&str_contains($orders,'SELECT frozen FROM'),'Require existing cash ledger, enabled service and no branch freeze');
cashRouteCheck(str_contains($orders,"prepaid_verified_at_utc=NULL,collected_cents=0"),'COD never creates fictitious prepayment');
cashRouteCheck(str_contains($orders,"state='awaiting_advance'")&&str_contains($orders,'ayooSpV3Reserve($pdo,$id,'),'Separate rider cash route from company fund reservation');
cashRouteCheck(str_contains($checkout,'$cashDispatch')&&str_contains($checkout,'approved_purchase_device_required'),'Dispatch checks cash route or reserved fund and approved rider device');
cashRouteCheck(str_contains($qr,'rider_cash_purchase_required:')&&str_contains($qr,'ayooSpV3LiveGate($pdo)'),'Cash COD does not authorize outbound QR');
cashRouteCheck(str_contains($gate,'AYOO_MODEL2_OUTBOUND_KILL_SWITCH'),'Outgoing kill switch unchanged');
cashRouteCheck(str_contains($read('api/v1/browser/checkout.php'),'ayooAssertCustomerPayment')&&str_contains($read('api/v1/orders/create.php'),'ayooAssertCustomerPayment'),'Customer payment/COD identity policy still called');
cashRouteCheck(str_contains($orders,"['server_verified']")&&str_contains($orders,'ayooSpV3WalletCoverage'),'Online and wallet payment verification retained');
cashRouteCheck(str_contains($web,"const methods=['wallet','cod','qrph','gcash','maya'")&&!str_contains($web,'Pabili catalog orders require verified prepaid payment.'),'Website no longer hides live COD by store model');
$shopping=$read('api/v1/_smart_pabili_shopping.php');
cashRouteCheck(str_contains($shopping,"'awaiting_advance'")&&str_contains($shopping,'ayooSpV3CashCheckoutReady($pdo,(int)$o[\'vendor_id\'],$actual)'),'Cashier preparation preserves cash route without reserving company funds');
echo "Source guards and pure marker test passed; production DB and payment integration are not exercised.\n";
