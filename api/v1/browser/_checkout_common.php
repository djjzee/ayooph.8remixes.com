<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_store_organizer_dispatch.php';

require_once dirname(__DIR__) . '/_smart_pabili.php';
require_once dirname(__DIR__) . '/_brand_branches.php';
require_once dirname(__DIR__) . '/_pricing.php';
require_once dirname(__DIR__) . '/_fulfillment.php';
require_once dirname(__DIR__) . '/_order_conversation.php';
require_once dirname(__DIR__) . '/_phase2_delivery.php';
require_once dirname(__DIR__) . '/_order_display.php';
require_once dirname(__DIR__) . '/_delivery_merge.php';
require_once dirname(__DIR__) . '/_order_additions.php';
require_once dirname(__DIR__) . '/_catalog.php';
require_once dirname(__DIR__) . '/_financial_mode.php';

function ayooBrowserPaymentOrderNo(PDO $pdo): string
{
    for ($a=0;$a<8;$a++) {
        $candidate='AY-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $st=$pdo->prepare('SELECT id FROM orders WHERE order_no=? LIMIT 1');
        $st->execute([$candidate]);
        if (!$st->fetch()) return $candidate;
    }
    return 'AY-'.date('ymdHis').'-'.random_int(100,999);
}

function ayooBrowserNormalizeCartItems(mixed $items): array
{
    if (!is_array($items) || count($items) === 0) throw new RuntimeException('Your cart is empty.');
    if (count($items) > 80) throw new RuntimeException('Too many cart items.');
    $qtyByProduct=[];
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $pid=(int)($item['product_id'] ?? 0);
        $qty=(int)($item['quantity'] ?? 0);
        if ($pid<=0 || $qty<=0 || $qty>99) throw new RuntimeException('Invalid cart item quantity.');
        $qtyByProduct[$pid]=($qtyByProduct[$pid] ?? 0)+$qty;
        if ($qtyByProduct[$pid]>99) throw new RuntimeException('Quantity is too high for one product.');
    }
    if (!$qtyByProduct) throw new RuntimeException('Your cart is empty.');
    ksort($qtyByProduct,SORT_NUMERIC);
    return $qtyByProduct;
}

function ayooBrowserBuildPaymentSnapshot(PDO $pdo, mixed $items, string $address, float $lat, float $lng, array $fulfillmentInput=[], int $customerId=0, string $paymentMethod=''): array
{
    $fulfillment=ayooFulfillmentOptions($fulfillmentInput);
    if ($fulfillment['fulfillment_method']==='delivery' && $address === '') throw new RuntimeException('Delivery address is required.');
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) throw new RuntimeException('Choose an exact delivery address first.');
    ayooAssertOrderingOpen($pdo);
    $qtyByProduct=ayooCatalogReady($pdo)?[]:ayooBrowserNormalizeCartItems($items);

    $productStmt=$pdo->prepare(
        "SELECT p.id,p.vendor_id,p.name,p.price,p.promo_price,p.stock_quantity,p.is_available,
                CASE WHEN p.promo_price IS NOT NULL AND p.promo_price>0 AND p.promo_price<p.price THEN p.promo_price ELSE p.price END effective_price,
                v.business_name,v.address,v.latitude,v.longitude,v.is_open,
                vp.opening_time,vp.closing_time,COALESCE(vp.minimum_order,0) minimum_order,COALESCE(vp.delivery_minutes,'20-30 mins') delivery_minutes
         FROM products p
         JOIN vendors v ON v.id=p.vendor_id
         JOIN users vu ON vu.id=v.user_id AND vu.status='active'
         LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id
         WHERE p.id=? LIMIT 1"
    );

    $groups=ayooCatalogReady($pdo)?ayooCatalogBuildCartGroups($pdo,$items):[];
    foreach ($qtyByProduct as $productId=>$qty) {
        $productStmt->execute([$productId]);
        $p=$productStmt->fetch();
        if (!$p || (int)$p['is_available']!==1) throw new RuntimeException('One or more products are unavailable. Please refresh your cart.');
        if ((int)$p['is_open']!==1) throw new RuntimeException((string)$p['business_name'].' is currently closed.');
        if ($p['stock_quantity']!==null && (int)$p['stock_quantity']<$qty) throw new RuntimeException((string)$p['name'].' does not have enough stock.');
        $vendorId=(int)$p['vendor_id'];
        if (!isset($groups[$vendorId])) {
            $groups[$vendorId]=[
                'vendor_id'=>$vendorId,
                'store_name'=>(string)$p['business_name'],'store_address'=>(string)$p['address'],
                'latitude'=>$p['latitude']!==null?(float)$p['latitude']:null,
                'longitude'=>$p['longitude']!==null?(float)$p['longitude']:null,
                'opening_time'=>$p['opening_time'],'closing_time'=>$p['closing_time'],'minimum_order'=>(float)$p['minimum_order'],
                'delivery_minutes'=>(string)$p['delivery_minutes'],
                'subtotal'=>0.0,
                'items'=>[],
            ];
        }
        $unit=(float)$p['effective_price'];
        $line=round($unit*$qty,2);
        $groups[$vendorId]['subtotal']=round($groups[$vendorId]['subtotal']+$line,2);
        $groups[$vendorId]['items'][]=[
            'product_id'=>(int)$p['id'],
            'item_name'=>(string)$p['name'],
            'unit_price'=>$unit,
            'quantity'=>$qty,
            'line_total'=>$line,
            'tracked_stock'=>$p['stock_quantity']!==null,
        ];
    }

    ayooBrandAssertGroups($pdo,$groups,$lat,$lng,(string)$fulfillment['fulfillment_method']);
    if ($customerId>0 && $paymentMethod!=='') {
        foreach ($groups as &$group) {
            $open=ayooOrderAdditionFind($pdo,$customerId,(int)$group['vendor_id'],$paymentMethod,(string)$fulfillment['fulfillment_method'],$lat,$lng,$fulfillment['scheduled_for']??null);
            $group['merge_parent_id']=$open ? (int)$open['id'] : null;
            $group['open_order_id']=$open ? (int)$open['id'] : null;
        }
        unset($group);
    }

    $stores=[];$grandSubtotal=0.0;$grandPurchaseSubtotal=0.0;$grandDelivery=0.0;$grandTotal=0.0;
    foreach ($groups as $g) {
        ayooSpAssertCheckout($pdo,(int)$g['vendor_id'],$paymentMethod?:'cod',(string)$fulfillment['fulfillment_method']);
        ayooPcPurchasePreflight($pdo,(int)$g['vendor_id'],(int)round($g['subtotal']*100));
        if(!ayooSpCatalogTestCheckout($pdo,(int)$g['vendor_id'])&&ayooSpSandboxEnabled($pdo)&&ayooSpMode($pdo,(int)$g['vendor_id'])==='smart_pabili')ayooSpSandboxScope($pdo,['vendor_id'=>(int)$g['vendor_id'],'customer_id'=>$customerId,'financial_livemode'=>0]);
        ayooValidateScheduledStore($g,$fulfillment);
        if (empty($g['open_order_id']) && $g['subtotal']<$g['minimum_order']) throw new RuntimeException($g['store_name'].' has a minimum order of ₱'.number_format($g['minimum_order'],2).'.');
        $quote=ayooFulfillmentQuote($pdo,$fulfillment,$g['latitude'],$g['longitude'],$lat,$lng);
        $mergeParentId=(int)($g['merge_parent_id']??0);
        $deliveryFee=$mergeParentId>0?0.0:(float)$quote['delivery_fee'];
        $commissionRate=ayooCommissionRate($pdo,'order',(int)$g['vendor_id']);
        $commission=round($g['subtotal']*$commissionRate/100,2);
        $riderEarning=$mergeParentId>0?0.0:round((float)$quote['rider_earning'],2);
        $markup=ayooCustomerOrderMarkup($pdo,(float)$g['subtotal'],(int)$g['vendor_id']);
        $purchaseSubtotal=(float)$markup['purchase_subtotal'];
        $total=round($purchaseSubtotal+$deliveryFee,2);
        ayooSoAssertCheckout($pdo,(int)$g['vendor_id'],$lat,$lng,$paymentMethod?:'gcash',$total,(float)$g['subtotal'],(string)$fulfillment['fulfillment_method']);
        $stores[]=[
            'vendor_id'=>$g['vendor_id'],
            'pabili_catalog_snapshot'=>ayooPcPaymentSnapshot($pdo,$g),
            'organizer_snapshot'=>ayooSoPaymentSnapshot($pdo,(int)$g['vendor_id']),
            'fulfillment_mode'=>ayooSpMode($pdo,(int)$g['vendor_id'],true),
            'store_name'=>$g['store_name'],'store_address'=>$g['store_address'],'latitude'=>$g['latitude'],'longitude'=>$g['longitude'],
            'subtotal'=>$g['subtotal'],
            'purchase_subtotal'=>$purchaseSubtotal,
            'customer_markup_amount'=>(float)$markup['amount'],
            'delivery_fee'=>$deliveryFee,
            'distance_km'=>(float)$quote['distance_km'],
            'commission_rate'=>$commissionRate,
            'commission'=>$commission,
            'rider_earning'=>$riderEarning,
            'merge_parent_id'=>$mergeParentId>0?$mergeParentId:null,
            'open_order_id'=>$mergeParentId>0?$mergeParentId:null,
            'total'=>$total,
            'eta'=>$g['delivery_minutes'],
            'items'=>$g['items'],
        ];
        $grandSubtotal=round($grandSubtotal+$g['subtotal'],2);
        $grandPurchaseSubtotal=round($grandPurchaseSubtotal+$purchaseSubtotal,2);
        $grandDelivery=round($grandDelivery+$deliveryFee,2);
        $grandTotal=round($grandTotal+$total,2);
    }

    usort($stores, fn(array $a,array $b)=>strcmp((string)$a['store_name'],(string)$b['store_name']));
    $snapshot=[
        ...$fulfillment,
        'replacement_preference'=>$fulfillmentInput['replacement_preference']??'ask_first','preapproved_alternatives'=>$fulfillmentInput['preapproved_alternatives']??[],
        'pricing_engine'=>'system_settings',
        'store_count'=>count($stores),
        'multi_store'=>count($stores)>1,
        'subtotal'=>$grandPurchaseSubtotal,
        'merchandise_subtotal'=>$grandSubtotal,
        'delivery_fee'=>$grandDelivery,
        'total'=>$grandTotal,
        'stores'=>$stores,
    ];
    $snapshot['destination_latitude']=$lat;
    $snapshot['destination_longitude']=$lng;
    $snapshot['quote_fingerprint']=ayooPhase2Fingerprint($snapshot);
    return $snapshot;
}

function ayooBrowserLoadSessionSuccess(PDO $pdo, array $session): array
{
    $ids=json_decode((string)($session['order_ids_json'] ?? ''),true);
    if (!is_array($ids) || !$ids) return [];
    $ids=array_values(array_filter(array_map('intval',$ids),fn($v)=>$v>0));
    if (!$ids) return [];
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $st=$pdo->prepare("SELECT o.fulfillment_mode,o.fulfillment_method,o.scheduled_for,o.fulfillment_release_at,o.id,o.order_no,o.vendor_id,o.subtotal,o.delivery_fee,o.distance_km,o.total,o.status,o.payment_method,o.payment_status,v.business_name store_name,COALESCE(vp.delivery_minutes,'20-30 mins') eta FROM orders o JOIN vendors v ON v.id=o.vendor_id LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id WHERE o.id IN ($placeholders) ORDER BY o.id");
    $st->execute($ids);
    $orders=[];$subtotal=0.0;$delivery=0.0;$total=0.0;
    foreach ($st->fetchAll() as $o) {
        $orders[]=[
            ...ayooFulfillmentPayload($o),'fulfillment_mode'=>$o['fulfillment_mode']??'partner_vendor',
            'id'=>(int)$o['id'],'order_no'=>(string)$o['order_no'],'vendor_id'=>(int)$o['vendor_id'],'store_name'=>(string)$o['store_name'],
            'subtotal'=>(float)$o['subtotal'],'delivery_fee'=>(float)$o['delivery_fee'],'distance_km'=>(float)$o['distance_km'],'total'=>(float)$o['total'],
            'eta'=>(string)$o['eta'],'status'=>(string)$o['status'],'payment_method'=>(string)$o['payment_method'],'payment_status'=>(string)$o['payment_status'],
        ];
        $subtotal=round($subtotal+(float)$o['subtotal'],2);
        $delivery=round($delivery+(float)$o['delivery_fee'],2);
        $total=round($total+(float)$o['total'],2);
    }
    return [
        ...($orders ? array_intersect_key($orders[0],array_flip(['fulfillment_method','scheduled_for','scheduled_label'])) : []),
        'checkout_ref'=>(string)$session['checkout_ref'],
        'store_count'=>count($orders),
        'multi_store'=>count($orders)>1,
        'subtotal'=>$subtotal,
        'delivery_fee'=>$delivery,
        'total'=>$total,
        'orders'=>$orders,
    ];
}

function ayooBrowserFinalizePaidSession(PDO $pdo, string $paymentIntentId): array
{
    $ownsTransaction=!$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $st=$pdo->prepare('SELECT * FROM browser_payment_sessions WHERE paymongo_payment_intent_id=? LIMIT 1 FOR UPDATE');
        $st->execute([$paymentIntentId]);
        $session=$st->fetch();
        if (!$session) throw new RuntimeException('Payment session not found.');

        if (!empty($session['order_ids_json'])) {
            $result=ayooBrowserLoadSessionSuccess($pdo,$session);
            if ($ownsTransaction) $pdo->commit();
            return $result;
        }

        $snapshot=json_decode((string)$session['snapshot_json'],true);
        if (!is_array($snapshot) || empty($snapshot['stores']) || !is_array($snapshot['stores'])) throw new RuntimeException('Payment order snapshot is missing.');
        if(($snapshot['pricing_engine']??'')==='phase2'&&!ayooPhase2Enabled())throw new RuntimeException('TEST payment snapshot cannot be finalized in LIVE environment.');

        if(ayooCatalogReady($pdo)){
            foreach($snapshot['stores'] as &$store){$fresh=[];foreach(($store['items']??[]) as $item){$request=['product_id'=>$item['offer_id']??$item['product_id'],'variant_id'=>$item['variant_id']??null,'quantity'=>$item['quantity'],'modifier_selections'=>[],'bundle_selections'=>[]];foreach(($item['snapshot']['selections']??[]) as $selection){if(in_array($selection['kind']??'', ['customization','add_on'],true)){$gid=(int)$selection['group_id'];$request['modifier_selections'][$gid]??=['group_id'=>$gid,'options'=>[]];$request['modifier_selections'][$gid]['options'][]=['option_id'=>$selection['option_id'],'quantity'=>$selection['quantity']];}elseif(($selection['kind']??'')==='bundle_component'){$gid=(int)$selection['group_id'];$request['bundle_selections'][$gid]??=['group_id'=>$gid,'component_ids'=>[]];$request['bundle_selections'][$gid]['component_ids'][]=(int)$selection['option_id'];}}$request['modifier_selections']=array_values($request['modifier_selections']);$request['bundle_selections']=array_values($request['bundle_selections']);$quote=ayooCatalogQuote($pdo,$request,(int)$store['vendor_id']);if(!hash_equals((string)$item['configuration_signature'],(string)$quote['configuration_signature'])||$quote['line_total_minor']!==(int)$item['line_total_minor'])throw new RuntimeException('A paid item configuration changed. Manual review/refund is required.');$fresh[]=$quote;}$store['items']=$fresh;}unset($store);
        }else{
            $productLock=$pdo->prepare('SELECT id,vendor_id,stock_quantity,is_available FROM products WHERE id=? LIMIT 1 FOR UPDATE');
            foreach ($snapshot['stores'] as $store) foreach (($store['items'] ?? []) as $item) {$productLock->execute([(int)$item['product_id']]);$p=$productLock->fetch();if (!$p || (int)$p['vendor_id']!==(int)$store['vendor_id']) throw new RuntimeException('A paid item is no longer available. Manual review/refund is required.');if (!empty($item['tracked_stock']) && $p['stock_quantity']!==null && (int)$p['stock_quantity']<(int)$item['quantity']) throw new RuntimeException('A paid item ran out of stock. Manual review/refund is required.');}
        }

        $orderStmt=$pdo->prepare("INSERT INTO orders (order_no,customer_id,vendor_id,status,payment_method,payment_status,subtotal,delivery_fee,tip_amount,distance_km,discount_amount,promo_code,platform_commission_rate,platform_commission,rider_earning,total,delivery_address,delivery_latitude,delivery_longitude,notes,financial_livemode) VALUES (?,?,?,'pending',?,'paid',?,?,?,?,0,NULL,?,?,?,?,?,?,?,?,?)");
        $itemStmt=$pdo->prepare('INSERT INTO order_items (order_id,product_id,item_name,unit_price,quantity,line_total) VALUES (?,?,?,?,?,?)');
        $stockStmt=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-?, is_available=CASE WHEN stock_quantity-?<=0 THEN 0 ELSE is_available END WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');
        $history=$pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)');

        $verifiedPayment=[];
        foreach($snapshot['stores'] as $store)if(($store['fulfillment_mode']??'partner_vendor')==='smart_pabili')$verifiedPayment=ayooSpV3PaymentEvidence($pdo,$session);
        $orderIds=[];
        foreach ($snapshot['stores'] as $store) {
            ayooSoValidatePaidBranch($pdo,$store);
            ayooSoAssertCheckout($pdo,(int)$store['vendor_id'],(float)$session['delivery_latitude'],(float)$session['delivery_longitude'],(string)$session['payment_method'],(float)$store['total'],(float)$store['subtotal'],(string)($snapshot['fulfillment_method']??'delivery'));
            ayooPcValidatePaidSnapshot($pdo,$store);
            ayooPcPurchasePreflight($pdo,(int)$store['vendor_id'],(int)round($store['subtotal']*100));
            if(ayooSpMode($pdo,(int)$store['vendor_id'],true)!==($store['fulfillment_mode']??'partner_vendor'))throw new RuntimeException('Store fulfillment changed while paying. Payment requires review/refund before an order can be created.');
            $openOrder=null;$expectedOpenId=(int)($store['open_order_id']??$store['merge_parent_id']??0);
            if($expectedOpenId>0){
                $openStmt=$pdo->prepare("SELECT * FROM orders WHERE id=? AND customer_id=? AND vendor_id=? AND payment_method=? AND financial_livemode=? AND status IN ('pending','accepted','preparing') LIMIT 1 FOR UPDATE");
                $openStmt->execute([$expectedOpenId,(int)$session['customer_id'],(int)$store['vendor_id'],(string)$session['payment_method'],(int)$session['livemode']]);
                $openOrder=$openStmt->fetch(PDO::FETCH_ASSOC)?:null;
                if(!$openOrder)throw new RuntimeException('The vendor started preparing while the follow-up payment was completing. This payment requires review/refund; no items were added.');
            }
            if($openOrder){
                $appended=ayooOrderAppendItems($pdo,$openOrder,$store['items']??[],(float)$store['subtotal'],0.0,(int)$session['customer_id'],false,(float)($store['customer_markup_amount']??$store['customer_platform_fee']??0),true);
                $orderIds[]=(int)$appended['id'];
                continue;
            }
            $orderNo=ayooBrowserPaymentOrderNo($pdo);
            $note='';
            $orderStmt->execute([
                $orderNo,(int)$session['customer_id'],(int)$store['vendor_id'],(string)$session['payment_method'],
                (float)$store['subtotal'],(float)$store['delivery_fee'],0.0,(float)$store['distance_km'],
                (float)$store['commission_rate'],(float)$store['commission'],(float)$store['rider_earning'],(float)$store['total'],
                (string)$session['delivery_address'],(float)$session['delivery_latitude'],(float)$session['delivery_longitude'],$note,(int)$session['livemode']
            ]);
            $orderId=(int)$pdo->lastInsertId();
            ayooAssignOrderDisplayNumber($pdo,$orderId);
            if(($snapshot['pricing_engine']??'')==='phase2'&&ayooPhase2Enabled())ayooPhase2Record($pdo,$orderId,$store,(string)$snapshot['quote_fingerprint']);
            ayooSaveOrderFulfillment($pdo,$orderId,['fulfillment_method'=>$snapshot['fulfillment_method']??'delivery','scheduled_for'=>$snapshot['scheduled_for']??null,'fulfillment_release_at'=>$snapshot['fulfillment_release_at']??null],$store);
            $orderIds[]=$orderId;
            foreach (($store['items'] ?? []) as $item) {
                $itemStmt->execute([$orderId,(int)$item['product_id'],(string)$item['item_name'],(float)$item['unit_price'],(int)ceil((float)$item['quantity']),(float)$item['line_total']]);
                $orderItemId=(int)$pdo->lastInsertId();
                if(ayooCatalogReady($pdo)){ayooCatalogStoreSnapshot($pdo,$orderItemId,$item);ayooCatalogConsumeStock($pdo,$item,$orderId,'payment:'.$session['id'].':item:'.$orderItemId);}
                elseif (!empty($item['tracked_stock'])) $stockStmt->execute([(int)$item['quantity'],(int)$item['quantity'],(int)$item['product_id'],(int)$store['vendor_id']]);
            }
            $history->execute([$orderId,'pending',(int)$session['customer_id'],'Online payment confirmed. Order placed from AYOO website.']);
            ayooOrderStatusSystemMessage($pdo,$orderId,'pending');
            ayooSpSnapshot($pdo,$orderId,$snapshot,$verifiedPayment);
        }

        try {
            if(($snapshot['fulfillment_method']??'delivery')==='delivery'){
            $pdo->prepare('UPDATE user_addresses SET is_default=0 WHERE user_id=?')->execute([(int)$session['customer_id']]);
            $pdo->prepare('INSERT INTO user_addresses(user_id,label,address_text,latitude,longitude,is_default) VALUES(?,?,?,?,?,1)')->execute([(int)$session['customer_id'],'Delivery',(string)$session['delivery_address'],(float)$session['delivery_latitude'],(float)$session['delivery_longitude']]);
            }
        } catch (Throwable $ignored) {}

        $pdo->prepare("UPDATE browser_payment_sessions SET status='paid',order_ids_json=?,paid_at=NOW(),updated_at=NOW() WHERE id=?")->execute([json_encode($orderIds),(int)$session['id']]);
        $session['order_ids_json']=json_encode($orderIds);
        $session['status']='paid';

        $result=ayooBrowserLoadSessionSuccess($pdo,$session);
        if ($ownsTransaction) $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        try {
            $pdo->prepare("UPDATE browser_payment_sessions SET status='paid_needs_review',last_error=?,updated_at=NOW() WHERE paymongo_payment_intent_id=? AND order_ids_json IS NULL")->execute([$e->getMessage(),$paymentIntentId]);
        } catch (Throwable $ignored) {}
        throw $e;
    }
}
