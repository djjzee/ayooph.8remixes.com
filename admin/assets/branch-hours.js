(() => {
  'use strict';let busy=false;
  async function refresh(){
    if(document.hidden||busy)return;busy=true;
    try{
      const response=await fetch('branch_status.php',{cache:'no-store',headers:{Accept:'application/json'}});
      if(!response.ok)return;const data=await response.json();if(!data.success)return;
      document.querySelectorAll('[data-branch-hours]').forEach(el=>{const state=data.branches[el.dataset.branchHours];if(state)el.textContent=state.operating_label;});
      const clock=document.querySelector('[data-branch-clock]');if(clock)clock.textContent=data.time_pht;
    }catch(error){}finally{busy=false;}
  }
  setInterval(refresh,30000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)void refresh();});void refresh();
})();
