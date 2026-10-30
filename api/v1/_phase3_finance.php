<?php
declare(strict_types=1);
/** Pure, TEST-only financial allocation arithmetic. No DB writes, transfers or wallet effects.
 * Money is represented in integer centavos; rates are integer basis points.
 */
function ayooP3Money(mixed $value): int {
    if (!is_string($value) && !is_int($value) && !is_float($value)) throw new InvalidArgumentException('Invalid money value.');
    if (is_float($value) && !is_finite($value)) throw new InvalidArgumentException('Non-finite money value.');
    $str=(string)$value;
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$str)) {
        // Exact PHP floats can stringify into exponent format. Reject rather than silently rounding.
        throw new InvalidArgumentException('Currency requires up to two decimal places.');
    }
    [$major,$minor]=array_pad(explode('.',$str,2),2,'');
    $cents=(int)$major*100+(int)str_pad($minor,2,'0');
    if ($cents>1000000000) throw new InvalidArgumentException('Money value exceeds allowed range.');
    return $cents;
}
function ayooP3Rate(mixed $value): int {
    $str=(string)$value;
    if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D',$str)) throw new InvalidArgumentException('Invalid percentage rate.');
    [$whole,$fraction]=array_pad(explode('.',$str,2),2,'');
    $basis=(int)$whole*100+(int)str_pad($fraction,2,'0');
    if ($basis>10000) throw new InvalidArgumentException('Percentage cannot exceed 100%.');
    return $basis;
}
function ayooP3Pct(int $cents,int $basis): int {return intdiv($cents*$basis+5000,10000);}
function ayooP3Cash(int $cents): float {return $cents/100;}
function ayooP3KmMeters(mixed $km):int {
    $value=(string)$km;
    if (!preg_match('/^\d{1,5}(?:\.\d{1,3})?$/D',$value)) throw new InvalidArgumentException('KM requires up to 3 decimals.');
    [$major,$fraction]=array_pad(explode('.',$value,2),2,'');
    return (int)$major*1000+(int)str_pad($fraction,3,'0');
}
function ayooP3StartedKm(int $meters,int $includedMeters):int {return max(0,intdiv(max(0,$meters-$includedMeters)+999,1000));}
/**
 * $deliveryMeters and $pickupMeters MUST be trusted road distances from backend Routes.
 * $options: vendor_rate, fixed_platform (bool), discount_cents, tip_cents.
 */
function ayooP3Calculate(array $settings, mixed $subtotal,int $deliveryMeters,int $pickupMeters=0,array $options=[]):array {
    if($deliveryMeters<0||$pickupMeters<0||$deliveryMeters>1000000||$pickupMeters>1000000) throw new InvalidArgumentException('Invalid road meters.');
    $subtotalC=ayooP3Money($subtotal);
    $included=ayooP3KmMeters($settings['included_delivery_km']??'2');
    $pickupIncluded=ayooP3KmMeters($settings['included_pickup_km']??'2');
    $max=ayooP3KmMeters($settings['max_delivery_distance_km']??'15');
    $extraKm=ayooP3StartedKm($deliveryMeters,$included);
    $extraPickupKm=ayooP3StartedKm($pickupMeters,$pickupIncluded);
    $deliveryC=ayooP3Money($settings['base_delivery_fee']??'40')+$extraKm*ayooP3Money($settings['additional_started_km_fee']??'10');
    $pickupC=min($extraPickupKm*ayooP3Money($settings['extra_pickup_pay_per_started_km']??'10'),ayooP3Money($settings['rider_max_pickup_incentive_php']??'10000000'));
    $vendorRate=($settings['vendor_commission_enabled']??'1')==='0'?0:ayooP3Rate($options['vendor_rate']??$settings['vendor_commission_pct']??'15');
    $riderRate=($settings['rider_commission_enabled']??'1')==='0'?0:ayooP3Rate($settings['rider_commission_pct']??'10');
    $vendorCommissionC=ayooP3Pct($subtotalC,$vendorRate);
    $riderCommissionC=ayooP3Pct($deliveryC,$riderRate);
    $scope=(string)($settings['customer_platform_fee_scope']??'per_checkout');
    if(!in_array($scope,['per_checkout','per_store'],true))throw new InvalidArgumentException('Invalid platform fee scope.');
    $platformMode=(string)($settings['customer_platform_fee_type']??'fixed');
    if(!in_array($platformMode,['fixed','percentage','both'],true))throw new InvalidArgumentException('Invalid platform fee mode.');
    $hasFixed=($scope==='per_store'||($options['fixed_platform']??true));
    $platformC=0;
    if(($settings['customer_platform_fee_enabled']??'1')!=='0') {
        if($hasFixed && in_array($platformMode,['fixed','both'],true)) $platformC+=ayooP3Money($settings['customer_platform_fee_fixed']??'10');
        if(in_array($platformMode,['percentage','both'],true)) $platformC+=ayooP3Pct($subtotalC,ayooP3Rate($settings['customer_platform_fee_pct']??'0'));
        if($hasFixed) {
            $min=ayooP3Money($settings['customer_platform_fee_min']??'0');
            $maxFee=ayooP3Money($settings['customer_platform_fee_max']??'0');
            if($maxFee>0&&$maxFee<$min)throw new InvalidArgumentException('Platform fee cap is less than minimum.');
            $platformC=max($min,$platformC);
            if($maxFee>0)$platformC=min($maxFee,$platformC);
        }
    }
    $discountC=(int)($options['discount_cents']??0);
    $tipC=(int)($options['tip_cents']??0);
    if($discountC<0||$tipC<0||$discountC>$subtotalC+$deliveryC+$platformC)throw new InvalidArgumentException('Invalid discount or tip.');
    $vendorNetC=$subtotalC-$vendorCommissionC;
    $riderBaseC=$deliveryC-$riderCommissionC;
    $riderTotalC=$riderBaseC+$pickupC+$tipC;
    $grossC=$vendorCommissionC+$riderCommissionC+$platformC;
    $customerC=$subtotalC+$deliveryC+$platformC-$discountC+$tipC;
    $marginC=$grossC-$discountC-$pickupC;
    // Reconcile the complete customer cashflow before the pickup incentive expense.
    if($vendorNetC+$riderBaseC+$grossC-$discountC+$tipC!==$customerC)throw new LogicException('Financial totals do not reconcile.');
    return [
      'merchandise_subtotal'=>ayooP3Cash($subtotalC), 'delivery_distance_km'=>$deliveryMeters/1000,
      'rider_pickup_distance_km'=>$pickupMeters/1000,'extra_delivery_started_km'=>$extraKm,'extra_pickup_started_km'=>$extraPickupKm,
      'delivery_fee'=>ayooP3Cash($deliveryC),'pickup_incentive'=>ayooP3Cash($pickupC),
      'customer_platform_fee'=>ayooP3Cash($platformC),'vendor_commission_rate'=>ayooP3Cash($vendorRate),
      'rider_commission_rate'=>ayooP3Cash($riderRate),'vendor_commission'=>ayooP3Cash($vendorCommissionC),
      'rider_commission'=>ayooP3Cash($riderCommissionC),'vendor_net_payout'=>ayooP3Cash($vendorNetC),
      'rider_base_earnings'=>ayooP3Cash($riderBaseC),'rider_net_earnings'=>ayooP3Cash($riderTotalC),
      'ayoo_gross_revenue'=>ayooP3Cash($grossC),'discount_amount'=>ayooP3Cash($discountC),
      'ayoo_margin_after_pickup_incentive'=>ayooP3Cash($marginC),'estimated_platform_margin'=>ayooP3Cash($marginC),
      'customer_total_payment'=>ayooP3Cash($customerC),'tip'=>ayooP3Cash($tipC),
      'within_max_delivery_distance'=>$deliveryMeters<=$max,
      'within_initial_rider_search_radius'=>$pickupMeters<=ayooP3KmMeters($settings['rider_search_radius_km']??'3'),
      'disclaimer'=>'AYOO gross is not net profit. Pickup pay and discounts are separate expenses; gateway costs, tax and refunds are excluded.',
    ];
}

/** Read-only override lookup: a disabled record reverts to global commission. */
function ayooP3VendorRate(PDO $pdo,int $vendorId,array $settings,?string $atUtc=null):array {
    $atUtc??=gmdate('Y-m-d H:i:s');
    $q=$pdo->prepare('SELECT enabled,commission_pct,effective_at_utc FROM ayoo_phase3_vendor_override_versions WHERE vendor_id=? AND effective_at_utc <= ? ORDER BY effective_at_utc DESC,id DESC LIMIT 1');
    $q->execute([$vendorId,$atUtc]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    $active=$row && (int)$row['enabled']===1;
    return ['rate'=>$active?(string)$row['commission_pct']:(string)$settings['vendor_commission_pct'],'overridden'=>(bool)$active];
}
function ayooP3SettingsVersion(PDO $pdo,string $atUtc):?int {
    $q=$pdo->prepare('SELECT MAX(id) FROM ayoo_phase1_financial_versions WHERE effective_at_utc <= ?');
    $q->execute([$atUtc]);$v=$q->fetchColumn();return $v!==null?(int)$v:null;
}
/** Append-only immutable snapshot, inside the caller's order-insert transaction. */
function ayooP3Record(PDO $pdo,int $orderId,array $store,string $fingerprint):void {
    if(!$pdo->inTransaction()) throw new LogicException('Financial snapshots require the order creation transaction.');
    ayooP3AssertSnapshot($store);
    $required=['vendor_id','subtotal','delivery_fee','customer_platform_fee','vendor_commission','vendor_net','rider_commission','rider_earning','total','distance_meters','commission_rate','rider_commission_rate','ayoo_gross_revenue','p3_quoted_at'];
    foreach($required as $key)if(!array_key_exists($key,$store))throw new RuntimeException('Incomplete Phase 3 financial snapshot: '.$key);
    $pdo->prepare('INSERT INTO ayoo_phase3_order_financials(order_id,vendor_id,quoted_at_utc,financial_fingerprint,settings_version_id,settings_effective_at_utc,vendor_override_applied,vendor_commission_enabled,rider_commission_enabled,platform_fee_scope,vendor_commission_pct,rider_commission_pct,merchandise_subtotal,vendor_commission,vendor_net,route_distance_meters,delivery_fee,rider_commission,rider_base_earning,platform_fee,discount_amount,customer_total,ayoo_gross_revenue) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
     ->execute([$orderId,(int)$store['vendor_id'],$store['p3_quoted_at'],$fingerprint,$store['settings_version_id']??null,$store['p3_quoted_at'],(int)($store['vendor_override_applied']??0),(int)($store['vendor_commission_enabled']??1),(int)($store['rider_commission_enabled']??1),(string)($store['platform_fee_scope']??'per_checkout'),(string)$store['commission_rate'],(string)$store['rider_commission_rate'],(string)$store['subtotal'],(string)$store['vendor_commission'],(string)$store['vendor_net'],(int)$store['distance_meters'],(string)$store['delivery_fee'],(string)$store['rider_commission'],(string)$store['rider_earning'],(string)$store['customer_platform_fee'],(string)($store['discount_amount']??0),(string)$store['total'],(string)$store['ayoo_gross_revenue']]);
}

/** UUID identifies a single frontend checkout attempt. Never derived from client prices. */
function ayooP3CheckoutRequestKey(mixed $value):string {
    $key=strtolower((string)$value);
    if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$key))throw new InvalidArgumentException('Checkout request id is missing or invalid. Refresh checkout.');
    return $key;
}
function ayooP3AssertSnapshot(array $store):void {
    $sub=ayooP3Money($store['subtotal']);$fee=ayooP3Money($store['delivery_fee']);$platform=ayooP3Money($store['customer_platform_fee']);
    $commission=ayooP3Money($store['vendor_commission']);$riderCommission=ayooP3Money($store['rider_commission']);
    $vendorNet=ayooP3Money($store['vendor_net']);$riderBase=ayooP3Money($store['rider_earning']);
    $gross=ayooP3Money($store['ayoo_gross_revenue']);$total=ayooP3Money($store['total']);
    $discount=ayooP3Money($store['discount_amount']??0);
    if($sub-$commission!==$vendorNet || $fee-$riderCommission!==$riderBase || $commission+$riderCommission+$platform!==$gross || $sub+$fee+$platform-$discount!==$total || $vendorNet+$riderBase+$gross-$discount!==$total)throw new RuntimeException('Order financial breakdown failed server reconciliation.');
}
