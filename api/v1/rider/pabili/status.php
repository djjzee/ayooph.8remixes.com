<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
require_once dirname(__DIR__,2).'/_wallet.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$in=ayooInput();$id=(int)($in['id']??0);$next=(string)($in['status']??'');
$allowed=['on_the_way','delivered'];if(!in_array($next,$allowed,true))ayooJson(['success'=>false,'message'=>'Invalid Pabili status.'],422);
try{
 $pdo->beginTransaction();
 $st=$pdo->prepare("SELECT id,status,payment_method,payment_status,total,rider_earning FROM pabili_requests WHERE id=? AND rider_id=? FOR UPDATE");$st->execute([$id,$rid]);$r=$st->fetch();if(!$r)throw new RuntimeException('Pabili request not found.');
 if($next==='on_the_way'&&$r['status']!=='purchased')throw new RuntimeException('Confirm the purchase and receipt first.');
 if($next==='delivered'&&$r['status']!=='on_the_way')throw new RuntimeException('Mark the Pabili request On the way first.');
 $sql=$next==='delivered'?"UPDATE pabili_requests SET status='delivered',delivered_at=NOW() WHERE id=?":"UPDATE pabili_requests SET status='on_the_way' WHERE id=?";$pdo->prepare($sql)->execute([$id]);
 if($next==='delivered'){
   if(ayooP5Enabled() && $r['payment_method']==='cod')ayooP5Collect($pdo,'pabili',$id,$rid,$uid,$r['total']);
   if($r['payment_method']==='cod'&&$r['payment_status']==='unpaid')$pdo->prepare("UPDATE pabili_requests SET payment_status='paid' WHERE id=?")->execute([$id]);
   $activated=ayooSmartDispatchActivateQueued($pdo,'pabili',$id,$rid);
   $pdo->prepare('UPDATE riders SET online_status=? WHERE id=?')->execute([$activated?'busy':ayooRiderIdleStatus($pdo,$rid),$rid]);
   if(!$activated&&ayooSmartDispatchReady($pdo))$pdo->prepare('UPDATE riders SET dispatch_available_since=NOW() WHERE id=?')->execute([$rid]);
 }
 $pdo->prepare("INSERT INTO pabili_status_history (pabili_id,status,actor_user_id,note) VALUES (?,?,?,?)")->execute([$id,$next,$uid,$next==='delivered'?'Pabili delivered to customer.':'Rider is on the way to customer.']);
 if(ayooP5Enabled()&&$next==='delivered'&&ayooWalletReady($pdo))ayooWalletCreditRiderSettlement($pdo,$rid,max(0,(int)round((float)$r['rider_earning']*100)),'pabili',$id);
 else if(!ayooP5Enabled())ayooWalletSettle($pdo,'pabili',$id);
 $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
ayooJson(['success'=>true,'message'=>ayooPabiliStatusLabel($next).'.']);
