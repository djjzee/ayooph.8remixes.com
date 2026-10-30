<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_store_organizer_vendor.php';
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/_catalog.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$in = ayooInput();
$productId = (int)($in['product_id'] ?? 0);
$isAvailable = filter_var($in['is_available'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($productId <= 0 || $isAvailable === null) ayooJson(['success' => false, 'message' => 'Product and availability are required.'], 422);
try{if(ayooSoVendorAvailability($pdo,$vendorId,$productId,$isAvailable?'available':'out_of_stock',(int)$ctx['user']['id']))ayooJson(['success'=>true,'message'=>'Branch availability updated.','data'=>['product_id'=>$productId,'is_available'=>$isAvailable]]);}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof PDOException?'Unable to update branch availability.':$e->getMessage()],409);}
$check = $pdo->prepare('SELECT stock_quantity,service_type,regulatory_status,product_type FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
$check->execute([$productId, $vendorId]);
$product = $check->fetch();
if (!$product) ayooJson(['success' => false, 'message' => 'Product not found.'], 404);
if ($isAvailable && $product['stock_quantity'] !== null && (int)$product['stock_quantity'] <= 0) {
    ayooJson(['success' => false, 'message' => 'Add stock first before marking this product available.'], 409);
}
if($isAvailable&&ayooCatalogReady($pdo)&&(string)$product['service_type']==='pharmacy'&&(string)$product['regulatory_status']!=='approved')ayooJson(['success'=>false,'message'=>'Admin compliance approval is required before publishing this pharmacy product.'],409);
if($isAvailable&&ayooCatalogReady($pdo)&&(string)$product['product_type']==='variant'){$v=$pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id=? AND status='active' AND (track_inventory=0 OR stock_quantity>0)");$v->execute([$productId]);if((int)$v->fetchColumn()<1)ayooJson(['success'=>false,'message'=>'Add an active in-stock variant before publishing.'],409);}
$stmt = ayooCatalogReady($pdo)?$pdo->prepare("UPDATE products SET is_available=?,publication_status=?,catalog_version=catalog_version+1 WHERE id=? AND vendor_id=?"):$pdo->prepare('UPDATE products SET is_available = ? WHERE id = ? AND vendor_id = ?');
$stmt->execute(ayooCatalogReady($pdo)?[$isAvailable?1:0,$isAvailable?'published':'unavailable',$productId,$vendorId]:[$isAvailable?1:0,$productId,$vendorId]);
ayooJson(['success' => true, 'message' => 'Product availability updated.', 'data' => ['product_id' => $productId, 'is_available' => $isAvailable]]);
