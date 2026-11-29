<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/v1/_smart_pabili_paymongo_qr_contract.php';
function qrContractAssert(bool $ok,string $message):void {
    if(!$ok)throw new RuntimeException('QR contract test: '.$message);
}
function qrContractReject(callable $run,string $message):void {
    try{$run();}catch(RuntimeException $e){return;}
    throw new RuntimeException('Expected rejection: '.$message);
}
function qrContractCrc(string $raw):string {
    $crc=0xffff;
    foreach(str_split($raw) as $char){
        $crc^=ord($char)<<8;
        for($j=0;$j<8;$j++)$crc=(($crc&0x8000)?(($crc<<1)^0x1021):($crc<<1))&0xffff;
    }
    return sprintf('%04X',$crc);
}
// PayMongo public testing QR format; modified for an *offline-only* 5-peso
// synthetic fixture with a newly computed EMV CRC. No merchant receives money.
$official='00020101021227590012com.p2pqrpay0111PAEYPHM2XXX0208999644030412999999990001520460165303608540525.005802PH5913TEST MERCHANT6006Manila6304A210';
$payload=str_replace('540525.00','54045.00',substr($official,0,-4));
$qr=$payload.qrContractCrc($payload);
$decoded=ayooSpV3Qr($qr);
qrContractAssert($decoded['dynamic']===true && $decoded['amount_cents']===500, 'QR parser must validate 5 peso dynamic fixture');
$attempt=['status'=>'submitting','order_id'=>11,'rider_id'=>22,'recipient_id'=>33,
    'livemode'=>1,'simulated'=>0,'sandbox'=>0,'amount_cents'=>500,
    'reference_number'=>'AYM2'.str_repeat('A',20)];
$request=ayooSpV3QrPrepareExecute($attempt,$qr,$decoded['fingerprint']);
qrContractAssert($request['path']==='/v3/qr/mpm/execute','Official send endpoint');
qrContractAssert($request['method']==='POST','Execution requires POST but helper is offline-only');
qrContractAssert($request['body']['amount']===500 && $request['body']['reference_number']===$attempt['reference_number'],'Exact centavos and durable reference');
qrContractAssert($request['idempotency_key']==='ayoo-model2-qr-'.$attempt['reference_number'],'Stable idempotency');
qrContractAssert($request['send_authorized']===false,'Never authorizes real money by itself');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute([...$attempt,'amount_cents'=>501],$qr,$decoded['fingerprint']),'Pilot 5 peso maximum');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute([...$attempt,'amount_cents'=>499],$qr,$decoded['fingerprint']),'Dynamic mismatch');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute([...$attempt,'livemode'=>0],$qr,$decoded['fingerprint']),'Test/live isolation');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute([...$attempt,'simulated'=>1],$qr,$decoded['fingerprint']),'Simulation isolation');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute([...$attempt,'sandbox'=>1],$qr,$decoded['fingerprint']),'Sandbox isolation');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute([...$attempt,'status'=>'queued'],$qr,$decoded['fingerprint']),'Must commit a submitting attempt first');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute($attempt,$qr,str_repeat('f',64)),'Recipient QR swap');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute($attempt,$qr,str_repeat('a',63)),'Missing verified fingerprint');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute([...$attempt,'reference_number'=>'WRONG'],$qr,$decoded['fingerprint']),'Unbound reference');
qrContractReject(fn()=>ayooSpV3QrPrepareExecute($attempt,substr($qr,0,-1).(substr($qr,-1)==='0'?'1':'0'),$decoded['fingerprint']),'Corrupt QR CRC');
qrContractAssert(!ayooSpV3QrCreateAckIsPaymentProof(['data'=>['status'=>'succeeded']]),'Provider create acknowledgement never settles order');
$paymentFile=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_payments.php');
qrContractAssert(str_contains($paymentFile,'outgoing_provider_adapter_unverified')&&str_contains($paymentFile,'ayooSpV3CompanyTransferLookup'),'Unapproved live send remains blocked; approved pilot reconciles by reference');
$proofs=file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_v3_proofs.php');
$start=strpos($proofs,'if($fundedCodRemitted){');
$end=strpos($proofs,'// QR-paid or prepaid orders retain',$start);
qrContractAssert($start!==false&&$end!==false,'Isolated QR-funded COD settlement branch exists');
$branch=substr($proofs,$start,$end-$start);
qrContractAssert(str_contains($branch,"'rider_earnings_cashout_cents']=0"),'No withdrawable rider earnings on COD');
qrContractAssert(str_contains($branch,"'rider_earning_cash_retained_cents'"),'Job must record physically retained earning');
qrContractAssert(str_contains($branch,"'net_ayoo_remittance_cents'"),'Net remittance determines COD liability');
qrContractAssert(!str_contains($branch,'ayooWalletCreditRiderSettlement('),'COD branch may never double-credit rider wallet');
echo "PayMongo QR execution offline contract and COD cash-retained earning checks passed. No funds moved.\n";

require_once dirname(__DIR__).'/api/v1/_smart_pabili_v3_payments.php';
$c=['merchant_id'=>'org_fixture123','recipient_id'=>33,'source_account_sha256'=>hash('sha256','1111111111'),'recipient_account_sha256'=>hash('sha256','2222222222'),'recipient_bic'=>'TESTPHM2XXX'];
$a=[...$attempt,'fee_cents'=>1000];
$resource=['id'=>'tr_fixture123','livemode'=>true,'currency'=>'PHP','merchant_id'=>'org_fixture123','reference_number'=>$a['reference_number'],'amount'=>500,'fee'=>1000,'status'=>'succeeded','source_account'=>['number'=>'1111111111','bic'=>'PAEYPHM2XXX'],'destination_account'=>['number'=>'2222222222','bic'=>'TESTPHM2XXX']];
qrContractAssert(ayooSpV3CompanyTransferNormalize(['data'=>$resource],$a,$c)['status']==='succeeded','Verified exact transfer response accepted');
foreach([['livemode'=>false],['amount'=>501],['fee'=>1001],['reference_number'=>'wrong'],['status'=>'paid'],['destination_account'=>['number'=>'9999999999','bic'=>'TESTPHM2XXX']]] as $bad)
 qrContractReject(fn()=>ayooSpV3CompanyTransferNormalize(['data'=>array_replace($resource,$bad)],$a,$c),'Mismatched live result rejected');
$calls=[];$mock=static function($method,$path,$body,$key)use(&$calls,$resource){$calls[]=$method;if(str_contains($path,'reference_number='))return ['data'=>[$resource]];return ['data'=>$resource];};
qrContractAssert(ayooSpV3CompanyTransferLookup($a,$c,$mock)['provider_id']==='tr_fixture123'&&$calls===['GET','GET'],'Lost acknowledgement recovery uses only GET and exact reference');
qrContractReject(fn()=>ayooSpV3CompanyTransferLookup($a,$c,static fn()=>['data'=>[]]),'Absent result must hold and never resend');
echo "Company LIVE QR adapter offline contract checks passed. No provider requests or money moved.\n";
