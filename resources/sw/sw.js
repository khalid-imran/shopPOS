/* ShopKeeper POS service worker. Served by ServiceWorkerController (placeholders are filled in there). */
const VERSION = '__VERSION__';
const ASSETS = __ASSETS__;
const SHELL_CACHE = `shell-${VERSION}`;
const IMAGE_CACHE = 'images-v1';
const SHELL_URL = '/shop'; // the shop portal (Vue app); the landing page (/) and /admin are server pages
const STATIC = ['/manifest.webmanifest', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/maskable-512.png'];

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(SHELL_CACHE);
        await cache.add(new Request(SHELL_URL, { cache: 'reload', credentials: 'same-origin' }));
        await Promise.all([...ASSETS, ...STATIC].map((url) => cache.add(url).catch(() => null)));
    })());
    // Do not skipWaiting automatically: the app shows "New version available — Refresh".
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((k) => k.startsWith('shell-') && k !== SHELL_CACHE).map((k) => caches.delete(k)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (/^\/(api|sanctum|admin|up|sw\.js)/.test(url.pathname)) return;

    // Landing page, /admin, form posts … are normal server pages: let the network handle them.
    const isPortal = url.pathname === '/shop' || url.pathname.startsWith('/shop/');

    // Portal navigations: serve the cached shell instantly (works offline), refresh it in the background.
    if (request.mode === 'navigate' && isPortal) {
        event.respondWith((async () => {
            const cache = await caches.open(SHELL_CACHE);
            const cached = await cache.match(SHELL_URL);
            const network = fetch(request).then((res) => {
                if (res.ok && res.type === 'basic') cache.put(SHELL_URL, res.clone());
                return res;
            }).catch(() => null);
            if (cached) {
                event.waitUntil(network);
                return cached;
            }
            return (await network) || new Response('<h1>Offline</h1>', { headers: { 'Content-Type': 'text/html' } });
        })());
        return;
    }

    // Hashed build assets never change: cache first.
    if (url.pathname.startsWith('/build/') || STATIC.includes(url.pathname)) {
        event.respondWith((async () => {
            const cached = await caches.match(request);
            if (cached) return cached;
            const res = await fetch(request);
            if (res.ok) (await caches.open(SHELL_CACHE)).put(request, res.clone());
            return res;
        })());
        return;
    }

    // Product photos and logos: stale-while-revalidate so the POS grid shows photos offline.
    if (url.pathname.startsWith('/storage/')) {
        event.respondWith((async () => {
            const cache = await caches.open(IMAGE_CACHE);
            const cached = await cache.match(request);
            const network = fetch(request).then((res) => {
                if (res.ok) cache.put(request, res.clone());
                return res;
            }).catch(() => cached || Response.error());
            return cached || network;
        })());
    }
});

// Background sync: wake any open app window so it flushes the offline sales queue.
self.addEventListener('sync', (event) => {
    if (event.tag === 'sync-outbox') {
        event.waitUntil((async () => {
            const clients = await self.clients.matchAll({ includeUncontrolled: true, type: 'window' });
            clients.forEach((client) => client.postMessage({ type: 'SYNC_OUTBOX' }));
        })());
    }
});
