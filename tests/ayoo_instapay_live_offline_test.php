<?php
declare(strict_types=1);
/** Pure checks only. No network, no DB, no PayMongo writes. */
function ayooEnv(string $name,string $default=''):string {return $GLOBALS['ipEnv'][$name]??$default;}
require_once dirname(__DIR__).'/api/v1/_smart_pabili_instapay_live.php';
function ok(bool $b,string $s):void {if(!$b)throw new RuntimeException('TEST FAIL: '.$s);}
function hold(callable $fn,string $s):void {try{$fn();}catch(RuntimeException $e){return;}throw new RuntimeException('TEST FAIL: must HOLD '.$s);}
$GLOBALS['ipEnv']=['AYOO_INSTAPAY_LIVE_ENABLED'=>'0'];
ok(!ayooIpLiveSelected(),'Opt-in must default OFF');
$GLOBALS['ipEnv']['AYOO_INSTAPAY_LIVE_ENABLED']='1';
ok(ayooIpLiveSelected(),'Explicit opt-in supported');
require_once dirname(__DIR__).'/api/v1/_smart_pabili_v3_orders.php';
ok(!ayooSpV3LiveCodBookingScope(),'Booking scope requires explicit opt-in');
ok(ayooSpV3CompanyConfiguredCap()===200000,'Existing single-seller cap default retained');
$GLOBALS['ipEnv']['AYOO_V3_LIVE_COD_BOOKING_SCOPE']='1';
ok(ayooSpV3LiveCodBookingScope(),'InstaPay supports booking scope when selected');
ok(ayooSpV3CompanyConfiguredCap()===0,'Booking scope requires an explicitly configured cap');
$GLOBALS['ipEnv']['AYOO_V3_LIVE_COD_PILOT_MAX_CENTS']='2500';
ok(ayooSpV3CompanyAmountAllowed(1500,1000,ayooSpV3CompanyConfiguredCap())
   &&!ayooSpV3CompanyAmountAllowed(1501,1000,ayooSpV3CompanyConfiguredCap()),'Booking cap includes the fee');
$GLOBALS['ipEnv']['AYOO_INSTAPAY_LIVE_ENABLED']='0';
ok(!ayooSpV3LiveCodBookingScope(),'Booking scope cannot enable the existing merchant adapter');
$GLOBALS['ipEnv']['AYOO_INSTAPAY_LIVE_ENABLED']='1';
unset($GLOBALS['ipEnv']['AYOO_V3_LIVE_COD_BOOKING_SCOPE'],$GLOBALS['ipEnv']['AYOO_V3_LIVE_COD_PILOT_MAX_CENTS']);
$walletResponse=['data'=>[['id'=>'wallet_1234567890','attributes'=>[
  'livemode'=>true,'status'=>'activated','merchant_id'=>'org_1234567890',
  'account'=>['account_number'=>'123456789012','account_name'=>'COMPANY TEST FIXTURE'],
  'balance'=>['available'=>200000]
]]]];
$w=ayooIpLiveWallet($walletResponse,'wallet_1234567890');
ok($w['available_cents']===200000,'LIVE wallet balance in cents');
$flat=['data'=>['id'=>'wallet_1234567890','attributes'=>[
  'livemode'=>true,'status'=>'activated','merchant_id'=>'org_1234567890',
  'account_number'=>'123456789012','account_name'=>'COMPANY TEST FIXTURE','available_balance'=>200000
]]];
ok(ayooIpLiveWallet($flat,'')['number']==='123456789012','documented flat LIVE wallet format accepted');
$GLOBALS['ipEnv']['AYOO_INSTAPAY_LIVE_MERCHANT_ID']='org_WRONG12345';
hold(static fn()=>ayooIpLiveWallet($walletResponse,'wallet_1234567890'),'wrong merchant env ID');
unset($GLOBALS['ipEnv']['AYOO_INSTAPAY_LIVE_MERCHANT_ID']);

ok(ayooIpLiveWallet($walletResponse,'')['id']==='wallet_1234567890','unique LIVE wallet auto-discovered');
ok(ayooIpLiveSpendable(36000,0,0,0)===36000,'wallet funds available');
ok(ayooIpLiveSpendable(36000,10000,5000,10000)===11000,'liabilities, buffer and reservations deducted');
ok(ayooIpLiveSpendable(1000,10000,0,0)===-9000,'shortfall detected, no fabricated funds');
hold(static fn()=>ayooIpLiveSpendable(-1,0,0,0),'negative balance not accepted');
$multi=$walletResponse;$also=$walletResponse['data'][0];$also['id']='wallet_ANOTHER12345';$multi['data'][]=$also;
hold(static fn()=>ayooIpLiveWallet($multi,''),'multiple-wallet ambiguity');
hold(static fn()=>ayooIpLiveWallet($walletResponse,'wallet_wrong999'),'wrong wallet');
$testWallet=$walletResponse;$testWallet['data'][0]['attributes']['livemode']=false;
hold(static fn()=>ayooIpLiveWallet($testWallet,'wallet_1234567890'),'TEST wallet rejected');
$testWallet=$walletResponse;$testWallet['data'][0]['attributes']['status']='deactivated';
hold(static fn()=>ayooIpLiveWallet($testWallet,'wallet_1234567890'),'deactivated wallet');
$testWallet=$walletResponse;$testWallet['data'][0]['attributes']['balance']['available']='200000';
hold(static fn()=>ayooIpLiveWallet($testWallet,'wallet_1234567890'),'ambiguous balance units');
$seller=['name'=>'FAKE VERIFIED SELLER','number'=>'09123456789','bic'=>'GXCHPHM2XXX','vendor_id'=>189];
$ref='AYIP'.str_repeat('A',20);$amount=35000;$fee=1000;
$payload=ayooIpLivePayload($w,$seller,$amount,$ref);
ok(count($payload['transfers'])===1 && $payload['transfers'][0]['amount']===35000,'dynamic amount preserved');
ok($payload['transfers'][0]['destination_account']['number']==='09123456789','registered seller number');
$mal=$seller;$mal['number']='0987654321';hold(static fn()=>ayooIpLivePayload($w,$mal,$amount,$ref),'invalid beneficiary');
$mal=$seller;$mal['bic']='BOPIPHMMXXX';hold(static fn()=>ayooIpLivePayload($w,$mal,$amount,$ref),'unexpected BIC');
hold(static fn()=>ayooIpLivePayload($w,$seller,500000,$ref),'over company hard cap');
$a=['id'=>2,'recipient_id'=>37,'order_id'=>200,'reference_number'=>$ref,'amount_cents'=>$amount,'fee_cents'=>$fee];
$sample=['data'=>['id'=>'tr_12345678901234','attributes'=>[
   'livemode'=>true,'provider'=>'instapay','currency'=>'PHP','merchant_id'=>'org_1234567890',
   'source_account'=>['number'=>$w['number'],'name'=>$w['name'],'bic'=>'PAEYPHM2XXX'],
   'destination_account'=>['number'=>$seller['number'],'name'=>$seller['name'],'bic'=>'GXCHPHM2XXX'],
   'reference_number'=>$ref,'amount'=>$amount,'fee'=>1000,'status'=>'pending'
]]];
$r=ayooIpLiveNormalize($sample,$a,$w,$seller);
ok($r['status']==='pending' && $r['amount_cents']===35000 && $r['fee_cents']===1000,'pending requires GET result');
$sample['data']['attributes']['status']='succeeded';
ok(ayooIpLiveNormalize($sample,$a,$w,$seller)['status']==='succeeded','succeeded requires bound GET');
$sample['data']['attributes']['status']='failed';
ok(ayooIpLiveNormalize($sample,$a,$w,$seller)['status']==='failed','failed status');
$sample['data']['attributes']['fee']='700';
ok(ayooIpLiveNormalize($sample,$a,$w,$seller)['fee_cents']===700,'numeric string fee valid');
$mut=$sample;$mut['data']['attributes']['livemode']=false;hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'TEST transfer');
$mut=$sample;$mut['data']['attributes']['destination_account']['number']='09999999999';hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'wrong destination');
$mut=$sample;$mut['data']['attributes']['source_account']['number']='99999999999';hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'wrong source');
$mut=$sample;$mut['data']['attributes']['merchant_id']='org_BADBADBAD';hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'wrong merchant');
$mut=$sample;$mut['data']['attributes']['reference_number']='AYIP'.str_repeat('F',20);hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'wrong reference');
$mut=$sample;$mut['data']['attributes']['amount']=35001;hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'wrong amount');
$mut=$sample;$mut['data']['attributes']['fee']=1500;hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'overspent fee');
$mut=$sample;$mut['data']['attributes']['status']='reversed';hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'unrecognized status');
$mut=$sample;$mut['data']['attributes']['fee']='10.00';hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'ambiguous fee unit');
$mut=$sample;$mut['data']['attributes']['provider']='paymongo';hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'wrong provider');
$mut=['data'=>['transfers'=>[$sample['data'],$sample['data']]]];hold(static fn()=>ayooIpLiveNormalize($mut,$a,$w,$seller),'multiple transfers');
$source=(string)file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili_instapay_live.php');
ok(str_contains($source,"'/v2/batch_transfers'"),'LIVE InstaPay endpoint present');
ok(str_contains($source,"'/v2/transfers/'") && str_contains($source,"reference_number="),'Provider GET reconciliation present');
ok(str_contains($source,'AYOO_MODEL2_OUTBOUND_KILL_SWITCH')&&str_contains($source,'AYOO_MODEL2_OWNER_LIVE_AUTHORIZED'),'Owner killswitch mandatory');
ok(str_contains($source,"ayooIpVerifiedSeller"),'Verified seller account source required');
ok(str_contains($source,'status=\'submitting\''),'Durable attempt check before POST');
ok(!str_contains($source,'AND sandbox=0')&&str_contains($source,'!empty($claimed[\'sandbox\'])'),
    'LIVE claim works on production without sandbox columns and rejects flagged sandbox rows');
$assignmentCheck = strpos($source, 'instapay_live_assigned_rider_mismatch_hold');
$send = strpos($source, "'/v2/batch_transfers'");
ok($assignmentCheck !== false && $send !== false && $assignmentCheck < $send
    && str_contains($source, 'FROM ayoo_sp_assigned_rider_payment_access'),
    'Current assigned rider is rechecked before PayMongo submission');
$wrapperFile=dirname(__DIR__).'/api/v1/_smart_pabili_v3_payments.php';
if(is_file($wrapperFile)) {
    require_once $wrapperFile;
    $pilotOrder = ['prepaid_provider_reference'=>'live-cod-pilot:no-customer-prepayment'];
    ok(ayooSpV3LiveInstapayCodOrder($pilotOrder), 'Newly reserved pilot order can use the signed-in rider');
    ok(!ayooSpV3LiveInstapayCodOrder([]) && !ayooSpV3LiveInstapayCodOrder([
        'prepaid_provider_reference'=>'live-cod-rider-cash:no-customer-prepayment',
    ]), 'Unmarked and existing rider-cash orders cannot use the InstaPay pilot exception');
    $GLOBALS['ipEnv']['AYOO_INSTAPAY_LIVE_ENABLED']='0';
    ok(!ayooSpV3LiveInstapayCodOrder($pilotOrder), 'Pilot device exception is off when the InstaPay route is off');
    $GLOBALS['ipEnv']['AYOO_INSTAPAY_LIVE_ENABLED']='1';

    $wrapper=(string)file_get_contents($wrapperFile);
    $purchase=(string)file_get_contents(dirname(__DIR__).'/api/v1/orders/purchase.php');
    ok(!str_contains($purchase,'AND sandbox=0')&&str_contains($purchase,'$a&&empty($a[\'sandbox\'])')
        &&!str_contains($wrapper,'AND sandbox=0')&&str_contains($wrapper,'!empty($claimed[\'sandbox\'])'),
        'Rider dispatch and merchant claim accept the LIVE-only schema while rejecting sandbox rows');
    ok(str_contains($purchase,'$a[\'status\']===\'queued\'&&$action!==\'reconcile\'')
        &&str_contains($purchase,'if($a&&$a[\'status\']===\'pending\')usleep(750000);'),
        'Fast reconciliation waits only after a pending send and status checks cannot submit a queued attempt');
    ok(str_contains($wrapper, 'if(!$livePilot||(!ayooSpV3LiveInstapayCodOrder($o)')
        &&str_contains($wrapper, '$allowCashSwitch&&ayooSpV3CashCodCanSwitchToInstapay($pdo,$o)'),
        'Payment device exception requires both current pilot eligibility and the order marker');
    ok(str_contains($wrapper, 'r.id=? AND r.user_id=?') && str_contains($wrapper, "hash_equals(\$a['device_hash'],\$device)"),
        'Payment remains tied to the assigned rider and the authorizing device');
    $dispatch=(string)file_get_contents(dirname(__DIR__).'/api/v1/_smart_pabili.php');
    ok(str_contains($dispatch, "ayooSpV3LiveCodPilot(\$pdo,\$cashOrder+['rider_id'=>\$riderId])")
        && str_contains($dispatch, '($sandboxCod||$liveInstapay)?1:0')
        && str_contains($dispatch, 'elseif(!$liveInstapay)'),
        'Dispatch verifies the candidate rider and held reservation without requiring a pilot device record');
    ok(str_contains($wrapper,'ayooIpLiveExecute($pdo,$attempt,$qr)'),'LIVE routed from existing Rider flow');
    ok(str_contains($wrapper,'ayooIpLivePoll($pdo,$attempt)'),'Read-only recovery routed');
    ok(str_contains($wrapper,"?'AYIP':'AYM2'"),'Route-specific payment reference persisted');
}
echo "PASS: AYOO InstaPay LIVE bridge pure validations and route controls. NO API calls, no money moved.\n";
