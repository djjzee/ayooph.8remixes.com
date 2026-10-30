<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_wallet_paymongo.php';
require_once dirname(__DIR__).'/api/v1/_phase6_settlement.php';
try{
 if(ayooEnvironmentIsTest())throw new RuntimeException('Production rider withdrawal job cannot run in TEST mode.');
 ayooP6Assert();$pdo=require dirname(__DIR__).'/config/database.php';$results=[];
 foreach($pdo->query("SELECT id FROM ayoo_wallet_withdrawals WHERE role='rider' AND status='pending' AND transfer_id IS NOT NULL ORDER BY id LIMIT 250")->fetchAll(PDO::FETCH_COLUMN) as $id){try{$w=ayooWalletReconcileWithdrawal($pdo,(int)$id);$results[]=['id'=>(int)$id,'status'=>$w['status']];}catch(Throwable $e){$results[]=['id'=>(int)$id,'status'=>'reconcile_error','reason'=>mb_substr($e->getMessage(),0,160)];}}
 foreach($pdo->query("SELECT id FROM ayoo_wallet_withdrawals WHERE role='rider' AND status='requested' ORDER BY id LIMIT 100")->fetchAll(PDO::FETCH_COLUMN) as $id){try{ayooWalletDispatchWithdrawal($pdo,(int)$id,0);$results[]=['id'=>(int)$id,'status'=>'dispatched'];}catch(Throwable $e){$results[]=['id'=>(int)$id,'status'=>'held_or_failed','reason'=>mb_substr($e->getMessage(),0,160)];}}
 fwrite(STDOUT,json_encode(['status'=>'completed','results'=>$results],JSON_UNESCAPED_SLASHES).PHP_EOL);
}catch(Throwable $e){fwrite(STDERR,'LIVE rider withdrawal job failed: '.mb_substr($e->getMessage(),0,500).PHP_EOL);exit(1);}
