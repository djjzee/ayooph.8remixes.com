<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
if(ayooSoVendorBranch($pdo,$vendorId))ayooJson(['success'=>false,'message'=>'Shared brand categories are managed by AYOO Admin.'],403);
$in = ayooInput();
$name = trim((string)($in['name'] ?? ''));
if ($name === '' || mb_strlen($name) > 100) ayooJson(['success' => false, 'message' => 'Category name is required and must be 100 characters or less.'], 422);
$stmt = $pdo->prepare('SELECT id, name FROM vendor_product_categories WHERE vendor_id=? AND LOWER(name)=LOWER(?) LIMIT 1');
$stmt->execute([$vendorId, $name]);
$existing = $stmt->fetch();
if ($existing) {
    ayooJson(['success' => true, 'message' => 'Category already exists.', 'data' => ['category' => ['id' => (int)$existing['id'], 'name' => (string)$existing['name'], 'product_count' => 0]]]);
}
$stmt = $pdo->prepare('INSERT INTO vendor_product_categories (vendor_id, name) VALUES (?, ?)');
$stmt->execute([$vendorId, $name]);
$id = (int)$pdo->lastInsertId();
ayooJson(['success' => true, 'message' => 'Category added.', 'data' => ['category' => ['id' => $id, 'name' => $name, 'product_count' => 0]]]);
