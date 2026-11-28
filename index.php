<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
require_once __DIR__ . '/config/environment.php';
ayooEnvironmentEnableBanner();
$ayooEnvironment = ayooEnvironmentMode();
$year = (int)date('Y');

$googleMapsConfig = require __DIR__ . '/config/google_maps.php';
$googleMapsApiKey = trim((string)($googleMapsConfig['api_key'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="index,follow">
  <meta name="theme-color" content="#7427e8">
  <meta name="description" content="AYOO — Food, Mart, Pharmacy at Pabili. Pili ng service, set location, order agad.">
  <meta property="og:title" content="AYOO — Ano ang kailangan mo? AYOO na.">
  <meta property="og:description" content="Food, Mart, Pharmacy at Pabili — mabilis at simple sa AYOO.">
  <meta property="og:type" content="website">
  <meta property="og:image" content="/admin/assets/ayoo-logo-full.webp">
  <title><?= $ayooEnvironment==='test' ? '[TEST] ' : '' ?>AYOO — Ano ang kailangan mo? AYOO na.</title>
  <link rel="icon" type="image/webp" href="/admin/assets/ayoo-logo-full.webp">
  <link rel="stylesheet" href="/assets/landing.css?v=payment-logo-fix-20261031">
<?php if(isset($ayooStorePageId)):?><link rel="stylesheet" href="/store/store.css?v=popular-3"><?php endif;?>
<?php if(!empty($ayooPabiliCatalog)):?><link rel="stylesheet" href="/assets/pabili-catalog.css?v=13"><?php endif;?>
</head>
<body<?=!empty($ayooPabiliCatalog)?' data-pabili-catalog="1"'.(isset($_GET['custom'])?' data-pabili-custom="1"':''):''?><?=isset($ayooStorePageId)?' data-store-id="'.(int)$ayooStorePageId.'"':''?>>
<div class="partner-top-strip"><div class="shell"><span>Good things move with AYOO.</span><a href="/partners/">Be Our Partner <b>→</b></a></div></div>
<header class="site-header ayoo-header" id="top">
 <div class="shell header-primary"><a class="brand" href="/" aria-label="AYOO home"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a>
 <div class="header-delivery-controls"><button class="location-chip" id="headerLocationBtn" type="button" aria-label="Set delivery location"><span class="location-pin">⌖</span><span class="location-copy"><small id="locationModeLabel">Deliver to</small><b id="headerLocationText">Set your address</b></span><span class="chev">⌄</span></button><button class="header-time" id="deliveryTimeBtn" type="button"><span aria-hidden="true">◷</span><span><small id="timeModeLabel">Delivery time</small><b id="headerTimeText">ASAP</b></span><span class="chev">⌄</span></button></div>
 <nav class="header-account" aria-label="Customer account"><div id="guestAccountActions" class="guest-account"><a class="header-login" href="/customer/login.php">Log in</a><a class="header-signup" href="/customer/register.php">Sign up</a></div><div id="memberAccountActions" class="member-account" hidden><button id="customerWallet" class="header-pay" type="button">AYOO Pay</button><a class="header-profile" href="/customer/account.php"><img alt="Your profile" hidden><span data-customer-name>My account</span></a></div><button class="header-cart-btn" id="cartBtn" type="button" aria-label="Open cart"><span>Cart</span><b id="cartCount">0</b></button><button class="customer-menu-toggle" type="button" data-customer-menu-open aria-controls="customerMobileNav" aria-expanded="false" aria-label="Open navigation"><span></span><span></span><span></span></button></nav></div>
 <div class="header-secondary shell"><nav class="header-services" aria-label="Shopping services"><button type="button" data-fulfillment="delivery" class="active" aria-pressed="true"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="17" r="4"/><circle cx="19" cy="17" r="4"/><path d="m5 17 5-9 5 9H5m5-9h5l4 9M8 5h4m3-2h3l2 5"/></svg> Delivery</button><button type="button" data-fulfillment="pickup" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1 13H4L5 8Z"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/></svg> Pickup</button><button type="button" data-service="mart"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l3 12h11l3-9H6M8 11h12"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg> AYOO Mart</button><button type="button" id="headerShops"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10v11h18V10M2 10l2-7h16l2 7M8 10V3m8 7V3M8 21v-7h8v7"/><path d="M2 10c2 3 4 3 6 0 2 3 6 3 8 0 2 3 4 3 6 0"/></svg> Shops</button></nav><div class="vendor-search-shell" id="vendorSearchShell">
        <div class="vendor-search-box">
          <span class="vendor-search-icon" aria-hidden="true">⌕</span>
          <input id="vendorSearchInput" type="search" autocomplete="off" placeholder="Search vendors, food or cuisine" aria-label="Search AYOO vendors and products">
          <button class="vendor-search-clear" id="vendorSearchClear" type="button" aria-label="Clear search">×</button>
        </div>
        <div class="vendor-search-sort" role="group" aria-label="Sort search results">
          <button type="button" class="active" data-home-sort="relevance">Relevance</button>
          <button type="button" data-home-sort="nearest">Nearest</button>
          <button type="button" data-home-sort="rating">Top rated</button>
        </div>
        <div class="vendor-search-results" id="vendorSearchResults" aria-live="polite"></div>
      </div></div>
</header>
<div class="customer-nav-layer" id="customerMobileNav" aria-hidden="true">
  <button class="customer-nav-scrim" type="button" data-customer-menu-close aria-label="Close navigation"></button>
  <aside class="customer-nav-drawer" role="dialog" aria-modal="true" aria-labelledby="customerNavTitle">
    <div class="customer-nav-head"><a href="/" aria-label="AYOO home"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a><div><small>AYOO CUSTOMER</small><strong id="customerNavTitle">Explore & order</strong></div><button type="button" data-customer-menu-close aria-label="Close navigation">×</button></div>
    <div class="customer-nav-scroll">
      <section class="customer-nav-card" aria-label="Delivery settings"><button type="button" data-customer-nav-action="location"><span>⌖</span><div><small>Deliver to</small><b data-mobile-location>Set your address</b></div><i>›</i></button><button type="button" data-customer-nav-action="time"><span>◷</span><div><small>Delivery time</small><b data-mobile-time>ASAP</b></div><i>›</i></button></section>
      <nav class="customer-nav-links" aria-label="Shopping navigation"><p>SHOP WITH AYOO</p><button type="button" data-customer-nav-fulfillment="delivery"><span>🛵</span><b>Delivery</b><small>Bring it to my address</small></button><button type="button" data-customer-nav-fulfillment="pickup"><span>▣</span><b>Pickup</b><small>Collect from the store</small></button><button type="button" data-customer-nav-service="food"><span>🍴</span><b>Food</b><small>Meals near you</small></button><button type="button" data-customer-nav-service="mart"><span>🛒</span><b>AYOO Mart</b><small>Groceries and essentials</small></button><button type="button" data-customer-nav-service="pharmacy"><span>✚</span><b>Pharmacy</b><small>Health and medicine</small></button><button type="button" data-customer-nav-service="pabili"><span>⚡</span><b>Pabili</b><small>Ask us to buy it</small></button><button type="button" data-customer-nav-action="shops"><span>⌂</span><b>All shops</b><small>Browse nearby vendors</small></button></nav>
    </div>
    <div class="customer-nav-account"><div data-mobile-guest><a href="/customer/login.php">Log in</a><a class="primary" href="/customer/register.php">Create account</a></div><div data-mobile-member hidden><a href="/customer/account.php"><span>My account</span><b data-mobile-customer-name>Account</b></a><a class="primary" href="/customer/account.php#ayoo-pay">AYOO Pay</a></div><a class="customer-nav-partner" href="/partners/">Become an AYOO partner →</a></div>
  </aside>
</div>
<dialog id="fulfillmentDialog" class="fulfillment-dialog"><form id="fulfillmentTimeForm"><div class="fulfillment-dialog-head"><h2>When do you need your order?</h2><button type="button" id="closeFulfillmentDialog" aria-label="Close timing options">×</button></div><p>Choose a target time in the Philippines.</p><label class="fulfillment-option"><input type="radio" name="timing" value="asap" checked><span><b>ASAP</b><small>As soon as the store prepares your order and delivery is available.</small></span></label><label class="fulfillment-option"><input type="radio" name="timing" value="scheduled"><span><b>Schedule for later</b><small>Choose a time between 1 hour and 7 days from now.</small></span></label><label id="scheduledTimeField" hidden>Date & time <small>Philippines time · PHT</small><input id="scheduledTimeInput" type="datetime-local"></label><p id="timingError" role="status"></p><button type="submit" class="header-signup">Save time</button></form></dialog>

<main>
<?php if(!empty($ayooPabiliCatalog)):?><section class="pc-page shell" id="pabiliCatalogRoot" aria-live="polite"><p>Loading Pabili stores…</p></section><?php endif;?>
<?php if(isset($ayooStorePageId)):?><section class="store-page shell" id="storePageRoot" aria-live="polite"><p>Loading store…</p></section><?php endif;?>
  <section class="hero-section">
    <div class="shell hero-layout">
      <div class="hero-copy">
        <div class="eyebrow">FOOD · MART · PHARMACY · PABILI</div>
        <h1>Ano ang kailangan mo? <em>AYOO na.</em></h1>
        <p>Pili ng service. Set location. Order agad.</p>

        <div class="service-launcher" id="services" aria-label="Choose an AYOO service">
          <button class="service-choice food" type="button" data-service="food">
            <span class="service-art"><img src="/uploads/home/home_category_food_icon_20260831_150533_622b16b39e.webp" alt=""></span>
            <span class="service-text"><b>Food</b><small>Meals</small></span>
            <span class="service-arrow">→</span>
          </button>
          <button class="service-choice mart" type="button" data-service="mart">
            <span class="service-art"><img src="/uploads/home/home_category_mart_icon_20260831_150612_5c14ece1cf.webp" alt=""></span>
            <span class="service-text"><b>Mart</b><small>Groceries</small></span>
            <span class="service-arrow">→</span>
          </button>
          <button class="service-choice pharmacy" type="button" data-service="pharmacy">
            <span class="service-art"><img src="/uploads/home/home_category_pharmacy_icon_20260831_150701_fba986d881.webp" alt=""></span>
            <span class="service-text"><b>Pharmacy</b><small>Medicine</small></span>
            <span class="service-arrow">→</span>
          </button>
          <button class="service-choice pabili" type="button" data-service="pabili">
            <span class="service-art"><img src="/uploads/home/home_category_pabili_icon_20260831_150741_a4d3ee635b.webp" alt=""></span>
            <span class="service-text"><b>Pabili</b><small>Ipabili mo</small></span>
            <span class="service-arrow">→</span>
          </button>
        </div>
        <a class="hero-partner-link" href="/partners/">Be Our Partner <span>Explore opportunities →</span></a>
      </div>

      <aside class="hero-side" aria-label="How AYOO works">
        <div class="hero-card">
          <img class="hero-brand-image" src="/admin/assets/ayoo-logo-full.webp" alt="AYOO logo">
          <h2>Order in 3 steps</h2>
          <div class="flow-list">
            <div><span>1</span><b>Pili ng service</b></div>
            <div><span>2</span><b>Set location</b></div>
            <div><span>3</span><b>Order</b></div>
          </div>
          <button class="hero-location-btn" id="heroLocationBtn" type="button"><span>⌖</span><b id="heroLocationText">Set delivery location</b><span>→</span></button>
        </div>
      </aside>
    </div>
  </section>

  <section class="home-discovery" id="homeDiscoverySection" aria-label="Discover AYOO vendors">
    <div class="shell">
      <div class="home-discovery-head">
        <div>
          <span class="section-kicker">DISCOVER AYOO</span>
          <h2>Find what you need nearby</h2>
          <p>Search stores, food, products or cuisines from active AYOO vendors.</p>
        </div>
        <button class="home-location-link" id="homeLocationBtn" type="button">⌖ <span id="homeLocationText">Set delivery location</span></button>
      </div>

      <div class="landing-blocks" id="landingBlocks">
        <section class="landing-block" id="topVendorsBlock">
          <div class="landing-block-head"><div><span>Trusted choices</span><h3>Top Vendors</h3></div><button type="button" data-browse-service="food">Browse Food</button></div>
          <div class="landing-card-row" data-home-block="top-vendors"></div>
        </section>

        <section class="landing-block" id="foodNearYouBlock">
          <div class="landing-block-head"><div><span>Based on your location</span><h3>Food Near You</h3></div><button type="button" data-browse-service="food">See all</button></div>
          <div class="landing-card-row product-row-home" data-home-block="food-near-you"></div>
        </section>

        <section class="landing-block" id="popularItemsBlock">
          <div class="landing-block-head"><div><span>What customers order</span><h3>Popular Items</h3></div><button type="button" data-browse-service="food">See all</button></div>
          <div class="landing-card-row product-row-home" data-home-block="popular-items"></div>
        </section>

        <section class="landing-block split-home-blocks">
          <div class="split-home-column">
            <div class="landing-block-head"><div><span>Fresh on AYOO</span><h3>New Vendors</h3></div></div>
            <div class="landing-card-row compact-home-row" data-home-block="new-vendors"></div>
          </div>
          <div class="split-home-column">
            <div class="landing-block-head"><div><span>Close and relevant</span><h3>Recommended Nearby</h3></div></div>
            <div class="landing-card-row compact-home-row" data-home-block="recommended"></div>
          </div>
        </section>
      </div>
    </div>
  </section>

  <section class="discover-section is-hidden" id="discoverSection" aria-live="polite">
    <div class="shell">
      <div class="discover-head">
        <div>
          <span class="section-kicker" id="discoverKicker">Available near you</span>
          <h2 id="discoverTitle">Choose a store</h2>
          <p id="discoverSubtitle">Available options for your location.</p>
        </div>
        <button class="change-service" id="changeServiceBtn" type="button">Change service</button>
      </div>
      <div id="discoverContent"></div>
    </div>
  </section>

  <section class="home-partners" id="partners"><div class="shell"><div class="home-partners-head"><div><span class="section-kicker">BE OUR PARTNER</span><h2>May lugar ka sa AYOO.</h2><p>Sa bawat biyahe. Sa bawat negosyo. May bagong oportunidad.</p></div><a href="/partners/">Find your opportunity ↗</a></div><div class="home-partner-cards"><a href="/partners/rider.php"><img src="/rider/assets/rider-hero.webp" alt="AYOO delivery rider" loading="lazy"><div><span>RIDE WITH AYOO</span><h3>AYOO Rider</h3><p>Gawing oportunidad ang bawat biyahe.</p><b>Discover Rider benefits →</b></div></a><a href="/partners/merchant.php"><img src="/vendor/assets/ayoo-vendor-login-family.webp" alt="Local business owners" loading="lazy"><div><span>GROW WITH AYOO</span><h3>Food / Mart Merchant</h3><p>Dalhin ang galing ng negosyo mo sa customers online.</p><b>Discover Merchant benefits →</b></div></a></div></div></section>
  <section class="brand-strip">
    <div class="shell brand-strip-inner">
      <span>Food</span><i></i><span>Mart</span><i></i><span>Pharmacy</span><i></i><span>Pabili</span>
    </div>
  </section>
</main>

<footer>
  <div class="shell footer-main">
    <div class="footer-brand">
      <a class="brand footer-logo" href="#top"><img src="/admin/assets/ayoo-logo-full.webp" alt="AYOO"></a>
      <p>Everyday needs, one AYOO.</p>
    </div>
    <div class="footer-links"><b>Partners</b><a href="/partners/">Be Our Partner</a><a href="/vendor/login.php">Vendor Portal</a><a href="/rider/">Rider Portal</a></div>
    <div class="footer-links"><b>Legal</b><a href="/privacy/">Privacy</a><a href="/delete-account/">Delete Account</a></div>
  </div>
  <div class="shell footer-bottom">© <?=htmlspecialchars((string)$year, ENT_QUOTES, 'UTF-8')?> AYOO. All rights reserved.</div>
</footer>

<div class="modal-layer" id="locationModal" aria-hidden="true">
  <div class="modal-scrim" data-close-location></div>
  <section class="location-modal" role="dialog" aria-modal="true" aria-labelledby="locationTitle">
    <button class="modal-close" type="button" data-close-location aria-label="Close">×</button>
    <span class="modal-icon">⌖</span>
    <h2 id="locationTitle">Saan ihahatid?</h2>
    <p>Ilagay ang delivery location para makita ang available stores.</p>
    <label class="address-field">
      <span>Address or landmark</span>
      <div class="address-autocomplete-wrap">
        <input id="addressInput" type="text" autocomplete="off" placeholder="Type your street, barangay or landmark" aria-autocomplete="list" aria-controls="addressSuggestions" aria-expanded="false">
        <div class="address-suggestions" id="addressSuggestions" role="listbox" aria-label="Address suggestions"></div>
      </div>
    </label>

    <div class="delivery-map-shell">
      <div id="deliveryMap" class="delivery-map" aria-label="Choose exact delivery point on OpenStreetMap"></div>
      <div class="delivery-map-guide"><span>⌖</span><div><b>Exact delivery point</b><small>Address suggestions are approximate. Drag the pin or tap the exact pickup/drop-off entrance. Your typed address will not be overwritten.</small></div></div>
    </div>

    <button type="button" class="gps-btn" id="confirmDeliveryPin" style="justify-content:center;margin:8px 0"><b>✓ Confirm this exact map pin</b></button>
    <label class="address-field"><span>House / Unit / Building / Landmark (optional)</span><input id="addressDetailsInput" type="text" maxlength="200" placeholder="e.g. 2nd floor, near gate, green house" autocomplete="off"></label>
    <button class="primary-modal-btn" id="saveAddressBtn" type="button">Use this location <span>→</span></button>
    <div class="location-credit">Address search powered by <a href="https://www.geoapify.com/" target="_blank" rel="noopener noreferrer">Geoapify</a> · Map data © OpenStreetMap contributors</div>
    <div class="or"><span>or</span></div>
    <button class="gps-btn" id="gpsBtn" type="button"><span>⌖</span><div><b>Use current location</b><small>Use phone GPS, then adjust the pin if needed</small></div></button>
    <p class="modal-status" id="locationStatus"></p>
  </section>
</div>

<div class="modal-layer" id="storeModal" aria-hidden="true">
  <div class="modal-scrim" data-close-store></div>
  <section class="store-modal" role="dialog" aria-modal="true" aria-labelledby="storeModalTitle">
    <button class="modal-close" type="button" data-close-store aria-label="Close">×</button>
    <div id="storeModalContent"></div>
  </section>
</div>



<div class="modal-layer cart-layer" id="cartModal" aria-hidden="true">
  <div class="modal-scrim" data-close-cart></div>
  <section class="cart-drawer" role="dialog" aria-modal="true" aria-labelledby="cartTitle">
    <div class="cart-head"><div><span>YOUR ORDER</span><h2 id="cartTitle">Cart</h2></div><button class="modal-close cart-close" type="button" data-close-cart aria-label="Close">×</button></div>
    <div id="cartContent" class="cart-content"></div>
    <div id="cartFooter" class="cart-footer"></div>
  </section>
</div>

<div class="modal-layer" id="checkoutModal" aria-hidden="true">
  <div class="modal-scrim" data-close-checkout></div>
  <section class="checkout-modal" role="dialog" aria-modal="true" aria-labelledby="checkoutTitle">
    <button class="modal-close" type="button" data-close-checkout aria-label="Close">×</button>
    <div id="checkoutContent"></div>
  </section>
</div>

<script>window.AYOO_GOOGLE_MAPS_KEY = <?=json_encode($googleMapsApiKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)?>;window.AYOO_ENVIRONMENT=<?=json_encode($ayooEnvironment)?>;</script>
<script src="/assets/customer-auth.js?v=1" defer></script>
<script src="/assets/registration-draft.js?v=1" defer></script>
<script src="/assets/customer-navigation.js?v=1" defer></script>
<script src="/assets/landing.js?v=browser-checkout-key-20261128" defer></script>
<script src="/assets/universal-shop.js?v=1" defer></script>
<?php if(isset($ayooStorePageId)):?><script src="/store/store.js?v=clean-auto-refresh-20261028" defer></script><?php endif;?>
<?php if(!empty($ayooPabiliCatalog)):?><script src="/assets/pabili-catalog.js?v=clean-topbar-20261028" defer></script><?php endif;?>
</body>
</html>
