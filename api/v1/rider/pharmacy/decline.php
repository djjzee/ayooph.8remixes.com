<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$rid=(int)$ctx['rider']['rider_id'];$id=(int)(ayooInput()['id']??0);$st=$pdo->prepare("SELECT id FROM pharmacy_requests WHERE id=? AND status='ready_for_rider' AND rider_id IS NULL");$st->execute([$id]);if(!$st->fetch())ayooJson(['success'=>false,'message'=>'This pharmacy delivery is no longer available.'],409);
$pdo->prepare("INSERT INTO rider_pharmacy_job_events (rider_id,pharmacy_request_id,event_type) VALUES (?,?,'declined') ON DUPLICATE KEY UPDATE created_at=CURRENT_TIMESTAMP")->execute([$rid,$id]);ayooJson(['success'=>true,'message'=>'Pharmacy delivery skipped.']);
