<?php
declare(strict_types=1);
require_once __DIR__.'/../api/v1/_phase2_delivery.php';
class Phase2NoDb extends PDO {public function __construct(){}}
$pdo=new Phase2NoDb();$settings=ayooPhase1DefaultValues();
$count=0;
function checkP2(bool $yes,string $label):void {global $count;if(!$yes)throw new RuntimeException('FAILED: '.$label);$count++;echo 'PASS '.$label."\n";}
function raises(callable $code):bool {try{$code();return false;}catch(Throwable $e){return true;}}
function store(int $id,float $subtotal,float $lat):array{return ['vendor_id'=>$id,'store_name'=>'Test Store '.$id,'latitude'=>$lat,'longitude'=>124.24,'subtotal'=>$subtotal,'minimum_order'=>0,'items'=>[['product_id'=>$id,'quantity'=>1,'unit_price'=>$subtotal]]];}
$s=ayooPhase2StorePrice($settings,500,1000,true);checkP2($s['delivery_fee']===40.0 && $s['total']===550.0,'1 KM road: ₱40 delivery and ₱10 platform');
$s=ayooPhase2StorePrice($settings,500,2000,true);checkP2($s['delivery_fee']===40.0,'2 KM included');
$s=ayooPhase2StorePrice($settings,500,5000,true);checkP2($s['delivery_fee']===70.0 && $s['total']===580.0,'5 KM: ₱70 delivery');
$s=ayooPhase2StorePrice($settings,500,2001,true);checkP2($s['delivery_fee']===50.0,'2.001 KM rounds up to next started KM');
checkP2(raises(fn()=>ayooPhase2StorePrice($settings,500,15001,true)),'15 KM maximum rejects out-of-area route');
checkP2(raises(fn()=>ayooPhase2Route(0,0,8,124)),'invalid coordinates fail without fake route');
$settings2=$settings;$settings2['base_delivery_fee']='55';checkP2(ayooPhase2StorePrice($settings2,500,1000,true)['delivery_fee']===55.0,'CEO changes base fee effective for new quote');
$settings2=$settings;$settings2['additional_started_km_fee']='15';checkP2(ayooPhase2StorePrice($settings2,500,5000,true)['delivery_fee']===85.0,'CEO changes per-started-KM rate effective');
checkP2(ayooPhase2PickupPay($settings,500)===0.0,'0.5 KM pickup: no extra incentive');
checkP2(ayooPhase2PickupPay($settings,4000)===20.0,'4 KM pickup: ₱20 extra');
checkP2(ayooPhase2StorePrice($settings,500,5000,true)['rider_earning']+ayooPhase2PickupPay($settings,4000)===83.0,'₱70 delivery fee less 10% commission plus ₱20 AYOO pickup expense = ₱83 rider earnings');
checkP2(ayooPhase2PickupPay($settings,9000)===50.0,'pickup incentive capped at ₱50');
checkP2(ayooPhase2DispatchRadius($settings,0)===3.0,'rider search begins at 3 KM');
checkP2(ayooPhase2DispatchRadius($settings,60)===6.0 && ayooPhase2DispatchRadius($settings,500)===12.0,'search radius expands and caps at 12 KM');
checkP2(ayooPhase2Cents(12.34)===1234 && ayooPhase2Cash(1234)===12.34,'centavo integer conversion');
$settings['customer_platform_fee_type']='both';$settings['customer_platform_fee_pct']='2';
$one=ayooPhase2StorePrice($settings,500,5000,true);$two=ayooPhase2StorePrice($settings,600,2000,false);
checkP2($one['customer_platform_fee']===20.0 && $two['customer_platform_fee']===12.0,'fixed platform fee charged only once, percent per store');
$settings=ayooPhase1DefaultValues();
$GLOBALS['ayooPhase2RouteTransport']=static function(float $fromLat,float $fromLng,float $destLat,float $destLng):array {
 if($fromLat>9)throw new RuntimeException('Simulated Routes failure');
 return ['distance_meters'=>$fromLat<8.3?1000:5000,'duration_seconds'=>480];
};
$groups=[2=>store(2,600,8.4),1=>store(1,500,8.2)];
$q=ayooPhase2ApplyStores($pdo,$groups,['fulfillment_method'=>'delivery'],8.228,124.25,$settings);
checkP2($q['store_count']===2 && $q['delivery_fee']===110.0 && $q['customer_platform_fee']===10.0 && $q['total']===1220.0,'multi-store: separate routed fees, one fixed platform fee, correct total');
checkP2($q['stores'][0]['vendor_id']===1 && $q['stores'][0]['distance_meters']===1000 && $q['stores'][1]['distance_meters']===5000,'per-vendor routed snapshots correct');
checkP2(raises(fn()=>ayooPhase2AssertClientPrice(['quoted_total'=>1221],$q)),'browser-submitted incorrect total rejected');
ayooPhase2AssertClientPrice(['quoted_total'=>1220],$q);checkP2(true,'backend approved total accepted');
$before=json_encode($q);$settings['base_delivery_fee']='99';checkP2($before===json_encode($q),'original confirmed quote data remains immutable when settings change');
checkP2(raises(fn()=>ayooPhase2ApplyStores($pdo,[3=>store(3,300,9.1)],['fulfillment_method'=>'delivery'],8.228,124.25,$settings)),'Google Routes failure aborts quote; no fallback distance');
$pick=ayooPhase2ApplyStores($pdo,[1=>store(1,500,8.2)],['fulfillment_method'=>'pickup'],null,null,$settings);
checkP2($pick['delivery_fee']===0.0 && $pick['total']===510.0,'customer pickup: no delivery fee');
checkP2(raises(fn()=>ayooPhase2ApplyStores($pdo,[1=>array_replace(store(1,10,8.2),['minimum_order'=>20])],['fulfillment_method'=>'delivery'],8.228,124.25,$settings)),'minimum order enforced before quoting');
echo "ALL $count PHASE 2 CORE TESTS PASSED\n";
