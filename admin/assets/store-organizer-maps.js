/* Store Organizer address search and exact pickup pin. */
(() => {
  'use strict';
  const form=document.querySelector('[data-branch-editor]'),node=document.getElementById('soMapsConfig');
  if(!form||!node)return;
  const config=JSON.parse(node.textContent||'{}'),mapNode=form.querySelector('[data-pin-map]'),status=form.querySelector('[data-map-status]'),fallback=form.querySelector('[data-map-fallback]');
  const lat=form.elements.latitude,lng=form.elements.longitude,address=form.elements.address,city=form.elements.city,province=form.elements.province;
  const manualLat=form.querySelector('[data-manual-lat]'),manualLng=form.querySelector('[data-manual-lng]');
  const say=(message,error=false)=>{status.textContent=message;status.dataset.error=error?'1':'0';if(error&&fallback)fallback.hidden=false;};
  const valid=()=>lat.value!==''&&lng.value!==''&&Number.isFinite(Number(lat.value))&&Number.isFinite(Number(lng.value))&&Math.abs(Number(lat.value))<=90&&Math.abs(Number(lng.value))<=180;
  const point=()=>({lat:Number(lat.value),lng:Number(lng.value)});
  if(!config.key){say('Google Maps key is missing. Add the Browser Maps API key in APIs & Keys. Saved coordinates are still preserved.',true);return;}

  window.ayooSoMapsReady=()=>{
    try{
      if(!window.google?.maps?.Map)throw new Error('Maps JavaScript API unavailable');
      const map=new google.maps.Map(mapNode,{center:valid()?point():{lat:12.8797,lng:121.774},zoom:valid()?17:5,streetViewControl:false,mapTypeControl:false,fullscreenControl:true});
      const marker=new google.maps.Marker({map,position:valid()?point():null,draggable:true,title:'Exact rider pickup entrance'});
      const geocoder=new google.maps.Geocoder();let lookupTimer=0,lastLookup='';
      const components=parts=>{for(const part of parts||[]){if(part.types.includes('locality')||part.types.includes('postal_town'))city.value=part.long_name;if(part.types.includes('administrative_area_level_2'))province.value=part.long_name;}};
      const setPoint=(location,zoom=true)=>{const p={lat:Number(typeof location.lat==='function'?location.lat():location.lat),lng:Number(typeof location.lng==='function'?location.lng():location.lng)};lat.value=p.lat.toFixed(7);lng.value=p.lng.toFixed(7);if(manualLat)manualLat.value=lat.value;if(manualLng)manualLng.value=lng.value;marker.setPosition(p);map.setCenter(p);if(zoom)map.setZoom(17);say('Pin placed. Drag it to the exact store entrance if needed, then save branch settings.');};
      const reverse=location=>geocoder.geocode({location},(results,resultStatus)=>{if(resultStatus==='OK'&&results?.[0]){components(results[0].address_components);if(!address.value.trim())address.value=results[0].formatted_address;}});
      const moved=location=>{setPoint(location,false);reverse(point());};
      marker.addListener('dragend',event=>event.latLng&&moved(event.latLng));
      map.addListener('click',event=>event.latLng&&moved(event.latLng));
      const locateAddress=(quiet=false)=>{const value=address.value.trim();if(value.length<6)return;if(value===lastLookup&&valid())return;lastLookup=value;if(!quiet)say('Finding this address…');const query=[value,city.value,province.value,'Philippines'].filter(Boolean).join(', ');geocoder.geocode({address:query,region:'PH'},(results,resultStatus)=>{if(resultStatus!=='OK'||!results?.[0]){if(!quiet)say('Address not found. Try a more complete address or click the map to place the pin.',true);return;}components(results[0].address_components);setPoint(results[0].geometry.location);});};
      form.querySelector('[data-locate-address]')?.addEventListener('click',()=>locateAddress(false));
      address.addEventListener('input',()=>{clearTimeout(lookupTimer);lookupTimer=setTimeout(()=>locateAddress(true),900);});
      address.addEventListener('paste',()=>{clearTimeout(lookupTimer);lookupTimer=setTimeout(()=>locateAddress(false),250);});
      if(google.maps.places?.Autocomplete){const autocomplete=new google.maps.places.Autocomplete(address,{componentRestrictions:{country:'ph'},fields:['formatted_address','geometry','address_components']});autocomplete.addListener('place_changed',()=>{const place=autocomplete.getPlace();if(!place.geometry?.location){locateAddress(false);return;}if(place.formatted_address)address.value=place.formatted_address;components(place.address_components);setPoint(place.geometry.location);});}
      const manual=()=>{if(valid())setPoint(point());};manualLat?.addEventListener('input',()=>{lat.value=manualLat.value;});manualLng?.addEventListener('input',()=>{lng.value=manualLng.value;});manualLat?.addEventListener('change',manual);manualLng?.addEventListener('change',manual);
      google.maps.event.trigger(map,'resize');if(valid()){map.setCenter(point());marker.setPosition(point());}
      say(valid()?'Saved pin loaded. Drag it to adjust the exact entrance.':'Search or paste the store address; the map pin will move automatically.');
    }catch(error){say('Google Maps could not initialize. Check the Browser Maps key and enable Maps JavaScript API. '+(error?.message||''),true);}
  };
  window.gm_authFailure=()=>say('Google Maps authorization failed. Check the Browser key, allowed website domain, billing and Maps JavaScript API.',true);
  const script=document.createElement('script');script.async=true;script.defer=true;script.src='https://maps.googleapis.com/maps/api/js?'+new URLSearchParams({key:config.key,v:'weekly',libraries:'places',region:'PH',language:'en',callback:'ayooSoMapsReady'});script.onerror=()=>say('Google Maps could not be reached. Check the internet connection and Browser Maps key.',true);document.head.append(script);
})();
