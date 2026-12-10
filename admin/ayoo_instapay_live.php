<?php
declare(strict_types=1);
/** Finance-only, READ-ONLY LIVE InstaPay readiness and one-time Finance proposal. */
require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili_instapay_live.php';
$admin=requireAdminPermission('finance.manage');$pdo=adminDb();$actor=(int)$admin['id'];
// HTML headers are set immediately before output because PayMongo HTTP helpers
// may lazy-load the shared JSON API bootstrap during wallet discovery.
$h=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$s=ayooSpV3Settings($pdo);$wallet=null;$walletIssue='';$notice='';$fail='';
$walletId=trim((string)ayooEnv('AYOO_INSTAPAY_LIVE_WALLET_ID'));
$ownerAuthorized=ayooEnv('AYOO_MODEL2_OWNER_LIVE_AUTHORIZED','0')==='1';
$outboundReleased=ayooEnv('AYOO_MODEL2_OUTBOUND_KILL_SWITCH','1')==='0';
$pilotVendor=(int)ayooEnv('AYOO_V3_LIVE_COD_PILOT_VENDOR_ID','0');
$pilotRider=(int)ayooEnv('AYOO_V3_LIVE_COD_PILOT_RIDER_ID','0');
$pilotCap=ayooSpV3CompanyConfiguredCap();
$bookingPolicyInstalled=function_exists('ayooSpV3LiveCodBookingScope');
$bookingScope=$bookingPolicyInstalled&&ayooSpV3LiveCodBookingScope();
$pilotEnabled=ayooEnv('AYOO_V3_LIVE_COD_PILOT_ENABLED','0')==='1'
    && ($bookingScope||($pilotVendor>0&&$pilotRider>0)) && $pilotCap>=1 && $pilotCap<=200000;
$instaEnabled=ayooIpLiveSelected();
try {
    $http=ayooSpV3CompanyHttp();
    $wallet=ayooIpLiveWallet($http('GET','/v2/wallets/?fields=account&fields=balance',null,null),$walletId);
} catch(Throwable $e) {
    $raw=(string)$e->getMessage();
    $walletIssue=str_contains($raw,'instapay_live_wallet_not_activated_or_not_found')
        ?'Matching activated LIVE Wallet was not returned.'
        :(str_contains($raw,'instapay_live_source_account_unverified')
        ?'LIVE Wallet source account/merchant/balance fields are incomplete.'
        :'LIVE Wallet read-only lookup failed; check PayMongo API access and server logs.');
}
$sellerReady=false;
try{
    if($bookingScope){
        $areas=array_map('trim',explode(',',(string)($s['pilot_areas']??'')));
        $vendors=$pdo->query("SELECT DISTINCT s.vendor_id,s.pilot_area FROM ayoo_sp_v3_stores s
            JOIN ayoo_sp_v3_recipients r ON r.vendor_id=s.vendor_id
            WHERE s.enabled=1 AND s.frozen=0 AND r.kind='personal_gcash' AND r.status='approved'");
        foreach($vendors->fetchAll(PDO::FETCH_ASSOC) as $vendor){
            if(in_array($vendor['pilot_area'],$areas,true)&&ayooSpV3LiveCodSellerReady($pdo,(int)$vendor['vendor_id'])){
                $sellerReady=true;
                break;
            }
        }
    }elseif($bookingPolicyInstalled) $sellerReady=ayooSpV3LiveCodSellerReady($pdo,$pilotVendor);
}catch(Throwable $e){
    $sellerReady=false;
}
$already=(int)($s['model2_enabled']??0)===1&&(int)($s['personal_enabled']??0)===1&& (int)($s['fee_verified']??0)===1&&(int)($s['fee_reserve']??0)>=1000;
$financeReady=$already && (int)($s['fee_reserve']??0)<=2500
    && min((int)($s['personal_cap']??0),(int)($s['rider_day_cap']??0),
        (int)($s['recipient_day_cap']??0),(int)($s['global_day_cap']??0))>=1100;
$gateMessage='';$gateReady=false;
try{ayooIpLiveGate($pdo);$gateReady=true;}catch(Throwable $e){$gateMessage=explode(':',(string)$e->getMessage(),2)[0];}
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
    verifyCsrf();
    try{
        if((string)($_POST['action']??'')!=='propose_instapay')throw new RuntimeException('Unsupported action');
        if(ayooFinancialLivemode()!==1||!$wallet||!$sellerReady)throw new RuntimeException('LIVE mode, activated wallet and verified QR for the pilot seller are required first.');
        if(empty($_POST['confirm_fee']))throw new RuntimeException('Confirm the real PayMongo fee was reviewed.');
        if($already)throw new RuntimeException('Finance settings are already enabled.');
        $pdo->beginTransaction();
        $q=$pdo->query("SELECT payload_json FROM ayoo_sp_v3_changes WHERE livemode=1 AND kind='settings' AND status='pending' FOR UPDATE");
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $j){$p=json_decode((string)$j,true);if(is_array($p)&&($p['model2_enabled']??0)===1&&($p['personal_enabled']??0)===1)throw new RuntimeException('One-time Finance activation already pending.');}
        $id=ayooSpV3Change($pdo,$actor,'settings',['model2_enabled'=>1,'personal_enabled'=>1,'fee_verified'=>1,'fee_reserve'=>1000],
            'One-time LIVE InstaPay QR pilot finance settings after read-only PayMongo wallet verification, reviewed PHP 10 fee, independently approved seller QR and owner-controlled server authorization.');
        $pdo->commit();$notice='Finance proposal #'.$id.' submitted. A DIFFERENT authorized Finance admin must approve. No transfer sent.';
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$fail=$e instanceof RuntimeException?$e->getMessage():'Finance proposal failed.';}
}
$nextStep=match(true){
    ayooFinancialLivemode()!==1 => 'Switch AYOO Finance to LIVE mode.',
    $wallet===null => 'Check the AYOO PayMongo LIVE Wallet and server API connection.',
    !$pilotEnabled => $bookingScope?'Ask the server owner to enable LIVE COD and set the purchase cap including the fee.':'Ask the server owner to configure the pilot seller, rider and purchase limit.',
    !$sellerReady => 'Verify the configured seller’s Personal GCash account and exact QR.',
    !$financeReady => 'Complete the one-time Finance approval for payment limits and fees.',
    !$instaEnabled||!$ownerAuthorized||!$outboundReleased => 'Ask the server owner to review and authorize the live InstaPay route.',
    !$gateReady => 'Ask Finance to review the remaining provider check shown below.',
    default => '',
};
$ready=$nextStep==='';
// Must be the FINAL response headers after PayMongo wallet lookup (which can load the JSON API bootstrap).
header('Content-Type: text/html; charset=utf-8',true);
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",true);
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Funds LIVE InstaPay</title>
<style>body{font:15px/1.5 system-ui,Arial;background:#f6f6fa;color:#222;margin:0}main{max-width:850px;margin:28px auto;padding:0 18px}section{background:white;padding:20px;border-radius:12px;border:1px solid #ddd;margin:14px 0}.line{display:flex;justify-content:space-between;gap:15px;padding:10px 0;border-bottom:1px solid #eee}.line:last-child{border:0}.bad{color:#a12f24}.good{color:#126c39}.tag{font-size:12px;border:1px solid #aaa;padding:3px 6px;border-radius:4px}button{background:#8e239f;color:white;padding:12px 16px;border:0;border-radius:8px;cursor:pointer}a{color:#8e239f}label{display:block;margin:14px 0}h1{margin-bottom:4px}.notice{padding:12px;background:#eef9ed}.error{padding:12px;background:#fff1ed}</style></head><body><main>
<a href="smart_pabili_v3.php?view=finance&amp;section=pilot-policy">Back to Finance</a><h1>Personal GCash Live Setup</h1>
<p>Pay an approved seller from the AYOO PayMongo Wallet using the Rider app.</p>
<?php if($notice):?><p class="notice" role="status"><?=$h($notice)?></p><?php endif;?>
<?php if($fail):?><p class="error" role="alert"><?=$h($fail)?></p><?php endif;?>
<section><h2><?=$ready?'Setup checks passed':'Live payment setup incomplete'?></h2>
<p><?=$h($ready?'On the assigned pilot order, enter the cashier total, scan the registered seller QR and confirm. Wait for the app to show payment succeeded.':$nextStep)?></p>
<p><a href="pabili_partners.php">Seller registration</a> · <a href="ayoo_personal_gcash_qr.php">Verify seller QR</a> · <a href="smart_pabili_v3.php?view=finance&amp;section=approvals">Finance approvals</a></p>
<details><summary>View all setup checks</summary>
<div class="line"><strong>PayMongo LIVE Wallet (read-only)</strong><span class="<?=$wallet?'good':'bad'?>"><?=$h($wallet?'Activated; source verified':'Not ready: '.$walletIssue)?></span></div>
<div class="line"><strong>Personal GCash QR for the pilot seller</strong><span><?=$sellerReady?'Verified':'Verification required'?></span></div>
<div class="line"><strong>InstaPay selected</strong><span><?=$instaEnabled?'ON':'OFF (owner setting)'?></span></div>
<div class="line"><strong>Owner live authorization</strong><span><?=$ownerAuthorized?'ON':'OFF (owner setting)'?></span></div>
<div class="line"><strong>Outgoing emergency switch</strong><span><?=$outboundReleased?'Released':'ON / blocks new money sends'?></span></div>
<div class="line"><strong>LIVE COD scope</strong><span><?=$h(!$pilotEnabled?'OFF / blocks new money sends':($bookingScope?'Assigned rider and seller on the booking':'Single pilot seller and rider'))?></span></div>
<div class="line"><strong>Maximum per purchase including fee</strong><span>₱<?=$h(number_format($pilotCap/100,2))?></span></div>
<div class="line"><strong>Finance settings and PHP10 fee reserve</strong><span><?=$financeReady?'Approved':'Not approved / missing cap or fee'?></span></div>
<div class="line"><strong>New LIVE transfer readiness</strong><span class="<?=$ready?'good':'bad'?>"><?=$ready?'CONFIGURED (per-order provider checks remain)':'BLOCKED: '.$h($gateMessage?:'pilot, wallet or QR not ready')?></span></div>
</details>
</section>
<section><h2>One-time Finance settings</h2><p>PayMongo fee is paid by AYOO. Rider-entered amount is paid in full to the verified seller, subject to allowed transaction/daily caps.</p>
<?php if(!$already&&ayooFinancialLivemode()===1&&$wallet!==null&&$sellerReady):?><form method="post"><input type="hidden" name="csrf" value="<?=$h(csrfToken())?>"><input type="hidden" name="action" value="propose_instapay"><label><input type="checkbox" name="confirm_fee" required> I verified the PayMongo PHP 10 InstaPay fee and the company will pay it.</label><button type="submit">Request Finance approval</button></form><p>A different Finance admin must approve.</p>
<?php elseif($financeReady):?><p class="good">Finance settings and limits are approved.</p>
<?php elseif($already):?><p>Review the purchase limit, daily limits and fee reserve in <a href="smart_pabili_v3.php?view=finance&amp;section=pilot-policy">Finance policy</a>.</p>
<?php else:?><p>Complete the wallet and seller checks above to request approval.</p><?php endif;?></section>
<section><h2>Before the first LIVE payout</h2><p><?=$h($bookingScope?'The assigned rider can pay the seller on an eligible booking using its verified Personal GCash QR.':'The controlled pilot supports the configured seller and rider.')?> The server owner must explicitly set the LIVE InstaPay route, owner authorization and emergency switch. If PayMongo has registered-recipient protection, the seller must complete PayMongo's OTP verification and 12-hour cooling period once.</p><p>One Rider confirmation creates ONE durable transfer reference. Unknown or pending provider results are held. Only PayMongo GET status <code>succeeded</code> with matching sender, beneficiary and amount marks <code>STORE_PAID</code>.</p><p><a href="smart_pabili_v3.php?view=finance&amp;section=approvals">Finance Approvals</a> · <a href="pabili_partners.php">Verified seller QR</a></p></section>
</main></body></html>
