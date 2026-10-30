<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
require_once dirname(__DIR__).'/_smart_dispatch.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooPharmacyCustomer($pdo);$id=(int)(ayooInput()['id']??0);
try{
 $pdo->beginTransaction();
 $lock=$pdo->prepare("SELECT id,status FROM pharmacy_requests WHERE id=? AND customer_id=? FOR UPDATE");$lock->execute([$id,(int)$user['id']]);$row=$lock->fetch(PDO::FETCH_ASSOC);if(!$row||!in_array($row['status'],['submitted','clarification_requested','quoted','ready_for_rider'],true))throw new RuntimeException('This prescription request can no longer be cancelled.');ayooSmartDispatchReleaseQueued($pdo,'pharmacy',$id,'Queued pharmacy request cancelled by customer.',(int)$user['id']);
 $st=$pdo->prepare("UPDATE pharmacy_requests SET status='cancelled' WHERE id=? AND customer_id=? AND status IN ('submitted','clarification_requested','quoted','ready_for_rider')");$st->execute([$id,(int)$user['id']]);
 if($st->rowCount()!==1)throw new RuntimeException('This prescription request can no longer be cancelled.');
 ayooPharmacyHistory($pdo,$id,'cancelled',(int)$user['id'],'Prescription request cancelled by customer.');$pdo->commit();
 ayooJson(['success'=>true,'message'=>'Prescription request cancelled.']);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],409);}
