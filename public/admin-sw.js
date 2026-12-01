// إشعارات الطلبات الجديدة للوحة التحكم (تصل حتى لو كانت اللوحة مغلقة)
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));

self.addEventListener('push', e => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (err) { d = { title: 'إشعار جديد', body: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.title || 'طلب جديد', {
    body: d.body || '',
    icon: d.icon || '/images/store-logo-192.png',
    badge: '/images/store-logo-192.png',
    tag: d.tag || undefined,
    renotify: true,
    requireInteraction: false,
    dir: 'rtl', lang: 'ar',
    data: { url: d.url || '/dashboard.html#orders' }
  }));
});

// الضغط على الإشعار: يفتح الطلب في لوحة التحكم (أو يركّز على نافذة مفتوحة)
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const url = e.notification.data && e.notification.data.url || '/dashboard.html#orders';
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const w of wins) {
      if (w.url.includes('/dashboard.html')) { await w.focus(); return w.navigate(url); }
    }
    return self.clients.openWindow(url);
  })());
});
