/* No fetch handler, no offline HR data, no employee information in pushes. */
self.addEventListener('install',event=>event.waitUntil(self.skipWaiting()));
self.addEventListener('activate',event=>event.waitUntil(self.clients.claim()));
self.addEventListener('push',event=>{
 event.waitUntil(self.registration.showNotification('RS8 MyRecords',{
  body:'New records request. Open MyRecords to review.',
  icon:'/assets/favicon.svg',tag:'myrecords-hr-request',
  data:{url:'/index.php?page=requests'}
 }));
});
self.addEventListener('notificationclick',event=>{
 event.notification.close();
 const target=new URL('/index.php?page=requests',self.location.origin).href;
 event.waitUntil((async()=>{
  const windows=await self.clients.matchAll({type:'window',includeUncontrolled:true});
  // Never navigate an existing employee session to an HR page; open a fresh tab
  // unless an existing requests inbox is already open.
  for(const client of windows){if(client.url===target){await client.focus();return;}}
  await self.clients.openWindow(target);
 })());
});
