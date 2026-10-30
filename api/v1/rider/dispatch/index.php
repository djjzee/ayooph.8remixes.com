<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];
try{ayooSharedReconcile($pdo,$rid);ayooSmartDispatchTick($pdo);$state=ayooSmartDispatchRiderState($pdo,$rid);$settings=ayooSmartDispatchSettings($pdo);}
catch(Throwable $e){ayooJson(['success'=>false,'message'=>'Smart Dispatch is temporarily unavailable. Existing assigned deliveries remain safe.'],503);}
ayooJson(['success'=>true,'data'=>['auto_accept_enabled'=>(bool)($ctx['rider']['auto_accept_enabled']??false),'offer'=>$state['offer'],'queued_booking'=>$state['queued'],'latest_assignment_id'=>$state['latest_assignment_id']??null,'offer_timeout_seconds'=>$settings['manual_offer_timeout_seconds'],'shared_trip'=>ayooSharedPayload($pdo,$rid)]]);

