<?php
declare(strict_types=1);
/** Durable Pabili searching, release, final cancellation and cart recovery. */
function ayooPabiliFlowReady(PDO $p):bool {
 try{return (int)$p->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN('ayoo_pabili_order_flow','ayoo_pabili_cart_recoveries')")->fetchColumn()===2;}catch(PDOException $e){return false;}
}
function ayooPabiliFlowEnsure(PDO $p,int $id):void {
 if(!ayooPabiliFlowReady($p))throw new RuntimeException('Pabili finding-rider SQL patch is required.');
 $p->prepare("INSERT IGNORE INTO ayoo_pabili_order_flow(order_id,searching_since_utc) SELECT id,UTC_TIMESTAMP(6) FROM orders WHERE id=? AND fulfillment_mode='smart_pabili'")->execute([$id]);
}
/** Called only while the order is locked. No cancellation/release after an outflow may have started. */
function ayooPabiliPurchaseStarted(PDO $p,array $o):bool {
 if(in_array($o['status'],['picked_up','on_the_way','delivered'],true))return true;
 $q=$p->prepare('SELECT actual_cents,receipt_path,state FROM ayoo_sp_orders WHERE order_id=? FOR UPDATE');$q->execute([$o['id']]);$s=$q->fetch(PDO::FETCH_ASSOC);
 if(!$s||$s['actual_cents']!==null||!empty($s['receipt_path'])||in_array($s['state'],['purchase_completed','completed','cancellation_review'],true))return true;
 if(ayooSpV3Order($p,(int)$o['id'])){
  $q=$p->prepare("SELECT 1 FROM ayoo_sp_v3_attempts WHERE order_id=? AND status NOT IN('failed','blocked') LIMIT 1 FOR UPDATE");$q->execute([$o['id']]);if($q->fetchColumn())return true;
 }
 if(ayooSpOperationalReady($p)){$q=$p->prepare("SELECT 1 FROM ayoo_sp_fund_transfers WHERE order_id=? AND direction='advance' AND state IN('recorded','confirmed') LIMIT 1 FOR UPDATE");$q->execute([$o['id']]);if($q->fetchColumn())return true;}
 return false;
}
function ayooPabiliReleaseCod(PDO $p,array $o,int $actor):void {
 if($o['payment_method']!=='cod'||empty($o['rider_id']))return;
 require_once __DIR__.'/_phase5_cod.php';
 if(ayooP5Enabled()){$q=$p->prepare("SELECT state FROM ayoo_phase5_cod_obligations WHERE service='order' AND service_id=? AND rider_id=? FOR UPDATE");$q->execute([$o['id'],$o['rider_id']]);$state=$q->fetchColumn();if($state==='reserved')ayooP5Release($p,'order',(int)$o['id'],(int)$o['rider_id'],$actor);elseif($state!==false&&$state!=='released')throw new RuntimeException('Collected COD requires reconciliation before this order can be released.');}
}
function ayooPabiliRiderAvailable(PDO $p,int $rider):void {
 if(!$rider)return;require_once __DIR__.'/_smart_dispatch.php';
 $busy=ayooSmartDispatchActiveJob($p,$rider)!==null;
 $p->prepare("UPDATE riders SET online_status=?,dispatch_available_since=IF(?='online',UTC_TIMESTAMP(),NULL) WHERE id=? AND online_status<>'offline'")->execute([$busy?'busy':'online',$busy?'busy':'online',$rider]);
}
function ayooPabiliRiderRelease(PDO $p,int $id,int $rider,int $actor,string $reason):void {
 if(!$p->inTransaction())throw new LogicException('Locked release transaction required.');
 if(mb_strlen(trim($reason))<3||mb_strlen($reason)>500)throw new RuntimeException('Choose a reason for releasing this booking.');
 require_once __DIR__.'/_smart_pabili_shopping.php';require_once __DIR__.'/_smart_dispatch.php';
 $q=$p->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);
 if(!$o||$o['fulfillment_mode']!=='smart_pabili'||(int)$o['financial_livemode']!==ayooFinancialLivemode())throw new RuntimeException('Pabili order not found.');
 if($o['status']==='ready_for_pickup'&&$o['rider_id']===null){$q=$p->prepare("SELECT 1 FROM rider_job_events WHERE rider_id=? AND order_id=? AND event_type='cancelled'");$q->execute([$rider,$id]);if($q->fetchColumn())return;}
 if((int)$o['rider_id']!==$rider||$o['status']!=='rider_assigned')throw new RuntimeException('Only your assigned order can be released before purchase.');
 if(ayooPabiliPurchaseStarted($p,$o))throw new RuntimeException('Purchase or store payment has started. Contact AYOO for cancellation review.');
 ayooPabiliFlowEnsure($p,$id);ayooPabiliReleaseCod($p,$o,$actor);
 require_once __DIR__.'/_phase7_integrity.php';if(ayooPhase2Enabled())ayooP7ClearUnpickedPickup($p,$id);
 ayooSmartDispatchHandleActiveFailure($p,'order',$id,$rider,$actor);
 $p->prepare("UPDATE orders SET rider_id=NULL,status='ready_for_pickup',updated_at=NOW() WHERE id=?")->execute([$id]);
 $q=$p->prepare('SELECT store_snapshot FROM ayoo_sp_orders WHERE order_id=?');$q->execute([$id]);$snapshot=json_decode((string)$q->fetchColumn(),true)?:[];unset($snapshot['_catalog_test_device']);
 $p->prepare("UPDATE ayoo_sp_orders SET state='finding_rider',store_snapshot=?,purchase_authorized_total_cents=NULL,version=version+1,updated_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?")->execute([json_encode($snapshot,JSON_THROW_ON_ERROR),$id]);
 if(ayooSpV3Order($p,$id))$p->prepare("UPDATE ayoo_sp_v3_authorizations SET state='revoked' WHERE order_id=? AND state='authorized'")->execute([$id]);
 $p->prepare('UPDATE ayoo_sp_purchase_funding SET rider_id=NULL WHERE order_id=?')->execute([$id]);
 $p->prepare("UPDATE ayoo_sp_requests SET status='cancelled' WHERE order_id=? AND status='pending'")->execute([$id]);
 $p->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE service='order' AND service_id=? AND state='offered'")->execute([$id]);
 // Ignore only the old rider's Home offers; the order remains on their Jobs board.
 $p->prepare("UPDATE ayoo_dispatch_offers SET state='declined',responded_at_utc=UTC_TIMESTAMP(6) WHERE service='order' AND service_id=? AND rider_id=? AND state='accepted'")->execute([$id,$rider]);
 $p->prepare("INSERT INTO rider_job_events(rider_id,order_id,event_type,reason) VALUES(?,?,'cancelled',?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)")->execute([$rider,$id,$reason]);
 $p->prepare('UPDATE ayoo_pabili_order_flow SET searching_since_utc=UTC_TIMESTAMP(6),assigned_at_utc=NULL,warned_at_utc=NULL,release_count=release_count+1 WHERE order_id=?')->execute([$id]);
 $p->prepare("INSERT INTO order_status_history(order_id,status,actor_user_id,note) VALUES(?,'ready_for_pickup',?,?)")->execute([$id,$actor,'Rider released booking: '.$reason.'. Finding another rider; customer payment retained.']);
 ayooPabiliRiderAvailable($p,$rider);
 ayooSpNotify($p,$o,'released:'.bin2hex(random_bytes(4)),'Your rider released the booking. Finding another rider; you do not need to pay again.');
}
function ayooPabiliRecoveryQueue(PDO $p,array $o):void {
 if(!ayooPabiliFlowReady($p))return;
 $q=$p->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id');$q->execute([$o['id']]);$items=[];
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $i){
  $s=json_decode($i['configuration_snapshot']??'{}',true)?:[];$mods=[];$bundles=[];
  foreach($s['selections']??[] as $sel){$g=(int)($sel['group_id']??0);$option=(int)($sel['option_id']??0);if(!$g||!$option)continue;if(($sel['kind']??'')==='bundle_component')$bundles[$g][]=$option;else $mods[$g][]=['option_id'=>$option,'quantity'=>(int)($sel['quantity']??1)];}
  $items[]=['product_id'=>(int)($s['organizer']['offer_id']??$i['product_id']),'store_id'=>(int)$o['vendor_id'],'store_name'=>'','catalog_source'=>'pabili','name'=>$i['item_name'],'quantity'=>(float)($i['quantity_decimal']??$i['quantity']),'variant_id'=>$i['variant_id']??null,'modifier_selections'=>array_map(fn($g,$opts)=>['group_id'=>$g,'options'=>$opts],array_keys($mods),array_values($mods)),'bundle_selections'=>array_map(fn($g,$opts)=>['group_id'=>$g,'component_ids'=>$opts],array_keys($bundles),array_values($bundles)),'configuration_summary'=>$i['configuration_summary']??'','line_key'=>'recovery:'.$o['id'].':'.$i['id']];
 }
 $p->prepare('INSERT IGNORE INTO ayoo_pabili_cart_recoveries(order_id,customer_id,items_json) VALUES(?,?,?)')->execute([$o['id'],$o['customer_id'],json_encode($items,JSON_THROW_ON_ERROR)]);
}
/** Final cancellation: refund paid money, release COD, queue cart once. Never used for rider release. */
function ayooPabiliCancel(PDO $p,int $id,int $customer,int $actor,string $reason):array {
 if(!$p->inTransaction())throw new LogicException('Locked cancellation transaction required.');
 require_once __DIR__.'/_smart_pabili_shopping.php';require_once __DIR__.'/_smart_dispatch.php';
 $q=$p->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);
 if(!$o||$o['fulfillment_mode']!=='smart_pabili'||(int)$o['customer_id']!==$customer||(int)$o['financial_livemode']!==ayooFinancialLivemode())throw new RuntimeException('Pabili order not found.');
 if($o['status']==='cancelled')return ['cancelled'=>true,'review_required'=>false];
 if($o['status']==='delivered')throw new RuntimeException('Delivered orders require support review.');
 if(ayooPabiliPurchaseStarted($p,$o)){
  if(ayooSpV3Order($p,$id))ayooSpV3Incident($p,$id,$actor,'cancel_after_payment_request','Customer requested cancellation after purchase/payment started.');
  $p->prepare("UPDATE ayoo_sp_orders SET state='cancellation_review',version=version+1 WHERE order_id=?")->execute([$id]);return ['cancelled'=>false,'review_required'=>true];
 }
 ayooPabiliFlowEnsure($p,$id);ayooPabiliReleaseCod($p,$o,$actor);
 ayooSpCancelOperational($p,$id,$actor,$reason);
 $q=$p->prepare('SELECT status FROM orders WHERE id=?');$q->execute([$id]);if($q->fetchColumn()!=='cancelled')return ['cancelled'=>false,'review_required'=>true];
 ayooPabiliRecoveryQueue($p,$o);
 $p->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=UTC_TIMESTAMP(6) WHERE service='order' AND service_id=? AND state='offered'")->execute([$id]);
 $p->prepare('UPDATE ayoo_pabili_order_flow SET searching_since_utc=NULL WHERE order_id=?')->execute([$id]);
 ayooPabiliRiderAvailable($p,(int)($o['rider_id']??0));
 ayooSpNotify($p,$o,'final-cancelled','Order cancelled. Paid refunds go to AYOO Pay. Your items are ready to restore in your cart.');
 return ['cancelled'=>true,'review_required'=>false,'refund_destination'=>$o['payment_method']==='cod'?null:'ayoo_pay'];
}
function ayooPabiliMaintain(PDO $p,int $id):void {
 if(!ayooPabiliFlowReady($p))return;$own=!$p->inTransaction();if($own)$p->beginTransaction();
 try{
  $q=$p->prepare("SELECT * FROM orders WHERE id=? AND fulfillment_mode='smart_pabili' AND financial_livemode=? FOR UPDATE");$q->execute([$id,ayooFinancialLivemode()]);$o=$q->fetch(PDO::FETCH_ASSOC);
  if($o&&$o['status']==='ready_for_pickup'&&$o['rider_id']===null){
   ayooPabiliFlowEnsure($p,$id);$q=$p->prepare('SELECT TIMESTAMPDIFF(SECOND,searching_since_utc,UTC_TIMESTAMP(6)) age,warned_at_utc FROM ayoo_pabili_order_flow WHERE order_id=? FOR UPDATE');$q->execute([$id]);$f=$q->fetch(PDO::FETCH_ASSOC);$age=(int)$f['age'];
   if($age>=900)ayooPabiliCancel($p,$id,(int)$o['customer_id'],0,'No rider accepted within 15 minutes.');
   elseif($age>=600&&$f['warned_at_utc']===null){require_once __DIR__.'/_smart_pabili_shopping.php';$p->prepare('UPDATE ayoo_pabili_order_flow SET warned_at_utc=UTC_TIMESTAMP(6) WHERE order_id=?')->execute([$id]);ayooSpNotify($p,$o,'search-delay','Still finding your rider. You can keep waiting or cancel before purchase.');}
  }
  if($own)$p->commit();
 }catch(Throwable $e){if($own&&$p->inTransaction())$p->rollBack();throw $e;}
}
function ayooPabiliFlowPayload(PDO $p,int $id):?array {
 if(!ayooPabiliFlowReady($p))return null;
 $q=$p->prepare("SELECT o.*,f.searching_since_utc,f.assigned_at_utc,TIMESTAMPDIFF(SECOND,f.searching_since_utc,UTC_TIMESTAMP(6)) search_age,GREATEST(0,120-TIMESTAMPDIFF(SECOND,f.assigned_at_utc,UTC_TIMESTAMP(6))) easy_cancel_seconds FROM orders o LEFT JOIN ayoo_pabili_order_flow f ON f.order_id=o.id WHERE o.id=? AND o.fulfillment_mode='smart_pabili'");$q->execute([$id]);$o=$q->fetch(PDO::FETCH_ASSOC);if(!$o)return null;
 $finding=$o['status']==='ready_for_pickup'&&$o['rider_id']===null;
 $canCancel=in_array($o['status'],['pending','ready_for_pickup','rider_assigned'],true)&&!ayooPabiliPurchaseStarted($p,$o);
 return ['finding_rider'=>$finding,'message'=>$finding?((int)$o['search_age']>=600?'Still finding your rider. You can keep waiting or cancel.':'Finding your rider…'):null,'pickup_radius_km'=>3,'delivery_radius_km'=>7,'can_cancel'=>$canCancel,'easy_cancel_seconds'=>$canCancel?(int)($o['easy_cancel_seconds']??120):0,'search_seconds'=>(int)($o['search_age']??0),'auto_cancel_after_seconds'=>900,'refund_destination'=>'ayoo_pay'];
}
