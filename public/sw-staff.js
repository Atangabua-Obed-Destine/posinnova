/* PosInnova staff app (PWA) service worker, scope: the whole site except the patient portal (it has its own, sw.js).
   It keeps nothing private: every page and every request goes to the server as usual. Only when the
   connection is gone does a page open as the offline page (kept here) instead of the browser's error. */
const CACHE = 'pi-staff-v1';
const BASE = new URL(self.registration.scope).pathname;          // '/' (or '/posinnova/public/' on a dev PC)
const OFFLINE_URL = BASE + 'offline';

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE).then(function (cache) { return cache.add(new Request(OFFLINE_URL, { cache: 'reload' })); })
            .catch(function () {})
            .then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.filter(function (k) { return k.indexOf('pi-staff-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
        }).then(function () { return self.clients.claim(); })
    );
});

self.addEventListener('fetch', function (event) {
    const req = event.request;
    if (req.method !== 'GET' || req.mode !== 'navigate') return;      // everything else: the browser as usual
    const path = new URL(req.url).pathname;
    if (path.indexOf(BASE + 'portal') === 0) return;                  // the patient portal's own worker
    event.respondWith(
        fetch(req).catch(function () {
            return caches.match(OFFLINE_URL).then(function (r) {
                return r || new Response('<h1 style="font-family:sans-serif;text-align:center;margin-top:40vh;color:#667085">Offline</h1>',
                    { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
            });
        })
    );
});
