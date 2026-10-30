<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$id=(int)(ayooInput()['id']??0);
try{$pdo->beginTransaction();
if(ayooP5Enabled()){$lock=$pdo->prepare('SELECT id,payment_method,status FROM pharmacy_requests WHERE id=? AND rider_id=? FOR UPDATE');$lock->execute([$id,$rid]);$target=$lock->fetch(PDO::FETCH_ASSOC);if(!$target)throw new RuntimeException('Delivery not assigned.');if($target['payment_method']==='cod')ayooP5Release($pdo,'pharmacy',$id,$rid,$uid);}
$st=$pdo->prepare("UPDATE pharmacy_requests SET rider_id=NULL,status='ready_for_rider' WHERE id=? AND rider_id=? AND status IN ('rider_assigned','arrived_at_pharmacy')");$st->execute([$id,$rid]);if($st->rowCount()!==1)throw new RuntimeException('This pharmacy delivery can no longer be released.');ayooSmartDispatchHandleActiveFailure($pdo,'pharmacy',$id,$rid,$uid);$pdo->prepare('UPDATE riders SET online_status=? WHERE id=?')->execute([ayooRiderIdleStatus($pdo,$rid),$rid]);$pdo->prepare("INSERT INTO rider_pharmacy_job_events (rider_id,pharmacy_request_id,event_type,reason) VALUES (?,?,'cancelled','Released before pickup') ON DUPLICATE KEY UPDATE reason=VALUES(reason),created_at=CURRENT_TIMESTAMP")->execute([$rid,$id]);ayooPharmacyHistory($pdo,$id,'ready_for_rider',$uid,'Rider released delivery before pickup. Finding another rider.');$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}ayooJson(['success'=>true,'message'=>'Pharmacy delivery released.']);
