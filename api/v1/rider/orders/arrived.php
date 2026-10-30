<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/_order_conversation.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$userId = (int)$ctx['user']['id'];
$in = ayooInput();
$orderId = (int)($in['order_id'] ?? 0);
if ($orderId <= 0) {
    ayooJson(['success' => false, 'message' => 'Order is required.'], 422);
}

$stmt = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND rider_id = ? AND status = 'rider_assigned' LIMIT 1");
$stmt->execute([$orderId, $riderId]);
if (!$stmt->fetch()) {
    ayooJson(['success' => false, 'message' => 'Active assigned delivery not found.'], 404);
}

$check = $pdo->prepare("SELECT id FROM order_status_history WHERE order_id = ? AND actor_user_id = ? AND note = 'Rider arrived at store.' LIMIT 1");
$check->execute([$orderId, $userId]);
if (!$check->fetch()) {
    $pdo->prepare('INSERT INTO order_status_history (order_id, status, actor_user_id, note) VALUES (?, ?, ?, ?)')
        ->execute([$orderId, 'rider_assigned', $userId, 'Rider arrived at store.']);
}
ayooOrderRiderArrivedStoreMessage($pdo, $orderId);

ayooJson(['success' => true, 'message' => 'Arrival at store recorded.', 'data' => ['order_id' => $orderId]]);
