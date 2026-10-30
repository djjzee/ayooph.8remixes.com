const menuBtn=document.querySelector('[data-menu]');
const sidebar=document.querySelector('.sidebar');
const menuClose=document.querySelector('[data-menu-close]');
if(menuBtn&&sidebar){menuBtn.addEventListener('click',()=>sidebar.classList.toggle('mobile-open'));}
if(menuClose&&sidebar){menuClose.addEventListener('click',()=>sidebar.classList.remove('mobile-open'));}
document.querySelectorAll('[data-close-drawer]').forEach(el=>el.addEventListener('click',()=>{window.location.href='?section=orders';}));
const passwordToggle=document.querySelector('[data-password-toggle]');
const passwordInput=document.getElementById('adminPassword');
if(passwordToggle&&passwordInput){
  passwordToggle.addEventListener('click',()=>{
    const show=passwordInput.type==='password';
    passwordInput.type=show?'text':'password';
    passwordToggle.textContent=show?'Hide':'Show';
    passwordToggle.setAttribute('aria-label',show?'Hide password':'Show password');
  });
}


// Shared AYOO Admin image preview. Any uploaded-content image marked with
// data-admin-image opens here instead of navigating away from the admin page.
(() => {
  const images=[...document.querySelectorAll('img[data-admin-image]')];
  if(!images.length)return;
  const modal=document.createElement('div');
  modal.className='admin-image-modal';
  modal.setAttribute('aria-hidden','true');
  modal.innerHTML='<div class="admin-image-modal-dialog" role="dialog" aria-modal="true" aria-label="Image preview"><button type="button" class="admin-image-modal-close" aria-label="Close image">×</button><img class="admin-image-modal-image" alt=""><div class="admin-image-modal-caption"></div></div>';
  document.body.appendChild(modal);
  const preview=modal.querySelector('.admin-image-modal-image');
  const caption=modal.querySelector('.admin-image-modal-caption');
  const close=()=>{modal.classList.remove('open');modal.setAttribute('aria-hidden','true');preview.removeAttribute('src');document.body.style.overflow='';};
  const open=(img)=>{preview.src=img.currentSrc||img.src;preview.alt=img.alt||'Image preview';caption.textContent=img.alt||'';modal.classList.add('open');modal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';};
  images.forEach(img=>img.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();open(img);}));
  modal.querySelector('.admin-image-modal-close').addEventListener('click',close);
  modal.addEventListener('click',e=>{if(e.target===modal)close();});
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&modal.classList.contains('open'))close();});
})();

// APK uploads use XHR so large files show real browser upload progress.
document.querySelectorAll('.apk-upload-form').forEach(form=>{
  form.addEventListener('submit',event=>{
    event.preventDefault();
    if(form.classList.contains('uploading'))return;
    const file=form.querySelector('input[type="file"]')?.files?.[0];
    if(!file){form.reportValidity();return;}
    const box=form.querySelector('[data-upload-progress]');
    const progress=box?.querySelector('progress');
    const status=box?.querySelector('[data-upload-status]');
    const percent=box?.querySelector('[data-upload-percent]');
    const button=form.querySelector('.apk-upload-button');
    box.hidden=false;form.classList.add('uploading');if(button)button.disabled=true;
    const xhr=new XMLHttpRequest();
    xhr.open('POST',form.action,true);
    xhr.upload.addEventListener('progress',e=>{
      if(!e.lengthComputable)return;
      const value=Math.min(100,Math.round((e.loaded/e.total)*100));
      if(progress)progress.value=value;if(percent)percent.textContent=value+'%';
      if(status)status.textContent=value<100?'Uploading APK…':'Upload received. Validating APK…';
    });
    xhr.addEventListener('load',()=>{
      if(progress)progress.value=100;if(percent)percent.textContent='100%';
      if(status)status.textContent='Finished. Refreshing app details…';
      window.location.assign('index.php?section=apps');
    });
    xhr.addEventListener('error',()=>{
      form.classList.remove('uploading');if(button)button.disabled=false;
      if(status)status.textContent='Upload interrupted. Check your connection and try again.';
      if(percent)percent.textContent='Failed';
    });
    xhr.send(new FormData(form));
  });
});

// RBAC UI enforcement. The server repeats these checks in actions.php; this
// only removes controls an office user is not allowed to operate.
(() => {
  const permissions=Array.isArray(window.AYOO_ADMIN_PERMISSIONS)?window.AYOO_ADMIN_PERMISSIONS:null;
  if(!permissions)return;
  const has=(p)=>permissions.includes('*')||permissions.includes(p);
  const actionPermissions={
    service_city_add:'serviceareas.manage',service_city_update:'serviceareas.manage',service_city_delete:'serviceareas.manage',service_city_refresh_boundary:'serviceareas.manage',
    home_asset_upload:'homecontent.manage',settings_save:'settings.manage',promo_save:'promos.manage',promo_toggle:'promos.manage',
    payout_review:'payouts.manage',financial_adjustment:'finance.manage',partner_application:'applications.manage',rider_remittance:'finance.manage',
    social_report:'social.manage',social_post_status:'social.manage',vendor_open:'vendors.manage',product_available:'products.manage',
    order_status:'orders.manage',pabili_status:'pabili.manage',pharmacy_status:'pharmacy.manage',
    staff_create:'staff.create',staff_update:'staff.manage',staff_reset_password:'staff.manage'
  };
  document.querySelectorAll('form[action="actions.php"]').forEach(form=>{
    const input=form.querySelector('input[name="action"]');
    if(!input)return;
    let needed=actionPermissions[input.value];
    if(input.value==='user_status'){
      const section=String(window.AYOO_ADMIN_SECTION||'');
      needed={customers:'customers.manage',vendors:'vendors.manage',riders:'riders.manage'}[section];
    }
    if(needed&&!has(needed)){
      form.classList.add('rbac-control-hidden');
      form.setAttribute('aria-hidden','true');
    }
  });
  document.querySelectorAll('form[action="apk_upload.php"],form[action="app_links_save.php"]').forEach(form=>{
    if(!has('apps.manage'))form.classList.add('rbac-control-hidden');
  });
})();


// Accessible, click-to-open Tagalog help in the admin sidebar.
(() => {
  const buttons=[...document.querySelectorAll('.ayoo-sidebar .nav-info-toggle')];
  const close=(button)=>{
    const copy=document.getElementById(button.getAttribute('aria-controls'));
    if(!copy)return;
    copy.hidden=true;
    button.setAttribute('aria-expanded','false');
  };
  buttons.forEach(button=>button.addEventListener('click',()=>{
    const copy=document.getElementById(button.getAttribute('aria-controls'));
    if(!copy)return;
    const shouldOpen=copy.hidden;
    buttons.forEach(close);
    if(shouldOpen){copy.hidden=false;button.setAttribute('aria-expanded','true');}
  }));
  document.addEventListener('keydown',event=>{
    if(event.key==='Escape')buttons.forEach(close);
  });
})();


// AYOO Admin sidebar: accessible collapsible groups. The active page's group
// is already expanded by PHP, so navigation works even when JS is unavailable.
(() => {
  const groups=[...document.querySelectorAll('.ayoo-sidebar [data-admin-nav-group]')];
  groups.forEach(group => {
    const toggle=group.querySelector('.admin-nav-group-toggle');
    if(!toggle)return;
    const panel=document.getElementById(toggle.getAttribute('aria-controls'));
    if(!panel)return;
    toggle.addEventListener('click',() => {
      const open=toggle.getAttribute('aria-expanded')!=='true';
      toggle.setAttribute('aria-expanded',String(open));
      panel.hidden=!open;
      group.classList.toggle('is-current',open);
    });
  });
})();
