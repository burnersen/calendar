// Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
// Service worker. Served by PHP (src/Web/ServiceWorker.php), which fills
// in the version and the list of app files.
//
// - App files: cached per version, served from the cache (fast, offline).
// - The app page: network first, the cached copy when offline.
// - Texts (/api/i18n): cached, refreshed in the background.
// - Everything else of the API: network only. The app keeps its own
//   encrypted offline copy in IndexedDB; nothing personal lands here.

const VERSION = __VERSION__;
const FILES = __FILES__;
const CACHE = 'calendar-' + VERSION;
const SCOPE = new URL(self.registration.scope);

self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const c = await caches.open(CACHE);
    const req = (f) => new Request(new URL(f, SCOPE), { cache: 'reload', credentials: 'same-origin' });
    await c.addAll(FILES.filter((f) => f !== './').map(req));
    // The app page only when it really is the app page: signed out, the
    // server sends the sign in page instead (a redirect), and a redirected
    // answer must never stand in for the app (browsers refuse to show it).
    // Then the page of the version before is kept, or the network is used.
    try {
      const resp = await fetch(req('./'), { redirect: 'manual' });
      if (resp.ok && resp.type === 'basic' && !resp.redirected) {
        await c.put(new URL('./', SCOPE), resp);
        return;
      }
    } catch { /* offline: keep the old page below */ }
    const old = await caches.match(new URL('./', SCOPE));
    if (old && !old.redirected) await c.put(new URL('./', SCOPE), old);
  })());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const k of await caches.keys()) if (k.startsWith('calendar-') && k !== CACHE) await caches.delete(k);
    await self.clients.claim();
  })());
});

self.addEventListener('message', (event) => {
  if (event.data === 'skipWaiting') self.skipWaiting();
});

const appPath = SCOPE.pathname;

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin || !url.pathname.startsWith(appPath)) return;
  const rel = url.pathname.slice(appPath.length);

  if (rel.startsWith('api/i18n')) {
    event.respondWith(staleWhileRevalidate(req));
    return;
  }
  if (rel.startsWith('api/') || rel === 'sw.js') return;

  if (req.mode === 'navigate') {
    // Only the app page itself is kept; sign in pages always come from the server.
    if (rel !== '' && rel !== 'index.php') return;
    // The app opens from the copy at once (like airplane mode); the fresh
    // page is fetched alongside and used next time. Without a copy: network.
    event.respondWith((async () => {
      const c = await caches.open(CACHE);
      const key = new URL('./', SCOPE);
      const net = fetch(req).then((resp) => {
        if (resp.ok && !resp.redirected) c.put(key, resp.clone());
        return resp;
      });
      let hit = await c.match(key);
      if (hit?.redirected) {
        // Left by an older version: not usable for a page, so use the network.
        await c.delete(key);
        hit = null;
      }
      if (hit) {
        event.waitUntil(net.catch(() => null));
        return hit;
      }
      try {
        return await net;
      } catch {
        return Response.error();
      }
    })());
    return;
  }
  if (rel.startsWith('assets/') || rel === 'manifest.webmanifest') {
    event.respondWith((async () => {
      const hit = await caches.match(req, { ignoreSearch: true });
      if (hit) return hit;
      const resp = await fetch(req);
      if (resp.ok) (await caches.open(CACHE)).put(req, resp.clone());
      return resp;
    })());
  }
});

async function staleWhileRevalidate(req) {
  const c = await caches.open(CACHE);
  const hit = await c.match(req);
  const net = fetch(req).then((resp) => { if (resp.ok) c.put(req, resp.clone()); return resp; }).catch(() => null);
  return hit || (await net) || new Response('{"ok":false,"error":"offline"}', { status: 503, headers: { 'Content-Type': 'application/json' } });
}
