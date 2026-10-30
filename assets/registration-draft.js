(() => {
  'use strict';
  const prefix='ayoo.registration.v1.';
  let dbPromise;
  function database(){return dbPromise ||= new Promise((resolve,reject)=>{const request=indexedDB.open('ayoo-registration-drafts',1);request.onupgradeneeded=()=>request.result.createObjectStore('files');request.onsuccess=()=>resolve(request.result);request.onerror=()=>reject(request.error);});}
  async function fileStore(mode,work){const db=await database();return new Promise((resolve,reject)=>{const tx=db.transaction('files',mode);work(tx.objectStore('files'));tx.oncomplete=resolve;tx.onerror=()=>reject(tx.error);tx.onabort=()=>reject(tx.error);});}
  function open(role,environment='default'){
    const key=prefix+environment+'.'+role;let data={};let closed=false;
    try{data=JSON.parse(localStorage.getItem(key)||'{}');}catch(_){}
    const pending=new Set();let attachmentVersion=0;
    const report=()=>{window.dispatchEvent(new CustomEvent('ayoo-draft-error'));};
    function set(name,value){if(closed)return;data[name]=value;try{localStorage.setItem(key,JSON.stringify(data));}catch(_){report();}}
    async function clear(){closed=true;try{localStorage.removeItem(key);}catch(_){report();}await Promise.allSettled([...pending]);await fileStore('readwrite',store=>{const cursor=store.openCursor();cursor.onsuccess=()=>{const item=cursor.result;if(item){if(String(item.key).startsWith(key+'.'))item.delete();item.continue();}};}).catch(report);}
    function attach(form){
      const touched=new Set(),version=++attachmentVersion;
      const identity=el=>el.name||el.dataset.camera||el.id;
      const eligible=el=>identity(el)&&!el.readOnly&&!['password','confirm_password','csrf'].includes(identity(el))&&el.type!=='password'&&el.type!=='hidden';
      const elements=[...form.querySelectorAll('input,select,textarea')].filter(eligible);
      for(const el of elements){const name=identity(el);if(el.type!=='file'&&typeof data[name]==='string')el.value=data[name];}
      const text=event=>{const el=event.target;if(!eligible(el)||el.type==='file')return;touched.add(identity(el));set(identity(el),el.value);};
      form.addEventListener('input',text);form.addEventListener('change',text);
      form.addEventListener('change',event=>{const el=event.target;if(el.type!=='file'||!eligible(el)||!el.files?.[0])return;const name=identity(el);touched.add(name);const file=el.files[0];const task=fileStore('readwrite',store=>store.put(file,key+'.'+name)).catch(report);pending.add(task);task.finally(()=>pending.delete(task));});
      const ready=fileStore('readonly',store=>{for(const el of elements.filter(el=>el.type==='file'&&!el.dataset.camera)){const name=identity(el),request=store.get(key+'.'+name);request.onsuccess=()=>{if(closed||version!==attachmentVersion||touched.has(name)||!request.result)return;try{const transfer=new DataTransfer();transfer.items.add(request.result);el.files=transfer.files;el.dispatchEvent(new Event('change',{bubbles:true}));}catch(_){report();}};}}).catch(report);
      return ready;
    }
    return {get:name=>data[name],set,attach,clear};
  }
  window.addEventListener('ayoo-draft-error',()=>{const form=document.querySelector('#registerForm,#vendorApplication,#browserRegisterForm,#customerSignup');if(!form||form.querySelector('[data-draft-error]'))return;const message=document.createElement('small');message.dataset.draftError='1';message.setAttribute('role','status');message.textContent='Draft could not be saved on this device. Keep this page open until you finish.';form.prepend(message);});
  window.AyooRegistrationDraft={open};
})();
