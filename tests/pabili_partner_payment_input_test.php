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
$qrFunction=new ReflectionFunction('ppPaymentQr');
ppAssert(count($qrFunction->getParameters())===1);
ppAssert((string)$qrFunction->getParameters()[0]->getType()==='PDO');
$paymentSource=file_get_contents(dirname(__DIR__).'/pabili/partner/_payment.php');
ppAssert(str_contains($paymentSource,'personal_p2p_candidate'));
ppAssert(str_contains($paymentSource,'ppPaymentQrColumnsReady'));
ppAssert(str_contains($paymentSource,'ayooSpV3Encrypt($p,$qr)'));
ppAssert(str_contains($paymentSource,'qr_payload_encrypted'));
$settingsSource=file_get_contents(dirname(__DIR__).'/pabili/partner/_settings.php');
ppAssert(str_contains($settingsSource,'qr_fingerprint'));
ppAssert(str_contains($settingsSource,'qr_image'));
$js=file_get_contents(dirname(__DIR__).'/pabili/partner/portal.js');
ppAssert(str_contains($js,"input.required=isPersonal&&input.type!=='hidden'"));
ppAssert(str_contains($js,'window.jsQR'));
ppAssert(str_contains($js,'payment_qr_string'));
$portal=file_get_contents(dirname(__DIR__).'/pabili/partner/index.php');
ppAssert(str_contains($portal,'enctype="multipart/form-data"'));
ppAssert(str_contains($portal,'data-pp-qr-file'));
echo "Payment account intake tests passed\n";
