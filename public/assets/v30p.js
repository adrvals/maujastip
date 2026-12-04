// v30 — portal customer: "Aplikasi MJI" (pasang ke layar utama), panduan iPhone / Android / browser dalam aplikasi IG-TikTok.
(function () {
  'use strict';
  var skrip = document.currentScript;
  var BASE = skrip ? skrip.src.replace(/assets\/v30p\.js.*$/, '') : '';
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } }
  var ua = navigator.userAgent || '';
  var IOS = /iPhone|iPad|iPod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var ANDROID = /Android/i.test(ua);
  var DALAM_APP = /Instagram|FBAN|FBAV|FB_IAB|TikTok|musical_ly|Bytedance|Line\/|Twitter|Snapchat/i.test(ua);
  function terpasang() { return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true; }
  var tunda = null;   // prompt pemasangan bawaan Android/Chrome

  // service worker: dibutuhkan supaya bisa dipasang & menerima notifikasi
  if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', function () { navigator.serviceWorker.register(BASE + 'sw.js').catch(function () {}); });
  }
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); tunda = e; segarkan(); });
  window.addEventListener('appinstalled', function () { ls('mji-pwa', 'terpasang'); tunda = null; segarkan(); });

  function el(tag, cls, html) { var x = document.createElement(tag); if (cls) x.className = cls; if (html != null) x.innerHTML = html; return x; }

  /** Panduan sesuai perangkat. */
  function panduan() {
    var lb = el('div', 'pwa-latar'); lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true');
    var h = '<div class="pwa-kotak"><button type="button" class="pwa-x" aria-label="Tutup">×</button><div class="pwa-ikon"><img src="' + BASE + 'index.php?r=api/ikon&ukuran=192" alt=""></div>';
    if (DALAM_APP) {
      h += '<h3>Buka di ' + (IOS ? 'Safari' : 'Chrome') + ' dulu ya</h3><p>Kamu sedang membuka website dari dalam aplikasi Instagram / TikTok. Aplikasi MJI hanya bisa dipasang dari browser.</p>'
        + '<ol class="pwa-langkah"><li>Ketuk <b>⋯</b> (titik tiga) di pojok kanan atas</li><li>Pilih <b>Buka di ' + (IOS ? 'Safari' : 'browser / Chrome') + '</b></li></ol>'
        + '<button type="button" class="btn u penuh" data-salin>📋 Salin alamat website</button>';
    } else if (IOS) {
      h += '<h3>Pasang Aplikasi MJI di iPhone</h3><p>Cuma 2 langkah, tanpa App Store:</p>'
        + '<ol class="pwa-langkah"><li>Ketuk tombol <b>Bagikan</b> <span class="pwa-share" aria-hidden="true">⬆️</span> di bawah layar Safari</li><li>Gulir lalu pilih <b>Tambah ke Layar Utama</b> ➕, lalu <b>Tambah</b></li></ol>'
        + '<p class="kecil muted">Setelah terpasang, buka dari ikon <b>MJI</b> lalu nyalakan notifikasi di chat supaya dikabari saat MinJi membalas.</p>';
    } else {
      h += '<h3>Pasang Aplikasi MJI</h3><p>' + (ANDROID ? 'Buka menu <b>⋮</b> di Chrome, lalu pilih <b>Instal aplikasi</b> / <b>Tambahkan ke layar utama</b>.' : 'Klik ikon <b>pasang</b> (⊕) di kolom alamat browser, atau menu ⋮ → <b>Instal MJI</b>.') + '</p>';
    }
    h += '<button type="button" class="pwa-nanti" data-tutup>Tutup</button></div>';
    lb.innerHTML = h; document.body.appendChild(lb);
    var tutup = function () { lb.remove(); };
    lb.addEventListener('click', function (e) {
      if (e.target === lb || e.target.closest('.pwa-x,[data-tutup]')) return tutup();
      if (e.target.closest('[data-salin]')) { try { navigator.clipboard.writeText(location.href).then(function () { e.target.textContent = '✓ Tersalin — tempel di Safari / Chrome'; }); } catch (er) { /* abaikan */ } }
    });
  }

  /** Tombol "Pasang": Android/Chrome langsung muncul prompt bawaan; lainnya panduan. */
  function pasang() {
    if (tunda) { tunda.prompt(); tunda.userChoice.then(function (r) { if (r.outcome === 'accepted') ls('mji-pwa', 'terpasang'); tunda = null; segarkan(); }); return; }
    panduan();
  }
  window.MJIPwa = { pasang: pasang, terpasang: terpasang };

  // ---- banner di halaman invoice (satu banner saja; "Nanti saja" = sembunyi 14 hari)
  function bannerBoleh() {
    if (terpasang()) return false;
    var t = +(ls('mji-pwa-nanti') || 0);
    if (t && Date.now() - t < 14 * 86400000) return false;
    // banner lain sedang tampil (sambutan / email) → jangan menumpuk
    if (document.querySelector('.sambut-baru,.email-banner:not([hidden])')) return false;
    return true;
  }
  function segarkan() {
    document.querySelectorAll('[data-pwa-banner]').forEach(function (b) { b.hidden = !bannerBoleh(); });
    document.querySelectorAll('[data-pwa-kartu]').forEach(function (k) {
      var on = terpasang();
      k.querySelector('[data-pwa-status]').textContent = on ? '✓ Aplikasi MJI sudah terpasang di perangkat ini.' : (DALAM_APP ? 'Buka website ini di Safari / Chrome dulu untuk memasang.' : 'Belum terpasang di perangkat ini.');
      var b = k.querySelector('[data-pwa-pasang]'); if (b) b.hidden = on;
    });
  }
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (t.closest('[data-pwa-pasang]')) { e.preventDefault(); pasang(); return; }
    var n = t.closest('[data-pwa-nanti]');
    if (n) { ls('mji-pwa-nanti', String(Date.now())); var b = n.closest('[data-pwa-banner]'); if (b) b.hidden = true; }
  });
  document.addEventListener('DOMContentLoaded', segarkan);
  if (document.readyState !== 'loading') segarkan();

  // ---- ajakan setelah chat pertama: "Mau tahu langsung kalau MinJi membalas?"
  window.MJIPwa.setelahChat = function (obr) {
    if (ls('mji-pwa-chat')) return;
    var pushOk = window.MJIPush && window.MJIPush.aktif && window.MJIPush.aktif();
    if (terpasang() && pushOk) return;
    ls('mji-pwa-chat', '1');
    var nama = (document.querySelector('.cw-kepala [data-judul]') || {}).textContent || 'MinJi';
    var d = el('div', 'pwa-ajak', '<b>Mau tahu langsung kalau ' + nama + ' membalas? 🔔</b>'
      + '<span>' + (IOS && !terpasang() ? 'Di iPhone, pasang dulu Aplikasi MJI lalu nyalakan notifikasi.' : 'Pasang Aplikasi MJI / nyalakan notifikasi — kamu dikabari walau website ditutup.') + '</span>'
      + '<div class="pwa-ajak-tombol">' + (!terpasang() ? '<button type="button" class="btn u k" data-a="pasang">📲 Pasang aplikasi</button>' : '')
      + (!pushOk && !(IOS && !terpasang()) ? '<button type="button" class="btn p k" data-a="notif">🔔 Nyalakan notifikasi</button>' : '')
      + '<button type="button" class="pwa-nanti" data-a="tutup">Nanti</button></div>');
    // tampil DI DALAM jendela chat (di atas kolom tulis), tidak menutupi percakapan
    var tulis = obr && obr.tulis;
    if (tulis && tulis.parentNode) { d.className = 'pwa-ajak dalam'; tulis.parentNode.insertBefore(d, tulis); }
    else document.body.appendChild(d);
    d.addEventListener('click', function (e) {
      var a = e.target.closest('[data-a]'); if (!a) return;
      var k = a.getAttribute('data-a');
      if (k === 'pasang') pasang();
      if (k === 'notif' && window.MJIPush) window.MJIPush.nyalakan();
      d.remove();
    });
    setTimeout(function () { if (d.parentNode) d.remove(); }, 20000);
  };
})();
