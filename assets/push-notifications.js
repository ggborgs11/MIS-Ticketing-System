(() => {
  const tools = document.querySelector('.push-tools');
  if (!tools) return;
  const button = document.getElementById('enablePush');
  const status = document.getElementById('pushStatus');
  const enabled = tools.dataset.pushEnabled === '1';
  const publicKey = tools.dataset.vapidKey || '';
  const csrf = tools.dataset.csrf || '';
  const say = message => { if (status) status.textContent = message; };
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    button.disabled = true; say('This browser does not support desktop push notifications.'); return;
  }
  if (!enabled || !publicKey || publicKey.startsWith('PASTE_')) {
    button.disabled = true; say('Browser push is not configured on the server yet.'); return;
  }
  const decodeKey = value => {
    const padding = '='.repeat((4 - value.length % 4) % 4);
    const raw = atob((value + padding).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map(char => char.charCodeAt(0)));
  };
  const saveSubscription = async subscription => {
    const key = subscription.toJSON().keys || {};
    const body = new URLSearchParams({
      csrf, endpoint: subscription.endpoint, p256dh: key.p256dh || '', auth: key.auth || ''
    });
    const response = await fetch('index.php?page=push_subscribe', {
      method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body
    });
    if (!response.ok) throw new Error('Could not save browser subscription.');
    return response.json();
  };
  const refresh = async () => {
    const registration = await navigator.serviceWorker.register('service-worker.js');
    const subscription = await registration.pushManager.getSubscription();
    if (subscription) {
      button.textContent = 'Desktop notifications enabled';
      say('This browser is subscribed to ticket alerts.');
    } else {
      button.textContent = 'Enable desktop notifications';
      say('Allow notifications to receive approval alerts on this computer.');
    }
  };
  button.addEventListener('click', async () => {
    button.disabled = true;
    try {
      const permission = await Notification.requestPermission();
      if (permission !== 'granted') { say('Notification permission was not granted.'); return; }
      const registration = await navigator.serviceWorker.register('service-worker.js');
      let subscription = await registration.pushManager.getSubscription();
      if (!subscription) subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true, applicationServerKey: decodeKey(publicKey)
      });
      await saveSubscription(subscription);
      button.textContent = 'Desktop notifications enabled';
      say('Success! This computer will receive ticket notifications.');
    } catch (error) { say(error.message || 'Could not enable notifications.'); }
    finally { button.disabled = false; }
  });
  refresh().catch(() => say('Could not register notification service worker.'));
})();
