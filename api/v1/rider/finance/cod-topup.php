<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_bootstrap.php';
require_once dirname(__DIR__,2).'/_wallet_paymongo.php';
require_once dirname(__DIR__,2).'/_phase5_cod.php';
require_once dirname(__DIR__,2).'/wallet/_common.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try{
 $pdo=ayooDb();$user=ayooAuthUser($pdo);if(($user['role']??'')!=='rider')ayooJson(['success'=>false,'message'=>'A rider account is required.'],403);
 $q=$pdo->prepare('SELECT id FROM riders WHERE user_id=? LIMIT 1');$q->execute([(int)$user['id']]);$riderId=(int)$q->fetchColumn();if($riderId<1)throw new RuntimeException('Rider profile not found.');
 $in=ayooInput();$method=(string)($in['payment_method']??'');$request=(string)($in['request_key']??'');if(!preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$request))throw new RuntimeException('A valid COD payment request is required.');
 $creditMode=ayooCodCreditMode($pdo);if($method!=='ayoo_pay'){ $active=ayooWalletMethods();if(!in_array($method,$active,true))throw new RuntimeException('That payment method is not currently activated.'); }elseif($creditMode)throw new RuntimeException('Choose a PayMongo payment method for COD remittance.');
 $summary=ayooP5Summary($pdo,$riderId);$maximum=ayooP5Money($summary['requestable_remittance']);
 $amount=$creditMode?ayooP5Money($in['amount']??'0'):max(0,ayooWalletRiderCodLimit($pdo,$riderId)-ayooWalletRiderReserveBalance($pdo,$riderId));
 if($creditMode&&($amount<2000||$amount>$maximum))throw new RuntimeException($maximum<2000?'Your payable COD balance is below the provider minimum of ₱20.':'Enter an amount from ₱20 up to your remaining COD balance of ₱'.number_format($maximum/100,2,'.',',').'.');
 if($amount<1)ayooJson(['success'=>true,'data'=>['action'=>'completed','amount_cents'=>0,'message'=>$creditMode?'Your collected COD balance is already paid.':'Your COD allocation is already full.']]);
 if(!$creditMode&&$method==='ayoo_pay'){
  ayooWalletInit($pdo,(int)$user['id']);$pdo->beginTransaction();try{$reserveKey=ayooWalletRiderReserveKey($riderId);$wallet=$pdo->prepare('SELECT balance_cents FROM ayoo_wallet_accounts WHERE user_id=? FOR UPDATE');$wallet->execute([(int)$user['id']]);if((int)$wallet->fetchColumn()<$amount){$pdo->rollBack();ayooJson(['success'=>true,'data'=>['action'=>'open_wallet','amount_cents'=>$amount,'url'=>ayooWalletHandoff($pdo,(int)$user['id']),'message'=>'Top up AYOO Pay first.']]);}$pdo->prepare('INSERT IGNORE INTO ayoo_wallet_accounts(account_key,user_id) VALUES(?,NULL)')->execute([$reserveKey]);ayooWalletPost($pdo,'rider-cod-topup:'.$riderId.':'.$request,['user:'.(int)$user['id']=>-$amount,$reserveKey=>$amount],'Rider COD reserve top-up via AYOO Pay');$pdo->commit();ayooJson(['success'=>true,'data'=>['action'=>'completed','amount_cents'=>$amount,'message'=>'COD allocation topped up successfully.']]);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 $prefix=$creditMode?'codremit_':'codreserve_';$key=$prefix.$riderId.'_'.$request;$existingQ=$pdo->prepare('SELECT * FROM ayoo_wallet_topups WHERE user_id=? AND request_key=? AND livemode=?');$existingQ->execute([(int)$user['id'],$key,ayooFinancialLivemode()]);$existing=$existingQ->fetch(PDO::FETCH_ASSOC);
 if($existing&&((int)$existing['amount_cents']!==$amount))throw new RuntimeException('This payment request already belongs to another amount.');
 $cfg=ayooPaymongoSettings();$reference=$existing['reference']??('COD-'.bin2hex(random_bytes(12)));
 if(!$existing){$pdo->prepare('INSERT INTO ayoo_wallet_topups(reference,user_id,amount_cents,livemode,request_key) VALUES(?,?,?,?,?)')->execute([$reference,(int)$user['id'],$amount,$cfg['livemode']?1:0,$key]);$existing=['reference'=>$reference];}
 $returnUrl=ayooWalletPublicUrl().'/wallet/rider-cod-return.php?reference='.rawurlencode($reference);
 if($method==='gcash'){$result=ayooStartDirectTopup($pdo,$existing,$user,$returnUrl,$cfg);ayooJson(['success'=>true,'data'=>['action'=>'checkout','amount_cents'=>$amount,'reference'=>$result['reference'],'url'=>$result['checkout_url'],'status'=>$result['status']]],201);}
 if(!empty($existing['checkout_url']))ayooJson(['success'=>true,'data'=>['action'=>'checkout','amount_cents'=>$amount,'reference'=>$reference,'url'=>$existing['checkout_url'],'status'=>$existing['status']??'pending']]);
 $body=['data'=>['attributes'=>['line_items'=>[['name'=>$creditMode?'AYOO COD balance payment':'AYOO COD allocation top-up','amount'=>$amount,'currency'=>'PHP','quantity'=>1]],'payment_method_types'=>[$method],'billing'=>ayooPaymentBilling($user),'reference_number'=>$reference,'success_url'=>$returnUrl,'cancel_url'=>$returnUrl,'pass_on_fees'=>false,'description'=>$creditMode?'Rider COD balance payment':'Rider COD allocation top-up','metadata'=>['ayoo_cod_payment'=>$reference,'ayoo_rider'=>(string)$riderId]]]];
 $json=ayooPaymongoApi('POST','/v2/checkout_sessions',$body,$cfg,'ayoo-cod-'.$reference);$data=$json['data']??[];$attrs=$data['attributes']??[];
 if(empty($data['id'])||empty($attrs['checkout_url'])||parse_url((string)$attrs['checkout_url'],PHP_URL_HOST)!=='checkout.paymongo.com')throw new RuntimeException('Payment provider did not return a valid checkout page.');
 $pdo->prepare("UPDATE ayoo_wallet_topups SET checkout_id=?,checkout_url=?,status='pending' WHERE reference=?")->execute([(string)$data['id'],(string)$attrs['checkout_url'],$reference]);
 ayooJson(['success'=>true,'data'=>['action'=>'checkout','amount_cents'=>$amount,'reference'=>$reference,'url'=>$attrs['checkout_url'],'status'=>'pending']],201);
}catch(Throwable $e){if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}
