<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_store_organizer_dispatch.php';
require_once dirname(__DIR__).'/_brand_branches.php';
require_once dirname(__DIR__) . '/_pricing.php';
require_once dirname(__DIR__) . '/_fulfillment.php';
require_once dirname(__DIR__) . '/_phase2_delivery.php';
require_once dirname(__DIR__) . '/_order_additions.php';
require_once dirname(__DIR__) . '/_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
}

$in = ayooInput();
$items = $in['items'] ?? null;
$lat = isset($in['delivery_latitude']) && is_numeric($in['delivery_latitude']) ? (float)$in['delivery_latitude'] : null;
$lng = isset($in['delivery_longitude']) && is_numeric($in['delivery_longitude']) ? (float)$in['delivery_longitude'] : null;

if (!is_array($items) || count($items) === 0) {
    ayooJson(['success'=>false,'message'=>'Your cart is empty.'],422);
}
if (count($items) > 80) {
    ayooJson(['success'=>false,'message'=>'Too many cart items.'],422);
}
if (($in['fulfillment_method']??'delivery')!=='pickup' && ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) {
    ayooJson(['success'=>false,'message'=>'Choose an exact delivery address from Google suggestions first.'],422);
}

$pdo = ayooDb();
$smartPabiliBufferPct=20.0;
try{$financialSettings=ayooPhase1Settings($pdo);$smartPabiliBufferPct=max(0,min(100,(float)($financialSettings['smart_pabili_price_buffer_pct']??20)));}catch(Throwable $ignored){}
$qtyByProduct = [];
foreach (ayooCatalogReady($pdo)?[]:$items as $item) {
    if (!is_array($item)) continue;
    $pid = (int)($item['product_id'] ?? 0);
    $qty = (int)($item['quantity'] ?? 0);
    if ($pid <= 0 || $qty <= 0 || $qty > 99) {
        ayooJson(['success'=>false,'message'=>'Invalid cart item quantity.'],422);
    }
    $qtyByProduct[$pid] = ($qtyByProduct[$pid] ?? 0) + $qty;
    if ($qtyByProduct[$pid] > 99) {
        ayooJson(['success'=>false,'message'=>'Quantity is too high for one product.'],422);
    }
}
if (!ayooCatalogReady($pdo) && !$qtyByProduct) ayooJson(['success'=>false,'message'=>'Your cart is empty.'],422);

try {
    $fulfillment=ayooFulfillmentOptions($in);
    $paymentMethod=strtolower(trim((string)($in['payment_method']??'')));
    $customerId=null;$rawToken=ayooBearerToken();
    if($rawToken){$auth=$pdo->prepare("SELECT u.id FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>NOW() AND u.status='active' AND u.role='customer' LIMIT 1");$auth->execute([hash('sha256',$rawToken)]);$found=(int)$auth->fetchColumn();if($found>0)$customerId=$found;}
    ayooAssertOrderingOpen($pdo);
    $productStmt = $pdo->prepare(
        "SELECT p.id,p.vendor_id,p.name,p.price,p.promo_price,p.stock_quantity,p.is_available,
                CASE WHEN p.promo_price IS NOT NULL AND p.promo_price>0 AND p.promo_price<p.price THEN p.promo_price ELSE p.price END effective_price,
                v.business_name,v.business_type,v.address,v.latitude,v.longitude,v.is_open,
                vp.opening_time,vp.closing_time,COALESCE(vp.minimum_order,0) minimum_order,COALESCE(vp.delivery_minutes,'20-30 mins') delivery_minutes
         FROM products p
         JOIN vendors v ON v.id=p.vendor_id
         JOIN users u ON u.id=v.user_id AND u.status='active'
         LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id
         WHERE p.id=? LIMIT 1"
    );

    $groups = ayooCatalogReady($pdo)?ayooCatalogBuildCartGroups($pdo,$items):[];
    foreach ($qtyByProduct as $productId => $qty) {
        $productStmt->execute([$productId]);
        $p = $productStmt->fetch();
        if (!$p || (int)$p['is_available'] !== 1) {
            throw new RuntimeException('One or more products are unavailable. Please refresh your cart.');
        }
        if ((int)$p['is_open'] !== 1) {
            throw new RuntimeException((string)$p['business_name'].' is currently closed.');
        }
        if ($p['stock_quantity'] !== null && (int)$p['stock_quantity'] < $qty) {
            throw new RuntimeException((string)$p['name'].' does not have enough stock.');
        }
        $vendorId = (int)$p['vendor_id'];
        if (!isset($groups[$vendorId])) {
            $groups[$vendorId] = [
                'vendor_id'=>$vendorId,
                'store_name'=>(string)$p['business_name'],
                'store_type'=>(string)$p['business_type'],
                'store_address'=>(string)($p['address'] ?? ''),
                'latitude'=>$p['latitude'] !== null ? (float)$p['latitude'] : null,
                'longitude'=>$p['longitude'] !== null ? (float)$p['longitude'] : null,
                'opening_time'=>$p['opening_time'],'closing_time'=>$p['closing_time'],'minimum_order'=>(float)$p['minimum_order'],
                'delivery_minutes'=>(string)$p['delivery_minutes'],
                'subtotal'=>0.0,
                'items'=>[],
            ];
        }
        $unit = (float)$p['effective_price'];
        $line = round($unit * $qty,2);
        $groups[$vendorId]['subtotal'] = round($groups[$vendorId]['subtotal'] + $line,2);
        $groups[$vendorId]['items'][] = [
            'product_id'=>(int)$p['id'],
            'name'=>(string)$p['name'],
            'unit_price'=>$unit,
            'quantity'=>$qty,
            'line_total'=>$line,
        ];
    }

    if($customerId!==null && $paymentMethod!==''){
        foreach($groups as &$group){$open=ayooOrderAdditionFind($pdo,$customerId,(int)$group['vendor_id'],$paymentMethod,(string)$fulfillment['fulfillment_method'],$lat,$lng,$fulfillment['scheduled_for']??null);$group['merge_parent_id']=$open?(int)$open['id']:null;$group['open_order_id']=$open?(int)$open['id']:null;}
        unset($group);
    }

    $stores = [];
    $grandSubtotal = 0.0;
    $grandPurchaseSubtotal = 0.0;
    $grandDelivery = 0.0;
    $grandTotal = 0.0;
    // A Smart Pabili cart is an estimate. Exact pickup, rider, funding and
    // payment eligibility remain mandatory in the checkout transaction.
    $partnerGroups=array_filter($groups,fn($group)=>ayooSpMode($pdo,(int)$group['vendor_id'])!=='smart_pabili');
    if($partnerGroups)ayooBrandAssertGroups($pdo,$partnerGroups,$lat,$lng,(string)$fulfillment['fulfillment_method']);
    foreach ($groups as $g) {
        ayooValidateScheduledStore($g,$fulfillment);
        if ($g['subtotal'] < $g['minimum_order']) {
            throw new RuntimeException($g['store_name'].' has a minimum order of ₱'.number_format($g['minimum_order'],2).'.');
        }
        $quote = ayooFulfillmentQuote($pdo,$fulfillment,$g['latitude'],$g['longitude'],$lat,$lng);
        $deliveryFee = !empty($g['merge_parent_id']) ? 0.0 : (float)$quote['delivery_fee'];
        $markup = ayooCustomerOrderMarkup($pdo,(float)$g['subtotal'],(int)$g['vendor_id']);
        $purchaseSubtotal = (float)$markup['purchase_subtotal'];
        $total = round($purchaseSubtotal + $deliveryFee,2);
        $mode=ayooSpMode($pdo,(int)$g['vendor_id']);
        $stores[] = [
            'sandbox'=>$mode==='smart_pabili'&&ayooSpSandboxCodCheckout($pdo,(int)$g['vendor_id']),'catalog_test'=>ayooSpCatalogTestCheckout($pdo,(int)$g['vendor_id']),'secure_model2'=>$mode==='smart_pabili'&&ayooSpV3Ready($pdo),'fulfillment_mode'=>$mode,'assisted_purchase_disclosure'=>$mode==='smart_pabili'?AYOO_SP_DISCLOSURE:null,
            'purchase_handling_fee'=>$mode==='smart_pabili'?(float)$markup['amount']:0,
            'default_price_increase_limit_pct'=>$mode==='smart_pabili'?$smartPabiliBufferPct:null,
            'vendor_id'=>$g['vendor_id'],
            'store_name'=>$g['store_name'],
            'store_address'=>$g['store_address'],
            'subtotal'=>$g['subtotal'],
            'purchase_subtotal'=>$purchaseSubtotal,
            'delivery_fee'=>$deliveryFee,
            'distance_km'=>(float)$quote['distance_km'],
            'long_distance'=>(bool)($quote['long_distance']??false),
            'remote_return_allowance'=>(float)($quote['remote_return_allowance']??0),
            'pricing_time_band'=>$quote['time_band']??null,
            'total'=>$total,
            'eta'=>$g['delivery_minutes'],
            'items'=>$g['items'],
        ];
        $grandSubtotal = round($grandSubtotal + $g['subtotal'],2);
        $grandPurchaseSubtotal = round($grandPurchaseSubtotal + $purchaseSubtotal,2);
        $grandDelivery = round($grandDelivery + $deliveryFee,2);
        $grandTotal = round($grandTotal + $total,2);
    }

    usort($stores, fn(array $a,array $b)=>strcmp($a['store_name'],$b['store_name']));
    ayooJson(['success'=>true,'data'=>[
        ...ayooFulfillmentPayload($fulfillment),
        'store_count'=>count($stores),
        'multi_store'=>count($stores)>1,
        'subtotal'=>$grandPurchaseSubtotal,
        'merchandise_subtotal'=>$grandSubtotal,
        'delivery_fee'=>$grandDelivery,
        'total'=>$grandTotal,
        'stores'=>$stores,
        'smart_pabili_default_price_increase_limit_pct'=>$smartPabiliBufferPct,
    ]]);
} catch (Throwable $e) {
    if(function_exists('ayooSoRiderError')&&($riderError=ayooSoRiderError($e)))ayooJson($riderError,409);
    ayooJson(['success'=>false,'message'=>$e->getMessage() ?: 'Unable to calculate cart total.'],422);
}
