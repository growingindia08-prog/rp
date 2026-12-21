/* ============================================================
   RP Master CRM — Service Worker
   ------------------------------------------------------------
   • Sirf app-shell (CSS / JS / icons / offline page) cache hota hai
   • Authenticated HTML, CSV/XLSX export — KABHI cache nahi
   • Internet band ho to navigation par offline.php dikhta hai
   ============================================================ */
const VERSION = 'rp-crm-v8';
const SCOPE = self.registration ? self.registration.scope : '/';
// NOTE: CSS/JS yahan precache NAHI karte — unka URL ?v=<content hash> ke saath hota hai.
// Bare URL precache karne se deploy ke baad bhi purani file cache se aa jati thi.
// CSS/JS runtime par (neeche fetch handler) apne versioned URL se cache hote hain.
const SHELL = [
  'assets/img/brand.svg',
  'assets/img/favicon.svg',
  'assets/img/icons/icon-192.png',
  'assets/img/icons/icon-512.png',
  'offline.php'
].map((p) => new URL(p, SCOPE).href);

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(VERSION)
      .then((cache) => Promise.allSettled(SHELL.map((u) => cache.add(new Request(u, { cache: 'reload' })))))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Page navigation: network-first, offline par shell page
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() => caches.match(new URL('offline.php', SCOPE).href).then((hit) => hit || Response.error()))
    );
    return;
  }

  // Data / PHP endpoints: kabhi cache nahi (fresh data + no leak)
  if (/\.php$/i.test(url.pathname)) return;

  // Static assets: cache-first (fast paint) + background refresh
  // NOTE: ignoreSearch JAROORI nahi hai — ?v= content hash hai, isliye nayi file
  // ka URL naya hota hai. Pehle ignoreSearch:true ki wajah se deploy ke baad bhi
  // purani CSS/JS cache se aa jati thi (live par layout toota dikhta tha).
  if (/\.(css|js|png|svg|jpg|jpeg|webp|ico|woff2?|ttf)$/i.test(url.pathname)) {
    event.respondWith(
      caches.match(req).then((hit) => {
        const network = fetch(req).then((res) => {
          if (res && res.ok) {
            const copy = res.clone();
            caches.open(VERSION).then((c) => c.put(req, copy)).catch(() => {});
          }
          return res;
        }).catch(() => hit);
        return hit || network;
      })
    );
  }
});

/* Page (app.js) se "purge" message — deploy ke baad purana cache turant saaf */
self.addEventListener('message', (event) => {
  const data = event.data || {};
  if (data.type !== 'purge') return;
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.map((k) => caches.delete(k))))
      .then(() => {
        if (event.source && event.source.postMessage) event.source.postMessage({ type: 'purged' });
      })
  );
});
