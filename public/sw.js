// Service worker de Picsou : seulement une liste fermée de fichiers statiques versionnés. Jamais une page ni une donnée.
const CACHE = 'picsou-v0.12.0';
const STATIC = ['/app.css?v=0.12.0', '/app.js?v=0.12.0', '/icon-192.png', '/embleme.png', '/vendor/echarts-6.1.0.min.js',
  '/polices/archivo-latin.woff2', '/polices/inter-400.woff2', '/polices/inter-500.woff2', '/polices/inter-600.woff2', '/polices/inter-700.woff2', '/polices/space-grotesk-500.woff2', '/polices/space-grotesk-700.woff2'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || !STATIC.includes(u.pathname + u.search)) return;
  e.respondWith(caches.match(e.request).then((r) => r || fetch(e.request)));
});
