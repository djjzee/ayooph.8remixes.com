<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__).'/_customer_credit.php';
require_once dirname(__DIR__).'/_wallet.php';
$pdo=ayooDb();$user=ayooAuthUser($pdo);
if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$uid=(int)$user['id'];$method=(string)($_SERVER['REQUEST_METHOD']??'GET');
if(!in_array($method,['GET','POST'],true))ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try {
 if($method==='POST') {
  $in=ayooInput();
  if(($in['action']??'')!=='accept'||($in['confirm_terms']??false)!==true)
   throw new RuntimeException('Confirm that the exact outstanding amount will be automatically deducted from your future verified AYOO Pay top-ups, without interest or extra fees.');
  $orderId=(int)($in['order_id']??0);
  if($orderId<=0)throw new RuntimeException('Order required.');
  $pdo->beginTransaction();
  try {
   $consent=ayooCustomerCreditConsent($pdo,$orderId,$uid);
   $pdo->commit();
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 $summary=ayooCustomerCreditSummary($pdo,$uid);
 $balance=ayooWalletReady($pdo)?ayooWalletBalance($pdo,$uid):0;
 $summary['wallet_balance_cents']=$balance;
 $summary['net_position_cents']=$balance-$summary['outstanding_cents'];
 $summary['pilot_enabled']=ayooCustomerCreditOfferEnabled($pdo);
 ayooJson(['success'=>true,'data'=>$summary]);
}catch(Throwable $e){
 if($pdo->inTransaction())$pdo->rollBack();
 ayooJson(['success'=>false,'message'=>$e instanceof RuntimeException?$e->getMessage():'Customer Credit unavailable.'],422);
}
