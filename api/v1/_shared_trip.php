<?php
declare(strict_types=1);
require_once __DIR__.'/_rider_online_session.php';
require_once __DIR__.'/_record_visibility.php';

function ayooSharedReady(PDO $db):bool{return ayooLifecycleTable($db,'ayoo_shared_trips');}
/** LIVE handover is granted only to a persisted shared-trip pickup stop. */
function ayooSharedRequiresHandover(PDO $db,int $order):bool {
    if(!ayooSharedReady($db))return false;
    $q=$db->prepare("SELECT 1 FROM ayoo_shared_trip_stops s JOIN ayoo_shared_trips t ON t.id=s.trip_id WHERE s.order_id=? AND s.kind='pickup' AND (t.state IN('active','exception') OR s.state='done') LIMIT 1");$q->execute([$order]);return (bool)$q->fetchColumn();
}
function ayooSharedPickupEta(PDO $db,int $order):?int {
    if(!ayooSharedReady($db))return null;$q=$db->prepare("SELECT s.eta_utc FROM ayoo_shared_trip_stops s JOIN ayoo_shared_trips t ON t.id=s.trip_id WHERE s.order_id=? AND s.kind='pickup' AND s.state='pending' AND t.state IN('active','exception') LIMIT 1");$q->execute([$order]);$eta=$q->fetchColumn();return $eta?max(0,strtotime($eta.' UTC')-time()):null;
}
function ayooSharedHandoverStarted(PDO $db,int $order):bool {
    if(!ayooLifecycleTable($db,'ayoo_phase4_pickup_state'))return true; // Unknown custody fails closed.
    $q=$db->prepare('SELECT handed_by_user_id,handed_at FROM ayoo_phase4_pickup_state WHERE order_id=?'.($db->inTransaction()?' FOR UPDATE':''));$q->execute([$order]);$state=$q->fetch(PDO::FETCH_ASSOC);
    return $state&&(!empty($state['handed_by_user_id'])||!empty($state['handed_at']));
}
function ayooSharedVendorFacts(PDO $db,int $order,int $rid):array {
    if(!ayooSharedRequiresHandover($db,$order))return [];
    $q=$db->prepare('SELECT handed_at,handed_by_user_id,rider_id,bag_count FROM ayoo_phase4_pickup_state WHERE order_id=?');$q->execute([$order]);$state=$q->fetch(PDO::FETCH_ASSOC)?:[];
    $facts=['handover_supported'=>true,'pickup_verification_required'=>true,'pickup_verified'=>!empty($state['handed_at']),'handover_requested'=>empty($state['handed_at'])&&!empty($state['handed_by_user_id'])&&(int)$state['rider_id']===$rid];
    $eta=ayooSharedPickupEta($db,$order);if($eta!==null)$facts['estimated_pickup_seconds']=$eta;return $facts;
}
function ayooSharedSettings(PDO $db):array {
    if(!ayooSharedReady($db))return ['enabled'=>0,'shadow_mode'=>0];
    return $db->query('SELECT * FROM ayoo_shared_trip_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:['enabled'=>0,'shadow_mode'=>0];
}
function ayooSharedAudit(PDO $db,int $rid,?int $trip,string $event,array $details,?int $actor=null):void {
    $db->prepare('INSERT INTO ayoo_shared_trip_audit(rider_id,trip_id,actor_user_id,event_type,details_json,created_at_utc) VALUES(?,?,?,?,?,UTC_TIMESTAMP())')->execute([$rid?:null,$trip,$actor,$event,json_encode($details,JSON_THROW_ON_ERROR)]);
}
function ayooSharedClient(PDO $db,int $rid):bool {
    if(!ayooSharedReady($db))return false;
    $q=$db->prepare('SELECT s.token_id,s.shared_trip_capable,c.shared_trip_capable current_capable,t.expires_at>NOW() valid_session FROM ayoo_rider_online_sessions s JOIN api_tokens t ON t.id=s.token_id LEFT JOIN ayoo_rider_client_capabilities c ON c.token_id=s.token_id WHERE s.rider_id=?');$q->execute([$rid]);$r=$q->fetch(PDO::FETCH_ASSOC);
    return $r&&!empty($r['shared_trip_capable'])&&!empty($r['current_capable'])&&!empty($r['valid_session']);
}
function ayooSharedWorkCount(PDO $db,int $rid,?array $incoming=null):int {
    $order=ayooTrashPredicate($db,'order','o');
    $pabili=ayooTrashPredicate($db,'pabili','p');
    $pharmacy=ayooTrashPredicate($db,'pharmacy','pr');
    // Queue and offer rows can outlive the booking they refer to. Count
    // live dispatch work only, without changing its financial records.
    $bookingExists="(
        (j.service='order' AND EXISTS (SELECT 1 FROM orders o WHERE o.id=j.service_id AND {$order}))
        OR (j.service='pabili' AND EXISTS (SELECT 1 FROM pabili_requests p WHERE p.id=j.service_id AND {$pabili}))
        OR (j.service='pharmacy' AND EXISTS (SELECT 1 FROM pharmacy_requests pr WHERE pr.id=j.service_id AND {$pharmacy}))
    )";
    $q=$db->prepare("SELECT
        (SELECT COUNT(*) FROM orders o WHERE o.rider_id=? AND o.status IN('rider_assigned','picked_up','on_the_way') AND {$order})
        + (SELECT COUNT(*) FROM pabili_requests p WHERE p.rider_id=? AND p.status IN('rider_assigned','arrived_at_shop','purchased','on_the_way') AND {$pabili})
        + (SELECT COUNT(*) FROM pharmacy_requests pr WHERE pr.rider_id=? AND pr.status IN('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way') AND {$pharmacy})
        + (SELECT COUNT(*) FROM ayoo_dispatch_assignments j WHERE j.rider_id=? AND j.state='queued' AND {$bookingExists})
        + (SELECT COUNT(*) FROM ayoo_dispatch_offers j WHERE j.rider_id=? AND j.state='offered'
            AND j.expires_at_utc>UTC_TIMESTAMP(6) AND NOT(j.service=? AND j.service_id=?) AND {$bookingExists})");
    $q->execute([$rid,$rid,$rid,$rid,$rid,$incoming['service']??'',(int)($incoming['id']??0)]);
    return (int)$q->fetchColumn();
}
function ayooSharedTrip(PDO $db,int $rid,bool $lock=false):?array {
    if(!ayooSharedReady($db))return null;$q=$db->prepare("SELECT * FROM ayoo_shared_trips WHERE rider_id=? AND state IN('active','exception') ORDER BY id DESC LIMIT 1".($lock?' FOR UPDATE':''));$q->execute([$rid]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooSharedOrder(PDO $db,int $id,bool $approvedOnly=true):?array {
    $q=$db->prepare("SELECT o.*,v.latitude pickup_latitude,v.longitude pickup_longitude,v.business_name pickup_name,p.max_hold_seconds,p.expected_wait_seconds,TIMESTAMPDIFF(SECOND,o.created_at,NOW()) age_seconds,(SELECT TIMESTAMPDIFF(SECOND,MAX(h.created_at),NOW()) FROM order_status_history h WHERE h.order_id=o.id AND h.status='picked_up') pickup_age_seconds FROM orders o JOIN vendors v ON v.id=o.vendor_id JOIN ayoo_shared_trip_vendors p ON p.vendor_id=v.id ".($approvedOnly?' AND p.enabled=1':'')." WHERE o.id=?");$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);
    if(!$o||$o['delivery_parent_order_id']!==null||($o['fulfillment_method']??'delivery')!=='delivery'||ayooSpIsOrder($db,$id))return null;
    // Observed pickup waits may tighten, never weaken, Operations' estimate.
    $wait=$db->prepare("SELECT TIMESTAMPDIFF(SECOND,a.created_at,p.created_at) wait_seconds FROM order_status_history a JOIN order_status_history p ON p.order_id=a.order_id AND p.status='picked_up' JOIN orders h ON h.id=a.order_id WHERE h.vendor_id=? AND a.note IN('Rider arrived at store.','Rider arrived at pickup automatically within 80 meters.') AND a.created_at>=NOW()-INTERVAL 7 DAY AND p.created_at>=a.created_at ORDER BY p.id DESC LIMIT 10");
    $wait->execute([(int)$o['vendor_id']]);$observed=array_map('intval',$wait->fetchAll(PDO::FETCH_COLUMN));if($observed)$o['expected_wait_seconds']=max((int)$o['expected_wait_seconds'],(int)ceil(array_sum($observed)/count($observed)));
    $q=$db->prepare("SELECT 1 FROM orders WHERE delivery_parent_order_id=? AND status NOT IN('cancelled','rejected','delivered') LIMIT 1");$q->execute([$id]);return $q->fetchColumn()?null:$o;
}
/** Shared-trip route transport is traffic-aware; original pricing transport stays unchanged. */
function ayooSharedRoute(array $from,array $to):array {
    foreach([$from,$to] as $p)if(!ayooPhase2Coords($p[0]??null,$p[1]??null))throw new RuntimeException('Reliable route coordinates required.');
    static $memo=[];$key=json_encode([$from,$to]);if(isset($memo[$key]))return $memo[$key];
    if(PHP_SAPI==='cli'&&isset($GLOBALS['ayooSharedRouteTransport']))$r=($GLOBALS['ayooSharedRouteTransport'])($from,$to);
    else{
        $keyValue=ayooEnv('GOOGLE_ROUTES_API_KEY',ayooEnv('GOOGLE_MAPS_API_KEY'));if($keyValue==='')throw new RuntimeException('Google Routes API is required for additional deliveries.');
        $point=static fn($p)=>['location'=>['latLng'=>['latitude'=>$p[0],'longitude'=>$p[1]]]];
        $payload=['origin'=>$point($from),'destination'=>$point($to),'travelMode'=>'TWO_WHEELER','routingPreference'=>'TRAFFIC_AWARE','computeAlternativeRoutes'=>false];
        $ch=curl_init('https://routes.googleapis.com/directions/v2:computeRoutes');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Goog-Api-Key: '.$keyValue,'X-Goog-FieldMask: routes.distanceMeters,routes.duration'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,CURLOPT_FOLLOWLOCATION=>false]);
        if(strtolower(ayooEnv('APP_ENV'))==='local')curl_setopt_array($ch,[CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'routes.googleapis.com']);
        if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))curl_setopt($ch,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
        $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($status!==200||!is_string($body))throw new RuntimeException('Reliable travel times are unavailable. Continue your current delivery.');
        $r=json_decode($body,true)['routes'][0]??[];$r=['meters'=>$r['distanceMeters']??null,'seconds'=>isset($r['duration'])?(float)rtrim($r['duration'],'s'):null];
    }
    if(!is_numeric($r['meters']??null)||!is_numeric($r['seconds']??null)||!is_finite((float)$r['seconds'])||$r['meters']<0||$r['seconds']<0)throw new RuntimeException('Reliable travel times required.');
    return $memo[$key]=['meters'=>(int)ceil($r['meters']),'seconds'=>(int)ceil($r['seconds'])];
}
function ayooSharedStop(array $o,string $kind,int $serviceSeconds):array {
    return ['order_id'=>(int)$o['id'],'kind'=>$kind,'latitude'=>(float)$o[$kind==='pickup'?'pickup_latitude':'delivery_latitude'],'longitude'=>(float)$o[$kind==='pickup'?'pickup_longitude':'delivery_longitude'],'service_seconds'=>$serviceSeconds+($kind==='pickup'?(int)$o['expected_wait_seconds']:0)];
}
function ayooSharedEstimate(array $origin,array $stops,callable $route):array {
    $seconds=0;$meters=0;$out=[];
    foreach($stops as $stop){$to=[(float)$stop['latitude'],(float)$stop['longitude']];$leg=$route($origin,$to);$seconds+=(int)$leg['seconds'];$meters+=(int)$leg['meters'];$stop['arrival_seconds']=$seconds;$seconds+=(int)$stop['service_seconds'];$stop['elapsed_seconds']=$seconds;$stop['distance_meters']=$meters;$out[]=$stop;$origin=$to;}
    return ['seconds'=>$seconds,'meters'=>$meters,'stops'=>$out];
}
/** Pure route insertion rules: both pickups precede delivery; A is delivered first. */
function ayooSharedPlan(array $origin,array $a,array $b,array $settings,array $promiseA,array $promiseB,int $now,callable $route):array {
    $service=(int)$settings['service_seconds'];$picked=in_array($a['status'],['picked_up','on_the_way'],true);
    $pa=ayooSharedStop($a,'pickup',$service);$pb=ayooSharedStop($b,'pickup',$service);$da=ayooSharedStop($a,'dropoff',$service);$db=ayooSharedStop($b,'dropoff',$service);
    $baseA=ayooSharedEstimate($origin,$picked?[$da]:[$pa,$da],$route);$soloB=ayooSharedEstimate($origin,[$pb,$db],$route);
    $sequences=$picked?[[$pb,$da,$db]]:[[$pa,$pb,$da,$db],[$pb,$pa,$da,$db]];$plans=[];
    foreach($sequences as $stops){
        $plan=ayooSharedEstimate($origin,$stops,$route);$drop=[];$pick=[];
        foreach($plan['stops'] as $stop){if($stop['kind']==='dropoff')$drop[$stop['order_id']]=$stop;else $pick[$stop['order_id']]=$stop;}
        $aa=$drop[(int)$a['id']];$bb=$drop[(int)$b['id']];$extra=$aa['elapsed_seconds']-$baseA['seconds'];
        $budget=min((int)$settings['max_delay_seconds'],(int)floor($baseA['seconds']*(int)$settings['max_delay_percent']/100));
        if($extra>$budget||$aa['distance_meters']-$baseA['meters']>(int)$settings['max_detour_meters'])continue;
        if($now+$aa['elapsed_seconds']>$promiseA['delivery_deadline']||$now+$bb['elapsed_seconds']>$promiseB['delivery_deadline'])continue;
        if(!$picked&&$now+$pick[(int)$a['id']]['arrival_seconds']>$promiseA['pickup_deadline'])continue;
        if($now+$pick[(int)$b['id']]['arrival_seconds']>$promiseB['pickup_deadline'])continue;
        $holdA=$picked?$aa['elapsed_seconds']+(int)($a['pickup_age_seconds']??PHP_INT_MAX):$aa['elapsed_seconds']-$pick[(int)$a['id']]['elapsed_seconds'];
        $holdB=$bb['elapsed_seconds']-$pick[(int)$b['id']]['elapsed_seconds'];
        if($holdA>(int)$a['max_hold_seconds']||$holdB>(int)$b['max_hold_seconds'])continue;
        if($plan['meters']>=$baseA['meters']+$soloB['meters'])continue;
        $plan['delay_a_seconds']=max(0,$extra);$plan['extra_trip_seconds']=max(0,$plan['seconds']-$baseA['seconds']);$plan['extra_trip_meters']=max(0,$plan['meters']-$baseA['meters']);$plan['travel_saved_meters']=$baseA['meters']+$soloB['meters']-$plan['meters'];$plan['order_a']=(int)$a['id'];$plan['order_b']=(int)$b['id'];$plan['captured_at']=$now;$plan['expires_at']=$now+15;
        $plan['pickup_seconds']=$pick[(int)$b['id']]['arrival_seconds'];$plan['pickup_meters']=$pick[(int)$b['id']]['distance_meters'];$plans[]=$plan;
    }
    usort($plans,static fn($x,$y)=>($x['seconds']<=>$y['seconds'])?:($x['meters']<=>$y['meters']));
    if(!$plans)throw new RuntimeException('This booking will delay your current delivery or does not fit its route.');return $plans[0];
}
function ayooSharedPromise(PDO $db,array $o,int $rid,array $origin,array $s,bool $create=false):?array {
    // Read UTC strings explicitly: no dependence on database/session timezone conversion tables.
    $read=static function($row){if(!$row)return null;$row['delivery_deadline']=strtotime($row['delivery_deadline_utc'].' UTC');$row['pickup_deadline']=strtotime($row['pickup_deadline_utc'].' UTC');return $row;};
    $plain=$db->prepare('SELECT * FROM ayoo_shared_trip_promises WHERE order_id=?');$plain->execute([(int)$o['id']]);$existing=$read($plain->fetch(PDO::FETCH_ASSOC));if($existing||!$create)return $existing;
    $route=ayooSharedEstimate($origin,[ayooSharedStop($o,'pickup',(int)$s['service_seconds']),ayooSharedStop($o,'dropoff',(int)$s['service_seconds'])],'ayooSharedRoute');$now=time();$extra=min((int)$s['max_delay_seconds'],(int)floor($route['seconds']*(int)$s['max_delay_percent']/100));
    // Conservative fixed maximum age, in addition to the route-derived promise.
    $remainingAge=max(0,2700-(int)$o['age_seconds']);$delivery=min($now+$remainingAge,$now+$route['seconds']+$extra);$pickup=$now+$route['stops'][0]['arrival_seconds']+(int)$s['max_delay_seconds'];
    $db->prepare('INSERT IGNORE INTO ayoo_shared_trip_promises(order_id,rider_id,pickup_deadline_utc,delivery_deadline_utc,baseline_seconds,captured_at_utc) VALUES(?,?,?,?,?,UTC_TIMESTAMP())')->execute([(int)$o['id'],$rid,gmdate('Y-m-d H:i:s',$pickup),gmdate('Y-m-d H:i:s',$delivery),$route['seconds']]);
    $plain->execute([(int)$o['id']]);return $read($plain->fetch(PDO::FETCH_ASSOC));
}
function ayooSharedCandidate(PDO $db,array $booking,array $rider,array $active):array {
    $rid=(int)$rider['rider_id'];$s=ayooSharedSettings($db);
    if(!$s['enabled']&&!$s['shadow_mode'])throw new RuntimeException('Shared trips are disabled.');
    if($booking['service']!=='order'||$active['service']!=='order')throw new RuntimeException('Shared trips currently support ready food only.');
    if(!ayooLifecycleTable($db,'ayoo_phase4_pickup_state')||!ayooLifecycleTable($db,'ayoo_phase4_pickup_events'))throw new RuntimeException('Pickup handover migrations are required before shared deliveries.');
    if(!ayooSharedClient($db,$rid))throw new RuntimeException('Update the rider app and go online again for shared trips.');
    $q=$db->prepare('SELECT bag_capacity FROM ayoo_shared_trip_riders WHERE rider_id=? AND enabled=1');$q->execute([$rid]);if((int)$q->fetchColumn()<2)throw new RuntimeException('Shared delivery bag capacity is not approved.');
    if(ayooSharedWorkCount($db,$rid,$booking)!==1||ayooSharedTrip($db,$rid))throw new RuntimeException('Maximum two bookings, including queued/merged work.');
    $a=ayooSharedOrder($db,(int)$active['id']);$b=ayooSharedOrder($db,(int)$booking['id']);if(!$a||!$b||$b['status']!=='ready_for_pickup'||$b['rider_id']!==null)throw new RuntimeException('Both stores and food handling must be approved for shared trips.');
    if((int)$a['expected_wait_seconds']>(int)$s['max_wait_seconds']||(int)$b['expected_wait_seconds']>(int)$s['max_wait_seconds'])throw new RuntimeException('Expected store waiting time is too long.');
    if($s['area_city_id']!==null){
        $city=ayooFindServiceCityByPoint($db,(float)$rider['current_latitude'],(float)$rider['current_longitude']);
        if((int)($city['id']??0)!==(int)$s['area_city_id'])throw new RuntimeException('Outside the shared-trip pilot area.');
    }
    foreach([$a,$b] as $o){
        if($o['payment_method']!=='cod'&&$o['payment_status']!=='paid')throw new RuntimeException('Payment has not been verified.');
        if($s['area_city_id']!==null)foreach([[$o['pickup_latitude'],$o['pickup_longitude']],[$o['delivery_latitude'],$o['delivery_longitude']]] as $point){$city=ayooFindServiceCityByPoint($db,(float)$point[0],(float)$point[1],'rider');if((int)($city['id']??0)!==(int)$s['area_city_id'])throw new RuntimeException('Both deliveries must stay inside the pilot area.');}
    }
    $origin=[(float)$rider['current_latitude'],(float)$rider['current_longitude']];$pa=ayooSharedPromise($db,$a,$rid,$origin,$s);if(!$pa||(int)$pa['rider_id']!==$rid)throw new RuntimeException('Original delivery promise is unavailable; finish this booking first.');
    $pb=ayooSharedPromise($db,$b,0,$origin,$s,true);
    $plan=ayooSharedPlan($origin,$a,$b,$s,$pa,$pb,time(),'ayooSharedRoute');
    if(!$s['enabled']||$s['shadow_mode']){ayooSharedAudit($db,$rid,null,'shadow_match',$plan);throw new RuntimeException('Shared-trip shadow matching only.');}
    return $plan;
}
function ayooSharedCapturePrimary(PDO $db,array $booking,int $rid,array $rider):void {
    $s=ayooSharedSettings($db);if((!$s['enabled']&&!$s['shadow_mode'])||$booking['service']!=='order'||!ayooSharedClient($db,$rid))return;
    $o=ayooSharedOrder($db,(int)$booking['id']);if(!$o)return;
    try{ayooSharedPromise($db,$o,$rid,[(float)$rider['current_latitude'],(float)$rider['current_longitude']],$s,true);$db->prepare('UPDATE ayoo_shared_trip_promises SET rider_id=? WHERE order_id=?')->execute([$rid,(int)$o['id']]);}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;/* Single delivery remains usable; no promise means no batching. */}
}
function ayooSharedInstall(PDO $db,int $rid,array $plan,int $actor):void {
    if(ayooSharedTrip($db,$rid,true))throw new RuntimeException('A shared trip is already active.');
    $db->prepare("INSERT INTO ayoo_shared_trips(rider_id,order_a,order_b,state,plan_json,created_at_utc,updated_at_utc) VALUES(?,?,?,'active',?,UTC_TIMESTAMP(),UTC_TIMESTAMP())")->execute([$rid,$plan['order_a'],$plan['order_b'],json_encode($plan,JSON_THROW_ON_ERROR)]);$id=(int)$db->lastInsertId();
    foreach($plan['stops'] as $i=>$stop)$db->prepare('INSERT INTO ayoo_shared_trip_stops(trip_id,sequence_no,order_id,kind,latitude,longitude,eta_utc) VALUES(?,?,?,?,?,?,?)')->execute([$id,$i+1,$stop['order_id'],$stop['kind'],$stop['latitude'],$stop['longitude'],gmdate('Y-m-d H:i:s',$plan['captured_at']+$stop['arrival_seconds'])]);
    $db->prepare('UPDATE ayoo_shared_trip_promises SET rider_id=? WHERE order_id=?')->execute([$rid,$plan['order_b']]);ayooSharedAudit($db,$rid,$id,'accepted',$plan,$actor);
}
function ayooSharedNext(PDO $db,int $trip):?array {$q=$db->prepare("SELECT s.*,o.order_no,o.status booking_status,v.business_name pickup_name FROM ayoo_shared_trip_stops s JOIN orders o ON o.id=s.order_id JOIN vendors v ON v.id=o.vendor_id WHERE s.trip_id=? AND s.state='pending' ORDER BY s.sequence_no LIMIT 1");$q->execute([$trip]);return $q->fetch(PDO::FETCH_ASSOC)?:null;}
function ayooSharedBeforeStatus(PDO $db,int $rid,int $order,string $status):void {
    $trip=ayooSharedTrip($db,$rid,true);if(!$trip||!in_array($order,[(int)$trip['order_a'],(int)$trip['order_b']],true))return;
    if(!in_array($status,['picked_up','delivered'],true))return;
    $next=ayooSharedNext($db,(int)$trip['id']);$kind=$status==='picked_up'?'pickup':'dropoff';
    if(!$next||(int)$next['order_id']!==$order||$next['kind']!==$kind)throw new RuntimeException('Complete the next stop in your shared delivery timeline first.');
    if($kind==='pickup'){
        $q=$db->prepare('SELECT current_latitude,current_longitude,TIMESTAMPDIFF(SECOND,last_location_at,NOW()) age_seconds FROM riders WHERE id=?');$q->execute([$rid]);$point=$q->fetch(PDO::FETCH_ASSOC);
        if(!$point||$point['current_latitude']===null||$point['current_longitude']===null||$point['age_seconds']===null||(int)$point['age_seconds']>60||ayooSmartDispatchHaversine((float)$point['current_latitude'],(float)$point['current_longitude'],(float)$next['latitude'],(float)$next['longitude'])*1000>100)throw new RuntimeException('Move within 100 meters of this pickup with fresh GPS before confirming it.');
    }

}
function ayooSharedAfterStatus(PDO $db,int $rid,int $order,string $status):void {
    $trip=ayooSharedTrip($db,$rid,true);if(!$trip||!in_array($order,[(int)$trip['order_a'],(int)$trip['order_b']],true))return;
    if(!in_array($status,['picked_up','delivered'],true))return;
    $db->prepare("UPDATE ayoo_shared_trip_stops SET state='done',completed_at_utc=UTC_TIMESTAMP() WHERE trip_id=? AND order_id=? AND kind=? AND state='pending'")->execute([$trip['id'],$order,$status==='picked_up'?'pickup':'dropoff']);
    $finished=!ayooSharedNext($db,(int)$trip['id']);$db->prepare('UPDATE ayoo_shared_trips SET version=version+1,state=?,updated_at_utc=UTC_TIMESTAMP() WHERE id=?')->execute([$finished?'completed':'active',$trip['id']]);ayooSharedAudit($db,$rid,(int)$trip['id'],$status,['order_id'=>$order]);
}
function ayooSharedPayload(PDO $db,int $rid):?array {
    $trip=ayooSharedTrip($db,$rid);if(!$trip)return null;
    $q=$db->prepare('SELECT s.sequence_no,s.order_id,s.kind,s.state,s.latitude,s.longitude,s.eta_utc,o.order_no,o.status booking_status,v.business_name pickup_name FROM ayoo_shared_trip_stops s JOIN orders o ON o.id=s.order_id JOIN vendors v ON v.id=o.vendor_id WHERE s.trip_id=? ORDER BY s.sequence_no');$q->execute([$trip['id']]);
    return ['id'=>(int)$trip['id'],'version'=>(int)$trip['version'],'state'=>$trip['state'],'stops'=>$q->fetchAll(PDO::FETCH_ASSOC),'next_stop'=>ayooSharedNext($db,(int)$trip['id']),'notice'=>$trip['state']==='exception'?'Delivery timing needs attention. Follow the stop order and contact AYOO if needed.':'Two deliveries along one route. Complete each booking separately.'];
}
/** Reconcile custody without ever unassigning goods already picked up. */
function ayooSharedReconcile(PDO $db,int $rid):void {
    if(!ayooSharedReady($db))return;$own=!$db->inTransaction();if($own)$db->beginTransaction();
    try{
        $q=$db->prepare('SELECT user_id,current_latitude,current_longitude,TIMESTAMPDIFF(SECOND,last_location_at,NOW()) gps_age FROM riders WHERE id=? FOR UPDATE');$q->execute([$rid]);$r=$q->fetch(PDO::FETCH_ASSOC);$trip=ayooSharedTrip($db,$rid,true);
        if(!$trip){if($own)$db->commit();return;}
        $q=$db->prepare('SELECT id,status,rider_id,payment_method FROM orders WHERE id IN(?,?) ORDER BY id FOR UPDATE');$q->execute([$trip['order_a'],$trip['order_b']]);$orders=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $o)$orders[(int)$o['id']]=$o;
        foreach([(int)$trip['order_a'],(int)$trip['order_b']] as $id){$o=$orders[$id]??null;if(!$o||in_array($o['status'],['cancelled','rejected','delivered'],true)||(int)$o['rider_id']!==$rid){
            $db->prepare("UPDATE ayoo_shared_trip_stops SET state=?,completed_at_utc=UTC_TIMESTAMP() WHERE trip_id=? AND order_id=? AND state='pending'")->execute([$o&&$o['status']==='delivered'?'done':'skipped',$trip['id'],$id]);
        }}
        $valid=array_filter($orders,static fn($o)=>(int)$o['rider_id']===$rid&&in_array($o['status'],['rider_assigned','picked_up','on_the_way'],true));
        $completedCount=count(array_filter($orders,static fn($o)=>$o['status']==='delivered'));
        if(count($valid)===0||(count($valid)<2&&$completedCount===0)){$db->prepare("UPDATE ayoo_shared_trips SET state='completed',version=version+1,updated_at_utc=UTC_TIMESTAMP() WHERE id=?")->execute([$trip['id']]);ayooSharedAudit($db,$rid,(int)$trip['id'],'single_booking_remaining',[]);if($own)$db->commit();return;}
        // Re-estimate only when a meaningful GPS/time interval has elapsed.
        if(!$r||$r['gps_age']===null||(int)$r['gps_age']>120){if($own)$db->commit();return;}
        $last=strtotime($trip['updated_at_utc'].' UTC');if(time()-$last<20){if($own)$db->commit();return;}
        $q=$db->prepare("SELECT * FROM ayoo_shared_trip_stops WHERE trip_id=? AND state='pending' ORDER BY sequence_no");$q->execute([$trip['id']]);$stops=$q->fetchAll(PDO::FETCH_ASSOC);$s=ayooSharedSettings($db);$enriched=[];
        foreach($stops as $stop){$o=ayooSharedOrder($db,(int)$stop['order_id'],false);if(!$o)throw new RuntimeException('Store handling approval changed; Admin review required.');$stop['service_seconds']=(int)$s['service_seconds']+($stop['kind']==='pickup'?(int)$o['expected_wait_seconds']:0);$enriched[]=$stop;}
        try{$estimate=ayooSharedEstimate([(float)$r['current_latitude'],(float)$r['current_longitude']],$enriched,'ayooSharedRoute');}
        catch(RuntimeException $e){if($e instanceof PDOException)throw $e;if($trip['state']!=='exception')ayooSharedAudit($db,$rid,(int)$trip['id'],'route_uncertain',['reason'=>$e->getMessage()]);$db->prepare("UPDATE ayoo_shared_trips SET state='exception',updated_at_utc=UTC_TIMESTAMP() WHERE id=?")->execute([$trip['id']]);if($own)$db->commit();return;}
        $a=ayooSharedOrder($db,(int)$trip['order_a'],false);$promise=$a?ayooSharedPromise($db,$a,$rid,[],$s):null;$late=false;
        foreach($estimate['stops'] as $stop)if((int)$stop['order_id']===(int)$trip['order_a']&&$stop['kind']==='dropoff'&&$promise&&time()+$stop['elapsed_seconds']>$promise['delivery_deadline'])$late=true;
        $b=$orders[(int)$trip['order_b']];
        if($late&&$b['status']==='rider_assigned'&&!ayooSharedHandoverStarted($db,(int)$b['id'])){
            if(ayooP5Enabled()&&$b['payment_method']==='cod')ayooP5Release($db,'order',(int)$b['id'],$rid,(int)$r['user_id']);
            require_once __DIR__.'/_phase7_integrity.php';if(ayooPhase2Enabled())ayooP7ClearUnpickedPickup($db,(int)$b['id']);
            $db->prepare("UPDATE orders SET rider_id=NULL,status='ready_for_pickup' WHERE id=? AND rider_id=? AND status='rider_assigned'")->execute([$b['id'],$rid]);
            $db->prepare("UPDATE ayoo_dispatch_assignments SET state='released',finished_at_utc=UTC_TIMESTAMP(6) WHERE service='order' AND service_id=? AND rider_id=? AND state='active'")->execute([$b['id'],$rid]);
            $db->prepare("UPDATE ayoo_shared_trip_stops SET state='skipped' WHERE trip_id=? AND order_id=? AND state='pending'")->execute([$trip['id'],$b['id']]);
            $db->prepare("UPDATE ayoo_shared_trips SET state='released',version=version+1,updated_at_utc=UTC_TIMESTAMP() WHERE id=?")->execute([$trip['id']]);
            $db->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'ready_for_pickup',?,'Additional booking released before pickup to protect the first delivery deadline.')")->execute([$b['id'],$r['user_id']]);
            ayooSharedAudit($db,$rid,(int)$trip['id'],'released_before_pickup',['order_id'=>(int)$b['id']]);
        }else{
            foreach($estimate['stops'] as $stop)$db->prepare('UPDATE ayoo_shared_trip_stops SET eta_utc=? WHERE id=?')->execute([gmdate('Y-m-d H:i:s',time()+$stop['arrival_seconds']),$stop['id']]);
            $db->prepare('UPDATE ayoo_shared_trips SET state=?,version=version+1,updated_at_utc=UTC_TIMESTAMP() WHERE id=?')->execute([$late?'exception':'active',$trip['id']]);
            if($late&&$trip['state']!=='exception')ayooSharedAudit($db,$rid,(int)$trip['id'],'delivery_delay',['goods_remain_with_rider'=>true]);
        }
        if($own)$db->commit();
    }catch(Throwable $e){if($own&&$db->inTransaction())$db->rollBack();throw $e;}
}
function ayooSharedCustomer(PDO $db,int $order):?array {
    if(!ayooSharedReady($db))return null;$q=$db->prepare("SELECT id FROM ayoo_shared_trips WHERE (order_a=? OR order_b=?) AND state IN('active','exception') ORDER BY id DESC LIMIT 1");$q->execute([$order,$order]);$trip=$q->fetchColumn();if(!$trip)return null;
    $other=$db->prepare("SELECT 1 FROM ayoo_shared_trip_stops WHERE trip_id=? AND order_id<>? AND kind='dropoff' AND state='pending' LIMIT 1");$other->execute([$trip,$order]);if(!$other->fetchColumn())return null;
    $q=$db->prepare("SELECT eta_utc FROM ayoo_shared_trip_stops WHERE trip_id=? AND order_id=? AND kind='dropoff' AND state='pending'");$q->execute([$trip,$order]);$eta=$q->fetchColumn();
    // No peer order/customer/location data may leave this boundary.
    return $eta?['shared_delivery'=>true,'eta_utc'=>$eta,'message'=>'Your rider has another nearby delivery along this route.']:null;
}
