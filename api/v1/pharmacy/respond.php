<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooPharmacyCustomer($pdo);$in=ayooInput();$id=(int)($in['id']??0);$message=trim((string)($in['message']??''));if($message==='')ayooJson(['success'=>false,'message'=>'Enter your reply to the pharmacy.'],422);
$st=$pdo->prepare("UPDATE pharmacy_requests SET customer_response=?,status='submitted' WHERE id=? AND customer_id=? AND status='clarification_requested'");$st->execute([$message,$id,(int)$user['id']]);if($st->rowCount()!==1)ayooJson(['success'=>false,'message'=>'This request is not waiting for a clarification reply.'],409);
ayooPharmacyHistory($pdo,$id,'submitted',(int)$user['id'],'Customer replied to the pharmacy clarification request.');ayooJson(['success'=>true,'message'=>'Reply sent to pharmacy.']);
