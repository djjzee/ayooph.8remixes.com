<?php
declare(strict_types=1);
function ayooFinancialLivemode():int{return $GLOBALS['test_mode']??0;}
function ayooEnv(string $key,string $default=''):string{return $GLOBALS['pilot_enabled']??$default;}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_order_gcash.php';
function check(bool $condition,string $label):void{
 if(!$condition){fwrite(STDERR,"FAIL: $label\n");exit(1);}
 echo "PASS: $label\n";
}
$GLOBALS['pilot_enabled']='0';$GLOBALS['test_mode']=0;
check(!ayooSpOrderGcashEnabled(),'Order GCash disabled by default');
$GLOBALS['pilot_enabled']='1';
check(ayooSpOrderGcashEnabled(),'Order GCash pilot can be enabled in TEST only');
$GLOBALS['test_mode']=1;
check(!ayooSpOrderGcashEnabled(),'LIVE cannot enable order GCash pilot');
$GLOBALS['test_mode']=0;
function split(int $paid,int $due,int $applied,int $credit,int $remaining):void {
 $s=ayooSpOrderGcashSplit($paid,$due);
 check($s['applied_cents']===$applied&&$s['wallet_credit_cents']===$credit&&$s['cod_due_cents']===$remaining,
     "Paid $paid due $due -> order $applied AYOO Pay $credit remaining $remaining");
}
split(64100,64100,64100,0,0);
split(50000,64100,50000,0,14100);
split(64100,50000,50000,14100,0);
split(64100,0,0,64100,0);
split(14100,14100,14100,0,0);
foreach([[0,1],[-1,100],[100,-1]] as [$p,$d]){
 $threw=false;try{ayooSpOrderGcashSplit($p,$d);}catch(RuntimeException $e){$threw=true;}
 check($threw,"Invalid payment amount $p/$d is rejected");
}
$valid=['reference'=>'ORDERPAY-80d76feb','request_key'=>'orderpay_131_02a179aefc452e909a','user_id'=>14,'livemode'=>0];
check(ayooSpOrderGcashId($valid)===131,'Customer payment is bound to one order');
check(ayooSpOrderGcashId(['reference'=>'TOPUP-80d76feb','request_key'=>$valid['request_key']])===0,'Generic wallet topup cannot be spoofed into order payment');
check(ayooSpOrderGcashId(['reference'=>'ORDERPAY-80d76feb','request_key'=>'orderpay_0_02a179aefc452e909a'])===0,'Order zero invalid');
check(ayooSpOrderGcashId(['reference'=>'ORDERPAY-80d76feb','request_key'=>'orderpay_132_bad'])===0,'Short request key invalid');
check(ayooSpOrderGcashId(['reference'=>'ORDERPAY-80d76feb','request_key'=>'orderpay_132_02a179aefc452e909a'])===132,'Cannot reassign an order-bound payment to another order without an explicit matching reference');
echo "TEST-only verified order GCash amount planning checks passed.\n";
