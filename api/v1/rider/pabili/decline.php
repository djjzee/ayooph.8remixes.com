<?php
declare(strict_types=1);
require_once __DIR__ . '/_pabili.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$in=ayooInput();$id=(int)($in['id']??0);$reason=trim((string)($in['reason']??''));
$st=$pdo->prepare("SELECT id FROM pabili_requests WHERE id=? AND status='pending' AND rider_id IS NULL");$st->execute([$id]);if(!$st->fetch())ayooJson(['success'=>false,'message'=>'Pabili job is no longer available.'],409);
$pdo->prepare("INSERT IGNORE INTO rider_pabili_job_events (rider_id,pabili_id,event_type,reason) VALUES (?,?,'declined',?)")->execute([$rid,$id,$reason!==''?$reason:null]);
ayooJson(['success'=>true,'message'=>'Pabili job skipped.']);
