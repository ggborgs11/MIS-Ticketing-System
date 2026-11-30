(() => {
 const button=document.getElementById('enable-push');
 const status=document.getElementById('push-status');
 const script=document.currentScript;
 const publicKey=script ? script.dataset.publicKey : '';
 if(!button || !status || !publicKey) return;
 const url=(path)=>new URL(path,document.baseURI).toString();
 const decodeKey=(value)=>{
   const padding='='.repeat((4-value.length%4)%4);
   const raw=atob((value+padding).replace(/-/g,'+').replace(/_/g,'/'));
   return Uint8Array.from(raw,c=>c.charCodeAt(0));
 };
 button.addEventListener('click',async()=>{
   button.disabled=true; status.textContent='Enabling desktop notifications…';
   try {
     if(!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window))
       throw new Error('This browser does not support desktop push notifications.');
     const permission=await Notification.requestPermission();
     if(permission!=='granted') throw new Error('Notification permission was not granted.');
     const registration=await navigator.serviceWorker.register(url('service-worker.js'));
     let sub=await registration.pushManager.getSubscription();
     if(!sub) sub=await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:decodeKey(publicKey)});
     const csrf=document.querySelector('meta[name="csrf-token"]')?.content || '';
     const response=await fetch(url('push_subscribe.php'),{
       method:'POST',credentials:'same-origin',
       headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
       body:JSON.stringify(sub)
     });
     const result=await response.json();
     if(!response.ok || !result.ok) throw new Error(result.error || 'Could not save browser subscription.');
     status.textContent='Desktop notifications are enabled on this browser.';
     button.textContent='Notifications enabled';
     button.disabled=true;
   } catch(error) {
     status.textContent=error.message || 'Unable to enable desktop notifications.';
     button.disabled=false;
   }
 });
 if('serviceWorker' in navigator && 'PushManager' in window) {
   navigator.serviceWorker.register(url('service-worker.js')).then(r=>r.pushManager.getSubscription()).then(sub=>{
     if(sub){status.textContent='This browser is subscribed to desktop notifications.';button.textContent='Notifications enabled';button.disabled=true;}
   }).catch(()=>{});
 }
})();
