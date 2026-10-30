<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);
if (($user['role']??'')!=='customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$in=ayooInput();
$active=filter_var($in['active']??true,FILTER_VALIDATE_BOOL,FILTER_NULL_ON_FAILURE);
if($active===null)ayooJson(['success'=>false,'message'=>'Invalid presence state.'],422);
if(!$active){
    try{$pdo->prepare('DELETE FROM user_live_locations WHERE user_id=?')->execute([(int)$user['id']]);}
    catch(Throwable $e){ayooJson(['success'=>false,'message'=>'Live GPS storage is not installed.'],503);}
    ayooJson(['success'=>true,'message'=>'Customer app presence cleared.','data'=>['active'=>false]]);
}
$lat=filter_var($in['latitude']??null,FILTER_VALIDATE_FLOAT);
$lng=filter_var($in['longitude']??null,FILTER_VALIDATE_FLOAT);
$accuracy=filter_var($in['accuracy_meters']??null,FILTER_VALIDATE_FLOAT);
$deviceAt=filter_var($in['recorded_at']??null,FILTER_VALIDATE_INT);
if($lat===false||$lng===false||$lat < -90||$lat > 90||$lng < -180||$lng > 180)ayooJson(['success'=>false,'message'=>'Invalid phone GPS coordinates.'],422);
if($accuracy===false||$accuracy<0||$accuracy>100000)$accuracy=null;
if($deviceAt===false||$deviceAt<time()-120||$deviceAt>time()+60)ayooJson(['success'=>false,'message'=>'Phone GPS reading is stale. Request a fresh location and try again.'],422);
try{
    $st=$pdo->prepare("INSERT INTO user_live_locations(user_id,role,latitude,longitude,accuracy_meters,device_recorded_at,last_location_at)
        VALUES(?,'customer',?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE role=VALUES(role),latitude=VALUES(latitude),longitude=VALUES(longitude),accuracy_meters=VALUES(accuracy_meters),device_recorded_at=VALUES(device_recorded_at),last_location_at=NOW()");
    $st->execute([(int)$user['id'],$lat,$lng,$accuracy,$deviceAt]);
}catch(Throwable $e){
    ayooJson(['success'=>false,'message'=>'Live GPS storage is not installed. Apply PATCH_2026_10_10_USER_LIVE_LOCATIONS.sql.'],503);
}
ayooJson(['success'=>true,'message'=>'Customer phone GPS updated.','data'=>['active'=>true,'latitude'=>(float)$lat,'longitude'=>(float)$lng,'recorded_at'=>(string)$pdo->query('SELECT NOW()')->fetchColumn()]]);
