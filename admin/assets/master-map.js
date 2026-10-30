(() => {
  'use strict';
  const cfg=window.AYOO_MASTER_MAP||{};
  const $=id=>document.getElementById(id);
  const names={store:'Vendor store',rider_gps:'Rider phone GPS',customer_gps:'Customer phone GPS'};
  const colors={store_online:'#11945c',store_offline:'#8893a4',rider_gps:'#087eea',customer_gps:'#ed478c'};
  // Self-contained vector pins. No external image assets, icon fonts or emoji downloads.
  // Profile/home addresses are deliberately excluded from this map.
  const pinArtwork={
    store_online:'<path d="M14 25 27 14 40 25"/><path d="M18 24v15h18V24"/><path d="M24 39V30h6v9"/>',
    store_offline:'<path d="M14 25 27 14 40 25"/><path d="M18 24v15h18V24"/><path d="M24 39V30h6v9"/>',
    rider_gps:'<circle cx="17" cy="35" r="5"/><circle cx="37" cy="35" r="5"/><path d="m17 35 8-13h7l5 13H26l-5-8h10m3-8h5l-3 5M22 20h9"/>',
    customer_gps:'<circle cx="27" cy="20" r="6"/><path d="M15 39c0-8 5-12 12-12s12 4 12 12"/>'
  };
  const markerIconUrls={};
  function iconUri(type){
    if(markerIconUrls[type])return markerIconUrls[type];
    const badge=type==='rider_gps'||type==='customer_gps'?'G':'';
    const corner=badge?`<rect x="38" y="7" width="15" height="15" rx="5" fill="#13213a" stroke="#fff" stroke-width="2"/><text x="45.5" y="18.5" fill="#fff" text-anchor="middle" font-family="Arial,sans-serif" font-size="10" font-weight="bold">${badge}</text>`:'';
    const svg=`<svg xmlns="http://www.w3.org/2000/svg" width="56" height="74" viewBox="0 0 56 74"><path d="M27 4c13 0 23 10 23 23 0 17-23 42-23 42S4 44 4 27C4 14 14 4 27 4Z" fill="${colors[type]}" stroke="#fff" stroke-width="3" stroke-linejoin="round"/><g stroke="#fff" stroke-width="3.2" fill="none" stroke-linecap="round" stroke-linejoin="round">${pinArtwork[type]}</g>${corner}</svg>`;
    return markerIconUrls[type]='data:image/svg+xml;charset=UTF-8,'+encodeURIComponent(svg);
  }
  // Hide Google-owned place/POI and transit station labels/icons in BOTH modes.
  // Keep roads, street names, barangays/cities and AYOO custom markers visible.
  // clickableIcons:false alone disables POI clicks but does NOT hide their icons.
  const ayooOnlyMapStyles=[
    {featureType:'poi',elementType:'labels',stylers:[{visibility:'off'}]},
    {featureType:'transit.station',elementType:'labels',stylers:[{visibility:'off'}]},
    {featureType:'road',elementType:'labels.icon',stylers:[{visibility:'off'}]}
  ];
  const darkMapStyles=[
    {elementType:'geometry',stylers:[{color:'#152336'}]},
    {elementType:'labels.text.fill',stylers:[{color:'#b5c8df'}]},
    {elementType:'labels.text.stroke',stylers:[{color:'#132033'}]},
    {featureType:'administrative',elementType:'geometry.stroke',stylers:[{color:'#354963'}]},
    {featureType:'landscape',elementType:'geometry',stylers:[{color:'#17283e'}]},
    {featureType:'landscape.man_made',elementType:'geometry',stylers:[{color:'#1f2f44'}]},
    {featureType:'poi',elementType:'geometry',stylers:[{color:'#22354a'}]},
    {featureType:'poi.park',elementType:'geometry',stylers:[{color:'#1b3b3c'}]},
    {featureType:'road',elementType:'geometry',stylers:[{color:'#3b526e'}]},
    {featureType:'road',elementType:'geometry.stroke',stylers:[{color:'#22354d'}]},
    {featureType:'road.highway',elementType:'geometry',stylers:[{color:'#647d9c'}]},
    {featureType:'road.highway',elementType:'geometry.stroke',stylers:[{color:'#30465f'}]},
    {featureType:'transit',elementType:'geometry',stylers:[{color:'#334661'}]},
    {featureType:'water',elementType:'geometry',stylers:[{color:'#0a182c'}]},
    {featureType:'water',elementType:'labels.text.fill',stylers:[{color:'#7194b5'}]}
  ];
  function initialTheme(){try{return localStorage.getItem('ayoo-master-map-theme')==='dark'?'dark':'light';}catch(e){return 'light';}}
  function rememberTheme(value){try{localStorage.setItem('ayoo-master-map-theme',value);}catch(e){/* blocked storage: toggle still works */}}

  const state={map:null,geocoder:null,items:[],markers:new Map(),selected:null,filter:'all',pending:null,placing:false,saving:false,refreshing:false,theme:initialTheme()};
  function key(item){return `${item.type}:${item.id||('u'+item.user_id)}`;}
  function valid(lat,lng){return Number.isFinite(Number(lat)) && Number.isFinite(Number(lng)) && lat!==null && lng!==null && Number(lat)>=-90 && Number(lat)<=90 && Number(lng)>=-180 && Number(lng)<=180;}
  function note(message,error=false){const el=$('notice');el.textContent=message;el.classList.toggle('error',error);}
  function coordsOf(item){return valid(item.latitude,item.longitude)?{lat:Number(item.latitude),lng:Number(item.longitude)}:null;}
  async function callApi(args){
    const isRead=!args;
    const options={credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}};
    if(!isRead){options.method='POST';options.body=new URLSearchParams({csrf:cfg.csrf,...args});}
    const response=await fetch(cfg.api,options);
    let json;
    try{json=await response.json();}catch(e){throw Error('Server did not return JSON. Check your admin login or PHP error log.');}
    if(!response.ok || !json.success)throw Error(json.message||'Request failed.');
    return json;
  }
  function pinType(item){return item.type==='store'?'store_'+(item.online_status==='online'?'online':'offline'):item.type;}
  function pinIcon(item){return {url:iconUri(pinType(item)),scaledSize:new google.maps.Size(46,61),anchor:new google.maps.Point(22,57)};}
  function updateTheme(){
    const dark=state.theme==='dark';
    document.body.classList.toggle('map-theme-dark',dark);
    $('themeToggle').setAttribute('aria-pressed',String(dark));
    $('themeToggleText').textContent=dark?'Light map':'Dark map';
    $('themeToggleIcon').textContent=dark?'☀':'☾';
    $('themeToggle').title=dark?'Switch Google Map to light mode':'Switch Google Map to dark mode';
    if(state.map){
      // Styled basemaps apply to ROADMAP, not satellite imagery.
      state.map.setMapTypeId('roadmap');
      state.map.setOptions({styles:dark?[...darkMapStyles,...ayooOnlyMapStyles]:ayooOnlyMapStyles,backgroundColor:dark?'#0b172c':'#dbe3dc'});
    }
  }
  function renderPinIcons(){
    for(const el of document.querySelectorAll('.legend-icon')){
      const parent=el.closest('[data-pin-type]');if(parent)el.style.backgroundImage=`url("${iconUri(parent.dataset.pinType)}")`;
    }
  }

  function visible(item){
    if(state.filter==='all'||state.filter===item.type)return true;
    if(state.filter==='all_online')return item.type==='store'?item.online_status==='online':(item.type==='rider_gps'||item.type==='customer_gps');
    if(state.filter==='vendor_online')return item.type==='store'&&item.online_status==='online';
    if(state.filter==='vendor_offline')return item.type==='store'&&item.online_status==='offline';
    return false;
  }
  function markerFor(item){
    const position=coordsOf(item);
    if(!position) return;
    const editable=item.type==='store';
    const m=new google.maps.Marker({map:visible(item)?state.map:null,position,draggable:editable,icon:pinIcon(item),title:`${names[item.type]} • ${item.name}`});
    m.addListener('click',()=>select(key(item)));
    if(editable){
      m.addListener('dragstart',()=>select(key(item),false));
      m.addListener('dragend',async event=>{select(key(item),false);await previewPin(event.latLng.lat(),event.latLng.lng());});
    }
    state.markers.set(key(item),m);
  }
  function rebuildMarkers(){
    for(const marker of state.markers.values())marker.setMap(null);
    state.markers.clear();
    for(const item of state.items) markerFor(item);
  }
  function updateVisibility(){for(const item of state.items){const m=state.markers.get(key(item));if(m)m.setMap(visible(item)?state.map:null);}}
  function renderList(){
    const q=$('search').value.trim().toLowerCase();
    const root=$('locations');root.replaceChildren();
    const matching=state.items.filter(item=>visible(item)&&`${item.name} ${item.address} ${item.id} ${item.user_id||''} ${item.online_status||''}`.toLowerCase().includes(q));
    $('listCount').textContent=`${matching.length} records`;
    if(!matching.length){const empty=document.createElement('p');empty.className='empty';empty.textContent='No matching records. Try another search.';root.append(empty);return;}
    const frag=document.createDocumentFragment();
    for(const item of matching){
      const b=document.createElement('button');b.type='button';b.className='place-row'+(key(item)===state.selected?' selected':'');b.setAttribute('role','option');b.setAttribute('aria-selected',key(item)===state.selected?'true':'false');
      const badge=document.createElement('span');badge.className='place-icon '+item.type;badge.style.backgroundImage=`url("${iconUri(pinType(item))}")`;badge.setAttribute('aria-hidden','true');
      const info=document.createElement('span');info.className='place-info';const title=document.createElement('b');title.textContent=item.name;
      const detail=document.createElement('small');detail.textContent=item.address||'No GPS uploaded yet';
      info.append(title,detail);b.append(badge,info);
      if(item.type==='rider_gps'||item.type==='store'){const pill=document.createElement('i');pill.className='mini-status '+(item.online_status||'offline');pill.title=item.type==='store'?(item.online_status==='online'?'Store toggle ON (open for orders)':'Store toggle OFF (closed for orders)'):(item.online_status||'');b.append(pill);}
      b.onclick=()=>{select(key(item));$('side').classList.remove('mobile-open');};frag.append(b);
    }
    root.append(frag);
  }
  function count(){
    const countType=type=>state.items.filter(x=>x.type===type).length;
    $('countAll').textContent=state.items.length;
    $('countAllOnline').textContent=state.items.filter(x=>x.type==='store'?x.online_status==='online':(x.type==='rider_gps'||x.type==='customer_gps')).length;
    $('countVendorOnline').textContent=state.items.filter(x=>x.type==='store'&&x.online_status==='online').length;
    $('countVendorOffline').textContent=state.items.filter(x=>x.type==='store'&&x.online_status==='offline').length;
    $('countRiderGps').textContent=countType('rider_gps');
    $('countCustomerGps').textContent=countType('customer_gps');
  }
  function current(){return state.items.find(x=>key(x)===state.selected)||null;}
  function clearPending(){
    state.placing=false;state.pending=null;
    $('choosePlace').classList.remove('active');$('choosePlace').textContent='⌖ Place pin on map';
    const item=current(); if(item){
      const m=state.markers.get(key(item)),pos=coordsOf(item);
      if(m&&pos)m.setPosition(pos);
      if(m&&!pos){m.setMap(null);state.markers.delete(key(item));}
      $('address').value=item.type==='store'?item.address:'';
      $('latitude').value=pos?pos.lat.toFixed(7):'';$('longitude').value=pos?pos.lng.toFixed(7):'';
      $('savePin').disabled=true;
    }
  }
  function select(id,shouldFocus=true){
    const item=state.items.find(x=>key(x)===id);if(!item)return;
    if(state.selected!==id)clearPending();
    state.selected=id; state.pending=null;state.placing=false;
    $('choosePlace').classList.remove('active');$('choosePlace').textContent='⌖ Place pin on map';
    $('editCard').hidden=false;
    $('entityType').textContent=names[item.type];$('entityName').textContent=item.name;
    $('entityHint').textContent=`Record #${item.id||item.user_id}${item.account_status!=='active'?' · Account '+item.account_status:''}`;
    if(item.type==='store'){
      const storeStatus=item.online_status==='online'?'OPEN / ONLINE STORE':'CLOSED STORE';
      const appStatus=item.app_online?`Vendor app/web active (${item.online_source||'client'})`:'Vendor app/web inactive';
      $('entityHint').textContent+=` · ${storeStatus} · ${appStatus}`;
    }
    const gps=item.type==='rider_gps'||item.type==='customer_gps';
    const customerGps=item.type==='customer_gps';
    $('address').value=gps?'':item.address;$('address').readOnly=gps;$('address').placeholder=gps?'Phone GPS only — profile address is not used on this map.':'Street, barangay, city, Philippines';
    document.querySelector('label[for="address"]').textContent=gps?'Latest phone GPS (profile address excluded)':'Vendor store address (editable)';
    const position=coordsOf(item);
    $('latitude').value=position?position.lat.toFixed(7):'';$('longitude').value=position?position.lng.toFixed(7):'';
    $('savePin').disabled=true;$('savePin').textContent='Save new address';
    $('pinEditActions').hidden=gps;
    if(item.type==='rider_gps'){
      const age=item.gps_age_seconds===null||item.gps_age_seconds===undefined?'unknown':`${item.gps_age_seconds}s ago`;
      $('entityHint').textContent+=` · ${String(item.online_status||'online').toUpperCase()} · GPS ${age}`;
    }
    if(customerGps){
      const age=item.gps_age_seconds===null||item.gps_age_seconds===undefined?'unknown':`${item.gps_age_seconds}s ago`;
      $('entityHint').textContent+=` · GPS ${age}${item.accuracy_meters?` · ±${Math.round(item.accuracy_meters)}m`:''}`;
    }
    if(shouldFocus){if(position){state.map.panTo(position);state.map.setZoom(Math.max(state.map.getZoom(),15));}else note(customerGps?'No phone GPS uploaded for this customer.':'This record has no pin yet. Select it and place the test pin.');}
    renderList();
  }
  function applyItems(items,preferred=null,focus=false){
    const old=preferred||state.selected;
    state.items=items;
    rebuildMarkers();count();
    if(old && state.items.some(x=>key(x)===old))select(old,focus);
    else{state.selected=null;state.pending=null;$('editCard').hidden=true;renderList();}
  }
  async function previewPin(lat,lng){
    const item=current();if(!item)return;
    if(item.type!=='store'){note('Customer and Rider GPS pins are live and read-only.',true);return;}
    state.placing=false;$('choosePlace').classList.remove('active');$('choosePlace').textContent='⌖ Place pin on map';
    state.pending={lat,lng,address:''};
    $('latitude').value=lat.toFixed(7);$('longitude').value=lng.toFixed(7);
    let marker=state.markers.get(key(item));
    if(!marker){marker=new google.maps.Marker({map:state.map,position:{lat,lng},draggable:true,icon:pinIcon(item),title:item.name});
      marker.addListener('click',()=>select(key(item),false));
      marker.addListener('dragend',ev=>{select(key(item),false);previewPin(ev.latLng.lat(),ev.latLng.lng());});
      state.markers.set(key(item),marker);
    }else marker.setPosition({lat,lng});
    $('address').value='';$('savePin').disabled=true;note('Looking up the new street address…');
    const pending=state.pending;
    try{
      const result=await state.geocoder.geocode({location:{lat,lng}});
      if(state.pending!==pending)return;
      const address=result.results?.[0]?.formatted_address||'';
      if(address){$('address').value=address;pending.address=address;note('New address found. Review and click Save.');}
      else note('No address found. Type the correct address manually before saving.',true);
    }catch(e){if(state.pending===pending)note('Reverse geocoding unavailable. Type the correct address manually.',true);}
    $('savePin').disabled=!$('address').value.trim();
  }
  async function save(){
    const item=current();if(!item||state.saving)return;
    const lat=state.pending?.lat??item.latitude,lng=state.pending?.lng??item.longitude;
    const address=$('address').value.trim();
    if(!valid(lat,lng)){note('Select a position on the map first.',true);return;}
    if(item.type!=='store'){note('Live GPS pins cannot be edited from the Admin map.',true);return;}
    if(address.length<6){note('Enter the full correct address first.',true);return;}
    if(!window.confirm(`Confirm changing ${names[item.type]} for ${item.name}?\n\n${address}\n${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)}\n\nThis changes the TEST database immediately.`))return;
    state.saving=true;$('savePin').disabled=true;note('Saving location to TEST database…');
    try{
      const result=await callApi({action:'move',type:item.type,id:item.id,user_id:item.user_id||0,lat:Number(lat).toFixed(7),lng:Number(lng).toFixed(7),address});
      state.pending=null;applyItems(result.items,key(item),false);note('Vendor store address and pin saved.');
    }catch(e){note(e.message,true);$('savePin').disabled=false;}
    finally{state.saving=false;}
  }
  async function refreshData(silent=false){
    if(state.refreshing)return;
    state.refreshing=true;
    try{const result=await callApi();applyItems(result.items);if(!silent)note('Latest store toggles and live phone GPS loaded.');}
    catch(e){if(!silent)note(e.message,true);}
    finally{state.refreshing=false;}
  }
  function controls(){
    $('search').addEventListener('input',renderList);
    $('filters').addEventListener('click',e=>{
      const button=e.target.closest('[data-type]');if(!button)return;
      state.filter=button.dataset.type;
      for(const x of document.querySelectorAll('.filter'))x.classList.toggle('active',x===button);
      renderList();updateVisibility();
    });
    $('savePin').onclick=save;
    $('address').oninput=()=>{$('savePin').disabled=!current()||!valid(state.pending?.lat??current().latitude,state.pending?.lng??current().longitude)||(!state.pending && $('address').value.trim()===current().address);};
    $('closeCard').onclick=()=>{clearPending();state.selected=null;$('editCard').hidden=true;renderList();};
    $('choosePlace').onclick=()=>{
      if(state.placing){clearPending();note('Pin placement cancelled.');return;}
      state.placing=true;$('choosePlace').classList.add('active');$('choosePlace').textContent='Cancel placing';note('Click the desired location on the map.');
    };
    $('refreshData').onclick=()=>refreshData(false);
    $('resetView').onclick=()=>{state.map.setCenter({lat:8.228,lng:124.245});state.map.setZoom(12);};
    $('toggleList').onclick=()=>$('side').classList.toggle('mobile-open');
    $('themeToggle').onclick=()=>{state.theme=state.theme==='dark'?'light':'dark';rememberTheme(state.theme);updateTheme();};
    renderPinIcons();updateTheme();
    setInterval(()=>{if(!state.pending&&!state.saving&&!state.placing)refreshData(true);},10000);
  }
  async function start(){
    controls();
    if(!cfg.key){note('Google Maps API key missing. Configure GOOGLE_MAPS_API_KEY in .env.',true);return;}
    try{
      const mapLib=await google.maps.importLibrary('maps');
      state.map=new mapLib.Map($('map'),{center:{lat:8.228,lng:124.245},zoom:12,streetViewControl:false,fullscreenControl:true,mapTypeControl:false,gestureHandling:'greedy',clickableIcons:false,styles:state.theme==='dark'?[...darkMapStyles,...ayooOnlyMapStyles]:ayooOnlyMapStyles,backgroundColor:state.theme==='dark'?'#0b172c':'#dbe3dc'});
      state.geocoder=new google.maps.Geocoder();
      updateTheme();
      state.map.addListener('click',async event=>{if(state.placing&&current())await previewPin(event.latLng.lat(),event.latLng.lng());});
      const result=await callApi();applyItems(result.items);note('Store colors follow the Open/Closed toggle. Customer and Rider pins are fresh phone GPS only.');
    }catch(e){note('Could not load the map or records: '+e.message,true);}
  }
  window.ayooMasterMapInit=start;
  if(cfg.key){
    const s=document.createElement('script');s.async=true;
    s.src='https://maps.googleapis.com/maps/api/js?key='+encodeURIComponent(cfg.key)+'&loading=async&callback=ayooMasterMapInit';
    s.onerror=()=>note('Google Maps failed to load. Verify the API key, Maps JavaScript API, and allowed domain.',true);
    document.head.append(s);
  }else controls(),note('Google Maps API key is not set in .env.',true);
})();
