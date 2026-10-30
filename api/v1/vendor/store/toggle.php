<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_vendor.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooVendorContext($pdo);
$vendorId = (int)$ctx['vendor']['vendor_id'];
$in = ayooInput();
$isOpen = filter_var($in['is_open'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($isOpen === null) ayooJson(['success' => false, 'message' => 'is_open is required.'], 422);
$stmt = $pdo->prepare('UPDATE vendors SET is_open = ? WHERE id = ?');
$stmt->execute([$isOpen ? 1 : 0, $vendorId]);
ayooJson(['success' => true, 'message' => $isOpen ? 'Store is now open.' : 'Store is now closed.', 'data' => ['is_open' => $isOpen]]);
