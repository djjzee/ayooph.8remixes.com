(() => {
  'use strict';
  const input=document.getElementById('address'),list=document.getElementById('suggestions'),status=document.getElementById('status');
  const nativeMode=new URLSearchParams(location.search).get('native')==='1';
  if(nativeMode)document.body.classList.add('native-address-ui');
  const role=new URLSearchParams(location.search).get('draft');
  const safeRole=role&&/^[a-z0-9-]{1,50}$/i.test(role)?role:'rider';
  const draftKey='ayoo.'+safeRole+'.address.v1',endpoint='/api/v1/location/address_lookup.php';
  let map=null,marker=null,selected=null,rows=[],revision=0,seq=0,timer=0,pendingSelection=null,restoredNative=null;
  try{input.value=JSON.parse(localStorage.getItem(draftKey)||'null')?.text||'';}catch(_){}
  const valid=(lat,lng)=>Number.isFinite(Number(lat))&&Number.isFinite(Number(lng))&&lat>=4&&lat<=22&&lng>=116&&lng<=127;
  function save(){try{localStorage.setItem(draftKey,JSON.stringify({text:input.value,selected}));}catch(_){}}
  function publish(data){
    const payload={...data,revision};
    if(parent!==window)parent.postMessage({type:'ayoo-rider-address',...payload},location.origin);
    try{window.RiderAddress?.selected(JSON.stringify(payload));}catch(_){}
  }
  function message(msg){status.textContent=msg;publish({address:input.value,lat:selected?.lat??null,lng:selected?.lng??null,status:msg,suggestions:rows.map(r=>r.formatted)});}
  function invalidate(){selected=null;revision++;rows=[];publish({address:input.value,lat:null,lng:null,suggestions:[]});}
  async function lookup(mode,params={}){
    const url=new URL(endpoint,location.origin);url.searchParams.set('mode',mode);
    for(const [key,value] of Object.entries(params))if(value!==null&&value!==undefined)url.searchParams.set(key,String(value));
    const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store'});
    const data=await response.json().catch(()=>({}));
    if(!response.ok||!data.ok)throw Error(data.message||'Address search unavailable. Move the map pin manually.');
    return Array.isArray(data.results)?data.results:[];
  }
  async function place(lat,lng,address=null){
    if(!valid(lat,lng))throw Error('Choose a location in the Philippines.');
    const ticket=++seq;clearTimeout(timer);
    const point={lat:Number(lat),lng:Number(lng)};
    if(map&&marker){marker.setLngLat([point.lng,point.lat]);map.easeTo({center:[point.lng,point.lat],zoom:16,duration:260});}
    if(!address){
      try{const found=await lookup('reverse',point);address=found[0]?.formatted||null;}catch(_){}
    }
    if(ticket!==seq)return null;
    address=String(address||input.value.trim()||('Pinned location '+point.lat.toFixed(6)+', '+point.lng.toFixed(6)));
    input.value=address;selected={address,...point};rows=[];list.replaceChildren();status.textContent='';
    save();publish({...selected,suggestions:[]});return selected;
  }
  function showRows(found,ticket){
    if(ticket!==seq)return;
    rows=found;list.replaceChildren();
    found.forEach((row,index)=>{
      const button=document.createElement('button');button.type='button';button.textContent=row.formatted;
      button.onclick=()=>{void window.selectAddressSuggestion(index);};
      list.append(button);
    });
    publish({address:input.value,lat:null,lng:null,suggestions:rows.map(r=>r.formatted),status:found.length?'':'No matching address. Tap map to place a pin.'});
  }
  async function findSuggestions(value,ticket){
    try{const found=await lookup('autocomplete',{text:value});
      if(ticket!==seq)return;showRows(found,ticket);
    }catch(e){if(ticket===seq){rows=[];list.replaceChildren();message(e.message||'Address search unavailable. Tap map to place a pin.');}}
  }
  function onText(value,externalRevision=null){
    input.value=String(value||'');invalidate();save();clearTimeout(timer);
    if(externalRevision!==null)revision=Math.max(revision,Number(externalRevision)||0);
    const q=input.value.trim(),ticket=++seq;
    if(q.length<3)return;
    timer=setTimeout(()=>findSuggestions(q,ticket),500);
  }
  window.setAddressText=onText;
  window.selectAddressSuggestion=async(index)=>{
    const row=rows[index];if(!row||!valid(row.lat,row.lng))return;
    rows=[];list.replaceChildren();await place(row.lat,row.lng,row.formatted);
  };
  window.resolveRiderAddress=async()=>{
    if(selected)return selected;
    if(pendingSelection)await pendingSelection;
    if(selected)return selected;
    if(!map)throw Error('Map is still loading. Please try again.');
    if(input.value.trim().length<3)throw Error('Enter an address or choose an exact map pin.');
    const ticket=++seq;clearTimeout(timer);list.replaceChildren();
    try{
      const found=await lookup('search',{text:input.value.trim()});
      if(ticket!==seq){if(selected)return selected;throw Error('Address changed. Choose again.');}
      if(!found.length)throw Error('Address not found. Select a suggestion or map pin.');
      return await place(found[0].lat,found[0].lng,found[0].formatted);
    }catch(e){message(e.message||'Choose a suggestion or map pin.');throw e;}
  };
  window.confirmRiderAddress=async()=>{
    try{const value=await window.resolveRiderAddress();window.RiderAddress?.resolved(JSON.stringify(value));}
    catch(e){window.RiderAddress?.resolved(JSON.stringify({error:e.message}));}
  };
  window.setRiderLocation=(lat,lng)=>{void place(lat,lng).catch(e=>message(e.message));};
  window.restoreRiderAddress=value=>{
    if(map){if(valid(value?.lat,value?.lng))void place(value.lat,value.lng,value.address);else if(value?.address)onText(value.address);}
    else restoredNative=value;
  };
  window.addEventListener('message',async event=>{
    if(event.origin!==location.origin||event.source!==parent)return;
    if(event.data?.type==='ayoo-clear-address'){try{localStorage.removeItem(draftKey);}catch(_){}return;}
    if(event.data?.type!=='ayoo-resolve-address')return;
    const requestId=event.data.requestId;
    try{const value=await window.resolveRiderAddress();parent.postMessage({type:'ayoo-rider-address-result',requestId,...value},location.origin);}
    catch(e){parent.postMessage({type:'ayoo-rider-address-result',requestId,error:e.message},location.origin);}
  });
  input.addEventListener('input',()=>onText(input.value));
  input.addEventListener('blur',()=>setTimeout(()=>{if(!nativeMode)list.replaceChildren();},250));
  document.getElementById('current').onclick=()=>{
    if(window.RiderAddress){window.RiderAddress.currentLocation();return;}
    navigator.geolocation?.getCurrentPosition(p=>window.setRiderLocation(p.coords.latitude,p.coords.longitude),()=>message('Allow location access or choose a map pin.'),{enableHighAccuracy:true,timeout:20000});
  };
  function init(){
    if(!window.maplibregl){message('Map display unavailable. Check your connection and retry.');return;}
    try{
      map=new maplibregl.Map({container:'map',style:'https://tiles.openfreemap.org/styles/liberty',
        center:[124.2452,8.228],zoom:12,attributionControl:true});
      map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
      marker=new maplibregl.Marker({draggable:true,color:'#d42b82'}).setLngLat([124.2452,8.228]).addTo(map);
      marker.on('dragend',()=>{const p=marker.getLngLat();void place(p.lat,p.lng).catch(e=>message(e.message));});
      map.on('click',e=>void place(e.lngLat.lat,e.lngLat.lng).catch(err=>message(err.message)));
      map.on('load',()=>{
        const saved=restoredNative?{selected:restoredNative}:(()=>{try{return JSON.parse(localStorage.getItem(draftKey)||'null')}catch(_){return null}})();
        if(saved?.selected&&valid(saved.selected.lat,saved.selected.lng))void place(saved.selected.lat,saved.selected.lng,saved.selected.address);
        else if(saved?.text)onText(saved.text);
        else publish({address:input.value,lat:null,lng:null});
        setTimeout(()=>map.resize(),200);
      });
    }catch(_){message('Map could not initialize. Please retry.');}
  }
  init();
})();
