<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);ayooRiderAssertJobArea($pdo,$ctx['rider']);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$id=(int)(ayooInput()['id']??0);
if(ayooCodCreditMode($pdo)){require_once dirname(__DIR__,2).'/_rider_jobs_board.php';ayooRiderBoardAcceptResponse($pdo,$ctx,'pabili',$id);}
if(ayooIsBicycleRider($ctx['rider']))ayooJson(['success'=>false,'message'=>'Bicycle deliveries require an eligible Smart Dispatch offer.'],409);
if(ayooSmartDispatchReady($pdo) && ayooSmartDispatchSettings($pdo)['enabled'])ayooJson(['success'=>false,'message'=>'Use the active Smart Dispatch offer to accept this delivery.'],409);
if((string)$ctx['rider']['online_status']!=='online')ayooJson(['success'=>false,'message'=>'Go online before accepting a Pabili job.'],409);
try{
 $pdo->beginTransaction();
 $lockR=$pdo->prepare('SELECT id FROM riders WHERE id=? FOR UPDATE');$lockR->execute([$rid]);if(!$lockR->fetchColumn())throw new RuntimeException('Unknown rider.');
 $activeOrders=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE rider_id=? AND status IN ('rider_assigned','picked_up','on_the_way')");$activeOrders->execute([$rid]);
 $activePabili=$pdo->prepare("SELECT COUNT(*) FROM pabili_requests WHERE rider_id=? AND status IN ('rider_assigned','arrived_at_shop','purchased','on_the_way')");$activePabili->execute([$rid]);
 $activePharmacy=$pdo->prepare("SELECT COUNT(*) FROM pharmacy_requests WHERE rider_id=? AND status IN ('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way')");$activePharmacy->execute([$rid]);
 if((int)$activeOrders->fetchColumn()>0||(int)$activePabili->fetchColumn()>0||(int)$activePharmacy->fetchColumn()>0)throw new RuntimeException('Finish your active delivery first.');
 $current=$pdo->prepare('SELECT id,payment_method,total FROM pabili_requests WHERE id=? AND rider_id IS NULL AND status=\'pending\' FOR UPDATE');$current->execute([$id]);$item=$current->fetch(PDO::FETCH_ASSOC);if(!$item)throw new RuntimeException('Pabili offer expired.');
 if(ayooP5Enabled() && $item['payment_method']==='cod')ayooP5Reserve($pdo,'pabili',$id,$rid,$item['total'],$uid);
 if(ayooP5Enabled() && $item['payment_method']!=='cod' && (ayooP5Settings($pdo)['cod_allow_prepaid_when_restricted']??'1')!=='1' && ayooP5Summary($pdo,$rid)['cod_restricted'])throw new RuntimeException('Account review restricts new deliveries.');
 $st=$pdo->prepare("UPDATE pabili_requests SET rider_id=?,status='rider_assigned' WHERE id=? AND rider_id IS NULL AND status='pending'");$st->execute([$rid,$id]);
 if($st->rowCount()!==1)throw new RuntimeException('This Pabili job is no longer available.');
 $pdo->prepare("UPDATE riders SET online_status='busy' WHERE id=?")->execute([$rid]);
 $pdo->prepare("INSERT INTO pabili_status_history (pabili_id,status,actor_user_id,note) VALUES (?,'rider_assigned',?,'Pabili job accepted by rider.')")->execute([$id,$uid]);
 $pdo->prepare("INSERT IGNORE INTO rider_pabili_job_events (rider_id,pabili_id,event_type) VALUES (?,?,'accepted')")->execute([$rid,$id]);
 $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
ayooJson(['success'=>true,'message'=>'Pabili job accepted.']);
