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
$_FILES=[];
ppAssert(ppPaymentQr()===[null,null]);
$_FILES=['payment_qr'=>['error'=>UPLOAD_ERR_NO_FILE]];
ppAssert(ppPaymentQr()===[null,null]);
foreach([UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_PARTIAL,UPLOAD_ERR_CANT_WRITE,UPLOAD_ERR_OK] as $error){
    $_FILES=['payment_qr'=>['error'=>$error]];
    $rejected=false;try{ppPaymentQr();}catch(RuntimeException $e){$rejected=true;}ppAssert($rejected);
}
$_FILES=[];
$js=file_get_contents(dirname(__DIR__).'/pabili/partner/portal.js');
ppAssert(str_contains($js,"input.required=isPersonal&&input.name!=='payment_qr'"));
echo "Payment account intake tests passed\n";
