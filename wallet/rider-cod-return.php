<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$reference=preg_replace('/[^A-Za-z0-9_-]/','',(string)($_GET['reference']??''));
$target='ayoo-rider://cod-topup'.($reference!==''?'?reference='.rawurlencode($reference):'');
?><!doctype html><html lang="en"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Return to AYOO Rider</title><style>body{font:18px system-ui;text-align:center;padding:12vh 24px;color:#302039}a{display:inline-block;background:#f000ba;color:white;border-radius:16px;padding:18px 24px;text-decoration:none;font-weight:700}</style><h1>Payment submitted</h1><p>Your COD allocation updates after GCash payment is confirmed.</p><a href="<?=htmlspecialchars($target,ENT_QUOTES,'UTF-8')?>">Return to AYOO Rider</a><script>location.href=<?=json_encode($target,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script></html>
