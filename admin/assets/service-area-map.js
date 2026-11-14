/* AYOO Service Area Map: MapLibre + OpenFreeMap, no Google Maps JavaScript API. */
(() => {
 'use strict';
 const cfg=window.AYOO_SERVICE_MAP||{}, notice=document.getElementById('serviceMapNotice');
 const hoverLabel=document.getElementById('serviceMapHover'),results=document.getElementById('serviceMapResults');
 const input=document.getElementById('serviceMapSearch');
 let map=null,states={},geo=null,hovered='',pending=new Set(),queue=Promise.resolve();
 const say=(message,error=false)=>{notice.textContent=message;notice.classList.toggle('error',error);};
 const count=()=>document.getElementById('serviceMapCount').textContent=
   Object.values(states).filter(x=>x.enabled).length+' enabled areas';
 const codeOf=feature=>String(feature?.properties?.code||'');
 const describe=f=>String(f.properties?.name||'')+(f.properties?.province?' · '+f.properties.province:'');
 async function req(url,options={}){
   const response=await fetch(url,{credentials:'same-origin',cache:'no-store',...options});
   const data=await response.json().catch(()=>null);
   if(!response.ok||!data)throw Error(data?.message||'Unable to load service area.');
   if(data.success===false)throw Error(data.message||'Request failed.');
   return data;
 }
 function restyle(){
   if(!geo||!map||!map.getSource('areas'))return;
   geo.features.forEach(f=>{const code=codeOf(f);
     f.properties={...f.properties,_enabled:!!states[code]?.enabled,_pending:pending.has(code)};
   });
   map.getSource('areas').setData(geo);count();
 }
 function zoomFeature(feature){
   if(!map||!feature?.geometry)return;
   const bounds=new maplibregl.LngLatBounds();
   function visit(value){
     if(!Array.isArray(value))return;
     if(value.length>=2&&typeof value[0]==='number'&&typeof value[1]==='number')bounds.extend(value);
     else value.forEach(visit);
   }
   visit(feature.geometry.coordinates);
   if(!bounds.isEmpty())map.fitBounds(bounds,{padding:40,maxZoom:13});
   hoverLabel.textContent=describe(feature);
   hovered=codeOf(feature);map.setFilter('areas-hover',['==',['get','code'],hovered]);
 }
 async function refreshSettingsList(){
   const response=await fetch(location.href,{credentials:'same-origin',cache:'no-store'});
   if(!response.ok)return;
   const page=new DOMParser().parseFromString(await response.text(),'text/html');
   for(const id of ['serviceAreasStats','configuredServiceAreas']){
     const current=document.getElementById(id),updated=page.getElementById(id);
     if(current&&updated)current.replaceWith(updated);
   }
 }
 function toggleArea(feature){
   const code=codeOf(feature);
   if(!cfg.canManage){say('Service area management permission is required.',true);return;}
   if(!code||pending.has(code))return;
   pending.add(code);restyle();say('Saving '+describe(feature)+'…');
   queue=queue.catch(()=>{}).then(async()=>{
     try {
       const enabled=!states[code]?.enabled;
       const response=await req('service_area_map_api.php',{
         method:'POST',body:new URLSearchParams({csrf:cfg.csrf,code,enabled:enabled?'1':'0'})
       });
       states[code]={...states[code],enabled:!!response.enabled,geometry:response.geometry};
       if(response.geometry&&['Polygon','MultiPolygon'].includes(response.geometry.type)){
         const item=geo.features.find(f=>codeOf(f)===code);
         if(item)item.geometry=response.geometry;
       }
       say(response.message||'Service area saved.');
       await refreshSettingsList().catch(()=>{});
     }catch(error){say(error.message,true);}
     finally{pending.delete(code);restyle();}
   });
 }
 async function init(){
   if(!window.maplibregl){say('Free map renderer unavailable. Check your connection.',true);return;}
   try{
     map=new maplibregl.Map({container:'serviceAreaMap',
       style:'https://tiles.openfreemap.org/styles/liberty',center:[122.8,12.3],zoom:5.5,attributionControl:true});
     map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
     // Register before API requests: the map can load while boundary data is still downloading.
     const mapReady=new Promise(resolve=>map.once('load',resolve));
     const [response,settings]=await Promise.all([
       req('service_area_map_api.php?action=preview'),
       req('service_area_map_api.php'),
       mapReady
     ]);
     geo=response;states=settings.areas||{};
     if(!geo||!Array.isArray(geo.features))throw Error('No Philippine service area boundaries returned.');
     for(const feature of geo.features){
       const saved=states[codeOf(feature)]?.geometry;
       if(saved&&['Polygon','MultiPolygon'].includes(saved.type))feature.geometry=saved;
     }
     map.addSource('areas',{type:'geojson',data:geo});
     map.addLayer({id:'areas-fill',type:'fill',source:'areas',paint:{
       'fill-color':['case',['get','_pending'],'#888888',['get','_enabled'],'#8723ca','#ddd4e9'],
       'fill-opacity':['case',['get','_enabled'],0.50,0.12]
     }});
     map.addLayer({id:'areas-outline',type:'line',source:'areas',paint:{
       'line-color':['case',['get','_enabled'],'#7520b3','#8c7a9a'],'line-width':1.5
     }});
     map.addLayer({id:'areas-hover',type:'line',source:'areas',
       filter:['==',['get','code'],''],paint:{'line-color':'#f5ac31','line-width':4}});
     restyle();
     map.on('mousemove','areas-fill',e=>{
       const f=e.features?.[0];if(!f)return;
       hovered=codeOf(f);map.setFilter('areas-hover',['==',['get','code'],hovered]);
       hoverLabel.textContent=describe(f);
       map.getCanvas().style.cursor='pointer';
     });
     map.on('mouseleave','areas-fill',()=>{map.getCanvas().style.cursor='';hovered='';map.setFilter('areas-hover',['==',['get','code'],'']);});
     map.on('click','areas-fill',e=>{if(e.features?.[0])toggleArea(e.features[0]);});
     say('Click a city or municipality to change its service-area status.');
   }catch(error){say(error.message||'Unable to load service-area map.',true);}
 }
 document.getElementById('serviceMapReset').addEventListener('click',()=>{
   if(map){map.easeTo({center:[122.8,12.3],zoom:5.5});map.setFilter('areas-hover',['==',['get','code'],'']);}
 });
 input.addEventListener('input',()=>{
   const q=input.value.trim().toLowerCase();results.replaceChildren();results.hidden=q.length<2;
   if(results.hidden||!geo)return;
   geo.features.filter(f=>[f.properties.name,f.properties.province,f.properties.region]
     .join(' ').toLowerCase().includes(q)).slice(0,15).forEach(f=>{
     const button=document.createElement('button');button.type='button';
     button.textContent=describe(f);button.onclick=()=>{zoomFeature(f);results.hidden=true;};
     results.append(button);
   });
   if(!results.children.length)results.textContent='No matching city or municipality.';
 });
 void init();
})();
