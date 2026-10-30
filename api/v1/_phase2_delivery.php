<?php
/** AYOO Phase 2: TEST-only browser pricing and rider dispatch. No real payout integration. */
declare(strict_types=1);
require_once __DIR__.'/_phase1_financial.php';
require_once __DIR__.'/_delivery_merge.php';
require_once dirname(__DIR__,2).'/config/environment.php';

function ayooPhase2Enabled(): bool { return ayooEnvironmentIsTest() && ayooEnv('AYOO_PHASE2_DELIVERY_ENABLED','1') === '1'; }
function ayooPhase2Coords(?float $lat, ?float $lng): bool {
 return $lat!==null && $lng!==null && is_finite($lat) && is_finite($lng) && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && !($lat===0.0 && $lng===0.0);
}
function ayooPhase2Settings(PDO $pdo): array {
 if(!ayooPhase2Enabled()) throw new RuntimeException('Phase 2 is disabled in LIVE mode.');
 try {$s=ayooPhase1Settings($pdo);} catch(Throwable $e) { throw new RuntimeException('Import AYOO Phase 1 and Phase 2 migrations into the TEST database first.',0,$e); }
 foreach(['base_delivery_fee','included_delivery_km','additional_started_km_fee','max_delivery_distance_km','rider_search_max_radius_km','rider_search_expansion_step_km','rider_search_expansion_seconds','rider_max_pickup_incentive_php'] as $k) if(!isset($s[$k])) throw new RuntimeException('Phase 2 migration is required (missing '.$k.').');
 return $s;
}
/** Returned provider data is NOT persisted as route cache. Financial snapshot persists approved meters. */
function ayooPhase2Route(float $originLat, float $originLng, float $destLat, float $destLng): array {
 if(!ayooPhase2Coords($originLat,$originLng)||!ayooPhase2Coords($destLat,$destLng))throw new RuntimeException('Store or delivery location is invalid. Update the map pin.');
 static $memo=[];
 $index=implode(':',[$originLat,$originLng,$destLat,$destLng]);
 if(isset($memo[$index]))return $memo[$index];
 // Mock transport is permitted ONLY in CLI test runner, never in web requests.
 if(PHP_SAPI==='cli' && isset($GLOBALS['ayooPhase2RouteTransport']) && is_callable($GLOBALS['ayooPhase2RouteTransport'])) {
  $result=($GLOBALS['ayooPhase2RouteTransport'])($originLat,$originLng,$destLat,$destLng);
 } else {
  $key=ayooEnv('GOOGLE_ROUTES_API_KEY',ayooEnv('GOOGLE_MAPS_API_KEY'));
  if($key==='')throw new RuntimeException('Google Routes API key is not configured. Ask the administrator to enable Routes API.');
  $payload=json_encode(['origin'=>['location'=>['latLng'=>['latitude'=>$originLat,'longitude'=>$originLng]]], 'destination'=>['location'=>['latLng'=>['latitude'=>$destLat,'longitude'=>$destLng]]], 'travelMode'=>'DRIVE','routingPreference'=>'TRAFFIC_UNAWARE','computeAlternativeRoutes'=>false,'languageCode'=>'en','units'=>'METRIC'],JSON_THROW_ON_ERROR);
  if(!function_exists('curl_init')) throw new RuntimeException('PHP cURL is required for Google Routes API.');
  $handle=curl_init('https://routes.googleapis.com/directions/v2:computeRoutes');
  curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Goog-Api-Key: '.$key,'X-Goog-FieldMask: routes.distanceMeters,routes.duration'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,CURLOPT_FOLLOWLOCATION=>false]);
  // Local WAMP can inherit a stale machine proxy that blocks Google while the
  // browser itself still has internet access. Keep hosting proxy behavior intact.
  if(strtolower(ayooEnv('APP_ENV'))==='local')curl_setopt_array($handle,[CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'routes.googleapis.com']);
  if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA'))curl_setopt($handle,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
  $body=curl_exec($handle);$status=(int)curl_getinfo($handle,CURLINFO_HTTP_CODE);curl_close($handle);
  if(!is_string($body)||$status!==200)throw new RuntimeException('Road routing is temporarily unavailable. No estimated or straight-line fee will be used.');
  $decoded=json_decode($body,true);
  $route=$decoded['routes'][0]??null;
  if(!is_array($route))throw new RuntimeException('No drivable route was found between the selected locations.');
  $result=['distance_meters'=>$route['distanceMeters']??null,'duration_seconds'=>isset($route['duration'])?(float)rtrim((string)$route['duration'],'s'):null];
 }
 $meters=$result['distance_meters']??null;$duration=$result['duration_seconds']??null;
 if(!is_numeric($meters)||(int)$meters<0||(int)$meters>1000000||(float)$meters!==(float)(int)$meters)throw new RuntimeException('Road route distance is unavailable.');
 if($duration!==null&&(!is_numeric($duration)||!is_finite((float)$duration)||(float)$duration<0))throw new RuntimeException('Invalid route travel time.');
 return $memo[$index]=['distance_meters'=>(int)$meters,'duration_seconds'=>$duration===null?null:(int)ceil((float)$duration),'source'=>'google_routes_road'];
}
function ayooPhase2Cents(float $amount): int {
 if(!is_finite($amount)||$amount<0||$amount>10000000) throw new RuntimeException('Amount out of range.');
 return (int)round($amount*100,0,PHP_ROUND_HALF_UP);
}
function ayooPhase2Cash(int $cents): float {return $cents/100.0;}
function ayooPhase2StorePrice(array $settings,float $subtotal,int $meters,bool $applyFixedPlatform,?string $vendorRate=null): array {
 $km=$meters/1000.0;
 $finance=ayooP3Calculate($settings,number_format($subtotal,2,'.',''),$meters,0,['fixed_platform'=>$applyFixedPlatform,'vendor_rate'=>$vendorRate??$settings['vendor_commission_pct']]);
 return ['distance_km'=>$km,'distance_meters'=>$meters,'delivery_fee'=>$finance['delivery_fee'],'customer_platform_fee'=>$finance['customer_platform_fee'],
  'vendor_commission'=>$finance['vendor_commission'],'rider_commission'=>$finance['rider_commission'],'vendor_net'=>$finance['vendor_net_payout'],
  'rider_earning'=>$finance['rider_base_earnings'],'total'=>$finance['customer_total_payment'],'commission_rate'=>$finance['vendor_commission_rate'],
  'commission'=>$finance['vendor_commission'],'rider_commission_rate'=>$finance['rider_commission_rate'], 'ayoo_gross_revenue'=>$finance['ayoo_gross_revenue'],
  'vendor_commission_enabled'=>($settings['vendor_commission_enabled']??'1')!=='0'?1:0,'rider_commission_enabled'=>($settings['rider_commission_enabled']??'1')!=='0'?1:0,
  'platform_fee_scope'=>$settings['customer_platform_fee_scope']??'per_checkout','discount_amount'=>0.0,'route_source'=>'google_routes_road'];
}
/** Road pricing and central financial engine are shared across quote, COD and PayMongo snapshot. */
function ayooPhase2ApplyStores(PDO $pdo,array $groups,array $fulfillment,?float $lat,?float $lng,?array $settingsOverride=null): array {
 if($settingsOverride!==null && PHP_SAPI!=='cli')throw new LogicException('Test settings override is unavailable in web requests.');
 $settings=$settingsOverride??ayooPhase2Settings($pdo);
 if($settingsOverride===null)foreach(['vendor_commission_enabled','rider_commission_enabled','customer_platform_fee_scope','customer_platform_fee_min','customer_platform_fee_max'] as $key)if(!isset($settings[$key]))throw new RuntimeException('Import Phase 3 TEST migration before enabling the updated checkout (missing '.$key.').');
 $atUtc=gmdate('Y-m-d H:i:s');$version=$settingsOverride!==null?null:ayooP3SettingsVersion($pdo,$atUtc);
 ksort($groups,SORT_NUMERIC);
 $count=count($groups);$stores=[];$subtotalC=0;$deliveryC=0;$platformC=0;$totalC=0;
 foreach($groups as $g) {
  if(function_exists('ayooValidateScheduledStore'))ayooValidateScheduledStore($g,$fulfillment);
  if(empty($g['merge_parent_id']) && (float)$g['subtotal']<(float)($g['minimum_order']??0))throw new RuntimeException('Store does not meet its minimum order.');
  $override=$settingsOverride!==null?['rate'=>$settings['vendor_commission_pct'],'overridden'=>false]:ayooP3VendorRate($pdo,(int)$g['vendor_id'],$settings,$atUtc);
  if(($fulfillment['fulfillment_method']??'delivery')==='pickup'){
   $base=ayooPhase2StorePrice($settings,(float)$g['subtotal'],0,$stores===[],$override['rate']);
   $base['delivery_fee']=0.0;$base['distance_km']=0.0;$base['distance_meters']=0;$base['rider_earning']=0.0;$base['rider_commission']=0.0;
   $base['total']=ayooPhase2Cash(ayooPhase2Cents((float)$g['subtotal'])+ayooPhase2Cents($base['customer_platform_fee']));$base['ayoo_gross_revenue']=ayooPhase2Cash(ayooPhase2Cents((float)$base['vendor_commission'])+ayooPhase2Cents((float)$base['customer_platform_fee']));$base['route_source']='pickup';
  } else {
   if(!ayooPhase2Coords($lat,$lng)||!ayooPhase2Coords($g['latitude']??null,$g['longitude']??null))throw new RuntimeException('Set a valid delivery and vendor map pin.');
   $route=ayooPhase2Route((float)$g['latitude'],(float)$g['longitude'],(float)$lat,(float)$lng);
   $base=ayooPhase2StorePrice($settings,(float)$g['subtotal'],$route['distance_meters'],$stores===[],$override['rate']);
   $base['route_duration_seconds']=$route['duration_seconds'];
  }
  if (!empty($g['merge_parent_id']) && ($fulfillment['fulfillment_method']??'delivery')==='delivery') {
   $base['delivery_fee']=0.0;
   $base['rider_earning']=0.0;
   $base['rider_commission']=0.0;
   $base['rider_base_earning']=0.0;
   $base['total']=ayooPhase2Cash(ayooPhase2Cents((float)$g['subtotal'])+ayooPhase2Cents((float)$base['customer_platform_fee']));
   $base['ayoo_gross_revenue']=ayooPhase2Cash(ayooPhase2Cents((float)$base['vendor_commission'])+ayooPhase2Cents((float)$base['customer_platform_fee']));
   $base['merged_delivery']=true;
  }
  $base['vendor_override_applied']=$override['overridden']?1:0;
  $base['settings_version_id']=$version;
  $base['p3_quoted_at']=$atUtc;
  $stores[]=array_merge($g,$base);
  $subtotalC+=ayooPhase2Cents((float)$g['subtotal']);$deliveryC+=ayooPhase2Cents((float)$base['delivery_fee']);$platformC+=ayooPhase2Cents((float)$base['customer_platform_fee']);$totalC+=ayooPhase2Cents((float)$base['total']);
 }
 // One checkout-wide fee, including minimum/maximum, if CEO selects PER CHECKOUT.
 if($stores && ($settings['customer_platform_fee_scope']??'per_checkout')==='per_checkout') {
  $overall=ayooP3Calculate($settings,ayooPhase2Cash($subtotalC),0,0,['fixed_platform'=>true]);
  $desired=ayooPhase2Cents($overall['customer_platform_fee']);
  $allocated=0;
  $previousTotal=$totalC;
  foreach($stores as $i=>&$store){
   $before=ayooPhase2Cents((float)$store['customer_platform_fee']);
   // Pro-rata redistribution always stays nonnegative, even when a strict global cap is set.
   $after=$i===count($stores)-1 ? $desired-$allocated : ($platformC>0 ? intdiv($before*$desired,$platformC) : ($i===0?$desired:0));
   $allocated+=$after;$delta=$after-$before;
   $store['customer_platform_fee']=ayooPhase2Cash($after);
   $store['total']=ayooPhase2Cash(ayooPhase2Cents((float)$store['total'])+$delta);
   $store['ayoo_gross_revenue']=ayooPhase2Cash(ayooPhase2Cents((float)$store['ayoo_gross_revenue'])+$delta);
  }
  unset($store);
  $platformC=$desired;$totalC=$previousTotal+($desired-($previousTotal-$subtotalC-$deliveryC));
 }
 return [...$fulfillment,'store_count'=>$count,'multi_store'=>$count>1,'subtotal'=>ayooPhase2Cash($subtotalC),'delivery_fee'=>ayooPhase2Cash($deliveryC),'customer_platform_fee'=>ayooPhase2Cash($platformC),'discount_amount'=>0.0,'total'=>ayooPhase2Cash($totalC),'stores'=>$stores];
}
function ayooPhase2Fingerprint(array $snapshot): string {
 $groups=[];
 foreach(($snapshot['stores']??[]) as $s){
  $items=[];foreach(($s['items']??[]) as $i)$items[]=[(int)$i['product_id'],(int)$i['quantity'],ayooPhase2Cents((float)$i['unit_price'])];
  usort($items,fn($a,$b)=>$a[0]<=>$b[0]);$groups[]=[(int)$s['vendor_id'],$items];
 }
 usort($groups,fn($a,$b)=>$a[0]<=>$b[0]);
 return hash('sha256',json_encode([$groups,$snapshot['fulfillment_method']??'delivery',$snapshot['scheduled_for']??null,$snapshot['destination_latitude']??null,$snapshot['destination_longitude']??null,$snapshot['total']??null],JSON_THROW_ON_ERROR));
}
function ayooPhase2AssertClientPrice(array $input,array $snapshot): void {
 if(!isset($input['quoted_total'])||!is_numeric($input['quoted_total'])||ayooPhase2Cents((float)$input['quoted_total'])!==ayooPhase2Cents((float)$snapshot['total']))throw new RuntimeException('Delivery price changed. Refresh the cart to review the final price before confirming.');
}
function ayooPhase2Record(PDO $pdo,int $orderId,array $store,string $fingerprint):void {
 $pdo->prepare('INSERT INTO ayoo_phase2_order_financials(order_id,quote_fingerprint,quote_created_at,quote_distance_meters,delivery_fee,platform_fee,vendor_commission,rider_commission,rider_base_earning,vendor_net) VALUES(?, ?,UTC_TIMESTAMP(),?,?,?,?,?,?,?)')
 ->execute([$orderId,$fingerprint,(int)$store['distance_meters'],(float)$store['delivery_fee'],(float)$store['customer_platform_fee'],(float)$store['vendor_commission'],(float)$store['rider_commission'],(float)$store['rider_earning'],(float)$store['vendor_net']]);
 if(isset($store['p3_quoted_at'])) ayooP3Record($pdo,$orderId,$store,$fingerprint);
}
function ayooPhase2DispatchRadius(array $settings,int $seconds):float {
 $initial=(float)$settings['rider_search_radius_km'];$max=(float)$settings['rider_search_max_radius_km'];$step=(float)$settings['rider_search_expansion_step_km'];$window=max(1,(int)$settings['rider_search_expansion_seconds']);
 return min($max,$initial+(int)floor(max(0,$seconds)/$window)*$step);
}
function ayooPhase2NoRiderSeconds(array $settings):int {
 $initial=(float)$settings['rider_search_radius_km'];$max=(float)$settings['rider_search_max_radius_km'];$step=max(0.001,(float)$settings['rider_search_expansion_step_km']);$interval=max(1,(int)$settings['rider_search_expansion_seconds']);
 return (int)ceil(max(0,$max-$initial)/$step)*$interval+$interval; // allow final-radius offer window
}
function ayooPhase2PickupPay(array $settings,int $meters):float {
 $km=$meters/1000.0;$calc=ayooPhase1Calculate($settings,0,0,$km);
 return min((float)$settings['rider_max_pickup_incentive_php'],(float)$calc['pickup_incentive']);
}
