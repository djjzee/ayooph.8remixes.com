<?php
declare(strict_types=1);
/**
 * AYOO no-Google road routing (Geoapify / OSM).
 * All fees use real road distance. No straight-line billing fallback.
 * Free-tier hard stops: autocomplete max 2400/day elsewhere, routes max 450/day here.
 * Do not enable Google as a fallback, and keep this key outside GitHub.
 */
require_once dirname(__DIR__,2).'/config/environment.php';

function ayooFreeRoutePoint(float $lat,float $lng):bool {
    return is_finite($lat)&&is_finite($lng)&&$lat>=4&&$lat<=22&&$lng>=116&&$lng<=127;
}
function ayooFreeRouteKey():string {
    $key=trim((string)ayooEnv('GEOAPIFY_API_KEY',''));
    $file=dirname(__DIR__,2).'/config/geoapify.local.php';
    if($key===''&&is_file($file)) {
        $local=require $file;
        if(is_string($local))$key=trim($local);
    }
    if($key==='')throw new RuntimeException('Free routing is not configured. Contact AYOO support.');
    return $key;
}
function ayooFreeRouteReserveCredit(string $base):void {
    // Quota shares provider Free plan with the independent address-lookup cap
    // (2400 address requests + 450 road requests = 2850 of 3000 credits/day).
    $path=$base.'/geoapify-road-budget-'.gmdate('Ymd').'.json';
    $handle=@fopen($path,'c+');
    if(!$handle)throw new RuntimeException('Free route budget storage unavailable.');
    try {
        if(!flock($handle,LOCK_EX))throw new RuntimeException('Free route budget storage unavailable.');
        rewind($handle);
        $budget=json_decode(stream_get_contents($handle)?:'',true);
        if(!is_array($budget))$budget=['count'=>0,'seconds'=>[]];
        $now=time();
        $events=array_values(array_filter((array)($budget['seconds']??[]),static fn($t)=>is_numeric($t)&&(int)$t>=$now-1));
        if((int)($budget['count']??0)>=450||count($events)>=1)throw new RuntimeException('Free routing quota is temporarily exhausted. Please try again later.');
        $budget=['count'=>(int)($budget['count']??0)+1,'seconds'=>array_merge($events,[$now])];
        rewind($handle);ftruncate($handle,0);
        if(fwrite($handle,json_encode($budget,JSON_THROW_ON_ERROR))===false||!fflush($handle))
            throw new RuntimeException('Free route budget storage unavailable.');
    } finally {
        flock($handle,LOCK_UN);fclose($handle);
    }
}
/** Returns [distance_meters, duration_seconds, source, encoded_polyline, route_token].
 * $geometry=true is for rider navigation; pure fee and dispatch distance uses false.
 */
function ayooFreeRoadRoute(float $aLat,float $aLng,float $bLat,float $bLng,bool $geometry=false,string $mode='motorcycle'):array {
    if(!in_array($mode,['motorcycle','bicycle'],true))throw new InvalidArgumentException('Unsupported routing vehicle.');
    if(!ayooFreeRoutePoint($aLat,$aLng)||!ayooFreeRoutePoint($bLat,$bLng))
        throw new RuntimeException('Pickup or delivery map pin is invalid.');
    // Exact same valid GPS point is a zero-distance trip. Do not burn a
    // routing credit or reject the booking for a provider's zero-length route.
    if(!$geometry&&$aLat===$bLat&&$aLng===$bLng)
        return ['distance_meters'=>0,'duration_seconds'=>0,'source'=>'same_gps_point','encoded_polyline'=>'','route_token'=>'','instructions'=>[]];
    // Do not send inter-island/nationwide queries to the paid metered provider.
    $radius=6371008.8;
    $dLat=deg2rad($bLat-$aLat);$dLng=deg2rad($bLng-$aLng);
    $h=sin($dLat/2)**2+cos(deg2rad($aLat))*cos(deg2rad($bLat))*sin($dLng/2)**2;
    if(2*$radius*atan2(sqrt($h),sqrt(max(0,1-$h)))>75000)
        throw new RuntimeException('The selected route is outside the AYOO delivery area.');
    $base=dirname(__DIR__,2).'/storage/runtime';
    if(!is_dir($base)&&!@mkdir($base,0770,true)&&!is_dir($base))
        throw new RuntimeException('Free route cache is unavailable.');
    $keyData=[$mode,round($aLat,5),round($aLng,5),round($bLat,5),round($bLng,5),$geometry];
    $hash=hash('sha256',json_encode($keyData,JSON_THROW_ON_ERROR));
    $dir=$base.'/free-road-routes';
    if(!is_dir($dir)&&!@mkdir($dir,0770,true)&&!is_dir($dir))
        throw new RuntimeException('Free route cache is unavailable.');
    $cache=$dir.'/'.$hash.'.json';
    $data=@file_get_contents($cache);
    $cached=is_string($data)?json_decode($data,true):null;
    if(is_array($cached)&&time()-(int)($cached['cached_at']??0)<=($geometry?90:21600)
       &&($cached['distance_meters']??0)>0&&($cached['duration_seconds']??0)>0){
        unset($cached['cached_at']);
        return $cached;
    }
    $apiKey=ayooFreeRouteKey();
    if(!function_exists('curl_init'))throw new RuntimeException('Routing transport unavailable.');
    ayooFreeRouteReserveCredit($base);
    $params=['waypoints'=>sprintf('%.6f,%.6f|%.6f,%.6f',$aLat,$aLng,$bLat,$bLng),
        'mode'=>$mode,'format'=>'json','units'=>'metric','apiKey'=>$apiKey];
    if($geometry)$params['details']='polyline5';
    $url='https://api.geoapify.com/v1/routing?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,
        CURLOPT_TIMEOUT=>9,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))
        curl_setopt($ch,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
    $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if(!is_string($body)||$status!==200)
        throw new RuntimeException('Road route temporarily unavailable. No estimated delivery charge was made.');
    $decoded=json_decode($body,true);
    $route=$decoded['results'][0]??null;
    $meters=is_array($route)?($route['distance']??null):null;
    $seconds=is_array($route)?($route['time']??null):null;
    if(!is_numeric($meters)||!is_numeric($seconds)||$meters<=0||$meters>150000||$seconds<=0)
        throw new RuntimeException('No valid road route found. Confirm pickup and drop-off pins.');
    $steps=[];
    if($geometry)foreach((array)($route['legs']??[]) as $leg){
        foreach((array)($leg['steps']??[]) as $step){
            if(!is_array($step))continue;
            $text=trim((string)($step['instruction']['text']??''));
            if($text==='')continue;
            $steps[]=['instruction'=>mb_substr($text,0,240),
                'distance_meters'=>(int)round(max(0,(float)($step['distance']??0))),
                'from_index'=>(int)($step['from_index']??0),
                'to_index'=>(int)($step['to_index']??0)];
            if(count($steps)>=250)break 2;
        }
    }
    $out=['distance_meters'=>(int)round((float)$meters),
        'duration_seconds'=>(int)ceil((float)$seconds),
        'source'=>'geoapify_'.$mode.'_road',
        'encoded_polyline'=>$geometry?(string)($route['polyline5']??''):'',
        'route_token'=>'','instructions'=>$steps];
    if($geometry&&$out['encoded_polyline']==='')throw new RuntimeException('Road route geometry unavailable.');
    $stored=$out+['cached_at'=>time()];
    $tmp=@tempnam($dir,'route-');
    if($tmp!==false){
        if(@file_put_contents($tmp,json_encode($stored,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX)!==false)
            @rename($tmp,$cache);
        else @unlink($tmp);
    }
    return $out;
}
