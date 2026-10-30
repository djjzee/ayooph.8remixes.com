<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_smart_pabili.php';
require_once dirname(__DIR__).'/_store_organizer_vendor.php';
require_once dirname(__DIR__).'/_fulfillment.php';

require_once dirname(__DIR__) . '/_bootstrap.php';
require_once dirname(__DIR__,3).'/vendor/_accounts.php';

function ayooVendorContext(PDO $pdo): array
{
    $user = ayooAuthUser($pdo);
    if (($user['role'] ?? '') !== 'vendor') {
        ayooJson(['success' => false, 'message' => 'Vendor account required.'], 403);
    }
    if (($user['status'] ?? '') !== 'active') {
        ayooJson(['success' => false, 'message' => 'This vendor account is not active.'], 403);
    }
    $account=vendorAccount($pdo,(int)$user['id']);
    if (!$account) ayooJson(['success'=>false,'message'=>'Vendor account not found.'],404);
    if ((int)$account['must_change_password']===1) ayooJson(['success'=>false,'message'=>'Change your temporary password first.','must_change_password'=>true],403);

    $stmt = $pdo->prepare(
        "SELECT v.logo_path,v.banner_path,v.poster_path,v.id AS vendor_id, v.user_id, v.business_name, v.business_type, v.address,
                v.latitude, v.longitude, v.is_open,
                COALESCE(vp.subtitle, '') AS subtitle,
                COALESCE(vp.delivery_minutes, '20-30 mins') AS delivery_minutes,
                vp.opening_time, vp.closing_time,
                COALESCE(vp.minimum_order, 0) AS minimum_order,
                COALESCE(vp.preparation_minutes, 20) AS preparation_minutes,
                COALESCE(vp.rating, 4.80) AS rating,
                COALESCE(vp.emoji, '🛍️') AS emoji
         FROM vendors v
         LEFT JOIN vendor_profiles vp ON vp.vendor_id = v.id
         WHERE v.id = ?
         LIMIT 1"
    );
    $stmt->execute([(int)$account['vendor_id']]);
    $vendor = $stmt->fetch();
    if (!$vendor) {
        ayooJson(['success' => false, 'message' => 'Vendor profile not found.'], 404);
    }

    // An authenticated Vendor API request is an app heartbeat. Presence is
    // separate from is_open: one means the app is active, the other means the
    // store accepts orders.
    try {
        $presence=$pdo->prepare("INSERT INTO vendor_presence(vendor_id,source,last_seen_at) VALUES(?,'app',NOW()) ON DUPLICATE KEY UPDATE last_seen_at=NOW()");
        $presence->execute([(int)$vendor['vendor_id']]);
    } catch (Throwable $ignored) {
        // Keep existing Vendor APIs working until the additive SQL patch lands.
    }

    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'&&preg_match('~/vendor/(products|categories|store|social)/~',(string)($_SERVER['SCRIPT_NAME']??'')))ayooSpCatalogLock($pdo,(int)$vendor['vendor_id']);
    $vendor['fulfillment_mode']=ayooSpMode($pdo,(int)$vendor['vendor_id']);
    $vendor['can_manage_catalog']=$vendor['fulfillment_mode']==='partner_vendor';
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET' && preg_match('~/vendor/(products|categories|store|social)/~',(string)($_SERVER['SCRIPT_NAME']??'')) && !$vendor['can_manage_catalog'])ayooJson(['success'=>false,'message'=>'AYOO manages this Smart Pabili catalog. Vendor access is read-only.'],403);
    return ['user' => $user, 'vendor' => $vendor, 'account_role'=>$account['account_role']];
}

function ayooVendorStatusLabel(string $status): string
{
    return match ($status) {
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'preparing' => 'Preparing',
        'ready_for_pickup' => 'Ready for pickup',
        'rider_assigned' => 'Rider assigned',
        'picked_up' => 'Picked up',
        'on_the_way' => 'On the way',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function ayooVendorOrderPayload(array $row, array $items = []): array
{
    return [
        ...ayooFulfillmentPayload($row),
        'id' => (int)$row['id'],
        'order_no' => (string)$row['order_no'],
        'status' => (string)$row['status'],
        'status_label' => ayooVendorStatusLabel((string)$row['status']),
        'payment_method' => (string)$row['payment_method'],
        'payment_status' => (string)$row['payment_status'],
        'subtotal' => (float)$row['subtotal'],
        'delivery_fee' => (float)$row['delivery_fee'],
        'total' => (float)$row['total'],
        'vendor_commission_rate' => (float)($row['platform_commission_rate'] ?? 0),
        'vendor_commission_amount' => (float)($row['platform_commission'] ?? 0),
        'vendor_net_earnings' => round((float)$row['subtotal']-(float)($row['platform_commission'] ?? 0),2),
        'delivery_address' => (string)$row['delivery_address'],
        'notes' => $row['notes'] !== null ? (string)$row['notes'] : null,
        'created_at' => (string)$row['created_at'],
        'customer' => [
            'name' => (string)$row['customer_name'],
            'phone' => $row['customer_phone'] !== null ? (string)$row['customer_phone'] : null,
            'email' => $row['customer_email'] !== null ? (string)$row['customer_email'] : null,
        ],
        'items' => $items,
    ];
}
