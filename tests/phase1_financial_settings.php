<?php
declare(strict_types=1);
require_once __DIR__.'/../api/v1/_phase1_financial.php';
$passes=0;
function check(bool $ok,string $title): void {global $passes;if (!$ok) throw new RuntimeException('FAIL '.$title);$passes++;echo "PASS $title\n";}
$s=ayooPhase1DefaultValues();
check(count($s)===51,'all 51 configurable defaults (Phase 1 through Phase 6 additions)');
check($s['vendor_commission_pct']==='15' && $s['rider_commission_pct']==='10','requested commission defaults');
check($s['base_delivery_fee']==='40' && $s['rider_cod_limit']==='2000','delivery/COD defaults');
check($s['automatic_real_money_payout']==='0','automatic payout disabled');
$q=ayooPhase1Calculate($s,500,3.5,1,0);
check($q['customer_total_payment']===570.0,'customer total ₱570');
check($q['vendor_net_payout']===425.0,'vendor receives ₱425 after 15%');
check($q['rider_net_earnings']===54.0,'rider receives ₱54 after 10% deduction');
check($q['ayoo_gross_revenue']===91.0,'AYOO gross ₱91');
check($q['delivery_fee']===60.0 && $q['extra_delivery_started_km']===2,'started KM delivery rounding');
check($q['pickup_incentive']===0.0,'within included pickup radius');
$q=ayooPhase1Calculate($s,500,3.5,3.5,5);
check($q['pickup_incentive']===20.0 && $q['rider_net_earnings']===79.0,'AYOO-funded extra pickup plus tip');
check($q['ayoo_margin_after_pickup_incentive']===71.0,'margin after extra pickup pay');
check(abs($q['customer_total_payment']-($q['vendor_net_payout']+$q['rider_net_earnings']+$q['ayoo_margin_after_pickup_incentive']))<0.001,'balanced totals including tip');
$q=ayooPhase1Calculate($s,300,2,2,0);
check($q['delivery_fee']===40.0 && $q['pickup_incentive']===0.0,'exact included KM no extra charges');
$q=ayooPhase1Calculate($s,300,2.001,2.001,0);
check($q['delivery_fee']===50.0 && $q['pickup_incentive']===10.0,'even fraction extra counts started KM');
$q=ayooPhase1Calculate($s,300,15.01,3.01);
check(!$q['within_max_delivery_distance'] && !$q['within_initial_rider_search_radius'],'distance eligibility flags');
$s['customer_platform_fee_type']='percentage';$s['customer_platform_fee_pct']='2';
$q=ayooPhase1Calculate($s,500,2,1);
check($q['customer_platform_fee']===10.0,'percentage-only customer fee');
$s['customer_platform_fee_type']='both';
$q=ayooPhase1Calculate($s,500,2,1);
check($q['customer_platform_fee']===20.0,'fixed plus percent fee');
check(ayooPhase1Validate('vendor_commission_pct','100')==='100.00','percentage 100 accepted');
foreach ([['vendor_commission_pct','100.01'],['customer_platform_fee_type','bogus'],['base_delivery_fee','-5'],['automatic_real_money_payout','1'],['rider_max_active_jobs','1.5'],['base_delivery_fee','4.999']] as [$k,$v]) {
 try {ayooPhase1Validate($k,$v);$reject=false;}catch(InvalidArgumentException $e){$reject=true;}
 check($reject,'validation rejects '.$k.'='.$v);
}
foreach ([-1,INF,NAN] as $v) {try{ayooPhase1Calculate($s,$v,1,1);$reject=false;}catch(InvalidArgumentException $e){$reject=true;}check($reject,'invalid simulator amounts rejected');}
echo "ALL $passes TESTS PASSED\n";
