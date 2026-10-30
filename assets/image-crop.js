/* Fixed output frames shared by the vendor upload previews and storefront. */
window.AyooImageCrop = async function(file, ratio=1) {
  if(!file || !file.type.startsWith('image/')) throw Error('Choose an image.');
  if(file.size>15*1024*1024) throw Error('Choose an image smaller than 15 MB.');
  const url=URL.createObjectURL(file), img=new Image();
  try {img.src=url;await img.decode();} catch(e){URL.revokeObjectURL(url);throw Error('Unable to open this image.');}
  return new Promise((resolve,reject)=>{
    const dialog=document.createElement('dialog');dialog.className='ayoo-crop';
    dialog.innerHTML='<h2>Crop '+(ratio===1?'square thumbnail':ratio===3?'store banner':'front-page poster')+'</h2><p>Drag the image to choose what customers see.</p><canvas aria-label="Drag image to crop"></canvas><label>Zoom <input type="range" min="1" max="4" step=".01" value="1"></label><div><button type="button" data-cancel>Cancel</button><button type="button" data-done>Use this crop</button></div>';
    document.body.append(dialog);dialog.showModal();const canvas=dialog.querySelector('canvas'), ctx=canvas.getContext('2d');
    canvas.width=900;canvas.height=900/ratio;canvas.style.width='min(100%, '+(55*ratio)+'vh)';canvas.style.height='auto';canvas.style.maxHeight='none';let zoom=1,x=0,y=0,start=null;
    const base=Math.max(canvas.width/img.width,canvas.height/img.height);
    function draw(){const w=img.width*base*zoom,h=img.height*base*zoom;x=Math.max(-(w-canvas.width)/2,Math.min((w-canvas.width)/2,x));y=Math.max(-(h-canvas.height)/2,Math.min((h-canvas.height)/2,y));ctx.clearRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,(canvas.width-w)/2+x,(canvas.height-h)/2+y,w,h);}
    canvas.onpointerdown=e=>{canvas.setPointerCapture(e.pointerId);start={x:e.clientX,y:e.clientY};};canvas.onpointermove=e=>{if(!start)return;const r=canvas.getBoundingClientRect();x+=(e.clientX-start.x)*canvas.width/r.width;y+=(e.clientY-start.y)*canvas.height/r.height;start={x:e.clientX,y:e.clientY};draw();};canvas.onpointerup=canvas.onpointercancel=()=>start=null;
    dialog.querySelector('input').oninput=e=>{zoom=+e.target.value;draw();};
    function finish(blob){dialog.close();dialog.remove();URL.revokeObjectURL(url);resolve(blob);}
    dialog.querySelector('[data-cancel]').onclick=()=>finish(null);dialog.oncancel=e=>{e.preventDefault();finish(null);};
    dialog.querySelector('[data-done]').onclick=()=>{const output=document.createElement('canvas');output.width=ratio===1?720:ratio===3?1800:1600;output.height=output.width/ratio;const factor=output.width/canvas.width,w=img.width*base*zoom,h=img.height*base*zoom;output.getContext('2d').drawImage(img,((canvas.width-w)/2+x)*factor,((canvas.height-h)/2+y)*factor,w*factor,h*factor);output.toBlob(blob=>{if(!blob){finish(null);return;}finish(new File([blob],ratio===1?'thumbnail.webp':ratio===3?'banner.webp':'poster.webp',{type:blob.type}));},'image/webp',.82);};draw();
  });
};
