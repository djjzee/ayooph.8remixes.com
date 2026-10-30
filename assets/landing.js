(function(){
  'use strict';

  const serviceMeta = {
    food:{label:'Food', title:'Food near you', subtitle:'Pili ng pagkain mula sa AYOO vendors.', icon:'/uploads/home/home_category_food_icon_20260831_150533_622b16b39e.webp'},
    mart:{label:'Mart', title:'Mart near you', subtitle:'Groceries and essentials nearby.', icon:'/uploads/home/home_category_mart_icon_20260831_150612_5c14ece1cf.webp'},
    pharmacy:{label:'Pharmacy', title:'Pharmacy near you', subtitle:'Medicine and health essentials nearby.', icon:'/uploads/home/home_category_pharmacy_icon_20260831_150701_fba986d881.webp'},
    pabili:{label:'Pabili', title:'Ano ang ipapabili mo?', subtitle:'Sabihin lang kung ano ang kailangan mo.', icon:'/uploads/home/home_category_pabili_icon_20260831_150741_a4d3ee635b.webp'}
  };


  const paymentMeta = {
    wallet:{label:'AYOO Pay',short:'AYOO Pay',description:'Pay from your AYOO Pay balance. No transaction fee.',icon:null},
    cod:{label:'Cash on Delivery',short:'COD',description:'Bayad sa rider pagdating ng order.',icon:null},
    qrph:{label:'QR Ph',short:'QR Ph',description:'Scan using a participating bank or e-wallet app.',icon:'/assets/payments/qrph.svg?v=7.1'},
    gcash:{label:'GCash',short:'GCash',description:'Authorize securely using GCash.',icon:'/assets/payments/gcash.svg'},
    maya:{label:'Maya',short:'Maya',description:'Authorize securely using Maya.',icon:'/assets/payments/maya.svg'},
    shopeepay:{label:'ShopeePay',short:'ShopeePay',description:'Authorize securely using ShopeePay.',icon:'/assets/payments/shopeepay.svg'},
    card:{label:'Visa & Mastercard',short:'Card',description:'Credit, debit or prepaid Visa / Mastercard.',icon:'/assets/payments/cards.svg'},
    bpi:{label:'BPI Online',short:'BPI',description:'Pay from your BPI online banking account.',icon:'/assets/payments/bpi.svg'},
    ubp:{label:'UnionBank Online',short:'UnionBank',description:'Pay from your UnionBank online banking account.',icon:'/assets/payments/ubp.svg?v=7.1'}
  };

  const state = {
    fulfillmentMethod:localStorage.getItem('ayoo_fulfillment_method')==='pickup'?'pickup':'delivery',
    scheduledFor:localStorage.getItem('ayoo_scheduled_for')||null,
    service:null,
    address:localStorage.getItem('ayoo_delivery_address') || '',
    lat:numOrNull(localStorage.getItem('ayoo_delivery_lat')),
    lng:numOrNull(localStorage.getItem('ayoo_delivery_lng')),
    homeData:null,
    foodSort:'relevance',
    foodCuisines:new Set(),
    homeSearchSort:'relevance',
    homeSearchQuery:'',
    cart:loadCart(),
    cartQuote:null,
    cartQuoteBusy:false,
    selectedPayment:'cod',
    checkoutUser:null,
    paymentSession:null,
    paymentPollTimer:null
  };

  const $ = (s,r=document)=>r.querySelector(s);
  const $$ = (s,r=document)=>Array.from(r.querySelectorAll(s));
  const locationModal=$('#locationModal');
  const storeModal=$('#storeModal');
  const cartModal=$('#cartModal');
  const checkoutModal=$('#checkoutModal');
  const addressInput=$('#addressInput');
  const locationStatus=$('#locationStatus');
  const addressSuggestions=$('#addressSuggestions');
  const deliveryMapEl=$('#deliveryMap');
  let addressDebounce=null;
  let googlePlacesPromise=null;
  let googleSessionToken=null;
  let googleSuggestionSeq=0;
  let suggestionRows=[];
  let activeSuggestion=-1;
  let selectedAddress=null;
  let deliveryMap=null;
  let deliveryMarker=null;
  let deliveryGeocoder=null;
  let deliveryMapPromise=null;
  let reverseGeocodeSeq=0;
  // Invalidate stale asynchronous route prices before any map/cart event handlers run.
  let quoteRevision=0;

  function numOrNull(v){const n=parseFloat(String(v||''));return Number.isFinite(n)?n:null}
  function safeText(v){return String(v==null?'':v)}
  function esc(v){return safeText(v).replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]))}
  function isWebp(url){return /\.webp(?:\?|$)/i.test(String(url||''))}
  function normalize(v){return safeText(v).trim().toLocaleLowerCase()}
  function money(v){return '₱'+Number(v||0).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2})}
  function loadCart(){try{const raw=JSON.parse(localStorage.getItem('ayoo_web_cart')||'[]');return Array.isArray(raw)?raw.filter(x=>x&&Number(x.product_id)>0&&Number(x.quantity)>0):[]}catch(e){return []}}
  function saveCart(){state.phase3CheckoutKey=null;quoteRevision++;state.cartQuote=null;localStorage.setItem('ayoo_web_cart',JSON.stringify(state.cart));updateCartCount();scheduleCartQuote();window.dispatchEvent(new Event('ayoo-cart-changed'));}
  function cartPayload(){return state.cart.map(x=>({product_id:Number(x.product_id),variant_id:x.variant_id?Number(x.variant_id):null,modifier_selections:x.modifier_selections||[],bundle_selections:x.bundle_selections||[],catalog_version:x.catalog_version||undefined,quantity:Number(x.quantity)}));}
  function cartQty(productId){return state.cart.filter(x=>Number(x.product_id)===Number(productId)).reduce((n,row)=>n+Number(row.quantity||0),0)}
  function updateCartCount(){const n=state.cart.reduce((sum,x)=>sum+Number(x.quantity||0),0);const el=$('#cartCount');if(el)el.textContent=String(n);const btn=$('#cartBtn');if(btn)btn.classList.toggle('has-items',n>0)}
  function authToken(){return safeText(localStorage.getItem('ayoo_customer_token')||'').trim()}
  function authHeaders(){const token=authToken();return token?{'Authorization':'Bearer '+token}:{};}
  function requestError(data){const error=new Error(data.message||'Request failed.');error.code=data.code;error.title=data.title;return error;}
  async function jsonPost(url,payload,withAuth=false){const headers={'Content-Type':'application/json','Accept':'application/json'};if(withAuth)Object.assign(headers,authHeaders());const r=await fetch(url,{method:'POST',headers,body:JSON.stringify(payload),cache:'no-store'});let j={};try{j=await r.json()}catch(e){}if(!r.ok||!j.success)throw requestError(j);return j;}
  async function jsonGet(url,withAuth=false){const headers={'Accept':'application/json'};if(withAuth)Object.assign(headers,authHeaders());const r=await fetch(url,{headers,cache:'no-store'});let j={};try{j=await r.json()}catch(e){}if(!r.ok||!j.success)throw requestError(j);return j;}

  function fulfillmentPayload(){return {fulfillment_method:state.fulfillmentMethod,scheduled_for:state.scheduledFor};}
  function fulfillmentLabel(){return (state.fulfillmentMethod==='pickup'?'Pickup':'Delivery')+' · '+(state.scheduledFor?new Intl.DateTimeFormat('en-PH',{month:'short',day:'numeric',hour:'numeric',minute:'2-digit',timeZone:'Asia/Manila'}).format(new Date(state.scheduledFor)):'ASAP');}
  function fulfillmentSummary(data=null){const method=data?.fulfillment_method||state.fulfillmentMethod;const label=data ? (method==='pickup'?'Pickup':'Delivery')+' · '+(data.scheduled_label||'ASAP') : fulfillmentLabel();return '<div class="checkout-fulfillment">'+esc(label)+(method==='pickup'?'<br>Collect your order from the store. No delivery fee.':'')+'</div>';}
  function updateFulfillmentUI(){
    if(state.scheduledFor&&(!Number.isFinite(Date.parse(state.scheduledFor))||Date.parse(state.scheduledFor)<Date.now())){state.scheduledFor=null;localStorage.removeItem('ayoo_scheduled_for');}
    document.querySelectorAll('[data-fulfillment]').forEach(button=>{const active=button.dataset.fulfillment===state.fulfillmentMethod;button.classList.toggle('active',active);button.setAttribute('aria-pressed',String(active));});
    $('#locationModeLabel').textContent=state.fulfillmentMethod==='pickup'?'Find stores near':'Deliver to';$('#timeModeLabel').textContent=state.fulfillmentMethod==='pickup'?'Pickup time':'Delivery time';$('#headerTimeText').textContent=state.scheduledFor?fulfillmentLabel().split(' · ')[1]:'ASAP';
  }
  $$('[data-fulfillment]').forEach(button=>button.onclick=()=>{state.fulfillmentMethod=button.dataset.fulfillment;localStorage.setItem('ayoo_fulfillment_method',state.fulfillmentMethod);quoteRevision++;state.cartQuote=null;updateFulfillmentUI();scheduleCartQuote(true);state.homeData=null;getHomeData(true).then(()=>{renderLandingDiscovery();window.dispatchEvent(new Event('ayoo-fulfillment-changed'));}).catch(()=>{});window.dispatchEvent(new Event('ayoo-cart-changed'));});
  $('#headerShops').onclick=()=>{if(document.body.dataset.storeId){location.assign('/');return;}state.service=null;$('#discoverSection').classList.add('is-hidden');$('#homeDiscoverySection').scrollIntoView({behavior:'smooth',block:'start'});};
  const timingDialog=$('#fulfillmentDialog');
  $('#deliveryTimeBtn').onclick=()=>{const scheduled=!!state.scheduledFor;$('#fulfillmentTimeForm').elements.timing.value=scheduled?'scheduled':'asap';$('#scheduledTimeField').hidden=!scheduled;const input=$('#scheduledTimeInput');input.min=new Date(Date.now()+65*60000+8*3600000).toISOString().slice(0,16);input.max=new Date(Date.now()+7*86400000+8*3600000).toISOString().slice(0,16);input.disabled=!scheduled;input.required=scheduled;input.value=scheduled?new Date(Date.parse(state.scheduledFor)+8*3600000).toISOString().slice(0,16):input.min;$('#timingError').textContent='';timingDialog.showModal();};
  $('#closeFulfillmentDialog').onclick=()=>timingDialog.close();
  $('#fulfillmentTimeForm').onchange=()=>{const scheduled=$('#fulfillmentTimeForm').elements.timing.value==='scheduled';$('#scheduledTimeField').hidden=!scheduled;$('#scheduledTimeInput').disabled=!scheduled;$('#scheduledTimeInput').required=scheduled;};
  $('#fulfillmentTimeForm').onsubmit=event=>{event.preventDefault();let scheduled=null;if(event.currentTarget.elements.timing.value==='scheduled'){const raw=$('#scheduledTimeInput').value;const date=new Date(raw+':00+08:00');if(!raw||!Number.isFinite(date.getTime())||date.getTime()<Date.now()+3600000||date.getTime()>Date.now()+7*86400000){$('#timingError').textContent='Choose a time between 1 hour and 7 days from now.';return;}scheduled=date.toISOString();}state.scheduledFor=scheduled;if(scheduled)localStorage.setItem('ayoo_scheduled_for',scheduled);else localStorage.removeItem('ayoo_scheduled_for');quoteRevision++;state.cartQuote=null;updateFulfillmentUI();scheduleCartQuote(true);timingDialog.close();};
  updateFulfillmentUI();

  function updateLocationUI(){
    const value=state.address || 'Set location';
    $('#headerLocationText').textContent=value;
    $('#heroLocationText').textContent=state.address ? value : 'Set your delivery location';
    const homeLocation=$('#homeLocationText');if(homeLocation)homeLocation.textContent=state.address ? value : 'Set delivery location';
  }

  function openLocation(){
    addressInput.value=state.address && state.address!=='Current location' ? state.address : '';
    selectedAddress=state.address && state.lat!==null && state.lng!==null ? {formatted:state.address,lat:state.lat,lng:state.lng} : null;
    locationStatus.textContent='';
    hideAddressSuggestions();
    locationModal.classList.add('open');
    locationModal.setAttribute('aria-hidden','false');
    document.body.style.overflow='hidden';
    setTimeout(async()=>{
      addressInput.focus();
      try{
        await ensureDeliveryMap();
        if(state.lat!==null&&state.lng!==null)await setDeliveryPin(state.lat,state.lng,{zoom:17,reverse:false});
      }catch(err){
        locationStatus.textContent='Google Map could not load. Check the Maps JavaScript API and API key restrictions.';
      }
    },100);
  }
  function closeLocation(){hideAddressSuggestions();locationModal.classList.remove('open');locationModal.setAttribute('aria-hidden','true');document.body.style.overflow=''}
  function openStore(){storeModal.classList.add('open');storeModal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden'}
  function closeStore(){storeModal.classList.remove('open');storeModal.setAttribute('aria-hidden','true');document.body.style.overflow=''}
  function openCart(){if(!document.body.dataset.pabiliCatalog&&state.cart.some(i=>i.catalog_source==='pabili')){location.href='/pabili/?cart=1';return;}renderCart();cartModal.classList.add('open');cartModal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';scheduleCartQuote(true)}
  function closeCart(){cartModal.classList.remove('open');cartModal.setAttribute('aria-hidden','true');if(!checkoutModal.classList.contains('open'))document.body.style.overflow=''}
  function openCheckout(){checkoutModal.classList.add('open');checkoutModal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden'}
  function stopPaymentPolling(){if(state.paymentPollTimer){clearTimeout(state.paymentPollTimer);state.paymentPollTimer=null}}
  function closeCheckout(){stopPaymentPolling();checkoutModal.classList.remove('open');checkoutModal.setAttribute('aria-hidden','true');if(!cartModal.classList.contains('open'))document.body.style.overflow=''}

  function hideAddressSuggestions(){
    suggestionRows=[];
    activeSuggestion=-1;
    if(addressSuggestions){
      addressSuggestions.innerHTML='';
      addressSuggestions.classList.remove('show');
    }
    addressInput.setAttribute('aria-expanded','false');
  }

  function renderAddressSuggestions(rows){
    suggestionRows=Array.isArray(rows)?rows:[];
    activeSuggestion=-1;
    if(!suggestionRows.length){hideAddressSuggestions();return;}
    addressSuggestions.innerHTML=suggestionRows.map((row,index)=>
      '<button type="button" class="address-suggestion" role="option" data-address-index="'+index+'">'+
        '<span class="suggestion-pin">⌖</span><span class="suggestion-copy"><b>'+esc(row.line1||row.formatted)+'</b>'+
        (row.line2?'<small>'+esc(row.line2)+'</small>':'')+'</span></button>'
    ).join('');
    addressSuggestions.classList.add('show');
    addressInput.setAttribute('aria-expanded','true');
  }

  async function chooseAddressSuggestion(index){
    const row=suggestionRows[index];
    if(!row)return;
    addressInput.value=row.formatted;
    hideAddressSuggestions();
    locationStatus.textContent='Getting exact location…';
    try{
      if(row._prediction){
        const place=row._prediction.toPlace();
        await place.fetchFields({fields:['formattedAddress','location']});
        const formatted=place.formattedAddress||row.formatted;
        const lat=place.location&&typeof place.location.lat==='function'?place.location.lat():null;
        const lng=place.location&&typeof place.location.lng==='function'?place.location.lng():null;
        selectedAddress={formatted:formatted,lat:lat,lng:lng};
        addressInput.value=formatted;
        googleSessionToken=null;
        if(lat!==null&&lng!==null)await setDeliveryPin(lat,lng,{zoom:17,reverse:false});
      }else selectedAddress=row;
      locationStatus.textContent='Address found. Move the pin if you need a more exact delivery point.';
    }catch(err){
      selectedAddress={formatted:row.formatted,lat:null,lng:null};
      locationStatus.textContent='Address selected. Confirm to continue.';
    }
  }

  function loadGooglePlaces(){
    if(googlePlacesPromise)return googlePlacesPromise;
    googlePlacesPromise=new Promise((resolve,reject)=>{
      const key=safeText(window.AYOO_GOOGLE_MAPS_KEY||'').trim();
      if(!key||key==='PASTE_YOUR_GOOGLE_MAPS_API_KEY_HERE'){
        reject(new Error('google_not_configured'));return;
      }
      const ready=async()=>{
        try{
          const lib=await google.maps.importLibrary('places');
          resolve(lib);
        }catch(err){reject(err);}
      };
      if(window.google&&google.maps&&google.maps.importLibrary){ready();return;}
      window.__ayooGoogleMapsReady=ready;
      const script=document.createElement('script');
      script.async=true; script.defer=true;
      script.src='https://maps.googleapis.com/maps/api/js?key='+encodeURIComponent(key)+'&loading=async&v=weekly&callback=__ayooGoogleMapsReady';
      script.onerror=()=>reject(new Error('google_load_failed'));
      document.head.appendChild(script);
    });
    return googlePlacesPromise;
  }



  async function ensureDeliveryMap(){
    if(deliveryMap){
      if(window.google&&google.maps&&google.maps.event)google.maps.event.trigger(deliveryMap,'resize');
      return deliveryMap;
    }
    if(deliveryMapPromise)return deliveryMapPromise;
    deliveryMapPromise=(async()=>{
      await loadGooglePlaces();
      const mapsLib=await google.maps.importLibrary('maps');
      const geocodeLib=await google.maps.importLibrary('geocoding');
      const MapClass=mapsLib.Map;
      const GeocoderClass=geocodeLib.Geocoder;
      deliveryGeocoder=new GeocoderClass();
      const hasSaved=state.lat!==null&&state.lng!==null;
      const center=hasSaved?{lat:Number(state.lat),lng:Number(state.lng)}:{lat:8.2280,lng:124.2452};
      deliveryMap=new MapClass(deliveryMapEl,{
        center:center,
        zoom:hasSaved?17:13,
        mapTypeControl:false,
        streetViewControl:false,
        fullscreenControl:false,
        clickableIcons:true,
        gestureHandling:'greedy'
      });
      deliveryMarker=new google.maps.Marker({
        map:deliveryMap,
        position:center,
        draggable:true,
        title:'Exact AYOO delivery point'
      });
      deliveryMarker.addListener('drag',()=>{
        locationStatus.textContent='Move the pin to the exact delivery point…';
      });
      deliveryMarker.addListener('dragend',async e=>{
        const pos=(e&&e.latLng)?e.latLng:deliveryMarker.getPosition();
        if(!pos)return;
        await setDeliveryPin(pos.lat(),pos.lng(),{zoom:17,reverse:true,status:'Pin moved. Finding the exact address…'});
      });
      deliveryMap.addListener('click',async e=>{
        if(!e.latLng)return;
        await setDeliveryPin(e.latLng.lat(),e.latLng.lng(),{zoom:17,reverse:true,status:'Updating address from map…'});
      });
      return deliveryMap;
    })();
    try{return await deliveryMapPromise;}catch(err){deliveryMapPromise=null;throw err;}
  }

  async function reverseGeocodePin(lat,lng){
    const seq=++reverseGeocodeSeq;
    const nlat=Number(lat), nlng=Number(lng);
    try{
      await ensureDeliveryMap();
      if(!deliveryGeocoder)throw new Error('GEOCODER_NOT_READY');
      const payload=await new Promise((resolve,reject)=>{
        deliveryGeocoder.geocode({location:{lat:nlat,lng:nlng},region:'PH'},(results,status)=>{
          if(status==='OK')resolve({results:results||[],status});
          else if(status==='ZERO_RESULTS')resolve({results:[],status});
          else reject(new Error(status||'GEOCODER_FAILED'));
        });
      });
      if(seq!==reverseGeocodeSeq)return null;
      const results=payload.results||[];
      const preferred=results.find(r=>{
        const t=Array.isArray(r.types)?r.types:[];
        return t.includes('street_address')||t.includes('premise')||t.includes('subpremise')||t.includes('route');
      }) || results[0];
      const formatted=preferred&&preferred.formatted_address?safeText(preferred.formatted_address).trim():'';
      if(formatted){
        selectedAddress={formatted:formatted,lat:nlat,lng:nlng};
        addressInput.value=formatted;
        hideAddressSuggestions();
        locationStatus.textContent='Exact pin set. Address changed to match the pin.';
        return formatted;
      }
      selectedAddress={formatted:addressInput.value.trim()||'Pinned delivery location',lat:nlat,lng:nlng};
      locationStatus.textContent='Pin moved, but Google has no street address for this exact point. Add a nearby landmark.';
      return null;
    }catch(err){
      if(seq!==reverseGeocodeSeq)return null;
      const code=safeText(err&&err.message).trim()||'GEOCODER_FAILED';
      selectedAddress={formatted:addressInput.value.trim()||'Pinned delivery location',lat:nlat,lng:nlng};
      console.warn('AYOO reverse geocoding failed:',code);
      if(code==='REQUEST_DENIED'){
        locationStatus.textContent='Pin moved, but Google blocked address lookup. Enable Geocoding API and allow it in this API key restrictions.';
      }else if(code==='OVER_QUERY_LIMIT'){
        locationStatus.textContent='Pin moved, but Google address lookup is temporarily over its quota.';
      }else{
        locationStatus.textContent='Pin moved, but the address could not be updated ('+code+').';
      }
      return null;
    }
  }

  async function setDeliveryPin(lat,lng,opts={}){
    const nlat=Number(lat),nlng=Number(lng);
    if(!Number.isFinite(nlat)||!Number.isFinite(nlng))return;
    await ensureDeliveryMap();
    const point={lat:nlat,lng:nlng};
    deliveryMarker.setPosition(point);
    deliveryMap.panTo(point);
    if(opts.zoom)deliveryMap.setZoom(Number(opts.zoom));
    selectedAddress={formatted:addressInput.value.trim()||'Pinned delivery location',lat:nlat,lng:nlng};
    if(opts.status)locationStatus.textContent=opts.status;
    if(opts.reverse)await reverseGeocodePin(nlat,nlng);
  }

  async function fetchAddressSuggestions(query){
    const seq=++googleSuggestionSeq;
    try{
      const {AutocompleteSessionToken,AutocompleteSuggestion}=await loadGooglePlaces();
      if(!googleSessionToken)googleSessionToken=new AutocompleteSessionToken();
      const request={
        input:query,
        sessionToken:googleSessionToken,
        includedRegionCodes:['ph'],
        region:'ph',
        language:'en'
      };
      if(state.lat!==null&&state.lng!==null){request.origin={lat:state.lat,lng:state.lng};}
      const result=await AutocompleteSuggestion.fetchAutocompleteSuggestions(request);
      if(seq!==googleSuggestionSeq)return;
      const rows=(result.suggestions||[]).map(s=>{
        const prediction=s.placePrediction;
        if(!prediction)return null;
        const text=prediction.text&&prediction.text.toString?prediction.text.toString():'';
        const main=prediction.mainText&&prediction.mainText.toString?prediction.mainText.toString():text;
        const secondary=prediction.secondaryText&&prediction.secondaryText.toString?prediction.secondaryText.toString():'';
        return {formatted:text,line1:main,line2:secondary,_prediction:prediction};
      }).filter(Boolean).slice(0,6);
      renderAddressSuggestions(rows);
      locationStatus.textContent=rows.length?'':'No matching address found. You can still enter it manually.';
    }catch(err){
      if(seq!==googleSuggestionSeq)return;
      hideAddressSuggestions();
      locationStatus.textContent=err&&err.message==='google_not_configured'?'Google address suggestions need your API key.':'';
    }
  }

  function persistLocation(address,lat=null,lng=null){
    if(state.cart.some(i=>i.catalog_source==='pabili')&&(lat!==state.lat||lng!==state.lng)){if(!confirm('Change delivery address? Your Pabili cart will be cleared so the nearest branch and prices can be checked again.'))return;state.cart=[];saveCart();}
    state.address=address; state.lat=lat; state.lng=lng;
    state.homeData=null;getHomeData().then(()=>{renderLandingDiscovery();if(state.service)renderSelectedService();}).catch(()=>{});
    localStorage.setItem('ayoo_delivery_address',address);
    if(lat!==null&&lng!==null){localStorage.setItem('ayoo_delivery_lat',String(lat));localStorage.setItem('ayoo_delivery_lng',String(lng));}
    else{localStorage.removeItem('ayoo_delivery_lat');localStorage.removeItem('ayoo_delivery_lng');}
    updateLocationUI();
    window.dispatchEvent(new Event('ayoo-location-changed'));
    quoteRevision++;state.cartQuote=null;
    scheduleCartQuote();
    if(state.homeData) renderLandingDiscovery();
  }

  function chooseService(service){
    if(service==='pabili'&&!document.body.dataset.pabiliCatalog){location.assign('/pabili/');return;}
    if(document.body.dataset.pabiliCatalog&&service!=='pabili'){location.assign('/?service='+encodeURIComponent(service));return;}
    if(document.body.dataset.storeId){location.assign('/?service='+encodeURIComponent(service));return;}
    if(!serviceMeta[service]) return;
    state.service=service;
    $$('.service-choice').forEach(b=>b.classList.toggle('selected',b.dataset.service===service));
    if(!state.address){openLocation();return;}
    renderSelectedService();
  }

  function operatingOpen(store){return typeof store.operating_is_open==='boolean'?store.operating_is_open:store.is_open;}
  function operatingLabel(store){return store.operating_label||(store.is_open?'Open now':'Closed');}
  async function getHomeData(force=false){
    if(!force&&state.homeData&&Date.now()-(state.homeLoadedAt||0)<60000) return state.homeData;
    const requestedLocation=String(state.lat)+":"+String(state.lng)+":"+state.fulfillmentMethod;
    if(!force&&document.body.dataset.storeId)try{const selected=JSON.parse(sessionStorage.getItem('ayoo-selected-store-v1:'+document.body.dataset.storeId)||'null');if(selected&&selected.location===requestedLocation&&Date.now()-Number(selected.at||0)<60000&&selected.store){state.homeData={stores:[selected.store],all_stores:[selected.store],home_slides:[],limited_deals:[]};state.homeLoadedAt=Number(selected.at);return state.homeData;}}catch(error){}
    const branchQuery=new URLSearchParams();branchQuery.set('fulfillment_method',state.fulfillmentMethod);if(state.lat!==null&&state.lng!==null){branchQuery.set('delivery_latitude',state.lat);branchQuery.set('delivery_longitude',state.lng);}
    const endpoint=document.body.dataset.pabiliCatalog?'/api/v1/pabili/catalog.php?':'/api/v1/home.php?',cacheKey='ayoo-catalog-v3:'+endpoint+requestedLocation;
    if(!force)try{const saved=JSON.parse(sessionStorage.getItem(cacheKey)||'null');if(saved&&Date.now()-Number(saved.at||0)<60000&&saved.data){state.homeData=saved.data;state.homeLoadedAt=Number(saved.at);return state.homeData;}}catch(error){}
    const response=await fetch(endpoint+branchQuery.toString(),{headers:{'Accept':'application/json'},cache:'no-store'});
    if(!response.ok) throw new Error('Unable to load available stores.');
    const json=await response.json();
    if(!json || !json.success || !json.data) throw new Error((json&&json.message)||'Unable to load available stores.');
    if(requestedLocation!==String(state.lat)+":"+String(state.lng)+":"+state.fulfillmentMethod)return getHomeData();
    json.data.all_stores=json.data.stores||[];
    json.data.stores=json.data.all_stores.filter(s=>!s.brand_slug||s.branch_recommended);
    state.homeData=json.data;state.homeLoadedAt=Date.now();try{sessionStorage.setItem(cacheKey,JSON.stringify({at:state.homeLoadedAt,data:state.homeData}));}catch(error){}
    return state.homeData;
  }

  function distanceKm(lat1,lng1,lat2,lng2){
    const R=6371,rad=Math.PI/180;
    const dLat=(lat2-lat1)*rad,dLng=(lng2-lng1)*rad;
    const a=Math.sin(dLat/2)**2+Math.cos(lat1*rad)*Math.cos(lat2*rad)*Math.sin(dLng/2)**2;
    return 2*R*Math.asin(Math.sqrt(a));
  }

  function serviceStoreMatch(store,service){
    const t=normalize(store.type);
    if(service==='food') return t==='food' || t==='restaurant';
    if(service==='mart') return t==='mart' || t==='grocery';
    if(service==='pharmacy') return t==='pharmacy';
    return false;
  }

  function withDistance(stores){
    return stores.map(s=>{
      const copy=Object.assign({},s);
      if(state.lat!==null&&state.lng!==null){
        const slat=numOrNull(s.latitude),slng=numOrNull(s.longitude);
        copy._distance=slat!==null&&slng!==null?distanceKm(state.lat,state.lng,slat,slng):null;
      }else copy._distance=null;
      return copy;
    });
  }

  function findStore(storeId){return (state.homeData?.all_stores||state.homeData?.stores||[]).find(s=>Number(s.id)===Number(storeId))||null}
  function findProduct(storeId,productId){const store=findStore(storeId);return store?(store.products||[]).find(p=>Number(p.id)===Number(productId))||null:null}

  function restoreCancelledRecovery(recovery){
    const items=(recovery.items||[]).filter(item=>item.is_available===true);if(!items.length)throw new Error('These items are currently unavailable. Choose items from the branch menu.');
    state.cart=items.map(item=>({...item,product_id:Number(item.product_id),store_id:Number(item.store_id)}));state.cartQuote=null;state.phase3CheckoutKey=null;saveCart();refreshCartQuote();return items.length;
  }
  function brandCartCompatible(store){
    const pc=store.catalog_source==='pabili',hasPc=state.cart.some(i=>i.catalog_source==='pabili');
    if(state.cart.length&&((pc&&!hasPc)||(!pc&&hasPc)||(pc&&state.cart.some(i=>String(i.store_id)!==String(store.id))))){if(!confirm('Start a separate checkout for this store? The current cart will be cleared.'))return false;state.cart=[];saveCart();}
    if(!store.brand_slug)return true;
    if(!(store.cart_eligible??store.branch_eligible)){alert(store.branch_message||'This branch is unavailable near your address.');return false;}
    const ids=new Set((state.homeData?.all_stores||[]).filter(s=>s.brand_slug===store.brand_slug&&String(s.id)!==String(store.id)).map(s=>String(s.id)));
    if(!state.cart.some(i=>ids.has(String(i.store_id))))return true;
    if(!confirm('Use this branch? Items from the previous branch will be removed. Review the new prices.'))return false;
    state.cart=state.cart.filter(i=>!ids.has(String(i.store_id)));saveCart();return true;
  }
  function addProductToCart(storeId,productId,quantity=1){
    const store=findStore(storeId),product=findProduct(storeId,productId);
    if(!store||!product||!product.is_available)return;
    if(!(store.cart_eligible??store.is_open)){alert(store.branch_message||store.name+' is currently closed.');return;}
    if(!brandCartCompatible(store))return;
    if(product.requires_configuration&&window.AyooUniversalShop){window.AyooUniversalShop.open(store,product);return;}
    const existing=state.cart.find(x=>Number(x.product_id)===Number(product.id));
    const next=Math.max(1,Math.min(99,Number(quantity)||1));
    if(existing)existing.quantity=Math.min(99,Number(existing.quantity||0)+next);
    else state.cart.push({
      product_id:Number(product.id),store_id:Number(store.id),store_name:safeText(store.name),name:safeText(product.name),
      catalog_source:store.catalog_source||null,price:Number(product.price||0),image_url:isWebp(product.image_url)?product.image_url:serviceMeta.food.icon,quantity:next
    });
    saveCart();
    if(storeModal.classList.contains('open'))closeStore();
    if(!document.body.dataset.storeId&&!document.body.dataset.pabiliCatalog)openCart();
  }

  function addConfiguredToCart(store,product,configuration,quote){
    if(!brandCartCompatible(store))return;
    const lineKey=String(quote.configuration_signature||crypto.randomUUID());const existing=state.cart.find(x=>x.line_key===lineKey);
    if(existing)existing.quantity=Math.min(99,Number(existing.quantity||0)+Number(configuration.quantity||1));else state.cart.push({product_id:Number(product.id),store_id:Number(store.id),store_name:safeText(store.name),catalog_source:store.catalog_source||null,name:safeText(product.name),price:Number(quote.price?.configured_unit_minor||0)/100,image_url:isWebp(product.image_url)?product.image_url:serviceMeta.food.icon,quantity:Number(configuration.quantity||1),line_key:lineKey,variant_id:configuration.variant_id||null,modifier_selections:configuration.modifier_selections||[],bundle_selections:configuration.bundle_selections||[],catalog_version:quote.catalog_version,configuration_summary:quote.configuration_summary||''});saveCart();if(storeModal.classList.contains('open'))closeStore();if(!document.body.dataset.storeId&&!document.body.dataset.pabiliCatalog)openCart();
  }

  function changeCartQty(productId,delta){
    const row=state.cart.find(x=>String(x.line_key||x.product_id)===String(productId))||state.cart.find(x=>Number(x.product_id)===Number(productId));
    if(!row)return;
    row.quantity=Math.max(0,Math.min(99,Number(row.quantity||0)+Number(delta||0)));
    if(row.quantity<=0)state.cart=state.cart.filter(x=>x!==row);
    state.cartQuote=null;saveCart();renderCart();
  }

  function removeCartItem(productId){const row=state.cart.find(x=>String(x.line_key||x.product_id)===String(productId))||state.cart.find(x=>Number(x.product_id)===Number(productId));state.cart=state.cart.filter(x=>x!==row);state.cartQuote=null;saveCart();renderCart()}

  function scheduleCartQuote(immediate=false){
    clearTimeout(scheduleCartQuote.t);
    if(!state.cart.length){state.cartQuote=null;if(cartModal.classList.contains('open'))renderCart();return;}
    scheduleCartQuote.t=setTimeout(()=>refreshCartQuote(),immediate?0:180);
  }

  async function refreshCartQuote(){
    const requestRevision=++quoteRevision;
    if(!state.cart.length){state.cartQuote=null;renderCart();return null;}
    if(state.fulfillmentMethod==='delivery'&&(state.lat===null||state.lng===null)){state.cartQuote=null;if(cartModal.classList.contains('open'))renderCart();return null;}
    state.cartQuoteBusy=true;if(cartModal.classList.contains('open'))renderCart();
    try{
      const j=await jsonPost('/api/v1/browser/cart_quote.php',{...fulfillmentPayload(),items:cartPayload(),delivery_latitude:state.lat,delivery_longitude:state.lng});
      if(requestRevision!==quoteRevision)return null;
      state.cartQuote=j.data||null;
      // Refresh visible names/prices using server-authoritative quote data.
      const serverItems=new Map();(state.cartQuote?.stores||[]).forEach(st=>(st.items||[]).forEach(i=>serverItems.set(String(i.configuration_signature||i.product_id),i)));
      state.cart.forEach(row=>{const i=serverItems.get(String(row.line_key||row.product_id));if(i){row.name=i.item_name||i.name;row.price=Number(i.unit_price||row.price);row.configuration_summary=i.configuration_summary||row.configuration_summary||''}});
      localStorage.setItem('ayoo_web_cart',JSON.stringify(state.cart));
      return state.cartQuote;
    }catch(err){if(requestRevision===quoteRevision)state.cartQuote={error:err.message};return null}
    finally{if(requestRevision===quoteRevision)state.cartQuoteBusy=false;if(cartModal.classList.contains('open'))renderCart();window.dispatchEvent(new Event('ayoo-cart-changed'));}
  }

  function localCartSubtotal(){return state.cart.reduce((sum,x)=>sum+(Number(x.price||0)*Number(x.quantity||0)),0)}
  function cartStoreCount(){return new Set(state.cart.map(x=>Number(x.store_id))).size}
  function multiStoreNotice(count){if(count>1&&state.fulfillmentMethod==='pickup')return '<div class="multi-store-warning"><b>'+count+' pickup stores</b><span>Collect each order from its store. No delivery fees.</span></div>';return count>1?'<div class="multi-store-warning"><b>'+count+' stores ang order mo.</b><span>Hiwalay ang delivery fee ng bawat store dahil may hiwalay na pickup. Makikita mo ang fee bawat store bago mag-place ng order.</span></div>':''}

  function renderCart(){
    const root=$('#cartContent'),foot=$('#cartFooter');if(!root||!foot)return;
    updateCartCount();
    if(!state.cart.length){root.innerHTML='<div class="cart-empty"><span>🛍️</span><h3>Empty pa ang cart</h3><p>Mag-add ng food para makapag-order dito mismo sa browser.</p></div>';foot.innerHTML='';return;}
    const groups=new Map();
    state.cart.forEach(item=>{const key=Number(item.store_id);if(!groups.has(key))groups.set(key,{name:item.store_name||'AYOO Store',items:[]});groups.get(key).items.push(item)});
    const quoteMap=new Map((state.cartQuote?.stores||[]).map(s=>[Number(s.vendor_id),s]));
    let html=fulfillmentSummary()+multiStoreNotice(groups.size);
    groups.forEach((g,storeId)=>{
      const q=quoteMap.get(storeId);
      html+='<section class="cart-store"><div class="cart-store-head"><div><span>STORE</span><b>'+esc(g.name)+'</b></div>'+(q?'<small>Road '+esc(q.distance_km)+' km · Delivery '+money(q.delivery_fee)+(q.long_distance?' · Long-distance':'')+'</small>':'')+'</div>';
      g.items.forEach(item=>{
        const img=isWebp(item.image_url)?item.image_url:serviceMeta.food.icon;
        const lineKey=esc(String(item.line_key||item.product_id));html+='<div class="cart-item"><img src="'+esc(img)+'" alt=""><div class="cart-item-copy"><b>'+esc(item.name)+'</b>'+(item.configuration_summary?'<small>'+esc(item.configuration_summary)+'</small>':'')+'<small>'+money(item.price)+' each</small><button type="button" data-cart-remove="'+lineKey+'">Remove</button></div><div class="qty-stepper"><button type="button" data-cart-minus="'+lineKey+'">−</button><b>'+Number(item.quantity)+'</b><button type="button" data-cart-plus="'+lineKey+'">+</button></div><strong>'+money(Number(item.price)*Number(item.quantity))+'</strong></div>';
      });
      if(q)html+=(q.long_distance?'<p class="cart-note"><strong>Long-distance delivery.</strong> The shown fee already includes the rider return allowance.</p>':'')+'<div class="cart-store-total"><span>Store subtotal '+money(q.subtotal)+'</span><span>Delivery '+money(q.delivery_fee)+'</span><b>'+money(q.total)+'</b></div>';
      html+='</section>';
    });
    root.innerHTML=html;
    $$('[data-cart-minus]',root).forEach(b=>b.onclick=()=>changeCartQty(b.dataset.cartMinus,-1));
    $$('[data-cart-plus]',root).forEach(b=>b.onclick=()=>changeCartQty(b.dataset.cartPlus,1));
    $$('[data-cart-remove]',root).forEach(b=>b.onclick=()=>removeCartItem(b.dataset.cartRemove));

    let totalHtml='';
    if(state.fulfillmentMethod==='delivery'&&(state.lat===null||state.lng===null)){
      totalHtml='<div class="cart-location-needed"><b>Exact delivery location needed</b><span>Piliin ang address mula sa Google suggestions para makalkula ang delivery fee.</span><button id="cartSetLocation" type="button">Set exact location</button></div>';
    }else if(state.cartQuoteBusy){
      totalHtml='<div class="cart-calculating">Calculating delivery fees…</div>';
    }else if(state.cartQuote?.error){
      totalHtml='<div class="cart-error">'+esc(state.cartQuote.error)+'</div>';
    }else if(state.cartQuote){
      totalHtml='<div class="cart-summary"><div><span>Items</span><b>'+money(state.cartQuote.subtotal)+'</b></div><div><span>Delivery'+(state.cartQuote.store_count>1?' ('+state.cartQuote.store_count+' stores)':'')+'</span><b>'+money(state.cartQuote.delivery_fee)+'</b></div><div><span>Discounts</span><b>−'+money(state.cartQuote.discount_amount||0)+'</b></div><div class="cart-grand"><span>Total</span><b>'+money(state.cartQuote.total)+'</b></div></div><button class="cart-checkout-btn" id="placeOrderBtn" type="button">Place order</button>';
    }else{
      totalHtml='<div class="cart-summary"><div class="cart-grand"><span>Items subtotal</span><b>'+money(localCartSubtotal())+'</b></div></div>';
    }
    foot.innerHTML=totalHtml;
    const loc=$('#cartSetLocation',foot);if(loc)loc.onclick=()=>{closeCart();openLocation()};
    const place=$('#placeOrderBtn',foot);if(place)place.onclick=startCheckout;
  }

  let customerGps=null;
  function customerGpsPayload(){return customerGps || {};}
  function useTestDeliveryPinForGps(){
    if(window.AYOO_ENVIRONMENT!=='test'||state.lat===null||state.lng===null)return false;
    customerGps={customer_latitude:Number(state.lat),customer_longitude:Number(state.lng),customer_location_at:Math.floor(Date.now()/1000),test_delivery_pin_fallback:true};
    return true;
  }
  async function refreshCustomerGps(){
    customerGps=null;
    if(!navigator.geolocation||!window.isSecureContext){useTestDeliveryPinForGps();return;}
    await new Promise(resolve=>navigator.geolocation.getCurrentPosition(p=>{customerGps={customer_latitude:p.coords.latitude,customer_longitude:p.coords.longitude,customer_location_at:Math.floor(p.timestamp/1000)};resolve();},()=>{useTestDeliveryPinForGps();resolve();},{enableHighAccuracy:true,maximumAge:0,timeout:15000}));
  }
  async function verifyBrowserCustomer(){
    const token=authToken();if(!token)return null;
    const data=await AyooCustomerAuth.current();return data?.user||null;
  }

  let spPreference=sessionStorage.getItem('ayoo_sp_preference')||'ask_first';
  let spPriceLimitPct=sessionStorage.getItem('ayoo_sp_price_limit_pct');
  let spAlternatives={};try{spAlternatives=JSON.parse(sessionStorage.getItem('ayoo_sp_alternatives')||'{}');}catch(_){}
  let spRequestHash=sessionStorage.getItem('ayoo_sp_checkout_hash')||'',spRequestKey=sessionStorage.getItem('ayoo_sp_checkout_key')||'';
  function spCheckoutData(){
    const alternatives=spAlternatives;
    const defaultLimit=Number(state.cartQuote?.smart_pabili_default_price_increase_limit_pct??20);if(spPriceLimitPct===null)spPriceLimitPct=String(defaultLimit);
    const input={items:cartPayload(),address:state.address,lat:state.lat,lng:state.lng,payment:state.selectedPayment,preference:spPreference,price_increase_limit_pct:Number(spPriceLimitPct),alternatives};
    const hash=JSON.stringify(input);if(hash!==spRequestHash){spRequestHash=hash;spRequestKey=crypto.randomUUID();sessionStorage.setItem('ayoo_sp_checkout_hash',hash);sessionStorage.setItem('ayoo_sp_checkout_key',spRequestKey);}
    return {request_key:spRequestKey,replacement_preference:spPreference,price_increase_limit_pct:Number(spPriceLimitPct),preapproved_alternatives:alternatives};
  }
  document.addEventListener('change',e=>{if(e.target.id==='spPreference'){spPreference=e.target.value;sessionStorage.setItem('ayoo_sp_preference',spPreference);const fields=document.getElementById('spAlternatives');if(fields)fields.hidden=spPreference!=='preapproved';}if(e.target.id==='spPriceLimit'){spPriceLimitPct=e.target.value;sessionStorage.setItem('ayoo_sp_price_limit_pct',spPriceLimitPct);const value=document.getElementById('spApprovalCeiling');if(value){const estimated=Number(value.dataset.estimated||0);value.textContent=money(estimated*(1+Number(spPriceLimitPct)/100));}}});
  document.addEventListener('input',e=>{const row=e.target.closest('[data-sp-alt-product]');if(!row)return;const name=row.querySelector('[data-sp-alt-name]').value.trim(),quantity=Number(row.querySelector('[data-sp-alt-qty]').value),max_total=Number(row.querySelector('[data-sp-alt-max]').value);if(name&&quantity>0&&max_total>0)spAlternatives[row.dataset.spAltProduct]={name,quantity,max_total};else delete spAlternatives[row.dataset.spAltProduct];sessionStorage.setItem('ayoo_sp_alternatives',JSON.stringify(spAlternatives));});
  function spCheckoutHtml(){const stores=state.cartQuote?.stores||[];if(!stores.some(s=>s.fulfillment_mode==='smart_pabili'))return '';
    const assisted=stores.filter(s=>s.fulfillment_mode==='smart_pabili'),estimated=assisted.reduce((n,s)=>n+Number(s.subtotal||0),0),defaultLimit=Number(state.cartQuote?.smart_pabili_default_price_increase_limit_pct??20);if(spPriceLimitPct===null)spPriceLimitPct=String(defaultLimit);const limit=Number(spPriceLimitPct);
    return '<section class="checkout-summary">'+(stores.some(s=>s.catalog_test)?'<p><strong>TEST ORDER — store QR payment is simulated. No real merchant is paid.</strong></p>':stores.some(s=>s.sandbox)?'<p><strong>PAYMONGO TEST ONLY — no real merchant payment or goods. Use the published PHP25 TEST QR.</strong></p>':'')+'<h3>AYOO Assisted Purchase</h3><p><strong>Estimated prices only.</strong> The official store receipt determines the final item cost. Your approval limit is not an AYOO charge or markup. If the actual cost is lower, the unused amount is returned to AYOO Pay; if it is higher than your limit, the rider must request your approval before buying.</p><p>Choose E-wallet, AYOO Pay with sufficient balance, or COD when available for your verified account.</p>'+assisted.map(s=>'<p>'+esc(s.store_name)+' · estimated items '+money(s.subtotal)+' · purchase handling '+money(s.purchase_handling_fee||0)+' · delivery '+money(s.delivery_fee)+'</p>'+(s.items||[]).map(i=>'<p>'+esc(i.item_name)+' × '+Number(i.quantity)+' '+esc(i.configuration_summary||'')+' · estimated '+money(i.line_total)+'</p>').join('')).join('')+'<label>Allow price increase up to <select id="spPriceLimit">'+[0,10,20,30,50].map(n=>'<option value="'+n+'" '+(n===limit?'selected':'')+'>'+n+'%</option>').join('')+'</select></label><p>Maximum pre-approved merchandise: <strong id="spApprovalCeiling" data-estimated="'+estimated+'">'+money(estimated*(1+limit/100))+'</strong>. This ceiling is not added automatically.</p><label>If an item is unavailable <select id="spPreference"><option value="ask_first" '+(spPreference==='ask_first'?'selected':'')+'>Ask me before changing anything</option><option value="remove_unavailable" '+(spPreference==='remove_unavailable'?'selected':'')+'>Remove the unavailable item and continue</option><option value="preapproved" '+(spPreference==='preapproved'?'selected':'')+'>Use only my exact pre-approved alternative</option></select></label><div id="spAlternatives" '+(spPreference==='preapproved'?'':'hidden')+'>'+stores.flatMap(s=>s.items||[]).map(i=>'<fieldset data-sp-alt-product="'+Number(i.product_id)+'"><legend>Alternative for '+esc(i.item_name)+'</legend><label>Exact replacement name <input data-sp-alt-name maxlength="180" value="'+esc(spAlternatives[i.product_id]?.name||'')+'"></label><label>Maximum quantity <input data-sp-alt-qty type="number" min="1" max="99" value="'+Number(spAlternatives[i.product_id]?.quantity||1)+'"></label><label>Maximum replacement line total (₱) <input data-sp-alt-max type="number" min="0.01" step="0.01" value="'+esc(spAlternatives[i.product_id]?.max_total||'')+'"></label></fieldset>').join('')+'</div></section>';
  }
  function checkoutSummaryHtml(){
    const q=state.cartQuote;if(!q)return '';
    const lines=(q.stores||[]).map(s=>{const purchaseSubtotal=Number(s.purchase_subtotal??s.subtotal);return '<div class="checkout-store-row"><div><b>'+esc(s.store_name)+'</b><small>'+money(purchaseSubtotal)+' items + '+money(s.delivery_fee)+' delivery · '+esc(s.distance_km)+' km road'+(s.long_distance?' · includes rider return allowance':'')+'</small></div><strong>'+money(s.total)+'</strong></div>';}).join('');
    return fulfillmentSummary()+spCheckoutHtml()+'<div class="checkout-summary">'+lines+
      '<div class="checkout-store-row"><span>Food subtotal</span><strong>'+money(q.subtotal)+'</strong></div>'+
      '<div class="checkout-store-row"><span>Delivery fees</span><strong>'+money(q.delivery_fee)+'</strong></div>'+
      '<div class="checkout-store-row"><span>Discounts</span><strong>−'+money(q.discount_amount||0)+'</strong></div>'+
      '<div class="checkout-grand"><span>Total amount to pay</span><b>'+money(q.total)+'</b></div></div>';
  }

  const walletLink=document.getElementById('customerWallet');
  if(walletLink)walletLink.onclick=()=>{location.href=authToken()?'/customer/account.php#ayoo-pay':'/customer/login.php?next='+encodeURIComponent('/customer/account.php#ayoo-pay');};
  function renderCustomerWalletLogin(){
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>AYOO PAY</span><h2>Sign in to your wallet</h2><p>Use your Customer app account.</p></div><form id="walletLoginForm" class="register-form"><label>Email or mobile number<input name="identifier" autocomplete="username" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><p id="walletLoginError" class="register-error"></p><button class="checkout-primary" type="submit">Open AYOO Pay</button></form>';
    $('#walletLoginForm').onsubmit=async e=>{e.preventDefault();const form=e.currentTarget,button=form.querySelector('button');button.disabled=true;try{const login=await jsonPost('/api/v1/auth/login.php',Object.fromEntries(new FormData(form)));localStorage.setItem('ayoo_customer_token',login.data.token);const handoff=await jsonPost('/api/v1/wallet/handoff.php',{},login.data.token);location.href=handoff.data.url;}catch(error){$('#walletLoginError').textContent=error.message;button.disabled=false;}};
  }
  function ayooCheckoutUuid(){
    if(window.crypto?.randomUUID)return window.crypto.randomUUID();
    // getRandomValues works on local HTTP test hosts where randomUUID can be unavailable.
    const b=new Uint8Array(16);window.crypto.getRandomValues(b);b[6]=(b[6]&15)|64;b[8]=(b[8]&63)|128;
    const v=Array.from(b,x=>x.toString(16).padStart(2,'0')).join('');
    return v.slice(0,8)+'-'+v.slice(8,12)+'-'+v.slice(12,16)+'-'+v.slice(16,20)+'-'+v.slice(20);
  }
  async function startCheckout(){
    if(!state.cart.length)return;
    if(!state.phase3CheckoutKey)state.phase3CheckoutKey=ayooCheckoutUuid();
    if(state.fulfillmentMethod==='delivery'&&(state.lat===null||state.lng===null)){closeCart();openLocation();return;}
    if(!state.cartQuote&&!state.cartQuoteBusy)await refreshCartQuote();
    if(!state.cartQuote||state.cartQuote.error){renderCart();return;}
    closeCart();renderPaymentStep();openCheckout();
  }

  function paymentIconHtml(method){
    const meta=paymentMeta[method]||paymentMeta.cod;
    return meta.icon?'<span class="payment-brand"><img src="'+esc(meta.icon)+'" alt=""></span>':'<span class="payment-brand cod-brand">₱</span>';
  }

  async function renderPaymentStep(){
    const q=state.cartQuote;
    $('#checkoutContent').innerHTML='<p>Checking payment options…</p>';
    let codAvailable=false,codIdentityStatus='missing',paymentPolicyMessage='Log in with a verified Valid ID to use COD.';
    if(state.fulfillmentMethod!=='delivery'){
      paymentPolicyMessage='Cash on Delivery is available for delivery orders only. Switch from Pickup to Delivery.';
    }else try{
      const policy=await AyooCustomerAuth.request('payment-options.php',{method:'POST',data:{delivery_latitude:state.lat,delivery_longitude:state.lng}});
      codAvailable=policy.cod_available===true;
      codIdentityStatus=policy.identity_status||'missing';
      paymentPolicyMessage=policy.message||paymentPolicyMessage;
    }catch(e){paymentPolicyMessage=e.message||paymentPolicyMessage;}
    const shopping=(state.cartQuote?.stores||[]).some(store=>store.fulfillment_mode==='smart_pabili');
    const secureShopping=(state.cartQuote?.stores||[]).some(store=>store.secure_model2);
    const sandboxShopping=(state.cartQuote?.stores||[]).some(store=>store.sandbox===true);
    let walletBalance=null;
    if(authToken())try{const wallet=await jsonGet('/api/v1/wallet/index.php',true);walletBalance=Math.max(0,Number(wallet?.data?.balance_cents||0)/100);}catch(_error){walletBalance=0;}
    const walletInsufficient=walletBalance!==null&&walletBalance+.001<Number(q?.total||0);
    if(state.cart.some(i=>i.catalog_source==='pabili')&&!sandboxShopping){codAvailable=false;paymentPolicyMessage='Pabili catalog orders require verified prepaid payment.';}
    if(!codAvailable&&state.selectedPayment==='cod')state.selectedPayment='wallet';
    if(secureShopping&&state.selectedPayment==='cod'&&!sandboxShopping)state.selectedPayment='wallet';
    const methods=shopping?(secureShopping?(sandboxShopping?['wallet','cod','qrph','gcash','maya','shopeepay','card','bpi','ubp']:['wallet','qrph','gcash','maya','shopeepay','card','bpi','ubp']):['wallet','cod']):['wallet','cod','qrph','gcash','maya','shopeepay','card','bpi','ubp'];
    if(!methods.includes(state.selectedPayment)||(state.selectedPayment==='wallet'&&walletInsufficient)||(state.selectedPayment==='cod'&&!codAvailable))state.selectedPayment=methods.find(method=>(method!=='wallet'||!walletInsufficient)&&(method!=='cod'||codAvailable))||'';
    const options=methods.map(method=>{
      const meta=paymentMeta[method];
      const checked=state.selectedPayment===method;
      const locked=method==='cod'&&!codAvailable;
      if(method==='wallet'&&walletInsufficient)return '<div class="payment-option locked" aria-disabled="true">'+paymentIconHtml(method)+'<div><b>AYOO Pay · '+money(walletBalance)+'</b><small>Insufficient balance. Add funds or choose another payment method.</small></div></div>';
      if(locked)return '<button type="button" class="payment-option locked" data-cod-locked="1" aria-label="Cash on Delivery locked. Open account verification.">'+paymentIconHtml(method)+'<div><b>'+esc(meta.label)+' · Locked</b><small>'+esc(paymentPolicyMessage)+' Tap to open Account Verification.</small></div><em></em></button>';
      return '<label class="payment-option '+(checked?'selected ':'')+'"><input type="radio" name="payment" value="'+method+'" '+(checked?'checked':'')+'>'+paymentIconHtml(method)+'<div><b>'+esc(meta.label)+'</b><small>'+esc(meta.description)+'</small></div><em>'+ (checked?'✓':'') +'</em></label>';
    }).join('');
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>CHECKOUT</span><h2 id="checkoutTitle">Payment</h2><p>'+esc(state.address)+'</p></div>'+multiStoreNotice(q?.store_count||cartStoreCount())+checkoutSummaryHtml()+((q?.stores||[]).some(store=>store.catalog_test)?'<p class="payment-security-note">TEST order. E-wallet uses PayMongo TEST payments. Store QR payment is simulated.</p>':'')+(!codAvailable?'<p class="payment-security-note">'+esc(paymentPolicyMessage)+'</p>':'')+'<div class="payment-options payment-grid">'+options+'</div><p class="payment-security-note">Pay securely with your selected method. AYOO never stores your card number or CVC.</p><button class="checkout-primary" id="checkoutNext" type="button">Continue</button>';
    $$('input[name="payment"]',$('#checkoutContent')).forEach(input=>input.onchange=()=>{
      if(state.selectedPayment!==input.value)state.phase3CheckoutKey=ayooCheckoutUuid();
      state.selectedPayment=input.value;
      $$('.payment-option',$('#checkoutContent')).forEach(label=>{const radio=$('input',label);const on=!!radio?.checked;label.classList.toggle('selected',on);$('em',label).textContent=on?'✓':''});
    });
    const lockedCod=$('[data-cod-locked="1"]',$('#checkoutContent'));
    if(lockedCod)lockedCod.onclick=async()=>{
      if(state.fulfillmentMethod!=='delivery'){
        state.fulfillmentMethod='delivery';localStorage.setItem('ayoo_fulfillment_method','delivery');quoteRevision++;state.cartQuote=null;updateFulfillmentUI();closeCheckout();
        if(state.lat===null||state.lng===null){openLocation();return;}
        await refreshCartQuote();startCheckout();return;
      }
      if(codIdentityStatus!=='approved')location.assign(authToken()?'/customer/account.php#cod-verification':'/customer/login.php?next='+encodeURIComponent('/customer/account.php#cod-verification'));else alert(paymentPolicyMessage);
    };
    $('#checkoutNext').onclick=async()=>{
      if(!state.selectedPayment){alert('Add funds to AYOO Pay or complete account verification to use COD.');return;}
      const b=$('#checkoutNext');b.disabled=true;b.textContent='Checking account…';
      const user=await verifyBrowserCustomer();
      if(user){state.checkoutUser=user;await proceedSelectedPayment(user)}else renderCheckoutAccountChoice();
    };
  }

  function renderCheckoutAccountChoice(){const next=encodeURIComponent('/?resume_checkout=1');$('#checkoutContent').innerHTML='<div class="checkout-head"><h2>Continue with your AYOO account</h2><p>Your cart and chosen time are saved.</p></div><div class="checkout-account-options"><a href="/customer/login.php?next='+next+'">Log in</a><a href="/customer/register.php?next='+next+'">Create an account</a></div>'; }
  const registrationDraft=AyooRegistrationDraft.open('customer',window.AYOO_ENVIRONMENT||'default');
  function renderRegistrationStep(){
    const online=state.selectedPayment!=='cod';
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>ONE-TIME REGISTRATION</span><h2 id="checkoutTitle">Tell us who will receive it</h2><p>Registration and online payment do not require ID verification.</p></div>'+multiStoreNotice(state.cartQuote?.store_count||cartStoreCount())+'<form id="browserRegisterForm" class="register-form"><div class="register-name-row"><label>First name<input id="regFirstName" autocomplete="given-name" required></label><label>Last name<input id="regLastName" autocomplete="family-name" required></label></div><label>Email <small>(optional)</small><input id="regEmail" type="email" autocomplete="email" placeholder="name@email.com"></label><label>Cellphone number<input id="regPhone" type="tel" inputmode="tel" autocomplete="tel" placeholder="09XXXXXXXXX" required></label><label>Deliver to<input id="regAddress" value="'+esc(state.address)+'" readonly></label><div id="regError" class="register-error"></div><button class="checkout-primary" id="registerOrderBtn" type="submit">'+(online?'Register & continue':'Register & place order')+'</button></form>';
    registrationDraft.attach($('#browserRegisterForm'));
    $('#browserRegisterForm').onsubmit=registerAndOrder;
  }

  async function imageFileToDataUrl(file){
    if(!file)throw new Error('Take a photo or upload one valid ID.');
    if(file.size>12*1024*1024)throw new Error('ID photo is too large. Please use a smaller photo.');
    const raw=await new Promise((resolve,reject)=>{const fr=new FileReader();fr.onload=()=>resolve(String(fr.result||''));fr.onerror=()=>reject(new Error('Unable to read ID photo.'));fr.readAsDataURL(file)});
    if(!file.type.startsWith('image/'))return raw;
    try{
      const img=await new Promise((resolve,reject)=>{const im=new Image();im.onload=()=>resolve(im);im.onerror=reject;im.src=raw});
      const max=1600,scale=Math.min(1,max/Math.max(img.width,img.height));
      const c=document.createElement('canvas');c.width=Math.max(1,Math.round(img.width*scale));c.height=Math.max(1,Math.round(img.height*scale));
      c.getContext('2d').drawImage(img,0,0,c.width,c.height);return c.toDataURL('image/jpeg',.82);
    }catch(e){return raw}
  }

  async function registerAndOrder(e){
    e.preventDefault();const btn=$('#registerOrderBtn'),err=$('#regError');err.textContent='';btn.disabled=true;btn.textContent='Creating account…';
    try{
      const j=await jsonPost('/api/v1/browser/register.php',{
        first_name:$('#regFirstName').value.trim(),last_name:$('#regLastName').value.trim(),email:$('#regEmail').value.trim(),phone:$('#regPhone').value.trim(),
        address:state.address,latitude:state.lat,longitude:state.lng
      });
      AyooCustomerAuth.signedIn(j.data);
      await registrationDraft.clear();
      state.checkoutUser=j.data?.user||null;
      await proceedSelectedPayment(state.checkoutUser||{});
    }catch(ex){err.textContent=ex.message;btn.disabled=false;btn.textContent=state.selectedPayment==='cod'?'Register & place order':'Register & continue';}
  }

  async function proceedSelectedPayment(user){
    state.checkoutUser=user||state.checkoutUser||{};
    if(['cod','wallet'].includes(state.selectedPayment)){await submitCheckout();return;}
    if(state.selectedPayment==='card'){renderCardPaymentForm();return;}
    renderProviderConfirmation(state.selectedPayment);
  }

  function renderProviderConfirmation(method){
    const meta=paymentMeta[method]||paymentMeta.gcash;
    const action=method==='qrph'?'Generate QR Ph':'Continue to '+meta.label;
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>SECURE ONLINE PAYMENT</span><h2 id="checkoutTitle">'+esc(meta.label)+'</h2><p>'+esc(meta.description)+'</p></div>'+checkoutSummaryHtml()+'<div class="provider-confirm">'+paymentIconHtml(method)+'<div><b>'+esc(meta.label)+'</b><small>Amount to pay</small><strong>'+money(state.cartQuote?.total||0)+'</strong></div></div><p class="payment-security-note">Approve the payment in your selected wallet or bank. AYOO confirms payment before placing your order.</p><div class="payment-actions"><button class="checkout-secondary" id="backPayment" type="button">Back</button><button class="checkout-primary no-top" id="startOnlinePayment" type="button">'+esc(action)+'</button></div>';
    $('#backPayment').onclick=renderPaymentStep;
    $('#startOnlinePayment').onclick=()=>beginPaymongoPayment(method,null);
  }

  function renderCardPaymentForm(){
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>SECURE CARD PAYMENT</span><h2 id="checkoutTitle">Visa & Mastercard</h2><p>Card details are handled by our secure payment processor. AYOO does not store them.</p></div>'+checkoutSummaryHtml()+'<form id="cardPaymentForm" class="card-payment-form"><label>Card number<input id="cardNumber" type="text" inputmode="numeric" autocomplete="cc-number" maxlength="23" placeholder="1234 5678 9012 3456" required></label><div class="card-form-row"><label>Expiration date<input id="cardExpiry" type="text" inputmode="numeric" autocomplete="cc-exp" maxlength="7" placeholder="MM/YY" required></label><label>3-digit security code<input id="cardCvc" type="password" inputmode="numeric" autocomplete="cc-csc" maxlength="3" placeholder="CVC" required></label></div><div id="cardError" class="register-error"></div><div class="payment-actions"><button class="checkout-secondary" id="backPayment" type="button">Back</button><button class="checkout-primary no-top" id="payCardBtn" type="submit">Pay '+money(state.cartQuote?.total||0)+'</button></div></form>';
    $('#backPayment').onclick=renderPaymentStep;
    $('#cardNumber').addEventListener('input',e=>{const digits=e.target.value.replace(/\D/g,'').slice(0,19);e.target.value=digits.replace(/(.{4})/g,'$1 ').trim()});
    $('#cardExpiry').addEventListener('input',e=>{let d=e.target.value.replace(/\D/g,'').slice(0,6);if(d.length>2)d=d.slice(0,2)+'/'+d.slice(2);e.target.value=d});
    $('#cardCvc').addEventListener('input',e=>{e.target.value=e.target.value.replace(/\D/g,'').slice(0,3)});
    $('#cardPaymentForm').onsubmit=e=>{e.preventDefault();const err=$('#cardError');err.textContent='';try{const details=readCardDetails();beginPaymongoPayment('card',details)}catch(ex){err.textContent=ex.message}};
  }

  function readCardDetails(){
    const card_number=$('#cardNumber').value.replace(/\D/g,'');
    const exp=$('#cardExpiry').value.trim().match(/^(\d{1,2})\s*\/\s*(\d{2}|\d{4})$/);
    const cvc=$('#cardCvc').value.replace(/\D/g,'');
    if(card_number.length<13||card_number.length>19)throw new Error('Enter a valid card number.');
    if(!exp)throw new Error('Enter expiration date as MM/YY.');
    const exp_month=Number(exp[1]);let exp_year=Number(exp[2]);if(exp_year<100)exp_year+=2000;
    if(exp_month<1||exp_month>12)throw new Error('Enter a valid expiration month.');
    if(cvc.length!==3)throw new Error('Enter the 3-digit security code.');
    return {card_number,exp_month,exp_year,cvc};
  }

  function paymongoBilling(user){
    const billing={};
    if(user&&user.name)billing.name=safeText(user.name);
    if(user&&user.email)billing.email=safeText(user.email);
    if(user&&user.phone)billing.phone=safeText(user.phone);
    return billing;
  }

  async function paymongoPublicPost(url,publicKey,payload){
    const r=await fetch(url,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','Authorization':'Basic '+btoa(publicKey+':')},body:JSON.stringify(payload)});
    let j={};try{j=await r.json()}catch(e){}
    if(!r.ok){const detail=j?.errors?.[0]?.detail||j?.errors?.[0]?.code||'payment provider payment request failed.';throw new Error(detail)}
    return j;
  }

  function openSecurePaymentWindow(label){
    const w=window.open('about:blank','ayooSecurePayment','popup=yes,width=520,height=760,menubar=no,toolbar=no,location=yes,resizable=yes,scrollbars=yes');
    if(w){try{w.document.write('<!doctype html><title>AYOO Payment</title><body style="font-family:Arial,sans-serif;display:grid;place-items:center;min-height:90vh;color:#4b3f56"><div style="text-align:center"><b>Connecting to '+esc(label)+'</b><p>Please wait…</p></div></body>');w.document.close()}catch(e){}}
    return w;
  }

  async function beginPaymongoPayment(method,cardDetails){
    const meta=paymentMeta[method]||paymentMeta.gcash;
    const needsPopup=method!=='qrph';
    const popup=needsPopup?openSecurePaymentWindow(meta.label):null;
    const root=$('#checkoutContent');
    root.innerHTML='<div class="checkout-processing"><span class="checkout-spinner"></span><h2>Connecting to '+esc(meta.label)+'…</h2><p>Creating a secure payment provider payment session.</p></div>';
    try{
      const fresh=await jsonPost('/api/v1/browser/cart_quote.php',{...fulfillmentPayload(),items:cartPayload(),delivery_latitude:state.lat,delivery_longitude:state.lng,payment_method:method},true);
      state.cartQuote=fresh.data||state.cartQuote;
      state.phase3CheckoutKey=ayooCheckoutUuid();
      const start=await jsonPost('/api/v1/browser/payments/start.php',{...fulfillmentPayload(),items:cartPayload(),delivery_address:state.address,delivery_latitude:state.lat,delivery_longitude:state.lng,quoted_total:state.cartQuote?.total,checkout_request_id:state.phase3CheckoutKey,payment_method:method},true);
      const session=start.data||{};state.paymentSession=session;localStorage.setItem('ayoo_pending_payment_ref',safeText(session.checkout_ref||''));
      if(method==='gcash') {
        const result=await jsonPost('/api/v1/browser/payments/authorize.php',{reference:session.checkout_ref},true);
        const payment=result.data||{};
        if(payment.status==='succeeded'){if(popup&&!popup.closed)popup.close();await checkPaymentStatus(session.checkout_ref,true);return;}
        if(payment.redirect_url){renderRedirectWaiting(session,meta,payment.redirect_url,!!popup);if(popup&&!popup.closed)popup.location.href=payment.redirect_url;startPaymentPolling(session.checkout_ref);return;}
        if(popup&&!popup.closed)popup.close();renderPaymentWaiting(session,meta);startPaymentPolling(session.checkout_ref);return;
      }
      const attrs={type:session.paymongo_payment_method_type};
      if(method==='card')attrs.details=cardDetails;
      if(session.bank_code)attrs.details={bank_code:session.bank_code};
      if(method==='qrph')attrs.expiry_seconds=1800;
      const billing=paymongoBilling(state.checkoutUser||{});if(Object.keys(billing).length)attrs.billing=billing;
      const pm=await paymongoPublicPost('https://api.paymongo.com/v1/payment_methods',session.public_key,{data:{attributes:attrs}});
      const pmId=safeText(pm?.data?.id||'');if(!pmId)throw new Error('payment provider did not return a Payment Method.');
      const attachAttrs={payment_method:pmId,client_key:session.client_key};
      if(method!=='qrph')attachAttrs.return_url=session.return_url;
      const attached=await paymongoPublicPost('https://api.paymongo.com/v1/payment_intents/'+encodeURIComponent(session.payment_intent_id)+'/attach',session.public_key,{data:{attributes:attachAttrs}});
      const a=attached?.data?.attributes||{};
      if(a.status==='succeeded'){
        if(popup&&!popup.closed)popup.close();await checkPaymentStatus(session.checkout_ref,true);return;
      }
      if(a.status==='awaiting_next_action'){
        const qr=a?.next_action?.code?.image_url;
        if(qr){if(popup&&!popup.closed)popup.close();renderQrPayment(session,qr,a?.next_action?.code?.test_url||'');startPaymentPolling(session.checkout_ref);return;}
        const redirect=safeText(a?.next_action?.redirect?.url||'');
        if(redirect){renderRedirectWaiting(session,meta,redirect,!!popup);if(popup&&!popup.closed)popup.location.href=redirect;startPaymentPolling(session.checkout_ref);return;}
      }
      if(a.status==='processing'){
        if(popup&&!popup.closed)popup.close();renderPaymentWaiting(session,meta);startPaymentPolling(session.checkout_ref);return;
      }
      if(popup&&!popup.closed)popup.close();
      const last=a?.last_payment_error?.message||a?.last_payment_error?.code||'Payment could not be started.';throw new Error(last);
    }catch(ex){
      if(popup&&!popup.closed)popup.close();
      root.innerHTML='<div class="checkout-head"><span>PAYMENT NOT STARTED</span><h2 id="checkoutTitle">'+esc(ex.title||'May kailangang ayusin')+'</h2><p>'+esc(ex.message)+'</p></div><button class="checkout-primary" id="retryPayment" type="button">Back to payment methods</button>';
      $('#retryPayment').onclick=renderPaymentStep;
    }
  }

  function renderQrPayment(session,imageUrl,testUrl){
    const modeBadge=session.mode==='test'?'<span class="test-mode-badge">TEST MODE</span>':'';
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>QR PH PAYMENT '+modeBadge+'</span><h2 id="checkoutTitle">Scan to pay</h2><p>Open your bank or e-wallet app, scan this QR Ph code, then complete the payment.</p></div><div class="qr-payment"><img src="'+esc(imageUrl)+'" alt="QR Ph payment code"><b>'+money(session.amount)+'</b><small>Reference '+esc(session.checkout_ref)+'</small></div>'+(session.mode==='test'?'<p class="payment-test-warning">TEST MODE: payment provider advises not to pay a test QR with real money. Use payment provider\'s test simulator when available.</p>':'')+(testUrl?'<a class="checkout-primary payment-link-btn" target="_blank" rel="noopener" href="'+esc(testUrl)+'">Open payment provider test simulator</a>':'')+'<div class="payment-waiting"><span class="mini-spinner"></span><b>Waiting for payment confirmation…</b><small>AYOO will confirm with payment provider before the order is sent to the vendor.</small></div><button class="checkout-secondary full" id="checkPaymentNow" type="button">I already paid — check now</button>';
    $('#checkPaymentNow').onclick=()=>checkPaymentStatus(session.checkout_ref,true);
  }

  function renderRedirectWaiting(session,meta,redirect,popupOpened){
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>SECURE AUTHORIZATION</span><h2 id="checkoutTitle">Complete '+esc(meta.label)+'</h2><p>'+(popupOpened?'A secure payment window has opened. Finish the authorization there, then return here.':'Your browser blocked the payment popup. Use the button below to open the secure authorization page.')+'</p></div><div class="provider-confirm compact">'+paymentIconHtml(session.payment_method)+'<div><b>'+esc(meta.label)+'</b><small>Amount</small><strong>'+money(session.amount)+'</strong></div></div>'+(!popupOpened?'<a class="checkout-primary payment-link-btn" target="ayooSecurePayment" rel="noopener" href="'+esc(redirect)+'">Open secure '+esc(meta.label)+' payment</a>':'')+'<div class="payment-waiting"><span class="mini-spinner"></span><b>Waiting for payment provider confirmation…</b><small>Do not close this AYOO checkout until the order is confirmed.</small></div><button class="checkout-secondary full" id="checkPaymentNow" type="button">Check payment now</button>';
    $('#checkPaymentNow').onclick=()=>checkPaymentStatus(session.checkout_ref,true);
  }

  function renderPaymentWaiting(session,meta){
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>PAYMENT PROCESSING</span><h2 id="checkoutTitle">Confirming '+esc(meta.label)+'</h2><p>Please keep this checkout open while AYOO verifies the payment.</p></div><div class="payment-waiting"><span class="mini-spinner"></span><b>'+money(session.amount)+'</b><small>Reference '+esc(session.checkout_ref)+'</small></div><button class="checkout-secondary full" id="checkPaymentNow" type="button">Check payment now</button>';
    $('#checkPaymentNow').onclick=()=>checkPaymentStatus(session.checkout_ref,true);
  }

  function startPaymentPolling(ref){
    stopPaymentPolling();
    const tick=async()=>{const done=await checkPaymentStatus(ref,false);if(!done&&checkoutModal.classList.contains('open'))state.paymentPollTimer=setTimeout(tick,3000)};
    state.paymentPollTimer=setTimeout(tick,2500);
  }

  async function checkPaymentStatus(ref,showErrors){
    if(!ref||!authToken())return false;
    try{
      const j=await jsonGet('/api/v1/browser/payments/status.php?ref='+encodeURIComponent(ref),true);
      const data=j.data||{};
      if(data.paid&&data.order){
        stopPaymentPolling();localStorage.removeItem('ayoo_pending_payment_ref');
        sessionStorage.removeItem('ayoo_sp_checkout_hash');sessionStorage.removeItem('ayoo_sp_checkout_key');spRequestHash='';spRequestKey='';spAlternatives={};sessionStorage.removeItem('ayoo_sp_alternatives');
      state.cart=[];state.phase3CheckoutKey=null;state.cartQuote=null;localStorage.removeItem('ayoo_web_cart');updateCartCount();
        renderOrderSuccess(data.order);openCheckout();return true;
      }
      if(data.status==='awaiting_payment_method'&&data.last_error){
        stopPaymentPolling();
        $('#checkoutContent').innerHTML='<div class="checkout-head"><span>PAYMENT FAILED</span><h2 id="checkoutTitle">Payment was not completed</h2><p>'+esc(data.last_error)+'</p></div><button class="checkout-primary" id="retryPayment" type="button">Choose payment method</button>';
        $('#retryPayment').onclick=renderPaymentStep;return true;
      }
      return false;
    }catch(ex){
      if(showErrors){const note=$('.payment-waiting small');if(note)note.textContent=ex.message}
      return false;
    }
  }

  async function submitCheckout(){
    const root=$('#checkoutContent');
    if(!authToken()){renderRegistrationStep();return;}
    if(!state.phase3CheckoutKey)state.phase3CheckoutKey=ayooCheckoutUuid();
    root.innerHTML='<div class="checkout-processing"><span class="checkout-spinner"></span><h2>Placing your order…</h2><p>Checking items, delivery fees and notifying each store.</p></div>';
    try{
      const fresh=await jsonPost('/api/v1/browser/cart_quote.php',{...fulfillmentPayload(),items:cartPayload(),delivery_latitude:state.lat,delivery_longitude:state.lng,payment_method:state.selectedPayment},true);
      state.cartQuote=fresh.data||state.cartQuote;
      if(state.selectedPayment==='cod')await refreshCustomerGps();
      if(state.selectedPayment==='wallet'){
        const wallet=await jsonGet('/api/v1/wallet/index.php',true);
        const balance=Math.max(0,Number(wallet?.data?.balance_cents||0)/100);
        const required=Math.max(0,Number(state.cartQuote?.total||0));
        if(balance+.001<required)throw new Error('Insufficient AYOO Pay balance. Available '+money(balance)+', order total '+money(required)+'. Add funds or choose another payment method.');
      }
      const j=await jsonPost('/api/v1/browser/checkout.php',{...spCheckoutData(),...fulfillmentPayload(),...customerGpsPayload(),items:cartPayload(),delivery_address:state.address,delivery_latitude:state.lat,delivery_longitude:state.lng,quoted_total:state.cartQuote?.total,checkout_request_id:state.phase3CheckoutKey,payment_method:state.selectedPayment==='wallet'?'wallet':'cod'},true);
      state.cart=[];state.phase3CheckoutKey=null;state.cartQuote=null;localStorage.removeItem('ayoo_web_cart');updateCartCount();renderOrderSuccess(j.data||{});
    }catch(ex){
      root.innerHTML='<div class="checkout-head"><span>ORDER NOT PLACED</span><h2 id="checkoutTitle">'+esc(ex.title||'May kailangang ayusin')+'</h2><p>'+esc(ex.message)+'</p></div><button class="checkout-primary" id="retryCheckout" type="button">Back to payment methods</button>';
      $('#retryCheckout').onclick=renderPaymentStep;
    }
  }

  function paymentDisplayName(method){return paymentMeta[method]?.short||safeText(method||'Payment').toUpperCase()}

  function renderOrderSuccess(data){
    const orders=Array.isArray(data.orders)?data.orders:[];
    const first=orders[0]||{};const paidOnline=first.payment_status==='paid'&&first.payment_method!=='cod';
    $('#checkoutContent').innerHTML='<div class="order-success"><span class="success-check">✓</span><h2 id="checkoutTitle">'+(paidOnline?'Payment confirmed!':'Order placed!')+'</h2>'+fulfillmentSummary(data)+'<p>'+esc(data.multi_store?'Na-send na ang magkakahiwalay na order sa bawat store.':(orders.some(o=>o.fulfillment_mode==='smart_pabili')?'AYOO is arranging your assisted purchase.':'Na-send na ang order sa vendor.'))+'</p>'+multiStoreNotice(data.store_count||orders.length)+'<div class="success-orders">'+orders.map(o=>'<div><span><b>'+esc(o.store_name)+'</b><small>#'+esc(o.order_no)+' · '+esc(paymentDisplayName(o.payment_method))+'</small></span><span><small>Delivery '+money(o.delivery_fee)+'</small><b>'+money(o.total)+'</b></span></div>').join('')+'</div><div class="success-total"><span>'+(paidOnline?'Total paid online':'Total paid on delivery')+'</span><b>'+money(data.total)+'</b></div><p class="success-note">Track your order in AYOO. Assisted purchases go directly to the AYOO rider workflow.</p><button class="checkout-primary" id="doneCheckout" type="button">Done</button></div>';
    $('#doneCheckout').onclick=()=>{state.selectedPayment='cod';state.paymentSession=null;closeCheckout()};
    window.dispatchEvent(new CustomEvent('ayoo-order-placed',{detail:{orders}}));
  }

  async function renderSelectedService(){
    const meta=serviceMeta[state.service];
    if(!meta)return;
    const section=$('#discoverSection');
    section.classList.remove('is-hidden');
    $('#discoverKicker').textContent=state.address ? 'Delivering to '+state.address : 'Available near you';
    $('#discoverTitle').textContent=meta.title;
    $('#discoverSubtitle').textContent=meta.subtitle;
    const content=$('#discoverContent');

    if(state.service==='pabili'){
      renderPabili(content);
      section.scrollIntoView({behavior:'smooth',block:'start'});
      return;
    }

    content.innerHTML='<div class="loading-card"><span class="loading-dot"></span><b>Finding '+esc(meta.label)+' near you…</b></div>';
    section.scrollIntoView({behavior:'smooth',block:'start'});
    try{
      const data=await getHomeData();
      let stores=Array.isArray(data.stores)?data.stores.filter(s=>serviceStoreMatch(s,state.service)):[];
      stores=withDistance(stores);
      if(state.service==='food') renderFood(content,stores,data,meta);
      else{
        if(state.lat!==null&&state.lng!==null) stores.sort(distanceSort);
        renderStores(content,stores,meta);
      }
    }catch(err){
      content.innerHTML='<div class="empty-card"><b>Items are temporarily unavailable.</b><span>'+esc(err.message||'Please try again later.')+'</span></div>';
    }
  }

  function distanceSort(a,b){
    if(a._distance===null&&b._distance===null)return 0;
    if(a._distance===null)return 1;
    if(b._distance===null)return -1;
    return a._distance-b._distance;
  }

  function allFoodCuisines(data,stores){
    const map=new Map();
    (Array.isArray(data.food_cuisines)?data.food_cuisines:[]).forEach(v=>{const n=safeText(v).trim();if(n)map.set(normalize(n),n)});
    stores.forEach(store=>(store.products||[]).forEach(p=>{const n=safeText(p.category).trim();if(n&&normalize(n)!=='all')map.set(normalize(n),n)}));
    return Array.from(map.values()).sort((a,b)=>a.localeCompare(b,undefined,{sensitivity:'base'}));
  }

  function flattenFood(stores){
    const foods=[];
    stores.forEach(store=>{
      (store.products||[]).forEach(product=>{
        if(!product || !product.is_available) return;
        foods.push(Object.assign({},product,{
          _store:store,
          _distance:store._distance,
          _rating:Number(store.rating||0),
          _isOpen:!!store.is_open
        }));
      });
    });
    return foods;
  }

  function filterAndSortFood(foods){
    let rows=foods.filter(item=>{
      if(!state.foodCuisines.size)return true;
      return state.foodCuisines.has(normalize(item.category));
    });

    if(state.foodSort==='rating'){
      rows.sort((a,b)=>(b._rating-a._rating)||distanceFoodSort(a,b));
    }else if(state.foodSort==='distance'){
      rows.sort(distanceFoodSort);
    }else{
      rows.sort((a,b)=>{
        if(a._isOpen!==b._isOpen)return a._isOpen?-1:1;
        const aPromo=Number(a.promo_price||0)>0?1:0,bPromo=Number(b.promo_price||0)>0?1:0;
        if(aPromo!==bPromo)return bPromo-aPromo;
        if(b._rating!==a._rating)return b._rating-a._rating;
        return distanceFoodSort(a,b);
      });
    }
    return rows;
  }

  function distanceFoodSort(a,b){
    const ad=a._distance,bd=b._distance;
    if(ad===null&&bd===null)return 0;
    if(ad===null)return 1;
    if(bd===null)return -1;
    return ad-bd;
  }

  function renderFood(content,stores,data,meta){
    const foods=flattenFood(stores);
    const cuisines=allFoodCuisines(data,stores);
    const valid=new Set(cuisines.map(normalize));
    state.foodCuisines=new Set(Array.from(state.foodCuisines).filter(x=>valid.has(x)));

    const cuisineHtml=cuisines.length?cuisines.map(c=>{
      const key=normalize(c),checked=state.foodCuisines.has(key)?' checked':'';
      return '<label class="cuisine-check"><input type="checkbox" value="'+esc(c)+'"'+checked+'><span>'+esc(c)+'</span></label>';
    }).join(''):'<p class="filter-empty">No cuisines yet.</p>';

    content.innerHTML=
      '<div class="food-browser">'+
        '<aside class="food-filters" aria-label="Food filters">'+
          '<div class="filter-block"><h3>Sort by</h3>'+
            '<label class="sort-option"><input type="radio" name="foodSort" value="relevance"'+(state.foodSort==='relevance'?' checked':'')+'><span>Relevance</span></label>'+
            '<label class="sort-option"><input type="radio" name="foodSort" value="rating"'+(state.foodSort==='rating'?' checked':'')+'><span>Top rated</span></label>'+
            '<label class="sort-option"><input type="radio" name="foodSort" value="distance"'+(state.foodSort==='distance'?' checked':'')+'><span>Distance</span></label>'+
          '</div>'+
          '<div class="filter-block cuisine-block"><div class="filter-title-row"><h3>Cuisines</h3><button type="button" id="clearCuisineBtn">Clear</button></div><div class="cuisine-list">'+cuisineHtml+'</div></div>'+
        '</aside>'+
        '<section class="food-results"><div class="food-results-head"><b id="foodCount"></b><button class="mobile-filter-btn" id="mobileFilterBtn" type="button">Filters</button></div><div id="foodGrid"></div></section>'+
      '</div>';

    function redraw(){
      const rows=filterAndSortFood(foods);
      const count=$('#foodCount',content);
      if(count)count.textContent=rows.length+' '+(rows.length===1?'item':'items');
      const grid=$('#foodGrid',content);
      if(!rows.length){
        grid.innerHTML='<div class="empty-card food-empty"><b>No food found.</b><span>Try another cuisine or clear the filters.</span></div>';
        return;
      }
      grid.innerHTML='<div class="food-grid">'+rows.map(foodCardHtml).join('')+'</div>';
      $$('[data-food-store]',grid).forEach(btn=>btn.addEventListener('click',()=>showStore(btn.dataset.foodStore,btn.dataset.productId)));
      $$('[data-add-product]',grid).forEach(btn=>btn.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();addProductToCart(btn.dataset.storeId,btn.dataset.addProduct,1)}));
    }

    $$('input[name="foodSort"]',content).forEach(el=>el.addEventListener('change',()=>{state.foodSort=el.value;redraw()}));
    $$('.cuisine-check input',content).forEach(el=>el.addEventListener('change',()=>{
      const key=normalize(el.value);
      if(el.checked)state.foodCuisines.add(key);else state.foodCuisines.delete(key);
      redraw();
    }));
    const clear=$('#clearCuisineBtn',content);
    if(clear)clear.addEventListener('click',()=>{state.foodCuisines.clear();$$('.cuisine-check input',content).forEach(x=>x.checked=false);redraw()});
    const mobileFilter=$('#mobileFilterBtn',content);
    if(mobileFilter)mobileFilter.addEventListener('click',()=>$('.food-filters',content).classList.toggle('mobile-open'));
    redraw();
  }

  function foodCardHtml(item){
    const store=item._store||{};
    const image=isWebp(item.image_url)?item.image_url:serviceMeta.food.icon;
    const fallback=!isWebp(item.image_url)?' fallback':'';
    const distance=typeof item._distance==='number'?item._distance.toFixed(item._distance<10?1:0)+' km':null;
    const regular=Number(item.regular_price||item.price||0);
    const promo=Number(item.promo_price||0);
    const current=Number(item.price||0);
    const priceHtml=promo>0&&promo<regular?'<span class="food-price"><b>₱'+current.toFixed(2)+'</b><del>₱'+regular.toFixed(2)+'</del></span>':'<span class="food-price"><b>₱'+current.toFixed(2)+'</b></span>';
    const meta=[store.rating?'★ '+safeText(store.rating):'',store.delivery_minutes?safeText(store.delivery_minutes):'',distance||''].filter(Boolean).map(x=>'<span>'+esc(x)+'</span>').join('');
    return '<article class="food-card '+(!store.is_open?'is-closed':'')+'">'+
      '<button class="food-card-hit" type="button" data-food-store="'+esc(store.id)+'" data-product-id="'+esc(item.id)+'" aria-label="View '+esc(item.name)+'"></button>'+
      '<div class="food-photo"><img class="'+fallback.trim()+'" src="'+esc(image)+'" alt="'+esc(item.name)+'" loading="lazy">'+(!store.is_open?'<span class="food-closed">'+esc(store.branch_message||operatingLabel(store))+'</span>':'')+'</div>'+
      '<div class="food-card-body"><span class="food-category">'+esc(item.category||'Food')+'</span><h3>'+esc(item.name)+'</h3><p class="food-vendor">'+esc(store.name||'AYOO Food')+'</p><div class="food-card-meta">'+meta+'</div><div class="food-card-bottom">'+priceHtml+'<button class="food-add-btn" type="button" data-add-product="'+esc(item.id)+'" data-store-id="'+esc(store.id)+'" '+(!store.is_open?'disabled':'')+'>'+(cartQty(item.id)>0?'Add more':'Add')+'</button></div></div></article>';
  }

  function renderStores(content,stores,meta){
    if(!stores.length){content.innerHTML='<div class="empty-card"><b>No '+esc(meta.label)+' stores found yet.</b><span>Try another service or change your delivery location.</span></div>';return;}
    const html=stores.slice(0,12).map(store=>{
      const image=isWebp(store.image_url)?store.image_url:meta.icon;
      const fallback=!isWebp(store.image_url)?' fallback':'';
      const distance=typeof store._distance==='number'?' · '+store._distance.toFixed(store._distance<10?1:0)+' km':'';
      return '<article class="store-card"><div class="store-cover"><img class="'+fallback.trim()+'" src="'+esc(image)+'" alt="'+esc(store.name)+'" loading="lazy"><span class="store-status '+(operatingOpen(store)?'open':'closed')+'">'+esc(operatingLabel(store))+'</span></div><div class="store-body"><h3>'+esc(store.name)+'</h3><div class="store-meta"><span>★ '+esc(store.rating||'4.8')+'</span><span>◷ '+esc(store.delivery_minutes||'20–30 mins')+distance+'</span></div><p class="store-address">'+esc(store.address||store.subtitle||'AYOO partner store')+'</p><button class="store-cta" type="button" data-store-id="'+esc(store.id)+'">View store</button></div></article>';
    }).join('');
    content.innerHTML='<div class="store-grid">'+html+'</div>';
    $$('[data-store-id]',content).forEach(btn=>btn.addEventListener('click',()=>showStore(btn.dataset.storeId)));
  }

  function renderPabili(content){
    const saved=localStorage.getItem('ayoo_pabili_item')||'';
    const pickup=localStorage.getItem('ayoo_pabili_pickup')||'';
    content.innerHTML='<div class="pabili-panel"><div class="pabili-form"><label>Ano ang ipapabili mo?<textarea id="pabiliItem" placeholder="Halimbawa: 2 milk tea, vitamins, charger cable…">'+esc(saved)+'</textarea></label><label>Saan bibilhin? <span style="font-weight:500;color:#999">(optional)</span><input id="pabiliPickup" type="text" placeholder="Store or landmark" value="'+esc(pickup)+'"></label><button class="pabili-submit" id="pabiliSaveBtn" type="button">Continue Pabili →</button><div class="pabili-ready" id="pabiliReady">Saved. Ready to continue.</div></div><aside class="pabili-tip"><span>Pabili</span><h3>Sabihin mo lang.</h3><p>Ikaw ang request, AYOO ang aasikaso.</p></aside></div>';
    $('#pabiliSaveBtn').addEventListener('click',()=>{
      const item=$('#pabiliItem').value.trim(),place=$('#pabiliPickup').value.trim();
      if(!item){$('#pabiliItem').focus();return;}
      localStorage.setItem('ayoo_pabili_item',item); localStorage.setItem('ayoo_pabili_pickup',place);
      $('#pabiliReady').classList.add('show');
    });
  }


  function serviceForStore(store){
    const t=normalize(store&&store.type);
    if(t==='mart'||t==='grocery')return 'mart';
    if(t==='pharmacy')return 'pharmacy';
    return 'food';
  }

  function imageUsable(url){return /\.(?:webp|png|jpe?g|gif)(?:\?|$)/i.test(String(url||''))}
  function homeStoreImage(store){
    const service=serviceForStore(store),url=safeText(store&&store.image_url);
    return imageUsable(url)?url:serviceMeta[service].icon;
  }
  function homeProductImage(product,store){
    const url=safeText(product&&product.image_url);
    return imageUsable(url)?url:serviceMeta[serviceForStore(store)].icon;
  }

  function homeStoresWithDistance(){
    return withDistance(Array.isArray(state.homeData?.stores)?state.homeData.stores:[]);
  }

  function estimateDeliveryFee(store){
    const pricing=state.homeData?.pricing||{};
    const key=serviceForStore(store)==='pharmacy'?'pharmacy':'delivery';
    const cfg=pricing[key]||{};
    const base=Number(cfg.base_fee||0),perKm=Number(cfg.per_km||0),min=Number(cfg.min_fee||base||0);
    const distance=typeof store._distance==='number'?store._distance:null;
    const value=Math.max(min,base+(distance===null?0:distance*perKm));
    return Number.isFinite(value)?Math.round(value*100)/100:0;
  }

  function storeRankScore(store){return Number(store?.ranking?.score||0)}
  function storeDistanceValue(store){return typeof store?._distance==='number'?store._distance:Number.POSITIVE_INFINITY}
  function dateValue(v){const t=Date.parse(String(v||''));return Number.isFinite(t)?t:0}
  function isNewVendor(store){return Date.now()-dateValue(store.created_at)<=45*86400000}
  function isPabiliStore(store){return store?.catalog_source==='pabili'||store?.fulfillment_mode==='smart_pabili'}
  function homepageMix(rows,pabiliRows,limit,pabiliSlots,keyFn){
    const key=keyFn||((row)=>String(row?.id||'')),picked=[],seen=new Set();
    const add=row=>{const k=key(row);if(!row||seen.has(k)||picked.length>=limit)return;seen.add(k);picked.push(row)};
    rows.slice(0,Math.max(0,limit-pabiliSlots)).forEach(add);
    pabiliRows.slice(0,pabiliSlots).forEach(add);
    rows.forEach(add);
    return picked;
  }

  function homeVendorCardHtml(store,variant='normal'){
    const image=imageUsable(store.poster_url)?store.poster_url:homeStoreImage(store);
    const fallback=!imageUsable(store.poster_url)&&!imageUsable(store.image_url)?' fallback':'';
    const distance=typeof store._distance==='number'?store._distance.toFixed(store._distance<10?1:0)+' km':'Distance after location';
    const logo=imageUsable(store.logo_url)?'<img class="home-store-logo" src="'+esc(store.logo_url)+'" alt="'+esc(store.name)+' logo">':'<span class="home-store-logo home-store-logo-fallback">'+esc(String(store.name||'AY').trim().slice(0,1).toUpperCase())+'</span>';
    const href=isPabiliStore(store)?'/pabili/?branch='+encodeURIComponent(store.catalog_branch_key||''):'/store/?id='+encodeURIComponent(store.id);
    return '<article class="home-vendor-card '+(!store.is_open?'is-closed':'')+'">'+
      '<a class="home-card-hit" href="'+esc(href)+'" data-home-store="'+esc(store.id)+'" aria-label="Open '+esc(store.name)+'"></a>'+
      '<div class="home-vendor-cover"><img class="'+fallback.trim()+'" src="'+esc(image)+'" alt="'+esc(store.name)+'" loading="lazy">'+
        '<span class="home-open-badge '+(operatingOpen(store)?'open':'closed')+'">'+esc(operatingLabel(store))+'</span></div>'+
      '<div class="home-vendor-body"><div class="home-vendor-summary">'+logo+'<div class="home-vendor-identity"><h4>'+esc(store.name)+'</h4><p>'+esc(store.subtitle||store.address||'AYOO partner store')+'</p></div>'+
      '<div class="home-vendor-metrics"><span class="home-vendor-rating">★ '+Number(store.rating||0).toFixed(1)+(Number(store.review_count||0)>0?' ('+Number(store.review_count)+')':'')+'</span><span>'+esc(distance)+'</span></div></div></div></article>';
  }

  function homeProductCardHtml(product,store,variant='normal'){
    const image=homeProductImage(product,store),fallback=!imageUsable(product.image_url)?' fallback':'';
    const regular=Number(product.regular_price||product.price||0),promo=Number(product.promo_price||0),price=Number(product.price||0);
    const priceHtml=promo>0&&promo<regular?'<b>'+money(price)+'</b><del>'+money(regular)+'</del>':'<b>'+money(price)+'</b>';
    const distance=typeof store._distance==='number'?'<span>'+store._distance.toFixed(store._distance<10?1:0)+' km</span>':'';
    const popular=variant==='popular'&&Number(product.sold_count||0)>0?'<span class="home-product-popular">'+Number(product.sold_count)+' sold</span>':'';
    return '<article class="home-product-card '+(!store.is_open?'is-closed':'')+'">'+
      '<button class="home-card-hit" type="button" data-home-product-store="'+esc(store.id)+'" data-home-product="'+esc(product.id)+'" aria-label="View '+esc(product.name)+'"></button>'+
      '<div class="home-product-photo"><img class="'+fallback.trim()+'" src="'+esc(image)+'" alt="'+esc(product.name)+'" loading="lazy">'+popular+(!store.is_open?'<span class="home-open-badge closed">'+esc(store.branch_message||operatingLabel(store))+'</span>':'')+'</div>'+
      '<div class="home-product-body"><span class="home-product-category">'+esc(product.category||'Item')+'</span><h4>'+esc(product.name)+'</h4><p>'+esc(store.name)+'</p>'+
      '<div class="home-product-meta"><span>★ '+Number(store.rating||0).toFixed(1)+'</span>'+distance+'</div><div class="home-product-bottom"><span class="home-product-price">'+priceHtml+'</span><button type="button" class="home-add-button" data-home-add="'+esc(product.id)+'" data-home-add-store="'+esc(store.id)+'" '+(!store.is_open?'disabled':'')+'>Add</button></div></div></article>';
  }

  function homeSkeleton(count=4){
    return Array.from({length:count},()=>'<div class="home-skeleton-card"><span></span><i></i><i></i><i></i></div>').join('');
  }

  function setHomeSkeletons(){
    $$('[data-home-block]').forEach(row=>{row.innerHTML=homeSkeleton(row.classList.contains('compact-home-row')?2:4)});
  }

  function bindHomeCards(root=document){
    $$('[data-home-store]',root).forEach(btn=>btn.addEventListener('click',()=>openHomeStore(btn.dataset.homeStore)));
    $$('[data-home-product-store]',root).forEach(btn=>btn.addEventListener('click',()=>openHomeStore(btn.dataset.homeProductStore,btn.dataset.homeProduct)));
    $$('[data-home-add]',root).forEach(btn=>btn.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();addProductToCart(btn.dataset.homeAddStore,btn.dataset.homeAdd,1)}));
  }

  function openHomeStore(storeId,productId=null){
    const store=findStore(storeId);if(!store)return;
    if(isPabiliStore(store)){location.assign('/pabili/?branch='+encodeURIComponent(store.catalog_branch_key||''));return;}
    state.service=serviceForStore(store);
    showStore(storeId,productId);
  }

  function renderLandingDiscovery(){
    if(!state.homeData)return;
    const stores=homeStoresWithDistance();
    const openFirst=(a,b)=>Number(b.is_open)-Number(a.is_open);

    const ranked=[...stores].sort((a,b)=>{
      if(Number(b.is_featured)!==Number(a.is_featured))return Number(b.is_featured)-Number(a.is_featured);
      if(Number(b.featured_priority||0)!==Number(a.featured_priority||0))return Number(b.featured_priority||0)-Number(a.featured_priority||0);
      return (storeRankScore(b)-storeRankScore(a))||openFirst(a,b)||storeDistanceValue(a)-storeDistanceValue(b);
    });
    const pabiliStores=ranked.filter(isPabiliStore);
    const top=homepageMix(ranked,pabiliStores,6,2);

    const foodStores=stores.filter(s=>serviceStoreMatch(s,'food'));
    let nearFood=flattenFood(foodStores).filter(x=>x.is_available);
    nearFood.sort((a,b)=>{
      if(a._isOpen!==b._isOpen)return a._isOpen?-1:1;
      if(state.lat!==null&&state.lng!==null){const d=distanceFoodSort(a,b);if(d!==0)return d;}
      return (b._rating-a._rating)||Number(b.sold_count||0)-Number(a.sold_count||0);
    });
    nearFood=homepageMix(nearFood,nearFood.filter(x=>isPabiliStore(x._store)),8,3,x=>String(x._store?.id)+'|'+String(x.id));

    const allProducts=[];
    stores.forEach(store=>(store.products||[]).forEach(product=>{if(product&&product.is_available)allProducts.push(Object.assign({},product,{_store:store}))}));
    allProducts.sort((a,b)=>{
      const sold=Number(b.sold_count||0)-Number(a.sold_count||0);if(sold!==0)return sold;
      const promoB=Number(b.promo_price||0)>0?1:0,promoA=Number(a.promo_price||0)>0?1:0;if(promoB!==promoA)return promoB-promoA;
      return dateValue(b.updated_at)-dateValue(a.updated_at);
    });
    const popular=homepageMix(allProducts,allProducts.filter(x=>isPabiliStore(x._store)),8,3,x=>String(x._store?.id)+'|'+String(x.id));

    const freshSource=pabiliStores.length?pabiliStores:stores;
    const fresh=[...freshSource].sort((a,b)=>dateValue(b.created_at)-dateValue(a.created_at)).slice(0,4);
    const recommendedSource=pabiliStores.length?pabiliStores:stores;
    const recommended=[...recommendedSource].sort((a,b)=>{
      const o=openFirst(a,b);if(o!==0)return o;
      if(state.lat!==null&&state.lng!==null){const d=storeDistanceValue(a)-storeDistanceValue(b);if(d!==0)return d;}
      return storeRankScore(b)-storeRankScore(a);
    }).slice(0,4);

    const topRow=$('[data-home-block="top-vendors"]');
    const foodRow=$('[data-home-block="food-near-you"]');
    const popularRow=$('[data-home-block="popular-items"]');
    const newRow=$('[data-home-block="new-vendors"]');
    const recRow=$('[data-home-block="recommended"]');
    if(topRow)topRow.innerHTML=top.length?top.map(x=>homeVendorCardHtml(x,'top')).join(''):'<div class="home-empty-state">No vendors yet.</div>';
    if(foodRow)foodRow.innerHTML=nearFood.length?nearFood.map(x=>homeProductCardHtml(x,x._store,'near')).join(''):'<div class="home-empty-state">No available food yet.</div>';
    if(popularRow)popularRow.innerHTML=popular.length?popular.map(x=>homeProductCardHtml(x,x._store,'popular')).join(''):'<div class="home-empty-state">Popular items will appear after orders come in.</div>';
    if(newRow)newRow.innerHTML=fresh.length?fresh.map(x=>homeVendorCardHtml(x,'new')).join(''):'<div class="home-empty-state">No new vendors yet.</div>';
    if(recRow)recRow.innerHTML=recommended.length?recommended.map(x=>homeVendorCardHtml(x,'recommended')).join(''):'<div class="home-empty-state">Set your location to see nearby vendors.</div>';
    bindHomeCards($('#landingBlocks'));
    const loc=$('#homeLocationText');if(loc)loc.textContent=state.address||'Set delivery location';
    if(state.homeSearchQuery) renderVendorSearchResults();
  }

  function searchMatchScore(haystack,query){
    const h=normalize(haystack),q=normalize(query);if(!h||!q)return 0;
    if(h===q)return 100;
    if(h.startsWith(q))return 80;
    if(h.includes(q))return 55;
    const words=q.split(/\s+/).filter(Boolean);if(words.length&&words.every(w=>h.includes(w)))return 40;
    return 0;
  }

  function buildVendorSearchHits(query){
    const stores=homeStoresWithDistance(),hits=[];
    stores.forEach(store=>{
      const storeText=[store.name,store.subtitle,store.address,store.type,(store.categories||[]).join(' ')].join(' ');
      const storeMatch=searchMatchScore(storeText,query);
      if(storeMatch)hits.push({kind:'store',store,score:storeMatch+storeRankScore(store)/10});
      (store.products||[]).forEach(product=>{
        if(!product.is_available)return;
        const productText=[product.name,product.description,product.category,store.name,store.subtitle].join(' ');
        const match=searchMatchScore(productText,query);
        if(match)hits.push({kind:'product',store,product,score:match+(Number(product.sold_count||0)>0?Math.min(15,Number(product.sold_count)):0)});
      });
    });
    if(state.homeSearchSort==='nearest')hits.sort((a,b)=>storeDistanceValue(a.store)-storeDistanceValue(b.store)||b.score-a.score);
    else if(state.homeSearchSort==='rating')hits.sort((a,b)=>Number(b.store.rating||0)-Number(a.store.rating||0)||b.score-a.score);
    else hits.sort((a,b)=>b.score-a.score||Number(b.store.is_open)-Number(a.store.is_open)||storeDistanceValue(a.store)-storeDistanceValue(b.store));
    return hits.slice(0,12);
  }

  function renderVendorSearchResults(){
    const root=$('#vendorSearchResults');if(!root)return;
    const q=state.homeSearchQuery.trim();
    if(!q){root.innerHTML='';root.classList.remove('show');return;}
    if(!state.homeData){root.innerHTML='<div class="search-loading"><span class="mini-spinner"></span> Searching…</div>';root.classList.add('show');return;}
    const hits=buildVendorSearchHits(q);
    if(!hits.length){root.innerHTML='<div class="search-empty"><b>No results for “'+esc(q)+'”</b><span>Try a vendor name, food, product or cuisine.</span></div>';root.classList.add('show');return;}
    root.innerHTML='<div class="search-result-head"><b>'+hits.length+' result'+(hits.length===1?'':'s')+'</b><span>'+esc(state.homeSearchSort==='nearest'?'Nearest':state.homeSearchSort==='rating'?'Top rated':'Most relevant')+'</span></div>'+hits.map(hit=>{
      if(hit.kind==='store'){
        const s=hit.store,img=homeStoreImage(s),distance=typeof s._distance==='number'?s._distance.toFixed(s._distance<10?1:0)+' km':'Set location';
        return '<button type="button" class="search-result-row" data-search-store="'+esc(s.id)+'"><img src="'+esc(img)+'" alt=""><span><b>'+esc(s.name)+'</b><small>'+esc(s.subtitle||s.address||'AYOO vendor')+'</small></span><em>★ '+Number(s.rating||0).toFixed(1)+' · '+esc(distance)+'</em></button>';
      }
      const s=hit.store,p=hit.product,img=homeProductImage(p,s);
      return '<button type="button" class="search-result-row product" data-search-store="'+esc(s.id)+'" data-search-product="'+esc(p.id)+'"><img src="'+esc(img)+'" alt=""><span><b>'+esc(p.name)+'</b><small>'+esc(s.name)+' · '+esc(p.category||'Item')+'</small></span><em>'+money(p.price)+'</em></button>';
    }).join('');
    root.classList.add('show');
    $$('[data-search-store]',root).forEach(btn=>btn.addEventListener('click',()=>{openHomeStore(btn.dataset.searchStore,btn.dataset.searchProduct||null);root.classList.remove('show')}));
  }

  async function initLandingDiscovery(){
    setHomeSkeletons();
    try{await getHomeData();renderLandingDiscovery();}
    catch(err){
      $$('[data-home-block]').forEach(row=>row.innerHTML='<div class="home-empty-state"><b>Can’t load vendors right now.</b><span>'+esc(err.message||'Please refresh and try again.')+'</span></div>');
    }
  }

  function showStore(id,focusProductId=null){
    const selected=findStore(id);if(selected)try{sessionStorage.setItem('ayoo-selected-store-v1:'+id,JSON.stringify({at:Date.now(),location:String(state.lat)+":"+String(state.lng)+":"+state.fulfillmentMethod,store:selected}));}catch(error){}
    location.assign('/store/?id='+encodeURIComponent(id)+(focusProductId?'&product='+encodeURIComponent(focusProductId):''));return;
    if(!state.homeData)return;
    const store=(state.homeData.stores||[]).find(s=>String(s.id)===String(id));
    if(!store)return;
    const meta=serviceMeta[state.service]||serviceMeta.food;
    const products=(store.products||[]).filter(p=>p.is_available);
    const canCart=state.service==='food'||state.service==='mart';
    if(focusProductId){
      products.sort((a,b)=>String(a.id)===String(focusProductId)?-1:String(b.id)===String(focusProductId)?1:0);
    }
    const productHtml=products.length?products.slice(0,24).map(p=>{
      const pimg=isWebp(p.image_url)?p.image_url:meta.icon;
      return '<div class="product-row"><img src="'+esc(pimg)+'" alt="'+esc(p.name)+'" loading="lazy"><div><b>'+esc(p.name)+'</b><small>'+esc(p.category||'Available item')+'</small></div><span class="product-price">₱'+Number(p.price||0).toFixed(2)+'</span>'+(canCart?'<button class="product-add-btn" type="button" data-modal-add="'+esc(p.id)+'" data-store-id="'+esc(store.id)+'" '+(!store.is_open?'disabled':'')+'>Add'+(cartQty(p.id)>0?' · '+cartQty(p.id)+' in cart':'')+'</button>':'')+'</div>';
    }).join(''):'<div class="product-empty">No products listed yet.</div>';

    if(state.service==='food'){
      $('#storeModalContent').innerHTML='<div class="store-modal-head food-modal-head"><div><span class="food-modal-kicker">AYOO Food</span><h2 id="storeModalTitle">'+esc(store.name)+'</h2><p>'+esc(store.address||store.subtitle||'Restaurant')+'</p></div></div><div class="product-list">'+productHtml+'</div><div class="store-modal-foot">Continue in AYOO Customer to place your order.</div>';
    }else{
      const image=isWebp(store.image_url)?store.image_url:meta.icon;
      const fallback=!isWebp(store.image_url)?' fallback':'';
      $('#storeModalContent').innerHTML='<div class="store-modal-head"><div class="store-modal-image"><img class="'+fallback.trim()+'" src="'+esc(image)+'" alt="'+esc(store.name)+'"></div><div><h2 id="storeModalTitle">'+esc(store.name)+'</h2><p>'+esc(store.address||store.subtitle||'AYOO partner store')+'</p></div></div><div class="product-list">'+productHtml+'</div><div class="store-modal-foot">Continue in AYOO Customer to place your order.</div>';
    }
    openStore();
    $$('[data-modal-add]',$('#storeModalContent')).forEach(btn=>btn.addEventListener('click',()=>addProductToCart(btn.dataset.storeId,btn.dataset.modalAdd,1)));
  }

  const homeSearchInput=$('#vendorSearchInput');
  if(homeSearchInput){
    let homeSearchTimer=null;
    homeSearchInput.addEventListener('input',()=>{
      state.homeSearchQuery=homeSearchInput.value;
      clearTimeout(homeSearchTimer);
      homeSearchTimer=setTimeout(renderVendorSearchResults,90);
    });
    homeSearchInput.addEventListener('focus',()=>{if(state.homeSearchQuery.trim())renderVendorSearchResults()});
  }
  const homeSearchClear=$('#vendorSearchClear');
  if(homeSearchClear)homeSearchClear.addEventListener('click',()=>{state.homeSearchQuery='';if(homeSearchInput){homeSearchInput.value='';homeSearchInput.focus()}renderVendorSearchResults()});
  $$('[data-home-sort]').forEach(btn=>btn.addEventListener('click',()=>{
    state.homeSearchSort=btn.dataset.homeSort||'relevance';
    $$('[data-home-sort]').forEach(x=>x.classList.toggle('active',x===btn));
    renderVendorSearchResults();
  }));
  const homeLocationBtn=$('#homeLocationBtn');if(homeLocationBtn)homeLocationBtn.addEventListener('click',openLocation);
  $$('[data-browse-service]').forEach(btn=>btn.addEventListener('click',()=>chooseService(btn.dataset.browseService)));
  document.addEventListener('click',e=>{
    const shell=$('#vendorSearchShell');const root=$('#vendorSearchResults');
    if(shell&&root&&!shell.contains(e.target))root.classList.remove('show');
  });

  $$('.service-choice,[data-service]').forEach(btn=>btn.addEventListener('click',()=>chooseService(btn.dataset.service)));
  $('#headerLocationBtn').addEventListener('click',openLocation);
  $('#heroLocationBtn').addEventListener('click',openLocation);
  $('#cartBtn').addEventListener('click',openCart);
  $('#changeServiceBtn').addEventListener('click',()=>document.querySelector('#services').scrollIntoView({behavior:'smooth',block:'center'}));
  $$('[data-close-location]').forEach(x=>x.addEventListener('click',closeLocation));
  $$('[data-close-store]').forEach(x=>x.addEventListener('click',closeStore));
  $$('[data-close-cart]').forEach(x=>x.addEventListener('click',closeCart));
  $$('[data-close-checkout]').forEach(x=>x.addEventListener('click',closeCheckout));

  $('#saveAddressBtn').addEventListener('click',()=>{
    const value=addressInput.value.trim();
    if(value.length<3){locationStatus.textContent='Please enter your delivery address or a nearby landmark.';addressInput.focus();return;}
    if(selectedAddress && normalize(selectedAddress.formatted)===normalize(value) && selectedAddress.lat!==null && selectedAddress.lng!==null){
      persistLocation(selectedAddress.formatted,Number(selectedAddress.lat),Number(selectedAddress.lng));
    }else{
      persistLocation(value,null,null);
    }
    closeLocation(); if(state.service)renderSelectedService();
  });

  addressInput.addEventListener('input',()=>{
    selectedAddress=null;
    const query=addressInput.value.trim();
    clearTimeout(addressDebounce);
    if(query.length<3){hideAddressSuggestions();locationStatus.textContent='';return;}
    locationStatus.textContent='Searching addresses…';
    addressDebounce=setTimeout(()=>fetchAddressSuggestions(query),120);
  });

  addressInput.addEventListener('keydown',e=>{
    if(addressSuggestions.classList.contains('show')&&suggestionRows.length){
      if(e.key==='ArrowDown'){e.preventDefault();activeSuggestion=Math.min(activeSuggestion+1,suggestionRows.length-1);}
      else if(e.key==='ArrowUp'){e.preventDefault();activeSuggestion=Math.max(activeSuggestion-1,0);}
      else if(e.key==='Escape'){hideAddressSuggestions();return;}
      else if(e.key==='Enter'&&activeSuggestion>=0){e.preventDefault();chooseAddressSuggestion(activeSuggestion);return;}
      else if(e.key==='Enter'){e.preventDefault();chooseAddressSuggestion(0);return;}
      if(e.key==='ArrowDown'||e.key==='ArrowUp'){
        $$('.address-suggestion',addressSuggestions).forEach((btn,i)=>btn.classList.toggle('active',i===activeSuggestion));
        return;
      }
    }
    if(e.key==='Enter'){e.preventDefault();$('#saveAddressBtn').click();}
  });

  addressSuggestions.addEventListener('mousedown',e=>{
    const btn=e.target.closest('[data-address-index]');
    if(!btn)return;
    e.preventDefault();
    chooseAddressSuggestion(Number(btn.dataset.addressIndex));
  });

  $('#gpsBtn').addEventListener('click',()=>{
    if(!navigator.geolocation){locationStatus.textContent='Location access is not supported by this browser.';return;}
    locationStatus.textContent='Getting your current location…';
    navigator.geolocation.getCurrentPosition(async pos=>{
      try{
        await setDeliveryPin(pos.coords.latitude,pos.coords.longitude,{zoom:18,reverse:true,status:'GPS found. Updating address…'});
        locationStatus.textContent='GPS location found. Adjust the pin if needed, then use this location.';
      }catch(err){
        selectedAddress={formatted:'Current location',lat:pos.coords.latitude,lng:pos.coords.longitude};
        locationStatus.textContent='GPS location found. You can use this location.';
      }
    },()=>{locationStatus.textContent='Could not access your location. You can enter an address instead.';},{enableHighAccuracy:true,timeout:12000,maximumAge:60000});
  });

  window.addEventListener('message',e=>{if(e.origin!==location.origin)return;const d=e.data||{};if(d.type==='ayoo-paymongo-return'&&d.ref){openCheckout();checkPaymentStatus(String(d.ref),true);startPaymentPolling(String(d.ref));}});

  const returnedPaymentRef=new URLSearchParams(location.search).get('payment_ref');
  if(returnedPaymentRef&&authToken()){
    history.replaceState(null,'',location.pathname+location.hash);
    setTimeout(()=>{openCheckout();$('#checkoutContent').innerHTML='<div class="checkout-processing"><span class="checkout-spinner"></span><h2>Checking payment…</h2><p>Confirming the payment provider transaction before placing your order.</p></div>';checkPaymentStatus(returnedPaymentRef,true);startPaymentPolling(returnedPaymentRef)},120);
  }

  document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeLocation();closeStore();closeCart();closeCheckout();}});
  if(new URLSearchParams(location.search).get('resume_checkout')==='1'&&authToken()&&state.cart.length){history.replaceState(null,'',location.pathname);refreshCartQuote().then(()=>startCheckout());}
  window.AyooWeb={restoreRecovery:restoreCancelledRecovery,openCustomPabili(){state.service='pabili';renderSelectedService();},async changeBranch(previous,next){const data=await getHomeData(true);const old=(data.all_stores||[]).find(s=>String(s.id)===String(previous));const target=(data.all_stores||[]).find(s=>String(s.id)===String(next));if(!target||(!target.branch_eligible&&target.catalog_source!=='pabili'))return false;const ids=new Set((data.all_stores||[]).filter(s=>s.brand_slug===old?.brand_slug).map(s=>String(s.id)));if(state.cart.some(i=>ids.has(String(i.store_id)))){if(!confirm('Change branch? Items from this brand will be removed. Review the new branch menu and prices.'))return false;state.cart=state.cart.filter(i=>!ids.has(String(i.store_id)));saveCart();}return true;},getHomeData,add:addProductToCart,addConfigured:addConfiguredToCart,change:changeCartQty,openCart,get cart(){return state.cart;},get quote(){return state.cartQuote;},get location(){return {address:state.address,lat:state.lat,lng:state.lng};},get fulfillment(){return {method:state.fulfillmentMethod,scheduled:state.scheduledFor};},label:fulfillmentLabel};
  let hoursRefreshBusy=false;
  async function refreshBranchHours(){if(document.hidden||hoursRefreshBusy||!state.homeData)return;hoursRefreshBusy=true;try{const response=await fetch('/api/v1/brands/hours.php',{cache:'no-store',headers:{Accept:'application/json'}});if(!response.ok)return;const json=await response.json();if(!json.success)return;const updates=new Map((json.data?.stores||[]).map(s=>[String(s.id),s]));let reopened=false;for(const store of state.homeData.all_stores||[]){const update=updates.get(String(store.id));if(!update)continue;if(update.operating_is_open===true&&store.operating_is_open===false)reopened=true;Object.assign(store,update);if(update.operating_is_open!==true){store.is_open=false;store.branch_eligible=false;store.branch_message=update.operating_label;for(const product of store.products||[])product.is_available=false;}}if(reopened){state.homeData=null;await getHomeData();}if(document.body.dataset.pabiliCatalog){const groups=new Map();for(const store of state.homeData.all_stores||[]){const old=groups.get(store.brand_slug);if(!old||(Number(store.operating_is_open===true)>Number(old.operating_is_open===true))||(store.operating_is_open===old.operating_is_open&&(store.branch_route_km??Infinity)<(old.branch_route_km??Infinity)))groups.set(store.brand_slug,store);}state.homeData.stores=[...groups.values()];}renderLandingDiscovery();window.dispatchEvent(new Event('ayoo-store-status-updated'));}catch(error){}finally{hoursRefreshBusy=false;}}
  setInterval(refreshBranchHours,60000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)void refreshBranchHours();});
  window.dispatchEvent(new Event('ayoo-web-ready'));
  updateLocationUI();
  updateCartCount();
  initLandingDiscovery();
  if(state.cart.length)scheduleCartQuote();
  const initialService=new URLSearchParams(location.search).get('service');if(initialService&&!document.body.dataset.storeId)chooseService(initialService);
})();
