<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/_image.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorContext($pdo);$vendorId=(int)$ctx['vendor']['vendor_id'];
if(ayooSoVendorBranch($pdo,$vendorId))ayooJson(['success'=>false,'message'=>'Shared product photos are managed by AYOO Admin.'],403);
$productId=(int)($_POST['product_id'] ?? 0);if($productId<=0) ayooJson(['success'=>false,'message'=>'Product is required.'],422);
$check=$pdo->prepare('SELECT id,image_url FROM products WHERE id=? AND vendor_id=? LIMIT 1');$check->execute([$productId,$vendorId]);$product=$check->fetch();if(!$product) ayooJson(['success'=>false,'message'=>'Product not found.'],404);
if(!isset($_FILES['image'])||!is_array($_FILES['image'])) ayooJson(['success'=>false,'message'=>'Choose an image to upload.'],422);
$binary=ayooUploadedImageBytes($_FILES['image'],8*1024*1024,'Product image');
$root=dirname(__DIR__,4);$dir=$root.'/uploads/vendor-products';
$name=ayooSaveSquareWebpImage($binary,$dir,'v'.$vendorId.'_p'.$productId,720,82,'Product image');
$imageUrl='/uploads/vendor-products/'.$name;
require_once dirname(__DIR__,2).'/_store_organizer.php';
$pdo->beginTransaction();try{$stmt=$pdo->prepare('UPDATE products SET image_url=?,catalog_version=catalog_version+1 WHERE id=? AND vendor_id=?');$stmt->execute([$imageUrl,$productId,$vendorId]);ayooSoMasterChanged($pdo,$productId);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
$old=(string)($product['image_url']??'');if(str_starts_with($old,'/uploads/vendor-products/')&&$old!==$imageUrl&&ayooSoImageCanRetire($pdo,$old,$productId)){$oldPath=$root.$old;if(is_file($oldPath))@unlink($oldPath);}
ayooJson(['success'=>true,'message'=>'Product thumbnail optimized to square WebP.','data'=>['image_url'=>$imageUrl]]);
