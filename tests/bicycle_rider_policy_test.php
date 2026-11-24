<?php
declare(strict_types=1);
$read=static fn(string $file):string=>(string)file_get_contents(dirname(__DIR__).'/'.$file);
$assert=static function(bool $ok,string $name):void {if(!$ok)throw new RuntimeException($name);echo 'PASS: '.$name.PHP_EOL;};
$dispatch=$read('api/v1/_smart_dispatch.php');
$start=strpos($dispatch,'function ayooIsBicycleRider(');
$end=strpos($dispatch,'/** Bicycle-only routing', $start);
if($start===false||$end===false)throw new RuntimeException('Pure policy helpers not found');
// Isolate the two deterministic helpers; no database, external routing, or secrets.
eval(substr($dispatch,$start,$end-$start));
$defaults=['bicycle_pickup_km'=>1,'bicycle_delivery_km'=>3,'bicycle_total_km'=>4];
$assert(ayooIsBicycleRider(['vehicle_type'=>'Bicycle'])&&!ayooIsBicycleRider(['vehicle_type'=>'Motorcycle']),'Vehicle types remain distinct');
$assert(ayooBicycleDistanceAllowed($defaults,1000,3000),'Boundary distances accepted');
$assert(!ayooBicycleDistanceAllowed($defaults,1001,1000),'Long pickup rejected');
$assert(!ayooBicycleDistanceAllowed($defaults,500,3001),'Long delivery rejected');
$assert(!ayooBicycleDistanceAllowed(array_replace($defaults,['bicycle_total_km'=>3]),1000,3000),'Configured total distance enforced');
$assert(!ayooBicycleDistanceAllowed($defaults,-1,100),'Invalid negative distance rejected');
$assert(str_contains($dispatch,"false,'bicycle'")&&str_contains($dispatch,'ayooBicycleRouteCheck($booking,$rider,$s)'),'Actual bicycle route used during assignment');
$assert(str_contains($dispatch,'Bicycle riders can accept one delivery at a time.'),'No stacked bicycle deliveries');
$board=$read('api/v1/_rider_jobs_board.php');
$assert(str_contains($board,'ayooBicycleRouteCheck($b,$rider,$s)')&&str_contains($board,'ayooSmartDispatchCommit('),'Nearby jobs and locked assignment share eligibility');
$registration=$read('api/v1/rider/auth/register.php');
$assert(str_contains($registration,"unset(\$documentFields['or_image'],\$documentFields['cr_image'])")&&str_contains($registration,'front of government-issued valid ID'),'Bicycle skips OR/CR but requires ID');
foreach(['orders','pabili','pharmacy'] as $service){
 $assert(str_contains($read('api/v1/rider/'.$service.'/accept.php'),'Bicycle deliveries require an eligible Smart Dispatch offer.'),'Legacy acceptance fenced: '.$service);
}
$assert(str_contains($read('admin/rider_verification.php'),'Valid ID — Front'),'Admin labels ID correctly');
$assert(str_contains($read('admin/actions.php'),'Complete bicycle ID and vehicle photo review before approval.'),'Admin approval requires bicycle verification documents');
echo "Offline policy tests only; actual live registration and dispatch still need integration testing.".PHP_EOL;
