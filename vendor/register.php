<?php
declare(strict_types=1);
require_once __DIR__ . '/_portal.php';
if (vendorCurrent(false)) { header('Location: ./'); exit; }
// No Google Maps configuration: this registration page uses MapLibre + OpenFreeMap
// and the shared AYOO server-side Geoapify proxy.
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Become an AYOO Partner</title>
<link rel="stylesheet" href="../rider/assets/rider.css?v=2">
<link rel="stylesheet" href="../assets/image-crop.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.css">
<style>
.hero-photo{object-position:center}
.map-picker{height:320px;border:1px solid var(--line);border-radius:12px;margin:12px 0;overflow:hidden}
.pin-help{font-size:11px;color:var(--muted)}
.search-results{display:grid;gap:8px}
.search-results button{text-align:left}
.vendor-address-search{position:relative}
#vendorAddressSuggestions{display:none;position:relative;max-height:210px;overflow:auto;z-index:21;border:1px solid #ddd;border-radius:9px;background:#fff;box-shadow:0 6px 22px #0002}
#vendorAddressSuggestions.show{display:block}
#vendorAddressSuggestions button{display:block;width:100%;padding:12px;border:0;border-bottom:1px solid #ececf0;background:#fff;text-align:left;cursor:pointer}
#vendorAddressSuggestions button:hover{background:#f7effd}
#vendorAddressSuggestions small{display:block;margin-top:3px;color:#667085}
#confirmVendorPin{font-weight:700}
#pinStatus{display:block;line-height:1.45}
.vendor-map-credit{font-size:10px;color:var(--muted)}
</style>
</head>
<body data-page="vendor-register">
<div class="auth-shell">
<aside class="hero-panel">
<img class="hero-photo" src="assets/ayoo-vendor-login-family.webp" alt="AYOO business partners">
<a class="hero-home" href="../">← AYOO home</a>
<div class="hero-copy"><span class="hero-tag">GROW WITH AYOO</span><h1>Your business.<br>More customers.<br>New possibilities.</h1><p>Bring your store closer to your community.<br>Let’s grow together, kasama ang AYOO.</p><div class="hero-pills"><span>Food</span><span>Mart</span><span>Pharmacy</span></div></div>
</aside>
<main class="auth-panel registration-panel"><div class="auth-content">
<a class="brand" href="../"><img src="assets/ayoo-logo-full.webp" alt="AYOO"></a>
<a class="back-link" href="login.php">← Back to sign in</a>
<span class="eyebrow">BECOME AN AYOO PARTNER</span><h2>Make your next<br><span>business move.</span></h2>
<p class="intro">Tell us about your store. Our team will review your application so you can start serving more customers through AYOO.</p>
<div class="notice" id="applicationNotice" role="status" hidden></div>
<form id="vendorApplication" class="stack">
<fieldset><legend><span>01</span> Owner / contact details</legend><div class="form-grid">
<label class="wide">Owner / contact name<input name="name" autocomplete="name" maxlength="120" required></label>
<label>Email<input name="email" type="email" autocomplete="email" maxlength="190" required></label>
<label>Mobile number<input name="phone" type="tel" autocomplete="tel" maxlength="30" required></label>
<label>Password<input name="password" type="password" autocomplete="new-password" minlength="8" required></label>
<label>Confirm password<input name="confirm_password" type="password" autocomplete="new-password" minlength="8" required></label>
</div></fieldset>
<fieldset><legend><span>02</span> Your business</legend><div class="form-grid">
<label class="wide vendor-address-search">Complete store address
<input name="address" maxlength="1000" autocomplete="off" placeholder="Search street, barangay, landmark" required>
<div id="vendorAddressSuggestions" role="listbox"></div></label>
<label class="wide">Building / Floor / Unit / Nearby landmark (optional)
<input name="address_extra" maxlength="200" autocomplete="off" placeholder="e.g. beside pharmacy, 2nd floor"></label>
</div></fieldset>
<fieldset><legend><span>03</span> Exact store pickup location</legend>
<p class="muted">Search for your store, then adjust and confirm the pin at your exact storefront entrance. Your pin must be inside an active AYOO Vendor service city.</p>
<div id="storeMap" class="map-picker" aria-label="Exact vendor storefront pickup pin"></div>
<small class="vendor-map-credit">Map © OpenStreetMap contributors · Address search powered by Geoapify</small>
<div class="city-card"><span id="pinStatus">Search an address, tap the map, or use current location.</span>
<button type="button" id="confirmVendorPin" class="secondary">✓ Confirm exact storefront pin</button>
<button type="button" id="useStoreLocation" class="secondary">⌖ Use current location</button></div>
<p id="vendorCities" class="pin-help"></p>
</fieldset>
<button class="primary large" type="submit" id="applyVendor">Become an AYOO Partner <span>→</span></button>
<p class="legal">Your application is subject to AYOO admin approval. After approval, use the same account in the Vendor app or web portal. <a href="../privacy/">Privacy Policy</a></p>
</form>
</div></main></div>
<script>window.AYOO_VENDOR_APPLICATION=<?=json_encode(['csrf'=>vendorCsrf(),'environment'=>ayooEnvironmentMode()],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script>
<script src="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.js"></script>
<script src="../assets/registration-draft.js?v=1" defer></script>
<script src="assets/register.js?v=geoapify-vendor-20261101" defer></script>
</body>
</html>
