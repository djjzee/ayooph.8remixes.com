<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__,2).'/_phase2_dispatch.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if(ayooCodCreditMode(ayooDb())){require_once dirname(__DIR__,2).'/_rider_jobs_board.php';ayooRiderBoardResponse(ayooDb(),'order');}
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);$pdo=ayooDb();$ctx=ayooRiderContext($pdo);ayooRiderAssertJobArea($pdo,$ctx['rider']);$riderId=(int)$ctx['rider']['rider_id'];$rLat=$ctx['rider']['current_latitude']!==null?(float)$ctx['rider']['current_latitude']:null;$rLng=$ctx['rider']['current_longitude']!==null?(float)$ctx['rider']['current_longitude']:null;
$smart=ayooSmartDispatchReady($pdo)&&ayooSmartDispatchSettings($pdo)['enabled'];$offeredId=null;if($smart){ayooSmartDispatchTick($pdo);$state=ayooSmartDispatchRiderState($pdo,$riderId);if(($state['offer']['service']??null)==='order')$offeredId=(int)$state['offer']['service_id'];}
if(ayooIsBicycleRider($ctx['rider'])&&!$smart)ayooJson(['success'=>true,'data'=>['orders'=>[]]]);
$sql=ayooRiderOrderBaseQuery()." WHERE o.status='ready_for_pickup' AND o.rider_id IS NULL AND o.delivery_parent_order_id IS NULL AND ".ayooTrashPredicate($pdo,'order','o')." AND ".ayooRiderDispatchSql().($smart?' AND o.id=?':'')." AND NOT EXISTS(SELECT 1 FROM rider_job_events rje WHERE rje.rider_id=? AND rje.order_id=o.id AND rje.event_type='declined') ORDER BY o.created_at ASC,o.id ASC LIMIT 50";
$stmt=$pdo->prepare($sql);
$stmt->execute($smart?[$offeredId??0,$riderId]:[$riderId]);

$cancelledStmt=$pdo->prepare("SELECT order_id FROM rider_job_events WHERE rider_id=? AND event_type='cancelled'");
$cancelledStmt->execute([$riderId]);
$previouslyCancelled=[];
foreach($cancelledStmt->fetchAll(PDO::FETCH_COLUMN) as $orderId){
    $previouslyCancelled[(int)$orderId]=true;
}

$orders=[];$p2Count=0;$p2Attempts=0;$p2Error=null;$blockedOfferCount=0;
$phase2Settings=ayooPhase2Enabled()?ayooPhase2Settings($pdo):null;
$financialCheck=$phase2Settings!==null?$pdo->prepare('SELECT f.rider_base_earning,f.rider_commission,p3.rider_commission_pct FROM ayoo_phase2_order_financials f LEFT JOIN ayoo_phase3_order_financials p3 ON p3.order_id=f.order_id WHERE f.order_id=?'):null;
foreach($stmt->fetchAll() as $row){
    $row=ayooSoOverlayOrderRow($pdo,$row);
    $row=ayooDeliveryMergeAggregateRow($pdo,$row);
    $phase2Financial=null;
    if($financialCheck!==null){$financialCheck->execute([(int)$row['id']]);$phase2Financial=$financialCheck->fetch(PDO::FETCH_ASSOC)?:null;}
    if($phase2Financial!==null){
        try {
            if($p2Attempts++>=15)continue; // cap candidate lookups to bound API usage
            $offer=ayooPhase2Offer($pdo,$row,$ctx['rider'],$phase2Settings);
            $row['rider_to_store_km']=$offer['distance_km'];
            $row['rider_earning']=round((float)$phase2Financial['rider_base_earning']+$offer['incentive']+(float)($row['tip_amount']??0),2);
            $p2Count++;
        }catch(Throwable $e){$p2Error=$e->getMessage();$blockedOfferCount++;continue;}
    }

    if($phase2Financial===null)$row['rider_to_store_km']=ayooRiderGeoKm($rLat,$rLng,$row['vendor_latitude']!==null?(float)$row['vendor_latitude']:null,$row['vendor_longitude']!==null?(float)$row['vendor_longitude']:null);
    $payload=ayooRiderOrderPayload($row,ayooRiderOrderItems($pdo,(int)$row['id']));
    $payload['display_order_no']=ayooOrderDisplayNumber($pdo,(int)$row['id']);
    if($phase2Financial!==null){$payload['phase2_road_offer']=true;$payload['rider_base_earnings']=(float)$phase2Financial['rider_base_earning'];$payload['rider_commission']=(float)$phase2Financial['rider_commission'];$payload['rider_commission_rate']=$phase2Financial['rider_commission_pct']!==null?(float)$phase2Financial['rider_commission_pct']:null;$payload['pickup_incentive']=$offer['incentive'];$payload['pickup_eta_seconds']=$offer['pickup_eta_seconds'];$payload['search_radius_km']=$offer['search_radius_km'];}
    $payload['previously_cancelled_by_rider']=isset($previouslyCancelled[(int)$row['id']]);
    $orders[]=$payload;
}
usort($orders,static fn($a,$b)=>(($a['rider_to_store_km']??999)<=>($b['rider_to_store_km']??999)));
$availabilityMessage=null;
if(!$orders&&$blockedOfferCount>0){
    $safeReason=match($p2Error){
        'COD capacity limit reached for this rider.','COD capacity limit reached.'=>'A ready COD order exceeds your available COD capacity.',
        'COD orders are temporarily disabled.'=>'COD jobs are temporarily disabled by Admin.',
        'COD order exceeds allowed amount.'=>'A ready COD order exceeds the configured maximum amount.',
        'Overdue COD remittance; new COD bookings are restricted.'=>'Settle the overdue COD remittance before accepting another COD job.',
        'Fresh GPS and vendor map pins are required.'=>'A fresh rider GPS location and the store map pin are required.',
        'Outside current rider search radius.','Routed pickup is outside current search radius.'=>'The ready order is still outside your current pickup radius. The search radius expands automatically.',
        default=>'A ready order exists but is not currently eligible for this rider.',
    };
    $availabilityMessage=$safeReason;
}
ayooJson(['success'=>true,'data'=>['orders'=>$orders,'availability_message'=>$availabilityMessage,'blocked_offer_count'=>$blockedOfferCount,'phase2_routing_message'=>$p2Error]]);
