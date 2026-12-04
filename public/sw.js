// v30 — service worker "Aplikasi MJI": notifikasi browser (Web Push) + halaman offline sederhana.
// Tidak menyimpan halaman/data (tidak ada cache isi), jadi data selalu terbaru dari server.
var OFFLINE = '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title>'
  + '<body style="font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:90vh;margin:0;background:#F7F6FD;color:#1E2150;text-align:center;padding:20px">'
  + '<div><div style="font-size:48px">📶</div><h2 style="margin:8px 0">Sinyal sedang putus</h2><p style="color:#6B6F8F">Cek koneksi internetmu, lalu coba lagi.</p>'
  + '<button onclick="location.reload()" style="border:0;background:#5B5BD6;color:#fff;font-weight:800;border-radius:14px;padding:14px 22px;font-size:16px">Coba lagi</button></div></body>';

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

// hanya navigasi halaman: bila jaringan gagal, tampilkan halaman offline (bukan layar kosong)
self.addEventListener('fetch', function (e) {
  if (e.request.mode !== 'navigate' || e.request.method !== 'GET') return;
  e.respondWith(fetch(e.request).catch(function () { return new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }); }));
});

self.addEventListener('push', function (e) {
  var d = {};
  try { d = e.data ? e.data.json() : {}; } catch (er) { d = { title: 'Pesan baru', body: e.data ? e.data.text() : '' }; }
  var judul = d.title || 'Pesan baru';
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    // halaman sedang dibuka & terlihat → tidak perlu notifikasi (pesan sudah muncul di layar)
    for (var i = 0; i < list.length; i++) if (list[i].visibilityState === 'visible' && list[i].focused) return null;
    return self.registration.showNotification(judul, {
      body: d.body || '', tag: d.tag || 'chat', renotify: true, data: { url: d.url || './' },
      icon: 'index.php?r=api/ikon&ukuran=192', badge: 'assets/maskot/favicon.png'
    });
  }));
});
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var tujuan = new URL((e.notification.data && e.notification.data.url) || './', self.registration.scope).href;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      var c = list[i];
      if (c.url.split('#')[0] === tujuan.split('#')[0] && 'focus' in c) return c.focus();
    }
    return self.clients.openWindow ? self.clients.openWindow(tujuan) : null;
  }));
});
