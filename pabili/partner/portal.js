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
 if(!window.maplibregl){status.hidden=false;status.textContent='Map failed to load. Reload before registering.';return;}
 const has=lat.value!==''&&lng.value!=='';const map=new maplibregl.Map({container:target,style:'https://tiles.openfreemap.org/styles/liberty',center:has?[Number(lng.value),Number(lat.value)]:[122,12],zoom:has?17:5});
 map.addControl(new maplibregl.NavigationControl());
 let marker;
 function setPoint(p){if(!marker){marker=new maplibregl.Marker({draggable:true}).setLngLat(p).addTo(map);marker.on('dragend',()=>setPoint(marker.getLngLat()));}else marker.setLngLat(p);
 lat.value=p.lat.toFixed(7);lng.value=p.lng.toFixed(7);status.textContent='';status.hidden=true;}
 if(has)setPoint({lng:Number(lng.value),lat:Number(lat.value)});
 map.on('click',e=>setPoint(e.lngLat));
 document.getElementById('pp-gps').addEventListener('click',()=>{if(!navigator.geolocation){status.hidden=false;status.textContent='GPS unavailable; tap the map.';return;}navigator.geolocation.getCurrentPosition(p=>{const point={lng:p.coords.longitude,lat:p.coords.latitude};setPoint(point);map.flyTo({center:[point.lng,point.lat],zoom:17});},()=>{status.hidden=false;status.textContent='Location unavailable. Zoom and tap your store on the map.';},{enableHighAccuracy:true,timeout:12000});});
 target.closest('form').addEventListener('submit',e=>{if(!lat.value||!lng.value){e.preventDefault();status.hidden=false;status.textContent='Please select your exact pickup pin.';target.scrollIntoView({block:'center'});}});
})();

// Vendor crop dialog, scoped to Pabili Partner banners with exact mobile delivery dimensions.
/* Fixed output frames shared by the vendor upload previews and storefront. */
window.AyooPartnerBannerCrop = async function(file, ratio=1) {
  if(!file || !file.type.startsWith('image/')) throw Error('Choose an image.');
  if(file.size>5*1024*1024) throw Error('Choose an image up to 5 MB.');
  const url=URL.createObjectURL(file), img=new Image();
  try {img.src=url;await img.decode();} catch(e){URL.revokeObjectURL(url);throw Error('Unable to open this image.');}
  if(img.naturalWidth*img.naturalHeight>16000000){URL.revokeObjectURL(url);throw Error('Image exceeds 16 megapixels.');}
  return new Promise((resolve,reject)=>{
    const dialog=document.createElement('dialog');dialog.className='ayoo-crop';
    dialog.innerHTML='<h2>Crop '+(ratio===1?'square thumbnail':ratio===3?'store banner':'front-page poster')+'</h2><p>Drag the image to choose what customers see.</p><canvas aria-label="Drag image to crop"></canvas><label>Zoom <input type="range" min="1" max="4" step=".01" value="1"></label><div><button type="button" data-cancel>Cancel</button><button type="button" data-done>Use this crop</button></div>';
    document.body.append(dialog);dialog.showModal();const canvas=dialog.querySelector('canvas'), ctx=canvas.getContext('2d');
    canvas.width=ratio===3?900:960;canvas.height=canvas.width/ratio;canvas.style.width='min(100%, '+(55*ratio)+'vh)';canvas.style.height='auto';canvas.style.maxHeight='none';let zoom=1,x=0,y=0,start=null;
    const base=Math.max(canvas.width/img.width,canvas.height/img.height);
    function draw(){const w=img.width*base*zoom,h=img.height*base*zoom;x=Math.max(-(w-canvas.width)/2,Math.min((w-canvas.width)/2,x));y=Math.max(-(h-canvas.height)/2,Math.min((h-canvas.height)/2,y));ctx.clearRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,(canvas.width-w)/2+x,(canvas.height-h)/2+y,w,h);}
    canvas.onpointerdown=e=>{canvas.setPointerCapture(e.pointerId);start={x:e.clientX,y:e.clientY};};canvas.onpointermove=e=>{if(!start)return;const r=canvas.getBoundingClientRect();x+=(e.clientX-start.x)*canvas.width/r.width;y+=(e.clientY-start.y)*canvas.height/r.height;start={x:e.clientX,y:e.clientY};draw();};canvas.onpointerup=canvas.onpointercancel=()=>start=null;
    dialog.querySelector('input').oninput=e=>{zoom=+e.target.value;draw();};
    function finish(blob){dialog.close();dialog.remove();URL.revokeObjectURL(url);resolve(blob);}
    dialog.querySelector('[data-cancel]').onclick=()=>finish(null);dialog.oncancel=e=>{e.preventDefault();finish(null);};
    dialog.querySelector('[data-done]').onclick=()=>{const output=document.createElement('canvas');output.width=ratio===1?720:ratio===3?1080:960;output.height=output.width/ratio;const factor=output.width/canvas.width,w=img.width*base*zoom,h=img.height*base*zoom;output.getContext('2d').drawImage(img,((canvas.width-w)/2+x)*factor,((canvas.height-h)/2+y)*factor,w*factor,h*factor);output.toBlob(blob=>{if(!blob||blob.type!=='image/webp'){dialog.close();dialog.remove();URL.revokeObjectURL(url);reject(Error('WebP crop is unavailable in this browser.'));return;}finish(new File([blob],ratio===1?'thumbnail.webp':ratio===3?'banner.webp':'poster.webp',{type:blob.type}));},'image/webp',.82);};draw();
  });
};

(() => {
  const form=document.querySelector('.pp-branding-form');if(!form)return;
  const submit=form.querySelector('[data-banner-submit]'), zones=[...form.querySelectorAll('[data-pp-banner-drop]')];let busy=false;
  const hasCrop=()=>zones.some(zone=>zone.querySelector('[data-cropped]').files.length>0);
  function sync(){submit.disabled=busy||!hasCrop();}
  zones.forEach(zone=>{
    const source=zone.querySelector('[data-source]'),cropped=zone.querySelector('[data-cropped]'),preview=zone.querySelector('[data-crop-preview]'),placeholder=zone.querySelector('[data-crop-placeholder]'),status=zone.querySelector('[data-crop-status]');let previewUrl='';
    async function choose(file){
      if(!file||busy)return;
      if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>5*1024*1024){status.textContent='Choose a JPG, PNG or WebP image up to 5 MB.';return;}
      busy=true;sync();
      try{
        const result=await window.AyooPartnerBannerCrop(file,zone.dataset.kind==='banner'?3:16/9);
        if(!result){status.textContent='Crop cancelled. Previous selection preserved.';return;}
        if(result.size>5*1024*1024)throw Error('Cropped image exceeds 5 MB.');
        const transfer=new DataTransfer();transfer.items.add(result);cropped.files=transfer.files;
        if(previewUrl)URL.revokeObjectURL(previewUrl);previewUrl=URL.createObjectURL(result);preview.src=previewUrl;preview.hidden=false;placeholder.hidden=true;
        status.textContent='Crop ready. Save Brandings to publish on an approved active store.';
      }catch(e){status.textContent=e.message||'Unable to crop this image.';}
      finally{busy=false;sync();}
    }
    zone.querySelector('[data-browse]').addEventListener('click',()=>source.click());
    source.addEventListener('change',()=>{const f=source.files[0];source.value='';choose(f);});
    zone.addEventListener('dragover',e=>{e.preventDefault();zone.classList.add('dragging');});
    zone.addEventListener('dragleave',()=>zone.classList.remove('dragging'));
    zone.addEventListener('drop',e=>{e.preventDefault();zone.classList.remove('dragging');choose(e.dataTransfer.files[0]);});
  });
  form.addEventListener('submit',e=>{if(busy||!hasCrop()){e.preventDefault();return;}});
  sync();
})();
(() => {
  const button=document.querySelector('[data-pp-menu]'),sidebar=document.getElementById('pp-sidebar'),scrim=document.querySelector('[data-pp-menu-close]');if(!button||!sidebar||!scrim)return;
  const mobile=window.matchMedia('(max-width: 800px)');
  function setOpen(open,restore=false){
    open=Boolean(open&&mobile.matches);document.body.classList.toggle('pp-menu-open',open);button.setAttribute('aria-expanded',String(open));scrim.hidden=!open;sidebar.inert=mobile.matches&&!open;
    if(open)sidebar.querySelector('a')?.focus();else if(restore&&mobile.matches)button.focus();
  }
  button.addEventListener('click',()=>setOpen(button.getAttribute('aria-expanded')!=='true',true));
  scrim.addEventListener('click',()=>setOpen(false,true));
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&button.getAttribute('aria-expanded')==='true')setOpen(false,true);});
  mobile.addEventListener('change',()=>setOpen(false));setOpen(false);
})();

(() => {document.querySelectorAll('[data-delete-category]').forEach(form=>form.addEventListener('submit',e=>{if(!window.confirm('Delete this category? All its products will move to Uncategorized. No products will be deleted.'))e.preventDefault();}));})();

(() => {
  const dialog=document.getElementById('pp-product-modal'),form=document.getElementById('pp-product-form');if(!dialog||!form)return;
  const products=JSON.parse(document.getElementById('pp-product-data').textContent),initial=JSON.parse(document.getElementById('pp-product-initial').textContent);
  const zone=form.querySelector('[data-pp-product-drop]'),source=zone.querySelector('[data-product-source]'),cropped=zone.querySelector('[data-product-cropped]'),preview=zone.querySelector('[data-product-preview]'),placeholder=zone.querySelector('[data-product-placeholder]'),status=zone.querySelector('[data-product-status]'),save=form.querySelector('[data-product-save]');
  let busy=false,previewUrl='',existingPhoto='';
  function showPhoto(url){preview.hidden=!url;placeholder.hidden=!!url;if(url)preview.src=url;else preview.removeAttribute('src');}
  function sync(){save.disabled=busy||(!existingPhoto&&!cropped.files.length);}
  function open(data=null,category=initial.default){
    if(previewUrl)URL.revokeObjectURL(previewUrl);previewUrl='';form.reset();source.value='';cropped.value='';busy=false;
    const edit=!!data?.id;existingPhoto=data?.photo||'';
    form.elements.action.value=edit?'edit_product':'product';form.elements.product_id.value=edit?data.id:'';
    form.elements.category_id.value=String(data?.category_id??category);form.elements.product_name.value=data?.name??'';form.elements.description.value=data?.description??'';form.elements.price.value=data?.price??'';form.elements.available.checked=data?.available??true;
    document.getElementById('pp-product-modal-title').textContent=edit?'Edit Product':'Add Product';showPhoto(existingPhoto);status.textContent=existingPhoto?'Current photo. Drop a new image to replace it.':'';sync();if(!dialog.open)dialog.showModal();
  }
  async function choose(file){
    if(!file||busy)return;
    if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>5*1024*1024){status.textContent='Choose JPG, PNG or WebP up to 5 MB.';return;}
    busy=true;sync();
    try{const result=await window.AyooPartnerBannerCrop(file,1);
      if(!result){status.textContent='Crop cancelled. Previous photo preserved.';return;}
      const transfer=new DataTransfer();transfer.items.add(result);cropped.files=transfer.files;
      if(previewUrl)URL.revokeObjectURL(previewUrl);previewUrl=URL.createObjectURL(result);showPhoto(previewUrl);status.textContent='Square WebP photo ready.';
    }catch(e){status.textContent=e.message||'Unable to crop photo.';}finally{busy=false;sync();}
  }
  document.querySelectorAll('[data-pp-add-product]').forEach(btn=>btn.addEventListener('click',()=>open(null,+btn.dataset.category)));
  document.querySelectorAll('.pp-product-edit').forEach(link=>link.addEventListener('click',e=>{const id=Number(new URL(link.href).searchParams.get('edit')),product=products.find(x=>x.id===id);if(product){e.preventDefault();open(product);}}));
  dialog.querySelectorAll('[data-pp-product-close]').forEach(btn=>btn.addEventListener('click',()=>{if(!busy)dialog.close();}));
  dialog.addEventListener('cancel',e=>{if(busy)e.preventDefault();});
  dialog.addEventListener('close',()=>{if(previewUrl)URL.revokeObjectURL(previewUrl);previewUrl='';});
  zone.querySelector('[data-product-browse]').addEventListener('click',()=>source.click());
  source.addEventListener('change',()=>{const file=source.files[0];source.value='';choose(file);});
  zone.addEventListener('dragover',e=>{e.preventDefault();zone.classList.add('dragging');});
  zone.addEventListener('dragleave',()=>zone.classList.remove('dragging'));
  zone.addEventListener('drop',e=>{e.preventDefault();zone.classList.remove('dragging');choose(e.dataTransfer.files[0]);});
  form.addEventListener('submit',e=>{if(busy||(!existingPhoto&&!cropped.files.length)){e.preventDefault();status.textContent='Choose a photo and confirm the square crop.';}});
  if(initial.failed){const old=products.find(x=>x.id===initial.failed.id);open({...old,...initial.failed,photo:old?.photo||''});}
  else if(initial.edit){const data=products.find(x=>x.id===initial.edit);if(data)open(data);}
})();

// Decode private GCash QR images in the browser; the QR text is encrypted at rest by PHP.
(function(){
  function initPersonalQrUploads(){
    document.querySelectorAll('form').forEach(function(form){
      var input=form.querySelector('[data-pp-qr-file]');
      if(!input)return;
      var hidden=form.querySelector('input[name="payment_qr_string"]');
      var status=form.querySelector('[data-pp-qr-status]');
      input.addEventListener('change',function(){
        if(hidden)hidden.value='';
        var file=input.files&&input.files[0];
        if(!file){if(status)status.textContent='Choose the seller’s complete GCash QR image.';return;}
        if(!window.jsQR){if(status)status.textContent='QR decoder unavailable. Refresh and try again.';return;}
        var url=URL.createObjectURL(file),img=new Image();
        img.onload=function(){
          try{
            var canvas=document.createElement('canvas'),ctx=canvas.getContext('2d',{willReadFrequently:true});
            var scale=Math.min(1,1800/Math.max(img.naturalWidth,img.naturalHeight));
            canvas.width=Math.max(1,Math.round(img.naturalWidth*scale));canvas.height=Math.max(1,Math.round(img.naturalHeight*scale));
            ctx.drawImage(img,0,0,canvas.width,canvas.height);
            var pixels=ctx.getImageData(0,0,canvas.width,canvas.height);
            var found=window.jsQR(pixels.data,pixels.width,pixels.height,{inversionAttempts:'attemptBoth'});
            if(found&&found.data&&found.data.length<=4096&&found.data.indexOf('000201')===0){hidden.value=found.data;if(status)status.textContent='GCash QR decoded. Submit for AYOO verification.';}
            else{if(status)status.textContent='QR not detected. Upload a clear image showing the entire QR code.';}
          }catch(e){if(status)status.textContent='Unable to decode this image. Upload a clearer QR screenshot.';}
          URL.revokeObjectURL(url);
        };
        img.onerror=function(){URL.revokeObjectURL(url);if(status)status.textContent='Unable to read image.';};
        img.src=url;
      });
      form.addEventListener('submit',function(e){if(!hidden||!hidden.value){e.preventDefault();if(status)status.textContent='Wait for the GCash QR to decode before submitting.';}});
    });
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initPersonalQrUploads);else initPersonalQrUploads();
})();
