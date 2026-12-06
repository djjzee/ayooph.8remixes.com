<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/v1/_smart_pabili_paymongo_live_adapter.php';
function expect(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException('FAIL: '.$msg);}
function mustHold(callable $fn,string $label):void{
    try{$fn();}catch(RuntimeException $e){return;}
    throw new RuntimeException('FAIL: '.$label.' did not hold');
}
$ref='AYM2'.str_repeat('A',20);
$attempt=['id'=>1,'reference_number'=>$ref,'amount_cents'=>1500,'fee_cents'=>1000,'recipient_id'=>37];
$contract=['merchant_id'=>'org_TEST12345678','recipient_id'=>37,
 'wallet_id'=>'wallet_ABCDEFGHIJK','recipient_bic'=>'GXCHPHM2XXX',
 'source_account_sha256'=>hash('sha256','11111111111'),
 'recipient_account_sha256'=>hash('sha256','99999999999')];
$one=['id'=>'tr_0123456789abcdef','livemode'=>true,'merchant_id'=>$contract['merchant_id'],
 'reference_number'=>$ref,'amount'=>1500,'fee'=>1000,'currency'=>'PHP',
 'source_account'=>['number'=>'11111111111','bic'=>'PAEYPHM2XXX'],
 'destination_account'=>['number'=>'99999999999','bic'=>'GXCHPHM2XXX'],'status'=>'pending'];
$reads=0;
$http=static function(string $method,string $path,?array $body,?string $key)use(&$reads,$one,$ref):array{
    expect($method==='GET','offline testing must only perform GET');
    $reads++;
    if(str_contains($path,'?'))return ['data'=>['transfers'=>[$one]]];
    return ['data'=>$one];
};
$r=ayooQrLiveLookup($attempt,$contract,$http);
expect($r['status']==='pending'&&$r['amount_cents']===1500,'pending not marked paid');
expect($reads===2,'lookup then authoritative GET');
$success=$one;$success['status']='succeeded';$success['fee']='1000';
$ok=ayooQrLiveNormalize(['data'=>['attributes'=>$success,'id'=>$success['id']]],$attempt,$contract);
expect($ok['status']==='succeeded'&&$ok['fee_cents']===1000,'canonical success and string centavo fee');
$bad=$success;$bad['destination_account']['number']='other';
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'wrong beneficiary');
$bad=$success;$bad['reference_number']='AYM2'.str_repeat('B',20);
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'wrong reference');
$bad=$success;$bad['merchant_id']='org_UNTRUSTED';
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'wrong merchant');
$bad=$success;$bad['livemode']=false;
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'test-mode acceptance');
$bad=$success;$bad['status']='paid';
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'unreviewed status');
$bad=$success;$bad['fee']='10.00';
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'ambiguous decimal fee');
$bad=$success;$bad['amount']=1510;
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'wrong amount');
$bad=$success;$bad['source_account']['number']='wrong';
mustHold(static fn()=>ayooQrLiveNormalize(['data'=>$bad],$attempt,$contract),'wrong wallet source');
$hint=ayooQrLivePostTransferHint(['data'=>['metadata'=>['transfer_id'=>$one['id']]]]);
expect($hint===$one['id'],'transfer ID hint');
$reads=0;$posted=ayooQrLiveReconcileCreate(['data'=>['metadata'=>['transfer_id'=>$one['id']]]],$attempt,$contract,$http);
expect($posted['status']==='pending'&&$reads===1,'POST acknowledgement verified by GET');
$wallet=['data'=>[['id'=>$contract['wallet_id'],'attributes'=>['merchant_id'=>$contract['merchant_id'],
 'livemode'=>true,'status'=>'activated','is_default'=>true,'balance'=>['available'=>243958]]]]];
expect(ayooQrLiveAvailableBalance($wallet,$contract)===243958,'verified live company wallet balance');
$wallet['data'][0]['attributes']['status']='deactivated';
expect(ayooQrLiveAvailableBalance($wallet,$contract)===null,'inactive company wallet blocked');
$dupHttp=static fn(string $m,string $p,?array $b,?string $k):array=>['data'=>['transfers'=>[$one,$one]]];
mustHold(static fn()=>ayooQrLiveLookup($attempt,$contract,$dupHttp),'ambiguous duplicate transfer');
echo "PASS: Offline ₱15 adapter contract. Verified binding, immutable reference, no auto-post, no real money.\n";
