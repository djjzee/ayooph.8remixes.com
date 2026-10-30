<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__) . '/_image.php';

function ayooPharmacyCustomer(PDO $pdo): array
{
    $user = ayooAuthUser($pdo);
    if (($user['role'] ?? '') !== 'customer') {
        ayooJson(['success' => false, 'message' => 'Customer account required.'], 403);
    }
    return $user;
}

function ayooPharmacyStatusLabel(string $status): string
{
    return match ($status) {
        'submitted' => 'Waiting for pharmacy',
        'clarification_requested' => 'Pharmacy needs clarification',
        'quoted' => 'Final amount ready',
        'ready_for_rider' => 'Finding a rider',
        'rider_assigned' => 'Rider assigned',
        'arrived_at_pharmacy' => 'Rider at pharmacy',
        'picked_up' => 'Medicines picked up',
        'on_the_way' => 'On the way',
        'delivered' => 'Delivered',
        'rejected' => 'Rejected by pharmacy',
        'cancelled' => 'Cancelled',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function ayooPharmacySaveImage(?string $encoded, string $prefix): string
{
    $binary = ayooImageBytesFromBase64($encoded, 8 * 1024 * 1024, 'Prescription image');
    if ($binary === null) ayooJson(['success'=>false,'message'=>'Prescription image is required.'],422);
    $dir = dirname(__DIR__, 3) . '/storage/private/pharmacy';
    return ayooSaveWebpImage($binary, $dir, $prefix, 2200, 84, 'Prescription image');
}

function ayooPharmacyStoredImagePath(string $stored): ?string
{
    $stored = trim($stored);
    if ($stored === '') return null;
    $root = dirname(__DIR__, 3);
    // Current private format stores only the randomized filename.
    if (!str_contains($stored, '/') && !str_contains($stored, '\\')) {
        $path = $root . '/storage/private/pharmacy/' . basename($stored);
        return is_file($path) ? $path : null;
    }
    // Backward-compatible fallback for early local test records.
    if (str_starts_with($stored, '/uploads/pharmacy/')) {
        $path = $root . $stored;
        return is_file($path) ? $path : null;
    }
    return null;
}

function ayooPharmacyStreamImage(string $stored): never
{
    $path = ayooPharmacyStoredImagePath($stored);
    if ($path === null) {
        ayooJson(['success'=>false,'message'=>'Prescription image not found.'],404);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($path));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

function ayooPharmacyBaseQuery(): string
{
    return "SELECT pr.*,
                   v.business_name AS pharmacy_name, v.address AS pharmacy_address,
                   v.latitude AS pharmacy_latitude, v.longitude AS pharmacy_longitude,
                   c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                   ru.name AS rider_name, ru.phone AS rider_phone,
                   r.current_latitude AS rider_latitude, r.current_longitude AS rider_longitude,
                   r.last_location_at AS rider_last_location_at
            FROM pharmacy_requests pr
            JOIN vendors v ON v.id=pr.vendor_id
            JOIN users c ON c.id=pr.customer_id
            LEFT JOIN riders r ON r.id=pr.rider_id
            LEFT JOIN users ru ON ru.id=r.user_id";
}

function ayooPharmacyPayload(array $row): array
{
    $quoted = $row['quoted_subtotal'] !== null ? (float)$row['quoted_subtotal'] : null;
    $fee = (float)$row['delivery_fee'];
    return [
        'id' => (int)$row['id'],
        'request_no' => (string)$row['request_no'],
        'status' => (string)$row['status'],
        'status_label' => ayooPharmacyStatusLabel((string)$row['status']),
        'payment_method' => (string)$row['payment_method'],
        'payment_status' => (string)$row['payment_status'],
        'requested_items' => (string)$row['requested_items'],
        'prescription_image_url' => (string)$row['prescription_image_url'],
        'customer_notes' => $row['customer_notes'] !== null ? (string)$row['customer_notes'] : null,
        'pharmacy_message' => $row['pharmacy_message'] !== null ? (string)$row['pharmacy_message'] : null,
        'customer_response' => $row['customer_response'] !== null ? (string)$row['customer_response'] : null,
        'availability_notes' => $row['availability_notes'] !== null ? (string)$row['availability_notes'] : null,
        'quoted_subtotal' => $quoted,
        'delivery_fee' => $fee,
        'total' => (float)$row['total'],
        'delivery_address' => (string)$row['delivery_address'],
        'delivery_latitude' => (float)$row['delivery_latitude'],
        'delivery_longitude' => (float)$row['delivery_longitude'],
        'pharmacy_id' => (int)$row['vendor_id'],
        'pharmacy_name' => (string)$row['pharmacy_name'],
        'pharmacy_address' => (string)($row['pharmacy_address'] ?? ''),
        'pharmacy_latitude' => $row['pharmacy_latitude'] !== null ? (float)$row['pharmacy_latitude'] : null,
        'pharmacy_longitude' => $row['pharmacy_longitude'] !== null ? (float)$row['pharmacy_longitude'] : null,
        'customer_name' => (string)$row['customer_name'],
        'customer_phone' => $row['customer_phone'] !== null ? (string)$row['customer_phone'] : null,
        'rider_id' => $row['rider_id'] !== null ? (int)$row['rider_id'] : null,
        'rider_name' => isset($row['rider_name']) && $row['rider_name'] !== null ? (string)$row['rider_name'] : null,
        'rider_phone' => isset($row['rider_phone']) && $row['rider_phone'] !== null ? (string)$row['rider_phone'] : null,
        'rider_latitude' => isset($row['rider_latitude']) && $row['rider_latitude'] !== null ? (float)$row['rider_latitude'] : null,
        'rider_longitude' => isset($row['rider_longitude']) && $row['rider_longitude'] !== null ? (float)$row['rider_longitude'] : null,
        'rider_last_location_at' => isset($row['rider_last_location_at']) && $row['rider_last_location_at'] !== null ? (string)$row['rider_last_location_at'] : null,
        'quoted_at' => $row['quoted_at'] !== null ? (string)$row['quoted_at'] : null,
        'customer_accepted_at' => $row['customer_accepted_at'] !== null ? (string)$row['customer_accepted_at'] : null,
        'delivered_at' => $row['delivered_at'] !== null ? (string)$row['delivered_at'] : null,
        'created_at' => (string)$row['created_at'],
        'updated_at' => (string)$row['updated_at'],
    ];
}

function ayooPharmacyHistory(PDO $pdo, int $requestId, string $status, ?int $actorUserId, string $note): void
{
    if(in_array($status,['delivered','cancelled'],true)){
        require_once dirname(__DIR__).'/_wallet.php';
        ayooWalletSettle($pdo,'pharmacy',$requestId);
    }
    $stmt = $pdo->prepare('INSERT INTO pharmacy_request_history (pharmacy_request_id,status,actor_user_id,note) VALUES (?,?,?,?)');
    $stmt->execute([$requestId, $status, $actorUserId, mb_substr($note, 0, 255)]);
}
