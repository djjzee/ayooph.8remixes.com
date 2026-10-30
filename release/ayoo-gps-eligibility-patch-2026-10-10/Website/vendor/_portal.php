<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_fulfillment.php';
require_once dirname(__DIR__).'/api/v1/_phase4_handover.php';
require_once __DIR__.'/_accounts.php';

require_once dirname(__DIR__) . '/config/environment.php';
ayooEnvironmentEnableBanner();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('ayoo_vendor_portal_' . ayooEnvironmentMode());
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

function vendorDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = require dirname(__DIR__) . '/config/database.php';
    return $pdo;
}

function vendorJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK);
    exit;
}

function vendorH(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function vendorCsrf(): string
{
    if (empty($_SESSION['vendor_csrf'])) $_SESSION['vendor_csrf'] = bin2hex(random_bytes(24));
    return (string)$_SESSION['vendor_csrf'];
}

function vendorValidateCsrf(?string $token): void
{
    $known = (string)($_SESSION['vendor_csrf'] ?? '');
    if ($known === '' || !is_string($token) || !hash_equals($known, $token)) {
        vendorJson(['success' => false, 'message' => 'Security token expired. Refresh the page and try again.'], 403);
    }
}

function vendorCurrent(bool $required = true): ?array
{
    $uid = (int)($_SESSION['vendor_user_id'] ?? 0);
    if ($uid <= 0) {
        if ($required) {
            $next = urlencode((string)($_SERVER['REQUEST_URI'] ?? '/vendor/'));
            header('Location: login.php?next=' . $next);
            exit;
        }
        return null;
    }
    $pdo = vendorDb();
    $stmt = $pdo->prepare(
        "SELECT u.id AS user_id,u.name,u.email,u.phone,u.status,
                COALESCE(s.staff_role,'ceo') account_role,COALESCE(s.must_change_password,0) must_change_password,
                v.logo_path,v.banner_path,v.poster_path,v.id AS vendor_id,v.business_name,v.business_type,v.address,v.latitude,v.longitude,v.is_open,
                COALESCE(vp.subtitle,'') subtitle,COALESCE(vp.delivery_minutes,'20-30 mins') delivery_minutes,
                vp.opening_time,vp.closing_time,COALESCE(vp.minimum_order,0) minimum_order,
                COALESCE(vp.preparation_minutes,20) preparation_minutes,COALESCE(vp.rating,4.80) rating
         FROM users u
         LEFT JOIN vendor_staff s ON s.user_id=u.id
         JOIN vendors v ON v.user_id=u.id OR v.id=s.vendor_id
         LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id
         WHERE u.id=? AND u.role='vendor' LIMIT 1"
    );
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    if (!$row || (string)$row['status'] !== 'active') {
        unset($_SESSION['vendor_user_id']);
        if ($required) {
            header('Location: login.php?error=account');
            exit;
        }
        return null;
    }
    if ($required && (int)$row['must_change_password'] === 1 && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'account.php') {
        header('Location: account.php?force=1');
        exit;
    }
    try {
        $presence=$pdo->prepare("INSERT INTO vendor_presence(vendor_id,source,last_seen_at) VALUES(?,'web',NOW()) ON DUPLICATE KEY UPDATE last_seen_at=NOW()");
        $presence->execute([(int)$row['vendor_id']]);
    } catch (Throwable $ignored) {
        // Do not block the portal before the additive presence table is installed.
    }
    return $row;
}

function vendorRequireJson(): array
{
    $row = vendorCurrent(false);
    if (!$row) vendorJson(['success' => false, 'message' => 'Vendor session expired. Please sign in again.', 'login_required' => true], 401);
    if ((int)$row['must_change_password'] === 1) vendorJson(['success'=>false,'message'=>'Change your temporary password first.'],403);
    return $row;
}

function vendorReadInput(): array
{
    $type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($type, 'application/json')) {
        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true);
        if (!is_array($data)) vendorJson(['success' => false, 'message' => 'Invalid request body.'], 400);
        return $data;
    }
    return $_POST;
}

function vendorStatusLabel(string $status): string
{
    return match ($status) {
        'pending' => 'New order', 'accepted' => 'Accepted', 'preparing' => 'Preparing',
        'ready_for_pickup' => 'Ready for pickup', 'rider_assigned' => 'Rider assigned',
        'picked_up' => 'Picked up', 'on_the_way' => 'On the way', 'delivered' => 'Delivered',
        'cancelled' => 'Cancelled', default => ucwords(str_replace('_', ' ', $status)),
    };
}

function vendorMoney(float|int|string|null $amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function vendorOrderRows(PDO $pdo, int $vendorId, string $scope = 'recent'): array
{
    $where = "o.vendor_id=? AND NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='order' AND dd.entity_id=o.id)";
    if ($scope === 'live') $where .= " AND o.status IN ('pending','accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way')";
    if ($scope === 'pending') $where .= " AND o.status='pending'";
    $limit = $scope === 'live' ? 80 : 160;
    $p3Join=ayooEnvironmentIsTest()?' LEFT JOIN ayoo_phase3_order_financials f3 ON f3.order_id=o.id AND f3.vendor_id=o.vendor_id ':'';
    $p4Join=ayooPhase4Enabled()?' LEFT JOIN ayoo_phase4_pickup_state p4 ON p4.order_id=o.id ':'';
    $p4Columns=ayooPhase4Enabled()?',p4.ready_at phase4_ready_at,p4.handed_at phase4_handed_at,p4.bag_count phase4_bag_count':',NULL phase4_ready_at,NULL phase4_handed_at,NULL phase4_bag_count';
    $p3Columns=ayooEnvironmentIsTest()?',COALESCE(f3.vendor_commission_pct,o.platform_commission_rate) vendor_commission_rate,COALESCE(f3.vendor_commission,o.platform_commission) vendor_commission_amount,COALESCE(f3.vendor_net,o.subtotal-o.platform_commission) vendor_net_earnings':',o.platform_commission_rate vendor_commission_rate,o.platform_commission vendor_commission_amount,(o.subtotal-o.platform_commission) vendor_net_earnings';
    $sql = "SELECT o.fulfillment_method,o.scheduled_for,o.fulfillment_release_at,o.id,o.order_no,o.status,o.payment_method,o.payment_status,o.subtotal,o.delivery_fee,o.total,
                   o.delivery_address,o.delivery_latitude,o.delivery_longitude,o.notes,o.created_at,o.updated_at {$p3Columns} {$p4Columns},
                   cu.name customer_name,cu.phone customer_phone,cu.email customer_email,
                   r.id rider_id,r.vehicle_type rider_vehicle_type,r.vehicle_plate rider_vehicle_plate,r.online_status rider_status,r.current_latitude rider_latitude,r.current_longitude rider_longitude,r.last_location_at,
                   ru.name rider_name,ru.phone rider_phone,ru.profile_photo rider_photo
            FROM orders o
            {$p3Join}
            {$p4Join}
            JOIN users cu ON cu.id=o.customer_id
            LEFT JOIN riders r ON r.id=o.rider_id
            LEFT JOIN users ru ON ru.id=r.user_id
            WHERE {$where}
            ORDER BY FIELD(o.status,'pending','accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way','delivered','cancelled'), o.id DESC
            LIMIT {$limit}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$vendorId]);
    $rows = $stmt->fetchAll();
    $itemStmt = $pdo->prepare('SELECT oi.product_id,oi.item_name,oi.unit_price,oi.quantity,oi.line_total,p.image_url FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? ORDER BY oi.id');
    foreach ($rows as &$row) {
        $itemStmt->execute([(int)$row['id']]);
        $row['items'] = $itemStmt->fetchAll();
        $row['total_items'] = array_sum(array_map(static fn($i)=>(int)$i['quantity'],$row['items']));
        $row['checkout_reference'] = ayooPhase4CheckoutReference($row['notes']);
        $row['pickup_verified'] = !empty($row['phase4_handed_at']);
        $row['rider_photo'] = !empty($row['rider_photo']) && str_starts_with(ltrim((string)$row['rider_photo'],'/'),'uploads/') ? '/'.ltrim((string)$row['rider_photo'],'/') : null;
        $row=array_merge($row,ayooFulfillmentPayload($row));
        $row['status_label'] = vendorStatusLabel((string)$row['status']);
    }
    unset($row);
    return $rows;
}

function vendorDashboard(PDO $pdo, int $vendorId): array
{
    $st = $pdo->prepare("SELECT COUNT(*) total_orders,
        COALESCE(SUM(status='pending'),0) pending_orders,
        COALESCE(SUM(status IN ('accepted','preparing','ready_for_pickup','rider_assigned','picked_up','on_the_way')),0) active_orders,
        COALESCE(SUM(CASE WHEN status='delivered' AND DATE(updated_at)=CURDATE() THEN subtotal ELSE 0 END),0) today_sales,
        COALESCE(SUM(DATE(created_at)=CURDATE()),0) today_orders,
        COALESCE(SUM(status='delivered'),0) delivered_orders
        FROM orders o WHERE o.vendor_id=? AND NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='order' AND dd.entity_id=o.id)");
    $st->execute([$vendorId]);
    $orders = $st->fetch() ?: [];
    $p = $pdo->prepare("SELECT COUNT(*) total_products,COALESCE(SUM(p.is_available=1),0) available_products,COALESCE(SUM(p.stock_quantity=0),0) sold_out FROM products p WHERE p.vendor_id=? AND NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='product' AND dd.entity_id=p.id)");
    $p->execute([$vendorId]);
    $products = $p->fetch() ?: [];
    return [
        'total_orders' => (int)($orders['total_orders'] ?? 0),
        'pending_orders' => (int)($orders['pending_orders'] ?? 0),
        'active_orders' => (int)($orders['active_orders'] ?? 0),
        'today_sales' => (float)($orders['today_sales'] ?? 0),
        'today_orders' => (int)($orders['today_orders'] ?? 0),
        'delivered_orders' => (int)($orders['delivered_orders'] ?? 0),
        'total_products' => (int)($products['total_products'] ?? 0),
        'available_products' => (int)($products['available_products'] ?? 0),
        'sold_out' => (int)($products['sold_out'] ?? 0),
    ];
}

function vendorProducts(PDO $pdo, int $vendorId): array
{
    $stmt = $pdo->prepare("SELECT p.id,p.name,p.description,p.category,p.price,p.promo_price,p.stock_quantity,p.image_url,p.is_available,p.is_limited_deal,p.is_popular,p.created_at,p.updated_at FROM products p WHERE p.vendor_id=? AND NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='product' AND dd.entity_id=p.id) ORDER BY p.category,p.name,p.id");
    $stmt->execute([$vendorId]);
    return $stmt->fetchAll();
}

function vendorCategories(PDO $pdo, int $vendorId): array
{
    $stmt = $pdo->prepare("SELECT c.id,c.name,c.sort_order,COUNT(p.id) product_count FROM vendor_product_categories c LEFT JOIN products p ON p.vendor_id=c.vendor_id AND p.category=c.name WHERE c.vendor_id=? GROUP BY c.id,c.name,c.sort_order ORDER BY c.sort_order,c.name");
    $stmt->execute([$vendorId]);
    return $stmt->fetchAll();
}

function vendorFinanceSummary(PDO $pdo, int $vendorId): array
{
    // Reuse immutable Phase 3 snapshot where available, keeping legacy orders compatible.
    $join=ayooEnvironmentIsTest()?' LEFT JOIN ayoo_phase3_order_financials f3 ON f3.order_id=o.id AND f3.vendor_id=o.vendor_id ':'';
    $comm=ayooEnvironmentIsTest()?'COALESCE(f3.vendor_commission,o.platform_commission)':'o.platform_commission';
    $net=ayooEnvironmentIsTest()?'COALESCE(f3.vendor_net,o.subtotal-o.platform_commission)':'(o.subtotal-o.platform_commission)';
    $st = $pdo->prepare("SELECT
      COALESCE(SUM(CASE WHEN o.status='delivered' THEN o.subtotal ELSE 0 END),0) gross,
      COALESCE(SUM(CASE WHEN o.status='delivered' THEN {$comm} ELSE 0 END),0) commission,
      COALESCE(SUM(CASE WHEN o.status='delivered' AND DATE(o.updated_at)=CURDATE() THEN {$net} ELSE 0 END),0) today_net,
      COALESCE(SUM(CASE WHEN o.status='delivered' AND YEARWEEK(o.updated_at,1)=YEARWEEK(CURDATE(),1) THEN {$net} ELSE 0 END),0) week_net,
      COALESCE(SUM(CASE WHEN o.status='delivered' AND YEAR(o.updated_at)=YEAR(CURDATE()) AND MONTH(o.updated_at)=MONTH(CURDATE()) THEN {$net} ELSE 0 END),0) month_net
      FROM orders o {$join} WHERE o.vendor_id=? AND NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='order' AND dd.entity_id=o.id)");
    $st->execute([$vendorId]);
    $r = $st->fetch() ?: [];
    $adjust = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN adjustment_type='credit' THEN amount WHEN adjustment_type IN ('debit','fee_adjustment') THEN -amount ELSE 0 END),0) FROM financial_adjustments WHERE party_type='vendor' AND party_id=?");
    $adjust->execute([$vendorId]);
    $adjustment = (float)$adjust->fetchColumn();
    $payout = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='paid' THEN amount ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('pending','approved') THEN amount ELSE 0 END),0) reserved FROM vendor_payout_requests WHERE vendor_id=?");
    $payout->execute([$vendorId]);
    $po = $payout->fetch() ?: [];
    $net = max(0.0, (float)($r['gross'] ?? 0) - (float)($r['commission'] ?? 0) + $adjustment);
    $paid = (float)($po['paid'] ?? 0); $reserved = (float)($po['reserved'] ?? 0);
    $min = 500.0;
    try { $s=$pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='vendor_min_payout' LIMIT 1"); $v=$s->fetchColumn(); if (is_numeric($v)) $min=(float)$v; } catch (Throwable $e) {}
    $walletAvailable=null;
    require_once dirname(__DIR__).'/api/v1/_wallet.php';
    if(ayooWalletReady($pdo)){
        $st=$pdo->prepare('SELECT user_id FROM vendors WHERE id=?');$st->execute([$vendorId]);$uid=(int)$st->fetchColumn();
        if(!ayooEnvironmentIsTest())ayooWalletSync($pdo,$uid); // Phase 3 finance pages are read-only in TEST.
        $walletAvailable=ayooWalletBalance($pdo,$uid)/100;
        $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='succeeded' THEN amount_cents ELSE 0 END),0) paid,COALESCE(SUM(CASE WHEN status IN ('requested','dispatching','pending') THEN amount_cents ELSE 0 END),0) reserved FROM ayoo_wallet_withdrawals WHERE user_id=?");$st->execute([$uid]);$wallet=$st->fetch();$paid+=(int)$wallet['paid']/100;$reserved+=(int)$wallet['reserved']/100;
    }
    return [
        'gross'=>(float)($r['gross']??0),'commission'=>(float)($r['commission']??0),'net'=>$net,
        'today_net'=>(float)($r['today_net']??0),'week_net'=>(float)($r['week_net']??0),'month_net'=>(float)($r['month_net']??0),
        'paid'=>$paid,'reserved'=>$reserved,'pending_settlement_amount'=>max(0.0,$net-$paid-$reserved),'available'=>$walletAvailable??max(0.0,$net-$paid-$reserved),'minimum_payout'=>$min,
    ];
}
