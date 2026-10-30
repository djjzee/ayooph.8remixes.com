<?php
declare(strict_types=1);

function ayooOrderReceiptReady(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $ready = (bool)$pdo->query("SHOW TABLES LIKE 'ayoo_order_receipts'")->fetchColumn();
    } catch (Throwable $ignored) {
        $ready = false;
    }
    return $ready;
}

function ayooOrderReceipt(PDO $pdo, int $orderId): ?array
{
    if (!ayooOrderReceiptReady($pdo)) return null;
    $stmt = $pdo->prepare('SELECT status,not_received_reason,customer_note,responded_at FROM ayoo_order_receipts WHERE order_id=? LIMIT 1');
    $stmt->execute([$orderId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function ayooEnsureOrderReceipt(PDO $pdo, int $orderId, int $customerId): void
{
    if (!ayooOrderReceiptReady($pdo)) return;
    $pdo->prepare("INSERT IGNORE INTO ayoo_order_receipts (order_id,customer_id,status,rider_reported_at) VALUES (?,?,'waiting',UTC_TIMESTAMP())")
        ->execute([$orderId, $customerId]);
}

