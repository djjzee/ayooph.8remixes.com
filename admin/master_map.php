<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';
$actor = requireAdmin();
// Strict master-only and TEST-only: do not rely on adminHasPermission() or legacy admin fallback.
if (!adminRbacReady(adminDb()) || ($actor['admin_level'] ?? '') !== 'master' || !ayooEnvironmentIsTest()) {
    http_response_code(403);
    exit('Master Admin Map Editor is only available to the Master Admin in TEST MODE.');
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Master Map Editor · AYOO</title>
<link rel="stylesheet" href="assets/master-map.css?v=4">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.css">
</head><body>
<div class="editor-shell">
  <aside class="side" id="side">
    <header class="header">
      <a class="back" href="index.php" aria-label="Back to dashboard">←</a>
      <div><strong>AYOO Master Map</strong><small>SUPER ADMIN · TEST ONLY</small></div>
      <span class="test-tag">TEST</span>
    </header>
    <div class="intro"><h1>Live GPS &amp; Vendor Map</h1><p>Online/Closed Store uses the Vendor toggle. Customer and Rider pins use fresh phone GPS only.</p></div>
    <div class="search-wrap"><input id="search" type="search" placeholder="Search store, rider, customer, address…" autocomplete="off"><span>⌕</span></div>
    <div class="filters" id="filters">
      <button type="button" class="filter active" data-type="all">All <b id="countAll">0</b></button>
      <button type="button" class="filter" data-type="all_online">All Online <b id="countAllOnline">0</b></button>
      <button type="button" class="filter" data-type="vendor_online">Online Stores <b id="countVendorOnline">0</b></button>
      <button type="button" class="filter" data-type="vendor_offline">Closed Stores <b id="countVendorOffline">0</b></button>
      <button type="button" class="filter" data-type="rider_gps">Rider GPS <b id="countRiderGps">0</b></button>
      <button type="button" class="filter" data-type="customer_gps">Customer GPS <b id="countCustomerGps">0</b></button>
    </div>
    <div class="list-head"><b>Locations</b><span id="listCount">Loading…</span></div>
    <div class="locations" id="locations" role="listbox" aria-label="Search results"></div>
    <footer class="side-footer"><span class="dot"></span> Changes here do not move existing order delivery snapshots. Keep this page open during simulation.</footer>
  </aside>
  <main class="map-wrap">
    <div id="map" aria-label="Drag-and-drop admin map"></div>
    <div class="map-tools"><button id="themeToggle" type="button" aria-pressed="false" title="Toggle light/dark map"><span id="themeToggleIcon" aria-hidden="true">☾</span> <span id="themeToggleText">Dark map</span></button><button id="resetView" type="button">⌖ Iligan City</button><button id="refreshData" type="button">↻ Refresh</button><button id="toggleList" class="mobile-toggle" type="button">☰ Locations</button></div>
    <div class="map-legend" id="mapLegend" aria-label="Pin types"><div data-pin-type="store_online"><span class="legend-icon"></span><span>Online Store</span></div><div data-pin-type="store_offline"><span class="legend-icon"></span><span>Closed Store</span></div><div data-pin-type="rider_gps"><span class="legend-icon"></span><span>Rider phone GPS</span></div><div data-pin-type="customer_gps"><span class="legend-icon"></span><span>Customer phone GPS</span></div></div>
    <div class="notice" id="notice" role="status">Loading map and address records…</div>
    <section class="edit-card" id="editCard" aria-label="Selected location" hidden>
      <div class="card-top"><div><span class="overline" id="entityType">STORE</span><h2 id="entityName">Select a location</h2><small id="entityHint"></small></div><button id="closeCard" type="button" aria-label="Close">×</button></div>
      <label class="field-label" for="address">Saved address (editable)</label><textarea id="address" rows="2" placeholder="Street, barangay, city, Philippines" maxlength="1000"></textarea>
      <div class="coords"><label>Latitude<input id="latitude" inputmode="decimal" readonly></label><label>Longitude<input id="longitude" inputmode="decimal" readonly></label></div>
      <div class="card-actions" id="pinEditActions"><button type="button" id="choosePlace" class="ghost">⌖ Place pin on map</button><button type="button" id="savePin" class="primary" disabled>Save new address</button></div>
      <p class="save-note">A change is saved only after confirmation. You can undo an unsaved drag by clicking Cancel.</p>
    </section>
  </main>
</div>
<script>window.AYOO_MASTER_MAP={csrf:<?=json_encode(csrfToken(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>,api:'master_map_api.php'};</script>
  <script src="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.js"></script>
  <script src="assets/master-map-free.js?v=1"></script>
</body></html>
