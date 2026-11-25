<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/pabili/partner/_payment.php';
function ppAssert(bool $ok):void{if(!$ok)throw new RuntimeException('Payment intake test failed');}
ppAssert(ppPaymentInput(['payment_type'=>'merchant','payment_provider'=>'gcash'])===['merchant','gcash',null,null,'not_required']);
ppAssert(ppPaymentInput(['payment_type'=>'merchant','payment_provider'=>'cash'])===['merchant','cash',null,null,'not_required']);
ppAssert(ppPaymentInput(['payment_type'=>'personal','payment_provider'=>'gcash','payment_holder'=>'Example Holder','payment_mobile'=>'+63 917 123 4567'])===['personal','gcash','Example Holder','09171234567','pending']);
foreach([['payment_type'=>'personal','payment_provider'=>'maya'],['payment_type'=>'personal','payment_provider'=>'gcash','payment_holder'=>'Name','payment_mobile'=>'123'],['payment_type'=>'verified','payment_provider'=>'gcash']] as $bad){
    $rejected=false;try{ppPaymentInput($bad);}catch(RuntimeException $e){$rejected=true;}ppAssert($rejected);
}
echo "Payment account intake tests passed\n";
