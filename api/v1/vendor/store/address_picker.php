<?php
declare(strict_types=1);

// Native vendor apps load this page inside WebView. Keeping it on /api/v1 means
// it works for both the local API endpoint and the production API endpoint.
$config = require dirname(__DIR__, 4) . '/config/google_maps.php';
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="en">
<head>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <style>
    html,body{width:100%;height:100%;margin:0;overflow:hidden;font:16px system-ui;color:#211927;background:#eee}
    label,#current,#status{display:none!important}
    #map{position:fixed;inset:0;width:100%;height:100%;border-radius:0}
    #address{position:fixed;z-index:20;top:16px;left:16px;right:16px;box-sizing:border-box;width:calc(100% - 32px);margin:0;padding:16px 18px;border:0;border-radius:16px;background:rgba(255,255,255,.94);box-shadow:0 5px 24px rgba(0,0,0,.2);font:inherit;outline:none;backdrop-filter:blur(10px)}
    #address::placeholder{color:rgba(33,25,39,.48)}
    #suggestions{position:fixed;z-index:19;top:70px;left:16px;right:16px;width:auto;max-height:42vh;overflow:auto;background:rgba(255,255,255,.97);border-radius:0 0 14px 14px;box-shadow:0 8px 22px #0002}
    #suggestions button{display:block;background:transparent;border:0;border-bottom:1px solid #eee;text-align:left;padding:13px 15px;font:inherit;width:100%}
  </style>
</head>
<body>
  <label for="address">Store address</label>
  <input id="address" autocomplete="off" placeholder="Type your store address">
  <div id="suggestions"></div>
  <div id="map"></div>
  <button id="current" type="button">Use current location</button>
  <div id="status" role="status"></div>
  <script>window.AYOO_MAP_KEY=<?=json_encode($config['api_key'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)?>;</script>
  <script><?php readfile(dirname(__DIR__, 4) . '/rider/assets/address.js'); ?></script>
</body>
</html>
