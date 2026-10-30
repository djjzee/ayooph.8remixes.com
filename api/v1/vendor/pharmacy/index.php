<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorPharmacyContext($pdo);$vid=(int)$ctx['vendor']['vendor_id'];
$st=$pdo->prepare(ayooPharmacyBaseQuery().' WHERE pr.vendor_id=? AND '.ayooTrashPredicate($pdo,'pharmacy','pr').' ORDER BY FIELD(pr.status,\'submitted\',\'clarification_requested\',\'quoted\',\'ready_for_rider\',\'rider_assigned\',\'arrived_at_pharmacy\',\'picked_up\',\'on_the_way\',\'delivered\',\'rejected\',\'cancelled\'), pr.id DESC LIMIT 100');$st->execute([$vid]);
$rows=[];foreach($st->fetchAll() as $row){$payload=ayooPharmacyPayload($row);$dispatch=ayooSmartDispatchPublicState($pdo,'pharmacy',(int)$row['id']);$payload['dispatch_state']=$dispatch['state']??null;$payload['rider_completing_previous_delivery']=($dispatch['state']??null)==='queued';$payload['estimated_pickup_seconds']=isset($dispatch['pickup_eta_seconds'])?(int)$dispatch['pickup_eta_seconds']:null;if($payload['rider_completing_previous_delivery']){$payload['status_label']='Rider reserved — completing another delivery';$payload['rider_latitude']=null;$payload['rider_longitude']=null;}$rows[]=$payload;}ayooJson(['success'=>true,'data'=>['requests'=>$rows]]);
