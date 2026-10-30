(() => {
 'use strict';
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const money=c=>'₱'+(Number(c||0)/100).toFixed(2);
 let busy=false;
 window.AyooShoppingCustomer={async render(orderNo){
  if(busy)return;
  const root=document.getElementById('customerOrderDetail');if(!root)return;
  try{
   const {shopping:s}=await AyooCustomerAuth.request('orders/shopping.php?order_no='+encodeURIComponent(orderNo));
   if(!s)return;
   const pricing=s.pricing||{};
   let panel=document.getElementById('customerShopping');
   if(!panel){panel=document.createElement('section');panel.id='customerShopping';panel.className='customer-receipt';root.prepend(panel);}
   const requests=(s.requests||[]).filter(r=>r.status==='pending').map(r=>{
    const payment=r.kind==='payment';
    return '<article><b>'+esc(r.proposal.name||r.proposal.original?.item_name||r.kind)+'</b><p>'+esc(r.kind)+' · '+Number(r.seconds_remaining)+' seconds remaining'+(r.proposal.total_cents!==undefined?' · '+money(r.proposal.total_cents):'')+'</p>'+
     (payment?'<p>Approve to pay this additional amount from AYOO Pay. Final order total: '+money(r.proposal.final_total_cents)+'. Top up through the existing Wallet screen if needed, then return here.</p>':'')+
     (r.kind!=='availability'?'<button type="button" data-sp-id="'+Number(r.id)+'" data-sp-decision="approve">'+(payment?'Approve &amp; pay':'Approve')+'</button>':'')+
     ' <button type="button" data-sp-id="'+Number(r.id)+'" data-sp-decision="reject">Reject</button>'+
     (r.order_item_id!==null?' <button type="button" data-sp-id="'+Number(r.id)+'" data-sp-decision="remove">Remove item</button>':'')+'</article>';
   }).join('');
   panel.innerHTML=(s.dispatch?.finding_rider?'<div class="ayoo-finding-rider"><span class="ayoo-search-spinner" aria-hidden="true"></span><h3>Finding your rider…</h3><p>'+esc(s.dispatch.message)+'</p></div>':'')+'<h3>AYOO Assisted Purchase</h3><p>'+esc(s.state.replaceAll('_',' '))+'</p>'+
    (s.test_only?'<p>TEST payments — do not send real purchase funds.</p>':'')+requests+
    (s.final_total_cents!==null?'<p>Confirmed final payable: '+money(s.final_total_cents)+'</p>':'')+
    (Number(pricing.prepaid_cents)>0?'<p>Paid online: '+money(pricing.prepaid_cents)+'</p>':'')+
    (Number(pricing.cod_due_cents)>0?'<p><b>Cash due at delivery: '+money(pricing.cod_due_cents)+'</b></p>':'')+
    (Number(pricing.refund_to_ayoo_pay_cents)>0?'<p>Refund to AYOO Pay: '+money(pricing.refund_to_ayoo_pay_cents)+'</p>':'')+
    (Number(s.refunded_cents)>0?'<p>Returned to AYOO Pay: '+money(s.refunded_cents)+'</p>':'')+
    '<p>Contact your rider using the existing order chat.</p>'+
    (!['completed','cancelled'].includes(s.state)?'<button type="button" data-sp-cancel>'+(s.dispatch?.can_cancel?'Cancel order':'Request cancellation review')+'</button>':'')+'<p role="alert" data-sp-error></p>';
   panel.querySelectorAll('[data-sp-decision],[data-sp-cancel]').forEach(b=>b.onclick=async()=>{
    if(b.hasAttribute('data-sp-cancel')&&!confirm('Cancel this order? Paid refunds go to AYOO Pay. Purchases already started require review.'))return;
    busy=true;panel.querySelectorAll('button').forEach(x=>x.disabled=true);
    try{await AyooCustomerAuth.request('orders/shopping.php',{method:'POST',data:{order_no:orderNo,version:Number(s.version),request_key:crypto.randomUUID(),action:b.hasAttribute('data-sp-cancel')?'cancel_review':'decision',approval_id:Number(b.dataset.spId||0),decision:b.dataset.spDecision||''}});busy=false;await window.AyooShoppingCustomer.render(orderNo);}
    catch(e){panel.querySelector('[data-sp-error]').textContent=e.message;busy=false;panel.querySelectorAll('button').forEach(x=>x.disabled=false);}
   });
  }catch(e){console.warn('Shopping updates unavailable:',e.message);}
 }};
})();
