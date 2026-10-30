(() => {
 'use strict';
 const auth=window.AyooCustomerAuth;if(!auth)return;
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 let recoveryBusy=false;
 async function recover(){
  if(recoveryBusy||!auth.token())return;recoveryBusy=true;
  try{
   const data=await auth.request('customer/cart-recoveries.php');
   for(const recovery of data.recoveries||[]){
    const marker='ayoo_recovered_order_'+recovery.order_id;
    if(localStorage.getItem(marker)){await auth.request('customer/cart-recoveries.php',{method:'POST',data:{action:'ack',order_id:recovery.order_id}});continue;}
    const available=(recovery.items||[]).filter(i=>i.is_available===true);if(!available.length)continue;
    const restore=async()=>{
     if(!window.AyooWeb?.restoreRecovery){location.href='/pabili/?restore='+recovery.order_id;return;}
     if(window.AyooWeb.cart.length&&!confirm('Replace your current cart with the cancelled order items? Current prices will be checked again.'))return;
     window.AyooWeb.restoreRecovery(recovery);localStorage.setItem(marker,'1');
     await auth.request('customer/cart-recoveries.php',{method:'POST',data:{action:'ack',order_id:recovery.order_id}});
     document.getElementById('ayooCartRecovery')?.remove();window.AyooWeb.openCart();
    };
    if(window.AyooWeb&&window.AyooWeb.cart.length===0){await restore();break;}
    if(!document.getElementById('ayooCartRecovery')){const banner=document.createElement('aside');banner.id='ayooCartRecovery';banner.className='ayoo-recovery-banner';banner.innerHTML='<span>Cancelled order items are ready for your cart.</span><button type="button">Review items</button>';banner.querySelector('button').onclick=()=>restore().catch(e=>alert(e.message));document.body.append(banner);}break;
   }
  }catch(e){console.warn('Cart recovery:',e.message);}finally{recoveryBusy=false;}
 }
 window.AyooPabiliRecovery={refresh:recover};
 window.addEventListener('ayoo-order-placed',event=>{
  const order=(event.detail?.orders||[]).find(o=>o.fulfillment_mode==='smart_pabili');if(!order)return;
  const root=document.getElementById('checkoutContent');if(!root)return;root.dataset.searchOrder=order.order_no;
  let timer;
  const refresh=async()=>{
   if(root.dataset.searchOrder!==order.order_no){clearInterval(timer);return;}
   try{
    const data=await auth.request('customer/orders/detail.php?order_no='+encodeURIComponent(order.order_no));const f=data.pabili_dispatch;if(!f)return;
    let panel=root.querySelector('[data-pabili-search]');if(!panel){panel=document.createElement('section');panel.dataset.pabiliSearch='1';panel.className='ayoo-finding-rider';root.prepend(panel);}
    panel.innerHTML=(f.finding_rider?'<span class="ayoo-search-spinner" aria-hidden="true"></span>':'')+'<h3>'+esc(f.finding_rider?'Finding your rider…':data.order.status_label)+'</h3><p>'+esc(f.message||'Track your order from your account.')+'</p>'+(f.can_cancel?'<button type="button" data-search-cancel>Cancel order</button>':'');
    panel.querySelector('[data-search-cancel]')?.addEventListener('click',async()=>{if(!confirm('Cancel this order? Paid refunds go to AYOO Pay.'))return;try{await auth.request('customer/orders/cancel.php',{method:'POST',data:{order_no:order.order_no,reason:'Cancelled by customer while finding rider.'}});await refresh();await recover();}catch(e){alert(e.message);}});
    if(['cancelled','delivered'].includes(data.order.status)){clearInterval(timer);if(data.order.status==='cancelled')await recover();}
   }catch(e){console.warn('Finding rider:',e.message);}
  };refresh();timer=setInterval(refresh,5000);
 });
 setInterval(()=>{if(!document.hidden)recover();},15000);window.addEventListener('ayoo-customer-session',recover);recover();
})();
