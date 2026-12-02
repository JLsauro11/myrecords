'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 // Keep OAuth as top-level link navigation rather than a form redirect:
 // browsers may block external form redirects under form-action 'self'.
 const hrLogin=document.getElementById('hr-login-link');
 const rememberChoice=document.querySelector('.trusted-device-check');
 if(hrLogin&&rememberChoice&&hrLogin.dataset.rememberHref){
  const box=rememberChoice.querySelector('input[type=checkbox]');
  const sync=()=>{hrLogin.setAttribute('href',box.checked?hrLogin.dataset.rememberHref:hrLogin.dataset.normalHref);};
  box.checked=false;rememberChoice.hidden=false;box.addEventListener('change',sync);sync();
  window.addEventListener('pageshow',sync);
 }
 // Keep native select values and form validation; enhance only long lists.
 for(const select of document.querySelectorAll('select[data-searchable]')){
  const options=[...select.options];if(options.length<2)continue;
  const root=document.createElement('div');root.className='search-select';
  const trigger=document.createElement('button');trigger.type='button';trigger.className='search-select-trigger';trigger.setAttribute('aria-expanded','false');const label=Array.from(select.closest('label')?.childNodes||[]).filter(n=>n.nodeType===Node.TEXT_NODE).map(n=>n.textContent).join('').trim()||'Select option';
  const panel=document.createElement('div');panel.className='search-select-panel';panel.hidden=true;
  const search=document.createElement('input');search.type='search';search.placeholder='Search options...';search.setAttribute('aria-label','Search '+label);search.autocomplete='off';
  const list=document.createElement('div');list.className='search-select-options';
  const refresh=()=>{const text=select.selectedOptions[0]?.textContent||'Select an option';trigger.textContent=text;trigger.setAttribute('aria-label',label+': '+text);};
  const close=()=>{panel.hidden=true;trigger.setAttribute('aria-expanded','false');};
  function render(){list.replaceChildren();const terms=search.value.toLowerCase().trim().split(/\s+/);let count=0;for(const opt of options){if(opt.disabled||!terms.every(t=>opt.textContent.toLowerCase().includes(t)))continue;const b=document.createElement('button');b.type='button';b.className='search-option';b.textContent=opt.textContent;if(opt.selected)b.classList.add('selected');b.addEventListener('click',()=>{select.value=opt.value;select.dispatchEvent(new Event('change',{bubbles:true}));refresh();close();trigger.focus();});list.append(b);count++;}if(!count){const e=document.createElement('p');e.className='muted';e.textContent='No matching options';list.append(e);}}
  select.closest('label').after(root);root.append(trigger,panel);panel.append(search,list);select.classList.add('native-enhanced');select.setAttribute('tabindex','-1');select.setAttribute('aria-hidden','true');
  select.addEventListener('invalid',e=>{e.preventDefault();trigger.focus();trigger.classList.add('invalid');trigger.setAttribute('aria-invalid','true');});
  select.addEventListener('change',()=>{refresh();trigger.classList.remove('invalid');trigger.removeAttribute('aria-invalid');});
  trigger.addEventListener('click',()=>{if(!panel.hidden){close();return;}panel.hidden=false;trigger.setAttribute('aria-expanded','true');search.value='';render();search.focus();});
  search.addEventListener('input',render);
  root.addEventListener('keydown',e=>{if(e.key==='Escape'){close();trigger.focus();}else if(e.key==='Enter'&&e.target===search){e.preventDefault();list.querySelector('button')?.focus();}else if(e.key==='ArrowDown'&&!panel.hidden){e.preventDefault();const buttons=[...list.querySelectorAll('button')];const i=buttons.indexOf(document.activeElement);buttons[Math.min(i+1,buttons.length-1)]?.focus();}else if(e.key==='ArrowUp'&&!panel.hidden){e.preventDefault();const buttons=[...list.querySelectorAll('button')];const i=buttons.indexOf(document.activeElement);if(i<=0)search.focus();else buttons[i-1].focus();}});
  document.addEventListener('click',e=>{if(!root.contains(e.target))close();});root.addEventListener('focusout',e=>{if(e.relatedTarget&&!root.contains(e.relatedTarget))close();});refresh();
 }
 for(const wrap of document.querySelectorAll('[data-filter-table]')){
  const rows=[...wrap.querySelectorAll('tbody tr')];const field=document.createElement('input');field.type='search';field.placeholder='Search employee or item...';field.className='table-search';field.setAttribute('aria-label','Search table');
  const count=document.createElement('span');count.className='muted';const bar=document.createElement('div');bar.className='table-search-bar';bar.append(field,count);wrap.before(bar);
  const filter=()=>{const terms=field.value.toLowerCase().trim().split(/\s+/);let n=0;for(const row of rows){row.hidden=!terms.every(t=>row.textContent.toLowerCase().includes(t));if(!row.hidden)n++;}count.textContent=n+' of '+rows.length+' rows';};field.addEventListener('input',filter);filter();
 }
 const side=document.querySelector('.sidebar'),nav=document.getElementById('hr-nav'),toggle=document.querySelector('.nav-toggle');
 if(side&&nav&&toggle){
  const closeBtn=side.querySelector('.mobile-nav-close'),backdrop=document.querySelector('.mobile-nav-backdrop'),workspace=document.querySelector('.app-workspace'),mq=matchMedia('(max-width:900px)');
  let open=false;
  function setDrawer(value,restore=true){
   open=!!value&&mq.matches;document.body.classList.toggle('mobile-drawer-open',open);
   toggle.setAttribute('aria-expanded',String(open));if(backdrop)backdrop.hidden=!open;
   if(workspace)workspace.inert=open;
   side.inert=mq.matches&&!open;
   if(open){side.setAttribute('role','dialog');side.setAttribute('aria-modal','true');closeBtn?.focus({preventScroll:true});}
   else{side.removeAttribute('role');side.removeAttribute('aria-modal');if(restore&&mq.matches)toggle.focus();}
  }
  document.body.classList.add('mobile-nav-ready');setDrawer(false,false);
  toggle.addEventListener('click',()=>setDrawer(!open));closeBtn?.addEventListener('click',()=>setDrawer(false));backdrop?.addEventListener('click',()=>setDrawer(false));
  document.addEventListener('keydown',e=>{
   if(!open)return;
   if(e.key==='Escape'){e.preventDefault();setDrawer(false);}
   else if(e.key==='Tab'){
    const focusables=[...side.querySelectorAll('a[href],button:not([disabled]),input:not([disabled])')].filter(x=>x.getClientRects().length&&x.type!=='hidden');
    const first=focusables[0],last=focusables.at(-1);
    if(e.shiftKey&&document.activeElement===first){e.preventDefault();last?.focus();}
    else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first?.focus();}
   }
  });
  mq.addEventListener('change',()=>setDrawer(false,false));
  window.addEventListener('pageshow',()=>setDrawer(false,false));
 }
 const requestFilters=document.querySelector('.request-filter-panel');
 if(requestFilters){
  const narrow=matchMedia('(max-width:600px)');
  const adapt=()=>{requestFilters.open=!narrow.matches||requestFilters.dataset.active==='yes';};
  adapt();narrow.addEventListener('change',adapt);
 }
 const monitor=document.getElementById('sync-monitor');
 if(monitor){
  let loading=false,expired=false;
  const set=(id,v)=>{const el=document.getElementById(id);if(el)el.textContent=v;};
  const status=(id,v)=>{const el=document.getElementById(id);if(el){el.textContent=v;el.hidden=!v;}};
  async function refreshSync(){
   if(loading||expired||document.hidden)return;loading=true;
   const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),8000);
   try{
    const res=await fetch('/index.php?page=sync_status',{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:controller.signal});
    if(res.status===403)expired=true;
    if(!res.ok)throw Error('status unavailable');
    const d=await res.json();
    if(!['healthy','delayed','offline','not_detected'].includes(d.health))throw Error('invalid status');
    monitor.dataset.health=d.health;
    set('sync-mode-label',d.mode);set('sync-health-label',d.scheduler);set('sync-last-success',d.last_success);set('sync-last-attempt',d.last_attempt);set('sync-heartbeat',d.heartbeat);set('sync-result',d.result);
    status('sync-monitor-message',d.message);status('sync-monitor-error',d.error);
   }catch(e){monitor.dataset.health='not_detected';set('sync-health-label','Status unavailable');status('sync-monitor-message',expired?'Session expired. Sign in again.':'Unable to refresh scheduler status. Reload the page to retry.');}
   finally{clearTimeout(timeout);loading=false;}
  }
  setInterval(refreshSync,30000);document.addEventListener('visibilitychange',refreshSync);
 }
 for(const selectAll of document.querySelectorAll('[data-link-select-all]')){
  const boxes=[...selectAll.form.querySelectorAll('input[name="pair_ids[]"]')];
  const visible=()=>boxes.filter(x=>!x.closest('tr')?.hidden);
  const count=document.createElement('span');count.className='muted';selectAll.closest('label').after(count);
  const update=()=>{const shown=visible();selectAll.checked=shown.length>0&&shown.every(x=>x.checked);selectAll.indeterminate=shown.some(x=>x.checked)&&!selectAll.checked;count.textContent=boxes.filter(x=>x.checked).length+' selected (including hidden matches)';};
  selectAll.addEventListener('change',()=>{visible().forEach(x=>x.checked=selectAll.checked);update();});
  boxes.forEach(x=>x.addEventListener('change',update));selectAll.form.querySelector('.table-search')?.addEventListener('input',update);update();
 }
 const master=document.getElementById('select-all');
 const records=[...document.querySelectorAll('input[name="records[]"]')];
 if(master){
  const count=document.getElementById('portal-record-count');
  const refresh=()=>{
   const n=records.filter(x=>x.checked).length;
   master.checked=records.length>0&&n===records.length;master.indeterminate=n>0&&n<records.length;
   if(count){count.hidden=false;const label=n+' of '+records.length+' selected';if(count.textContent!==label)count.textContent=label;}
  };
  master.addEventListener('change',()=>{records.forEach(x=>x.checked=master.checked);refresh();});
  records.forEach(x=>x.addEventListener('change',refresh));window.addEventListener('pageshow',refresh);refresh();
 }
 const requestBulk=document.getElementById('request-bulk-delete');
 if(requestBulk){
  const all=document.getElementById('request-select-all'),button=document.getElementById('delete-selected-requests'),counter=document.getElementById('request-selection-count');
  const selected=[...document.querySelectorAll('input[form="request-bulk-delete"][name="ids[]"]')];
  const update=()=>{const n=selected.filter(x=>x.checked).length;all.checked=selected.length>0&&n===selected.length;all.indeterminate=n>0&&n<selected.length;button.disabled=n===0;counter.textContent=n+' selected of '+selected.length+' on this page';};
  all.addEventListener('change',()=>{selected.forEach(x=>x.checked=all.checked);update();});selected.forEach(x=>x.addEventListener('change',update));window.addEventListener('pageshow',update);update();
 }
 // Client-side guidance only; server-side CSRF, identity and consent remain authoritative.
 for(const form of document.querySelectorAll('form')){
  const action=form.querySelector('input[name="action"]')?.value;
  if(!['submit','verify_send','retry_email','legacy_copy','monday_report_link_save','monday_report_save','deletion_confirm'].includes(action))continue;
  const submit=form.querySelector('button[type="submit"]');if(!submit)continue;
  const consent=[...form.querySelectorAll('input[type="checkbox"][required]')];
  const choice=[...form.querySelectorAll(action==='submit'?'input[name="records[]"]':action==='monday_report_link_save'&&form.querySelector('input[name="link_mode"]')?.value==='bulk'?'input[name="pair_ids[]"]':'input[data-never-match]')];
  const resolveEmployee=form.querySelector('input[name="link_mode"]')?.value==='resolve'?form.querySelector('select[name="employee_id"]'):null;
  const period=action==='submit'?form.querySelector('select[name="period"]'):null;
  const hint=action==='submit'?document.getElementById('portal-submit-hint'):null;
  const sync=()=>{
   const missingConsent=consent.some(c=>!c.checked),missingChoice=choice.length>0&&!choice.some(c=>c.checked),missingPeriod=period!==null&&!period.value;
   submit.disabled=missingConsent||missingChoice||missingPeriod||(resolveEmployee!==null&&!resolveEmployee.value)||form.querySelector('.release-credit')?.dataset.creditBlocked==='yes';
   if(hint){const text=missingPeriod?'Choose a reporting period to continue.':missingChoice?'Select at least one record to continue.':missingConsent?'Acknowledge the privacy notice to continue.':'Ready to submit your request.';hint.hidden=false;if(hint.textContent!==text)hint.textContent=text;}
  };
  form.addEventListener('change',sync);form.addEventListener('input',sync);form.addEventListener('creditchange',sync);window.addEventListener('pageshow',sync);sync();
 }
 // Request-page credit guard: independent of the notification feed and
 // dashboard. Re-enabling requires both credits and the original confirmation.
 const creditPanels=[...document.querySelectorAll('.release-credit')];
 if(creditPanels.length){
  let checking=false,expired=false;
  function renderCredit(data){
   const level=data?.credit_level||'unknown';
   const allowed=['available','low','critical','not_brevo'].includes(level);
   const remaining=data?.remaining;
   const daily=data?.status==='daily'&&Number.isSafeInteger(remaining)&&remaining>=0;
   for(const panel of creditPanels){
    const status=panel.querySelector('.release-credit-status'),title=status.querySelector('strong'),detail=status.querySelector('span'),refresh=panel.querySelector('.credit-refresh');
    panel.dataset.creditBlocked=allowed?'no':'yes';panel.dataset.level=level;
    status.hidden=level==='available'||level==='not_brevo';
    title.textContent=level==='low'?'Low email credits':level==='critical'?'Critical email credits':level==='exhausted'?(daily?'Daily email limit reached':'Email credits exhausted'):'Email credit status unavailable';
    detail.textContent=level==='low'||level==='critical'?(daily?remaining+' email credits remaining today.':'Email credits are low.'):level==='exhausted'?'Sending is paused. This request will remain unchanged. Refresh when credits return.':level==='unknown'?'Refresh credits before sending.':'';
    refresh.disabled=expired;panel.hidden=level==='not_brevo'||level==='available';
    panel.closest('form').dispatchEvent(new Event('creditchange'));
   }
  }
  async function refreshCredit(force=false){
   if(checking||expired)return;checking=true;
   for(const p of creditPanels)p.querySelector('.credit-refresh').disabled=true;
   const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),12000);
   try{
    const r=await fetch('/index.php?page=email_usage'+(force?'&refresh=1':''),{credentials:'same-origin',cache:'no-store',signal:controller.signal});
    if(r.status===403)expired=true;
    if(!r.ok)throw Error('Unavailable');
    renderCredit(await r.json());
   }catch{renderCredit({credit_level:'unknown'});}
   finally{clearTimeout(timeout);checking=false;for(const p of creditPanels)p.querySelector('.credit-refresh').disabled=expired;}
  }
  for(const panel of creditPanels){
   panel.querySelector('.credit-refresh').addEventListener('click',()=>refreshCredit(true));
   panel.closest('form').addEventListener('submit',e=>{if(panel.dataset.creditBlocked==='yes')e.preventDefault();});
  }
  refreshCredit();setInterval(()=>{if(!document.hidden)refreshCredit();},15000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshCredit();});
  window.addEventListener('pageshow',e=>{if(e.persisted)refreshCredit();});
 }
 const usage=document.getElementById('email-usage');
 if(!usage)return;
 const el=id=>document.getElementById(id);
 const btn=el('usage-refresh'),msg=el('usage-message'),daily=el('usage-daily'),other=el('usage-other'),checked=el('usage-checked');
 const number=new Intl.NumberFormat('en-PH');
 const date=new Intl.DateTimeFormat('en-PH',{timeZone:'Asia/Manila',month:'short',day:'numeric',hour:'numeric',minute:'2-digit',second:'2-digit'});
 const messages={
  not_configured:'Email usage not connected. Ask the administrator to configure the Brevo API key.',
  not_brevo:'Current SMTP provider is not Brevo.',
  access_denied:'Brevo rejected the API access. Check the API key, account permissions and authorized server IP.',
  account_mismatch:'The API account does not match the configured Brevo SMTP login. No balance shown.',
  account_unverified:'Brevo SMTP account could not be verified. No balance shown.',
  unknown_plan:'A daily email allowance could not be confirmed for this plan. Check Usage and Plan in Brevo.',
  invalid_balance:'Brevo returned an unexpected credit balance. No estimate is shown.',
  rate_limited:'Brevo API rate limit reached. The dashboard will retry automatically.',
  unavailable:'Current Brevo balance is unavailable. The dashboard will retry automatically.',
  unauthorized:'Your HR session has expired. Sign in again.'
 };
 let busy=false,lastAttempt=0,authExpired=false;
 function clear(){
  daily.hidden=true;other.hidden=true;other.replaceChildren();
  for(const id of ['usage-used','usage-remaining','usage-limit'])el(id).textContent='—';
  el('usage-progress').value=0;el('usage-percent').textContent='';el('usage-level').textContent='';
  usage.dataset.level='';checked.textContent='No verified balance yet';
 }
 function status(text){msg.textContent=text;msg.hidden=!text;}
 function show(data){
  clear();
  if(!data||typeof data.status!=='string'){status(messages.unavailable);return;}
  if(Number.isSafeInteger(data.checked_at))checked.textContent='Last checked: '+date.format(new Date(data.checked_at*1000))+' PHT';
  if(data.status==='daily'&&Number.isSafeInteger(data.limit)&&data.limit>0&&Number.isSafeInteger(data.used)&&Number.isSafeInteger(data.remaining)&&data.used>=0&&data.remaining>=0&&data.used+data.remaining===data.limit){
   const percent=Math.round(data.used/data.limit*100);
   el('usage-used').textContent=number.format(data.used);
   el('usage-remaining').textContent=number.format(data.remaining);
   el('usage-limit').textContent=number.format(data.limit);
   el('usage-progress').max=data.limit;el('usage-progress').value=data.used;
   el('usage-percent').textContent=percent+'% used · Free plan';
   const level=data.remaining===0?'exhausted':data.remaining<=Math.floor(data.limit*.2)?'low':'available';
   usage.dataset.level=level;
   el('usage-level').textContent=level==='exhausted'?'Daily limit reached':level==='low'?'Low credits':'Credits available';
   daily.hidden=false;status('');return;
  }
  if(data.status==='other_plan'&&Array.isArray(data.balances)&&data.balances.length&&data.balances.every(x=>typeof x.label==='string'&&Number.isSafeInteger(x.remaining)&&x.remaining>=0)){
   for(const b of data.balances){
    const row=document.createElement('div'),label=document.createElement('small'),value=document.createElement('strong');
    row.className='usage-other-row';label.textContent=b.label;value.textContent=number.format(b.remaining);row.append(label,value);other.append(row);
   }
   other.hidden=false;status('Current plan is not a daily Free plan. These are Brevo-reported remaining credit balances.');return;
  }
  authExpired=data.status==='unauthorized';
  status(messages[data.status]||messages.unavailable);
 }
 async function refresh(force=false){
  if(busy||authExpired)return;
  busy=true;lastAttempt=Date.now();btn.disabled=true;
  clear();status('Checking Brevo credits...');
  const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),12000);
  try{
   const res=await fetch('/index.php?page=email_usage'+(force?'&refresh=1':''),{method:'GET',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:controller.signal});
   if(res.status===403){show({status:'unauthorized'});return;}
   if(!res.ok)throw new Error('Unavailable');
   show(await res.json());
  }catch(e){clear();status(messages.unavailable);}
  finally{clearTimeout(timeout);busy=false;btn.disabled=authExpired;}
 }
 btn.addEventListener('click',()=>refresh(true));
 refresh();
 setInterval(()=>{if(!document.hidden&&Date.now()-lastAttempt>=55000)refresh();},60000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&Date.now()-lastAttempt>=60000)refresh();});
 window.addEventListener('pageshow',e=>{if(e.persisted)refresh();});
});
