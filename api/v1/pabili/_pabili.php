<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_image.php';

function ayooPabiliCustomer(PDO $pdo): array
{
    $user = ayooAuthUser($pdo);
    if (($user['role'] ?? '') !== 'customer') {
        ayooJson(['success' => false, 'message' => 'Customer account required.'], 403);
    }
    return $user;
}

function ayooPabiliStatusLabel(string $status): string
{
    return match ($status) {
        'pending' => 'Finding a rider',
        'rider_assigned' => 'Rider assigned',
        'arrived_at_shop' => 'Rider at shop',
        'purchased' => 'Items purchased',
        'on_the_way' => 'On the way',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function ayooPabiliSaveImage(?string $encoded, string $prefix): ?string
{
    $binary = ayooImageBytesFromBase64($encoded, 8 * 1024 * 1024, 'Pabili image');
    if ($binary === null) return null;
    $dir = dirname(__DIR__, 3) . '/uploads/pabili';
    $name = ayooSaveWebpImage($binary, $dir, $prefix, 2000, 82, 'Pabili image');
    return '/uploads/pabili/' . $name;
}

function ayooPabiliPayload(array $row): array
{
    $actual = $row['actual_purchase_amount'] !== null ? (float)$row['actual_purchase_amount'] : null;
    $estimated = (float)$row['estimated_budget'];
    $deliveryFee = (float)$row['delivery_fee'];
    $total = $actual !== null ? $actual + $deliveryFee : $estimated + $deliveryFee;
    return [
        'id' => (int)$row['id'],
        'request_no' => (string)$row['request_no'],
        'status' => (string)$row['status'],
        'status_label' => ayooPabiliStatusLabel((string)$row['status']),
        'payment_method' => (string)$row['payment_method'],
        'payment_status' => (string)$row['payment_status'],
        'buy_from' => (string)$row['buy_from'],
        'item_list' => (string)$row['item_list'],
        'pickup_latitude' => (float)$row['pickup_latitude'],
        'pickup_longitude' => (float)$row['pickup_longitude'],
        'delivery_address' => (string)$row['delivery_address'],
        'delivery_latitude' => (float)$row['delivery_latitude'],
        'delivery_longitude' => (float)$row['delivery_longitude'],
        'estimated_budget' => $estimated,
        'actual_purchase_amount' => $actual,
        'delivery_fee' => $deliveryFee,
        'total' => $total,
        'notes' => $row['notes'] !== null ? (string)$row['notes'] : null,
        'reference_image_url' => $row['reference_image_url'] !== null ? (string)$row['reference_image_url'] : null,
        'receipt_image_url' => $row['receipt_image_url'] !== null ? (string)$row['receipt_image_url'] : null,
        'rider_id' => $row['rider_id'] !== null ? (int)$row['rider_id'] : null,
        'rider_name' => isset($row['rider_name']) && $row['rider_name'] !== null ? (string)$row['rider_name'] : null,
        'rider_phone' => isset($row['rider_phone']) && $row['rider_phone'] !== null ? (string)$row['rider_phone'] : null,
        'rider_latitude' => isset($row['rider_latitude']) && $row['rider_latitude'] !== null ? (float)$row['rider_latitude'] : null,
        'rider_longitude' => isset($row['rider_longitude']) && $row['rider_longitude'] !== null ? (float)$row['rider_longitude'] : null,
        'rider_last_location_at' => isset($row['rider_last_location_at']) && $row['rider_last_location_at'] !== null ? (string)$row['rider_last_location_at'] : null,
        'created_at' => (string)$row['created_at'],
        'updated_at' => (string)$row['updated_at'],
    ];
}

function ayooPabiliBaseQuery(): string
{
    return "SELECT p.*, ru.name AS rider_name, ru.phone AS rider_phone,
                   r.current_latitude AS rider_latitude, r.current_longitude AS rider_longitude,
                   r.last_location_at AS rider_last_location_at
            FROM pabili_requests p
            LEFT JOIN riders r ON r.id=p.rider_id
            LEFT JOIN users ru ON ru.id=r.user_id";
}
