// Portal customer (tema Soft Clarity) — header, menu HP, notifikasi, carousel testimoni, angka berjalan. Tanpa pustaka luar.
(function () {
  'use strict';
  var kurangGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* header: transparan di atas hero, blur saat di-scroll */
  var head = document.querySelector('[data-shead]');
  if (head) {
    var cekHead = function () { head.classList.toggle('gulir', window.scrollY > 8); };
    cekHead();
    window.addEventListener('scroll', cekHead, { passive: true });
  }

  /* menu HP (laci) */
  var tMenu = document.querySelector('[data-smenu]'), laci = document.querySelector('[data-slaci]');
  if (tMenu && laci) {
    var setLaci = function (buka) { laci.hidden = !buka; tMenu.setAttribute('aria-expanded', buka ? 'true' : 'false'); };
    tMenu.addEventListener('click', function () { setLaci(laci.hidden); });
    laci.addEventListener('click', function (e) { if (e.target.closest('a')) setLaci(false); });
    window.addEventListener('resize', function () { if (window.innerWidth > 1180) setLaci(false); });
  }

  /* notifikasi: bisa ditutup; yang "ok"/"info" hilang sendiri */
  document.querySelectorAll('.flash > div').forEach(function (d) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = 's-tutup'; b.setAttribute('aria-label', 'Tutup'); b.textContent = '×';
    b.addEventListener('click', function () { d.remove(); });
    d.appendChild(b);
    if (d.classList.contains('ok') || d.classList.contains('info')) setTimeout(function () { if (d.isConnected) d.remove(); }, 9000);
  });

  /* angka customer berjalan saat terlihat */
  document.querySelectorAll('[data-hitung]').forEach(function (el) {
    var akhir = parseInt(el.getAttribute('data-hitung'), 10) || 0;
    var suffix = el.getAttribute('data-akhir') || '';
    var fmt = function (n) { return n.toLocaleString('id-ID') + suffix; };
    if (kurangGerak || !('IntersectionObserver' in window) || akhir <= 0) { el.textContent = fmt(akhir); return; }
    var io = new IntersectionObserver(function (en) {
      if (!en[0].isIntersecting) return;
      io.disconnect();
      var mulai = null, lama = 1400;
      var langkah = function (t) {
        if (!mulai) mulai = t;
        var p = Math.min(1, (t - mulai) / lama);
        el.textContent = fmt(Math.round(akhir * (1 - Math.pow(1 - p, 3))));
        if (p < 1) requestAnimationFrame(langkah);
      };
      requestAnimationFrame(langkah);
    }, { threshold: 0.4 });
    io.observe(el);
  });

  /* carousel: geser otomatis, bisa di-swipe, berhenti saat disorot/disentuh */
  document.querySelectorAll('[data-carbox]').forEach(function (box) {
    var car = box.querySelector('[data-car]'), jalur = car && car.querySelector('.jalur');
    if (!jalur) return;
    var kartu = Array.prototype.slice.call(jalur.children);
    if (kartu.length < 2) return;
    var titik = box.querySelector('[data-titik]');
    var i = 0, timer = null, jeda = false;

    function perLayar() {
      var w = kartu[0].getBoundingClientRect().width;
      return w > 0 ? Math.max(1, Math.round(car.clientWidth / w)) : 1;
    }
    function maks() { return Math.max(0, kartu.length - perLayar()); }
    function geserKe(n) {
      var m = maks();
      i = n > m ? 0 : (n < 0 ? m : n);
      var x = kartu[i].offsetLeft - kartu[0].offsetLeft;
      jalur.style.transform = 'translateX(' + (-x) + 'px)';
      if (titik) Array.prototype.forEach.call(titik.children, function (b, k) { b.classList.toggle('on', k === i); b.setAttribute('aria-current', k === i ? 'true' : 'false'); });
    }
    function buatTitik() {
      box.classList.toggle('carbox-diam', maks() === 0);   // semua kartu sudah terlihat → panah & titik disembunyikan
      if (!titik) return;
      titik.innerHTML = '';
      for (var k = 0; k <= maks(); k++) {
        var b = document.createElement('button');
        b.type = 'button'; b.setAttribute('aria-label', 'Testimoni ' + (k + 1));
        (function (n) { b.addEventListener('click', function () { geserKe(n); mulai(); }); })(k);
        titik.appendChild(b);
      }
    }
    function mulai() {
      clearInterval(timer);
      if (kurangGerak) return;
      timer = setInterval(function () { if (!jeda && !document.hidden && maks() > 0) geserKe(i + 1); }, 5000);
    }

    var prev = box.querySelector('[data-prev]'), next = box.querySelector('[data-next]');
    if (prev) prev.addEventListener('click', function () { geserKe(i - 1); mulai(); });
    if (next) next.addEventListener('click', function () { geserKe(i + 1); mulai(); });
    box.addEventListener('mouseenter', function () { jeda = true; });
    box.addEventListener('mouseleave', function () { jeda = false; });
    box.addEventListener('focusin', function () { jeda = true; });
    box.addEventListener('focusout', function () { jeda = false; });

    // swipe (sentuh & mouse)
    var x0 = null, y0 = 0, dx = 0, basis = 0;
    jalur.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      x0 = e.clientX; y0 = e.clientY; dx = 0; jeda = true;
      basis = -(kartu[i].offsetLeft - kartu[0].offsetLeft);
      jalur.classList.add('geser');
    });
    window.addEventListener('pointermove', function (e) {
      if (x0 === null) return;
      dx = e.clientX - x0;
      if (Math.abs(dx) > Math.abs(e.clientY - y0)) jalur.style.transform = 'translateX(' + (basis + dx) + 'px)';
    });
    var lepas = function () {
      if (x0 === null) return;
      jalur.classList.remove('geser');
      x0 = null; jeda = false;
      if (dx < -50) geserKe(i + 1); else if (dx > 50) geserKe(i - 1); else geserKe(i);
      mulai();
    };
    window.addEventListener('pointerup', lepas);
    window.addEventListener('pointercancel', lepas);
    jalur.addEventListener('click', function (e) { if (Math.abs(dx) > 8) { e.preventDefault(); e.stopPropagation(); } }, true);
    jalur.addEventListener('dragstart', function (e) { e.preventDefault(); });

    var ukur;
    window.addEventListener('resize', function () { clearTimeout(ukur); ukur = setTimeout(function () { buatTitik(); geserKe(Math.min(i, maks())); }, 150); });
    buatTitik(); geserKe(0); mulai();
  });

  /* FAQ: "Lihat semua" menampilkan pertanyaan lainnya */
  var fs = document.querySelector('[data-faq-semua]');
  if (fs) fs.addEventListener('click', function (e) {
    e.preventDefault();
    document.querySelectorAll('[data-faq] details.lebih').forEach(function (d) { d.hidden = false; });
    fs.remove();
  });

  /* Animasi muncul saat di-scroll: elemen masuk pelan (naik, zoom, atau geser) begitu terlihat.
     Hanya menambah gerak — bentuk & susunan halaman tetap sama. Tanpa JavaScript / "kurangi gerakan": langsung tampil. */
  var root = document.documentElement;
  if (!kurangGerak && 'IntersectionObserver' in window) {
    var aturan = [
      ['.hero-teks > *', 'naik', 70], ['.adegan', 'zoom', 0],
      ['.baris3 > *', 'naik', 120], ['.sek > .eb, .sek > h2, .sek-kop > div', 'naik', 60], ['.sek-mj', 'kanan', 0],
      ['.unggul > .kartu', 'zoom', 90], ['.trips > .kartu', 'naik', 90],
      ['.dua > *', 'kiri-kanan', 140], ['.tiga > div', 'naik', 120],
      ['.phero .w > *', 'naik', 100], ['.pgrid > div > *', 'naik', 90], ['.samping > *, .aksi4 > *', 'zoom', 70],
      ['.inv .item', 'geser', 45], ['.masuk-kartu', 'zoom', 0], ['.foot .w > *', 'naik', 70]
    ];
    var semua = [];
    aturan.forEach(function (a) {
      var el = document.querySelectorAll(a[0]);
      Array.prototype.forEach.call(el, function (x, k) {
        if (x.hasAttribute('data-muncul')) return;
        var gaya = a[1] === 'kiri-kanan' ? (k % 2 ? 'kanan' : 'kiri') : a[1];
        x.setAttribute('data-muncul', gaya);
        x.style.setProperty('--tunda', Math.min(k * a[2], 600) + 'ms');
        semua.push(x);
      });
    });
    var io2 = new IntersectionObserver(function (en) {
      en.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('tampak'); io2.unobserve(e.target); } });
    }, { threshold: 0.1 });
    semua.forEach(function (x) { io2.observe(x); });
    window.addEventListener('beforeprint', function () { semua.forEach(function (x) { x.classList.add('tampak'); }); });
  } else {
    root.classList.remove('anim');
  }
})();

/* v1.4.0 — QRIS: ketuk gambar → tampil besar di jendela dengan tombol tutup (X), "Simpan QRIS", Esc, ketuk luar, dan tombol Kembali HP */
(function () {
  var lb = null, terakhir = null, pushed = false;
  function bangun() {
    lb = document.createElement('div');
    lb.className = 'qris-lb'; lb.hidden = true;
    lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', 'QRIS pembayaran');
    lb.innerHTML = '<div class="kotak"><button type="button" class="x" aria-label="Tutup">&times;</button>'
      + '<h3>Scan QRIS</h3><p>Buka m-banking / e-wallet, pilih Scan, arahkan ke kode ini.</p>'
      + '<img alt="QRIS"><div class="aksi"><a class="simpan" download>⬇ Simpan QRIS</a><button type="button" class="tutup">Tutup</button></div></div>';
    document.body.appendChild(lb);
    lb.addEventListener('click', function (e) {
      if (e.target === lb || e.target.closest('.x') || e.target.closest('.tutup')) tutup();
    });
  }
  function buka(src, alt) {
    if (!lb) bangun();
    var img = lb.querySelector('img'); img.src = src; img.alt = alt || 'QRIS';
    var dl = lb.querySelector('.simpan'); dl.href = src;
    var m = /\.(png|jpe?g|webp|gif)(\?|$)/i.exec(src); dl.setAttribute('download', 'QRIS' + (m ? '.' + m[1].toLowerCase() : '.png'));
    lb.hidden = false; document.body.classList.add('qris-buka');
    terakhir = document.activeElement;
    lb.querySelector('.x').focus();
    try { history.pushState({ qris: 1 }, ''); pushed = true; } catch (e) { pushed = false; }
  }
  function tutup(dariPop) {
    if (!lb || lb.hidden) return;
    lb.hidden = true; document.body.classList.remove('qris-buka');
    if (pushed && !dariPop) { pushed = false; try { history.back(); } catch (e) {} }
    pushed = false;
    if (terakhir && terakhir.focus) { try { terakhir.focus(); } catch (e) {} }
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-qris], img[data-qris-img]');
    if (!a) return;
    var src = a.tagName === 'IMG' ? (a.currentSrc || a.src) : (a.getAttribute('href') || '');
    if (!src) return;
    e.preventDefault(); buka(src, a.tagName === 'IMG' ? a.alt : 'QRIS');
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });
  window.addEventListener('popstate', function () { tutup(true); });
})();

/* ===== v1.5.0 — Papan angka PIN (otomatis terkirim), kartu "Halo lagi", popup portal ===== */
(function () {
  'use strict';
  var LEMAH = ['123456', '654321', '012345', '543210'];

  document.querySelectorAll('[data-pinpad]').forEach(function (pp) {
    var form = pp.closest('form'); if (!form) return;
    var len = parseInt(pp.getAttribute('data-len'), 10) || 6;
    var ulang = pp.getAttribute('data-ulang') === '1';
    var tolak = pp.getAttribute('data-tolak') || '';
    var titik = pp.querySelectorAll('[data-pp-titik] i');
    var lbl = pp.querySelector('[data-pp-label]');
    var pesan = pp.querySelector('[data-pp-pesan]');
    var tombol = pp.querySelector('[data-pp-tombol]');
    var isi = pp.querySelectorAll('[data-pp-isi]');
    var teks1 = lbl ? lbl.textContent : '';
    var nilai = '', tahap = 1, pin1 = '', kirim = false, beku = 0;

    // JS aktif: sembunyikan kolom isian bawaan, tampilkan papan angka
    pp.classList.add('js');
    isi.forEach(function (el) { el.type = 'hidden'; el.removeAttribute('required'); el.removeAttribute('pattern'); el.removeAttribute('minlength'); });
    tombol.hidden = false;

    function gambar() { titik.forEach(function (t, i) { t.classList.toggle('isi', i < nilai.length); }); }
    function info(t, salah) { pesan.textContent = t || ''; pp.classList.toggle('salah', !!salah); }
    function getar() { pp.classList.remove('getar'); void pp.offsetWidth; pp.classList.add('getar'); if (navigator.vibrate) { try { navigator.vibrate(60); } catch (e) {} } }
    function reset() { nilai = ''; gambar(); }

    function selesai() {
      if (kirim) return;
      if (!ulang) { kirim = true; isi[0].value = nilai; setTimeout(function () { form.requestSubmit ? form.requestSubmit() : form.submit(); }, 160); return; }
      if (tahap === 1) {
        if (/^(\d)\1+$/.test(nilai) || LEMAH.indexOf(nilai) >= 0) { getar(); info('PIN terlalu mudah ditebak. Pakai kombinasi angka lain.', true); reset(); return; }
        if (tolak && nilai === tolak) { getar(); info('Jangan pakai 6 digit terakhir nomor WhatsApp — mudah ditebak.', true); reset(); return; }
        pin1 = nilai; tahap = 2; beku = Date.now() + 200; setTimeout(function () { reset(); if (lbl) lbl.textContent = 'Ketik ulang PIN yang sama'; info('Tinggal sekali lagi 👍', false); }, 180);
      } else {
        if (nilai !== pin1) { getar(); tahap = 1; pin1 = ''; if (lbl) lbl.textContent = teks1; info('PIN-nya tidak sama. Yuk ulangi dari awal.', true); reset(); return; }
        kirim = true; isi[0].value = pin1; isi[1].value = nilai;
        setTimeout(function () { form.requestSubmit ? form.requestSubmit() : form.submit(); }, 160);
      }
    }
    function tekan(d) { if (kirim || Date.now() < beku) return; info(''); if (nilai.length < len) { nilai += d; gambar(); if (nilai.length === len) selesai(); } }
    function hapus() { if (kirim) return; info(''); nilai = nilai.slice(0, -1); gambar(); }

    tombol.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      if (b.hasAttribute('data-hapus')) hapus(); else tekan(b.getAttribute('data-d'));
    });
    document.addEventListener('keydown', function (e) {
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      var t = e.target; if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) && t.type !== 'hidden') return;
      if (/^[0-9]$/.test(e.key)) { e.preventDefault(); tekan(e.key); }
      else if (e.key === 'Backspace') { e.preventDefault(); hapus(); }
    });
    // tombol "kembali" browser memulihkan halaman dari cache: kosongkan lagi
    window.addEventListener('pageshow', function (e) { if (e.persisted) { kirim = false; tahap = 1; pin1 = ''; if (lbl) lbl.textContent = teks1; reset(); info(''); } });
  });

  // Kartu "Halo lagi, <nama>" di halaman depan + simpan nama setelah berhasil masuk
  var KUNCI = 'jt_ingat';
  function baca() { try { var j = JSON.parse(localStorage.getItem(KUNCI) || 'null'); return j && j.n && j.t ? j : null; } catch (e) { return null; } }
  var simpan = document.querySelector('[data-ingat-simpan]');
  if (simpan) { try { localStorage.setItem(KUNCI, JSON.stringify({ n: simpan.getAttribute('data-nama'), t: simpan.getAttribute('data-token') })); } catch (e) {} }
  document.querySelectorAll('[data-lupa-ingat]').forEach(function (a) { a.addEventListener('click', function () { try { localStorage.removeItem(KUNCI); } catch (e) {} }); });
  var kartu = document.querySelector('[data-ingat-kartu]');
  if (kartu) {
    var d = baca();
    if (d) {
      kartu.querySelector('[data-ingat-nama]').textContent = d.n;
      var go = kartu.querySelector('[data-ingat-lanjut]'); go.href = go.getAttribute('data-base') + encodeURIComponent(d.t);
      kartu.hidden = false;
      kartu.querySelector('[data-ingat-bukan]').addEventListener('click', function () { try { localStorage.removeItem(KUNCI); } catch (e) {} kartu.hidden = true; var f = document.getElementById('cek-nama'); if (f) f.focus(); });
    }
  }

  // Popup portal (tagihan belum lunas dsb.): tutup dengan X / Nanti saja / Esc / ketuk di luar
  document.querySelectorAll('[data-popup-portal]').forEach(function (m) {
    var kunci = m.getAttribute('data-popup-portal');
    var tutup = function () { m.hidden = true; try { sessionStorage.setItem('pp_' + kunci, '1'); } catch (e) {} };
    var sudah = false; try { sudah = sessionStorage.getItem('pp_' + kunci) === '1'; } catch (e) {}
    if (!sudah) m.hidden = false;
    m.addEventListener('click', function (e) { if (e.target === m || e.target.closest('[data-tutup-popup]')) tutup(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !m.hidden) tutup(); });
  });
})();

/* ===== v1.5.0 — kirim bukti transfer: modal + perkecil foto sebelum diunggah ===== */
(function () {
  'use strict';
  var m = document.getElementById('bukti-modal');
  if (!m) return;
  var terakhir = null;
  function buka(p) { terakhir = p || null; m.hidden = false; document.body.style.overflow = 'hidden'; var f = m.querySelector('input[type=text],input[type=file]'); if (f) f.focus(); }
  function tutup() { m.hidden = true; document.body.style.overflow = ''; if (terakhir && terakhir.focus) terakhir.focus(); }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-buka-bukti]');
    if (b) { e.preventDefault(); var p = document.querySelector('[data-popup-portal="tagihan"]'); if (p) p.hidden = true; buka(b); return; }
    var isi = e.target.closest('[data-isi-nominal]');
    if (isi) { e.preventDefault(); var n = document.getElementById('bk-nominal'); if (n) { n.value = isi.getAttribute('data-isi-nominal'); n.focus(); } return; }
    if (e.target.closest('[data-tutup-bukti]')) { e.preventDefault(); tutup(); return; }
    if (!m.hidden && e.target === m) tutup();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !m.hidden) tutup(); });

  // Foto HP bisa 5–12 MB. Perkecil di browser (maks. 1600 px, JPEG) supaya cepat terkirim dan tidak ditolak server.
  var inp = m.querySelector('input[data-kecilkan]');
  var info = m.querySelector('[data-bukti-info]');
  if (inp) inp.addEventListener('change', function () {
    var f = inp.files && inp.files[0]; if (!f) { if (info) info.textContent = ''; return; }
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { if (info) info.textContent = 'Pilih gambar JPG / PNG / WEBP.'; return; }
    var kb = function (n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB'; };
    if (info) info.textContent = f.name + ' · ' + kb(f.size);
    if (f.size < 600 * 1024 || !window.DataTransfer || !window.URL) return;
    var img = new Image();
    img.onload = function () {
      try {
        var k = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
        var c = document.createElement('canvas'); c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
        var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(function (bl) {
          URL.revokeObjectURL(img.src);
          if (!bl || bl.size >= f.size) return;
          var dt = new DataTransfer(); dt.items.add(new File([bl], (f.name.replace(/\.[^.]+$/, '') || 'bukti') + '.jpg', { type: 'image/jpeg' }));
          inp.files = dt.files;
          if (info) info.textContent = f.name + ' · diperkecil ' + kb(f.size) + ' → ' + kb(bl.size);
        }, 'image/jpeg', 0.85);
      } catch (e) { /* kirim apa adanya */ }
    };
    img.onerror = function () { URL.revokeObjectURL(img.src); };
    img.src = URL.createObjectURL(f);
  });

  // cegah kirim ganda
  var form = m.querySelector('[data-bukti-form]');
  if (form) form.addEventListener('submit', function () {
    var b = form.querySelector('[data-bukti-kirim]'); if (!b) return;
    setTimeout(function () { b.disabled = true; b.textContent = 'Mengirim…'; }, 0);
  });
})();

/* ===== v1.7.3 — tombol S&K pada tiket voucher ringkas ===== */
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-sk]');
    if (!b) return;
    var strip = b.closest('.vc-strip'); if (!strip) return;
    var id = b.getAttribute('data-sk');
    var p = strip.querySelector('[data-sk-panel="' + id + '"]'); if (!p) return;
    var buka = p.hidden;
    strip.querySelectorAll('[data-sk-panel]').forEach(function (x) { x.hidden = true; });
    strip.querySelectorAll('[data-sk]').forEach(function (x) { x.setAttribute('aria-expanded', 'false'); });
    if (buka) { p.hidden = false; b.setAttribute('aria-expanded', 'true'); }
  });
})();

/* ===== v1.9.0 — Ready Stock: pencacah jumlah, hitung mundur sale, bagikan ===== */
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-kurang],[data-tambah]');
    if (b) {
      var w = b.closest('[data-qty]'); var i = w && w.querySelector('input'); if (!i) return;
      var v = parseInt(i.value, 10) || 0, mn = i.min === '' ? 1 : parseInt(i.min, 10), mx = i.max === '' ? 9999 : parseInt(i.max, 10);
      v += b.hasAttribute('data-tambah') ? 1 : -1;
      i.value = Math.max(mn, Math.min(mx, v));
      return;
    }
    var s = e.target.closest('[data-bagi]');
    if (s && navigator.share) { navigator.share({ title: s.getAttribute('data-judul') || document.title, url: s.getAttribute('data-bagi') }).catch(function () {}); }
  });
  document.querySelectorAll('[data-bagi]').forEach(function (b) { if (navigator.share) b.hidden = false; });
  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function tik() {
    document.querySelectorAll('[data-sale]').forEach(function (el) {
      var t = Date.parse(el.getAttribute('data-sale')); if (isNaN(t)) return;
      var d = Math.floor((t - Date.now()) / 1000);
      if (d <= 0) { el.textContent = 'sale berakhir'; return; }
      var h = Math.floor(d / 3600), hari = Math.floor(h / 24);
      el.textContent = (hari > 0 ? hari + ' hari ' : '') + pad(h % 24) + ':' + pad(Math.floor(d % 3600 / 60)) + ':' + pad(d % 60);
    });
  }
  if (document.querySelector('[data-sale]')) { tik(); setInterval(tik, 1000); }
})();

/* v1.9.3 — aksesibilitas & ketahanan: label tanpa "for" disambungkan ke kontrol di dalam .field; gambar yang gagal dimuat disembunyikan (tidak tampil ikon rusak) */
(function () {
  function sambung() {
    document.querySelectorAll('.field > label:not([for])').forEach(function (l, i) {
      var c = l.parentElement.querySelector('input:not([type=hidden]),select,textarea');
      if (!c || (c.labels && c.labels.length)) return;
      if (!c.id) c.id = 'f-auto-' + i + '-' + Math.random().toString(36).slice(2, 6);
      l.setAttribute('for', c.id);
    });
  }
  function gambarRusak(img) { if (img.complete && img.naturalWidth === 0 && img.currentSrc) img.style.visibility = 'hidden'; }
  document.addEventListener('error', function (e) { if (e.target && e.target.tagName === 'IMG') e.target.style.visibility = 'hidden'; }, true);
  document.addEventListener('DOMContentLoaded', function () { sambung(); document.querySelectorAll('img').forEach(gambarRusak); });
})();

/* v1.9.3 — nama aksesibel otomatis untuk kontrol formulir yang belum punya label (pembaca layar): dari judul kolom tabel, opsi pertama, atau nama field */
(function () {
  function nama() {
    var sel = 'select,textarea,input:not([type=hidden]):not([type=submit]):not([type=button])';
    document.querySelectorAll(sel).forEach(function (c) {
      if ((c.labels && c.labels.length) || c.getAttribute('aria-label') || c.getAttribute('aria-labelledby')) return;
      var t = c.title || '';
      var td = t ? null : c.closest('td');
      if (td && td.parentElement) {
        var tb = td.closest('table'), idx = Array.prototype.indexOf.call(td.parentElement.children, td);
        var th = tb && tb.querySelectorAll('thead th')[idx];
        if (th) t = (th.textContent || '').trim();
      }
      if (!t && c.type === 'checkbox') t = 'Pilih baris';
      if (!t && c.tagName === 'SELECT' && c.options[0]) t = (c.options[0].text || '').trim();
      if (!t) t = (c.getAttribute('placeholder') || c.name || c.type || '').replace(/[\[\]_]+/g, ' ').trim();
      if (t) c.setAttribute('aria-label', t.slice(0, 80));
    });
  }
  function thKosong() { document.querySelectorAll('th').forEach(function (h) { if (!h.textContent.trim() && !h.querySelector('input,button,img,svg')) { var s = document.createElement('span'); s.className = 'sr-only'; s.textContent = 'Aksi'; h.appendChild(s); } }); }
  function semua() { nama(); thKosong(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', semua); else semua();
})();

/* ===== v43 — Pop-up Proporsional Foto Bukti Packing & Foto Barang (Tanpa Pindah Tab Baru) ===== */
(function () {
  'use strict';
  var modal = null, daftar = [], idxAktif = 0, fokusLama = null;

  function pastikanModal() {
    if (modal) return modal;
    modal = document.createElement('div');
    modal.className = 'pf-lb';
    modal.hidden = true;
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-label', 'Pratinjau Foto');
    modal.innerHTML = '<div class="pf-lb-kotak">'
      + '<div class="pf-lb-head">'
      + '<span class="pf-lb-judul" data-pf-jdl>Foto Bukti Packing</span>'
      + '<span class="pf-lb-urut" data-pf-urut hidden>1 / 1</span>'
      + '<button type="button" class="pf-lb-x" data-pf-tutup aria-label="Tutup">&times;</button>'
      + '</div>'
      + '<div class="pf-lb-bingkai"><img data-pf-img alt="Foto"></div>'
      + '<div class="pf-lb-kaki">'
      + '<div class="pf-lb-nav" data-pf-nav hidden>'
      + '<button type="button" class="pf-lb-btn" data-pf-prev>‹ Sebelumnya</button>'
      + '<button type="button" class="pf-lb-btn" data-pf-next>Berikutnya ›</button>'
      + '</div>'
      + '<button type="button" class="pf-lb-btn utama" data-pf-tutup>Tutup</button>'
      + '</div>'
      + '</div>';
    document.body.appendChild(modal);

    modal.addEventListener('click', function (e) {
      if (e.target === modal || e.target.closest('[data-pf-tutup]')) {
        tutup();
      } else if (e.target.closest('[data-pf-prev]')) {
        tampil(idxAktif - 1);
      } else if (e.target.closest('[data-pf-next]')) {
        tampil(idxAktif + 1);
      }
    });
    return modal;
  }

  function tampil(idx) {
    if (!daftar.length) return;
    if (idx < 0) idx = daftar.length - 1;
    if (idx >= daftar.length) idx = 0;
    idxAktif = idx;
    var m = pastikanModal();
    var item = daftar[idx];
    var img = m.querySelector('[data-pf-img]');
    var jdl = m.querySelector('[data-pf-jdl]');
    var urut = m.querySelector('[data-pf-urut]');
    var nav = m.querySelector('[data-pf-nav]');
    img.src = item.src;
    img.alt = item.caption || 'Foto';
    jdl.textContent = item.caption || 'Foto Paket';
    if (daftar.length > 1) {
      urut.hidden = false;
      urut.textContent = (idx + 1) + ' / ' + daftar.length;
      nav.hidden = false;
    } else {
      urut.hidden = true;
      nav.hidden = true;
    }
  }

  function bukaDariElemen(el) {
    var wadah = el.closest('.pf-grid') || el.closest('.inv-det') || el.closest('.inv');
    var elemenSatuGrup = wadah ? Array.prototype.slice.call(wadah.querySelectorAll('[data-pf-popup]')) : [el];
    if (!elemenSatuGrup.length) elemenSatuGrup = [el];
    daftar = elemenSatuGrup.map(function (x) {
      return {
        el: x,
        src: x.getAttribute('data-pf-popup') || x.getAttribute('href') || x.src || '',
        caption: x.getAttribute('data-pf-caption') || x.getAttribute('alt') || 'Foto Bukti Packing'
      };
    });
    var idx = elemenSatuGrup.indexOf(el);
    if (idx < 0) idx = 0;
    var m = pastikanModal();
    fokusLama = document.activeElement;
    tampil(idx);
    m.hidden = false;
  }

  function tutup() {
    if (!modal || modal.hidden) return;
    modal.hidden = true;
    if (fokusLama && fokusLama.focus) { try { fokusLama.focus(); } catch (e) {} }
  }

  document.addEventListener('click', function (e) {
    var el = e.target.closest && e.target.closest('[data-pf-popup]');
    if (!el) return;
    e.preventDefault();
    bukaDariElemen(el);
  });

  document.addEventListener('keydown', function (e) {
    if (!modal || modal.hidden) return;
    if (e.key === 'Escape') tutup();
    else if (e.key === 'ArrowLeft' && daftar.length > 1) tampil(idxAktif - 1);
    else if (e.key === 'ArrowRight' && daftar.length > 1) tampil(idxAktif + 1);
  });
})();
