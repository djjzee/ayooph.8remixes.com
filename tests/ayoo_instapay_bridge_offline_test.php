<?php
declare(strict_types=1);
/** Run: php tests/ayoo_instapay_bridge_offline_test.php (no DB, no network, no funds) */
require_once dirname(__DIR__).'/api/v1/_smart_pabili_instapay.php';
function ipOk(bool $yes,string $why):void { if(!$yes) throw new RuntimeException('FAIL: '.$why); }
function ipHold(callable $fn,string $why):void {
    try {$fn();}catch(RuntimeException $e){return;}
    throw new RuntimeException('FAIL: must reject '.$why);
}
$wallets=['data'=>[[
    'id'=>'wallet_TESTACTIVATED123456', 'livemode'=>false, 'status'=>'activated',
    'account'=>['account_number'=>'0000000001','account_name'=>'AYOO TEST WALLET'],
    'balance'=>['available'=>500000],
]]];
$wallet=ayooIpTestWallet($wallets);
$flatWallets=['data'=>[[
    'id'=>'wallet_FLATTEST123456', 'attributes'=>[
        'livemode'=>false,'status'=>'activated',
        'account_number'=>'0000000002','account_name'=>'AYOO TEST SENDER',
        'available_balance'=>500000,
    ],
]]];
$flatParsed=ayooIpTestWallet($flatWallets);
ipOk($flatParsed['number']==='0000000002' && $flatParsed['available_cents']===500000,
    'documented flat PayMongo wallet fields parsed');
ipHold(static fn()=>ayooIpTestWallet(['data'=>[[
    'id'=>'wallet_NOHOLDER123456', 'attributes'=>[
        'livemode'=>false,'status'=>'activated',
        'account_number'=>'0000000002','available_balance'=>500000,
    ],
]]]),'missing verified wallet account holder name');
ipOk($wallet['bic']==='PAEYPHM2XXX','PayMongo wallet source is correct');
ipHold(static fn()=>ayooIpTestWallet(['data'=>[[
    'id'=>'wallet_TESTACTIVATED123456', 'livemode'=>true, 'status'=>'activated',
    'account'=>['account_number'=>'0000000001','account_name'=>'AYOO TEST WALLET'],
    'balance'=>['available'=>500000],
]]]),'LIVE wallet used as TEST source');
$reference='AYIT'.strtoupper(bin2hex(random_bytes(6)));
$p=ayooIpBuildTestTransfer($wallet,1500,$reference,'999999990001');
ipOk($p['transfers'][0]['amount']===1500,'exact rider amount preserved');
ipOk($p['transfers'][0]['provider']==='instapay','InstaPay instead of QR execution');
ipOk($p['transfers'][0]['destination_account']['bic']==='GXCHPHM2XXX','GCash BIC');
ipHold(static fn()=>ayooIpBuildTestTransfer($wallet,1500,$reference,'09123456789'),'arbitrary real GCash number in TEST');
ipHold(static fn()=>ayooIpBuildTestTransfer($wallet,31000,$reference,'999999990001'),'oversized TEST amount');
$id='tr_AYOOOFFLINETEST12345';
$batch=['data'=>['id'=>'btr_AYOOOFFLINETEST12345','transfers'=>[['id'=>$id,'reference_number'=>$reference,'status'=>'pending']]]];
ipOk(ayooIpBatchTransferId($batch,$reference)===$id,'batch transfer ID');
ipHold(static fn()=>ayooIpBatchTransferId($batch,$reference.'BAD'),'mismatched batch reference');
$fixture=[
    'id'=>$id,'livemode'=>false,'provider'=>'instapay','currency'=>'PHP',
    'amount'=>1500,'reference_number'=>$reference,'fee'=>'1000','status'=>'succeeded',
    'source_account'=>['number'=>$wallet['number'],'name'=>$wallet['name'],'bic'=>'PAEYPHM2XXX'],
    'destination_account'=>['number'=>'999999990001','name'=>'AYOO TEST RECIPIENT','bic'=>'GXCHPHM2XXX'],
];
$expected=[
    'id'=>$id,'reference_number'=>$reference,'amount'=>1500,
    'source_number'=>$wallet['number'],'destination_number'=>'999999990001',
    'fee_reserve_cents'=>1000,
];
$r=ayooIpNormalizeTestTransfer(['data'=>$fixture],$expected);
ipOk($r['status']==='succeeded' && !$r['money_sent'] && $r['test_only'],'only TEST-mode success can be recognized');
$pending=$fixture;$pending['status']='pending';
ipOk(ayooIpNormalizeTestTransfer(['data'=>$pending],$expected)['status']==='pending','pending is not succeeded');
$failed=$fixture;$failed['status']='failed';
ipOk(ayooIpNormalizeTestTransfer(['data'=>$failed],$expected)['status']==='failed','failed is not succeeded');
$bad=$fixture;$bad['destination_account']['number']='09123456789';
ipHold(static fn()=>ayooIpNormalizeTestTransfer(['data'=>$bad],$expected),'destination substituted by attacker');
$bad=$fixture;$bad['livemode']=true;
ipHold(static fn()=>ayooIpNormalizeTestTransfer(['data'=>$bad],$expected),'LIVE status passed as TEST');
$bad=$fixture;$bad['amount']=2500;
ipHold(static fn()=>ayooIpNormalizeTestTransfer(['data'=>$bad],$expected),'incorrect transfer amount');
$bad=$fixture;$bad['provider']='pesonet';
ipHold(static fn()=>ayooIpNormalizeTestTransfer(['data'=>$bad],$expected),'wrong payment rail');
$bad=$fixture;$bad['fee']='1200';
ipHold(static fn()=>ayooIpNormalizeTestTransfer(['data'=>$bad],$expected),'excess fee');
$bad=$fixture;$bad['status']='unknown';
ipHold(static fn()=>ayooIpNormalizeTestTransfer(['data'=>$bad],$expected),'unknown status');
$purchase=(string)file_get_contents(dirname(__DIR__).'/api/v1/orders/purchase.php');
ipOk(str_contains($purchase,'funding_qr_preview') && str_contains($purchase,'ayooIpVerifiedSeller(')
    && str_contains($purchase,"'payment_allowed'=>false")
    && str_contains($purchase,"'payment_sent'=>false"),
    'Rider scanner preview must match approved GCash account but never send funds');
$testAdmin=(string)file_get_contents(dirname(__DIR__).'/admin/ayoo_instapay_test.php');
ipOk(str_contains($testAdmin,'ayooPaymongoSettings(false)')
    && str_contains($testAdmin,'verifyCsrf()')
    && str_contains($testAdmin,'999999990001')
    && !str_contains($testAdmin,'ayooPaymongoSettings(true)'),
    'Admin test must never use live credentials or unknown recipients');
echo "PASS: AYOO InstaPay bridge 20+ offline safety cases. NO real money sent.\n";
