/* MasterDesk PWA – Cache nur für statische Assets, App immer vom Netz. */
const CACHE_NAME = 'masterdesk-pwa-v290';
const PRECACHE = [
  './assets/css/style.css',
  './assets/images/masterdesk-pro-logo.png'
];

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(CACHE_NAME).then(function (cache) {
      return cache.addAll(PRECACHE).catch(function () { return undefined; });
    }).then(function () {
      return self.skipWaiting();
    })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) { return k !== CACHE_NAME; }).map(function (k) {
        return caches.delete(k);
      }));
    }).then(function () {
      return self.clients.claim();
    })
  );
});

self.addEventListener('fetch', function (event) {
  const req = event.request;
  if (req.method !== 'GET') {
    return;
  }
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) {
    return;
  }
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(function () {
        return new Response(
          '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>Offline</title></head><body style="font-family:system-ui,sans-serif;padding:24px;"><h1>Keine Verbindung</h1><p>MasterDesk braucht das Netz für Anmeldung und Daten. Bitte die Verbindung prüfen und erneut öffnen.</p></body></html>',
          { headers: { 'Content-Type': 'text/html; charset=UTF-8' } }
        );
      })
    );
    return;
  }
  if (url.pathname.indexOf('/assets/') === -1) {
    return;
  }
  event.respondWith(
    fetch(req).then(function (res) {
      const copy = res.clone();
      caches.open(CACHE_NAME).then(function (cache) { cache.put(req, copy); });
      return res;
    }).catch(function () {
      return caches.match(req);
    })
  );
});
