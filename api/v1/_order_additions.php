<?php
declare(strict_types=1);
require_once __DIR__.'/_smart_pabili.php';
require_once __DIR__.'/_catalog.php';
require_once __DIR__.'/_financial_mode.php';

/**
 * Finds the customer's still-open order for an add-only follow-up checkout.
 * The vendor's Start preparing action is the hard boundary: only pending and
 * accepted orders can receive more items.
 */
function ayooOrderAdditionFind(
    PDO $pdo,
    int $customerId,
    int $vendorId,
    string $paymentMethod,
    string $fulfillmentMethod='delivery',
    ?float $latitude=null,
    ?float $longitude=null,
    ?string $scheduledFor=null,
    bool $lock=false
): ?array {
    if(ayooSpMode($pdo,$vendorId)==='smart_pabili')return null;
    $where="customer_id=? AND vendor_id=? AND payment_method=?
            AND financial_livemode=".ayooFinancialLivemode()."
            AND fulfillment_method=? AND status IN ('pending','accepted')
            AND (payment_method='cod' OR payment_status='paid')
            AND delivery_parent_order_id IS NULL";
    $params=[$customerId,$vendorId,$paymentMethod,$fulfillmentMethod];
    if ($fulfillmentMethod==='delivery') {
        if ($latitude===null || $longitude===null) return null;
        $where.=' AND ABS(delivery_latitude-?)<=0.001 AND ABS(delivery_longitude-?)<=0.001';
        $params[]=$latitude;$params[]=$longitude;
    }
    if ($scheduledFor!==null && trim($scheduledFor)!=='') {
        $where.=' AND scheduled_for=?';$params[]=$scheduledFor;
    } else {
        $where.=' AND scheduled_for IS NULL';
    }
    $sql="SELECT * FROM orders WHERE $where ORDER BY id DESC LIMIT 1".($lock?' FOR UPDATE':'');
    $stmt=$pdo->prepare($sql);$stmt->execute($params);
    $row=$stmt->fetch(PDO::FETCH_ASSOC);
    return $row?:null;
}

/** Appends validated items without replacing/removing anything already accepted. */
function ayooOrderAppendItems(
    PDO $pdo,
    array $order,
    array $items,
    float $addedSubtotal,
    float $addedTip,
    int $actorUserId,
    bool $adjustWallet=true,
    float $addedPlatformFee=0.0,
    bool $allowPreparing=false
): array {
    $orderId=(int)$order['id'];$vendorId=(int)$order['vendor_id'];
    $allowedStatuses=$allowPreparing?['pending','accepted','preparing']:['pending','accepted'];
    if ($orderId<1 || !in_array((string)$order['status'],$allowedStatuses,true))
        throw new RuntimeException('The vendor already started preparing this order. Your new items must be placed as a new order.');
    if (!$items || $addedSubtotal<=0) throw new RuntimeException('No follow-up items were supplied.');

    $catalog=ayooCatalogReady($pdo);
    $find=$pdo->prepare($catalog?'SELECT id,quantity,line_total FROM order_items WHERE order_id=? AND product_id=? AND configuration_signature=? AND unit_price=? ORDER BY id LIMIT 1 FOR UPDATE':'SELECT id,quantity,line_total FROM order_items WHERE order_id=? AND product_id=? AND unit_price=? ORDER BY id LIMIT 1 FOR UPDATE');
    $update=$catalog?$pdo->prepare('UPDATE order_items SET quantity=quantity+?,quantity_decimal=COALESCE(quantity_decimal,quantity)+?,line_total=line_total+?,line_total_minor=COALESCE(line_total_minor,ROUND(line_total*100))+? WHERE id=?'):$pdo->prepare('UPDATE order_items SET quantity=quantity+?,line_total=line_total+? WHERE id=?');
    $insert=$pdo->prepare('INSERT INTO order_items(order_id,product_id,item_name,unit_price,quantity,line_total) VALUES(?,?,?,?,?,?)');
    $stock=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-?,is_available=CASE WHEN stock_quantity-?<=0 THEN 0 ELSE is_available END WHERE id=? AND vendor_id=? AND stock_quantity IS NOT NULL');
    foreach($items as $item){
        $find->execute($catalog?[$orderId,(int)$item['product_id'],(string)$item['configuration_signature'],(float)$item['unit_price']]:[$orderId,(int)$item['product_id'],(float)$item['unit_price']]);$existing=$find->fetch(PDO::FETCH_ASSOC);
        if($existing){if($catalog)$update->execute([(int)ceil((float)$item['quantity']),(float)$item['quantity'],(float)$item['line_total'],(int)$item['line_total_minor'],(int)$existing['id']]);else$update->execute([(int)$item['quantity'],(float)$item['line_total'],(int)$existing['id']]);$itemId=(int)$existing['id'];}
        else{$insert->execute([$orderId,(int)$item['product_id'],(string)$item['item_name'],(float)$item['unit_price'],(int)ceil((float)$item['quantity']),(float)$item['line_total']]);$itemId=(int)$pdo->lastInsertId();if($catalog)ayooCatalogStoreSnapshot($pdo,$itemId,$item);}
        if($catalog)ayooCatalogConsumeStock($pdo,$item,$orderId,'append:'.$orderId.':'.bin2hex(random_bytes(8)));
        elseif(!empty($item['tracked_stock']))$stock->execute([(int)$item['quantity'],(int)$item['quantity'],(int)$item['product_id'],$vendorId]);
    }

    $rate=(float)($order['platform_commission_rate']??0);$addedCommission=round($addedSubtotal*$rate/100,2);
    $addedTotal=round($addedSubtotal+$addedTip+$addedPlatformFee,2);
    if($adjustWallet && (string)$order['payment_method']==='wallet')
        ayooWalletAdjustCharge($pdo,(int)$order['customer_id'],$orderId,(int)round($addedTotal*100));
    $statusSql=$allowPreparing?"'pending','accepted','preparing'":"'pending','accepted'";
    $pdo->prepare("UPDATE orders SET subtotal=subtotal+?,tip_amount=tip_amount+?,platform_commission=platform_commission+?,rider_earning=rider_earning+?,total=total+?,updated_at=NOW() WHERE id=? AND status IN ($statusSql)")
        ->execute([$addedSubtotal,$addedTip,$addedCommission,$addedTip,$addedTotal,$orderId]);

    // Keep the financial snapshot tied to the one visible order in sync.
    try{$pdo->prepare('UPDATE ayoo_phase2_order_financials SET platform_fee=platform_fee+?,vendor_commission=vendor_commission+?,vendor_net=vendor_net+? WHERE order_id=?')
        ->execute([$addedPlatformFee,$addedCommission,round($addedSubtotal-$addedCommission,2),$orderId]);}catch(Throwable $ignored){}
    try{$pdo->prepare('UPDATE ayoo_phase3_order_financials SET merchandise_subtotal=merchandise_subtotal+?,vendor_commission=vendor_commission+?,vendor_net=vendor_net+?,platform_fee=platform_fee+?,customer_total=customer_total+?,ayoo_gross_revenue=ayoo_gross_revenue+? WHERE order_id=?')
        ->execute([$addedSubtotal,$addedCommission,round($addedSubtotal-$addedCommission,2),$addedPlatformFee,$addedTotal,round($addedCommission+$addedPlatformFee,2),$orderId]);}catch(Throwable $ignored){}

    $pdo->prepare('INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,?,?,?)')
        ->execute([$orderId,(string)$order['status'],$actorUserId,'Customer added follow-up items before preparation started.']);
    return ['id'=>$orderId,'order_no'=>(string)$order['order_no'],'display_order_no'=>$order['display_order_no']??null,
        'status'=>(string)$order['status'],'subtotal'=>round((float)$order['subtotal']+$addedSubtotal,2),
        'delivery_fee'=>(float)$order['delivery_fee'],'total'=>round((float)$order['total']+$addedTotal,2),
        'added_subtotal'=>$addedSubtotal,'added_total'=>$addedTotal];
}
