<?php
declare(strict_types=1);
require_once __DIR__ . '/config/environment.php';
ayooEnvironmentEnableBanner();
$ayooEnvironment=ayooEnvironmentMode();
$ref=trim((string)($_GET['ref'] ?? ''));
header('Content-Security-Policy: default-src \'self\'; script-src \'unsafe-inline\' \'self\'; style-src \'unsafe-inline\' \'self\'; img-src \'self\' data:; base-uri \'none\'; frame-ancestors \'self\'');
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AYOO Payment</title>
<style>body{margin:0;font-family:Arial,sans-serif;background:#f7f4fb;color:#241b2f;display:grid;place-items:center;min-height:100vh}.box{width:min(420px,calc(100% - 32px));background:#fff;border-radius:18px;padding:28px;text-align:center;box-shadow:0 20px 70px rgba(30,10,55,.12)}.dot{width:48px;height:48px;border-radius:50%;display:grid;place-items:center;margin:auto;background:#efe7ff;color:#7427e8;font-size:24px;font-weight:800}h1{font-size:22px;margin:14px 0 8px}p{color:#716778;font-size:14px;line-height:1.5}a{display:inline-block;margin-top:10px;padding:12px 18px;border-radius:10px;background:#7427e8;color:#fff;text-decoration:none;font-weight:700}</style></head>
<body><main class="box"><div class="dot">…</div><h1>Returning to AYOO…</h1><p>We’re checking your payment securely. You can close this window after AYOO confirms your order.</p><a href="/?payment_ref=<?=rawurlencode($ref)?>">Back to AYOO</a></main>
<script>
(function(){var android=<?=json_encode(($_GET['channel']??'')==='android')?>;if(android){location.href='ayoo-customer://payment?reference='+encodeURIComponent(<?=json_encode($ref,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>);return;}var ref=<?=json_encode($ref,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;var env=<?=json_encode($ayooEnvironment)?>;try{var old=localStorage.getItem('ayoo_environment');if(old&&old!==env){localStorage.removeItem('ayoo_customer_token');localStorage.removeItem('ayoo_web_cart');localStorage.removeItem('ayoo_pending_payment_ref')}localStorage.setItem('ayoo_environment',env)}catch(e){}try{if(ref)localStorage.setItem('ayoo_pending_payment_ref',ref)}catch(e){}if(window.opener&&ref){try{window.opener.postMessage({type:'ayoo-paymongo-return',ref:ref},location.origin);setTimeout(function(){window.close()},900);return}catch(e){}}if(ref)setTimeout(function(){location.replace('/?payment_ref='+encodeURIComponent(ref))},1400);})();
</script></body></html>
