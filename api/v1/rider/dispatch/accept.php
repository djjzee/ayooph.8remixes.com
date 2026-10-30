<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$offerId=(int)(ayooInput()['offer_id']??0);if($offerId<1)ayooJson(['success'=>false,'message'=>'Offer is required.'],422);
try{
 $pdo->beginTransaction();$q=$pdo->prepare("SELECT * FROM ayoo_dispatch_offers WHERE id=? AND rider_id=? AND state='offered' AND expires_at_utc>UTC_TIMESTAMP(6) FOR UPDATE");$q->execute([$offerId,$rid]);$offer=$q->fetch(PDO::FETCH_ASSOC);
 if(!$offer)throw new RuntimeException('This booking offer has expired.');
 $booking=ayooSmartDispatchBooking($pdo,(string)$offer['service'],(int)$offer['service_id']);if(!$booking)throw new RuntimeException('Booking is unavailable.');
 $candidate=['rider_id'=>$rid,'target_state'=>$offer['target_state']];$result=ayooSmartDispatchCommit($pdo,$booking,$candidate,$offerId,riderConfirmed:true);$pdo->commit();
 ayooJson(['success'=>true,'message'=>$result['target_state']==='queued'?'Next delivery reserved.':'Delivery assigned.','data'=>['service'=>$booking['service'],'service_id'=>(int)$booking['id'],'assignment_state'=>$result['target_state']]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}

