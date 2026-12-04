// v30 — panel admin: tahan-1-detik untuk aksi uang, toast "↶ Batalkan", cari barang di Packing, dll. Tanpa pustaka luar.
(function () {
  'use strict';

  /** Toast kecil dengan tombol "↶ Batalkan" opsional. */
  function toast(teks, opsi) {
    opsi = opsi || {};
    var d = document.createElement('div');
    d.className = 'v30-toast' + (opsi.jenis ? ' ' + opsi.jenis : '');
    d.setAttribute('role', 'status');
    d.appendChild(document.createTextNode(teks));
    if (opsi.batal) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = '↶ Batalkan';
      b.addEventListener('click', function () { d.remove(); opsi.batal(); });
      d.appendChild(b);
    }
    document.body.appendChild(d);
    setTimeout(function () { d.remove(); }, opsi.batal ? 7000 : 3500);
    return d;
  }
  window.V30 = { toast: toast };

  // ------------------------------------------------------------------ tahan 1 detik (anti salah pencet untuk aksi uang)
  var tahan = null;
  function kirimDengan(b) {
    var f = b.form;
    if (f && f.requestSubmit) f.requestSubmit(b);
    else if (f) { var h = document.createElement('input'); h.type = 'hidden'; h.name = b.name; h.value = b.value; if (b.name) f.appendChild(h); f.submit(); }
  }
  function mulaiTahan(b) {
    batalTahan();
    b.classList.add('menahan');
    tahan = { b: b, selesai: false, t: setTimeout(function () {
      b.classList.remove('menahan');
      tahan.selesai = true;
      try { if (navigator.vibrate) navigator.vibrate(15); } catch (e) { /* abaikan */ }
      kirimDengan(b);
    }, 1000) };
  }
  function batalTahan() { if (tahan) { if (!tahan.selesai) clearTimeout(tahan.t); tahan.b.classList.remove('menahan'); tahan = null; } }
  document.addEventListener('pointerdown', function (e) { var b = e.target.closest && e.target.closest('[data-tahan]'); if (b && !b.disabled && e.button === 0) mulaiTahan(b); });
  ['pointerup', 'pointercancel'].forEach(function (n) { document.addEventListener(n, function () { if (tahan && !tahan.selesai) { batalTahan(); toast('Tahan tombolnya 1 detik untuk melanjutkan.'); } else tahan = null; }, true); });
  document.addEventListener('pointerleave', function (e) { if (tahan && e.target === tahan.b && !tahan.selesai) batalTahan(); }, true);
  // klik biasa tidak pernah langsung menjalankan aksi; keyboard (Enter/Spasi) memakai konfirmasi sebagai pengganti menahan
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-tahan]');
    if (!b) return;
    e.preventDefault(); e.stopPropagation();
    if (e.detail === 0 && window.confirm((b.getAttribute('title') || 'Lanjutkan?') + '\n\nOK = lanjutkan')) kirimDengan(b);
  }, true);
  document.addEventListener('contextmenu', function (e) { if (e.target.closest && e.target.closest('[data-tahan]')) e.preventDefault(); });

  // ------------------------------------------------------------------ #15 Packing: "Tampilkan semua barang" saat mencari nama barang
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-pk-semua]');
    if (!b) return;
    var kartu = b.closest('[data-kartu-invoice]'); if (!kartu) return;
    var buka = b.getAttribute('aria-expanded') !== 'true';
    kartu.querySelectorAll('tr.pk-lain').forEach(function (tr) { tr.classList.toggle('pk-tersembunyi', !buka); });
    b.setAttribute('aria-expanded', buka ? 'true' : 'false');
    b.textContent = (buka ? '▾ Sembunyikan barang lain' : '▸ Tampilkan semua barang (' + kartu.querySelectorAll('tr.pk-lain').length + ' lainnya)');
  });

  // ------------------------------------------------------------------ tab menu yang aktif selalu terlihat (bisa digeser di HP)
  document.querySelectorAll('.tab-kirim a.aktif, .tabs a.active').forEach(function (a) {
    try { var p = a.parentNode; if (p.scrollWidth > p.clientWidth) p.scrollLeft = a.offsetLeft - (p.clientWidth - a.offsetWidth) / 2; } catch (e) { /* abaikan */ }
  });

  // ------------------------------------------------------------------ input angka rupiah sederhana
  document.addEventListener('input', function (e) {
    var el = e.target;
    if (!el.matches || !el.matches('[data-angka]')) return;
    var v = String(el.value).replace(/[^0-9]/g, '');
    el.value = v ? Number(v).toLocaleString('id-ID') : '';
  });
})();
