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
if ($productId <= 0) ayooJson(['success' => false, 'message' => 'Product is required.'], 422);
try{if(ayooSoVendorAvailability($pdo,$vendorId,$productId,'not_sold',(int)$ctx['user']['id']))ayooJson(['success'=>true,'message'=>'Product removed from this branch. Shared product and order history retained.']);}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof PDOException?'Unable to remove this branch assignment.':$e->getMessage()],409);}
$stmt = ayooCatalogReady($pdo)
    ? $pdo->prepare("UPDATE products SET publication_status='archived',is_available=0,catalog_version=catalog_version+1 WHERE id=? AND vendor_id=?")
    : $pdo->prepare('DELETE FROM products WHERE id = ? AND vendor_id = ?');
$stmt->execute([$productId, $vendorId]);
if ($stmt->rowCount() === 0) ayooJson(['success' => false, 'message' => 'Product not found.'], 404);
ayooJson(['success' => true, 'message' => ayooCatalogReady($pdo)?'Product archived.':'Product deleted.']);
