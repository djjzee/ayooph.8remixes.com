/* AYOO Store Organizer: Geoapify autocomplete + MapLibre exact pickup pin. */
(() => {
  'use strict';
  const form=document.querySelector('[data-branch-editor]');
  if(!form)return;
  const mapNode=form.querySelector('[data-pin-map]'),status=form.querySelector('[data-map-status]'),fallback=form.querySelector('[data-map-fallback]');
  const lat=form.elements.latitude,lng=form.elements.longitude,address=form.elements.address,city=form.elements.city,province=form.elements.province;
  const manualLat=form.querySelector('[data-manual-lat]'),manualLng=form.querySelector('[data-manual-lng]');
  const credit=document.createElement('small');credit.innerHTML='Address search powered by <a href="https://www.geoapify.com/" target="_blank" rel="noopener noreferrer">Geoapify</a> · Map © OpenStreetMap contributors';mapNode.insertAdjacentElement('afterend',credit);
  const say=(msg,error=false)=>{if(status){status.textContent=msg;status.dataset.error=error?'1':'0';}if(error&&fallback)fallback.hidden=false;};
  const valid=()=>lat.value!==''&&lng.value!==''&&isFinite(Number(lat.value))&&isFinite(Number(lng.value))&&Number(lat.value)>=4&&Number(lat.value)<=22&&Number(lng.value)>=116&&Number(lng.value)<=127;
  const point=()=>({lat:Number(lat.value),lng:Number(lng.value)});
  let map=null,marker=null,timer=null,seq=0,pinConfirmed=valid();
  async function lookup(mode,params){
    const url=new URL('/api/v1/location/address_lookup.php',location.origin);url.searchParams.set('mode',mode);
    Object.entries(params).forEach(([k,v])=>url.searchParams.set(k,String(v)));
    const res=await fetch(url,{cache:'no-store',headers:{Accept:'application/json'}});
    const data=await res.json().catch(()=>({}));
    if(!res.ok||!data.ok)throw Error(data.message||'Address suggestions unavailable.');
    return data.results||[];
  }
  function setPoint(latValue,lngValue){
    if(!isFinite(latValue)||!isFinite(lngValue)||latValue<4||latValue>22||lngValue<116||lngValue>127)return;
    lat.value=Number(latValue).toFixed(7);lng.value=Number(lngValue).toFixed(7);
    if(manualLat)manualLat.value=lat.value;
    if(manualLng)manualLng.value=lng.value;
    marker?.setLngLat([Number(lngValue),Number(latValue)]);
    map?.easeTo({center:[Number(lngValue),Number(latValue)],zoom:17,duration:250});
    say(pinConfirmed?'Confirmed entrance coordinates.':'Approximate map result. Drag the marker to the exact entrance or click Confirm pickup pin.');
  }
  function select(row){
    address.value=row.formatted;city.value=row.city||city.value;province.value=row.province||province.value;
    pinConfirmed=false;setPoint(row.lat,row.lng);
    say('Search result may represent the street or barangay center. Drag the pin or confirm the exact store entrance.');
  }
  async function reverse(latValue,lngValue){
    const ticket=++seq;pinConfirmed=true;setPoint(latValue,lngValue);
    // Never replace a detailed branch address with a nearby street from reverse geocoding.
    if(address.value.trim())return;
    try{const rows=await lookup('reverse',{lat:latValue,lng:lngValue});
      if(ticket===seq&&rows[0]){
        address.value=rows[0].formatted;city.value=rows[0].city||city.value;province.value=rows[0].province||province.value;
      }
    }catch(_){say('Pin confirmed; enter the complete branch address manually.');}
  }
  async function search(quiet=false){
    const query=[address.value.trim(),city.value.trim(),province.value.trim()].filter(Boolean).join(', ');
    if(query.length<3)return;const ticket=++seq;
    try{
      const rows=await lookup('search',{text:query});
      if(ticket!==seq)return;
      if(rows[0])select(rows[0]);else if(!quiet)say('Address not found. Select exact map pin.',true);
    }catch(e){if(ticket===seq&&!quiet)say(e.message,true);}
  }
  const dropdown=document.createElement('div');dropdown.style.cssText='position:relative;z-index:20;max-height:200px;overflow:auto;background:#fff;box-shadow:0 4px 16px #0002;border-radius:9px';address.insertAdjacentElement('afterend',dropdown);
  address.addEventListener('input',()=>{
    const ticket=++seq;pinConfirmed=false;clearTimeout(timer);dropdown.replaceChildren();if(address.value.trim().length<3)return;
    timer=setTimeout(async()=>{
      try{
        const rows=await lookup('autocomplete',{text:address.value.trim()});
        if(ticket!==seq)return;
        rows.slice(0,5).forEach(row=>{const button=document.createElement('button');button.type='button';button.textContent=row.formatted;
          button.style.cssText='display:block;width:100%;padding:9px;text-align:left;border:0;background:white;cursor:pointer';
          const type=document.createElement('small');type.style.cssText='display:block;color:#667085';type.textContent=['building','amenity'].includes(row.result_type)?'Confirm exact entrance':'Approximate '+(row.result_type||'place')+' location';button.append(type);
          button.onclick=()=>{++seq;clearTimeout(timer);dropdown.replaceChildren();select(row);};dropdown.append(button);
        });
      }catch(e){if(ticket===seq)say(e.message,true);}
    },500);
  });
  const confirm=document.createElement('button');
  confirm.type='button';confirm.textContent='✓ Confirm exact pickup entrance pin';
  confirm.style.cssText='margin:8px 0;padding:10px 14px;border-radius:9px;background:#7026df;color:#fff;font-weight:700;cursor:pointer';
  mapNode.insertAdjacentElement('afterend',confirm);
  confirm.addEventListener('click',()=>{
    if(!map||!marker){say('Map is still loading.',true);return;}
    const p=marker.getLngLat();pinConfirmed=true;setPoint(p.lat,p.lng);
    say('Exact pickup entrance pin confirmed. Review branch address, then save.');
  });
  form.addEventListener('submit',event=>{
    if(!pinConfirmed&&valid()){
      event.preventDefault();
      say('Confirm exact pickup entrance on the map before saving this branch.',true);
      confirm.focus();
    }
  });
  form.querySelector('[data-locate-address]')?.addEventListener('click',()=>void search(false));
  manualLat?.addEventListener('input',()=>{lat.value=manualLat.value;});
  manualLng?.addEventListener('input',()=>{lng.value=manualLng.value;});
  const manual=()=>{if(valid()){pinConfirmed=true;setPoint(point().lat,point().lng);}};
  manualLat?.addEventListener('change',manual);manualLng?.addEventListener('change',manual);
  const css=document.createElement('link');css.rel='stylesheet';css.href='https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.css';document.head.append(css);
  const script=document.createElement('script');script.src='https://cdn.jsdelivr.net/npm/maplibre-gl@5.16.0/dist/maplibre-gl.js';
  script.onload=()=>{
    try{
      const center=valid()?[Number(lng.value),Number(lat.value)]:[121.774,12.8797];
      map=new maplibregl.Map({container:mapNode,style:'https://tiles.openfreemap.org/styles/liberty',center,zoom:valid()?17:5,attributionControl:true});
      map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
      marker=new maplibregl.Marker({draggable:true,color:'#d52c88'}).setLngLat(center).addTo(map);
      marker.on('dragend',()=>{const p=marker.getLngLat();void reverse(p.lat,p.lng);});
      map.on('click',e=>void reverse(e.lngLat.lat,e.lngLat.lng));
      map.on('load',()=>{map.resize();say(valid()?'Saved branch pin loaded. Drag to adjust.':'Search address or choose exact store entrance on map.');});
    }catch(e){say('OpenStreetMap could not initialize. Use manual latitude/longitude.',true);}
  };
  script.onerror=()=>say('MapLibre could not load. Enter the pin coordinates manually.',true);
  document.head.append(script);
})();
