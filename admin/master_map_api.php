<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
require_once __DIR__ . '/_map_live_entities.php';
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
    if (($_SERVER['REQUEST_METHOD'] ?? '')==='GET') masterMapResponse(['success'=>true,'items'=>ayooMapEntities($pdo),'mode'=>'test']);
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
        $pdo->commit();masterMapResponse(['success'=>true,'message'=>'Map pin and saved record updated.','record_id'=>$id,'items'=>ayooMapEntities($pdo)]);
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
