<?php
declare(strict_types=1);
require_once __DIR__.'/rider/_rider.php';
require_once __DIR__.'/rider/pabili/_pabili.php';
require_once __DIR__.'/rider/pharmacy/_pharmacy.php';
require_once __DIR__.'/_smart_dispatch.php';

/** Radius is GPS great-circle distance to pickup, never a fare or road-distance quote. */
function ayooRiderBoardDistanceSql(string $latColumn,string $lngColumn,array $rider):string {
 if(!in_array([$latColumn,$lngColumn],[['v.latitude','v.longitude'],['p.pickup_latitude','p.pickup_longitude']],true))throw new InvalidArgumentException('Invalid pickup columns.');
 $lat=(float)$rider['current_latitude'];$lng=(float)$rider['current_longitude'];if(!ayooPhase2Coords($lat,$lng))throw new RuntimeException('Fresh GPS is required.');
 $a=sprintf('%.10F',$lat);$b=sprintf('%.10F',$lng);
 return "(6371.0088*2*ASIN(SQRT(LEAST(1,GREATEST(0,POW(SIN(RADIANS({$latColumn}-({$a}))/2),2)+COS(RADIANS({$a}))*COS(RADIANS({$latColumn}))*POW(SIN(RADIANS({$lngColumn}-({$b}))/2),2))))))";
}
function ayooRiderBoardRows(PDO $pdo,string $service,array $rider):array {
 if($service==='order'){$base=ayooRiderOrderBaseQuery();$where="o.status='ready_for_pickup' AND o.rider_id IS NULL AND o.delivery_parent_order_id IS NULL AND ".ayooRiderDispatchSql()." AND ".ayooTrashPredicate($pdo,'order','o');$lat='v.latitude';$lng='v.longitude';$created='o.created_at';}
 elseif($service==='pabili'){$base=ayooRiderPabiliBaseQuery();$where="p.status='pending' AND p.rider_id IS NULL AND ".ayooTrashPredicate($pdo,'pabili','p');$lat='p.pickup_latitude';$lng='p.pickup_longitude';$created='p.created_at';}
 elseif($service==='pharmacy'){$base=ayooPharmacyBaseQuery();$where="pr.status='ready_for_rider' AND pr.rider_id IS NULL AND ".ayooTrashPredicate($pdo,'pharmacy','pr');$lat='v.latitude';$lng='v.longitude';$created='pr.created_at';}
 else throw new InvalidArgumentException('Invalid job service.');
 $distance=ayooRiderBoardDistanceSql($lat,$lng,$rider);
 // Filter BEFORE any presentation work. No nearest-50 cap can hide nearby jobs.
 $radius=sprintf('%.9F',ayooMasterVehicleBoardRadius($pdo,$service,$rider)+0.000000001);
 $q=$pdo->query($base." WHERE {$where} AND {$lat} IS NOT NULL AND {$lng} IS NOT NULL AND {$distance}<={$radius} ORDER BY {$created} DESC");$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 // Motorized job visibility uses GPS distance only. Road coverage is checked
 // in eligibility and again in the locked claim, never by silently hiding jobs.
 if(ayooIsBicycleRider($rider)){$s=ayooSmartDispatchSettings($pdo);$rows=array_values(array_filter($rows,function($row)use($pdo,$service,$rider,$s){try{$b=ayooSmartDispatchBooking($pdo,$service,(int)$row['id']);if(!$b)return false;if(ayooMasterVehicleLimits(ayooMasterVehicleCoverageForBooking($pdo,$b),$rider))return true;ayooBicycleRouteCheck($b,$rider,$s);return true;}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;return false;}}));}
 return $rows;
}
function ayooRiderBoardEligibility(PDO $pdo,string $service,array $row,array $rider,array $settings,array $summary,mixed $required):array {
 $notice=null;$pickupMeters=null;$requiredC=ayooP5Money($required);$reason=$requiredC>0?ayooP5OfferBlockReason($settings,$summary,$requiredC):null;
 if($reason===null&&($row['payment_method']??'cod')!=='cod'&&($row['payment_status']??'')!=='paid')$reason='Payment has not been verified yet.';
 if($reason===null&&ayooIsBicycleRider($rider))try{if(($rider['online_status']??'')==='busy')throw new RuntimeException('Finish your current bicycle delivery first.');$b=ayooSmartDispatchBooking($pdo,$service,(int)$row['id']);if(!$b)throw new RuntimeException('Delivery unavailable.');$limits=ayooMasterVehicleLimits(ayooMasterVehicleCoverageForBooking($pdo,$b),$rider);$bikeRoute=$limits?ayooMasterVehicleRouteCheck($b,$rider,$limits):ayooBicycleRouteCheck($b,$rider,ayooSmartDispatchSettings($pdo));$pickupMeters=(int)$bikeRoute['distance_meters'];}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;$reason=$e->getMessage();}
 if($reason===null&&($rider['online_status']??'')==='busy')try{
  $r=$rider;$r['account_status']=$r['account_status']??'active';$r['application_status']=$r['application_status']??'approved';
  $active=ayooSmartDispatchActiveJob($pdo,(int)$r['rider_id']);
  if($active){ayooSharedCandidate($pdo,ayooSmartDispatchBooking($pdo,$service,(int)$row['id']),$r,$active);
   $candidate=ayooSmartDispatchCandidate($pdo,ayooSmartDispatchBooking($pdo,$service,(int)$row['id']),$r,ayooSmartDispatchSettings($pdo));
   if(empty($candidate['shared_plan']))$reason='Finish your active delivery before accepting this job.';
   else{$plan=$candidate['shared_plan'];$notice='Additional delivery · +'.(int)ceil($plan['extra_trip_seconds']/60).' min total · +'.number_format($plan['extra_trip_meters']/1000,1).' km · first customer +'.(int)ceil($plan['delay_a_seconds']/60).' min';}}
 }catch(RuntimeException $e){if($e instanceof PDOException)throw $e;$reason=$e->getMessage();}
 if($reason===null&&!in_array($rider['online_status']??'',['online','busy'],true))$reason='Go online and complete daily verification before accepting a job.';
 if($reason===null&&$service==='order')try{ayooSpDispatchEligible($pdo,['service'=>'order','id'=>(int)$row['id']],(int)$rider['rider_id']);}catch(RuntimeException $e){$reason=$e->getMessage();}
 if($reason===null&&$service==='order'&&!ayooIsBicycleRider($rider))try{
  $shopping=ayooSpIsOrder($pdo,(int)$row['id']);
  $q=$pdo->prepare('SELECT vendor_id FROM orders WHERE id=?');$q->execute([(int)$row['id']]);$vendor=(int)$q->fetchColumn();
  $catalog=ayooPcReady($pdo)&&ayooPcVendor($pdo,$vendor);
  $booking=ayooSmartDispatchBooking($pdo,$service,(int)$row['id']);if(!$booking)throw new RuntimeException('This job is no longer available.');
  $limits=ayooMasterVehicleLimits(ayooMasterVehicleCoverageForBooking($pdo,$booking),$rider);
  if($shopping||$catalog||$limits){
   $route=ayooPhase2Route((float)$rider['current_latitude'],(float)$rider['current_longitude'],(float)$booking['pickup_latitude'],(float)$booking['pickup_longitude']);
   $pickupMeters=(int)$route['distance_meters'];
   if($limits)ayooMasterVehicleRouteCheck($booking,$rider,$limits,$route);
   if(!$limits&&$shopping&&(int)$route['distance_meters']>3000)throw new RuntimeException('Pabili pickup exceeds the current 3 km road-distance limit.');
   if($catalog)ayooPcDispatchLimit($pdo,$booking,$rider,$route);
   ayooSoDispatchLimit($pdo,$booking,$route);
  }
 }catch(RuntimeException $e){$reason=$e instanceof PDOException?'Unable to verify pickup coverage. Refresh and try again.':$e->getMessage();}
 return ['pickup_route_meters'=>$pickupMeters,'can_accept'=>$reason===null,'accept_block_reason'=>$reason,'additional_delivery_notice'=>$reason===null?$notice:null,'cod_allocation_available'=>(float)$summary['available_cod_capacity'],'cod_required_amount'=>$requiredC/100,'nearby_radius_km'=>ayooMasterVehicleBoardRadius($pdo,$service,$rider)];
}
function ayooRiderBoardResponse(PDO $pdo,string $service):never {
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
 try{
  $ctx=ayooRiderContext($pdo);$rider=$ctx['rider'];$elig=ayooRiderEligibility($pdo,$rider,false);if(!$elig['eligible'])throw new RuntimeException($elig['message']);
  $summary=ayooP5Summary($pdo,(int)$rider['rider_id']);$settings=ayooP5Settings($pdo);$rows=[];
  foreach(ayooRiderBoardRows($pdo,$service,$rider) as $row){
   if($service==='order'){$row=ayooDeliveryMergeAggregateRow($pdo,$row);$row['rider_to_store_km']=ayooRiderGeoKm((float)$rider['current_latitude'],(float)$rider['current_longitude'],(float)$row['vendor_latitude'],(float)$row['vendor_longitude']);$payload=ayooRiderOrderPayload($row,ayooRiderOrderItems($pdo,(int)$row['id']));$payload['display_order_no']=ayooOrderDisplayNumber($pdo,(int)$row['id']);$required=$row['payment_method']==='cod'?ayooCodBookingAmount($pdo,['service'=>'order','id'=>(int)$row['id'],'total'=>$row['total']]):0;}
   elseif($service==='pabili'){$payload=ayooRiderPabiliPayload($row);$required=$row['payment_method']==='cod'?ayooCodNetExposure($pdo,'pabili',(int)$row['id'],$row['total']):0;}
   else{$payload=ayooRiderPharmacyPayload($row);$required=$row['payment_method']==='cod'?ayooCodNetExposure($pdo,'pharmacy',(int)$row['id'],$row['total']):0;}
   if($service==='order'){
    $fare=ayooVehicleBookingFare($pdo,['service'=>'order','id'=>(int)$row['id']],$rider);
    if($fare!==null){$payload['rider_earning']=$fare/100;$required=ayooVehicleBookingCodRequirement($required,['payment_method'=>$row['payment_method'],'total'=>$row['total']],$fare);}
   }
   $eligibility=ayooRiderBoardEligibility($pdo,$service,$row,$rider,$settings,$summary,$required);
   if($service==='order'&&$eligibility['can_accept']&&$eligibility['pickup_route_meters']!==null){
    $fare=ayooVehicleBookingFare($pdo,['service'=>'order','id'=>(int)$row['id']],$rider,(int)$eligibility['pickup_route_meters']);
    if($fare!==null)$payload['rider_earning']=$fare/100;
   }if($eligibility['additional_delivery_notice'])$payload['status_label']=$eligibility['additional_delivery_notice'];
   $rows[]=array_merge($payload,$eligibility);
  }
  ayooJson(['success'=>true,'data'=>[($service==='order'?'orders':'requests')=>$rows,'nearby_radius_km'=>ayooMasterVehicleBoardRadius($pdo,$service,$rider),'availability_message'=>$rows?null:(ayooIsBicycleRider($rider)?'No eligible nearby bicycle deliveries.':'No available jobs within your nearby search radius.')]]);
 }catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'Nearby jobs are temporarily unavailable. Refresh and try again.'],409);}
}
function ayooRiderBoardAcceptResponse(PDO $pdo,array $ctx,string $service,int $id):never {
 try{
  ayooRiderBoardClaim($pdo,$ctx,$service,$id);ayooJson(['success'=>true,'message'=>'Delivery accepted.']);
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();
  if($e instanceof RuntimeException&&!$e instanceof PDOException){$existing=ayooSmartDispatchBooking($pdo,$service,$id);if($existing&&(int)$existing['rider_id']===(int)$ctx['rider']['rider_id']&&in_array($existing['status'],['rider_assigned','picked_up','on_the_way'],true))ayooJson(['success'=>true,'message'=>'This delivery is already assigned to you.','data'=>['already_accepted'=>true]]);}
  ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException&&!$e instanceof PDOException?$e->getMessage():'This job could not be accepted. Refresh nearby jobs.'],409);}
}
function ayooRiderBoardClaim(PDO $pdo,array $ctx,string $service,int $id):array {
 if(!ayooCodCreditMode($pdo)||!ayooSmartDispatchReady($pdo)||$id<1)throw new RuntimeException('Nearby job acceptance is unavailable.');
 $booking=ayooSmartDispatchBooking($pdo,$service,$id);if(!$booking||!ayooSmartDispatchWaiting($booking))throw new RuntimeException('This job is no longer available.');
 if($booking['payment_method']!=='cod'&&$booking['payment_status']!=='paid')throw new RuntimeException('Payment has not been verified yet.');
 if($service==='order'){$q=$pdo->prepare('SELECT 1 FROM orders o WHERE o.id=? AND o.delivery_parent_order_id IS NULL AND '.ayooRiderDispatchSql());$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('This order is not ready for rider pickup.');}
 $pdo->beginTransaction();try{
  $result=ayooSmartDispatchCommit($pdo,$booking,['rider_id'=>(int)$ctx['rider']['rider_id'],'target_state'=>'active'],null,true);
  $pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE state='offered' AND ((service=? AND service_id=?) OR rider_id=?)")->execute([$service,$id,(int)$ctx['rider']['rider_id']]);
  $pdo->commit();return $result;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
