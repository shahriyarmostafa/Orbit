// Orbit Service Worker — Native OS notifications + Snooze/Dismiss actions
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('notificationclick', (event) => {
    const action = event.action || 'focus';
    const data = event.notification.data || {};
    event.notification.close();

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            if (clients.length > 0) {
                const client = clients[0];
                if (action === 'snooze_5' || action === 'snooze_10' || action === 'dismiss') {
                    client.postMessage({
                        type: 'orbit_notif_action',
                        action: action,
                        taskId: data.taskId
                    });
                } else if ('focus' in client) {
                    return client.focus();
                }
                return;
            }
            if (self.clients.openWindow) return self.clients.openWindow('./');
        })
    );
});
