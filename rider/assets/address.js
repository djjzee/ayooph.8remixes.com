(() => {
  'use strict';
  const input=document.getElementById('address'), list=document.getElementById('suggestions'), status=document.getElementById('status');
  let map, marker, geocoder, places, token, seq=0, revision=0, timer, resolveTimer, selected=null, pendingSelection=null, restoredNative=null;
  const draftRole=new URLSearchParams(location.search).get('draft');const safeDraft=draftRole&&/^[a-z0-9-]{1,50}$/i.test(draftRole)?draftRole:'rider';const draftKey='ayoo.'+safeDraft+'.address.v1';
  try{input.value=JSON.parse(localStorage.getItem(draftKey)||'null')?.text || '';}catch(_){}
  function saveAddress(){try{localStorage.setItem(draftKey,JSON.stringify({text:input.value,selected}));}catch(_){}}
  function publish(value) { parent.postMessage({type:'ayoo-rider-address',...value},location.origin); if(window.RiderAddress) window.RiderAddress.selected(JSON.stringify(value)); }
  function invalidate() { revision++; selected=null; publish({address:input.value,lat:null,lng:null}); }
  function select(lat,lng,address) {
    invalidate(); const version=revision; status.textContent=''; list.replaceChildren();clearTimeout(timer);seq++;
    const point={lat,lng}; marker.setPosition(point); map.panTo(point); map.setZoom(16);
    pendingSelection=(async()=>{
      try {
        if(!address) { const result=await geocoder.geocode({location:point,region:'PH'}); address=result.results.find(place=>place.address_components?.some(part=>part.types.includes('country')&&part.short_name==='PH'))?.formatted_address; }
        if(version!==revision)return null;
        if(!address)throw Error('Choose a nearby address.');
        input.value=address;selected={address,lat,lng};publish(selected);saveAddress();return selected;
      }catch(e){if(version===revision)status.textContent='Unable to find this address. Try another pin.';return null;}
    })();
    return pendingSelection;
  }
  window.resolveRiderAddress=async()=>{
    if(selected)return selected;
    if(pendingSelection)await pendingSelection;
    if(selected)return selected;
    if(!geocoder || !map)throw Error('The map is still loading. Please try again.');
    const query=input.value.trim(), version=revision;
    if(!query)throw Error('Enter your address or choose a map pin.');
    clearTimeout(timer);seq++;list.replaceChildren();status.textContent='Checking address…';
    try {
      const result=await geocoder.geocode({address:query,componentRestrictions:{country:'PH'},region:'PH',bounds:map.getBounds()});
      if(version!==revision){if(pendingSelection)await pendingSelection;if(selected)return selected;throw Error('Address changed. Please try Next again.');}
      const place=result.results[0];
      if(!place)throw Error('Address not found. Choose an address suggestion or map pin.');
      const point=place.geometry.location;
      const value=await select(point.lat(),point.lng(),place.formatted_address);
      if(!value)throw Error('Choose an address suggestion or map pin.');
      return value;
    }catch(e){status.textContent='Address not found. Choose a suggestion or map pin.';throw Error(e.message?.startsWith('Address') ? e.message : status.textContent);}
  };
  window.addEventListener('message',async event=>{
    if(event.origin!==location.origin || event.source!==parent)return;
    if(event.data?.type==='ayoo-clear-address'){localStorage.removeItem(draftKey);return;}
    if(event.data?.type!=='ayoo-resolve-address')return;
    const requestId=event.data.requestId;
    try{const value=await window.resolveRiderAddress();parent.postMessage({type:'ayoo-rider-address-result',requestId,...value},location.origin);}
    catch(e){parent.postMessage({type:'ayoo-rider-address-result',requestId,error:e.message},location.origin);}
  });
  // Android uses the same resolver and receives the completed result on its bridge.
  window.confirmRiderAddress=async()=>{
    try{const value=await window.resolveRiderAddress();window.RiderAddress?.resolved(JSON.stringify(value));}
    catch(e){window.RiderAddress?.resolved(JSON.stringify({error:e.message}));}
  };
  async function restore(value){if(Number.isFinite(value.lat)&&Number.isFinite(value.lng))return select(value.lat,value.lng,value.address);invalidate();input.value=value.address||'';saveAddress();if(input.value.trim())try{await window.resolveRiderAddress();}catch(_){};}
  window.restoreRiderAddress=value=>{if(map)restore(value);else restoredNative=value;};
  window.initRiderMap=async () => {
    try {
      const [maps,geo,lib]=await Promise.all([google.maps.importLibrary('maps'),google.maps.importLibrary('geocoding'),google.maps.importLibrary('places')]);
      places=lib; geocoder=new geo.Geocoder(); map=new maps.Map(document.getElementById('map'),{center:{lat:8.228,lng:124.245},zoom:13,mapTypeControl:false,streetViewControl:false,fullscreenControl:false});
      marker=new google.maps.Marker({map,position:map.getCenter(),draggable:true});
      marker.addListener('dragstart',invalidate);
      marker.addListener('dragend',()=>select(marker.getPosition().lat(),marker.getPosition().lng()));
      map.addListener('click',e=>select(e.latLng.lat(),e.latLng.lng()));
      try{const saved=restoredNative ? {selected:restoredNative} : JSON.parse(localStorage.getItem(draftKey)||'null');if(saved?.selected)await restore(saved.selected);else if(saved?.text)input.value=saved.text;}catch(_){}
    }catch(e){status.textContent='Unable to load the map. Please reload.';}
  };
  input.addEventListener('input',()=>{
    invalidate();saveAddress(); clearTimeout(timer);list.replaceChildren(); const requestId=++seq;
    clearTimeout(resolveTimer);
    const typedAddress=input.value.trim();
    if(typedAddress.length>=7 && geocoder && map){
      // A complete typed address should move the pin without requiring a second tap.
      // A stale result is ignored if the vendor keeps typing or chooses a suggestion.
      resolveTimer=setTimeout(async()=>{
        if(requestId!==seq)return;
        try{
          status.textContent='Finding address…';
          const result=await geocoder.geocode({address:typedAddress,componentRestrictions:{country:'PH'},region:'PH',bounds:map.getBounds()});
          if(requestId!==seq)return;
          const place=result.results[0];
          if(place)await select(place.geometry.location.lat(),place.geometry.location.lng(),place.formatted_address);
        }catch(_){
          if(requestId===seq)status.textContent='Choose an address suggestion or map pin.';
        }
      },900);
    }
    if(input.value.trim().length<3 || !places)return;
    timer=setTimeout(async()=>{try{
      token ||= new places.AutocompleteSessionToken();
      const result=await places.AutocompleteSuggestion.fetchAutocompleteSuggestions({input:input.value,sessionToken:token,includedRegionCodes:['ph'],region:'ph',language:'en'});
      if(requestId!==seq)return;
      list.replaceChildren();
      for(const suggestion of result.suggestions.slice(0,5)){
        const prediction=suggestion.placePrediction;if(!prediction)continue;
        const button=document.createElement('button');button.type='button';button.textContent=prediction.text.toString();
        button.onclick=async()=>{const version=++seq;invalidate();list.replaceChildren();try{const place=prediction.toPlace();await place.fetchFields({fields:['formattedAddress','location']});if(version!==seq)return;token=null;await select(place.location.lat(),place.location.lng(),place.formattedAddress);}catch(e){status.textContent='Unable to select address. Try again.';}};
        list.append(button);
      }
    }catch(e){if(requestId===seq)status.textContent='Address search unavailable. Choose your location on the map.';}},300);
  });
  document.getElementById('current').onclick=()=>{
    if(!map)return;
    if(window.RiderAddress){window.RiderAddress.currentLocation();return;}
    navigator.geolocation?.getCurrentPosition(p=>select(p.coords.latitude,p.coords.longitude),()=>{status.textContent='Allow location access or choose an address.';},{enableHighAccuracy:true,timeout:20000});
  };
  window.setRiderLocation=(lat,lng)=>{if(map)select(lat,lng);};
  if(window.AYOO_MAP_KEY){const script=document.createElement('script');script.src='https://maps.googleapis.com/maps/api/js?key='+encodeURIComponent(window.AYOO_MAP_KEY)+'&loading=async&v=weekly&callback=initRiderMap';script.onerror=()=>{status.textContent='Unable to load Google Maps.';};document.head.append(script);}else status.textContent='Google Maps is not configured.';
})();
