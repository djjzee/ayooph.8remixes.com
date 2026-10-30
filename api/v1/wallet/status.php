<?php
declare(strict_types=1);
require_once __DIR__.'/_common.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try{$u=ayooWalletUser();$pdo=ayooDb();$reference=(string)($_GET['reference']??'');$mode=ayooFinancialLivemode();$st=$pdo->prepare('SELECT * FROM ayoo_wallet_topups WHERE reference=? AND user_id=? AND livemode=?');$st->execute([$reference,(int)$u['id'],$mode]);$topup=$st->fetch();
if($topup){if(!empty($topup['checkout_id']))$topup=ayooWalletReconcileTopup($pdo,(string)$topup['checkout_id']);ayooJson(['success'=>true,'data'=>['status'=>$topup['status'],'reference'=>$reference,'checkout_url'=>$topup['checkout_url']??null]]);}
$st=$pdo->prepare('SELECT id FROM ayoo_wallet_withdrawals WHERE reference=? AND user_id=? AND livemode=?');$st->execute([$reference,(int)$u['id'],$mode]);$id=(int)$st->fetchColumn();if(!$id)throw new RuntimeException('Wallet transaction not found.');$withdrawal=ayooWalletReconcileWithdrawal($pdo,$id);ayooJson(['success'=>true,'data'=>['status'=>$withdrawal['status'],'reference'=>$reference]]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
