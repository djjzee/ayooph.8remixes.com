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
