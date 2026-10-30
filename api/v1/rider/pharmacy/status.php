<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__,2).'/_wallet.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$in=ayooInput();$id=(int)($in['id']??0);$next=trim((string)($in['status']??''));
$transition=['picked_up'=>['arrived_at_pharmacy'],'on_the_way'=>['picked_up'],'delivered'=>['on_the_way']];if(!isset($transition[$next]))ayooJson(['success'=>false,'message'=>'Invalid pharmacy delivery status.'],422);
try{$pdo->beginTransaction();$st=$pdo->prepare('SELECT id,status,payment_method,payment_status,total,rider_earning FROM pharmacy_requests WHERE id=? AND rider_id=? FOR UPDATE');$st->execute([$id,$rid]);$r=$st->fetch();if(!$r)throw new RuntimeException('Pharmacy delivery not found.');if(!in_array((string)$r['status'],$transition[$next],true))throw new RuntimeException('Complete the previous pharmacy delivery step first.');
 if($next==='delivered' && ayooP5Enabled() && $r['payment_method']==='cod')ayooP5Collect($pdo,'pharmacy',$id,$rid,$uid,$r['total']);
 if($next==='delivered'){$pdo->prepare("UPDATE pharmacy_requests SET status='delivered',delivered_at=NOW(),payment_status=CASE WHEN payment_method='cod' AND payment_status='unpaid' THEN 'paid' ELSE payment_status END WHERE id=?")->execute([$id]);$activated=ayooSmartDispatchActivateQueued($pdo,'pharmacy',$id,$rid);$pdo->prepare('UPDATE riders SET online_status=? WHERE id=?')->execute([$activated?'busy':ayooRiderIdleStatus($pdo,$rid),$rid]);if(!$activated&&ayooSmartDispatchReady($pdo))$pdo->prepare('UPDATE riders SET dispatch_available_since=NOW() WHERE id=?')->execute([$rid]);}
 else{$pdo->prepare('UPDATE pharmacy_requests SET status=? WHERE id=?')->execute([$next,$id]);}
 $note=match($next){'picked_up'=>'Medicines picked up from pharmacy.','on_the_way'=>'Rider is on the way to customer.','delivered'=>'Medicines delivered to customer.',default=>'Status updated.'};ayooPharmacyHistory($pdo,$id,$next,$uid,$note);if(ayooP5Enabled()&&$next==='delivered'&&ayooWalletReady($pdo))ayooWalletCreditRiderSettlement($pdo,$rid,max(0,(int)round((float)$r['rider_earning']*100)),'pharmacy',$id);else if(!ayooP5Enabled())ayooWalletSettle($pdo,'pharmacy',$id);$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}ayooJson(['success'=>true,'message'=>ayooPharmacyStatusLabel($next).'.']);
