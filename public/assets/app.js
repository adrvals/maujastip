// Sistem Jastip - interaksi ringan tanpa pustaka eksternal
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-burger]');
    if (b) { document.querySelector('.sidebar').classList.toggle('open'); document.querySelector('.overlay').classList.toggle('on'); }
    if (e.target.closest('.overlay')) { document.querySelector('.sidebar').classList.remove('open'); document.querySelector('.overlay').classList.remove('on'); }

    var c = e.target.closest('[data-copy]');
    if (c) {
      e.preventDefault();
      var txt = c.getAttribute('data-copy');
      var done = function () { if (c.getAttribute('data-tersalin')) return; var t = c.innerHTML; c.setAttribute('data-tersalin', '1'); c.textContent = 'Tersalin ✓'; setTimeout(function () { c.innerHTML = t; c.removeAttribute('data-tersalin'); }, 1400); };
      if (navigator.clipboard) navigator.clipboard.writeText(txt).then(done, done);
      else { var ta = document.createElement('textarea'); ta.value = txt; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); done(); }
    }

    // v29: tombol "Lacak Paket" — salin nomor resi TANPA menahan tautan, jadi halaman kurir tetap terbuka di tab baru
    var lc = e.target.closest('[data-lacak]');
    if (lc) {
      var resiNo = lc.getAttribute('data-lacak') || '';
      try {
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(resiNo).catch(function () {});
        else { var ta2 = document.createElement('textarea'); ta2.value = resiNo; ta2.setAttribute('readonly', ''); ta2.style.position = 'fixed'; ta2.style.opacity = '0'; document.body.appendChild(ta2); ta2.select(); document.execCommand('copy'); ta2.remove(); }
      } catch (er) { /* menyalin gagal: halaman kurir tetap dibuka */ }
      if (!lc.getAttribute('data-tersalin')) {
        var asli = lc.innerHTML; lc.setAttribute('data-tersalin', '1');
        setTimeout(function () { lc.textContent = 'Resi tersalin ✓'; }, 60);
        setTimeout(function () { lc.innerHTML = asli; lc.removeAttribute('data-tersalin'); }, 2200);
      }
    }

    var k = e.target.closest('[data-confirm]');
    // satu pintu: kalau formnya sudah punya konfirmasi sendiri, jangan tanya dua kali
    if (k && k.closest('form[data-konfirmasi]')) k = null;
    if (k && !confirm(k.getAttribute('data-confirm'))) { e.preventDefault(); e.stopPropagation(); }
  });

  // format rupiah saat mengetik pada input .rupiah
  document.addEventListener('input', function (e) {
    var el = e.target;
    if (!el.classList || !el.classList.contains('rupiah')) return;
    // "15k", "150rb", "1,5jt" dibiarkan dulu saat diketik; diubah jadi angka saat kolom ditinggalkan
    if (/[kKrRbBjJtT]/.test(el.value) && /^\s*\d/.test(el.value)) return;
    var v = el.value.replace(/[^0-9]/g, '');
    el.value = v ? Number(v).toLocaleString('id-ID') : '';
  });
  document.addEventListener('change', function (e) {
    var el = e.target;
    if (!el.classList || !el.classList.contains('rupiah')) return;
    var m = String(el.value).trim().toLowerCase().match(/^(\d+(?:[.,]\d+)?)\s*(k|rb|ribu|jt|juta)$/);
    if (!m) return;
    var n = /^\d{1,3}[.,]\d{3}$/.test(m[1]) ? parseFloat(m[1].replace(/[.,]/g, '')) : parseFloat(m[1].replace(',', '.'));
    n = Math.round(n * (m[2] === 'jt' || m[2] === 'juta' ? 1000000 : 1000));
    el.value = n.toLocaleString('id-ID');
  });

  // hitung total baris pada form order
  document.addEventListener('input', function (e) {
    var form = e.target.closest('[data-autototal]');
    if (!form) return;
    var q = form.querySelector('[name=qty]'), h = form.querySelector('[name=unit_price]'), out = form.querySelector('[data-total]');
    if (!q || !h || !out) return;
    var qty = parseFloat(String(q.value).replace(/[^0-9]/g, '')) || 0;
    var hrg = parseFloat(String(h.value).replace(/[^0-9]/g, '')) || 0;
    out.textContent = 'Rp ' + (qty * hrg).toLocaleString('id-ID');
  });

  // cegah submit ganda (gunakan e.submitter agar tombol yang diklik yang berubah jadi Memproses…)
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.dataset.noguard !== undefined) return;
    var b = e.submitter || f.querySelector('button[type=submit]');
    if (b && b.getAttribute && (b.getAttribute('formaction') || '').indexOf('csv') !== -1) return;
    if (f.dataset.sent) { e.preventDefault(); return; }
    f.dataset.sent = '1';
    setTimeout(function () { delete f.dataset.sent; }, 6000);
    if (b) { b.dataset.txt = b.textContent; b.textContent = 'Memproses…'; setTimeout(function(){ b.textContent = b.dataset.txt; }, 6000); }
  });

  /* ---- Ikon interaktif di hero portal -------------------------------------
     Ikon internal (cek invoice, cara order, DP) tidak langsung melompat:
     sekali klik ia "mencari" dulu — raut wajahnya berubah dan ikon-ikon kecil
     pendukung bermunculan — lalu klik kedua baru mengantar ke bagiannya.     */
  (function () {
    var panggung = document.querySelector('[data-ikon]');
    if (!panggung) return;
    var kurangiGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function bersihkan(kecuali) {
      panggung.querySelectorAll('.p-chip').forEach(function (c) {
        if (c === kecuali) return;
        c.classList.remove('sibuk', 'siap', 'kedip');
        if (c.dataset.labelAsli) { c.querySelector('.nama').textContent = c.dataset.labelAsli; }
        if (c._jam) { clearTimeout(c._jam); c._jam = null; }
      });
    }

    panggung.addEventListener('click', function (e) {
      var chip = e.target.closest('.p-chip');
      if (!chip) return;
      if (chip.dataset.jenis !== 'dalam') return;      // tautan luar langsung dibuka

      var nama = chip.querySelector('.nama');
      if (!chip.dataset.labelAsli) chip.dataset.labelAsli = nama ? nama.textContent : '';

      if (chip.classList.contains('siap')) {           // klik kedua: antar ke tujuan
        chip.classList.remove('siap');
        if (nama) nama.textContent = chip.dataset.labelAsli;
        return;                                        // biarkan tautan #… berjalan
      }

      e.preventDefault();
      bersihkan(chip);
      if (kurangiGerak) {                              // hormati setelan kurangi gerak
        var t = document.querySelector(chip.getAttribute('href'));
        if (t) t.scrollIntoView({ block: 'start' });
        return;
      }
      chip.classList.remove('siap');
      chip.classList.add('sibuk');
      if (chip._jam) clearTimeout(chip._jam);
      chip._jam = setTimeout(function () {
        chip.classList.remove('sibuk');
        chip.classList.add('siap');
        if (nama && chip.dataset.siap) nama.textContent = chip.dataset.siap;
        chip._jam = setTimeout(function () {           // kembali tenang bila didiamkan
          chip.classList.remove('siap');
          if (nama) nama.textContent = chip.dataset.labelAsli;
        }, 6000);
      }, 1150);
    });

    // raut wajah berganti-ganti supaya satu ikon terasa punya banyak ekspresi
    panggung.addEventListener('mouseenter', function (e) {
      var chip = e.target.closest ? e.target.closest('.p-chip') : null;
      if (!chip || chip.classList.contains('sibuk') || chip.classList.contains('siap')) return;
      chip.classList.toggle('kedip', Math.random() < 0.5);
    }, true);

    document.addEventListener('click', function (e) {
      if (!e.target.closest('.p-chip')) bersihkan(null);
    });
  })();

  /* halaman Ubah Order: qty diturunkan di bawah jumlah yang sudah dibeli → minta alasan (tercatat di laporan Stok lebih) */
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-dibeli]');
    if (!f || !f.querySelector('input[name="alasan"]')) return;
    var dibeli = parseInt(f.getAttribute('data-dibeli'), 10) || 0;
    var q = f.querySelector('input[name="qty"]'); var qty = q ? parseInt(q.value, 10) : 0;
    if (dibeli > 0 && qty > 0 && qty < dibeli) {
      var oleh = f.getAttribute('data-oleh'), tgl = f.getAttribute('data-tgl');
      var a = window.prompt('⚠ BARANG INI SUDAH DIBELI (' + dibeli + ' pcs' + (oleh ? ' oleh ' + oleh : '') + (tgl ? ', ' + tgl : '') + ').\n' +
        'Kalau dikurangi jadi ' + qty + ' pcs, ' + (dibeli - qty) + ' pcs jadi STOK LEBIH dan tercatat di laporan.\n\nTulis alasannya (wajib):', '');
      if (a === null || !String(a).trim()) { if (a !== null) alert('Alasan wajib diisi. Tidak disimpan.'); e.preventDefault(); e.stopPropagation(); return; }
      f.querySelector('input[name="alasan"]').value = String(a).trim();
    }
  }, true);

  /* konfirmasi sebelum aksi yang menghapus data */
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-konfirmasi]');
    if (!f) return;
    var teksKonfirmasi = f.getAttribute('data-konfirmasi');
    /* hapus massal di daftar order: kalau ada barang yang SUDAH dibeli, beri tahu dan minta alasan */
    if (f.id === 'form-hapus-massal') {
      var dibeli = 0, pcs = 0;
      f.querySelectorAll('[data-pilih]:checked').forEach(function (k) {
        var tr = k.closest('tr'); var n = parseInt(tr && tr.getAttribute('data-dibeli'), 10) || 0;
        if (n > 0) { dibeli++; pcs += n; }
      });
      if (dibeli > 0) {
        var alasanH = window.prompt('⚠ ' + dibeli + ' dari barang yang dicentang SUDAH DIBELI (total ' + pcs + ' pcs).\n' +
          'Kalau dihapus, pcs itu jadi STOK LEBIH dan tercatat di laporan.\n\nTulis alasan penghapusan (wajib):', '');
        if (alasanH === null || !String(alasanH).trim()) {
          if (alasanH !== null) alert('Alasan wajib diisi. Tidak ada yang dihapus.');
          e.preventDefault(); e.stopPropagation(); return;
        }
        var rs = f.querySelector('input[name="reason"]'); if (rs) rs.value = String(alasanH).trim();
      }
    }
    if (!window.confirm(teksKonfirmasi)) { e.preventDefault(); e.stopPropagation(); }
  }, true);

  /* ---- Daftar belanja: satu ketukan langsung tersimpan, tanpa tombol ---- */
  (function () {
    var wadah = document.querySelector('[data-belanja]');
    if (!wadah) return;
    var url = wadah.getAttribute('data-url');
    var csrf = wadah.getAttribute('data-csrf');
    var period = wadah.getAttribute('data-period');
    var bar = document.querySelector('[data-progres] .isi');
    var teks = document.querySelector('[data-progres-teks]');
    var pers = document.querySelector('[data-persen]');
    var barisT = document.querySelector('[data-progres-baris]');
    function rb(n) { return Number(n).toLocaleString('id-ID'); }
    /* Persen dari jumlah keping (pcs), bukan jumlah baris; sama persis dengan hitungan di server */
    window.__belanjaProgres = function (j) {
      if (typeof j.pcs !== 'number' || typeof j.pcs_sudah !== 'number') return;
      var p = j.pcs <= 0 ? 0 : (j.pcs_sudah >= j.pcs ? 100 : (j.pcs_sudah <= 0 ? 0 : Math.max(1, Math.min(99, Math.round(j.pcs_sudah / j.pcs * 100)))));
      if (pers) pers.textContent = p;
      if (bar) { bar.style.width = p + '%'; if (bar.parentNode) bar.parentNode.setAttribute('aria-valuenow', p); }
      if (teks) teks.innerHTML = '<b>' + rb(j.pcs_sudah) + '</b> dari <b>' + rb(j.pcs) + '</b> pcs sudah dibeli';
      if (barisT && typeof j.sudah === 'number' && typeof j.total === 'number') barisT.textContent = j.sudah + ' dari ' + j.total + ' baris';
      /* v1.9.2: nilai rupiah yang belum terbeli ikut berubah langsung */
      if (typeof j.nilai_belum === 'number') {
        var rup = function (n) { return 'Rp ' + rb(Math.round(n)); };
        document.querySelectorAll('[data-nilai-belum]').forEach(function (el) { el.textContent = rup(j.nilai_belum); });
        var ns = document.querySelector('[data-nilai-sudah]'); if (ns) ns.textContent = rup(j.nilai_sudah);
        var nt = document.querySelector('[data-nilai-total]'); if (nt) nt.textContent = rup(j.nilai);
        var np = document.querySelector('[data-nilai-persen]');
        if (np) np.textContent = j.nilai <= 0 ? 0 : (j.nilai_sudah >= j.nilai ? 100 : (j.nilai_sudah <= 0 ? 0 : Math.max(1, Math.min(99, Math.round(j.nilai_sudah / j.nilai * 100)))));
      }
    };

    /* Perbarui satu baris sesuai keadaan dari server: penuh / sebagian (kurang N pcs) / belum */
    window.__belanjaBaris = function (el, st) {
      var pcs = parseInt(el.getAttribute('data-pcs'), 10) || 0;
      el.classList.toggle('sudah', !!st.penuh);
      var box = el.querySelector('input[data-order]'); if (box) box.checked = !!st.penuh;
      el.setAttribute('data-beli', st.penuh ? 0 : (st.sudahPcs || 0));
      if (typeof st.dibeli === 'number') el.setAttribute('data-dibeli', st.dibeli);
      var lb = el.querySelector('[data-lencana-beli]');
      if (lb) {
        if (st.penuh) { lb.textContent = 'Sudah dibeli'; lb.className = 'badge b-hijau'; }
        else if ((st.sudahPcs || 0) > 0) { lb.textContent = 'Kurang ' + (pcs - st.sudahPcs) + ' pcs (sudah beli ' + st.sudahPcs + ')'; lb.className = 'badge b-kuning'; }
        else { lb.textContent = 'Belum dibeli'; lb.className = 'badge b-abu'; }
      }
      var le = el.querySelector('[data-lencana-lebih]');
      if (le) {
        var n = st.lebih || 0;
        le.hidden = !(n > 0);
        var nn = le.querySelector('[data-lebih-n]'); if (nn) nn.textContent = n;
      }
    };

    function kirim(ids, beli, baris) {
      var body = new URLSearchParams();
      body.append('_csrf', csrf); body.append('ajax', '1');
      body.append('beli', beli ? '1' : '0'); body.append('period_id', period);
      body.append('order_ids_json', JSON.stringify(ids.map(Number)));
      baris.forEach(function (el) { el.classList.add('simpan'); });
      fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) throw new Error((j && j.pesan) || 'Gagal menyimpan.');
          if (typeof j.jumlah === 'number' && j.jumlah < ids.length) alert('Hanya ' + j.jumlah + ' dari ' + ids.length + ' barang yang tersimpan. Muat ulang halaman lalu cek lagi.');
          baris.forEach(function (el) {
            el.classList.remove('simpan');
            var cap = el.querySelector('[data-cap]'); if (cap) cap.textContent = beli ? 'dibeli' : '';
            // v1.7.13: tulisan "✓ siapa · kapan" ikut berubah (setelah dimuat ulang tampil jam sebenarnya)
            var ot = el.querySelector('[data-oleh-teks]'), usr = wadah.getAttribute('data-user') || '';
            if (ot) ot.textContent = beli ? '✓ ' + usr + ' · baru saja' : '';
            el.setAttribute('data-oleh', beli ? usr : ''); el.setAttribute('data-tgl', beli ? 'baru saja' : '');
            var pcs = parseInt(el.getAttribute('data-pcs'), 10) || 0;
            var lebihLama = parseInt(el.getAttribute('data-dibeli'), 10) || 0;
            window.__belanjaBaris(el, { penuh: beli, sudahPcs: beli ? pcs : 0,
              dibeli: beli ? Math.max(pcs, lebihLama) : 0, lebih: beli ? Math.max(0, lebihLama - pcs) : 0 });
          });
          if (j && j.total) {
            window.__belanjaProgres(j);
            var besar = document.querySelector('[data-pcs-besar]');
            if (besar && typeof j.pcs_belum === 'number') besar.textContent = j.pcs_belum;
          }
          segarkanGrup();
        })
        .catch(function () {
          baris.forEach(function (el) {
            el.classList.remove('simpan');
            var box = el.querySelector('input'); if (box) box.checked = !beli;
          });
          alert('Gagal menyimpan. Periksa koneksi lalu coba lagi.');
        });
    }

    /* Angka "TOTAL n PCS" di judul grup ikut turun begitu barangnya ditandai sudah dibeli.
       Yang dihitung keping (pcs), bukan jumlah baris — itu yang dicari saat mengambil barang. */
    function segarkanPcs() {
      var tampil = wadah.getAttribute('data-tampil') || 'belum';
      if (tampil === 'semua') {                       // pada mode "semua": total = seluruh pcs (ikut berubah bila qty diubah), plus keterangan "sudah dibeli"
        wadah.querySelectorAll('[data-grup-pcs]').forEach(function (el) {
          var gi0 = el.getAttribute('data-grup-pcs'), t = 0;
          wadah.querySelectorAll('.b-item[data-grup-milik="' + gi0 + '"]').forEach(function (b) { t += parseInt(b.getAttribute('data-pcs'), 10) || 0; });
          el.textContent = t;
        });
        wadah.querySelectorAll('[data-grup-sudah]').forEach(function (el) {
          var gi = el.getAttribute('data-grup-sudah'), n = 0;
          wadah.querySelectorAll('.b-item[data-grup-milik="' + gi + '"]').forEach(function (b) {
            n += b.classList.contains('sudah') ? (parseInt(b.getAttribute('data-pcs'), 10) || 0) : (parseInt(b.getAttribute('data-beli'), 10) || 0);
          });
          el.textContent = n > 0 ? ' · ' + n + ' pcs sudah dibeli' : '';
        });
        return;
      }
      wadah.querySelectorAll('[data-grup-pcs]').forEach(function (el) {
        var gi = el.getAttribute('data-grup-pcs'), n = 0;
        wadah.querySelectorAll('.b-item[data-grup-milik="' + gi + '"]').forEach(function (b) {
          var sudah = b.classList.contains('sudah');
          var pcs = parseInt(b.getAttribute('data-pcs'), 10) || 0, beli = parseInt(b.getAttribute('data-beli'), 10) || 0;
          if (tampil === 'sudah') { if (sudah) n += pcs; }
          else if (!sudah) n += Math.max(0, pcs - beli);   // yang dibeli sebagian: hanya sisanya yang dihitung
        });
        el.textContent = n;
      });
    }

    function segarkanGrup() {
      segarkanPcs();
      wadah.querySelectorAll('.b-grup').forEach(function (g) {
        var semua = g.querySelectorAll('.b-item');
        var sudah = g.querySelectorAll('.b-item.sudah');
        g.classList.toggle('tuntas', semua.length > 0 && semua.length === sudah.length);
      });
    }

    wadah.addEventListener('change', function (e) {
      var box = e.target.closest('input[data-order]');
      if (!box) return;
      kirim([box.getAttribute('data-order')], box.checked, [box.closest('.b-item')]);
    });

    window.__belanjaSegarkanPcs = segarkanPcs;

    wadah.addEventListener('click', function (e) {
      var tb = e.target.closest('[data-grup-semua]');
      if (!tb) return;
      e.preventDefault();
      var gi = tb.getAttribute('data-grup-semua');
      var baris = Array.prototype.slice.call(wadah.querySelectorAll('.b-item[data-grup="' + gi + '"]'));
      var belum = baris.filter(function (el) { return !el.classList.contains('sudah'); });
      var target = belum.length ? belum : baris;      // semua sudah dibeli -> batalkan
      kirim(target.map(function (el) { return el.querySelector('input').getAttribute('data-order'); }),
            belum.length > 0, target);
    });
  })();

  /* ---- Pop-up "minta segera direspon" di portal customer ---- */
  (function () {
    var modal = document.getElementById('minta-respon');
    if (!modal) return;
    var pemicuTerakhir = null;

    function buka(pemicu) {
      pemicuTerakhir = pemicu || null;
      modal.hidden = false;
      document.body.style.overflow = 'hidden';
      var f = modal.querySelector('select, textarea, button');
      if (f) f.focus();
    }
    function tutup() {
      modal.hidden = true;
      document.body.style.overflow = '';
      if (pemicuTerakhir) pemicuTerakhir.focus();
    }

    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-buka-minta]')) { e.preventDefault(); buka(e.target.closest('[data-buka-minta]')); return; }
      if (e.target.closest('[data-tutup-minta]')) { e.preventDefault(); tutup(); return; }
      if (!modal.hidden && e.target === modal) tutup();   // klik area gelap
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !modal.hidden) tutup();
    });
  })();

  /* ---- Tulis cepat: pemilih cara isi + tabel gaya Excel ---- */
  (function () {
    var tabs = document.querySelector('.tulis-tab');
    if (tabs) {
      tabs.addEventListener('click', function (e) {
        var b = e.target.closest('.tab'); if (!b) return;
        var mode = b.getAttribute('data-tab');
        tabs.querySelectorAll('.tab').forEach(function (t) {
          var on = t === b;
          t.classList.toggle('on', on);
          t.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        document.querySelectorAll('[data-panel]').forEach(function (p) {
          p.hidden = p.getAttribute('data-panel') !== mode;
        });
        try { localStorage.setItem('jastip_tulis_mode', mode); } catch (err) {}
      });
      try {
        var simpan = localStorage.getItem('jastip_tulis_mode');
        if (simpan) { var t = tabs.querySelector('[data-tab="' + simpan + '"]'); if (t) t.click(); }
      } catch (err) {}
    }

    document.querySelectorAll('[data-grid]').forEach(function (tabel) {
    var tbody = tabel.querySelector('tbody');
    var formInduk = tabel.closest('form') || document;

    function baris() { return Array.prototype.slice.call(tbody.rows); }
    function kotak(r, k) { return r.querySelector('input[data-kol="' + k + '"]'); }

    function resetFotoBaris(tr) {
      var fi = tr.querySelector('[data-kol-foto]'); if (fi) fi.value = '';
      var img = tr.querySelector('[data-foto-img]'); if (img) { img.src = ''; img.hidden = true; }
      var del = tr.querySelector('[data-foto-hapus]'); if (del) del.hidden = true;
      var lbl = tr.querySelector('[data-foto-label]'); if (lbl) lbl.textContent = '📷 Pilih Foto';
    }

    function barisBaru() {
      var contoh = tbody.rows[tbody.rows.length - 1];
      var tr = contoh.cloneNode(true);
      tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      resetFotoBaris(tr);
      tr.classList.remove('terisi');
      tbody.appendChild(tr);
      nomori();
      return tr;
    }

    function nomori() {
      baris().forEach(function (r, i) {
        var n = r.querySelector('.nomor'); if (n) n.textContent = i + 1;
        var isi = Array.prototype.slice.call(r.querySelectorAll('input:not([type=file])')).some(function (x) { return x.value.trim() !== ''; });
        r.classList.toggle('terisi', isi);
      });
      var hit = formInduk.querySelector('[data-hitung-baris]');
      if (hit) hit.textContent = tbody.querySelectorAll('tr.terisi').length;
    }

    tabel.addEventListener('input', nomori);

    tabel.addEventListener('keydown', function (e) {
      var el = e.target.closest('input[data-kol]'); if (!el) return;
      var tr = el.closest('tr');
      var idx = baris().indexOf(tr);
      var kol = el.getAttribute('data-kol');

      if (e.key === 'Enter') {
        e.preventDefault();
        var berikut = tbody.rows[idx + 1] || barisBaru();
        var k = kotak(berikut, kol); if (k) { k.focus(); k.select(); }
      } else if (e.key === 'ArrowDown' && tbody.rows[idx + 1]) {
        e.preventDefault(); kotak(tbody.rows[idx + 1], kol).focus();
      } else if (e.key === 'ArrowUp' && idx > 0) {
        e.preventDefault(); kotak(tbody.rows[idx - 1], kol).focus();
      }
    });

    /* Pecah teks tempelan Excel / Google Sheets: sel bertanda kutip boleh berisi TAB, enter, dan "" (kutip ganda). */
    function pecahSheets(teks) {
      var n = teks.length, baris = [], row = [], sel = '', awal = true, i = 0;
      teks = teks.replace(/\r\n?/g, '\n');
      n = teks.length;
      while (i < n) {
        var ch = teks.charAt(i);
        if (awal && ch === '"') {
          var j = i + 1, buf = '', tutup = false;
          while (j < n) {
            if (teks.charAt(j) === '"') {
              if (teks.charAt(j + 1) === '"') { buf += '"'; j += 2; continue; }
              var sesudah = teks.charAt(j + 1);
              if (j + 1 >= n || sesudah === '\t' || sesudah === '\n') tutup = true;
              break;
            }
            buf += teks.charAt(j); j++;
          }
          if (tutup) { sel = buf; i = j + 1; awal = false; continue; }
        }
        if (ch === '\t') { row.push(sel); sel = ''; awal = true; i++; continue; }
        if (ch === '\n') { row.push(sel); baris.push(row); row = []; sel = ''; awal = true; i++; continue; }
        sel += ch; awal = false; i++;
      }
      row.push(sel);
      if (row.length > 1 || row[0].trim() !== '') baris.push(row);
      return baris.map(function (r) { return r.map(function (c) { return c.replace(/\s*\n\s*/g, ' ').trim(); }); });
    }

    /* tempel langsung dari Excel / Google Sheets — ribuan baris sekaligus: baris dibuat sekali jalan, penomoran sekali */
    tabel.addEventListener('paste', function (e) {
      var el = e.target.closest('input[data-kol]'); if (!el) return;
      var teks = (e.clipboardData || window.clipboardData).getData('text');
      if (!teks || (teks.indexOf('\t') === -1 && teks.indexOf('\n') === -1)) return;   // tempel biasa
      e.preventDefault();
      var data = pecahSheets(teks).filter(function (r) { return r.some(function (c) { return c !== ''; }); });
      var mulaiBaris = baris().indexOf(el.closest('tr'));
      var mulaiKol = parseInt(el.getAttribute('data-kol'), 10);
      var perlu = mulaiBaris + data.length - tbody.rows.length;
      if (perlu > 0) {
        var contoh = tbody.rows[tbody.rows.length - 1], frag = document.createDocumentFragment();
        for (var k = 0; k < perlu; k++) {
          var tr = contoh.cloneNode(true);
          tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
          resetFotoBaris(tr);
          tr.classList.remove('terisi');
          frag.appendChild(tr);
        }
        tbody.appendChild(frag);
      }
      var semua = tbody.rows;
      data.forEach(function (sels, gi) {
        var tr = semua[mulaiBaris + gi];
        sels.forEach(function (sel, si) {
          var k = kotak(tr, mulaiKol + si);
          if (k) k.value = sel;
        });
      });
      nomori();
    });

    tabel.addEventListener('click', function (e) {
      var b = e.target.closest('.baris-hapus:not([data-foto-hapus])'); if (!b) return;
      var tr = b.closest('tr');
      tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      resetFotoBaris(tr);
      nomori();
    });

    var tambah = formInduk.querySelector('[data-tambah-baris]');
    if (tambah) tambah.addEventListener('click', function () { for (var i = 0; i < 5; i++) barisBaru(); });

    nomori();
    });
  })();

  /* ============================================================
     DAFTAR ORDER — pilih massal + edit cepat di tempat
     ------------------------------------------------------------
     Dua kebiasaan yang bikin lama sesudah live: (1) menghapus banyak baris
     salah catat satu per satu, dan (2) membuka halaman edit hanya untuk
     membetulkan satu angka. Keduanya diselesaikan di halaman daftar.
     ============================================================ */
  (function () {
    var tabel = document.querySelector('[data-order-tabel]');
    var info  = document.querySelector('[data-order-cepat]');
    if (!tabel) return;

    /* ---------- pilih massal ---------- */
    var bar    = document.querySelector('[data-bar-pilih]');
    var angka  = document.querySelector('[data-jumlah-pilih]');
    var semua  = tabel.querySelector('[data-pilih-semua]');

    function kotakPilih() { return Array.prototype.slice.call(tabel.querySelectorAll('[data-pilih]')); }
    function segarkan() {
      var n = kotakPilih().filter(function (k) { return k.checked; }).length;
      if (angka) angka.textContent = n;
      if (bar) bar.hidden = n === 0;
      if (semua) {
        var t = kotakPilih().length;
        semua.checked = n > 0 && n === t;
        semua.indeterminate = n > 0 && n < t;
      }
      kotakPilih().forEach(function (k) { k.closest('tr').classList.toggle('dipilih', k.checked); });
    }
    if (semua) semua.addEventListener('change', function () {
      kotakPilih().forEach(function (k) { k.checked = semua.checked; });
      segarkan();
    });
    tabel.addEventListener('change', function (e) { if (e.target.matches('[data-pilih]')) segarkan(); });
    var batal = document.querySelector('[data-batal-pilih]');
    if (batal) batal.addEventListener('click', function () {
      kotakPilih().forEach(function (k) { k.checked = false; });
      if (semua) semua.checked = false;
      segarkan();
    });
    segarkan();

    /* ---------- edit cepat satu baris ---------- */
    if (!info) return;
    var alamat = info.getAttribute('data-url');
    var csrf   = info.getAttribute('data-csrf');

    function nilaiAngka(t) { return (t || '').toString().replace(/[^0-9]/g, ''); }

    function tutup(tr) {
      tr.classList.remove('sedang-edit');
      tr.querySelectorAll('[data-sel]').forEach(function (td) {
        var simpanan = td.getAttribute('data-html');
        if (simpanan !== null) { td.innerHTML = simpanan; td.removeAttribute('data-html'); }
      });
      var aksi = tr.querySelector('.aksi-baris');
      if (aksi && aksi.getAttribute('data-html') !== null) {
        aksi.innerHTML = aksi.getAttribute('data-html'); aksi.removeAttribute('data-html');
      }
    }

    function buka(tr) {
      if (tr.classList.contains('sedang-edit')) return;
      document.querySelectorAll('tr.sedang-edit').forEach(tutup);
      tr.classList.add('sedang-edit');

      var bidang = {
        nama:   { tipe: 'text',   list: 'nama-customer' },
        barang: { tipe: 'text',   list: 'saran-barang-kalk' },
        harga:  { tipe: 'text',   angka: true },
        qty:    { tipe: 'number' }
      };
      Object.keys(bidang).forEach(function (nama) {
        var td = tr.querySelector('[data-sel="' + nama + '"]');
        if (!td) return;
        td.setAttribute('data-html', td.innerHTML);
        var inp = document.createElement('input');
        inp.type = bidang[nama].tipe;
        inp.className = 'edit-cepat';
        inp.value = td.getAttribute('data-nilai') || '';
        inp.setAttribute('data-kolom', nama);
        if (bidang[nama].list) inp.setAttribute('list', bidang[nama].list);
        if (nama === 'qty') { inp.min = '1'; inp.style.width = '68px'; }
        if (bidang[nama].angka) inp.inputMode = 'numeric';
        td.innerHTML = '';
        td.appendChild(inp);
      });

      var aksi = tr.querySelector('.aksi-baris');
      aksi.setAttribute('data-html', aksi.innerHTML);
      aksi.innerHTML = '<button class="btn sm" type="button" data-simpan-cepat>Simpan</button> ' +
                       '<button class="btn sm ghost" type="button" data-batal-cepat>Batal</button>';
      var pertama = tr.querySelector('.edit-cepat');
      if (pertama) { pertama.focus(); pertama.select(); }
    }

    function simpan(tr) {
      var d = new FormData();
      /* barang yang SUDAH dibeli lalu qty-nya diturunkan → selisihnya jadi stok lebih; minta alasan dulu */
      var dibeli = parseInt(tr.getAttribute('data-dibeli'), 10) || 0;
      var inpQty = tr.querySelector('.edit-cepat[data-kolom="qty"]');
      var qtyBaru = inpQty ? parseInt(inpQty.value, 10) : 0;
      var nolIsi = inpQty && /^\s*0+\s*$/.test(inpQty.value);
      if (nolIsi) {   // v1.7.13: 0 = barang tidak tersedia (jumlah pesanan asli tersimpan, tagihan turun)
        var o2 = tr.getAttribute('data-oleh');
        if (dibeli > 0 && !window.confirm('⚠ Barang ini tercatat SUDAH DIBELI' + (o2 ? ' oleh ' + o2 : '') + '.\nOK = ternyata TIDAK ADA / salah centang (centang dihapus, ditandai Tidak tersedia).\nBatal = tidak diubah.')) return;
        var al0 = window.prompt('Tandai TIDAK TERSEDIA. Kenapa? (wajib)', 'Habis di toko');
        if (al0 === null) return;
        al0 = String(al0).trim();
        if (!al0) { alert('Alasan wajib diisi.'); return; }
        d.append('alasan', al0);
      } else if (dibeli > 0 && qtyBaru > 0 && qtyBaru < dibeli) {
        var oleh = tr.getAttribute('data-oleh'), tgl = tr.getAttribute('data-tgl');
        var alasan = window.prompt('⚠ BARANG INI SUDAH DIBELI (' + dibeli + ' pcs' + (oleh ? ' oleh ' + oleh : '') + (tgl ? ', ' + tgl : '') + ').\n' +
          'Kalau dikurangi jadi ' + qtyBaru + ' pcs, ' + (dibeli - qtyBaru) + ' pcs jadi STOK LEBIH dan tercatat di laporan.\n\n' +
          'Tulis alasannya (wajib), mis. "customer merasa tidak order":', '');
        if (alasan === null) return;
        alasan = String(alasan).trim();
        if (!alasan) { alert('Alasan wajib diisi supaya stok lebih ini bisa ditelusuri. Tidak disimpan.'); return; }
        d.append('alasan', alasan);
      }
      d.append('id', tr.getAttribute('data-baris'));
      d.append('ajax', '1');
      d.append('_csrf', csrf);
      tr.querySelectorAll('.edit-cepat').forEach(function (inp) {
        var k = inp.getAttribute('data-kolom');
        d.append(k, k === 'harga' ? nilaiAngka(inp.value) : inp.value);
      });
      var tombol = tr.querySelector('[data-simpan-cepat]');
      if (tombol) { tombol.disabled = true; tombol.textContent = 'Menyimpan…'; }

      fetch(alamat, { method: 'POST', body: d, headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) throw new Error((j && j.pesan) || 'Gagal menyimpan.');
          if (j.reload) { location.reload(); return; }
          tutup(tr);
          var b = j.baris;
          // teks dari server dimasukkan sebagai TEKS (bukan HTML) supaya nama/barang berisi kode tidak dijalankan
          var setSel = function (nama, isi, nilai, tebal) {
            var td = tr.querySelector('[data-sel="' + nama + '"]');
            if (!td) return;
            td.textContent = '';
            var el = tebal ? document.createElement('b') : td;
            el.textContent = isi == null ? '' : String(isi);
            if (tebal) td.appendChild(el);
            if (nilai !== undefined) td.setAttribute('data-nilai', nilai);
          };
          setSel('nama', b.nama, b.nama);
          setSel('barang', b.barang, b.barang);
          setSel('harga', b.harga, b.harga_nilai);
          setSel('qty', b.qty, b.qty);
          setSel('subtotal', b.subtotal, undefined, true);
          tr.setAttribute('data-dibeli', b.dibeli || 0);
          var lbBeli = tr.querySelector('[data-lencana-beli]');
          if (lbBeli && (b.dibeli || 0) > 0) {
            if (b.penuh) { lbBeli.textContent = 'Sudah dibeli'; lbBeli.className = 'badge b-hijau'; }
            else { lbBeli.textContent = 'Kurang ' + (b.qty - b.sudah_pcs) + ' pcs'; lbBeli.className = 'badge b-kuning'; }
          }
          if (b.lebih > 0) alert(b.lebih + ' pcs yang sudah dibeli tidak terpakai. Sudah dicatat di laporan "Stok lebih".');
          tr.classList.add('baru-simpan');
          setTimeout(function () { tr.classList.remove('baru-simpan'); }, 1200);
          if (j.pindah) {
            var pesan = 'Dipindah ke ' + j.pindah.ke + (j.pindah.baru ? ' (customer baru dibuat)' : '');
            var tanda = document.createElement('div');
            tanda.className = 'alert alert-info';
            tanda.style.margin = '10px';
            tanda.textContent = pesan;
            tabel.parentNode.insertBefore(tanda, tabel);
            setTimeout(function () { tanda.remove(); }, 5000);
          }
        })
        .catch(function (err) {
          alert(err.message || 'Gagal menyimpan.');
          if (tombol) { tombol.disabled = false; tombol.textContent = 'Simpan'; }
        });
    }

    tabel.addEventListener('click', function (e) {
      var tr = e.target.closest('tr[data-baris]');
      if (!tr) return;
      if (e.target.closest('[data-edit-cepat]')) { e.preventDefault(); buka(tr); }
      else if (e.target.closest('[data-simpan-cepat]')) { e.preventDefault(); simpan(tr); }
      else if (e.target.closest('[data-batal-cepat]')) { e.preventDefault(); tutup(tr); }
    });

    /* dobel-klik pada sel = langsung masuk mode edit */
    tabel.addEventListener('dblclick', function (e) {
      var td = e.target.closest('td[data-sel]');
      if (td && td.getAttribute('data-sel') !== 'subtotal') buka(td.closest('tr'));
    });

    tabel.addEventListener('keydown', function (e) {
      var inp = e.target.closest('.edit-cepat'); if (!inp) return;
      var tr = inp.closest('tr');
      if (e.key === 'Enter') { e.preventDefault(); simpan(tr); }
      if (e.key === 'Escape') { e.preventDefault(); tutup(tr); }
    });
  })();

  /* ============================================================
     PACKING — satu ketukan langsung tersimpan
     ------------------------------------------------------------
     Saat barang menumpuk dan waktu mepet, memilih dropdown lalu menekan "Simpan"
     untuk tiap baris terasa sangat lama. Di sini status disimpan begitu tombolnya
     ditekan; pertanyaan lanjutan (berapa yang tersedia, ditagih atau tidak)
     baru muncul untuk status yang memang membutuhkannya.
     ============================================================ */
  (function () {
    var info = document.querySelector('[data-packing]');
    if (!info) return;
    var alamat = info.getAttribute('data-url');
    var csrf   = info.getAttribute('data-csrf');
    var period = info.getAttribute('data-period');

    function kirim(tr, opsi) {
      var d = new FormData();
      d.append('order_id', tr.getAttribute('data-cek'));
      d.append('status', opsi.status);
      d.append('ajax', '1');
      d.append('period_id', period);
      d.append('_csrf', csrf);
      if (opsi.qty !== undefined && opsi.qty !== null) d.append('qty_available', opsi.qty);
      if (opsi.takeout !== undefined && opsi.takeout !== null) d.append('takeout', opsi.takeout);

      tr.classList.add('menyimpan');
      return fetch(alamat, { method: 'POST', body: d, headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          tr.classList.remove('menyimpan');
          if (!j || !j.ok) throw new Error((j && j.pesan) || 'Gagal menyimpan.');
          tr.setAttribute('data-status', j.status);
          var dt = tr.querySelector('[data-ditagih]'); if (dt) { dt.textContent = ''; var bb = document.createElement('b'); bb.textContent = String(j.ditagih); dt.appendChild(bb); }
          var sub = tr.querySelector('[data-subtotal]'); if (sub) sub.textContent = j.subtotal;
          var jejak = tr.querySelector('[data-jejak]');
          if (jejak && j.oleh) { jejak.textContent = ''; var sm = document.createElement('small'); sm.className = 'muted'; sm.textContent = j.oleh + ' · ' + j.waktu; jejak.appendChild(sm); }

          /* tandai tombol yang aktif */
          tr.querySelectorAll('.cek').forEach(function (b) {
            b.classList.toggle('aktif', b.getAttribute('data-set') === j.status);
          });
          var kurang = tr.querySelector('[data-lanjut-kurang]');
          var kosong = tr.querySelector('[data-lanjut-kosong]');
          if (kurang) kurang.hidden = j.status !== 'kurang';
          if (kosong) kosong.hidden = j.status !== 'kosong';
          if (kosong) kosong.querySelectorAll('[data-takeout]').forEach(function (b) {
            b.classList.toggle('aktif', b.getAttribute('data-takeout') === String(j.takeout));
          });

          /* angka di kepala kartu + lencana ringkasan di atas halaman */
          var kartu = tr.closest('[data-kartu-invoice]');
          if (kartu) {
            var ang = kartu.querySelector('[data-angka-invoice]');
            if (ang) ang.textContent = 'Total ' + j.invoice.total + ' · dibayar ' + j.invoice.dibayar + ' · sisa ' + j.invoice.sisa;
            var sisa = kartu.querySelector('[data-sisa-cek]');
            if (sisa) sisa.innerHTML = j.invoice.belum === 0
              ? '<span class="badge b-hijau">Packing selesai</span>'
              : '<span class="badge b-kuning">' + j.invoice.belum + ' barang belum dicek</span>';
          }
          var teks = { belum: 'Belum dicek: ', ada: 'Ada: ', kurang: 'Kurang: ', kosong: 'Kosong: ' };
          Object.keys(teks).forEach(function (k) {
            var el = document.querySelector('[data-ring="' + k + '"]');
            if (el && j.ringkas) el.textContent = teks[k] + j.ringkas[k];
          });

          tr.classList.add('baru-simpan');
          setTimeout(function () { tr.classList.remove('baru-simpan'); }, 900);
          if (j.overpay) {
            tr.classList.add('perlu-perhatian');
            tr.setAttribute('title', 'Customer jadi kelebihan bayar ' + j.overpay + ' — tentukan tindak lanjutnya di halaman invoice.');
          }
          return j;
        })
        .catch(function (err) {
          tr.classList.remove('menyimpan');
          alert(err.message || 'Gagal menyimpan.');
        });
    }

    document.addEventListener('click', function (e) {
      var tombol = e.target.closest('.cek-grup .cek, [data-takeout], [data-qty-naik], [data-qty-turun]');
      if (!tombol) return;
      var tr = tombol.closest('tr[data-cek]');
      if (!tr) return;
      e.preventDefault();

      if (tombol.matches('[data-qty-naik], [data-qty-turun]')) {
        var kotak = tr.querySelector('.qty-ada');
        var maks = parseInt(tr.getAttribute('data-qty'), 10) || 1;
        var v = parseInt(kotak.value, 10) || 0;
        v += tombol.matches('[data-qty-naik]') ? 1 : -1;
        kotak.value = Math.max(0, Math.min(maks, v));
        kirim(tr, { status: 'kurang', qty: kotak.value });
        return;
      }
      if (tombol.matches('[data-takeout]')) {
        kirim(tr, { status: 'kosong', takeout: tombol.getAttribute('data-takeout') });
        return;
      }

      var status = tombol.getAttribute('data-set');
      if (status === 'kurang') {
        /* buka isian jumlah dulu; nilai awal = satu kurang dari jumlah order,
           karena "kurang" hampir selalu berarti tidak semuanya dapat */
        var lanjut = tr.querySelector('[data-lanjut-kurang]');
        var kotak2 = tr.querySelector('.qty-ada');
        var qtyOrder = parseInt(tr.getAttribute('data-qty'), 10) || 1;
        if (lanjut && lanjut.hidden) {
          lanjut.hidden = false;
          if (kotak2 && parseInt(kotak2.value, 10) >= qtyOrder) kotak2.value = Math.max(0, qtyOrder - 1);
        }
        kirim(tr, { status: 'kurang', qty: kotak2 ? kotak2.value : qtyOrder - 1 });
        return;
      }
      kirim(tr, { status: status });
    });

    document.addEventListener('change', function (e) {
      var kotak = e.target.closest('.qty-ada'); if (!kotak) return;
      var tr = kotak.closest('tr[data-cek]');
      kirim(tr, { status: 'kurang', qty: kotak.value });
    });
  })();

  /* ============================================================
     DAFTAR BELANJA — ubah jumlah pcs per nama
     Kuota toko sering berubah saat sudah di tempat. Mengubah angkanya di sini
     langsung menurunkan tagihan invoice customer yang bersangkutan.
     ============================================================ */
  (function () {
    var wadah = document.querySelector('[data-belanja]');
    if (!wadah) return;
    var alamat = wadah.getAttribute('data-url-qty');
    var csrf   = wadah.getAttribute('data-csrf');
    var period = wadah.getAttribute('data-period');
    if (!alamat) return;

    function simpan(baris, qty, alasan) {
      var d = new FormData();
      d.append('order_id', baris.getAttribute('data-order-baris'));
      d.append('qty', qty);
      d.append('alasan', alasan || '');
      d.append('ajax', '1');
      d.append('period_id', period);
      d.append('_csrf', csrf);
      fetch(alamat, { method: 'POST', body: d, headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) throw new Error((j && j.pesan) || 'Gagal mengubah jumlah.');
          if (j.reload) { try { sessionStorage.setItem('belanjaScroll', String(window.scrollY)); } catch (e) {} location.reload(); return; }
          var tampil = baris.querySelector('[data-pcs-teks]');
          if (tampil) tampil.textContent = j.qty + ' pcs';
          var besar = document.querySelector('[data-pcs-besar]');
          if (besar) besar.textContent = j.pcs_belum;
          if (typeof window.__belanjaProgres === 'function') window.__belanjaProgres(j);
          baris.setAttribute('data-pcs', j.qty);
          if (typeof window.__belanjaBaris === 'function') window.__belanjaBaris(baris, { penuh: j.penuh, sudahPcs: j.pcs_baris_sudah, dibeli: j.dibeli, lebih: j.lebih });
          var hitungUlang = window.__belanjaSegarkanPcs;
          if (typeof hitungUlang === 'function') hitungUlang();
          baris.classList.add('baru-simpan');
          setTimeout(function () { baris.classList.remove('baru-simpan'); }, 900);
          if (j.lebih > 0) alert(j.lebih + ' pcs yang sudah dibeli tidak terpakai. Sudah dicatat di laporan "Stok lebih" (menu Operasional).');
          else if (j.pcs_baris_belum > 0 && j.pcs_baris_sudah > 0) alert('Jumlah dinaikkan: kurang ' + j.pcs_baris_belum + ' pcs lagi yang harus dibeli. Barisnya muncul lagi di daftar "Belum dibeli".');
        })
        .catch(function (err) { alert(err.message || 'Gagal mengubah jumlah.'); });
    }

    /* v1.7.13: barang TIDAK ADA di toko → "Tidak tersedia", tagihan turun, bisa dikembalikan */
    function tidakAda(baris) {
      var nama = baris.getAttribute('data-nama') || 'customer ini';
      var oleh = baris.getAttribute('data-oleh'), tgl = baris.getAttribute('data-tgl');
      var dibeli = parseInt(baris.getAttribute('data-dibeli'), 10) || 0;
      if (dibeli > 0 || oleh) {
        if (!window.confirm('⚠ Barang ini TERCENTANG sudah dibeli' + (oleh ? ' oleh ' + oleh : '') + (tgl ? ' (' + tgl + ')' : '') + '.\n\n' +
          'OK = ternyata barangnya TIDAK ADA / salah centang → centang dihapus dan barang ditandai Tidak tersedia.\n' +
          'Batal = tidak diubah.\n\n' +
          'Catatan: kalau barangnya SUDAH ada di tangan tetapi customer batal, jangan pakai ini — hapus barang atau kurangi jumlahnya supaya masuk Stok lebih.')) return;
      }
      var alasan = window.prompt('Tidak tersedia untuk ' + nama + '. Kenapa? (wajib)', 'Habis di toko');
      if (alasan === null) return;
      alasan = String(alasan).trim();
      if (!alasan) { alert('Alasan wajib diisi (mis. habis di toko, kuota dibatasi).'); return; }
      simpan(baris, 0, alasan);
    }

    wadah.addEventListener('click', function (e) {
      var ta = e.target.closest('[data-ta]');
      if (ta) { e.preventDefault(); e.stopPropagation(); tidakAda(ta.closest('[data-order-baris]')); return; }
      var pl = e.target.closest('[data-ta-pulih]');
      if (pl) {
        e.preventDefault(); e.stopPropagation();
        var br = pl.closest('[data-order-baris]');
        if (!window.confirm('Ternyata barangnya ada? ' + (br.getAttribute('data-nama') || '') + ' akan ditagih lagi sesuai pesanan asli.')) return;
        var d = new FormData(); d.append('order_id', br.getAttribute('data-order-baris')); d.append('ajax', '1'); d.append('_csrf', csrf);
        fetch(wadah.getAttribute('data-url-ta-pulih'), { method: 'POST', body: d, headers: { 'X-Requested-With': 'fetch' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.ok) throw new Error((j && j.pesan) || 'Gagal mengembalikan.');
            try { sessionStorage.setItem('belanjaScroll', String(window.scrollY)); } catch (e2) {}
            location.reload();
          }).catch(function (err) { alert(err.message || 'Gagal mengembalikan.'); });
        return;
      }
      var t = e.target.closest('[data-pcs-ubah]');
      if (!t) return;
      e.preventDefault(); e.stopPropagation();
      var baris = t.closest('[data-order-baris]');
      var sekarang = parseInt(baris.getAttribute('data-pcs'), 10) || 1;
      var jawab = window.prompt('Berapa pcs untuk ' + (baris.getAttribute('data-nama') || 'customer ini') + '?', sekarang);
      if (jawab === null) return;
      var qty = parseInt(String(jawab).replace(/[^0-9]/g, ''), 10);
      if (isNaN(qty)) { alert('Isi angka. Isi 0 bila barangnya tidak ada.'); return; }
      if (qty === 0) { tidakAda(baris); return; }
      if (qty === sekarang) return;
      var alasan = '';
      var dibeli = parseInt(baris.getAttribute('data-dibeli'), 10) || 0;
      if (qty < dibeli) {
        /* barang ini SUDAH dibelanjakan: selisihnya jadi stok lebih. Minta alasan agar tercatat. */
        var oleh = baris.getAttribute('data-oleh'), tgl = baris.getAttribute('data-tgl');
        alasan = window.prompt('⚠ BARANG INI SUDAH DIBELI (' + dibeli + ' pcs' + (oleh ? ' oleh ' + oleh : '') + (tgl ? ', ' + tgl : '') + ').\n' +
          'Kalau dikurangi jadi ' + qty + ' pcs, ' + (dibeli - qty) + ' pcs jadi STOK LEBIH dan tercatat di laporan.\n\n' +
          'Tulis alasannya (wajib), mis. "customer merasa tidak order":', '');
        if (alasan === null) return;
        alasan = String(alasan).trim();
        if (!alasan) { alert('Alasan wajib diisi supaya stok lebih ini bisa ditelusuri. Jumlah tidak diubah.'); return; }
      }
      simpan(baris, qty, alasan);
    });
  })();
})();

/* ---- Kirim tabel besar sebagai SATU field JSON ---------------------------
   Hosting membatasi jumlah kolom per kiriman form (max_input_vars, biasanya 1.000).
   Tabel preview Tulis Cepat / Checkout Shopee punya 7-9 kolom per baris, jadi di atas
   ±140 baris sisanya dulu hilang diam-diam. Di sini seluruh baris dikemas jadi satu
   field JSON, dan kolom per barisnya tidak ikut dikirim.                        */
(function () {
  function kemasBaris(f) {
    var rows = [];
    f.querySelectorAll('[data-baris]').forEach(function (tr) {
      var o = {};
      tr.querySelectorAll('input[name], select[name], textarea[name]').forEach(function (el) {
        var k = el.name.replace(/^g_/, '').replace(/\[.*$/, '');
        o[k] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value;
      });
      rows.push(o);
    });
    return rows;
  }
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f.matches) return;
    if (f.matches('form[data-kirim-json]')) {
      var h = f.querySelector('input[name="' + f.getAttribute('data-kirim-json') + '"]');
      if (!h) return;
      h.value = JSON.stringify(kemasBaris(f));
      f.querySelectorAll('[data-baris] [name]').forEach(function (el) { el.disabled = true; });
    }
    if (f.matches('form[data-kirim-pilih]')) {
      var p = f.querySelector('input[name="pilih_json"]');
      if (!p) return;
      var dipilih = [];
      f.querySelectorAll('input.pilih').forEach(function (c) {
        var m = c.name.match(/\[(\d+)\]/);
        if (c.checked && m) dipilih.push(parseInt(m[1], 10));
      });
      p.value = JSON.stringify(dipilih);
      f.querySelectorAll('input.pilih').forEach(function (c) { c.disabled = true; });
    }
  });
  // kembali ke halaman lewat tombol Back: aktifkan lagi isian yang tadi dinonaktifkan
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-kirim-json] [disabled], form[data-kirim-pilih] input.pilih[disabled]').forEach(function (el) { el.disabled = false; });
  });
})();

/* ======================= FITUR v1.1 ======================= */
(function () {
  function kirimPost(url, data, csrf) {
    var fd = new FormData();
    fd.append('_csrf', csrf); fd.append('ajax', '1');
    Object.keys(data).forEach(function (k) {
      var v = data[k];
      if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); }); else fd.append(k, v);
    });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
  }
  function kabar(teks, jenis) {
    var el = document.createElement('div');
    el.className = 'toast ' + (jenis || 'ok'); el.textContent = teks;
    document.body.appendChild(el);
    setTimeout(function () { el.classList.add('pergi'); }, 1800);
    setTimeout(function () { el.remove(); }, 2400);
  }
  window.jastipKabar = kabar;

  /* buka/tutup panel: <button data-buka="#id"> */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-buka]');
    if (!b) return;
    var t = document.querySelector(b.getAttribute('data-buka'));
    if (!t) return;
    t.hidden = !t.hidden;
    if (!t.hidden) { var f = t.querySelector('input:not([type=hidden]):not([type=radio]),select,textarea'); if (f) f.focus(); t.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
  });

  /* form yang membuka WhatsApp di tab baru: halaman ini dimuat ulang supaya statusnya ikut berubah */
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f.matches || !f.matches('form[data-muat-ulang]')) return;
    setTimeout(function () { location.reload(); }, 1500);
  });

  /* invoice: "Kirim via WhatsApp" = tautan langsung ke wa.me; gambar/PDF disiapkan & invoice ditandai terkirim di latar belakang */
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-kirim-inv]');
    if (!a) return;
    var tok = document.querySelector('input[name="_csrf"]');
    var fd = new FormData();
    fd.append('id', a.getAttribute('data-kirim-inv')); fd.append('ajax', '1');
    if (tok) fd.append('_csrf', tok.value);
    var asli = a.textContent;
    a.setAttribute('aria-busy', 'true'); a.textContent = '⏳ Menyiapkan gambar invoice…';
    var selesai = function () { location.reload(); };
    try { fetch(a.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).then(selesai, selesai); }
    catch (err) { a.textContent = asli; }
  });

  /* request barang: tombol WhatsApp adalah tautan langsung ke wa.me; penandaan "sudah di-follow-up" dikirim di latar belakang */
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-fu]');
    if (!a) return;
    var tok = document.querySelector('input[name="_csrf"]');
    var fd = new FormData();
    fd.append('id', a.getAttribute('data-fu'));
    if (tok) fd.append('_csrf', tok.value);
    var selesai = function () { setTimeout(function () { location.reload(); }, 900); };
    try {
      fetch(a.getAttribute('data-fu-url'), { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).then(selesai, selesai);
    } catch (err) { selesai(); }
  });

  /* request: pilih customer lama / baru */
  function aturMode(form) {
    var r = form.querySelector('input[name=mode]:checked');
    var mode = r ? r.value : 'lama';
    form.querySelectorAll('[data-mode]').forEach(function (el) {
      var on = el.getAttribute('data-mode') === mode;
      el.hidden = !on;
      el.querySelectorAll('input').forEach(function (i) { i.required = on; });
    });
  }
  document.querySelectorAll('form[data-pilih-cust]').forEach(aturMode);
  document.addEventListener('change', function (e) {
    var f = e.target.closest('form[data-pilih-cust]');
    if (f && e.target.name === 'mode') aturMode(f);
  });

  /* ---------- Packing: centang disiapkan & cara kirim ---------- */
  var px = document.querySelector('[data-packing-extra]');
  if (px) {
    var siapUrl = px.getAttribute('data-siap-url'), kirimUrl = px.getAttribute('data-kirim-url'), csrf = px.getAttribute('data-csrf');
    function segarkanKartu(kartu, info) {
      if (!kartu || !info) return;
      var h = kartu.querySelector('[data-siap-hitung]'); if (h) h.textContent = '(' + info.siap + '/' + info.jumlah + ')';
      var m = kartu.querySelector('[data-siap-semua]'); if (m) { m.checked = info.jumlah > 0 && info.siap === info.jumlah; m.indeterminate = info.siap > 0 && info.siap < info.jumlah; }
      var stSpan = kartu.querySelector('[data-status-kemas]');
      if (stSpan && info.status_kemasan) {
        if (info.status_kemasan === 'dikirim') stSpan.innerHTML = '<span class="badge b-hijau">🚚 Sudah Dikirim</span>';
        else if (info.status_kemasan === 'ready') stSpan.innerHTML = '<span class="badge b-biru">🏷️ Paket Ready</span>';
        else if (info.status_kemasan === 'disiapkan') stSpan.innerHTML = '<span class="badge b-kuning">📦 Sedang Disiapkan</span>';
        else stSpan.innerHTML = '<span class="badge b-abu">⏳ Belum Disiapkan</span>';
      }
      var btnR = kartu.querySelector('[data-ready-invoice]');
      if (btnR && info.status_kemasan) {
        var onR = info.status_kemasan === 'ready';
        btnR.setAttribute('data-ready-val', onR ? '1' : '0');
        btnR.classList.toggle('primary', onR);
        btnR.classList.toggle('ghost', !onR);
        btnR.textContent = '🏷️ ' + (onR ? 'Paket Ready ✓' : 'Tandai Paket Ready');
      }
    }
    document.addEventListener('click', function (e) {
      var br = e.target.closest && e.target.closest('[data-ready-invoice]');
      if (!br) return;
      var kartuR = br.closest('[data-kartu-invoice]');
      var invIdR = br.getAttribute('data-ready-invoice');
      var curR = br.getAttribute('data-ready-val') === '1';
      br.disabled = true;
      kirimPost(siapUrl, { invoice_id: invIdR, toggle_ready: curR ? '0' : '1' }, csrf)
        .then(function (j) {
          if (kartuR && !curR) kartuR.querySelectorAll('.siap-cek').forEach(function (x) { x.checked = true; });
          segarkanKartu(kartuR, j.invoice);
          kabar(!curR ? '🏷️ Ditandai Paket Ready (Siap Kirim) ✓' : 'Dikembalikan ke Sedang Disiapkan');
        })
        .catch(function () { kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); })
        .finally(function () { br.disabled = false; });
    });
    document.addEventListener('change', function (e) {
      var c = e.target;
      if (c.classList && c.classList.contains('siap-cek')) {
        var kartu = c.closest('[data-kartu-invoice]');
        c.disabled = true;
        kirimPost(siapUrl, { order_id: c.getAttribute('data-siap'), siap: c.checked ? '1' : '0' }, csrf)
          .then(function (j) { segarkanKartu(kartu, j.invoice); })
          .catch(function () { c.checked = !c.checked; kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); })
          .finally(function () { c.disabled = false; });
      }
      if (c.hasAttribute && c.hasAttribute('data-siap-semua')) {
        var kartu2 = c.closest('[data-kartu-invoice]'), on = c.checked;
        c.disabled = true;
        kirimPost(siapUrl, { invoice_id: c.getAttribute('data-siap-semua'), siap: on ? '1' : '0' }, csrf)
          .then(function (j) {
            kartu2.querySelectorAll('.siap-cek').forEach(function (x) { x.checked = on; });
            segarkanKartu(kartu2, j.invoice);
            kabar(on ? 'Semua barang ditandai disiapkan' : 'Tanda disiapkan dihapus');
          })
          .catch(function () { c.checked = !on; kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); })
          .finally(function () { c.disabled = false; });
      }
    });
    document.querySelectorAll('[data-siap-semua]').forEach(function (m) {
      var kartu = m.closest('[data-kartu-invoice]');
      var semua = kartu.querySelectorAll('.siap-cek').length, dicentang = kartu.querySelectorAll('.siap-cek:checked').length;
      m.indeterminate = dicentang > 0 && dicentang < semua;
    });
    function kirimMetode(bar, metode, nyala, extra) {
      var teks = bar.querySelector('[data-kirim-teks]');
      var data = { invoice_id: bar.getAttribute('data-kirim-invoice'), metode: metode, nyala: nyala ? '1' : '0', catatan: teks ? teks.value : '' };
      for (var k in (extra || {})) data[k] = extra[k];
      return kirimPost(kirimUrl, data, csrf).then(function (j) {
        if (!j.ok) { kabar(j.pesan || 'Gagal menyimpan', 'gagal'); return; }
        if (j.perlu_konfirmasi) {
          var ok = window.confirm('Ganti dari CO Shopee?\n\n' + j.jumlah_co + ' baris CO Shopee yang sudah terisi saldo/resi pada invoice ini akan dibatalkan & invoice dihitung ulang.');
          if (ok) {
            var nextExtra = {};
            for (var ek in (extra || {})) nextExtra[ek] = extra[ek];
            nextExtra.konfirmasi = '1';
            return kirimMetode(bar, metode, nyala, nextExtra);
          }
          return;
        }
        bar.querySelectorAll('[data-kirim]').forEach(function (x) {
          var on = j.metode.indexOf(x.getAttribute('data-kirim')) >= 0;
          x.classList.toggle('aktif', on); x.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        var menuLain = bar.querySelector('[data-kirim-lain-label]');
        if (menuLain) {
          var jumlahLain = j.metode.filter(function (m) { return m !== 'co_resi'; }).length;
          menuLain.textContent = jumlahLain ? 'Pengiriman lain (' + jumlahLain + ' dipilih)' : 'Pengiriman lain';
        }
        var l = bar.querySelector('[data-kirim-label]'); if (l) l.textContent = j.metode.length ? '✓ ' + j.label : 'belum dipilih';
        var lama = bar.querySelector('[data-co-daftar]');
        if (lama && j.co_html !== undefined) { var t = document.createElement('div'); t.innerHTML = j.co_html; lama.replaceWith(t.firstChild); }
        var lamaJnt = bar.querySelector('[data-jnt-daftar]');
        if (lamaJnt && j.jnt_html !== undefined) { var tj = document.createElement('div'); tj.innerHTML = j.jnt_html; lamaJnt.replaceWith(tj.firstChild); }
        kabar(j.metode.length ? 'Cara kirim diubah: ' + j.label : 'Cara kirim dikosongkan');
      }).catch(function () { kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); });
    }
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-kirim]');
      if (!b) return;
      var bar = b.closest('[data-kirim-invoice]');
      if (!bar) return;
      var metode = b.getAttribute('data-kirim');
      var nyala = !b.classList.contains('aktif');
      var teks = bar.querySelector('[data-kirim-teks]');
      if (metode === 'lainnya' && nyala && teks && !teks.value.trim()) { teks.focus(); kabar('Tulis dulu cara kirimnya', 'gagal'); return; }
      // v45: Klik ekspedisi lain langsung GANTI ekspedisi (1 klik, tanpa nyangkut atau pop-up berulang)
      if (nyala) {
        var aktifLain = [];
        bar.querySelectorAll('[data-kirim].aktif').forEach(function (el) {
          if (el.getAttribute('data-kirim') !== metode) aktifLain.push(el.textContent.trim());
        });
        if (aktifLain.length > 0 && !e.shiftKey) {
          kirimMetode(bar, metode, true, { ganti_tunggal: '1' });
          return;
        }
      }
      kirimMetode(bar, metode, nyala);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target.hasAttribute && e.target.hasAttribute('data-kirim-teks')) {
        e.preventDefault();
        var bar = e.target.closest('[data-kirim-invoice]');
        if (e.target.value.trim()) kirimMetode(bar, 'lainnya', true);
      }
    });
  }

  /* ---------- Baris CO Shopee (Packing, Invoice, tab CO Shopee): saldo & resi diubah langsung ---------- */
  var coConf = document.querySelector('[data-co-url]');
  if (coConf) {
    var coUrl = coConf.getAttribute('data-co-url'), coTambahUrl = coConf.getAttribute('data-co-tambah-url'), coCsrf = coConf.getAttribute('data-csrf');
    function coSimpan(baris, data) {
      var id = baris.getAttribute('data-co-baris') || baris.getAttribute('data-co-id');
      data.id = id; data.ajax = '1';
      baris.classList.add('menyimpan');
      return kirimPost(coUrl, data, coCsrf).then(function (j) {
        if (!j.ok) { kabar(j.pesan || 'Gagal menyimpan', 'gagal'); return; }
        var info = baris.querySelector('[data-co-info]'); if (info && j.info) info.innerHTML = j.info;
        var tanda = baris.querySelector('.b-kuning'); if (tanda && data.saldo !== undefined && data.saldo !== 'nanti') tanda.remove();
        kabar(j.pesan || 'Tersimpan');
      }).catch(function () { kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); })
        .finally(function () { baris.classList.remove('menyimpan'); });
    }
    document.addEventListener('change', function (e) {
      var t = e.target, baris = t.closest && t.closest('[data-co-baris]');
      if (!baris) return;
      if (t.hasAttribute('data-co-saldo')) {
        var lain = baris.querySelector('[data-co-lain]');
        if (t.value === 'lain') { lain.hidden = false; lain.focus(); return; }
        if (lain) lain.hidden = true;
        coSimpan(baris, { saldo: t.value });
      } else if (t.hasAttribute('data-co-lain')) {
        if (!t.value.trim()) { kabar('Isi jumlah saldonya', 'gagal'); return; }
        coSimpan(baris, { saldo: t.value });
      } else if (t.hasAttribute('data-co-resi')) {
        coSimpan(baris, { resi: t.value });
      } else if (t.hasAttribute('data-co-ekspedisi')) {
        coSimpan(baris, { expedition: t.value });
      }
    });
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-co-tambah]');
      if (!b) return;
      if (!window.confirm('🔀 KONFIRMASI SPLIT CO SHOPEE:\n\nYakin ingin menambah baris / Koli Resi CO Shopee tambahan untuk invoice ini?\n(Jangan klik bila hanya ada 1 pengiriman CO Shopee).')) return;
      var bar = b.closest('[data-kirim-invoice]');
      b.disabled = true;
      kirimPost(coTambahUrl, { invoice_id: bar.getAttribute('data-kirim-invoice'), split: '1', ajax: '1' }, coCsrf).then(function (j) {
        if (!j.ok) { kabar(j.pesan || 'Gagal', 'gagal'); return; }
        var lama = bar.querySelector('[data-co-daftar]'), t = document.createElement('div'); t.innerHTML = j.co_html; lama.replaceWith(t.firstChild);
        kabar('Baris CO Shopee ditambah');
      }).catch(function () { kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); }).finally(function () { b.disabled = false; });
    });
  }

  /* ---------- v45: Baris Multi-Resi / Multi-Koli J&T Express (Packing & Invoice) ---------- */
  var jntConf = document.querySelector('[data-jnt-url]');
  if (jntConf) {
    var jntUrl = jntConf.getAttribute('data-jnt-url'), jntTambahUrl = jntConf.getAttribute('data-jnt-tambah-url'), jntHapusUrl = jntConf.getAttribute('data-jnt-hapus-url'), jntCsrf = jntConf.getAttribute('data-csrf');
    function jntSimpan(baris, data) {
      var sid = baris.getAttribute('data-jnt-baris');
      data.id = sid; data.ajax = '1';
      baris.classList.add('menyimpan');
      return kirimPost(jntUrl, data, jntCsrf).then(function (j) {
        if (!j.ok) { kabar(j.pesan || 'Gagal menyimpan resi J&T', 'gagal'); return; }
        kabar(j.pesan || 'Data J&T tersimpan ✓');
      }).catch(function () { kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); })
        .finally(function () { baris.classList.remove('menyimpan'); });
    }
    document.addEventListener('change', function (e) {
      var t = e.target, baris = t.closest && t.closest('[data-jnt-baris]');
      if (!baris) return;
      if (t.hasAttribute('data-jnt-resi')) {
        jntSimpan(baris, { awb: t.value });
      } else if (t.hasAttribute('data-jnt-penerima')) {
        jntSimpan(baris, { recipient_name: t.value });
      }
    });
    document.addEventListener('click', function (e) {
      var bT = e.target.closest('[data-jnt-tambah]');
      if (bT) {
        var bar = bT.closest('[data-kirim-invoice]');
        if (!bar) return;
        bT.disabled = true;
        kirimPost(jntTambahUrl, { invoice_id: bar.getAttribute('data-kirim-invoice'), ajax: '1' }, jntCsrf).then(function (j) {
          if (!j.ok) { kabar(j.pesan || 'Gagal menambah resi J&T', 'gagal'); return; }
          var lama = bar.querySelector('[data-jnt-daftar]');
          if (lama && j.jnt_html) { var t = document.createElement('div'); t.innerHTML = j.jnt_html; lama.replaceWith(t.firstChild); }
          kabar(j.pesan || 'Resi / Koli J&T baru ditambahkan ✓');
        }).catch(function () { kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); }).finally(function () { bT.disabled = false; });
        return;
      }
      var bH = e.target.closest('[data-jnt-hapus]');
      if (bH) {
        var sid = bH.getAttribute('data-jnt-hapus');
        var bar2 = bH.closest('[data-kirim-invoice]');
        if (!sid || !bar2) return;
        if (!window.confirm('Hapus koli J&T tambahan ini?')) return;
        bH.disabled = true;
        kirimPost(jntHapusUrl, { id: sid, invoice_id: bar2.getAttribute('data-kirim-invoice'), ajax: '1' }, jntCsrf).then(function (j) {
          if (!j.ok) { kabar(j.pesan || 'Gagal menghapus koli J&T', 'gagal'); return; }
          var lama = bar2.querySelector('[data-jnt-daftar]');
          if (lama && j.jnt_html) { var t = document.createElement('div'); t.innerHTML = j.jnt_html; lama.replaceWith(t.firstChild); }
          kabar('Koli J&T tambahan dihapus');
        }).catch(function () { kabar('Gagal menghapus.', 'gagal'); }).finally(function () { bH.disabled = false; });
      }
    });
  }

  /* ---------- Form cara kirim di halaman invoice: konfirmasi sekali bila CO Shopee dilepas ---------- */
  document.querySelectorAll('form[data-kirim-form]').forEach(function (f) {
    function segarkanPilihanKirim() {
      var label = f.querySelector('[data-kirim-lain-label]');
      var lain = f.querySelectorAll('input[name="metode[]"]:checked:not([value="co_resi"])');
      if (label) label.textContent = lain.length ? 'Pengiriman lain (' + lain.length + ' dipilih)' : 'Pengiriman lain';
      var catatan = f.querySelector('[data-kirim-catatan-lain]');
      var lainnya = f.querySelector('input[name="metode[]"][value="lainnya"]');
      if (catatan) catatan.hidden = !lainnya || !lainnya.checked;
    }
    f.addEventListener('change', segarkanPilihanKirim);
    segarkanPilihanKirim();
    f.addEventListener('submit', function (e) {
      var co = f.querySelector('input[value=co_resi]');
      if (f.getAttribute('data-co-awal') === '1' && co && !co.checked) {
        if (!window.confirm('Tidak jadi pakai CO Shopee?\n\nSemua baris CO Shopee invoice ini akan DIBATALKAN, termasuk saldo checkout yang sudah memotong tagihan.')) { e.preventDefault(); return; }
        f.querySelector('input[name=konfirmasi]').value = '1';
      }
    });
  });

  /* ---------- Form cepat pengeluaran ---------- */
  var fp = document.querySelector('form[data-form-pengeluaran]');
  if (fp) {
    var infoPocket = {}, kursH = {};
    try { infoPocket = JSON.parse(fp.getAttribute('data-pocket') || '{}'); kursH = JSON.parse(fp.getAttribute('data-kurs') || '{}'); } catch (x) {}
    var elJml = fp.querySelector('#f-jml'), elCcy = fp.querySelector('#f-ccy'), elKurs = fp.querySelector('#f-kurs'), elBase = fp.querySelector('#f-base');
    var kotakKurs = fp.querySelector('[data-kotak-kurs]'), info = fp.querySelector('[data-info-sumber]'), prev = fp.querySelector('[data-preview]');
    function angka(v) { v = String(v || '').trim(); if (!v) return 0; if (/,\d{1,2}$/.test(v)) v = v.replace(/\./g, '').replace(',', '.'); else v = v.replace(/[.,](?=\d{3}(\D|$))/g, ''); return parseFloat(v.replace(/[^0-9.]/g, '')) || 0; }
    function rp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
    function num(n) { return (Math.round(n * 100) / 100).toLocaleString('id-ID'); }
    function sumber() { var r = fp.querySelector('input[name=sumber]:checked'); return r ? r.value : ''; }
    function segarkan() {
      var s = sumber(), ccy = elCcy.value, jml = angka(elJml.value);
      if (s === 'pocket' && ccy === 'IDR') {
        var pertama = Object.keys(infoPocket)[0] || Array.prototype.map.call(elCcy.options, function (o) { return o.value; }).filter(function (c) { return c !== 'IDR'; })[0];
        if (pertama) { elCcy.value = pertama; ccy = pertama; }
      }
      fp.querySelector('[data-kurs-ccy]').textContent = ccy + ' = Rp';
      kotakKurs.hidden = ccy === 'IDR' || s === 'pocket';
      var teks = '', hasil = '';
      if (s === 'pocket') {
        var p = infoPocket[ccy];
        if (p) {
          var sisa = p.saldo - jml;
          teks = 'Saldo Pocket ' + ccy + ': <b>' + num(p.saldo) + '</b> · kurs rata-rata 1 ' + ccy + ' = Rp ' + num(p.kurs) + '.';
          if (jml > 0) { hasil = '≈ ' + rp(jml * p.kurs) + ' <span class="muted">(kurs rata-rata pocket)</span>'; if (sisa < 0) teks += ' <span class="teks-merah">Saldo akan minus ' + num(-sisa) + ' ' + ccy + ' — sudah isi pocket?</span>'; }
        } else { teks = 'Belum ada catatan Isi Pocket ' + ccy + '. <a href="' + (fp.getAttribute('data-pocket-url') || '?r=expenses/pocket') + '">Catat isi pocket</a> supaya kursnya tepat.'; }
      } else {
        if (s === 'cc') teks = 'Nanti dicocokkan dengan tagihan kartu kredit (posting biasanya H+0 s/d H+5). Nilai rupiah diganti sesuai tagihan.';
        if (s === 'transfer') teks = 'Nanti cukup dicocokkan dengan mutasi BCA — tidak dicatat dua kali.';
        if (s === 'tunai') teks = 'Uang tunai: nilai rupiah pakai kurs yang diisi, atau kurs harian.';
        if (ccy === 'IDR') hasil = jml ? rp(jml) : '';
        else {
          var k = angka(elKurs.value), b = parseInt(elBase.value, 10) || 1, lbl = 'kurs yang diisi';
          if (!k && kursH[ccy]) { k = parseFloat(kursH[ccy].rate); b = parseInt(kursH[ccy].base, 10) || 1; lbl = 'kurs harian'; }
          hasil = !jml ? '' : (k ? '≈ ' + rp(jml * k / b) + ' <span class="muted">(' + lbl + ')</span>' : '<span class="muted">Kurs hari ini belum ada — nilai rupiah dihitung setelah kurs diisi.</span>');
        }
      }
      info.innerHTML = teks;
      prev.innerHTML = hasil; prev.hidden = !hasil;
    }
    fp.addEventListener('input', segarkan);
    fp.addEventListener('change', function (e) {
      if (e.target === elCcy) { var o = elCcy.selectedOptions[0]; if (o && o.getAttribute('data-base')) elBase.value = o.getAttribute('data-base'); }
      segarkan();
    });
    segarkan();
  }

  /* ---------- Mutasi keluar: kolom isi pocket hanya saat jenisnya "Isi Pocket Valas" ---------- */
  document.addEventListener('change', function (e) {
    if (!e.target.hasAttribute || !e.target.hasAttribute('data-jenis-bukan')) return;
    var k = e.target.closest('form').querySelector('[data-isi-pocket]');
    if (k) k.hidden = e.target.value !== 'isi_pocket';
  });

  /* ---------- Report kirim ---------- */
  var kt = document.querySelector('[data-kirim-tabel]');
  if (kt) {
    var ktUrl = kt.getAttribute('data-url'), ktCsrf = kt.getAttribute('data-csrf');
    var tombol = kt.querySelector('[data-pilih-tombol]');
    function hitungPilih() { if (tombol) tombol.disabled = !kt.querySelector('[data-pilih]:checked'); }
    kt.addEventListener('change', function (e) {
      var c = e.target;
      if (c.hasAttribute('data-pilih-semua')) { kt.querySelectorAll('[data-pilih]').forEach(function (x) { x.checked = c.checked; }); hitungPilih(); return; }
      if (c.hasAttribute('data-pilih')) { hitungPilih(); return; }
      if (c.hasAttribute('data-kirim-cek')) {
        var tr = c.closest('tr'); c.disabled = true;
        kirimPost(ktUrl, { id: c.getAttribute('data-kirim-cek'), sudah: c.checked ? '1' : '0' }, ktCsrf)
          .then(function (j) {
            tr.classList.toggle('baris-selesai', c.checked);
            var w = tr.querySelector('[data-kirim-waktu]'); if (w) w.textContent = j.waktu || '—';
            var p = tr.querySelector('[data-pilih]'); if (p) { p.checked = false; p.hidden = c.checked; }
            hitungPilih();
            kabar(c.checked ? 'Ditandai sudah dikirim' : 'Ditandai belum dikirim');
          })
          .catch(function () { c.checked = !c.checked; kabar('Gagal menyimpan, periksa koneksi.', 'gagal'); })
          .finally(function () { c.disabled = false; });
      }
    });
  }

  /* ---------- Checkout Shopee: tabel ---------- */
  var st = document.querySelector('form[data-shopee-tabel]');
  if (st) {
    var cariUrl = st.getAttribute('data-cari');
    var induk = st.querySelector('[data-baris-induk]');
    var contoh = induk.querySelector('tr[data-sb]').cloneNode(true);
    function nomori() { induk.querySelectorAll('tr[data-sb]').forEach(function (tr, i) { var n = tr.querySelector('.nomor'); if (n) n.textContent = i + 1; }); }
    function nilaiBaris(tr) {
      var pil = tr.querySelector('[data-k=saldo]').value;
      if (pil === 'lain') return parseInt(String(tr.querySelector('[data-k=saldo_lain]').value).replace(/[^0-9]/g, ''), 10) || 0;
      return parseInt(pil, 10) || 0;
    }
    function ringkas() {
      var n = 0, total = 0;
      induk.querySelectorAll('tr[data-sb]').forEach(function (tr) {
        if (tr.querySelector('[data-k=nama]').value.trim()) { n++; total += nilaiBaris(tr); }
      });
      var r = st.querySelector('[data-sb-ringkas]');
      if (r) r.textContent = n + ' baris · saldo Rp ' + total.toLocaleString('id-ID');
    }
    var tunda = {};
    function cariInfo(tr) {
      var nama = tr.querySelector('[data-k=nama]').value.trim();
      var sel = tr.querySelector('[data-info]');
      if (!nama) { sel.innerHTML = '<span class="muted">—</span>'; return; }
      fetch(cariUrl + '&nama=' + encodeURIComponent(nama), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) { sel.innerHTML = '<span class="tanda-salah">belum terdaftar — pilih dari daftar</span>'; tr.classList.add('salah'); return; }
        tr.classList.remove('salah');
        var d = j.data;
        sel.textContent = d.invoice ? d.invoice.number + ' · ' + (d.invoice.sisa > 0.5 ? 'sisa ' : '') + d.invoice.sisa_rp : 'belum ada invoice aktif';
      }).catch(function () {});
    }
    st.addEventListener('input', function (e) {
      var tr = e.target.closest('tr[data-sb]'); if (!tr) return;
      if (e.target.getAttribute('data-k') === 'nama') {
        clearTimeout(tunda[tr.rowIndex]); tunda[tr.rowIndex] = setTimeout(function () { cariInfo(tr); }, 350);
      }
      ringkas();
    });
    st.addEventListener('change', function (e) {
      var tr = e.target.closest('tr[data-sb]'); if (!tr) return;
      if (e.target.getAttribute('data-k') === 'saldo') {
        var lain = tr.querySelector('[data-k=saldo_lain]');
        lain.hidden = e.target.value !== 'lain';
        if (!lain.hidden) lain.focus();
      }
      ringkas();
    });
    st.addEventListener('click', function (e) {
      if (e.target.closest('[data-sb-tambah]')) {
        for (var i = 0; i < 5; i++) induk.appendChild(contoh.cloneNode(true));
        induk.querySelectorAll('tr[data-sb]').forEach(function (tr) {
          if (!tr.dataset.siap) { tr.dataset.siap = '1'; }
        });
        nomori(); return;
      }
      var h = e.target.closest('.baris-hapus');
      if (h && st.contains(h)) {
        var tr = h.closest('tr');
        if (induk.querySelectorAll('tr[data-sb]').length > 1) tr.remove();
        else tr.querySelectorAll('input').forEach(function (x) { x.value = ''; });
        nomori(); ringkas();
      }
    });
    induk.querySelectorAll('tr[data-sb]').forEach(function (tr) { if (tr.querySelector('[data-k=nama]').value.trim()) cariInfo(tr); });
    st.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return;
      var rows = [];
      induk.querySelectorAll('tr[data-sb]').forEach(function (tr) {
        var o = {};
        tr.querySelectorAll('[data-k]').forEach(function (el) { o[el.getAttribute('data-k')] = el.value; });
        rows.push(o);
      });
      st.querySelector('input[name=tabel_json]').value = JSON.stringify(rows);
    });
    ringkas();
  }
})();


/* ======================= TULIS CEPAT: PREVIEW BESAR + SIMPAN BERTAHAP (v1.4) =======================
   Tempelan sampai ribuan baris: baris yang beres ditampilkan ringan (satu field JSON per baris, tombol
   "Ubah" untuk membukanya), baris bermasalah langsung berupa isian. Penyimpanan dikirim per ±200 baris
   dengan indikator kemajuan; tiap baris punya kode unik di server sehingga kirim ulang tidak menggandakan. */
(function () {
  var f = document.querySelector('form[data-bulk-simpan]');
  if (!f) return;
  var tbl = f.querySelector('[data-bulk-tbl]');
  var UKURAN = 200;
  var tombol = f.querySelector('[data-simpan-tombol]');
  var ack = f.querySelector('[data-ack]');
  var pesan = f.querySelector('[data-pesan-blok]');
  var badge = f.querySelector('[data-status-badge]');
  var lapis = document.querySelector('[data-simpan-lapis]');
  var sedangSimpan = false;

  function baris() { return Array.prototype.slice.call(tbl.querySelectorAll('tr[data-baris]')); }
  function angka(v) { var n = parseInt(String(v == null ? '' : v).replace(/[^0-9]/g, ''), 10); return isNaN(n) ? 0 : n; }
  function el(tag, attrs) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
    return e;
  }

  /* baris ringan → isian */
  function bukaIsian(tr, tanpaFokus) {
    if (!tr.hasAttribute('data-ringan')) return;
    var d = {};
    try { d = JSON.parse(tr.getAttribute('data-json') || '{}'); } catch (e) { d = {}; }
    var sel = tr.cells;
    function isi(td, name, type, val, extra) {
      td.textContent = '';
      var i = el('input', Object.assign({ type: type, name: name + '[]', value: val == null ? '' : val }, extra || {}));
      td.appendChild(i);
      return i;
    }
    var n = isi(sel[1], 'nama', 'text', d.nama, { style: 'min-width:100px;width:100%' });
    var h = el('input', { type: 'hidden', name: 'customer_id[]', value: d.customer_id || 0 }); sel[1].appendChild(h);
    isi(sel[2], 'barang', 'text', d.barang, { style: 'min-width:120px;width:100%' });
    isi(sel[3], 'harga', 'text', d.harga, { class: 'rupiah', style: 'width:92px' });
    isi(sel[4], 'qty', 'number', d.qty, { min: '1', style: 'width:56px' });
    isi(sel[5], 'sumber', 'text', d.sumber, { list: 'sumberlist', style: 'width:92px' });
    isi(sel[6], 'catatan', 'text', d.catatan, { style: 'width:100px' });
    var u = tr.querySelector('[data-ubah-baris]'); if (u) u.remove();
    tr.removeAttribute('data-ringan'); tr.removeAttribute('data-json');
    if (!tanpaFokus) n.focus();
  }

  function kemasBaris() {
    return baris().map(function (tr) {
      var o = {};
      if (tr.hasAttribute('data-ringan')) { try { o = JSON.parse(tr.getAttribute('data-json') || '{}'); } catch (e) { o = {}; } }
      tr.querySelectorAll('input[name]').forEach(function (e) {
        var k = e.name.replace(/\[.*$/, '');
        o[k] = e.type === 'checkbox' ? (e.checked ? 1 : 0) : e.value;
      });
      return o;
    });
  }

  /* validasi langsung: nama & barang wajib untuk baris yang tidak dilewati */
  var timer = null;
  function periksa() {
    var merah = 0, lihat = 0;
    baris().forEach(function (tr) {
      var salah = false;
      if (!tr.hasAttribute('data-ringan')) {
        var skip = tr.querySelector('input[name^="skip"]');
        var nama = tr.querySelector('input[name="nama[]"]'), barang = tr.querySelector('input[name="barang[]"]'), qty = tr.querySelector('input[name="qty[]"]');
        salah = !(skip && skip.checked) && (!nama || nama.value.trim() === '' || !barang || barang.value.trim() === '' || !qty || angka(qty.value) < 1);
      }
      tr.classList.toggle('b-baris-merah', salah);
      if (salah) merah++;
      if (salah || tr.hasAttribute('data-masalah')) lihat++;
    });
    var n = f.querySelector('[data-n-lihat]'); if (n) n.textContent = lihat;
    var blok = '';
    if (merah > 0) blok = merah + ' baris merah belum lengkap — perbaiki atau centang Lewati.';
    else if (ack && !ack.checked) blok = 'Centang pernyataan di kiri setelah memeriksa baris oranye.';
    if (tombol) tombol.disabled = !!blok || sedangSimpan;
    if (pesan) pesan.textContent = blok;
    if (badge) {
      badge.className = 'badge ' + (merah ? 'b-merah' : (f.querySelector('tr[data-masalah="cek"]') ? 'b-kuning' : 'b-hijau'));
      badge.textContent = merah ? merah + ' baris perlu diperbaiki' : (f.querySelector('tr[data-masalah="cek"]') ? 'periksa baris oranye' : 'semua baris siap');
    }
  }
  function jadwalPeriksa() { clearTimeout(timer); timer = setTimeout(periksa, 120); }
  f.addEventListener('input', jadwalPeriksa);
  f.addEventListener('change', jadwalPeriksa);

  f.addEventListener('click', function (e) {
    var t = e.target.closest('[data-ubah-baris]');
    if (t) { bukaIsian(t.closest('tr')); jadwalPeriksa(); return; }
    t = e.target.closest('[data-pakai-nama]');
    if (t) { var i = t.closest('tr').querySelector('input[name="nama[]"]'); if (i) { i.value = t.getAttribute('data-pakai-nama'); t.remove(); jadwalPeriksa(); } return; }
    t = e.target.closest('[data-hanya-cek]');
    if (t) { var on = tbl.classList.toggle('hanya-lihat'); t.setAttribute('aria-pressed', on ? 'true' : 'false'); t.classList.toggle('on', on); return; }
    t = e.target.closest('[data-lewati-dobel]');
    if (t) { baris().forEach(function (tr) { if (tr.hasAttribute('data-dobel')) { var c = tr.querySelector('input[name^="skip"]'); if (c) c.checked = true; } }); t.disabled = true; jadwalPeriksa(); return; }
    t = e.target.closest('[data-loncat]');
    if (t) {
      var daftar = baris().filter(function (tr) { return tr.classList.contains('b-baris-merah') || tr.hasAttribute('data-masalah'); });
      if (!daftar.length) return;
      var y = window.scrollY + 120;
      var berikut = daftar.filter(function (tr) { return tr.getBoundingClientRect().top + window.scrollY > y; })[0] || daftar[0];
      berikut.scrollIntoView({ block: 'center', behavior: 'smooth' });
      berikut.classList.add('sorot'); setTimeout(function () { berikut.classList.remove('sorot'); }, 1600);
    }
  });

  /* ---------- v1.7.10: gabungkan baris ke customer lama (tombol "Gabungkan" / pilih dari daftar) ---------- */
  var peta = {};
  try { var pe = document.getElementById('custmap'); if (pe) peta = JSON.parse(pe.textContent || '{}'); } catch (e) { peta = {}; }
  function namaDiketik(tr) {
    var i = tr.querySelector('input[name="nama[]"]');
    if (i) return i.value.trim();
    try { return String((JSON.parse(tr.getAttribute('data-json') || '{}')).nama || '').trim(); } catch (e) { return ''; }
  }
  function gabungKe(tr, id, namaLama) {
    var kunci = tr.getAttribute('data-namakey') || '';
    var sasaran = baris().filter(function (r) { return kunci !== '' && (r.getAttribute('data-namakey') || '') === kunci; });
    if (sasaran.indexOf(tr) < 0) sasaran.push(tr);
    var asal = namaDiketik(tr);
    var msg = 'Gabungkan ' + sasaran.length + ' baris bernama \u201C' + asal + '\u201D ke customer lama \u201C' + namaLama + '\u201D?\n\n' +
              'Nama \u201C' + asal + '\u201D juga akan diingat sebagai nama lain customer ini, jadi lain kali otomatis cocok.';
    if (!window.confirm(msg)) return false;
    sasaran.forEach(function (r) {
      bukaIsian(r, true);
      var n = r.querySelector('input[name="nama[]"]'); if (!n) return;
      var asalR = n.value.trim();
      n.value = namaLama;
      var h = r.querySelector('input[name="customer_id[]"]'); if (h) h.value = id;
      var a = r.querySelector('input[name="nama_asal[]"]');
      if (!a) { a = el('input', { type: 'hidden', name: 'nama_asal[]' }); n.parentNode.appendChild(a); }
      a.value = asalR;
      var fn = r.querySelector('input[name^="force_new"]'); if (fn) fn.checked = false;
      r.setAttribute('data-namakey', '');
      var hasil = r.querySelector('[data-hasil-cocok]');
      if (hasil) {
        hasil.textContent = '';
        var b = el('span', { 'class': 'badge b-hijau' }); b.textContent = 'Customer lama'; hasil.appendChild(b);
        hasil.appendChild(document.createTextNode(' ' + namaLama + ' '));
        var k = el('div', { 'class': 'muted', style: 'font-size:.72rem' }); k.textContent = '\u2714 digabungkan dari \u201C' + asalR + '\u201D'; hasil.appendChild(k);
      }
      var mb = r.querySelector('[data-mirip-blok]'); if (mb) mb.remove();
      var pb = r.querySelector('[data-pilih-blok]'); if (pb) pb.remove();
    });
    jadwalPeriksa();
    return true;
  }
  f.addEventListener('click', function (e) {
    var t = e.target.closest('[data-gabung-ke]');
    if (!t) return;
    gabungKe(t.closest('tr'), parseInt(t.getAttribute('data-gabung-ke'), 10) || 0, t.getAttribute('data-gabung-nama') || '');
  });
  f.addEventListener('keydown', function (e) {   // Enter di kotak cari customer jangan menyimpan seluruh form
    if (e.key === 'Enter' && e.target.closest && e.target.closest('[data-pilih-lama]')) e.preventDefault();
  });
  f.addEventListener('change', function (e) {
    var t = e.target.closest ? e.target.closest('[data-pilih-lama]') : null;
    if (!t || !t.isConnected) return;
    var v = t.value.trim(); if (v === '') return;
    var id = peta[v];
    if (!id) { t.setCustomValidity('Pilih salah satu nama dari daftar.'); t.reportValidity(); t.setCustomValidity(''); return; }
    if (!gabungKe(t.closest('tr'), id, v)) t.value = '';
  });

  /* ---------- simpan bertahap ---------- */
  var teks = lapis && lapis.querySelector('[data-simpan-teks]'), isiBar = lapis && lapis.querySelector('[data-simpan-isi]');
  var judul = lapis && lapis.querySelector('[data-simpan-judul]');
  var btnUlang = lapis && lapis.querySelector('[data-simpan-ulang]'), btnTutup = lapis && lapis.querySelector('[data-simpan-tutup]');
  var data = null, posisi = 0, ringkas = null;

  function tampil(persen, kata) { if (isiBar) isiBar.style.width = persen + '%'; if (teks) teks.textContent = kata; }
  function gagal(kata) {
    if (judul) judul.textContent = 'Penyimpanan terhenti';
    tampil(Math.round(100 * posisi / data.length), kata);
    if (btnUlang) btnUlang.hidden = false;
    if (btnTutup) btnTutup.hidden = false;
    sedangSimpan = false;
  }
  function kirimForm(url, isi) {
    var fd = new FormData();
    fd.append('_csrf', f.querySelector('input[name="_csrf"]').value); fd.append('ajax', '1');
    Object.keys(isi).forEach(function (k) { fd.append(k, isi[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) {
        return r.text().then(function (t) {
          var j = null; try { j = JSON.parse(t); } catch (e) {}
          if (!j) { var err = new Error(r.status === 419 ? 'Sesi login berakhir. Muat ulang halaman, login lagi, lalu tempel ulang — baris yang sudah tersimpan akan ditandai kemungkinan dobel.' : 'Server menjawab dengan HTTP ' + r.status + '.'); err.tetap = r.status < 500; throw err; }
          return j;
        });
      });
  }
  function dengan_ulang(fn, kali) {
    return fn().catch(function (err) {
      if (err && err.tetap) throw err;
      if (kali >= 3) throw err;
      return new Promise(function (ok) { setTimeout(ok, 1200 * (kali + 1)); }).then(function () { return dengan_ulang(fn, kali + 1); });
    });
  }
  function jalan() {
    sedangSimpan = true;
    if (btnUlang) btnUlang.hidden = true; if (btnTutup) btnTutup.hidden = true;
    if (judul) judul.textContent = 'Menyimpan order…';
    if (posisi >= data.length) { selesai(); return; }
    var potong = data.slice(posisi, posisi + UKURAN);
    tampil(Math.round(100 * posisi / data.length), 'Menyimpan baris ' + (posisi + 1) + '–' + (posisi + potong.length) + ' dari ' + data.length + '…');
    dengan_ulang(function () {
      return kirimForm(f.getAttribute('data-simpan-url'), {
        batch: f.querySelector('input[name="batch"]').value, offset: posisi, jumlah: potong.length, total: data.length,
        order_date: f.querySelector('input[name="order_date"]').value, source: f.querySelector('input[name="source"]').value,
        trip_id: f.querySelector('input[name="trip_id"]').value, rows_json: JSON.stringify(potong)
      });
    }, 0).then(function (j) {
      if (!j.ok) throw Object.assign(new Error(j.pesan || 'Gagal menyimpan.'), { tetap: true });
      posisi += potong.length;
      jalan();
    }).catch(function (err) { gagal((err && err.message ? err.message : 'Koneksi terputus.') + ' Baris 1–' + posisi + ' sudah aman tersimpan.'); });
  }
  function selesai() {
    tampil(100, 'Merapikan invoice dan mencocokkan hasil…');
    var harapan = 0;
    data.forEach(function (o) { if (!o.skip && String(o.nama || '').trim() && String(o.barang || '').trim()) harapan += angka(o.harga) * Math.max(1, angka(o.qty)); });
    dengan_ulang(function () {
      return kirimForm(f.getAttribute('data-selesai-url'), {
        batch: f.querySelector('input[name="batch"]').value, dibaca: data.length,
        nilai_sheet: f.getAttribute('data-nilai-sheet') || '0', nilai_harapan: harapan
      });
    }, 0).then(function (j) {
      if (!j.ok) throw Object.assign(new Error(j.pesan || 'Gagal menutup penyimpanan.'), { tetap: true });
      window.removeEventListener('beforeunload', peringatan);
      location.href = j.url;
    }).catch(function (err) { gagal((err && err.message ? err.message : 'Koneksi terputus.') + ' Semua baris sudah tersimpan; tekan Coba lagi untuk merapikan invoice.'); });
  }
  function peringatan(e) { if (sedangSimpan) { e.preventDefault(); e.returnValue = ''; } }

  f.addEventListener('submit', function (e) {
    if (!window.fetch || !window.FormData || !lapis) return;           // peramban tua: kiriman biasa
    e.preventDefault();
    periksa();
    if (tombol && tombol.disabled) return;
    data = kemasBaris(); posisi = 0;
    lapis.hidden = false; document.body.classList.add('simpan-terkunci');
    window.addEventListener('beforeunload', peringatan);
    jalan();
  });
  if (btnUlang) btnUlang.addEventListener('click', function () { if (posisi >= data.length) selesai(); else jalan(); });
  if (btnTutup) btnTutup.addEventListener('click', function () {
    lapis.hidden = true; document.body.classList.remove('simpan-terkunci');
    window.removeEventListener('beforeunload', peringatan); sedangSimpan = false; periksa();
  });
  periksa();
})();

/* v1.4.0 — popup peringatan batch di dashboard: bisa ditutup (X, Esc, ketuk luar), tidak muncul lagi selama masalahnya sama */
(function () {
  var p = document.querySelector('[data-popup-peringatan]');
  if (!p) return;
  var kunci = 'pp-' + (p.getAttribute('data-kunci') || '');
  var sudah = false;
  try { sudah = sessionStorage.getItem(kunci) === '1'; } catch (e) {}
  if (sudah) return;
  p.hidden = false;
  function tutup() { p.hidden = true; try { sessionStorage.setItem(kunci, '1'); } catch (e) {} document.removeEventListener('keydown', esc); }
  function esc(e) { if (e.key === 'Escape') tutup(); }
  p.addEventListener('click', function (e) { if (e.target === p || e.target.closest('[data-popup-tutup]')) tutup(); });
  document.addEventListener('keydown', esc);
})();

/* ============================================================
   v1.4.0 — TAMPILAN HP: tabel lebar jadi kartu (tanpa geser-geser)
   Di layar sempit, tabel dengan banyak kolom ditampilkan sebagai kartu per baris;
   judul kolom dipasang otomatis sebagai label dari <th>. Tabel kecil (≤4 kolom) cukup dirapatkan.
   Tabel isian (grid tulis cepat, preview) dan tabel bertanda data-tanpa-kartu dibiarkan.
   ============================================================ */
(function () {
  function kolom(t) {
    var hr = t.tHead && t.tHead.rows.length ? t.tHead.rows[t.tHead.rows.length - 1] : null;
    if (!hr) return null;
    var heads = [];
    Array.prototype.forEach.call(hr.cells, function (th) {
      var n = th.colSpan || 1, teks = (th.getAttribute('data-label') || th.textContent || '').replace(/\s+/g, ' ').trim();
      for (var i = 0; i < n; i++) heads.push(teks);
    });
    return heads;
  }
  function kosong(td) { return !td.textContent.replace(/\s+/g, '') && !td.querySelector('img,svg,button,a,input,select,textarea'); }
  function sepele(td) { // nomor urut / tanggal tidak cocok jadi judul kartu
    var x = td.textContent.replace(/\s+/g, ' ').trim();
    return /^[#\d.,\s]+$/.test(x) || /^\d{1,2}\s+\p{L}{3,9}\s+\d{4}/u.test(x) || /^\d{4}-\d{2}-\d{2}/.test(x);
  }
  function polos(td) { // sel yang isinya hanya kotak centang
    return !td.textContent.replace(/\s+/g, '') && td.querySelector('input[type=checkbox]') && td.querySelectorAll('input,select,textarea,button,a').length === 1;
  }
  function olah(t) {
    if (t.classList.contains('kartu-hp') || t.classList.contains('tabel-pas')) return;
    if (t.hasAttribute('data-tanpa-kartu') || t.closest('[data-tanpa-kartu], .tbl-isi, [data-bulk-simpan], .bulk-tbl')) return;
    var heads = kolom(t);
    if (!heads || !heads.length) { t.classList.add('tabel-pas'); return; }   // tabel tanpa judul kolom (daftar kecil)
    if (heads.length <= 2 && !t.querySelector('input,select,textarea,button,.btn')) { t.classList.add('tabel-pas'); return; }
    var isPacking = t.classList.contains('tbl-packing');
    Array.prototype.forEach.call(t.querySelectorAll('tbody tr, tfoot tr'), function (tr) {
      var idx = 0, judul = null;
      Array.prototype.forEach.call(tr.cells, function (td) {
        var span = td.colSpan || 1;
        if (span === 1 && !td.hasAttribute('data-label') && heads[idx]) td.setAttribute('data-label', heads[idx]);
        if (polos(td)) {
          td.classList.add('kartu-cek');
          if (!td.getAttribute('data-label')) td.setAttribute('data-label', 'Pilih');
        }
        // sel pertama yang bukan kotak centang / kosong dijadikan judul kartu
        if (!judul && span === 1 && !polos(td) && !kosong(td) && !sepele(td) && idx <= 3) { judul = td; td.classList.add('kartu-judul'); }
        if (span > 1) td.classList.add('kartu-lebar');
        if (!isPacking && !td.classList.contains('kartu-judul') && !td.classList.contains('kartu-lebar')) {
          if (td.querySelector('input:not([type=checkbox]):not([type=hidden]),select,textarea,[data-area-display],form,.rapikan-aksi,.keluar-aksi')) {
            td.classList.add('kartu-kontrol');
          }
          if (!td.querySelector(':scope > .kartu-isi')) {
            var bungkus = document.createElement('div');
            bungkus.className = 'kartu-isi';
            while (td.firstChild) bungkus.appendChild(td.firstChild);
            td.appendChild(bungkus);
          }
        }
        idx += span;
      });
    });
    t.classList.add('kartu-hp');
  }
  function semua() { Array.prototype.forEach.call(document.querySelectorAll('table.tbl'), olah); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', semua); else semua();
})();

/* v1.7.6 — "Susun pesan": semua tombol WhatsApp ke customer (tautan dengan data-wa-teks) membuka jendela ini dulu.
   Isi pesan (nama customer sudah terisi otomatis) boleh diubah sebelum dikirim; perubahan hanya berlaku untuk satu pesan itu. */
(function () {
  var kotak = null, area, judul, asal = '', tautan = null;
  function bangun() {
    kotak = document.createElement('div');
    kotak.className = 'wa-susun'; kotak.hidden = true; kotak.setAttribute('role', 'dialog'); kotak.setAttribute('aria-modal', 'true');
    kotak.innerHTML = '<div class="wa-susun-kartu"><h3 data-ws-judul>Pesan WhatsApp</h3>' +
      '<p class="kecil muted">Nama customer sudah terisi otomatis. Ubah isi pesan sesuka kamu sebelum dikirim — perubahan ini hanya untuk pesan ini.</p>' +
      '<textarea data-ws-isi rows="11" spellcheck="true"></textarea>' +
      '<div class="wa-susun-aksi"><button type="button" class="btn ok" data-ws-kirim>💬 Buka WhatsApp</button>' +
      '<button type="button" class="btn ghost" data-ws-balik>↺ Isi awal</button>' +
      '<button type="button" class="btn ghost" data-ws-batal>Batal</button></div>' +
      '<p class="kecil muted" style="margin:10px 0 0">Mau mengubah templatnya secara permanen? Pengaturan › WhatsApp › Templat pesan.</p></div>';
    document.body.appendChild(kotak);
    area = kotak.querySelector('[data-ws-isi]'); judul = kotak.querySelector('[data-ws-judul]');
    kotak.addEventListener('click', function (e) { if (e.target === kotak) tutup(); });
    kotak.querySelector('[data-ws-batal]').addEventListener('click', tutup);
    kotak.querySelector('[data-ws-balik]').addEventListener('click', function () { area.value = asal; area.focus(); });
    kotak.querySelector('[data-ws-kirim]').addEventListener('click', kirim);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !kotak.hidden) tutup(); });
  }
  function tutup() { if (kotak) kotak.hidden = true; document.body.classList.remove('wa-susun-buka'); tautan = null; }
  function kirim() {
    if (!tautan) return;
    var a = tautan, base = a.getAttribute('href').split('?')[0], teks = area.value.replace(/\s+$/, '');
    a.setAttribute('href', base + (teks !== '' ? '?text=' + encodeURIComponent(teks) : ''));
    a.setAttribute('data-wa-lanjut', '1');
    tutup();
    a.click(); // klik asli: WhatsApp terbuka di tab baru, dan penandaan latar belakang (invoice terkirim / sudah di-follow-up) ikut jalan
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-wa-teks]');
    if (!a) return;
    if (a.getAttribute('data-wa-lanjut')) { a.removeAttribute('data-wa-lanjut'); return; }
    e.preventDefault(); e.stopImmediatePropagation();
    if (!kotak) bangun();
    tautan = a; asal = a.getAttribute('data-wa-teks') || '';
    var nama = a.getAttribute('data-wa-nama');
    judul.textContent = nama ? 'Pesan WhatsApp untuk ' + nama : 'Pesan WhatsApp';
    area.value = asal; kotak.hidden = false; document.body.classList.add('wa-susun-buka');
    setTimeout(function () { area.focus(); area.setSelectionRange(area.value.length, area.value.length); }, 30);
  }, true);
})();

/* ---- v1.7.12: Stok fisik — pilihan satuan/pecahan (dipakai form tambah manual & "Beli lebih?") ---- */
(function () {
  function hitung(satuan, mode, nilai, isi) {
    nilai = parseFloat(nilai);
    if (!(nilai > 0)) return { err: 'Isi jumlah lebih dari 0.' };
    if (satuan === 'ecer' && mode === 'pack') {
      isi = parseInt(isi, 10);
      if (!(isi > 0)) return { err: 'Isi ecer per pack wajib diisi.' };
      var d = Math.round(nilai * isi);
      if (d < 1) return { err: 'Hasilnya kurang dari 1 ecer.' };
      return { dasar: d, teks: nilai + ' pack × ' + isi + ' = ' + d + ' ecer' };
    }
    if (Math.abs(nilai - Math.round(nilai)) > 1e-9) return { err: 'Jumlah harus bilangan bulat.' };
    var n = Math.round(nilai);
    return { dasar: n, teks: n + ' ' + (satuan === 'pack' ? 'pack' : satuan === 'ecer' ? 'ecer' : 'pcs') };
  }
  window.__stokHitung = hitung;

  /* Form tambah manual */
  document.querySelectorAll('[data-stok-form]').forEach(function (f) {
    var sat = f.querySelector('[data-sf-satuan]'), jml = f.querySelector('[data-sf-jumlah]'), mode = f.querySelector('[data-sf-mode]'),
        chip = f.querySelector('[data-sf-chip]'), isiW = f.querySelector('[data-sf-isi]'), isi = isiW && isiW.querySelector('input'),
        hasil = f.querySelector('[data-sf-hasil]');
    var ket = hasil ? hasil.textContent : '';
    function segar() {
      var s = sat.value, ecer = s === 'ecer', pk = ecer && mode.value === 'pack';
      mode.hidden = !ecer; chip.hidden = !pk; isiW.hidden = !pk;
      if (isi) isi.required = pk;
      jml.min = pk ? '0.25' : '1'; jml.step = pk ? 'any' : '1';
      if (hasil) {
        if (pk) { var h = hitung(s, 'pack', jml.value, isi.value); hasil.textContent = h.err ? ket : '= ' + h.teks; }
        else hasil.textContent = ket;
      }
    }
    sat.addEventListener('change', function () { if (sat.value === 'ecer' && !mode.dataset.dipilih) mode.value = 'unit'; segar(); });
    mode.addEventListener('change', function () { mode.dataset.dipilih = '1'; segar(); });
    jml.addEventListener('input', segar); if (isi) isi.addEventListener('input', segar);
    chip.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-nilai]'); if (!b) return;
      jml.value = b.getAttribute('data-nilai');
      chip.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
      segar();
    });
    segar();
  });

  /* "Beli lebih?" di Daftar belanja */
  var wadah = document.querySelector('[data-belanja]');
  if (!wadah) return;
  var urlBL = wadah.getAttribute('data-url-bl'), csrf = wadah.getAttribute('data-csrf'), trip = wadah.getAttribute('data-trip');
  if (!urlBL) return;

  /* isi panel dibuat dari satu <template> saat pertama dibuka (dulu diulang untuk setiap barang → halaman berukuran megabita) */
  function isiPanel(p) {
    if (p.__isi) return;
    var t = document.getElementById('bl-tpl');
    if (t) {
      p.insertAdjacentHTML('afterbegin', t.innerHTML);
      var n = p.querySelector('[data-bl-nama]'); if (n) n.textContent = p.getAttribute('data-nama') || '';
    }
    p.__isi = true;
  }
  function panelState(p) {
    if (p.__st) return p.__st;
    var awal = {}; try { awal = JSON.parse(p.getAttribute('data-bl') || '{}'); } catch (e) {}
    p.__st = { yn: awal.pilihan || '', sat: awal.satuan || '', mode: awal.mode || 'unit', jumlah: awal.jumlah || 1, isi: awal.isi || '' };
    return p.__st;
  }
  function segarPanel(p) {
    var st = panelState(p);
    p.querySelectorAll('[data-yn]').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-yn') === st.yn); });
    var isiBox = p.querySelector('.bl-isi'); isiBox.hidden = st.yn !== 'ya';
    p.querySelectorAll('[data-sat]').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-sat') === st.sat); });
    var ecer = st.sat === 'ecer', pk = ecer && st.mode === 'pack';
    var selMode = p.querySelector('[data-bl-mode]'), jml = p.querySelector('[data-bl-jumlah]'), unit = p.querySelector('[data-bl-unit]'),
        chip = p.querySelector('[data-bl-chip]'), isiW = p.querySelector('[data-bl-isi-wrap]'), isi = p.querySelector('[data-bl-isi]'),
        hasil = p.querySelector('[data-bl-hasil]');
    selMode.hidden = !ecer; selMode.value = st.mode; chip.hidden = !pk; isiW.hidden = !pk;
    jml.step = pk ? 'any' : '1'; jml.min = pk ? '0.25' : '1';
    unit.textContent = !st.sat ? '' : (pk ? 'pack' : st.sat === 'pack' ? 'pack' : st.sat === 'ecer' ? 'ecer' : 'pcs');
    if (document.activeElement !== jml) jml.value = st.jumlah;
    if (document.activeElement !== isi) isi.value = st.isi || '';
    chip.querySelectorAll('button').forEach(function (b) { b.classList.toggle('on', parseFloat(b.getAttribute('data-nilai')) === parseFloat(st.jumlah)); });
    if (st.yn === 'ya' && st.sat) { var h = hitung(st.sat, st.mode, st.jumlah, st.isi); hasil.textContent = h.err ? h.err : '= ' + h.teks; hasil.style.color = h.err ? 'var(--merah-600)' : ''; }
    else hasil.textContent = st.yn === 'ya' ? 'Pilih PCS, PACK atau ECER.' : '';
  }

  wadah.addEventListener('click', function (e) {
    var buka = e.target.closest('[data-bl-buka]');
    if (buka) {
      var p = wadah.querySelector('[data-bl-panel="' + buka.getAttribute('data-bl-buka') + '"]');
      if (!p) return;
      p.hidden = !p.hidden; if (!p.hidden) { isiPanel(p); segarPanel(p); }
      return;
    }
    var p2 = e.target.closest('.bl-panel'); if (!p2) return;
    var st = panelState(p2);
    var yn = e.target.closest('[data-yn]');
    if (yn) { st.yn = yn.getAttribute('data-yn'); segarPanel(p2); return; }
    var sb = e.target.closest('[data-sat]');
    if (sb) { st.sat = sb.getAttribute('data-sat'); if (st.sat !== 'ecer') st.mode = 'unit'; if (st.sat === 'ecer' && st.mode === 'pack' && !(parseFloat(st.jumlah) > 0)) st.jumlah = 1; segarPanel(p2); return; }
    var ch = e.target.closest('[data-bl-chip] button');
    if (ch) { st.jumlah = parseFloat(ch.getAttribute('data-nilai')); segarPanel(p2); return; }
    if (e.target.closest('[data-bl-tutup]')) { p2.hidden = true; return; }
    if (e.target.closest('[data-bl-simpan]')) simpan(p2);
  });
  wadah.addEventListener('input', function (e) {
    var p = e.target.closest('.bl-panel'); if (!p) return;
    var st = panelState(p);
    if (e.target.matches('[data-bl-jumlah]')) st.jumlah = e.target.value;
    else if (e.target.matches('[data-bl-isi]')) st.isi = e.target.value;
    else return;
    segarPanel(p);
  });
  wadah.addEventListener('change', function (e) {
    if (!e.target.matches('[data-bl-mode]')) return;
    var p = e.target.closest('.bl-panel'), st = panelState(p);
    st.mode = e.target.value; segarPanel(p);
  });

  function simpan(p) {
    var st = panelState(p), gi = p.getAttribute('data-bl-panel');
    if (!st.yn) { alert('Pilih YA atau TIDAK dulu.'); return; }
    if (st.yn === 'ya') {
      if (!st.sat) { alert('Pilih PCS, PACK atau ECER.'); return; }
      var h = hitung(st.sat, st.mode, st.jumlah, st.isi);
      if (h.err) { alert(h.err); return; }
    }
    var body = new URLSearchParams();
    body.append('_csrf', csrf); body.append('trip_id', trip); body.append('item_name', p.getAttribute('data-nama'));
    body.append('pilihan', st.yn);
    if (st.yn === 'ya') { body.append('satuan', st.sat); body.append('mode', st.mode); body.append('jumlah', st.jumlah); if (st.isi) body.append('isi_per_pack', st.isi); }
    var tb = p.querySelector('[data-bl-simpan]'); tb.disabled = true;
    fetch(urlBL, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        tb.disabled = false;
        if (!j || !j.ok) { alert((j && j.pesan) || 'Gagal menyimpan.'); return; }
        var btn = wadah.querySelector('[data-bl-buka="' + gi + '"]');
        if (btn) { btn.textContent = j.teks; btn.className = 'bl-btn ' + (j.pilihan === 'ya' ? 'ya' : 'tidak'); }
        p.hidden = true;
      })
      .catch(function () { tb.disabled = false; alert('Gagal menyimpan. Periksa koneksi lalu coba lagi.'); });
  }
})();


/* v1.7.13: setelah memuat ulang (tidak tersedia / ada lagi), kembali ke posisi gulir semula */
(function () {
  if (!document.querySelector('[data-belanja]')) return;
  try {
    var y = sessionStorage.getItem('belanjaScroll');
    if (y !== null) { sessionStorage.removeItem('belanjaScroll'); window.scrollTo(0, parseInt(y, 10) || 0); }
  } catch (e) {}
})();

/* ---- v1.9.2: input cepat nomor WhatsApp (daftar Invoice / Customer) ---- */
(function () {
  document.addEventListener('submit', function (e) {
    var f = e.target.closest && e.target.closest('form[data-wa-cepat]');
    if (!f) return;
    e.preventDefault();
    var info = f.querySelector('[data-wa-info]'), btn = f.querySelector('button');
    function kirim(konfirmasi) {
      var d = new FormData(f); d.append('ajax', '1'); if (konfirmasi) d.append('konfirmasi', '1');
      if (btn) btn.disabled = true;
      fetch(f.getAttribute('action'), { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (btn) btn.disabled = false;
          if (j.perlu_konfirmasi) { if (confirm(j.pesan)) kirim(true); return; }
          if (!j.ok) { alert(j.pesan || 'Nomor tidak bisa disimpan.'); return; }
          var ok = document.createElement('span');
          ok.className = 'wa-cepat-ok';
          var a = document.createElement('a'); a.href = j.link; a.target = '_blank'; a.rel = 'noopener'; a.textContent = '✓ ' + j.pretty;
          ok.appendChild(a);
          if (j.kode) { var s = document.createElement('small'); s.textContent = 'Kode masuk portal: ' + j.kode; ok.appendChild(s); }
          f.replaceWith(ok);
        })
        .catch(function () { if (btn) btn.disabled = false; alert('Gagal menyimpan. Periksa koneksi lalu coba lagi.'); });
    }
    kirim(false);
  });
})();

/* ---- v1.9.2: "Tagih WA" otomatis tercatat sebagai sudah ditagih ---- */
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-tagih-id]');
    if (!a) return;
    var d = new FormData();
    d.append('_csrf', a.getAttribute('data-tagih-csrf')); d.append('id', a.getAttribute('data-tagih-id')); d.append('ajax', '1');
    d.append('catatan', 'Tagih via WhatsApp');
    try {
      fetch(a.getAttribute('data-tagih-url'), { method: 'POST', body: d, credentials: 'same-origin', keepalive: true, headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var sel = document.querySelector('[data-ditagih-teks="' + a.getAttribute('data-tagih-id') + '"]');
          if (sel && j && j.ok) sel.textContent = j.teks;
        }).catch(function () {});
    } catch (err) {}
  });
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

/* v1.9.3: tampilkan/sembunyikan barang "tidak ada" di Persiapan Packing */
document.addEventListener('click', function (e) {
  var b = e.target.closest && e.target.closest('[data-pk-toggle]'); if (!b) return;
  var w = b.parentNode.querySelector('.pk-sembunyi'); if (!w) return;
  var buka = !w.classList.contains('pk-lihat'); w.classList.toggle('pk-lihat', buka);
  b.setAttribute('aria-expanded', buka ? 'true' : 'false');
  b.firstChild.nodeValue = buka ? '▾ ' : '▸ ';
  var ak = b.querySelector('[data-pk-aksi]'); if (ak) ak.textContent = buka ? 'sembunyikan' : 'tampilkan';
});


/* ============================================================
   v37 — 1. TULIS CEPAT: UNGGAH FOTO BARANG PER BARIS (ISI SEPERTI EXCEL + FOTO & PREVIEW)
   ============================================================ */
(function () {
  function unggahFotoSel(sel, file) {
    if (!sel || !file) return;
    var form = sel.closest('form[data-foto-upload-url]');
    if (!form) return;
    var url = form.getAttribute('data-foto-upload-url');
    var csrf = form.querySelector('input[name="_csrf"]');
    var lbl = sel.querySelector('[data-foto-label]');
    var img = sel.querySelector('[data-foto-img]');
    var hid = sel.querySelector('[data-kol-foto]');
    var del = sel.querySelector('[data-foto-hapus]');
    var asli = lbl ? lbl.textContent : '📷 Foto';
    if (lbl) lbl.textContent = '⏳ Upload…';
    var fd = new FormData();
    if (csrf) fd.append('_csrf', csrf.value);
    fd.append('photo', file);
    fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok) throw new Error((j && j.pesan) || 'Gagal mengunggah foto.');
        if (hid) {
          hid.value = j.path;
          hid.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (img) { img.src = j.url; img.hidden = false; }
        if (del) del.hidden = false;
        if (lbl) lbl.textContent = 'Ganti';
      })
      .catch(function (err) {
        if (lbl) lbl.textContent = asli;
        alert((err && err.message) || 'Gagal mengunggah foto.');
      });
  }

  document.addEventListener('change', function (e) {
    var inp = e.target.closest && e.target.closest('input[data-foto-input]');
    if (!inp || !inp.files || !inp.files[0]) return;
    unggahFotoSel(inp.closest('[data-foto-sel]'), inp.files[0]);
    inp.value = '';
  });

  document.addEventListener('click', function (e) {
    var del = e.target.closest && e.target.closest('[data-foto-hapus]');
    if (!del) return;
    e.preventDefault();
    var sel = del.closest('[data-foto-sel]');
    if (!sel) return;
    var hid = sel.querySelector('[data-kol-foto]');
    var img = sel.querySelector('[data-foto-img]');
    var lbl = sel.querySelector('[data-foto-label]');
    if (hid) {
      hid.value = '';
      hid.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (img) { img.src = ''; img.hidden = true; }
    del.hidden = true;
    if (lbl) lbl.textContent = '📷 Pilih Foto';
  });

  /* Paste gambar langsung (Ctrl+V) pada baris di mode Isi seperti Excel + Foto atau Preview */
  document.addEventListener('paste', function (e) {
    var tr = e.target.closest && e.target.closest('tr[data-baris]');
    if (!tr) return;
    var sel = tr.querySelector('[data-foto-sel]');
    if (!sel) return;
    var items = (e.clipboardData || window.clipboardData || {}).items;
    if (!items) return;
    for (var i = 0; i < items.length; i++) {
      if (items[i].type && items[i].type.indexOf('image/') === 0) {
        var file = items[i].getAsFile();
        if (file) {
          e.preventDefault();
          unggahFotoSel(sel, file);
          break;
        }
      }
    }
  });
})();

/* ============================================================
   v37 — 2. PEMILIH KECAMATAN RESMI J&T EXPRESS (7.323 KECAMATAN)
   Wajib pilih dari daftar resmi agar customer tidak salah ketik / menyingkat wilayah.
   ============================================================ */
(function () {
  document.querySelectorAll('form[data-jnt-picker]').forEach(function (form) {
    var url = form.getAttribute('data-jnt-url');
    var cari = form.querySelector('[data-jnt-cari]');
    var hasil = form.querySelector('[data-jnt-hasil]');
    var badge = form.querySelector('[data-jnt-badge]');
    var label = form.querySelector('[data-jnt-label]');
    var wrap = form.querySelector('[data-jnt-cari-wrap]');
    var ubah = form.querySelector('[data-jnt-ubah]');
    var warn = form.querySelector('[data-jnt-warn]');
    var inKec = form.querySelector('[data-jnt-district]');
    var inKota = form.querySelector('[data-jnt-city]');
    var inProv = form.querySelector('[data-jnt-province]');
    var opsional = form.hasAttribute('data-jnt-opsional');
    if (!url || !cari || !hasil) return;

    var timer = null;
    function pilihItem(it) {
      if (inKec) inKec.value = it.district;
      if (inKota) inKota.value = it.city;
      if (inProv) inProv.value = it.province;
      form.setAttribute('data-jnt-valid', '1');
      if (label) label.textContent = it.label;
      if (badge) badge.hidden = false;
      if (wrap) wrap.hidden = true;
      if (warn) warn.hidden = true;
      hasil.hidden = true;
      hasil.innerHTML = '';
      cari.value = '';
    }

    function muat(q) {
      q = String(q || '').trim();
      if (q.length < 2) {
        hasil.hidden = true;
        hasil.innerHTML = '';
        return;
      }
      fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          hasil.innerHTML = '';
          var items = (j && j.items) || [];
          if (!items.length) {
            var k = document.createElement('div');
            k.className = 'jnt-kosong';
            k.textContent = 'Kecamatan "' + q + '" tidak ditemukan di daftar resmi ekspedisi. Coba ketik nama lengkap kecamatannya (jangan disingkat).';
            hasil.appendChild(k);
            hasil.hidden = false;
            return;
          }
          items.forEach(function (it) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'jnt-opsi';
            var st = document.createElement('b');
            st.textContent = it.district;
            var sm = document.createElement('small');
            sm.textContent = it.city + ' · ' + it.province;
            b.appendChild(st);
            b.appendChild(sm);
            b.addEventListener('click', function () { pilihItem(it); });
            hasil.appendChild(b);
          });
          hasil.hidden = false;
        })
        .catch(function () {});
    }

    cari.addEventListener('input', function () {
      if (!opsional) form.setAttribute('data-jnt-valid', '0');
      clearTimeout(timer);
      timer = setTimeout(function () { muat(cari.value); }, 180);
    });
    cari.addEventListener('focus', function () {
      if (cari.value.trim().length >= 2) muat(cari.value);
    });
    cari.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        var pertama = hasil.querySelector('.jnt-opsi');
        if (pertama) pertama.click();
      }
    });

    if (ubah) {
      ubah.addEventListener('click', function () {
        if (wrap) wrap.hidden = false;
        if (!opsional) form.setAttribute('data-jnt-valid', '0');
        cari.focus();
      });
    }

    form.addEventListener('submit', function (e) {
      if (opsional) return;
      if (form.getAttribute('data-jnt-valid') !== '1' || !inKec || !inKec.value.trim()) {
        e.preventDefault();
        e.stopImmediatePropagation();
        if (wrap) wrap.hidden = false;
        cari.focus();
        alert('Pilih salah satu Kecamatan dari daftar pilihan resmi yang muncul di bawah kotak pencarian ya (tidak bisa diketik bebas atau disingkat).');
      }
    }, true);
  });
})();

/* ============================================================
   v37 — 3. LIVE PREVIEW PENGATURAN SEO GOOGLE SEARCH
   ============================================================ */
(function () {
  var inTitle = document.querySelector('[data-seo-in-title]');
  var inDesc  = document.querySelector('[data-seo-in-desc]');
  var prTitle = document.querySelector('[data-seo-prev-title]');
  var prDesc  = document.querySelector('[data-seo-prev-desc]');
  if (!inTitle || !prTitle) return;
  function segarkanSeo() {
    prTitle.textContent = inTitle.value.trim() || inTitle.getAttribute('placeholder') || '';
    if (inDesc && prDesc) prDesc.textContent = inDesc.value.trim() || inDesc.getAttribute('placeholder') || '';
  }
  inTitle.addEventListener('input', segarkanSeo);
  if (inDesc) inDesc.addEventListener('input', segarkanSeo);
})();


/* ============================================================
   v37 — 4. KALKULATOR CEPAT HARGA JASTIP (PCS / PACK / ECER DARI BUKA PACK)
   Rumus:
     1. Harga Asli (Valas) × Kurs = Harga Rupiah
     2. Beban Berat = (Total Biaya Operasional ÷ Target Kg) × Berat Barang
     3. Modal Bersih (HPP) = Harga Rupiah + Beban Berat (dibagi isi pack bila mode ECER)
     4. Harga Jual = Modal Bersih + Fee Bersih yang Diinginkan
   ============================================================ */
/* ============================================================
   v39 — KALKULATOR CEPAT HARGA JASTIP (CLEAN LOOK 1 LAYAR HP & LAPTOP)
   Fitur:
     - Terikat per Buku Trip (bisa ganti Buku Trip langsung di Kalkulator)
     - Meteran Target Kiloan Bagasi (otomatis dihitung dari order aktif × berat barang)
     - Patokan Kurs/Cost/Kg terlipat otomatis, Rincian HPP dropdown, Catat Harga dropdown, Database dropdown
     - Perbandingan Harga Antar-Toko dengan penanda otomatis "🏷️ Termurah" & "Auto-Switch 1 Harga" saat klik "🔥 Ada yang Order"
   ============================================================ */
(function () {
  var modal = document.querySelector('[data-kalk-modal]');
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-kalk-buka]')) {
      e.preventDefault();
      if (modal) {
        modal.hidden = false;
        var inp = modal.querySelector('[data-kalk-valas]');
        if (inp) setTimeout(function () { inp.focus(); inp.select(); }, 50);
      }
      return;
    }
    if (modal && !modal.hidden && (e.target === modal || (e.target.closest && e.target.closest('[data-kalk-tutup]')))) {
      e.preventDefault();
      modal.hidden = true;
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal && !modal.hidden) modal.hidden = true;
  });

  function angkaBersih(v) {
    v = String(v == null ? '' : v).trim();
    if (!v) return 0;
    var m = v.toLowerCase().match(/^(\d+(?:[.,]\d+)?)\s*(k|rb|ribu|jt|juta)$/);
    if (m) {
      var n0 = parseFloat(m[1].replace(',', '.')) || 0;
      return Math.round(n0 * (m[2] === 'jt' || m[2] === 'juta' ? 1000000 : 1000));
    }
    var s = v.replace(/[^0-9.,]/g, '');
    if (/\.\d{3}(?:\.\d{3})*$/.test(s)) s = s.replace(/\./g, '').replace(',', '.');
    else s = s.replace(',', '.');
    return parseFloat(s) || 0;
  }
  function rpFmt(n) { return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID'); }
  function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function segarkanDatalistSaran(saranList) {
    var dl = document.getElementById('saran-barang-kalk');
    if (!dl || !Array.isArray(saranList)) return;
    var h = '';
    saranList.forEach(function (sk) {
      var hrg = Math.round(Number(sk.sell_price || 0));
      var lbl = rpFmt(hrg) + (sk.detail ? ' · ' + sk.detail : '');
      h += '<option value="' + escHtml(sk.item_name) + '" data-harga="' + hrg + '" label="' + escHtml(lbl) + '"></option>';
    });
    dl.innerHTML = h;
  }

  function cariHargaSaran(namaBarang) {
    var dl = document.getElementById('saran-barang-kalk');
    if (!dl || !namaBarang) return 0;
    var target = String(namaBarang).trim().toLowerCase();
    if (!target) return 0;
    var opts = dl.querySelectorAll('option');
    for (var i = 0; i < opts.length; i++) {
      if (String(opts[i].value || '').trim().toLowerCase() === target) {
        return parseInt(opts[i].getAttribute('data-harga') || '0', 10) || 0;
      }
    }
    return 0;
  }

  function cobaIsiHargaOtomatis(inputEl) {
    if (!inputEl || inputEl.getAttribute('list') !== 'saran-barang-kalk') return;
    var hrg = cariHargaSaran(inputEl.value);
    if (hrg <= 0) return;
    var tr = inputEl.closest('tr');
    var form = inputEl.closest('form');
    var inpHarga = null;
    if (tr) {
      inpHarga = tr.querySelector('input[name="g_harga[]"], input.edit-cepat[data-kolom="harga"]');
    }
    if (!inpHarga && form) {
      inpHarga = form.querySelector('input[name="unit_price"]');
    }
    if (inpHarga) {
      var nilaiSekarang = angkaBersih(inpHarga.value);
      if (nilaiSekarang <= 0) {
        inpHarga.value = inpHarga.classList.contains('rupiah') ? hrg.toLocaleString('id-ID') : String(hrg);
        inpHarga.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }
  }

  document.addEventListener('change', function (e) {
    if (e.target && e.target.getAttribute && e.target.getAttribute('list') === 'saran-barang-kalk') {
      cobaIsiHargaOtomatis(e.target);
    }
  });
  document.addEventListener('input', function (e) {
    if (e.target && e.target.getAttribute && e.target.getAttribute('list') === 'saran-barang-kalk') {
      cobaIsiHargaOtomatis(e.target);
    }
  });

  var semuaRoot = Array.prototype.slice.call(document.querySelectorAll('[data-kalk-root]'));
  var dbItemsGlobal = [];
  var historiRefGlobal = {};
  if (semuaRoot.length > 0) {
    try {
      dbItemsGlobal = JSON.parse(semuaRoot[0].getAttribute('data-items-awal') || '[]') || [];
    } catch (e) { dbItemsGlobal = []; }
    try {
      historiRefGlobal = JSON.parse(semuaRoot[0].getAttribute('data-histori-ref') || '{}') || {};
    } catch (e) { historiRefGlobal = {}; }
  }

  semuaRoot.forEach(function (root) {
    var mode = 'pcs';
    var selTrip    = root.querySelector('[data-kalk-pilih-trip]');
    var elKurs     = root.querySelector('[data-kalk-kurs]');
    var elCost     = root.querySelector('[data-kalk-cost]');
    var elKg       = root.querySelector('[data-kalk-target-kg]');
    var elValas    = root.querySelector('[data-kalk-valas]');
    var elBerat    = root.querySelector('[data-kalk-berat]');
    var elSatB     = root.querySelector('[data-kalk-satuan-berat]');
    var elFee      = root.querySelector('[data-kalk-fee]');
    var elIsi      = root.querySelector('[data-kalk-isi-pack]');
    var elNama     = root.querySelector('[data-kalk-nama-barang]');
    var elDetail   = root.querySelector('[data-kalk-detail-barang]');
    var elAdaOrd   = root.querySelector('[data-kalk-ada-order]');
    var elCariDb   = root.querySelector('[data-kalk-cari-db]');
    var ecerWrap   = root.querySelector('[data-kalk-ecer-wrap]');
    var badgeBeban = root.querySelector('[data-kalk-beban-badge]');
    var patokanBox = root.querySelector('[data-kalk-patokan-box]');
    var rincianBox = root.querySelector('[data-kalk-rincian-box]');
    var catatBox   = root.querySelector('[data-kalk-catat-box]');
    var dbBox      = root.querySelector('[data-kalk-db-box]');
    var timerSimpan = null;
    var hasilSekarang = 0, hasilBulatSekarang = 0;
    var stateTerakhir = { valas: 0, kurs: 0, beratGr: 0, bebanUnit: 0, hppUnit: 0, feeUnit: 0, isiPack: 1 };

    function updateBagasiBar(terpakaiKg, targetKg) {
      var tKg = Math.max(0, parseFloat(targetKg) || 0);
      var pKg = Math.max(0, parseFloat(terpakaiKg) || 0);
      var pct = tKg > 0 ? Math.min(100, Math.round(pKg * 100 / tKg)) : 0;
      var infoEl = root.querySelector('[data-kalk-bagasi-info]');
      var fillEl = root.querySelector('[data-kalk-bagasi-fill]');
      if (infoEl) infoEl.textContent = pKg.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' / ' + tKg.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' kg (' + pct + '%)';
      if (fillEl) {
        fillEl.style.width = pct + '%';
        fillEl.className = 'kalk-bagasi-fill' + (pct >= 100 ? ' penuh' : (pct >= 80 ? ' hampir' : ''));
      }
    }

    function simpanPatokanServer(segera) {
      clearTimeout(timerSimpan);
      timerSimpan = setTimeout(function () {
        var url = root.getAttribute('data-simpan-url');
        if (!url) return;
        var fd = new FormData();
        fd.append('_csrf', root.getAttribute('data-csrf') || '');
        fd.append('trip_id', root.getAttribute('data-trip-id') || '0');
        fd.append('kurs', angkaBersih(elKurs.value));
        fd.append('cost_trip', angkaBersih(elCost.value));
        fd.append('target_kg', Math.max(0, parseFloat(elKg.value) || 0));
        fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
      }, segera ? 10 : 500);
    }

    function hitung() {
      var ccy = root.getAttribute('data-ccy') || 'JPY';
      var kurs = angkaBersih(elKurs.value);
      var costTrip = angkaBersih(elCost.value);
      var targetKg = Math.max(0, parseFloat(elKg.value) || 0);
      var bebanPerKg = targetKg > 0 ? (costTrip / targetKg) : 0;
      var bebanPerGr = bebanPerKg / 1000;

      if (badgeBeban) {
        if (kurs > 0) {
          var kStr = kurs < 10 ? kurs.toLocaleString('id-ID', { maximumFractionDigits: 2 }) : Math.round(kurs).toLocaleString('id-ID');
          badgeBeban.innerHTML = '1 <b>' + escHtml(ccy) + '</b> = Rp ' + kStr + ' · Berat <b>' + rpFmt(bebanPerGr) + '/gr</b>';
        } else {
          badgeBeban.innerHTML = '<span style="color:#B45309">⚠️ Isi Kurs &amp; Target Kg awal trip di bawah</span>';
        }
      }
      updateBagasiBar(root.getAttribute('data-terpakai-kg') || 0, targetKg);

      var valas = angkaBersih(elValas.value);
      var rupiahUtuh = valas * kurs;
      root.querySelector('[data-kalk-rupiah-dasar]').textContent = '= ' + rpFmt(rupiahUtuh);

      var beratInput = Math.max(0, parseFloat(elBerat.value) || 0);
      var satBerat = elSatB ? elSatB.value : 'gr';
      var beratKg = satBerat === 'kg' ? beratInput : (beratInput / 1000);
      var beratGr = satBerat === 'kg' ? (beratInput * 1000) : beratInput;
      var bebanBeratUtuh = beratKg * bebanPerKg;
      root.querySelector('[data-kalk-beban-rp]').textContent = 'Beban ' + rpFmt(bebanBeratUtuh);

      var feeInput = angkaBersih(elFee.value);
      var isiPack = mode === 'ecer' ? Math.max(1, parseInt(elIsi.value, 10) || 1) : 1;

      var modalPerUnit = mode === 'ecer' ? (rupiahUtuh / isiPack) : rupiahUtuh;
      var beratPerUnit = mode === 'ecer' ? (bebanBeratUtuh / isiPack) : bebanBeratUtuh;
      var hppPerUnit   = modalPerUnit + beratPerUnit;
      var hargaJual    = Math.round(hppPerUnit + feeInput);
      var bulat        = hargaJual > 0 ? Math.ceil(hargaJual / 1000) * 1000 : 0;

      var hppMini = root.querySelector('[data-kalk-r-hpp-mini]');
      if (hppMini) hppMini.textContent = rpFmt(hppPerUnit);

      var lblUnit = mode === 'ecer' ? ('per 1 ecer (1/' + isiPack + ' pack)') : (mode === 'pack' ? 'per 1 pack utuh' : 'per 1 pcs');
      root.querySelector('[data-kalk-r-unit]').textContent = lblUnit;
      root.querySelector('[data-kalk-r-modal]').textContent = rpFmt(modalPerUnit);
      root.querySelector('[data-kalk-r-berat-info]').textContent = (mode === 'ecer' ? Math.round(beratGr / isiPack) + ' gr/ecer' : Math.round(beratGr) + ' gr');
      root.querySelector('[data-kalk-r-berat]').textContent = rpFmt(beratPerUnit);
      root.querySelector('[data-kalk-r-hpp]').textContent = rpFmt(hppPerUnit);
      root.querySelector('[data-kalk-r-fee]').textContent = rpFmt(feeInput);

      var packBaris = root.querySelector('[data-kalk-r-pack-baris]');
      if (packBaris) {
        packBaris.hidden = mode !== 'ecer';
        if (mode === 'ecer') {
          root.querySelector('[data-kalk-r-pack-isi]').textContent = isiPack;
          var hppPack = rupiahUtuh + bebanBeratUtuh;
          var jualPack = hargaJual * isiPack;
          var untungPack = feeInput * isiPack;
          root.querySelector('[data-kalk-r-pack-total]').textContent = 'HPP ' + rpFmt(hppPack) + ' · Jual ' + rpFmt(jualPack) + ' (Fee ' + rpFmt(untungPack) + ')';
        }
      }

      root.querySelector('[data-kalk-total-label]').textContent =
        mode === 'ecer' ? ('HARGA JUAL (PER 1 ECER — DARI PACK ISI ' + isiPack + ')')
        : (mode === 'pack' ? 'HARGA JUAL KE CUSTOMER (PER 1 PACK UTUH)' : 'HARGA JUAL KE CUSTOMER (PER 1 PCS)');
      root.querySelector('[data-kalk-hasil-akhir]').textContent = rpFmt(hargaJual);

      var bulatWrap = root.querySelector('[data-kalk-bulat-wrap]');
      if (bulatWrap) {
        bulatWrap.hidden = !(hargaJual > 0 && bulat !== hargaJual);
        root.querySelector('[data-kalk-hasil-bulat]').textContent = rpFmt(bulat);
      }

      hasilSekarang = hargaJual;
      hasilBulatSekarang = bulat || hargaJual;
      stateTerakhir = {
        valas: valas, kurs: kurs, beratGr: mode === 'ecer' ? Math.round(beratGr / isiPack) : Math.round(beratGr),
        bebanUnit: Math.round(beratPerUnit), hppUnit: Math.round(hppPerUnit), feeUnit: Math.round(feeInput), isiPack: isiPack
      };
      perbaruiInfoHistori();
    }

    function perbaruiInfoHistori() {
      var boxLalu = root.querySelector('[data-kalk-info-lalu]');
      if (!boxLalu || !elNama) return;
      var k = String(elNama.value || '').trim().toLowerCase();
      if (!k) { boxLalu.hidden = true; return; }
      var ref = historiRefGlobal[k] || null;
      if (!ref) {
        for (var i = 0; i < dbItemsGlobal.length; i++) {
          if (String(dbItemsGlobal[i].item_name || '').trim().toLowerCase() === k) {
            ref = {
              nama: dbItemsGlobal[i].item_name,
              harga_lalu: Number(dbItemsGlobal[i].sell_price || 0),
              valas_lalu: Number(dbItemsGlobal[i].valas_price || 0),
              ccy: dbItemsGlobal[i].ccy || '',
              trip: 'Catatan Trip Ini'
            };
            break;
          }
        }
      }
      if (!ref || !ref.harga_lalu) { boxLalu.hidden = true; return; }
      var selisih = hasilSekarang > 0 ? (hasilSekarang - ref.harga_lalu) : 0;
      var ketSelisih = '';
      if (hasilSekarang > 0 && Math.abs(selisih) >= 500) {
        ketSelisih = selisih > 0
          ? ' · <b style="color:#FDE68A">📈 Naik +' + rpFmt(selisih) + ' dari sebelumnya</b>'
          : ' · <b style="color:#6EE7B7">📉 Turun ' + rpFmt(Math.abs(selisih)) + ' dari sebelumnya</b>';
      }
      boxLalu.innerHTML = '💡 Referensi <b>' + escHtml(ref.trip || 'Trip Lalu') + '</b>: Dulu dijual <b>' + rpFmt(ref.harga_lalu) + '</b>'
        + (ref.valas_lalu > 0 ? ' (Modal asli ' + Number(ref.valas_lalu).toLocaleString('id-ID') + ' ' + escHtml(ref.ccy || '') + ')' : '')
        + ketSelisih;
      boxLalu.hidden = false;
    }

    function renderDbList() {
      var wadah = root.querySelector('[data-kalk-db-list]');
      var cntEl = root.querySelector('[data-kalk-db-count]');
      var dlNama = root.querySelector('[data-kalk-datalist-nama]');
      if (cntEl) cntEl.textContent = String(dbItemsGlobal.length);

      // Isi datalist nama barang unik agar saat perbandingan toko tinggal pilih nama barang yang sama
      if (dlNama) {
        var unikMap = {};
        var dlHtml = '';
        dbItemsGlobal.forEach(function (it) {
          var k = String(it.item_name || '').trim().toUpperCase();
          if (k && !unikMap[k]) {
            unikMap[k] = true;
            dlHtml += '<option value="' + escHtml(it.item_name) + '"></option>';
          }
        });
        dlNama.innerHTML = dlHtml;
      }

      if (!wadah) return;

      // Cari harga HPP/valas termurah untuk barang yang dicatat di lebih dari 1 toko
      var grupCount = {}, minHppMap = {};
      dbItemsGlobal.forEach(function (it) {
        var k = String(it.item_name || '').trim().toLowerCase();
        if (!k) return;
        grupCount[k] = (grupCount[k] || 0) + 1;
        var hpp = Number(it.hpp_unit || it.sell_price || 0);
        if (hpp > 0 && (minHppMap[k] === undefined || hpp < minHppMap[k])) {
          minHppMap[k] = hpp;
        }
      });

      var q = elCariDb ? String(elCariDb.value || '').trim().toLowerCase() : '';
      var tersaring = dbItemsGlobal.filter(function (it) {
        if (!q) return true;
        return String(it.item_name || '').toLowerCase().indexOf(q) >= 0 || String(it.detail || '').toLowerCase().indexOf(q) >= 0;
      });
      if (!tersaring.length) {
        wadah.innerHTML = '<div class="muted kecil" style="padding:10px;text-align:center;background:#F8FAFC;border-radius:10px;border:1px dashed var(--garis)">'
          + (q ? 'Tidak ada barang/toko yang cocok.' : 'Belum ada catatan harga di Buku Trip ini. Klik <b>💾 Catat Harga ▾</b> di atas untuk menyimpan.')
          + '</div>';
        return;
      }
      var html = '';
      tersaring.forEach(function (it) {
        var ada = Number(it.ada_order || 0) === 1;
        var k = String(it.item_name || '').trim().toLowerCase();
        var hpp = Number(it.hpp_unit || it.sell_price || 0);
        var isTermurah = (grupCount[k] > 1) && (Math.abs(hpp - (minHppMap[k] || 0)) < 1);
        var unitLbl = it.mode_unit === 'ecer' ? ('ECER 1/' + (it.isi_pack || 1)) : String(it.mode_unit || 'pcs').toUpperCase();
        html += '<div class="kalk-riwayat-item">'
          + '<div style="flex:1;min-width:150px">'
          + '<div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap">'
          + '<b style="color:var(--navy);font-size:.84rem">' + escHtml(it.item_name) + '</b>'
          + '<span class="badge b-biru" style="font-size:.64rem;padding:1px 6px">' + escHtml(unitLbl) + '</span>'
          + (isTermurah ? '<span class="badge b-hijau" style="font-size:.64rem;padding:1px 6px">🏷️ Termurah</span>' : '')
          + (it.detail ? '<span style="font-size:.73rem;color:var(--peri-700);font-weight:700">📍 ' + escHtml(it.detail) + '</span>' : '')
          + '</div>'
          + '<div class="muted" style="font-size:.7rem;margin-top:2px">Asli ' + Number(it.valas_price || 0).toLocaleString('id-ID') + ' ' + escHtml(it.ccy || '')
          + ' · ' + Math.round(Number(it.weight_gr || 0)) + 'g · HPP ' + rpFmt(it.hpp_unit) + ' · Fee ' + rpFmt(it.fee_unit) + '</div>'
          + '</div>'
          + '<div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap">'
          + '<b style="font-size:.9rem;color:var(--peri-700);margin-right:2px">' + rpFmt(it.sell_price) + '</b>'
          + '<button type="button" class="btn sm ' + (ada ? 'karang' : 'ghost') + '" style="padding:3px 8px;min-height:28px;font-size:.72rem" data-kalk-toggle-id="' + Number(it.id) + '" title="Klik untuk mengaktifkan harga toko ini sebagai saran di Tulis Cepat & Order">'
          + (ada ? '🔥 Ada Order' : '👀 Cek Toko')
          + '</button>'
          + '<button type="button" class="btn ghost sm" style="padding:3px 7px;min-height:28px;font-size:.72rem" data-copy="' + Math.round(Number(it.sell_price || 0)) + '">Salin</button>'
          + '<button type="button" class="btn ghost sm" style="padding:3px 7px;min-height:28px;font-size:.72rem" data-kalk-hapus-id="' + Number(it.id) + '" title="Hapus">🗑️</button>'
          + '</div>'
          + '</div>';
      });
      wadah.innerHTML = html;
    }

    function terapkanDataTripBaru(j) {
      root.setAttribute('data-trip-id', String(j.trip_id || 0));
      root.setAttribute('data-ccy', String(j.ccy || 'JPY'));
      root.setAttribute('data-terpakai-kg', String(j.terpakai_kg || 0));
      if (selTrip) selTrip.value = String(j.trip_id || 0);
      root.querySelectorAll('[data-kalk-ccy-teks],[data-kalk-ccy-lbl],[data-kalk-ccy-input]').forEach(function (el) {
        el.textContent = j.ccy || 'JPY';
      });
      var nmTrip = root.querySelector('[data-kalk-nama-trip]');
      if (nmTrip) nmTrip.textContent = j.trip_nama || 'Trip Aktif';
      document.querySelectorAll('[data-kalk-badge-trip]').forEach(function (b) { b.textContent = j.trip_nama || 'Trip Aktif'; });
      var kVal = Number(j.kurs || 0);
      var cVal = Number(j.cost_trip || 0);
      var kgVal = Number(j.target_kg || 0);
      if (elKurs) elKurs.value = kVal > 0 ? (kVal < 10 ? String(kVal) : Math.round(kVal).toLocaleString('id-ID')) : '';
      if (elCost) elCost.value = cVal > 0 ? Math.round(cVal).toLocaleString('id-ID') : '';
      if (elKg) elKg.value = kgVal > 0 ? String(kgVal) : '';
      if (patokanBox) patokanBox.hidden = (kVal > 0 && kgVal > 0);
      var pcsEl = root.querySelector('[data-kalk-pcs-info]');
      if (pcsEl) pcsEl.textContent = Number(j.total_pcs_order || 0) > 0 ? (' · ' + Number(j.total_pcs_order) + ' pcs') : '';
      var nyataWrap = root.querySelector('[data-kalk-nyata-wrap]');
      if (nyataWrap) {
        var bn = Math.round(Number(j.biaya_nyata || 0));
        nyataWrap.innerHTML = bn > 0
          ? '<button type="button" class="kalk-chip-mini" data-kalk-pakai-nyata="' + bn + '">Pakai pengeluaran nyata Buku Trip (' + rpFmt(bn) + ')</button>'
          : '<span class="muted" style="font-size:.66rem">Belum ada pengeluaran tercatat di Buku Trip ini</span>';
      }
      if (Array.isArray(j.items)) dbItemsGlobal = j.items;
      if (j.histori_ref) historiRefGlobal = j.histori_ref;
      if (Array.isArray(j.saran)) segarkanDatalistSaran(j.saran);
      hitung();
      renderDbList();
    }

    root._renderDbList = renderDbList;
    root._terapkanDataTripBaru = terapkanDataTripBaru;

    // Ganti Buku Trip langsung dari dropdown di dalam Kalkulator
    if (selTrip) {
      selTrip.addEventListener('change', function () {
        var urlGanti = root.getAttribute('data-ganti-trip-url');
        if (!urlGanti) return;
        var fd = new FormData();
        fd.append('_csrf', root.getAttribute('data-csrf') || '');
        fd.append('trip_id', selTrip.value);
        fetch(urlGanti, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j.ok) return;
            semuaRoot.forEach(function (r2) {
              if (r2._terapkanDataTripBaru) r2._terapkanDataTripBaru(j);
            });
            // Sinkronkan juga dropdown .buku-trip di halaman bila ada
            document.querySelectorAll('.buku-trip select[name="id"]').forEach(function (s) { s.value = String(j.trip_id); });
          });
      });
    }

    if (elCariDb) elCariDb.addEventListener('input', renderDbList);

    root.addEventListener('input', function (e) {
      if (e.target === elKurs || e.target === elCost || e.target === elKg) simpanPatokanServer();
      if (e.target !== elCariDb && e.target !== selTrip) hitung();
    });
    root.addEventListener('change', function (e) {
      if (e.target !== elAdaOrd && e.target !== elCariDb && e.target !== selTrip) hitung();
    });

    root.addEventListener('click', function (e) {
      if (e.target.closest('[data-kalk-toggle-patokan]')) {
        if (patokanBox) patokanBox.hidden = !patokanBox.hidden;
        return;
      }
      if (e.target.closest('[data-kalk-tutup-patokan]')) {
        simpanPatokanServer(true);
        if (patokanBox) patokanBox.hidden = true;
        return;
      }
      if (e.target.closest('[data-kalk-toggle-rincian]')) {
        if (rincianBox) rincianBox.hidden = !rincianBox.hidden;
        return;
      }
      if (e.target.closest('[data-kalk-toggle-catat]')) {
        if (catatBox) {
          catatBox.hidden = !catatBox.hidden;
          if (!catatBox.hidden && elNama) setTimeout(function () { elNama.focus(); }, 40);
        }
        return;
      }
      if (e.target.closest('[data-kalk-toggle-db]')) {
        if (dbBox) {
          dbBox.hidden = !dbBox.hidden;
          var panah = root.querySelector('[data-kalk-db-panah]');
          if (panah) panah.textContent = dbBox.hidden ? '▾' : '▴';
        }
        return;
      }

      var mb = e.target.closest('[data-kalk-mode]');
      if (mb) {
        mode = mb.getAttribute('data-kalk-mode');
        root.querySelectorAll('[data-kalk-mode]').forEach(function (b) { b.classList.toggle('on', b === mb); });
        if (ecerWrap) ecerWrap.hidden = mode !== 'ecer';
        var ccyNow = root.getAttribute('data-ccy') || 'JPY';
        root.querySelector('[data-kalk-lbl-modal]').innerHTML =
          (mode === 'pcs' ? 'Harga Asli (' : 'Harga Pack (') + '<span data-kalk-ccy-input>' + escHtml(ccyNow) + '</span>)';
        root.querySelector('[data-kalk-lbl-berat]').textContent =
          mode === 'pcs' ? 'Berat (Gram)' : 'Berat Pack (gr)';
        root.querySelector('[data-kalk-lbl-fee]').textContent =
          mode === 'ecer' ? 'Fee / Ecer (Rp)' : 'Fee Bersih (Rp)';
        hitung();
        return;
      }
      var si = e.target.closest('[data-kalk-set-isi]');
      if (si && elIsi) { elIsi.value = si.getAttribute('data-kalk-set-isi'); hitung(); return; }
      var sg = e.target.closest('[data-kalk-set-gram]');
      if (sg && elBerat) {
        if (elSatB) elSatB.value = 'gr';
        elBerat.value = sg.getAttribute('data-kalk-set-gram');
        hitung();
        return;
      }
      var sf = e.target.closest('[data-kalk-set-fee]');
      if (sf && elFee) {
        elFee.value = Number(sf.getAttribute('data-kalk-set-fee')).toLocaleString('id-ID');
        hitung();
        return;
      }
      var pn = e.target.closest('[data-kalk-pakai-nyata]');
      if (pn && elCost) {
        elCost.value = Number(pn.getAttribute('data-kalk-pakai-nyata')).toLocaleString('id-ID');
        simpanPatokanServer();
        hitung();
        return;
      }
      if (e.target.closest('[data-kalk-reset]')) {
        elValas.value = ''; elBerat.value = ''; elFee.value = '';
        if (elNama) elNama.value = '';
        if (elDetail) elDetail.value = '';
        hitung();
        elValas.focus();
        return;
      }
      var salin = e.target.closest('[data-kalk-salin]');
      if (salin) {
        var angka = String(hasilSekarang || 0);
        if (navigator.clipboard) navigator.clipboard.writeText(angka);
        salin.textContent = '✓ ' + rpFmt(hasilSekarang);
        setTimeout(function () { salin.textContent = '📋 Salin Harga'; }, 1400);
        return;
      }
      var salinSpill = e.target.closest('[data-kalk-salin-spill]');
      if (salinSpill) {
        var nmSpill = (elNama && elNama.value.trim()) ? elNama.value.trim() : 'Barang Jastip';
        var satSpill = mode === 'ecer' ? 'ecer' : (mode === 'pack' ? 'pack' : 'pcs');
        var hrgPakai = hasilBulatSekarang > 0 ? hasilBulatSekarang : hasilSekarang;
        var teksSpill = '✨ ' + nmSpill + ' — ' + rpFmt(hrgPakai) + '/' + satSpill;
        if (navigator.clipboard) navigator.clipboard.writeText(teksSpill);
        salinSpill.textContent = '✓ Spill Disalin';
        setTimeout(function () { salinSpill.textContent = '📢 Salin Spill'; }, 1500);
        return;
      }
      var salinB = e.target.closest('[data-kalk-salin-bulat]');
      if (salinB) {
        var angkaB = String(hasilBulatSekarang || 0);
        if (navigator.clipboard) navigator.clipboard.writeText(angkaB);
        salinB.textContent = '✓';
        setTimeout(function () { salinB.textContent = 'Salin'; }, 1400);
        return;
      }

      var btnCatat = e.target.closest('[data-kalk-catat-db]');
      if (btnCatat) {
        var namaBrg = elNama ? elNama.value.trim() : '';
        if (!namaBrg) {
          alert('Isi Nama Barang terlebih dahulu (mis. KitKat Matcha).');
          if (elNama) elNama.focus();
          return;
        }
        if (hasilSekarang <= 0) {
          alert('Harga jual masih Rp 0. Isi harga barang asli atau fee terlebih dahulu.');
          elValas.focus();
          return;
        }
        var urlCatat = root.getAttribute('data-catat-url');
        if (!urlCatat) return;
        btnCatat.disabled = true;
        var teksAsli = btnCatat.textContent;
        btnCatat.textContent = 'Menyimpan…';
        var fd = new FormData();
        fd.append('_csrf', root.getAttribute('data-csrf') || '');
        fd.append('trip_id', root.getAttribute('data-trip-id') || '0');
        fd.append('item_name', namaBrg);
        fd.append('detail', elDetail ? elDetail.value.trim() : '');
        fd.append('mode_unit', mode);
        fd.append('isi_pack', String(stateTerakhir.isiPack));
        fd.append('valas_price', String(stateTerakhir.valas));
        fd.append('ccy', root.getAttribute('data-ccy') || 'JPY');
        fd.append('kurs', String(stateTerakhir.kurs));
        fd.append('weight_gr', String(stateTerakhir.beratGr));
        fd.append('beban_berat', String(stateTerakhir.bebanUnit));
        fd.append('hpp_unit', String(stateTerakhir.hppUnit));
        fd.append('fee_unit', String(stateTerakhir.feeUnit));
        fd.append('sell_price', String(hasilSekarang));
        fd.append('ada_order', elAdaOrd && elAdaOrd.checked ? '1' : '0');

        fetch(urlCatat, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            btnCatat.disabled = false;
            if (!j.ok) {
              btnCatat.textContent = teksAsli;
              alert(j.pesan || 'Gagal menyimpan.');
              return;
            }
            btnCatat.textContent = '✓ Tersimpan!';
            setTimeout(function () {
              btnCatat.textContent = teksAsli;
              if (catatBox) catatBox.hidden = true;
            }, 900);
            if (Array.isArray(j.items)) dbItemsGlobal = j.items;
            if (Array.isArray(j.saran)) segarkanDatalistSaran(j.saran);
            if (j.terpakai_kg !== undefined) root.setAttribute('data-terpakai-kg', String(j.terpakai_kg));
            if (elDetail) elDetail.value = '';
            semuaRoot.forEach(function (r2) { if (r2._renderDbList) r2._renderDbList(); });
            hitung();
          })
          .catch(function () {
            btnCatat.disabled = false;
            btnCatat.textContent = teksAsli;
          });
        return;
      }

      var btnToggle = e.target.closest('[data-kalk-toggle-id]');
      if (btnToggle) {
        var idT = btnToggle.getAttribute('data-kalk-toggle-id');
        var urlSaklar = root.getAttribute('data-saklar-url');
        if (!urlSaklar || !idT) return;
        btnToggle.disabled = true;
        var fdT = new FormData();
        fdT.append('_csrf', root.getAttribute('data-csrf') || '');
        fdT.append('id', idT);
        fetch(urlSaklar, { method: 'POST', body: fdT, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            btnToggle.disabled = false;
            if (j.ok) {
              if (Array.isArray(j.items)) dbItemsGlobal = j.items;
              if (Array.isArray(j.saran)) segarkanDatalistSaran(j.saran);
              semuaRoot.forEach(function (r2) { if (r2._renderDbList) r2._renderDbList(); });
            }
          })
          .catch(function () { btnToggle.disabled = false; });
        return;
      }

      var btnHapus = e.target.closest('[data-kalk-hapus-id]');
      if (btnHapus) {
        var idH = btnHapus.getAttribute('data-kalk-hapus-id');
        var urlHapus = root.getAttribute('data-hapus-url');
        if (!urlHapus || !idH) return;
        var fdH = new FormData();
        fdH.append('_csrf', root.getAttribute('data-csrf') || '');
        fdH.append('id', idH);
        fetch(urlHapus, { method: 'POST', body: fdH, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (j.ok) {
              if (Array.isArray(j.items)) dbItemsGlobal = j.items;
              if (Array.isArray(j.saran)) segarkanDatalistSaran(j.saran);
              semuaRoot.forEach(function (r2) { if (r2._renderDbList) r2._renderDbList(); });
            }
          });
      }
    });

    root._muatDariDb = function (d) {
      if (d.mode && ['pcs', 'pack', 'ecer'].indexOf(d.mode) >= 0) {
        var btnM = root.querySelector('[data-kalk-mode="' + d.mode + '"]');
        if (btnM) btnM.click();
      }
      if (d.isi && elIsi) elIsi.value = String(d.isi);
      if (elValas) elValas.value = Number(d.valas || 0) > 0 ? String(d.valas) : '';
      if (elBerat) elBerat.value = Number(d.berat || 0) > 0 ? String(d.berat) : '';
      if (elFee) elFee.value = Number(d.fee || 0) > 0 ? Math.round(Number(d.fee)).toLocaleString('id-ID') : '';
      if (elNama) elNama.value = d.nama || '';
      if (elDetail) elDetail.value = d.detail || '';
      if (catatBox) catatBox.hidden = false;
      hitung();
    };

    hitung();
    renderDbList();
  });

  // Klik "🧮 Hitung Ulang" dari halaman Database Harga Barang
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-kalk-muat-item]');
    if (!b) return;
    e.preventDefault();
    var d = {
      nama: b.getAttribute('data-nama') || '',
      detail: b.getAttribute('data-detail') || '',
      valas: parseFloat(b.getAttribute('data-valas') || '0') || 0,
      berat: parseFloat(b.getAttribute('data-berat') || '0') || 0,
      fee: parseFloat(b.getAttribute('data-fee') || '0') || 0,
      mode: b.getAttribute('data-mode') || 'pcs',
      isi: parseInt(b.getAttribute('data-isi') || '1', 10) || 1
    };
    if (modal) modal.hidden = false;
    semuaRoot.forEach(function (r) { if (r._muatDariDb) r._muatDariDb(d); });
  });
})();
