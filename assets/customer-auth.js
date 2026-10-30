(() => {
 'use strict';
 const token=()=>localStorage.getItem('ayoo_customer_token')||'';
 async function request(path,{method='GET',data,auth=true}={}){
  const headers={'Accept':'application/json','X-AYOO-Environment':window.AYOO_ENVIRONMENT||'test'};
  if(data!==undefined)headers['Content-Type']='application/json';
  if(auth&&token())headers.Authorization='Bearer '+token();
  const response=await fetch('/api/v1/'+path,{method,headers,cache:'no-store',...(data!==undefined?{body:JSON.stringify(data)}:{})});
  let json;try{json=await response.json();}catch(_){throw Error('Unable to read the server response. Try again.');}
  if(!response.ok||!json.success){const error=Error(json.message||'Unable to complete this request.');error.status=response.status;throw error;}
  return json.data||{};
 }
 function signedIn(data){localStorage.setItem('ayoo_customer_token',data.token);window.dispatchEvent(new Event('ayoo-customer-session'));}
 async function current(){if(!token())return null;try{const data=await request('me.php');if(data.user?.role && data.user.role!=='customer')return null;return data;}catch(error){if([401,403].includes(error.status)){localStorage.removeItem('ayoo_customer_token');return null;}throw error;}}
 async function logout(){if(token())await request('auth/logout.php',{method:'POST',data:{}});localStorage.removeItem('ayoo_customer_token');window.dispatchEvent(new Event('ayoo-customer-session'));}
 async function header(){const guest=document.getElementById('guestAccountActions'),member=document.getElementById('memberAccountActions');if(!guest||!member)return;try{const data=await current();guest.hidden=!!data;member.hidden=!data;if(data){const photo=member.querySelector('img'),name=member.querySelector('[data-customer-name]');name.textContent=data.user.name.split(' ')[0]||'My account';if(data.user.profile_photo){photo.src=data.user.profile_photo;photo.hidden=false;}else photo.hidden=true;}}catch(_){guest.hidden=false;member.hidden=true;}}
 window.AyooCustomerAuth={token,request,current,signedIn,logout,refreshHeader:header};
 window.addEventListener('ayoo-customer-session',header);window.addEventListener('pageshow',header);window.addEventListener('storage',event=>{if(event.key==='ayoo_customer_token')header();});
 header();
})();
