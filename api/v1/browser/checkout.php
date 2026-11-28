<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_store_organizer_dispatch.php';
require_once dirname(__DIR__).'/_brand_branches.php';
require_once dirname(__DIR__) . '/_smart_pabili.php';
require_once dirname(__DIR__).'/_phase5_cod.php';
require_once dirname(__DIR__) . '/_service_policy.php';
require_once dirname(__DIR__) . '/_wallet.php';
require_once dirname(__DIR__) . '/_financial_mode.php';
require_once dirname(__DIR__) . '/_pricing.php';
require_once dirname(__DIR__) . '/_fulfillment.php';
require_once dirname(__DIR__) . '/_order_conversation.php';
require_once dirname(__DIR__) . '/_phase2_delivery.php';
require_once dirname(__DIR__) . '/_order_display.php';
require_once dirname(__DIR__) . '/_delivery_merge.php';
require_once dirname(__DIR__) . '/_order_additions.php';
require_once dirname(__DIR__) . '/_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
}

function ayooBrowserOrderNo(PDO $pdo): string
{
    for ($a=0;$a<8;$a++) {
        $candidate='AY-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $st=$pdo->prepare('SELECT id FROM orders WHERE order_no=? LIMIT 1');
        $st->execute([$candidate]);
        if (!$st->fetch()) return $candidate;
    }
    return 'AY-'.date('ymdHis').'-'.random_int(100,999);
}

$pdo = ayooDb();
$user = ayooAuthUser($pdo);
if (($user['role'] ?? '') !== 'customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);

$in = ayooInput();
try{$fulfillment=ayooFulfillmentOptions($in);}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
if($fulfillment['fulfillment_method']==='pickup'&&($in['payment_method']??'cod')==='cod')ayooJson(['success'=>false,'message'=>'Pickup orders require online payment.'],422);
$items = $in['items'] ?? null;
$address = trim((string)($in['delivery_address'] ?? ''));
$lat = isset($in['delivery_latitude']) && is_numeric($in['delivery_latitude']) ? (float)$in['delivery_latitude'] : null;
$lng = isset($in['delivery_longitude']) && is_numeric($in['delivery_longitude']) ? (float)$in['delivery_longitude'] : null;
$paymentMethod = strtolower(trim((string)($in['payment_method'] ?? 'cod')));
$phase3RequestKey=null;

if(ayooP5Enabled() && $paymentMethod==='cod' && (ayooP5Settings($pdo)['cod_enabled']??'1')!=='1')ayooJson(['success'=>false,'message'=>'COD is temporarily unavailable for new orders. Please choose an online payment method.'],409);
if (!in_array($paymentMethod,['cod','wallet'],true)) ayooJson(['success'=>false,'message'=>'Choose COD or AYOO Pay for this checkout.'],422);
if ($fulfillment['fulfillment_method']==='delivery' && $address === '') ayooJson(['success'=>false,'message'=>'Delivery address is required.'],422);
if ($fulfillment['fulfillment_method']==='delivery' && ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) ayooJson(['success'=>false,'message'=>'Choose an exact delivery address from Google suggestions first.'],422);
if (!is_array($items) || count($items) === 0) ayooJson(['success'=>false,'message'=>'Your cart is empty.'],422);
if (count($items) > 80) ayooJson(['success'=>false,'message'=>'Too many cart items.'],422);

ayooAssertCustomerPayment($pdo,$paymentMethod,$in,(int)$user['id']);
$qtyByProduct=[];
foreach (ayooCatalogReady($pdo)?[]:$items as $item) {
    if (!is_array($item)) continue;
    $pid=(int)($item['product_id'] ?? 0);
    $qty=(int)($item['quantity'] ?? 0);
    if ($pid<=0 || $qty<=0 || $qty>99) ayooJson(['success'=>false,'message'=>'Invalid cart item quantity.'],422);
    $qtyByProduct[$pid]=($qtyByProduct[$pid] ?? 0)+$qty;
    if ($qtyByProduct[$pid]>99) ayooJson(['success'=>false,'message'=>'Quantity is too high for one product.'],422);
}
if (!ayooCatalogReady($pdo) && !$qtyByProduct) ayooJson(['success'=>false,'message'=>'Your cart is empty.'],422);

try {
    ayooAssertOrderingOpen($pdo);
    if($paymentMethod==='wallet')ayooWalletSync($pdo,(int)$user['id']);
    $pdo->beginTransaction();
    $replay=ayooSpCheckoutClaim($pdo,(int)$user['id'],$in);
    if($replay!==null){
        // A retry must never create a duplicate charge/order. Return the actual
        // status of the saved orders, not a stale success for an order in Trash.
        require_once dirname(__DIR__).'/_record_visibility.php';
        $saved=$replay['data']['orders']??[];
        if(!is_array($saved)||!$saved)throw new RuntimeException('Checkout confirmation is incomplete. Check My Orders before retrying.');
        $lookup=$pdo->prepare('SELECT status,payment_status FROM orders WHERE id=? AND customer_id=? AND financial_livemode=?');
        $allClosed=true;
        foreach($saved as &$prior){
            $id=(int)($prior['id']??0);
            $lookup->execute([$id,(int)$user['id'],ayooFinancialLivemode()]);
            $current=$lookup->fetch(PDO::FETCH_ASSOC);
            if(!$current||ayooRecordIsDeleted($pdo,'order',$id)){$prior['status']='removed';continue;}
            $prior['status']=$current['status'];$prior['payment_status']=$current['payment_status'];
            if(!in_array($current['status'],['cancelled','rejected'],true))$allClosed=false;
        }unset($prior);
        $pdo->rollBack();
        if($allClosed)ayooJson(['success'=>false,'code'=>'CHECKOUT_PREVIOUS_ORDER_CLOSED','message'=>'The previous checkout is cancelled or removed. Your cart is still here. Confirm checkout again to place a new order.'],409);
        $replay['data']['orders']=$saved;$replay['data']['checkout_replayed']=true;
        ayooJson($replay);
    }

    ksort($qtyByProduct,SORT_NUMERIC);
    $productStmt=$pdo->prepare(
        "SELECT p.id,p.vendor_id,p.name,p.price,p.promo_price,p.stock_quantity,p.is_available,
                CASE WHEN p.promo_price IS NOT NULL AND p.promo_price>0 AND p.promo_price<p.price THEN p.promo_price ELSE p.price END effective_price,
                v.business_name,v.address,v.latitude,v.longitude,v.is_open,
                vp.opening_time,vp.closing_time,COALESCE(vp.minimum_order,0) minimum_order,COALESCE(vp.delivery_minutes,'20-30 mins') delivery_minutes
         FROM products p
         JOIN vendors v ON v.id=p.vendor_id
         JOIN users vu ON vu.id=v.user_id AND vu.status='active'
         LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id
         WHERE p.id=? LIMIT 1 FOR UPDATE"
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
            'product_id'=>(int)$p['id'],'item_name'=>(string)$p['name'],'unit_price'=>$unit,
            'quantity'=>$qty,'line_total'=>$line,'tracked_stock'=>$p['stock_quantity']!==null,
        ];
    }

    ayooBrandAssertGroups($pdo,$groups,$lat,$lng,(string)$fulfillment['fulfillment_method']);
    foreach($groups as &$mergeGroup){
        $open=ayooOrderAdditionFind($pdo,(int)$user['id'],(int)$mergeGroup['vendor_id'],$paymentMethod,(string)$fulfillment['fulfillment_method'],$lat,$lng,$fulfillment['scheduled_for']??null,true);
        if($open){$mergeGroup['open_order']=$open;$mergeGroup['merge_parent_id']=(int)$open['id'];}
    }unset($mergeGroup);
    // Price is payment-method agnostic. COD and AYOO Pay use the same
    // System Settings calculation returned by cart_quote.php and used by
    // PayMongo payment sessions.
    $systemStores=[];$systemTotal=0.0;
    foreach($groups as $priceGroup){
        if(ayooSpAssertCheckout($pdo,(int)$priceGroup['vendor_id'],$paymentMethod,(string)$fulfillment['fulfillment_method'])==='smart_pabili'){ayooSpRequireRequestKey($in);if(!empty($fulfillment['scheduled_for']))throw new RuntimeException('Smart Pabili scheduled checkout is unavailable.');}
        ayooValidateScheduledStore($priceGroup,$fulfillment);
        if(empty($priceGroup['open_order'])&&(float)$priceGroup['subtotal']<(float)$priceGroup['minimum_order'])throw new RuntimeException($priceGroup['store_name'].' has a minimum order of ₱'.number_format((float)$priceGroup['minimum_order'],2).'.');
        $systemQuote=ayooFulfillmentQuote($pdo,$fulfillment,$priceGroup['latitude'],$priceGroup['longitude'],$lat,$lng);
        $systemDelivery=!empty($priceGroup['merge_parent_id'])?0.0:(float)$systemQuote['delivery_fee'];
        $systemMarkup=ayooCustomerOrderMarkup($pdo,(float)$priceGroup['subtotal'],(int)$priceGroup['vendor_id']);
        $systemQuote['delivery_fee']=$systemDelivery;
        $systemQuote['purchase_subtotal']=(float)$systemMarkup['purchase_subtotal'];
        $systemQuote['customer_markup_amount']=(float)$systemMarkup['amount'];
        $systemQuote['total']=round((float)$systemMarkup['purchase_subtotal']+$systemDelivery,2);
        $systemStores[(int)$priceGroup['vendor_id']]=$systemQuote;
        $systemTotal=round($systemTotal+(float)$systemQuote['total'],2);
    }
    ayooPhase2AssertClientPrice($in,['total'=>$systemTotal]);
    $phase2Quote=null;
    if($phase2Quote!==null){
        // Uniqueness is enforced at the database level under the same order transaction.
        // A retry returns the original response, and cannot debit the wallet twice.
        $claim=$pdo->prepare('INSERT IGNORE INTO ayoo_phase3_checkout_requests(customer_id,request_key,quote_fingerprint) VALUES(?,?,?)');
        $claim->execute([(int)$user['id'],$phase3RequestKey,(string)$phase2Quote['quote_fingerprint']]);
        if($claim->rowCount()!==1){
            $prior=$pdo->prepare('SELECT quote_fingerprint,response_json FROM ayoo_phase3_checkout_requests WHERE customer_id=? AND request_key=? FOR UPDATE');
            $prior->execute([(int)$user['id'],$phase3RequestKey]);$existing=$prior->fetch(PDO::FETCH_ASSOC);
            if(!$existing || !hash_equals((string)$existing['quote_fingerprint'],(string)$phase2Quote['quote_fingerprint']))throw new RuntimeException('Checkout changed since this request. Start a new checkout attempt.');
            if(!$existing['response_json'])throw new RuntimeException('This checkout is still being confirmed. Retry shortly.');
            $saved=json_decode((string)$existing['response_json'],true,512,JSON_THROW_ON_ERROR);
            $pdo->rollBack();
            ayooJson(['success'=>true,'message'=>'Previously confirmed checkout.','data'=>$saved],200);
        }
    }
    $phase2Stores=[];
    if($phase2Quote!==null)foreach($phase2Quote['stores'] as $store)$phase2Stores[(int)$store['vendor_id']]=$store;
    $orderStmt=$pdo->prepare("INSERT INTO orders (order_no,customer_id,vendor_id,status,payment_method,payment_status,subtotal,delivery_fee,tip_amount,distance_km,discount_amount,promo_code,platform_commission_rate,platform_commission,rider_earning,total,delivery_address,delivery_latitude,delivery_longitude,notes,financial_livemode) VALUES (?,?,?,'pending',?,?,?,?,?,?,0,NULL,?,?,?,?,?,?,?,?,?)");
    $itemStmt=$pdo->prepare('INSERT INTO order_items (order_id,product_id,item_name,unit_price,quantity,line_total) VALUES (?,?,?,?,?,?)');
    $stockStmt=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-?, is_available=CASE WHEN stock_quantity-?<=0 THEN 0 ELSE is_available END WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');
    $history=$pdo->prepare('INSERT INTO order_status_history (order_id,status,actor_user_id,note) VALUES (?,?,?,?)');

    $orders=[];$grandSubtotal=0.0;$grandPurchaseSubtotal=0.0;$grandDelivery=0.0;$grandTotal=0.0;
    $checkoutRef='WEB-'.date('ymdHis').'-'.strtoupper(bin2hex(random_bytes(2)));
    foreach ($groups as $g) {
        ayooValidateScheduledStore($g,$fulfillment);
        if (empty($g['open_order']) && $g['subtotal']<$g['minimum_order']) throw new RuntimeException($g['store_name'].' has a minimum order of ₱'.number_format($g['minimum_order'],2).'.');
        $quote=$systemStores[(int)$g['vendor_id']];
        $deliveryFee=!empty($g['merge_parent_id'])?0.0:(float)$quote['delivery_fee'];
        $commissionRate=$phase2Quote!==null?(float)$quote['commission_rate']:ayooCommissionRate($pdo,'order',(int)$g['vendor_id']);
        $commission=$phase2Quote!==null?(float)$quote['vendor_commission']:round($g['subtotal']*$commissionRate/100,2);
        $riderEarning=!empty($g['merge_parent_id'])?0.0:round((float)$quote['rider_earning'],2);
        $total=(float)$quote['total'];
        ayooSoAssertCheckout($pdo,(int)$g['vendor_id'],$lat,$lng,$paymentMethod,$total,(float)$g['subtotal'],(string)$fulfillment['fulfillment_method']);
        if(!empty($g['open_order'])){
            $open=$g['open_order'];$platformFee=(float)($quote['customer_markup_amount']??$quote['customer_platform_fee']??0);
            $appended=ayooOrderAppendItems($pdo,$open,$g['items'],(float)$g['subtotal'],0.0,(int)$user['id'],true,$platformFee);
            $orderId=(int)$appended['id'];$orderNo=(string)$appended['order_no'];$displayOrderNo=ayooOrderDisplayNumber($pdo,$orderId);
            $orderSubtotal=(float)$appended['subtotal'];$orderDelivery=(float)$appended['delivery_fee'];$orderTotal=(float)$appended['total'];
            $orderStatus=(string)$open['status'];$orderPaymentStatus=(string)$open['payment_status'];
        }else{
            $orderNo=ayooBrowserOrderNo($pdo);
            $note=count($groups)>1?'Browser multi-store checkout '.$checkoutRef.'. Separate pickup/delivery fee for this store.':'Browser checkout '.$checkoutRef.'.';
            $orderStmt->execute([
                $orderNo,(int)$user['id'],$g['vendor_id'],$paymentMethod,$paymentMethod==='wallet'?'paid':'unpaid',$g['subtotal'],$deliveryFee,0.0,(float)$quote['distance_km'],
                $commissionRate,$commission,$riderEarning,$total,$address,$lat,$lng,$note,ayooFinancialLivemode()
            ]);
            $orderId=(int)$pdo->lastInsertId();$displayOrderNo=ayooAssignOrderDisplayNumber($pdo,$orderId);
            if($phase2Quote!==null)ayooPhase2Record($pdo,$orderId,$quote,(string)$phase2Quote['quote_fingerprint']);
            ayooSaveOrderFulfillment($pdo,$orderId,$fulfillment,$g);
            if($paymentMethod==='wallet')ayooWalletCharge($pdo,(int)$user['id'],'order',$orderId,(int)round($total*100));
            foreach ($g['items'] as $item) {
                $itemStmt->execute([$orderId,$item['product_id'],$item['item_name'],$item['unit_price'],(int)ceil((float)$item['quantity']),$item['line_total']]);
                $orderItemId=(int)$pdo->lastInsertId();
                if(ayooCatalogReady($pdo)){ayooCatalogStoreSnapshot($pdo,$orderItemId,$item);ayooCatalogConsumeStock($pdo,$item,$orderId,'checkout:'.$checkoutRef.':item:'.$orderItemId);}
                elseif ($item['tracked_stock']) $stockStmt->execute([$item['quantity'],$item['quantity'],$item['product_id'],$g['vendor_id']]);
            }
            $history->execute([$orderId,'pending',(int)$user['id'],'Order placed from AYOO website.']);
            ayooSpSnapshot($pdo,$orderId,$in,[],$quote);
            ayooOrderStatusSystemMessage($pdo,$orderId,'pending');
            $isShopping=ayooSpIsOrder($pdo,$orderId);
            $orderSubtotal=(float)$g['subtotal'];$orderDelivery=$deliveryFee;$orderTotal=$total;$orderStatus=$isShopping?'ready_for_pickup':'pending';$orderPaymentStatus=$paymentMethod==='wallet'?'paid':'unpaid';
        }
        $orders[]=[
            ...ayooFulfillmentPayload($fulfillment),
            'fulfillment_mode'=>ayooSpMode($pdo,(int)$g['vendor_id']),
            'id'=>$orderId,'order_no'=>$orderNo,'display_order_no'=>$displayOrderNo,'vendor_id'=>$g['vendor_id'],'store_name'=>$g['store_name'],
            'subtotal'=>$orderSubtotal,'delivery_fee'=>$orderDelivery,'distance_km'=>(float)$quote['distance_km'],'customer_platform_fee'=>(float)($quote['customer_platform_fee']??0),
            'long_distance'=>(bool)($quote['long_distance']??false),'remote_return_allowance'=>(float)($quote['remote_return_allowance']??0),'pricing_time_band'=>$quote['time_band']??null,
            'total'=>$orderTotal,'eta'=>$g['delivery_minutes'],'status'=>$orderStatus,'payment_method'=>$paymentMethod,'payment_status'=>$orderPaymentStatus,'added_to_existing'=>!empty($g['open_order']),
        ];
        $grandSubtotal=round($grandSubtotal+$g['subtotal'],2);
        $grandPurchaseSubtotal=round($grandPurchaseSubtotal+(float)($quote['purchase_subtotal']??$g['subtotal']),2);
        $grandDelivery=round($grandDelivery+$deliveryFee,2);
        $grandTotal=round($grandTotal+$total,2);
    }

    // Keep the customer's latest browser delivery location as default.
    try {
        if($fulfillment['fulfillment_method']==='delivery'){
        $pdo->prepare('UPDATE user_addresses SET is_default=0 WHERE user_id=?')->execute([(int)$user['id']]);
        $pdo->prepare('INSERT INTO user_addresses(user_id,label,address_text,latitude,longitude,is_default) VALUES(?,?,?,?,?,1)')->execute([(int)$user['id'],'Delivery',$address,$lat,$lng]);
        }
    } catch (Throwable $ignored) {}

    if($phase2Quote!==null){
        $response=[...ayooFulfillmentPayload($fulfillment),'checkout_ref'=>$checkoutRef,'store_count'=>count($orders),
          'multi_store'=>count($orders)>1,'subtotal'=>$grandPurchaseSubtotal,'merchandise_subtotal'=>$grandSubtotal,'delivery_fee'=>$grandDelivery,
          'customer_platform_fee'=>(float)$phase2Quote['customer_platform_fee'],'total'=>$grandTotal,'orders'=>$orders];
        $pdo->prepare('UPDATE ayoo_phase3_checkout_requests SET response_json=? WHERE customer_id=? AND request_key=?')
          ->execute([json_encode($response,JSON_THROW_ON_ERROR),(int)$user['id'],$phase3RequestKey]);
    }
    $success=['success'=>true,'message'=>'Order placed successfully.','data'=>[
    ...ayooFulfillmentPayload($fulfillment),
    'checkout_ref'=>$checkoutRef,
    'store_count'=>count($orders),
    'multi_store'=>count($orders)>1,
    'subtotal'=>$grandPurchaseSubtotal,
    'merchandise_subtotal'=>$grandSubtotal,
    'delivery_fee'=>$grandDelivery,
    'customer_platform_fee'=>(float)($phase2Quote['customer_platform_fee']??0),
    'total'=>$grandTotal,
    'orders'=>$orders,
]];
    if(!$orders)throw new RuntimeException('Checkout did not create any orders. Your cart is unchanged.');
    ayooSpCheckoutSave($pdo,(int)$user['id'],$in,$success);
    $pdo->commit();
    require_once dirname(__DIR__).'/_smart_dispatch.php';try{ayooSmartDispatchTick($pdo);}catch(Throwable $dispatchError){error_log('[AYOO checkout dispatch] '.$dispatchError->getMessage());}
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log(sprintf(
        '[AYOO browser checkout] %s in %s:%d',
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));
    if($riderError=ayooSoRiderError($e))ayooJson($riderError,409);
    $message=$e->getMessage() ?: 'Unable to place your order right now.';
    if($message==='Checkout request key belongs to a different cart.'){
        // A conflict is definitive: this attempt did not create a booking.
        // Do not rewrite the old request record or automatically charge again.
        ayooJson(['success'=>false,'code'=>'CHECKOUT_KEY_CONFLICT','title'=>'Checkout refreshed','message'=>'Your checkout details changed. Check My Orders for any earlier booking, then confirm again. Your cart is unchanged.'],409);
    }
    $status=(str_contains($message,'Smart Pabili')||str_contains($message,'unavailable')||str_contains($message,'closed')||str_contains($message,'minimum order')||str_contains($message,'service radius')||str_contains($message,'maintenance')||str_contains($message,'stock')||str_contains($message,'AYOO Pay')||str_contains($message,'Wallet payment')||str_contains($message,'Wallet reference')||str_contains($message,'Checkout')||str_contains($message,'checkout')||str_contains($message,'Delivery price changed'))?422:500;
    ayooJson(['success'=>false,'message'=>$status===500?'Unable to place your order right now.':$message],$status);
}

ayooJson($success,201);
