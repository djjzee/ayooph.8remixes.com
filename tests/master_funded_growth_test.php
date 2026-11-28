<?php
declare(strict_types=1);
$root=dirname(__DIR__).'/api/v1/';
require_once $root.'_cod_allocation_policy.php';
$src=file_get_contents($root.'_pricing.php');
$start=strpos($src,'function ayooMasterFundedBonus(');
$end=strpos($src,'function ayooMasterVehicleFareProfile(',$start);
if($start===false||$end===false)throw new RuntimeException('Missing bonus helper');
eval(substr($src,$start,$end-$start));
$fare=['incentive'=>['max_rider_cents'=>5000,'included_pickup_meters'=>1000,'pickup_per_km_cents'=>500,'shopping_cents'=>300,'max_bonus_cents'=>800]];
$cases=[
 [4200,1000,300],[4200,2000,800],[4700,2000,300],[5000,3000,0],[4200,1500,550],
 [4200,-1,0],
];
foreach($cases as [$base,$distance,$expected]){
 if(ayooMasterFundedBonus($fare,$base,$distance)!==$expected)throw new RuntimeException('Funded incentive test failed');
}
if(ayooMasterFundedBonus([],4200,2000)!==0)throw new RuntimeException('Legacy orders cannot acquire a bonus');
$claim=['rider_id'=>3,'amount_cents'=>2000,'status'=>'declared'];
if(!ayooCodRetailRetainable($claim,207,2000,3))throw new RuntimeException('Receipt-matched rider advance not recognized');
if(ayooCodRetailRetainable($claim,207,2000,4))throw new RuntimeException('Wrong rider retained retail');
if(ayooCodRetailRetainable($claim,207,2100,3))throw new RuntimeException('Mismatched receipt retained retail');
$claim['status']='reimbursed';$claim['reimbursement_reference']='external-payment-reference';
if(ayooCodRetailRetainable($claim,207,2000,3))throw new RuntimeException('External reimbursement cannot also be kept from COD');
$claim['reimbursement_reference']='COD-RETAINED-207';
if(!ayooCodRetailRetainable($claim,207,2000,3))throw new RuntimeException('Recorded COD-retained reimbursement must remain stable');
if(ayooCodNetCollectedCents(7100,4200)!==2900)throw new RuntimeException('AYOO-funded COD split incorrect');
echo "PASS: funded bonus and COD retention rules\n";
