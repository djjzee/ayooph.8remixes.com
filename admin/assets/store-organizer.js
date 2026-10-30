(() => {
  'use strict';
  const themeButton=document.querySelector('[data-so-theme-toggle]');
  function applyTheme(theme){document.documentElement.dataset.ccTheme=theme==='dark'?'dark':'light';if(themeButton){const dark=theme==='dark';themeButton.textContent=dark?'Light mode':'Night mode';themeButton.setAttribute('aria-pressed',String(dark));}}
  applyTheme(document.documentElement.dataset.ccTheme);
  themeButton?.addEventListener('click',()=>{const theme=document.documentElement.dataset.ccTheme==='dark'?'light':'dark';applyTheme(theme);try{localStorage.setItem('ayoo_cc_theme',theme);}catch(_e){}});
  window.addEventListener('storage',event=>{if(event.key==='ayoo_cc_theme')applyTheme(event.newValue);});
  const categoryNav=document.querySelector('.so-category-nav');
  const revealCategory=()=>{const active=categoryNav?.querySelector('[aria-current=page]');if(!active)return;if(categoryNav.scrollWidth>categoryNav.clientWidth){categoryNav.scrollLeft=Math.max(0,active.offsetLeft-(categoryNav.clientWidth-active.offsetWidth)/2);}else{const panel=categoryNav.closest('.so-category-panel');if(panel)panel.scrollTop=Math.max(0,active.offsetTop-(panel.clientHeight-active.offsetHeight)/2);}};
  revealCategory();window.addEventListener('resize',revealCategory);
  document.querySelectorAll('[data-open-dialog]').forEach(button=>button.addEventListener('click',()=>document.getElementById(button.dataset.openDialog)?.showModal()));
  document.querySelectorAll('[data-close-dialog]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
  document.querySelectorAll('[data-auto-toggle] input[type=checkbox]').forEach(input=>input.addEventListener('change',()=>input.form.requestSubmit()));
  document.querySelectorAll('[data-hours-row]').forEach(row=>{const closed=row.querySelector('[data-hours-closed]'),allDay=row.querySelector('[data-hours-all-day]');closed?.addEventListener('change',()=>{if(closed.checked)allDay.checked=false;});allDay?.addEventListener('change',()=>{if(allDay.checked)closed.checked=false;});});
  document.querySelectorAll('[data-quick-24]').forEach(toggle=>{const form=toggle.form,apply=()=>form?.querySelectorAll('input[type=time]').forEach(input=>{input.disabled=toggle.checked;});toggle.addEventListener('change',apply);apply();});
  const catalogForms=[...document.querySelectorAll('[data-catalog-product-form]')],catalogBar=document.querySelector('[data-catalog-savebar]'),catalogDialog=document.getElementById('soUnsavedCatalog');
  let catalogSaving=false,pendingCatalogHref='';
  const dirtyCatalogForms=()=>catalogForms.filter(form=>form.dataset.dirty==='1');
  const updateCatalogBar=()=>{const count=dirtyCatalogForms().length;if(catalogBar){catalogBar.hidden=count===0;const label=catalogBar.querySelector('[data-dirty-count]');if(label)label.textContent=String(count);}};
  const markCatalogDirty=form=>{if(catalogSaving)return;form.dataset.dirty='1';form.classList.add('so-catalog-dirty');updateCatalogBar();};
  catalogForms.forEach(form=>{form.querySelectorAll('input:not([type=hidden]),select,textarea').forEach(field=>{field.addEventListener('input',()=>markCatalogDirty(form));field.addEventListener('change',()=>markCatalogDirty(form));});form.addEventListener('submit',event=>{event.preventDefault();event.stopImmediatePropagation();markCatalogDirty(form);saveCatalogChanges();});});
  async function saveCatalogChanges(destination=''){
    const forms=dirtyCatalogForms();if(!forms.length){if(destination)location.assign(destination);return true;}catalogSaving=true;catalogBar?.setAttribute('aria-busy','true');
    try{for(const form of forms){const response=await fetch(form.action||location.href,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{Accept:'text/html'}});const html=await response.text();const parsed=new DOMParser().parseFromString(html,'text/html'),error=parsed.querySelector('.so-error');if(!response.ok||error)throw new Error(error?.textContent?.trim()||'A product change could not be saved.');form.dataset.dirty='0';form.classList.remove('so-catalog-dirty');}
      updateCatalogBar();if(destination)location.assign(destination);else location.reload();return true;
    }catch(error){showError(error.message||'Catalog changes could not be saved.');return false;}finally{catalogSaving=false;catalogBar?.removeAttribute('aria-busy');}
  }
  document.querySelector('[data-save-catalog]')?.addEventListener('click',()=>saveCatalogChanges());
  document.addEventListener('click',event=>{const link=event.target.closest('a[href]');if(!link||!dirtyCatalogForms().length||link.target==='_blank'||link.hasAttribute('download'))return;event.preventDefault();pendingCatalogHref=link.href;if(catalogDialog&&!catalogDialog.open)catalogDialog.showModal();});
  catalogDialog?.querySelector('[data-save-and-continue]')?.addEventListener('click',async()=>{catalogDialog.close();await saveCatalogChanges(pendingCatalogHref);});
  catalogDialog?.querySelector('[data-stay-here]')?.addEventListener('click',()=>{pendingCatalogHref='';catalogDialog.close();});
  catalogDialog?.querySelector('[data-discard-and-continue]')?.addEventListener('click',()=>{const href=pendingCatalogHref;catalogForms.forEach(form=>form.dataset.dirty='0');updateCatalogBar();catalogDialog.close();if(href)location.assign(href);});
  window.addEventListener('beforeunload',event=>{if(dirtyCatalogForms().length&&!catalogSaving){event.preventDefault();event.returnValue='';}});
  document.querySelectorAll('[data-photo-drop]').forEach(zone=>{
    const input=zone.querySelector('input[type=file]'),form=zone.closest('form');
    const selected=()=>{if(!input.files?.length||form.dataset.sending==='1')return;const file=input.files[0];if(file.size>5*1024*1024||!(/image\/(jpeg|png|webp)/.test(file.type)||/\.(jpe?g|png|webp)$/i.test(file.name))){input.value='';showError('Use a JPG, PNG or WebP image up to 5 MB.');return;}
      const saved=form.querySelector('[name=library_image_id]');if(saved)saved.value='';let img=zone.querySelector('img');if(!img){img=document.createElement('img');img.alt='Selected product photo';zone.prepend(img);}if(img.dataset.previewUrl)URL.revokeObjectURL(img.dataset.previewUrl);img.dataset.previewUrl=URL.createObjectURL(file);img.src=img.dataset.previewUrl;img.hidden=false;
      if(form.hasAttribute('data-auto-photo'))form.requestSubmit();
    };
    input.addEventListener('change',selected);
    ['dragenter','dragover'].forEach(type=>zone.addEventListener(type,event=>{event.preventDefault();zone.classList.add('drag-over');}));
    zone.addEventListener('dragleave',()=>zone.classList.remove('drag-over'));
    zone.addEventListener('drop',event=>{event.preventDefault();zone.classList.remove('drag-over');if(form.dataset.sending==='1')return;const files=event.dataTransfer?.files;if(!files?.length)return;const transfer=new DataTransfer();transfer.items.add(files[0]);input.files=transfer.files;selected();});
  });
  const photoDialog=document.getElementById('soPhotoPicker');let photoForm=null,photoPage=1,photoMore=false,photoBusy=false;
  async function showPhotos(){if(!photoDialog||photoBusy)return;photoBusy=true;const area=photoDialog.querySelector('[data-photo-choices]');area.textContent='Loading photos…';try{const url=new URL(location.href);url.searchParams.set('photo_picker','1');url.searchParams.set('photo_page',String(photoPage));const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'}});if(!response.ok)throw new Error('Photos could not load.');const data=await response.json();photoMore=Boolean(data.more);area.replaceChildren();for(const item of data.items||[]){const button=document.createElement('button');button.type='button';const img=document.createElement('img');img.src=item.image_path;img.alt=item.suggested_name;img.loading='lazy';const name=document.createElement('small');name.textContent=item.suggested_name;button.append(img,name);button.addEventListener('click',()=>choosePhoto(item));area.append(button);}if(!area.children.length)area.textContent='No saved photos available. Drop a new photo instead.';photoDialog.querySelector('[data-photo-page]').textContent=String(photoPage);photoDialog.querySelector('[data-photo-prev]').disabled=photoPage<=1;photoDialog.querySelector('[data-photo-next]').disabled=!photoMore;}catch(error){area.textContent=error.message||'Photos could not load.';}finally{photoBusy=false;}}
  function choosePhoto(item){if(!photoForm)return;if(photoForm.hasAttribute('data-draft-photo')){photoForm.querySelector('[name=library_image_id]').value=String(item.id);photoForm.querySelector('[name=image]').value='';const img=photoForm.querySelector('[data-photo-drop] img');img.src=item.image_path;img.hidden=false;photoDialog.close();return;}
    photoForm.querySelector('[name=image]').value='';const action=photoForm.elements.namedItem('action'),oldAction=action.value;const picked=document.createElement('input');picked.type='hidden';picked.name='image_id';picked.value=String(item.id);photoForm.append(picked);action.value='product_image_pick';photoDialog.close();photoForm.requestSubmit();action.value=oldAction;picked.remove();
  }
  document.querySelectorAll('[data-pick-photo]').forEach(button=>button.addEventListener('click',()=>{if(!photoDialog)return;photoForm=button.closest('form');photoPage=1;photoDialog.showModal();showPhotos();}));
  photoDialog?.querySelector('[data-photo-prev]')?.addEventListener('click',()=>{if(photoPage>1&&!photoBusy){photoPage--;showPhotos();}});
  photoDialog?.querySelector('[data-photo-next]')?.addEventListener('click',()=>{if(photoMore&&!photoBusy){photoPage++;showPhotos();}});
  document.querySelectorAll('[data-product-thumbnail]').forEach(img=>{const missing=()=>{img.hidden=true;const fallback=img.parentElement.querySelector('[data-image-fallback]');if(fallback)fallback.hidden=false;};img.addEventListener('error',missing,{once:true});if(img.complete&&img.naturalWidth===0)missing();});
  document.querySelector('[data-so-close-nav]')?.addEventListener('click',()=>document.querySelector('.sidebar')?.classList.remove('mobile-open'));
  document.querySelectorAll('[data-select-all]').forEach(toggle => toggle.addEventListener('change', () => {
    document.querySelectorAll('input[name="' + CSS.escape(toggle.dataset.selectAll) + '"]').forEach(input => { input.checked = toggle.checked; });
  }));
  document.querySelectorAll('.so-main input[type="number"]').forEach(input => { if (/^(price|variant_prices\[|option_prices\[|bundle_prices\[)/.test(input.name)) { input.step = '0.01'; input.min = /^(option_prices|bundle_prices)/.test(input.name) ? '0' : '0.01'; input.max = '100000'; } });
  document.querySelectorAll('.so-main form[method="post"]').forEach(form => form.addEventListener('submit', event => {
    if (form.dataset.sending === '1') { event.preventDefault(); return; }
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) { event.preventDefault(); return; }
    if (!form.hasAttribute('data-upload')) {
      form.dataset.sending = '1';
      // Keep the submitting button's name/value available to the browser.
      setTimeout(() => form.querySelectorAll('button').forEach(button => { button.disabled = true; }), 0);
      return;
    }
    event.preventDefault();
    const request = new XMLHttpRequest();
    const progress = form.querySelector('progress');
    form.dataset.sending = '1';
    if (progress) { progress.hidden = false; progress.value = 0; }
    form.querySelectorAll('button').forEach(button => { button.disabled = true; });
    request.open('POST', form.getAttribute('action') || window.location.href);
    if(form.hasAttribute('data-auto-photo'))request.setRequestHeader('Accept','application/json');
    request.upload.onprogress = e => { if (progress && e.lengthComputable) progress.value = e.loaded / e.total * 100; };
    const restore = () => { form.dataset.sending = '0'; form.querySelectorAll('button').forEach(button => { button.disabled = false; }); };
    request.onload = () => {
      if(form.hasAttribute('data-auto-photo')){try{const result=JSON.parse(request.responseText);if(request.status<200||request.status>=300||!result.success)throw new Error(result.message||'Photo could not be saved.');const card=form.closest('.so-catalog-card');card?.querySelectorAll('input[name=catalog_version]').forEach(input=>{input.value=String(result.data.catalog_version);});let img=form.querySelector('[data-photo-drop] img');if(!img){img=document.createElement('img');form.querySelector('[data-photo-drop]').prepend(img);}if(img.dataset.previewUrl)URL.revokeObjectURL(img.dataset.previewUrl);img.src=result.data.image_url;img.hidden=false;form.querySelector('[name=image]').value='';let note=form.querySelector('[data-photo-status]');if(!note){note=document.createElement('small');note.dataset.photoStatus='';note.setAttribute('role','status');form.append(note);}note.textContent='Photo saved';if(progress)progress.hidden=true;restore();}catch(error){showError(error.message||'Photo could not be saved.');restore();}return;}
      if (request.status >= 200 && request.status < 400) {
        const result = new DOMParser().parseFromString(request.responseText, 'text/html');
        const error = result.querySelector('.so-error');
        if (error) { showError(error.textContent); restore(); return; }
        window.location.assign(request.responseURL);
      } else { showError('Upload failed. Check the file and try again.'); restore(); }
    };
    request.onerror = () => { showError('Connection interrupted. Reload to check the saved result before retrying.'); restore(); };
    request.send(new FormData(form));
  }));
  function showError(message) {
    const scope=document.querySelector('dialog[open]')||document;
    let node = scope.querySelector('.so-error');
    if (!node) { node = document.createElement('div'); node.className = 'so-alert so-error'; node.setAttribute('role', 'alert'); if(scope===document)document.querySelector('.so-header').after(node);else scope.querySelector('header').after(node); }
    node.textContent = message; node.scrollIntoView({ block: 'center' });
  }
  window.addEventListener('pageshow', () => document.querySelectorAll('.so-main form').forEach(form => { delete form.dataset.sending; form.querySelectorAll('button').forEach(button => { button.disabled = false; }); }));
})();
