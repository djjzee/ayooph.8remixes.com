<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__,2).'/_phase2_delivery.php';
require_once dirname(__DIR__,2).'/_order_display.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_shared_trip.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    ayooJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pdo = ayooDb();
$ctx = ayooRiderContext($pdo);
$riderId = (int)$ctx['rider']['rider_id'];
$riderLat = $ctx['rider']['current_latitude'] !== null ? (float)$ctx['rider']['current_latitude'] : null;
$riderLng = $ctx['rider']['current_longitude'] !== null ? (float)$ctx['rider']['current_longitude'] : null;

$sql = ayooRiderOrderBaseQuery() . "
        WHERE o.rider_id = ? AND o.delivery_parent_order_id IS NULL AND ".ayooTrashPredicate($pdo,'order','o')."
        ORDER BY CASE WHEN o.status IN ('rider_assigned','picked_up','on_the_way') THEN 0 ELSE 1 END,
                 o.updated_at DESC, o.id DESC
        LIMIT 100";
$stmt = $pdo->prepare($sql);
$stmt->execute([$riderId]);
$orders = [];
$phase2Fin=ayooPhase2Enabled()?$pdo->prepare('SELECT f.pickup_distance_meters,f.pickup_eta_seconds,f.pickup_incentive,f.rider_base_earning,f.rider_commission,p3.rider_commission_pct FROM ayoo_phase2_order_financials f LEFT JOIN ayoo_phase3_order_financials p3 ON p3.order_id=f.order_id WHERE f.order_id=?'):null;
foreach ($stmt->fetchAll() as $row) {
    $row=ayooSoOverlayOrderRow($pdo,$row);
    $row=ayooDeliveryMergeAggregateRow($pdo,$row);
    $row['rider_to_store_km'] = ayooRiderGeoKm(
        $riderLat,
        $riderLng,
        $row['vendor_latitude'] !== null ? (float)$row['vendor_latitude'] : null,
        $row['vendor_longitude'] !== null ? (float)$row['vendor_longitude'] : null
    );
    $p2Financial=null;if($phase2Fin){$phase2Fin->execute([(int)$row['id']]);$p2Financial=$phase2Fin->fetch(PDO::FETCH_ASSOC)?:null;}
    if($p2Financial && $p2Financial['pickup_distance_meters']!==null)$row['rider_to_store_km']=round((int)$p2Financial['pickup_distance_meters']/1000,3);
    $payload=ayooRiderOrderPayload($row, ayooRiderOrderItems($pdo, (int)$row['id']));
    $payload['display_order_no']=ayooOrderDisplayNumber($pdo,(int)$row['id']);
    $payload['display_order_no']=ayooOrderDisplayNumber($pdo,(int)$row['id']);
    $payload['pickup_verified']=ayooSpIsOrder($pdo,(int)$row['id'])?in_array($row['status'],['picked_up','on_the_way','delivered'],true):ayooPhase4HasHandover($pdo,(int)$row['id'],$riderId);
    $payload['cod_received']=true;
    if(ayooP5Enabled() && $row['status']==='delivered' && (float)$payload['cod_collect_amount']>0){
        $cod=$pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN ayoo_phase5_cod_obligations b ON b.service='order' AND b.service_id=o.id AND b.rider_id=? WHERE (o.id=? OR o.delivery_parent_order_id=?) AND o.payment_method='cod' AND (b.id IS NULL OR b.state='reserved')");
        $cod->execute([$riderId,(int)$row['id'],(int)$row['id']]);
        $payload['cod_received']=(int)$cod->fetchColumn()===0;
    }
    if($p2Financial){$payload['rider_base_earnings']=(float)$p2Financial['rider_base_earning'];$payload['rider_commission']=(float)$p2Financial['rider_commission'];$payload['rider_commission_rate']=$p2Financial['rider_commission_pct']!==null?(float)$p2Financial['rider_commission_pct']:null;$payload['pickup_incentive']=(float)$p2Financial['pickup_incentive'];$payload['pickup_eta_seconds']=$p2Financial['pickup_eta_seconds']!==null?(int)$p2Financial['pickup_eta_seconds']:null;}
    if(ayooSpIsOrder($pdo,(int)$row['id'])){$sq=$pdo->prepare('SELECT rider_cod_confirmed_at_utc,final_total_cents,collected_cents,refunded_cents'.(ayooSpOperationalReady($pdo)?',execution_mode,settled_at_utc':'').' FROM ayoo_sp_orders WHERE order_id=?');$sq->execute([(int)$row['id']]);$sr=$sq->fetch(PDO::FETCH_ASSOC);$final=(int)($sr['final_total_cents']??round((float)$row['total']*100));$codDue=max(0,$final-max(0,(int)($sr['collected_cents']??0)-(int)($sr['refunded_cents']??0)));$payload['cod_received']=$codDue===0||!empty($sr['rider_cod_confirmed_at_utc']);$payload['cod_collect_amount']=$codDue/100;$payload['shopping_needs_reconciliation']=in_array($sr['execution_mode']??'',['operational','secure_v3'],true)&&$sr['settled_at_utc']===null&&in_array($row['status'],['rider_assigned','picked_up','on_the_way'],true);}
    $payload['fulfillment_mode']=ayooSpIsOrder($pdo,(int)$row['id'])?'smart_pabili':'partner_vendor';
    $payload['pickup_verification_required']=$payload['pickup_verification_required']||ayooSharedRequiresHandover($pdo,(int)$row['id']);
    $orders[]=$payload;
}

require_once dirname(__DIR__,2).'/_shared_trip.php';
ayooSharedReconcile($pdo,$riderId);$trip=ayooSharedPayload($pdo,$riderId);if($trip&&$trip['next_stop']){$next=(int)$trip['next_stop']['order_id'];usort($orders,static fn($a,$b)=>(int)($b['id']===$next)<=>(int)($a['id']===$next));}
ayooJson(['success' => true, 'data' => ['orders' => $orders,'shared_trip'=>$trip]]);
