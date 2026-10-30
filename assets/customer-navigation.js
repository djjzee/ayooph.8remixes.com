(function(){
  'use strict';
  const layer=document.getElementById('customerMobileNav');
  const openButton=document.querySelector('[data-customer-menu-open]');
  if(!layer||!openButton)return;
  const drawer=layer.querySelector('.customer-nav-drawer');
  let lastFocus=null;
  const sync=()=>{
    const location=document.getElementById('headerLocationText');
    const time=document.getElementById('headerTimeText');
    const mobileLocation=layer.querySelector('[data-mobile-location]');
    const mobileTime=layer.querySelector('[data-mobile-time]');
    if(location&&mobileLocation)mobileLocation.textContent=location.textContent;
    if(time&&mobileTime)mobileTime.textContent=time.textContent;
    const guest=document.getElementById('guestAccountActions');
    const member=document.getElementById('memberAccountActions');
    const mobileGuest=layer.querySelector('[data-mobile-guest]');
    const mobileMember=layer.querySelector('[data-mobile-member]');
    if(guest&&mobileGuest)mobileGuest.hidden=guest.hidden;
    if(member&&mobileMember){mobileMember.hidden=member.hidden;const name=member.querySelector('[data-customer-name]');const mobileName=mobileMember.querySelector('[data-mobile-customer-name]');if(name&&mobileName)mobileName.textContent=name.textContent;}
  };
  const open=()=>{lastFocus=document.activeElement;sync();layer.classList.add('open');layer.setAttribute('aria-hidden','false');openButton.setAttribute('aria-expanded','true');document.body.classList.add('customer-nav-open');window.setTimeout(()=>layer.querySelector('[data-customer-menu-close]')?.focus(),50);};
  const close=()=>{layer.classList.remove('open');layer.setAttribute('aria-hidden','true');openButton.setAttribute('aria-expanded','false');document.body.classList.remove('customer-nav-open');if(lastFocus instanceof HTMLElement)lastFocus.focus();};
  openButton.addEventListener('click',open);
  layer.querySelectorAll('[data-customer-menu-close]').forEach(button=>button.addEventListener('click',close));
  layer.querySelectorAll('a').forEach(link=>link.addEventListener('click',close));
  layer.querySelectorAll('[data-customer-nav-action]').forEach(button=>button.addEventListener('click',()=>{const target={location:'headerLocationBtn',time:'deliveryTimeBtn',shops:'headerShops'}[button.dataset.customerNavAction];close();window.setTimeout(()=>document.getElementById(target)?.click(),180);}));
  layer.querySelectorAll('[data-customer-nav-fulfillment]').forEach(button=>button.addEventListener('click',()=>{const target=document.querySelector('[data-fulfillment="'+button.dataset.customerNavFulfillment+'"]');close();window.setTimeout(()=>target?.click(),180);}));
  layer.querySelectorAll('[data-customer-nav-service]').forEach(button=>button.addEventListener('click',()=>{const target=document.querySelector('.service-choice[data-service="'+button.dataset.customerNavService+'"]');close();window.setTimeout(()=>target?.click(),180);}));
  document.addEventListener('keydown',event=>{if(event.key==='Escape'&&layer.classList.contains('open'))close();if(event.key==='Tab'&&layer.classList.contains('open')&&drawer){const focusable=[...drawer.querySelectorAll('a[href],button:not([disabled])')];if(!focusable.length)return;const first=focusable[0],last=focusable[focusable.length-1];if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}}});
  const observer=new MutationObserver(sync);document.querySelectorAll('#guestAccountActions,#memberAccountActions,#headerLocationText,#headerTimeText').forEach(node=>observer.observe(node,{attributes:true,childList:true,subtree:true}));
  sync();
})();
