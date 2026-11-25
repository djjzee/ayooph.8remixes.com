<?php
declare(strict_types=1);
/** Registration intake only; never grants permission to move money. */
function ppPaymentReady(PDO $p):bool{
    try{$p->query('SELECT partner_id FROM ayoo_pp_payment_accounts LIMIT 0');return true;}
    catch(PDOException $e){return false;}
}
function ppPaymentInput(array $post):array{
    $kind=$post['payment_type']??'';$provider=$post['payment_provider']??'';
    if(!is_string($kind)||!is_string($provider)||!in_array($kind,['merchant','personal'],true))throw new RuntimeException('Select a payment account type.');
    if($kind==='merchant'){
        if(!in_array($provider,['gcash','maya','qrph','cash'],true))throw new RuntimeException('Select a supported payment provider.');
        return ['merchant',$provider,null,null,'not_required'];
    }
    if($provider!=='gcash')throw new RuntimeException('Personal account enrollment is currently for GCash only.');
    $name=trim(is_string($post['payment_holder']??null)?$post['payment_holder']:'');
    $mobile=trim(is_string($post['payment_mobile']??null)?$post['payment_mobile']:'');
    $mobile=preg_replace('/[ ()-]/','',$mobile);
    if(str_starts_with($mobile,'+63'))$mobile='0'.substr($mobile,3);
    elseif(str_starts_with($mobile,'63'))$mobile='0'.substr($mobile,2);
    if($name===''||mb_strlen($name)>180||!preg_match('/^09[0-9]{9}$/D',$mobile))throw new RuntimeException('Enter the registered GCash account name and Philippine mobile number.');
    return ['personal','gcash',$name,$mobile,'pending'];
}
function ppPaymentQr():array{
    $f=$_FILES['payment_qr']??null;
    if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>3*1024*1024)throw new RuntimeException('Upload your original GCash receiving QR screenshot, up to 3 MB.');
    $info=@getimagesize($f['tmp_name']);
    if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true)||$info[0]*$info[1]>12000000)throw new RuntimeException('Upload a valid JPG or PNG QR image.');
    // Keep the full original QR, never crop or resize through public product media.
    $bytes=file_get_contents($f['tmp_name']);if(!$bytes)throw new RuntimeException('Unable to read receiving QR.');
    return [$info[2]===IMAGETYPE_JPEG?'image/jpeg':'image/png',$bytes];
}
function ppSavePayment(PDO $p,int $id,array $values):void{
    if(!$p->inTransaction())throw new LogicException('Registration transaction required.');
    [$kind,$provider,$name,$mobile,$status]=$values;
    [$mime,$qr]=$kind==='personal'?ppPaymentQr():[null,null];
    $p->prepare('INSERT INTO ayoo_pp_payment_accounts(partner_id,account_type,provider,holder_name,mobile_number,qr_mime,qr_image,status) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$kind,$provider,$name,$mobile,$mime,$qr,$status]);
}
function ppPaymentForm():void{
    echo '<fieldset class="payment-fields"><legend>Receiving payment account</legend><label>Account type<select name="payment_type" id="pp-pay-type" required><option value="merchant">Business / Merchant or Cash</option><option value="personal">Personal GCash</option></select></label><label>Payment provider<select name="payment_provider" id="pp-pay-provider" required><option value="gcash">GCash</option><option value="maya">Maya Business</option><option value="qrph">QR Ph Merchant</option><option value="cash">Cash only</option></select></label><p id="pp-pay-merchant">Valid merchant QR needs no advance account registration. Existing order, provider and payment checks still apply.</p><div id="pp-pay-personal"><label>GCash registered full name<input name="payment_holder" maxlength="180"></label><label>GCash registered mobile number<input name="payment_mobile" type="tel" maxlength="24"></label><label>Original receiving QR image<input name="payment_qr" type="file" accept="image/jpeg,image/png"></label><p>Personal QR payments remain blocked until independent account ownership and provider verification are completed. Submission alone does not authorize payments.</p></div></fieldset>';
}
