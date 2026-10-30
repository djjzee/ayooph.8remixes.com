<?php
declare(strict_types=1);
require_once __DIR__.'/../api/v1/_phase2_delivery.php';
class P3NoDatabase extends PDO {public function __construct(){}}
$pdo=new P3NoDatabase();$s=ayooPhase1DefaultValues();$passes=0;
function pass3(bool $condition,string $label):void {global $passes;if(!$condition)throw new RuntimeException('FAIL: '.$label);$passes++;echo 'PASS '.$label."\n";}
function rejects3(callable $fn):bool {try{$fn();return false;}catch(Throwable $e){return true;}}
function testVendor(int $id,float $subtotal,float $lat):array{return ['vendor_id'=>$id,'store_name'=>'Test Vendor '.$id,'subtotal'=>$subtotal,'minimum_order'=>0,'latitude'=>$lat,'longitude'=>124.25,'items'=>[['product_id'=>$id,'quantity'=>1,'unit_price'=>$subtotal]]];}
$q=ayooP3Calculate($s,'500.00',5000);
pass3($q['customer_total_payment']===580.0,'₱500 food + ₱70 delivery + ₱10 platform = ₱580');
pass3($q['vendor_commission']===75.0 && $q['vendor_net_payout']===425.0,'15% vendor commission ₱75, net ₱425');
pass3($q['rider_commission']===7.0 && $q['rider_base_earnings']===63.0,'10% rider commission ₱7, base ₱63');
pass3($q['ayoo_gross_revenue']===92.0,'platform gross ₱75 + ₱7 + ₱10 = ₱92');
pass3($q['vendor_net_payout']+$q['rider_base_earnings']+$q['ayoo_gross_revenue']===$q['customer_total_payment'],'gross reconciliation ₱425+₱63+₱92=₱580');
$q=ayooP3Calculate($s,'500.00',5000,4000);
pass3($q['pickup_incentive']===20.0 && $q['rider_net_earnings']===83.0,'pickup incentive ₱20 rider receives ₱83');
pass3($q['customer_total_payment']===580.0 && $q['estimated_platform_margin']===72.0,'pickup not added to customer; AYOO margin ₱72 before other costs');
pass3(ayooP3Calculate($s,'500.00',1000)['delivery_fee']===40.0,'one road KM base delivery');
pass3(ayooP3Calculate($s,'500.00',2000)['delivery_fee']===40.0,'two road KM included');
pass3(ayooP3Calculate($s,'500.00',2001)['delivery_fee']===50.0,'started kilometer rounds upward');
pass3(ayooP3Calculate($s,'500.00',15001)['within_max_delivery_distance']===false,'max distance check marks invalid');
$s2=$s;$s2['vendor_commission_enabled']='0';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['vendor_commission']===0.0 && $q['vendor_net_payout']===500.0,'vendor commission disabled');
$s2=$s;$s2['rider_commission_enabled']='0';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['rider_commission']===0.0 && $q['rider_base_earnings']===70.0,'rider commission disabled');
$s2=$s;$s2['customer_platform_fee_enabled']='0';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['customer_platform_fee']===0.0 && $q['customer_total_payment']===570.0,'platform fee disabled');
$s2=$s;$s2['vendor_commission_pct']='12';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['vendor_commission']===60.0 && $q['vendor_net_payout']===440.0,'CEO rate updated to 12%');
$q=ayooP3Calculate($s,'500.00',5000,0,['vendor_rate'=>'7.5']);pass3($q['vendor_commission_rate']===7.5 && $q['vendor_commission']===37.5,'vendor rate override used');
$s2=$s;$s2['customer_platform_fee_type']='percentage';$s2['customer_platform_fee_pct']='3';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['customer_platform_fee']===15.0,'percentage platform fee');
$s2['customer_platform_fee_type']='both';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['customer_platform_fee']===25.0,'fixed + percentage platform fee');
$s2['customer_platform_fee_min']='30';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['customer_platform_fee']===30.0,'platform minimum');
$s2['customer_platform_fee_max']='32';$s2['customer_platform_fee_fixed']='30';$q=ayooP3Calculate($s2,'500.00',5000);pass3($q['customer_platform_fee']===32.0,'platform fee maximum');
pass3(rejects3(fn()=>ayooP3Calculate($s2,'500.00',5000,0,['vendor_rate'=>'101'])),'invalid vendor override >100 denied');
pass3(rejects3(fn()=>ayooP3Money('123.456')),'too many centavo digits denied');
pass3(rejects3(fn()=>ayooP3Money('-1')),'negative money denied');
pass3(rejects3(fn()=>ayooP3Money(INF)),'nonfinite amount denied');
pass3(rejects3(fn()=>ayooP3Calculate($s2,'500.00',-5)),'negative route distance denied');
pass3(rejects3(fn()=>ayooP3CheckoutRequestKey('garbage')),'idempotency identifier validated');
pass3(ayooP3CheckoutRequestKey('123e4567-e89b-42d3-a456-426614174000')==='123e4567-e89b-42d3-a456-426614174000','valid idempotency request key');
$store=ayooPhase2StorePrice($s,500,5000,true);$store['subtotal']=500;
pass3(!rejects3(fn()=>ayooP3AssertSnapshot($store)),'snapshot reconciles all allocations');
$bad=$store;$bad['total']=579;pass3(rejects3(fn()=>ayooP3AssertSnapshot($bad)),'tampered/mismatched financial snapshot denied');
// Mock only Google road meters. No real Routes connection or fake browser routing.
$GLOBALS['ayooPhase2RouteTransport']=static fn(float $a,float $b,float $c,float $d):array => ['distance_meters'=>$a<8.3?1000:5000,'duration_seconds'=>300];
$groups=[1=>testVendor(1,500,8.2),2=>testVendor(2,600,8.4)];
$quote=ayooPhase2ApplyStores($pdo,$groups,['fulfillment_method'=>'delivery'],8.22,124.24,$s);
pass3($quote['total']===1220.0 && $quote['customer_platform_fee']===10.0,'two stores one fixed fee');
pass3($quote['stores'][0]['vendor_commission']===75.0&&$quote['stores'][1]['vendor_commission']===90.0,'each vendor has isolated commission');
pass3($quote['stores'][0]['vendor_net']===425.0&&$quote['stores'][1]['vendor_net']===510.0,'isolated vendor net earnings');
$s2=$s;$s2['customer_platform_fee_scope']='per_store';$quote=ayooPhase2ApplyStores($pdo,$groups,['fulfillment_method'=>'delivery'],8.22,124.24,$s2);
pass3($quote['customer_platform_fee']===20.0 && $quote['total']===1230.0,'per-store platform fee two stores');
$s2=$s;$s2['customer_platform_fee_max']='3';$quote=ayooPhase2ApplyStores($pdo,$groups,['fulfillment_method'=>'delivery'],8.22,124.24,$s2);
pass3($quote['customer_platform_fee']===3.0 && $quote['total']===1213.0,'per-checkout fee cap across two stores');
pass3(array_sum(array_column($quote['stores'],'customer_platform_fee'))===3.0 && min(array_column($quote['stores'],'customer_platform_fee'))>=0,'cap allocation stays non-negative');
$s2=$s;$s2['customer_platform_fee_min']='15';$quote=ayooPhase2ApplyStores($pdo,$groups,['fulfillment_method'=>'delivery'],8.22,124.24,$s2);
pass3($quote['customer_platform_fee']===15.0 && $quote['total']===1225.0,'per-checkout fee floor');
$before=json_encode($quote);$s2['vendor_commission_pct']='12';pass3(json_encode($quote)===$before,'snapshots not rewritten when settings change');
pass3(rejects3(fn()=>ayooPhase2AssertClientPrice(['quoted_total'=>1200],$quote)),'frontend-submitted wrong totals rejected');
pass3(rejects3(fn()=>ayooP3Calculate($s,'500.00',5000,0,['discount_cents'=>-1])),'invalid discount disallowed');
pass3(ayooP3Calculate($s,'0.01',1000)['vendor_commission']===0.0,'fractional commission rounding deterministic');
echo "ALL $passes PHASE 3 CALCULATION TESTS PASSED\n";
