<?php
declare(strict_types=1);

require_once __DIR__ . '/_rider.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$visibleOrder = ayooTrashPredicate($pdo,'order','o');
$visiblePabili = ayooTrashPredicate($pdo,'pabili','p');
$visiblePharmacy = ayooTrashPredicate($pdo,'pharmacy','pr');

$orderStats = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS total_deliveries,
        COALESCE(SUM(CASE WHEN status = 'delivered' THEN rider_earning ELSE 0 END), 0) AS total_earnings,
        SUM(CASE WHEN status = 'delivered' AND DATE(updated_at) = CURDATE() THEN 1 ELSE 0 END) AS today_deliveries,
        COALESCE(SUM(CASE WHEN status = 'delivered' AND DATE(updated_at) = CURDATE() THEN rider_earning ELSE 0 END), 0) AS today_earnings,
        SUM(CASE WHEN status IN ('rider_assigned','picked_up','on_the_way') THEN 1 ELSE 0 END) AS active_deliveries
     FROM orders o WHERE o.rider_id = ? AND {$visibleOrder}"
);
$orderStats->execute([$riderId]);
$o = $orderStats->fetch() ?: [];

$pabiliStats = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) total_deliveries,
        COALESCE(SUM(CASE WHEN status='delivered' THEN rider_earning ELSE 0 END),0) total_earnings,
        SUM(CASE WHEN status='delivered' AND DATE(delivered_at)=CURDATE() THEN 1 ELSE 0 END) today_deliveries,
        COALESCE(SUM(CASE WHEN status='delivered' AND DATE(delivered_at)=CURDATE() THEN rider_earning ELSE 0 END),0) today_earnings,
        SUM(CASE WHEN status IN ('rider_assigned','arrived_at_shop','purchased','on_the_way') THEN 1 ELSE 0 END) active_deliveries
     FROM pabili_requests p WHERE p.rider_id=? AND {$visiblePabili}"
);
$pabiliStats->execute([$riderId]);
$p = $pabiliStats->fetch() ?: [];

$pharmacyStats = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) total_deliveries,
        COALESCE(SUM(CASE WHEN status='delivered' THEN rider_earning ELSE 0 END),0) total_earnings,
        SUM(CASE WHEN status='delivered' AND DATE(delivered_at)=CURDATE() THEN 1 ELSE 0 END) today_deliveries,
        COALESCE(SUM(CASE WHEN status='delivered' AND DATE(delivered_at)=CURDATE() THEN rider_earning ELSE 0 END),0) today_earnings,
        SUM(CASE WHEN status IN ('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way') THEN 1 ELSE 0 END) active_deliveries
     FROM pharmacy_requests pr WHERE pr.rider_id=? AND {$visiblePharmacy}"
);
$pharmacyStats->execute([$riderId]);
$ph = $pharmacyStats->fetch() ?: [];

$regularAvailable = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE {$visibleOrder} AND o.status = 'ready_for_pickup' AND o.rider_id IS NULL AND o.fulfillment_method='delivery' AND (o.fulfillment_release_at IS NULL OR o.fulfillment_release_at<=UTC_TIMESTAMP())")->fetchColumn();
$pabiliAvailable = (int)$pdo->query("SELECT COUNT(*) FROM pabili_requests p WHERE {$visiblePabili} AND p.status='pending' AND p.rider_id IS NULL")->fetchColumn();
$pharmacyAvailable = (int)$pdo->query("SELECT COUNT(*) FROM pharmacy_requests pr WHERE {$visiblePharmacy} AND pr.status='ready_for_rider' AND pr.rider_id IS NULL")->fetchColumn();

ayooJson([
    'success' => true,
    'data' => [
        'rider' => [
            'rider_id' => $riderId,
            'name' => (string)$ctx['rider']['name'],
            'email' => $ctx['rider']['email'] !== null ? (string)$ctx['rider']['email'] : null,
            'phone' => $ctx['rider']['phone'] !== null ? (string)$ctx['rider']['phone'] : null,
            'online_status' => (string)$ctx['rider']['online_status'],
            'vehicle_type' => $ctx['rider']['vehicle_type'] !== null ? (string)$ctx['rider']['vehicle_type'] : null,
            'vehicle_plate' => $ctx['rider']['vehicle_plate'] !== null ? (string)$ctx['rider']['vehicle_plate'] : null,
        ],
        'face_recognition_enabled' => ayooRiderIdentityEnabled($pdo),
        'identity' => $ctx['identity'],
        'stats' => [
            'available_orders' => $regularAvailable + $pabiliAvailable + $pharmacyAvailable,
            'active_deliveries' => (int)($o['active_deliveries'] ?? 0) + (int)($p['active_deliveries'] ?? 0) + (int)($ph['active_deliveries'] ?? 0),
            'today_deliveries' => (int)($o['today_deliveries'] ?? 0) + (int)($p['today_deliveries'] ?? 0) + (int)($ph['today_deliveries'] ?? 0),
            'today_earnings' => (float)($o['today_earnings'] ?? 0) + (float)($p['today_earnings'] ?? 0) + (float)($ph['today_earnings'] ?? 0),
            'total_deliveries' => (int)($o['total_deliveries'] ?? 0) + (int)($p['total_deliveries'] ?? 0) + (int)($ph['total_deliveries'] ?? 0),
            'total_earnings' => (float)($o['total_earnings'] ?? 0) + (float)($p['total_earnings'] ?? 0) + (float)($ph['total_earnings'] ?? 0),
        ],
    ],
]);
