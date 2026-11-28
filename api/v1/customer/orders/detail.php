<?php
declare(strict_types=1);
require_once dirname(__DIR__,2) . '/_bootstrap.php';
require_once dirname(__DIR__,2) . '/_order_receipt.php';
require_once dirname(__DIR__,2) . '/_order_display.php';
require_once dirname(__DIR__,2) . '/_order_pricing_breakdown.php';
require_once dirname(__DIR__,2) . '/_smart_dispatch.php';
require_once dirname(__DIR__,2) . '/_customer_rider_tip_boost.php';
require_once dirname(__DIR__,2) . '/_catalog.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb(); $user=ayooAuthUser($pdo);
if (($user['role']??'') !== 'customer') ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$no=trim((string)($_GET['order_no']??'')); if($no==='') ayooJson(['success'=>false,'message'=>'Order number required.'],422);
$stmt=$pdo->prepare("SELECT o.*,v.business_name store_name,v.address store_address,COALESCE(vp.delivery_minutes,'20-30 mins') delivery_minutes,
 r.id rider_profile_id,r.vehicle_type,r.vehicle_plate,ru.name rider_name,ru.phone rider_phone,ru.profile_photo rider_profile_photo
 FROM orders o JOIN vendors v ON v.id=o.vendor_id LEFT JOIN vendor_profiles vp ON vp.vendor_id=v.id
 LEFT JOIN riders r ON r.id=o.rider_id LEFT JOIN users ru ON ru.id=r.user_id
 WHERE o.order_no=? AND o.customer_id=? AND ".ayooTrashPredicate($pdo,'order','o')." LIMIT 1");
$stmt->execute([$no,(int)$user['id']]); $o=$stmt->fetch(); if(!$o) ayooJson(['success'=>false,'message'=>'Order not found.'],404);
if(ayooSpIsOrder($pdo,(int)$o['id'])&&ayooPabiliFlowReady($pdo)){try{ayooPabiliMaintain($pdo,(int)$o['id']);}catch(Throwable $maintenanceError){error_log('[AYOO order detail maintenance] order_id='.(int)$o['id'].' '.$maintenanceError->getMessage());}$stmt->execute([$no,(int)$user['id']]);$o=$stmt->fetch();if(!$o)ayooJson(['success'=>false,'message'=>'Order no longer available. Contact AYOO Support.'],404);}
$pabiliFlow=ayooSpIsOrder($pdo,(int)$o['id'])?ayooPabiliFlowPayload($pdo,(int)$o['id']):null;
$dispatch=null;if(ayooSmartDispatchReady($pdo)){$dq=$pdo->prepare("SELECT state,pickup_eta_seconds FROM ayoo_dispatch_assignments WHERE service='order' AND service_id=? AND state IN('queued','active') LIMIT 1");$dq->execute([(int)$o['id']]);$dispatch=$dq->fetch(PDO::FETCH_ASSOC)?:null;}
$catalogItemColumns=ayooCatalogReady($pdo)?',oi.variant_id,oi.configuration_signature,oi.configuration_summary,oi.configuration_snapshot,oi.quantity_decimal,oi.unit_price_minor,oi.line_total_minor':'';
$itemsStmt=$pdo->prepare('SELECT oi.product_id,oi.item_name,oi.unit_price,oi.quantity,oi.line_total'.$catalogItemColumns.',p.image_url,p.is_available,p.stock_quantity FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? ORDER BY oi.id');
$itemsStmt->execute([(int)$o['id']]); $items=[];
foreach($itemsStmt->fetchAll() as $i){
 $available=$i['product_id']===null?$pabiliFlow!==null:($i['is_available']!==null&&(int)$i['is_available']===1&&($i['stock_quantity']===null||(int)$i['stock_quantity']>0));
 $items[]=array_merge(['product_id'=>$i['product_id']!==null?(int)$i['product_id']:null,'name'=>(string)$i['item_name'],'unit_price'=>(float)$i['unit_price'],'quantity'=>(int)$i['quantity'],'line_total'=>(float)$i['line_total'],'image_url'=>$i['image_url']!==null?(string)$i['image_url']:null,'available'=>$available],ayooCatalogOrderItemPayload($i));
}
$reviewStmt=$pdo->prepare('SELECT rating,comment,created_at FROM order_reviews WHERE order_id=? LIMIT 1');$reviewStmt->execute([(int)$o['id']]);$review=$reviewStmt->fetch();
$persistedFee=null;$actualStore=null;
if(($o['fulfillment_mode']??'')==='smart_pabili' && ayooSpIsOrder($pdo,(int)$o['id'])){
    $feeQuery=$pdo->prepare('SELECT handling_cents,actual_cents FROM ayoo_sp_orders WHERE order_id=?');
    $feeQuery->execute([(int)$o['id']]);
    $saved=$feeQuery->fetch(PDO::FETCH_ASSOC);
    if($saved){
        $persistedFee=$saved['handling_cents']===null?null:(int)$saved['handling_cents'];
        $actualStore=$saved['actual_cents']===null?null:(int)$saved['actual_cents'];
    }
}
$pricing=ayooOrderPricingBreakdown($o,$persistedFee,$actualStore);
$receipt=ayooOrderReceipt($pdo,(int)$o['id']);
$receiptStatus=$receipt?(string)$receipt['status']:((string)$o['status']==='delivered'?'waiting':null);
$issues=$pdo->prepare('SELECT id,category,message,status,created_at FROM order_issues WHERE order_id=? AND customer_id=? ORDER BY id DESC LIMIT 10');$issues->execute([(int)$o['id'],(int)$user['id']]);
$historyStmt=$pdo->prepare('SELECT status,created_at,note FROM order_status_history WHERE order_id=? ORDER BY id');$historyStmt->execute([(int)$o['id']]);$history=[];$cancellationReason=null;foreach($historyStmt->fetchAll() as $h){$statusKey=(string)$h['status'];if(!isset($history[$statusKey]))$history[$statusKey]=(string)$h['created_at'];if($statusKey==='cancelled'&&preg_match('/^Cancelled by store:\s*(.+)$/i',(string)($h['note']??''),$m))$cancellationReason=trim($m[1]);}
$stages=['pending'=>'Order placed','accepted'=>'Vendor accepted','preparing'=>'Preparing your order','ready_for_pickup'=>'Ready for pickup','rider_assigned'=>'Rider assigned','picked_up'=>'Picked up','on_the_way'=>'Rider is on the way','delivered'=>'Delivered'];
if(ayooSpIsOrder($pdo,(int)$o['id']))$stages=['pending'=>'Order placed','ready_for_pickup'=>'Finding rider','rider_assigned'=>'Rider assigned — shop & deliver','picked_up'=>'Purchase completed','on_the_way'=>'Rider is on the way','delivered'=>'Delivered'];
$orderRank=array_keys($stages);$currentIdx=array_search((string)$o['status'],$orderRank,true);$timeline=[];
foreach($stages as $status=>$label){$idx=array_search($status,$orderRank,true);$timeline[]=['status'=>$status,'label'=>$label,'completed'=>(string)$o['status']==='delivered'||($currentIdx!==false&&$idx!==false&&$idx<=$currentIdx),'current'=>$status===(string)$o['status'],'created_at'=>$history[$status]??($status==='pending'?(string)$o['created_at']:null)];}
if((string)$o['status']==='cancelled')$timeline[]=['status'=>'cancelled','label'=>'Cancelled','completed'=>true,'current'=>true,'created_at'=>$history['cancelled']??(string)$o['updated_at']];
$rider=null;
if($o['rider_profile_id']!==null){
 $rs=$pdo->prepare('SELECT COALESCE(SUM(orv.rating),0) rating_sum,COUNT(*) reviews FROM order_reviews orv JOIN orders ro ON ro.id=orv.order_id WHERE ro.rider_id=?');$rs->execute([(int)$o['rider_profile_id']]);$rr=$rs->fetch()?:[];$reviewCount=(int)($rr['reviews']??0);$riderRating=$reviewCount>0?round(((float)$rr['rating_sum']+50.0)/($reviewCount+10),1):5.0;
 $photo=trim((string)($o['rider_profile_photo']??''));
 $rider=['id'=>(int)$o['rider_profile_id'],'name'=>(string)($o['rider_name']??'AYOO Rider'),'phone'=>$o['rider_phone']!==null?(string)$o['rider_phone']:null,'vehicle_type'=>$o['vehicle_type']!==null?(string)$o['vehicle_type']:null,'vehicle_plate'=>$o['vehicle_plate']!==null?(string)$o['vehicle_plate']:null,'profile_photo'=>$photo!==''?'/'.ltrim($photo,'/'):null,'rating'=>$riderRating,'reviews'=>$reviewCount];
}
$findingRider=(string)$o['status']==='ready_for_pickup' && $o['rider_id']===null && (string)($o['fulfillment_method']??'delivery')==='delivery';
$searchSeconds=$findingRider?ayooCustomerTipBoostWaitSeconds($pdo,$o):0;
$canTipBoost=$findingRider && ayooCustomerTipBoostAllowed($pdo,$o);
$tipRate=ayooCustomerTipBoostRate($pdo);
$label=$dispatch&&$dispatch['state']==='queued'?'Rider reserved — completing a previous delivery':match((string)$o['status']){'pending'=>'Pending','accepted'=>'Accepted','preparing'=>'Preparing','ready_for_pickup'=>'Ready for pickup','rider_assigned'=>'Rider assigned','picked_up'=>'Picked up','on_the_way'=>'On the way','delivered'=>'Delivered','cancelled'=>'Cancelled',default=>ucwords(str_replace('_',' ',(string)$o['status']))};
ayooJson(['success'=>true,'data'=>[
 'order'=>['order_no'=>(string)$o['order_no'],'display_order_no'=>ayooOrderDisplayNumber($pdo,(int)$o['id']),'store_name'=>(string)$o['store_name'],'status'=>(string)$o['status'],'status_label'=>ayooSpStatusLabel($pdo,(int)$o['id'])??$label,'rider_id'=>$o['rider_id']!==null?(int)$o['rider_id']:null,'dispatch_state'=>$dispatch['state']??null,'rider_completing_previous_delivery'=>($dispatch['state']??null)==='queued','estimated_pickup_seconds'=>isset($dispatch['pickup_eta_seconds'])?(int)$dispatch['pickup_eta_seconds']:null,'tracking_available'=>(string)($o['fulfillment_method']??'delivery')==='delivery'&&$o['rider_id']!==null&&in_array((string)$o['status'],['rider_assigned','picked_up','on_the_way'],true),'payment_method'=>(string)$o['payment_method'],'payment_status'=>(string)$o['payment_status'],'subtotal'=>(float)$o['subtotal'],'delivery_fee'=>(float)$o['delivery_fee'],'tip_amount'=>(float)($o['tip_amount']??0),'total'=>(float)$o['total'],
    'service_fee'=>$pricing['service_fee_cents']/100,
    'store_price_adjustment'=>$pricing['store_adjustment_cents']/100,
    'actual_store_cost'=>$pricing['actual_store_recorded']?$pricing['actual_store_cents']/100:null,
    'discount_amount'=>$pricing['discount_cents']/100,
    'pricing_difference'=>$pricing['difference_cents']/100,
    'pricing_reconciled'=>$pricing['reconciled'],
    'service_fee_review_required'=>$pricing['high_service_fee'],
    'delivery_address'=>(string)$o['delivery_address'],'eta'=>(string)$o['status']==='delivered'?'Completed':(string)$o['delivery_minutes'],'created_at'=>(string)$o['created_at']],
 'finding_rider'=>$findingRider,'rider_search_seconds'=>$searchSeconds,
 'can_tip_boost'=>$canTipBoost,'tip_commission_pct'=>$tipRate,
 'can_add_items'=>$pabiliFlow===null&&in_array((string)$o['status'],['pending','accepted'],true),
 'items'=>$items,'pabili_dispatch'=>$pabiliFlow,'cancellation_reason'=>$cancellationReason,'can_cancel'=>$pabiliFlow!==null?$pabiliFlow['can_cancel']:in_array((string)$o['status'],['pending','accepted'],true),'can_edit'=>false,'can_add_items'=>$pabiliFlow===null&&in_array((string)$o['status'],['pending','accepted'],true),'can_review'=>(string)$o['status']==='delivered'&&$receiptStatus==='received'&&!$review,
 'can_confirm_receipt'=>(string)$o['status']==='delivered'&&$receiptStatus!=='received',
 'receipt'=>$receiptStatus!==null?['status'=>$receiptStatus,'reason'=>$receipt&&$receipt['not_received_reason']!==null?(string)$receipt['not_received_reason']:null,'note'=>$receipt&&$receipt['customer_note']!==null?(string)$receipt['customer_note']:null,'responded_at'=>$receipt&&$receipt['responded_at']!==null?(string)$receipt['responded_at']:null]:null,
 'review'=>$review?['rating'=>(int)$review['rating'],'comment'=>$review['comment']!==null?(string)$review['comment']:'','created_at'=>(string)$review['created_at']]:null,
 'issues'=>$issues->fetchAll(),'timeline'=>$timeline,'rider'=>$rider
]]);
