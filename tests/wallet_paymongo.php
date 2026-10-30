<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/api/v1/_wallet_paymongo.php';
if(ayooEnvironmentMode()!=='test')throw new RuntimeException('TEST mode required.');
function must(bool $ok,string $message): void{if(!$ok)throw new RuntimeException($message);}
$pdo=ayooDb();$pdo->beginTransaction();
try{
 $suffix=bin2hex(random_bytes(8));$pdo->prepare("INSERT INTO users(role,name,email,password_hash,status) VALUES('customer','Wallet provider test',?,?,'active')")->execute(['wallet_provider_'.$suffix.'@example.invalid',password_hash('TestOnly123',PASSWORD_DEFAULT)]);$uid=(int)$pdo->lastInsertId();ayooWalletInit($pdo,$uid);
 $ref='TU-'.$suffix;$checkout='cs_'.$suffix;$payment='pay_'.$suffix;
 $pdo->prepare("INSERT INTO ayoo_wallet_topups(reference,user_id,amount_cents,checkout_id,status,livemode,request_key) VALUES(?,?,20000,?,'pending',0,?)")->execute([$ref,$uid,$checkout,$suffix]);
 $pending=static fn()=>['data'=>['attributes'=>['reference_number'=>$ref,'livemode'=>false,'payments'=>[]]]];
 ayooWalletReconcileTopup($pdo,$checkout,$pending);must(ayooWalletBalance($pdo,$uid)===0,'Pending top-up credited money');
 $paid=static fn()=>['data'=>['attributes'=>['reference_number'=>$ref,'livemode'=>false,'payments'=>[['id'=>$payment,'attributes'=>['status'=>'paid','amount'=>20000,'currency'=>'PHP','fee'=>600]]]]]];
 ayooWalletReconcileTopup($pdo,$checkout,$paid);ayooWalletReconcileTopup($pdo,$checkout,$paid);must(ayooWalletBalance($pdo,$uid)===20000,'Paid top-up or replay incorrect');
 $ref2='MISMATCH-'.$suffix;$checkout2='cs_bad_'.$suffix;$pdo->prepare("INSERT INTO ayoo_wallet_topups(reference,user_id,amount_cents,checkout_id,status,livemode,request_key) VALUES(?,?,20000,?,'pending',0,?)")->execute([$ref2,$uid,$checkout2,'bad_'.$suffix]);
 $wrong=static fn()=>['data'=>['attributes'=>['reference_number'=>$ref2,'livemode'=>false,'payments'=>[['id'=>'pay_bad_'.$suffix,'attributes'=>['status'=>'paid','amount'=>19999,'currency'=>'PHP','fee'=>600]]]]]];
 try{ayooWalletReconcileTopup($pdo,$checkout2,$wrong);throw new LogicException('Mismatched amount accepted');}catch(RuntimeException $e){}
 must(ayooWalletBalance($pdo,$uid)===20000,'Wrong amount modified wallet');
 $pdo->prepare("INSERT INTO users(role,name,email,password_hash,status) VALUES('rider','COD top-up test',?,?,'active')")->execute(['cod_topup_'.$suffix.'@example.invalid',password_hash('TestOnly123',PASSWORD_DEFAULT)]);$riderUid=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO riders(user_id,vehicle_type,vehicle_plate,online_status) VALUES(?,'Motorcycle',?,'offline')")->execute([$riderUid,'COD-'.$suffix]);$riderId=(int)$pdo->lastInsertId();ayooWalletInit($pdo,$riderUid);
 $limit=ayooWalletRiderCodLimit($pdo,$riderId);$directAmount=min(10000,max(0,$limit));
 if($directAmount>0){
  $gapBefore=min(5000,$directAmount);$prefill=max(0,$limit-$gapBefore);
  if($prefill>0)ayooWalletPost($pdo,'cod-prefill:'.$suffix,[ayooWalletRiderReserveKey($riderId)=>$prefill,'system:test'=>-$prefill],'COD reserve test prefill');
  $codRef='COD-'.$suffix;$codCheckout='cs_cod_'.$suffix;$codPayment='pay_cod_'.$suffix;$codKey='codreserve_'.$riderId.'_'.$suffix;
  $pdo->prepare("INSERT INTO ayoo_wallet_topups(reference,user_id,amount_cents,checkout_id,status,livemode,request_key) VALUES(?,?,?,?, 'pending',0,?)")->execute([$codRef,$riderUid,$directAmount,$codCheckout,$codKey]);
  $codPaid=static fn()=>['data'=>['attributes'=>['reference_number'=>$codRef,'livemode'=>false,'payments'=>[['id'=>$codPayment,'attributes'=>['status'=>'paid','amount'=>$directAmount,'currency'=>'PHP','fee'=>0]]]]]];
  ayooWalletReconcileTopup($pdo,$codCheckout,$codPaid);ayooWalletReconcileTopup($pdo,$codCheckout,$codPaid);
  must(ayooWalletRiderReserveBalance($pdo,$riderId)===$limit,'GCash COD top-up did not restore the configured allocation.');
  must(ayooWalletBalance($pdo,$riderUid)===$directAmount-$gapBefore,'GCash COD overage was not preserved in AYOO Pay.');
 }
 foreach(['succeeded','failed'] as $state){
  $reference='WD-'.$state.'-'.$suffix;$tid='tr_'.$state.'_'.$suffix;
  $pdo->prepare("INSERT INTO ayoo_wallet_withdrawals(reference,user_id,role,amount_cents,institution_code,institution_name,provider,account_name,account_number,status,transfer_id,livemode,request_key) VALUES(?,?,'vendor',5000,'TEST','Test','instapay','Test','0000000000','pending',?,0,?)")->execute([$reference,$uid,$tid,$state.'_'.$suffix]);$id=(int)$pdo->lastInsertId();
  ayooWalletPost($pdo,'withdrawal-hold:'.$id,['user:'.$uid=>-5000,'system:withdrawals'=>5000],'Test hold');
  $transfer=static fn()=>['data'=>['id'=>$tid,'status'=>$state,'reference_number'=>$reference,'amount'=>5000,'currency'=>'PHP','fee'=>1000]];
  ayooWalletReconcileWithdrawal($pdo,$id,$transfer);ayooWalletReconcileWithdrawal($pdo,$id,$transfer);
 }
 must(ayooWalletBalance($pdo,$uid)===15000,'Withdrawal fees or failed refund incorrect');
 must((int)$pdo->query('SELECT SUM(balance_cents) FROM ayoo_wallet_accounts')->fetchColumn()===0,'Provider ledger does not balance');
 $raw='{"test":true}';$timestamp=(string)time();$cfg=['livemode'=>false,'webhook_secret'=>'test-only'];$signature='t='.$timestamp.',te='.hash_hmac('sha256',$timestamp.'.'.$raw,'test-only');
 must(ayooPaymongoVerifySignature($raw,$signature,$cfg),'Valid signature rejected');must(!ayooPaymongoVerifySignature($raw.'x',$signature,$cfg),'Tampered webhook accepted');$cfg['livemode']=true;must(!ayooPaymongoVerifySignature($raw,$signature,$cfg),'Wrong-mode webhook accepted');
 echo "PASS: unconfirmed top-up, paid replay, amount mismatch, direct GCash COD allocation, successful/failed withdrawals, AYOO fee absorption, webhook signatures and mode isolation. No external money moved.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();}
