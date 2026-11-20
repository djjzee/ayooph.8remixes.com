<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/rider/finance/_cash_retained_view.php';
function viewAssert(bool $ok,string $name):void {if(!$ok)throw new RuntimeException($name);}
$job=['id'=>17,'service'=>'order','delivery_fee'=>20.0,'payment_method'=>'cod'];
$cod=ayooRiderFinanceDeliveryIncomeView($job,0.0);
viewAssert($cod['delivery_fee']===20.0 && $cod['cash_retained_earning']===20.0,'COD job keeps earning record');
viewAssert($cod['withdrawable_earning']===0.0,'Cash-retained COD is never withdrawable');
viewAssert($cod['earnings_applied_to_cod']===0.0,'No fabricated earnings offset');
$codOffset=ayooRiderFinanceDeliveryIncomeView($job,20.0);
viewAssert($codOffset['withdrawable_earning']===0.0 && $codOffset['cash_retained_earning']===20.0,'COD offsets cannot double-credit');
$prepaid=ayooRiderFinanceDeliveryIncomeView([...$job,'payment_method'=>'gcash'],5.0);
viewAssert($prepaid['cash_retained_earning']===0.0 && $prepaid['withdrawable_earning']===15.0,'Non-COD balance remains separately accounted for');
try {ayooRiderFinanceDeliveryIncomeView($job,-1.0);throw new RuntimeException('Negative offset accepted');}catch(InvalidArgumentException $expected){}
$src=file_get_contents(dirname(__DIR__).'/api/v1/rider/finance/index.php');
viewAssert(str_contains($src,"require_once __DIR__.'/_cash_retained_view.php'"),'Finance API uses safe view helper');
viewAssert(str_contains($src,'ayooRiderFinanceDeliveryIncomeView('),'Finance delivery history uses safe helper');
viewAssert(str_contains($src,"$"."payoutBalance=['available'=>0.0"),'Payout balance is zero, never gross earnings, if ledger lookup fails');
echo "COD rider job earnings are cash-retained, payout display is zero, no fallback phantom cashout.\n";
