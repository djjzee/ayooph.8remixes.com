<?php
// Shared, read-only live map records for Command Center and TEST Master Map.
// Same filters and online semantics across both screens. No migrations needed.
declare(strict_types=1);
require_once dirname(__DIR__) . '/api/v1/_rider_eligibility.php';
require_once dirname(__DIR__) . '/api/v1/_vendor_visibility.php';
require_once dirname(__DIR__) . '/api/v1/_brand_branches.php';
require_once dirname(__DIR__).'/api/v1/_pabili_catalog.php';
function ayooMapRows(PDO $pdo, string $sql, array $params=[]): array {
    $q=$pdo->prepare($sql); $q->execute($params); return $q->fetchAll(PDO::FETCH_ASSOC);
}
function ayooMapValidPoint(mixed $lat, mixed $lng): bool {
    return is_numeric($lat) && is_numeric($lng) && is_finite((float)$lat) && is_finite((float)$lng)
        && (float)$lat>=-90 && (float)$lat<=90 && (float)$lng>=-180 && (float)$lng<=180
        && !((float)$lat===0.0 && (float)$lng===0.0);
}
function ayooMapEntities(PDO $pdo, bool $includeCustomerActivity=false, bool $respectPublicVisibility=false): array {
    $items=[];$pcRows=[];foreach(ayooPcRows($pdo) as $pc)$pcRows[$pc['branch_key']]=$pc;
    $brandVendors=[];foreach(ayooBrandRows($pdo) as $branchReview)if($branchReview['vendor_id'])$brandVendors[(int)$branchReview['vendor_id']]=$branchReview;
    $presenceJoin=adminTableExists($pdo,'vendor_presence')
        ? "LEFT JOIN (SELECT vendor_id,MAX(last_seen_at) last_seen_at,SUBSTRING_INDEX(GROUP_CONCAT(source ORDER BY last_seen_at DESC),',',1) online_source FROM vendor_presence GROUP BY vendor_id) p ON p.vendor_id=v.id"
        : "LEFT JOIN (SELECT NULL vendor_id,NULL last_seen_at,NULL online_source) p ON 1=0";
    foreach (ayooMapRows($pdo, "SELECT v.id,v.business_name,v.logo_path,v.address,v.latitude,v.longitude,v.is_open,vp.opening_time,vp.closing_time,u.status account_status,p.last_seen_at,p.online_source,TIMESTAMPDIFF(SECOND,p.last_seen_at,NOW()) presence_age_seconds FROM vendors v JOIN users u ON u.id=v.user_id $presenceJoin LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id WHERE " . ($respectPublicVisibility ? ayooVendorPublicSql($pdo,'v') : '1=1') . " ORDER BY (p.last_seen_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND)) DESC,v.business_name") as $r) {
        if(ayooPcHidden($pdo,(int)$r['id'])||ayooPcVendor($pdo,(int)$r['id']))continue;
        // Store toggle is authoritative for store status. App heartbeat is separate.
        // Closing a store MUST remove it from Online Store / All Online immediately.
        $storeOpen=(int)$r['is_open']===1 && (string)$r['account_status']==='active';
        $review=$brandVendors[(int)$r['id']]??null;
        if($review&&!empty($review['logo_path']))$r['logo_path']=$review['logo_path'];
        if($review&&!ayooBrandApproved($review))$storeOpen=false;
        $operating=$review?ayooBrandOperatingStatus($pdo,$review['branch_key'],$r['opening_time'],$r['closing_time']):[];
        if($review&&$operating['operating_is_open']!==true)$storeOpen=false;
        $appOnline=$r['last_seen_at']!==null && (int)$r['presence_age_seconds']>=0 && (int)$r['presence_age_seconds']<=30;
        $online=$storeOpen;
        $items[]=array_merge($operating,['type'=>'store','id'=>(int)$r['id'],'branch_key'=>$review['branch_key']??null,'directory_status'=>$review?($review['approval_status']==='approved'?'approved':'For verification'):null,'name'=>$r['business_name'],'logo_url'=>!empty($r['logo_path'])?'/'.ltrim((string)$r['logo_path'],'/'):null,'address'=>(string)($r['address']??''),
            'latitude'=>$r['latitude']===null?null:(float)$r['latitude'],'longitude'=>$r['longitude']===null?null:(float)$r['longitude'],'account_status'=>$r['account_status'],
            'online_status'=>$online?'online':'offline','store_status'=>$operating['operating_status']??($online?'open':'closed'),
            'app_online'=>$appOnline,'online_source'=>$appOnline?(string)$r['online_source']:null,
            'presence_age_seconds'=>$r['presence_age_seconds']===null?null:max(0,(int)$r['presence_age_seconds']),
            'last_seen_at'=>$r['last_seen_at'],'is_open'=>(bool)$r['is_open'],'ordering_status'=>$storeOpen?'enabled':'unavailable']);
    }
    if (ayooBrandReady($pdo)) {
        foreach(ayooMapRows($pdo,"SELECT c.*,b.display_name,b.logo_path FROM ayoo_food_branch_candidates c JOIN ayoo_food_brands b ON b.slug=c.brand_slug JOIN ayoo_brand_branch_reviews r ON r.branch_key=c.branch_key WHERE r.vendor_id IS NULL" . ($respectPublicVisibility && ayooVendorVisibilityReady($pdo) ? " AND NOT EXISTS (SELECT 1 FROM ayoo_pabili_catalog_stores pcs JOIN vendors pv ON pv.id=pcs.vendor_id WHERE pcs.branch_key=c.branch_key AND pv.is_publicly_visible=0)" : "")) as $branch) {
            if(!ayooMapValidPoint($branch['latitude'],$branch['longitude'])) continue;
            $operating=ayooBrandOperatingStatus($pdo,$branch['branch_key']);
            $pc=$pcRows[$branch['branch_key']]??null;
            if($pc&&!ayooPcPartnerDiscoveryAllowed($pdo,(string)$branch['brand_slug'],(string)$branch['branch_key']))continue;
            $items[]=array_merge($operating,['catalog_source'=>$pc?'pabili':null,'type'=>'store','id'=>'branch-'.$branch['branch_key'],'branch_key'=>$branch['branch_key'],'directory_status'=>$pc&&$pc['listed']?'Pabili catalog':'For verification','name'=>$branch['display_name'].' · '.$branch['branch_name'],
                'logo_url'=>$branch['logo_path']?'/'.ltrim($branch['logo_path'],'/'):null,'address'=>$branch['address_text'],
                'latitude'=>(float)$branch['latitude'],'longitude'=>(float)$branch['longitude'],'account_status'=>'pending',
                'online_status'=>'offline','store_status'=>$operating['operating_status'],'ordering_status'=>'unavailable','app_online'=>false,'online_source'=>null,'presence_age_seconds'=>null,'last_seen_at'=>null,'is_open'=>false]);
        }
    }
    $presenceColumns=adminTableExists($pdo,'rider_presence')
        ? ",rp.last_seen_at app_last_seen_at,TIMESTAMPDIFF(SECOND,rp.last_seen_at,NOW()) app_age_seconds"
        : ",NULL app_last_seen_at,NULL app_age_seconds";
    $presenceJoin=adminTableExists($pdo,'rider_presence')
        ? "LEFT JOIN rider_presence rp ON rp.rider_id=r.id"
        : "";
    foreach (ayooMapRows($pdo, "SELECT r.id,r.user_id,u.name,u.status account_status,r.online_status,r.current_latitude,r.current_longitude,r.last_location_at,
        TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds{$presenceColumns}
        FROM riders r JOIN users u ON u.id=r.user_id {$presenceJoin}
        WHERE u.status='active' AND r.online_status IN ('online','busy')
          AND r.last_location_at>=DATE_SUB(NOW(),INTERVAL ".AYOO_RIDER_GPS_MAX_AGE_SECONDS." SECOND)
        ORDER BY u.name") as $r) {
        $name=(string)$r['name'];$rid=(int)$r['id'];
        $eligibility=ayooRiderEligibility($pdo,array_merge($r,['rider_id'=>$rid]),true);
        $gpsAge=$eligibility['gps_age_seconds'];
        $appAge=$r['app_age_seconds']===null?null:max(0,(int)$r['app_age_seconds']);
        $freshGps=$gpsAge!==null && $gpsAge<=AYOO_RIDER_GPS_MAX_AGE_SECONDS
            && ayooMapValidPoint($r['current_latitude'],$r['current_longitude']);
        // A fresh phone GPS upload is itself authoritative presence. Requiring
        // the optional heartbeat table hid Android riders even while their GPS
        // was updating. Home/profile coordinates are never used here.
        if(!$freshGps) continue;
        $base=['id'=>$rid,'name'=>$name,'user_id'=>(int)$r['user_id'],'online_status'=>$r['online_status'],'account_status'=>$r['account_status'],'last_location_at'=>$r['last_location_at'],'app_last_seen_at'=>$r['app_last_seen_at'],'app_age_seconds'=>$appAge,
            'gps_age_seconds'=>$eligibility['gps_age_seconds'],'gps_validation'=>$eligibility['reason'],'rider_eligible'=>$eligibility['eligible'],
            'eligibility_message'=>$eligibility['message'],'matched_service_area'=>$eligibility['matched_service_area']];
        $items[]=array_merge($base,['type'=>'rider_gps','address'=>'Latest Rider phone GPS',
            'latitude'=>$r['current_latitude']===null?null:(float)$r['current_latitude'],
            'longitude'=>$r['current_longitude']===null?null:(float)$r['current_longitude']]);
    }
    // Activity is computed from every active booking, independent of table pagination.
    $customerActivitySql='0';
    if($includeCustomerActivity){
        require_once __DIR__.'/_trash.php';
        $orderVisible=adminTrashNotDeleted('order','o');
        $pabiliVisible=adminTrashNotDeleted('pabili','p');
        $pharmacyVisible=adminTrashNotDeleted('pharmacy','pr');
        $customerActivitySql="(EXISTS(SELECT 1 FROM orders o WHERE o.customer_id=u.id AND o.status NOT IN ('delivered','cancelled','rejected') AND {$orderVisible})
          OR EXISTS(SELECT 1 FROM pabili_requests p WHERE p.customer_id=u.id AND p.status NOT IN ('delivered','cancelled','rejected') AND {$pabiliVisible})
          OR EXISTS(SELECT 1 FROM pharmacy_requests pr WHERE pr.customer_id=u.id AND pr.status NOT IN ('delivered','cancelled','rejected') AND {$pharmacyVisible}))";
    }
    if(adminTableExists($pdo,'user_live_locations'))foreach (ayooMapRows($pdo, "SELECT u.id user_id,u.name,u.status account_status,l.latitude,l.longitude,l.accuracy_meters,l.last_location_at,
        {$customerActivitySql} has_active_booking,TIMESTAMPDIFF(SECOND,l.last_location_at,NOW()) gps_age_seconds FROM users u JOIN user_live_locations l ON l.user_id=u.id AND l.role='customer'
        WHERE u.role='customer' AND u.status='active' AND l.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
        ORDER BY l.last_location_at DESC,u.name") as $r) {
        if(!ayooMapValidPoint($r['latitude'],$r['longitude'])) continue;
        $items[]=['type'=>'customer_gps','has_active_booking'=>(bool)$r['has_active_booking'],'id'=>(int)$r['user_id'],'user_id'=>(int)$r['user_id'],'name'=>(string)$r['name'],
            'address'=>'Latest Customer phone GPS','latitude'=>(float)$r['latitude'],'longitude'=>(float)$r['longitude'],
            'accuracy_meters'=>$r['accuracy_meters']===null?null:(float)$r['accuracy_meters'],'last_location_at'=>$r['last_location_at'],
            'gps_age_seconds'=>max(0,(int)$r['gps_age_seconds']),'account_status'=>$r['account_status'],'online_status'=>'online'];
    }
    require_once __DIR__.'/_store_organizer_map.php';
    $items=ayooSoMapEntities($pdo,$items);
    require_once dirname(__DIR__).'/pabili/partner/_core.php';
    foreach(ppMapRows($pdo) as $partner){
        $link=ppCatalogLinkReady($pdo)?ppCatalogLink($pdo,(int)$partner['id']):null;
        if($link){if(!ayooPcPartnerDiscoveryAllowed($pdo,(string)$link['brand_slug'],(string)$link['branch_key']))continue;$matched=false;foreach($items as &$entry){if(($entry['branch_key']??null)===$link['branch_key']){$entry['pabili_partner_id']=(int)$partner['id'];if(preg_match('/^[a-f0-9]{48}$/D',(string)$partner['logo_token']))$entry['logo_url']='/pabili/partner/media.php?id='.$partner['logo_token'];$matched=true;}}unset($entry);if($matched)continue;}
        if(!ayooMapValidPoint($partner['latitude'],$partner['longitude']))continue;
        $items[]=['type'=>'store','id'=>'pp-'.$partner['id'],'pabili_partner_id'=>(int)$partner['id'],'name'=>$partner['business_name'],'address'=>$partner['address'],'latitude'=>(float)$partner['latitude'],'longitude'=>(float)$partner['longitude'],'logo_url'=>'/pabili/partner/media.php?id='.$partner['logo_token'],'account_status'=>$partner['status'],'online_status'=>'offline','store_status'=>'closed','ordering_status'=>'unavailable','is_open'=>false,'app_online'=>false,'operating_label'=>'Pabili Partner · '.ucfirst($partner['status'])];
    }
    return $items;
}
