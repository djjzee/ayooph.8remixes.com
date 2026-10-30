<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_vendor.php';
require_once dirname(__DIR__,2).'/_store_organizer_vendor.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vendor=(int)$ctx['vendor']['vendor_id'];$input=ayooInput();
try{
    $branch=ayooSoVendorBranch($pdo,$vendor);if(!$branch||$branch['model']!=='partner_vendor')throw new RuntimeException('Branch catalog management is unavailable for this account.');
    $offer=ayooSoVendorOfferId($pdo,$vendor,(int)($input['product_id']??0));$pdo->beginTransaction();$a=ayooSoOffer($pdo,$offer,true);ayooSoSaveBranchProduct($pdo,$branch['branch_key'],(int)$a['id'],$input,(int)$ctx['user']['id'],$vendor);$pdo->commit();
    ayooJson(['success'=>true,'message'=>'Branch prices and availability updated.','data'=>ayooSoVendorDetail($pdo,$vendor,$offer)]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e instanceof PDOException?'Unable to save this branch product. Reload and retry.':$e->getMessage()],409);}
