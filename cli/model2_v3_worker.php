<?php
declare(strict_types=1);if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_shopping.php';$pdo=require dirname(__DIR__).'/config/database.php';if(!ayooSpV3Ready($pdo))exit;
$q=$pdo->prepare("SELECT * FROM ayoo_sp_v3_attempts WHERE livemode=? AND status IN('queued','submitting','pending','unknown_status') ORDER BY id LIMIT 100");$q->execute([ayooFinancialLivemode()]);
foreach($q->fetchAll(PDO::FETCH_ASSOC) as $a){try{
 if($a['status']==='queued')ayooSpV3Work($pdo,(int)$a['id']);
 else{$result=ayooSpV3ProviderPoll($pdo,$a);$pdo->beginTransaction();ayooSpV3Result($pdo,(int)$a['id'],$result);$pdo->commit();}
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[AYOO Model 2 worker] attempt '.(int)$a['id'].' remains in review.');}}
// Bounded confirmation timeout creates a dispute; it never forges customer receipt.
$q=$pdo->prepare("SELECT o.id FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.financial_livemode=? AND s.execution_mode='secure_v3' AND o.status='delivered' AND s.customer_received_at_utc IS NULL AND o.updated_at<NOW()-INTERVAL 24 HOUR LIMIT 100");$q->execute([ayooFinancialLivemode()]);
foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){$pdo->beginTransaction();try{ayooSpV3Incident($pdo,(int)$id,0,'confirmation_timeout','Customer has not confirmed within 24 hours; review drop-off evidence and dispute without automatic success.');$pdo->commit();}catch(Throwable $e){$pdo->rollBack();}}
