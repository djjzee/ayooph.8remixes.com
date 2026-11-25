(() => {
  const initial = window.AYOO_CC_INITIAL || {};
  const view = window.AYOO_CC_VIEW || 'overview';
  const MAP_STYLES = {
    light: 'https://tiles.openfreemap.org/styles/liberty',
    dark: 'https://tiles.openfreemap.org/styles/dark'
  };
  let map = null;
  let mapLoaded = false;
  let mapMarkers = [];
  let routeEtaMarkers = [];
  let mapFitDone = false;
  let currentMapFilter = 'all';
  let latestRiders = initial.riders || [];
  let latestBookings = initial.bookings || [];
  let latestVendors = initial.vendors || [];
  let latestMapEntities = initial.map_entities || [];

  const esc = (v) => String(v ?? '').replace(/[&<>'"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
  const money = (v) => '₱' + Number(v || 0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
  const statusLabel = (v) => String(v || '').replaceAll('_',' ').replace(/\b\w/g,c=>c.toUpperCase());
  const serviceLabel = (v) => v === 'order' ? 'Food / Store' : (v === 'pabili' ? 'Pabili' : 'Pharmacy');
  const ageLabel = (s) => s == null ? 'No GPS yet' : s < 60 ? `${s}s ago` : s < 3600 ? `${Math.floor(s/60)}m ago` : `${Math.floor(s/3600)}h ago`;
  const statusClass = (s) => ['delivered','online'].includes(s) ? 'success' : ['cancelled','rejected','failed'].includes(s) ? 'danger' : ['pending','accepted','preparing','ready_for_pickup','rider_assigned','ready_for_rider','quoted','submitted','busy','arrived_at_shop','purchased','arrived_at_pharmacy','picked_up','on_the_way'].includes(s) ? 'warning' : 'neutral';
  const bookingHref = (b) => b.service_type === 'order' ? `index.php?section=orders&order=${encodeURIComponent(b.id)}` : `index.php?section=${b.service_type === 'pabili' ? 'pabili' : 'pharmacy'}&q=${encodeURIComponent(b.reference_no)}`;
  const validCoord = (lat,lng) => lat != null && lng != null && String(lat).trim() !== '' && String(lng).trim() !== '' && Number.isFinite(Number(lat)) && Number.isFinite(Number(lng)) && Math.abs(Number(lat)) <= 90 && Math.abs(Number(lng)) <= 180 && !(Number(lat) === 0 && Number(lng) === 0);
  let currentTheme = document.documentElement.dataset.ccTheme === 'dark' ? 'dark' : 'light';

  function updateThemeButton(){
    const button=document.querySelector('[data-cc-theme-toggle]');
    if(!button)return;
    const dark=currentTheme==='dark';
    button.setAttribute('aria-pressed',dark?'true':'false');
    const icon=button.querySelector('span');if(icon)icon.textContent=dark?'☀':'☾';
    const label=button.querySelector('b');if(label)label.textContent=dark?'Light mode':'Night mode';
  }

  function setCommandCenterTheme(theme,persist=true){
    currentTheme=theme==='dark'?'dark':'light';
    document.documentElement.dataset.ccTheme=currentTheme;
    if(persist)try{localStorage.setItem('ayoo_cc_theme',currentTheme);}catch(_e){}
    updateThemeButton();
    if(map&&mapLoaded){
      setMapState('loading',currentTheme==='dark'?'Turning on night map':'Turning on light map','Refreshing the live route map…');
      try{map.setStyle(MAP_STYLES[currentTheme]);}catch(_e){setMapState('error','Map theme could not change','Refresh the page to restore the live map.',true);}
    }
  }

  // The service-city center sets the initial view; it does not hide live users in other cities.
  const serviceCenter = {
    lat: Number(initial.mapCenter?.lat || 8.2280),
    lng: Number(initial.mapCenter?.lng || 124.2452)
  };


  function distanceKm(lat1,lng1,lat2,lng2){
    const toRad = d => Number(d) * Math.PI / 180;
    const aLat=toRad(lat1), bLat=toRad(lat2);
    const dLat=toRad(Number(lat2)-Number(lat1));
    const dLng=toRad(Number(lng2)-Number(lng1));
    const a=Math.sin(dLat/2)**2 + Math.cos(aLat)*Math.cos(bLat)*Math.sin(dLng/2)**2;
    return 6371 * 2 * Math.atan2(Math.sqrt(a),Math.sqrt(1-a));
  }

  // Show every valid live account pin, including users in another AYOO city.
  const validOperationCoord = (lat,lng) => validCoord(lat,lng);

  function resetMapToServiceArea(){
    if(!map) return;
    try{
      map.easeTo({center:[serviceCenter.lng,serviceCenter.lat],zoom:12,duration:350});
    }catch(_e){}
  }

  function updateSummary(summary){
    Object.entries(summary || {}).forEach(([k,v]) => {
      document.querySelectorAll(`[data-summary="${String(k).replace(/"/g,'\\"')}"]`).forEach(el => el.textContent = Number(v||0).toLocaleString());
      document.querySelectorAll(`[data-money-summary="${String(k).replace(/"/g,'\\"')}"]`).forEach(el => el.textContent = money(v));
    });
  }

  function mapOverlay(){
    const el = document.getElementById('cc-map');
    if(!el) return null;
    let overlay = el.querySelector('.cc-map-loading');
    if(!overlay){
      overlay = document.createElement('div');
      overlay.className = 'cc-map-loading';
      el.appendChild(overlay);
    }
    return overlay;
  }

  function setMapState(type, title, detail, retry=false){
    const overlay = mapOverlay();
    if(!overlay) return;
    if(type === 'hidden'){
      overlay.classList.add('is-hidden');
      setTimeout(() => {
        if(overlay.classList.contains('is-hidden')) overlay.style.display='none';
      },220);
      return;
    }
    overlay.style.display='flex';
    overlay.classList.remove('is-hidden');
    const spinner = type === 'loading' ? '<div class="cc-map-spinner"></div>' : '';
    const button = retry ? '<button type="button" data-map-retry>Retry map</button>' : '';
    overlay.innerHTML = `<div class="cc-map-state">${spinner}<b>${esc(title)}</b><span>${esc(detail)}</span>${button}</div>`;
    const btn = overlay.querySelector('[data-map-retry]');
    if(btn) btn.addEventListener('click', () => window.location.reload());
  }

  function popupHtml(kind, item){
    if(kind === 'store'){
      if(item.pabili_partner_id&&!item.organizer_brand)return `<div class="cc-popup"><b>${esc(item.name)}</b><span>Pabili Partner · ${esc(statusLabel(item.account_status))}</span><small>${esc(item.address)}</small><small>Seller-selected pickup pin · Ordering not enabled</small><a href="pabili_partners.php?id=${encodeURIComponent(item.pabili_partner_id)}">Review partner →</a></div>`;
      if(item.organizer_brand)return `<div class="cc-popup"><b>${esc(item.name)}</b><span>${esc(item.operating_label||'Hours not set')}</span><small>${esc(item.organizer_status)} · ${esc(item.organizer_model)}</small><small>${esc(item.address||'')}</small><small>${item.pin_verified?'Verified pickup entrance':'Pickup pin needs verification'}</small><a href="store_organizer.php?brand=${encodeURIComponent(item.organizer_brand)}&amp;tab=branches&amp;branch=${encodeURIComponent(item.branch_key)}">Manage branch →</a>${item.pabili_partner_id?`<a href="pabili_partners.php?id=${encodeURIComponent(item.pabili_partner_id)}">Review partner →</a>`:''}</div>`;
      if(item.branch_key){const state=item.operating_label||'Hours not set';const readiness=item.directory_status==='For verification'?'Pabili setup incomplete':item.ordering_status==='enabled'?'AYOO ordering enabled':'Ordering unavailable on AYOO';return `<div class="cc-popup"><b>${esc(item.name)}</b><span>${esc(state)} · Philippine time</span><small>${esc(readiness)}</small><small>${esc(item.address||'')}</small>${item.directory_status==='For verification'?'<small>Research pin — confirm exact pickup entrance</small>':''}<a href="${item.catalog_source==='pabili'?'pabili_stores.php':'vendor_brand.php'}?branch=${encodeURIComponent(item.branch_key)}">Manage branch →</a></div>`;}
      const isOpen=item.online_status === 'online';
      const app=item.app_online ? 'Vendor app/web active' : 'Vendor app/web inactive';
      return `<div class="cc-popup"><b>${esc(item.name)}</b><span>${isOpen?'Online Store (toggle ON)':'Closed Store (toggle OFF)'}</span><small>${esc(item.address||'Store address not set')}</small><small>${esc(app)} · Stored address pin</small><a href="index.php?section=vendors&q=${encodeURIComponent(item.name||'')}">Open vendor →</a></div>`;
    }
    if(kind === 'customer_gps'){
      return `<div class="cc-popup"><b>${esc(item.name)}</b><span>Customer Online · Live phone GPS${item.has_active_booking?' · Active booking':''}</span><small>${esc(ageLabel(item.gps_age_seconds))} · ${item.accuracy_meters==null?'Accuracy unknown':'±'+Math.round(item.accuracy_meters)+'m'}</small><small>Not a profile or delivery address</small></div>`;
    }
    if(kind === 'rider_gps'){
      return `<div class="cc-popup"><b>${esc(item.name)}</b><span>Rider ${esc(statusLabel(item.online_status))} · Live phone GPS</span><small>GPS ${esc(ageLabel(item.gps_age_seconds))}</small><a href="command_center.php?view=riders&rider_id=${encodeURIComponent(item.id)}">View rider activity →</a></div>`;
    }
    const gps=`${Number(item.delivery_latitude).toFixed(6)}, ${Number(item.delivery_longitude).toFixed(6)}`;
    return `<div class="cc-popup"><b>${esc(item.customer_name||'Customer order')}</b><span>${item.customer_gps_live?'Live customer phone GPS':'Customer GPS captured at checkout'}</span><small>${esc(item.reference_no)} · ${esc(serviceLabel(item.service_type))}</small><small>GPS: ${esc(gps)}</small><small>${esc(item.delivery_address||'Delivery address label')}</small><small>${esc(item.rider_name||'Waiting for rider')} · ${esc(statusLabel(item.status))}</small><a href="${bookingHref(item)}">Open booking →</a></div>`;
  }

  // Compact account markers; store artwork comes from the Vendor portal logo.
  // Differentiate open vs closed stores without relying on a color dot alone.
  const mapSymbols={
    store_online:'<path d="M5 14 14 6 23 14M8 13v13h12V13M12 26v-8h4v8"/>',
    store_offline:'<path d="M5 14 14 6 23 14M8 13v13h12V13M12 26v-8h4v8"/>',
    rider_gps:'<circle cx="7" cy="23" r="3.5"/><circle cx="22" cy="23" r="3.5"/><path d="m7 23 6-10h5l4 10H12l-3-6h8m3-7h4l-2 4"/>',
    customer_gps:'<circle cx="14" cy="9" r="4"/><path d="M5 25c0-6 3-10 9-10s9 4 9 10"/>',
    customer_order:'<circle cx="14" cy="9" r="4"/><path d="M5 25c0-6 3-10 9-10s9 4 9 10"/>'
  };
  function markerIcon(type){
    return `<svg viewBox="0 0 28 31" width="23" height="25" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">${mapSymbols[type]||mapSymbols.customer_order}</svg>`;
  }

  function addOpsMarker(type, lat, lng, label, popup, data){
    if(!map || !window.maplibregl || !validOperationCoord(lat,lng)) return;
    const el = document.createElement('button');
    el.type = 'button';
    el.className = `cc-ops-marker ${type}`;
    el.setAttribute('aria-label', label);
    el.title = label;
    if(type==='store_online'||type==='store_offline'){
      const fallback=document.createElement('span');
      fallback.className='cc-store-initial';
      fallback.textContent=String(data.name||'V').trim().charAt(0).toUpperCase()||'V';
      el.appendChild(fallback);
      try{
        const logo=new URL(data.logo_url||'',window.location.origin);
        // Partner logos are served by the token-based public image endpoint, not /uploads/.
        const partnerLogo=Boolean(data.pabili_partner_id)&&logo.pathname==='/pabili/partner/media.php'&&/^\?id=[a-f0-9]{48}$/.test(logo.search);
        if(data.logo_url&&logo.origin===window.location.origin&&(logo.pathname.startsWith('/uploads/')||partnerLogo)){
          const image=document.createElement('img');image.alt='';image.decoding='async';
          image.addEventListener('load',()=>{fallback.hidden=true;},{once:true});
          image.addEventListener('error',()=>{fallback.hidden=false;image.remove();},{once:true});
          image.src=logo.href;el.appendChild(image);
        }
      }catch(_e){}
    }else{
      el.innerHTML = markerIcon(type);
      if(type==='customer_order'||type==='customer_gps'&&data.has_active_booking)el.classList.add('has-active-order');
    }
    const pop = new maplibregl.Popup({offset:17,closeButton:true,maxWidth:'290px'}).setHTML(popup);
    const marker = new maplibregl.Marker({element:el,anchor:'center'}).setLngLat([Number(lng),Number(lat)]).setPopup(pop).addTo(map);
    mapMarkers.push({type,marker,el,data});
  }

  function clearMapMarkers(){
    mapMarkers.forEach(x => { try{x.marker.remove();}catch(_e){} });
    mapMarkers = [];
  }

  function onlineMapType(type,data){return (type==='store_online'&&data?.online_status==='online')||type==='rider_gps'||type==='customer_gps';}
  const organizerFilters = () => [...document.querySelectorAll('[data-organizer-filter]')];
  const organizerFilterActive = () => organizerFilters().some(el => el.value !== '');
  function matchesOrganizerFilter(data) {
    const fields = {store_type:'organizer_store_type',brand:'organizer_brand',branch:'branch_key',status:'organizer_status',model:'organizer_model'};
    return organizerFilters().every(el => !el.value || String(data?.[fields[el.dataset.organizerFilter]] || '') === el.value);
  }
  function populateOrganizerFilters() {
    const data = mapMarkers.map(marker => marker.data).filter(row => row?.organizer_brand);
    const selectedBrand = document.querySelector('[data-organizer-filter="brand"]')?.value || '';
    const specs = {store_type:['organizer_store_type','organizer_store_type_name','All types'],brand:['organizer_brand','brand_name','All brands'],branch:['branch_key','branch_name','All branches']};
    organizerFilters().forEach(el => {
      const spec = specs[el.dataset.organizerFilter]; if (!spec) return;
      const selected = el.value, values = new Map();
      data.filter(row => el.dataset.organizerFilter !== 'branch' || !selectedBrand || row.organizer_brand === selectedBrand).forEach(row => values.set(String(row[spec[0]]), row[spec[1]]));
      el.replaceChildren(new Option(spec[2], ''));
      [...values].sort((a,b) => String(a[1]).localeCompare(String(b[1]))).forEach(([value,label]) => el.add(new Option(label,value)));
      if (values.has(selected)) el.value = selected;
    });
  }
  organizerFilters().forEach(el => el.addEventListener('change', () => { populateOrganizerFilters(); applyMapFilter(true); }));

  function applyMapFilter(fit=false){
    mapMarkers.forEach(x => {
      const visible = matchesOrganizerFilter(x.data) && (currentMapFilter === 'all' || x.type === currentMapFilter || (currentMapFilter === 'customer_order' && x.type === 'customer_gps' && x.data.has_active_booking) ||
        (currentMapFilter === 'all_online' && onlineMapType(x.type,x.data)));
      x.el.style.display = visible ? '' : 'none';
    });
    const routesVisible=!organizerFilterActive() && ['all','all_online','rider_gps','customer_order'].includes(currentMapFilter);
    ['cc-live-route-shadow','cc-live-route-line'].forEach(id=>{
      if(map&&map.getLayer(id))map.setLayoutProperty(id,'visibility',routesVisible?'visible':'none');
    });
    routeEtaMarkers.forEach(x=>{x.el.style.display=routesVisible?'':'none';});
    document.querySelectorAll('[data-map-filter]').forEach(btn => btn.classList.toggle('active',(btn.dataset.mapFilter||'all')===currentMapFilter));
    if(fit) fitVisibleMarkers();
  }
  function updateMapCounts(){
    populateOrganizerFilters();
    const byType=(type)=>mapMarkers.filter(x=>x.type===type).length;
    const counts={
      'cc-count-all':mapMarkers.length,
      'cc-count-online':mapMarkers.filter(x=>onlineMapType(x.type,x.data)).length,
      'cc-count-open':byType('store_online'),
      'cc-count-closed':byType('store_offline'),
      'cc-count-rider':byType('rider_gps'),
      'cc-count-customer':byType('customer_gps'),
      'cc-count-order':mapMarkers.filter(x=>x.type==='customer_order'||x.type==='customer_gps'&&x.data.has_active_booking).length
    };
    Object.entries(counts).forEach(([id,n])=>{const el=document.getElementById(id);if(el)el.textContent=String(n);});
  }

  function fitVisibleMarkers(){
    if(!map || !window.maplibregl) return;
    const visible = mapMarkers.filter(x => x.el.style.display !== 'none');
    if(!visible.length){ resetMapToServiceArea(); return; }
    const bounds = new maplibregl.LngLatBounds();
    visible.forEach(x => bounds.extend(x.marker.getLngLat()));
    if(!bounds.isEmpty()) map.fitBounds(bounds,{padding:48,maxZoom:14,duration:450});
  }

  function routePhase(booking){
    const status=String(booking.status||'');
    if(booking.service_type==='order'){
      if(['picked_up','on_the_way'].includes(status))return 'dropoff';
      if(status==='rider_assigned')return 'pickup';
    }
    if(booking.service_type==='pabili'){
      if(['purchased','on_the_way'].includes(status))return 'dropoff';
      if(['rider_assigned','arrived_at_shop'].includes(status))return 'pickup';
    }
    if(booking.service_type==='pharmacy'){
      if(['picked_up','on_the_way'].includes(status))return 'dropoff';
      if(['rider_assigned','arrived_at_pharmacy'].includes(status))return 'pickup';
    }
    return null;
  }

  // This Command Center shows operational GPS links, not navigation-grade road routes.
  // Never request Google Routes (or any third-party routing API) from map refreshes.
  // Road routing can be added when a self-hosted Valhalla service is available.
  function activeRouteData(){
    const routes=[];
    (latestRiders||[]).forEach(rider=>{
      const job=rider.active_job;
      if(!job||!validOperationCoord(rider.current_latitude,rider.current_longitude))return;
      const booking=(latestBookings||[]).find(b=>Number(b.id)===Number(job.id)&&String(b.service_type)===String(job.service_type));
      if(!booking)return;
      const phase=routePhase(booking);if(!phase)return;
      const targetLat=phase==='pickup'?booking.pickup_latitude:booking.delivery_latitude;
      const targetLng=phase==='pickup'?booking.pickup_longitude:booking.delivery_longitude;
      if(!validOperationCoord(targetLat,targetLng))return;
      const coordinates=[
        [Number(rider.current_longitude),Number(rider.current_latitude)],
        [Number(targetLng),Number(targetLat)]
      ];
      const km=distanceKm(rider.current_latitude,rider.current_longitude,targetLat,targetLng);
      routes.push({rider,booking,phase,km,coordinates,color:phase==='pickup'?'#f02f91':'#7928ca'});
    });
    return routes;
  }

  function clearRouteEtaMarkers(){
    routeEtaMarkers.forEach(x=>{try{x.marker.remove();}catch(_e){}});
    routeEtaMarkers=[];
  }

  function renderLiveRoutes(){
    if(!map||!mapLoaded)return;
    const routes=activeRouteData();
    const geojson={type:'FeatureCollection',features:routes.map(route=>({
      type:'Feature',properties:{color:route.color,phase:route.phase,reference:route.booking.reference_no},
      geometry:{type:'LineString',coordinates:route.coordinates}
    }))};
    const source=map.getSource('cc-live-routes');
    if(source)source.setData(geojson);
    else{
      map.addSource('cc-live-routes',{type:'geojson',data:geojson});
      map.addLayer({id:'cc-live-route-shadow',type:'line',source:'cc-live-routes',layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':['get','color'],'line-width':5,'line-opacity':.16}});
      map.addLayer({id:'cc-live-route-line',type:'line',source:'cc-live-routes',layout:{'line-cap':'butt','line-join':'round'},paint:{'line-color':['get','color'],'line-width':2.25,'line-opacity':.94,'line-dasharray':[3,2]}});
    }
    clearRouteEtaMarkers();
    routes.forEach(route=>{
      const midpoint=[(route.coordinates[0][0]+route.coordinates[1][0])/2,(route.coordinates[0][1]+route.coordinates[1][1])/2];
      const el=document.createElement('button');
      el.type='button';
      el.className=`cc-route-eta ${route.phase}`;
      el.innerHTML=`<b>${route.km.toFixed(1)} km</b><small>straight line</small>`;
      el.title=`${route.booking.reference_no} · GPS direct distance; not road distance or ETA`;
      const popup=new maplibregl.Popup({offset:13,closeButton:true,maxWidth:'270px'}).setHTML(`<div class="cc-popup"><b>${esc(route.booking.reference_no)}</b><span>${esc(route.rider.name)} → ${route.phase==='pickup'?esc(route.booking.merchant_name||'Pickup'):esc(route.booking.customer_name||'Customer')}</span><small>${route.km.toFixed(1)} km straight-line GPS link (not road route/ETA)</small><small>${esc(statusLabel(route.booking.status))} · GPS ${esc(ageLabel(route.rider.location_age_seconds))}</small><a href="${bookingHref(route.booking)}">Open booking →</a></div>`);
      const marker=new maplibregl.Marker({element:el,anchor:'center'}).setLngLat(midpoint).setPopup(popup).addTo(map);
      routeEtaMarkers.push({marker,el,route});
    });
    const count=document.getElementById('cc-live-route-count');
    if(count)count.textContent=String(routes.length);
    applyMapFilter(false);
  }

  function renderOperationsMap(){
    if(!map || !mapLoaded) return;
    clearMapMarkers();

    // Shared with Master Map, including exact store-toggle status and fresh phone GPS.
    latestMapEntities.forEach(item => {
      if(!validOperationCoord(item.latitude,item.longitude)) return;
      if(item.type==='store'){
        const physicallyOpen=typeof item.operating_is_open==='boolean'?item.operating_is_open:item.online_status==='online';
        const type=physicallyOpen?'store_online':'store_offline';
        addOpsMarker(type,item.latitude,item.longitude,
          `${item.operating_label||(item.online_status==='online'?'Online':'Closed')} Store: ${item.name}`,popupHtml('store',item),item);
      }else if(item.type==='customer_gps'){
        addOpsMarker('customer_gps',item.latitude,item.longitude,`Customer Online GPS: ${item.name}`,popupHtml('customer_gps',item),item);
      }else if(item.type==='rider_gps'){
        addOpsMarker('rider_gps',item.latitude,item.longitude,`Rider Online GPS: ${item.name}`,popupHtml('rider_gps',item),item);
      }
    });

    // Avoid a duplicate pin when a live customer already represents this booking.
    const liveCustomerIds=new Set(latestMapEntities.filter(x=>x.type==='customer_gps'&&validOperationCoord(x.latitude,x.longitude)).map(x=>Number(x.user_id||x.id)));
    latestBookings.forEach(b => {
      if(b.customer_gps_live&&liveCustomerIds.has(Number(b.customer_id)))return;
      if(!validOperationCoord(b.delivery_latitude,b.delivery_longitude)) return;
      addOpsMarker('customer_order',b.delivery_latitude,b.delivery_longitude,`Active booking: ${b.reference_no}`,popupHtml('customer_order',b),b);
    });

    updateMapCounts();
    applyMapFilter(false);
    const storeCount=document.getElementById('cc-store-count');
    if(storeCount) storeCount.textContent=mapMarkers.filter(x=>x.type==='store_online'||x.type==='store_offline').length.toLocaleString();
    const orderCount=document.getElementById('cc-order-map-count');
    if(orderCount) orderCount.textContent=mapMarkers.filter(x=>x.type==='customer_order'||x.type==='customer_gps'&&x.data.has_active_booking).length.toLocaleString();
    renderLiveRoutes();
    if(!mapFitDone && mapMarkers.length){mapFitDone=true;fitVisibleMarkers();}
  }

  function initMap(){
    const el=document.getElementById('cc-map');
    if(!el) return;
    if(!window.maplibregl){
      setMapState('error','Map library did not load','MapLibre could not load from the map library CDN. Rider/order data is still available. Refresh to retry.',true);
      return;
    }
    if(typeof maplibregl.supported === 'function' && !maplibregl.supported()){
      setMapState('error','WebGL is unavailable','This browser/device cannot render the operations map. Try an updated Chrome, Edge or Firefox browser.',false);
      return;
    }
    const lat=Number(el.dataset.centerLat || serviceCenter.lat);
    const lng=Number(el.dataset.centerLng || serviceCenter.lng);
    setMapState('loading','Loading AYOO operations map','OpenFreeMap is loading stores, live customer/rider GPS and active orders…');
    try{
      map = new maplibregl.Map({
        container:el,
        style:MAP_STYLES[currentTheme],
        center:[lng,lat],
        zoom:12,
        minZoom:3,
        maxZoom:19,
        attributionControl:true,
        cooperativeGestures:false
      });
      map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
      let loadTimer=setTimeout(()=>{
        if(!mapLoaded) setMapState('error','Map service did not respond','OpenFreeMap did not finish loading. No API key is required; this is usually a network/hosting connection issue.',true);
      },10000);
      map.on('load',()=>{
        mapLoaded=true;
        clearTimeout(loadTimer);
        setMapState('hidden');
        renderOperationsMap();
        try{map.resize();}catch(_e){}
      });
      map.on('style.load',()=>{
        if(!mapLoaded)return;
        setMapState('hidden');
        renderOperationsMap();
      });
      map.on('error',(e)=>{
        if(mapLoaded) return;
        const msg=String(e?.error?.message||'');
        if(/401|403|api key|unauthorized/i.test(msg)){
          clearTimeout(loadTimer);
          setMapState('error','Map access error','The current OpenFreeMap setup does not use an API key. Refresh after confirming the server/browser can access tiles.openfreemap.org.',true);
        }
      });
      [80,250,600,1200].forEach(ms=>setTimeout(()=>{try{map.resize();}catch(_e){}},ms));
      if(window.ResizeObserver){
        const ro=new ResizeObserver(()=>{try{map.resize();}catch(_e){}});
        ro.observe(el);
      }
    }catch(_e){
      setMapState('error','Map initialization failed','The map renderer could not start in this browser. Refresh to retry.',true);
    }
  }

  function renderRiderList(riders){
    const list=document.getElementById('cc-rider-list');
    const count=document.getElementById('cc-rider-count');
    if(count)count.textContent=String((riders||[]).length);
    if(!list)return;
    list.innerHTML=(riders||[]).map(r=>{const cls=r.location_stale?'stale':r.online_status;const job=r.active_job,q=r.queued_job;return `<div class="cc-live-rider"><span class="cc-status-dot ${esc(cls)}"></span><div><b>${esc(r.name)}</b><small>${esc(r.dispatch_status||statusLabel(r.online_status))} · ${esc(ageLabel(r.location_age_seconds))}</small>${job?`<em>${esc(job.reference_no)} · ${esc(statusLabel(job.status))}</em>`:''}${q?`<em>Next: ${esc(q.reference_no)} · Queued</em>`:''}</div></div>`}).join('') || '<div class="empty mini">No online riders.</div>';
  }

  function renderAlerts(alerts){
    const root=document.getElementById('cc-alerts');if(!root)return;
    root.innerHTML=(alerts||[]).map(a=>`<a class="cc-alert ${esc(a.level)}" href="command_center.php?view=${encodeURIComponent(a.target)}"><i></i><div><b>${esc(a.title)}</b><span>${esc(a.detail)}</span></div><em>→</em></a>`).join('');
  }

  function renderBookings(bookings){
    const body=document.getElementById('cc-booking-body');if(!body)return;
    const rows=(view==='overview'?(bookings||[]).slice(0,12):(bookings||[]));
    body.innerHTML=rows.map(b=> view==='bookings'
      ? `<tr data-service="${esc(b.service_type)}" data-unassigned="${b.rider_id?'0':'1'}"><td><b>${esc(b.reference_no)}</b><small>${esc(serviceLabel(b.service_type))}</small></td><td>${esc(new Date(String(b.created_at).replace(' ','T')).toLocaleString([], {month:'short',day:'2-digit',hour:'2-digit',minute:'2-digit'}))}</td><td>${esc(b.customer_name)}</td><td>${esc(b.merchant_name||'—')}</td><td>${esc(b.rider_name||'Waiting for rider')}</td><td><span class="cc-truncate">GPS: ${Number(b.delivery_latitude).toFixed(6)}, ${Number(b.delivery_longitude).toFixed(6)}</span><small>${esc(b.delivery_address)}</small></td><td><b>${money(b.total)}</b><small>${esc(String(b.payment_method||'').toUpperCase())}</small></td><td><span class="badge ${statusClass(b.status)}">${esc(statusLabel(b.status))}</span></td><td><a class="row-link" href="${bookingHref(b)}">Open</a></td></tr>`
      : `<tr><td><b>${esc(b.reference_no)}</b><small>${esc(serviceLabel(b.service_type))}</small></td><td>${esc(b.customer_name)}</td><td>${esc(b.merchant_name||'—')}</td><td>${esc(b.rider_name||'Waiting for rider')}</td><td><b>${money(b.total)}</b><small>${esc(String(b.payment_method||'').toUpperCase())}</small></td><td><span class="badge ${statusClass(b.status)}">${esc(statusLabel(b.status))}</span></td><td>${esc(new Date(String(b.updated_at).replace(' ','T')).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}))}</td><td><a class="row-link" href="${bookingHref(b)}">Open</a></td></tr>`).join('');
    applyBookingFilter();
  }

  let currentFilter='all';
  function applyBookingFilter(){
    document.querySelectorAll('#cc-booking-body tr').forEach(row=>{let ok=currentFilter==='all'||(currentFilter==='unassigned'&&row.dataset.unassigned==='1')||row.dataset.service===currentFilter;row.style.display=ok?'':'none';});
  }

  document.querySelectorAll('[data-booking-filter]').forEach(btn=>btn.addEventListener('click',()=>{
    currentFilter=btn.dataset.bookingFilter||'all';
    document.querySelectorAll('[data-booking-filter]').forEach(x=>x.classList.toggle('active',x===btn));
    applyBookingFilter();
  }));

  document.querySelectorAll('[data-map-filter]').forEach(btn=>btn.addEventListener('click',()=>{
    currentMapFilter=btn.dataset.mapFilter||'all';
    applyMapFilter(true);
  }));

  const themeToggle=document.querySelector('[data-cc-theme-toggle]');
  if(themeToggle)themeToggle.addEventListener('click',()=>setCommandCenterTheme(currentTheme==='dark'?'light':'dark'));
  updateThemeButton();

  let refreshPending=false;
  async function refresh(){
    if(refreshPending)return;
    refreshPending=true;
    try{
      const res=await fetch('command_center_feed.php'+(document.getElementById('cc-map')?'?map=1':''),{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});
      if(!res.ok)return;
      const data=await res.json();if(!data.ok)return;
      latestRiders=data.riders||[];
      latestBookings=data.bookings||[];
      latestVendors=data.vendors||latestVendors;
      document.querySelectorAll('.cc-performance-table.vendor tbody tr').forEach(row=>{
        const name=(row.querySelector('td')||{}).textContent||'';
        const vendor=latestVendors.find(item=>name.indexOf(String(item.business_name||''))===0);
        const status=row.querySelector('td:nth-child(2) .badge');
        if(!vendor||!status)return;
        const open=Boolean(vendor.is_open);status.textContent=open?'Open':'Closed';
        status.classList.toggle('success',open);status.classList.toggle('neutral',!open);
      });
      if(Array.isArray(data.map_entities)) latestMapEntities=data.map_entities;
      updateSummary(data.summary);
      renderAlerts(data.alerts);
      renderBookings(latestBookings);
      renderRiderList(latestRiders);
      renderOperationsMap();
      const stamp=document.getElementById('cc-last-refresh');if(stamp)stamp.textContent=new Date().toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'});
    }catch(_e){}finally{refreshPending=false;}
  }

  if(document.getElementById('cc-map')) initMap();
  if(view==='map')renderRiderList(latestRiders);
  setInterval(refresh,5000);
})();
