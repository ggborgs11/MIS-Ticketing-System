self.addEventListener('push', event => {
 let data={};
 try { data=event.data ? event.data.json() : {}; }
 catch (_) { data={title:'MIS Ticketing',body:event.data ? event.data.text() : 'You have a new update.'}; }
 event.waitUntil(self.registration.showNotification(data.title || 'MIS Ticketing',{
   body:data.body || 'You have a new ticket update.',
   tag:data.tag || 'mis-ticketing',
   data:{url:data.url || './index.php?page=notifications'},
   renotify:true
 }));
});
self.addEventListener('notificationclick', event => {
 event.notification.close();
 const target=new URL(event.notification.data?.url || './index.php?page=notifications',self.location.href);
 event.waitUntil(clients.matchAll({type:'window',includeUncontrolled:true}).then(windows=>{
   for(const client of windows){
     if(new URL(client.url).origin===target.origin){client.navigate(target.href);return client.focus();}
   }
   return clients.openWindow(target.href);
 }));
});
