<?php
declare(strict_types=1);
/** Standalone strict QR Ph parser; never submits funds or trusts display names. */
/**
 * Source-of-truth business-recipient policy for NEW company-funded store QR.
 * Brand logos and display names alone are not proof of a merchant account.
 * A recipient must ALSO match the specific Finance-approved store fingerprint.
 */
function ayooSpV3MerchantQrKindAllowed(string $kind):bool {
 return in_array($kind,['merchant_qr','business_gcash'],true);
}

/**
 * Recognize the interoperable Philippine merchant (P2M) account template.
 * P2P and ordinary URL QR must never be treated as merchant payments.
 * This is FORMAT classification only, not proof that the displayed account
 * belongs to a particular physical store; the assigned rider must compare
 * the printed/POS merchant name during the explicit payment review.
 */
function ayooSpV3P2mTemplate(array $accounts):bool {
 foreach($accounts as $template) {
  if(!is_array($template))continue;
  if(strtolower(trim((string)($template['00']??'')))==='ph.ppmi.p2m')return true;
 }
 return false;
}
/** QR format detection only. GCash ownership is NOT proved by the QR label. */
function ayooSpV3P2pTemplate(array $accounts):bool {
 foreach($accounts as $template){
  if(!is_array($template))continue;
  if(in_array(strtolower(trim((string)($template['00']??''))),['ph.ppmi.p2p','com.p2pqrpay'],true))return true;
 }
 return false;
}
function ayooSpV3QrAmountCents(string $amount):int {
 if(!preg_match('/^(\\d{1,8})(?:\\.(\\d{1,2}))?$/D',$amount,$m))
   throw new RuntimeException('qr_invalid_amount: QR Ph amount must have at most two decimals.');
 return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
}
function ayooSpV3Tlv(string $raw):array {
 $out=[];$i=0;while($i<strlen($raw)){if(strlen($raw)-$i<4||!ctype_digit(substr($raw,$i,4)))throw new RuntimeException('qr_invalid: Malformed QR fields.');$tag=substr($raw,$i,2);$len=(int)substr($raw,$i+2,2);$i+=4;if(array_key_exists($tag,$out)||$i+$len>strlen($raw))throw new RuntimeException('qr_invalid: Duplicate or truncated QR field.');$out[$tag]=substr($raw,$i,$len);$i+=$len;}return $out;
}
function ayooSpV3Qr(string $raw):array {
 if(strlen($raw)<30||strlen($raw)>4096||!preg_match('/6304[A-Fa-f0-9]{4}$/D',$raw))throw new RuntimeException('qr_invalid: Scan a supported complete QR Ph code.');
 $crc=0xffff;foreach(str_split(substr($raw,0,-4)) as $char){$crc^=ord($char)<<8;for($j=0;$j<8;$j++)$crc=(($crc&0x8000)?(($crc<<1)^0x1021):($crc<<1))&0xffff;}
 if(strtoupper(substr($raw,-4))!==sprintf('%04X',$crc))throw new RuntimeException('qr_crc_invalid: Damaged QR.');
 $t=ayooSpV3Tlv($raw);if(($t['00']??'')!=='01'||($t['53']??'')!=='608'||($t['58']??'')!=='PH'||!in_array($t['01']??'',['11','12'],true))throw new RuntimeException('qr_unsupported: PHP QR Ph payment format required.');
 $accounts=[];for($i=26;$i<=51;$i++)if(isset($t[(string)$i])){$nested=ayooSpV3Tlv($t[(string)$i]);ksort($nested);$accounts[(string)$i]=$nested;}
 if(!$accounts)throw new RuntimeException('qr_identity_missing: Account association cannot be established.');
 $merchant=ayooSpV3P2mTemplate($accounts);
 $personal=ayooSpV3P2pTemplate($accounts);
 if($merchant&&$personal)throw new RuntimeException('qr_ambiguous_payment_type: Scan a QR Ph code for one payment type only.');
 $amount=isset($t['54'])?ayooSpV3QrAmountCents($t['54']):null;if($t['01']==='12'&&$amount===null)throw new RuntimeException('qr_dynamic_amount_missing: Dynamic QR needs its exact amount.');
 return ['fingerprint'=>hash('sha256',json_encode($accounts,JSON_THROW_ON_ERROR)),'dynamic'=>$t['01']==='12','amount_cents'=>$amount,'untrusted_display_name'=>mb_substr($t['59']??'',0,180),'merchant_p2m_candidate'=>$merchant,'personal_p2p_candidate'=>$personal,'provider_identity_verified'=>false];
}
