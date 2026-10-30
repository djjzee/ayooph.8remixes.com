<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/_image.php';
require_once dirname(__DIR__, 2) . '/_catalog.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vendorId=(int)$ctx['vendor']['vendor_id'];
if(ayooSoVendorBranch($pdo,$vendorId))ayooJson(['success'=>false,'message'=>'Shared product photos are managed by AYOO Admin.'],403);
if(!ayooCatalogReady($pdo))ayooJson(['success'=>false,'message'=>'Universal catalog database patch is not installed.'],409);
$variantId=(int)($_POST['variant_id']??0);if($variantId<1)ayooJson(['success'=>false,'message'=>'Variant is required.'],422);
$st=$pdo->prepare('SELECT pv.id,pv.product_id,pv.image_url FROM product_variants pv JOIN products p ON p.id=pv.product_id WHERE pv.id=? AND p.vendor_id=? LIMIT 1');$st->execute([$variantId,$vendorId]);$variant=$st->fetch(PDO::FETCH_ASSOC);if(!$variant)ayooJson(['success'=>false,'message'=>'Variant not found.'],404);
if(!isset($_FILES['image'])||!is_array($_FILES['image']))ayooJson(['success'=>false,'message'=>'Choose an image to upload.'],422);
$binary=ayooUploadedImageBytes($_FILES['image'],8*1024*1024,'Variant image');$root=dirname(__DIR__,4);$dir=$root.'/uploads/vendor-products/variants';
$name=ayooSaveSquareWebpImage($binary,$dir,'v'.$vendorId.'_p'.(int)$variant['product_id'].'_sku'.$variantId,720,82,'Variant image');$url='/uploads/vendor-products/variants/'.$name;
$pdo->beginTransaction();try{$pdo->prepare('UPDATE product_variants SET image_url=? WHERE id=?')->execute([$url,$variantId]);$pdo->prepare("DELETE FROM product_media WHERE product_id=? AND variant_id=? AND media_role='variant'")->execute([(int)$variant['product_id'],$variantId]);$pdo->prepare("INSERT INTO product_media(product_id,variant_id,media_role,media_url,sort_order) VALUES(?,?,'variant',?,0)")->execute([(int)$variant['product_id'],$variantId,$url]);$pdo->prepare('UPDATE products SET catalog_version=catalog_version+1 WHERE id=?')->execute([(int)$variant['product_id']]);ayooSoMasterChanged($pdo,(int)$variant['product_id']);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
$old=(string)($variant['image_url']??'');if(str_starts_with($old,'/uploads/vendor-products/variants/')&&$old!==$url&&ayooSoImageCanRetire($pdo,$old,(int)$variant['product_id'],$variantId)){$path=$root.$old;if(is_file($path))@unlink($path);}
ayooJson(['success'=>true,'message'=>'Variant image saved as WebP.','data'=>['variant_id'=>$variantId,'image_url'=>$url]]);
