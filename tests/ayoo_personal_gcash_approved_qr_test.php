<?php
declare(strict_types=1);
/** Offline regression: no DB/PayMongo credentials and no outgoing transfers. */
if(!function_exists('mb_substr')){function mb_substr($s,$a,$b=null){return substr($s,$a,$b);}}
if(!function_exists('mb_strlen')){function mb_strlen($s){return strlen($s);}}
$base=dirname(__DIR__);require_once $base.'/api/v1/_smart_pabili_qrph.php';
function qrCheck(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
function qrTag(string $t,string $v):string{return $t.str_pad((string)strlen($v),2,'0',STR_PAD_LEFT).$v;}
function qrSample(string $gui,string $account,string $name):string{
 $acct=qrTag('00',$gui).qrTag('01',$account);
 $body=qrTag('00','01').qrTag('01','11').qrTag('26',$acct).qrTag('52','5311')
      .qrTag('53','608').qrTag('58','PH').qrTag('59',$name).qrTag('60','MANILA').'6304';
 $crc=0xffff;foreach(str_split($body) as $c){$crc^=ord($c)<<8;for($i=0;$i<8;$i++)$crc=(($crc&0x8000)?(($crc<<1)^0x1021):($crc<<1))&0xffff;}
 return $body.sprintf('%04X',$crc);
}
$p=ayooSpV3Qr(qrSample('ph.ppmi.p2p','synthetic-123','TEST OWNER'));
$m=ayooSpV3Qr(qrSample('ph.ppmi.p2m','synthetic-123','TEST STORE'));
$paymongoP2p=ayooSpV3Qr(qrSample('com.p2pqrpay','synthetic-123','TEST OWNER'));
$other=ayooSpV3Qr(qrSample('ph.ppmi.p2p','synthetic-999','TEST OWNER'));
$rename=ayooSpV3Qr(qrSample('ph.ppmi.p2p','synthetic-123','ANOTHER NAME'));
qrCheck($p['personal_p2p_candidate']===true&&!$p['merchant_p2m_candidate'],'Personal P2P detected but not treated as merchant');
qrCheck($m['merchant_p2m_candidate']===true&&!$m['personal_p2p_candidate'],'Merchant P2M detected');
qrCheck($paymongoP2p['personal_p2p_candidate']===true,'PayMongo public P2P template recognized');
qrCheck($p['fingerprint']===$rename['fingerprint'],'QR display name not sufficient for a new recipient identity');
qrCheck($p['fingerprint']!==$other['fingerprint'],'Different account results in different SHA fingerprint');
qrCheck($p['provider_identity_verified']===false,'QR decoder cannot prove beneficiary');
$bad=qrSample('ph.ppmi.p2p','synthetic-123','TEST OWNER');$bad=substr($bad,0,-4).'ABCD';
try {ayooSpV3Qr($bad);throw new RuntimeException('Corrupt CRC wrongly passed');}catch(RuntimeException $e){qrCheck(str_contains($e->getMessage(),'qr_crc_invalid'),'CRC must fail closed');}
$policy=(string)file_get_contents($base.'/api/v1/_smart_pabili_personal_qr.php');
$payment=(string)file_get_contents($base.'/api/v1/_smart_pabili_v3_payments.php');
$gate=(string)file_get_contents($base.'/api/v1/_smart_pabili_v3.php');
$preview=(string)file_get_contents($base.'/api/v1/orders/purchase.php');
$admin=(string)file_get_contents($base.'/admin/ayoo_personal_gcash_qr.php');
foreach(['function ayooPersonalQrPartner(', 'function ayooPersonalQrAccount(',
 'function ayooPersonalQrPropose(', 'function ayooPersonalQrApprove(', 'function ayooPersonalQrApproved(',
 'original_review_id', 'qr_fingerprint','approved_by<>b.proposed_by'] as $s){
 qrCheck(str_contains($policy,$s),'Missing verified-seller QR binding guard: '.$s);
}
qrCheck(str_contains($payment,'personal_gcash_account_not_bound:')&&str_contains($payment,'ayooPersonalQrApproved')
   &&str_contains($payment,'ayooSpV3CompanyContract'), 'Missing company money controls and independent seller QR binding');
qrCheck(str_contains($gate,'AYOO_MODEL2_OUTBOUND_KILL_SWITCH')&&str_contains($gate,'AYOO_MODEL2_OWNER_LIVE_AUTHORIZED'),
 'Live owner kill switch must remain mandatory');
qrCheck(str_contains($preview,"'payment_allowed'=>false")&&str_contains($preview,"'payment_sent'=>false"),
 'Inspection must NEVER cause transfer');
qrCheck(str_contains($admin,'verifyCsrf()')&&str_contains($admin,'ayooPersonalQrApprove')
 &&str_contains($admin,'ayooSpV3Finance')&&str_contains($admin,'confirm_verified'), 'Admin QR bind must use Finance/CSRF checks');
echo "PASS: AYOO personal QR P2P integration guarded/scan-only tests. No funds moved.\n";
