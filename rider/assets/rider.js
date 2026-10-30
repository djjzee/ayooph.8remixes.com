(() => {
  'use strict';
  const cfg = window.AYOO_RIDER, $ = s => document.querySelector(s);
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const money = value => new Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'}).format(Number(value || 0));
  const label = value => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
  const notice = (message, error = false, selector = '#portalNotice') => { const el = $(selector); if (!el) return; el.textContent = message; el.classList.toggle('error', error); el.hidden = !message; };
  async function api(route, data, params = {}) {
    const query = new URLSearchParams({route, ...params});
    let response;
    try {
      response = await fetch(`api.php?${query}`, {method:data === undefined ? 'GET' : 'POST', credentials:'same-origin', headers:{'X-AYOO-Environment':cfg.environment,'X-AYOO-Shared-Trip':'1', ...(data === undefined ? {} : {'Content-Type':'application/json', 'X-CSRF-Token':cfg.csrf})}, ...(data === undefined ? {} : {body:JSON.stringify(data)})});
    } catch (_) { throw new Error('Connection interrupted. Check your connection and try again.'); }
    let json;
    try { json = await response.json(); } catch (_) { throw new Error('The server could not process this request. Please try again or choose smaller photos.'); }
    if (json.environment_changed) { location.reload(); throw new Error('AYOO environment changed. Refreshing…'); }
    if (response.status === 401 && document.body.dataset.page === 'dashboard') {
      location.href = 'expired.php'; throw new Error('Session expired. Please sign in again.');
    }
    if (!response.ok || !json.success) throw new Error(json.message || 'Unable to complete this request.');
    return json;
  }
  async function busy(button, work) {
    const text = button.textContent; button.disabled = true; button.textContent = 'Please wait…';
    try { return await work(); } finally { button.disabled = false; button.textContent = text; }
  }
  function position() {
    return new Promise((resolve, reject) => {
      if (!navigator.geolocation) return reject(new Error('Location is unavailable in this browser.'));
      navigator.geolocation.getCurrentPosition(resolve, () => reject(new Error('Allow location access and try again. Location needs HTTPS or localhost.')), {enableHighAccuracy:true, timeout:20000, maximumAge:0});
    });
  }
  function readFile(file) { return new Promise((resolve, reject) => { const reader = new FileReader(); reader.onload = () => resolve(reader.result); reader.onerror = () => reject(new Error('Unable to read this photo.')); reader.readAsDataURL(file); }); }
  async function imageData(file, maxBytes = 3 * 1024 * 1024) {
    if (!file || !/\.(jpe?g|png|webp)$/i.test(file.name) || !['image/jpeg','image/png','image/webp',''].includes(file.type)) throw new Error('Choose a JPG, JPEG, PNG or WebP photo.');
    if (file.size > 30 * 1024 * 1024) throw new Error(`Photo must be ${maxBytes / 1024 / 1024} MB or smaller.`);
    const raw = await readFile(file);
    const image = new Image();
    await new Promise((resolve, reject) => { image.onload = resolve; image.onerror = () => reject(new Error('This photo could not be opened. Choose another image.')); image.src = raw; });
    const ratio = Math.min(1, 1800 / image.naturalWidth, 1800 / image.naturalHeight);
    const canvas = document.createElement('canvas'); canvas.width = Math.max(1, Math.round(image.naturalWidth * ratio)); canvas.height = Math.max(1, Math.round(image.naturalHeight * ratio));
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    const encoded = canvas.toDataURL('image/webp', .82);
    // Browsers without a WebP encoder may return PNG. The server also converts it.
    if (encoded.length > maxBytes * 4 / 3 + 100) throw new Error('Photo is too large after compression. Choose a smaller photo.');
    return encoded;
  }
  document.querySelectorAll('[data-password]').forEach(button => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.password); input.type = input.type === 'password' ? 'text' : 'password'; button.textContent = input.type === 'password' ? 'Show' : 'Hide'; button.setAttribute('aria-label', `${button.textContent} password`);
  }));
  if (document.body.dataset.page === 'register') {
    let cityLocation = null, address = '', step = 0, locationRevision = 0, submitting = false;
    const photos = new Map(), previews = new Map(), steps = [...document.querySelectorAll('[data-step]')];
    const draft=AyooRegistrationDraft.open(cfg.googleDraftScope?'rider.google.'+cfg.googleDraftScope:'rider',cfg.environment);
    const titles = ['Details','Verification','Driver’s license','Motorcycle'];
    function showStep() {
      steps.forEach((el,i) => el.hidden = i !== step);
      $('#stepLabel').textContent = `${step + 1} / 4 · ${titles[step]}`;
      $('#stepProgress').value = step + 1; $('#previousStep').hidden = step === 0;
      $('#nextStep').hidden = step === 3; $('#submitApplication').hidden = step !== 3;
    }
    const phoneInput = document.querySelector('[name="phone"]'), plateInput = document.querySelector('[name="vehicle_plate"]');
    phoneInput.addEventListener('input', () => {
      let digits = phoneInput.value.replace(/\D/g, '');
      if(digits.startsWith('63') && digits.length > 10) digits=digits.slice(2);
      if(digits.startsWith('0'))digits=digits.slice(1);
      phoneInput.value=digits.slice(0,10);
    });
    plateInput.addEventListener('input', () => {plateInput.value=plateInput.value.toUpperCase().replace(/[^A-Z0-9]/g,'').slice(0,6);});
    $('#registrationPassword').addEventListener('input', event => {
      const password=event.target.value;
      const types=[/[a-z]/,/[A-Z]/,/[0-9]/,/[^A-Za-z0-9]/].filter(pattern=>pattern.test(password)).length;
      const strength=!password ? 0 : password.length<8 ? 1 : password.length>=12 && types>=3 ? 4 : types>=3 ? 3 : types>=2 ? 2 : 1;
      $('#passwordStrength').value=strength;$('#passwordStrength').dataset.strength=strength;
      $('#passwordStrengthText').textContent=['Use at least 8 characters','Weak','Fair','Good','Strong'][strength];
    });
    window.addEventListener('message', event => {
      if(event.origin !== location.origin || event.source !== $('#addressPicker').contentWindow || event.data?.type !== 'ayoo-rider-address') return;
      const point=event.data; cityLocation=null;address='';
      if(!point.address || !Number.isFinite(point.lat) || !Number.isFinite(point.lng))return;
      address=point.address;cityLocation={service_latitude:point.lat,service_longitude:point.lng};
      notice('',false,'#registerNotice');
    });
    function resolveAddress() {
      if(cityLocation && address)return Promise.resolve();
      return new Promise((resolve,reject)=>{
        const requestId=String(++locationRevision);
        const timeout=setTimeout(()=>{window.removeEventListener('message',receive);reject(new Error('Address lookup timed out. Select a suggestion or place the map pin and try again.'));},20000);
        function receive(event){
          if(event.origin !== location.origin || event.source !== $('#addressPicker').contentWindow || event.data?.type !== 'ayoo-rider-address-result' || event.data.requestId !== requestId)return;
          clearTimeout(timeout);window.removeEventListener('message',receive);
          if(event.data.error || !cityLocation || !address)reject(new Error(event.data.error || 'Choose your address from the suggestions or map.'));
          else resolve();
        }
        window.addEventListener('message',receive);
        $('#addressPicker').contentWindow.postMessage({type:'ayoo-resolve-address',requestId},location.origin);
      });
    }
    function fullName(data){return [data.first_name,data.middle_name,data.last_name].map(value=>String(value || '').trim()).filter(Boolean).join(' ');}
    async function validateStep() {
      for(const input of steps[step].querySelectorAll('input:not([type=file]):not([type=hidden])')) {
        if(['first_name','last_name','middle_name','email'].includes(input.name))input.value=input.value.trim();
        if(!input.reportValidity())return false;
      }
      if(step === 0) {
        const data=Object.fromEntries(new FormData($('#registerForm')));
        if(fullName(data).length>120)throw new Error('Your combined name must be 120 characters or shorter.');
        if(data.password !== data.confirm_password)throw new Error('Passwords do not match.');
        await resolveAddress();
      } else for(const input of steps[step].querySelectorAll('[data-document]')) if(!photos.has(input.name))throw new Error(`Add ${input.closest('.document-card').querySelector('b').textContent}.`);
      return true;
    }
    $('#nextStep').onclick = async () => {
      if(submitting)return;
      submitting=true;const button=$('#nextStep');button.disabled=true;
      try{if(await validateStep()){step++;showStep();notice('',false,'#registerNotice');$('#stepLabel').scrollIntoView({behavior:'smooth'});}}
      catch(e){notice(e.message,true,'#registerNotice');$('#registerNotice').scrollIntoView({behavior:'smooth',block:'center'});}
      finally{submitting=false;button.disabled=false;}
    };
    $('#previousStep').onclick = () => {if(submitting)return;step--;showStep();notice('',false,'#registerNotice');};
    document.querySelectorAll('[data-pick]').forEach(b=>b.onclick=()=>document.querySelector(`[data-document][name="${b.dataset.pick}"]`).click());
    document.querySelectorAll('[data-take]').forEach(b=>b.onclick=()=>document.querySelector(`[data-camera="${b.dataset.take}"]`).click());
    document.querySelectorAll('[data-document],[data-camera]').forEach(input=>input.onchange=()=>{
      const key=input.name || input.dataset.camera, card=input.closest('.document-card'), preview=card.querySelector('img'), file=input.files[0];
      if(!file)return;
      if(!/\.(jpe?g|png|webp)$/i.test(file.name) || file.size>30*1024*1024){input.value='';notice('Choose JPG, PNG or WebP, up to 30 MB.',true,'#registerNotice');return;}
      if(previews.has(key))URL.revokeObjectURL(previews.get(key));
      photos.set(key,file);const url=URL.createObjectURL(file);previews.set(key,url);preview.src=url;preview.hidden=false;
      card.classList.add('selected');card.querySelector('.document-check').textContent='✓';card.querySelector('.document-name').textContent=file.name;
      notice('',false,'#registerNotice');
    });
    function upload(data) {
      return new Promise((resolve,reject)=>{
        const xhr=new XMLHttpRequest();xhr.open('POST','api.php?route=register');xhr.timeout=180000;
        xhr.setRequestHeader('Content-Type','application/json');xhr.setRequestHeader('X-CSRF-Token',cfg.csrf);xhr.setRequestHeader('X-AYOO-Environment',cfg.environment);
        xhr.upload.onprogress=e=>{if(e.lengthComputable){const value=Math.round(e.loaded/e.total*100);$('#uploadProgress').value=value;$('#uploadLabel').textContent=value===100?'Processing application…':`Uploading ${value}%`;}};
        xhr.onload=()=>{try{const json=JSON.parse(xhr.responseText);if(xhr.status<200||xhr.status>=300||!json.success)throw new Error(json.message||'Unable to submit.');resolve(json);}catch(e){reject(e);}};
        xhr.onerror=()=>reject(new Error('Connection interrupted. Please try again.'));xhr.ontimeout=()=>reject(new Error('Upload timed out. Please try again.'));
        xhr.send(JSON.stringify(data));
      });
    }
    $('#registerForm').addEventListener('submit', async event => {
      event.preventDefault(); if(submitting || step !== 3)return;
      const form=event.currentTarget, data=Object.fromEntries(new FormData(form));
      try {
        if(!await validateStep())return;
        if(!cityLocation || !address)throw new Error('Choose your address again.');
        submitting=true;form.querySelectorAll('button').forEach(b=>b.disabled=true);
        $('#uploadStatus').hidden=false;$('#uploadProgress').value=0;
        const verification={};let prepared=0;
        for(const [key,file] of photos){$('#uploadLabel').textContent=`Preparing photos ${++prepared} / 9`;verification[key]=await imageData(file);}
        const result=await upload({name:fullName(data),first_name:data.first_name.trim(),last_name:data.last_name.trim(),middle_name:data.middle_name.trim(),email:data.email.trim(),phone:'+63'+data.phone.trim(),password:data.password,vehicle_type:'Motorcycle',vehicle_plate:data.vehicle_plate.trim().toUpperCase(),address,...cityLocation,verification,...(cfg.googleRegistration?{google_registration_token:cfg.googleRegistration.google_registration_token}:{})});
        await draft.clear();$('#addressPicker').contentWindow.postMessage({type:'ayoo-clear-address'},location.origin);
        form.hidden=true;notice('Application submitted. Please wait for admin approval.',false,'#registerNotice');
        $('#registerNotice').insertAdjacentHTML('beforeend','<p><a href="./">Back to sign in →</a></p>');previews.forEach(url=>URL.revokeObjectURL(url));previews.clear();
      }catch(e){notice(e.message,true,'#registerNotice');$('#registerNotice').scrollIntoView({behavior:'smooth',block:'center'});$('#uploadStatus').hidden=true;}
      finally{submitting=false;form.querySelectorAll('button').forEach(b=>b.disabled=false);}
    });
    draft.attach($('#registerForm'));
    // Apply verified identity after draft restoration; never restore a proof from storage.
    if(cfg.googleRegistration){
      for(const key of ['email','first_name','last_name']){
        const field=document.querySelector(`[name="${key}"]`);if(field&&cfg.googleRegistration[key])field.value=cfg.googleRegistration[key];
      }
      document.querySelector('[name="email"]').readOnly=true;
    }
    showStep();return;
  }
  if (document.body.dataset.page !== 'dashboard') return;
  let tab = 'dashboard', serviceFilter = 'all', rider = null, jobs = [], loadVersion = 0, watch = null, lastLocation = 0, dialogTimer = null, gpsTimer = null, trackingStarting = false;
  const tabs = {dashboard:'Overview', available:'Available jobs', deliveries:'My deliveries', finance:'Earnings & wallet', profile:'My account'};
  const stat = (title, value) => `<div class="stat"><small>${esc(title)}</small><strong>${esc(value)}</strong></div>`;
  const empty = (title, text) => `<div class="empty"><strong>${esc(title)}</strong>${esc(text)}</div>`;
  const filters = () => `<div class="service-filter">${[['all','All services'],['orders','Food & Mart'],['pharmacy','Pharmacy'],['pabili','Pabili']].map(([key, title]) => `<button data-filter="${key}" class="${key === serviceFilter ? 'active' : ''}">${title}</button>`).join('')}</div>`;
  const button = (job, action, title, status = '', secondary = false) => `<button class="${secondary ? 'secondary' : 'primary'}" data-job="${job.kind}:${job.id}" data-action="${action}" data-status="${status}" ${action==='accept'&&job.can_accept===false?'disabled aria-disabled="true"':''}>${title}</button>`;
  let sharedTrip = null;
  function jobCard(job) {
    const customer = job.customer?.name || job.customer_name || '', phone = job.customer?.phone || job.customer_phone;
    const pickup = job.store?.name || job.pharmacy_name || job.buy_from || 'Pickup location', address = job.store?.address || job.pharmacy_address || job.shop_address || '';
    let actions = '';
    if (tab === 'available') actions = button(job, 'accept', 'Accept job') + button(job, 'decline', 'Skip', '', true);
    else {
      if (job.status === 'rider_assigned') {
        actions += button(job, 'arrived', 'Arrived at pickup');
        if (job.kind === 'orders') actions += (job.pickup_verification_required ? `<span class="badge">Vendor must confirm HANDED TO RIDER</span>` : '') + button(job, 'status', 'Picked up', 'picked_up');
        actions += button(job, 'release', 'Release job', '', true);
      }
      if (job.status === 'arrived_at_pharmacy') actions += button(job, 'status', 'Picked up', 'picked_up') + button(job, 'release', 'Release job', '', true);
      if (job.status === 'arrived_at_shop') actions += button(job, 'purchase', 'Add purchase & receipt') + button(job, 'release', 'Release job', '', true);
      if (['picked_up','purchased'].includes(job.status)) actions += button(job, 'status', 'On the way', 'on_the_way');
      if (job.status === 'on_the_way') actions += button(job, 'status', 'Mark delivered', 'delivered');
      if (job.kind === 'orders') actions += button(job, 'messages', 'Customer inbox', '', true);
    }
    if(tab==='deliveries' && sharedTrip && job.kind==='orders' && Number(sharedTrip.next_stop?.order_id)!==Number(job.id) && ['rider_assigned','picked_up','on_the_way'].includes(job.status)) actions='<span class="badge">Follow the next stop in your shared trip first</span>';
    const items = job.items?.map(item => `${esc(item.quantity)} × ${esc(item.name)}`).join('<br>') || esc(job.item_list || job.items_text || job.requested_items || '');
    const maps = (destination, title) => sharedTrip && tab==='deliveries' && job.kind==='orders' && (Number(job.id)!==Number(sharedTrip.next_stop?.order_id) || title!==(sharedTrip.next_stop?.kind==='pickup'?'Pickup map':'Delivery map')) ? '' : `<a class="secondary" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(destination)}">${title} ↗</a>`;
    return `<article class="job-card" ${tab==='available'&&job.can_accept===false?`data-block-reason="${esc(job.accept_block_reason||'This job is currently unavailable.')}"`: ''}><div class="job-head"><b>${esc(job.order_no || job.request_no)}</b><span class="badge">${esc(label(job.kind === 'orders' ? 'Food & Mart' : job.kind))}</span></div><h3>${esc(pickup)}</h3><p><b>Pickup</b> · ${esc(address || pickup)}<br><b>Deliver to</b> · ${esc(customer)}<br>${esc(job.delivery_address)}</p>${items ? `<details><summary>View items & notes</summary><p>${items}</p><p>${esc(job.notes || job.customer_notes || '')}</p></details>` : ''}<div class="earning">${money(job.rider_earning ?? job.delivery_fee)} <small class="muted">rider earning</small></div><div class="job-facts"><span>${esc(job.status_label || label(job.status))}</span><span>${esc(String(job.payment_method || '').toUpperCase())} · ${money(job.total)}</span></div>${tab==='available'&&job.accept_block_reason?`<p class="notice error" role="status">${esc(job.accept_block_reason)}</p>`:''}<div class="job-actions">${actions}${maps(address || pickup, 'Pickup map')}${maps(job.delivery_address, 'Delivery map')}${phone && /^[+\d\s()-]+$/.test(phone) ? `<a class="secondary" href="tel:${esc(phone)}">Call customer</a>` : ''}</div></article>`;
  }
  function renderJobs() {
    const filtered = jobs.filter(j => serviceFilter === 'all' || j.kind === serviceFilter);
    const timeline=sharedTrip&&tab==='deliveries'?`<div class="panel"><h2>Shared delivery · stop order</h2><ol>${sharedTrip.stops.map(s=>`<li>${esc(s.state)} · ${esc(s.kind)} ${esc(s.order_no)}</li>`).join('')}</ol>${sharedTrip.state==='exception'?'<p class="notice error">Delivery timing needs attention. Contact AYOO if needed.</p>':''}</div>`:'';
    $('#portalContent').innerHTML = timeline + filters() + (filtered.length ? `<div class="job-grid">${filtered.map(jobCard).join('')}</div>` : empty(tab === 'available' ? 'No available jobs right now' : 'No deliveries here yet', tab === 'available' ? 'Go online and refresh to find your next delivery.' : 'Accepted jobs and your delivery history will appear here.'));
  }
  function table(rows, columns) {
    if (!rows?.length) return '<p class="muted">No records yet.</p>';
    return `<div class="table-wrap"><table class="history"><thead><tr>${columns.map(([title]) => `<th>${esc(title)}</th>`).join('')}</tr></thead><tbody>${rows.map(row => `<tr>${columns.map(([,key,format]) => `<td>${esc(format ? format(row[key]) : row[key] ?? '—')}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
  }
  async function load() {
    const version = ++loadVersion, current = tab; $('#pageTitle').textContent = tabs[tab]; $('#portalContent').innerHTML = empty('Loading…','Getting the latest information.');
    try {
      const dashboard = await api('dashboard'); if (version !== loadVersion) return;
      rider = dashboard.data.rider; $('#riderGreeting').textContent = `Hi, ${rider.name}. Ready for your next ride?`;
      const toggle = $('#onlineToggle'); toggle.disabled = rider.online_status === 'busy'; toggle.textContent = rider.online_status === 'online' ? '● Online · Go offline' : rider.online_status === 'busy' ? '● Busy · On a delivery' : '○ Offline · Go online';
      if (rider.online_status === 'offline') stopTracking();
      else if(watch === null && !trackingStarting) startTracking().catch(error=>notice(error.message,true));
      if (current === 'dashboard') {
        const s = dashboard.data.stats;
        $('#portalContent').innerHTML = `<div class="welcome-card"><div><span class="hero-tag">YOUR RIDER HOME</span><h2>Good things are on the way.</h2><p>Food, essentials, medicines and everyday errands.<br>Your next AYOO delivery starts with you.</p><button class="secondary" data-tab="available">Find your next job →</button></div><img src="assets/rider-hero.webp" alt="AYOO delivery mascot"></div><div class="stats-grid">${stat('Available jobs',s.available_orders)}${stat('Active deliveries',s.active_deliveries)}${stat('Deliveries today',s.today_deliveries)}${stat('Delivery fees today',money(s.today_earnings))}${stat('Completed deliveries',s.total_deliveries)}${stat('Total delivery fees',money(s.total_earnings))}</div><div class="panel"><h2>Your rider details</h2><p class="muted">${esc(rider.vehicle_type)} · ${esc(rider.vehicle_plate)}<br>${esc(rider.email)} · ${esc(rider.phone)}</p><p class="muted">Open Earnings & wallet for your actual rider earnings and available cashout balance. Keep this page open while sharing location; browser tracking pauses when the browser is closed.</p></div>`;
      } else if (['available','deliveries'].includes(current)) {
        sharedTrip = current==='deliveries' ? (await api('shared-trip')).data.shared_trip : null;
        const results = await Promise.all(['orders','pharmacy','pabili'].map(async kind => { const json = await api(`${kind}/${current === 'available' ? 'available' : 'index'}`); return (json.data.orders || json.data.requests || []).map(job => ({...job,kind})); }));
        if (version !== loadVersion) return; jobs = results.flat(); renderJobs();
      } else if (current === 'finance') {
        const json = await api('finance'); if (version !== loadVersion) return; const d = json.data, s = d.summary;
        $('#portalContent').innerHTML = `<div class="stats-grid">${stat('Earnings today',money(s.today_earnings))}${stat('Earnings this week',money(s.week_earnings))}${stat('Earnings this month',money(s.month_earnings))}${stat('Available cashout',money(s.payout_available))}${stat(s.phase5_cod?'Collected COD outstanding':'Cash on hand',money(s.cash_on_hand))}${stat('Total rider earnings',money(s.total_earnings))}</div><div class="finance-forms"><div class="panel"><h2>AYOO Pay withdrawals</h2><p class="muted">Choose any available payment provider bank or e-wallet. AYOO pays the transfer fee.</p><a class="secondary" href="wallet.php">Open AYOO Pay →</a></div><form class="panel stack" data-finance="remittance"><h2>Submit COD remittance</h2><p class="muted">Submitting is not proof AYOO received funds. Finance staff must verify actual payment.</p>${s.phase5_cod?`<p><strong>COD Limit ${money(s.phase5_cod.cod_limit)}</strong> · Active exposure ${money(s.phase5_cod.active_cod_exposure)} · Capacity ${money(s.phase5_cod.available_cod_capacity)}<br>Collected outstanding ${money(s.phase5_cod.collected_cod_outstanding)} · Overdue ${money(s.phase5_cod.overdue_amount)}${s.phase5_cod.next_due_utc?`<br>Next deadline: ${esc(new Date(s.phase5_cod.next_due_utc.replace(' ','T')+'Z').toLocaleString('en-PH',{timeZone:'Asia/Manila'}))} (PH time)`:''}${s.phase5_cod.cod_restricted?'<br><strong>COD REMITTANCE OVERDUE OR RESTRICTED — New COD bookings blocked.</strong>':''}</p>`:''}<label>Amount<input name="amount" type="number" step="0.01" min="0.01" max="${Number(s.requestable_remittance)}" required></label><label>Method<select name="method"><option value="cash">Cash at AYOO office</option><option value="bank">Bank transfer</option><option value="gcash">GCash</option><option value="maya">Maya</option><option value="other">Other</option></select></label><label>Transaction reference (if applicable)<input name="transaction_reference" maxlength="140"></label><label>Reference / note<textarea name="note" rows="2" maxlength="1000"></textarea></label><button class="primary" type="submit">Submit remittance</button></form></div><div class="panel"><h2>Cashout requests</h2>${table(d.payouts,[['Amount','amount',money],['Status','status',label],['Requested','requested_at'],['Admin note','admin_note']])}</div><div class="panel"><h2>COD remittances</h2>${table(d.remittances,[['Amount','amount',money],['Status','status',label],['Submitted','submitted_at'],['Admin note','admin_note']])}</div><div class="panel"><h2>Completed deliveries</h2>${table(d.deliveries,[['Order','order_no'],['Pickup','store_name'],['Earning','delivery_fee',money],['Completed','delivered_at']])}</div>`;
      } else if (current === 'profile') {
        const json = await api('profile'); if (version !== loadVersion) return; const p = json.data.profile;
        const fields = [['name','Full name'],['email','Email','email'],['phone','Mobile number','tel'],['vehicle_type','Vehicle type'],['vehicle_plate','Plate number'],['gcash_name','GCash account name'],['gcash_number','GCash mobile number','tel']];
        $('#portalContent').innerHTML = `<form class="panel profile-form" id="profileForm"><h2>Your account</h2><p class="muted">Changes here also appear in your Rider app.</p><div class="form-grid">${fields.map(([key,title,type]) => `<label>${title}<input name="${key}" type="${type || 'text'}" value="${esc(p[key])}" maxlength="${key === 'name' || key === 'gcash_name' ? 120 : key === 'phone' || key === 'gcash_number' ? 30 : key === 'email' ? 190 : 80}" ${['name','vehicle_type'].includes(key) ? 'required' : ''}></label>`).join('')}</div><button class="primary" type="submit">Save changes</button></form>`;
      }
    } catch (error) { if (version !== loadVersion) return; notice(error.message,true); $('#portalContent').innerHTML = empty('Unable to load this page','Use Refresh to try again.'); }
  }
  function switchTab(next) { if (!tabs[next]) return; tab = next; serviceFilter = 'all'; notice(''); document.querySelectorAll('.sidebar [data-tab]').forEach(b => b.classList.toggle('active', b.dataset.tab === tab)); load(); }
  function stopTracking() { if(watch!==null)navigator.geolocation.clearWatch(watch);watch=null;clearInterval(gpsTimer);gpsTimer=null;$('#shareLocation').textContent='⌖ Share location'; }
  async function sendGps(p) {
    lastLocation=Date.now();const result=await api('location',{latitude:p.coords.latitude,longitude:p.coords.longitude});
    if(result.data.online_status==='offline'){stopTracking();notice('Outside Rider service area. You are now offline.');await load();return false;}
    return true;
  }
  async function startTracking() {
    if(watch!==null || trackingStarting)return;
    trackingStarting=true;
    try {
      if(!rider || rider.online_status==='offline')throw new Error('Go online to share GPS for bookings.');
      if(!await sendGps(await position()))return;
      watch=navigator.geolocation.watchPosition(async p=>{if(Date.now()-lastLocation<15000)return;try{await sendGps(p);}catch(e){notice(e.message,true);stopTracking();}},()=>{notice('GPS interrupted. Enable location to receive bookings.',true);stopTracking();},{enableHighAccuracy:true,maximumAge:0,timeout:20000});
      // Stationary riders also need a fresh GPS sample while waiting for a job.
      gpsTimer=setInterval(async()=>{try{await sendGps(await position());}catch(e){notice(e.message,true);stopTracking();}},45000);
      $('#shareLocation').textContent='⌖ GPS active';
    }finally{trackingStarting=false;}
  }
  $('#onlineToggle').addEventListener('click',async event=>{try{await busy(event.currentTarget,async()=>{const next=rider.online_status==='online'?'offline':'online';const gps=next==='online'?await position():null;const result=await api('online',{online_status:next,...(gps?{latitude:gps.coords.latitude,longitude:gps.coords.longitude}:{})});notice(result.message);});await load();}catch(e){notice(e.message,true);}});
  $('#shareLocation').addEventListener('click',async()=>{if(watch!==null){notice('GPS stays active for bookings. Go offline to stop sharing.');return;}try{await startTracking();}catch(e){notice(e.message,true);}});
  $('#refreshPortal').addEventListener('click', () => load());
  $('#closeDialog').addEventListener('click', () => $('#actionDialog').close());
  $('#actionDialog').addEventListener('close', () => { clearInterval(dialogTimer); dialogTimer = null; });
  function openDialog(title, content) { clearInterval(dialogTimer); dialogTimer = null; $('#dialogTitle').textContent = title; $('#dialogContent').innerHTML = content + '<div id="dialogNotice" class="notice dialog-notice" role="status" hidden></div>'; $('#actionDialog').showModal(); }
  async function messages(job) {
    openDialog(`Inbox · ${job.order_no}`, '<div class="messages" id="messagesList">Loading messages…</div><form class="stack" id="messageForm"><label>Message<textarea name="message" rows="2" maxlength="1000" placeholder="Send a message to your customer"></textarea></label><label>Attach photo (optional)<input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"></label><button class="primary" type="submit">Send message</button></form>');
    const refresh = async () => { try { const json = await api('messages', undefined, {order_id:job.id}); if (!$('#messagesList')) return; $('#messagesList').innerHTML = json.data.messages.map(m => `<div class="message"><small>${esc(m.sender_name)} · ${esc(m.created_at)}</small><p>${esc(m.message)}</p>${m.image_url && /^\/uploads\/order-messages\/[\w/.-]+$/.test(m.image_url) ? `<img src="../${esc(m.image_url.replace(/^\//,''))}" alt="Message attachment">` : ''}</div>`).join('') || '<p class="muted">No messages yet.</p>'; } catch (error) { notice(error.message,true,'#dialogNotice'); } };
    await refresh(); dialogTimer = setInterval(() => { if (!document.hidden) refresh(); },5000);
    $('#messageForm').addEventListener('submit', async event => { event.preventDefault(); const form = event.currentTarget; try { await busy(form.querySelector('button'), async () => { const file = form.elements.photo.files[0], message = form.elements.message.value.trim(); if (!message && !file) throw new Error('Enter a message or attach a photo.'); await api('messages', {order_id:job.id, message, ...(file ? {image_base64:await imageData(file,5 * 1024 * 1024)} : {})}); form.reset(); await refresh(); notice('',false,'#dialogNotice'); }); } catch (error) { notice(error.message,true,'#dialogNotice'); } });
  }
  document.addEventListener('click', async event => {
    const blocked=event.target.closest('[data-block-reason]');if(blocked&&!event.target.closest('button,a,summary'))notice(blocked.dataset.blockReason,true);
    const nav = event.target.closest('[data-tab]'); if (nav) { switchTab(nav.dataset.tab); return; }
    const filter = event.target.closest('[data-filter]'); if (filter) { serviceFilter = filter.dataset.filter; renderJobs(); return; }
    const control = event.target.closest('[data-job]'); if (!control) return;
    const [kind,id] = control.dataset.job.split(':'), job = jobs.find(j => j.kind === kind && String(j.id) === id); if (!job) return;
    const action = control.dataset.action, payload = kind === 'orders' ? {order_id:job.id} : {id:job.id};
    if (action === 'messages') { await messages(job); return; }
    if (action === 'purchase') {
      openDialog('Confirm Pabili purchase', '<form id="purchaseForm" class="stack"><label>Actual purchase amount<input name="actual_amount" type="number" min="0.01" max="1000000" step="0.01" required></label><label>Store receipt<input name="receipt" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required></label><button class="primary" type="submit">Save purchase & receipt</button></form>');
      $('#purchaseForm').addEventListener('submit', async event => { event.preventDefault(); const form = event.currentTarget; try { await busy(form.querySelector('button'), async () => { const result = await api('pabili/purchase',{id:job.id, actual_amount:Number(form.elements.actual_amount.value), receipt_image_base64:await imageData(form.elements.receipt.files[0],8 * 1024 * 1024)}); $('#actionDialog').close(); notice(result.message); await load(); }); } catch (error) { notice(error.message,true,'#dialogNotice'); } }); return;
    }
    if (['release','decline'].includes(action)) {
      openDialog(action === 'release' ? 'Release this delivery?' : 'Skip this job?', `<form id="reasonForm" class="stack"><p class="muted">${action === 'release' ? 'This job will return to available deliveries.' : 'This job will be removed from your available list.'}</p><label>Reason (optional)<textarea name="reason" rows="2" maxlength="1000"></textarea></label><button class="primary" type="submit">${action === 'release' ? 'Release delivery' : 'Skip job'}</button></form>`);
      $('#reasonForm').addEventListener('submit', async event => { event.preventDefault(); const form = event.currentTarget; try { await busy(form.querySelector('button'), async () => { const result = await api(`${kind}/${action}`,{...payload,reason:form.elements.reason.value.trim()}); $('#actionDialog').close(); notice(result.message); await load(); }); } catch (error) { notice(error.message,true,'#dialogNotice'); } }); return;
    }
    if (control.dataset.status === 'delivered') {
      openDialog('Complete this delivery?', `<form id="completeForm" class="stack"><p>Confirm that the order has reached your customer.${job.payment_method === 'cod' ? ` Collect ${money(job.total)} before marking it delivered.` : ''}</p><button class="primary" type="submit">Confirm delivered</button></form>`);
      $('#completeForm').addEventListener('submit', async event => { event.preventDefault(); try { await busy(event.currentTarget.querySelector('button'), async () => { const result = await api(`${kind}/status`, {...payload,status:'delivered'}); $('#actionDialog').close(); notice(result.message); await load(); }); } catch (error) { notice(error.message,true,'#dialogNotice'); } }); return;
    }
    try { await busy(control, async () => { const result = await api(`${kind}/${action}`, {...payload, ...(control.dataset.status ? {status:control.dataset.status} : {})}); notice(result.message); if (action === 'accept') switchTab('deliveries'); else await load(); }); } catch (error) { notice(error.message,true); }
  });
  document.addEventListener('submit', async event => {
    const form = event.target;
    if (form.id !== 'profileForm' && !form.dataset.finance) return;
    event.preventDefault();
    try { await busy(form.querySelector('button'), async () => { const data = Object.fromEntries(new FormData(form)); Object.keys(data).forEach(key => data[key] = data[key].trim()); if (form.dataset.finance){ data.amount = Number(data.amount); if(form.dataset.finance==='remittance'){if(!form.dataset.requestKey)form.dataset.requestKey=(globalThis.crypto?.randomUUID?.()||'fallback-'+String(Date.now())+'-'+Math.random().toString(36).slice(2));data.request_key=form.dataset.requestKey;} } const result = await api(form.id === 'profileForm' ? 'profile' : form.dataset.finance, data); notice(result.message); await load(); }); } catch (error) { notice(error.message,true); }
  });
  window.addEventListener('pagehide', stopTracking);
  setInterval(() => { if (!document.hidden && !$('#actionDialog').open && ['dashboard','available','deliveries'].includes(tab)) load(); },5000);
  setInterval(()=>{if(!document.hidden)api('session').catch(()=>{});},5000);
  load();
})();
