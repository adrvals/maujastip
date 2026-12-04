// v30 — "Hello MinJi": chat dua arah gaya Messenger untuk portal customer & panel admin. Tanpa pustaka luar.
// Konfigurasi dibaca dari <div id="chat-akar" data-k='{...}'> yang dicetak server.
(function () {
  'use strict';
  var akar = document.getElementById('chat-akar');
  if (!akar || akar.getAttribute('data-siap')) return;
  akar.setAttribute('data-siap', '1');
  var K;
  try { K = JSON.parse(akar.getAttribute('data-k') || '{}'); } catch (e) { return; }
  var ADMIN = K.mode === 'admin';
  var PENUH = K.layout === 'penuh';
  var EMOJI = ['👍', '❤️', '😂', '😮', '😢', '🙏'];
  var MJ = K.minji || { nama: 'MinJi', foto: '' };

  // ------------------------------------------------------------------ alat bantu
  function el(tag, cls, isi) { var x = document.createElement(tag); if (cls) x.className = cls; if (isi != null) x.innerHTML = isi; return x; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function tautan(s) {
    return esc(s).replace(/(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g, function (u) { return '<a href="' + u + '" target="_blank" rel="noopener noreferrer nofollow">' + u + '</a>'; });
  }
  function inisial(n) { n = String(n || '?').replace(/^@/, '').trim(); return (n.charAt(0) || '?').toUpperCase(); }
  function ss(k, v) { try { if (v === undefined) return sessionStorage.getItem(k); if (v === null) sessionStorage.removeItem(k); else sessionStorage.setItem(k, v); } catch (e) { return null; } }
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } }
  function idKlien() { return 'k' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10); }
  function HP() { return window.matchMedia('(max-width:640px)').matches; }
  function MOUSE() { return window.matchMedia('(hover:hover) and (pointer:fine)').matches; }
  function getar(n) { try { if (navigator.vibrate) navigator.vibrate(n || 12); } catch (e) { /* abaikan */ } }
  // foto MinJi; bila gambar gagal dimuat, kembali ke huruf awal (tidak ada lingkaran kosong)
  function avaMinji(bot) { return (MJ.foto ? '<img src="' + esc(MJ.foto) + '" alt="" onerror="this.replaceWith(document.createTextNode(\'' + esc(inisial(MJ.nama)) + '\'))">' : esc(inisial(MJ.nama))) + (bot ? '<i class="cw-robot" aria-hidden="true">🤖</i>' : ''); }
  var IKON = {
    chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-12.2 7.5L3 21l2-5.6A8.4 8.4 0 1 1 21 11.5z"/></svg>',
    kecil: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 12h12"/></svg>',
    x: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    kirim: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3.4 20.4l17.5-7.5a1 1 0 0 0 0-1.8L3.4 3.6a1 1 0 0 0-1.4 1.2L4.5 12l-2.5 7.2a1 1 0 0 0 1.4 1.2z"/></svg>',
    plus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>',
    lonceng: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>',
    kembali: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>',
    titik: '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>',
    balas: '↩', senyum: '☺'
  };

  /** Notifikasi kecil. Opsional tombol "↶ Batalkan" (dipakai untuk aksi yang bisa dibatalkan). */
  function toast(t, opsi) {
    opsi = opsi || {};
    var d = el('div', 'cw-toast' + (opsi.jenis ? ' ' + opsi.jenis : ''));
    d.setAttribute('role', 'status');
    d.appendChild(document.createTextNode(t));
    if (opsi.batal) {
      var b = el('button', 'cw-toast-batal', '↶ Batalkan'); b.type = 'button';
      b.addEventListener('click', function () { d.remove(); opsi.batal(); });
      d.appendChild(b);
    }
    document.body.appendChild(d);
    setTimeout(function () { d.remove(); }, opsi.batal ? 6000 : 3400);
  }

  /** Panggil server. Jawaban selalu JSON; sesi habis / halaman login dikenali dan dilaporkan. */
  function api(nama, param, body, sinyal) {
    var u = K.api[nama];
    if (!u) return Promise.reject(new Error('Fitur belum tersedia.'));
    var q = [];
    param = param || {};
    if (!ADMIN) param.cid = K.cid;
    Object.keys(param).forEach(function (k) { if (param[k] !== undefined && param[k] !== null) q.push(encodeURIComponent(k) + '=' + encodeURIComponent(param[k])); });
    if (q.length) u += (u.indexOf('?') >= 0 ? '&' : '?') + q.join('&');
    var opsi = { credentials: 'same-origin', headers: { 'X-Requested-With': 'chat' } };
    if (sinyal) opsi.signal = sinyal;
    if (body) {
      if (!(body instanceof FormData)) { var f = new FormData(); Object.keys(body).forEach(function (k) { if (Array.isArray(body[k])) body[k].forEach(function (v) { f.append(k + '[]', v); }); else if (body[k] !== undefined && body[k] !== null) f.append(k, body[k]); }); body = f; }
      body.append('_csrf', K.csrf);
      if (!ADMIN) body.append('cid', K.cid);
      opsi.method = 'POST'; opsi.body = body;
    }
    return fetch(u, opsi).then(function (r) {
      var jenis = r.headers.get('Content-Type') || '';
      if (jenis.indexOf('application/json') < 0) {
        var e = new Error(r.status === 419 ? 'Sesi kedaluwarsa. Muat ulang halaman ya.' : (r.redirected || r.status === 401 ? 'Sesi berakhir. Muat ulang halaman ya.' : 'Koneksi bermasalah (' + r.status + ').'));
        e.sesi = r.status === 419 || r.redirected; throw e;
      }
      return r.json().then(function (j) {
        if (r.status === 401) { var e2 = new Error(j.pesan || 'Sesi berakhir.'); e2.sesi = true; throw e2; }
        if (!j.ok) { var e3 = new Error(j.pesan || 'Gagal.'); e3.data = j; throw e3; }
        return j;
      });
    });
  }

  /** Kirim formulir biasa (pindah halaman), mis. "Beli" Ready Stock. */
  function kirimForm(url, data) {
    var f = el('form'); f.method = 'post'; f.action = url; f.style.display = 'none';
    data._csrf = K.csrf;
    Object.keys(data).forEach(function (k) { var i = el('input'); i.type = 'hidden'; i.name = k; i.value = data[k]; f.appendChild(i); });
    document.body.appendChild(f); f.submit();
  }

  function salin(t) {
    try { navigator.clipboard.writeText(t).then(function () { toast('Disalin: ' + t); }, function () { toast('Tidak bisa menyalin otomatis.'); }); }
    catch (e) { toast('Tidak bisa menyalin otomatis.'); }
  }

  // ------------------------------------------------------------------ suara & judul tab (v40: bunyi notifikasi aktif di Customer & Admin)
  var judulAsli = document.title, kedip = null, audioCtx = null, terakhirBunyi = 0;
  function suaraMati() { return ls('cw-suara-mati') === '1'; }
  function bukaKunciAudio() {
    try {
      var Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      if (!audioCtx) audioCtx = new Ctx();
      if (audioCtx.state === 'suspended') audioCtx.resume();
    } catch (e) {}
  }
  ['click', 'touchstart', 'keydown'].forEach(function (ev) {
    document.addEventListener(ev, bukaKunciAudio, { once: false, passive: true });
  });
  function bunyi(paksa) {
    if (!paksa && suaraMati()) return;
    var skrg = Date.now();
    if (!paksa && skrg - terakhirBunyi < 900) return;
    terakhirBunyi = skrg;
    try {
      var Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      audioCtx = audioCtx || new Ctx();
      if (audioCtx.state === 'suspended') audioCtx.resume();
      var t0 = audioCtx.currentTime;
      // Nada ganda khas Messenger (ding-dong jernih & sopan)
      var o1 = audioCtx.createOscillator(), g1 = audioCtx.createGain();
      o1.type = 'sine';
      o1.frequency.setValueAtTime(784, t0);          // G5
      o1.frequency.setValueAtTime(1046.5, t0 + 0.11); // C6
      g1.gain.setValueAtTime(0.0001, t0);
      g1.gain.exponentialRampToValueAtTime(0.24, t0 + 0.02);
      g1.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.38);
      o1.connect(g1); g1.connect(audioCtx.destination);
      o1.start(t0); o1.stop(t0 + 0.40);
    } catch (e) { /* browser menolak suara sebelum ada interaksi */ }
  }
  function perbaruiTombolSuara() {
    var mati = suaraMati();
    document.querySelectorAll('[data-cw-suara]').forEach(function (b) {
      b.textContent = mati ? '🔕' : '🔔';
      b.title = mati ? 'Suara notifikasi chat mati (klik untuk nyalakan)' : 'Suara notifikasi chat aktif (klik untuk bisukan)';
      b.setAttribute('aria-label', b.title);
    });
  }
  document.addEventListener('click', function (e) {
    var bs = e.target.closest && e.target.closest('[data-cw-suara]');
    if (!bs) return;
    e.preventDefault();
    var baruMati = !suaraMati();
    ls('cw-suara-mati', baruMati ? '1' : null);
    perbaruiTombolSuara();
    if (!baruMati) { bunyi(true); toast('🔔 Suara notifikasi chat dinyalakan'); }
    else { toast('🔕 Suara notifikasi chat dibisukan'); }
  });
  function judulBaru(n) {
    clearInterval(kedip); kedip = null; document.title = judulAsli;
    if (!n) return;
    var on = false;
    kedip = setInterval(function () { on = !on; document.title = on ? '(' + n + ') Pesan baru' : judulAsli; }, 1200);
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden && !ADMIN && panelTerbuka()) judulBaru(0); });

  // ------------------------------------------------------------------ notifikasi browser (Web Push)
  var push = {
    bisa: function () { return !!(K.vapid && K.sw && window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window); },
    aktif: function () { return ls('cw-push-' + (ADMIN ? 'a' : K.cid)) === '1' && window.Notification && Notification.permission === 'granted'; },
    nyalakan: function () {
      if (!push.bisa()) {
        toast(window.isSecureContext ? 'Browser ini belum mendukung notifikasi. Di iPhone, pasang dulu Aplikasi MJI ke layar utama.' : 'Notifikasi butuh website HTTPS (gembok). Minta admin mengaktifkan SSL.');
        return Promise.resolve(false);
      }
      return Notification.requestPermission().then(function (izin) {
        if (izin !== 'granted') { toast('Izin notifikasi ditolak di browser.'); return false; }
        return navigator.serviceWorker.register(K.sw).then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
          var kunci = K.vapid.replace(/-/g, '+').replace(/_/g, '/'); while (kunci.length % 4) kunci += '=';
          var raw = atob(kunci), arr = new Uint8Array(raw.length);
          for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
          return reg.pushManager.getSubscription().then(function (s) { return s || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: arr }); });
        }).then(function (sub) {
          return api('push', null, { sub: JSON.stringify(sub) }).then(function () {
            ls('cw-push-' + (ADMIN ? 'a' : K.cid), '1'); toast('Notifikasi aktif ✓ Kamu akan dikabari walaupun website ditutup.'); return true;
          });
        });
      }).catch(function (e) { toast('Notifikasi belum bisa diaktifkan: ' + (e && e.message ? e.message : 'coba lagi')); return false; });
    }
  };
  window.MJIPush = push;

  // ------------------------------------------------------------------ lihat foto besar
  function lihatFoto(src) {
    var d = el('div', 'cw-lihat cw'); d.innerHTML = '<img alt="Foto"><button type="button" aria-label="Tutup">×</button>';
    d.querySelector('img').src = src;
    d.addEventListener('click', function () { d.remove(); });
    document.addEventListener('keydown', function f(e) { if (e.key === 'Escape') { d.remove(); document.removeEventListener('keydown', f); } });
    document.body.appendChild(d);
  }

  // ------------------------------------------------------------------ lembar (HP: dari bawah) / menu tarik-turun (laptop)
  /** Buka lembar di dalam wadah. isiFn(isi, tutup) mengisi kontennya. Mengembalikan fungsi tutup. */
  function lembar(wadah, isiFn, opsi) {
    opsi = opsi || {};
    var lb = el('div', 'cw-lembar' + (opsi.menu && !HP() && MOUSE() ? ' cw-menu-atas' : '')), isi = el('div', 'cw-lembar-isi');
    isi.setAttribute('role', 'dialog');
    lb.appendChild(isi); wadah.appendChild(lb);
    var tutup = function () { lb.remove(); document.removeEventListener('keydown', esc1); if (opsi.tutup) opsi.tutup(); };
    var esc1 = function (e) { if (e.key === 'Escape') { e.stopPropagation(); tutup(); } };
    document.addEventListener('keydown', esc1);
    lb.addEventListener('click', function (e) { if (e.target === lb) tutup(); });
    isiFn(isi, tutup);
    var fokus = isi.querySelector('[autofocus]'); if (fokus && MOUSE()) setTimeout(function () { fokus.focus(); }, 30);
    return tutup;
  }

  function rp(n) { return 'Rp ' + Number(n || 0).toLocaleString('id-ID'); }
  function angka(s) { return Number(String(s || '').replace(/[^\d]/g, '')) || 0; }

  // ================================================================== OBROLAN (satu percakapan)
  function Obrolan(wadah, opsi) {
    var self = this;
    this.opsi = opsi || {};
    this.tid = 0; this.versi = -1; this.pesan = []; this.akhir = 0; this.adaLama = false;
    this.bacaLawan = 0; this.ketik = null; this.ketikAdmin = null; this.balas = null; this.foto = null; this.tandaBaca = 0; this.kirimKetik = 0;
    this.ditanya = []; this.keadaan = {};
    this.root = wadah;
    wadah.innerHTML = '';
    // kepala
    this.kepala = el('div', 'cw-kepala');
    var tampilBellDiKepala = !(ADMIN && this.opsi.kembali);
    this.kepala.innerHTML = '<span class="cw-pegangan" aria-hidden="true"></span>'
      + (this.opsi.kembali ? '<button type="button" class="cw-ikonbtn cw-kembali-daftar" data-kembali aria-label="Kembali ke daftar">' + IKON.kembali + '</button>' : '')
      + '<span class="cw-ava" data-ava></span><span class="cw-nama"><b data-judul></b><small data-sub></small></span>'
      + '<span class="cw-kepala-alat" data-alat></span>'
      + (tampilBellDiKepala ? '<button type="button" class="cw-ikonbtn" data-cw-suara title="Suara notifikasi chat">' + (suaraMati() ? '🔕' : '🔔') + '</button>' : '')
      + '<button type="button" class="cw-ikonbtn" data-lonceng title="Nyalakan notifikasi" aria-label="Nyalakan notifikasi" hidden style="display:none">' + IKON.lonceng + '</button>'
      + (this.opsi.kecil ? '<button type="button" class="cw-ikonbtn cw-hanya-laptop" data-kecil title="Kecilkan" aria-label="Kecilkan chat">' + IKON.kecil + '</button>' : '')
      + (this.opsi.tutup ? '<button type="button" class="cw-ikonbtn" data-tutup title="Tutup" aria-label="Tutup chat">' + IKON.x + '</button>' : '');
    wadah.appendChild(this.kepala);
    this.pita = el('div', 'cw-pita'); this.pita.hidden = true; wadah.appendChild(this.pita);
    this.isi = el('div', 'cw-isi'); this.isi.setAttribute('role', 'log'); this.isi.setAttribute('aria-live', 'polite'); wadah.appendChild(this.isi);
    // penulis
    this.tulis = el('div', 'cw-tulis');
    this.tulis.innerHTML = '<div class="cw-ketik-admin" data-ketikadmin hidden></div><div class="cw-chip-baris" data-chips></div>'
      + '<div class="cw-balas-bar" data-balasbar hidden><span></span><button type="button" class="cw-x" aria-label="Batal membalas">×</button></div>'
      + '<div class="cw-foto-bar" data-fotobar hidden><img alt=""><span>Foto siap dikirim — tambahkan keterangan bila perlu</span><button type="button" class="cw-x" aria-label="Batal kirim foto">×</button></div>'
      + '<div class="cw-baris-tulis"><button type="button" class="cw-plus" data-plus aria-label="Menu: foto, tanya pesanan, dan lainnya" aria-haspopup="true">' + IKON.plus + '</button>'
      + '<textarea rows="1" maxlength="2000" placeholder="Tulis pesan…" aria-label="Tulis pesan" enterkeyhint="' + (MOUSE() ? 'send' : 'enter') + '"></textarea>'
      + '<button type="button" class="cw-kirim" data-kirim aria-label="Kirim" disabled>' + IKON.kirim + '</button></div>'
      + '<input type="file" accept="image/*" hidden data-file>';
    wadah.appendChild(this.tulis);
    this.ta = this.tulis.querySelector('textarea');
    this.btnKirim = this.tulis.querySelector('[data-kirim]');
    this.inFile = this.tulis.querySelector('[data-file]');
    this.chips = this.tulis.querySelector('[data-chips]');

    // peristiwa penulis
    this.ta.addEventListener('input', function () {
      self.ukurTa(); self.segarTombol();
      if (self.opsi.drafKunci) ss(self.opsi.drafKunci, self.ta.value || null);
      var now = Date.now();
      if (self.ta.value.trim() && now - self.kirimKetik > 3000 && self.siapKirim()) { self.kirimKetik = now; api('ketik', self.param(), {}).catch(function () {}); }
    });
    this.ta.addEventListener('keydown', function (e) {
      // laptop: Enter = kirim (Shift+Enter = baris baru); HP: Enter = baris baru, kirim lewat tombol
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && MOUSE() && !HP()) { e.preventDefault(); self.kirim(); }
    });
    this.btnKirim.addEventListener('click', function () { self.kirim(); });
    this.tulis.querySelector('[data-plus]').addEventListener('click', function () { self.opsi.menu && self.opsi.menu(self); });
    this.inFile.addEventListener('change', function () {
      var f = self.inFile.files && self.inFile.files[0];
      self.inFile.value = '';
      if (!f) return;
      if (!/^image\//.test(f.type)) { toast('Pilih file gambar ya.'); return; }
      if (f.size > 12 * 1048576) { toast('Foto terlalu besar (maks. 12 MB).'); return; }
      self.foto = f;
      var bar = self.tulis.querySelector('[data-fotobar]');
      bar.querySelector('img').src = URL.createObjectURL(f); bar.hidden = false; self.segarTombol(); self.ta.focus();
    });
    this.tulis.querySelector('[data-fotobar] .cw-x').addEventListener('click', function () { self.foto = null; self.tulis.querySelector('[data-fotobar]').hidden = true; self.segarTombol(); });
    this.tulis.querySelector('[data-balasbar] .cw-x').addEventListener('click', function () { self.aturBalas(null); });
    var lonceng = this.kepala.querySelector('[data-lonceng]');
    if (push.bisa() && !push.aktif()) { lonceng.hidden = false; lonceng.addEventListener('click', function () { push.nyalakan().then(function (ok) { if (ok) lonceng.hidden = true; }); }); }

    // aksi pesan & kartu
    this.isi.addEventListener('click', function (e) {
      var t = e.target;
      if (t.closest('[data-lama]')) { self.muatLama(); return; }
      var img = t.closest('img[data-besar]'); if (img) { lihatFoto(img.getAttribute('data-besar')); return; }
      var ka = t.closest('[data-k-aksi]'); if (ka) { e.preventDefault(); self.aksiKartu(ka); return; }
      var b = t.closest('[data-aksi]'); if (b) { self.aksi(b.getAttribute('data-aksi'), +b.closest('[data-id]').getAttribute('data-id'), b); return; }
      var ul = t.closest('[data-ulang]'); if (ul) { self.kirimUlang(ul.getAttribute('data-ulang')); return; }
      var kut = t.closest('[data-ke]'); if (kut) { self.lompatKe(+kut.getAttribute('data-ke')); return; }
      var tq = t.closest('[data-tanya]'); if (tq && ADMIN) { api('tanya', null, { id: tq.getAttribute('data-tanya'), selesai: tq.getAttribute('data-selesai') }).then(function () { self.opsi.segarkan && self.opsi.segarkan(); }).catch(function (er) { toast(er.message); }); }
    });
    this.pasangSentuh();
    this.diBawah = true;
    this.abaikanScrollSampai = 0;
    this.isi.addEventListener('scroll', function () {
      if (Date.now() < (self.abaikanScrollSampai || 0)) return;
      self.diBawah = self.dekatBawah();
      if (self.isi.scrollTop < 35 && !self.diBawah && self.adaLama && !self.memuatLama && self.isi.scrollHeight > self.isi.clientHeight + 120) {
        self.muatLama();
      }
    }, { passive: true });
    this.isi.addEventListener('load', function () {
      if (self.diBawah) {
        self.abaikanScrollSampai = Date.now() + 450;
        self.isi.scrollTop = self.isi.scrollHeight + 9999;
      }
    }, true);
    if (window.ResizeObserver) {
      try {
        this._ro = new ResizeObserver(function () {
          if (self.diBawah) {
            self.abaikanScrollSampai = Date.now() + 350;
            self.isi.scrollTop = self.isi.scrollHeight + 9999;
          }
        });
        this._ro.observe(this.isi);
      } catch (e) {}
    }
    this.ta.addEventListener('focus', function () {
      if (self.diBawah || self.dekatBawah()) {
        setTimeout(function () { self.keBawah(); }, 120);
      }
    });
  }

  /** HP: tekan lama = menu aksi; geser ke kanan = balas (seperti WhatsApp, tidak terlalu sensitif). */
  Obrolan.prototype.pasangSentuh = function () {
    var self = this, tekanLama = null, mulai = null, baris = null, geser = 0, sudahGetar = false;
    var AMBANG = 72;
    function reset() {
      if (tekanLama) { clearTimeout(tekanLama); tekanLama = null; }
      if (baris) { baris.style.transform = ''; baris.classList.remove('cw-digeser'); }
      baris = null; mulai = null; geser = 0; sudahGetar = false;
    }
    this.isi.addEventListener('touchstart', function (e) {
      if (e.touches.length !== 1) return;
      var g = e.target.closest('.cw-gel,.cw-kartu,.cw-pengumuman'); if (!g) return;
      var br = g.closest('[data-id]'); if (!br || +br.getAttribute('data-id') < 1) return;
      baris = br; mulai = { x: e.touches[0].clientX, y: e.touches[0].clientY, arah: '' };
      if (e.target.closest('a,button')) return;
      tekanLama = setTimeout(function () { tekanLama = null; getar(12); var id = +br.getAttribute('data-id'); reset(); self.lembarAksi(id); }, 480);
    }, { passive: true });
    this.isi.addEventListener('touchmove', function (e) {
      if (!mulai || !baris) return;
      var dx = e.touches[0].clientX - mulai.x, dy = e.touches[0].clientY - mulai.y;
      if (tekanLama && (Math.abs(dx) > 8 || Math.abs(dy) > 8)) { clearTimeout(tekanLama); tekanLama = null; }
      if (!mulai.arah) { if (Math.abs(dx) < 14 && Math.abs(dy) < 14) return; mulai.arah = (dx > 0 && Math.abs(dx) > Math.abs(dy) * 1.6) ? 'kanan' : 'lain'; }
      if (mulai.arah !== 'kanan') return;
      geser = Math.max(0, Math.min(dx, 110));
      baris.style.transform = 'translateX(' + (geser * 0.7) + 'px)'; baris.classList.add('cw-digeser');
      if (geser >= AMBANG && !sudahGetar) { sudahGetar = true; getar(10); }
    }, { passive: true });
    var selesai = function () {
      if (baris && mulai && mulai.arah === 'kanan' && geser >= AMBANG) { var m = self.cari(+baris.getAttribute('data-id')); if (m && !m.dihapus) self.aturBalas(m); }
      reset();
    };
    this.isi.addEventListener('touchend', selesai, { passive: true });
    this.isi.addEventListener('touchcancel', reset, { passive: true });
  };

  Obrolan.prototype.param = function () { return ADMIN ? { t: this.tid } : {}; };
  Obrolan.prototype.siapKirim = function () { return ADMIN ? this.tid > 0 : true; };
  Obrolan.prototype.ukurTa = function () {
    var tetapBawah = this.diBawah || this.dekatBawah();
    this.ta.style.height = 'auto';
    this.ta.style.height = Math.min(120, this.ta.scrollHeight) + 'px';
    if (tetapBawah) this.keBawah();
  };
  Obrolan.prototype.segarTombol = function () { this.btnKirim.disabled = !(this.ta.value.trim() || this.foto); };
  Obrolan.prototype.dekatBawah = function () { return this.isi.scrollHeight - this.isi.scrollTop - this.isi.clientHeight < 130; };
  Obrolan.prototype.keBawah = function () {
    var s = this;
    s.diBawah = true;
    s.abaikanScrollSampai = Date.now() + 750;
    s.isi.scrollTop = s.isi.scrollHeight + 9999;
    requestAnimationFrame(function () {
      s.isi.scrollTop = s.isi.scrollHeight + 9999;
      setTimeout(function () {
        if (s.diBawah) s.isi.scrollTop = s.isi.scrollHeight + 9999;
      }, 90);
      setTimeout(function () {
        if (s.diBawah) s.isi.scrollTop = s.isi.scrollHeight + 9999;
      }, 260);
    });
  };
  Obrolan.prototype.pilihFoto = function () { this.inFile.click(); };

  Obrolan.prototype.aturKepala = function (judul, sub, online, avaHtml) {
    this.kepala.querySelector('[data-judul]').textContent = judul;
    this.kepala.querySelector('[data-sub]').textContent = sub || '';
    this.kepala.querySelector('[data-ava]').innerHTML = (avaHtml || esc(inisial(judul))) + (online === null || online === undefined ? '' : '<i class="cw-on' + (online ? '' : ' off') + '"></i>');
  };

  Obrolan.prototype.aturBalas = function (m) {
    this.balas = m;
    var bar = this.tulis.querySelector('[data-balasbar]');
    if (!m) { bar.hidden = true; return; }
    var siapa = m.dari === 'admin' ? (ADMIN ? (m.bot ? '🤖 Balasan otomatis' : m.nama) : m.nama) : (ADMIN ? m.nama : 'pesanmu');
    bar.querySelector('span').innerHTML = '↩ Membalas <b>' + esc(siapa) + '</b>: ' + esc(this.ringkasPesan(m));
    bar.hidden = false;
    if (MOUSE()) this.ta.focus();
  };

  Obrolan.prototype.ringkasPesan = function (m) {
    if (m.dihapus) return 'Pesan ditarik';
    if (m.isi) return m.isi;
    if (m.foto) return '📷 Foto';
    if (m.jenis === 'tanya') return '📦 Pertanyaan pesanan';
    if (m.meta && m.meta.kartu) return labelKartu(m.meta);
    return 'Pesan';
  };

  /** Isi ulang semua pesan (dipakai saat buka / ganti percakapan). */
  Obrolan.prototype.setel = function (j) {
    this.pesan = (j.pesan || []).slice();
    this.akhir = this.pesan.length ? this.pesan[this.pesan.length - 1].id : 0;
    this.adaLama = !!j.adaLama;
    this.diBawah = true;
    this.abaikanScrollSampai = Date.now() + 900;
    this.terapkanKeadaan(j.thread || {});
    if (j.ditanya) this.ditanya = j.ditanya;
    this.render(true);
  };

  Obrolan.prototype.terapkanKeadaan = function (t) {
    if (t.versi !== undefined) this.versi = t.versi;
    if (t.baca_lawan !== undefined) this.bacaLawan = t.baca_lawan;
    this.ketik = t.ketik || null;
    this.keadaan = t;
    var ka = this.tulis.querySelector('[data-ketikadmin]');
    if (ADMIN) { ka.hidden = !t.ketik_admin; if (t.ketik_admin) ka.textContent = '✍️ ' + t.ketik_admin + ' sedang mengetik balasan…'; }
    if (this.opsi.keadaan) this.opsi.keadaan(t);
  };

  /** Gabungkan hasil "ada yang baru?". @return jumlah pesan baru dari lawan bicara */
  Obrolan.prototype.gabung = function (j) {
    var baru = 0, self = this, bawah = this.dekatBawah();
    (j.pesan || []).forEach(function (m) {
      var ada = -1;
      for (var i = self.pesan.length - 1; i >= 0; i--) { var p = self.pesan[i]; if (p.id === m.id || (m.klien_id && p.klien_id === m.klien_id)) { ada = i; break; } }
      if (ada >= 0) { if (self.pesan[ada].foto_lokal) m.foto_lokal = self.pesan[ada].foto_lokal; self.pesan[ada] = m; }
      else { self.pesan.push(m); if (m.dari !== (ADMIN ? 'admin' : 'cust') || (ADMIN && m.bot)) baru++; }
      if (m.id > self.akhir) self.akhir = m.id;
    });
    if (j.reaksi) this.pesan.forEach(function (p) { var r = j.reaksi[p.id]; if (r) { p.r_c = r[0]; p.r_a = r[1]; if (r[2]) { p.dihapus = true; p.isi = ''; p.foto = ''; } } });
    if (j.tanya) this.pesan.forEach(function (p) { if (p.jenis === 'tanya' && p.meta) j.tanya.forEach(function (q) { if (+q.message_id === p.id) { p.meta.tanya = p.meta.tanya || {}; p.meta.tanya.status = q.status; p.meta.tanya.oleh = q.selesai_by; } }); });
    if (j.kartu) this.pesan.forEach(function (p) { if (j.kartu[p.id]) p.meta = j.kartu[p.id]; });
    if (j.ditanya) this.ditanya = j.ditanya;
    this.pesan.sort(function (a, b) { return (a.id > 0 ? a.id : 1e15) - (b.id > 0 ? b.id : 1e15) || 0; });
    if (j.thread) this.terapkanKeadaan(j.thread);
    this.render(bawah || baru === 0 && (j.pesan || []).some(function (m) { return m.dari === (ADMIN ? 'admin' : 'cust') && !m.bot; }));
    return baru;
  };

  function dekat(a, b) {
    if (!a || !b || a.dari !== b.dari || a.tgl !== b.tgl || a.jenis === 'sistem' || b.jenis === 'sistem' || a.jenis === 'pengumuman' || b.jenis === 'pengumuman') return false;
    if (a.dari === 'admin' && (!!a.bot !== !!b.bot || (ADMIN && a.nama !== b.nama))) return false;
    return Math.abs(new Date(String(b.waktu).replace(' ', 'T')) - new Date(String(a.waktu).replace(' ', 'T'))) < 300000;
  }

  Obrolan.prototype.render = function (keBawah) {
    var self = this, saya = ADMIN ? 'admin' : 'cust', html = '', hari = '';
    if (!this.pesan.length) {
      this.isi.innerHTML = this.opsi.kosong || '<div class="cw-kosong">Belum ada pesan.</div>';
      if (this.ketik) this.isi.insertAdjacentHTML('beforeend', this.htmlKetik());
      return;
    }
    if (this.adaLama) html += '<button type="button" class="cw-lama" data-lama>Muat pesan sebelumnya</button>';
    var akhirSaya = 0;
    this.pesan.forEach(function (m) { if (m.dari === saya && m.id > 0 && m.id <= self.bacaLawan && !m.bot) akhirSaya = m.id; });
    // admin: pesan customer setelah balasan admin terakhir — yang belum dijawab bot ditandai (hanya bila bot ikut menjawab di rentetan itu)
    var tandaBelum = {};
    if (ADMIN) {
      var potong = 0, adaBot = false, beresAt = this.keadaan.beres_at || '';
      this.pesan.forEach(function (m) { if (m.dari === 'admin' && !m.otomatis && m.id > 0) potong = m.id; });
      this.pesan.forEach(function (m) { if (m.id > potong && m.bot) adaBot = true; });
      if (adaBot) this.pesan.forEach(function (m) { if (m.id > potong && m.dari === 'cust' && m.jenis !== 'sistem' && !m.bot_jawab && (!beresAt || m.waktu > beresAt)) tandaBelum[m.id] = true; });
    }
    for (var i = 0; i < this.pesan.length; i++) {
      var m = this.pesan[i], prev = this.pesan[i - 1], next = this.pesan[i + 1];
      if (m.tgl !== hari) { hari = m.tgl; html += '<div class="cw-hari">' + esc(m.tgl === K.hariIni ? 'Hari ini' : m.tgl) + '</div>'; }
      if (m.jenis === 'sistem') { html += this.htmlSistem(m); continue; }
      var sambung = dekat(prev, m), lanjut = dekat(m, next);
      var mine = m.dari === saya && !(ADMIN && m.bot);
      var cls = 'cw-baris' + (mine ? ' saya' : '') + (sambung ? ' sambung' : '') + (lanjut ? ' lanjut' : '') + ((m.r_c || m.r_a) ? ' ada-reaksi' : '') + (m.bot ? ' bot' : '');
      // label pengirim (sekali per kelompok)
      if (!sambung) {
        if (m.bot) html += '<div class="cw-pengirim' + (mine ? ' cw-ka' : '') + '">🤖 Balasan otomatis</div>';
        else if (m.jenis === 'pengumuman') html += '';
        else if (ADMIN && m.dari === 'admin') html += '<div class="cw-pengirim cw-ka">' + esc(m.otomatis ? '⚙️ Kabar otomatis · ' + (m.oleh || '') : m.oleh || m.nama) + '</div>';
        if (m.meta && m.meta.balas_pengumuman) html += '<div class="cw-pengirim' + (mine ? ' cw-ka' : '') + '">↩ membalas pengumuman</div>';
      }
      html += '<div class="' + cls + '" data-id="' + (m.id > 0 ? m.id : 0) + '">';
      if (!mine) {
        var avaIsi = m.dari === 'admin' ? avaMinji(m.bot) : esc(inisial(m.nama));
        // v30 #5: kelas "kosong" dulu bentrok dengan .kosong{padding:28px} di tema portal → gelembung pertama "maju sendiri"
        html += '<span class="cw-mini' + (lanjut ? ' cw-mini-kosong' : '') + '" aria-hidden="true">' + (lanjut ? '' : avaIsi) + '</span>';
      }
      var rk = (m.r_c || m.r_a) ? '<span class="cw-reaksi">' + esc((m.r_c || '') + (m.r_a && m.r_a !== m.r_c ? m.r_a : '')) + ((m.r_c && m.r_a && m.r_c === m.r_a) ? ' 2' : '') + '</span>' : '';
      html += '<div class="cw-kol">' + self.htmlGel(m) + rk + (m.id > 0 && !m.dihapus ? self.htmlAksi(m) : '') + '</div>';
      html += '</div>';
      if (ADMIN && m.dari === 'cust' && (m.bot_jawab || tandaBelum[m.id])) html += '<div class="cw-tanda-bot">' + (m.bot_jawab ? '🤖 dijawab otomatis' : '⏳ belum dijawab') + '</div>';
      if (!lanjut || m.pending || m.gagal) {
        if (m.gagal) html += '<div class="cw-status-kirim gagal cw-ka" data-ulang="' + esc(m.klien_id) + '" role="button" tabindex="0">Gagal terkirim · ketuk untuk kirim ulang</div>';
        else if (m.pending) html += '<div class="cw-status-kirim cw-ka">Mengirim…</div>';
        else html += '<div class="cw-waktu' + (mine ? ' cw-ka' : '') + '">' + esc(m.jam) + '</div>';
      }
      if (mine && m.id === akhirSaya && m.id > 0) {
        html += '<div class="cw-dilihat"><span class="cw-mini">' + (ADMIN ? esc(inisial(self.opsi.namaLawan)) : avaMinji(false)) + '</span>Dilihat</div>';
      }
    }
    if (this.ketik) html += this.htmlKetik();
    var tinggiLama = this.isi.scrollHeight, atasLama = this.isi.scrollTop;
    var wajibBawah = !!(keBawah || (!this.pertahankan && (this.diBawah || this.dekatBawah())));
    this.abaikanScrollSampai = Date.now() + 650;
    this.isi.innerHTML = html;
    if (wajibBawah) {
      this.keBawah();
    } else if (this.pertahankan) {
      this.diBawah = false;
      this.isi.scrollTop = Math.max(48, this.isi.scrollHeight - tinggiLama + atasLama);
      this.pertahankan = false;
    } else {
      this.isi.scrollTop = atasLama;
    }
  };

  Obrolan.prototype.htmlSistem = function (m) {
    var t = m.isi;
    if (/URGENT/.test(t)) t = ADMIN ? '⚡ Customer menandai chat ini URGENT · ' + m.jam : '⚡ Kamu menandai chat ini URGENT · admin sudah diberi tahu · ' + m.jam;
    return '<div class="cw-sistem" data-id="' + m.id + '"><span>' + esc(t) + '</span></div>';
  };

  Obrolan.prototype.htmlKetik = function () {
    return '<div class="cw-baris cw-ketik"><span class="cw-mini">' + (ADMIN ? esc(inisial(this.opsi.namaLawan)) : avaMinji(false)) + '</span><div class="cw-kol"><div class="cw-gel" aria-label="' + esc(this.ketik) + ' sedang mengetik"><i></i><i></i><i></i></div></div></div>';
  };

  Obrolan.prototype.htmlAksi = function (m) {
    var b = '<span class="cw-aksi">' + '<button type="button" data-aksi="balas" title="Balas" aria-label="Balas">' + IKON.balas + '</button>'
      + '<button type="button" data-aksi="menu" title="Lainnya" aria-label="Reaksi & lainnya">' + IKON.senyum + '</button>';
    return b + '</span>';
  };

  Obrolan.prototype.htmlGel = function (m) {
    var kut = '';
    if (m.balas) kut = '<div class="cw-kutip" data-ke="' + m.balas.id + '" role="button" tabindex="0" title="Lihat pesan yang dibalas"><b>' + esc(m.balas.dari === 'admin' ? m.balas.nama : (ADMIN ? m.balas.nama : 'Kamu')) + '</b>' + esc(m.balas.isi) + '</div>';
    if (m.dihapus) return kut + '<div class="cw-gel dihapus">Pesan ditarik</div>';
    if (m.jenis === 'tanya' && m.meta) return kut + this.htmlTanya(m);
    if (m.jenis === 'pengumuman') return this.htmlPengumuman(m);
    var kartu = m.meta && m.meta.kartu ? htmlKartu(m.meta, m) : '';
    var teks = m.isi ? '<div class="cw-gel">' + tautan(m.isi) + '</div>' : '';
    if (m.foto) {
      var src = m.foto_lokal || m.foto;
      return kut + '<div class="cw-gel foto"><img src="' + esc(src) + '" data-besar="' + esc(src) + '" alt="Foto">' + (m.isi ? '<div class="cw-ket">' + tautan(m.isi) + '</div>' : '') + '</div>' + kartu;
    }
    return kut + teks + kartu;
  };

  Obrolan.prototype.htmlPengumuman = function (m) {
    var src = m.foto_lokal || m.foto;
    return '<div class="cw-pengumuman"><div class="cw-p-kepala">📢 Pengumuman dari ' + esc(MJ.nama) + '</div>'
      + (m.meta && m.meta.judul ? '<b class="cw-p-judul">' + esc(m.meta.judul) + '</b>' : '')
      + (src ? '<img src="' + esc(src) + '" data-besar="' + esc(src) + '" alt="Foto pengumuman" loading="lazy">' : '')
      + (m.isi ? '<div class="cw-p-isi">' + tautan(m.isi) + '</div>' : '')
      + (m.meta && m.meta.kartu ? htmlKartu(m.meta, m) : '') + '</div>';
  };

  Obrolan.prototype.htmlTanya = function (m) {
    var mt = m.meta, li = '';
    (mt.barang || []).forEach(function (b) {
      li += '<li><span>' + esc(b.nama) + '<small>' + esc(b.qty) + ' pcs · ' + esc(b.status || '') + '</small></span><span>' + (b.harga ? rp(b.harga) : '') + '</span></li>';
    });
    var bawah = '';
    if (ADMIN) {
      var st = (mt.tanya && mt.tanya.status) || 'buka', inv = '', lbl = 'Buka invoice →';
      if (mt.sumber === 'request') { inv = K.api.requests || ''; lbl = 'Buka Request →'; }
      else if (mt.sumber === 'rs') { inv = K.api.rsadmin || ''; lbl = 'Buka Ready Stock →'; }
      else if (K.api.invoice && mt.invoice_id) inv = K.api.invoice + (K.api.invoice.indexOf('?') >= 0 ? '&' : '?') + 'id=' + mt.invoice_id;
      bawah = '<div class="cw-k-bawah">' + (inv ? '<a href="' + esc(inv) + '" target="_blank" rel="noopener">' + lbl + '</a>' : '<span></span>')
        + (st === 'selesai' ? '<span><span class="cw-k-st cw-ok">✓ Selesai</span>' + (mt.tanya.oleh ? ' <small>' + esc(mt.tanya.oleh) + '</small>' : '') + ' <button type="button" class="cw-k-btn" data-tanya="' + mt.tanya.id + '" data-selesai="0">Buka lagi</button></span>'
                              : '<button type="button" class="cw-k-btn utama" data-tanya="' + ((mt.tanya && mt.tanya.id) || 0) + '" data-selesai="1">✓ Tandai selesai</button>') + '</div>';
    } else {
      bawah = (mt.tanya && mt.tanya.status === 'selesai') ? '<div class="cw-k-bawah"><span class="cw-k-st cw-ok">✓ Sudah ditangani admin</span></div>'
                                                         : '<div class="cw-k-bawah"><span class="cw-k-st">Sedang ditanyakan ke admin</span></div>';
    }
    return '<div class="cw-kartu"><div class="cw-k-atas"><b>' + (mt.sumber === 'request' ? '📝 ' : (mt.sumber === 'rs' ? '🛍️ ' : '📦 ')) + esc(mt.number) + '</b><span class="cw-label">' + esc(mt.kategori_label || '') + '</span></div><ul>' + li + '</ul>'
      + (m.isi ? '<div class="cw-k-pesan">' + tautan(m.isi) + '</div>' : '')
      + (m.foto ? '<img src="' + esc(m.foto_lokal || m.foto) + '" data-besar="' + esc(m.foto_lokal || m.foto) + '" alt="Foto" loading="lazy">' : '') + bawah + '</div>';
  };

  Obrolan.prototype.cari = function (id) { for (var i = 0; i < this.pesan.length; i++) if (this.pesan[i].id === id) return this.pesan[i]; return null; };

  /** Ketuk kutipan / hasil pencarian: gulir ke pesan aslinya & sorot. Bila belum termuat, muat dulu dari server. */
  Obrolan.prototype.lompatKe = function (id) {
    var self = this;
    var sorot = function () {
      var tuj = self.isi.querySelector('[data-id="' + id + '"]');
      if (!tuj) { toast('Pesan aslinya sudah tidak ada.'); return; }
      tuj.scrollIntoView({ block: 'center', behavior: 'smooth' });
      tuj.classList.remove('cw-sorot'); void tuj.offsetWidth; tuj.classList.add('cw-sorot');
      setTimeout(function () { tuj.classList.remove('cw-sorot'); }, 2200);
    };
    if (this.cari(id) || !this.pesan.length) return sorot();
    var p = this.param(); p.sebelum = this.pesan[0].id; p.sampai = id;
    api('lama', p).then(function (j) {
      self.adaLama = !!j.adaLama; self.pertahankan = true;
      var ada = {}; self.pesan.forEach(function (x) { ada[x.id] = 1; });
      self.pesan = (j.pesan || []).filter(function (x) { return !ada[x.id]; }).concat(self.pesan);
      self.render(false); setTimeout(sorot, 60);
    }).catch(function (e) { toast(e.message); });
  };

  Obrolan.prototype.aksi = function (jenis, id) {
    var m = this.cari(id); if (!m) return;
    if (jenis === 'balas') this.aturBalas(m);
    else if (jenis === 'menu') this.lembarAksi(id);
    else if (jenis === 'tarik') {
      var s = this;
      lembar(this.root, function (isi, tutup) {
        isi.innerHTML = '<h4>Tarik pesan ini?</h4><p class="cw-sub">Customer akan melihat "Pesan ditarik". Tidak bisa dikembalikan.</p>'
          + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-x autofocus>Batal</button><button type="button" class="cw-bahaya" data-ya>Tarik pesan</button></div>';
        isi.querySelector('[data-x]').onclick = tutup;
        isi.querySelector('[data-ya]').onclick = function () {
          tutup();
          api('tarik', s.param(), { id: id }).then(function () { m.dihapus = true; m.isi = ''; m.foto = ''; s.render(false); }).catch(function (e) { toast(e.message); });
        };
      });
    }
  };

  /** Menu aksi (HP: tekan lama; laptop: tombol ☺): emoji, balas, salin, + aksi admin. */
  Obrolan.prototype.lembarAksi = function (id) {
    var self = this, m = this.cari(id); if (!m) return;
    var punyaku = ADMIN ? m.r_a : m.r_c;
    lembar(this.root, function (isi, tutup) {
      var h = '<div class="cw-emoji">';
      EMOJI.forEach(function (x) { h += '<button type="button" data-e="' + x + '" class="' + (punyaku === x ? 'on' : '') + '" aria-label="Reaksi ' + x + '">' + x + '</button>'; });
      h += '</div><button type="button" class="cw-pil" data-a="balas">↩ <span>Balas</span></button>';
      if (m.isi) h += '<button type="button" class="cw-pil" data-a="salin">⧉ <span>Salin teks</span></button>';
      if (ADMIN && m.dari === 'cust' && m.isi && K.boleh && K.boleh.order) h += '<button type="button" class="cw-pil" data-a="order">🧾 <span>Jadikan order<small>catat ke invoice customer ini</small></span></button>';
      if (ADMIN && m.dari === 'admin' && !m.bot && !m.otomatis) h += '<div class="cw-pemisah"></div><button type="button" class="cw-pil bahaya" data-a="tarik">🗑 <span>Tarik pesan</span></button>';
      h += '<div class="cw-tombol"><button type="button" class="cw-kedua" data-a="tutup">Tutup</button></div>';
      isi.innerHTML = h;
      isi.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) return;
        var em = b.getAttribute('data-e'), a = b.getAttribute('data-a');
        if (em) {
          var nilai = punyaku === em ? '' : em;
          if (ADMIN) m.r_a = nilai; else m.r_c = nilai;
          self.render(false);
          api('reaksi', self.param(), { id: id, emoji: nilai }).catch(function (er) { toast(er.message); });
          return tutup();
        }
        tutup();
        if (a === 'balas') self.aturBalas(m);
        else if (a === 'salin') salin(m.isi);
        else if (a === 'tarik') self.aksi('tarik', id);
        else if (a === 'order') adminJadikanOrder(self, m);
      });
    });
  };

  Obrolan.prototype.muatLama = function () {
    if (!this.pesan.length || this.memuatLama) return;
    var self = this; this.memuatLama = true;
    var p = this.param(); p.sebelum = this.pesan[0].id;
    api('lama', p).then(function (j) {
      self.adaLama = !!j.adaLama; self.pertahankan = true;
      self.pesan = (j.pesan || []).concat(self.pesan); self.render(false);
    }).catch(function (e) { toast(e.message); }).then(function () { self.memuatLama = false; });
  };

  /**
   * Kirim pesan. ekstra (opsional): { jenis:'tanya'|'kartu', isi, meta, foto, data:{...field tambahan} }.
   */
  Obrolan.prototype.kirim = function (ekstra) {
    var isi = this.ta.value.trim();
    if (!ekstra && !isi && !this.foto) return;
    if (!this.siapKirim()) return;
    if (this.mengirimKunci && Date.now() - this.mengirimKunci < 350) return;   // cegah ketuk dobel
    this.mengirimKunci = Date.now();
    var kl = idKlien();
    var jenis = ekstra ? (ekstra.jenis || 'tanya') : (this.foto ? 'foto' : 'teks');
    var sementara = { id: -Date.now(), klien_id: kl, dari: ADMIN ? 'admin' : 'cust', nama: ADMIN ? (K.nama || '') : (K.nama || ''), oleh: K.nama || '', isi: ekstra ? (ekstra.isi || '') : isi, foto: '', jenis: jenis,
                      meta: ekstra ? ekstra.meta : null, pending: true, waktu: new Date().toISOString().replace('T', ' ').slice(0, 19), jam: '', tgl: K.hariIni,
                      balas: !ekstra && this.balas ? { id: this.balas.id, dari: this.balas.dari, nama: this.balas.nama, isi: this.ringkasPesan(this.balas) } : null };
    var fd = new FormData();
    fd.append('isi', sementara.isi); fd.append('klien_id', kl);
    if (!ekstra && this.balas) fd.append('balas_id', this.balas.id);
    var foto = ekstra ? ekstra.foto : this.foto;
    if (foto) { fd.append('foto', foto, foto.name || 'foto.jpg'); sementara.foto_lokal = URL.createObjectURL(foto); sementara.foto = sementara.foto_lokal; }
    if (ekstra) {
      fd.append('jenis', jenis);
      var data = ekstra.data || {};
      Object.keys(data).forEach(function (k) { if (Array.isArray(data[k])) data[k].forEach(function (v) { fd.append(k + '[]', v); }); else fd.append(k, data[k]); });
    }
    if (ADMIN) fd.append('t', this.tid);
    sementara._fd = fd;
    this.pesan.push(sementara);
    if (!ekstra) { this.ta.value = ''; this.ukurTa(); if (this.opsi.drafKunci) ss(this.opsi.drafKunci, null); this.foto = null; this.tulis.querySelector('[data-fotobar]').hidden = true; this.aturBalas(null); this.segarTombol(); }
    this.render(true);
    return this.kirimSementara(sementara);
  };

  Obrolan.prototype.kirimSementara = function (s) {
    var self = this;
    s.pending = true; s.gagal = false; this.render(false);
    var fd = new FormData(); s._fd.forEach(function (v, k) { if (k !== '_csrf' && k !== 'cid') fd.append(k, v); });
    return api('kirim', null, fd).then(function (j) {
      var m = j.pesan; if (s.foto_lokal) m.foto_lokal = s.foto_lokal;
      var i = self.pesan.indexOf(s);
      var dobel = self.pesan.some(function (p) { return p !== s && p.id === m.id; });
      if (i >= 0) { if (dobel) self.pesan.splice(i, 1); else self.pesan[i] = m; }
      if (m.id > self.akhir) self.akhir = m.id;
      if (j.ditanya) self.ditanya = j.ditanya;
      self.render(true);
      self.opsi.terkirim && self.opsi.terkirim(m, j);
      return m;
    }).catch(function (e) {
      s.pending = false; s.gagal = true; self.render(false);
      toast(e.message || 'Pesan gagal terkirim.', { jenis: 'gagal' });
      if (e.sesi && self.opsi.sesiHabis) self.opsi.sesiHabis();
    });
  };

  Obrolan.prototype.kirimUlang = function (kl) {
    for (var i = 0; i < this.pesan.length; i++) if (this.pesan[i].klien_id === kl && this.pesan[i].gagal) { this.kirimSementara(this.pesan[i]); return; }
  };

  /** Tandai dibaca bila percakapan sedang terlihat. */
  Obrolan.prototype.tandaiBaca = function () {
    var lawan = ADMIN ? 'cust' : 'admin', maks = 0;
    if (this.jedaBaca) return null;   // admin baru saja menandai "belum dibaca"
    this.pesan.forEach(function (m) { if (m.dari === lawan && m.id > maks) maks = m.id; });
    if (maks > this.tandaBaca && !document.hidden && this.siapKirim()) {
      this.tandaBaca = maks;
      return api('baca', this.param(), { sampai: maks }).catch(function () {});
    }
    return null;
  };

  /** Tombol di dalam kartu (Bayar, Beli, Klaim, Lacak, Paket diterima, Lengkapi alamat, …). */
  Obrolan.prototype.aksiKartu = function (b) {
    var a = b.getAttribute('data-k-aksi'), self = this;
    var baris = b.closest('[data-id]'), mid = baris ? +baris.getAttribute('data-id') : 0;
    if (a === 'buka') { var u = b.getAttribute('data-url'); if (u) window.open(u, ADMIN ? '_blank' : '_self'); return; }
    if (a === 'salin') { salin(b.getAttribute('data-nilai')); return; }
    if (a === 'lacak') { salin(b.getAttribute('data-nilai')); setTimeout(function () { window.open(b.getAttribute('data-url'), '_blank', 'noopener'); }, 250); return; }
    if (a === 'foto') { lihatFoto(b.getAttribute('data-url')); return; }
    if (ADMIN) return;
    if (a === 'beli') { kirimForm(K.api.rs_tambah, { stok_id: b.getAttribute('data-stok'), qty: 1, aksi: 'beli' }); return; }
    if (a === 'kabari') {
      b.disabled = true;
      api('kabari', null, { stok_id: b.getAttribute('data-stok') }).then(function (j) { toast(j.pesan || 'Siap, nanti dikabari 🔔'); b.textContent = '🔔 Nanti dikabari'; })
        .catch(function (e) { b.disabled = false; toast(e.message); });
      return;
    }
    if (a === 'klaim') {
      b.disabled = true; b.textContent = 'Mengklaim…';
      api('klaim', null, { voucher_id: b.getAttribute('data-voucher') }).then(function (j) {
        toast(j.pesan || 'Voucher diklaim 🎉'); var m = self.cari(mid); if (m && j.kartu) { m.meta = j.kartu; self.render(false); }
      }).catch(function (e) { b.disabled = false; b.textContent = 'Klaim'; toast(e.message); });
      return;
    }
    if (a === 'alamat') { lembarAlamat(this); return; }
    if (a === 'terima') { konfirmasiDiterima(this, +b.getAttribute('data-inv'), mid); return; }
  };

  // ================================================================== KARTU
  function labelKartu(mt) {
    var L = { invoice: '🧾 Invoice', rs: '🛍️ ', voucher: '🎁 Voucher', request: '📝 Request', bukti: '💳 Bukti bayar', alamat: '📍 Alamat pengiriman', foto_packing: '📸 Foto packing',
              resi: '📦 Resi', tagihan: '🧾 Tagihan', status: '📋 Status pesanan', order: '✅ Pesanan dicatat', paket: '📦 Paket', link: '🔗 Tautan' };
    return (L[mt.kartu] || '📎 ') + (mt.number ? ' ' + mt.number : (mt.nama ? ' ' + mt.nama : (mt.judul ? ' ' + mt.judul : '')));
  }
  function tombol(aksi, label, attr, kelas) { return '<button type="button" class="cw-k-btn ' + (kelas || '') + '" data-k-aksi="' + aksi + '"' + (attr || '') + '>' + label + '</button>'; }
  function baris3(i) {
    return '<div class="cw-k-angka"><span><small>Total</small><b>' + esc(i.total) + '</b></span><span><small>Dibayar</small><b>' + esc(i.dibayar) + '</b></span>'
      + '<span class="' + (i.lunas ? 'k-ok' : 'k-sisa') + '"><small>' + (i.lunas ? 'Status' : 'Sisa') + '</small><b>' + esc(i.lunas ? 'Lunas ✓' : (i.sisa || '-')) + '</b></span></div>';
  }
  function htmlKartu(mt, m) {
    if (mt.hilang) return '<div class="cw-kartu cw-kartu-kecil"><span class="cw-sub">' + esc(labelKartu(mt)) + ' — data sudah tidak tersedia.</span></div>';
    var h = '', k = mt.kartu;
    if (k === 'invoice') {
      h = '<div class="cw-k-atas"><b>🧾 ' + esc(mt.number) + '</b><span class="cw-label ' + (mt.lunas ? 'cw-l-ok' : '') + '">' + esc(mt.lunas ? 'Lunas' : mt.status) + '</span></div>'
        + (mt.trip ? '<div class="cw-sub">🌏 ' + esc(mt.trip) + '</div>' : '') + baris3(mt)
        + '<div class="cw-k-tombol">' + (!ADMIN && !mt.lunas && mt.bayar ? tombol('buka', '💳 Bayar', ' data-url="' + esc(mt.bayar) + '"', 'utama') : '') + tombol('buka', ADMIN ? 'Buka invoice ↗' : 'Lihat invoice', ' data-url="' + esc(mt.url) + '"') + '</div>';
    } else if (k === 'rs') {
      h = '<div class="cw-k-produk">' + (mt.foto ? '<img src="' + esc(mt.foto) + '" data-besar="' + esc(mt.foto) + '" alt="" loading="lazy">' : '<span class="cw-k-ikon">🛍️</span>')
        + '<span><b>' + esc(mt.nama) + '</b><span class="cw-k-harga">' + esc(mt.harga) + (mt.coret ? ' <s>' + esc(mt.coret) + '</s>' : '') + '</span><small>' + esc(mt.satuan || '') + ' · '
        + (mt.dijual ? (mt.stok > 0 ? '<b class="k-ok">Stok ' + mt.stok + '</b>' : '<b class="k-habis">Habis</b>') : 'tidak dijual') + '</small></span></div>'
        + '<div class="cw-k-tombol">' + (ADMIN ? tombol('buka', 'Buka di stok ↗', ' data-url="' + esc(mt.url) + '"')
          : ((mt.dijual && mt.stok > 0 ? tombol('beli', '🛒 Beli', ' data-stok="' + mt.stok_id + '"', 'utama') : (mt.dijual ? tombol('kabari', '🔔 Kabari kalau ready', ' data-stok="' + mt.stok_id + '"') : '')) + tombol('buka', 'Lihat', ' data-url="' + esc(mt.url) + '"'))) + '</div>';
    } else if (k === 'voucher') {
      h = '<div class="cw-k-voucher"><span class="cw-k-ikon">🎁</span><span><b>' + esc(mt.judul) + '</b><span class="cw-k-harga">' + esc(mt.nilai) + '</span><small>' + esc(mt.syarat || '') + (mt.berlaku ? ' · ' + esc(mt.berlaku) : '') + '</small></span></div>'
        + (mt.pesan ? '<div class="cw-k-pesan">' + tautan(mt.pesan) + '</div>' : '')
        + '<div class="cw-k-tombol">' + (mt.diklaim ? '<span class="cw-k-st cw-ok">✓ Sudah diklaim</span>'
          : (ADMIN ? '<span class="cw-k-st">Belum diklaim</span>' + (mt.url ? tombol('buka', 'Voucher ↗', ' data-url="' + esc(mt.url) + '"') : '')
            : (mt.bisa ? tombol('klaim', '🎁 Klaim', ' data-voucher="' + mt.voucher_id + '"', 'utama') : '<span class="cw-k-st">' + esc(mt.alasan || 'Tidak bisa diklaim') + '</span>'))) + '</div>';
    } else if (k === 'request') {
      h = '<div class="cw-k-atas"><b>📝 Request barang</b><span class="cw-label ' + (mt.status === 'ada' ? 'cw-l-ok' : (mt.status === 'tidak_ada' ? 'cw-l-tolak' : '')) + '">' + esc(mt.label) + '</span></div>'
        + '<div class="cw-k-produk">' + (mt.foto ? '<img src="' + esc(mt.foto) + '" data-besar="' + esc(mt.foto) + '" alt="" loading="lazy">' : '') + '<span><b>' + esc(mt.nama) + '</b>'
        + (mt.catatan ? '<small>' + esc(mt.catatan) + '</small>' : '') + (mt.harga ? '<small>' + esc(mt.harga) + (mt.qty ? ' × ' + mt.qty : '') + '</small>' : '') + '</span></div>'
        + (ADMIN && mt.url ? '<div class="cw-k-tombol">' + tombol('buka', 'Buka di Request ↗', ' data-url="' + esc(mt.url) + '"') + '</div>' : '');
    } else if (k === 'bukti') {
      h = '<div class="cw-k-atas"><b>💳 Bukti bayar ' + esc(mt.nominal) + '</b><span class="cw-label ' + (mt.ok ? 'cw-l-ok' : (mt.tolak ? 'cw-l-tolak' : '')) + '">' + (mt.ok ? '✅ ' : (mt.tolak ? '❌ ' : '⏳ ')) + esc(mt.label) + '</span></div>'
        + (mt.number ? '<div class="cw-sub">Untuk invoice ' + esc(mt.number) + '</div>' : '') + (mt.alasan ? '<div class="cw-k-pesan">Alasan: ' + esc(mt.alasan) + '</div>' : '')
        + (ADMIN && mt.url ? '<div class="cw-k-tombol">' + tombol('buka', 'Cek bukti ↗', ' data-url="' + esc(mt.url) + '"') + '</div>' : '');
    } else if (k === 'alamat') {
      h = '<div class="cw-k-atas"><b>📍 Alamat pengiriman</b><span class="cw-label ' + (mt.lengkap ? 'cw-l-ok' : '') + '">' + (mt.lengkap ? 'Lengkap ✓' : 'Belum lengkap') + '</span></div>'
        + (mt.pesan ? '<div class="cw-k-pesan">' + tautan(mt.pesan) + '</div>' : '')
        + (!mt.lengkap && mt.kurang && mt.kurang.length ? '<div class="cw-sub">Masih kosong: ' + esc(mt.kurang.join(', ')) + '</div>' : '')
        + (!ADMIN ? '<div class="cw-k-tombol">' + tombol('alamat', mt.lengkap ? 'Lihat / ubah alamat' : '📍 Lengkapi alamat', '', mt.lengkap ? '' : 'utama') + '</div>' : '');
    } else if (k === 'foto_packing') {
      h = '<div class="cw-k-atas"><b>📸 Foto packing ' + esc(mt.number) + '</b><span class="cw-label">' + (mt.jumlah || 0) + ' foto</span></div><div class="cw-k-galeri">';
      (mt.foto || []).forEach(function (f) { h += '<button type="button" data-k-aksi="foto" data-url="' + esc(f.url) + '" aria-label="Perbesar foto"><img src="' + esc(f.url) + '" alt="" loading="lazy"></button>'; });
      h += '</div>';
      if (ADMIN && mt.foto && mt.foto[0] && mt.foto[0].oleh) h += '<div class="cw-sub">Difoto ' + esc(mt.foto[0].oleh) + ' · ' + esc(mt.foto[0].jam) + '</div>';
    } else if (k === 'resi') {
      (mt.invoice || []).forEach(function (i) {
        h += '<div class="cw-k-blok"><div class="cw-k-atas"><b>📦 ' + esc(i.number) + '</b><span class="cw-label ' + (i.diterima ? 'cw-l-ok' : '') + '">' + esc(i.diterima ? 'Diterima ✓' : i.kirim) + '</span></div>';
        (i.resi || []).forEach(function (r) {
          h += '<div class="cw-k-resi"><span><small>' + esc(r.kurir) + '</small><b class="mono">' + esc(r.no) + '</b></span>'
            + tombol('salin', 'Salin', ' data-nilai="' + esc(r.no) + '"') + (r.lacak ? tombol('lacak', '🔍 Lacak', ' data-nilai="' + esc(r.no) + '" data-url="' + esc(r.lacak) + '"', 'utama') : '') + '</div>';
          if (r.jnt) h += '<div class="cw-sub">J&T meminta 4 digit terakhir nomor HP penerima.</div>';
        });
        if ((!i.resi || !i.resi.length) && !i.tanpa_resi) h += '<div class="cw-sub">Nomor resi belum ada.</div>';
        if (!ADMIN && i.bisa_terima) h += '<div class="cw-k-tombol">' + tombol('terima', '✅ Paket sudah diterima', ' data-inv="' + i.invoice_id + '"') + '</div>';
        h += '</div>';
      });
      if (!(mt.invoice || []).length) h = '<div class="cw-sub">Belum ada invoice.</div>';
    } else if (k === 'tagihan') {
      (mt.invoice || []).forEach(function (i) {
        h += '<div class="cw-k-blok"><div class="cw-k-atas"><b>🧾 ' + esc(i.number) + '</b></div>' + baris3(i)
          + '<div class="cw-k-tombol">' + (!ADMIN && !i.lunas && i.bayar ? tombol('buka', '💳 Bayar', ' data-url="' + esc(i.bayar) + '"', 'utama') : '') + tombol('buka', 'Lihat', ' data-url="' + esc(i.url) + '"') + '</div></div>';
      });
      if (!(mt.invoice || []).length) h = '<div class="cw-sub">Belum ada tagihan.</div>';
    } else if (k === 'status') {
      (mt.invoice || []).forEach(function (i) {
        h += '<div class="cw-k-blok"><div class="cw-k-atas"><b>📋 ' + esc(i.number) + '</b><span class="cw-label">' + esc(i.kirim) + '</span></div>'
          + '<div class="cw-k-stat"><span><b>' + i.barang + '</b><small>barang</small></span><span><b>' + i.dibeli + '</b><small>sudah dibeli</small></span>'
          + (i.kosong ? '<span><b>' + i.kosong + '</b><small>kosong</small></span>' : '') + '<span><b>' + i.disiapkan + '</b><small>disiapkan</small></span></div>'
          + '<div class="cw-k-tombol">' + tombol('buka', 'Lihat rincian', ' data-url="' + esc(i.url) + '"') + '</div></div>';
      });
      if (!(mt.invoice || []).length) h = '<div class="cw-sub">Belum ada pesanan.</div>';
    } else if (k === 'order') {
      h = '<div class="cw-k-atas"><b>✅ Dicatat ke invoice' + (mt.number ? ' ' + esc(mt.number) : '') + '</b></div>'
        + '<div class="cw-k-pesan">' + (mt.dihapus ? '<s>' : '') + esc(mt.nama) + ' × ' + mt.qty + ' · ' + esc(mt.harga) + (mt.dihapus ? '</s> (dihapus)' : '') + '</div>'
        + (mt.url ? '<div class="cw-k-tombol">' + tombol('buka', ADMIN ? 'Buka invoice ↗' : 'Lihat invoice', ' data-url="' + esc(mt.url) + '"') + '</div>' : '');
    } else if (k === 'paket') {
      h = '<div class="cw-k-atas"><b>📦 Paket ' + esc(mt.number) + '</b><span class="cw-label ' + (mt.diterima ? 'cw-l-ok' : '') + '">' + (mt.diterima ? 'Diterima ✓' : 'Dalam perjalanan') + '</span></div>'
        + (!ADMIN && !mt.diterima ? '<div class="cw-k-tombol">' + tombol('terima', '✅ Paket sudah diterima', ' data-inv="' + mt.invoice_id + '"', 'utama') + '</div>' : '')
        + (mt.diterima ? '<div class="cw-sub">Diterima ' + esc(mt.diterima_at) + '</div>' : '');
    } else if (k === 'link') {
      h = mt.url ? '<div class="cw-k-tombol">' + tombol('buka', esc(mt.label || 'Buka'), ' data-url="' + esc(mt.url) + '"', 'utama') + '</div>' : '';
    } else return '';
    return '<div class="cw-kartu kartu-' + esc(k) + '">' + h + '</div>';
  }

  // ================================================================== CUSTOMER: lembar-lembar dari menu "+"
  function lembarTanya(obr, invoiceAwal) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<p class="cw-sub">Memuat pesananmu…</p>';
      var st = { inv: null, barang: [], kat: '', foto: null };
      api('tanya_data').then(function (j) {
        var data = j.invoice || [], KAT = j.kategori || {}, KATKIRIM = j.kategoriKirim || [], KATSUMBER = j.kategoriSumber || {}, ditanya = j.ditanya || [];
        var kunciBarang = function (b) { return st.inv.sumber && st.inv.sumber !== 'invoice' ? st.inv.sumber + ':' + b.id : b.id; };
        function langkah1() {
          if (!data.length) { isi.innerHTML = '<h4>Belum ada pesanan</h4><p class="cw-sub">Belum ada invoice yang bisa ditanyakan.</p><div class="cw-tombol"><button type="button" class="cw-kedua">Tutup</button></div>'; isi.querySelector('button').onclick = tutup; return; }
          var h = '<div class="cw-langkah">Langkah 1 dari 3</div><h4>Pilih invoice</h4><p class="cw-sub">Pesanan mana yang mau kamu tanyakan?</p>';
          data.forEach(function (d, i) { h += '<button type="button" class="cw-pil" data-i="' + i + '">' + (d.sumber === 'request' ? '📝 ' : (d.sumber === 'rs' ? '🛍️ ' : '🧾 ')) + '<span><b>' + esc(d.number) + '</b><small>' + esc(d.trip || '') + ' · ' + d.barang.length + ' barang' + (d.dikirim ? ' · sudah dikirim' : '') + '</small></span></button>'; });
          h += '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button></div>';
          isi.innerHTML = h;
          isi.querySelector('[data-tutup]').onclick = tutup;
          isi.querySelectorAll('[data-i]').forEach(function (b) { b.onclick = function () { st.inv = data[+b.getAttribute('data-i')]; st.barang = []; langkah2(); }; });
        }
        function langkah2() {
          var h = '<button type="button" class="cw-kembali" data-k>‹ Ganti invoice</button><div class="cw-langkah">Langkah 2 dari 3</div><h4>Barang mana?</h4><p class="cw-sub">' + esc(st.inv.number) + ' — centang satu atau beberapa barang.</p>';
          st.inv.barang.forEach(function (b) {
            var sedang = ditanya.indexOf(kunciBarang(b)) >= 0;
            h += '<label class="cw-pil' + (sedang ? ' mati' : '') + '"><input type="checkbox" value="' + b.id + '"' + (sedang ? ' disabled' : (st.barang.indexOf(b.id) >= 0 ? ' checked' : '')) + '><span><b>' + esc(b.nama) + '</b><small>' + b.qty + ' pcs · ' + esc(b.status) + (sedang ? ' <span class="cw-tag">sedang ditanyakan</span>' : '') + '</small></span></label>';
          });
          h += '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-lanjut disabled>Lanjut</button></div>';
          isi.innerHTML = h;
          var lanjut = isi.querySelector('[data-lanjut]');
          var cek = function () { st.barang = Array.prototype.map.call(isi.querySelectorAll('input:checked'), function (x) { return +x.value; }); lanjut.disabled = !st.barang.length; };
          isi.querySelectorAll('input').forEach(function (x) { x.onchange = cek; }); cek();
          isi.querySelector('[data-k]').onclick = langkah1; isi.querySelector('[data-tutup]').onclick = tutup; lanjut.onclick = langkah3;
        }
        function langkah3() {
          var h = '<button type="button" class="cw-kembali" data-k>‹ Ganti barang</button><div class="cw-langkah">Langkah 3 dari 3</div><h4>Ada masalah apa?</h4><div class="cw-kat">';
          var bolehKat = st.inv.sumber && st.inv.sumber !== 'invoice' ? (KATSUMBER[st.inv.sumber] || []) : null;
          if (bolehKat && bolehKat.indexOf(st.kat) < 0) st.kat = '';
          Object.keys(KAT).forEach(function (k) { if (bolehKat ? bolehKat.indexOf(k) < 0 : (KATKIRIM.indexOf(k) >= 0 && !st.inv.dikirim)) return; h += '<button type="button" data-kat="' + k + '" class="' + (st.kat === k ? 'on' : '') + '">' + esc(KAT[k]) + '</button>'; });
          h += '</div><textarea maxlength="2000" placeholder="Ceritakan singkat ke admin…"></textarea>'
            + (st.inv.dikirim ? '<p class="cw-sub" style="margin-top:8px">📷 Untuk barang rusak / kurang, lampirkan fotonya supaya admin cepat membantu.</p>' : '')
            + '<button type="button" class="cw-pil" data-foto>📷 <span>' + (st.foto ? esc(st.foto.name || 'Foto terpilih') : 'Lampirkan foto (opsional)') + '</span></button><input type="file" accept="image/*" hidden>'
            + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-kirim disabled>Kirim ke admin</button></div>';
          isi.innerHTML = h;
          var kirim = isi.querySelector('[data-kirim]'), ta = isi.querySelector('textarea'), inp = isi.querySelector('input[type=file]');
          var cek = function () { kirim.disabled = !st.kat; };
          isi.querySelectorAll('[data-kat]').forEach(function (b) { b.onclick = function () { st.kat = b.getAttribute('data-kat'); isi.querySelectorAll('[data-kat]').forEach(function (x) { x.classList.toggle('on', x === b); }); cek(); }; });
          isi.querySelector('[data-foto]').onclick = function () { inp.click(); };
          inp.onchange = function () { var f = inp.files && inp.files[0]; if (f && /^image\//.test(f.type) && f.size <= 12 * 1048576) { st.foto = f; isi.querySelector('[data-foto] span').textContent = f.name || 'Foto terpilih'; } else if (f) toast('Pilih foto (maks. 12 MB).'); };
          isi.querySelector('[data-k]').onclick = langkah2; isi.querySelector('[data-tutup]').onclick = tutup; cek();
          kirim.onclick = function () {
            var pilih = st.inv.barang.filter(function (b) { return st.barang.indexOf(b.id) >= 0; });
            obr.kirim({ jenis: 'tanya', isi: ta.value.trim(), foto: st.foto, data: { invoice_id: st.inv.id, kategori: st.kat, barang: st.barang, sumber: st.inv.sumber || 'invoice' },
                        meta: { number: st.inv.number, kategori_label: KAT[st.kat], barang: pilih } });
            tutup();
          };
        }
        if (invoiceAwal) { for (var i = 0; i < data.length; i++) if (data[i].id === invoiceAwal && data[i].sumber === 'invoice') { st.inv = data[i]; return langkah2(); } }
        langkah1();
      }).catch(function (e) { isi.innerHTML = '<p class="cw-sub">' + esc(e.message) + '</p>'; setTimeout(tutup, 2500); });
    });
  }

  /** 💳 Kirim bukti bayar — masuk ke sistem Bukti Bayar yang sama (batas & aturan sama). */
  function lembarBukti(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<p class="cw-sub">Memuat tagihan…</p>';
      api('bukti_data').then(function (j) {
        var inv = j.invoice || [];
        var h = '<h4>💳 Kirim bukti bayar</h4><p class="cw-sub">Buktimu dicek admin. Tagihan berubah setelah pembayaran dicatat.</p>'
          + '<label class="cw-f"><span>Untuk invoice</span><select data-inv>' + inv.map(function (i) { return '<option value="' + i.id + '" data-sisa="' + i.sisa_n + '">' + esc(i.number) + (i.sisa_n ? ' — sisa ' + esc(rp(i.sisa_n)) : ' — lunas') + '</option>'; }).join('') + '<option value="0">Tanpa invoice / lainnya</option></select></label>'
          + '<label class="cw-f"><span>Nominal transfer</span><input data-nom inputmode="numeric" placeholder="mis. 150.000" autocomplete="off"></label>'
          + '<label class="cw-f"><span>Tanggal transfer</span><input data-tgl type="date" value="' + esc(j.hariIni || '') + '"></label>'
          + '<label class="cw-f"><span>Nama pengirim (di rekening)</span><input data-nama maxlength="190" value="' + esc(j.nama || '') + '"></label>'
          + '<button type="button" class="cw-pil" data-foto>📷 <span>Pilih foto bukti transfer</span></button><input type="file" accept="image/*" hidden>'
          + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-kirim disabled>Kirim bukti</button></div>';
        isi.innerHTML = h;
        var sel = isi.querySelector('[data-inv]'), nom = isi.querySelector('[data-nom]'), inp = isi.querySelector('input[type=file]'), kirim = isi.querySelector('[data-kirim]'), foto = null;
        var isiSisa = function () { var o = sel.options[sel.selectedIndex]; var s = +(o && o.getAttribute('data-sisa') || 0); if (s && !nom.value) nom.value = Number(s).toLocaleString('id-ID'); };
        var cek = function () { kirim.disabled = !(foto && angka(nom.value) > 0); };
        sel.onchange = function () { nom.value = ''; isiSisa(); cek(); }; isiSisa();
        nom.oninput = function () { var n = angka(nom.value); nom.value = n ? n.toLocaleString('id-ID') : ''; cek(); };
        isi.querySelector('[data-foto]').onclick = function () { inp.click(); };
        inp.onchange = function () { var f = inp.files && inp.files[0]; if (f && /^image\//.test(f.type) && f.size <= 8 * 1048576) { foto = f; isi.querySelector('[data-foto] span').textContent = '✓ ' + (f.name || 'Foto terpilih'); } else if (f) toast('Pilih foto (maks. 8 MB).'); cek(); };
        isi.querySelector('[data-tutup]').onclick = tutup;
        kirim.onclick = function () {
          if (kirim.disabled) return;
          kirim.disabled = true; kirim.textContent = 'Mengirim…';
          var fd = new FormData();
          fd.append('invoice_id', sel.value); fd.append('amount', angka(nom.value)); fd.append('paid_date', isi.querySelector('[data-tgl]').value);
          fd.append('sender_name', isi.querySelector('[data-nama]').value); fd.append('bukti', foto, foto.name || 'bukti.jpg'); fd.append('klien_id', idKlien());
          api('bukti', null, fd).then(function (r) { tutup(); toast('Bukti terkirim ✓ Admin akan mengecek.'); if (r.pesan) obr.gabung({ pesan: [r.pesan] }); })
            .catch(function (e) { kirim.disabled = false; kirim.textContent = 'Kirim bukti'; toast(e.message, { jenis: 'gagal' }); });
        };
      }).catch(function (e) { isi.innerHTML = '<p class="cw-sub">' + esc(e.message) + '</p>'; setTimeout(tutup, 2500); });
    });
  }

  /** 🛍️ Request barang (v44: maks. 3 barang sekali kirim, setiap barang bisa pilih s/d 5 foto, jumlah opsional). */
  function lembarRequest(obr) {
    lembar(obr.root, function (isi, tutup) {
      var MAKS = 3, MAKS_FOTO = 5;
      isi.innerHTML = '<h4>🛍️ Request barang</h4><p class="cw-sub">Hanya nama barang yang wajib. Bisa pilih s/d 5 foto per barang (maks. 3 barang sekaligus).</p>'
        + '<div data-cw-req-list style="display:flex;flex-direction:column;gap:10px;max-height:52vh;overflow-y:auto;padding-right:2px"></div>'
        + '<div style="margin-top:8px"><button type="button" class="cw-kedua" data-cw-req-tambah style="width:auto;padding:6px 12px;font-size:12.5px">+ Tambah barang</button></div>'
        + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-kirim disabled>Kirim request</button></div>';
      var list = isi.querySelector('[data-cw-req-list]'), btnTambah = isi.querySelector('[data-cw-req-tambah]'), kirim = isi.querySelector('[data-kirim]');
      function cekValid() {
        var ada = false, jmlIsi = 0;
        list.querySelectorAll('[data-cw-item]').forEach(function (box) {
          var v = box.querySelector('[data-nama]').value.trim();
          if (v.length >= 2) { ada = true; jmlIsi++; }
        });
        kirim.disabled = !ada;
        kirim.textContent = jmlIsi > 1 ? ('Kirim ' + jmlIsi + ' barang') : 'Kirim request';
      }
      function segarkanNomor() {
        var boxes = list.querySelectorAll('[data-cw-item]');
        var n = boxes.length;
        boxes.forEach(function (box, idx) {
          var head = box.querySelector('[data-cw-head]');
          var lbl = box.querySelector('[data-cw-lbl]');
          if (head) head.style.display = n > 1 ? 'flex' : 'none';
          if (lbl) lbl.textContent = 'Barang ' + (idx + 1);
        });
        btnTambah.hidden = (n >= MAKS);
        btnTambah.textContent = '+ Tambah barang' + (n > 1 ? ' (' + n + '/' + MAKS + ')' : '');
        cekValid();
      }
      function tambahKotak() {
        var boxes = list.querySelectorAll('[data-cw-item]');
        if (boxes.length >= MAKS) return;
        var div = document.createElement('div');
        div.setAttribute('data-cw-item', '1');
        div.style.cssText = 'background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:10px';
        div.innerHTML = '<div data-cw-head style="display:none;justify-content:space-between;align-items:center;margin-bottom:6px">'
          + '<b data-cw-lbl style="font-size:12px;color:#475569">Barang 1</b>'
          + '<button type="button" data-cw-hapus style="background:none;border:0;color:#DC2626;font-size:12px;font-weight:700;cursor:pointer">&times; Hapus</button></div>'
          + '<label class="cw-f" style="margin:0"><span>Nama barang *</span><input data-nama maxlength="255" placeholder="mis. Uniqlo Airism Hitam size M"></label>'
          + '<div style="display:grid;grid-template-columns:92px 1fr;gap:8px;margin-top:6px">'
          + '<label class="cw-f" style="margin:0"><span>Jml <em>(opsional)</em></span><input data-qty type="number" min="1" max="99" placeholder="1"></label>'
          + '<label class="cw-f" style="margin:0"><span>Catatan <em>(opsional)</em></span><input data-cat maxlength="300" placeholder="warna / ukuran"></label></div>'
          + '<div data-cw-thumbs style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px"></div>'
          + '<button type="button" class="cw-pil" data-foto style="margin-top:6px;padding:7px 10px;font-size:12.5px">📷 <span>Pilih foto (opsional, maks. 5 foto)</span></button><input type="file" accept="image/*" multiple hidden>';
        var nm = div.querySelector('[data-nama]'), inp = div.querySelector('input[type=file]'), btnF = div.querySelector('[data-foto]'), btnH = div.querySelector('[data-cw-hapus]'), thumbs = div.querySelector('[data-cw-thumbs]');
        div._fotoFiles = [];
        function renderThumbs() {
          thumbs.innerHTML = '';
          div._fotoFiles.forEach(function (f, fi) {
            var sp = document.createElement('span');
            sp.style.cssText = 'position:relative;display:inline-block;width:42px;height:42px;border-radius:8px;overflow:hidden;border:1px solid #CBD5E1';
            var im = document.createElement('img');
            im.style.cssText = 'width:100%;height:100%;object-fit:cover;display:block';
            try { im.src = URL.createObjectURL(f); } catch (e) {}
            var x = document.createElement('button');
            x.type = 'button'; x.innerHTML = '&times;';
            x.style.cssText = 'position:absolute;top:1px;right:1px;width:16px;height:16px;border-radius:50%;border:0;background:rgba(15,23,42,.75);color:#fff;font-size:11px;line-height:1;padding:0;cursor:pointer';
            x.onclick = function () { div._fotoFiles.splice(fi, 1); renderThumbs(); };
            sp.appendChild(im); sp.appendChild(x); thumbs.appendChild(sp);
          });
          btnF.hidden = div._fotoFiles.length >= MAKS_FOTO;
          btnF.querySelector('span').textContent = div._fotoFiles.length ? ('+ Tambah foto (' + div._fotoFiles.length + '/' + MAKS_FOTO + ')') : 'Pilih foto (opsional, maks. 5 foto)';
        }
        nm.oninput = cekValid;
        btnF.onclick = function () { inp.click(); };
        inp.onchange = function () {
          var files = Array.prototype.slice.call(inp.files || []);
          files.forEach(function (f) {
            if (div._fotoFiles.length < MAKS_FOTO && /^image\//.test(f.type) && f.size <= 8 * 1048576) {
              div._fotoFiles.push(f);
            }
          });
          inp.value = '';
          renderThumbs();
        };
        btnH.onclick = function () {
          if (list.querySelectorAll('[data-cw-item]').length <= 1) return;
          div.remove();
          segarkanNomor();
        };
        list.appendChild(div);
        segarkanNomor();
        nm.focus();
      }
      tambahKotak();
      btnTambah.onclick = tambahKotak;
      isi.querySelector('[data-tutup]').onclick = tutup;
      kirim.onclick = function () {
        if (kirim.disabled) return;
        kirim.disabled = true; kirim.textContent = 'Mengirim…';
        var fd = new FormData();
        fd.append('klien_id', idKlien());
        var idx = 0;
        list.querySelectorAll('[data-cw-item]').forEach(function (box) {
          var v = box.querySelector('[data-nama]').value.trim();
          if (v.length < 2) return;
          var qRaw = box.querySelector('[data-qty]').value.trim();
          var q = qRaw ? (parseInt(qRaw, 10) || 1) : 1;
          var c = box.querySelector('[data-cat]').value.trim();
          fd.append('item_names[' + idx + ']', v);
          fd.append('qtys[' + idx + ']', q);
          fd.append('notes[' + idx + ']', c);
          (box._fotoFiles || []).slice(0, MAKS_FOTO).forEach(function (f, fi) {
            fd.append('photos_' + idx + '[]', f, f.name || ('foto_' + idx + '_' + fi + '.jpg'));
          });
          idx++;
        });
        api('request', null, fd).then(function (r) {
          tutup();
          var jml = r.jumlah || 1;
          toast(jml > 1 ? (jml + ' barang request terkirim ✓') : 'Request terkirim ✓');
          var daftarPesan = r.pesan_banyak || (r.pesan ? [r.pesan] : []);
          if (daftarPesan.length) obr.gabung({ pesan: daftarPesan });
        }).catch(function (e) {
          kirim.disabled = false;
          cekValid();
          toast(e.message, { jenis: 'gagal' });
        });
      };
    });
  }

  /** 📍 Alamat — formulir yang sama dengan Akun Saya. */
  function lembarAlamat(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<p class="cw-sub">Memuat alamat…</p>';
      api('alamat_data').then(function (j) {
        var h = '<h4>📍 Alamat pengiriman</h4><p class="cw-sub">Sama dengan alamat di Akun Saya. Dipakai kurir J&T / Paxel / ojek.</p>';
        (j.kolom || []).forEach(function (f) {
          h += '<label class="cw-f"><span>' + esc(f.label) + (f.wajib ? ' <b class="cw-wajib">*</b>' : '') + '</span>'
            + (f.tipe === 'textarea' ? '<textarea name="' + esc(f.k) + '" rows="2" maxlength="500">' + esc(f.v) + '</textarea>' : '<input name="' + esc(f.k) + '" maxlength="190" value="' + esc(f.v) + '"' + (f.tipe === 'tel' ? ' inputmode="tel"' : '') + '>') + '</label>';
        });
        h += '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-simpan>Simpan alamat</button></div>';
        isi.innerHTML = h;
        isi.querySelector('[data-tutup]').onclick = tutup;
        var simpan = isi.querySelector('[data-simpan]');
        simpan.onclick = function () {
          simpan.disabled = true; simpan.textContent = 'Menyimpan…';
          var data = {}; isi.querySelectorAll('[name]').forEach(function (x) { data[x.name] = x.value; });
          api('alamat', null, data).then(function (r) { tutup(); toast(r.pesan || 'Alamat disimpan ✓'); obr.versi = -1; obr.opsi.segarkan && obr.opsi.segarkan(); })
            .catch(function (e) { simpan.disabled = false; simpan.textContent = 'Simpan alamat'; toast(e.message, { jenis: 'gagal' }); });
        };
      }).catch(function (e) { isi.innerHTML = '<p class="cw-sub">' + esc(e.message) + '</p>'; setTimeout(tutup, 2500); });
    });
  }

  /** ⚡ Urgent — maks. 1 email per 3 jam; pesan tetap tersimpan. */
  function lembarUrgent(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<h4>⚡ Tandai urgent?</h4><p class="cw-sub">Admin langsung dikabari lewat email dan chatmu ditaruh paling atas sampai dibalas. Tulis dulu pertanyaanmu di chat supaya admin langsung paham.</p>'
        + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-ya>⚡ Ya, urgent</button></div>';
      isi.querySelector('[data-tutup]').onclick = tutup;
      var ya = isi.querySelector('[data-ya]');
      ya.onclick = function () {
        ya.disabled = true;
        api('urgent', null, { klien_id: idKlien() }).then(function (j) { tutup(); toast(j.pesan, { jenis: 'ok' }); obr.opsi.segarkan && obr.opsi.segarkan(); })
          .catch(function (e) { ya.disabled = false; toast(e.message, { jenis: 'gagal' }); });
      };
    });
  }

  /** ✅ Paket sudah diterima → ajakan memberi ulasan (masuk menu Ulasan admin). */
  function konfirmasiDiterima(obr, invId, mid) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<h4>✅ Paket sudah kamu terima?</h4><p class="cw-sub">Terima kasih sudah belanja! Konfirmasi ini membantu kami memastikan paket sampai.</p>'
        + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Belum</button><button type="button" class="cw-utama" data-ya>Ya, sudah diterima</button></div>';
      isi.querySelector('[data-tutup]').onclick = tutup;
      var ya = isi.querySelector('[data-ya]');
      ya.onclick = function () {
        ya.disabled = true;
        api('terima', null, { invoice_id: invId }).then(function (j) {
          isi.innerHTML = '<h4>🎉 Makasih!</h4><p class="cw-sub">Mau kasih ulasan singkat? Ulasanmu dibaca admin dulu sebelum tampil di website.</p>'
            + '<div class="cw-bintang" data-bintang>' + [1, 2, 3, 4, 5].map(function (n) { return '<button type="button" data-n="' + n + '" aria-label="' + n + ' bintang">★</button>'; }).join('') + '</div>'
            + '<textarea data-ul maxlength="600" placeholder="Ceritakan pengalamanmu (min. 10 huruf)…"></textarea>'
            + '<label class="cw-cek"><input type="checkbox" data-samar> Samarkan namaku (Anonim di website)</label>'
            + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Nanti saja</button><button type="button" class="cw-utama" data-ul-kirim disabled>Kirim ulasan</button></div>';
          var n = 0, ta = isi.querySelector('[data-ul]'), kb = isi.querySelector('[data-ul-kirim]');
          var cek = function () { kb.disabled = !(n && ta.value.trim().length >= 10); };
          isi.querySelectorAll('[data-n]').forEach(function (b) { b.onclick = function () { n = +b.getAttribute('data-n'); isi.querySelectorAll('[data-n]').forEach(function (x) { x.classList.toggle('on', +x.getAttribute('data-n') <= n); }); cek(); }; });
          ta.oninput = cek;
          isi.querySelector('[data-tutup]').onclick = tutup;
          kb.onclick = function () {
            kb.disabled = true;
            api('ulasan', null, { invoice_id: invId, bintang: n, isi: ta.value.trim(), samar: isi.querySelector('[data-samar]').checked ? 1 : 0 })
              .then(function () { tutup(); toast('Ulasanmu terkirim. Terima kasih! 💜', { jenis: 'ok' }); }).catch(function (e) { kb.disabled = false; toast(e.message); });
          };
          var m = obr.cari(mid); if (m && j.kartu) { m.meta = j.kartu; obr.render(false); }
        }).catch(function (e) { ya.disabled = false; toast(e.message); });
      };
    });
  }

  // ================================================================== ADMIN: lembar-lembar dari menu "+"
  function adminTemplat(obr) {
    lembar(obr.root, function (isi, tutup) {
      var h = '<h4>Templat balasan</h4>';
      (K.templat || []).forEach(function (tp, i) { h += '<button type="button" class="cw-pil" data-i="' + i + '"><span><b>' + esc(tp[0]) + '</b><small>' + esc(tp[1]) + '</small></span></button>'; });
      if (!(K.templat || []).length) h += '<p class="cw-sub">Belum ada templat. Atur di Chat › Pengaturan.</p>';
      h += '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Tutup</button></div>';
      isi.innerHTML = h;
      isi.querySelector('[data-tutup]').onclick = tutup;
      isi.querySelectorAll('[data-i]').forEach(function (b) {
        b.onclick = function () { var tp = K.templat[+b.getAttribute('data-i')]; obr.ta.value = (obr.ta.value ? obr.ta.value + ' ' : '') + tp[1]; obr.ukurTa(); obr.segarTombol(); tutup(); obr.ta.focus(); };
      });
    });
  }

  function kirimKartuAdmin(obr, data, label) {
    obr.kirim({ jenis: 'kartu', isi: data.isi || '', meta: { kartu: data.kartu, nama: label || '' }, data: data });
  }

  function adminInvoice(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<p class="cw-sub">Memuat invoice customer…</p>';
      api('kartu_data', { t: obr.tid, jenis: 'invoice' }).then(function (j) {
        var h = '<h4>Kirim kartu invoice</h4><p class="cw-sub">Customer melihat total, dibayar, sisa + tombol Bayar.</p>';
        (j.invoice || []).forEach(function (i) { h += '<button type="button" class="cw-pil" data-id="' + i.id + '" data-no="' + esc(i.number) + '"><span><b>' + esc(i.number) + '</b><small>' + esc(i.status) + ' · total ' + esc(i.total) + (i.sisa ? ' · sisa ' + esc(i.sisa) : '') + '</small></span></button>'; });
        if (!(j.invoice || []).length) h += '<p class="cw-sub">Customer ini belum punya invoice.</p>';
        h += '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Tutup</button></div>';
        isi.innerHTML = h; isi.querySelector('[data-tutup]').onclick = tutup;
        isi.querySelectorAll('[data-id]').forEach(function (b) { b.onclick = function () { tutup(); kirimKartuAdmin(obr, { kartu: 'invoice', invoice_id: b.getAttribute('data-id') }, b.getAttribute('data-no')); }; });
      }).catch(function (e) { isi.innerHTML = '<p class="cw-sub">' + esc(e.message) + '</p>'; });
    });
  }

  function adminProduk(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<h4>Kirim produk Ready Stock</h4><input class="cw-cari-in" data-q placeholder="Cari nama barang…" autofocus><div data-hasil><p class="cw-sub">Memuat…</p></div><div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Tutup</button></div>';
      isi.querySelector('[data-tutup]').onclick = tutup;
      var hasil = isi.querySelector('[data-hasil]'), t;
      var muat = function (q) {
        api('kartu_data', { t: obr.tid, jenis: 'rs', q: q }).then(function (j) {
          var h = '';
          (j.produk || []).forEach(function (p) { h += '<button type="button" class="cw-pil" data-id="' + p.id + '" data-nama="' + esc(p.nama) + '">' + (p.foto ? '<img class="cw-pil-img" src="' + esc(p.foto) + '" alt="">' : '🛍️') + '<span><b>' + esc(p.nama) + '</b><small>' + esc(p.harga) + ' · ' + (p.stok > 0 ? 'stok ' + p.stok : 'habis') + '</small></span></button>'; });
          hasil.innerHTML = h || '<p class="cw-sub">Tidak ada produk Ready Stock yang cocok.</p>';
          hasil.querySelectorAll('[data-id]').forEach(function (b) { b.onclick = function () { tutup(); kirimKartuAdmin(obr, { kartu: 'rs', stok_id: b.getAttribute('data-id') }, b.getAttribute('data-nama')); }; });
        }).catch(function (e) { hasil.innerHTML = '<p class="cw-sub">' + esc(e.message) + '</p>'; });
      };
      isi.querySelector('[data-q]').oninput = function (e) { clearTimeout(t); t = setTimeout(function () { muat(e.target.value.trim()); }, 250); };
      muat('');
    });
  }

  function adminMintaAlamat(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<h4>📍 Minta lengkapi alamat</h4><p class="cw-sub">Customer mendapat kartu dengan tombol "Lengkapi alamat" (formulir yang sama dengan Akun Saya).</p>'
        + '<textarea data-p maxlength="300">Kak, mohon lengkapi alamat pengirimannya ya supaya paketnya bisa segera dikirim 🙏</textarea>'
        + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-ya>Kirim</button></div>';
      isi.querySelector('[data-tutup]').onclick = tutup;
      isi.querySelector('[data-ya]').onclick = function () { var p = isi.querySelector('[data-p]').value.trim(); tutup(); kirimKartuAdmin(obr, { kartu: 'alamat', pesan: p }, ''); };
    });
  }

  function adminFotoPacking(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<p class="cw-sub">Memuat…</p>';
      api('kartu_data', { t: obr.tid, jenis: 'foto_packing' }).then(function (j) {
        var h = '<h4>📸 Kirim foto packing</h4><p class="cw-sub">Foto saat paket disiapkan (sudah tampil juga di invoice customer).</p>';
        (j.invoice || []).forEach(function (i) { h += '<button type="button" class="cw-pil" data-id="' + i.id + '" data-no="' + esc(i.number) + '"' + (i.foto ? '' : ' disabled') + '><span><b>' + esc(i.number) + '</b><small>' + (i.foto ? i.foto + ' foto' : 'belum ada foto') + '</small></span></button>'; });
        h += '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Tutup</button></div>';
        isi.innerHTML = h; isi.querySelector('[data-tutup]').onclick = tutup;
        isi.querySelectorAll('[data-id]').forEach(function (b) { b.onclick = function () { tutup(); kirimKartuAdmin(obr, { kartu: 'foto_packing', invoice_id: b.getAttribute('data-id') }, b.getAttribute('data-no')); }; });
      }).catch(function (e) { isi.innerHTML = '<p class="cw-sub">' + esc(e.message) + '</p>'; });
    });
  }

  /** 🎁 Voucher dadakan / compliment. Owner: langsung terkirim. Admin lain: menunggu persetujuan Owner. */
  function adminVoucher(obr) {
    lembar(obr.root, function (isi, tutup) {
      isi.innerHTML = '<p class="cw-sub">Memuat voucher…</p>';
      api('kartu_data', { t: obr.tid, jenis: 'voucher' }).then(function (j) {
        var h = '<h4>🎁 Beri voucher</h4>' + (j.perluSetuju ? '<p class="cw-pita biru">⏳ Voucher darimu perlu persetujuan Owner dulu. Customer belum melihat apa pun sampai disetujui.</p>' : '')
          + '<div class="cw-tab"><button type="button" class="on" data-tab="baru">Buat cepat</button><button type="button" data-tab="pilih">Pilih yang ada</button></div>'
          + '<div data-panel="baru">'
          + '<div class="cw-kat" data-jenis>' + [['potongan_rp', 'Potongan Rp'], ['potongan_persen', 'Potongan %'], ['cashback', 'Cashback'], ['hadiah', 'Hadiah barang']].map(function (x, i) { return '<button type="button" data-v="' + x[0] + '" class="' + (i ? '' : 'on') + '">' + x[1] + '</button>'; }).join('') + '</div>'
          + '<label class="cw-f" data-f-nilai><span data-l-nilai>Nilai (Rp)</span><input data-nilai inputmode="numeric" placeholder="mis. 10.000"></label>'
          + '<label class="cw-f" data-f-hadiah hidden><span>Nama hadiah</span><input data-hadiah maxlength="150" placeholder="mis. 1 pcs Kitkat"></label>'
          + '<label class="cw-f"><span>Minimal belanja <em>(opsional)</em></span><input data-min inputmode="numeric" placeholder="0"></label>'
          + '<div class="cw-f"><span>Berlaku</span><div class="cw-kat" data-hari>' + [7, 14, 30].map(function (d, i) { return '<button type="button" data-v="' + d + '" class="' + (i ? '' : 'on') + '">' + d + ' hari</button>'; }).join('') + '</div></div>'
          + '</div><div data-panel="pilih" hidden>' + ((j.voucher || []).map(function (v) { return '<label class="cw-pil"><input type="radio" name="vpilih" value="' + v.id + '"><span><b>' + esc(v.nama) + '</b><small>' + esc(v.nilai) + ' · ' + esc(v.ket) + '</small></span></label>'; }).join('') || '<p class="cw-sub">Belum ada voucher aktif.</p>') + '</div>'
          + '<label class="cw-f"><span>Pesan untuk customer</span><textarea data-pesan maxlength="300">Hadiah kecil dari ' + esc(MJ.nama) + ' untukmu 💜 Terima kasih sudah belanja!</textarea></label>'
          + '<label class="cw-f"><span>Alasan (catatan internal)</span><input data-alasan maxlength="200" placeholder="mis. kompensasi barang telat"></label>'
          + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-ya>' + (j.perluSetuju ? 'Ajukan ke Owner' : 'Kirim voucher') + '</button></div>';
        isi.innerHTML = h;
        var st = { tab: 'baru', jenis: 'potongan_rp', hari: 7 };
        isi.querySelectorAll('[data-tab]').forEach(function (b) { b.onclick = function () { st.tab = b.getAttribute('data-tab'); isi.querySelectorAll('[data-tab]').forEach(function (x) { x.classList.toggle('on', x === b); }); isi.querySelector('[data-panel="baru"]').hidden = st.tab !== 'baru'; isi.querySelector('[data-panel="pilih"]').hidden = st.tab !== 'pilih'; }; });
        isi.querySelectorAll('[data-jenis] button').forEach(function (b) { b.onclick = function () {
          st.jenis = b.getAttribute('data-v'); isi.querySelectorAll('[data-jenis] button').forEach(function (x) { x.classList.toggle('on', x === b); });
          isi.querySelector('[data-l-nilai]').textContent = st.jenis === 'potongan_persen' ? 'Persen (%)' : 'Nilai (Rp)';
          isi.querySelector('[data-f-nilai]').hidden = st.jenis === 'hadiah'; isi.querySelector('[data-f-hadiah]').hidden = st.jenis !== 'hadiah';
        }; });
        isi.querySelectorAll('[data-hari] button').forEach(function (b) { b.onclick = function () { st.hari = +b.getAttribute('data-v'); isi.querySelectorAll('[data-hari] button').forEach(function (x) { x.classList.toggle('on', x === b); }); }; });
        ['[data-nilai]', '[data-min]'].forEach(function (s) { var x = isi.querySelector(s); x.oninput = function () { var n = angka(x.value); x.value = n ? n.toLocaleString('id-ID') : ''; }; });
        isi.querySelector('[data-tutup]').onclick = tutup;
        var ya = isi.querySelector('[data-ya]');
        ya.onclick = function () {
          var data = { t: obr.tid, pesan: isi.querySelector('[data-pesan]').value.trim(), alasan: isi.querySelector('[data-alasan]').value.trim(), klien_id: idKlien() };
          if (st.tab === 'pilih') { var r = isi.querySelector('input[name=vpilih]:checked'); if (!r) { toast('Pilih vouchernya dulu.'); return; } data.voucher_id = r.value; }
          else { data.jenis = st.jenis; data.nilai = angka(isi.querySelector('[data-nilai]').value); data.hadiah = isi.querySelector('[data-hadiah]').value.trim(); data.min = angka(isi.querySelector('[data-min]').value); data.hari = st.hari;
                 if (st.jenis !== 'hadiah' && !data.nilai) { toast('Isi nilai vouchernya.'); return; } if (st.jenis === 'hadiah' && !data.hadiah) { toast('Isi nama hadiahnya.'); return; } }
          ya.disabled = true; ya.textContent = 'Memproses…';
          api('voucher', null, data).then(function (r) { tutup(); toast(r.pesan, { jenis: 'ok' }); if (r.chat) obr.gabung({ pesan: [r.chat] }); })
            .catch(function (e) { ya.disabled = false; ya.textContent = j.perluSetuju ? 'Ajukan ke Owner' : 'Kirim voucher'; toast(e.message, { jenis: 'gagal' }); });
        };
      }).catch(function (e) { isi.innerHTML = '<p class="cw-sub">' + esc(e.message) + '</p>'; });
    });
  }

  /** 🧾 Jadikan order dari pesan customer (admin mengisi harga). */
  function adminJadikanOrder(obr, m) {
    lembar(obr.root, function (isi, tutup) {
      var nama = String(m.isi || '').split('\n')[0].slice(0, 200);
      isi.innerHTML = '<h4>🧾 Jadikan order</h4><p class="cw-sub">Dicatat ke invoice trip berjalan customer ini (urutan input tetap terjaga).</p>'
        + '<label class="cw-f"><span>Nama barang</span><input data-nama maxlength="255" value="' + esc(nama) + '"></label>'
        + '<div class="cw-dua"><label class="cw-f"><span>Jumlah</span><input data-qty inputmode="numeric" value="1"></label><label class="cw-f"><span>Harga satuan (Rp)</span><input data-harga inputmode="numeric" placeholder="mis. 45.000" autofocus></label></div>'
        + '<label class="cw-cek"><input type="checkbox" data-kabari checked> Kabari customer di chat (kartu "Pesanan dicatat")</label>'
        + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-tutup>Batal</button><button type="button" class="cw-utama" data-ya>Catat order</button></div>';
      var h = isi.querySelector('[data-harga]'); h.oninput = function () { var n = angka(h.value); h.value = n ? n.toLocaleString('id-ID') : ''; };
      isi.querySelector('[data-tutup]').onclick = tutup;
      var ya = isi.querySelector('[data-ya]');
      ya.onclick = function () {
        var d = { t: obr.tid, pesan_id: m.id, nama: isi.querySelector('[data-nama]').value.trim(), qty: angka(isi.querySelector('[data-qty]').value), harga: angka(h.value), kabari: isi.querySelector('[data-kabari]').checked ? 1 : 0, klien_id: idKlien() };
        if (!d.nama || !d.qty) { toast('Isi nama barang & jumlahnya.'); return; }
        ya.disabled = true; ya.textContent = 'Mencatat…';
        api('jadikan_order', null, d).then(function (r) { tutup(); toast(r.pesan, { jenis: 'ok' }); if (r.chat) obr.gabung({ pesan: [r.chat] }); })
          .catch(function (e) { ya.disabled = false; ya.textContent = 'Catat order'; toast(e.message, { jenis: 'gagal' }); });
      };
    });
  }

  /** Menu "+": laptop = menu kecil di atas tombol; HP = lembar dari bawah. Pilihan yang tidak relevan disembunyikan. */
  function bukaMenu(obr, daftar) {
    lembar(obr.root, function (isi, tutup) {
      var h = '<div class="cw-menu-grid">';
      daftar.forEach(function (x, i) { h += '<button type="button" class="cw-menu-btn' + (x.bahaya ? ' urgent' : '') + '" data-i="' + i + '"><span class="cw-menu-ik">' + x.ik + '</span><span>' + esc(x.label) + (x.ket ? '<small>' + esc(x.ket) + '</small>' : '') + '</span></button>'; });
      h += '</div>';
      isi.innerHTML = h;
      isi.querySelectorAll('[data-i]').forEach(function (b) { b.onclick = function () { tutup(); daftar[+b.getAttribute('data-i')].fn(obr); }; });
    }, { menu: true });
  }

  function menuCustomer(obr) {
    var m = K.menu || [];
    var d = [{ ik: '📷', label: 'Foto', ket: 'kirim gambar', fn: function (o) { o.pilihFoto(); } }];
    if (m.indexOf('tanya') >= 0) d.push({ ik: '📦', label: 'Tanya soal pesanan', ket: 'pilih barang di invoice', fn: function (o) { lembarTanya(o, 0); } });
    if (m.indexOf('bukti') >= 0) d.push({ ik: '💳', label: 'Kirim bukti bayar', ket: 'transfer / QRIS', fn: lembarBukti });
    if (m.indexOf('request') >= 0) d.push({ ik: '🛍️', label: 'Request barang', ket: 'titip barang baru', fn: lembarRequest });
    if (m.indexOf('alamat') >= 0) d.push({ ik: '📍', label: 'Alamat', ket: 'alamat pengiriman', fn: lembarAlamat });
    if (m.indexOf('urgent') >= 0) d.push({ ik: '⚡', label: 'Urgent', ket: 'minta segera dibalas', bahaya: true, fn: lembarUrgent });
    bukaMenu(obr, d);
  }

  function menuAdmin(obr) {
    var b = K.boleh || {};
    var d = [{ ik: '📷', label: 'Foto', fn: function (o) { o.pilihFoto(); } }, { ik: '💬', label: 'Templat balasan', fn: adminTemplat }];
    if (b.invoice) d.push({ ik: '🧾', label: 'Kartu invoice', ket: 'tombol Bayar / Lihat', fn: adminInvoice });
    if (b.rs) d.push({ ik: '🛍️', label: 'Produk Ready Stock', ket: 'tombol Beli', fn: adminProduk });
    if (b.voucher) d.push({ ik: '🎁', label: 'Voucher', ket: b.voucherSetuju ? 'perlu persetujuan Owner' : 'compliment / dadakan', fn: adminVoucher });
    d.push({ ik: '📍', label: 'Minta lengkapi alamat', fn: adminMintaAlamat });
    d.push({ ik: '📸', label: 'Foto packing', ket: 'kirim ke customer', fn: adminFotoPacking });
    bukaMenu(obr, d);
  }

  // ================================================================== PENGULANG "ADA YANG BARU?"
  var daftarPengulang = [];
  function Pengulang(fungsi) { this.f = fungsi; this.jalan = false; this.aborter = null; this.timer = null; daftarPengulang.push(this); }
  Pengulang.prototype.mulai = function () { if (this.jalan) return; this.jalan = true; this.putar(0); };
  Pengulang.prototype.henti = function () { this.jalan = false; clearTimeout(this.timer); if (this.aborter) try { this.aborter.abort(); } catch (e) {} };
  function batalkanSemuaPollNavigasi() {
    daftarPengulang.forEach(function (p) {
      clearTimeout(p.timer);
      if (p.aborter) { try { p.aborter.abort(); } catch (e) {} }
    });
  }
  window.addEventListener('beforeunload', batalkanSemuaPollNavigasi);
  window.addEventListener('pagehide', batalkanSemuaPollNavigasi);
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    var href = a.getAttribute('href') || '';
    if (href && href.charAt(0) !== '#' && !a.hasAttribute('download') && a.target !== '_blank' && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
      batalkanSemuaPollNavigasi();
    }
  }, true);
  Pengulang.prototype.segera = function () { if (!this.jalan) return; clearTimeout(this.timer); if (this.aborter) try { this.aborter.abort(); } catch (e) {} this.putar(0); };
  Pengulang.prototype.putar = function (jeda) {
    var s = this;
    clearTimeout(this.timer);
    this.timer = setTimeout(function () {
      if (!s.jalan) return;
      s.aborter = window.AbortController ? new AbortController() : null;
      s.f(s.aborter ? s.aborter.signal : null).then(function (berikut) { s.salah = 0; if (s.jalan) s.putar(berikut || 0); })
        .catch(function (e) {
          if (e && e.name === 'AbortError') return;
          s.salah = (s.salah || 0) + 1;
          if (e && e.sesi) { s.jalan = false; return; }
          if (s.jalan) s.putar(Math.min(30000, 2000 * s.salah));   // sinyal putus: coba lagi pelan-pelan
        });
    }, jeda);
  };

  // ================================================================== JENDELA MENGAMBANG (customer & widget admin)
  /**
   * HP: lembar ±74% tinggi layar, lebar hampir penuh, sudut membulat, bagian atas halaman tetap terlihat (diredupkan).
   *     Tutup dengan ×, ketuk di luar, atau geser ke bawah. Menyesuaikan saat keyboard muncul.
   * Laptop: jendela ±360×520 di kanan bawah dengan tombol – (kecilkan ke gelembung) dan ×.
   */
  function Jendela(root, panel, onTutup) {
    var latar = el('div', 'cw-latar'); latar.hidden = true; root.insertBefore(latar, panel);
    latar.addEventListener('click', function () { onTutup(); });
    this.latar = latar; this.panel = panel;
    var self = this;
    // geser ke bawah dari kepala untuk menutup (HP)
    var y0 = null, dy = 0;
    panel.addEventListener('touchstart', function (e) {
      if (!HP() || !e.target.closest('.cw-kepala') || e.target.closest('button,a')) return;
      y0 = e.touches[0].clientY; dy = 0; panel.style.transition = 'none';
    }, { passive: true });
    panel.addEventListener('touchmove', function (e) {
      if (y0 === null) return;
      dy = Math.max(0, e.touches[0].clientY - y0);
      panel.style.transform = 'translateY(' + dy + 'px)';
    }, { passive: true });
    panel.addEventListener('touchend', function () {
      if (y0 === null) return;
      panel.style.transition = ''; panel.style.transform = '';
      if (dy > 90) onTutup();
      y0 = null;
    }, { passive: true });
    var sesuai = function () { self.sesuaikan(); };
    if (window.visualViewport) { window.visualViewport.addEventListener('resize', sesuai); window.visualViewport.addEventListener('scroll', sesuai); }
    window.addEventListener('resize', sesuai);
    panel.addEventListener('focusin', function () { setTimeout(sesuai, 60); setTimeout(sesuai, 240); });
    panel.addEventListener('focusout', function () { setTimeout(sesuai, 100); setTimeout(sesuai, 300); });
  }
  Jendela.prototype.buka = function () {
    this.panel.hidden = false; this.latar.hidden = !HP();
    if (HP()) document.documentElement.classList.add('cw-kunci');
    this.sesuaikan();
  };
  Jendela.prototype.tutup = function () {
    this.panel.hidden = true; this.latar.hidden = true;
    document.documentElement.classList.remove('cw-kunci');
    this.panel.classList.remove('cw-kb-aktif');
    this.panel.style.height = ''; this.panel.style.bottom = ''; this.panel.style.top = '';
  };
  Jendela.prototype.sesuaikan = function () {
    var p = this.panel;
    if (p.hidden) return;
    this.latar.hidden = !HP();
    if (!HP()) {
      p.classList.remove('cw-kb-aktif');
      p.style.height = ''; p.style.bottom = ''; p.style.top = '';
      document.documentElement.classList.remove('cw-kunci');
      return;
    }
    document.documentElement.classList.add('cw-kunci');
    var vv = window.visualViewport;
    var tinggiPenuh = Math.max(window.innerHeight || 0, document.documentElement.clientHeight || 0, screen ? (screen.availHeight || 0) * 0.75 : 0);
    var tinggiTampak = vv ? vv.height : window.innerHeight;
    var offsetTop = vv ? Math.max(0, vv.offsetTop) : 0;
    var fokusInput = p.contains(document.activeElement) && /^(TEXTAREA|INPUT|SELECT)$/.test(document.activeElement.tagName);
    var keyboard = fokusInput || (vv && (tinggiPenuh - tinggiTampak > 90 || offsetTop > 20));
    if (keyboard) {
      p.classList.add('cw-kb-aktif');
      var topPx = Math.max(6, Math.round(offsetTop + 6));
      var hKb = Math.max(240, Math.round(tinggiTampak - 12));
      p.style.top = topPx + 'px';
      p.style.bottom = 'auto';
      p.style.height = hKb + 'px';
      var areaIsi = p.querySelector('.cw-isi');
      if (areaIsi) {
        requestAnimationFrame(function () { areaIsi.scrollTop = areaIsi.scrollHeight; });
      }
    } else {
      p.classList.remove('cw-kb-aktif');
      p.style.top = '';
      p.style.bottom = '';
      p.style.height = Math.min(640, Math.round((window.innerHeight || tinggiTampak) * 0.80)) + 'px';
    }
  };

  // ================================================================== MODE CUSTOMER
  function modeCustomer() {
    var kunciBuka = 'cw-buka-' + K.cid, kunciDraf = 'cw-draf-' + K.cid;
    var root = el('div', 'cw'); document.body.appendChild(root);
    var fab = el('button', 'cw-fab'); fab.type = 'button'; fab.setAttribute('aria-label', K.judulTombol || 'Hello MinJi');
    fab.innerHTML = IKON.chat + '<span class="cw-titik" hidden>0</span><i class="cw-on"></i><span class="cw-fab-tip" aria-hidden="true">' + esc(K.judulTombol || 'Hello MinJi') + ' 👋</span>';
    root.appendChild(fab);
    var panel = el('div', 'cw-panel'); panel.hidden = true; panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', 'Chat dengan ' + MJ.nama); root.appendChild(panel);
    var jendela = new Jendela(root, panel, function () { tutup(); });
    var obr = new Obrolan(panel, {
      tutup: true, kecil: true, drafKunci: kunciDraf, menu: menuCustomer,
      kosong: '<div class="cw-kosong"><span class="cw-ava cw-ava-besar">' + avaMinji(false) + '</span><b>Halo, ' + esc(K.nama) + '! 👋</b>Aku ' + esc(MJ.nama) + '. Ada yang bisa dibantu? Tulis pesanmu di bawah, atau ketuk <b>+</b> untuk tanya soal pesanan, kirim bukti bayar, dan lainnya.</div>',
      sesiHabis: function () { toast('Sesi berakhir. Muat ulang halaman lalu masuk lagi dengan PIN.'); },
      segarkan: function () { obr.versi = -1; pengulang.segera(); },
      terkirim: function () { if (window.MJIPwa && window.MJIPwa.setelahChat) window.MJIPwa.setelahChat(obr); }
    });
    var draf = ss(kunciDraf); if (draf) { obr.ta.value = draf; obr.segarTombol(); }
    var belum = +K.belum || 0, status = K.status || {}, sudahMuat = false;
    // tip "Hello MinJi 👋" sekali per sesi
    if (!ss('cw-tip')) { ss('cw-tip', '1'); setTimeout(function () { fab.classList.add('tip'); setTimeout(function () { fab.classList.remove('tip'); }, 4200); }, 1200); }

    function aturStatus(s) {
      status = s || status;
      var mati = status.aktif === false;
      obr.aturKepala(MJ.nama, mati ? 'Chat sedang tidak tersedia' : (status.teks + (status.online && status.sub ? ' · ' + status.sub : '')), mati ? false : !!status.online, avaMinji(false));
      fab.querySelector('.cw-on').className = 'cw-on' + (status.online && !mati ? '' : ' off');
      var pita = obr.pita;
      if (mati) {
        pita.className = 'cw-pita'; pita.innerHTML = 'Chat sedang tidak tersedia untuk sementara.' + (status.wa ? ' Untuk hal urgent: <a href="' + esc(status.wa) + '" target="_blank" rel="noopener">WhatsApp admin</a>' : '');
        pita.hidden = false; obr.tulis.hidden = true;
      } else if (!status.online) {
        pita.className = 'cw-pita'; pita.innerHTML = esc(status.sub || '') + ' Butuh cepat? Ketuk <b>+</b> lalu <b>⚡ Urgent</b>.';
        pita.hidden = false; obr.tulis.hidden = false;
      } else { pita.hidden = true; obr.tulis.hidden = false; }
    }
    function aturTitik(n) {
      belum = n; var t = fab.querySelector('.cw-titik');
      t.hidden = !n; t.textContent = n > 9 ? '9+' : n;
      document.querySelectorAll('[data-chat-badge-cust]').forEach(function (b) { b.hidden = !n; b.textContent = n > 9 ? '9+' : n; });
    }
    aturStatus(status); aturTitik(belum);

    function terbuka() { return !panel.hidden; }
    panelTerbuka = terbuka;
    function buka(fokus) {
      jendela.buka(); root.classList.add('cw-buka'); ss(kunciBuka, '1');
      judulBaru(0);
      if (!sudahMuat) {
        sudahMuat = true;
        obr.isi.innerHTML = '<div class="cw-kosong">Memuat…</div>';
        api('buka').then(function (j) { obr.setel(j); aturStatus(j.status); aturTitik(0); obr.tandaiBaca(); pengulang.segera(); })
          .catch(function (e) { sudahMuat = false; obr.isi.innerHTML = '<div class="cw-kosong">' + esc(e.message) + '</div>'; });
      } else { obr.render(true); obr.tandaiBaca(); aturTitik(0); }
      pengulang.mulai(); pengulang.segera();
      if (fokus !== false && MOUSE() && !HP()) setTimeout(function () { obr.ta.focus(); }, 80);
      return obr;
    }
    function tutup() {
      jendela.tutup(); root.classList.remove('cw-buka'); ss(kunciBuka, null);
      if (document.activeElement && panel.contains(document.activeElement)) document.activeElement.blur();
      pengulang.segera();
    }
    fab.addEventListener('click', function () { buka(); });
    panel.querySelector('[data-tutup]').addEventListener('click', function () { obr.aturBalas(null); tutup(); });
    var kecil = panel.querySelector('[data-kecil]'); if (kecil) kecil.addEventListener('click', tutup);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && terbuka() && !panel.querySelector('.cw-lembar')) tutup(); });

    // tombol dari halaman lain: [data-chat-buka], [data-chat-tanya="invoiceId"], [data-chat-rs="stokId"] (Tanya MinJi soal produk)
    document.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-chat-buka],[data-chat-tanya],[data-chat-rs],[data-chat-menu]');
      if (!b) return;
      e.preventDefault(); buka(false);
      if (b.hasAttribute('data-chat-tanya')) { var inv = +b.getAttribute('data-chat-tanya') || 0; setTimeout(function () { lembarTanya(obr, inv); }, 150); }
      if (b.hasAttribute('data-chat-rs')) kirimKartuProduk(+b.getAttribute('data-chat-rs'));
      if (b.hasAttribute('data-chat-menu')) { var mm = b.getAttribute('data-chat-menu'); setTimeout(function () { ({ bukti: lembarBukti, request: lembarRequest, alamat: lembarAlamat, urgent: lembarUrgent })[mm] && ({ bukti: lembarBukti, request: lembarRequest, alamat: lembarAlamat, urgent: lembarUrgent })[mm](obr); }, 150); }
    });
    /** "💬 Tanya MinJi" di halaman Ready Stock: kirim kartu produk ke chat (sekali per produk per sesi). */
    function kirimKartuProduk(id) {
      if (!id) return;
      var kunci = 'cw-rs-' + id;
      if (ss(kunci)) { setTimeout(function () { obr.ta.focus(); }, 300); return; }
      ss(kunci, '1');
      var tunggu = function () { if (!sudahMuat || obr.versi < 0) return setTimeout(tunggu, 200); obr.kirim({ jenis: 'kartu', isi: '', meta: { kartu: 'rs', nama: '' }, data: { kartu: 'rs', stok_id: id } }); if (MOUSE()) obr.ta.focus(); };
      setTimeout(tunggu, 200);
    }
    window.MJIChat = { buka: buka, obr: obr };

    var pengulang = new Pengulang(function (sinyal) {
      var tunggu = terbuka() && !document.hidden && sudahMuat;
      return api('poll', { v: tunggu ? obr.versi : -2, akhir: obr.akhir, tunggu: tunggu ? 1 : 0, ringan: tunggu ? 0 : 1 }, null, sinyal).then(function (j) {
        if (j.status) aturStatus(j.status);
        var t = j.thread || {};
        if (terbuka() && sudahMuat) {
          var baru = obr.gabung(j);
          if (baru) { bunyi(); if (document.hidden) judulBaru(baru); }
          if (!document.hidden) obr.tandaiBaca();
        } else {
          if ((t.unread || 0) > belum) { bunyi(); judulBaru(t.unread); }
          aturTitik(t.unread || 0);
          if (t.versi !== undefined && t.versi !== obr.versi) { obr.versi = -1; sudahMuat = false; }   // muat ulang saat dibuka
        }
        if (j.hemat) return 5000;
        if (!terbuka()) return document.hidden ? 45000 : 12000;
        if (document.hidden) return 30000;
        return t.versi ? 3000 : 8000;
      });
    });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) pengulang.segera(); });
    pengulang.mulai();
    var awal = /[?&]chat=1\b/.test(location.search), rsAwal = (location.search.match(/[?&]chat_rs=(\d+)/) || [])[1];
    if (ss(kunciBuka) === '1' || awal || rsAwal) { buka(false); if (rsAwal) kirimKartuProduk(+rsAwal); }
  }

  // ================================================================== MODE ADMIN
  function DaftarAdmin(wadah, pilih) {
    var self = this;
    this.wadah = wadah; this.pilih = pilih; this.data = []; this.aktif = 0; this.belumSaja = false; this.q = ''; this.hasilPesan = [];
    wadah.innerHTML = '<div class="cw-aksi-daftar"><button type="button" class="cw-btn-baru" data-pilih-cust title="Pilih customer dari database untuk mulai chat">➕ Chat Baru</button><button type="button" class="cw-btn-multi" data-multi-cust title="Buat percakapan multi-customer untuk pengumuman dadakan barang">📢 Multi-Cust</button></div><div class="cw-cari"><input type="search" placeholder="Cari nama / nomor / isi chat…" aria-label="Cari percakapan atau isi chat"><button type="button" data-belum>Belum dibaca</button></div><div class="cw-daftar" role="list"></div>';
    var btnPC = wadah.querySelector('[data-pilih-cust]');
    if (btnPC) btnPC.addEventListener('click', function () { if (self.onPilihCust) self.onPilihCust(); });
    var btnMC = wadah.querySelector('[data-multi-cust]');
    if (btnMC) btnMC.addEventListener('click', function () { if (self.onMultiCust) self.onMultiCust(); });
    this.list = wadah.querySelector('.cw-daftar');
    var t;
    wadah.querySelector('input').addEventListener('input', function (e) { clearTimeout(t); var v = e.target.value.trim(); t = setTimeout(function () { self.q = v; self.muat(); }, 280); });
    wadah.querySelector('[data-belum]').addEventListener('click', function (e) { self.belumSaja = !self.belumSaja; e.target.classList.toggle('on', self.belumSaja); self.muat(); });
    this.list.addEventListener('click', function (e) {
      var mn = e.target.closest('[data-menu-t]'); if (mn) { e.stopPropagation(); self.menu(+mn.getAttribute('data-menu-t')); return; }
      var hp = e.target.closest('[data-hasil]'); if (hp) { self.pilih(+hp.getAttribute('data-t'), hp.getAttribute('data-nama'), +hp.getAttribute('data-hasil')); return; }
      var b = e.target.closest('[data-t]'); if (b) self.pilih(+b.getAttribute('data-t'), b.getAttribute('data-nama'));
    });
    // HP: tekan lama pada percakapan = menu (Tandai belum dibaca)
    var tl = null;
    this.list.addEventListener('touchstart', function (e) { var b = e.target.closest('[data-t]'); if (!b || b.hasAttribute('data-hasil')) return; tl = setTimeout(function () { tl = null; getar(12); self.menu(+b.getAttribute('data-t')); }, 520); }, { passive: true });
    ['touchend', 'touchmove', 'touchcancel'].forEach(function (n) { self.list.addEventListener(n, function () { if (tl) { clearTimeout(tl); tl = null; } }, { passive: true }); });
    this.list.addEventListener('contextmenu', function (e) { var b = e.target.closest('[data-t]'); if (b && !b.hasAttribute('data-hasil')) { e.preventDefault(); } });
  }
  DaftarAdmin.prototype.muat = function () {
    var self = this;
    var p1 = api('daftar', { q: this.q, belum: this.belumSaja ? 1 : 0 });
    var p2 = this.q.length >= 3 ? api('cari', { q: this.q }).catch(function () { return { hasil: [] }; }) : Promise.resolve({ hasil: [] });
    return Promise.all([p1, p2]).then(function (r) { self.hasilPesan = r[1].hasil || []; self.isi(r[0].daftar || [], true); });
  };
  DaftarAdmin.prototype.menu = function (tid) {
    var self = this, r = null;
    this.data.forEach(function (x) { if (x.id === tid) r = x; });
    if (!r) return;
    lembar(this.wadah, function (isi, tutup) {
      isi.innerHTML = '<h4>' + esc(r.nama) + '</h4>'
        + '<button type="button" class="cw-pil" data-a="belum">● <span>Tandai belum dibaca<small>terlihat oleh semua admin · tidak mengubah "Dilihat" di customer</small></span></button>'
        + (r.bot ? '<button type="button" class="cw-pil" data-a="beres">✓ <span>Tandai beres<small>sudah dijawab otomatis, tidak perlu balasan</small></span></button>' : '')
        + '<a class="cw-pil" href="' + esc(K.api.halaman + (K.api.halaman.indexOf('?') >= 0 ? '&' : '?') + 't=' + r.id) + '">⤢ <span>Buka di halaman Chat</span></a>'
        + '<div class="cw-tombol"><button type="button" class="cw-kedua" data-a="tutup">Tutup</button></div>';
      isi.addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]'); if (!b) return;
        var a = b.getAttribute('data-a'); tutup();
        if (a === 'belum' || a === 'beres') api(a, null, { t: r.id }).then(function (j) { toast(a === 'belum' ? 'Ditandai belum dibaca' : 'Ditandai beres ✓', { jenis: 'ok' }); self.onUbah && self.onUbah(j, r.id, a); self.muat(); }).catch(function (er) { toast(er.message); });
      });
    });
  };
  DaftarAdmin.prototype.isi = function (d, dariCari) {
    if (!dariCari && (this.q || this.belumSaja)) return;   // sedang mencari: jangan ditimpa daftar umum
    this.data = d;
    var h = '', self = this;
    if (!d.length && !this.hasilPesan.length) h = '<div class="cw-kosong">' + (this.q || this.belumSaja ? 'Tidak ada yang cocok.' : 'Belum ada percakapan.<br>Chat customer akan muncul di sini.') + '</div>';
    if (this.hasilPesan.length && d.length) h += '<div class="cw-daftar-judul">Percakapan</div>';
    d.forEach(function (r) {
      var cuplik = r.ketik ? '<i>sedang mengetik…</i>' : (r.dari === 'admin' ? esc((r.oleh || 'Admin') + ': ') : '') + esc(r.teks);
      var tag = '';
      if (r.urgent) tag += '<i class="cw-tag-urgent">⚡ URGENT</i>';
      if (r.rs) tag += '<i class="cw-tag-rs">🛍️ Ready Stock</i>';
      if (r.bot) tag += '<i class="cw-tag-bot">🤖 dijawab otomatis</i>';
      if (r.manual) tag += '<i class="cw-tag-manual" title="Ditandai belum dibaca oleh ' + esc(r.manual_by) + '">● ' + esc(r.manual_by || 'admin') + '</i>';
      if (r.proses) tag += '<i class="cw-tag-proses">✍️ ' + esc(r.proses) + ' membalas…</i>';
      if (r.tanya) tag += '<i class="cw-q">📦 ' + r.tanya + '</i>';
      h += '<div class="cw-item-wrap"><button type="button" class="cw-item' + (r.unread || r.manual ? ' baru' : '') + (r.urgent ? ' urgent' : '') + (r.id === self.aktif ? ' on' : '') + '" data-t="' + r.id + '" data-nama="' + esc(r.nama) + '" role="listitem">'
        + '<span class="cw-ava">' + esc(inisial(r.nama)) + (r.online ? '<i class="cw-on"></i>' : '') + '</span>'
        + '<span class="cw-tengah"><b>' + esc(r.nama) + '</b><small>' + cuplik + '</small>' + (tag ? '<span class="cw-tag-baris">' + tag + '</span>' : '') + '</span>'
        + '<span class="cw-kanan"><span>' + esc(r.jam) + '</span>' + (r.unread ? '<i class="cw-n">' + r.unread + '</i>' : (r.manual ? '<i class="cw-n cw-n-titik" aria-label="Ditandai belum dibaca"></i>' : '')) + '</span></button>'
        + '<button type="button" class="cw-item-menu" data-menu-t="' + r.id + '" aria-label="Menu percakapan ' + esc(r.nama) + '">' + IKON.titik + '</button></div>';
    });
    if (this.hasilPesan.length) {
      h += '<div class="cw-daftar-judul">Pesan yang cocok (' + this.hasilPesan.length + ')</div>';
      var q = this.q.toLowerCase();
      this.hasilPesan.forEach(function (x) {
        var c = esc(x.cuplikan), i = x.cuplikan.toLowerCase().indexOf(q);
        if (i >= 0) c = esc(x.cuplikan.slice(0, i)) + '<mark>' + esc(x.cuplikan.slice(i, i + q.length)) + '</mark>' + esc(x.cuplikan.slice(i + q.length));
        h += '<button type="button" class="cw-item cw-hasil" data-t="' + x.t + '" data-nama="' + esc(x.nama) + '" data-hasil="' + x.id + '"><span class="cw-tengah"><b>' + esc(x.nama) + ' <small class="cw-jam-kecil">' + esc(x.jam) + '</small></b><small>' + (x.dari ? esc(x.dari) + ': ' : '') + c + '</small></span></button>';
      });
    }
    this.list.innerHTML = h;
  };

  function modeAdmin() {
    var root = el('div', 'cw'); var g = -1, belum = +K.belum || 0;
    var obr = null, tid = 0, namaT = '', pengulang, info = null, cidT = 0;
    var wadahObrolan, kolomInfo, penuhEl, jendela;

    function pasangObrolan(wadah, denganKembali) {
      obr = new Obrolan(wadah, {
        kembali: denganKembali, tutup: !PENUH, kecil: !PENUH, menu: menuAdmin,
        kosong: '<div class="cw-kosong">Belum ada pesan.<br>Kirim pesan pertama ke customer ini.</div>',
        segarkan: function () { obr.versi = -1; pengulang.segera(); },
        terkirim: function () { muatInfoNanti(); },
        keadaan: function (t) { aturAlatKepala(t); }
      });
      // balasan cepat (chip)
      (K.templat || []).slice(0, 8).forEach(function (tp) {
        var c = el('button', 'cw-chip'); c.type = 'button'; c.textContent = tp[0]; c.title = tp[1];
        c.addEventListener('click', function () { obr.ta.value = (obr.ta.value ? obr.ta.value + ' ' : '') + tp[1]; obr.ukurTa(); obr.segarTombol(); obr.ta.focus(); });
        obr.chips.appendChild(c);
      });
      var kb = wadah.querySelector('[data-kembali]');
      if (kb) kb.addEventListener('click', function () { tampilDaftar(); });
      var tt = wadah.querySelector('[data-tutup]'); if (tt) tt.addEventListener('click', tutupPanel);
      var kc = wadah.querySelector('[data-kecil]'); if (kc) kc.addEventListener('click', tutupPanel);
      return obr;
    }
    /** Tombol di kepala percakapan: Tandai belum dibaca, Tandai beres (bila bot sudah menjawab), info (layar sempit). */
    function aturAlatKepala(t) {
      if (!obr) return;
      var alat = obr.kepala.querySelector('[data-alat]');
      var adaBot = obr.pesan.some(function (m) { return m.bot; }) && (t.unread > 0);
      var h = (adaBot ? '<button type="button" class="cw-kepala-btn" data-beres title="Sudah dijawab otomatis, tidak perlu balasan">✓ Beres</button>' : '')
        + '<button type="button" class="cw-kepala-btn ungu" data-tbelum title="Tandai belum dibaca (terlihat semua admin)" aria-label="Tandai belum dibaca"><span class="cw-titik-ungu"></span><span class="cw-hanya-lebar">Belum dibaca</span></button>'
        + (PENUH ? '<button type="button" class="cw-ikonbtn cw-info-btn" data-infobtn title="Data customer" aria-label="Data customer">ⓘ</button>' : '');
      if (alat.getAttribute('data-h') === h) return;
      alat.setAttribute('data-h', h); alat.innerHTML = h;
      var be = alat.querySelector('[data-beres]');
      if (be) be.onclick = function () { be.disabled = true; api('beres', null, { t: tid }).then(function (j) { toast('Ditandai beres ✓', { jenis: 'ok' }); aturTitik(j.belum || 0); daftar && daftar.muat(); }).catch(function (e) { be.disabled = false; toast(e.message); }); };
      alat.querySelector('[data-tbelum]').onclick = function () {
        var t0 = tid;
        api('belum', null, { t: t0 }).then(function (j) {
          aturTitik(j.belum || 0);
          obr.jedaBaca = true;   // jangan langsung dibaca lagi oleh layar ini
          tampilDaftar();
          toast('Ditandai belum dibaca', { jenis: 'ok' });
        }).catch(function (e) { toast(e.message); });
      };
      var ib = alat.querySelector('[data-infobtn]'); if (ib) ib.onclick = function () { penuhEl.classList.toggle('tampil-info'); };
    }
    var tInfo;
    function muatInfoNanti() { clearTimeout(tInfo); tInfo = setTimeout(function () { if (info && tid) bukaInfo(); }, 1500); }

    function bukaPercakapan(t, nama, lompat) {
      tid = t; namaT = nama || '';
      if (PENUH) {
        penuhEl.classList.add('ada-percakapan');
        pasangObrolan(wadahObrolan, true);
        history.replaceState(null, '', K.api.halaman + (K.api.halaman.indexOf('?') >= 0 ? '&' : '?') + 't=' + t);
      } else {
        panelIsi.innerHTML = ''; var w = el('div', 'cw-isi-panel'); panelIsi.appendChild(w);
        pasangObrolan(w, true);
      }
      if (daftar) { daftar.aktif = t; daftar.isi(daftar.data, true); }
      obr.tid = t; obr.versi = -1; obr.pesan = []; obr.tandaBaca = 0; obr.opsi.namaLawan = namaT;
      obr.aturKepala(namaT || 'Customer', 'Memuat…', null);
      obr.isi.innerHTML = '<div class="cw-kosong">Memuat…</div>';
      api('buka', { t: t }).then(function (j) {
        if (tid !== t) return;
        namaT = j.customer.nama; obr.opsi.namaLawan = namaT; cidT = j.customer.id;
        obr.aturKepala(namaT, (j.thread.online ? 'Sedang aktif di website' : 'Customer') + (j.customer.kode ? ' · ' + j.customer.kode : ''), !!j.thread.online);
        obr.setel(j); obr.tandaiBaca();
        if (kolomInfo) isiInfo(j.customer);
        pengulang.segera();
        if (lompat) obr.lompatKe(lompat);
        else if (MOUSE() && !HP()) obr.ta.focus();
      }).catch(function (e) { obr.isi.innerHTML = '<div class="cw-kosong">' + esc(e.message) + '</div>'; });
    }
    function bukaInfo() { return api('buka', { t: tid }).then(function (j) { if (kolomInfo) isiInfo(j.customer); }).catch(function () {}); }
    function isiInfo(c) {
      info = c;
      var h = '<div class="cw-kepala" style="border:0;padding:0 0 8px"><span class="cw-ava">' + esc(inisial(c.nama)) + '</span><span class="cw-nama"><b>' + esc(c.nama) + '</b><small>' + esc(c.kode) + '</small></span></div>';
      if (c.kebiasaan) h += '<div class="kb-bayar kb-' + esc(c.kebiasaan.kode) + '" title="' + esc(c.kebiasaan.ket) + '">' + esc(c.kebiasaan.label) + '</div>';
      h += '<div>📱 ' + esc(c.wa || '—') + (c.kota ? '<br>📍 ' + esc(c.kota) : '') + (c.tiktok ? '<br>🎵 @' + esc(c.tiktok) : '') + '</div>';
      h += '<p><a href="' + esc(c.url) + '" target="_blank" rel="noopener">Buka halaman customer →</a></p>';
      h += '<h4>Catatan internal <small>(hanya admin)</small></h4><textarea class="cw-catatan" maxlength="2000" placeholder="mis. suka minta packing ekstra, alamat kantor…">' + esc(c.catatan || '') + '</textarea><small class="cw-catatan-st" aria-live="polite"></small>';
      if (c.tanya && c.tanya.length) h += '<h4>Pertanyaan pesanan terbuka</h4><div>📦 ' + c.tanya.length + ' belum selesai — tandai selesai di kartunya.</div>';
      (c.foto_packing || []).forEach(function (fp) {
        h += '<h4>📸 Foto packing ' + esc(fp.number) + '</h4>';
        if (!fp.foto.length) h += '<p class="cw-sub">Belum ada foto packing untuk invoice ini.</p>';
        else {
          h += '<div class="cw-k-galeri">' + fp.foto.map(function (f) { return '<button type="button" data-foto="' + esc(f.url) + '" title="' + esc(f.oleh + ' · ' + f.jam) + '"><img src="' + esc(f.url) + '" alt="" loading="lazy"></button>'; }).join('') + '</div>'
            + '<small class="cw-sub">Difoto ' + esc(fp.foto[0].oleh || '-') + ' · ' + esc(fp.foto[0].jam) + '</small>'
            + '<button type="button" class="cw-k-btn" data-kirim-fp="' + fp.invoice_id + '" data-no="' + esc(fp.number) + '">Kirim foto packing ke customer</button>';
        }
      });
      h += '<h4>Invoice</h4>';
      if (!c.invoice.length) h += '<p class="cw-sub">Belum ada invoice.</p>';
      c.invoice.forEach(function (i) { h += '<div class="cw-inv"><a href="' + esc(i.url) + '" target="_blank" rel="noopener">' + esc(i.number) + '</a><small>' + esc(i.status) + ' · ' + esc(i.total) + (i.sisa ? ' · sisa ' + esc(i.sisa) : '') + '</small><small>🚚 ' + esc(i.kirim || '—') + '</small></div>'; });
      kolomInfo.innerHTML = h;
      var ta = kolomInfo.querySelector('.cw-catatan'), st = kolomInfo.querySelector('.cw-catatan-st'), tc, cid0 = c.id;
      ta.addEventListener('input', function () {
        clearTimeout(tc); st.textContent = 'Mengetik…';
        tc = setTimeout(function () { api('catatan', null, { cid: cid0, teks: ta.value }).then(function () { st.textContent = 'Tersimpan ✓'; }).catch(function (e) { st.textContent = '⚠️ ' + e.message; }); }, 700);
      });
      kolomInfo.querySelectorAll('[data-foto]').forEach(function (b) { b.onclick = function () { lihatFoto(b.getAttribute('data-foto')); }; });
      kolomInfo.querySelectorAll('[data-kirim-fp]').forEach(function (b) { b.onclick = function () { if (obr) kirimKartuAdmin(obr, { kartu: 'foto_packing', invoice_id: b.getAttribute('data-kirim-fp') }, b.getAttribute('data-no')); }; });
    }

    var daftar = null, panel, panelIsi, fab, terbukaPanel = false;
    function tampilDaftar() {
      tid = 0; obr = null;
      if (PENUH) { penuhEl.classList.remove('ada-percakapan'); daftar && daftar.muat(); return; }
      panelIsi.innerHTML = '';
      var kep = el('div', 'cw-kepala', '<span class="cw-pegangan" aria-hidden="true"></span><span class="cw-ava">💬</span><span class="cw-nama"><b>Chat customer</b><small>' + esc(K.statusTeks || '') + '</small></span>'
        + '<button type="button" class="cw-ikonbtn" data-cw-suara title="Suara notifikasi chat">' + (suaraMati() ? '🔕' : '🔔') + '</button>'
        + '<a class="cw-ikonbtn" href="' + esc(K.api.halaman) + '" title="Buka halaman chat penuh" aria-label="Halaman chat penuh">⤢</a>'
        + '<button type="button" class="cw-ikonbtn cw-hanya-laptop" data-kecil aria-label="Kecilkan">' + IKON.kecil + '</button><button type="button" class="cw-ikonbtn" data-tutup aria-label="Tutup">' + IKON.x + '</button>');
      panelIsi.appendChild(kep);
      kep.querySelector('[data-tutup]').addEventListener('click', tutupPanel);
      kep.querySelector('[data-kecil]').addEventListener('click', tutupPanel);
      var w = el('div', 'cw-isi-panel'); panelIsi.appendChild(w);
      daftar = new DaftarAdmin(w, bukaPercakapan);
      daftar.onUbah = function (j) { aturTitik(j.belum || 0); };
      daftar.onPilihCust = bukaModalPilihCustomer;
      daftar.onMultiCust = bukaModalMultiCustomer;
      daftar.muat().catch(function (e) { toast(e.message); });
    }

    // v38: Modal Pilih 1 Customer dari Database untuk Mulai Chat Baru
    function bukaModalPilihCustomer() {
      var m = el('div', 'cw-modal-global cw');
      m.innerHTML = '<div class="cw-modal-kotak" role="dialog" aria-label="Pilih Customer untuk Chat">'
        + '<div class="cw-modal-head"><div><h4>➕ Mulai Chat Customer dari Database</h4><small class="cw-sub" style="margin:0">Pilih customer untuk langsung membuka atau memulai ruang percakapan</small></div><button type="button" class="cw-x" data-tutup-m>×</button></div>'
        + '<div class="cw-modal-body">'
        + '<div class="cw-dua" style="margin-bottom:10px">'
        + '<div><input type="search" data-cari-c placeholder="Ketik nama customer, kode, atau WA…" autofocus style="width:100%;border:1.5px solid var(--cw-line);border-radius:12px;padding:9px 12px"></div>'
        + '<div><select data-filter-brg style="width:100%;border:1.5px solid var(--cw-line);border-radius:12px;padding:9px 12px"><option value="">— Filter berdasar barang di trip ini —</option></select></div>'
        + '</div>'
        + '<div data-hasil-c style="max-height:380px;overflow-y:auto">Memuat database customer…</div>'
        + '</div>'
        + '<div class="cw-modal-foot"><span class="cw-sub" style="margin:0" data-info-jml></span><button type="button" class="cw-kedua" data-tutup-m style="border:0;border-radius:12px;padding:8px 16px;font-weight:800">Tutup</button></div>'
        + '</div>';
      document.body.appendChild(m);
      var tutupM = function () { m.remove(); };
      m.querySelectorAll('[data-tutup-m]').forEach(function (b) { b.onclick = tutupM; });
      m.addEventListener('click', function (e) { if (e.target === m) tutupM(); });

      var inpQ = m.querySelector('[data-cari-c]');
      var selB = m.querySelector('[data-filter-brg]');
      var wadahH = m.querySelector('[data-hasil-c]');
      var infoJml = m.querySelector('[data-info-jml]');
      var sudahIsiBrg = false, timerC = null;

      function muatCust() {
        wadahH.innerHTML = '<div class="cw-kosong">Mencari…</div>';
        api('customer_cari', { q: inpQ.value.trim(), barang: selB.value }).then(function (j) {
          if (!sudahIsiBrg && Array.isArray(j.barang_trip)) {
            sudahIsiBrg = true;
            j.barang_trip.forEach(function (b) {
              var op = document.createElement('option');
              op.value = b.item_name;
              op.textContent = b.item_name + ' (' + b.jml_cust + ' cust · ' + b.total_qty + ' pcs)';
              selB.appendChild(op);
            });
          }
          var rows = j.customers || [];
          infoJml.textContent = rows.length + ' customer ditampilkan';
          if (!rows.length) {
            wadahH.innerHTML = '<div class="cw-kosong">Tidak ada customer yang cocok.</div>';
            return;
          }
          var h = '';
          rows.forEach(function (c) {
            h += '<button type="button" class="cw-pil" data-pilih-cid="' + c.id + '" style="display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;text-align:left;border:1.5px solid var(--cw-line);border-radius:12px;padding:10px 12px;margin-bottom:6px;background:#fff">'
              + '<div style="min-width:0;flex:1"><b>' + esc(c.nama) + '</b> ' + (c.kode ? '<small class="mono" style="display:inline;color:var(--cw-mut)">(' + esc(c.kode) + ')</small>' : '')
              + '<small style="display:block;color:var(--cw-mut)">' + esc(c.wa || 'Belum ada WA') + (c.kota ? ' · ' + esc(c.kota) : '') + '</small>'
              + (c.barang ? '<small style="display:block;color:var(--cw-p);font-weight:700;margin-top:2px">🛍️ ' + esc(c.barang) + '</small>' : '')
              + '</div>'
              + '<span style="font-size:.78rem;font-weight:800;color:#fff;background:var(--cw-p);padding:6px 12px;border-radius:999px;white-space:nowrap">💬 Chat →</span>'
              + '</button>';
          });
          wadahH.innerHTML = h;
        }).catch(function (e) { wadahH.innerHTML = '<div class="cw-kosong">' + esc(e.message) + '</div>'; });
      }

      inpQ.addEventListener('input', function () { clearTimeout(timerC); timerC = setTimeout(muatCust, 250); });
      selB.addEventListener('change', muatCust);
      wadahH.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-pilih-cid]');
        if (!btn) return;
        btn.disabled = true;
        var cid = +btn.getAttribute('data-pilih-cid');
        api('mulai_json', null, { cid: cid }).then(function (j) {
          tutupM();
          if (!PENUH && !terbukaPanel) bukaPanel();
          if (daftar) daftar.muat();
          bukaPercakapan(j.tid, j.nama);
        }).catch(function (er) { btn.disabled = false; toast(er.message); });
      });
      muatCust();
    }

    // v38: Modal Multi-Customer Percakapan / Pengumuman Barang Dadakan (Harga Berubah, Stok Habis, Varian, dll)
    function bukaModalMultiCustomer() {
      var m = el('div', 'cw-modal-global cw');
      m.innerHTML = '<div class="cw-modal-kotak" style="max-width:700px" role="dialog" aria-label="Chat Multi-Customer">'
        + '<div class="cw-modal-head"><div><h4>📢 Percakapan Multi-Customer &amp; Info Barang Dadakan</h4><small class="cw-sub" style="margin:0">Pilih customer dari database atau saring otomatis customer yang order barang tertentu (harga berubah, habis stok, dll)</small></div><button type="button" class="cw-x" data-tutup-m>×</button></div>'
        + '<div class="cw-modal-body">'
        + '<div style="background:#FFF7ED;border:1.5px solid #FED7AA;border-radius:14px;padding:10px 12px;margin-bottom:12px">'
        + '<label style="display:block;font-size:.78rem;font-weight:800;color:#9A3412;margin-bottom:6px">🛍️ 1. Filter Cepat: Pilih Barang yang Diorder Customer (Otomatis Centang Semua Pemesannya)</label>'
        + '<div class="cw-dua" style="gap:8px">'
        + '<select data-mc-pilih-brg style="width:100%;border:1.5px solid #FDBA74;border-radius:10px;padding:8px 10px;background:#fff"><option value="">— Pilih dari daftar barang di trip ini —</option></select>'
        + '<input type="search" data-mc-ketik-brg placeholder="Atau ketik kata kunci barang (mis. Matcha)…" style="width:100%;border:1.5px solid #FDBA74;border-radius:10px;padding:8px 10px;background:#fff">'
        + '</div>'
        + '</div>'
        + '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px">'
        + '<input type="search" data-mc-cari-nama placeholder="Cari nama customer / kode / WA…" style="flex:1;min-width:180px;border:1.5px solid var(--cw-line);border-radius:10px;padding:7px 11px">'
        + '<div style="display:flex;gap:6px">'
        + '<button type="button" class="cw-chip" data-mc-semua>✓ Centang Semua Tampil</button>'
        + '<button type="button" class="cw-chip" data-mc-lepas>◻︎ Lepas Semua</button>'
        + '</div>'
        + '</div>'
        + '<div data-mc-list style="max-height:195px;overflow-y:auto;border:1.5px solid var(--cw-line);border-radius:12px;padding:6px;margin-bottom:12px;background:#F8FAFC">Memuat daftar customer…</div>'
        + '<div style="margin-bottom:8px">'
        + '<span style="display:block;font-size:.76rem;font-weight:800;color:var(--cw-mut);margin-bottom:5px">⚡ Templat Cepat Pengumuman Barang Dadakan (Klik untuk isi):</span>'
        + '<div style="display:flex;gap:6px;flex-wrap:wrap">'
        + '<button type="button" class="cw-chip" data-mc-tpl="habis">⚠️ Stok Habis / Kosong</button>'
        + '<button type="button" class="cw-chip" data-mc-tpl="harga">💱 Harga Berubah / Naik</button>'
        + '<button type="button" class="cw-chip" data-mc-tpl="varian">🎨 Ganti Varian / Rasa</button>'
        + '<button type="button" class="cw-chip" data-mc-tpl="ready">✅ Barang Sudah Dibelikan</button>'
        + '</div>'
        + '</div>'
        + '<label style="display:block;font-size:.78rem;font-weight:800;color:var(--cw-ink);margin-bottom:4px">💬 Isi Pesan ke Ruang Chat Customer <small style="font-weight:500;color:var(--cw-mut)">(gunakan {nama} untuk sapaan otomatis)</small></label>'
        + '<textarea data-mc-isi rows="4" maxlength="2000" placeholder="Halo kak {nama} 👋 Admin izin menginfokan untuk pesanan kakak…" style="width:100%;border:1.5px solid var(--cw-line);border-radius:12px;padding:10px 12px;margin-bottom:8px"></textarea>'
        + '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">'
        + '<label class="cw-chip" style="cursor:pointer;display:inline-flex;align-items:center;gap:6px">📷 Lampirkan Foto Barang (Opsional)<input type="file" accept="image/*" data-mc-foto hidden></label>'
        + '<span class="cw-sub" data-mc-foto-nama style="margin:0"></span>'
        + '</div>'
        + '</div>'
        + '<div class="cw-modal-foot">'
        + '<span style="font-size:.86rem;font-weight:800;color:var(--cw-p)">Terpilih: <b data-mc-jml>0</b> customer</span>'
        + '<div style="display:flex;gap:8px">'
        + '<button type="button" class="cw-kedua" data-tutup-m style="border:0;border-radius:12px;padding:10px 16px;font-weight:800">Batal</button>'
        + '<button type="button" class="cw-utama" data-mc-kirim style="border:0;border-radius:12px;padding:10px 18px;font-weight:800;background:linear-gradient(135deg,#0084FF,#5B5BD6);color:#fff">🚀 Kirim ke Ruang Chat Terpilih</button>'
        + '</div>'
        + '</div>'
        + '</div>';
      document.body.appendChild(m);
      var tutupM = function () { m.remove(); };
      m.querySelectorAll('[data-tutup-m]').forEach(function (b) { b.onclick = tutupM; });
      m.addEventListener('click', function (e) { if (e.target === m) tutupM(); });

      var selBrg = m.querySelector('[data-mc-pilih-brg]');
      var inpBrg = m.querySelector('[data-mc-ketik-brg]');
      var inpNama = m.querySelector('[data-mc-cari-nama]');
      var wadahList = m.querySelector('[data-mc-list]');
      var elJml = m.querySelector('[data-mc-jml]');
      var taIsi = m.querySelector('[data-mc-isi]');
      var inFoto = m.querySelector('[data-mc-foto]');
      var lblFoto = m.querySelector('[data-mc-foto-nama]');
      var btnKirim = m.querySelector('[data-mc-kirim]');

      var terpilihMap = {}; // cid => nama
      var sudahDropdown = false;
      var timerM = null;

      function hitungTerpilih() {
        var n = Object.keys(terpilihMap).length;
        elJml.textContent = String(n);
      }

      function muatDaftar(autoCentangHasil) {
        var brgFilter = inpBrg.value.trim() || selBrg.value;
        api('customer_cari', { q: inpNama.value.trim(), barang: brgFilter }).then(function (j) {
          if (!sudahDropdown && Array.isArray(j.barang_trip)) {
            sudahDropdown = true;
            j.barang_trip.forEach(function (b) {
              var op = document.createElement('option');
              op.value = b.item_name;
              op.textContent = b.item_name + ' (' + b.jml_cust + ' cust · ' + b.total_qty + ' pcs)';
              selBrg.appendChild(op);
            });
          }
          var rows = j.customers || [];
          if (autoCentangHasil && brgFilter) {
            rows.forEach(function (c) { terpilihMap[c.id] = c.nama; });
          }
          if (!rows.length) {
            wadahList.innerHTML = '<div class="cw-kosong" style="padding:14px">Tidak ada customer yang cocok dengan filter ini.</div>';
            hitungTerpilih();
            return;
          }
          var h = '';
          rows.forEach(function (c) {
            var cek = !!terpilihMap[c.id];
            h += '<label style="display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:8px;background:' + (cek ? '#EEF2FF' : '#fff') + ';margin-bottom:4px;cursor:pointer;border:1px solid ' + (cek ? '#C7D2FE' : '#ECEAF6') + '">'
              + '<input type="checkbox" data-mc-cek="' + c.id + '" data-mc-nama="' + esc(c.nama) + '" ' + (cek ? 'checked' : '') + ' style="width:18px;height:18px;accent-color:var(--cw-p)">'
              + '<div style="flex:1;min-width:0;font-size:.82rem"><b>' + esc(c.nama) + '</b> ' + (c.wa ? '<span style="color:var(--cw-mut)">· ' + esc(c.wa) + '</span>' : '')
              + (c.barang ? '<div style="color:var(--cw-p);font-size:.74rem;font-weight:700">🛍️ ' + esc(c.barang) + '</div>' : '')
              + '</div></label>';
          });
          wadahList.innerHTML = h;
          hitungTerpilih();
        });
      }

      selBrg.addEventListener('change', function () {
        inpBrg.value = selBrg.value;
        terpilihMap = {};
        muatDaftar(true);
      });
      inpBrg.addEventListener('input', function () {
        clearTimeout(timerM);
        timerM = setTimeout(function () { muatDaftar(true); }, 300);
      });
      inpNama.addEventListener('input', function () {
        clearTimeout(timerM);
        timerM = setTimeout(function () { muatDaftar(false); }, 250);
      });
      wadahList.addEventListener('change', function (e) {
        var cb = e.target.closest('[data-mc-cek]');
        if (!cb) return;
        var cid = +cb.getAttribute('data-mc-cek');
        if (cb.checked) terpilihMap[cid] = cb.getAttribute('data-mc-nama') || 'Customer';
        else delete terpilihMap[cid];
        hitungTerpilih();
      });
      m.querySelector('[data-mc-semua]').addEventListener('click', function () {
        wadahList.querySelectorAll('[data-mc-cek]').forEach(function (cb) {
          cb.checked = true;
          terpilihMap[+cb.getAttribute('data-mc-cek')] = cb.getAttribute('data-mc-nama') || 'Customer';
        });
        hitungTerpilih();
      });
      m.querySelector('[data-mc-lepas]').addEventListener('click', function () {
        terpilihMap = {};
        wadahList.querySelectorAll('[data-mc-cek]').forEach(function (cb) { cb.checked = false; });
        hitungTerpilih();
      });

      m.querySelectorAll('[data-mc-tpl]').forEach(function (b) {
        b.addEventListener('click', function () {
          var k = b.getAttribute('data-mc-tpl');
          var namaBrg = inpBrg.value.trim() || selBrg.value || '[Nama Barang]';
          if (k === 'habis') {
            taIsi.value = "Halo kak {nama} 👋\n\nMohon maaf kak, untuk pesanan barang *" + namaBrg + "* saat ini stoknya sedang habis/kosong di toko.\n\nApakah kakak mau ganti ke varian/barang lain, atau bagian ini kita takeout/refund ya kak? Kabari MinJi ya kak, terima kasih 🙏";
          } else if (k === 'harga') {
            taIsi.value = "Halo kak {nama} 👋\n\nAdmin izin menginfokan untuk pesanan barang *" + namaBrg + "* saat ini ada penyesuaian/kenaikan harga dari toko menjadi Rp [Harga Baru].\n\nApakah tetap lanjut dibelikan dengan harga tersebut atau dibatalkan ya kak? Mohon konfirmasinya ya kak 🙏";
          } else if (k === 'varian') {
            taIsi.value = "Halo kak {nama} 👋\n\nUntuk pesanan *" + namaBrg + "* varian/rasa yang kakak pilih sedang kosong di toko, namun tersedia varian *[Varian Pengganti]*.\n\nApakah mau diganti ke varian tersebut kak? Terima kasih 🙏";
          } else if (k === 'ready') {
            taIsi.value = "Halo kak {nama} 👋\n\nKabar gembira! Pesanan *" + namaBrg + "* kakak sudah berhasil kami belikan ya kak ✅ Terima kasih banyak!";
          }
          taIsi.focus();
        });
      });

      inFoto.addEventListener('change', function () {
        var f = inFoto.files && inFoto.files[0];
        lblFoto.textContent = f ? ('✓ ' + f.name) : '';
      });

      btnKirim.addEventListener('click', function () {
        var cids = Object.keys(terpilihMap);
        if (!cids.length) { toast('Centang minimal 1 customer penerima terlebih dahulu.'); return; }
        var isiPesan = taIsi.value.trim();
        if (!isiPesan) { toast('Tulis isi pesan pengumuman terlebih dahulu.'); taIsi.focus(); return; }
        btnKirim.disabled = true;
        btnKirim.textContent = 'Mengirim ke ' + cids.length + ' customer…';
        var fd = new FormData();
        cids.forEach(function (id) { fd.append('cids[]', id); });
        fd.append('isi', isiPesan);
        if (inFoto.files && inFoto.files[0]) fd.append('foto', inFoto.files[0]);

        api('multi_kirim', null, fd).then(function (j) {
          tutupM();
          toast(j.pesan || ('Terkirim ke ' + j.terkirim + ' customer ✓'), { jenis: 'ok' });
          if (daftar) daftar.muat();
          if (j.tid_pertama) {
            if (!PENUH && !terbukaPanel) bukaPanel();
            bukaPercakapan(j.tid_pertama, j.nama_pertama || '');
          }
        }).catch(function (e) {
          btnKirim.disabled = false;
          btnKirim.textContent = '🚀 Kirim ke Ruang Chat Terpilih';
          toast(e.message);
        });
      });

      muatDaftar(false);
    }

    document.addEventListener('click', function (e) {
      if (e.target.closest && e.target.closest('[data-chat-pilih-cust]')) {
        e.preventDefault();
        bukaModalPilihCustomer();
      } else if (e.target.closest && e.target.closest('[data-chat-multi-cust]')) {
        e.preventDefault();
        bukaModalMultiCustomer();
      }
    });

    if (PENUH) {
      penuhEl = document.getElementById('cw-penuh');
      if (!penuhEl) return;
      penuhEl.classList.add('cw');
      wadahObrolan = penuhEl.querySelector('.cw-k-obrolan .cw-panel'); kolomInfo = penuhEl.querySelector('.cw-info');
      daftar = new DaftarAdmin(penuhEl.querySelector('.cw-k-daftar'), bukaPercakapan);
      daftar.onUbah = function (j) { aturTitik(j.belum || 0); };
      daftar.onPilihCust = bukaModalPilihCustomer;
      daftar.onMultiCust = bukaModalMultiCustomer;
      daftar.muat().then(function () { if (K.mulaiT) bukaPercakapan(K.mulaiT, '', K.mulaiPesan || 0); }).catch(function (e) { toast(e.message); });
      panelTerbuka = function () { return true; };
    } else {
      document.body.appendChild(root);
      fab = el('button', 'cw-fab'); fab.type = 'button'; fab.setAttribute('aria-label', 'Chat customer'); fab.innerHTML = IKON.chat + '<span class="cw-titik" hidden></span>';
      root.appendChild(fab);
      panel = el('div', 'cw-panel'); panel.hidden = true; root.appendChild(panel);
      panelIsi = panel;
      jendela = new Jendela(root, panel, function () { tutupPanel(); });
      fab.addEventListener('click', bukaPanel);
      panelTerbuka = function () { return terbukaPanel; };
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && terbukaPanel && !panel.querySelector('.cw-lembar')) tutupPanel(); });
    }
    function bukaPanel() { terbukaPanel = true; jendela.buka(); root.classList.add('cw-buka'); ss('cw-admin-buka', '1'); if (!tid) tampilDaftar(); pengulang.segera(); }
    function tutupPanel() { terbukaPanel = false; jendela.tutup(); root.classList.remove('cw-buka'); ss('cw-admin-buka', null); tid = 0; obr = null; pengulang.segera(); }
    function aturTitik(n) {
      if (n > belum) { bunyi(); if (document.hidden) judulBaru(n); }
      belum = n;
      if (fab) { var t = fab.querySelector('.cw-titik'); t.hidden = !n; t.textContent = n > 99 ? '99+' : n; }
      var nav = document.querySelector('[data-chat-badge]'); if (nav) { nav.hidden = !n; nav.textContent = n > 99 ? '99+' : n; }
      if (!document.hidden && !n) judulBaru(0);
    }
    aturTitik(belum);

    pengulang = new Pengulang(function (sinyal) {
      var aktif = (PENUH || terbukaPanel) && !document.hidden;
      var p = { g: aktif ? g : -2, tunggu: aktif ? 1 : 0, ringan: aktif ? 0 : 1 };
      if (tid && obr) { p.t = tid; p.v = aktif ? obr.versi : -2; p.akhir = obr.akhir; }
      return api('poll', p, null, sinyal).then(function (j) {
        g = j.g;
        if (j.daftar && daftar) daftar.isi(j.daftar);
        aturTitik(j.belum || 0);
        if (j.thread && obr && j.thread.id === tid) {
          var baru = obr.gabung(j);
          obr.aturKepala(namaT, (j.thread.ketik ? 'sedang mengetik…' : (j.thread.online ? 'Sedang aktif di website' : 'Customer')), !!j.thread.online);
          if (baru) { bunyi(); if (document.hidden) judulBaru(baru); }
          if (baru) obr.jedaBaca = false;
          if (!document.hidden && (PENUH || terbukaPanel)) obr.tandaiBaca();
        }
        if (j.hemat) return 5000;
        if (!aktif) return document.hidden ? 45000 : 10000;
        return 2800;
      });
    });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) pengulang.segera(); });
    pengulang.mulai();
    if (!PENUH && ss('cw-admin-buka') === '1') bukaPanel();
  }

  var panelTerbuka = function () { return false; };
  if (ADMIN) modeAdmin(); else modeCustomer();
})();
