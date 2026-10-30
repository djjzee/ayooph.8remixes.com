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
$in['service_type'] = ayooCatalogServiceForBusinessType((string)($ctx['vendor']['business_type'] ?? ''));
$schemaVersion=(int)($in['catalog_schema_version']??1);
if(ayooSoVendorBranch($pdo,$vendorId)){try{$saved=ayooSoVendorSave($pdo,$vendorId,$in,(int)$ctx['user']['id']);ayooJson(['success'=>true,'message'=>'Branch prices and availability updated.','data'=>$saved]);}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof PDOException?'Unable to save this branch product.':$e->getMessage()],409);}}
if($schemaVersion>=2){
    try{$detail=ayooCatalogSaveAggregate($pdo,$vendorId,$in);ayooJson(['success'=>true,'message'=>(int)($in['id']??0)>0?'Product configuration updated.':'Universal product created.','data'=>$detail]);}
    catch(OutOfBoundsException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],404);}
    catch(InvalidArgumentException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
    catch(RuntimeException $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
    catch(Throwable $e){error_log('[AYOO universal product save] '.$e->getMessage());ayooJson(['success'=>false,'message'=>'Unable to save the universal product.'],500);}
}
$id = (int)($in['id'] ?? 0);
$name = trim((string)($in['name'] ?? ''));
$description = trim((string)($in['description'] ?? ''));
$category = trim((string)($in['category'] ?? ''));
$price = isset($in['price']) && is_numeric($in['price']) ? round((float)$in['price'], 2) : 0.0;
$promoRaw = $in['promo_price'] ?? null;
$promoPrice = ($promoRaw === null || $promoRaw === '' || (float)$promoRaw <= 0) ? null : round((float)$promoRaw, 2);
$stockRaw = $in['stock_quantity'] ?? null;
$stock = ($stockRaw === null || $stockRaw === '') ? null : (int)$stockRaw;
$isAvailable = filter_var($in['is_available'] ?? true, FILTER_VALIDATE_BOOLEAN);
$isPopular = filter_var($in['is_popular'] ?? false, FILTER_VALIDATE_BOOLEAN);
$isLimitedDeal = filter_var($in['is_limited_deal'] ?? false, FILTER_VALIDATE_BOOLEAN);
$vendorType = strtolower(trim((string)($ctx['vendor']['business_type'] ?? '')));
$vendorService = ayooCatalogServiceForBusinessType($vendorType);
if ($vendorType !== 'food') $isLimitedDeal = false;

if ($name === '' || mb_strlen($name) > 180) ayooJson(['success' => false, 'message' => 'Product name is required.'], 422);
if ($category === '' || mb_strlen($category) > 100) ayooJson(['success' => false, 'message' => 'Category is required.'], 422);
if ($price <= 0) ayooJson(['success' => false, 'message' => 'Price must be greater than zero.'], 422);
if ($promoPrice !== null && ($promoPrice <= 0 || $promoPrice >= $price)) ayooJson(['success' => false, 'message' => 'Promo price must be lower than the regular price.'], 422);
if ($stock !== null && $stock < 0) ayooJson(['success' => false, 'message' => 'Stock cannot be negative.'], 422);
if ($stock === 0) $isAvailable = false;
if ($isLimitedDeal && $promoPrice === null) ayooJson(['success' => false, 'message' => 'Limited Deals require a promo price lower than the regular price.'], 422);

// Keep the vendor's category list in sync with every saved product.
$catStmt = $pdo->prepare('INSERT IGNORE INTO vendor_product_categories (vendor_id, name) VALUES (?, ?)');
$catStmt->execute([$vendorId, $category]);

if ($id > 0) {
    $check = $pdo->prepare('SELECT id FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
    $check->execute([$id, $vendorId]);
    if (!$check->fetch()) ayooJson(['success' => false, 'message' => 'Product not found.'], 404);
    $stmt = ayooCatalogReady($pdo)?$pdo->prepare('UPDATE products SET name=?,description=?,category=?,price=?,promo_price=?,base_price_minor=?,stock_quantity=?,is_available=?,publication_status=?,service_type=?,catalog_version=catalog_version+1,is_limited_deal=?,is_popular=? WHERE id=? AND vendor_id=?'):$pdo->prepare('UPDATE products SET name=?, description=?, category=?, price=?, promo_price=?, stock_quantity=?, is_available=?, is_limited_deal=?, is_popular=? WHERE id=? AND vendor_id=?');
    $stmt->execute(ayooCatalogReady($pdo)?[$name,$description!==''?$description:null,$category,$price,$promoPrice,(int)round($price*100),$stock,$isAvailable?1:0,$isAvailable?'published':'unavailable',$vendorService,$isLimitedDeal?1:0,$isPopular?1:0,$id,$vendorId]:[$name,$description!==''?$description:null,$category,$price,$promoPrice,$stock,$isAvailable?1:0,$isLimitedDeal?1:0,$isPopular?1:0,$id,$vendorId]);
    $productId = $id;
} else {
    $stmt = ayooCatalogReady($pdo)?$pdo->prepare('INSERT INTO products(vendor_id,name,description,category,price,promo_price,base_price_minor,stock_quantity,is_available,publication_status,service_type,is_limited_deal,is_popular) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)'):$pdo->prepare('INSERT INTO products (vendor_id, name, description, category, price, promo_price, stock_quantity, is_available, is_limited_deal, is_popular) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute(ayooCatalogReady($pdo)?[$vendorId,$name,$description!==''?$description:null,$category,$price,$promoPrice,(int)round($price*100),$stock,$isAvailable?1:0,$isAvailable?'published':'unavailable',$vendorService,$isLimitedDeal?1:0,$isPopular?1:0]:[$vendorId,$name,$description!==''?$description:null,$category,$price,$promoPrice,$stock,$isAvailable?1:0,$isLimitedDeal?1:0,$isPopular?1:0]);
    $productId = (int)$pdo->lastInsertId();
}

$stmt = $pdo->prepare("SELECT id, name, description, category, price, promo_price, stock_quantity, image_url, is_available, is_limited_deal, is_popular,
                             CASE WHEN promo_price IS NOT NULL AND promo_price > 0 AND promo_price < price THEN promo_price ELSE price END AS effective_price
                      FROM products WHERE id=? AND vendor_id=? LIMIT 1");
$stmt->execute([$productId, $vendorId]);
$row = $stmt->fetch();
ayooJson(['success' => true, 'message' => $id > 0 ? 'Product updated.' : 'Product added.', 'data' => ['product' => [
    'id'=>(int)$row['id'], 'name'=>(string)$row['name'], 'description'=>(string)($row['description'] ?? ''), 'category'=>(string)($row['category'] ?? ''),
    'price'=>(float)$row['price'], 'promo_price'=>$row['promo_price'] !== null ? (float)$row['promo_price'] : null,
    'effective_price'=>(float)$row['effective_price'], 'stock_quantity'=>$row['stock_quantity'] !== null ? (int)$row['stock_quantity'] : null,
    'image_url'=>$row['image_url'], 'is_available'=>(int)$row['is_available'] === 1, 'is_limited_deal'=>(int)$row['is_limited_deal'] === 1, 'is_popular'=>(int)$row['is_popular'] === 1,
]]]);
