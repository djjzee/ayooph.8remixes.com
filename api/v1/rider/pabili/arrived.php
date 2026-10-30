<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$id=(int)(ayooInput()['id']??0);
$st=$pdo->prepare("UPDATE pabili_requests SET status='arrived_at_shop' WHERE id=? AND rider_id=? AND status='rider_assigned'");$st->execute([$id,$rid]);if($st->rowCount()!==1)ayooJson(['success'=>false,'message'=>'Pabili request is not ready for this action.'],409);
$pdo->prepare("INSERT INTO pabili_status_history (pabili_id,status,actor_user_id,note) VALUES (?,'arrived_at_shop',?,'Rider arrived at the shop.')")->execute([$id,$uid]);
ayooJson(['success'=>true,'message'=>'Arrival recorded.']);
