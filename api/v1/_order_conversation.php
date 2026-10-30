<?php
declare(strict_types=1);

function ayooOrderSystemMessage(PDO $pdo, int $orderId, string $eventKey, string $message): void
{
    $eventKey = trim($eventKey);
    $message = trim($message);
    if ($orderId <= 0 || $eventKey === '' || $message === '') return;
    require_once __DIR__.'/_booking_cleanup.php';
    if(ayooBookingTerminal($pdo,'order',$orderId))return;
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO order_messages (order_id, sender_user_id, message, event_key) VALUES (?, NULL, ?, ?)'
    );
    $stmt->execute([$orderId, $message, $eventKey]);
}

function ayooOrderConversationSnapshot(PDO $pdo, int $orderId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT o.id,o.order_no,o.status,o.payment_method,o.payment_status,o.total,
                o.delivery_address,o.delivery_latitude,o.delivery_longitude,
                v.business_name,
                r.id AS rider_id,ru.name AS rider_name
         FROM orders o
         JOIN vendors v ON v.id=o.vendor_id
         LEFT JOIN riders r ON r.id=o.rider_id
         LEFT JOIN users ru ON ru.id=r.user_id
         WHERE o.id=? LIMIT 1"
    );
    $stmt->execute([$orderId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function ayooOrderStatusSystemMessage(PDO $pdo, int $orderId, string $status, ?string $detail = null): void
{
    if(in_array($status,['delivered','cancelled'],true)){
        require_once __DIR__.'/_wallet.php';
        ayooWalletSettle($pdo,'order',$orderId);
    }
    $o = ayooOrderConversationSnapshot($pdo, $orderId);
    if (!$o) return;
    $store = trim((string)$o['business_name']) !== '' ? (string)$o['business_name'] : 'the store';
    $rider = trim((string)($o['rider_name'] ?? '')) !== '' ? (string)$o['rider_name'] : 'Your AYOO rider';
    $riderId = (int)($o['rider_id'] ?? 0);
    require_once __DIR__.'/_smart_pabili.php';
    $shopping=ayooSpIsOrder($pdo,$orderId);

    $eventKey = 'status:' . $status;
    $message = null;
    switch ($status) {
        case 'pending':
            $message = $shopping?'AYOO received your assisted-purchase order and is finding an eligible rider.':"Order received. We're waiting for {$store} to confirm it.";
            break;
        case 'accepted':
            $message = "{$store} accepted your order. Preparation will begin shortly.";
            break;
        case 'preparing':
            $message = "{$store} is preparing your order now.";
            break;
        case 'ready_for_pickup':
            $message = $shopping?'AYOO is finding a rider to shop at the selected store.':'Your order is packed and ready for pickup. AYOO is looking for an available rider.';
            break;
        case 'rider_assigned':
            $eventKey = 'rider_assigned:' . $riderId;
            $message = $shopping?"{$rider} accepted the shopping task and is heading to {$store}.":"{$rider} accepted the delivery and is heading to {$store} to collect your order.";
            break;
        case 'picked_up':
            $eventKey = 'picked_up:' . $riderId;
            $message = $shopping?"{$rider} completed the approved purchase at {$store} and is preparing to deliver it.":"{$rider} has picked up your order from {$store}.";
            break;
        case 'on_the_way':
            $eventKey = 'on_the_way:' . $riderId;
            $message = "Your order is on the way. {$rider} is heading to your delivery address.";
            break;
        case 'delivered':
            $message = 'Delivery completed. Thank you for ordering with AYOO.';
            break;
        case 'cancelled':
            $reason = trim((string)$detail);
            $message = $reason !== '' ? "This order was cancelled by the store. Reason: {$reason}" : 'This order was cancelled. Please check the order details for the latest information.';
            break;
    }
    if ($message !== null) ayooOrderSystemMessage($pdo, $orderId, $eventKey, $message);
    if(in_array($status,['delivered','cancelled'],true))ayooBookingCleanup($pdo,'order',$orderId);
}

function ayooOrderRiderArrivedStoreMessage(PDO $pdo, int $orderId): void
{
    $o = ayooOrderConversationSnapshot($pdo, $orderId);
    if (!$o) return;
    $riderId = (int)($o['rider_id'] ?? 0);
    $rider = trim((string)($o['rider_name'] ?? '')) !== '' ? (string)$o['rider_name'] : 'Your AYOO rider';
    $store = trim((string)$o['business_name']) !== '' ? (string)$o['business_name'] : 'the store';
    ayooOrderSystemMessage($pdo, $orderId, 'rider_arrived_store:' . $riderId, "{$rider} has arrived at {$store} and is waiting to collect your order.");
}

function ayooOrderRiderReleasedMessage(PDO $pdo, int $orderId, int $riderId, string $riderName): void
{
    $name = trim($riderName) !== '' ? $riderName : 'The assigned rider';
    ayooOrderSystemMessage($pdo, $orderId, 'rider_released:' . $riderId, "{$name} can no longer continue this delivery. AYOO is finding another rider for your order.");
}

function ayooGeoDistanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371000.0;
    $p1 = deg2rad($lat1);
    $p2 = deg2rad($lat2);
    $dp = deg2rad($lat2 - $lat1);
    $dl = deg2rad($lng2 - $lng1);
    $a = sin($dp/2) * sin($dp/2) + cos($p1) * cos($p2) * sin($dl/2) * sin($dl/2);
    return $r * 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
}

function ayooOrderNearDeliveryMessage(PDO $pdo, int $orderId, float $riderLat, float $riderLng): void
{
    $o = ayooOrderConversationSnapshot($pdo, $orderId);
    if (!$o || (string)$o['status'] !== 'on_the_way') return;
    if ($o['delivery_latitude'] === null || $o['delivery_longitude'] === null) return;
    $meters = ayooGeoDistanceMeters($riderLat, $riderLng, (float)$o['delivery_latitude'], (float)$o['delivery_longitude']);
    if ($meters > 500.0) return;

    $riderId = (int)($o['rider_id'] ?? 0);
    $rider = trim((string)($o['rider_name'] ?? '')) !== '' ? (string)$o['rider_name'] : 'Your AYOO rider';
    if ((string)$o['payment_method'] === 'cod' && (string)$o['payment_status'] === 'unpaid') {
        $amount = '₱' . number_format((float)$o['total'], 2);
        $message = "{$rider} is less than 500 meters from your delivery location. Please be ready to receive the order and prepare the exact COD amount of {$amount}.";
    } else {
        $message = "{$rider} is less than 500 meters from your delivery location. Please be ready to receive your order.";
    }
    ayooOrderSystemMessage($pdo, $orderId, 'near_delivery_500m:' . $riderId, $message);
}
