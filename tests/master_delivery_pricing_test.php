<?php
declare(strict_types=1);
// Test the pure spread guard without bootstrapping the live database.
$source=file_get_contents(dirname(__DIR__).'/api/v1/_pricing.php');
$start=strpos($source,'function ayooMasterDeliverySpreadValid(');
$end=strpos($source,'/** The store pickup point',$start);
if($start===false||$end===false)throw new RuntimeException('Spread guard missing.');
eval(substr($source,$start,$end-$start));
foreach([
 [39,32,2,3,true],
 [35,40,0,0,false],
 [35,32,2,2,false],
 [35,32,2,1,true],
 [35.01,32.01,2,1,true],
] as [$customer,$rider,$reserve,$minimum,$expected]){
 $actual=ayooMasterDeliverySpreadValid(['customer_base'=>$customer,'rider_base'=>$rider,'cost_reserve'=>$reserve,'minimum_margin'=>$minimum]);
 if($actual!==$expected)throw new RuntimeException('Incorrect delivery spread result.');
}
if(!str_contains($source,'ayooMasterDeliveryProfileForPoint($pdo,$originLat,$originLng)'))throw new RuntimeException('City profile not wired to quote.');
echo "PASS: delivery spread and quote integration checks\n";

 // Isolate the real billable-distance and vehicle fare helpers without live bootstrap.
 $start=strpos($source,'function ayooMasterVehicleFareAffordable(');
 $end=strpos($source,'function ayooMasterDeliveryProfile(',$start);
 if($start===false||$end===false)throw new RuntimeException('Billable fare helpers missing.');
 eval(substr($source,$start,$end-$start));
 $p=['distance_mode'=>'proportional','included_km'=>1.0,'customer_base'=>30.0,'rider_base'=>25.0,'per_km'=>10.0,'cost_reserve'=>2.0,'minimum_margin'=>3.0,
 'vehicle_fare'=>['bicycle_base'=>22.0,'bicycle_per_km'=>8.0,'motorcycle_base'=>25.0,'motorcycle_per_km'=>10.0]];
 foreach([[0,30,25],[0.1,30,25],[0.8,30,25],[1,30,25],[1.001,30.01,25.01],[1.5,35,30],[2,40,35],[2.5,45,40],[5,70,65]] as [$km,$customer,$rider]){
  $billed=ayooMasterBillableKm((float)$km,$p);
  if(abs(round($p['customer_base']+$billed*$p['per_km'],2)-$customer)>0.00001||abs(round($p['rider_base']+$billed*$p['per_km'],2)-$rider)>0.00001)throw new RuntimeException('Unexpected fare at '.$km.' km');
  $vehicle=ayooMasterVehicleFareQuote($p,$billed,0.0,(float)$customer,0.0);
  if($vehicle===null||$vehicle['motorcycle_cents']!==(int)round($rider*100)||$vehicle['bicycle_cents']>(int)round(($customer-5)*100))throw new RuntimeException('Vehicle fare funding mismatch at '.$km.' km');
 }
 if(ayooMasterBillableKm(0.8,[])!==1.0||ayooMasterBillableKm(1.1,['distance_mode'=>'started','included_km'=>1])!==2.0)throw new RuntimeException('Legacy billing changed without activation.');
 if(ayooMasterBillableKm(1.5,['distance_mode'=>'proportional','included_km'=>2])!==0.0)throw new RuntimeException('Included distance not respected.');
 echo "PASS: proportional fare boundaries, vehicle affordability and legacy compatibility\n";
