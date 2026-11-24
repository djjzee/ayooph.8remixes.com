<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);ayooRiderAssertJobArea($pdo,$ctx['rider']);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$id=(int)(ayooInput()['id']??0);
if(ayooCodCreditMode($pdo)){require_once dirname(__DIR__,2).'/_rider_jobs_board.php';ayooRiderBoardAcceptResponse($pdo,$ctx,'pharmacy',$id);}
if(ayooIsBicycleRider($ctx['rider']))ayooJson(['success'=>false,'message'=>'Bicycle deliveries require an eligible Smart Dispatch offer.'],409);
if(ayooSmartDispatchReady($pdo) && ayooSmartDispatchSettings($pdo)['enabled'])ayooJson(['success'=>false,'message'=>'Use the active Smart Dispatch offer to accept this delivery.'],409);
if($id<=0)ayooJson(['success'=>false,'message'=>'Pharmacy delivery is required.'],422);
try{
 $pdo->beginTransaction();$rs=$pdo->prepare('SELECT online_status FROM riders WHERE id=? FOR UPDATE');$rs->execute([$rid]);$rr=$rs->fetch();if(!$rr||(string)$rr['online_status']!=='online')throw new RuntimeException('Go online before accepting a pharmacy delivery.');
 $st=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE rider_id=? AND status IN ('rider_assigned','picked_up','on_the_way')");$st->execute([$rid]);if((int)$st->fetchColumn()>0)throw new RuntimeException('Finish your active delivery first.');
 $st=$pdo->prepare("SELECT COUNT(*) FROM pabili_requests WHERE rider_id=? AND status IN ('rider_assigned','arrived_at_shop','purchased','on_the_way')");$st->execute([$rid]);if((int)$st->fetchColumn()>0)throw new RuntimeException('Finish your active Pabili delivery first.');
 $st=$pdo->prepare("SELECT COUNT(*) FROM pharmacy_requests WHERE rider_id=? AND status IN ('rider_assigned','arrived_at_pharmacy','picked_up','on_the_way')");$st->execute([$rid]);if((int)$st->fetchColumn()>0)throw new RuntimeException('Finish your active pharmacy delivery first.');
 $current=$pdo->prepare('SELECT id,payment_method,total FROM pharmacy_requests WHERE id=? AND rider_id IS NULL AND status=\'ready_for_rider\' FOR UPDATE');$current->execute([$id]);$item=$current->fetch(PDO::FETCH_ASSOC);if(!$item)throw new RuntimeException('Pharmacy offer expired.');
 if(ayooP5Enabled() && $item['payment_method']==='cod')ayooP5Reserve($pdo,'pharmacy',$id,$rid,$item['total'],$uid);
 if(ayooP5Enabled() && $item['payment_method']!=='cod' && (ayooP5Settings($pdo)['cod_allow_prepaid_when_restricted']??'1')!=='1' && ayooP5Summary($pdo,$rid)['cod_restricted'])throw new RuntimeException('Account review restricts new deliveries.');
 $st=$pdo->prepare("UPDATE pharmacy_requests SET rider_id=?,status='rider_assigned' WHERE id=? AND rider_id IS NULL AND status='ready_for_rider'");$st->execute([$rid,$id]);if($st->rowCount()!==1)throw new RuntimeException('This pharmacy delivery is no longer available.');
 $pdo->prepare("UPDATE riders SET online_status='busy' WHERE id=?")->execute([$rid]);ayooPharmacyHistory($pdo,$id,'rider_assigned',$uid,'Pharmacy delivery accepted by rider.');$pdo->prepare("INSERT IGNORE INTO rider_pharmacy_job_events (rider_id,pharmacy_request_id,event_type) VALUES (?,?,'accepted')")->execute([$rid,$id]);$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}ayooJson(['success'=>true,'message'=>'Pharmacy delivery accepted.']);
