<?php
declare(strict_types=1);
require_once __DIR__ . '/_city_catalog.php';
function adminServiceMapIndex(): array {
    static $index=null;
    return $index ??= json_decode((string)file_get_contents(dirname(__DIR__).'/database/service-map/index.json'),true);
}
function adminServiceMapMatches(array $area,array $cities): array {
    static $counts=null;
    if($counts===null){$counts=[];foreach(adminServiceMapIndex() as $entry){$key=adminCityNameKey($entry['name']);$counts[$key]=($counts[$key]??0)+1;}}
    $name=adminCityNameKey($area['name']);$province=adminCityNameKey($area['province']);
    return array_values(array_filter($cities,static fn($city)=>adminCityNameKey($city['city_name'])===$name && ($province==='' || (empty($city['province_name']) && ($counts[$name]??0)===1) || adminCityNameKey((string)$city['province_name'])===$province)));
}
function adminServiceMapState(PDO $pdo): array {
    $cities=$pdo->query('SELECT * FROM service_cities ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $states=[];
    foreach(adminServiceMapIndex() as $code=>$area){
        $matches=adminServiceMapMatches($area,$cities);
        if(!$matches)continue;
        $active=array_values(array_filter($matches,static fn($city)=>(int)$city['is_active']===1 && in_array(json_decode((string)$city['boundary_geojson'],true)['type']??'', ['Polygon','MultiPolygon'],true)));
        $row=$active[0]??$matches[0];
        $states[(string)$code]=['enabled'=>count($active)>0,'geometry'=>json_decode((string)$row['boundary_geojson'],true)];
    }
    return $states;
}

/** Caller owns the transaction; existing valid boundaries and role switches are preserved. */
function adminServiceMapSave(PDO $pdo,string $code,bool $enabled): array {
    require_once dirname(__DIR__).'/api/v1/_service_area.php';
    $index=adminServiceMapIndex();
    if(!preg_match('/^[0-9]{10}$/',$code)||!isset($index[$code]))throw new InvalidArgumentException('Choose a valid mapped area.');
    $area=$index[$code];
    $cities=$pdo->query('SELECT * FROM service_cities ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
    $matches=adminServiceMapMatches($area,$cities);
    if($matches){
        foreach($matches as $row){
            $geometry=json_decode((string)$row['boundary_geojson'],true);
            if($enabled && !in_array($geometry['type']??'', ['Polygon','MultiPolygon'],true)){
                $geometry=json_decode((string)file_get_contents(dirname(__DIR__).'/database/service-map/full/'.$code.'.json'),true);
                if(!in_array($geometry['type']??'', ['Polygon','MultiPolygon'],true))throw new RuntimeException('Boundary is unavailable for this area.');
                [$west,$south,$east,$north]=$area['bbox'];
                $pdo->prepare('UPDATE service_cities SET boundary_geojson=?,boundary_updated_at=NOW(),bbox_west=?,bbox_south=?,bbox_east=?,bbox_north=?,center_latitude=?,center_longitude=? WHERE id=?')->execute([json_encode($geometry),$west,$south,$east,$north,($south+$north)/2,($west+$east)/2,(int)$row['id']]);
            }
            $pdo->prepare('UPDATE service_cities SET is_active=? WHERE id=?')->execute([$enabled?1:0,(int)$row['id']]);
        }
        $id=(int)$matches[0]['id'];
    }elseif($enabled){
        $geometry=json_decode((string)file_get_contents(dirname(__DIR__).'/database/service-map/full/'.$code.'.json'),true);
        if(!in_array($geometry['type']??'', ['Polygon','MultiPolygon'],true))throw new RuntimeException('Boundary is unavailable for this area.');
        [$west,$south,$east,$north]=$area['bbox'];
        $pdo->prepare('INSERT INTO service_cities (city_key,city_name,province_name,region_name,country_code,display_name,center_latitude,center_longitude,bbox_south,bbox_north,bbox_west,bbox_east,boundary_geojson,boundary_updated_at,is_active,allow_customers,allow_vendors,allow_riders) VALUES (?,?,?,?,\'PH\',?,?,?,?,?,?,?,?,NOW(),1,1,1,1)')->execute([ayooServiceCityKey($area['name'],$area['province'],'PH'),$area['name'],$area['province'],$area['region'],implode(', ',array_filter([$area['name'],$area['province'],'Philippines'])),($south+$north)/2,($west+$east)/2,$south,$north,$west,$east,json_encode($geometry)]);
        $id=(int)$pdo->lastInsertId();
    }else{$id=null;}

    $saved=$pdo->prepare('SELECT boundary_geojson FROM service_cities WHERE id=?');$saved->execute([$id]);
    return ['id'=>$id,'geometry'=>$id?json_decode((string)$saved->fetchColumn(),true):null];
}
