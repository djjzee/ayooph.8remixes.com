<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/_direct_ewallet.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);
if(($user['role']??'')!=='customer')ayooJson(['success'=>false,'message'=>'Customer account required.'],403);
$input=ayooInput();$ref=(string)($input['reference']??'');
$q=$pdo->prepare('SELECT * FROM browser_payment_sessions WHERE checkout_ref=? AND customer_id=?');$q->execute([$ref,(int)$user['id']]);$session=$q->fetch();
if(!$session)ayooJson(['success'=>false,'message'=>'Payment session not found.'],404);
if((bool)$session['livemode']!==(ayooPaymentMode()==='live'))ayooJson(['success'=>false,'message'=>'Payment mode changed. Start checkout again.'],409);
if(($session['payment_method']??'')!=='gcash')ayooJson(['success'=>false,'message'=>'Choose GCash for this authorization flow.'],422);
$lock='ayoo-order-pay-'.substr(hash('sha256',$ref),0,40);$locked=false;
try {
 $q=$pdo->prepare('SELECT GET_LOCK(?,3)');$q->execute([$lock]);$locked=(int)$q->fetchColumn()===1;if(!$locked)throw new RuntimeException('Authorization is already being prepared. Retry this same payment.');
 $cfg=ayooPaymongoSettings((bool)$session['livemode']);$id=(string)$session['paymongo_payment_intent_id'];
 $response=ayooPaymongoApi('GET','/v1/payment_intents/'.rawurlencode($id),null,$cfg);$a=$response['data']['attributes']??[];
 if(($response['data']['id']??'')!==$id||(int)($a['amount']??0)!==(int)round((float)$session['amount']*100)||($a['currency']??'')!=='PHP'||!array_key_exists('livemode',$a)||(bool)$a['livemode']!==(bool)$session['livemode']||($a['metadata']['checkout_ref']??'')!==$ref||(string)($a['metadata']['customer_id']??'')!==(string)$user['id'])throw new RuntimeException('Payment verification failed.');
 if(($a['status']??'')==='awaiting_payment_method') {
  if(!empty($a['last_payment_error']))throw new RuntimeException('Payment was not completed. Check this transaction before retrying.');
  $attrs=['type'=>'gcash'];$billing=ayooPaymentBilling($user);if($billing)$attrs['billing']=$billing;
  $pm=ayooPaymongoApi('POST','/v1/payment_methods',['data'=>['attributes'=>$attrs]],$cfg,'ayoo-cart-pm-'.$ref);$pmId=(string)($pm['data']['id']??'');
  if(!preg_match('/^pm_[A-Za-z0-9]+$/D',$pmId))throw new RuntimeException('GCash could not be prepared.');
  $returnUrl=ayooPaymongoAppUrl().'/payment-return.php?ref='.rawurlencode($ref).(($input['channel']??'')==='android'?'&channel=android':'');
  $response=ayooPaymongoApi('POST','/v1/payment_intents/'.rawurlencode($id).'/attach',['data'=>['attributes'=>['payment_method'=>$pmId,'return_url'=>$returnUrl]]],$cfg,'ayoo-cart-attach-'.$ref);
  $a=$response['data']['attributes']??[];
  if(($response['data']['id']??'')!==$id||(int)($a['amount']??0)!==(int)round((float)$session['amount']*100)||($a['currency']??'')!=='PHP'||!array_key_exists('livemode',$a)||(bool)$a['livemode']!==(bool)$session['livemode'])throw new RuntimeException('Payment verification failed.');
 }
 $url=ayooPaymentRedirect((string)($a['next_action']['redirect']['url']??''));$status=(string)($a['status']??'');
 if($url===''&&!in_array($status,['succeeded','processing'],true))throw new RuntimeException('GCash authorization is unavailable. Retry this same transaction.');
 $result=['checkout_ref'=>$ref,'status'=>$status,'redirect_url'=>$url];
} catch(Throwable $e) {$error=$e->getMessage();}
finally {if($locked)$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
if(isset($error))ayooJson(['success'=>false,'message'=>$error],422);
ayooJson(['success'=>true,'data'=>$result]);
