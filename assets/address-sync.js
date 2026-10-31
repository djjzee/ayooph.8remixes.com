/* AYOO universal Geoapify address and coordinates sync (no Google Places calls). */
window.AyooAddressSync=async function({input,onPin,onStatus=()=>{}}){
  let version=0,pending=false,valid=false,timer=0,suggestionsTimer=0;
  const list=document.createElement('div');list.className='ayoo-address-suggestions';input.insertAdjacentElement('afterend',list);
  const credit=document.createElement('small');credit.innerHTML='Address search powered by <a href="https://www.geoapify.com/" target="_blank" rel="noopener noreferrer">Geoapify</a>';list.insertAdjacentElement('afterend',credit);
  list.style.cssText='position:relative;z-index:10;max-height:200px;overflow-y:auto;background:white;box-shadow:0 5px 16px #0002;border-radius:10px';
  function status(msg,ok=false){pending=false;valid=ok;onStatus(msg);}
  async function lookup(mode,params){
    const url=new URL('/api/v1/location/address_lookup.php',location.origin);url.searchParams.set('mode',mode);
    Object.entries(params).forEach(([k,v])=>url.searchParams.set(k,String(v)));
    const res=await fetch(url,{cache:'no-store',headers:{Accept:'application/json'}});
    const data=await res.json().catch(()=>({}));
    if(!res.ok||!data.ok)throw Error(data.message||'Address lookup temporarily unavailable');
    return data.results||[];
  }
  async function setRow(row,ticket){
    if(ticket!==version)return false;
    input.value=row.formatted;
    input.dispatchEvent(new Event('change',{bubbles:true}));
    list.replaceChildren();
    await onPin(row.lat,row.lng);
    if(ticket===version){status('',true);return true;}
    return false;
  }
  async function forward(){
    const ticket=++version,query=input.value.trim();clearTimeout(timer);clearTimeout(suggestionsTimer);
    if(query.length<3){status('Enter a more complete address.');return false;}
    pending=true;onStatus('Finding address…');
    try{
      const rows=await lookup('search',{text:query});
      if(ticket!==version)return false;
      if(!rows.length)throw Error('Address not found. Choose a suggestion or set an exact pin.');
      return await setRow(rows[0],ticket);
    }catch(e){if(ticket===version)status(e.message);return false;}
  }
  async function reverse(lat,lng){
    const ticket=++version;pending=true;clearTimeout(timer);clearTimeout(suggestionsTimer);list.replaceChildren();
    try{
      const rows=await lookup('reverse',{lat,lng});
      if(ticket!==version)return false;
      if(rows[0]){input.value=rows[0].formatted;input.dispatchEvent(new Event('change',{bubbles:true}));}
      await onPin(lat,lng);
      if(ticket===version){status(rows.length?'':'Pin placed; enter nearby landmark if needed.',true);return true;}
      return false;
    }catch(e){if(ticket===version){await onPin(lat,lng);status('Pin placed; address lookup unavailable.',true);return true;}return false;}
  }
  input.addEventListener('input',()=>{
    const ticket=++version;pending=true;valid=false;onStatus('Choose an address suggestion or map pin…');
    clearTimeout(timer);clearTimeout(suggestionsTimer);list.replaceChildren();
    const query=input.value.trim();if(query.length<3)return;
    suggestionsTimer=setTimeout(async()=>{
      try{
        const rows=await lookup('autocomplete',{text:query});
        if(ticket!==version)return;list.replaceChildren();
        rows.slice(0,5).forEach(row=>{const btn=document.createElement('button');btn.type='button';btn.textContent=row.formatted;
          btn.onclick=()=>{void setRow(row,version).catch(()=>status('Address selection unavailable.'));};
          list.append(btn);
        });
      }catch(e){if(ticket===version)onStatus(e.message||'Address search unavailable.');}
    },500);
  });
  input.addEventListener('blur',()=>setTimeout(()=>list.replaceChildren(),250));
  return {forward,reverse,ready:()=>valid&&!pending};
};
