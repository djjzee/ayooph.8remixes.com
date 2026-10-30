(()=>{
'use strict';
const search=document.getElementById('helpSearch');
const cards=[...document.querySelectorAll('.help-topic')];
const buttons=[...document.querySelectorAll('[data-category]')].filter(el=>el.tagName==='BUTTON');
const noResults=document.getElementById('noResults');
if(!search||!cards.length)return;
let category='all';
const normalize=s=>(s||'').toLocaleLowerCase('fil').normalize('NFD').replace(/[\u0300-\u036f]/g,'');
function update(){
 const q=normalize(search.value.trim());let visible=0;
 cards.forEach(card=>{
   const matchCat=category==='all'||card.dataset.category===category;
   const matchQ=!q||normalize(card.textContent).includes(q);
   const show=matchCat&&matchQ;card.hidden=!show;if(show)visible++;
 });
 if(noResults)noResults.hidden=visible!==0;
}
search.addEventListener('input',update);
buttons.forEach(btn=>btn.addEventListener('click',()=>{
 category=btn.dataset.category;
 buttons.forEach(other=>{const active=other===btn;other.classList.toggle('selected',active);other.setAttribute('aria-pressed',String(active));});
 update();
}));
})();
