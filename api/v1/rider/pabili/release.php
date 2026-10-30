<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$in=ayooInput();$id=(int)($in['id']??0);$reason=trim((string)($in['reason']??'Released by rider before purchase'));
try{
 $pdo->beginTransaction();
 if(ayooP5Enabled()){
    $lock=$pdo->prepare('SELECT id,payment_method,status FROM pabili_requests WHERE id=? AND rider_id=? FOR UPDATE');$lock->execute([$id,$rid]);$target=$lock->fetch(PDO::FETCH_ASSOC);
    if(!$target)throw new RuntimeException('COD delivery not assigned.');
    if($target['payment_method']==='cod')ayooP5Release($pdo,'pabili',$id,$rid,$uid);
 }
 $st=$pdo->prepare("UPDATE pabili_requests SET rider_id=NULL,status='pending' WHERE id=? AND rider_id=? AND status IN ('rider_assigned','arrived_at_shop')");$st->execute([$id,$rid]);if($st->rowCount()!==1)throw new RuntimeException('This Pabili request can no longer be released.');
 ayooSmartDispatchHandleActiveFailure($pdo,'pabili',$id,$rid,$uid);
 $pdo->prepare('UPDATE riders SET online_status=? WHERE id=?')->execute([ayooRiderIdleStatus($pdo,$rid),$rid]);
 $pdo->prepare("INSERT INTO pabili_status_history (pabili_id,status,actor_user_id,note) VALUES (?,'pending',?,?)")->execute([$id,$uid,$reason]);
 $pdo->prepare("INSERT IGNORE INTO rider_pabili_job_events (rider_id,pabili_id,event_type,reason) VALUES (?,?,'cancelled',?)")->execute([$rid,$id,$reason]);
 $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
ayooJson(['success'=>true,'message'=>'Pabili request released back to available jobs.']);
