<?php
declare(strict_types=1);
require_once __DIR__.'/_common.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$raw=file_get_contents('php://input')?:'';$json=json_decode($raw,true);if(!is_array($json))ayooJson(['success'=>false,'message'=>'Invalid payload.'],400);
$event=$json['data']['attributes']??$json['data']??[];$resource=$event['data']??[];
$mode=(bool)($event['livemode']??false);if($mode!==(ayooPaymentMode()==='live'))ayooJson(['success'=>false,'message'=>'Wrong payment provider webhook mode.'],409);
$signature=(string)($_SERVER['HTTP_PAYMONGO_SIGNATURE']??$_SERVER['HTTP_X_PAYMONGO_SIGNATURE']??'');
if(!ayooPaymongoVerifySignature($raw,$signature,ayooPaymongoWebhookSettings('wallet')))ayooJson(['success'=>false,'message'=>'Invalid webhook signature.'],401);
try{
 if(($event['type']??'')==='checkout_session.payment.paid'&&($resource['type']??'')==='checkout_session')ayooWalletReconcileTopup(ayooDb(),(string)$resource['id']);
 if(in_array($event['type']??'',['payment.paid','payment_intent.succeeded'],true)){
  $id=($resource['type']??'')==='payment_intent'?(string)($resource['id']??''):(string)($resource['attributes']['payment_intent_id']??'');
  if($id!==''){$q=ayooDb()->prepare('SELECT checkout_id FROM ayoo_wallet_topups WHERE checkout_id=? AND livemode=?');$q->execute([$id,$mode?1:0]);if($q->fetchColumn())ayooWalletReconcileTopup(ayooDb(),$id);}
 }

 ayooJson(['success'=>true]);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>'Wallet webhook could not be reconciled.'],500);}
