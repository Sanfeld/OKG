/*
 * Noir Dragon service worker.
 * The game is live and server-driven, so nothing of it is cached. The only job
 * here is a friendly page when the phone has no connection, instead of the
 * browser's error. POSTs, partial page updates and assets go straight to the
 * network untouched.
 */
const CACHE = 'noir-dragon-v2';
const BASE = '/templates_twig/noir_dragon/assets/';
const OFFLINE = BASE + 'offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.addAll([OFFLINE, BASE + 'emblem.svg']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys
                .filter((key) => key.startsWith('noir-dragon-') && key !== CACHE)
                .map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

/*
 * Safari (every browser on iPhone and iPad, and Safari on the Mac) loses the
 * login cookie on pages a service worker fetches itself: a player logs in
 * and the next page arrives without the cookie, so they land on the login
 * page again. There, the worker leaves every request to the browser; the
 * only thing lost is the offline page.
 */
const UA = (self.navigator && self.navigator.userAgent) || '';
const WEBKIT = /iPhone|iPad|iPod/.test(UA) || (/Safari\//.test(UA) && !/Chrome|Chromium|CriOS|Edg|OPR|Android/.test(UA));

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (WEBKIT || request.mode !== 'navigate' || request.method !== 'GET') {
        return;
    }
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
});
