<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$managed=ayooSoVendorCategories($pdo,$vendorId);if($managed!==null)ayooJson(['success'=>true,'data'=>['categories'=>$managed,'brand_managed'=>true]]);
$stmt = $pdo->prepare("SELECT c.id, c.name, COUNT(p.id) product_count
                       FROM vendor_product_categories c
                       LEFT JOIN products p ON p.vendor_id = c.vendor_id AND p.category = c.name
                       WHERE c.vendor_id = ?
                       GROUP BY c.id, c.name, c.sort_order
                       ORDER BY c.sort_order ASC, c.id ASC");
$stmt->execute([$vendorId]);
$categories = [];
foreach ($stmt->fetchAll() as $row) {
    $categories[] = ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'product_count' => (int)$row['product_count']];
}
ayooJson(['success' => true, 'data' => ['categories' => $categories]]);
