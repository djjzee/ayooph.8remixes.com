<?php
declare(strict_types=1);

require_once __DIR__.'/_smart_pabili.php';
require_once __DIR__.'/_rider_eligibility.php';
require_once __DIR__.'/_phase2_delivery.php';
require_once __DIR__.'/_phase5_cod.php';
require_once __DIR__.'/_shared_trip.php';
require_once __DIR__.'/_booking_cleanup.php';
require_once __DIR__.'/_record_visibility.php';

/** Smart Dispatch is intentionally inert until the additive migration exists. */
function ayooSmartDispatchReady(PDO $pdo): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $q=$pdo->query("SHOW TABLES LIKE 'ayoo_dispatch_offers'");
        $ready=(bool)$q->fetchColumn();
    } catch (Throwable $ignored) { $ready=false; }
    return $ready;
}

function ayooSmartDispatchSettings(PDO $pdo): array {
    $defaults=[
        'enabled'=>true,'back_to_back_enabled'=>true,'max_pickup_eta_minutes'=>20,
        'max_pickup_radius_km'=>15.0,'manual_offer_timeout_seconds'=>15,
        'back_to_back_trigger_minutes'=>3,'max_queued_bookings'=>1,
        'bicycle_pickup_km'=>1.0,'bicycle_delivery_km'=>3.0,'bicycle_total_km'=>4.0,
        'cross_service_enabled'=>true,'weight_eta'=>40.0,'weight_rating'=>20.0,
        'weight_auto_accept'=>15.0,'weight_performance'=>15.0,'weight_fairness'=>10.0,
    ];
    if (!ayooSmartDispatchReady($pdo)) return $defaults;
    $q=$pdo->query("SELECT setting_key,setting_value FROM system_settings WHERE setting_key LIKE 'smart_dispatch_%'");
    $raw=[]; foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$raw[substr((string)$r['setting_key'],15)]=(string)$r['setting_value'];
    $bool=static fn(string $k,bool $d):bool=>isset($raw[$k])?in_array(strtolower($raw[$k]),['1','true','yes','on'],true):$d;
    $num=static fn(string $k,float $d):float=>isset($raw[$k])&&is_numeric($raw[$k])?(float)$raw[$k]:$d;
    $s=$defaults;
    foreach(['enabled','back_to_back_enabled','cross_service_enabled'] as $k)$s[$k]=$bool($k,$defaults[$k]);
    foreach(['max_pickup_eta_minutes','max_pickup_radius_km','manual_offer_timeout_seconds','back_to_back_trigger_minutes','max_queued_bookings','weight_eta','weight_rating','weight_auto_accept','weight_performance','weight_fairness'] as $k)$s[$k]=$num($k,$defaults[$k]);
    foreach(['bicycle_pickup_km','bicycle_delivery_km','bicycle_total_km'] as $key)$s[$key]=max(0.1,min(20.0,$num($key,$defaults[$key])));
    $s['manual_offer_timeout_seconds']=(int)max(5,min(120,$s['manual_offer_timeout_seconds']));
    $s['back_to_back_trigger_minutes']=(int)max(1,min(15,$s['back_to_back_trigger_minutes']));
    $s['max_queued_bookings']=(int)max(0,min(1,$s['max_queued_bookings']));
    $total=$s['weight_eta']+$s['weight_rating']+$s['weight_auto_accept']+$s['weight_performance']+$s['weight_fairness'];
    if(abs($total-100.0)>0.001)throw new RuntimeException('Smart Dispatch weights must total exactly 100%.');
    return $s;
}

function ayooSmartDispatchLongDistanceThreshold(PDO $pdo):float {
    try{$q=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='rider_pricing_long_distance_km' LIMIT 1");$q->execute();$v=$q->fetchColumn();if($v!==false&&is_numeric($v))return max(1.0,min(50.0,(float)$v));}catch(Throwable $ignored){}
    return 30.0;
}

function ayooSmartDispatchLog(PDO $pdo,string $service,int $id,?int $riderId,string $event,string $reason,array $extra=[]):void {
    if(!ayooSmartDispatchReady($pdo))return;
    $pdo->prepare('INSERT INTO ayoo_dispatch_logs(service,service_id,rider_id,offer_id,event_type,candidate_score,score_breakdown_json,pickup_eta_seconds,assignment_mode,assignment_state,eligibility_result,reason) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$service,$id,$riderId,$extra['offer_id']??null,$event,$extra['score']??null,isset($extra['breakdown'])?json_encode($extra['breakdown'],JSON_THROW_ON_ERROR):null,$extra['pickup_eta_seconds']??null,$extra['mode']??null,$extra['target_state']??null,$extra['eligibility']??null,substr($reason,0,500)]);
}

function ayooSmartDispatchBooking(PDO $pdo,string $service,int $id):?array {
    if(ayooRecordIsDeleted($pdo,$service,$id))return null;
    if($service==='order'){
        $q=$pdo->prepare("SELECT 'order' service,o.id,o.order_no reference_no,o.status,o.rider_id,o.payment_method,o.payment_status,o.total,'Food delivery' service_label,v.business_name pickup_name,v.address pickup_address,v.latitude pickup_latitude,v.longitude pickup_longitude,c.name dropoff_name,o.delivery_address dropoff_address,o.delivery_latitude,o.delivery_longitude,o.distance_km pickup_to_dropoff_km,o.rider_earning,o.created_at FROM orders o JOIN vendors v ON v.id=o.vendor_id JOIN users c ON c.id=o.customer_id WHERE o.id=? AND o.fulfillment_method='delivery'");
    }elseif($service==='pabili'){
        $q=$pdo->prepare("SELECT 'pabili' service,p.id,p.request_no reference_no,p.status,p.rider_id,p.payment_method,p.payment_status,p.total,'Pabili delivery' service_label,p.buy_from pickup_name,p.buy_from pickup_address,p.pickup_latitude,p.pickup_longitude,c.name dropoff_name,p.delivery_address dropoff_address,p.delivery_latitude,p.delivery_longitude,p.distance_km pickup_to_dropoff_km,p.rider_earning,p.created_at FROM pabili_requests p JOIN users c ON c.id=p.customer_id WHERE p.id=?");
    }elseif($service==='pharmacy'){
        $q=$pdo->prepare("SELECT 'pharmacy' service,p.id,p.request_no reference_no,p.status,p.rider_id,p.payment_method,p.payment_status,p.total,'Pharmacy delivery' service_label,v.business_name pickup_name,v.address pickup_address,v.latitude pickup_latitude,v.longitude pickup_longitude,c.name dropoff_name,p.delivery_address dropoff_address,p.delivery_latitude,p.delivery_longitude,p.distance_km pickup_to_dropoff_km,p.rider_earning,p.created_at FROM pharmacy_requests p JOIN vendors v ON v.id=p.vendor_id JOIN users c ON c.id=p.customer_id WHERE p.id=?");
    }else return null;
    $q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);if($r&&$service==='order'&&ayooSpIsOrder($pdo,$id)){$r['service_label']='SHOP & DELIVER';$r['fulfillment_mode']='smart_pabili';}if($r){require_once __DIR__.'/_store_organizer_dispatch.php';$r=ayooSoOverlayBooking($pdo,$r);}return $r?:null;
}

function ayooSmartDispatchWaiting(array $b):bool {
    return $b['rider_id']===null && (($b['service']==='order'&&$b['status']==='ready_for_pickup')||($b['service']==='pabili'&&$b['status']==='pending')||($b['service']==='pharmacy'&&$b['status']==='ready_for_rider'));
}

function ayooSmartDispatchWaitingBookings(PDO $pdo,int $limit=12):array {
    $limit=max(1,min(40,$limit));
    $visibleOrder=ayooTrashPredicate($pdo,'order','o');
    $visiblePabili=ayooTrashPredicate($pdo,'pabili','p');
    $visiblePharmacy=ayooTrashPredicate($pdo,'pharmacy','pr');
    $sql="SELECT * FROM (
      SELECT 'order' service,o.id,o.created_at FROM orders o WHERE {$visibleOrder} AND o.status='ready_for_pickup' AND o.rider_id IS NULL AND o.fulfillment_method='delivery' AND (o.fulfillment_release_at IS NULL OR o.fulfillment_release_at<=UTC_TIMESTAMP())
      UNION ALL SELECT 'pabili',p.id,p.created_at FROM pabili_requests p WHERE {$visiblePabili} AND p.status='pending' AND p.rider_id IS NULL
      UNION ALL SELECT 'pharmacy',pr.id,pr.created_at FROM pharmacy_requests pr WHERE {$visiblePharmacy} AND pr.status='ready_for_rider' AND pr.rider_id IS NULL
    ) x
    WHERE NOT EXISTS(SELECT 1 FROM ayoo_dispatch_offers f WHERE f.service=x.service AND f.service_id=x.id AND f.state='offered' AND f.expires_at_utc>UTC_TIMESTAMP(6))
      AND NOT EXISTS(SELECT 1 FROM ayoo_dispatch_assignments a WHERE a.service=x.service AND a.service_id=x.id AND a.state IN('active','queued','completed'))
    ORDER BY COALESCE((SELECT MAX(l.id) FROM ayoo_dispatch_logs l WHERE l.service=x.service AND l.service_id=x.id),0),x.created_at,x.id LIMIT {$limit}";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function ayooSmartDispatchActiveJob(PDO $pdo,int $riderId):?array {
    $visibleOrder=ayooTrashPredicate($pdo,'order','o');
    $visiblePabili=ayooTrashPredicate($pdo,'pabili','p');
    $visiblePharmacy=ayooTrashPredicate($pdo,'pharmacy','pr');
    $q=$pdo->prepare("SELECT * FROM (
      SELECT 'order' service,o.id,o.status,o.delivery_latitude,o.delivery_longitude,o.updated_at FROM orders o WHERE {$visibleOrder} AND o.rider_id=? AND o.status IN('rider_assigned','picked_up','on_the_way')
      UNION ALL SELECT 'pabili',p.id,p.status,p.delivery_latitude,p.delivery_longitude,p.updated_at FROM pabili_requests p WHERE {$visiblePabili} AND p.rider_id=? AND p.status IN('rider_assigned','arrived_at_shop','purchased','on_the_way')
      UNION ALL SELECT 'pharmacy',pr.id,pr.status,pr.delivery_latitude,pr.delivery_longitude,pr.updated_at FROM pharmacy_requests pr WHERE {$visiblePharmacy} AND pr.rider_id=? AND pr.status IN('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way')
    ) a ORDER BY updated_at DESC LIMIT 1");$q->execute([$riderId,$riderId,$riderId]);$r=$q->fetch(PDO::FETCH_ASSOC);return $r?:null;
}

function ayooSmartDispatchHasQueue(PDO $pdo,int $riderId):bool {
    $deletedFilter=ayooTrashTableReady($pdo)?" AND NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type=a.service AND dd.entity_id=a.service_id)":'';
    $q=$pdo->prepare("SELECT 1 FROM ayoo_dispatch_assignments a WHERE a.rider_id=? AND a.state='queued'{$deletedFilter} LIMIT 1");$q->execute([$riderId]);return (bool)$q->fetchColumn();
}

function ayooSmartDispatchCleanupDeleted(PDO $pdo):void {
    if(!ayooSmartDispatchReady($pdo)||!ayooTrashTableReady($pdo))return;
    $pdo->exec("UPDATE ayoo_dispatch_offers offer_row JOIN deleted_data dd ON dd.entity_type=offer_row.service AND dd.entity_id=offer_row.service_id SET offer_row.state='invalidated',offer_row.responded_at_utc=COALESCE(offer_row.responded_at_utc,UTC_TIMESTAMP(6)) WHERE offer_row.state='offered'");
    $pdo->exec("UPDATE ayoo_dispatch_assignments assignment_row JOIN deleted_data dd ON dd.entity_type=assignment_row.service AND dd.entity_id=assignment_row.service_id SET assignment_row.state='cancelled',assignment_row.finished_at_utc=COALESCE(assignment_row.finished_at_utc,UTC_TIMESTAMP(6)) WHERE assignment_row.state IN('active','queued')");
}

function ayooSmartDispatchHaversine(float $a,float $b,float $c,float $d):float {
    $x=deg2rad($c-$a);$y=deg2rad($d-$b);$h=sin($x/2)**2+cos(deg2rad($a))*cos(deg2rad($c))*sin($y/2)**2;
    return 6371.0088*2*atan2(sqrt($h),sqrt(max(0.0,1-$h)));
}

/** Completion score uses only completed jobs and rider-attributable cancel/decline events. */
function ayooSmartDispatchPerformance(PDO $pdo,int $riderId):float {
    $q=$pdo->prepare("SELECT
      (SELECT COUNT(*) FROM orders WHERE rider_id=? AND status='delivered')+
      (SELECT COUNT(*) FROM pabili_requests WHERE rider_id=? AND status='delivered')+
      (SELECT COUNT(*) FROM pharmacy_requests WHERE rider_id=? AND status='delivered') completed,
      (SELECT COUNT(*) FROM rider_job_events WHERE rider_id=? AND event_type IN('cancelled','declined'))+
      (SELECT COUNT(*) FROM rider_pabili_job_events WHERE rider_id=? AND event_type IN('cancelled','declined'))+
      (SELECT COUNT(*) FROM rider_pharmacy_job_events WHERE rider_id=? AND event_type IN('cancelled','declined')) rider_failures");
    $q->execute([$riderId,$riderId,$riderId,$riderId,$riderId,$riderId]);$r=$q->fetch(PDO::FETCH_ASSOC)?:[];
    $good=(int)($r['completed']??0);$bad=(int)($r['rider_failures']??0);
    return round(100.0*($good+9)/($good+$bad+10),3); // Bayesian 90% provisional baseline.
}

function ayooSmartDispatchFairness(array $rider):float {
    $since=$rider['dispatch_available_since']??$rider['updated_at']??null;
    $seconds=$since?max(0,time()-(int)strtotime((string)$since)):0;
    return round(min(100.0,$seconds/72.0),3); // full credit after two continuous hours.
}

function ayooSmartDispatchRating(PDO $pdo,int $riderId):float {
    $q=$pdo->prepare('SELECT COALESCE(SUM(rv.rating),0) rating_sum,COUNT(*) review_count FROM order_reviews rv JOIN orders o ON o.id=rv.order_id WHERE o.rider_id=?');
    $q->execute([$riderId]);$r=$q->fetch(PDO::FETCH_ASSOC)?:[];$count=(int)($r['review_count']??0);
    // Five provisional 4.5-star observations prevent a single early review from dominating;
    // their influence fades naturally as verified customer reviews accumulate.
    $stars=((float)($r['rating_sum']??0)+22.5)/($count+5);
    return round(max(0.0,min(100.0,$stars/5.0*100.0)),3);
}

require_once __DIR__.'/_smart_dispatch_reconciliation.php';

/** Active vehicle coverage is independent of pricing and never changes an accepted fare. */
function ayooMasterVehicleCoverage(PDO $pdo, ?int $cityId=null):?array {
    require_once __DIR__.'/_pricing.php';
    $all=ayooSettings($pdo);
    $prefix=$cityId&&($all['master_city_'.$cityId.'_vehicle_enabled']??'0')==='1'?'master_city_'.$cityId.'_vehicle_':'master_global_vehicle_';
    if(($all[$prefix.'enabled']??'0')!=='1')return null;
    $out=[];
    foreach(['bicycle','motorcycle'] as $type)foreach(['pickup','delivery','total'] as $leg){
        $key=$type.'_'.$leg.'_km';$value=$all[$prefix.$key]??null;
        if(!is_numeric($value)||!is_finite((float)$value)||(float)$value<0.5||(float)$value>50)throw new RuntimeException('Vehicle coverage settings are invalid. Contact AYOO Support.');
        $out[$key]=(float)$value;
    }
    foreach(['bicycle','motorcycle'] as $type)if($out[$type.'_total_km']<max($out[$type.'_pickup_km'],$out[$type.'_delivery_km']))throw new RuntimeException('Vehicle total distance must cover each individual distance limit.');
    return $out;
}
function ayooMasterVehicleCoverageForBooking(PDO $pdo,array $booking):?array {
    if(($booking['service']??'')!=='order')return null;
    require_once __DIR__.'/_pricing.php';
    $cityId=null;
    foreach(ayooSettings($pdo) as $key=>$value){
        if($value==='1'&&preg_match('/^master_city_[1-9][0-9]*_vehicle_enabled$/D',(string)$key)){
            if(isset($booking['pickup_latitude'],$booking['pickup_longitude'])&&ayooPhase2Coords((float)$booking['pickup_latitude'],(float)$booking['pickup_longitude'])){
                require_once __DIR__.'/_service_area.php';
                $city=ayooFindServiceCityByPoint($pdo,(float)$booking['pickup_latitude'],(float)$booking['pickup_longitude'],null,true);
                $cityId=$city?(int)$city['id']:null;
            }break;
        }
    }
    return ayooMasterVehicleCoverage($pdo,$cityId);
}
function ayooMasterVehicleType(array $rider):?string {
    $type=strtolower(trim((string)($rider['vehicle_type']??'')));
    return in_array($type,['bicycle','motorcycle'],true)?$type:null;
}
function ayooMasterVehicleLimits(?array $coverage,array $rider):?array {
    $type=ayooMasterVehicleType($rider);
    if($coverage===null||$type===null)return null;
    return ['pickup_km'=>$coverage[$type.'_pickup_km'],'delivery_km'=>$coverage[$type.'_delivery_km'],'total_km'=>$coverage[$type.'_total_km']];
}
function ayooMasterVehicleDistanceAllowed(array $limits,int $pickup,int $delivery):bool {
    return $pickup>=0&&$delivery>=0&&$pickup<=1000*$limits['pickup_km']&&$delivery<=1000*$limits['delivery_km']&&$pickup+$delivery<=1000*$limits['total_km'];
}
/** SQL prefilter must include every active profile; exact road limits apply later. */
function ayooMasterVehicleBoardRadius(PDO $pdo,string $service,array $rider):float {
    $legacy=ayooIsBicycleRider($rider)?min(5.0,ayooSmartDispatchSettings($pdo)['bicycle_pickup_km']):5.0;
    $type=ayooMasterVehicleType($rider);if($service!=='order'||$type===null)return $legacy;
    require_once __DIR__.'/_pricing.php';
    $all=ayooSettings($pdo);$max=$legacy;
    foreach($all as $key=>$value)if($value==='1'&&preg_match('/^master_(?:global|city_[1-9][0-9]*)_vehicle_enabled$/D',(string)$key)){
        $prefix=substr((string)$key,0,-strlen('enabled'));
        $v=$all[$prefix.$type.'_pickup_km']??null;
        if(is_numeric($v))$max=max($max,min(50.0,(float)$v));
    }
    return $max;
}
function ayooMasterVehicleRouteCheck(array $booking,array $rider,array $limits,?array $pickupRoute=null):array {
    if(ayooIsBicycleRider($rider)){
        return ayooBicycleRouteCheck($booking,$rider,['bicycle_pickup_km'=>$limits['pickup_km'],'bicycle_delivery_km'=>$limits['delivery_km'],'bicycle_total_km'=>$limits['total_km']]);
    }
    $route=$pickupRoute??ayooPhase2Route((float)$rider['current_latitude'],(float)$rider['current_longitude'],(float)$booking['pickup_latitude'],(float)$booking['pickup_longitude']);
    $drop=ayooPhase2Route((float)$booking['pickup_latitude'],(float)$booking['pickup_longitude'],(float)$booking['delivery_latitude'],(float)$booking['delivery_longitude']);
    if(!ayooMasterVehicleDistanceAllowed($limits,(int)$route['distance_meters'],(int)$drop['distance_meters']))throw new RuntimeException('Booking exceeds your vehicle pickup, delivery or total road-distance limit.');
    return $route;
}

function ayooIsBicycleRider(array $rider):bool {return strtolower(trim((string)($rider['vehicle_type']??'')))==='bicycle';}
function ayooBicycleDistanceAllowed(array $s,int $pickup,int $delivery):bool {
    return $pickup>=0&&$delivery>=0&&$pickup<=1000*($s['bicycle_pickup_km']??1.0)&&$delivery<=1000*($s['bicycle_delivery_km']??3.0)&&$pickup+$delivery<=1000*($s['bicycle_total_km']??4.0);
}
/** Bicycle-only routing shares the existing quota/cache, never motorcycle routes. */
function ayooBicycleRouteCheck(array $booking,array $rider,array $s):?array {
    if(!ayooIsBicycleRider($rider))return null;
    if(!in_array($booking['service']??'',['order','pabili','pharmacy'],true))throw new RuntimeException('Bicycle delivery service is not supported.');
    foreach(['pickup_latitude','pickup_longitude','delivery_latitude','delivery_longitude'] as $key)if(!isset($booking[$key])||!is_numeric($booking[$key]))throw new RuntimeException('Bicycle route unavailable.');
    $a=(float)$rider['current_latitude'];$b=(float)$rider['current_longitude'];$x=(float)$booking['pickup_latitude'];$y=(float)$booking['pickup_longitude'];$z=(float)$booking['delivery_latitude'];$t=(float)$booking['delivery_longitude'];
    if(!ayooBicycleDistanceAllowed($s,(int)floor(1000*ayooSmartDispatchHaversine($a,$b,$x,$y)),(int)floor(1000*ayooSmartDispatchHaversine($x,$y,$z,$t))))throw new RuntimeException('Delivery exceeds bicycle distance limits.');
    require_once __DIR__.'/_free_routing.php';
    // Warm the stable store-to-customer route first. The shared rate limiter
    // may defer the moving rider pickup route until the next dispatch tick.
    $drop=($x===$z&&$y===$t)?['distance_meters'=>0,'duration_seconds'=>0,'source'=>'same_dropoff_point']:ayooFreeRoadRoute($x,$y,$z,$t,false,'bicycle');
    if($drop['distance_meters']>1000*($s['bicycle_delivery_km']??3.0))throw new RuntimeException('Delivery exceeds bicycle distance limit.');
    $pickup=($a===$x&&$b===$y)?['distance_meters'=>0,'duration_seconds'=>0,'source'=>'same_pickup_point']:ayooFreeRoadRoute($a,$b,$x,$y,false,'bicycle');
    if($pickup['distance_meters']>1000*($s['bicycle_pickup_km']??1.0))throw new RuntimeException('Pickup exceeds bicycle distance limit.');
    if(!ayooBicycleDistanceAllowed($s,(int)$pickup['distance_meters'],(int)$drop['distance_meters']))throw new RuntimeException('Delivery exceeds bicycle distance limits.');
    return $pickup;
}
function ayooSmartDispatchCandidate(PDO $pdo,array $booking,array $rider,array $s,?array $branchPreflight=null):array {
    require_once __DIR__.'/_pabili_catalog.php';
    require_once __DIR__.'/_store_organizer_dispatch.php';
    $rid=(int)$rider['rider_id'];
    $organizer=$branchPreflight??ayooSoOrderContext($pdo,$booking);
    $vehicleLimits=ayooMasterVehicleLimits(ayooMasterVehicleCoverageForBooking($pdo,$booking),$rider);
    if($vehicleLimits){
        $s['max_pickup_radius_km']=$vehicleLimits['pickup_km'];
        if(ayooIsBicycleRider($rider))foreach(['pickup','delivery','total'] as $leg)$s['bicycle_'.$leg.'_km']=$vehicleLimits[$leg.'_km'];
    }
    if($organizer)ayooSoRiderPolicy($pdo,$organizer,$booking,$rid,$branchPreflight!==null);
    if(ayooLifecycleTable($pdo,'ayoo_rider_online_sessions')){$session=$pdo->prepare('SELECT (t.id IS NOT NULL AND t.expires_at>NOW()) valid_session FROM ayoo_rider_online_sessions s JOIN riders r ON r.id=s.rider_id LEFT JOIN api_tokens t ON t.id=s.token_id AND t.user_id=r.user_id WHERE s.rider_id=?');$session->execute([$rid]);$valid=$session->fetchColumn();if($valid!==false&&!(bool)$valid)throw new RuntimeException('Your online session expired. Go online again to receive jobs.');}
    if(ayooCodCreditMode($pdo)&&!$organizer&&!$vehicleLimits){
        $km=ayooSmartDispatchHaversine((float)$rider['current_latitude'],(float)$rider['current_longitude'],(float)$booking['pickup_latitude'],(float)$booking['pickup_longitude']);
        if($km>5.000000001)throw new RuntimeException('This pickup is outside your 5 km nearby jobs radius.');
        $s['max_pickup_radius_km']=5.0;
    }
    if(ayooSpOperationalReady($pdo)
       && ayooSmartDispatchHasShoppingRisk($pdo,$rid,(string)($booking['service']??''),(int)($booking['id']??0)))
        throw new RuntimeException('shopping_funds_or_cod_reconciliation_pending');
    if($branchPreflight===null)ayooSpDispatchEligible($pdo,$booking,$rid);$status=(string)$rider['online_status'];
    if(!in_array($status,['online','busy'],true))throw new RuntimeException('rider_offline');
    $elig=ayooRiderEligibility($pdo,$rider,false);if(!$elig['eligible'])throw new RuntimeException((string)$elig['reason']);
    if((string)$rider['account_status']!=='active'||(string)$rider['application_status']!=='approved')throw new RuntimeException('account_not_approved');
    if(trim((string)($rider['vehicle_type']??''))==='')throw new RuntimeException('vehicle_not_verified');
    if(!ayooPhase2Coords((float)$booking['pickup_latitude'],(float)$booking['pickup_longitude']))throw new RuntimeException('pickup_coordinates_invalid');
    $active=ayooSmartDispatchActiveJob($pdo,$rid);$target='active';$originLat=(float)$rider['current_latitude'];$originLng=(float)$rider['current_longitude'];$remaining=0;
    if(ayooIsBicycleRider($rider)&&($active||ayooSmartDispatchHasQueue($pdo,$rid)))throw new RuntimeException('Bicycle riders can accept one delivery at a time.');
    $sharedPlan=null;
    if(ayooSharedReady($pdo)&&ayooSharedWorkCount($pdo,$rid,$booking)>=2)throw new RuntimeException('Maximum two bookings, including queued, merged or offered work.');
    if($active&&ayooSharedReady($pdo)){
        $cooldown=$pdo->prepare("SELECT 1 FROM ayoo_shared_trips WHERE rider_id=? AND order_a=? AND order_b=? AND state='released' LIMIT 1");$cooldown->execute([$rid,(int)$active['id'],(int)$booking['id']]);if($active['service']==='order'&&$booking['service']==='order'&&$cooldown->fetchColumn())throw new RuntimeException('This additional booking was released to protect your current delivery.');
        try{$sharedPlan=ayooSharedCandidate($pdo,$booking,$rider,$active);}catch(RuntimeException $sharedError){if($sharedError instanceof PDOException)throw $sharedError;}
    }
    if($active&&$active['service']==='order'&&ayooSpIsOrder($pdo,(int)$active['id']))throw new RuntimeException('shopping_order_prevents_queue_overlap');
    if($active&&!$sharedPlan){
        if(!$s['back_to_back_enabled']||$s['max_queued_bookings']!==1||ayooSmartDispatchHasQueue($pdo,$rid))throw new RuntimeException('active_or_queue_conflict');
        if($active['status']!=='on_the_way')throw new RuntimeException('not_approaching_dropoff');
        if(!$s['cross_service_enabled']&&$active['service']!==$booking['service'])throw new RuntimeException('cross_service_disabled');
        $toDrop=ayooPhase2Route($originLat,$originLng,(float)$active['delivery_latitude'],(float)$active['delivery_longitude']);
        if($toDrop['duration_seconds']===null||$toDrop['duration_seconds']>$s['back_to_back_trigger_minutes']*60)throw new RuntimeException('outside_back_to_back_trigger');
        $remaining=(int)$toDrop['duration_seconds'];$originLat=(float)$active['delivery_latitude'];$originLng=(float)$active['delivery_longitude'];$target='queued';
    }
    $straight=ayooSmartDispatchHaversine($originLat,$originLng,(float)$booking['pickup_latitude'],(float)$booking['pickup_longitude']);
    if($straight>$s['max_pickup_radius_km'])throw new RuntimeException('outside_pickup_radius');
    $codAmount=(string)$booking['payment_method']!=='cod'?0:($booking['service']==='order'?ayooCodBookingAmount($pdo,$booking):ayooCodNetExposure($pdo,(string)$booking['service'],(int)$booking['id'],$booking['total']));
    $vehicleFare=ayooVehicleBookingFare($pdo,$booking,$rider);
    $codAmount=ayooVehicleBookingCodRequirement($codAmount,$booking,$vehicleFare);
    if((string)$booking['payment_method']==='cod'||(ayooCodCreditMode($pdo)&&ayooP5Money($codAmount)>0&&$booking['service']==='order')){
        if(ayooP5Enabled())ayooP5CheckOffer($pdo,$rid,$codAmount);
        else{
            $raw=[];$sq=$pdo->query("SELECT setting_key,setting_value FROM system_settings WHERE setting_key IN('rider_cod_limit','require_verified_rider_cod','block_over_limit_cod','block_overdue_cod','remittance_deadline_hours')");foreach($sq->fetchAll(PDO::FETCH_ASSOC) as $v)$raw[$v['setting_key']]=$v['setting_value'];
            ayooPhase2CodCheck($pdo,array_merge(['rider_cod_limit'=>'2000','require_verified_rider_cod'=>'1','block_over_limit_cod'=>'1','block_overdue_cod'=>'1','remittance_deadline_hours'=>'24'],$raw),$rider,$booking);
        }
    }
    $route=ayooIsBicycleRider($rider)?ayooBicycleRouteCheck($booking,$rider,$s):ayooPhase2Route($originLat,$originLng,(float)$booking['pickup_latitude'],(float)$booking['pickup_longitude']);
    $shoppingPickup=($branchPreflight['model']??'')==='smart_pabili'||($booking['service']==='order'&&(int)$booking['id']>0&&ayooSpIsOrder($pdo,(int)$booking['id']));
    if(!$vehicleLimits&&$shoppingPickup&&(int)$route['distance_meters']>3000)throw new RuntimeException('Pabili pickup is outside the 3 km road-distance radius.');
    if($sharedPlan){$route['distance_meters']=$sharedPlan['pickup_meters'];$route['duration_seconds']=$sharedPlan['pickup_seconds'];}
    if($vehicleLimits&&!ayooIsBicycleRider($rider))ayooMasterVehicleRouteCheck($booking,$rider,$vehicleLimits,$route);
    ayooPcDispatchLimit($pdo,$booking,$rider,$route);
    ayooSoDispatchLimit($pdo,$booking,$route,$branchPreflight);
    if($vehicleFare!==null)$vehicleFare=ayooVehicleBookingFare($pdo,$booking,$rider,(int)$route['distance_meters']);
    $eta=$remaining+(int)($route['duration_seconds']??PHP_INT_MAX);
    if($eta>$s['max_pickup_eta_minutes']*60)throw new RuntimeException('outside_pickup_eta');
    $etaScore=max(0.0,100.0*(1-$eta/($s['max_pickup_eta_minutes']*60)));
    $ratingScore=ayooSmartDispatchRating($pdo,$rid);
    $auto=(int)$rider['auto_accept_enabled']===1?100.0:0.0;$performance=ayooSmartDispatchPerformance($pdo,$rid);$fairness=ayooSmartDispatchFairness($rider);
    $parts=['pickup_eta'=>round($etaScore,3),'rating'=>$ratingScore,'auto_accept'=>$auto,'performance'=>$performance,'fairness'=>$fairness];
    $score=$etaScore*$s['weight_eta']/100+$ratingScore*$s['weight_rating']/100+$auto*$s['weight_auto_accept']/100+$performance*$s['weight_performance']/100+$fairness*$s['weight_fairness']/100;
    $longDistance=(float)($booking['pickup_to_dropoff_km']??0)>ayooSmartDispatchLongDistanceThreshold($pdo);
    return ['rider_id'=>$rid,'user_id'=>(int)$rider['user_id'],'score'=>round($score,3),'breakdown'=>$parts,'pickup_eta_seconds'=>$eta,'pickup_distance_meters'=>(int)$route['distance_meters'],'route_source'=>$route['source'],'target_state'=>$target,'mode'=>($sharedPlan||$longDistance)?'manual':($auto>0?'auto':'manual'),'active'=>$active,'shared_plan'=>$sharedPlan,'long_distance'=>$longDistance,'vehicle_fare_cents'=>$vehicleFare];
}

/** Existing offer history is the durable, rider-scoped Ignore record. */
function ayooSmartDispatchIgnored(PDO $pdo,string $service,int $id,int $riderId,bool $locked=false):bool {
    $q=$pdo->prepare("SELECT id FROM ayoo_dispatch_offers WHERE service=? AND service_id=? AND rider_id=? AND state='declined' LIMIT 1".($locked?' FOR UPDATE':''));
    $q->execute([$service,$id,$riderId]);return (bool)$q->fetchColumn();
}

function ayooSmartDispatchIgnore(PDO $pdo,int $riderId,int $offerId):void {
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        // Same lock order as assignment: rider first, then offer/source.
        $q=$pdo->prepare('SELECT id FROM riders WHERE id=? FOR UPDATE');$q->execute([$riderId]);
        if(!$q->fetchColumn())throw new RuntimeException('Rider is unavailable.');
        $q=$pdo->prepare('SELECT * FROM ayoo_dispatch_offers WHERE id=? AND rider_id=? FOR UPDATE');$q->execute([$offerId,$riderId]);$o=$q->fetch(PDO::FETCH_ASSOC);
        if(!$o)throw new RuntimeException('Offer is unavailable.');
        if($o['state']!=='declined'){
            if(!in_array($o['state'],['offered','expired','invalidated'],true))throw new RuntimeException('Offer is no longer active.');
            $b=ayooSmartDispatchBooking($pdo,$o['service'],(int)$o['service_id']);
            if(!$b)throw new RuntimeException('Booking is no longer available.');
            $source=ayooSmartDispatchSourceLock($pdo,$b);
            if(!$source||!ayooSmartDispatchWaiting(array_merge($b,$source)))throw new RuntimeException('Booking is no longer available.');
            $pdo->prepare("UPDATE ayoo_dispatch_offers SET state='declined',responded_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$offerId]);
            ayooSmartDispatchLog($pdo,$o['service'],(int)$o['service_id'],$riderId,'offer_declined','Rider ignored Home notifications; booking remains in Jobs.',['offer_id'=>$offerId]);
        }
        // Retire any stale duplicate offer without removing the Ignore record.
        $pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE service=? AND service_id=? AND rider_id=? AND state='offered'")->execute([$o['service'],$o['service_id'],$riderId]);
        if($own)$pdo->commit();
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function ayooSmartDispatchRank(PDO $pdo,array $booking,array $s):array {
    // Explicit Ignore is permanent for this rider + service + booking. Only
    // timeouts/invalidations take another turn in later dispatch rounds.
    $attemptQ=$pdo->prepare("SELECT rider_id,COUNT(*) attempt_count,MAX(state='declined') ignored FROM ayoo_dispatch_offers WHERE service=? AND service_id=? AND state IN('declined','expired','invalidated') GROUP BY rider_id");
    $attemptQ->execute([$booking['service'],$booking['id']]);
    $attempts=[];$ignored=[];
    foreach($attemptQ->fetchAll(PDO::FETCH_ASSOC) as $row){$rid=(int)$row['rider_id'];$attempts[$rid]=(int)$row['attempt_count'];if($row['ignored'])$ignored[$rid]=true;}
    // Some legitimate legacy/seeded riders predate partner_applications. Their
    // active Rider account is the approval record, so do not silently remove
    // them from rotation. For newer riders, the latest application remains
    // authoritative (pending/rejected still cannot receive work).
    $shopping=$booking['service']==='order'&&ayooSpIsOrder($pdo,(int)$booking['id']);
    $nearby='';
    if($shopping){
        $lat=(float)$booking['pickup_latitude'];$lng=(float)$booking['pickup_longitude'];
        $coverage=ayooMasterVehicleCoverageForBooking($pdo,$booking);$radius=$coverage?max($coverage['bicycle_pickup_km'],$coverage['motorcycle_pickup_km']):3.0;
        $latSpan=($radius+0.01)/110.0;$lngSpan=$latSpan/max(0.01,cos(deg2rad($lat)));
        $nearby=sprintf(' AND r.current_latitude BETWEEN %.10F AND %.10F AND r.current_longitude BETWEEN %.10F AND %.10F',$lat-$latSpan,$lat+$latSpan,$lng-$lngSpan,$lng+$lngSpan);
    }
    $q=$pdo->query("SELECT r.id rider_id,r.user_id,r.vehicle_type,r.online_status,r.auto_accept_enabled,r.current_latitude,r.current_longitude,r.last_location_at,r.dispatch_available_since,r.updated_at,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds,u.status account_status,COALESCE((SELECT pa.status FROM partner_applications pa WHERE pa.user_id=r.user_id AND pa.partner_type='rider' ORDER BY pa.id DESC LIMIT 1),'approved') application_status FROM riders r JOIN users u ON u.id=r.user_id WHERE r.online_status IN('online','busy') AND u.status='active'".$nearby.' ORDER BY r.id'.($shopping?'':' LIMIT 80'));
    $rank=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $rid=(int)$r['rider_id'];
        if(isset($ignored[$rid]))continue;
        try{
            $candidate=ayooSmartDispatchCandidate($pdo,$booking,$r,$s);
            $candidate['dispatch_attempt_count']=$attempts[$rid]??0;
            $candidate['dispatch_round']=$candidate['dispatch_attempt_count']+1;
            $rank[]=$candidate;
        }
        catch(Throwable $e){ayooSmartDispatchLog($pdo,$booking['service'],(int)$booking['id'],$rid,'candidate_skipped',$e->getMessage(),['eligibility'=>$e->getMessage()]);}
    }
    if($booking['service']==='order'&&ayooSpIsOrder($pdo,(int)$booking['id'])){
        usort($rank,static fn($a,$b)=>(($a['dispatch_attempt_count']??0)<=>($b['dispatch_attempt_count']??0))?:($a['pickup_distance_meters']<=>$b['pickup_distance_meters'])?:($a['pickup_eta_seconds']<=>$b['pickup_eta_seconds'])?:($b['score']<=>$a['score']));return $rank;
    }
    return ayooSmartDispatchRoundRobinOrder($rank);
}

/** Order eligible riders into fair repeated passes without losing score priority. */
function ayooSmartDispatchRoundRobinOrder(array $candidates):array {
    usort($candidates,static fn($a,$b)=>(($a['dispatch_attempt_count']??0)<=>($b['dispatch_attempt_count']??0))?:($b['score']<=>$a['score'])?:($a['pickup_eta_seconds']<=>$b['pickup_eta_seconds'])?:($a['rider_id']<=>$b['rider_id']));
    return $candidates;
}

/** Immutable server-created cash COD fare; no rate lookup at acceptance. */
function ayooVehicleBookingFare(PDO $pdo,array $booking,array $rider,?int $pickupMeters=null):?int {
    if(($booking['service']??'')!=='order'||(int)($booking['id']??0)<1)return null;
    if(!ayooSpV3Ready($pdo))return null;
    $q=$pdo->prepare("SELECT o.financial_livemode,o.payment_method,s.prepaid_provider_reference,s.store_snapshot FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.id=?");
    $q->execute([(int)$booking['id']]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row||!ayooSpV3LiveCashCodOrder($row))return null;
    $snapshot=json_decode($row['store_snapshot'],true);
    $fare=$snapshot['vehicle_fare_v1']??null;
    if(!$fare)return null;
    $type=ayooMasterVehicleType($rider);
    $value=$type?$fare[$type.'_cents']??null:$fare['legacy_cents']??null;
    if(!is_int($value)||$value<0)throw new RuntimeException('Invalid recorded vehicle fare.');
    if($pickupMeters!==null){
        require_once __DIR__.'/_pricing.php';
        $value+=ayooMasterFundedBonus($fare,$value,$pickupMeters);
    }
    return $value;
}
function ayooVehicleBookingCodRequirement(mixed $current,array $booking,?int $fare):mixed {
    if($fare===null||($booking['payment_method']??'')!=='cod')return $current;
    // Prior to purchase the full retail liability remains reserved in the check.
    return max((float)$current,max(0,(float)$booking['total']-$fare/100));
}

function ayooSmartDispatchSourceLock(PDO $pdo,array $booking):?array {
    if(ayooRecordIsDeleted($pdo,(string)$booking['service'],(int)$booking['id']))return null;
    $table=$booking['service']==='order'?'orders':($booking['service']==='pabili'?'pabili_requests':'pharmacy_requests');
    $q=$pdo->prepare("SELECT id,status,rider_id,payment_method,payment_status,total FROM {$table} WHERE id=? FOR UPDATE");$q->execute([(int)$booking['id']]);$r=$q->fetch(PDO::FETCH_ASSOC);return $r?:null;
}

function ayooSmartDispatchCommit(PDO $pdo,array $booking,array $candidate,?int $offerId=null,bool $riderConfirmed=false,bool $systemDispatch=false):array {
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        $rid=(int)$candidate['rider_id'];$r=$pdo->prepare("SELECT r.*,r.id rider_id,u.status account_status,COALESCE((SELECT pa.status FROM partner_applications pa WHERE pa.user_id=r.user_id AND pa.partner_type='rider' ORDER BY pa.id DESC LIMIT 1),'approved') application_status,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds FROM riders r JOIN users u ON u.id=r.user_id WHERE r.id=? FOR UPDATE");$r->execute([$rid]);$lockedR=$r->fetch(PDO::FETCH_ASSOC);if(!$lockedR)throw new RuntimeException('rider_missing');
        if(!$systemDispatch)ayooRiderSessionFence($pdo,$rid);
        if(ayooSharedReady($pdo)&&$booking['service']==='order'){$sourceLocks=$pdo->prepare("SELECT id FROM orders WHERE id=? OR (rider_id=? AND status IN('rider_assigned','picked_up','on_the_way')) ORDER BY id FOR UPDATE");$sourceLocks->execute([(int)$booking['id'],$rid]);$sourceLocks->fetchAll();}
        // A fresh explicit Jobs claim may accept an ignored booking. Automatic
        // assignment or a stale Home offer must respect the rider's Ignore.
        if(!($riderConfirmed&&$offerId===null)&&ayooSmartDispatchIgnored($pdo,$booking['service'],(int)$booking['id'],$rid,true))throw new RuntimeException('Booking was ignored. Open Jobs to accept it.');
        $s=ayooSmartDispatchSettings($pdo);$fresh=ayooSmartDispatchCandidate($pdo,$booking,$lockedR,$s);
        // A manual offer accepted through an older endpoint may supply the
        // locked offer id without the newer riderConfirmed argument. Treat the
        // rider-owned, live manual offer as authoritative confirmation. Auto
        // offers still require Auto Accept to remain enabled while locked.
        $manualOfferConfirmed=$riderConfirmed;
        if(!$manualOfferConfirmed&&$offerId!==null){
            $confirmation=$pdo->prepare("SELECT 1 FROM ayoo_dispatch_offers WHERE id=? AND rider_id=? AND service=? AND service_id=? AND assignment_mode='manual' AND state='offered' AND expires_at_utc>UTC_TIMESTAMP(6) LIMIT 1");
            $confirmation->execute([$offerId,$rid,$booking['service'],(int)$booking['id']]);
            $manualOfferConfirmed=(bool)$confirmation->fetchColumn();
        }
        if(!$manualOfferConfirmed&&$fresh['mode']!=='auto')throw new RuntimeException('manual_accept_required');
        if($fresh['target_state']!==$candidate['target_state'])throw new RuntimeException('assignment_state_changed');
        $source=ayooSmartDispatchSourceLock($pdo,$booking);if(!$source||!ayooSmartDispatchWaiting(array_merge($booking,$source)))throw new RuntimeException('booking_no_longer_available');
        $uid=(int)$lockedR['user_id'];
        $vehicleFare=ayooVehicleBookingFare($pdo,$booking,$lockedR,(int)$fresh['pickup_distance_meters']);
        if($vehicleFare!==null){
            if($offerId!==null){
                $oq=$pdo->prepare("SELECT score_breakdown_json FROM ayoo_dispatch_offers WHERE id=? AND rider_id=? AND service='order' AND service_id=? AND state='offered' AND expires_at_utc>UTC_TIMESTAMP(6) FOR UPDATE");
                $oq->execute([$offerId,$rid,(int)$booking['id']]);$offerJson=$oq->fetchColumn();
                $shown=$offerJson!==false?json_decode((string)$offerJson,true):null;
                if(!is_array($shown)||!isset($shown['offer_rider_earning'],$shown['pickup_distance_meters'])||!is_numeric($shown['pickup_distance_meters']))throw new RuntimeException('Booking earnings changed. Refresh the offer before accepting.');
                // Honor the server-recorded offer instead of recalculating promised
                // pay from GPS drift. Eligibility is still checked against fresh GPS.
                $offeredFare=ayooVehicleBookingFare($pdo,$booking,$lockedR,(int)$shown['pickup_distance_meters']);
                if($offeredFare===null||(int)round((float)$shown['offer_rider_earning']*100)!==$offeredFare)throw new RuntimeException('Booking earnings changed. Refresh the offer before accepting.');
                $vehicleFare=$offeredFare;
            }
            $pdo->prepare('UPDATE orders SET rider_earning=? WHERE id=? AND rider_id IS NULL')->execute([$vehicleFare/100,(int)$booking['id']]);
            $fresh['vehicle_fare_cents']=$vehicleFare;
        }
        if(ayooCodCreditMode($pdo)&&$booking['service']==='order'&&$fresh['target_state']==='queued'){
            $merged=$pdo->prepare("SELECT 1 FROM orders WHERE delivery_parent_order_id=? AND status='ready_for_pickup' AND rider_id IS NULL LIMIT 1");$merged->execute([(int)$booking['id']]);if($merged->fetchColumn())throw new RuntimeException('Accept grouped deliveries only after completing the current job.');
        }
        if($booking['service']==='order'&&ayooSpIsOrder($pdo,(int)$booking['id'])){
          $pdo->prepare("UPDATE ayoo_sp_orders SET updated_at_utc=UTC_TIMESTAMP(6),state='rider_assigned',version=version+1 WHERE order_id=?")->execute([(int)$booking['id']]);
          $pdo->prepare('UPDATE ayoo_sp_purchase_funding SET rider_id=? WHERE order_id=?')->execute([$rid,(int)$booking['id']]);
          require_once __DIR__.'/_customer_push.php';$sq=$pdo->prepare('SELECT customer_id FROM orders WHERE id=?');$sq->execute([(int)$booking['id']]);ayooPushEvent($pdo,(int)$sq->fetchColumn(),'sp:'.$booking['id'].':assigned:'.$rid,'ORDER_UPDATE','Shop & Deliver rider assigned','Your assigned rider is heading to the selected store.','order_updates',(int)$booking['id'],$rid);
        }
        $codObligationId=null;
        $shoppingOrder=$booking['service']==='order'&&ayooSpIsOrder($pdo,(int)$booking['id']);
        $sandboxShoppingCod=$shoppingOrder&&ayooSpSandboxCodOrder($pdo,(int)$booking['id']);
        if((string)$source['payment_method']==='cod'&&ayooP5Enabled()&&(!$shoppingOrder||$sandboxShoppingCod)){
            ayooP5Reserve($pdo,$booking['service'],(int)$booking['id'],$rid,$source['total'],$uid);
            $codQ=$pdo->prepare('SELECT id FROM ayoo_phase5_cod_obligations WHERE service=? AND service_id=? AND rider_id=?');$codQ->execute([$booking['service'],(int)$booking['id'],$rid]);$codObligationId=(int)($codQ->fetchColumn()?:0)?:null;
        }
        $table=$booking['service']==='order'?'orders':($booking['service']==='pabili'?'pabili_requests':'pharmacy_requests');
        $activeStatus='rider_assigned';
        if($fresh['target_state']==='active'){
            $u=$pdo->prepare("UPDATE {$table} SET rider_id=?,status=? WHERE id=? AND rider_id IS NULL AND status=?");$u->execute([$rid,$activeStatus,(int)$booking['id'],$source['status']]);
            if($u->rowCount()!==1)throw new RuntimeException('booking_claim_conflict');
            $pdo->prepare("UPDATE riders SET online_status='busy',dispatch_available_since=NULL WHERE id=?")->execute([$rid]);
        }else{
            $u=$pdo->prepare("UPDATE {$table} SET rider_id=? WHERE id=? AND rider_id IS NULL AND status=?");$u->execute([$rid,(int)$booking['id'],$source['status']]);
            if($u->rowCount()!==1)throw new RuntimeException('booking_queue_conflict');
        }
        $pdo->prepare('UPDATE riders SET dispatch_available_since=NULL WHERE id=?')->execute([$rid]);
        if(ayooCodCreditMode($pdo)&&$booking['service']==='order'&&$fresh['target_state']==='active'&&!ayooSpIsOrder($pdo,(int)$booking['id']))ayooDeliveryMergeAssignReadyChildren($pdo,(int)$booking['id'],$rid,$uid);
        if($vehicleFare===null&&$booking['service']==='order'&&ayooPhase2Enabled()){
            $financial=$pdo->prepare('SELECT rider_base_earning,pickup_distance_meters FROM ayoo_phase2_order_financials WHERE order_id=? FOR UPDATE');$financial->execute([(int)$booking['id']]);$f=$financial->fetch(PDO::FETCH_ASSOC);
            if($f&&$f['pickup_distance_meters']===null){$incentive=ayooPhase2PickupPay(ayooPhase2Settings($pdo),$fresh['pickup_distance_meters']);$earnings=number_format((ayooP3Money((string)$f['rider_base_earning'])+ayooP3Money((string)$incentive)+(ayooSpIsOrder($pdo,(int)$booking['id'])?ayooSpCents($source['tip_amount']??0):0))/100,2,'.','');$pdo->prepare('UPDATE orders SET rider_earning=? WHERE id=?')->execute([$earnings,(int)$booking['id']]);$pdo->prepare("INSERT INTO ayoo_phase2_operating_expenses(order_id,expense_type,amount) VALUES(?,'rider_pickup_distance',?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)")->execute([(int)$booking['id'],$incentive]);$pdo->prepare('UPDATE ayoo_phase2_order_financials SET pickup_distance_meters=?,pickup_eta_seconds=?,pickup_incentive=? WHERE order_id=? AND pickup_distance_meters IS NULL')->execute([$fresh['pickup_distance_meters'],$fresh['pickup_eta_seconds'],$incentive,(int)$booking['id']]);}
        }
        $pdo->prepare('INSERT INTO ayoo_dispatch_assignments(service,service_id,rider_id,state,previous_service,previous_service_id,pickup_eta_seconds,route_source,cod_obligation_id,activated_at_utc,assigned_at_utc,finished_at_utc) VALUES(?,?,?,?,?,?,?,?,?,IF(?=\'active\',UTC_TIMESTAMP(6),NULL),UTC_TIMESTAMP(6),NULL) ON DUPLICATE KEY UPDATE rider_id=VALUES(rider_id),state=VALUES(state),previous_service=VALUES(previous_service),previous_service_id=VALUES(previous_service_id),pickup_eta_seconds=VALUES(pickup_eta_seconds),route_source=VALUES(route_source),cod_obligation_id=VALUES(cod_obligation_id),activated_at_utc=VALUES(activated_at_utc),assigned_at_utc=VALUES(assigned_at_utc),finished_at_utc=NULL')
            ->execute([$booking['service'],(int)$booking['id'],$rid,$fresh['target_state'],$fresh['active']['service']??null,$fresh['active']['id']??null,$fresh['pickup_eta_seconds'],$fresh['route_source'],$codObligationId,$fresh['target_state']]);
        if($shoppingOrder&&ayooPabiliFlowReady($pdo)){ayooPabiliFlowEnsure($pdo,(int)$booking['id']);$pdo->prepare('UPDATE ayoo_pabili_order_flow SET searching_since_utc=NULL,assigned_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?')->execute([$booking['id']]);}
        if($booking['service']==='order'){
            $pdo->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,?,?,?)")->execute([(int)$booking['id'],$fresh['target_state']==='active'?'rider_assigned':'queued',$uid,$fresh['target_state']==='active'?'Assigned by Smart Dispatch.':'Reserved as the rider next delivery.']);
            $pdo->prepare("INSERT INTO rider_job_events(rider_id,order_id,event_type,reason) VALUES(?,?,'accepted',?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)")->execute([$rid,(int)$booking['id'],'Smart Dispatch '.$fresh['target_state']]);
        }elseif($booking['service']==='pabili'){
            $pdo->prepare("INSERT INTO pabili_status_history(pabili_id,status,actor_user_id,note) VALUES(?,?,?,?)")->execute([(int)$booking['id'],$fresh['target_state']==='active'?'rider_assigned':'queued',$uid,'Smart Dispatch '.$fresh['target_state'].'.']);
            $pdo->prepare("INSERT IGNORE INTO rider_pabili_job_events(rider_id,pabili_id,event_type,reason) VALUES(?,?,'accepted',?)")->execute([$rid,(int)$booking['id'],'Smart Dispatch '.$fresh['target_state']]);
        }else{
            $pdo->prepare("INSERT INTO pharmacy_request_history(pharmacy_request_id,status,actor_user_id,note) VALUES(?,?,?,?)")->execute([(int)$booking['id'],$fresh['target_state']==='active'?'rider_assigned':'queued',$uid,'Smart Dispatch '.$fresh['target_state'].'.']);
            $pdo->prepare("INSERT IGNORE INTO rider_pharmacy_job_events(rider_id,pharmacy_request_id,event_type,reason) VALUES(?,?,'accepted',?)")->execute([$rid,(int)$booking['id'],'Smart Dispatch '.$fresh['target_state']]);
        }
        if(!empty($fresh['shared_plan']))ayooSharedInstall($pdo,$rid,$fresh['shared_plan'],$uid);
        elseif(!$fresh['active'])ayooSharedCapturePrimary($pdo,$booking,$rid,$lockedR);
        if($offerId){$pdo->prepare("UPDATE ayoo_dispatch_offers SET state='accepted',responded_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND state='offered'")->execute([$offerId]);}
        if(ayooSharedReady($pdo))$pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE state='offered' AND ((service=? AND service_id=?) OR rider_id=?)")->execute([$booking['service'],(int)$booking['id'],$rid]);
        ayooSmartDispatchLog($pdo,$booking['service'],(int)$booking['id'],$rid,'assigned','Highest-ranked eligible rider assigned.',array_merge($fresh,['offer_id'=>$offerId]));
        if($own)$pdo->commit();return $fresh;
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function ayooSmartDispatchTick(PDO $pdo):void {
    if(!ayooSmartDispatchReady($pdo))return;$s=ayooSmartDispatchSettings($pdo);if(!$s['enabled'])return;
    ayooSmartDispatchCleanupDeleted($pdo);
    $pdo->exec("UPDATE ayoo_dispatch_offers SET state='expired',responded_at_utc=UTC_TIMESTAMP(6) WHERE state='offered' AND expires_at_utc<=UTC_TIMESTAMP(6)");
    foreach(ayooSmartDispatchWaitingBookings($pdo) as $ref){
        $service=(string)$ref['service'];$serviceId=(int)$ref['id'];$lockName='ayoo_dispatch:'.$service.':'.$serviceId;
        $lock=$pdo->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$lockName]);if((int)$lock->fetchColumn()!==1)continue;
        try{
            $b=ayooSmartDispatchBooking($pdo,$service,$serviceId);if(!$b||!ayooSmartDispatchWaiting($b))continue;
            if(ayooSoDispatchTimeout($pdo,$b))continue;
            $q=$pdo->prepare("SELECT 1 FROM ayoo_dispatch_assignments WHERE service=? AND service_id=? AND state IN('active','queued','completed') LIMIT 1");$q->execute([$b['service'],$b['id']]);if($q->fetchColumn())continue;
            $q=$pdo->prepare("SELECT 1 FROM ayoo_dispatch_offers WHERE service=? AND service_id=? AND state='offered' AND expires_at_utc>UTC_TIMESTAMP(6) LIMIT 1");$q->execute([$b['service'],$b['id']]);if($q->fetchColumn())continue;
            $rank=ayooSmartDispatchRank($pdo,$b,$s);if(!$rank){ayooSmartDispatchLog($pdo,$b['service'],(int)$b['id'],null,'no_candidate','No eligible rider is currently available.',['eligibility'=>'no_candidate']);continue;}
            $c=$rank[0];$q=$pdo->prepare("SELECT COALESCE(MAX(attempt_no),0)+1 FROM ayoo_dispatch_offers WHERE service=? AND service_id=?");$q->execute([$b['service'],$b['id']]);$attempt=(int)$q->fetchColumn();
            $offerPresentation=$c['breakdown'];
            if(!empty($c['shared_plan']))$offerPresentation['shared_trip']=['delay_a_seconds'=>$c['shared_plan']['delay_a_seconds'],'extra_trip_seconds'=>$c['shared_plan']['extra_trip_seconds'],'extra_trip_meters'=>$c['shared_plan']['extra_trip_meters']];
            $offerPresentation['pickup_distance_meters']=$c['pickup_distance_meters'];
            $offerPresentation['offer_rider_earning']=(float)($b['rider_earning']??0);
            if(isset($c['vehicle_fare_cents']))$offerPresentation['offer_rider_earning']=$c['vehicle_fare_cents']/100;
            elseif($b['service']==='order'&&ayooPhase2Enabled()){
                $earnQ=$pdo->prepare('SELECT rider_base_earning FROM ayoo_phase2_order_financials WHERE order_id=?');$earnQ->execute([(int)$b['id']]);$base=$earnQ->fetchColumn();
                if($base!==false)$offerPresentation['offer_rider_earning']=round((float)$base+ayooPhase2PickupPay(ayooPhase2Settings($pdo),(int)$c['pickup_distance_meters']),2);
            }
            $pdo->prepare("INSERT INTO ayoo_dispatch_offers(service,service_id,rider_id,attempt_no,assignment_mode,target_state,score,score_breakdown_json,pickup_eta_seconds,route_source,expires_at_utc) VALUES(?,?,?,?,?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL ? SECOND))")
                ->execute([$b['service'],$b['id'],$c['rider_id'],$attempt,$c['mode'],$c['target_state'],$c['score'],json_encode($offerPresentation,JSON_THROW_ON_ERROR),$c['pickup_eta_seconds'],$c['route_source'],$s['manual_offer_timeout_seconds']]);$offerId=(int)$pdo->lastInsertId();
            ayooSmartDispatchLog($pdo,$b['service'],(int)$b['id'],$c['rider_id'],'offer_sent','Round '.($c['dispatch_round']??1).': highest-ranked eligible rider with the fewest prior attempts selected.',array_merge($c,['offer_id'=>$offerId]));
            if($c['mode']==='auto')try{ayooSmartDispatchCommit($pdo,$b,$c,$offerId,false,true);}catch(Throwable $e){$pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND state='offered'")->execute([$offerId]);ayooSmartDispatchLog($pdo,$b['service'],(int)$b['id'],$c['rider_id'],'assignment_failed',$e->getMessage(),array_merge($c,['offer_id'=>$offerId]));}
        }catch(Throwable $e){
            ayooSmartDispatchLog($pdo,$service,$serviceId,null,'dispatch_error',$e->getMessage(),['eligibility'=>'internal_error']);
        }finally{
            $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$lockName]);
        }
    }
}

function ayooSmartDispatchRiderState(PDO $pdo,int $riderId):array {
    if(!ayooSmartDispatchReady($pdo))return ['offer'=>null,'queued'=>null];
    ayooSmartDispatchCleanupDeleted($pdo);
    $q=$pdo->prepare("SELECT *,GREATEST(0,TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(6),expires_at_utc)) seconds_remaining FROM ayoo_dispatch_offers WHERE rider_id=? AND state='offered' AND expires_at_utc>UTC_TIMESTAMP(6) ORDER BY id DESC LIMIT 1");$q->execute([$riderId]);$offer=$q->fetch(PDO::FETCH_ASSOC)?:null;
    if($offer&&ayooSmartDispatchIgnored($pdo,$offer['service'],(int)$offer['service_id'],$riderId)){
        $pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND state='offered'")->execute([(int)$offer['id']]);$offer=null;
    }
    if($offer){
        $offer['score_breakdown']=json_decode((string)$offer['score_breakdown_json'],true)?:[];unset($offer['score_breakdown_json']);
        $offer['booking']=ayooSmartDispatchBooking($pdo,$offer['service'],(int)$offer['service_id']);
        if($offer['booking']){
            $pickupMeters=$offer['score_breakdown']['pickup_distance_meters']??null;
            if($pickupMeters===null){
                $riderQ=$pdo->prepare('SELECT current_latitude,current_longitude FROM riders WHERE id=?');$riderQ->execute([$riderId]);$coords=$riderQ->fetch(PDO::FETCH_ASSOC)?:[];
                if(($coords['current_latitude']??null)!==null&&($coords['current_longitude']??null)!==null)$pickupMeters=round(ayooSmartDispatchHaversine((float)$coords['current_latitude'],(float)$coords['current_longitude'],(float)$offer['booking']['pickup_latitude'],(float)$offer['booking']['pickup_longitude'])*1000);
            }
            $offer['booking']['rider_to_pickup_km']=$pickupMeters!==null?round((float)$pickupMeters/1000,2):null;
            $offer['booking']['rider_earning']=(float)($offer['score_breakdown']['offer_rider_earning']??$offer['booking']['rider_earning']??0);
            $leg=$offer['booking']['pickup_to_dropoff_km']!==null?(float)$offer['booking']['pickup_to_dropoff_km']:null;
            $offer['booking']['total_route_km']=$pickupMeters!==null&&$leg!==null?round((float)$pickupMeters/1000+$leg,2):null;
        }
    }
    // Allocation/location may change after the offer was created. Do not show a
    // stale automatic popup that the rider can no longer accept.
    if($offer&&ayooCodCreditMode($pdo))try{
        $b=$offer['booking'];if(!$b||!ayooSmartDispatchWaiting($b))throw new RuntimeException('Job is no longer available.');
        $q=$pdo->prepare('SELECT vehicle_type,current_latitude,current_longitude,TIMESTAMPDIFF(SECOND,last_location_at,NOW()) gps_age FROM riders WHERE id=?');$q->execute([$riderId]);$point=$q->fetch(PDO::FETCH_ASSOC);
        if(!$point||$point['gps_age']===null||(int)$point['gps_age']>AYOO_RIDER_GPS_MAX_AGE_SECONDS||!ayooPhase2Coords($point['current_latitude']!==null?(float)$point['current_latitude']:null,$point['current_longitude']!==null?(float)$point['current_longitude']:null))throw new RuntimeException('Fresh GPS required.');
        $limits=ayooMasterVehicleLimits(ayooMasterVehicleCoverageForBooking($pdo,$b),$point);$radius=$limits?$limits['pickup_km']:5.0;
        if(ayooSmartDispatchHaversine((float)$point['current_latitude'],(float)$point['current_longitude'],(float)$b['pickup_latitude'],(float)$b['pickup_longitude'])>$radius+0.000000001)throw new RuntimeException('Outside nearby radius.');
        $amount=ayooVehicleBookingCodRequirement(ayooCodBookingAmount($pdo,$b),$b,ayooVehicleBookingFare($pdo,$b,$point));if($b['payment_method']==='cod'||($b['service']==='order'&&ayooP5Money($amount)>0))ayooP5CheckOffer($pdo,$riderId,$amount);
    }catch(RuntimeException $e){if($e instanceof PDOException)throw $e;$pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND state='offered'")->execute([(int)$offer['id']]);$offer=null;}
    $q=$pdo->prepare("SELECT * FROM ayoo_dispatch_assignments WHERE rider_id=? AND state='queued' ORDER BY id DESC LIMIT 1");$q->execute([$riderId]);$queued=$q->fetch(PDO::FETCH_ASSOC)?:null;if($queued)$queued['booking']=ayooSmartDispatchBooking($pdo,$queued['service'],(int)$queued['service_id']);
    $q=$pdo->prepare("SELECT id FROM ayoo_dispatch_assignments WHERE rider_id=? AND state IN('active','queued') ORDER BY id DESC LIMIT 1");$q->execute([$riderId]);$latest=$q->fetchColumn();
    return ['offer'=>$offer,'queued'=>$queued,'latest_assignment_id'=>$latest!==false?(int)$latest:null];
}

function ayooSmartDispatchPublicState(PDO $pdo,string $service,int $serviceId):?array {
    if(!ayooSmartDispatchReady($pdo))return null;$q=$pdo->prepare("SELECT state,pickup_eta_seconds FROM ayoo_dispatch_assignments WHERE service=? AND service_id=? AND state IN('queued','active') LIMIT 1");$q->execute([$service,$serviceId]);$r=$q->fetch(PDO::FETCH_ASSOC);return $r?:null;
}

/** Release a not-yet-active queued booking and any reserved COD exposure. */
function ayooSmartDispatchReleaseQueued(PDO $pdo,string $service,int $serviceId,string $reason,int $actorId):bool {
    if(!ayooSmartDispatchReady($pdo))return false;
    $q=$pdo->prepare("SELECT * FROM ayoo_dispatch_assignments WHERE service=? AND service_id=? AND state='queued' FOR UPDATE");$q->execute([$service,$serviceId]);$a=$q->fetch(PDO::FETCH_ASSOC);if(!$a)return false;
    $rid=(int)$a['rider_id'];
    if(ayooP5Enabled()){
        $ob=$pdo->prepare("SELECT state FROM ayoo_phase5_cod_obligations WHERE service=? AND service_id=? AND rider_id=? FOR UPDATE");$ob->execute([$service,$serviceId,$rid]);
        if($ob->fetchColumn()==='reserved')ayooP5Release($pdo,$service,$serviceId,$rid,$actorId);
    }
    $table=$service==='order'?'orders':($service==='pabili'?'pabili_requests':'pharmacy_requests');
    $pdo->prepare("UPDATE {$table} SET rider_id=NULL WHERE id=? AND rider_id=?")->execute([$serviceId,$rid]);
    $pdo->prepare("UPDATE ayoo_dispatch_assignments SET state='cancelled',finished_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([(int)$a['id']]);
    $pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=COALESCE(responded_at_utc,UTC_TIMESTAMP(6)) WHERE service=? AND service_id=? AND state='offered'")->execute([$service,$serviceId]);
    ayooSmartDispatchLog($pdo,$service,$serviceId,$rid,'queue_released',$reason,['target_state'=>'queued']);return true;
}

function ayooSmartDispatchHandleActiveFailure(PDO $pdo,string $service,int $serviceId,int $riderId,int $actorId):void {
    if(!ayooSmartDispatchReady($pdo))return;
    $pdo->prepare("UPDATE ayoo_dispatch_assignments SET state='failed',finished_at_utc=UTC_TIMESTAMP(6) WHERE service=? AND service_id=? AND rider_id=? AND state='active'")->execute([$service,$serviceId,$riderId]);
    $q=$pdo->prepare("SELECT service,service_id FROM ayoo_dispatch_assignments WHERE rider_id=? AND state='queued' AND previous_service=? AND previous_service_id=? FOR UPDATE");$q->execute([$riderId,$service,$serviceId]);$queued=$q->fetch(PDO::FETCH_ASSOC);
    if($queued)ayooSmartDispatchReleaseQueued($pdo,(string)$queued['service'],(int)$queued['service_id'],'Previous delivery failed or was released; queued booking returned to dispatch.',$actorId);
}

/** Called only after the existing service completion transaction has succeeded. */
function ayooSmartDispatchActivateQueued(PDO $pdo,string $completedService,int $completedId,int $riderId):?array {
    ayooBookingCleanup($pdo,$completedService,$completedId);
    if(!ayooSmartDispatchReady($pdo))return null;$own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        $pdo->prepare("UPDATE ayoo_dispatch_assignments SET state='completed',finished_at_utc=UTC_TIMESTAMP(6) WHERE service=? AND service_id=? AND rider_id=? AND state='active'")->execute([$completedService,$completedId,$riderId]);
        $q=$pdo->prepare("SELECT * FROM ayoo_dispatch_assignments WHERE rider_id=? AND state='queued' AND previous_service=? AND previous_service_id=? FOR UPDATE");$q->execute([$riderId,$completedService,$completedId]);$a=$q->fetch(PDO::FETCH_ASSOC);
        if(!$a){if($own)$pdo->commit();return null;}
        $b=ayooSmartDispatchBooking($pdo,(string)$a['service'],(int)$a['service_id']);
        if(!$b||$b['rider_id']===null||(int)$b['rider_id']!==$riderId||!in_array($b['status'],['ready_for_pickup','pending','ready_for_rider'],true)){
            $actor=$pdo->prepare('SELECT user_id FROM riders WHERE id=?');$actor->execute([$riderId]);
            ayooSmartDispatchReleaseQueued($pdo,(string)$a['service'],(int)$a['service_id'],'Queued booking became invalid before activation.',(int)($actor->fetchColumn()?:0));
            if($own)$pdo->commit();return null;
        }
        $table=$b['service']==='order'?'orders':($b['service']==='pabili'?'pabili_requests':'pharmacy_requests');
        $u=$pdo->prepare("UPDATE {$table} SET status='rider_assigned' WHERE id=? AND rider_id=? AND status=?");$u->execute([$b['id'],$riderId,$b['status']]);if($u->rowCount()!==1)throw new RuntimeException('Queued booking activation conflict.');
        $pdo->prepare("UPDATE ayoo_dispatch_assignments SET state='active',activated_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND state='queued'")->execute([(int)$a['id']]);
        $pdo->prepare("UPDATE riders SET online_status='busy',dispatch_available_since=NULL WHERE id=?")->execute([$riderId]);
        ayooSmartDispatchLog($pdo,$b['service'],(int)$b['id'],$riderId,'queue_activated','Previous delivery completed; queued booking activated atomically.',['target_state'=>'active','pickup_eta_seconds'=>$a['pickup_eta_seconds']]);
        if($own)$pdo->commit();return $b;
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}

