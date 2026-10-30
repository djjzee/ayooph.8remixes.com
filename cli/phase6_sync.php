<?php
declare(strict_types=1);
// Local CLI only; set AYOO_PHASE6_ENABLED=1 explicitly, TEST environment only.
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only.');}
require_once dirname(__DIR__).'/api/v1/_phase6_settlement.php';
ayooP6Assert();$pdo=require dirname(__DIR__).'/config/database.php';
$q=$pdo->query("SELECT o.id FROM orders o JOIN ayoo_phase3_order_financials f ON f.order_id=o.id LEFT JOIN ayoo_phase6_settlements s ON s.service='order' AND s.service_id=o.id AND s.party_type='vendor' WHERE o.status='delivered' AND s.id IS NULL ORDER BY o.id ASC LIMIT 100");
$done=0;$errors=[];foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){try{ayooP6AccrueOrder($pdo,(int)$id);$done++;}catch(Throwable $e){$errors[]=['order'=>$id,'message'=>$e->getMessage()];}}
$refresh=ayooP6Refresh($pdo,500);echo json_encode(['orders_accrued'=>$done,'eligibility_refreshed'=>$refresh['processed'],'manual_review'=>$errors,'simulation_only'=>true],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
