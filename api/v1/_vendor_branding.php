<?php
declare(strict_types=1);
require_once __DIR__.'/_image.php';
require_once __DIR__.'/_store_organizer.php';
require_once __DIR__.'/_pabili_catalog.php';
function ayooVendorBrandingPayload(array $vendor):array {return ['logo_url'=>!empty($vendor['logo_path'])?'/'.ltrim((string)$vendor['logo_path'],'/'):null,'poster_url'=>!empty($vendor['poster_path'])?'/'.ltrim((string)$vendor['poster_path'],'/'):null,'banner_url'=>!empty($vendor['banner_path'])?'/'.ltrim((string)$vendor['banner_path'],'/'):null];}
function ayooSaveVendorBranding(PDO $pdo,int $vendorId,string $kind,string $bytes):array {
 if(!in_array($kind,['logo','banner','poster'],true))throw new RuntimeException('Choose logo, store banner or front-page poster.');
 $root=dirname(__DIR__,2);$dir=$root.'/uploads/vendor_branding';ayooEnsureImageDirectory($dir);$column=$kind.'_path';
 // These are delivery sizes, not just upload limits. Keeping the exact mobile
 // aspect ratios while reducing decoded pixels avoids large Android bitmaps.
 [$width,$height]=match($kind){'banner'=>[1080,360],'poster'=>[960,540],default=>[512,512]};
 $bytes=ayooFrameWebpBytes($bytes,$width,$height,80,'Store '.$kind);
 $file=ayooSaveWebpImage($bytes,$dir,'vendor_'.$vendorId.'_'.$kind,$width,80,'Store '.$kind);$relative='uploads/vendor_branding/'.$file;
 try{$pdo->beginTransaction();$st=$pdo->prepare("SELECT $column FROM vendors WHERE id=? FOR UPDATE");$st->execute([$vendorId]);$old=$st->fetchColumn();if($old===false)throw new RuntimeException('Store not found.');$pdo->prepare("UPDATE vendors SET $column=? WHERE id=?")->execute([$relative,$vendorId]);if(ayooSoReady($pdo)&&($branch=ayooSoBranchVendor($pdo,$vendorId))){
    if($branch['model']!=='partner_vendor')throw new RuntimeException('AYOO manages this Smart Pabili branch.');
    if($kind==='logo')$pdo->prepare('UPDATE ayoo_so_branches SET logo_path=?,revision=? WHERE branch_key=? AND vendor_id=?')->execute([$relative,ayooSoRevision($pdo),$branch['branch_key'],$vendorId]);
    else{if(!ayooPcMediaReady($pdo))throw new RuntimeException('Apply the store branding database patch first.');$pdo->prepare("INSERT INTO ayoo_pabili_branch_media(branch_key,$column) VALUES(?,?) ON DUPLICATE KEY UPDATE $column=VALUES($column)")->execute([$branch['branch_key'],$relative]);}
    $pdo->prepare('INSERT INTO ayoo_brand_directory_audit(actor_id,action,branch_key,details_json) VALUES(NULL,?,?,?)')->execute(['organizer.branch.branding_updated',$branch['branch_key'],json_encode(['vendor_id'=>$vendorId,'kind'=>$kind,'path'=>$relative],JSON_THROW_ON_ERROR)]);
}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();@unlink($dir.'/'.$file);throw $e;}
 if($old&&str_starts_with($old,'uploads/vendor_branding/')&&ayooSoImageCanRetire($pdo,$old,0)){$path=realpath($root.'/'.$old);$allowed=realpath($dir);if($path&&$allowed&&str_starts_with($path,$allowed.DIRECTORY_SEPARATOR)&&$path!==$dir.'/'.$file)@unlink($path);}
 return [$kind.'_url'=>'/'.$relative];
}

