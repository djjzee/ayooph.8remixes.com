<?php
declare(strict_types=1);
require_once __DIR__.'/_vendor.php';
require_once dirname(__DIR__).'/_vendor_payout_account.php';
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vendorId=(int)$ctx['vendor']['vendor_id'];$userId=(int)$ctx['user']['id'];
try{
 if(($_SERVER['REQUEST_METHOD']??'GET')==='GET')ayooJson(['success'=>true,'data'=>['account'=>ayooVendorPayoutAccount($pdo,$vendorId),'institutions'=>ayooWalletInstitutions((string)($_GET['provider']??'instapay'))]]);
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
 $account=ayooVendorSavePayoutAccount($pdo,$vendorId,$userId,ayooInput());ayooJson(['success'=>true,'message'=>'Payout account saved and waiting for verification.','data'=>['account'=>$account]]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException?$e->getMessage():'Unable to save payout account.'],422);}
