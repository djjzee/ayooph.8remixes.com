<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);if(!ayooSmartDispatchReady($pdo))ayooJson(['success'=>false,'message'=>'Smart Dispatch migration is required.'],503);
$in=ayooInput();if(!array_key_exists('auto_accept_enabled',$in))ayooJson(['success'=>false,'message'=>'Auto Accept preference is required.'],422);
$enabled=filter_var($in['auto_accept_enabled'],FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);if($enabled===null)ayooJson(['success'=>false,'message'=>'Invalid Auto Accept preference.'],422);
$pdo->prepare('UPDATE riders SET auto_accept_enabled=? WHERE id=?')->execute([$enabled?1:0,(int)$ctx['rider']['rider_id']]);
ayooJson(['success'=>true,'message'=>$enabled?'Auto Accept is on.':'Auto Accept is off.','data'=>['auto_accept_enabled'=>$enabled]]);

