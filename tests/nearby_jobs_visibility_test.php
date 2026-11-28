<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_free_routing.php';
function nearbyCheck(bool $ok,string $label):void {
 if(!$ok)throw new RuntimeException($label);
 echo "PASS: ".$label.PHP_EOL;
}
$route=ayooFreeRoadRoute(14.68,120.98,14.68,120.98);
nearbyCheck($route['distance_meters']===0&&$route['duration_seconds']===0&&$route['source']==='same_gps_point','Identical valid points need no routing provider');
$invalid=false;try{ayooFreeRoadRoute(0,0,0,0);}catch(RuntimeException $e){$invalid=true;}
nearbyCheck($invalid,'Invalid GPS cannot pass zero-distance handling');
$board=file_get_contents(dirname(__DIR__).'/api/v1/_rider_jobs_board.php');
$rows=explode('function ayooRiderBoardEligibility',$board,2)[0];
nearbyCheck(str_contains($rows,"\$radius='5.000000001'")&&!str_contains($rows,'ayooPhase2Route('),'Motorized visibility is independent of road routing');
nearbyCheck(str_contains($board,'Pabili pickup exceeds the current 3 km road-distance limit.')&&str_contains($board,'accept_block_reason'),'Road restrictions are shown instead of silently hiding jobs');
nearbyCheck(str_contains($board,'ayooSmartDispatchCommit('),'Locked acceptance validation remains');
