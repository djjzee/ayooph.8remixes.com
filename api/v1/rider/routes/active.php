<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_live_route.php';
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$service=(string)($_GET['service']??'order');$id=(int)($_GET['id']??0);
if(!in_array($service,['order','pabili','pharmacy'],true)||$id<1)ayooJson(['success'=>false,'message'=>'Invalid route request.'],422);
try{$route=ayooSharedLiveRoute($pdo,$service,$id,(int)$ctx['rider']['rider_id']);ayooJson(['success'=>true,'data'=>['route'=>$route]]);}
catch(RuntimeException $e){$code=$e->getMessage();$status=$code==='active_route_forbidden'?403:(in_array($code,['active_route_not_found','active_route_gps_unavailable'],true)?409:503);ayooJson(['success'=>false,'message'=>$status===503?'Live motorcycle route is temporarily unavailable.':'This is not your current active route.'], $status);}
