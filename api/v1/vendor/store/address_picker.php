<?php
declare(strict_types=1);

// Native vendor apps load this page inside WebView. Keeping it on /api/v1 means
// it works for both the local API endpoint and the production API endpoint.
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="en">
<head>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.css">
  <style>
    html,body{width:100%;height:100%;margin:0;overflow:hidden;font:16px system-ui;color:#211927;background:#eee}
    label,#current{display:none!important}
    #map{position:fixed;inset:0;width:100%;height:100%;border-radius:0}
    #address{position:fixed;z-index:20;top:16px;left:16px;right:16px;box-sizing:border-box;width:calc(100% - 32px);margin:0;padding:16px 18px;border:0;border-radius:16px;background:rgba(255,255,255,.94);box-shadow:0 5px 24px rgba(0,0,0,.2);font:inherit;outline:none;backdrop-filter:blur(10px)}
    #address::placeholder{color:rgba(33,25,39,.48)}
    #suggestions{position:fixed;z-index:19;top:70px;left:16px;right:16px;width:auto;max-height:42vh;overflow:auto;background:rgba(255,255,255,.97);border-radius:0 0 14px 14px;box-shadow:0 8px 22px #0002}
    #suggestions button{display:block;background:transparent;border:0;border-bottom:1px solid #eee;text-align:left;padding:13px 15px;font:inherit;width:100%}
    #confirmPin{position:fixed;z-index:35;bottom:16px;left:5%;width:90%;background:#8427c9;color:white;font-weight:700;text-align:center;padding:14px;border:0;border-radius:12px}
    #status{position:fixed;z-index:34;bottom:76px;left:5%;width:90%;background:#fff;border-radius:10px;font-size:12px;padding:7px;box-sizing:border-box}
  </style>
</head>
<body>
  <label for="address">Store address</label>
  <input id="address" autocomplete="off" placeholder="Type your store address">
  <div id="suggestions"></div>
  <div id="map"></div>
  <button id="confirmPin" type="button">✓ Confirm exact storefront pin</button>
  <button id="current" type="button">Use current location</button>
  <div id="status" role="status"></div>
  <small style="position:fixed;z-index:20;bottom:0;right:0;background:#fff8;font-size:10px"><a href="https://www.geoapify.com/">Powered by Geoapify</a> · © OpenStreetMap contributors</small>
  <script src="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.js"></script>
  <script src="/rider/assets/address.js?v=geoapify-pin-20261101"></script>
</body>
</html>
