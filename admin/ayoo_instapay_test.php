<?php
declare(strict_types=1);
/**
 * Secure AYOO InstaPay TEST lab. One explicit user click may submit ONE
 * PayMongo sk_test_ transfer to a published simulator account. This page
 * never uses sk_live_, never sends real GCash payouts, and never marks a real
 * AYOO order paid. Rider's scanner continues to run in the Rider App.
 */
require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili_instapay.php';
require_once dirname(__DIR__).'/api/v1/browser/payments/_paymongo.php';
$admin=requireAdminPermission('finance.manage');
// Shared API bootstrap sets application/json and a JSON-only CSP. This
// authenticated TEST page returns HTML/forms, so replace both headers.
header('Content-Type: text/html; charset=utf-8', true);
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'", true);
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$notice='';$failure='';$result=null;$testWalletReady=false;$wallet=null;
$mode=(string)($_POST['test_mode']??'');
if (!isset($_SESSION['ayoo_instapay_test_nonce'])
    || !is_string($_SESSION['ayoo_instapay_test_nonce'])
    || !preg_match('/^[a-f0-9]{32}$/D', $_SESSION['ayoo_instapay_test_nonce'])) {
    $_SESSION['ayoo_instapay_test_nonce']=bin2hex(random_bytes(16));
}
try {
    $cfg=ayooPaymongoSettings(false); // TEST ONLY. Never take mode from GET/POST.
    if (($cfg['livemode']??null)!==false || !str_starts_with((string)($cfg['secret_key']??''),'sk_test_'))
        throw new RuntimeException('PayMongo TEST secret key not configured on this server.');
    // Read-only TEST wallet discovery, with no live API key.
    $response=ayooPaymongoApi('GET','/v2/wallets/?fields=account&fields=balance',null,$cfg);
    $which=trim((string)ayooEnv('AYOO_INSTAPAY_TEST_WALLET_ID',''));
    $wallet=ayooIpTestWallet($response,$which!==''?$which:null);
    $testWalletReady=true;
} catch (Throwable $e) {
    // Show safe, actionable diagnostics only. Never reveal API keys, account
    // numbers, provider raw responses, headers, or stack traces in the browser.
    $issue=(string)$e->getMessage();
    $http=(int)$e->getCode();
    $hint=match(true) {
        str_contains($issue,'TEST secret key not configured') ||
          str_contains($issue,'API keys are not configured') => 'PayMongo TEST API keys need configuration.',
        str_contains($issue,'instapay_multiple_test_wallets_select_one') =>
          'Multiple activated TEST wallets. Set the approved AYOO_INSTAPAY_TEST_WALLET_ID.',
        str_contains($issue,'instapay_test_wallet_missing') =>
          'No TEST wallet returned for the current TEST key. Check PayMongo Dashboard in TEST mode, Money Movement > Wallets.',
        str_contains($issue,'instapay_test_wallet_inactive') =>
          'A TEST wallet was found but is not activated. Check PayMongo Dashboard TEST wallet status.',
        str_contains($issue,'instapay_requested_test_wallet_not_found') =>
          'Configured TEST wallet ID was not returned by the current TEST key.',
        str_contains($issue,'instapay_test_wallet_fields_incomplete') =>
          'An activated TEST wallet was found, but the source account name/number or balance fields are missing. No transfer sent.',
        $http>=400 && $http<=599 => 'PayMongo TEST wallet lookup returned HTTP '.$http.'.',
        default => 'PayMongo TEST wallet lookup failed or returned an unsupported response.',
    };
    $failure='TEST wallet unavailable. '.$hint.' Offline validation is still available; no money sent.';
}
if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
    verifyCsrf();
    $nonce=(string)($_POST['test_nonce']??'');
    if (!hash_equals((string)$_SESSION['ayoo_instapay_test_nonce'],$nonce)) {
        $failure='This TEST request was already used. Reload the page before making another.';
    } else {
        // Single-use browser request, also acts as the stable idempotency source.
        $_SESSION['ayoo_instapay_test_nonce']=bin2hex(random_bytes(16));
        if (!in_array($mode,['offline','instapay_success','instapay_failure'],true)) {
            $failure='Unknown TEST action. No transfer was submitted.';
        } elseif ($mode==='offline') {
            // No provider call, no database writes and no TEST wallet required.
            try {
                $ref='AYIT'.strtoupper(bin2hex(random_bytes(6)));
                $fakeWallet=['number'=>'0000000001','name'=>'AYOO TEST WALLET','available_cents'=>500000];
                $body=ayooIpBuildTestTransfer($fakeWallet,1500,$ref,'999999990001');
                $notice=($body['transfers'][0]['amount']===1500)
                    ?'Offline payload validation passed (PHP 15.00, InstaPay, synthetic TEST GCash account). No PayMongo POST and no money sent.'
                    :'Offline payload validation failed.';
            } catch(Throwable $e) {$failure='Offline safety check failed: '.$e->getMessage();}
        } elseif (!$testWalletReady || !$wallet || !isset($cfg)) {
            $failure='TEST wallet unavailable. No transfer was submitted.';
        } else {
            $phpAmount=trim((string)($_POST['amount_php']??'15.00'));
            if (!preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D',$phpAmount)) {
                $failure='Enter a valid TEST amount in pesos (PHP 1.00 to PHP 300.00).';
            } else {
                $pieces=explode('.',$phpAmount,2);
                $amount=(int)$pieces[0]*100+(int)str_pad($pieces[1]??'',2,'0');
                if($amount<100||$amount>30000) $failure='TEST amount must be PHP 1.00 to PHP 300.00.';
                else {
                    $fixture=$mode==='instapay_success'?'999999990001':'999999990002';
                    $reference='AYIT'.strtoupper(bin2hex(random_bytes(9)));
                    try {
                        $request=ayooIpBuildTestTransfer($wallet,$amount,$reference,$fixture);
                        $created=ayooPaymongoApi('POST','/v2/batch_transfers',$request,$cfg,
                            'ayoo-instapay-test-'.$reference);
                        // POST acknowledgement is NOT proof of success.
                        $id=ayooIpBatchTransferId($created,$reference);
                        $notice='PayMongo TEST transfer submitted. No real money sent. TEST transfer ID: '.$id.'.';
                        // Failure to GET must not trigger another POST.
                        try {
                            $retrieved=ayooPaymongoApi('GET','/v2/transfers/'.rawurlencode($id),null,$cfg);
                            $result=ayooIpNormalizeTestTransfer($retrieved,[
                                'id'=>$id,'reference_number'=>$reference,'amount'=>$amount,
                                'source_number'=>$wallet['number'],'destination_number'=>$fixture,
                                'fee_reserve_cents'=>1000,
                            ]);
                        } catch(Throwable $getFail) {
                            $failure='TEST transfer submitted but independent GET verification is not complete. '
                                .'Do not re-submit. Look up the transfer ID in PayMongo TEST transactions.';
                        }
                    } catch(Throwable $e) {
                        // The request may have left the server even if its response was lost.
                        $failure='TEST request was not confirmed. Do not blindly retry. '
                            .'Inspect PayMongo TEST transactions. Reference: '.$reference.'.';
                    }
                }
            }
        }
    }
}
function ipHtml(mixed $v):string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO InstaPay TEST Lab</title>
<style>body{font:15px/1.5 system-ui,sans-serif;background:#f8f8fb;margin:0;color:#242536}main{max-width:820px;margin:30px auto;padding:0 16px}section{background:white;border:1px solid #dddce5;border-radius:12px;padding:20px;margin:18px 0}h1{margin:0 0 6px}h2{font-size:19px;margin:0 0 8px}.muted{color:#656478}.notice{padding:12px;border:1px solid #86c7a1;background:#f1fdf5;border-radius:8px}.error{padding:12px;border:1px solid #eab18f;background:#fff8f1;border-radius:8px}button{font:inherit;border:0;background:#8e239f;color:white;border-radius:8px;padding:12px 16px;cursor:pointer}button:disabled{background:#bbb;cursor:default}input{font:inherit;padding:10px;border:1px solid #d1d1db;border-radius:8px;max-width:200px}label{display:block;margin:8px 0}a{color:#7f248f}form{margin-top:15px;border-top:1px solid #eee;padding-top:12px}.badge{display:inline-block;border:1px solid #a8abb7;border-radius:4px;padding:2px 8px;font-size:12px}</style></head><body><main>
<p><a href="smart_pabili_v3.php?view=finance&amp;section=pilot-policy">Back to AYOO Funds</a></p>
<h1>AYOO InstaPay TEST Lab</h1><p><span class="badge">TEST ONLY</span> Runs PayMongo InstaPay transfer simulations. It NEVER sends money to real sellers or enables LIVE payouts.</p>
<section><h2>Keep the same Rider App scanner</h2><p>Rider enters the store amount and scans a seller's QR as usual. AYOO verifies the exact approved QR against the seller's registered GCash account. InstaPay then uses the verified account name/number, not the untrusted QR label. The LIVE payout path stays locked until its own provider verification and authorization.</p><p><strong>Test status:</strong> <?=ipHtml($testWalletReady?'PayMongo TEST wallet with balance available':'TEST wallet unavailable or incomplete')?></p></section>
<?php if($notice!==''):?><p class="notice" role="status"><?=ipHtml($notice)?></p><?php endif;?>
<?php if($failure!==''):?><p class="error" role="alert"><?=ipHtml($failure)?></p><?php endif;?>
<?php if($result):?><section><h2>Independent PayMongo TEST GET result</h2><p><strong>Status: <?=ipHtml(strtoupper((string)$result['status']))?></strong></p><p>Amount: PHP <?=ipHtml(number_format($result['amount_cents']/100,2))?>, provider fee: PHP <?=ipHtml(number_format($result['fee_cents']/100,2))?>.</p><p>TEST transaction only. No real seller GCash was paid and no AYOO order marked STORE_PAID.</p></section><?php endif;?>
<section><h2>Offline safety check (no API call)</h2><form method="post"><input type="hidden" name="csrf" value="<?=ipHtml(csrfToken())?>"><input type="hidden" name="test_nonce" value="<?=ipHtml($_SESSION['ayoo_instapay_test_nonce'])?>"><button name="test_mode" value="offline">Run local InstaPay payload test</button></form></section>
<section><h2>Send a PayMongo TEST transfer (simulated)</h2><p class="muted">Official test beneficiaries: <code>999999990001</code> = success case; <code>999999990002</code> = failure case. Both are synthetic; a scan of a real seller's QR is verified separately and cannot silently change the beneficiary.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=ipHtml(csrfToken())?>"><input type="hidden" name="test_nonce" value="<?=ipHtml($_SESSION['ayoo_instapay_test_nonce'])?>"><label>Test amount (PHP) <input name="amount_php" type="text" inputmode="decimal" value="15.00" pattern="[0-9]{1,3}(\.[0-9]{1,2})?" autocomplete="off"></label>
<p><button name="test_mode" value="instapay_success" <?=$testWalletReady?'':'disabled'?>>Run success simulation (sk_test only)</button> <button name="test_mode" value="instapay_failure" <?=$testWalletReady?'':'disabled'?>>Run failure simulation</button></p></form>
</section><p class="muted">No wallet secrets or registered seller account numbers are displayed. If TEST mode is unavailable, the existing Rider App still scans/recognizes seller QR normally; TEST transfer submission is blocked until a PayMongo TEST wallet is available.</p>
</main></body></html>
