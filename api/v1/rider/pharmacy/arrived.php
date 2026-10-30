<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$uid=(int)$ctx['user']['id'];$id=(int)(ayooInput()['id']??0);$st=$pdo->prepare("UPDATE pharmacy_requests SET status='arrived_at_pharmacy' WHERE id=? AND rider_id=? AND status='rider_assigned'");$st->execute([$id,$rid]);if($st->rowCount()!==1)ayooJson(['success'=>false,'message'=>'Unable to mark arrival for this delivery.'],409);ayooPharmacyHistory($pdo,$id,'arrived_at_pharmacy',$uid,'Rider arrived at pharmacy.');ayooJson(['success'=>true,'message'=>'Arrived at pharmacy.']);
