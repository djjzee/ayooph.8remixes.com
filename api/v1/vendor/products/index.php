<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_store_organizer_vendor.php';
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/_catalog.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$managed=ayooSoVendorProducts($pdo,$vendorId);if($managed!==null)ayooJson(['success'=>true,'data'=>['catalog_schema_version'=>2,'brand_managed'=>true,'products'=>$managed,'categories'=>array_values(array_unique(array_column($managed,'category')))]]);
$catalogSelect=ayooCatalogReady($pdo)?",service_type,product_type,publication_status,catalog_version,sale_unit,quantity_step,max_order_quantity,base_price_minor,regulatory_status,pabili_price_mode,
 (SELECT MIN(pv.price_minor) FROM product_variants pv WHERE pv.product_id=p.id AND pv.status='active') from_price_minor,
 (SELECT COUNT(*) FROM product_variants pv WHERE pv.product_id=p.id AND pv.status<>'archived') variant_count,
 (SELECT COUNT(*) FROM product_modifier_groups pg WHERE pg.product_id=p.id AND pg.status='active') modifier_count,
 (SELECT COUNT(*) FROM product_modifier_groups pg WHERE pg.product_id=p.id AND pg.status='active' AND pg.is_required=1) required_modifier_count":"";
$stmt = $pdo->prepare("SELECT id, name, description, category, price, promo_price, stock_quantity, image_url, is_available, is_limited_deal, is_popular {$catalogSelect},
                             CASE WHEN promo_price IS NOT NULL AND promo_price > 0 AND promo_price < price THEN promo_price ELSE price END AS effective_price
                      FROM products p WHERE vendor_id = ? AND ".ayooTrashPredicate($pdo,'product','p')." ORDER BY category ASC, name ASC, id ASC");
$stmt->execute([$vendorId]);
$products = [];
$categories = [];
foreach ($stmt->fetchAll() as $row) {
    $category = trim((string)($row['category'] ?? ''));
    if ($category !== '' && !in_array($category, $categories, true)) $categories[] = $category;
    $products[] = array_merge([
        'id' => (int)$row['id'], 'name' => (string)$row['name'], 'description' => (string)($row['description'] ?? ''),
        'category' => $category, 'price' => (float)$row['price'],
        'promo_price' => $row['promo_price'] !== null ? (float)$row['promo_price'] : null,
        'effective_price' => (float)$row['effective_price'],
        'stock_quantity' => $row['stock_quantity'] !== null ? (int)$row['stock_quantity'] : null,
        'image_url' => $row['image_url'], 'is_available' => (int)$row['is_available'] === 1, 'is_popular' => (int)$row['is_popular'] === 1, 'is_limited_deal' => (int)$row['is_limited_deal'] === 1,
        'variant_count'=>(int)($row['variant_count']??0),
    ],ayooCatalogProductSummary($row));
}
ayooJson(['success' => true, 'data' => ['catalog_schema_version'=>ayooCatalogReady($pdo)?2:1,'products' => $products, 'categories' => $categories]]);
