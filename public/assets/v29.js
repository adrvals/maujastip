// v29 — tambahan portal customer: buka rincian, menu atas yang menyesuaikan lebar layar, pop-up alamat kurir.
(function () {
  'use strict';

  /* tautan [data-buka="id"]: buka <details id> lalu gulir ke sana */
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-buka]');
    if (!a) return;
    var d = document.getElementById(a.getAttribute('data-buka'));
    if (!d) return;
    e.preventDefault();
    if (d.tagName === 'DETAILS') d.open = true;
    d.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  /* (3) pop-up "Lengkapi alamat" saat memilih J&T / Paxel dengan alamat yang belum lengkap */
  var lk = document.querySelector('[data-lengkapi]');
  if (lk) {
    var lkForm = lk.querySelector('[data-lk-form]'), lkMetode = lk.querySelector('[data-lk-metode]');
    var namaKurir = { jnt: 'J&T', paxel: 'Paxel' };
    var bukaLk = function (metode) {
      var simpanSaja = metode === 'simpan';
      lkForm.action = lkForm.getAttribute(simpanSaja ? 'data-aksi-simpan' : 'data-aksi-pilih');
      lkMetode.value = simpanSaja ? '' : metode;
      lk.querySelectorAll('[data-lk-akun]').forEach(function (i) { i.disabled = !simpanSaja; });
      var t = lk.querySelector('[data-lk-teks]');
      if (t) t.textContent = simpanSaja ? 'Kurirmu butuh alamat lengkap supaya paket bisa dikirim. Isi data yang masih kosong di bawah ini.'
                                        : 'Supaya paketmu bisa dikirim lewat ' + (namaKurir[metode] || 'kurir') + ', isi data yang masih kosong di bawah ini.';
      lk.hidden = false; document.documentElement.classList.add('lk-buka');
      var f = lk.querySelector('input:not([type=hidden]),textarea');
      if (f) setTimeout(function () { try { f.focus({ preventScroll: true }); } catch (er) { f.focus(); } }, 60);
    };
    var tutupLk = function () {
      lk.hidden = true; document.documentElement.classList.remove('lk-buka');
      try { sessionStorage.setItem('lk-nanti', '1'); } catch (er) { /* abaikan */ }
    };
    lk.addEventListener('click', function (e) { if (e.target === lk || e.target.closest('[data-lk-tutup]')) tutupLk(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !lk.hidden) tutupLk(); });
    var kf = document.querySelector('[data-kurir-form]');
    if (kf && kf.getAttribute('data-alamat-kurang') === '1') {
      var butuh = (kf.getAttribute('data-butuh-alamat') || '').split(',');
      kf.addEventListener('click', function (e) {
        var b = e.target.closest('button[name=metode]');
        if (!b || butuh.indexOf(b.value) < 0) return;
        e.preventDefault();
        bukaLk(b.value);
      });
    }
    var oto = lk.getAttribute('data-buka-otomatis');
    var nanti = false; try { nanti = sessionStorage.getItem('lk-nanti') === '1'; } catch (er) { /* abaikan */ }
    if (oto && (oto !== 'simpan' || !nanti)) bukaLk(oto);
  }

  /* (6) menu atas di laptop: kalau tidak muat satu baris, menu paling kanan masuk ke tombol "Lainnya ▾"
     (tidak ada lagi menu yang tertimpa ikon Instagram/TikTok/WhatsApp) */
  var nav = document.querySelector('.navwrap .nav'), menu = nav && nav.querySelector('.menu');
  if (nav && menu) {
    var asli = Array.prototype.slice.call(menu.querySelectorAll(':scope > a'));
    var wadah = document.createElement('div'); wadah.className = 'menu-lain'; wadah.hidden = true;
    var tbl = document.createElement('button'); tbl.type = 'button'; tbl.className = 'ml-tbl';
    tbl.setAttribute('aria-haspopup', 'true'); tbl.setAttribute('aria-expanded', 'false'); tbl.innerHTML = 'Lainnya <span aria-hidden="true">▾</span>';
    var isi = document.createElement('div'); isi.className = 'ml-isi'; isi.hidden = true;
    wadah.appendChild(tbl); wadah.appendChild(isi); menu.appendChild(wadah);
    var tutup = function () { isi.hidden = true; tbl.setAttribute('aria-expanded', 'false'); };
    tbl.addEventListener('click', function (e) { e.stopPropagation(); isi.hidden = !isi.hidden; tbl.setAttribute('aria-expanded', isi.hidden ? 'false' : 'true'); });
    document.addEventListener('click', function (e) { if (!wadah.contains(e.target)) tutup(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });
    var lebihi = function () {
      var kanan = nav.querySelector('.kanan');
      if (!kanan) return false;
      var kanan0 = kanan.getBoundingClientRect().left, kanandari = 0;
      Array.prototype.forEach.call(menu.children, function (el) {
        if (el.hidden || el === isi) return;
        var r = el.getBoundingClientRect();
        if (r.width > 0 && r.right > kanandari) kanandari = r.right;
      });
      return kanandari > kanan0 - 10 || nav.scrollWidth > nav.clientWidth + 1;
    };
    var atur = function () {
      tutup();
      asli.forEach(function (a) { menu.insertBefore(a, wadah); });
      wadah.hidden = true; tbl.classList.remove('on');
      if (getComputedStyle(menu).display === 'none') return;   // layar kecil: pakai menu laci (burger)
      var pindah = [];
      for (var i = asli.length - 1; i >= 1 && lebihi(); i--) {
        wadah.hidden = false;
        pindah.unshift(asli[i]);
        isi.insertBefore(asli[i], isi.firstChild);
      }
      if (pindah.some(function (a) { return a.classList.contains('on'); })) tbl.classList.add('on');
    };
    var tunda;
    window.addEventListener('resize', function () { clearTimeout(tunda); tunda = setTimeout(atur, 120); });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(atur);
    atur();
  }
})();
