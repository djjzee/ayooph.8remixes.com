<?php
declare(strict_types=1);
require_once __DIR__.'/browser/payments/_paymongo.php';

function ayooPaymentBilling(array $user): array {
    $billing=[];
    foreach(['name','email','phone'] as $key){$value=trim((string)($user[$key]??''));if($value!=='')$billing[$key]=$value;}
    return $billing;
}
/** Only provider-returned destinations; never manufacture a wallet-app payment URI. */
function ayooPaymentRedirect(string $url): string {
    if($url==='')return '';
    $p=parse_url($url);$scheme=strtolower((string)($p['scheme']??''));$host=strtolower((string)($p['host']??''));
    if(!is_array($p)||isset($p['user'])||isset($p['pass'])||preg_match('/[\x00-\x20\\\\]/',$url))throw new RuntimeException('Invalid payment authorization destination.');
    if($scheme==='gcash'&&$host!=='')return $url;
    if($scheme!=='https'||$host===''||isset($p['port'])&&$p['port']!==443)throw new RuntimeException('Invalid payment authorization destination.');
    foreach(['paymongo.com','gcash.com','mynt.xyz','paymaya.com','maya.ph','shopee.ph','shopeepay.com','grab.com'] as $domain){if($host===$domain||str_ends_with($host,'.'.$domain))return $url;}
    throw new RuntimeException('Unsupported payment authorization destination.');
}
function ayooDirectTopupValidate(array $topup,array $intent): array {
    $data=$intent['data']??[];$a=$data['attributes']??[];
    if(($data['id']??'')!==$topup['checkout_id'] || ($data['type']??'')!=='payment_intent')throw new RuntimeException('Payment reference mismatch.');
    if(!array_key_exists('livemode',$a)||(bool)$a['livemode']!==(bool)$topup['livemode'])throw new RuntimeException('Payment mode mismatch.');
    if((int)($a['amount']??0)!==(int)$topup['amount_cents']||($a['currency']??'')!=='PHP')throw new RuntimeException('Payment amount mismatch.');
    if(($a['metadata']['ayoo_topup']??'')!==$topup['reference']||(string)($a['metadata']['ayoo_user']??'')!==(string)$topup['user_id'])throw new RuntimeException('Payment ownership mismatch.');
    return $a;
}
function ayooDirectTopupPayment(array $topup,array $intent): ?array {
    $a=ayooDirectTopupValidate($topup,$intent);
    if(($a['status']??'')!=='succeeded')return null;
    foreach(($a['payments']??[]) as $payment){
        $p=$payment['attributes']??[];
        if(($p['status']??'')!=='paid')continue;
        if(($payment['id']??'')==='' || (int)($p['amount']??0)!==(int)$topup['amount_cents'] || ($p['currency']??'')!=='PHP' || !array_key_exists('livemode',$p) || (bool)$p['livemode']!==(bool)$topup['livemode'] || ($p['payment_intent_id']??'')!==$topup['checkout_id'])throw new RuntimeException('Confirmed payment does not match this transaction.');
        return $payment;
    }
    throw new RuntimeException('Payment confirmation is not available yet.');
}
/** Lock + stored PI ID + stable API idempotency keys permit safe retries after a lost response. */
function ayooStartDirectTopup(PDO $pdo,array $topup,array $user,string $returnUrl,array $cfg): array {
    $lock='ayoo-topup-'.substr(hash('sha256',$topup['reference']),0,40);
    $q=$pdo->prepare('SELECT GET_LOCK(?,3)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Payment is being prepared. Please retry the same transaction.');
    try {
        $q=$pdo->prepare('SELECT * FROM ayoo_wallet_topups WHERE reference=? AND user_id=? AND livemode=?');$q->execute([$topup['reference'],(int)$user['id'],$cfg['livemode']?1:0]);$topup=$q->fetch();if(!$topup)throw new RuntimeException('Payment transaction not found.');
        $description=str_starts_with((string)($topup['request_key']??''),'codremit_')?'AYOO COD balance payment':'AYOO Pay top-up';
        $id=(string)($topup['checkout_id']??'');
        if($id!==''&&!str_starts_with($id,'pi_'))return ['reference'=>$topup['reference'],'checkout_url'=>$topup['checkout_url'],'status'=>$topup['status']]; // pending legacy checkout
        if($id===''){
            $response=ayooPaymongoApi('POST','/v1/payment_intents',['data'=>['attributes'=>['amount'=>(int)$topup['amount_cents'],'currency'=>'PHP','payment_method_allowed'=>['gcash'],'description'=>$description,'metadata'=>['ayoo_topup'=>$topup['reference'],'ayoo_user'=>(string)$user['id']]]]],$cfg,'ayoo-direct-'.$topup['reference']);
            $id=(string)($response['data']['id']??'');if(!preg_match('/^pi_[A-Za-z0-9]+$/D',$id))throw new RuntimeException('Payment could not be initialized.');
            $topup['checkout_id']=$id;ayooDirectTopupValidate($topup,$response);
            $pdo->prepare("UPDATE ayoo_wallet_topups SET checkout_id=?,status='pending' WHERE reference=?")->execute([$id,$topup['reference']]);
        }else $response=ayooPaymongoApi('GET','/v1/payment_intents/'.rawurlencode($id),null,$cfg);
        $a=ayooDirectTopupValidate($topup,$response);
        if(($a['status']??'')==='awaiting_payment_method'){
            if(!empty($a['last_payment_error']))throw new RuntimeException('Payment was not completed. Check its status before starting another attempt.');
            $attributes=['type'=>'gcash'];$billing=ayooPaymentBilling($user);if($billing)$attributes['billing']=$billing;
            $pm=ayooPaymongoApi('POST','/v1/payment_methods',['data'=>['attributes'=>$attributes]],$cfg,'ayoo-direct-pm-'.$topup['reference']);
            $pmId=(string)($pm['data']['id']??'');if(!preg_match('/^pm_[A-Za-z0-9]+$/D',$pmId))throw new RuntimeException('GCash authorization could not be prepared.');
            $response=ayooPaymongoApi('POST','/v1/payment_intents/'.rawurlencode($id).'/attach',['data'=>['attributes'=>['payment_method'=>$pmId,'return_url'=>$returnUrl]]],$cfg,'ayoo-direct-attach-'.$topup['reference']);
            $a=ayooDirectTopupValidate($topup,$response);
        }
        $url=ayooPaymentRedirect((string)($a['next_action']['redirect']['url']??''));
        if(!in_array($a['status']??'',['succeeded','processing'],true)&&$url==='')throw new RuntimeException('GCash did not return an authorization link. Retry this same transaction.');
        $pdo->prepare('UPDATE ayoo_wallet_topups SET checkout_url=? WHERE reference=?')->execute([$url,$topup['reference']]);
        return ['reference'=>$topup['reference'],'checkout_url'=>$url,'status'=>$a['status'],'amount_cents'=>(int)$topup['amount_cents'],'user_transaction_fee_cents'=>0];
    } finally {$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
