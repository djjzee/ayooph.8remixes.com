/* Address and coordinates are committed together; stale lookups cannot win. */
window.AyooAddressSync = async function({key,input,onPin,onStatus=()=>{}}) {
  if(!key) throw Error('Google Maps address lookup is unavailable.');
  if(!window.google?.maps?.Geocoder){
    window.ayooMapsReady ||= new Promise((resolve,reject)=>{
      window.ayooAddressMapsLoaded=resolve;
      const script=document.createElement('script');
      script.src='https://maps.googleapis.com/maps/api/js?key='+encodeURIComponent(key)+'&libraries=places&callback=ayooAddressMapsLoaded&loading=async';
      script.onerror=()=>reject(Error('Address lookup could not load.'));
      document.head.append(script);
    });await window.ayooMapsReady;
  }
  const geocoder=new google.maps.Geocoder();let version=0,timer,pending=false,valid=true;
  function status(message,ok=false){pending=false;valid=ok;onStatus(message);}
  async function forward(){const address=input.value.trim(),ticket=++version;clearTimeout(timer);pending=true;valid=false;onStatus('Finding address…');try{
    if(!address)throw Error('Enter your complete address.');
    const result=await geocoder.geocode({address,componentRestrictions:{country:'PH'}});
    if(ticket!==version)return false;const place=result.results[0];if(!place)throw Error('Choose a more complete address.');
    await onPin(place.geometry.location.lat(),place.geometry.location.lng());if(ticket!==version)return false;status('',true);return true;
  }catch(e){if(ticket===version)status(e.message||'Address could not be found.');return false;}}
  async function reverse(lat,lng){const ticket=++version;clearTimeout(timer);pending=true;valid=false;onStatus('Finding pin address…');try{
    const result=await geocoder.geocode({location:{lat,lng}});if(ticket!==version)return false;
    const place=result.results.find(p=>p.address_components.some(c=>c.types.includes('country')&&c.short_name==='PH'));
    if(!place)throw Error('Choose a location in the Philippines.');
    input.value=place.formatted_address;input.dispatchEvent(new Event('change',{bubbles:true}));
    await onPin(lat,lng);if(ticket!==version)return false;status('',true);return true;
  }catch(e){if(ticket===version)status(e.message||'Pin address could not be found.');return false;}}
  input.addEventListener('input',()=>{++version;pending=true;valid=false;onStatus('Choose your address or finish typing…');clearTimeout(timer);timer=setTimeout(forward,900);});
  const places=await google.maps.importLibrary('places');
  const list=document.createElement('div');list.className='ayoo-address-suggestions';input.insertAdjacentElement('afterend',list);let suggestionTimer,sessionToken,suggestionVersion=0;
  input.addEventListener('input',()=>{
    const ticket=++suggestionVersion,query=input.value.trim();clearTimeout(suggestionTimer);list.replaceChildren();
    if(query.length<3)return;
    suggestionTimer=setTimeout(async()=>{try{
      sessionToken ||= new places.AutocompleteSessionToken();
      const result=await places.AutocompleteSuggestion.fetchAutocompleteSuggestions({input:query,sessionToken,includedRegionCodes:['ph'],region:'ph',language:'en'});
      if(ticket!==suggestionVersion)return;
      list.replaceChildren();
      for(const suggestion of result.suggestions.slice(0,5)){
        const prediction=suggestion.placePrediction;if(!prediction)continue;
        const button=document.createElement('button');button.type='button';button.textContent=prediction.text.toString();
        button.onclick=async()=>{clearTimeout(timer);clearTimeout(suggestionTimer);++suggestionVersion;list.replaceChildren();const request=++version;pending=true;valid=false;onStatus('Finding address…');try{
          const place=prediction.toPlace();await place.fetchFields({fields:['formattedAddress','location']});if(request!==version)return;
          sessionToken=null;input.value=place.formattedAddress||input.value;input.dispatchEvent(new Event('change',{bubbles:true}));await onPin(place.location.lat(),place.location.lng());if(request===version)status('',true);
        }catch(e){if(request===version)status('Address lookup failed. Choose another suggestion.');}};list.append(button);
      }
    }catch(e){if(ticket===suggestionVersion)list.replaceChildren();}},300);
  });
  input.addEventListener('blur',()=>setTimeout(()=>list.replaceChildren(),250));
  return {forward,reverse,ready:()=>valid&&!pending};
};
