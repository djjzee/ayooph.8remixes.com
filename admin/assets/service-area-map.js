(() => {
 'use strict';
 const cfg=window.AYOO_SERVICE_MAP, notice=document.getElementById('serviceMapNotice'), hoverLabel=document.getElementById('serviceMapHover');
 let map, hovered=null, states={}, entries=[], pending=new Set(), queue=Promise.resolve();
 const codeOf=feature=>String(feature.getProperty('code'));
 const say=(text,error=false)=>{notice.textContent=text;notice.classList.toggle('error',error);};
 const count=()=>{document.getElementById('serviceMapCount').textContent=`${Object.values(states).filter(state=>state.enabled).length} enabled areas`;};
 async function jsonRequest(url,options){const response=await fetch(url,{credentials:'same-origin',...options});let json;try{json=await response.json();}catch(e){throw Error('Sign in to Admin and reload this page.');}if(!response.ok||!json.success)throw Error(json.message||'Unable to save service area.');return json;}
 function showArea(feature){const name=feature.getProperty('name'),province=feature.getProperty('province');hoverLabel.textContent=name+(province?' · '+province:'');}
 function focusFeature(feature){const bounds=new google.maps.LatLngBounds();feature.getGeometry().forEachLatLng(point=>bounds.extend(point));map.fitBounds(bounds);showArea(feature);map.data.revertStyle();map.data.overrideStyle(feature,{fillColor:'#f5ac31',fillOpacity:.5,strokeWeight:3});}
 async function refreshSettingsList(){
  const response=await fetch(location.href,{credentials:'same-origin',cache:'no-store'});if(!response.ok)return;
  const page=new DOMParser().parseFromString(await response.text(),'text/html');
  for(const id of ['serviceAreasStats','configuredServiceAreas']){const current=document.getElementById(id),updated=page.getElementById(id);if(current && updated)current.replaceWith(updated);}
 }
 async function toggleArea(feature){
  const code=codeOf(feature);if(!cfg.canManage){say('Your account can view service areas. Manage permission is required to change them.',true);return;}if(pending.has(code))return;
  pending.add(code);map.data.revertStyle(feature);say(`Saving ${feature.getProperty('name')}…`);
  queue=queue.catch(()=>{}).then(async()=>{
   try{const enabled=!states[code]?.enabled;const result=await jsonRequest('service_area_map_api.php',{method:'POST',body:new URLSearchParams({csrf:cfg.csrf,code,enabled:enabled?'1':'0'})});states[code]={...states[code],enabled:result.enabled,geometry:result.geometry};map.data.revertStyle(feature);if(result.geometry){const updated=map.data.addGeoJson({type:'Feature',id:code,properties:{code,name:feature.getProperty('name'),province:feature.getProperty('province'),region:feature.getProperty('region')},geometry:result.geometry})[0];entries=entries.map(entry=>codeOf(entry)===code?updated:entry);}map.data.setStyle(style);count();say(result.message);await refreshSettingsList().catch(()=>{});}
   catch(e){say(e.message,true);}finally{pending.delete(code);map.data.setStyle(style);}
  });
 }
 function style(feature){const code=codeOf(feature),enabled=states[code]?.enabled;return {fillColor:pending.has(code)?'#888':enabled?'#8723ca':'#ddd4e9',fillOpacity:enabled ? 0.52 : 0.10,strokeColor:enabled?'#7520b3':'#8c7a9a',strokeWeight:enabled?2:1,clickable:true,zIndex:enabled?2:1};}
 window.initAyooServiceMap=async()=>{
  try{
   const {Map}=await google.maps.importLibrary('maps');
   map=new Map(document.getElementById('serviceAreaMap'),{center:{lat:12.3,lng:122.8},zoom:6,mapTypeControl:false,streetViewControl:false,gestureHandling:'greedy',styles:[{featureType:'poi',stylers:[{visibility:'off'}]}]});
   const [response,state]=await Promise.all([fetch('service_area_map_api.php?action=preview',{credentials:'same-origin'}),jsonRequest('service_area_map_api.php')]);if(!response.ok)throw Error('Unable to load Philippine boundaries.');
   const geo=await response.json();states=state.areas;
   for(const feature of geo.features){const saved=states[String(feature.properties.code)]?.geometry;if(saved && ['Polygon','MultiPolygon'].includes(saved.type))feature.geometry=saved;}
   map.data.addGeoJson(geo);map.data.setStyle(style);count();
   map.data.forEach(feature=>entries.push(feature));
   map.data.addListener('mouseover',event=>{if(hovered)map.data.revertStyle(hovered);hovered=event.feature;map.data.overrideStyle(hovered,{fillColor:'#f5ac31',fillOpacity:.55,strokeColor:'#c47b0c',strokeWeight:3,zIndex:5});showArea(hovered);});
   map.data.addListener('mouseout',event=>{map.data.revertStyle(event.feature);if(hovered===event.feature)hovered=null;});
   map.data.addListener('click',event=>toggleArea(event.feature));
   say('Click a city or municipality to change its service-area status.');
  }catch(e){say(e.message||'Unable to load the service-area map.',true);}
 };
 document.getElementById('serviceMapReset').onclick=()=>{if(map){map.data.revertStyle();map.setCenter({lat:12.3,lng:122.8});map.setZoom(6);}};
 document.getElementById('serviceMapSearch').oninput=event=>{
  const query=event.target.value.toLowerCase().trim(),root=document.getElementById('serviceMapResults');root.replaceChildren();root.hidden=query.length<2;if(root.hidden)return;
  for(const feature of entries.filter(feature=>[feature.getProperty('name'),feature.getProperty('province'),feature.getProperty('region')].join(' ').toLowerCase().includes(query)).slice(0,15)){const button=document.createElement('button');button.type='button';button.textContent=`${feature.getProperty('name')} · ${feature.getProperty('province')}`;button.onclick=()=>{focusFeature(feature);root.hidden=true;};root.append(button);}
  if(!root.children.length)root.textContent='No matching city or municipality.';
 };
 if(!cfg.key){say('Google Maps is not configured.',true);return;}
 if(window.google?.maps?.importLibrary)window.initAyooServiceMap();else{const script=document.createElement('script');script.src='https://maps.googleapis.com/maps/api/js?key='+encodeURIComponent(cfg.key)+'&loading=async&callback=initAyooServiceMap';script.onerror=()=>say('Unable to load Google Maps. Please reload.',true);document.head.append(script);}
})();
