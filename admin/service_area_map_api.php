<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_service_map_data.php';
require_once dirname(__DIR__).'/api/v1/_service_area.php';
$admin=requireAdminPermission('serviceareas.view');
function mapResponse(array $body,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
$pdo=adminDb();
if(($_SERVER['REQUEST_METHOD']??'')==='GET'){
    if(($_GET['action']??'')==='preview'){
        header('Content-Type: application/geo+json');header('Cache-Control: private, max-age=3600');
        readfile(dirname(__DIR__).'/database/service-map/preview.geojson');exit;
    }
    mapResponse(['success'=>true,'areas'=>adminServiceMapState($pdo)]);
}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')mapResponse(['success'=>false,'message'=>'Method not allowed.'],405);
requireAdminPermission('serviceareas.manage');verifyCsrf();
$code=(string)($_POST['code']??'');$index=adminServiceMapIndex();
if(!preg_match('/^[0-9]{10}$/',$code)||!isset($index[$code]))mapResponse(['success'=>false,'message'=>'Choose a city or municipality on the map.'],422);
$area=$index[$code];$enabled=($_POST['enabled']??'')==='1';
try{
    $pdo->beginTransaction();
    $savedArea=adminServiceMapSave($pdo,$code,$enabled);$id=$savedArea['id'];
    adminAudit($pdo,(int)$admin['id'],'service_city.map_selected','service_cities',$id,['code'=>$code,'area'=>$area['name'],'enabled'=>$enabled]);
    $pdo->commit();
    $savedGeometry=$savedArea['geometry'];
    mapResponse(['success'=>true,'geometry'=>$savedGeometry,'message'=>$area['name'].($enabled?' enabled as a service area.':' disabled.'),'code'=>$code,'enabled'=>$enabled]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();mapResponse(['success'=>false,'message'=>$e->getMessage()],422);}
