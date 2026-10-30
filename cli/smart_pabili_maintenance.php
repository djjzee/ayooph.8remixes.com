<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_shopping.php';
require_once dirname(__DIR__).'/api/v1/_smart_dispatch.php';
$pdo=require dirname(__DIR__).'/config/database.php';if(!ayooSpReady($pdo))exit;
$q=$pdo->query("SELECT o.id FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.financial_livemode=".ayooFinancialLivemode()." AND o.status NOT IN('delivered','cancelled') ORDER BY s.updated_at_utc LIMIT 100");
foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){try{$pdo->beginTransaction();$s=$pdo->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$s->execute([(int)$id]);ayooSpExpire($pdo,$s->fetch(PDO::FETCH_ASSOC));$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[AYOO shopping maintenance] '.$e->getMessage());}}
ayooSmartDispatchTick($pdo);
if(ayooSpOperationalReady($pdo)){
 $q=$pdo->query("SELECT o.id FROM orders o JOIN ayoo_sp_orders s ON s.order_id=o.id WHERE o.financial_livemode=".ayooFinancialLivemode()." AND s.execution_mode='operational' AND o.status='delivered' AND s.settled_at_utc IS NULL ORDER BY s.updated_at_utc LIMIT 100");
 foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){try{$pdo->beginTransaction();ayooSpTrySettle($pdo,(int)$id);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[AYOO shopping settlement] '.$e->getMessage());}}
}
