<section class="panel service-area-map-panel">
 <div class="panel-head"><div><h2>Select service areas on the map</h2><p>Hover to highlight a city or municipality. Click to enable or disable its service area.</p></div></div>
 <div class="service-map-toolbar"><input class="input" id="serviceMapSearch" type="search" placeholder="Find a city or municipality" aria-label="Find a city or municipality"><button class="btn" type="button" id="serviceMapReset">Philippines</button></div>
 <div id="serviceMapResults" class="service-map-results" hidden></div>
 <div class="service-map-legend"><span><i class="map-enabled"></i> Service area</span><span><i class="map-hovered"></i> Hovered area</span><span id="serviceMapCount"></span></div>
 <div class="service-map-wrap"><div id="serviceAreaMap" aria-label="Interactive Philippine service areas"></div><div id="serviceMapHover" class="service-map-hover">Hover over a city or municipality</div></div>
 <p class="muted">City/municipal boundaries use the 2023 administrative map. Existing saved service boundaries are retained.</p>
 <p id="serviceMapNotice" role="status" aria-live="polite">Loading Philippine boundaries…</p>
</section>
<link rel="stylesheet" href="assets/service-area-map.css?v=1">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.css">
<script>window.AYOO_SERVICE_MAP=<?=json_encode(['csrf'=>$csrf,'canManage'=>adminHasPermission('serviceareas.manage',$admin)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script>
<script src="https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.js" defer></script>
<script src="assets/service-area-map.js?v=maplibre-20261114-loadfix" defer></script>
