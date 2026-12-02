document.addEventListener('DOMContentLoaded',()=>{
 const root=document.getElementById('hr-notifications');if(!root)return;
 const el=id=>document.getElementById(id),bell=el('hr-bell'),panel=el('hr-notification-panel'),badge=el('hr-unread'),list=el('hr-notification-list'),message=el('hr-notification-message'),readAll=el('hr-read-all'),toggle=el('hr-push-toggle'),pushState=el('hr-push-state'),toast=el('hr-notification-toast');
 const allFilter=el('hr-filter-all'),unreadFilter=el('hr-filter-unread'),feedNote=el('hr-feed-note');let feed=null,filter='all',renderedKey='';
 const url='/index.php?page=hr_notifications';let available=false,enabled=false,registration=null,subscription=null,busy=false,loading=false,baseline=null,toastTimer=null,deviceChecked=false,stopped=false,nextPoll=0;
 const supported=window.isSecureContext&&'serviceWorker'in navigator&&'PushManager'in window&&'Notification'in window;
 async function api(op,params={}){
  const options={credentials:'same-origin',cache:'no-store'};
  if(op){options.method='POST';options.body=new URLSearchParams({csrf:root.dataset.csrf,op,...params});}
  const response=await fetch(url,options);const data=await response.json();
  if(data.status==='unauthorized'){stopped=true;throw Error('Sign in again to view HR notifications.');}
  if(!response.ok||data.status!=='ok'){throw Error(data.status==='setup_required'?'Run database/upgrade-2.2.0.sql to enable notifications.':data.message||'Notifications temporarily unavailable.');}
  return data;
 }
 function close(){panel.hidden=true;bell.setAttribute('aria-expanded','false');}
 function showToast(text){clearTimeout(toastTimer);toast.textContent=text;toast.hidden=false;toastTimer=setTimeout(()=>toast.hidden=true,5500);}
 function emptyState(title,detail){el('hr-message-title').textContent=title;el('hr-message-detail').textContent=detail;message.hidden=false;}
 function creditInfo(item){
  const n=item.remaining;
  if(!Number.isSafeInteger(n)||n<0)return null;
  if(item.kind==='credit_low')return {level:'low',symbol:'⚠',title:'Low email credits',detail:'Only '+n+' email credits remaining today.'};
  if(item.kind==='credit_exhausted')return {level:'exhausted',symbol:'!',title:'Daily email limit reached',detail:'Email sending is paused until credits become available. Requests are retained.'};
  if(item.kind==='credit_restored')return {level:'restored',symbol:'✓',title:'Email credits restored',detail:'Email sending is available again. '+n+' credits remaining.'};
  return null;
 }
 function draw(){
  allFilter.setAttribute('aria-pressed',String(filter==='all'));unreadFilter.setAttribute('aria-pressed',String(filter==='unread'));
  if(!feed)return;
  const items=filter==='unread'?(feed.unread_items||feed.items.filter(x=>x.unread)):feed.items;
  const n=filter==='unread'?feed.unread:feed.total;
  const key=filter+JSON.stringify(items);
  if(key!==renderedKey){
   const focused=document.activeElement?.closest?.('.hr-notification-item')?.getAttribute('href');
   list.replaceChildren();renderedKey=key;
   for(const item of items){
    const creditId=/^credit:([1-9][0-9]{0,15})$/.exec(String(item.id));
    if(creditId){
     const info=creditInfo(item);if(!info)continue;
     const a=document.createElement('a');a.className='hr-notification-item credit-alert'+(item.unread?' is-unread':'');a.dataset.level=info.level;a.href='/index.php?page=dashboard#email-usage';a.dataset.eventId=String(item.id);
     const symbol=document.createElement('span');symbol.className='hr-item-symbol';symbol.setAttribute('aria-hidden','true');symbol.textContent=info.symbol;
     const body=document.createElement('span');body.className='hr-notification-copy';
     const title=document.createElement('strong');title.textContent=info.title;
     const detail=document.createElement('span');detail.textContent=info.detail;
     const date=document.createElement('small');date.textContent=item.created_at+' PHT';body.append(title,detail,date);
     const dot=document.createElement('span');dot.className='hr-notification-dot';dot.setAttribute('aria-hidden','true');a.append(symbol,body,dot);
     if(item.unread)a.setAttribute('aria-label','Unread: '+info.title);
     a.addEventListener('click',async e=>{if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;e.preventDefault();try{await api('credit_read',{id:creditId[1]});}catch{}location.href=a.href;});
     list.append(a);continue;
    }
    if(!/^[1-9][0-9]{0,15}$/.test(String(item.id)))continue;
    const a=document.createElement('a');a.className='hr-notification-item'+(item.unread?' is-unread':'');a.href='/index.php?page=request&id='+encodeURIComponent(item.id);
    const symbol=document.createElement('span');symbol.className='hr-item-symbol';symbol.setAttribute('aria-hidden','true');symbol.textContent='↗';
    const body=document.createElement('span');body.className='hr-notification-copy';
    const title=document.createElement('strong');title.textContent='New records request';
    const detail=document.createElement('span');detail.textContent=item.reference+' · '+item.period+' · '+item.status;
    const date=document.createElement('small');date.textContent=item.created_at+' PHT';
    body.append(title,detail,date);
    const dot=document.createElement('span');dot.className='hr-notification-dot';dot.setAttribute('aria-hidden','true');
    a.append(symbol,body,dot);
    if(item.unread)a.setAttribute('aria-label','Unread: '+item.reference);
    a.addEventListener('click',async e=>{if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;e.preventDefault();try{await api('read',{id:String(item.id)});}catch{}location.href=a.href;});
    list.append(a);
    if(focused&&a.getAttribute('href')===focused)a.focus({preventScroll:true});
   }
  }
  message.hidden=items.length>0;
  if(!items.length)emptyState(filter==='unread'?'You’re all caught up':'No notifications yet',filter==='unread'?'There are no unread notifications.':'New records requests and email credit alerts will appear here.');
  feedNote.hidden=n<=items.length;feedNote.textContent='Showing latest '+items.length+' of '+n+' '+(filter==='unread'?'unread notifications':'notifications')+'.';
 }
 function render(data){
  const scheduler=el('hr-scheduler-state');const issues={not_seen:'Backup scheduler not started · Check Hostinger cron',delayed:'Backup scheduler delayed · Check Hostinger cron',error:'Backup scheduler error · Check cron output'};
  scheduler.textContent=issues[data.scheduler]||'';scheduler.dataset.state=data.scheduler||'unknown';
  scheduler.hidden=!Object.prototype.hasOwnProperty.call(issues,data.scheduler);
  const n=Number(data.unread)||0,items=Array.isArray(data.items)?data.items:[];
  feed={...data,unread:n,total:Number.isFinite(Number(data.total))?Number(data.total):items.length,items};
  badge.textContent=n>99?'99+':String(n);badge.hidden=n===0;bell.setAttribute('aria-label','Notifications'+(n?' ('+n+' unread)':''));
  el('hr-count-all').textContent=String(feed.total);el('hr-count-unread').textContent=String(n);
  readAll.disabled=n===0;
  const ids=new Set(items.map(x=>String(x.id)));
  if(baseline){
   const added=items.filter(x=>x.unread&&!baseline.has(String(x.id)));
   const credit=added.map(creditInfo).find(Boolean);
   if(credit)showToast(credit.title);
   else if(added.length)showToast(added.length===1?'New records request received.':'New records requests received.');
  }
  baseline=ids;draw();
 }
 function pushUI(){
  el('hr-toggle-label').textContent=enabled?'Disable':'Enable';toggle.setAttribute('aria-pressed',String(enabled));
  const denied=supported&&Notification.permission==='denied';
  toggle.disabled=busy||!available||!supported||(!enabled&&denied);
  let state='off',title='',detail='';
  if(!available){state='checking';title='Notifications unavailable';detail='Check the notification setup or sign in again.';}
  else if(!supported){state='blocked';title='Push is unavailable in this browser';detail='Use a regular supported browser profile over HTTPS.';}
  else if(denied){state='blocked';title='Blocked in browser settings';detail='Exit Incognito. In Chrome, open Site settings for MyRecords, set Notifications to Allow, then reload.';}
  else if(enabled&&Notification.permission==='granted'){state='on';}
  else if(enabled){state='blocked';title='Browser permission required';detail='Allow notifications in Site settings or disable this registration.';}
  if(busy){state='checking';title='';detail='';}
  const status=el('hr-device-status');
  status.dataset.state=state;pushState.textContent=title;el('hr-push-detail').textContent=detail;
  // Keep the normal on/off experience clean; show actionable issues only.
  status.hidden=title==='';
  toggle.setAttribute('aria-busy',String(busy));
 }
 allFilter.addEventListener('click',()=>{filter='all';draw();});
 unreadFilter.addEventListener('click',()=>{filter='unread';draw();});
 async function checkDevice(){
  if(!supported||deviceChecked)return;
  deviceChecked=true;
  try{registration=await navigator.serviceWorker.getRegistration('/');subscription=registration?await registration.pushManager.getSubscription():null;
   if(subscription){const r=await api('device',{endpoint:subscription.endpoint});enabled=!!r.enabled;}
  }catch{deviceChecked=false;enabled=false;}pushUI();
 }
 async function refresh(){
  if(loading||stopped)return;loading=true;
  try{const data=await api();available=true;nextPoll=0;render(data);await checkDevice();}
  catch(e){available=false;nextPoll=Date.now()+15000;feed=null;renderedKey='';el('hr-scheduler-state').textContent='';el('hr-scheduler-state').dataset.state='unknown';el('hr-scheduler-state').hidden=true;badge.hidden=true;el('hr-count-all').textContent='—';el('hr-count-unread').textContent='—';list.replaceChildren();readAll.disabled=true;feedNote.hidden=true;emptyState('Unable to load notifications',e.message||'Notifications unavailable.');}
  finally{loading=false;pushUI();}
 }
 bell.addEventListener('click',()=>{panel.hidden=!panel.hidden;bell.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)refresh();});
 document.addEventListener('click',e=>{if(!root.contains(e.target))close();});
 root.addEventListener('keydown',e=>{if(e.key==='Escape'){close();bell.focus();}});
 readAll.addEventListener('click',async()=>{readAll.disabled=true;try{await api('read_all');}catch(e){emptyState('Unable to mark notifications read',e.message);return;}await refresh();});
 function bytes(s){const b=atob(s.replace(/-/g,'+').replace(/_/g,'/')+'='.repeat((4-s.length%4)%4));return Uint8Array.from(b,c=>c.charCodeAt(0));}
 toggle.addEventListener('click',async()=>{
  if(busy||!available||!supported)return;busy=true;pushUI();
  try{
   if(enabled){await api('disable',{endpoint:subscription?.endpoint||''});enabled=false;if(subscription)await subscription.unsubscribe();subscription=null;}
   else{
    // Request permission from the actual user gesture; never auto-prompt.
    const permission=await Notification.requestPermission();if(permission!=='granted')throw Error('Allow notifications in your browser settings.');
    const key=await api('prepare');registration=await navigator.serviceWorker.register('/hr-notification-sw.js',{scope:'/'});
    const ready=await navigator.serviceWorker.ready;
    subscription=await ready.pushManager.getSubscription();
    const applicationServerKey=bytes(key.public_key);
    if(subscription){const existing=subscription.options.applicationServerKey;if(!existing||new Uint8Array(existing).length!==applicationServerKey.length||new Uint8Array(existing).some((v,i)=>v!==applicationServerKey[i])){await subscription.unsubscribe();subscription=null;}}
    if(!subscription)subscription=await ready.pushManager.subscribe({userVisibleOnly:true,applicationServerKey});
    await api('subscribe',{endpoint:subscription.endpoint,public_key:key.public_key});enabled=true;
   }
   busy=false;pushUI();
  }catch(e){busy=false;pushUI();el('hr-device-status').dataset.state='blocked';el('hr-device-status').hidden=false;pushState.textContent='Unable to update push';el('hr-push-detail').textContent=e.message||'Check browser permissions and try again.';}
 });
 refresh();setInterval(()=>{if(!document.hidden&&Date.now()>=nextPoll)refresh();},3000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
 window.addEventListener('focus',()=>{deviceChecked=false;refresh();});
});
