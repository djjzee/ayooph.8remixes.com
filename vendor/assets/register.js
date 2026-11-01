/* AYOO Vendor registration: Google-free MapLibre / OpenFreeMap + Geoapify proxy.
 * Coordinates only become an approved store pin after a deliberate map action
 * AND the existing Vendor service-city API approves them.
 */
(() => {
  'use strict';
  const cfg=window.AYOO_VENDOR_APPLICATION||{}, $=s=>document.querySelector(s);
  const form=$('#vendorApplication'), address=form.elements.address;
  const draft=AyooRegistrationDraft.open('vendor',cfg.environment);
  draft.attach(form);
  let map=null,marker=null,pin=null,pinVersion=0,searchVersion=0,searchTimer=0;
  let candidate=null,hasPickedLocation=false,suggestions=[];
  const list=$('#vendorAddressSuggestions'),noticeEl=$('#applicationNotice'),pinStatus=$('#pinStatus');
  const valid=(lat,lng)=>Number.isFinite(Number(lat))&&Number.isFinite(Number(lng))&&lat>=4&&lat<=22&&lng>=116&&lng<=127;
  const notice=(message,error=false)=>{
    noticeEl.textContent=message;noticeEl.classList.toggle('error',error);noticeEl.hidden=!message;
  };
  const say=(message)=>{pinStatus.textContent=message;};
  const clearSuggestions=()=>{suggestions=[];list.replaceChildren();list.classList.remove('show');};
  function invalidatePin(){
    ++pinVersion;pin=null;draft.set('pin',null);notice('');
  }
  async function lookup(mode,values){
    const url=new URL('../api/v1/location/address_lookup.php',location.href);
    url.searchParams.set('mode',mode);
    Object.entries(values).forEach(([key,value])=>{if(value!==undefined&&value!==null)url.searchParams.set(key,String(value));});
    const response=await fetch(url,{cache:'no-store',credentials:'same-origin',headers:{Accept:'application/json'}});
    const data=await response.json().catch(()=>({}));
    if(!response.ok||!data.ok)throw Error(data.message||'Address search is temporarily unavailable. You can still choose the map pin.');
    return Array.isArray(data.results)?data.results:[];
  }
  async function area(lat,lng){
    const url='../api/v1/service-areas.php?role=vendor&lat='+encodeURIComponent(lat)+'&lng='+encodeURIComponent(lng);
    const response=await fetch(url,{cache:'no-store',credentials:'same-origin',headers:{'X-AYOO-Environment':cfg.environment}});
    const json=await response.json();
    if(!response.ok||!json.success)throw Error(json.message||'Unable to check Vendor service city.');
    return json.data;
  }
  function moveCandidate(lat,lng,zoom=17){
    if(!valid(lat,lng))throw Error('Choose a location inside the Philippines.');
    candidate={lat:Number(lat),lng:Number(lng)};
    hasPickedLocation=true;
    if(!map)return;
    if(!marker)marker=new maplibregl.Marker({draggable:true,color:'#ce247d'}).setLngLat([candidate.lng,candidate.lat]).addTo(map);
    else marker.setLngLat([candidate.lng,candidate.lat]);
    map.easeTo({center:[candidate.lng,candidate.lat],zoom,duration:280});
  }
  async function confirmAt(lat,lng,{reverse=false}={}){
    if(!valid(lat,lng)){say('Choose a Philippine store location.');return;}
    const ticket=++pinVersion;
    pin=null;draft.set('pin',null);
    moveCandidate(lat,lng,18);
    clearSuggestions();
    say('Checking AYOO Vendor service city…');
    if(reverse&&!address.value.trim()){
      try{
        const rows=await lookup('reverse',{lat,lng});
        if(ticket!==pinVersion)return;
        if(rows.length){address.value=rows[0].formatted;draft.set('address',address.value);address.dispatchEvent(new Event('change',{bubbles:true}));}
      }catch(_){}
    }
    try{
      const result=await area(lat,lng);
      if(ticket!==pinVersion)return;
      if(!result?.available)throw Error('This storefront is outside active AYOO Vendor service cities.');
      pin={latitude:Number(lat),longitude:Number(lng)};
      draft.set('pin',pin);
      const city=result.city?.city_name||'Active vendor service city';
      say('✓ Exact pin confirmed · '+city+' · '+Number(lat).toFixed(6)+', '+Number(lng).toFixed(6));
      notice('');
    }catch(error){
      if(ticket!==pinVersion)return;
      pin=null;draft.set('pin',null);
      say(error.message||'Service city check failed.');
      notice(error.message||'Service city check failed.',true);
    }
  }
  function renderSuggestions(rows,ticket){
    if(ticket!==searchVersion)return;
    clearSuggestions();
    suggestions=rows.slice(0,5);
    suggestions.forEach((row,index)=>{
      if(!valid(row.lat,row.lng))return;
      const button=document.createElement('button');
      button.type='button';
      const title=document.createElement('strong');title.textContent=row.line1||row.formatted;
      const detail=document.createElement('small');detail.textContent=row.line2||row.formatted;
      const precision=document.createElement('small');
      precision.textContent=['building','amenity'].includes(row.result_type)
        ? 'Address candidate · confirm exact storefront'
        : 'Approximate '+(row.result_type||'place')+' location · adjust pin';
      button.append(title,detail,precision);
      button.addEventListener('click',()=>{
        ++searchVersion;clearTimeout(searchTimer);
        address.value=row.formatted;address.dispatchEvent(new Event('change',{bubbles:true}));
        draft.set('address',address.value);
        invalidatePin();clearSuggestions();
        moveCandidate(row.lat,row.lng);
        say('Approximate address result. Move the marker to the storefront entrance, then tap Confirm exact storefront pin.');
      });
      list.append(button);
    });
    if(list.children.length)list.classList.add('show');
    else say('No matching address. Tap the map to choose the exact storefront.');
  }
  address.addEventListener('input',()=>{
    const ticket=++searchVersion;
    clearTimeout(searchTimer);clearSuggestions();invalidatePin();
    const query=address.value.trim();
    if(query.length<3){say('Type an address or tap your storefront on the map.');return;}
    say('Searching addresses…');
    searchTimer=setTimeout(async()=>{
      try{
        const rows=await lookup('autocomplete',{text:query,...(candidate?{lat:candidate.lat,lng:candidate.lng}:{})});
        if(ticket===searchVersion&&address.value.trim()===query)renderSuggestions(rows,ticket);
      }catch(error){if(ticket===searchVersion)say(error.message||'Address lookup unavailable; tap the map.');}
    },500);
  });
  address.addEventListener('blur',()=>setTimeout(clearSuggestions,250));
  form.elements.address_extra?.addEventListener('input',()=>{ /* Unit/landmark edits never change GPS coordinates. */ });
  $('#confirmVendorPin').addEventListener('click',()=>{
    if(!candidate||!hasPickedLocation){say('Select an address suggestion or tap the map before confirming.');return;}
    void confirmAt(candidate.lat,candidate.lng,{reverse:true});
  });
  $('#useStoreLocation').addEventListener('click',()=>{
    if(!navigator.geolocation){notice('Location is unavailable in this browser.',true);return;}
    navigator.geolocation.getCurrentPosition(position=>{
      const lat=position.coords.latitude,lng=position.coords.longitude;
      if(!valid(lat,lng)){notice('GPS position is outside the Philippines.',true);return;}
      invalidatePin();
      moveCandidate(lat,lng,18);
      say('GPS estimate located. Adjust the pin to your exact storefront, then tap Confirm exact storefront pin.');
    },()=>notice('Allow precise location access. HTTPS or localhost is required.',true),
    {enableHighAccuracy:true,timeout:20000,maximumAge:0});
  });
  function initMap(){
    if(!window.maplibregl){
      say('MapLibre could not load. Check your connection and reload.');return;
    }
    try{
      map=new maplibregl.Map({
        container:'storeMap',
        style:'https://tiles.openfreemap.org/styles/liberty',
        center:[121.774,12.8797],zoom:5,attributionControl:true
      });
      map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
      map.on('click',event=>void confirmAt(event.lngLat.lat,event.lngLat.lng,{reverse:true}));
      map.on('load',()=>{
        map.resize();
        const saved=draft.get('pin');
        if(saved&&valid(saved.latitude,saved.longitude)){
          // Restored pin was previously confirmed in the same registration draft.
          moveCandidate(saved.latitude,saved.longitude,18);
          void confirmAt(saved.latitude,saved.longitude);
        }else say('Search for your storefront, tap the map, or use GPS, then confirm the pin.');
      });
      setTimeout(()=>map.resize(),240);
    }catch(error){
      say('Unable to initialize map. Check connection and reload.');
    }
  }
  initMap();
  // Install marker drag handler when the marker is first created.
  const moveOriginal=moveCandidate;
  // MapLibre markers are added lazily. Observe their creation only via the function below.
  // Use a canvas-independent pointer on the marker, never on the Google Maps SDK.
  const attachDrag=()=>{
    if(marker&&!marker.__ayooDragAttached){
      marker.__ayooDragAttached=true;
      marker.on('dragend',()=>{
        const point=marker.getLngLat();
        void confirmAt(point.lat,point.lng,{reverse:true});
      });
    }
  };
  // Wrap every use of moveCandidate by registering drag handlers after a candidate exists.
  // Event handlers are invoked in the browser task queue, so the observer is sufficient here.
  map?.on('render',attachDrag);

  fetch('../api/v1/service-areas.php?role=vendor',{cache:'no-store'})
    .then(r=>r.json()).then(j=>{
      $('#vendorCities').textContent=j.success
        ? 'Active Vendor cities: '+(j.data.cities||[]).map(c=>c.city_name).join(', ')
        : j.message;
    }).catch(()=>{$('#vendorCities').textContent='Service city list temporarily unavailable.';});

  form.addEventListener('submit',async(event)=>{
    event.preventDefault();
    const button=$('#applyVendor'),original=button.innerHTML;
    button.disabled=true;button.textContent='Submitting application…';
    try{
      const data=Object.fromEntries(new FormData(form));
      if(data.password!==data.confirm_password)throw Error('Passwords do not match.');
      if(!pin)throw Error('Confirm your exact storefront pin inside an active AYOO Vendor service city.');
      data.address=[String(data.address||'').trim(),String(data.address_extra||'').trim()].filter(Boolean).join(' · ');
      delete data.address_extra;
      if(!data.address.trim())throw Error('Enter your complete store address.');
      const response=await fetch('register_action.php',{
        method:'POST',credentials:'same-origin',
        headers:{'Content-Type':'application/json','X-CSRF-Token':cfg.csrf,'X-AYOO-Environment':cfg.environment},
        body:JSON.stringify({...data,...pin})
      });
      const json=await response.json().catch(()=>({}));
      if(!response.ok||!json.success)throw Error(json.message||'Unable to submit application.');
      await draft.clear();
      form.hidden=true;notice(json.message||'Vendor application submitted.');
      const link=document.createElement('a');link.href='login.php';link.textContent='Back to sign in →';
      noticeEl.append(document.createElement('br'),link);
    }catch(error){
      notice(error.message||'Unable to register.',true);
      noticeEl.scrollIntoView({behavior:'smooth',block:'center'});
    }finally{button.disabled=false;button.innerHTML=original;}
  });
})();
