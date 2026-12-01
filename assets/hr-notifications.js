document.addEventListener('DOMContentLoaded',()=>{
 const root=document.getElementById('hr-notifications');if(!root)return;
 const el=id=>document.getElementById(id),bell=el('hr-bell'),panel=el('hr-notification-panel'),badge=el('hr-unread'),list=el('hr-notification-list'),message=el('hr-notification-message'),readAll=el('hr-read-all'),toggle=el('hr-push-toggle'),pushState=el('hr-push-state'),toast=el('hr-notification-toast');
 const url='/index.php?page=hr_notifications';let available=false,enabled=false,registration=null,subscription=null,busy=false,loading=false,baseline=null,toastTimer=null,deviceChecked=false,stopped=false;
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
 function showToast(n){clearTimeout(toastTimer);toast.textContent=n===1?'New records request received.':'New records requests received.';toast.hidden=false;toastTimer=setTimeout(()=>toast.hidden=true,5500);}
 function render(data){
  const scheduler=el('hr-scheduler-state');const states={not_seen:'Push scheduler has not run yet. Set up the Hostinger cron job.',delayed:'Push scheduler delayed. Check the Hostinger cron job.',error:'Push scheduler error. Check cron output.',running:'Push scheduler running.',active:'Push scheduler active.'};scheduler.textContent=states[data.scheduler]||'Push scheduler status unavailable.';scheduler.dataset.state=data.scheduler||'unknown';
  const n=Number(data.unread)||0;badge.textContent=n>99?'99+':String(n);badge.hidden=n===0;bell.setAttribute('aria-label','Notifications'+(n?' ('+n+' unread)':''));
  readAll.disabled=n===0;
  const items=Array.isArray(data.items)?data.items:[];const ids=new Set(items.map(x=>String(x.id)));
  if(baseline&&items.some(x=>x.unread&&!baseline.has(String(x.id))))showToast(items.filter(x=>x.unread&&!baseline.has(String(x.id))).length);
  baseline=ids;
  list.replaceChildren();message.hidden=items.length>0;message.textContent='No notifications yet.';
  for(const item of items){
   if(!/^[1-9][0-9]{0,15}$/.test(String(item.id)))continue;
   const a=document.createElement('a');a.className='hr-notification-item'+(item.unread?' is-unread':'');a.href='/index.php?page=request&id='+encodeURIComponent(item.id);
   const dot=document.createElement('span');dot.className='hr-notification-dot';dot.setAttribute('aria-hidden','true');
   const body=document.createElement('span');body.className='hr-notification-copy';
   const title=document.createElement('strong');title.textContent='New records request';
   const detail=document.createElement('span');detail.textContent=item.reference+' · '+item.period+' · '+item.status;
   const date=document.createElement('small');date.textContent=item.created_at+' PHT';
   body.append(title,detail,date);a.append(dot,body);
   if(item.unread)a.setAttribute('aria-label','Unread: '+item.reference);
   a.addEventListener('click',async e=>{if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;e.preventDefault();try{await api('read',{id:String(item.id)});}catch{}location.href=a.href;});
   list.append(a);
  }
 }
 function pushUI(){
  toggle.textContent=enabled?'Disable':'Enable';toggle.disabled=busy||!available||!supported||(!enabled&&Notification.permission==='denied');
  if(!available)pushState.textContent='Notification setup required';
  else if(!supported)pushState.textContent='Not supported in this browser';
  else if(Notification.permission==='denied')pushState.textContent='Blocked in browser settings';
  else pushState.textContent=enabled?'Enabled on this device':'Not enabled on this device';
 }
 async function checkDevice(){
  if(!supported||deviceChecked)return;
  deviceChecked=true;
  try{registration=await navigator.serviceWorker.getRegistration('/');subscription=registration?await registration.pushManager.getSubscription():null;
   if(subscription){const r=await api('device',{endpoint:subscription.endpoint});enabled=!!r.enabled;}
  }catch{deviceChecked=false;enabled=false;}pushUI();
 }
 async function refresh(){
  if(loading||stopped)return;loading=true;
  try{const data=await api();available=true;render(data);await checkDevice();}
  catch(e){available=false;el('hr-scheduler-state').textContent='Push scheduler status unavailable.';el('hr-scheduler-state').dataset.state='unknown';badge.hidden=true;list.replaceChildren();readAll.disabled=true;message.hidden=false;message.textContent=e.message||'Notifications unavailable.';}
  finally{loading=false;pushUI();}
 }
 bell.addEventListener('click',()=>{panel.hidden=!panel.hidden;bell.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)refresh();});
 document.addEventListener('click',e=>{if(!root.contains(e.target))close();});
 root.addEventListener('keydown',e=>{if(e.key==='Escape'){close();bell.focus();}});
 readAll.addEventListener('click',async()=>{readAll.disabled=true;try{await api('read_all');}catch(e){message.hidden=false;message.textContent=e.message;}await refresh();});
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
  }catch(e){busy=false;pushUI();pushState.textContent=e.message||'Unable to change browser push.';}
 });
 refresh();setInterval(()=>{if(!document.hidden)refresh();},15000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
 window.addEventListener('focus',refresh);
});
