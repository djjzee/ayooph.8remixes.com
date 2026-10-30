(()=>{
 const form=document.getElementById('p1-simulate');
 if(!form)return;
 const money=n=>'₱'+Number(n||0).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2});
 const error=document.getElementById('p1-sim-error');
 const warning=document.getElementById('p1-distance-warning');
 let seq=0;
 const run=async()=>{
  if(!form.reportValidity())return;
  const current=++seq;
  const data=new FormData(form);
  data.append('csrf',form.dataset.token||'');
  error.textContent='';
  try{
   const response=await fetch('phase1_simulate.php',{method:'POST',body:data,credentials:'same-origin',cache:'no-store'});
   const json=await response.json();
   if(current!==seq)return;
   if(!response.ok||!json.ok)throw new Error(json.error||'Calculation unavailable.');
   Object.entries(json.result).forEach(([key,val])=>{
    const el=document.querySelector(`[data-p1-result="${key}"]`);
    if(el)el.textContent=money(val);
   });
   const messages=[];
   if(!json.result.within_max_delivery_distance)messages.push('Delivery distance exceeds the configured maximum; this preview would not be eligible for assignment.');
   if(!json.result.within_initial_rider_search_radius)messages.push('Pickup distance exceeds the initial rider search radius.');
   warning.textContent=messages.join(' ');
  }catch(e){if(current===seq)error.textContent=e.message||'Unable to calculate.';}
 };
 form.addEventListener('submit',e=>{e.preventDefault();run();});
 form.querySelectorAll('input').forEach(input=>input.addEventListener('change',run));
 if(!form.querySelector('button[type="submit"]').disabled)run();
})();
