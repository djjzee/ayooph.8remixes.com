<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/_service_map_data.php';
require_once dirname(__DIR__).'/api/v1/_service_area.php';
require_once dirname(__DIR__).'/config/environment.php';
function mapCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
$index=adminServiceMapIndex();
mapCheck(count($index)>=1634,'Map coverage is incomplete');
mapCheck(isset($index['1030900000']),'Iligan is missing');
$catalog=adminPhilippineCityCatalog();foreach($catalog as $city)mapCheck(isset($index[$city['code']]),'Missing city '.$city['name']);
$preview=json_decode((string)file_get_contents(dirname(__DIR__).'/database/service-map/preview.geojson'),true);
mapCheck(count($preview['features'])===count($index),'Preview and index must agree');
foreach($preview['features'] as $feature){$code=(string)$feature['properties']['code'];mapCheck(isset($index[$code]),'Unknown feature');mapCheck(is_file(dirname(__DIR__).'/database/service-map/full/'.$code.'.json'),'Full boundary missing');}
$base=require dirname(__DIR__).'/config/config.php';
mapCheck(ayooEnvironmentMode()==='test' && in_array($base['db']['host'],['127.0.0.1','localhost'],true),'Use local TEST only');
$pdo=ayooEnvironmentPdo($base['db']);$pdo->beginTransaction();
try{
    // Exercise a genuine municipal selection without retaining any configuration change.
    $code='1001301000';$area=$index[$code];
    $before=adminServiceMapMatches($area,$pdo->query('SELECT * FROM service_cities')->fetchAll(PDO::FETCH_ASSOC));
    $result=adminServiceMapSave($pdo,$code,true);
    mapCheck($result['id']!==null,'Map click did not create/select an area');
    $st=$pdo->prepare('SELECT * FROM service_cities WHERE id=?');$st->execute([$result['id']]);$row=$st->fetch();
    mapCheck((int)$row['is_active']===1,'Area not enabled');
    mapCheck(in_array($result['geometry']['type']??'', ['Polygon','MultiPolygon'],true),'Missing saved polygon');
    if($before && trim((string)$before[0]['boundary_geojson'])!=='')mapCheck($row['boundary_geojson']===$before[0]['boundary_geojson'],'Existing boundary was changed');
    adminServiceMapSave($pdo,$code,false);$st->execute([$result['id']]);mapCheck((int)$st->fetch()['is_active']===0,'Second click did not disable area');
    try{adminServiceMapSave($pdo,'../bad',true);throw new RuntimeException('Invalid code accepted');}catch(InvalidArgumentException $e){}
    echo "PASS: all PSA cities mapped, municipal polygons, enable/disable, boundary preservation and invalid-code rejection\n";
}finally{$pdo->rollBack();}
