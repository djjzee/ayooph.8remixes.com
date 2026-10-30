<?php
declare(strict_types=1);
require_once __DIR__.'/_wallet_paymongo.php';
function ayooVendorPayoutAccount(PDO $pdo,int $vendorId):?array{
 $q=$pdo->prepare('SELECT id,vendor_id,provider,institution_code,institution_name,account_name,RIGHT(account_number,4) account_last4,status,rejection_reason,verified_at_utc,updated_at_utc FROM ayoo_vendor_payout_accounts WHERE vendor_id=?');$q->execute([$vendorId]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooVendorSavePayoutAccount(PDO $pdo,int $vendorId,int $userId,array $input):array{
 $provider=(string)($input['provider']??'instapay');$code=trim((string)($input['institution_code']??''));$name=trim((string)($input['account_name']??''));$number=preg_replace('/\s+/','',trim((string)($input['account_number']??'')))??'';
 if(!in_array($provider,['instapay','pesonet'],true)||$name===''||mb_strlen($name)>160||!preg_match('/^[A-Za-z0-9-]{5,96}$/D',$number))throw new RuntimeException('Enter a valid payout account.');
 $q=$pdo->prepare('SELECT password_hash FROM users WHERE id=?');$q->execute([$userId]);if(!password_verify((string)($input['current_password']??''),(string)$q->fetchColumn()))throw new RuntimeException('Your password is incorrect.');
 $institution=null;foreach(ayooWalletInstitutions($provider) as $row)if(hash_equals((string)$row['code'],$code)){$institution=$row;break;}
 if(!$institution)throw new RuntimeException('Choose an active payment provider receiving institution.');
 $pdo->prepare("INSERT INTO ayoo_vendor_payout_accounts(vendor_id,provider,institution_code,institution_name,account_name,account_number,status,verified_by,verified_at_utc,rejection_reason) VALUES(?,?,?,?,?,?,'pending_verification',NULL,NULL,NULL) ON DUPLICATE KEY UPDATE provider=VALUES(provider),institution_code=VALUES(institution_code),institution_name=VALUES(institution_name),account_name=VALUES(account_name),account_number=VALUES(account_number),status='pending_verification',verified_by=NULL,verified_at_utc=NULL,rejection_reason=NULL")->execute([$vendorId,$provider,$code,$institution['name'],$name,$number]);
 return ayooVendorPayoutAccount($pdo,$vendorId)??[];
}
