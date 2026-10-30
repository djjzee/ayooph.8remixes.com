<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$db=ayooDb();$ctx=ayooRiderContext($db);$rid=(int)$ctx['rider']['rider_id'];
try{ayooSharedReconcile($db,$rid);ayooJson(['success'=>true,'data'=>['shared_trip'=>ayooSharedPayload($db,$rid)]]);}
catch(Throwable $e){ayooJson(['success'=>false,'message'=>'Shared trip update is temporarily unavailable. Your accepted bookings remain assigned.'],503);}
