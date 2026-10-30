<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_rider.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$offerId=(int)(ayooInput()['offer_id']??0);if($offerId<1)ayooJson(['success'=>false,'message'=>'Offer is required.'],422);
$pdo->beginTransaction();try{$q=$pdo->prepare("SELECT * FROM ayoo_dispatch_offers WHERE id=? AND rider_id=? FOR UPDATE");$q->execute([$offerId,$rid]);$o=$q->fetch(PDO::FETCH_ASSOC);if(!$o||$o['state']!=='offered')throw new RuntimeException('Offer is no longer active.');$pdo->prepare("UPDATE ayoo_dispatch_offers SET state='declined',responded_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$offerId]);ayooSmartDispatchLog($pdo,$o['service'],(int)$o['service_id'],$rid,'offer_declined','Rider declined the manual offer.',['offer_id'=>$offerId,'score'=>$o['score'],'pickup_eta_seconds'=>$o['pickup_eta_seconds'],'mode'=>'manual','target_state'=>$o['target_state']]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
// The decline has committed, so immediately create the next rider's offer.
// Polling remains a fallback, but the next online rider no longer waits for a
// later app refresh before the 15-second rotation continues.
try{ayooSmartDispatchTick($pdo);}catch(Throwable $ignored){}
ayooJson(['success'=>true,'message'=>'Offer declined and passed to the next eligible rider.']);
