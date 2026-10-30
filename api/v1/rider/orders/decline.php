<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooRiderContext($pdo);$riderId=(int)$ctx['rider']['rider_id'];$in=ayooInput();
$orderId=(int)($in['order_id']??0);$reason=trim((string)($in['reason']??''));
if($orderId<=0) ayooJson(['success'=>false,'message'=>'Order is required.'],422);
$st=$pdo->prepare("SELECT id FROM orders WHERE id=? AND status='ready_for_pickup' AND rider_id IS NULL LIMIT 1");$st->execute([$orderId]);
if(!$st->fetch()) ayooJson(['success'=>false,'message'=>'This delivery is no longer available.'],409);
$pdo->prepare("INSERT INTO rider_job_events (rider_id,order_id,event_type,reason) VALUES (?,?,'declined',?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)")
    ->execute([$riderId,$orderId,$reason!==''?$reason:null]);
ayooJson(['success'=>true,'message'=>'Delivery skipped.']);
