(() => {
 const type=document.getElementById('pp-pay-type'),provider=document.getElementById('pp-pay-provider'),personal=document.getElementById('pp-pay-personal'),merchant=document.getElementById('pp-pay-merchant');
 if(!type||!provider||!personal||!merchant)return;
 function sync(){
   const isPersonal=type.value==='personal';
   personal.hidden=!isPersonal;merchant.hidden=isPersonal;
   Array.from(personal.querySelectorAll('input')).forEach(input=>{input.disabled=!isPersonal;input.required=isPersonal&&input.name!=='payment_qr';});
   Array.from(provider.options).forEach(option=>option.disabled=isPersonal&&option.value!=='gcash');
   if(isPersonal)provider.value='gcash';
 }
 type.addEventListener('change',sync);sync();
})();
(() => {
 const target=document.getElementById('pp-map');if(!target)return;
 const lat=document.getElementById('pp-lat'),lng=document.getElementById('pp-lng'),status=document.getElementById('pp-point');
 if(!window.maplibregl){status.textContent='Map failed to load. Reload before registering.';return;}
 const has=lat.value!==''&&lng.value!=='';const map=new maplibregl.Map({container:target,style:'https://tiles.openfreemap.org/styles/liberty',center:has?[Number(lng.value),Number(lat.value)]:[122,12],zoom:has?17:5});
 map.addControl(new maplibregl.NavigationControl());
 let marker;
 function setPoint(p){if(!marker){marker=new maplibregl.Marker({draggable:true}).setLngLat(p).addTo(map);marker.on('dragend',()=>setPoint(marker.getLngLat()));}else marker.setLngLat(p);
 lat.value=p.lat.toFixed(7);lng.value=p.lng.toFixed(7);status.textContent='Pickup pin: '+lat.value+', '+lng.value+' — confirm the exact store entrance.';}
 if(has)setPoint({lng:Number(lng.value),lat:Number(lat.value)});
 map.on('click',e=>setPoint(e.lngLat));
 document.getElementById('pp-gps').addEventListener('click',()=>{if(!navigator.geolocation){status.textContent='GPS unavailable; tap the map.';return;}navigator.geolocation.getCurrentPosition(p=>{const point={lng:p.coords.longitude,lat:p.coords.latitude};setPoint(point);map.flyTo({center:[point.lng,point.lat],zoom:17});},()=>{status.textContent='Location unavailable. Zoom and tap your store on the map.';},{enableHighAccuracy:true,timeout:12000});});
 target.closest('form').addEventListener('submit',e=>{if(!lat.value||!lng.value){e.preventDefault();status.textContent='Please select your exact pickup pin.';target.scrollIntoView({block:'center'});}});
})();
