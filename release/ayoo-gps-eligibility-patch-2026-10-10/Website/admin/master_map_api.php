<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
require_once dirname(__DIR__) . '/api/v1/_rider_eligibility.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
function masterMapResponse(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$admin = adminUser();
if (!$admin) masterMapResponse(['success' => false, 'message' => 'Please sign in to Admin.'], 401);
if (!adminRbacReady(adminDb()) || ($admin['admin_level'] ?? '') !== 'master' || !ayooEnvironmentIsTest()) {
    masterMapResponse(['success' => false, 'message' => 'Master Admin and TEST MODE required.'], 403);
}
$pdo = adminDb();
if (!adminTableExists($pdo, 'ayoo_master_map_changes')) {
    masterMapResponse(['success' => false, 'message' => 'Import database/042_master_map_test_editor.sql into the TEST database first.'], 503);
}
function mmRows(PDO $pdo, string $sql, array $params=[]): array {
    $q=$pdo->prepare($sql); $q->execute($params); return $q->fetchAll(PDO::FETCH_ASSOC);
}
function mmPoint(mixed $lat, mixed $lng): array {
    return ['latitude'=>$lat===null?null:(float)$lat,'longitude'=>$lng===null?null:(float)$lng];
}
function mmValidPoint(mixed $lat, mixed $lng): bool {
    return is_numeric($lat) && is_numeric($lng) && is_finite((float)$lat) && is_finite((float)$lng)
        && (float)$lat>=-90 && (float)$lat<=90 && (float)$lng>=-180 && (float)$lng<=180;
}
function mmEntities(PDO $pdo): array {
    $items=[];
    $presenceJoin=adminTableExists($pdo,'vendor_presence')
        ? "LEFT JOIN (SELECT vendor_id,MAX(last_seen_at) last_seen_at,SUBSTRING_INDEX(GROUP_CONCAT(source ORDER BY last_seen_at DESC),',',1) online_source FROM vendor_presence GROUP BY vendor_id) p ON p.vendor_id=v.id"
        : "LEFT JOIN (SELECT NULL vendor_id,NULL last_seen_at,NULL online_source) p ON 1=0";
    foreach (mmRows($pdo, "SELECT v.id,v.business_name,v.address,v.latitude,v.longitude,v.is_open,u.status account_status,p.last_seen_at,p.online_source,TIMESTAMPDIFF(SECOND,p.last_seen_at,NOW()) presence_age_seconds FROM vendors v JOIN users u ON u.id=v.user_id $presenceJoin ORDER BY (p.last_seen_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND)) DESC,v.business_name") as $r) {
        $online=$r['last_seen_at']!==null && (int)$r['presence_age_seconds']<=30;
        $items[]=['type'=>'store','id'=>(int)$r['id'],'name'=>$r['business_name'],'address'=>(string)($r['address']??''),
            'latitude'=>$r['latitude']===null?null:(float)$r['latitude'],'longitude'=>$r['longitude']===null?null:(float)$r['longitude'],'account_status'=>$r['account_status'],
            'online_status'=>$online?'online':'offline','online_source'=>$online?(string)$r['online_source']:null,
            'presence_age_seconds'=>$r['presence_age_seconds']===null?null:max(0,(int)$r['presence_age_seconds']),
            'last_seen_at'=>$r['last_seen_at'],'is_open'=>(bool)$r['is_open']];
    }
    if(adminTableExists($pdo,'rider_presence'))foreach (mmRows($pdo, "SELECT r.id,r.user_id,u.name,u.status account_status,r.online_status,r.current_latitude,r.current_longitude,r.last_location_at,
        TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age_seconds,
        rp.last_seen_at app_last_seen_at,TIMESTAMPDIFF(SECOND,rp.last_seen_at,NOW()) app_age_seconds
        FROM riders r JOIN users u ON u.id=r.user_id JOIN rider_presence rp ON rp.rider_id=r.id
        WHERE rp.last_seen_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
        ORDER BY u.name") as $r) {
        $name=(string)$r['name'];$rid=(int)$r['id'];
        $eligibility=ayooRiderEligibility($pdo,array_merge($r,['rider_id'=>$rid]),true);
        $gpsAge=$eligibility['gps_age_seconds'];
        $appOnline=in_array((string)$r['online_status'],['online','busy'],true);
        $appAge=$r['app_age_seconds']===null?null:max(0,(int)$r['app_age_seconds']);
        $freshGps=$gpsAge!==null && $gpsAge<=AYOO_RIDER_GPS_MAX_AGE_SECONDS
            && $appAge!==null && $appAge<=AYOO_RIDER_GPS_MAX_AGE_SECONDS
            && mmValidPoint($r['current_latitude'],$r['current_longitude']);
        // Never show offline Riders or a stored/stale coordinate. The map has
        // no profile/home-address fallback: only a live Online/Busy app session.
        if(!$appOnline || !$freshGps) continue;
        $base=['id'=>$rid,'name'=>$name,'user_id'=>(int)$r['user_id'],'online_status'=>$r['online_status'],'account_status'=>$r['account_status'],'last_location_at'=>$r['last_location_at'],'app_last_seen_at'=>$r['app_last_seen_at'],'app_age_seconds'=>$appAge,
            'gps_age_seconds'=>$eligibility['gps_age_seconds'],'gps_validation'=>$eligibility['reason'],'rider_eligible'=>$eligibility['eligible'],
            'eligibility_message'=>$eligibility['message'],'matched_service_area'=>$eligibility['matched_service_area']];
        $items[]=array_merge($base,['type'=>'rider_gps','address'=>'Latest Rider phone GPS',
            'latitude'=>$r['current_latitude']===null?null:(float)$r['current_latitude'],
            'longitude'=>$r['current_longitude']===null?null:(float)$r['current_longitude']]);
    }
    if(adminTableExists($pdo,'user_live_locations'))foreach (mmRows($pdo, "SELECT u.id user_id,u.name,u.status account_status,l.latitude,l.longitude,l.accuracy_meters,l.last_location_at,
        TIMESTAMPDIFF(SECOND,l.last_location_at,NOW()) gps_age_seconds FROM users u JOIN user_live_locations l ON l.user_id=u.id AND l.role='customer'
        WHERE u.role='customer' AND l.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
        ORDER BY l.last_location_at DESC,u.name") as $r) {
        $items[]=['type'=>'customer_gps','id'=>(int)$r['user_id'],'user_id'=>(int)$r['user_id'],'name'=>(string)$r['name'],
            'address'=>'Latest Customer phone GPS','latitude'=>(float)$r['latitude'],'longitude'=>(float)$r['longitude'],
            'accuracy_meters'=>$r['accuracy_meters']===null?null:(float)$r['accuracy_meters'],'last_location_at'=>$r['last_location_at'],
            'gps_age_seconds'=>max(0,(int)$r['gps_age_seconds']),'account_status'=>$r['account_status']];
    }
    return $items;
}
function mmLog(PDO $pdo, array $admin, string $action, string $type, int $id, array $before, array $after): void {
    $q=$pdo->prepare('INSERT INTO ayoo_master_map_changes (admin_user_id,action,entity_type,entity_id,before_json,after_json,ip_address) VALUES (?,?,?,?,?,?,?)');
    $q->execute([(int)$admin['id'],$action,$type,$id,json_encode($before,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),json_encode($after,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);
    adminAudit($pdo,(int)$admin['id'],'master_map.'.$action,$type,$id,['before'=>$before,'after'=>$after]);
}
function mmActiveBookings(PDO $pdo, int $rid): bool {
    $q=$pdo->prepare("SELECT
       (SELECT COUNT(*) FROM orders WHERE rider_id=? AND status IN ('rider_assigned','picked_up','on_the_way'))+
       (SELECT COUNT(*) FROM pabili_requests WHERE rider_id=? AND status IN ('rider_assigned','arrived_at_shop','purchased','on_the_way'))+
       (SELECT COUNT(*) FROM pharmacy_requests WHERE rider_id=? AND status IN ('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way'))");
    $q->execute([$rid,$rid,$rid]); return (int)$q->fetchColumn()>0;
}
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '')==='GET') masterMapResponse(['success'=>true,'items'=>mmEntities($pdo),'mode'=>'test']);
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') masterMapResponse(['success'=>false,'message'=>'Method not allowed.'],405);
    $submitted=(string)($_POST['csrf']??''); $stored=(string)($_SESSION['ayoo_admin_csrf']??'');
    if ($stored==='' || !hash_equals($stored,$submitted)) masterMapResponse(['success'=>false,'message'=>'Security token expired. Refresh this page and sign in again.'],419);
    // Refuse if the environment switched to LIVE mid-request.
    if (!ayooEnvironmentIsTest()) masterMapResponse(['success'=>false,'message'=>'TEST MODE is no longer active.'],403);
    $action=(string)($_POST['action']??'');$type=(string)($_POST['type']??'');$id=(int)($_POST['id']??0);
    if ($id<=0 || $id>PHP_INT_MAX/2) masterMapResponse(['success'=>false,'message'=>'Choose a valid record.'],422);
    $pdo->beginTransaction();
    if ($action==='move') {
        $lat=filter_var($_POST['lat']??null,FILTER_VALIDATE_FLOAT);
        $lng=filter_var($_POST['lng']??null,FILTER_VALIDATE_FLOAT);
        $address=trim((string)($_POST['address']??''));
        if ($lat===false || $lng===false || !mmValidPoint($lat,$lng)) throw new InvalidArgumentException('Drag a pin to a valid map location.');
        if ($type!=='store') throw new InvalidArgumentException('Only Vendor store-address pins may be edited here. Customer and Rider GPS are live and read-only.');
        if (mb_strlen($address)<6 || mb_strlen($address)>1000) throw new InvalidArgumentException('Enter a real address (minimum 6 characters).');
        if ($type==='store') {
            $rows=mmRows($pdo,'SELECT id,address,latitude,longitude FROM vendors WHERE id=? FOR UPDATE',[$id]);
            if (!$rows) throw new RuntimeException('Store not found.');
            $before=$rows[0];
            $pdo->prepare('UPDATE vendors SET address=?,latitude=?,longitude=? WHERE id=?')->execute([$address,$lat,$lng,$id]);
            $after=['address'=>$address,'latitude'=>$lat,'longitude'=>$lng];
        } else throw new InvalidArgumentException('Unknown pin type.');
        mmLog($pdo,$admin,'pin_moved',$type,$id,$before,$after);
        $pdo->commit();masterMapResponse(['success'=>true,'message'=>'Map pin and saved record updated.','record_id'=>$id,'items'=>mmEntities($pdo)]);
    }
    throw new InvalidArgumentException('Unknown action.');
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    masterMapResponse(['success'=>false,'message'=>$e->getMessage()],422);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    masterMapResponse(['success'=>false,'message'=>$e->getMessage()],409);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('AYOO Master Map: '.$e->getMessage());
    masterMapResponse(['success'=>false,'message'=>'Unable to update this record. Review server error log.'],500);
}
