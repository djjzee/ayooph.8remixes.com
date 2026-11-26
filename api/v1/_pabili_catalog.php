<?php
declare(strict_types=1);
require_once __DIR__.'/_brand_branches.php';
require_once __DIR__.'/_vendor_visibility.php';
require_once __DIR__.'/_smart_pabili.php';
require_once __DIR__.'/_pabili_media.php';
const AYOO_PC_DISCLOSURE='AYOO Assisted Purchase — Catalog prices are estimates. The official store receipt controls the final item cost. Your approval limit is not a fee; unused money is returned to AYOO Pay, and any amount above your limit requires approval before purchase. Merchant partnership is not implied.';
function ayooPcReady(PDO $p):bool {try{return (bool)$p->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=7')->fetchColumn();}catch(PDOException $e){return false;}}
function ayooPcLimits(PDO $p):array {
    $s=ayooPcReady($p)?$p->query('SELECT * FROM ayoo_pabili_catalog_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC):[];
    return ['delivery_km'=>max(1,(float)($s['delivery_km']??20)),'pickup_km'=>max(5,(float)($s['pickup_km']??40)),'total_km'=>max(6,(float)($s['total_km']??60)),'revision'=>(int)($s['revision']??1)];
}
function ayooPcRows(PDO $p):array {
    if(!ayooPcReady($p))return [];
    $media=ayooPcMediaReady($p);
    $fields=$media?'COALESCE(bm.banner_path,v.banner_path,dm.banner_path) banner_path,COALESCE(bm.poster_path,v.poster_path,dm.poster_path) poster_path':'v.banner_path,v.poster_path';
    $joins=$media?' LEFT JOIN ayoo_pabili_brand_media dm ON dm.brand_slug=c.brand_slug LEFT JOIN ayoo_pabili_branch_media bm ON bm.branch_key=s.branch_key':'';
    return $p->query('SELECT s.*,c.brand_slug,c.branch_name,c.address_text,c.city,c.latitude,c.longitude,c.reference_url,b.display_name,b.logo_path,'.$fields.' FROM ayoo_pabili_catalog_stores s JOIN ayoo_food_branch_candidates c ON c.branch_key=s.branch_key JOIN ayoo_food_brands b ON b.slug=c.brand_slug LEFT JOIN vendors v ON v.id=s.vendor_id'.$joins.' ORDER BY b.display_name,c.branch_name')->fetchAll(PDO::FETCH_ASSOC);
}
function ayooPcVendor(PDO $p,int $vendor):?array {require_once __DIR__.'/_store_organizer_catalog.php';if(ayooSoPublicReady($p)&&(($so=ayooSoBranchVendor($p,$vendor))&&$so['model']==='partner_vendor'))return null;foreach(ayooPcRows($p) as $r)if((int)$r['vendor_id']===$vendor&&$vendor>0)return $r;return null;}
function ayooPcHidden(PDO $p,int $vendor):bool {if(!ayooPcReady($p))return false;$q=$p->prepare('SELECT 1 FROM ayoo_catalog_hidden_vendors WHERE vendor_id=?');$q->execute([$vendor]);return (bool)$q->fetchColumn();}
function ayooPcPartnerSql(PDO $p,string $alias='v'):string {
    if(!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new LogicException('Invalid vendor alias.');
    require_once __DIR__.'/_store_organizer.php';
    $owner=ayooSoOwnerSql($p,$alias);
    return ayooPcReady($p)?$owner." AND NOT EXISTS(SELECT 1 FROM ayoo_pabili_catalog_stores pcs WHERE pcs.vendor_id=$alias.id) AND NOT EXISTS(SELECT 1 FROM ayoo_catalog_hidden_vendors h WHERE h.vendor_id=$alias.id)":$owner;
}
function ayooPcItems(PDO $p,string $key):array {
    $q=$p->prepare('SELECT i.*,COALESCE(i.image_path,s.image_path) shared_image,p.catalog_version mapped_catalog_version,p.product_type mapped_product_type,p.is_available mapped_available,p.stock_quantity mapped_stock,p.publication_status mapped_publication FROM ayoo_pabili_catalog_items i JOIN ayoo_food_branch_candidates c ON c.branch_key=i.branch_key LEFT JOIN ayoo_brand_shared_images s ON s.brand_slug=c.brand_slug AND s.product_name=i.name LEFT JOIN products p ON p.id=i.product_id WHERE i.branch_key=? ORDER BY i.category,i.name');$q->execute([$key]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function ayooPcItemListed(array $i):bool {return ($i['mapped_available']===null||(int)$i['mapped_available']===1)&&($i['mapped_stock']===null||(float)$i['mapped_stock']>0)&&($i['mapped_publication']===null||$i['mapped_publication']==='published');}
function ayooPcDistanceAllowed(array $limits,int $deliveryMeters,?int $pickupMeters=null):bool {
    return $deliveryMeters>=0&&$deliveryMeters<=$limits['delivery_km']*1000
        &&($pickupMeters===null||($pickupMeters>=0&&$pickupMeters<=$limits['pickup_km']*1000&&$deliveryMeters+$pickupMeters<=$limits['total_km']*1000));
}
function ayooPcRoute(PDO $p,array $r,float $lat,float $lng):?array {
    if(!ayooBrandPoint($r['latitude'],$r['longitude'])||!ayooBrandPoint($lat,$lng))return null;
    // Cheap aerial prefilter prevents one Google Routes request for every
    // branch in the Philippines. Only nearby candidates receive a road check.
    $x=deg2rad($lat-(float)$r['latitude']);$y=deg2rad($lng-(float)$r['longitude']);$h=sin($x/2)**2+cos(deg2rad($lat))*cos(deg2rad((float)$r['latitude']))*sin($y/2)**2;
    if(6371.0088*2*asin(min(1,sqrt($h)))>ayooPcLimits($p)['delivery_km'])return null;
    $route=ayooPhase2Route((float)$r['latitude'],(float)$r['longitude'],$lat,$lng);
    return ayooPcDistanceAllowed(ayooPcLimits($p),(int)$route['distance_meters'])?$route+['city_id'=>null]:null;
}
/** Fast Home/search prefilter. Road routing is deferred to selected-branch checkout. */
function ayooPcDiscoveryRoute(PDO $p,array $r,float $lat,float $lng):?array {
    if(!ayooBrandPoint($r['latitude'],$r['longitude'])||!ayooBrandPoint($lat,$lng))return null;
    $a=deg2rad($lat-(float)$r['latitude']);$b=deg2rad($lng-(float)$r['longitude']);$h=sin($a/2)**2+cos(deg2rad($lat))*cos(deg2rad((float)$r['latitude']))*sin($b/2)**2;
    $meters=(int)round(6371008.8*2*asin(min(1,sqrt($h))));
    if($meters>ayooPcLimits($p)['delivery_km']*1000)return null;
    return ['distance_meters'=>$meters,'duration_seconds'=>null,'source'=>'gps_nearby_prefilter','city_id'=>null];
}
function ayooPcNearbyRider(PDO $p,array $r,array $delivery):?array {
    $limits=ayooPcLimits($p);$best=null;require_once __DIR__.'/_smart_dispatch.php';
    foreach(ayooBrandEligibleRiders($p) as $rider){
        if($rider['online_status']!=='online')continue;
        if(ayooSpV3Ready($p)){$device=$p->prepare("SELECT 1 FROM ayoo_sp_v3_devices WHERE rider_id=? AND status='approved'");$device->execute([(int)$rider['id']]);if(!$device->fetchColumn())continue;}
        if(ayooSmartDispatchActiveJob($p,(int)$rider['id'])||ayooSmartDispatchHasQueue($p,(int)$rider['id']))continue;
        $a=deg2rad((float)$rider['current_latitude']-(float)$r['latitude']);$b=deg2rad((float)$rider['current_longitude']-(float)$r['longitude']);
        $h=sin($a/2)**2+cos(deg2rad((float)$r['latitude']))*cos(deg2rad((float)$rider['current_latitude']))*sin($b/2)**2;
        if(6371.0088*2*asin(min(1,sqrt($h)))>$limits['pickup_km'])continue;
        $pickup=ayooPhase2Route((float)$rider['current_latitude'],(float)$rider['current_longitude'],(float)$r['latitude'],(float)$r['longitude']);
        if(!ayooPcDistanceAllowed($limits,$delivery['distance_meters'],$pickup['distance_meters'])||$pickup['duration_seconds']===null||$pickup['duration_seconds']>1200)continue;
        if(!$best||$pickup['distance_meters']<$best['distance_meters'])$best=$pickup;
    }return $best;
}
function ayooPcProviderReady(PDO $p):bool {return ayooSpReady($p)&&ayooSpV3Ready($p)&&ayooSpV3CanCheckout($p);}
function ayooPcPurchasePreflight(PDO $p,int $vendor,int $amount):void {
    if(ayooSpCatalogTestCheckout($p,$vendor)){$q=$p->prepare('SELECT purchase_cap_cents FROM ayoo_sp_catalog_test_branches WHERE vendor_id=? AND enabled=1');$q->execute([$vendor]);if($amount<1||$amount>(int)$q->fetchColumn())throw new RuntimeException('This estimate exceeds the TEST purchase limit.');return;}
    if(!ayooPcVendor($p,$vendor))return;
    // LIVE catalog quote checks customer/order infrastructure only; outgoing
    // funds, cash ledger, device and rider checks belong to fulfillment.
    if(ayooFinancialLivemode()===1){
        if($amount<1)throw new RuntimeException('Invalid store estimate.');
        if(!ayooSpV3Ready($p)||!ayooPabiliFlowReady($p))throw new RuntimeException('Order recovery is temporarily unavailable. Please try again later.');
        return;
    }
    if($amount>0&&ayooSpV3CashCheckoutReady($p,$vendor,$amount))return;
    if(!ayooPcProviderReady($p))throw new RuntimeException('Store purchasing is temporarily unavailable. Please try checkout again later.');
    $s=ayooSpV3Settings($p);$q=$p->prepare('SELECT enabled,frozen,pilot_area FROM ayoo_sp_v3_stores WHERE vendor_id=?');$q->execute([$vendor]);$branch=$q->fetch(PDO::FETCH_ASSOC);
    if(!$branch||!$branch['enabled']||$branch['frozen']||!in_array($branch['pilot_area'],array_map('trim',explode(',',(string)$s['pilot_areas'])),true))throw new RuntimeException('Smart Pabili branch purchasing requires Finance pilot approval.');
    // Do not require each merchant's QR to be registered before checkout.
    // The rider scans the actual shop's P2M QR during pickup; the server
    // checks the locked amount, assigned rider, store, and payment provider.
    if($amount<1||$amount+(int)$s['fee_reserve']>(int)$s['merchant_cap'])throw new RuntimeException('Smart Pabili estimate exceeds the configured pilot purchase limit.');
    $fund=ayooSpV3Fund($p);if($fund['shortfall_cents']>0||$fund['available_cents']<$amount+(int)$s['fee_reserve'])throw new RuntimeException('Smart Pabili Purchase Fund is temporarily insufficient. No customer payment should start.');
}
function ayooPcAssertVendor(PDO $p,int $vendor,?float $lat,?float $lng):void {
    ayooRequirePublicVendor($p,$vendor);
    if(ayooPcHidden($p,$vendor))throw new RuntimeException('This test store has been archived from ordering.');
    $r=ayooPcVendor($p,$vendor);if(!$r)return;
    if(!ayooPcPartnerDiscoveryAllowed($p,(string)$r['brand_slug'],(string)$r['branch_key']))throw new RuntimeException('This Pabili store is temporarily hidden.');
    if(!$r['listed']||!$r['checkout_enabled']||!$r['pickup_verified'])throw new RuntimeException('Pabili branch pickup and purchasing setup is incomplete.');
    if(ayooSpMode($p,$vendor)!=='smart_pabili')throw new RuntimeException('Pabili branch fulfillment mode changed. Review your cart.');
    if(ayooBrandOperatingStatus($p,$r['branch_key'])['operating_is_open']!==true)throw new RuntimeException('This Pabili branch is closed at this time.');
    if(!ayooBrandPoint($lat,$lng)||!($route=ayooPcRoute($p,$r,(float)$lat,(float)$lng)))throw new RuntimeException('No branch available within the configured road-distance coverage of your delivery address.');
    if(!ayooPabiliFlowReady($p))throw new RuntimeException('Pabili finding-rider SQL patch is required.');
}
/** Independent visibility overrides. Missing migration preserves existing rollout behavior. */
function ayooPcVisibilityReady(PDO $p):bool{
    static $ready=[];$id=spl_object_id($p);
    if(!array_key_exists($id,$ready)){$q=$p->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='ayoo_so_visibility'");$ready[$id]=(int)$q->fetchColumn()===1;}
    return $ready[$id];
}
function ayooPcVisibilityCity(string $city):string{return hash('sha256',mb_strtolower(trim($city)?:'Unassigned city'));}
function ayooPcVisibilityFlags(PDO $p,string $brand):array{
    if(!ayooPcVisibilityReady($p))return [];
    $q=$p->prepare('SELECT scope_kind,scope_key FROM ayoo_so_visibility WHERE brand_slug=?');$q->execute([$brand]);$flags=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$flags[$r['scope_kind'].':'.$r['scope_key']]=true;
    return $flags;
}
function ayooPcVisibilityAllowed(PDO $p,string $brand,string $branch):bool{
    $flags=ayooPcVisibilityFlags($p,$brand);
    if(!$flags)return true;
    if(isset($flags['brand:*'])||isset($flags['branch:'.$branch]))return false;
    $q=$p->prepare('SELECT city FROM ayoo_food_branch_candidates WHERE brand_slug=? AND branch_key=?');$q->execute([$brand,$branch]);$city=$q->fetchColumn();
    return $city!==false&&!isset($flags['city:'.ayooPcVisibilityCity((string)$city)]);
}
/** Partner-owned branches are public only after explicit store approval and activation. */
function ayooPcPartnerDiscoveryAllowed(PDO $p,string $brand,string $key):bool {
    if(!ayooPcVisibilityAllowed($p,$brand,$key))return false;
    if(!preg_match('/^pp-[0-9]+$/D',$brand))return true;
    if($key!==$brand.'-pickup')return false;
    try{
        $q=$p->prepare("SELECT a.status,s.listed,s.pickup_verified,b.status branch_status,b.model FROM ayoo_pp_catalog_links l JOIN ayoo_pp_accounts a ON a.id=l.partner_id JOIN ayoo_pabili_catalog_stores s ON s.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin JOIN ayoo_so_branches b ON b.branch_key COLLATE utf8mb4_bin=l.branch_key COLLATE utf8mb4_bin AND b.brand_slug COLLATE utf8mb4_bin=l.brand_slug COLLATE utf8mb4_bin WHERE l.brand_slug=? AND l.branch_key=? LIMIT 1");
        $q->execute([$brand,$key]);$row=$q->fetch(PDO::FETCH_ASSOC);
        return $row&&$row['status']==='verified'&&$row['branch_status']==='active'&&$row['model']==='smart_pabili'&&(int)$row['listed']===1&&(int)$row['pickup_verified']===1;
    }catch(PDOException $e){error_log('[AYOO partner discovery] '.$e->getMessage());return false;}
}
function ayooPcCatalog(PDO $p,?float $lat,?float $lng):array {
    $stores=[];$groups=[];$hasPoint=ayooBrandPoint($lat,$lng);$routingFailed=false;$limits=ayooPcLimits($p);
    if(!$hasPoint)return ['stores'=>[],'disclosure'=>AYOO_PC_DISCLOSURE,'limits'=>$limits,'message'=>'Set your delivery location to discover nearby stores.','home_slides'=>[],'limited_deals'=>[]];
    require_once __DIR__.'/_store_organizer_catalog.php';
    foreach(ayooPcRows($p) as $r){
        // Store Organizer is the canonical source for migrated branches. Do
        // not build the same products twice before the replacement step.
        if(ayooSoPublicReady($p)&&ayooSoBranch($p,(string)$r['branch_key']))continue;
        if(!empty($r['vendor_id'])&&!ayooVendorPubliclyVisible($p,(int)$r['vendor_id']))continue;
        if(!$r['listed']||!ayooPcPartnerDiscoveryAllowed($p,(string)$r['brand_slug'],(string)$r['branch_key']))continue;$route=null;
        if($hasPoint){$route=ayooPcDiscoveryRoute($p,$r,(float)$lat,(float)$lng);if(!$route)continue;}
        $status=ayooBrandOperatingStatus($p,$r['branch_key']);$items=ayooPcItems($p,$r['branch_key']);$active=array_filter($items,fn($i)=>$i['active']&&(int)$i['estimate_cents']>0&&ayooPcItemListed($i));
        $itemWord=strtolower((string)$r['category'])==='food'?'Menu':'Items';
        // Browsing/cart selection is NOT a money movement. A missing PayMongo
        // outbound entitlement or Purchase Fund must not disable the product '+'.
        // Keep real stock, store hours, pickup verification and branch setup checks.
        // Adding to a local shopping list is always available for listed
        // products in stock, even if the store is closed, a branch setup toggle
        // is off, or Finance has not activated outgoing QR/Purchase Fund.
        // None of those conditions can authorize a checkout or money movement.
        $cartReady=!empty($active);
        $cartReason=$cartReady?'':$itemWord.' not available for this branch';
        // Checkout still enforces real opening hours, verified pickup, proper
        // branch integration, valid address and Finance/payment authorization.
        $checkoutReason=!$hasPoint?'Choose your delivery address':($status['operating_is_open']!==true?$status['operating_label']:(!$r['pickup_verified']?'Pickup entrance requires Admin verification':(!$active?$itemWord.' not available for this branch':(!$r['vendor_id']||!$r['checkout_enabled']?'Pabili purchasing setup incomplete':''))));
        if($checkoutReason==='')try{ayooPcPurchasePreflight($p,(int)$r['vendor_id'],min(array_map(fn($i)=>(int)$i['estimate_cents'],$active)));}catch(RuntimeException $e){$checkoutReason=$e->getMessage();}
        $checkoutReady=$checkoutReason==='';
        $id=$r['vendor_id']?(string)$r['vendor_id']:'catalog:'.$r['branch_key'];$products=[];
        foreach($items as $i){if(!$i['active'])continue;$products[]=['id'=>$i['product_id']?(string)$i['product_id']:'preview:'.$i['id'],'catalog_item_id'=>(int)$i['id'],'store_id'=>$id,'name'=>$i['name'],'description'=>'Estimated price for assisted purchase. Exact options and counter price are confirmed before buying.','category'=>$i['category'],'price'=>(int)$i['estimate_cents']/100,'regular_price'=>(int)$i['estimate_cents']/100,'is_available'=>ayooPcItemListed($i),'is_popular'=>false,'stock_quantity'=>null,'emoji'=>'🛍️','image_url'=>$i['shared_image']?'/'.ltrim($i['shared_image'],'/'):null,'price_kind'=>$i['source_kind'],'price_source'=>$i['source_url'],'product_type'=>$i['mapped_product_type']?:'simple','requires_configuration'=>!empty($i['mapped_product_type'])&&$i['mapped_product_type']!=='simple','catalog_version'=>(int)($i['mapped_catalog_version']??$i['revision'])];}
        $store=$status+['id'=>$id,'name'=>$r['display_name'],'brand_slug'=>$r['brand_slug'],'brand_name'=>$r['display_name'],'branch_name'=>$r['branch_name'],'branch_recommended'=>false,'branch_eligible'=>$cartReady,'branch_message'=>$cartReason,'cart_eligible'=>$cartReady,'checkout_ready'=>$checkoutReady,'checkout_message'=>$checkoutReason,'branch_route_km'=>$route?$route['distance_meters']/1000:null,'type'=>$r['category'],'address'=>$r['address_text'],'latitude'=>$r['latitude']===null?null:(float)$r['latitude'],'longitude'=>$r['longitude']===null?null:(float)$r['longitude'],'is_open'=>$status['operating_is_open']===true,'opening_time'=>null,'closing_time'=>null,'minimum_order'=>0,'preparation_minutes'=>20,'rating'=>0,'review_count'=>0,'delivery_minutes'=>$route&&$route['duration_seconds']!==null?(string)(int)ceil($route['duration_seconds']/60).' min travel':'Travel estimate at checkout','subtitle'=>$r['branch_name'].' · '.($cartReason?:'Assisted purchase'),'logo_url'=>$r['logo_path']?'/'.ltrim($r['logo_path'],'/'):null,'image_url'=>$r['logo_path']?'/'.ltrim($r['logo_path'],'/'):null,'poster_url'=>ayooPcMediaUrl($r['poster_path']),'banner_url'=>ayooPcMediaUrl($r['banner_path']),'categories'=>array_values(array_unique(array_column($items,'category'))),'products'=>$products,'fulfillment_mode'=>'smart_pabili','catalog_source'=>'pabili','catalog_branch_key'=>$r['branch_key'],'assisted_purchase_disclosure'=>AYOO_PC_DISCLOSURE];
        $groups[$r['brand_slug']][]=count($stores);$stores[]=$store;
    }
    foreach($groups as $indices){usort($indices,fn($a,$b)=>((int)$stores[$b]['branch_eligible']<=>(int)$stores[$a]['branch_eligible'])?:(($stores[$a]['branch_route_km']??INF)<=>($stores[$b]['branch_route_km']??INF))?:((int)($stores[$b]['operating_is_open']===true)<=>(int)($stores[$a]['operating_is_open']===true)));$stores[$indices[0]]['branch_recommended']=true;}
    require_once __DIR__.'/_store_organizer_storefront.php';$stores=ayooSoReplaceStorefronts($p,$stores,'smart_pabili',$lat,$lng);
    usort($stores,fn($a,$b)=>($a['branch_route_km']??INF)<=>($b['branch_route_km']??INF));
    return ['stores'=>$stores,'disclosure'=>AYOO_PC_DISCLOSURE,'limits'=>$limits,'message'=>!$hasPoint?'Set your delivery address to find nearby stores':($routingFailed?'Some nearby road routes could not be verified. Try again shortly.':(!$stores?'No active store was found within '.$limits['delivery_km'].' km of your address.':'')),'home_slides'=>[],'limited_deals'=>[]];
}
/** Immutable, transaction-bound branch snapshot; never rewrite an existing order. */
function ayooPcBindOrder(PDO $p,array $order):void {
    require_once __DIR__.'/_store_organizer_dispatch.php';ayooSoBindOrder($p,$order);
    $r=ayooPcVendor($p,(int)$order['vendor_id']);if(!$r)return;if(!$p->inTransaction())throw new LogicException('Catalog order requires transaction.');
    $p->prepare('INSERT INTO ayoo_pabili_catalog_order_snapshots(order_id,branch_key,snapshot_json) VALUES(?,?,?)')->execute([(int)$order['id'],$r['branch_key'],json_encode(['branch_key'=>$r['branch_key'],'revision'=>(int)$r['revision'],'name'=>$r['display_name'],'branch_name'=>$r['branch_name'],'pickup_address'=>$r['address_text'],'latitude'=>$r['latitude'],'longitude'=>$r['longitude'],'delivery_latitude'=>$order['delivery_latitude'],'delivery_longitude'=>$order['delivery_longitude'],'estimated_prices'=>true,'limits'=>ayooPcLimits($p)],JSON_THROW_ON_ERROR)]);
}
function ayooPcPaymentSnapshot(PDO $p,array $store):array {
    $r=ayooPcVendor($p,(int)$store['vendor_id']);return $r?['branch_key'=>$r['branch_key'],'revision'=>(int)$r['revision'],'latitude'=>(string)$r['latitude'],'longitude'=>(string)$r['longitude']]:[];
}
function ayooPcValidatePaidSnapshot(PDO $p,array $store):void {
    $r=ayooPcVendor($p,(int)$store['vendor_id']);if(!$r)return;$saved=$store['pabili_catalog_snapshot']??null;
    if(!$saved||$saved!==ayooPcPaymentSnapshot($p,$store))throw new RuntimeException('Pabili branch or menu changed while paying. Payment requires review/refund; the branch was not silently replaced.');
}
function ayooPcDispatchLimit(PDO $p,array $booking,array $rider,array $route):void {
    if(($booking['service']??'')!=='order')return;$q=$p->prepare('SELECT vendor_id FROM orders WHERE id=?');$q->execute([(int)$booking['id']]);if(!ayooPcVendor($p,(int)$q->fetchColumn()))return;
    $saved=$p->prepare('SELECT snapshot_json FROM ayoo_pabili_catalog_order_snapshots WHERE order_id=?');$saved->execute([(int)$booking['id']]);$snapshot=json_decode((string)($saved->fetchColumn()?:'{}'),true);$limits=$snapshot['limits']??ayooPcLimits($p);
    $leg=ayooPhase2Route((float)($snapshot['latitude']??$booking['pickup_latitude']),(float)($snapshot['longitude']??$booking['pickup_longitude']),(float)($snapshot['delivery_latitude']??$booking['delivery_latitude']),(float)($snapshot['delivery_longitude']??$booking['delivery_longitude']));
    if(!ayooPcDistanceAllowed($limits,(int)$leg['distance_meters'],(int)$route['distance_meters']))throw new RuntimeException('Pabili pickup must be within the configured road-distance limits.');
}
