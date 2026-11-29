<?php
declare(strict_types=1);
/**
 * QR Ph decode + fail-closed inspection regression tests.
 * No database, no provider API, no transfers, no real QR data.
 */
require_once dirname(__DIR__).'/api/v1/_smart_pabili_qrph.php';
function verifyQr(bool $ok,string $description):void {
    if(!$ok){fwrite(STDERR,"FAIL: $description\n");exit(1);}
    echo "PASS: $description\n";
}
function qrTag(string $tag,string $v):string {
    if(strlen($v)>99)throw new InvalidArgumentException('Test QR field too long');
    return $tag.str_pad((string)strlen($v),2,'0',STR_PAD_LEFT).$v;
}
function fakeQr(string $account,bool $dynamic=false,string $display='TEST STORE',string $amount='193.00',string $gui='ph.ayoo.test-bank'):string {
    $merchantAccount=qrTag('00',$gui).qrTag('01',$account);
    $body=qrTag('00','01').qrTag('01',$dynamic?'12':'11')
        .qrTag('26',$merchantAccount).qrTag('52','5311')
        .qrTag('53','608');
    if($dynamic)$body.=qrTag('54',$amount);
    $body.=qrTag('58','PH').qrTag('59',$display).qrTag('60','MANILA').'6304';
    $crc=0xffff;
    foreach(str_split($body) as $char){
        $crc^=ord($char)<<8;
        for($j=0;$j<8;$j++)$crc=(($crc&0x8000)?(($crc<<1)^0x1021):($crc<<1))&0xffff;
    }
    return $body.sprintf('%04X',$crc);
}
$a=ayooSpV3Qr(fakeQr('merchant-alpha'));
$b=ayooSpV3Qr(fakeQr('merchant-alpha',true,'DISPLAY MAY CHANGE'));
$c=ayooSpV3Qr(fakeQr('merchant-beta'));
verifyQr(!$a['dynamic']&&$a['amount_cents']===null,'Static QR Ph decoded without invented amount');
verifyQr($b['dynamic']&&$b['amount_cents']===19300,'Dynamic QR Ph preserves exact amount');
verifyQr(hash_equals($a['fingerprint'],$b['fingerprint']),'Dynamic vs static and display name cannot change verified account fingerprint');
verifyQr(!hash_equals($a['fingerprint'],$c['fingerprint']),'Different recipient account has different fingerprint');
verifyQr($a['provider_identity_verified']===false,'QR embedded account name is not considered provider verified');
$merchant=ayooSpV3Qr(fakeQr('p2m-123',false,'EXAMPLE STORE','193.00','ph.ppmi.p2m'));
$personal=ayooSpV3Qr(fakeQr('p2p-123',false,'EXAMPLE PERSON','193.00','ph.ppmi.p2p'));
$gcashP2p=qrTag('00','01').qrTag('01','11')
    .qrTag('27',qrTag('00','com.p2pqrpay').qrTag('01','GXCHPHM2XXX').qrTag('02','12345678').qrTag('03','123456789012345'))
    .qrTag('52','6016').qrTag('53','608').qrTag('58','PH').qrTag('59','TEST PERSON').qrTag('60','MANILA').'6304';
$gcashP2p.=sprintf('%04X',(function(string $body):int{$crc=0xffff;foreach(str_split($body) as $char){$crc^=ord($char)<<8;for($j=0;$j<8;$j++)$crc=(($crc&0x8000)?(($crc<<1)^0x1021):($crc<<1))&0xffff;}return $crc;})($gcashP2p));
$personalGcash=ayooSpV3Qr($gcashP2p);
verifyQr($merchant['merchant_p2m_candidate']===true,'Interoperable QR Ph P2M remains recognized');
verifyQr($personal['merchant_p2m_candidate']===false,'Generic P2P QR is not treated as merchant QR');
verifyQr($personalGcash['merchant_p2m_candidate']===false&&$personalGcash['personal_p2p_candidate']===true,'GCash com.p2pqrpay QR is recognized as personal P2P only');
verifyQr($personalGcash['institution_bic']==='GXCHPHM2XXX','Personal GCash QR binds to GCash BIC');
verifyQr($personalGcash['institution_account_number']==='12345678','Personal GCash QR exposes the encoded recipient account binding');
verifyQr($merchant['provider_identity_verified']===false,'P2M QR format does not prove account ownership');
$bad=fakeQr('merchant-alpha');
$bad=substr_replace($bad,'0000',-4);
try{ayooSpV3Qr($bad);verifyQr(false,'Modified CRC should be rejected');}
catch(RuntimeException $e){verifyQr(str_contains($e->getMessage(),'qr_crc_invalid'),'Corrupted CRC blocked');}
try{ayooSpV3Qr('https://example.invalid/proprietary-pay');verifyQr(false,'Unsupported proprietary URL should be rejected');}
catch(RuntimeException $e){verifyQr(str_contains($e->getMessage(),'qr_invalid'),'Proprietary QR cannot be mistaken for interoperable QR Ph');}

$backend=(string)file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_payments.php');
$start=strpos($backend,'function ayooSpV3InspectQr(');
$end=strpos($backend,'function ayooSpV3Authorize(',$start);
verifyQr($start!==false&&$end!==false&&$end>$start,'Dedicated scan-only inspection exists');
$inspect=substr($backend,$start,$end-$start);
verifyQr(str_contains($inspect,"'payment_sent'=>false")&&str_contains($inspect,"'scan_only'=>true"),'Inspection explicitly reports no transfer');
foreach(['ayooPaymongoApi(', 'ayooSpV3Reserve(', 'ayooSpV3ProviderExecute(', 'INSERT INTO ayoo_sp_v3_recipients'] as $needle){
    verifyQr(!str_contains($inspect,$needle),'Inspection cannot trigger funding operation or enroll a recipient: '.$needle);
}
verifyQr(!str_contains($inspect,'recipient_finance_review_required'),'Scan does not require per-merchant Finance registration');
verifyQr(str_contains($inspect,'approved_qr_ready_for_rider_confirmation'),'Approved merchant or personal QR moves to rider confirmation');
verifyQr(str_contains($inspect,'personal_gcash_not_approved_or_disabled'),'Unapproved Personal GCash QR is held before payment');
verifyQr(str_contains($inspect,'personal_qr_detected'),'Inspection distinguishes Personal GCash P2P from merchant QR');
verifyQr(str_contains($inspect,'ayooSpV3CanCheckout'),'Outbound payment still requires account-specific live authorization');
verifyQr(str_contains($backend,'recipient_confirmation_required:')&&str_contains($backend,'recipient_revoked:'),
 'Final authorize requires rider confirmation and preserves recipient revocation');

$financeReview=(string)file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3.php');
verifyQr(!str_contains($financeReview,"'device','personal_first_use','receiptless'"),'Personal QR approvals are no longer offered as new payment exceptions');
verifyQr(str_contains($financeReview,'ayooSpV3MerchantQrKindAllowed($type)'),'Recipient enrollment requires merchant/business QR kind');
verifyQr(ayooSpV3MerchantQrKindAllowed('merchant_qr')&&ayooSpV3MerchantQrKindAllowed('business_gcash'),'Finance-verified merchant QR and GCash Business QR eligible');
verifyQr(ayooSpV3MerchantQrKindAllowed('personal_gcash')&&!ayooSpV3MerchantQrKindAllowed('sandbox_fixture')&&!ayooSpV3MerchantQrKindAllowed('instapay_p2p'),'Only explicitly approved Personal GCash P2P joins merchant QR allowlist');

verifyQr(str_contains($backend,'personal_gcash_not_approved:')&&str_contains($backend,'recipient_confirmation_required:'),
 'Final authorization requires approved seller QR, recipient confirmation and funding-source selection');
echo "Secure scan-only QR Ph inspection regression checks passed.\n";
