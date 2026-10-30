<?php
declare(strict_types=1);
require_once __DIR__.'/_common.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
try{
 $u=ayooWalletUser();$pdo=ayooDb();$in=ayooInput();$key=ayooWalletRequestKey($in);$amount=ayooWalletCents($in['amount']??'');
 if($amount<2000||$amount>5000000)throw new RuntimeException('Top-up must be between ₱20 and ₱50,000.');
 $st=$pdo->prepare('SELECT * FROM ayoo_wallet_topups WHERE user_id=? AND request_key=? AND livemode=?');$st->execute([(int)$u['id'],$key,ayooFinancialLivemode()]);$existing=$st->fetch();
 $method=(string)($in['payment_method']??'');$methods=ayooWalletMethods();if(!in_array($method,$methods,true))throw new RuntimeException('Choose an activated payment provider top-up method.');
 $channel=(string)($in['channel']??'');
 if($existing){
  if((int)$existing['amount_cents']!==$amount)throw new RuntimeException('Request key already belongs to another top-up amount.');
  if(str_starts_with((string)($existing['checkout_id']??''),'pi_')||empty($existing['checkout_id'])){
   if($method!=='gcash')throw new RuntimeException('Use the original payment method for this transaction.');
   $reference=$existing['reference'];$url=ayooWalletTopupReturn($channel,$reference);
   ayooJson(['success'=>true,'data'=>ayooStartDirectTopup($pdo,$existing,$u,$url,ayooPaymongoSettings())]);
  }
  if(empty($existing['checkout_url']))throw new RuntimeException('Payment is still being prepared. Retry this same transaction.');
  ayooJson(['success'=>true,'data'=>['reference'=>$existing['reference'],'checkout_url'=>$existing['checkout_url'],'status'=>$existing['status']]]);
 }
 $reference='TOPUP-'.bin2hex(random_bytes(12));$cfg=ayooPaymongoSettings();
 $pdo->prepare('INSERT INTO ayoo_wallet_topups(reference,user_id,amount_cents,livemode,request_key) VALUES(?,?,?,?,?)')->execute([$reference,(int)$u['id'],$amount,$cfg['livemode']?1:0,$key]);
 $returnPath=$channel==='android'?'/wallet/app-return.php':($channel==='customer_account'?'/customer/account.php?wallet_topup='.rawurlencode($reference).'#ayoo-pay':'/wallet/?topup='.rawurlencode($reference));
 $url=ayooWalletPublicUrl().$returnPath;
 if($method==='gcash')ayooJson(['success'=>true,'data'=>ayooStartDirectTopup($pdo,['reference'=>$reference],$u,$url,$cfg)],201);

 $body=['data'=>['attributes'=>['line_items'=>[['name'=>'AYOO Pay top-up','amount'=>$amount,'currency'=>'PHP','quantity'=>1]],'payment_method_types'=>[$method],'billing'=>ayooPaymentBilling($u),'reference_number'=>$reference,'success_url'=>$url,'cancel_url'=>$url,'pass_on_fees'=>false,'description'=>'AYOO Pay top-up','metadata'=>['ayoo_topup'=>$reference,'ayoo_user'=>(string)$u['id']]]]];
 $json=ayooPaymongoApi('POST','/v2/checkout_sessions',$body,$cfg,'ayoo-topup-'.$reference);$data=$json['data']??[];$attrs=$data['attributes']??[];
 if(empty($data['id'])||empty($attrs['checkout_url'])||parse_url((string)$attrs['checkout_url'],PHP_URL_HOST)!=='checkout.paymongo.com')throw new RuntimeException('payment provider did not return a valid checkout URL.');
 $pdo->prepare("UPDATE ayoo_wallet_topups SET checkout_id=?,checkout_url=?,status='pending' WHERE reference=?")->execute([(string)$data['id'],(string)$attrs['checkout_url'],$reference]);
 ayooJson(['success'=>true,'data'=>['reference'=>$reference,'checkout_url'=>$attrs['checkout_url'],'amount_cents'=>$amount,'user_transaction_fee_cents'=>0]],201);
}catch(Throwable $e){ayooJson(['success'=>false,'message'=>$e->getMessage()],422);}

function ayooWalletTopupReturn(string $channel,string $reference):string {
 $path=$channel==='android'?'/wallet/app-return.php':($channel==='customer_account'?'/customer/account.php?wallet_topup='.rawurlencode($reference).'#ayoo-pay':'/wallet/?topup='.rawurlencode($reference));
 return ayooWalletPublicUrl().$path;
}
