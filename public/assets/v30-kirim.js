// v41 — Scan QR & Mode Gudang 3 Tahap Terkunci (1. Siapkan Barang -> 2. Paket Ready -> 3. Mode Kirim/Drop):
// - Terkunci per mode: scan berulang di Mode 1 (Siapkan) atau Mode 2 (Paket Ready) TIDAK AKAN pernah lompat otomatis jadi Dikirim/Drop.
// - Di Mode 1 (Siapkan Barang), daftar barang langsung terbuka & bisa diketuk 1x untuk menandai barang kecil yang masih terselip/dicari.
// - Di Mode 2 (Paket Ready), bila masih ada barang yang ditandai terselip atau invoice belum lunas, sistem memberi alarm peringatan jelas.
// - Counter jumlah paket fisik (Sedang Disiapkan, Paket Ready, Sudah Dikirim) bergerak hidup setiap kali scan.
(function () {
  'use strict';
  var akar = document.querySelector('[data-mode-kirim]'); if (!akar) return;
  var URL_CARI = akar.getAttribute('data-cari'), URL_AKSI = akar.getAttribute('data-aksi'), URL_FOTO = akar.getAttribute('data-foto');
  var CSRF = akar.getAttribute('data-csrf'), BOLEH_FOTO = akar.getAttribute('data-boleh-foto') === '1';
  var elKartu = akar.querySelector('[data-kartu]'), elInfo = akar.querySelector('[data-info]'), elRiwayat = akar.querySelector('[data-riwayat]');
  var elPetunjuk = akar.querySelector('[data-petunjuk]');
  var kotakScan = akar.querySelector('[data-scan-kotak]'), tKamera = akar.querySelector('[data-kamera]');
  var formKetik = akar.querySelector('[data-form-ketik]'), input = akar.querySelector('[data-input]');
  var kotakDropSemua = akar.querySelector('[data-kotak-drop-semua]');
  var selFilterEks = akar.querySelector('[data-filter-eks]');
  var elNotif = akar.querySelector('[data-notif-kilat]'), elNotifTeks = akar.querySelector('[data-notif-teks]'), elNotifBatal = akar.querySelector('[data-notif-batal]');
  var elJmlRiwayat = akar.querySelector('[data-jml-riwayat]');
  var elRekapSiap = akar.querySelector('[data-rekap-disiapkan]');
  var elRekapReady = akar.querySelector('[data-rekap-ready]');
  var elRekapKirim = akar.querySelector('[data-rekap-dikirim]');

  var kartu = null, sibuk = false, terakhir = { teks: '', t: 0 }, kamera = null, kameraNyala = false, tunggu = null;
  var modeAwalAttr = akar.getAttribute('data-mode-awal') || 'siapkan';
  var modeSimpan = '';
  try { modeSimpan = sessionStorage.getItem('mji_qr_mode') || ''; } catch (e) {}
  var modeKerja = (['siapkan', 'ready', 'drop'].indexOf(modeSimpan) >= 0 && !/[?&]mode=/.test(location.search))
    ? modeSimpan
    : (['siapkan', 'ready', 'drop'].indexOf(modeAwalAttr) >= 0 ? modeAwalAttr : 'siapkan');
  var modeUbahResi = false, slotAktif = '', antreanScan = [], timerNotif = null, totalDiproses = 0;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  function notifKilat(teks, opsi) {
    opsi = opsi || {};
    if (!elNotif || !elNotifTeks) return;
    if (timerNotif) clearTimeout(timerNotif);
    var gagal = opsi.jenis === 'gagal';
    var warn = opsi.jenis === 'warn';
    elNotif.style.background = gagal ? '#FEF2F2' : (warn ? '#FFFBEB' : '#DCFCE7');
    elNotif.style.color = gagal ? '#991B1B' : (warn ? '#92400E' : '#14532D');
    elNotif.style.border = '2px solid ' + (gagal ? '#F87171' : (warn ? '#FBBF24' : '#22C55E'));
    elNotifTeks.innerHTML = esc(teks);
    if (elNotifBatal) {
      if (typeof opsi.batal === 'function') {
        elNotifBatal.hidden = false;
        elNotifBatal.onclick = function () {
          elNotif.hidden = true;
          opsi.batal();
        };
      } else {
        elNotifBatal.hidden = true;
        elNotifBatal.onclick = null;
      }
    }
    elNotif.hidden = false;
    timerNotif = setTimeout(function () { elNotif.hidden = true; }, gagal || warn ? 5000 : 2600);
  }

  function getar(pola) { try { if (navigator.vibrate) navigator.vibrate(pola || 35); } catch (e) {} }
  function bip(ok) {
    try {
      var A = window.AudioContext || window.webkitAudioContext; if (!A) return;
      var c = bip.c || (bip.c = new A()), o = c.createOscillator(), g = c.createGain();
      o.frequency.value = ok ? 1250 : 280; g.gain.value = 0.11; o.connect(g); g.connect(c.destination); o.start(); o.stop(c.currentTime + (ok ? 0.08 : 0.32));
    } catch (e) {}
  }
  function info(t) { if (elInfo) elInfo.textContent = t; }

  function perbaruiAngkaSiapDrop(n, ringkasan) {
    if (typeof n === 'number') {
      if (kotakDropSemua) kotakDropSemua.hidden = n <= 0;
      akar.querySelectorAll('[data-angka-siap-drop],[data-angka-siap-drop2]').forEach(function (el) { el.textContent = n; });
    }
    if (ringkasan && typeof ringkasan === 'object') {
      if (elRekapSiap && ringkasan.disiapkan !== undefined) elRekapSiap.textContent = ringkasan.disiapkan;
      if (elRekapReady && ringkasan.ready !== undefined) elRekapReady.textContent = ringkasan.ready;
      if (elRekapKirim && ringkasan.dikirim !== undefined) elRekapKirim.textContent = ringkasan.dikirim;
    }
  }

  function terapkanTombolMode() {
    akar.querySelectorAll('[data-pilih-mode]').forEach(function (b) {
      var on = b.getAttribute('data-pilih-mode') === modeKerja;
      b.classList.toggle('aktif', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    if (modeKerja === 'drop') {
      if (elPetunjuk) elPetunjuk.innerHTML = '🚚 <b>Tahap 3 — Mode Kirim (Drop) Aktif:</b> Scan <b>QR Label Web</b> atau <b>Barcode Resi Kurir</b> saat paket diserahkan ke ekspedisi — langsung tercatat <b>Sudah Dikirim ✓</b>!';
      info('Mode 3 (Kirim/Drop): Arahkan kamera ke QR label atau barcode resi paket');
    } else if (modeKerja === 'ready') {
      if (elPetunjuk) elPetunjuk.innerHTML = '🏷️ <b>Tahap 2 — Mode Paket Ready Aktif:</b> Scan <b>QR Label Web</b> saat dus sudah ditutup &amp; masuk tumpukan siap kirim. Jika sudah ada resi kurir, lanjut scan <b>Barcode Resi</b> (opsional). Tidak akan lompat ke Dikirim walau di-scan ulang.';
      info('Mode 2 (Paket Ready): Arahkan kamera ke QR label paket (atau barcode resi)');
    } else {
      if (elPetunjuk) elPetunjuk.innerHTML = '📦 <b>Tahap 1 — Mode Siapkan Barang Aktif:</b> Scan <b>QR Label Web</b> saat bongkar koper / sortir ke plastik customer. Jika ada barang kecil yang masih terselip, tinggal ketuk nama barangnya di bawah kartu untuk menandai <b>Masih Dicari</b>.';
      info('Mode 1 (Siapkan Barang): Arahkan kamera ke QR label paket');
    }
  }

  akar.querySelectorAll('[data-pilih-mode]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      modeKerja = btn.getAttribute('data-pilih-mode') || 'siapkan';
      try { sessionStorage.setItem('mji_qr_mode', modeKerja); } catch (e) {}
      terapkanTombolMode();
      if (kartu) tampil(kartu);
    });
  });
  terapkanTombolMode();

  // Tombol 1-Klik Kirim Sekaligus Semua Paket Ready
  var btnDropSemua = akar.querySelector('[data-btn-drop-semua]');
  if (btnDropSemua) {
    btnDropSemua.addEventListener('click', function () {
      if (sibuk) return;
      var jml = akar.querySelector('[data-angka-siap-drop]') ? akar.querySelector('[data-angka-siap-drop]').textContent : '';
      if (!confirm('Tandai SEMUA (' + jml + ' paket Ready) pada buku trip ini sebagai SUDAH DIKIRIM / DIDROP KE EKSPEDISI sekarang?')) return;
      sibuk = true;
      kirim(URL_AKSI, { aksi: 'drop_semua', id: kartu ? kartu.id : 0 }).then(function (d) {
        sibuk = false;
        if (!d.ok) { bip(false); notifKilat(d.pesan || 'Gagal.', { jenis: 'gagal' }); return; }
        bip(true); getar([35, 25, 35]);
        perbaruiAngkaSiapDrop(d.siap_drop_n || 0, d.ringkasan_tahap);
        if (d.kartu) tampil(d.kartu);
        riwayat('✓ ' + d.pesan, true);
        var undo = d.undo;
        notifKilat(d.pesan, undo ? { jenis: 'ok', batal: function () { batalkan(kartu ? kartu.id : 0, undo); } } : { jenis: 'ok' });
      }).catch(function () { sibuk = false; });
    });
  }

  function ambil(url) { return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }); }
  function kirim(url, data) {
    var fd = new FormData(); fd.append('_csrf', CSRF); fd.append('ajax', '1');
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); });
  }

  function riwayat(teks, ok) {
    totalDiproses++;
    if (elJmlRiwayat) elJmlRiwayat.textContent = totalDiproses;
    var li = document.createElement('li'); li.className = ok ? 'ok' : 'gagal';
    li.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) + ' · ' + teks;
    elRiwayat.insertBefore(li, elRiwayat.firstChild);
    while (elRiwayat.children.length > 25) elRiwayat.removeChild(elRiwayat.lastChild);
    akar.querySelector('[data-riwayat-judul]').hidden = false;
  }

  function labelMji(t) {
    return /[?&](k|q)=\d{1,10}(?:\.[cs]\d{1,10})?\.[0-9a-f]{6}\b/i.test(t)
        || /^\d{1,10}(?:\.[cs]\d{1,10})?\.[0-9a-f]{6}$/i.test(t)
        || /^INV-[A-Z0-9-]+$/i.test(t);
  }

  function prosesAntreanBerikutnya() {
    if (!sibuk && antreanScan.length > 0) {
      var k = antreanScan.shift();
      terimaLangsung(k);
    }
  }

  function terima(teks) {
    teks = String(teks || '').trim(); if (!teks) return;
    var now = Date.now();
    if (teks === terakhir.teks && now - terakhir.t < 950) return;
    terakhir = { teks: teks, t: now };
    if (sibuk) {
      if (antreanScan.indexOf(teks) < 0) antreanScan.push(teks);
      return;
    }
    terimaLangsung(teks);
  }

  function terimaLangsung(teks) {
    // 1. Jika di Mode 3 (Kirim / Drop): scan QR label maupun barcode resi langsung proses Mode Drop
    if (modeKerja === 'drop') {
      return cari(teks, 'drop');
    }
    // 2. Jika yang di-scan adalah QR Label MJI (atau Nomor Invoice INV-...):
    //    Selalu jalankan sesuai mode aktif ('siapkan' atau 'ready') dan TIDAK PERNAH lompat jadi 'drop'!
    if (labelMji(teks)) {
      return cari(teks, modeKerja);
    }
    // 3. Jika yang di-scan bukan QR Label MJI (berarti Barcode Resi Kurir):
    //    Jika ada kartu terbuka di Mode 2 (Ready), sedang ubah resi, atau kartu belum ada resi/metode, langsung tempelkan resi & deteksi ekspedisi otomatis!
    if (kartu && !kartu.sudah && (modeKerja === 'ready' || modeUbahResi || kartu.langkah === 'resi' || kartu.langkah === 'metode')) {
      return simpanResi(teks, false);
    }
    // Selain itu coba cari berdasarkan nomor resi sesuai mode aktif
    cari(teks, modeKerja);
  }

  function cari(kode, modeScan) {
    modeScan = modeScan || modeKerja || 'siapkan';
    sibuk = true;
    info(modeScan === 'drop' ? 'Menandai dikirim…' : (modeScan === 'ready' ? 'Menandai Paket Ready…' : 'Menandai Sedang Disiapkan…'));
    var filterEks = selFilterEks ? selFilterEks.value : '';
    var url = URL_CARI + '&kode=' + encodeURIComponent(kode)
            + '&mode_scan=' + encodeURIComponent(modeScan)
            + (modeScan === 'drop' ? '&auto_drop=1' : '')
            + (filterEks ? '&filter_eks=' + encodeURIComponent(filterEks) : '');
    ambil(url).then(function (d) {
      sibuk = false;
      if (!d.ok) {
        bip(false); getar([60, 40, 60]);
        info(d.pesan || 'Tidak dikenali.');
        notifKilat(d.pesan || 'Kode tidak dikenali.', { jenis: 'gagal' });
        riwayat('✗ ' + kode + ' — ' + (d.pesan || 'tidak dikenali'), false);
        prosesAntreanBerikutnya();
        return;
      }
      modeUbahResi = false;
      slotAktif = d.kartu.slot_aktif || '';
      perbaruiAngkaSiapDrop(d.kartu.siap_drop_n, d.kartu.ringkasan_tahap);
      tampil(d.kartu);

      if (d.salah_ekspedisi || d.peringatan_kurang) {
        bip(false); getar([100, 50, 100, 50, 100]);
        notifKilat(d.pesan, { jenis: 'gagal' });
        riwayat('⚠️ ' + d.pesan, false);
        info('⚠️ Periksa peringatan pada kartu di bawah.');
        prosesAntreanBerikutnya();
        return;
      }

      if (d.belum_lunas_warn) {
        bip(false); getar([80, 40, 80]);
      } else {
        bip(true); getar(30);
      }

      var eksNama = d.kartu.ekspedisi_info ? d.kartu.ekspedisi_info.nama : d.kartu.kirim;
      var undo = d.undo, id = d.kartu.id;
      if (d.auto_dropped) {
        riwayat('🚚 [' + eksNama + '] ' + d.kartu.nama + ' (' + d.kartu.nomor + ') — Sudah Dikirim ✓', true);
        notifKilat(d.pesan || ('🚚 [' + eksNama + '] ' + d.kartu.nama + ' — Sudah Dikirim ✓'), undo ? { jenis: 'ok', batal: function () { batalkan(id, undo); } } : { jenis: 'ok' });
        info('✓ ' + d.kartu.nama + ' (' + eksNama + ') dikirim! Langsung scan paket berikutnya');
      } else if (modeScan === 'ready') {
        riwayat('🏷️ [' + eksNama + '] ' + d.kartu.nama + ' — Paket Ready ✓', true);
        var teksReady = d.pesan || ('🏷️ ' + d.kartu.nama + ' — Paket Ready ✓');
        if (d.belum_lunas_warn) teksReady += ' · ⚠️ BELUM LUNAS (' + d.kartu.sisa + ')';
        notifKilat(teksReady, undo ? { jenis: d.belum_lunas_warn ? 'warn' : 'ok', batal: function () { batalkan(id, undo); } } : { jenis: d.belum_lunas_warn ? 'warn' : 'ok' });
        info(d.kartu.langkah === 'resi' ? ('Paket Ready ✓ Scan BARCODE RESI untuk ' + d.kartu.nama + ' (opsional) atau lanjut QR berikutnya') : ('Paket Ready ✓ Langsung scan QR paket berikutnya'));
      } else {
        riwayat('📦 ' + d.kartu.nama + ' — Sedang Disiapkan (' + d.kartu.siap + '/' + d.kartu.jml + ' brg) ✓', true);
        var teksSiap = d.pesan || ('📦 ' + d.kartu.nama + ' — Sedang Disiapkan ✓');
        notifKilat(teksSiap, undo ? { jenis: 'ok', batal: function () { batalkan(id, undo); } } : { jenis: 'ok' });
        info('📦 ' + d.kartu.nama + ' disiapkan ✓ Cek daftar barang di bawah atau scan QR berikutnya');
      }
      prosesAntreanBerikutnya();
    }).catch(function () {
      sibuk = false; info('Koneksi gagal — coba lagi.'); bip(false);
      prosesAntreanBerikutnya();
    });
  }

  function aksi(data, sukses) {
    if (!kartu) return;
    sibuk = true;
    data.id = kartu.id;
    if (slotAktif && !data.slot) data.slot = slotAktif;
    return kirim(URL_AKSI, data).then(function (d) {
      sibuk = false;
      if (!d.ok) {
        bip(false); getar([60, 40, 60]);
        notifKilat(d.pesan || 'Gagal.', { jenis: 'gagal' });
        riwayat('✗ ' + kartu.nama + ' — ' + (d.pesan || 'gagal'), false);
        prosesAntreanBerikutnya();
        return d;
      }
      bip(true); getar(25);
      var undo = d.undo, id = kartu.id, nama = kartu.nama;
      var eksNama = (d.kartu && d.kartu.ekspedisi_info) ? d.kartu.ekspedisi_info.nama : (kartu.kirim || '');
      modeUbahResi = false;
      slotAktif = d.kartu.slot_aktif || '';
      perbaruiAngkaSiapDrop(d.siap_drop_n, d.ringkasan_tahap);
      tampil(d.kartu);
      riwayat('✓ [' + eksNama + '] ' + nama + ' — ' + d.pesan, true);
      notifKilat('[' + eksNama + '] ' + nama + ' — ' + d.pesan, undo ? { jenis: 'ok', batal: function () { batalkan(id, undo); } } : { jenis: 'ok' });
      if (sukses) sukses(d);
      prosesAntreanBerikutnya();
      return d;
    }).catch(function () {
      sibuk = false;
      notifKilat('Koneksi gagal — coba lagi.', { jenis: 'gagal' });
      prosesAntreanBerikutnya();
    });
  }

  function batalkan(id, undo) {
    var data = { id: id }; Object.keys(undo).forEach(function (k) { data[k] = undo[k]; });
    kirim(URL_AKSI, data).then(function (d) {
      if (!d.ok) { notifKilat(d.pesan || 'Gagal membatalkan.', { jenis: 'gagal' }); return; }
      perbaruiAngkaSiapDrop(d.siap_drop_n, d.ringkasan_tahap);
      if (d.kartu && kartu && kartu.id === id) { slotAktif = d.kartu.slot_aktif || ''; tampil(d.kartu); }
      riwayat('↶ dibatalkan', true);
      notifKilat(d.pesan || 'Dibatalkan.', { jenis: 'warn' });
    });
  }

  function simpanResi(resi, paksa) {
    if (!kartu) return;
    if (!kartu.lunas && !paksa) { tunggu = resi; tampil(kartu); info('Belum lunas — konfirmasi dulu di layar'); bip(false); return; }
    tunggu = null;
    aksi({ aksi: 'resi', resi: resi, slot: slotAktif }, function (d) {
      if (d.kartu && d.kartu.langkah === 'resi') {
        info('🏷️ Resi tersimpan ✓ Lanjut pindai resi untuk koli berikutnya');
      } else {
        info('🏷️ Resi tersimpan & Paket Ready ✓ Langsung pindai QR label paket berikutnya!');
      }
    });
  }

  // ------------------------------------------------------------------ kartu paket
  function tampil(k) {
    kartu = k;
    if (!slotAktif && k.slot_aktif) slotAktif = k.slot_aktif;
    var eks = k.ekspedisi_info || {
      nama: k.kirim || 'BELUM DIPILIH',
      sumber_label: '',
      warna_bg: '#F8FAFC',
      warna_teks: '#334155',
      warna_border: '#CBD5E1'
    };

    var stKemasan = k.status_kemasan || (k.sudah ? 'dikirim' : (k.resi ? 'ready' : (k.siap > 0 ? 'disiapkan' : 'belum')));
    var badgeStatus = k.sudah
      ? '<span class="badge b-hijau">🚚 Sudah Dikirim</span>'
      : (stKemasan === 'ready'
          ? '<span class="badge b-biru">🏷️ Paket Ready (Siap Kirim)</span>'
          : (stKemasan === 'disiapkan'
              ? '<span class="badge b-kuning">📦 Sedang Disiapkan</span>'
              : '<span class="badge b-abu">⏳ Belum Disiapkan</span>'));

    var h = '<div class="mk-kartu' + (k.sudah ? ' mk-selesai' : '') + '">';

    // Peringatan Mencolok Bila Customer Belum Lunas
    if (!k.lunas && !k.sudah) {
      h += '<div class="mk-alert-lunas">'
        + '<div><b>⚠️ PERINGATAN: INVOICE INI BELUM LUNAS!</b><div style="font-size:.82rem;margin-top:2px">Masih kurang bayar <b>' + esc(k.sisa) + '</b> dari total ' + esc(k.total) + '. Pisahkan dulu paket ini agar tidak ikut diserahkan ke kurir sebelum lunas.</div></div>'
        + '</div>';
    }

    // Banner Ekspedisi Pilihan Penerima
    h += '<div style="margin:0 0 12px;padding:10px 14px;border-radius:12px;background:' + esc(eks.warna_bg) + ';border:2px solid ' + esc(eks.warna_border) + ';color:' + esc(eks.warna_teks) + ';display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">'
      + '<div><div style="font-size:.72rem;font-weight:800;letter-spacing:.04em;opacity:.85">🚚 EKSPEDISI PILIHAN PENERIMA:</div>'
      + '<div style="font-size:1.15rem;font-weight:900;line-height:1.25">' + esc(eks.nama) + '</div></div>'
      + (eks.sumber_label ? '<span style="font-size:.74rem;font-weight:800;padding:4px 10px;border-radius:99px;background:rgba(255,255,255,.9);border:1px solid ' + esc(eks.warna_border) + '">' + esc(eks.sumber_label) + '</span>' : '')
      + '</div>';

    var kurangBrg = Math.max(0, (k.jml || 0) - (k.siap || 0));
    h += '<div class="mk-atas"><div><h2>' + esc(k.nama) + '</h2><div class="muted kecil mono">' + esc(k.nomor) + (k.trip ? ' · ' + esc(k.trip) : '') + '</div></div>'
      + badgeStatus + '</div>'
      + '<div class="mk-lencana">'
      + (k.lunas ? '<span class="badge b-hijau">✓ Lunas</span>' : '<span class="badge b-merah">Belum lunas · sisa ' + esc(k.sisa) + '</span>')
      + (kurangBrg > 0 ? '<span class="badge b-kuning">⚠️ Kurang ' + kurangBrg + ' jenis barang (' + k.siap + '/' + k.jml + ')</span>' : '<span class="badge b-hijau">✓ Barang Lengkap (' + k.siap + '/' + k.jml + ')</span>')
      + '<span class="badge b-biru">' + esc(k.kirim) + (k.dikunci ? ' 🔒' : '') + '</span>'
      + (k.jml_slot > 1 ? '<span class="badge b-oranye">📦 ' + k.jml_slot + ' Koli / Split</span>' : '')
      + '<span class="badge b-abu">' + k.pcs + ' pcs</span>'
      + (k.foto ? '<span class="badge b-abu">📸 ' + k.foto + ' foto</span>' : '')
      + (k.kebiasaan ? '<span class="kb-bayar kb-' + esc(k.kebiasaan_kode) + '">' + esc(k.kebiasaan) + '</span>' : '')
      + '</div>';

    // Daftar Isi Barang Interaktif (Terbuka otomatis agar saat bongkar koper bisa 1-tap tandai barang kecil yang terselip!)
    if (k.barang && k.barang.length) {
      h += '<div class="mk-checklist-box">'
        + '<div class="mk-checklist-head">'
        + '<span>📋 <b>Daftar Barang Customer Ini (' + k.siap + '/' + k.jml + ' masuk plastik/dus)</b></span>'
        + '<small class="muted">Ketuk barang bila ada yang masih terselip / dicari</small>'
        + '</div>'
        + '<div class="mk-checklist-list">';
      k.barang.forEach(function (b) {
        h += '<button type="button" class="mk-item-btn ' + (b.siap ? 'siap' : 'cari') + '" data-toggle-barang="' + b.id + '" data-siap-now="' + (b.siap ? '1' : '0') + '">'
          + '<span class="mk-item-ikon">' + (b.siap ? '✅' : '⚠️') + '</span>'
          + '<span class="mk-item-nama"><b>' + esc(b.nama) + '</b>' + (b.notes ? ' <small>(' + esc(b.notes) + ')</small>' : '') + '</span>'
          + '<span class="mk-item-qty">×' + b.qty + '</span>'
          + '<span class="mk-item-st">' + (b.siap ? 'Sudah Masuk' : 'Masih Dicari') + '</span>'
          + '</button>';
      });
      h += '</div></div>';
    }

    if (k.slots && k.slots.length > 1) {
      h += '<div style="margin:8px 0;padding:10px 12px;background:#F8F7FC;border:1px solid #E6E3F5;border-radius:12px">'
        + '<div class="kecil muted" style="font-weight:700;margin-bottom:6px">📦 PILIH KOLI / PAKET PENGIRIMAN (' + k.slots.length + ' PAKET):</div>'
        + '<div style="display:flex;flex-direction:column;gap:6px">';
      k.slots.forEach(function (sl, idx) {
        var on = sl.slot === slotAktif;
        h += '<button type="button" data-pilih-slot="' + esc(sl.slot) + '" class="btn sm ' + (on ? 'primary' : 'ghost') + '" style="justify-content:space-between;text-align:left;width:100%">'
          + '<span><b>Koli ' + (idx + 1) + '/' + k.slots.length + ': ' + esc(sl.label) + '</b>'
          + (sl.alamat ? '<br><small style="opacity:.85">📍 ' + esc(sl.alamat) + '</small>' : '') + '</span>'
          + '<span class="mono">' + (sl.resi ? '🏷️ ' + esc(sl.resi) : '⏳ Belum ada resi') + '</span>'
          + '</button>';
      });
      h += '</div></div>';
    } else {
      if (k.alamat && k.metode.some(function (m) { return m === 'jnt' || m === 'paxel' || m === 'ojek'; })) {
        h += '<div class="mk-baris"><span>📍 ' + esc(k.penerima) + '</span><span class="kecil">' + esc(k.alamat) + '</span></div>';
      }
      if (k.resi) h += '<div class="mk-baris"><span>Nomor Resi</span><b class="mono">' + esc(k.resi) + '</b></div>';
    }

    if (k.kurang && k.kurang.length) h += '<div class="mk-hasil gagal">⚠️ Alamat belum lengkap: ' + esc(k.kurang.join(', ')) + '</div>';
    if (k.sudah) h += '<div class="mk-baris"><span>Dikirim / Didrop</span><span>' + esc(k.dikirim) + '</span></div>';

    h += '<div class="mk-langkah">';

    var slotObj = null;
    if (k.slots) { k.slots.forEach(function (s) { if (s.slot === slotAktif) slotObj = s; }); }
    var labelTarget = slotObj && k.slots.length > 1 ? (' untuk <b>' + esc(slotObj.label) + '</b>') : '';

    if (!k.lunas && !k.sudah && tunggu) {
      h += '<div class="mk-hasil gagal">Paket ini <b>belum lunas</b> (sisa ' + esc(k.sisa) + '). Resi terbaca: <b class="mono">' + esc(tunggu) + '</b></div>'
        + '<button type="button" class="btn danger-garis" data-a="paksa-resi">Tetap tempel resi ini</button><button type="button" class="btn ghost" data-a="lewati">Batal</button>';
    } else if (!k.sudah) {
      // Tombol perubahan tahap eksplisit sesuai posisi paket
      if (stKemasan !== 'ready') {
        h += '<button type="button" class="btn primary mk-besar" data-a="ready">🏷️ Tandai Selesai Kemas &amp; Masuk PAKET READY ✓</button>';
      } else {
        h += '<div class="mk-hasil ok" style="margin:0">🏷️ Status saat ini: <b>PAKET READY (Siap Kirim)</b> — Aman ditahan di tumpukan Ready sampai jadwal kurir datang.</div>';
      }

      // Kolom input / scan resi (opsional di Mode Ready, tidak wajib bila belum ada resi)
      if (k.langkah === 'metode') {
        h += '<div class="kecil muted" style="margin-top:4px">Pilih cara kirim (opsional bila sudah tahu kurirnya):</div><div class="mk-metode">';
        Object.keys(k.metode_pilihan).forEach(function (m) { if (m !== 'lainnya') h += '<button type="button" class="btn ghost" data-a="metode" data-m="' + esc(m) + '">' + esc(k.metode_pilihan[m]) + '</button>'; });
        h += '</div>';
      } else if (k.langkah === 'resi' || modeUbahResi) {
        h += '<div class="mk-tunggu">🏷️ <b>Opsional — Tempel Resi Kurir' + labelTarget + ':</b> Pindai <b>barcode resi</b> sekarang atau ketik di bawah (boleh dilewati bila belum cetak resi)</div>'
          + '<form class="mk-resi" data-resi-form><input type="text" name="resi" value="' + esc(modeUbahResi && slotObj ? slotObj.resi : '') + '" placeholder="Scan atau ketik nomor resi (opsional)" autocapitalize="characters" spellcheck="false"><button class="btn" type="submit">🏷️ Simpan Resi</button></form>';
        if (modeUbahResi) h += '<button type="button" class="btn sm ghost" data-a="batal-ubah-resi">← Batal ganti resi</button>';
      }

      // Tombol konfirmasi kirim/drop bila admin ingin langsung menandai dikirim dari kartu ini
      h += '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:4px">'
        + (k.resi ? '<button type="button" class="btn sm ghost" data-a="ubah-resi" style="flex:1">🔄 Ganti Resi</button>' : '')
        + '<button type="button" class="btn sm ghost" data-a="buka-split" style="flex:1">🔀 + Split / Tambah Koli</button>'
        + '<button type="button" class="btn sm ok" data-a="drop" style="flex:1">🚚 Tandai Sudah Dikirim</button>'
        + '</div>';
    } else {
      h += '<div class="mk-hasil ok">✓ Paket ini sudah dikirim / didrop ke <b>' + esc(eks.nama) + '</b>. Langsung scan paket berikutnya!</div>'
        + '<button type="button" class="btn sm ghost" data-a="batal-kirim-manual">↶ Kembalikan ke Paket Ready (Belum Kirim)</button>';
    }

    h += '<div id="mk-box-split" hidden style="padding:10px;background:#F8F7FC;border:1px dashed #CBD5E1;border-radius:10px;margin-top:6px">'
      + '<div class="kecil" style="font-weight:700;margin-bottom:6px">🔀 Split Pengiriman / Tambah Koli Baru (Terhubung ke QR Masing-Masing):</div>'
      + '<div style="display:flex;gap:6px;flex-wrap:wrap">'
      + '<button type="button" class="btn sm ghost" data-a="tambah-koli" data-m="co_resi" data-label="CO Shopee">+ Split Koli CO Shopee</button>'
      + '<button type="button" class="btn sm ghost" data-a="tambah-koli" data-m="jnt" data-label="J&T Express">+ Split Koli J&amp;T</button>'
      + '<button type="button" class="btn sm ghost" data-a="tambah-koli" data-m="paxel" data-label="Paxel">+ Split Koli Paxel</button>'
      + '<button type="button" class="btn sm ghost" data-a="tambah-koli" data-m="ojek" data-label="Ojek Instan">+ Split Koli Ojek</button>'
      + '</div></div>';

    h += '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:4px">';
    if (BOLEH_FOTO) h += '<label class="btn ghost mk-foto" style="flex:1">📸 Foto Bukti Packing<input type="file" accept="image/*" capture="environment" multiple hidden data-foto-input></label>';
    h += '<a class="btn ghost" href="' + esc(k.url_invoice) + '" style="flex:1">📄 Buka Invoice</a>';
    h += '</div>';
    h += '</div></div>';
    elKartu.innerHTML = h;
  }

  elKartu.addEventListener('click', function (e) {
    var tb = e.target.closest('[data-toggle-barang]');
    if (tb && kartu && !sibuk) {
      var oid = +tb.getAttribute('data-toggle-barang');
      var skrg = tb.getAttribute('data-siap-now') === '1';
      aksi({ aksi: 'toggle_barang', order_id: oid, siap: skrg ? '0' : '1' });
      return;
    }
    var bs = e.target.closest('[data-pilih-slot]');
    if (bs && kartu) {
      slotAktif = bs.getAttribute('data-pilih-slot') || '';
      var slObj = null;
      (kartu.slots || []).forEach(function (s) { if (s.slot === slotAktif) slObj = s; });
      modeUbahResi = Boolean(slObj && slObj.resi !== '');
      tampil(kartu);
      info('Koli dipilih: pindai barcode resi untuk ' + (slObj ? slObj.label : 'paket ini'));
      return;
    }
    var b = e.target.closest('[data-a]'); if (!b || sibuk) return;
    var a = b.getAttribute('data-a');
    if (a === 'siap' || a === 'siapkan') aksi({ aksi: 'siapkan' });
    else if (a === 'ready') aksi({ aksi: 'ready' }, function () { info('🏷️ Paket Ready ✓ Langsung pindai paket berikutnya'); });
    else if (a === 'kirim' || a === 'drop') aksi({ aksi: 'drop' }, function () { info('🚚 Sudah dikirim ✓ Langsung pindai paket berikutnya'); });
    else if (a === 'batal-kirim-manual') aksi({ aksi: 'batal_kirim', baru_dikirim: '1' });
    else if (a === 'ubah-resi') { modeUbahResi = true; tampil(kartu); info('Pindai atau ketik nomor resi'); }
    else if (a === 'batal-ubah-resi') { modeUbahResi = false; tampil(kartu); }
    else if (a === 'buka-split') { var bx = document.getElementById('mk-box-split'); if (bx) bx.hidden = !bx.hidden; }
    else if (a === 'tambah-koli-cepat') {
      aksi({ aksi: 'tambah_koli', metode: b.getAttribute('data-m') || 'jnt' });
    }
    else if (a === 'tambah-koli') {
      var lbl = b.getAttribute('data-label') || b.getAttribute('data-m');
      if (!confirm('🔀 KONFIRMASI SPLIT PENGIRIMAN:\n\nYakin ingin menambah Koli / Paket ' + lbl + ' tambahan untuk invoice ' + (kartu ? kartu.nomor : '') + '?\nPaket tambahan ini akan memiliki QR Code Koli tersendiri.')) return;
      aksi({ aksi: 'tambah_koli', metode: b.getAttribute('data-m') });
    }
    else if (a === 'metode') aksi({ aksi: 'metode', metode: b.getAttribute('data-m') });
    else if (a === 'paksa-resi') { var r = tunggu; tunggu = null; simpanResi(r, true); }
    else if (a === 'lewati') { tunggu = null; tampil(kartu); info('Batal tempel resi. Pindai label berikutnya'); }
  });
  elKartu.addEventListener('submit', function (e) {
    var f = e.target.closest('[data-resi-form]'); if (!f) return;
    e.preventDefault();
    var v = f.resi.value.trim(); if (!v) return;
    simpanResi(v, false);
  });
  elKartu.addEventListener('change', function (e) {
    var inp = e.target.closest('[data-foto-input]'); if (!inp || !inp.files.length || !kartu) return;
    var fd = new FormData(); fd.append('_csrf', CSRF); fd.append('ajax', '1'); fd.append('invoice_id', kartu.id);
    Array.prototype.forEach.call(inp.files, function (f) { fd.append('photos[]', f); });
    notifKilat('Mengunggah foto…', { jenis: 'warn' });
    fetch(URL_FOTO, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) { notifKilat(d.pesan || 'Foto gagal diunggah.', { jenis: 'gagal' }); return; }
      kartu.foto = d.jumlah; tampil(kartu); notifKilat(d.disimpan + ' foto packing tersimpan ✓', { jenis: 'ok' }); riwayat('📸 ' + kartu.nama + ' — ' + d.disimpan + ' foto', true);
    }).catch(function () { notifKilat('Foto gagal diunggah.', { jenis: 'gagal' }); });
  });

  // ------------------------------------------------------------------ kamera (sejajar di sebelah kanan tombol mode)
  var elIdle = akar.querySelector('[data-kamera-idle]');
  var btnStopCam = akar.querySelector('[data-kamera-stop]');
  function setTampilanKamera(aktif) {
    if (kotakScan) kotakScan.classList.toggle('aktif', !!aktif);
    if (elIdle) elIdle.hidden = !!aktif;
    if (btnStopCam) btnStopCam.hidden = !aktif;
  }
  function nyalakan() {
    if (kameraNyala) return matikan();
    if (typeof window.Html5Qrcode !== 'function') { notifKilat('Pemindai kamera tidak termuat. Muat ulang halaman.', { jenis: 'gagal' }); return; }
    if (!window.isSecureContext) { notifKilat('Kamera hanya bisa dipakai lewat https://', { jenis: 'gagal' }); return; }
    if (kotakScan) kotakScan.hidden = false;
    setTampilanKamera(true);
    var F = window.Html5QrcodeSupportedFormats || {};
    var format = ['QR_CODE', 'CODE_128', 'CODE_39', 'CODE_93', 'EAN_13', 'EAN_8', 'ITF', 'CODABAR', 'UPC_A', 'DATA_MATRIX'].map(function (n) { return F[n]; }).filter(function (x) { return x !== undefined; });
    try {
      kamera = kamera || new Html5Qrcode('mk-kamera', { formatsToSupport: format, verbose: false, experimentalFeatures: { useBarCodeDetectorIfSupported: true } });
    } catch (e) { kamera = new Html5Qrcode('mk-kamera'); }
    kamera.start({ facingMode: 'environment' }, {
      fps: 15,
      qrbox: function (w, h) {
        var bw = Math.max(80, Math.round(w * 0.84));
        var bh = Math.max(65, Math.round(h * 0.68));
        return { width: bw, height: bh };
      },
      aspectRatio: 1.0
    }, function (teks) { terima(teks); }, function () {})
      .then(function () { kameraNyala = true; setTampilanKamera(true); terapkanTombolMode(); })
      .catch(function (err) {
        kameraNyala = false;
        setTampilanKamera(false);
        notifKilat('Kamera tidak bisa dibuka. Izinkan akses kamera di pengaturan browser. (' + (err && err.name ? err.name : err) + ')', { jenis: 'gagal' });
      });
  }
  function matikan() {
    if (!kamera || !kameraNyala) return;
    kamera.stop().then(function () { kameraNyala = false; setTampilanKamera(false); info('Siap scan QR / Resi'); }).catch(function () {});
  }
  if (tKamera) tKamera.addEventListener('click', nyalakan);
  if (btnStopCam) btnStopCam.addEventListener('click', matikan);
  document.addEventListener('visibilitychange', function () { if (document.hidden) matikan(); });

  // ------------------------------------------------------------------ scanner USB / Bluetooth
  akar.querySelector('[data-ketik]').addEventListener('click', function () { formKetik.hidden = !formKetik.hidden; if (!formKetik.hidden) input.focus(); });
  formKetik.addEventListener('submit', function (e) { e.preventDefault(); var v = input.value; input.value = ''; terakhir = { teks: '', t: 0 }; terima(v); });
  if (window.matchMedia && window.matchMedia('(pointer:fine)').matches) {
    formKetik.hidden = false;
    document.addEventListener('keydown', function (e) {
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      var t = e.target; if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
      if (e.key && e.key.length === 1) input.focus();
    });
    setTimeout(function () { input.focus(); }, 200);
  }

  // ------------------------------------------------------------------ dibuka dari QR (kamera HP biasa)
  var awal = akar.getAttribute('data-awal-kode');
  if (awal) cari(awal, modeKerja);
})();
