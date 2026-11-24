<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if(ayooCodCreditMode(ayooDb())){require_once dirname(__DIR__,2).'/_rider_jobs_board.php';ayooRiderBoardResponse(ayooDb(),'pabili');}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);ayooRiderAssertJobArea($pdo,$ctx['rider']);
$rid=(int)$ctx['rider']['rider_id'];
$smart=ayooSmartDispatchReady($pdo)&&ayooSmartDispatchSettings($pdo)['enabled'];$offeredId=null;if($smart){ayooSmartDispatchTick($pdo);$state=ayooSmartDispatchRiderState($pdo,$rid);if(($state['offer']['service']??null)==='pabili')$offeredId=(int)$state['offer']['service_id'];}
if(ayooIsBicycleRider($ctx['rider'])&&!$smart)ayooJson(['success'=>true,'data'=>['requests'=>[]]]);
$st=$pdo->prepare(ayooRiderPabiliBaseQuery()." WHERE p.status='pending' AND p.rider_id IS NULL AND ".ayooTrashPredicate($pdo,'pabili','p')."
 ".($smart?' AND p.id=?':'')."
 AND NOT EXISTS (SELECT 1 FROM rider_pabili_job_events e WHERE e.pabili_id=p.id AND e.rider_id=? AND e.event_type='declined')
 ORDER BY p.created_at ASC LIMIT 50");
$st->execute($smart?[$offeredId??0,$rid]:[$rid]);
$rows=[];foreach($st->fetchAll() as $row){if(ayooP5Enabled() && (string)$row['payment_method']==='cod'){try{ayooP5CheckOffer($pdo,$rid,ayooCodNetExposure($pdo,'pabili',(int)$row['id'],$row['total']));}catch(Throwable $e){continue;}}$rows[]=ayooRiderPabiliPayload($row);}
ayooJson(['success'=>true,'data'=>['requests'=>$rows]]);
