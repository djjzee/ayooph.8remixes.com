<?php
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';

function ayooPricingDefaults(): array
{
    return [
        'delivery_base_fee'=>40.0,'delivery_per_km'=>10.0,'delivery_min_fee'=>40.0,
        'delivery_included_km'=>2.0,'delivery_extra_started_km_fee'=>10.0,
        'pabili_base_fee'=>30.0,'pabili_per_km'=>0.0,'pabili_min_fee'=>30.0,
        'pharmacy_base_fee'=>30.0,'pharmacy_per_km'=>0.0,'pharmacy_min_fee'=>30.0,
        'service_radius_km'=>50.0,'order_commission_pct'=>10.0,'pabili_commission_pct'=>10.0,
        'pharmacy_commission_pct'=>10.0,'rider_delivery_share_pct'=>100.0,
        'rider_pricing_enabled'=>1.0,'rider_pricing_max_delivery_km'=>50.0,
        'rider_pricing_pickup_radius_km'=>3.0,'rider_pricing_customer_base'=>39.0,
        'rider_pricing_rider_base'=>32.0,'rider_pricing_per_started_km'=>10.0,
        'rider_pricing_long_distance_km'=>30.0,'rider_pricing_return_allowance_per_km'=>8.0,
        'rider_pricing_time_0000_0600'=>4.0,'rider_pricing_time_0600_0900'=>4.0,
        'rider_pricing_time_0900_1200'=>0.0,'rider_pricing_time_1200_1500'=>2.0,
        'rider_pricing_time_1500_1800'=>2.0,'rider_pricing_time_1800_2100'=>4.0,
        'rider_pricing_time_2100_2400'=>0.0,
        'vendor_min_payout'=>500.0,'rider_min_payout'=>500.0,'maintenance_mode'=>0.0,
    ];
}

function ayooSettings(PDO $pdo): array
{
    static $cache = [];
    $key = spl_object_id($pdo);
    if (isset($cache[$key])) return $cache[$key];
    $settings = ayooPricingDefaults();
    try {
        foreach ($pdo->query('SELECT setting_key,setting_value FROM system_settings')->fetchAll() as $row) {
            $settings[(string)$row['setting_key']] = (string)$row['setting_value'];
        }
    } catch (Throwable $e) {
        // Migration may not be imported yet; safe defaults keep legacy endpoints usable.
    }
    return $cache[$key] = $settings;
}

function ayooSettingFloat(PDO $pdo, string $key, float $fallback = 0.0): float
{
    $all = ayooSettings($pdo);
    return isset($all[$key]) && is_numeric($all[$key]) ? (float)$all[$key] : $fallback;
}

/** Active effective-dated financial setting, with a legacy fallback. */
function ayooFinancialSettingFloat(PDO $pdo, string $key, float $fallback): float
{
    static $cache=[];
    $cacheKey=spl_object_id($pdo).':'.$key;
    if (array_key_exists($cacheKey,$cache)) return $cache[$cacheKey];
    try {
        $st=$pdo->prepare("SELECT COALESCE(
            (SELECT v.setting_value FROM ayoo_phase1_financial_versions v
             WHERE v.setting_key=d.setting_key AND v.effective_at_utc<=UTC_TIMESTAMP(6)
             ORDER BY v.effective_at_utc DESC,v.id DESC LIMIT 1),d.default_value)
            FROM ayoo_phase1_financial_settings d WHERE d.setting_key=? LIMIT 1");
        $st->execute([$key]);
        $value=$st->fetchColumn();
        if($value!==false&&is_numeric($value))return $cache[$cacheKey]=(float)$value;
    } catch(Throwable $ignored) {}
    return $cache[$cacheKey]=$fallback;
}

/** Commission profile is opt-in and independent of delivery-price overrides. */
function ayooMasterCommissionProfile(PDO $pdo, ?int $cityId=null): ?array
{
    $all=ayooSettings($pdo);
    $prefix=$cityId&&($all['master_city_'.$cityId.'_comm_enabled']??'0')==='1'?'master_city_'.$cityId.'_comm_':'master_global_comm_';
    if(($all[$prefix.'enabled']??'0')!=='1')return null;
    $out=[];
    foreach(['vendor','smart','partner','rider'] as $key){
        if(!isset($all[$prefix.$key])||!is_numeric($all[$prefix.$key])||(float)$all[$prefix.$key]<0||(float)$all[$prefix.$key]>50)throw new RuntimeException('Commission settings are incomplete. Contact AYOO Support.');
        $out[$key]=(float)$all[$prefix.$key];
    }
    return $out;
}

function ayooMasterCityIdForPoint(PDO $pdo,float $lat,float $lng):?int
{
    foreach(ayooSettings($pdo) as $key=>$value){
        if($value==='1'&&preg_match('/^master_city_[1-9][0-9]*_(?:comm_|fare_|incentive_)?enabled$/D',(string)$key)){
            require_once __DIR__.'/_service_area.php';
            $city=ayooFindServiceCityByPoint($pdo,$lat,$lng,null,true);
            return $city?(int)$city['id']:null;
        }
    }
    return null;
}

function ayooMasterStoreCommission(PDO $pdo,int $vendorId):?array
{
    $all=ayooSettings($pdo);$active=false;
    foreach($all as $k=>$v)if($v==='1'&&preg_match('/^master_(?:global|city_[1-9][0-9]*)_comm_enabled$/D',(string)$k)){$active=true;break;}
    if(!$active)return null;
    $q=$pdo->prepare('SELECT latitude,longitude FROM vendors WHERE id=?');$q->execute([$vendorId]);$store=$q->fetch(PDO::FETCH_ASSOC);
    if(!$store)throw new RuntimeException('Store not found.');
    $cityId=$store['latitude']!==null&&$store['longitude']!==null?ayooMasterCityIdForPoint($pdo,(float)$store['latitude'],(float)$store['longitude']):null;
    $profile=ayooMasterCommissionProfile($pdo,$cityId);
    if($profile===null)return null;
    require_once __DIR__.'/_smart_pabili.php';
    if(ayooSpMode($pdo,$vendorId)!=='smart_pabili')return ['model'=>'vendor','rate'=>$profile['vendor']];
    $isPartner=false;
    if($pdo->query("SHOW TABLES LIKE 'ayoo_pp_catalog_links'")->fetchColumn()){
        $q=$pdo->prepare("SELECT 1 FROM ayoo_pp_catalog_links l JOIN ayoo_so_branches b ON b.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin AND b.brand_slug COLLATE utf8mb4_bin=l.brand_slug COLLATE utf8mb4_bin WHERE b.vendor_id=? LIMIT 1");
        $q->execute([$vendorId]);$isPartner=(bool)$q->fetchColumn();
    }
    $model=$isPartner?'partner':'smart';
    return ['model'=>$model,'rate'=>$profile[$model]];
}

function ayooCustomerOrderMarkup(PDO $pdo, float $merchandiseSubtotal, ?int $vendorId=null): array
{
    $enabled=ayooSettingFloat($pdo,'customer_order_markup_enabled',0.0)>=0.5;
    $rate=$enabled?max(0.0,min(100.0,ayooSettingFloat($pdo,'customer_order_markup_pct',0.0))):0.0;
    if($vendorId){$policy=ayooMasterStoreCommission($pdo,$vendorId);if($policy!==null)$rate=$policy['model']==='vendor'?0.0:$policy['rate'];}
    $amount=round(max(0.0,$merchandiseSubtotal)*$rate/100,2);
    return ['rate'=>$rate,'amount'=>$amount,'purchase_subtotal'=>round($merchandiseSubtotal+$amount,2)];
}

function ayooDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earth = 6371.0088;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return round($earth * 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a))), 2);
}

/**
 * AYOO's customer-visible delivery price and guaranteed rider earning.
 * The selected values are copied into the order, so later settings changes
 * never rewrite an accepted booking.
 */
/** Vehicle fare activation is independent from coverage and commission. */
/** Paid incentives are opt-in and limited to the booked delivery spread. */
function ayooMasterIncentiveProfile(PDO $pdo,?int $cityId=null):?array {
    $all=ayooSettings($pdo);
    $prefix=$cityId&&($all['master_city_'.$cityId.'_incentive_enabled']??'0')==='1'?'master_city_'.$cityId.'_incentive_':'master_global_incentive_';
    if(($all[$prefix.'enabled']??'0')!=='1')return null;
    $fields=['included_pickup_km'=>10,'pickup_per_km'=>50,'shopping_base'=>100,'max_bonus'=>100];
    $out=[];
    foreach($fields as $key=>$max){
        $v=$all[$prefix.$key]??null;
        if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>$max)throw new RuntimeException('Incentive configuration is invalid.');
        $out[$key]=(float)$v;
    }
    return $out;
}
/** Pure, integer-centavo bonus computation. All bonuses are capped by a
 * reserve recorded at checkout. No external wallet or subsidy is used. */
function ayooMasterFundedBonus(array $fare,int $base,int $pickupMeters):int {
    if($pickupMeters<0||$base<0)return 0;
    $i=$fare['incentive']??null;if(!is_array($i))return 0;
    $budget=max(0,(int)$i['max_rider_cents']-$base);
    $extra=max(0,$pickupMeters-(int)$i['included_pickup_meters']);
    $pickup=(int)floor($extra*(int)$i['pickup_per_km_cents']/1000);
    return min($budget,(int)$i['max_bonus_cents'],(int)$i['shopping_cents']+$pickup);
}
function ayooMasterVehicleFareProfile(PDO $pdo, ?int $cityId=null):?array {
    $all=ayooSettings($pdo);
    $prefix=$cityId&&($all['master_city_'.$cityId.'_fare_enabled']??'0')==='1'?'master_city_'.$cityId.'_fare_':'master_global_fare_';
    if(($all[$prefix.'enabled']??'0')!=='1')return null;
    $fare=[];
    foreach(['bicycle','motorcycle'] as $type)foreach(['base','per_km'] as $key){
        $v=$all[$prefix.$type.'_'.$key]??null;
        if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>200)throw new RuntimeException('Vehicle fare profile is invalid.');
        $fare[$type.'_'.$key]=(float)$v;
    }
    return $fare;
}
/** Conservative delivery-only affordability, including protected allowances. */
function ayooMasterVehicleFareAffordable(array $fare,array $delivery):bool {
    $available=round(($delivery['customer_base']-$delivery['cost_reserve']-$delivery['minimum_margin'])*100);
    foreach(['bicycle','motorcycle'] as $type){
        if(round($fare[$type.'_base']*100)>$available||round($fare[$type.'_per_km']*100)>round($delivery['per_km']*100))return false;
    }
    return true;
}
/** Shared billable road distance for both customer and rider. */
function ayooMasterBillableKm(float $distanceKm,array $profile):float {
    if(!is_finite($distanceKm)||$distanceKm<0)throw new InvalidArgumentException('Invalid road distance.');
    if(($profile['distance_mode']??'started')==='proportional'){
        $included=(float)($profile['included_km']??0);
        if(!is_finite($included)||$included<0||$included>10)throw new RuntimeException('Invalid included distance.');
        return max(0.0,(round($distanceKm*1000)-round($included*1000))/1000);
    }
    return (float)ceil(max(0.0,$distanceKm)-0.0000001);
}
/** Snapshot both net fares at checkout; use the existing rate if a later
 * city/global configuration conflicts. No customer fee change or unfunded pay. */
function ayooMasterVehicleFareQuote(array $profile,float $billableKm,float $allowance,float $fee,float $riderRate):?array {
    $fare=$profile['vehicle_fare']??null;
    if(!$fare||!ayooMasterVehicleFareAffordable($fare,$profile))return null;
    $out=[];
    foreach(['bicycle','motorcycle'] as $type){
        $gross=round($fare[$type.'_base']+$billableKm*$fare[$type.'_per_km'],2);
        $net=round($gross-round($gross*$riderRate/100,2)+$allowance,2);
        if($net>round($fee-$profile['cost_reserve']-$profile['minimum_margin'],2)+0.00001)return null;
        $out[$type]=(int)round($net*100);
    }
    return $out;
}
function ayooMasterDeliveryProfile(PDO $pdo, ?int $cityId=null): array
{
    $fields=['customer_base'=>'rider_pricing_customer_base','rider_base'=>'rider_pricing_rider_base','per_km'=>'rider_pricing_per_started_km'];
    $defaults=['customer_base'=>39.0,'rider_base'=>32.0,'per_km'=>10.0];
    $profile=[];
    $all=ayooSettings($pdo);
    foreach($fields as $key=>$legacy){
        $profile[$key]=max(0.0,ayooSettingFloat($pdo,$legacy,$defaults[$key]));
        $cityKey='master_city_'.(int)$cityId.'_'.$key;
        if($cityId&&($all['master_city_'.$cityId.'_enabled']??'0')==='1'&&isset($all[$cityKey])&&is_numeric($all[$cityKey]))$profile[$key]=max(0.0,(float)$all[$cityKey]);
    }
    $prefix=$cityId&&($all['master_city_'.$cityId.'_enabled']??'0')==='1'?'master_city_'.$cityId.'_':'master_global_';
    // Existing city overrides without these keys preserve their old billing.
    $profile['distance_mode']=($all[$prefix.'distance_mode']??'started')==='proportional'?'proportional':'started';
    $profile['included_km']=max(0.0,min(10.0,(float)($all[$prefix.'included_km']??1)));
    $profile['guard']=($all[$prefix.'guard']??'0')==='1';
    $profile['cost_reserve']=max(0.0,(float)($all[$prefix.'cost_reserve']??0));
    $profile['minimum_margin']=max(0.0,(float)($all[$prefix.'minimum_margin']??0));
    return $profile;
}

function ayooMasterDeliverySpreadValid(array $profile):bool
{
    return round((float)$profile['customer_base']*100)-round((float)$profile['rider_base']*100)
        >= round((float)$profile['cost_reserve']*100)+round((float)$profile['minimum_margin']*100);
}

/** The store pickup point selects the city; unconfigured cities inherit global pricing. */
function ayooMasterDeliveryProfileForPoint(PDO $pdo,float $lat,float $lng):array
{
    $cityId=ayooMasterCityIdForPoint($pdo,$lat,$lng);
    $profile=ayooMasterDeliveryProfile($pdo,$cityId);
    $commission=ayooMasterCommissionProfile($pdo,$cityId);
    $profile['rider_commission_pct']=$commission['rider']??0.0;
    $profile['vehicle_fare']=ayooMasterVehicleFareProfile($pdo,$cityId);
    $profile['incentive']=ayooMasterIncentiveProfile($pdo,$cityId);
    return $profile;
}

function ayooRiderDistancePricing(PDO $pdo, float $distanceKm, ?string $atUtc = null, ?array $profile=null): array
{
    $distanceKm=max(0.0,$distanceKm);
    $maxKm=max(1.0,min(50.0,ayooSettingFloat($pdo,'rider_pricing_max_delivery_km',50.0)));
    if($distanceKm>$maxKm+0.000001)throw new RuntimeException('The nearest store is beyond the '.rtrim(rtrim(number_format($maxKm,2,'.',''),'0'),'.').' km delivery limit.');

    $threshold=max(1.0,min($maxKm,ayooSettingFloat($pdo,'rider_pricing_long_distance_km',30.0)));
    $remoteStartedKm=(int)ceil(max(0.0,$distanceKm-$threshold)-0.0000001);
    $profile=($profile??ayooMasterDeliveryProfile($pdo))+['distance_mode'=>'started','included_km'=>0.0];
    if(!empty($profile['guard'])&&!ayooMasterDeliverySpreadValid($profile))throw new RuntimeException('Delivery pricing is temporarily unavailable: contact AYOO Support.');
    $billableKm=ayooMasterBillableKm($distanceKm,$profile);
    $perKm=$profile['per_km'];
    $returnPerKm=max(0.0,ayooSettingFloat($pdo,'rider_pricing_return_allowance_per_km',8.0));

    try{$at=new DateTimeImmutable($atUtc?:'now',$atUtc?new DateTimeZone('UTC'):new DateTimeZone('Asia/Manila'));}
    catch(Throwable $ignored){$at=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));}
    $at=$at->setTimezone(new DateTimeZone('Asia/Manila'));
    $hour=(int)$at->format('G');
    if($hour<6){$timeKey='rider_pricing_time_0000_0600';$timeLabel='12 AM–6 AM';$fallback=4.0;}
    elseif($hour<9){$timeKey='rider_pricing_time_0600_0900';$timeLabel='6 AM–9 AM';$fallback=4.0;}
    elseif($hour<12){$timeKey='rider_pricing_time_0900_1200';$timeLabel='9 AM–12 NN';$fallback=0.0;}
    elseif($hour<15){$timeKey='rider_pricing_time_1200_1500';$timeLabel='12 NN–3 PM';$fallback=2.0;}
    elseif($hour<18){$timeKey='rider_pricing_time_1500_1800';$timeLabel='3 PM–6 PM';$fallback=2.0;}
    elseif($hour<21){$timeKey='rider_pricing_time_1800_2100';$timeLabel='6 PM–9 PM';$fallback=4.0;}
    else{$timeKey='rider_pricing_time_2100_2400';$timeLabel='9 PM–12 AM';$fallback=0.0;}
    $timeAdjustment=max(0.0,ayooSettingFloat($pdo,$timeKey,$fallback));
    $returnAllowance=round($remoteStartedKm*$returnPerKm,2);
    $deliveryFee=round($profile['customer_base']+($billableKm*$perKm)+$timeAdjustment+$returnAllowance,2);
    $grossRider=round($profile['rider_base']+($billableKm*$perKm),2);
    $riderRate=(float)($profile['rider_commission_pct']??0.0);
    $riderDeduction=round($grossRider*$riderRate/100,2);
    // Time and remote allowances are protected; tips are added at checkout.
    $riderEarning=round($grossRider-$riderDeduction+$timeAdjustment+$returnAllowance,2);
    return [
        'distance_km'=>round($distanceKm,3),'billed_started_km'=>(int)ceil($billableKm-0.0000001),
        'billable_distance_km'=>$billableKm,'included_distance_km'=>$profile['distance_mode']==='proportional'?$profile['included_km']:0.0,'distance_billing_mode'=>$profile['distance_mode'],
        'delivery_fee'=>$deliveryFee,'rider_earning'=>$riderEarning,
        'rider_share_pct'=>$deliveryFee>0?round($riderEarning/$deliveryFee*100,4):0.0,
        'rider_commission_rate'=>$riderRate,'rider_commission'=>round($deliveryFee-$riderEarning,2),'rider_gross_fare'=>$grossRider,'rider_commission_deduction'=>$riderDeduction,
        'vehicle_earnings_cents'=>ayooMasterVehicleFareQuote($profile,$billableKm,$timeAdjustment+$returnAllowance,$deliveryFee,$riderRate),
        'master_incentive'=>$profile['incentive']??null,'master_reserve_cents'=>(int)round(($profile['cost_reserve']+$profile['minimum_margin'])*100),
        'long_distance'=>$distanceKm>$threshold,'long_distance_threshold_km'=>$threshold,
        'remote_return_allowance'=>$returnAllowance,'time_band'=>$timeLabel,
        'time_adjustment'=>$timeAdjustment,'pricing_model'=>$profile['distance_mode']==='proportional'?'ayoo_rider_guide_2026_v2':'ayoo_rider_guide_2026_v1',
    ];
}

function ayooDeliveryQuote(PDO $pdo, string $service, ?float $originLat, ?float $originLng, float $destLat, float $destLng, ?string $atUtc = null): array
{
    $prefix = match ($service) { 'pabili'=>'pabili', 'pharmacy'=>'pharmacy', default=>'delivery' };
    $base = ayooSettingFloat($pdo, $prefix . '_base_fee', $service === 'order' ? 40.0 : 30.0);
    $perKm = ayooSettingFloat($pdo, $prefix . '_per_km', 0.0);
    $min = ayooSettingFloat($pdo, $prefix . '_min_fee', $base);
    $distance = 0.0;
    if ($originLat !== null && $originLng !== null) {
        if(ayooSettingFloat($pdo,'rider_pricing_enabled',1.0)>=0.5){
            require_once __DIR__.'/_phase2_delivery.php';
            $route=ayooPhase2Route($originLat,$originLng,$destLat,$destLng);
            $profile=$service==='order'?ayooMasterDeliveryProfileForPoint($pdo,$originLat,$originLng):null;
            $official=ayooRiderDistancePricing($pdo,(int)$route['distance_meters']/1000,$atUtc,$profile);
            return $official+['distance_meters'=>(int)$route['distance_meters'],'route_duration_seconds'=>$route['duration_seconds'],'route_source'=>$route['source']];
        }
        $distance = ayooDistanceKm($originLat, $originLng, $destLat, $destLng);
    }
    if ($service === 'order') {
        // Regular-order delivery is a customer-facing gross charge: the base
        // covers the included distance, then every started excess kilometre
        // adds the configured amount. Rider commission is deducted only below
        // when rider_earning is calculated; it never reduces delivery_fee.
        $includedKm=max(0.0,ayooSettingFloat(
            $pdo,
            'delivery_included_km',
            ayooFinancialSettingFloat($pdo,'included_delivery_km',2.0)
        ));
        $extraStartedKmFee=max(0.0,ayooSettingFloat(
            $pdo,
            'delivery_extra_started_km_fee',
            ayooFinancialSettingFloat($pdo,'additional_started_km_fee',$perKm)
        ));
        $extraStartedKm=(int)ceil(max(0.0,$distance-$includedKm)-0.0000001);
        $fee=round(max($min,$base+($extraStartedKm*$extraStartedKmFee)),2);
    } else {
        $fee = round(max($min, $base + ($distance * $perKm)), 2);
    }
    $legacyShare=max(0.0,min(100.0,ayooSettingFloat($pdo,'rider_delivery_share_pct',100.0)));
    $commissionEnabled=ayooFinancialSettingFloat($pdo,'rider_commission_enabled',1.0)>=0.5;
    $riderCommissionRate=$commissionEnabled
        ? max(0.0,min(100.0,ayooFinancialSettingFloat($pdo,'rider_commission_pct',100.0-$legacyShare)))
        : 0.0;
    $riderCommission=round($fee*$riderCommissionRate/100,2);
    $share=100.0-$riderCommissionRate;
    return ['distance_km'=>$distance,'delivery_fee'=>$fee,'rider_earning'=>round($fee-$riderCommission,2),'rider_share_pct'=>$share,'rider_commission_rate'=>$riderCommissionRate,'rider_commission'=>$riderCommission];
}

function ayooCommissionRate(PDO $pdo, string $service, ?int $vendorId=null): float
{
    $key = match ($service) { 'pabili'=>'pabili_commission_pct', 'pharmacy'=>'pharmacy_commission_pct', default=>'order_commission_pct' };
    $legacy=max(0.0,min(100.0,ayooSettingFloat($pdo,$key,10.0)));
    if($service!=='order')return $legacy;
    if($vendorId){$policy=ayooMasterStoreCommission($pdo,$vendorId);if($policy!==null)return $policy['model']==='vendor'?$policy['rate']:0.0;}
    if(ayooFinancialSettingFloat($pdo,'vendor_commission_enabled',1.0)<0.5)return 0.0;
    return max(0.0,min(100.0,ayooFinancialSettingFloat($pdo,'vendor_commission_pct',$legacy)));
}

function ayooPromoValidate(PDO $pdo, ?string $code, string $service, float $subtotal, float $deliveryFee, ?int $vendorId, int $customerId, bool $lock = false, bool $enforceMinimum = true): ?array
{
    $code = strtoupper(trim((string)$code));
    if ($code === '') return null;
    $sql = "SELECT * FROM promotions WHERE code=? AND is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW()) LIMIT 1" . ($lock ? ' FOR UPDATE' : '');
    $st = $pdo->prepare($sql); $st->execute([$code]); $p = $st->fetch();
    if (!$p) throw new RuntimeException('Promo code is invalid or expired.');
    if (!in_array((string)$p['applies_to'], ['all',$service], true)) throw new RuntimeException('Promo code does not apply to this service.');
    if ($p['vendor_id'] !== null && (int)$p['vendor_id'] !== (int)($vendorId ?? 0)) throw new RuntimeException('Promo code is for another store.');
    if ($enforceMinimum && $subtotal < (float)$p['min_order']) throw new RuntimeException('Promo requires a minimum amount of ₱'.number_format((float)$p['min_order'],2).'.');
    if ($p['usage_limit'] !== null && (int)$p['used_count'] >= (int)$p['usage_limit']) throw new RuntimeException('Promo code usage limit has been reached.');
    $limit = max(1,(int)$p['per_user_limit']);
    $st=$pdo->prepare('SELECT COUNT(*) FROM promotion_redemptions WHERE promotion_id=? AND customer_id=?');$st->execute([(int)$p['id'],$customerId]);
    if ((int)$st->fetchColumn() >= $limit) throw new RuntimeException('You have already used this promo code.');
    $discount = 0.0;
    if ($p['discount_type'] === 'free_delivery') $discount = $deliveryFee;
    elseif ($p['discount_type'] === 'fixed') $discount = min($subtotal + $deliveryFee, (float)$p['discount_value']);
    else $discount = $subtotal * ((float)$p['discount_value'] / 100.0);
    if ($p['max_discount'] !== null && (float)$p['max_discount'] > 0) $discount = min($discount, (float)$p['max_discount']);
    $discount = round(max(0.0, min($subtotal + $deliveryFee, $discount)), 2);
    return ['id'=>(int)$p['id'],'code'=>(string)$p['code'],'name'=>(string)$p['name'],'discount'=>$discount,'type'=>(string)$p['discount_type']];
}

function ayooPromoRedeem(PDO $pdo, ?array $promo, int $customerId, string $service, int $transactionId): void
{
    if (!$promo) return;
    $pdo->prepare('INSERT INTO promotion_redemptions (promotion_id,customer_id,service_type,transaction_id,discount_amount) VALUES (?,?,?,?,?)')
        ->execute([(int)$promo['id'],$customerId,$service,$transactionId,(float)$promo['discount']]);
    $pdo->prepare('UPDATE promotions SET used_count=used_count+1 WHERE id=?')->execute([(int)$promo['id']]);
}

function ayooAssertOrderingOpen(PDO $pdo): void
{
    if (ayooSettingFloat($pdo,'maintenance_mode',0.0) >= 1.0) {
        throw new RuntimeException('AYOO ordering is temporarily paused for maintenance.');
    }
}
