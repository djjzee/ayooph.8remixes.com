<?php
declare(strict_types=1);
require_once __DIR__.'/_service_area.php';
require_once __DIR__.'/_brand_hours.php';
require_once __DIR__.'/_phase2_delivery.php';
require_once __DIR__.'/_rider_eligibility.php';
require_once __DIR__.'/_shared_trip.php';

/** An additive directory. Unmapped operational vendors retain their existing rules. */
function ayooBrandReady(PDO $pdo): bool {
    try { return (bool)$pdo->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=1')->fetchColumn(); }
    catch (PDOException $e) { return false; }
}
function ayooBrandPoint(mixed $lat,mixed $lng): bool {
    return is_numeric($lat)&&is_numeric($lng)&&is_finite((float)$lat)&&is_finite((float)$lng)
        && (float)$lat>=-90&&(float)$lat<=90&&(float)$lng>=-180&&(float)$lng<=180
        && !((float)$lat===0.0&&(float)$lng===0.0);
}
function ayooBrandRows(PDO $pdo): array {
    if (!ayooBrandReady($pdo)) return [];
    return $pdo->query('SELECT r.*,c.brand_slug,c.branch_name,c.address_text,c.latitude,c.longitude,c.location_status,c.review_status,c.allow_public_display,b.display_name,b.logo_path FROM ayoo_brand_branch_reviews r JOIN ayoo_food_branch_candidates c ON c.branch_key=r.branch_key JOIN ayoo_food_brands b ON b.slug=c.brand_slug')->fetchAll(PDO::FETCH_ASSOC);
}
function ayooBrandWithinHours(?string $opening,?string $closing,?string $now=null): bool {
    if (!$opening||!$closing) return false;
    $open=substr($opening,0,5);$close=substr($closing,0,5);
    $now=$now??(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('H:i');
    return $open===$close || ($open<$close ? $now>=$open&&$now<$close : $now>=$open||$now<$close);
}
function ayooBrandApproved(array $row): bool {
    return $row['approval_status']==='approved'&&$row['review_status']==='approved'
        &&(int)$row['allow_public_display']===1&&$row['location_status']==='pin_verified'
        &&trim((string)$row['menu_source'])!==''&&trim((string)$row['permission_note'])!==''
        &&ayooBrandPoint($row['latitude'],$row['longitude']);
}
function ayooBrandCity(PDO $pdo,array $row,float $lat,float $lng): bool {
    $delivery=ayooFindServiceCityByPoint($pdo,$lat,$lng,'customer');
    $pickup=ayooFindServiceCityByPoint($pdo,(float)$row['latitude'],(float)$row['longitude'],'vendor');
    return $delivery&&$pickup&&(int)$delivery['id']===(int)$row['service_city_id']&&(int)$pickup['id']===(int)$delivery['id'];
}
/** Route callback is injectable only through the existing CLI-only Google transport. */
function ayooBrandRoute(PDO $pdo,array $row,float $lat,float $lng): ?array {
    static $providerUnavailable=false;
    if($providerUnavailable)return null;
    if (!ayooBrandCity($pdo,$row,$lat,$lng)) return null;
    // A straight-line lower bound prunes impossible routes; it never selects or prices a branch.
    $a=deg2rad((float)$row['latitude']);$b=deg2rad($lat);
    $h=sin(($b-$a)/2)**2+cos($a)*cos($b)*sin(deg2rad($lng-(float)$row['longitude'])/2)**2;
    if(6371*2*asin(min(1,sqrt($h)))>(float)$row['max_route_km'])return null;
    try {
        $route=ayooPhase2Route((float)$row['latitude'],(float)$row['longitude'],$lat,$lng);
        return $route['distance_meters']<=(float)$row['max_route_km']*1000 ? $route : null;
    } catch (RuntimeException $e) {
        if(str_contains($e->getMessage(),'Road routing is temporarily unavailable')||str_contains($e->getMessage(),'Google Routes API key')||str_contains($e->getMessage(),'cURL is required'))$providerUnavailable=true;
        return null;
    }
}
function ayooBrandEligibleRiders(PDO $pdo): array {
    $pool=[];
    foreach($pdo->query("SELECT r.*,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds FROM riders r JOIN users u ON u.id=r.user_id AND u.status='active' WHERE r.online_status IN('online','busy')")->fetchAll(PDO::FETCH_ASSOC) as $rider) {
        $eligibility=ayooRiderEligibility($pdo,$rider,false);
        if(!$eligibility['eligible'])continue;
        if($rider['online_status']==='busy') {
            // Preserve the existing shared-trip pilot. Actual timing, payment, COD and route
            // compatibility remain authoritative at dispatch/acceptance after the order exists.
            $settings=ayooSharedSettings($pdo);if(empty($settings['enabled'])||!ayooSharedClient($pdo,(int)$rider['id']))continue;
            $capacity=$pdo->prepare('SELECT bag_capacity FROM ayoo_shared_trip_riders WHERE rider_id=? AND enabled=1');$capacity->execute([(int)$rider['id']]);
            if((int)$capacity->fetchColumn()<2||ayooSharedTrip($pdo,(int)$rider['id']))continue;
            if($settings['area_city_id']!==null&&(int)$settings['area_city_id']!==(int)($eligibility['matched_service_area']['id']??0))continue;
        }
        $rider['eligible_city_id']=(int)$eligibility['matched_service_area']['id'];$pool[]=$rider;
    }
    return $pool;
}
function ayooBrandRiderAvailable(PDO $pdo,array $row,?array $pool=null): bool {
    foreach($pool??ayooBrandEligibleRiders($pdo) as $rider) {
        if((int)$rider['eligible_city_id']!==(int)$row['service_city_id'])continue;
        $a=deg2rad((float)$row['latitude']);$b=deg2rad((float)$rider['current_latitude']);
        $h=sin(($b-$a)/2)**2+cos($a)*cos($b)*sin(deg2rad((float)$rider['current_longitude']-(float)$row['longitude'])/2)**2;
        if(6371*2*asin(min(1,sqrt($h)))<=5.0)return true;
    }
    return false;
}
/** Keeps all real branch IDs for carts/deep links; clients display only recommended rows. */
function ayooBrandDecorate(PDO $pdo,array $stores,?float $lat,?float $lng,string $fulfillment='delivery'): array {
    $rows=[];$brandNames=[];
    foreach(ayooBrandRows($pdo) as $r) {
        if($r['vendor_id'])$rows[(int)$r['vendor_id']]=$r;
        $brandNames[mb_strtolower($r['display_name'])]=$r;
    }
    $out=[];$groups=[];$riderPool=null;$hoursNow=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));
    foreach($stores as $store) {
        $r=$rows[(int)$store['id']]??null;
        $legacy=false;
        // Presentation grouping only for an exact canonical name on an already-public
        // operational store. This creates no vendor link, approval, menu or account change.
        // In particular the existing Iligan Jollibee must not become a second CDO tile.
        if(!$r&&$store['fulfillment_mode']==='partner_vendor'&&isset($brandNames[mb_strtolower(trim((string)($store['name']??'')))])) {
            $brand=$brandNames[mb_strtolower(trim($store['name']))];
            $pickup=ayooBrandPoint($store['latitude']??null,$store['longitude']??null)
                ?ayooFindServiceCityByPoint($pdo,(float)$store['latitude'],(float)$store['longitude'],'vendor'):null;
            $r=['brand_slug'=>$brand['brand_slug'],'display_name'=>$brand['display_name'],'logo_path'=>$brand['logo_path'],
                'branch_name'=>$store['address']??$store['name'],'latitude'=>$store['latitude']??null,'longitude'=>$store['longitude']??null,
                'service_city_id'=>$pickup['id']??0,'max_route_km'=>5];
            $legacy=true;
        }
        if (!$r) {$out[]=$store;continue;}
        // Never expose draft products through home, even when an old client knows the vendor ID.
        if (!$legacy&&!ayooBrandApproved($r)) continue;
        $store['brand_slug']=$r['brand_slug'];$store['brand_name']=$r['display_name'];
        $store['branch_name']=$r['branch_name'];$store['branch_recommended']=false;
        $store['branch_eligible']=false;$store['branch_route_km']=null;
        $store['branch_message']='Unavailable near your address';
        $week=!$legacy?ayooBrandWeeklyHours($pdo,$r['branch_key']):[];
        $operating=$legacy?ayooBrandOperatingState([],$store['opening_time'],$store['closing_time'],null,$hoursNow):ayooBrandOperatingStatus($pdo,$r['branch_key'],$store['opening_time'],$store['closing_time'],$hoursNow);
        $store=array_merge($store,$operating);$scheduledOpen=$operating['operating_is_open']===true;
        if(!$scheduledOpen)$store['branch_message']=$operating['operating_label'];
        elseif(!$store['is_open'])$store['branch_message']='Open now · Ordering unavailable on AYOO';
        if($r['logo_path'])$store['logo_url']=$store['image_url']='/'.ltrim($r['logo_path'],'/');
        $hasMenu=(bool)array_filter($store['products'],fn($p)=>$p['is_available']);
        if($scheduledOpen&&$store['is_open']&&!$hasMenu)$store['branch_message']='Open now · Menu unavailable on AYOO';
        if(ayooBrandPoint($lat,$lng)&&$store['is_open']&&$hasMenu&&$store['fulfillment_mode']==='partner_vendor'
            &&$scheduledOpen) {
            $route=ayooBrandRoute($pdo,$r,$lat,$lng);
            $riderPool??=ayooBrandEligibleRiders($pdo);
            if($route&&ayooBrandRiderAvailable($pdo,$r,$riderPool)) {
                $store['branch_eligible']=true;$store['branch_route_km']=$route['distance_meters']/1000;
                $store['branch_message']='';
            } elseif($route) $store['branch_message']='No riders available near this branch';
        } elseif ($scheduledOpen&&!ayooBrandPoint($lat,$lng)) $store['branch_message']='Open now · Choose your delivery location';
        $store['name']=$r['display_name'];
        if($week) {
            $today=$week[(int)$hoursNow->format('N')]??null;
            $store['opening_time']=$today&&!$today['is_closed']?($today['is_24_hours']?'00:00':substr((string)$today['opens_at'],0,5)):null;
            $store['closing_time']=$today&&!$today['is_closed']?($today['is_24_hours']?'00:00':substr((string)$today['closes_at'],0,5)):null;
        }
        $store['subtitle']=$r['branch_name'].($store['branch_message']?' · '.$store['branch_message']:'');
        if(!$store['branch_eligible']) {
            $store['is_open']=false;
            foreach($store['products'] as &$product)$product['is_available']=false;
            unset($product);
        }
        $groups[$r['brand_slug']][]=count($out);$out[]=$store;
    }
    foreach($groups as $indices) {
        usort($indices,fn($a,$b)=>((int)$out[$b]['branch_eligible']<=>(int)$out[$a]['branch_eligible'])
            ?: (($out[$a]['branch_route_km']??INF)<=>($out[$b]['branch_route_km']??INF))
            ?: ((int)$out[$a]['id']<=>(int)$out[$b]['id']));
        $out[$indices[0]]['branch_recommended']=true;
    }
    require_once __DIR__.'/_store_organizer_storefront.php';
    return ayooSoReplaceStorefronts($pdo,$out,'partner_vendor',$lat,$lng,$fulfillment);
}
function ayooBrandReviewForVendor(PDO $pdo,int $vendorId,bool $lock=false): ?array {
    if(!ayooBrandReady($pdo))return null;
    $q=$pdo->prepare('SELECT r.*,c.brand_slug,c.branch_name,c.address_text,c.latitude,c.longitude,c.location_status,c.review_status,c.allow_public_display FROM ayoo_brand_branch_reviews r JOIN ayoo_food_branch_candidates c ON c.branch_key=r.branch_key WHERE r.vendor_id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$vendorId]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooBrandAssertVendor(PDO $pdo,int $vendorId,?float $lat,?float $lng,string $fulfillment='delivery'): void {
    require_once __DIR__.'/_vendor_visibility.php';
    ayooRequirePublicVendor($pdo,$vendorId);
    require_once __DIR__.'/_pabili_catalog.php';
    require_once __DIR__.'/_store_organizer_dispatch.php';
    if(ayooSoPublicReady($pdo)&&ayooSoBranchVendor($pdo,$vendorId)){ayooSoAssertCheckout($pdo,$vendorId,$lat,$lng,'gcash',0,null,$fulfillment);return;}
    ayooPcAssertVendor($pdo,$vendorId,$lat,$lng);if(ayooPcVendor($pdo,$vendorId))return;
    if(ayooPcReady($pdo)&&ayooBrandPoint($lat,$lng)){
        $food=$pdo->prepare("SELECT latitude,longitude FROM vendors WHERE id=? AND business_type='food'");$food->execute([$vendorId]);$point=$food->fetch(PDO::FETCH_ASSOC);
        if($point&&ayooBrandPoint($point['latitude'],$point['longitude'])){$route=ayooPhase2Route((float)$point['latitude'],(float)$point['longitude'],(float)$lat,(float)$lng);if(!ayooPcDistanceAllowed(ayooPcLimits($pdo),$route['distance_meters']))throw new RuntimeException('This food store is outside the configured delivery coverage.');}
    }
    $row=ayooBrandReviewForVendor($pdo,$vendorId,$pdo->inTransaction());if(!$row)return;
    if(!ayooBrandApproved($row))throw new RuntimeException('This branch is awaiting verification.');
    $q=$pdo->prepare('SELECT v.is_open,v.fulfillment_mode,u.status,p.opening_time,p.closing_time FROM vendors v JOIN users u ON u.id=v.user_id LEFT JOIN vendor_profiles p ON p.vendor_id=v.id WHERE v.id=?');$q->execute([$vendorId]);$v=$q->fetch(PDO::FETCH_ASSOC);
    if(!$v||$v['status']!=='active'||!(int)$v['is_open']||$v['fulfillment_mode']!=='partner_vendor'||ayooBrandOperatingStatus($pdo,$row['branch_key'],$v['opening_time'],$v['closing_time'])['operating_is_open']!==true)throw new RuntimeException('This branch is unavailable. Please review your branch and cart.');
    if(!ayooBrandPoint($lat,$lng)||!ayooBrandRoute($pdo,$row,$lat,$lng))throw new RuntimeException('This branch is unavailable near your address. Choose another branch and review its prices.');
    if(!ayooBrandRiderAvailable($pdo,$row))throw new RuntimeException('No eligible riders are available near this branch. Please try again shortly.');
}
function ayooBrandAssertGroups(PDO $pdo,array $groups,?float $lat,?float $lng,string $fulfillment='delivery'): void {
    $brands=[];
    foreach($groups as $g) {
        $id=(int)$g['vendor_id'];$r=ayooBrandReviewForVendor($pdo,$id);
        require_once __DIR__.'/_pabili_catalog.php';$pc=ayooPcVendor($pdo,$id);
        if($pc){if(count($groups)!==1)throw new RuntimeException('Choose one Pabili branch per checkout.');ayooBrandAssertVendor($pdo,$id,$lat,$lng,$fulfillment);continue;}
        if(!$r){ayooBrandAssertVendor($pdo,$id,$lat,$lng,$fulfillment);continue;}
        if(isset($brands[$r['brand_slug']])&&$brands[$r['brand_slug']]!==$id)throw new RuntimeException('Choose one branch per brand. Review your cart before continuing.');
        $brands[$r['brand_slug']]=$id;ayooBrandAssertVendor($pdo,$id,$lat,$lng,$fulfillment);
    }
}
/** Selected drop-off applies only to directory orders; other services retain existing GPS policy. */
function ayooBrandOrderLocation(PDO $pdo,int $customerId,array $input): array {
    require_once __DIR__.'/_customer_order_location.php';
    if(array_key_exists('delivery_latitude',$input)||array_key_exists('delivery_longitude',$input))return ayooCustomerOrderGps($pdo,$customerId,$input);
    $ids=[];
    if(isset($input['vendor_id']))$ids[]=(int)$input['vendor_id'];
    foreach(($input['items']??[]) as $item)if(is_array($item)&&(int)($item['product_id']??0)>0){$q=$pdo->prepare('SELECT vendor_id FROM products WHERE id=?');$q->execute([(int)$item['product_id']]);$ids[]=(int)$q->fetchColumn();}
    $ids=array_unique($ids);
    if($ids&&array_reduce($ids,fn($ok,$id)=>$ok||ayooBrandReviewForVendor($pdo,$id)!==null,false)
        &&ayooBrandPoint($input['delivery_latitude']??null,$input['delivery_longitude']??null))
        return ['latitude'=>(float)$input['delivery_latitude'],'longitude'=>(float)$input['delivery_longitude'],'source'=>'selected_dropoff','recorded_at'=>time()];
    return ayooCustomerOrderGps($pdo,$customerId,$input);
}
