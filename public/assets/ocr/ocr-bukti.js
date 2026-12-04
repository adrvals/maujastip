/**
 * ocr-bukti.js (v1.9.2) — membaca nominal dari foto bukti transfer LANGSUNG DI BROWSER customer (gambar tidak dikirim ke pihak lain).
 * Mesin (±13 MB) baru dimuat saat customer memilih foto, dan tersimpan di cache browser sesudahnya.
 * Hasilnya hanya SARAN: kolom nominal terisi bila cukup yakin, customer tetap diminta memastikan; admin melihat apakah cocok.
 * Bila gagal / browser tidak mendukung → diam saja, formulir tetap berjalan seperti biasa.
 */
(function () {
  'use strict';
  var inp = document.getElementById('bk-file');
  if (!inp || !window.Worker || !window.WebAssembly) return;
  var base = inp.getAttribute('data-ocr-base');
  if (!base) return;
  base = new URL(base, location.href).href.replace(/\/?$/, '/');
  var form = inp.closest('form'), nominal = document.getElementById('bk-nominal');
  var info = form.querySelector('[data-ocr-info]');
  var hidA = form.querySelector('input[name="ocr_amount"]'), hidC = form.querySelector('input[name="ocr_conf"]');
  var worker = null, memuat = null, urutan = 0, hasil = null;

  function rp(n) { return 'Rp ' + Number(n).toLocaleString('id-ID'); }
  function pesan(html) { if (info) { info.innerHTML = html; info.hidden = !html; } }
  function skrip(src) {
    return new Promise(function (ok, gagal) {
      var s = document.createElement('script'); s.src = src; s.async = true;
      s.onload = ok; s.onerror = function () { gagal(new Error('muat ' + src)); };
      document.head.appendChild(s);
    });
  }
  function siapkan() {
    if (memuat) return memuat;
    memuat = skrip(base + 'ocr-nominal.js').then(function () { return skrip(base + 'tesseract.min.js'); }).then(function () {
      return window.Tesseract.createWorker('eng', 1, {
        workerPath: base + 'worker.min.js', corePath: base, langPath: base, gzip: false, workerBlobURL: true
      });
    }).then(function (w) { worker = w; return w; });
    memuat.catch(function () { memuat = null; });
    return memuat;
  }

  /** Perkecil (maks. 1800 px) + abu-abu + sedikit kontras → bacaan lebih stabil & lebih cepat. */
  function siapGambar(file) {
    return new Promise(function (ok, gagal) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        try {
          var k = Math.min(1, 1800 / Math.max(img.naturalWidth, img.naturalHeight));
          if (img.naturalWidth * k < 900) k = Math.min(2, 900 / img.naturalWidth);   // gambar kecil diperbesar sedikit
          var c = document.createElement('canvas'); c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
          var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
          try {
            var d = x.getImageData(0, 0, c.width, c.height), p = d.data, lo = 255, hi = 0, i, g;
            for (i = 0; i < p.length; i += 4) { g = (p[i] * 0.299 + p[i + 1] * 0.587 + p[i + 2] * 0.114) | 0; p[i] = p[i + 1] = p[i + 2] = g; if (g < lo) lo = g; if (g > hi) hi = g; }
            if (hi - lo > 40) { var f = 255 / (hi - lo); for (i = 0; i < p.length; i += 4) { g = ((p[i] - lo) * f) | 0; p[i] = p[i + 1] = p[i + 2] = g; } }
            x.putImageData(d, 0, 0);
          } catch (e) { /* tanpa pra-proses */ }
          URL.revokeObjectURL(url); ok(c);
        } catch (e) { URL.revokeObjectURL(url); gagal(e); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); gagal(new Error('gambar')); };
      img.src = url;
    });
  }

  function terapkan(h) {
    hasil = h;
    if (hidA) hidA.value = h && h.amount ? h.amount : '';
    if (hidC) hidC.value = h && h.amount ? h.conf : '';
    if (!h || !h.amount) { pesan('Nominal belum bisa dibaca otomatis dari gambar — ketik angkanya sesuai bukti ya.'); return; }
    var kosong = !nominal || String(nominal.value).replace(/\D/g, '') === '';
    if (kosong && h.conf !== 'rendah' && nominal) {
      nominal.value = String(h.amount);
      pesan('Terbaca dari gambar: <b>' + rp(h.amount) + '</b>. <b>Cek lagi</b> apakah sama dengan yang tertulis di bukti, ubah kalau beda.');
    } else if (kosong) {
      pesan('Mungkin nominalnya <b>' + rp(h.amount) + '</b> (kurang yakin). <a href="#" data-ocr-pakai>Pakai angka ini</a> kalau sama dengan bukti, atau ketik sendiri.');
    } else {
      var diketik = parseInt(String(nominal.value).replace(/\D/g, ''), 10);
      if (diketik === h.amount) pesan('✓ Angka yang kamu ketik sama dengan yang terbaca dari gambar (' + rp(h.amount) + ').');
      else pesan('⚠ Dari gambar terbaca <b>' + rp(h.amount) + '</b>, sedangkan kamu mengetik ' + rp(diketik) + '. <a href="#" data-ocr-pakai>Pakai ' + rp(h.amount) + '</a> atau periksa lagi.');
    }
  }

  inp.addEventListener('change', function () {
    var f = inp.files && inp.files[0], id = ++urutan;
    hasil = null; if (hidA) hidA.value = ''; if (hidC) hidC.value = '';
    if (!f || !/^image\//.test(f.type)) { pesan(''); return; }
    pesan('⏳ Membaca nominal dari gambar… (pertama kali agak lama karena mengunduh pembaca teks, ±13 MB — hanya sekali)');
    Promise.all([siapkan(), siapGambar(f)]).then(function (r) {
      return r[0].recognize(r[1]);
    }).then(function (res) {
      if (id !== urutan) return;
      terapkan(window.OcrNominal.baca(res && res.data ? res.data.text : ''));
    }).catch(function () { if (id === urutan) pesan(''); });
  });

  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-ocr-pakai]');
    if (!a || !hasil || !nominal) return;
    e.preventDefault(); nominal.value = String(hasil.amount); terapkan(hasil);
  });

  // peringatan terakhir sebelum terkirim bila angka yang diketik berbeda dari yang terbaca
  form.addEventListener('submit', function (e) {
    if (!hasil || !hasil.amount || !nominal) return;
    var diketik = parseInt(String(nominal.value).replace(/\D/g, ''), 10);
    if (diketik && diketik !== hasil.amount && !confirm('Angka yang kamu ketik (' + rp(diketik) + ') berbeda dengan yang terbaca dari gambar (' + rp(hasil.amount) + ').\n\nKirim dengan angka yang kamu ketik?')) {
      e.preventDefault(); e.stopImmediatePropagation(); nominal.focus();
    }
  }, true);
})();
