/* AYOO Master Map (TEST only) - MapLibre + OpenFreeMap + Geoapify. */
(() => {
 'use strict';
 const cfg=window.AYOO_MASTER_MAP||{},$=id=>document.getElementById(id);
 const state={map:null,items:[],markers:new Map(),selected:null,filter:'all',
  pending:null,placing:false,saving:false,refreshing:false,theme:'light'};
 const types={store:'Vendor store',rider_gps:'Rider phone GPS',customer_gps:'Customer phone GPS'};
 const colors={store_online:'#11945c',store_offline:'#8893a4',rider_gps:'#087eea',customer_gps:'#ed478c'};
 const markerType=i=>i.type==='store'?'store_'+(i.online_status==='online'?'online':'offline'):i.type;
 const key=i=>i.type+':'+(i.id||'u'+i.user_id);
 const valid=(lat,lng)=>lat!==null&&lng!==null&&Number.isFinite(Number(lat))&&Number.isFinite(Number(lng))&&Number(lat)>=4&&Number(lat)<=22&&Number(lng)>=116&&Number(lng)<=127;
 const coords=i=>valid(i.latitude,i.longitude)?{lat:Number(i.latitude),lng:Number(i.longitude)}:null;
 const note=(t,err=false)=>{const el=$('notice');el.textContent=t;el.classList.toggle('error',err);};
 const current=()=>state.items.find(i=>key(i)===state.selected)||null;
 const visible=i=>{
   const f=state.filter;
   return f==='all'||f===i.type||(f==='all_online'?(i.type==='store'?i.online_status==='online':true):
     f==='vendor_online'?i.type==='store'&&i.online_status==='online':
     f==='vendor_offline'?i.type==='store'&&i.online_status!=='online':false);
 };
 const symbol=i=>{
   const kind=markerType(i),color=colors[kind]||'#777';
   const emoji=i.type==='store'?'⌂':i.type==='rider_gps'?'⌾':'●';
   const e=document.createElement('div');e.setAttribute('aria-label',i.name);
   e.style.cssText='border-radius:16px 16px 16px 0;transform:rotate(-45deg);width:32px;height:32px;border:3px solid white;box-shadow:0 2px 10px #0004;background:'+color+';cursor:pointer;display:grid;place-items:center';
   const text=document.createElement('strong');text.textContent=emoji;
   text.style.cssText='transform:rotate(45deg);color:#fff;font-size:19px';
   e.append(text);return e;
 };
 async function api(data){
   const opts={credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}};
   if(data){opts.method='POST';opts.body=new URLSearchParams({csrf:cfg.csrf,...data});}
   const r=await fetch(cfg.api,opts),j=await r.json().catch(()=>null);
   if(!r.ok||!j?.success)throw Error(j?.message||'Master Map API unavailable.');
   return j;
 }
 function markerFor(item){
   const p=coords(item);if(!p||!visible(item))return;
   const editable=item.type==='store';
   const m=new maplibregl.Marker({element:symbol(item),draggable:editable,anchor:'bottom'})
     .setLngLat([p.lng,p.lat]).addTo(state.map);
   m.getElement().onclick=()=>select(key(item),false);
   if(editable){
     m.on('dragstart',()=>select(key(item),false));
     m.on('dragend',()=>{select(key(item),false);const pt=m.getLngLat();void previewPin(pt.lat,pt.lng);});
   }
   state.markers.set(key(item),m);
 }
 function rebuild(){
   for(const m of state.markers.values())m.remove();
   state.markers.clear();for(const item of state.items)markerFor(item);
 }
 function counts(){
   $('countAll').textContent=state.items.length;
   $('countAllOnline').textContent=state.items.filter(i=>i.type==='store'?i.online_status==='online':true).length;
   $('countVendorOnline').textContent=state.items.filter(i=>i.type==='store'&&i.online_status==='online').length;
   $('countVendorOffline').textContent=state.items.filter(i=>i.type==='store'&&i.online_status!=='online').length;
   $('countRiderGps').textContent=state.items.filter(i=>i.type==='rider_gps').length;
   $('countCustomerGps').textContent=state.items.filter(i=>i.type==='customer_gps').length;
 }
 function renderList(){
   const q=$('search').value.toLowerCase().trim(),root=$('locations');root.replaceChildren();
   const items=state.items.filter(i=>visible(i)&&[i.name,i.address,i.id,i.user_id,i.online_status].join(' ').toLowerCase().includes(q));
   $('listCount').textContent=items.length+' records';
   for(const i of items){
     const b=document.createElement('button');b.className='place-row'+(state.selected===key(i)?' selected':'');b.type='button';
     const icon=document.createElement('span');icon.className='place-icon '+i.type;icon.style.background=colors[markerType(i)];
     const info=document.createElement('span');info.className='place-info';
     const name=document.createElement('b');name.textContent=i.name;
     const address=document.createElement('small');address.textContent=i.address||'No GPS reported';
     info.append(name,address);b.append(icon,info);
     if(i.type==='store'||i.type==='rider_gps'){
       const pill=document.createElement('i');pill.className='mini-status '+(i.online_status||'offline');b.append(pill);
     }
     b.onclick=()=>{select(key(i));$('side').classList.remove('mobile-open');};
     root.append(b);
   }
   if(!items.length){const p=document.createElement('p');p.textContent='No matching records.';root.append(p);}
 }
 function clearPending(){
   state.pending=null;state.placing=false;
   $('choosePlace').classList.remove('active');$('choosePlace').textContent='⌖ Place pin on map';
   const i=current(),m=i&&state.markers.get(key(i)),p=i&&coords(i);
   if(m&&p)m.setLngLat([p.lng,p.lat]);else if(m){m.remove();state.markers.delete(key(i));}
   $('savePin').disabled=true;
   if(i){$('address').value=i.type==='store'?i.address:'';$('latitude').value=p?p.lat.toFixed(7):'';$('longitude').value=p?p.lng.toFixed(7):'';}
 }
 function select(id,focus=true){
   const i=state.items.find(x=>key(x)===id);if(!i)return;
   if(state.selected!==id)clearPending();
   state.selected=id;state.placing=false;state.pending=null;
   $('editCard').hidden=false;$('entityType').textContent=types[i.type]||i.type;
   $('entityName').textContent=i.name;$('entityHint').textContent='Record #'+(i.id||i.user_id);
   const gps=i.type!=='store';$('address').value=gps?'':(i.address||'');$('address').readOnly=gps;
   $('pinEditActions').hidden=gps;
   document.querySelector('label[for="address"]').textContent=gps?'Latest phone GPS':'Store address (editable)';
   const p=coords(i);$('latitude').value=p?p.lat.toFixed(7):'';$('longitude').value=p?p.lng.toFixed(7):'';
   $('savePin').disabled=true;
   if(focus&&p)state.map.easeTo({center:[p.lng,p.lat],zoom:Math.max(state.map.getZoom(),15)});
   renderList();
 }
 function applyItems(items,preferred=state.selected){
   state.items=Array.isArray(items)?items:[];rebuild();counts();
   if(preferred&&state.items.some(i=>key(i)===preferred))select(preferred,false);
   else{state.selected=null;state.pending=null;$('editCard').hidden=true;renderList();}
 }
 async function previewPin(lat,lng){
   const i=current();if(i?.type!=='store')return note('Only store pins may be edited.',true);
   if(!valid(lat,lng))return note('Select a pin inside the Philippines.',true);
   state.placing=false;$('choosePlace').classList.remove('active');$('choosePlace').textContent='⌖ Place pin on map';
   const pending=state.pending={lat,lng};
   $('latitude').value=lat.toFixed(7);$('longitude').value=lng.toFixed(7);
   let marker=state.markers.get(key(i));
   if(!marker){markerFor({...i,latitude:lat,longitude:lng});marker=state.markers.get(key(i));}
   marker?.setLngLat([lng,lat]);
   $('savePin').disabled=true;note('Finding nearby address…');
   try{
     const u=new URL('/api/v1/location/address_lookup.php',location.origin);
     u.searchParams.set('mode','reverse');u.searchParams.set('lat',lat);u.searchParams.set('lng',lng);
     const r=await fetch(u,{cache:'no-store'}),result=await r.json();
     if(state.pending!==pending)return;
     const matched=result?.results?.[0]?.formatted||'';
     if(matched&&!$('address').value.trim())$('address').value=matched;
     note('Pin adjusted. Review the complete store address and save.');
   }catch(_){if(state.pending===pending)note('Pin selected. Enter the full address manually.');}
   $('savePin').disabled=$('address').value.trim().length<6;
 }
 async function save(){
   const i=current();if(i?.type!=='store'||state.saving)return;
   const lat=state.pending?.lat??i.latitude,lng=state.pending?.lng??i.longitude,address=$('address').value.trim();
   if(!valid(lat,lng)||address.length<6)return note('Choose a valid exact pin and complete address.',true);
   if(!confirm('Change the store pin in TEST database?\n'+address+'\n'+lat+','+lng))return;
   state.saving=true;$('savePin').disabled=true;
   try{
     const result=await api({action:'move',type:'store',id:i.id,lat:Number(lat).toFixed(7),lng:Number(lng).toFixed(7),address});
     applyItems(result.items,key(i));note('Store address and confirmed pin updated.');
   }catch(e){note(e.message,true);$('savePin').disabled=false;}
   finally{state.saving=false;}
 }
 async function refresh(silent=false){
   if(state.refreshing)return;state.refreshing=true;
   try{const r=await api();applyItems(r.items);if(!silent)note('Fresh Rider and Customer phone GPS loaded.');}
   catch(e){if(!silent)note(e.message,true);}finally{state.refreshing=false;}
 }
 function controls(){
   $('search').addEventListener('input',renderList);
   $('filters').addEventListener('click',e=>{
     const button=e.target.closest('[data-type]');if(!button)return;
     state.filter=button.dataset.type;
     document.querySelectorAll('.filter').forEach(x=>x.classList.toggle('active',x===button));
     renderList();rebuild();
   });
   $('address').addEventListener('input',()=>{
     const i=current();$('savePin').disabled=!i||i.type!=='store'||$('address').value.trim().length<6||
       (!state.pending&&$('address').value.trim()===i.address);
   });
   $('savePin').onclick=save;
   $('choosePlace').onclick=()=>{
     if(state.placing){clearPending();return note('Pin placement cancelled.');}
     state.placing=true;note('Click the exact storefront on the map.');
     $('choosePlace').classList.add('active');$('choosePlace').textContent='Cancel placing';
   };
   $('closeCard').onclick=()=>{clearPending();state.selected=null;$('editCard').hidden=true;renderList();};
   $('themeToggle').onclick=()=>{
     state.theme=state.theme==='light'?'dark':'light';
     document.body.classList.toggle('map-theme-dark',state.theme==='dark');
     $('themeToggleText').textContent=state.theme==='dark'?'Light map':'Dark map';
     $('themeToggleIcon').textContent=state.theme==='dark'?'☀':'☾';
   };
   $('resetView').onclick=()=>state.map?.easeTo({center:[124.245,8.228],zoom:12});
   $('refreshData').onclick=()=>refresh();
   $('toggleList').onclick=()=>$('side').classList.toggle('mobile-open');
   setInterval(()=>{if(!state.pending&&!state.placing&&!state.saving)void refresh(true);},10000);
 }
 async function init(){
   controls();
   try{
     if(!window.maplibregl)throw Error('MapLibre CDN unavailable.');
     state.map=new maplibregl.Map({container:'map',
       style:'https://tiles.openfreemap.org/styles/liberty',
       center:[124.245,8.228],zoom:12,attributionControl:true});
     state.map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
     state.map.on('click',e=>{if(state.placing&&current())void previewPin(e.lngLat.lat,e.lngLat.lng);});
     const result=await api();applyItems(result.items);
     note('Store pins editable in TEST mode. Customer and Rider GPS are read-only.');
   }catch(error){note(error.message,true);}
 }
 void init();
})();
