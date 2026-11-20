<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/deployment/_paymongo_wallet_preflight.php';
function preflightAssert(bool $value, string $what): void { if (!$value) throw new RuntimeException($what); }
function mustBlock(callable $fn, string $what): void {
    try { $fn(); } catch (InvalidArgumentException|RuntimeException $e) { return; }
    throw new RuntimeException($what);
}
$id='wallet_AB123456';
$live=['data'=>['id'=>$id,'livemode'=>true,'status'=>'activated','balance'=>['available'=>15600,'pending'=>200]]];
$good=ayooPaymongoWalletPreflightFacts($live,$id);
preflightAssert($good['wallet_activated'] && $good['available_cents']===15600, 'Activated live wallet');
preflightAssert($good['covers_500_cents_excluding_fees'] && !$good['rider_app_live_payment_ready'] && !$good['money_moved'], 'Wallet funds NEVER enable live payments');
$off=$live;$off['data']['status']='deactivated';
preflightAssert(!ayooPaymongoWalletPreflightFacts($off,$id)['wallet_activated'], 'Inactive wallet blocked');
$low=$live;$low['data']['balance']['available']=499;
preflightAssert(!ayooPaymongoWalletPreflightFacts($low,$id)['covers_500_cents_excluding_fees'], 'Insufficient balance');
$legacy=['data'=>['id'=>$id,'attributes'=>['livemode'=>true,'status'=>'activated','available_balance'=>500]]];
preflightAssert(ayooPaymongoWalletPreflightFacts($legacy,$id)['available_cents']===500, 'Legacy attributes wallet response');
$wrong=$live;$wrong['data']['livemode']=false;
mustBlock(fn()=>ayooPaymongoWalletPreflightFacts($wrong,$id),'Test wallet accepted');
$wrong=$live;$wrong['data']['id']='wallet_other';
mustBlock(fn()=>ayooPaymongoWalletPreflightFacts($wrong,$id),'Wrong Wallet ID accepted');
$wrong=$live;unset($wrong['data']['balance']);
mustBlock(fn()=>ayooPaymongoWalletPreflightFacts($wrong,$id),'Unknown available balance accepted');
$wrong=$live;$wrong['data']['balance']['available']='15600';
mustBlock(fn()=>ayooPaymongoWalletPreflightFacts($wrong,$id),'Untrusted amount type accepted');
$wrong=$live;$wrong['data']['balance']['pending']=-5;
mustBlock(fn()=>ayooPaymongoWalletPreflightFacts($wrong,$id),'Negative pending accepted');
mustBlock(fn()=>ayooPaymongoWalletPreflightFacts($live,'invalid'),'Unconfigured Wallet ID accepted');
$script=file_get_contents(dirname(__DIR__).'/deployment/paymongo_wallet_preflight.php');
preflightAssert(str_contains($script,"ayooPaymongoApi('GET'") && !str_contains($script,"ayooPaymongoApi('POST'") && !str_contains($script,"ayooPaymongoApi('PUT'") && !str_contains($script,"ayooPaymongoApi('DELETE'"), 'CLI script must only use GET');
preflightAssert(str_contains($script,"PHP_SAPI !== 'cli'") && str_contains($script,"'rider_app_live_payment_ready'")===false, 'Separate pure facts from guarded CLI');
echo "PayMongo LIVE wallet read-only preflight checks passed (no money moved).\n";
