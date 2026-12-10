// Push notifications only. This worker has no `fetch` handler and uses no
// cache, so pages and assets always come from the network.

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data?.json() ?? {};
    } catch {
        // A malformed payload still has to show a notification.
    }

    event.waitUntil(
        self.registration.showNotification(payload.title ?? self.location.hostname, {
            body: payload.body,
            tag: payload.tag,
            data: payload.data,
            icon: '/apple-touch-icon.png',
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const target = new URL(event.notification.data?.url ?? '/', self.location.origin);

    // Only pages of this site are ever opened.
    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(self.clients.openWindow(target.href));
});
