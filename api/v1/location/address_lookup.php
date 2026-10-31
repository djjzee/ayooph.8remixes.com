<?php
declare(strict_types=1);
/**
 * AYOO universal address lookup — server-side Geoapify proxy.
 * Keep GEOAPIFY_API_KEY in protected Namecheap/server environment config, NEVER in Git or Android.
 * No Google Places fallback; this endpoint cannot trigger Google Maps billing.
 */
require_once dirname(__DIR__,3).'/config/environment.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function ayooAddressReply(int $status,array $data):never {
    http_response_code($status);
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooAddressReply(405,['ok'=>false,'error'=>'method_not_allowed']);
$mode=(string)($_GET['mode']??'autocomplete');
if(!in_array($mode,['autocomplete','search','reverse'],true))ayooAddressReply(422,['ok'=>false,'error'=>'invalid_mode']);
$apiKey=trim((string)ayooEnv('GEOAPIFY_API_KEY',''));
// For shared hosting where PHP environment variables are unavailable, create this
// LOCAL, UNTRACKED PHP file on the server: <?php return 'YOUR_GEOAPIFY_KEY';
// It must never be committed to GitHub. Direct web requests output no secret.
$localKeyFile=dirname(__DIR__,3).'/config/geoapify.local.php';
if($apiKey===''&&is_file($localKeyFile)){
    $localKey=require $localKeyFile;
    if(is_string($localKey))$apiKey=trim($localKey);
}
if($apiKey==='')ayooAddressReply(503,['ok'=>false,'error'=>'geoapify_not_configured','message'=>'Address search is not configured yet; select the exact location on the map.']);
$params=['format'=>'json','limit'=>'5','lang'=>'en','apiKey'=>$apiKey];
if($mode==='reverse'){
    $lat=filter_var($_GET['lat']??null,FILTER_VALIDATE_FLOAT);
    $lng=filter_var($_GET['lng']??null,FILTER_VALIDATE_FLOAT);
    if($lat===false||$lng===false||$lat<4||$lat>22||$lng<116||$lng>127)ayooAddressReply(422,['ok'=>false,'error'=>'invalid_philippine_coordinates']);
    $params['lat']=(string)$lat;$params['lon']=(string)$lng;
}else{
    $query=trim((string)($_GET['text']??''));
    if(strlen($query)<3||strlen($query)>280)ayooAddressReply(422,['ok'=>false,'error'=>'invalid_query']);
    $params['text']=$query;$params['filter']='countrycode:ph';
    $lat=filter_var($_GET['lat']??null,FILTER_VALIDATE_FLOAT);$lng=filter_var($_GET['lng']??null,FILTER_VALIDATE_FLOAT);
    if($lat!==false&&$lng!==false&&$lat>=4&&$lat<=22&&$lng>=116&&$lng<=127)
        $params['bias']='proximity:'.$lng.','.$lat;
}
// Bounded, server-wide free-tier budget: max 2400 calls/day, 4/sec, and 40/min/IP.
// Fail closed if storage is unavailable to avoid unexpected provider charges.
$base=dirname(__DIR__,3).'/storage/runtime';
if(!is_dir($base)&&!@mkdir($base,0770,true)&&!is_dir($base))ayooAddressReply(503,['ok'=>false,'error'=>'rate_limit_storage_unavailable']);
$file=$base.'/geoapify-usage-'.gmdate('Ymd').'.json';
$fp=@fopen($file,'c+');
if(!$fp)ayooAddressReply(503,['ok'=>false,'error'=>'rate_limit_storage_unavailable']);
try {
    if(!flock($fp,LOCK_EX))ayooAddressReply(503,['ok'=>false,'error'=>'rate_limit_storage_unavailable']);
    $raw=stream_get_contents($fp);
    $usage=is_string($raw)?json_decode($raw,true):null;
    if(!is_array($usage))$usage=['count'=>0,'seconds'=>[],'ips'=>[]];
    $now=time();$ip=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
    $usage['seconds']=array_values(array_filter((array)($usage['seconds']??[]),static fn($t)=>is_numeric($t)&&(int)$t>=$now-1));
    $ips=[];foreach((array)($usage['ips']??[]) as $key=>$events){
        $keep=array_values(array_filter((array)$events,static fn($t)=>is_numeric($t)&&(int)$t>=$now-60));
        if($keep)$ips[$key]=$keep;
    }
    $usage['ips']=$ips;
    if((int)($usage['count']??0)>=2400||count($usage['seconds'])>=4||count($usage['ips'][$ip]??[])>=40)
        ayooAddressReply(429,['ok'=>false,'error'=>'address_lookup_limit','message'=>'Address suggestions are temporarily limited. Use the manual map pin.']);
    $usage['count']=(int)($usage['count']??0)+1;
    $usage['seconds'][]=$now;$usage['ips'][$ip][]=$now;
    rewind($fp);ftruncate($fp,0);fwrite($fp,json_encode($usage));fflush($fp);
}finally {
    flock($fp,LOCK_UN);fclose($fp);
}
if(!function_exists('curl_init'))ayooAddressReply(503,['ok'=>false,'error'=>'transport_unavailable']);
$url='https://api.geoapify.com/v1/geocode/'.$mode.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
$ch=curl_init($url);
curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
$result=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
if(!is_string($result)||$status!==200)ayooAddressReply(503,['ok'=>false,'error'=>'provider_unavailable','message'=>'Address search is temporarily unavailable; use the manual map pin.']);
$decoded=json_decode($result,true);
$rows=[];
foreach((array)($decoded['results']??[]) as $entry){
    if(!is_array($entry))continue;
    $lat=$entry['lat']??null;$lng=$entry['lon']??null;
    if(!is_numeric($lat)||!is_numeric($lng)||$lat<4||$lat>22||$lng<116||$lng>127)continue;
    if(strtolower((string)($entry['country_code']??'ph'))!=='ph')continue;
    $name=trim((string)($entry['formatted']??''));
    if($name==='')continue;
    $rows[]=['formatted'=>$name,'line1'=>(string)($entry['address_line1']??$name),'line2'=>(string)($entry['address_line2']??''),'lat'=>(float)$lat,'lng'=>(float)$lng,'city'=>(string)($entry['city']??''),'province'=>(string)($entry['state']??''),
        'street'=>(string)($entry['street']??''),'housenumber'=>(string)($entry['housenumber']??''),
        'result_type'=>(string)($entry['result_type']??'unknown'),
        'match_type'=>(string)($entry['rank']['match_type']??''),
        'confidence'=>isset($entry['rank']['confidence'])?(float)$entry['rank']['confidence']:null];
    if(count($rows)>=5)break;
}
ayooAddressReply(200,['ok'=>true,'results'=>$rows,'provider'=>'geoapify']);
