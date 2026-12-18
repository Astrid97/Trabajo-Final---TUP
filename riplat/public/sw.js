const CACHE_NAME = 'riplat-static-v3';
const SYNC_TAG = 'riplat-sync-movimientos';
const OFFLINE_URL = '/offline.html';
const STATIC_ASSET_PREFIXES = ['/build/assets/'];
const STATIC_ASSETS = new Set([
    '/offline-queue.js',
    '/images/riplat-logo-light.jpg',
    '/pwa-icon-192.png',
    '/pwa-icon-512.png',
    '/pwa-icon-maskable-512.png',
]);
const PRECACHE_URLS = [
    OFFLINE_URL,
    '/offline-queue.js',
    '/manifest.webmanifest',
    '/pwa-icon-192.png',
    '/pwa-icon-512.png',
    '/pwa-icon-maskable-512.png',
    '/images/riplat-logo-light.jpg',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((cacheNames) => Promise.all(
                cacheNames
                    .filter((cacheName) => cacheName.startsWith('riplat-static-') && cacheName !== CACHE_NAME)
                    .map((cacheName) => caches.delete(cacheName))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const requestUrl = new URL(request.url);

    if (request.method !== 'GET' || requestUrl.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => (
                await caches.match(OFFLINE_URL)
            ))
        );
        return;
    }

    const isStaticAsset = STATIC_ASSETS.has(requestUrl.pathname)
        || STATIC_ASSET_PREFIXES.some((prefix) => requestUrl.pathname.startsWith(prefix));

    if (!isStaticAsset) {
        return;
    }

    event.respondWith(
        caches.match(request).then(async (cachedResponse) => {
            if (cachedResponse) {
                return cachedResponse;
            }

            const response = await fetch(request);

            if (response.ok) {
                const cache = await caches.open(CACHE_NAME);
                cache.put(request, response.clone());
            }

            return response;
        })
    );
});

/*
 * Background Sync: cuando el navegador detecta que volvio la conexion,
 * dispara este evento. La cola vive en LocalStorage (inaccesible desde el
 * service worker), asi que se pide a las pestanas abiertas de Riplat que
 * la envien. Si no hay ninguna abierta, se sincroniza al volver a abrir
 * la app (el script de la pagina sincroniza al cargar).
 */
self.addEventListener('sync', (event) => {
    if (event.tag !== SYNC_TAG) {
        return;
    }

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                clients.forEach((client) => {
                    client.postMessage({ type: 'riplat:sync-queue' });
                });
            })
    );
});
