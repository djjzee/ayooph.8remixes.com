<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
requireAdminPermission('serviceareas.view');
$st=adminDb()->prepare('SELECT * FROM service_cities WHERE id=?');$st->execute([(int)($_GET['id']??0)]);$city=$st->fetch();
if(!$city){http_response_code(404);exit('City not found');}
$key=require dirname(__DIR__).'/config/google_maps.php';
$boundary=json_decode((string)$city['boundary_geojson'],true);
?><!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($city['city_name'])?> service map</title><link rel="stylesheet" href="assets/admin.css?v=7"><style>#cityMap{height:70vh;min-height:400px;border-radius:16px}</style></head><body><main style="max-width:1200px;margin:auto;padding:24px"><a href="index.php?section=serviceareas">← Service cities</a><h1><?=e($city['city_name'])?></h1><p><?=!empty($boundary)?'Purple outline is the saved service boundary.':'Boundary missing. Fetch the boundary before enabling this city.'?></p><div id="cityMap"></div></main><script>
const boundary=<?=json_encode($boundary,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
window.drawCityMap=async()=>{
 const {Map,Polygon,LatLngBounds}=await google.maps.importLibrary('maps');
 const map=new Map(document.getElementById('cityMap'),{center:{lat:<?=(float)($city['center_latitude']??8.228)?>,lng:<?=(float)($city['center_longitude']??124.245)?>},zoom:12,streetViewControl:false});
 if(!boundary)return;
 const bounds=new google.maps.LatLngBounds();
 const geo=boundary.type==='Feature'?boundary.geometry:boundary;
 const polygons=geo.type==='Polygon'?[geo.coordinates]:geo.type==='MultiPolygon'?geo.coordinates:[];
 for(const polygon of polygons){const paths=polygon.map(ring=>ring.map(([lng,lat])=>{bounds.extend({lat,lng});return {lat,lng};}));new Polygon({map,paths,strokeColor:'#8723ca',strokeWeight:2,fillColor:'#8723ca',fillOpacity:.15});}
 if(!bounds.isEmpty())map.fitBounds(bounds);
};
</script><script async src="https://maps.googleapis.com/maps/api/js?key=<?=e(urlencode((string)($key['api_key']??'')))?>&amp;loading=async&amp;callback=drawCityMap"></script></body></html>
