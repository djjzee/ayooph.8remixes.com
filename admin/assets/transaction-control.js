(()=>{
'use strict';
const root=document.querySelector('.tc-shell');
if(!root)return;
const api=root.dataset.api,csrf=root.dataset.csrf;
const post=async data=>{
  const response=await fetch(api,{method:'POST',credentials:'same-origin',headers:{
    'Content-Type':'application/json','X-CSRF-Token':csrf
  },body:JSON.stringify({...data,csrf})});
  const result=await response.json();
  if(!response.ok||!result.success)throw Error(result.message||'Request failed.');
  return result;
};

// Exactly two visible choices. Password modal is a required security control,
// not another settings workflow. Never claim a mode changed until API confirms.
const modeDialog=document.querySelector('#modeDialog');
const modeConfirm=document.querySelector('#confirmMode');
let selectedMode='';
document.querySelectorAll('[data-set-mode]').forEach(button=>{
  button.addEventListener('click',()=>{
    selectedMode=button.dataset.setMode;
    document.querySelector('#modeDialogTitle').textContent=
      selectedMode==='live'?'Enable Live Mode?':'Enable Sandbox Mode?';
    document.querySelector('#modeDialogMessage').textContent=
      selectedMode==='live'
       ?'Real payments may be charged. Only switch when PayMongo LIVE credentials and safety requirements are verified.'
       :'New payments will use the PayMongo TEST environment. Existing LIVE records remain stored.';
    document.querySelector('#modePassword').value='';
    modeDialog.showModal();
  });
});
document.querySelector('#cancelMode').addEventListener('click',()=>modeDialog.close());
modeConfirm.addEventListener('click',async()=>{
  const password=document.querySelector('#modePassword').value;
  if(!password){alert('Enter your Admin password.');return;}
  modeConfirm.disabled=true;
  try {
    const res=await post({action:'mode',mode:selectedMode,
      confirmation:selectedMode==='live'?'ENABLE LIVE':'ENABLE TEST',password});
    modeDialog.close();alert(res.message);window.location.reload();
  }catch(err){alert(err.message)}
  finally{modeConfirm.disabled=false;}
});

// One virtual Sandbox fund. Its authoritative balance is calculated by PHP
// from every historical TEST purchase and unresolved reservation.
const fundForm=document.querySelector('#sandboxFundForm');
const fundDialog=document.querySelector('#fundDialog');
const fundConfirm=document.querySelector('#confirmFund');
fundForm?.addEventListener('submit',e=>{
  e.preventDefault();
  const amount=fundForm.elements.amount.value.trim();
  if(!/^[0-9]{1,8}(?:\\.[0-9]{1,2})?$/.test(amount)){
    alert('Enter a peso amount, e.g. 50000.00.');return;
  }
  document.querySelector('#fundPassword').value='';
  document.querySelector('#fundConfirmText').textContent=
    'Set the Sandbox Purchase Fund budget to ₱'+amount+
    '? This is virtual TEST money only. Historical TEST purchases remain deducted.';
  fundDialog.showModal();
});
document.querySelector('#cancelFund')?.addEventListener('click',()=>fundDialog.close());
fundConfirm?.addEventListener('click',async()=>{
  const password=document.querySelector('#fundPassword').value;
  const amount=fundForm.elements.amount.value.trim();
  if(!password){alert('Enter the Admin password.');return;}
  fundConfirm.disabled=true;
  try{
    const saved=await post({action:'sandbox_fund_set',amount,password});
    fundDialog.close();
    alert(saved.message);
    window.location.reload();
  }catch(error){alert(error.message)}
  finally{fundConfirm.disabled=false;}
});

// One visible TEST reset button; password, confirmation and progress remain required.
const resetDialog=document.querySelector('#resetDialog');
const start=document.querySelector('#startReset');
let timer=null;
document.querySelectorAll('[data-open-reset]').forEach(button=>
  button.addEventListener('click',()=>{
    document.querySelector('#resetAck').checked=false;
    document.querySelector('#resetPassword').value='';
    clearInterval(timer);
    let seconds=3;
    start.disabled=true;
    start.textContent='Confirm in '+seconds+'s';
    document.querySelector('#countdownText').textContent=
      'TEST activity and balances will be backed up and cleared. LIVE money cannot be erased.';
    timer=setInterval(()=>{
      seconds--;
      if(seconds<=0){clearInterval(timer);start.disabled=false;start.textContent='Confirm TEST activity reset';}
      else start.textContent='Confirm in '+seconds+'s';
    },1000);
    resetDialog.showModal();
  })
);
const panel=document.querySelector('#progressPanel');
const bar=document.querySelector('#progressBar');
const number=document.querySelector('#progressNumber');
const status=document.querySelector('#progressStatus');
const steps=[...document.querySelectorAll('#progressSteps li')];
const paint=res=>{
  const job=res.job;panel.hidden=false;
  bar.style.width=job.progress+'%';
  number.textContent=job.progress+'%';
  document.querySelector('#progressTitle').textContent=
    job.status==='completed'?'TEST activity reset complete':
    job.status==='failed'?'Reset stopped':job.message;
  status.textContent=job.error||job.message;
  document.querySelector('#backupName').textContent=
    job.backup_prefix?'Database backup prefix: '+job.backup_prefix:'';
  steps.forEach((li,i)=>{
    li.classList.toggle('done',i<job.step);
    li.classList.toggle('active',i===job.step&&job.status==='running');
  });
  return job;
};
const run=async id=>{
  try{
    let job;
    do {
      job=paint(await post({action:'step',job_id:id}));
      if(job.status==='running')await new Promise(resolve=>setTimeout(resolve,350));
    }while(job.status==='running'||job.status==='queued');
    if(job.status==='completed')alert('TEST activity reset completed. Orders, wallets and virtual funds were verified; accounts and products remain.');
  }catch(e){status.textContent=e.message;alert(e.message);}
};
start.addEventListener('click',async()=>{
  const password=document.querySelector('#resetPassword').value;
  if(!document.querySelector('#resetAck').checked||!password){
    alert('Check the confirmation and enter your Admin password.');return;
  }
  start.disabled=true;
  try{
    const res=await post({action:'start',operation:'test',
      confirmation:'DELETE TEST TRANSACTIONS',password});
    resetDialog.close();await run(res.job_id);
  }catch(e){alert(e.message);start.disabled=false;}
});
if(root.dataset.resumeJob)run(root.dataset.resumeJob);
})();
