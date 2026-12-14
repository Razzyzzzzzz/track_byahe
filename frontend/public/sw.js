/* BiyaheTrack service worker: app shell cache + map tile cache. API calls are never cached (always live). */
const SHELL = 'bt-shell-v1', TILES = 'bt-tiles-v1';
self.addEventListener('install', e => { self.skipWaiting(); e.waitUntil(caches.open(SHELL).then(c => c.addAll(['/', '/icon.svg', '/manifest.webmanifest']))); });
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => ![SHELL, TILES].includes(k)).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET') return;
  if (url.pathname.startsWith('/api/')) return;                       // never cache API / SSE
  if (url.hostname.endsWith('tile.openstreetmap.org')) {              // stale-while-revalidate map tiles
    e.respondWith(caches.open(TILES).then(async c => {
      const hit = await c.match(req);
      const net = fetch(req).then(r => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => hit);
      return hit || net;
    }));
    return;
  }
  if (url.origin !== location.origin) return;
  if (req.mode === 'navigate') {                                       // SPA navigation: network first, fall back to cached shell
    e.respondWith(fetch(req).catch(() => caches.match('/')));
    return;
  }
  e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(r => {
    if (r.ok && /\.(js|css|svg|woff2?)$/.test(url.pathname)) caches.open(SHELL).then(c => c.put(req, r.clone()));
    return r;
  })));
});
