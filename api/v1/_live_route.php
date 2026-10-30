<?php
declare(strict_types=1);

require_once dirname(__DIR__,2).'/config/environment.php';
require_once __DIR__.'/_store_organizer_dispatch.php';

function ayooLiveRoutePointValid(?float $lat,?float $lng):bool
{
    return $lat!==null&&$lng!==null&&is_finite($lat)&&is_finite($lng)&&abs($lat)<=90&&abs($lng)<=180&&!(abs($lat)<0.000001&&abs($lng)<0.000001);
}

function ayooLiveRouteMeters(float $aLat,float $aLng,float $bLat,float $bLng):float
{
    $r=6371000.0;$dLat=deg2rad($bLat-$aLat);$dLng=deg2rad($bLng-$aLng);
    $v=sin($dLat/2)**2+cos(deg2rad($aLat))*cos(deg2rad($bLat))*sin($dLng/2)**2;
    return 2*$r*atan2(sqrt($v),sqrt(max(0.0,1-$v)));
}

function ayooLiveRouteBooking(PDO $pdo,string $service,int $id):?array
{
    if($service==='order'){
        $sql="SELECT o.id,o.rider_id,o.status,r.current_latitude rider_latitude,r.current_longitude rider_longitude,
          v.latitude pickup_latitude,v.longitude pickup_longitude,COALESCE(cl.latitude,o.delivery_latitude) delivery_latitude,COALESCE(cl.longitude,o.delivery_longitude) delivery_longitude,
          v.business_name pickup_name,c.name customer_name
          FROM orders o JOIN riders r ON r.id=o.rider_id JOIN vendors v ON v.id=o.vendor_id JOIN users c ON c.id=o.customer_id
          LEFT JOIN user_live_locations cl ON cl.user_id=o.customer_id AND cl.role='customer' AND cl.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
          WHERE o.id=? AND o.status IN('rider_assigned','picked_up','on_the_way') LIMIT 1";
    }elseif($service==='pabili'){
        $sql="SELECT p.id,p.rider_id,p.status,r.current_latitude rider_latitude,r.current_longitude rider_longitude,
          p.pickup_latitude,p.pickup_longitude,COALESCE(cl.latitude,p.delivery_latitude) delivery_latitude,COALESCE(cl.longitude,p.delivery_longitude) delivery_longitude,
          p.buy_from pickup_name,c.name customer_name
          FROM pabili_requests p JOIN riders r ON r.id=p.rider_id JOIN users c ON c.id=p.customer_id
          LEFT JOIN user_live_locations cl ON cl.user_id=p.customer_id AND cl.role='customer' AND cl.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
          WHERE p.id=? AND p.status IN('rider_assigned','arrived_at_shop','purchased','on_the_way') LIMIT 1";
    }elseif($service==='pharmacy'){
        $sql="SELECT p.id,p.rider_id,p.status,r.current_latitude rider_latitude,r.current_longitude rider_longitude,
          v.latitude pickup_latitude,v.longitude pickup_longitude,COALESCE(cl.latitude,p.delivery_latitude) delivery_latitude,COALESCE(cl.longitude,p.delivery_longitude) delivery_longitude,
          v.business_name pickup_name,c.name customer_name
          FROM pharmacy_requests p JOIN riders r ON r.id=p.rider_id JOIN vendors v ON v.id=p.vendor_id JOIN users c ON c.id=p.customer_id
          LEFT JOIN user_live_locations cl ON cl.user_id=p.customer_id AND cl.role='customer' AND cl.last_location_at>=DATE_SUB(NOW(),INTERVAL 90 SECOND)
          WHERE p.id=? AND p.status IN('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way') LIMIT 1";
    }else return null;
    $st=$pdo->prepare($sql);$st->execute([$id]);$row=$st->fetch(PDO::FETCH_ASSOC);
    return is_array($row)?ayooSoOverlayBooking($pdo,$row+['service'=>$service]):null;
}

function ayooLiveRoutePhase(string $service,string $status):?string
{
    if($service==='order')return in_array($status,['picked_up','on_the_way'],true)?'dropoff':($status==='rider_assigned'?'pickup':null);
    if($service==='pabili')return in_array($status,['purchased','on_the_way'],true)?'dropoff':(in_array($status,['rider_assigned','arrived_at_shop'],true)?'pickup':null);
    if($service==='pharmacy')return in_array($status,['picked_up','on_the_way'],true)?'dropoff':(in_array($status,['rider_assigned','arrived_at_pharmacy'],true)?'pickup':null);
    return null;
}

function ayooSharedLiveRoute(PDO $pdo,string $service,int $id,?int $expectedRiderId=null):array
{
    $row=ayooLiveRouteBooking($pdo,$service,$id);
    if(!$row)throw new RuntimeException('active_route_not_found');
    $riderId=(int)$row['rider_id'];
    if($expectedRiderId!==null&&$riderId!==$expectedRiderId)throw new RuntimeException('active_route_forbidden');
    $phase=ayooLiveRoutePhase($service,(string)$row['status']);
    if($phase===null)throw new RuntimeException('active_route_not_found');
    $originLat=$row['rider_latitude']===null?null:(float)$row['rider_latitude'];$originLng=$row['rider_longitude']===null?null:(float)$row['rider_longitude'];
    $destLat=$row[$phase==='pickup'?'pickup_latitude':'delivery_latitude']===null?null:(float)$row[$phase==='pickup'?'pickup_latitude':'delivery_latitude'];
    $destLng=$row[$phase==='pickup'?'pickup_longitude':'delivery_longitude']===null?null:(float)$row[$phase==='pickup'?'pickup_longitude':'delivery_longitude'];
    if(!ayooLiveRoutePointValid($originLat,$originLng)||!ayooLiveRoutePointValid($destLat,$destLng))throw new RuntimeException('active_route_gps_unavailable');

    $cacheDir=dirname(__DIR__,2).'/storage/runtime/live-routes';
    if(!is_dir($cacheDir)&&!@mkdir($cacheDir,0770,true)&&!is_dir($cacheDir))throw new RuntimeException('active_route_cache_unavailable');
    $cacheFile=$cacheDir.'/'.$service.'-'.$id.'-'.$riderId.'-'.$phase.'.json';
    $handle=@fopen($cacheFile,'c+');if(!$handle)throw new RuntimeException('active_route_cache_unavailable');
    try{
        if(!flock($handle,LOCK_EX))throw new RuntimeException('active_route_cache_unavailable');
        rewind($handle);$cached=json_decode(stream_get_contents($handle)?:'',true);
        $fresh=is_array($cached)&&isset($cached['generated_unix'],$cached['origin']['latitude'],$cached['origin']['longitude'],$cached['destination']['latitude'],$cached['destination']['longitude'])
          &&time()-(int)$cached['generated_unix']<=20
          &&ayooLiveRouteMeters($originLat,$originLng,(float)$cached['origin']['latitude'],(float)$cached['origin']['longitude'])<=80
          &&ayooLiveRouteMeters($destLat,$destLng,(float)$cached['destination']['latitude'],(float)$cached['destination']['longitude'])<=10;
        if($fresh){$cached['cache_hit']=true;return $cached;}

        $key=ayooEnv('GOOGLE_ROUTES_API_KEY',ayooEnv('GOOGLE_MAPS_API_KEY'));
        if($key==='')throw new RuntimeException('active_route_not_configured');
        if(!function_exists('curl_init'))throw new RuntimeException('active_route_transport_unavailable');
        $request=json_encode([
          'origin'=>['location'=>['latLng'=>['latitude'=>$originLat,'longitude'=>$originLng]]],
          'destination'=>['location'=>['latLng'=>['latitude'=>$destLat,'longitude'=>$destLng]]],
          'travelMode'=>'TWO_WHEELER','routingPreference'=>'TRAFFIC_AWARE','computeAlternativeRoutes'=>false,
          'polylineQuality'=>'HIGH_QUALITY','polylineEncoding'=>'ENCODED_POLYLINE','languageCode'=>'en','units'=>'METRIC',
        ],JSON_THROW_ON_ERROR);
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        $curl=curl_init('https://routes.googleapis.com/directions/v2:computeRoutes');
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request,CURLOPT_HTTPHEADER=>[
          'Content-Type: application/json','X-Goog-Api-Key: '.$key,
          'X-Goog-FieldMask: routes.distanceMeters,routes.duration,routes.polyline.encodedPolyline,routes.routeToken',
        ],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false]);
        if(strtolower(ayooEnv('APP_ENV'))==='local')curl_setopt_array($curl,[CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'routes.googleapis.com']);
        if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))curl_setopt($curl,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
        $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
        if(!is_string($body)||$status!==200)throw new RuntimeException('active_route_provider_unavailable');
        $decoded=json_decode($body,true);$google=$decoded['routes'][0]??null;
        $encoded=is_array($google)?(string)($google['polyline']['encodedPolyline']??''):'';
        $meters=is_array($google)?(int)($google['distanceMeters']??0):0;$seconds=is_array($google)?(int)ceil((float)rtrim((string)($google['duration']??''),'s')):0;
        if($encoded===''||$meters<1||$seconds<1)throw new RuntimeException('active_route_provider_unavailable');
        $generated=time();$route=[
          'service'=>$service,'id'=>$id,'rider_id'=>$riderId,'phase'=>$phase,
          'encoded_polyline'=>$encoded,'route_token'=>(string)($google['routeToken']??''),'distance_meters'=>$meters,'duration_seconds'=>$seconds,
          'origin'=>['latitude'=>$originLat,'longitude'=>$originLng],'destination'=>['latitude'=>$destLat,'longitude'=>$destLng],
          'destination_name'=>$phase==='pickup'?(string)$row['pickup_name']:(string)$row['customer_name'],
          'source'=>'ayoo_shared_google_two_wheeler','generated_at'=>date(DATE_ATOM,$generated),'generated_unix'=>$generated,'cache_hit'=>false,
        ];
        $route['route_version']=substr(hash('sha256',$service.'|'.$id.'|'.$riderId.'|'.$phase.'|'.$encoded.'|'.$generated),0,20);
        ftruncate($handle,0);rewind($handle);fwrite($handle,json_encode($route,JSON_UNESCAPED_SLASHES));fflush($handle);
        return $route;
    }finally{flock($handle,LOCK_UN);fclose($handle);}
}
