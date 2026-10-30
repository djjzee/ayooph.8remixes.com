<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__) . '/_rider_eligibility.php';
require_once dirname(__DIR__) . '/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooPharmacyCustomer($pdo);$id=(int)($_GET['id']??0);$st=$pdo->prepare(ayooPharmacyBaseQuery().' WHERE pr.id=? AND pr.customer_id=? AND '.ayooTrashPredicate($pdo,'pharmacy','pr').' LIMIT 1');$st->execute([$id,(int)$user['id']]);$row=$st->fetch();
if(!$row)ayooJson(['success'=>false,'message'=>'Prescription request not found.'],404);$payload=ayooPharmacyPayload($row);$dispatch=ayooSmartDispatchPublicState($pdo,'pharmacy',$id);$payload['dispatch_state']=$dispatch['state']??null;$payload['rider_completing_previous_delivery']=($dispatch['state']??null)==='queued';$payload['estimated_pickup_seconds']=isset($dispatch['pickup_eta_seconds'])?(int)$dispatch['pickup_eta_seconds']:null;if($payload['rider_completing_previous_delivery']){$payload['status_label']='Rider reserved — completing a previous delivery';$payload['rider_latitude']=null;$payload['rider_longitude']=null;}$gpsAge=ayooRiderGpsAgeSeconds($pdo,(int)($row['rider_id']??0));$payload['rider_location_fresh']=!$payload['rider_completing_previous_delivery']&&$gpsAge!==null && $gpsAge<=90;$payload['rider_location_age_seconds']=$gpsAge;
ayooJson(['success'=>true,'data'=>['request'=>$payload]]);
