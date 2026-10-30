<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_order_conversation.php';
require_once dirname(__DIR__) . '/_image.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$user = ayooAuthUser($pdo);
$role = (string)($user['role'] ?? '');
if (!in_array($role, ['customer', 'rider'], true)) {
    ayooJson(['success' => false, 'message' => 'Customer or rider account required.'], 403);
}

$input = $method === 'POST' ? ayooInput() : $_GET;
$orderNo = trim((string)($input['order_no'] ?? ''));
$orderId = (int)($input['order_id'] ?? 0);
if ($orderNo === '' && $orderId <= 0) {
    ayooJson(['success' => false, 'message' => 'Order number or order ID is required.'], 422);
}

$sql = "SELECT o.id, o.order_no, o.status, o.customer_id, o.rider_id,
               c.name AS customer_name, c.phone AS customer_phone,
               r.user_id AS rider_user_id, ru.name AS rider_name, ru.phone AS rider_phone
        FROM orders o
        JOIN users c ON c.id = o.customer_id
        LEFT JOIN riders r ON r.id = o.rider_id
        LEFT JOIN users ru ON ru.id = r.user_id
        WHERE " . ($orderNo !== '' ? "o.order_no = ?" : "o.id = ?") . " AND " . ayooTrashPredicate($pdo,'order','o') . "
        LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([$orderNo !== '' ? $orderNo : $orderId]);
$order = $stmt->fetch();
if (!$order) ayooJson(['success' => false, 'message' => 'Order not found.'], 404);

$userId = (int)$user['id'];
$isCustomer = $role === 'customer' && (int)$order['customer_id'] === $userId;
$isAssignedRider = $role === 'rider' && $order['rider_user_id'] !== null && (int)$order['rider_user_id'] === $userId;
if (!$isCustomer && !$isAssignedRider) {
    ayooJson(['success' => false, 'message' => 'You do not have access to this order inbox.'], 403);
}

require_once dirname(__DIR__).'/_booking_cleanup.php';
if(in_array($order['status'],['delivered','cancelled','rejected'],true)){
 ayooBookingCleanup($pdo,'order',(int)$order['id']);
 if($method==='POST')ayooJson(['success'=>false,'message'=>'This delivery conversation is closed.'],409);
}
if ($method === 'POST') {
    $pdo->beginTransaction();
    $lock=$pdo->prepare('SELECT status FROM orders WHERE id=? FOR UPDATE');$lock->execute([(int)$order['id']]);
    if(in_array($lock->fetchColumn(),['delivered','cancelled','rejected'],true)){$pdo->rollBack();ayooJson(['success'=>false,'message'=>'This delivery conversation is closed.'],409);}
    $message = trim((string)($input['message'] ?? ''));
    $imageBase64 = trim((string)($input['image_base64'] ?? $input['image_webp_base64'] ?? ''));
    $messageLength = function_exists('mb_strlen') ? mb_strlen($message, 'UTF-8') : strlen($message);
    if ($messageLength > 1000) ayooJson(['success' => false, 'message' => 'Message must be 1000 characters or less.'], 422);
    if ($message === '' && $imageBase64 === '') ayooJson(['success' => false, 'message' => 'Enter a message or attach an image.'], 422);

    $imageUrl = null;
    if ($imageBase64 !== '') {
        $imageBytes = ayooImageBytesFromBase64($imageBase64, 5 * 1024 * 1024, 'Order inbox image');

        $root = dirname(__DIR__, 3);
        $relativeDir = '/uploads/order-messages/' . (int)$order['id'];
        $diskDir = $root . $relativeDir;
        $filename = ayooSaveWebpImage($imageBytes, $diskDir, 'msg', 1080, 78, 'Order inbox image');
        $imageUrl = $relativeDir . '/' . $filename;
    }

    $insert = $pdo->prepare('INSERT INTO order_messages (order_id, sender_user_id, message, image_url, event_key) VALUES (?, ?, ?, ?, NULL)');
    $insert->execute([(int)$order['id'], $userId, $message, $imageUrl]);
    $pdo->commit();
}

$messagesStmt = $pdo->prepare(
    "SELECT m.id, m.sender_user_id, m.message, m.image_url, m.event_key, m.created_at,
            COALESCE(u.name, 'AYOO System') AS sender_name,
            COALESCE(u.role, 'system') AS sender_role
     FROM order_messages m
     LEFT JOIN users u ON u.id = m.sender_user_id
     WHERE m.order_id = ?
     ORDER BY m.id ASC
     LIMIT 400"
);
$messagesStmt->execute([(int)$order['id']]);
$messages = [];
foreach ($messagesStmt->fetchAll() as $row) {
    $senderUserId = $row['sender_user_id'] !== null ? (int)$row['sender_user_id'] : null;
    $messages[] = [
        'id' => (int)$row['id'],
        'sender_user_id' => $senderUserId,
        'sender_name' => (string)$row['sender_name'],
        'sender_role' => (string)$row['sender_role'],
        'message' => (string)$row['message'],
        'image_url' => $row['image_url'] !== null ? (string)$row['image_url'] : null,
        'created_at' => (string)$row['created_at'],
        'is_mine' => $senderUserId !== null && $senderUserId === $userId,
        'is_system' => $senderUserId === null,
    ];
}

ayooJson([
    'success' => true,
    'data' => [
        'order_id' => (int)$order['id'],
        'order_no' => (string)$order['order_no'],
        'customer' => ['name' => (string)$order['customer_name'], 'phone' => $order['customer_phone'] !== null ? (string)$order['customer_phone'] : null],
        'rider' => ['name' => $order['rider_name'] !== null ? (string)$order['rider_name'] : null, 'phone' => $order['rider_phone'] !== null ? (string)$order['rider_phone'] : null],
        'messages' => $messages,
        'refresh_after_seconds' => 3,
    ],
]);
