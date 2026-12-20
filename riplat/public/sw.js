const CACHE_NAME = 'riplat-static-v4';
// Copias de las pantallas de la app. Mismo nombre que resources/js/offline/page-cache.js.
const PAGES_CACHE = 'riplat-pages-v1';
const SYNC_TAG = 'riplat-sync-movimientos';
const OFFLINE_URL = '/offline.html';
// Archivos con hash en el nombre: nunca cambian, se sirven desde la cache.
const HASHED_ASSET_PREFIXES = ['/build/assets/'];
// Archivos sin hash: se piden a la red y la cache queda de respaldo.
const STATIC_ASSETS = new Set([
    '/offline-queue.js',
    '/manifest.webmanifest',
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
// Pantallas de la app que se pueden abrir sin conexion.
const APP_PAGE_PATTERN = /^\/(dashboard|movimientos|chat-ia|perfil)\/\d+$/;
const OFFLINE_MARKER = '<meta name="riplat-offline-page" content="1">';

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

function appPageKey(url) {
    return APP_PAGE_PATTERN.test(url.pathname) ? url.pathname : null;
}

function isHtml(response) {
    return (response.headers.get('Content-Type') || '').includes('text/html');
}

/**
 * Copia guardada de la pantalla pedida (sin importar los filtros de la URL,
 * que se aplican con los datos locales). La raiz "/" abre el dashboard.
 * Se marca con un <meta> para que la pagina sepa que es una copia.
 */
async function cachedPage(url) {
    const cache = await caches.open(PAGES_CACHE);
    let key = appPageKey(url);

    if (!key && url.pathname === '/') {
        const keys = await cache.keys();
        const dashboard = keys
            .map((request) => new URL(request.url).pathname)
            .find((pathname) => pathname.startsWith('/dashboard/'));
        key = dashboard || null;
    }

    if (!key) {
        return null;
    }

    const response = await cache.match(key);

    if (!response) {
        return null;
    }

    const html = await response.text();

    return new Response(html.replace('<head>', `<head>${OFFLINE_MARKER}`), {
        status: 200,
        headers: { 'Content-Type': 'text/html; charset=UTF-8' },
    });
}

async function handleNavigation(request) {
    const url = new URL(request.url);
    const key = appPageKey(url);

    try {
        const response = await fetch(request);

        // Solo se guardan pantallas reales de la app: no el login al que
        // redirige una sesion vencida ni paginas de error.
        if (key && response.ok && !response.redirected && isHtml(response)) {
            const cache = await caches.open(PAGES_CACHE);
            await cache.put(key, response.clone());
        }

        if (response.status >= 500) {
            const cached = await cachedPage(url);

            if (cached) {
                return cached;
            }
        }

        return response;
    } catch (error) {
        // Sin conexion o servidor apagado.
        const cached = await cachedPage(url);

        return cached || (await caches.match(OFFLINE_URL));
    }
}

async function cacheFirst(request) {
    const cachedResponse = await caches.match(request);

    if (cachedResponse) {
        return cachedResponse;
    }

    const response = await fetch(request);

    if (response.ok) {
        const cache = await caches.open(CACHE_NAME);
        cache.put(request, response.clone());
    }

    return response;
}

async function networkFirst(request) {
    try {
        const response = await fetch(request);

        if (response.ok) {
            const cache = await caches.open(CACHE_NAME);
            cache.put(request, response.clone());
        }

        return response;
    } catch (error) {
        const cachedResponse = await caches.match(request);

        if (cachedResponse) {
            return cachedResponse;
        }

        throw error;
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const requestUrl = new URL(request.url);

    if (request.method !== 'GET' || requestUrl.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(handleNavigation(request));
        return;
    }

    if (HASHED_ASSET_PREFIXES.some((prefix) => requestUrl.pathname.startsWith(prefix))) {
        event.respondWith(cacheFirst(request));
        return;
    }

    if (STATIC_ASSETS.has(requestUrl.pathname)) {
        event.respondWith(networkFirst(request));
    }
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
