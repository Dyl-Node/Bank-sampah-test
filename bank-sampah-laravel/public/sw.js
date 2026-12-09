// Simpan shell aplikasi agar halaman tetap dapat dibuka tanpa koneksi.
const C = 'bs-v10', LOKAL = ['./','manifest.json','assets/css/app.css','assets/js/router.js','assets/js/data.js','assets/js/app.js','assets/js/pages.js','assets/icon.svg','vendor/fonts.css','vendor/bootstrap.min.css','vendor/bootstrap.bundle.min.js','vendor/chart.umd.js','vendor/qrcode.js','vendor/jsQR.js','vendor/bootstrap-icons/bootstrap-icons.min.css','vendor/bootstrap-icons/fonts/bootstrap-icons.woff2'];
self.addEventListener('install', e => { e.waitUntil(caches.open(C).then(c => c.addAll(LOKAL)).then(() => self.skipWaiting())); });
self.addEventListener('activate', e => { e.waitUntil(caches.keys().then(k => Promise.all(k.filter(x => x !== C).map(x => caches.delete(x)))).then(() => clients.claim())); });
self.addEventListener('fetch', e => {
  if (e.request.method !== 'GET' || new URL(e.request.url).pathname.includes('/api/')) return;
  e.respondWith(fetch(e.request).then(r => { if (r.ok || r.type === 'opaque') { const k = r.clone(); caches.open(C).then(c => c.put(e.request, k)); } return r; })
    .catch(() => caches.match(e.request, { ignoreSearch: true })));
});
