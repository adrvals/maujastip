<?php
$tab = in_array($f['metode'], ['lainnya', 'ojek', 'ambil'], true) ? $f['metode'] : 'semua';
$rt = $ringTahap ?? ['disiapkan' => 0, 'ready' => 0, 'dikirim' => (int)($ring['sudah'] ?? 0)];
?>
<div class="page-head"><h1>Pengiriman</h1>
  <a class="badge b-kuning" href="<?= e(url('kirim', ['status' => 'disiapkan', 'metode' => $f['metode']])) ?>" style="text-decoration:none">📦 Sedang Disiapkan <?= (int)($rt['disiapkan'] ?? 0) ?></a>
  <a class="badge b-biru" href="<?= e(url('kirim', ['status' => 'ready', 'metode' => $f['metode']])) ?>" style="text-decoration:none">🏷️ Paket Ready <?= (int)($rt['ready'] ?? 0) ?></a>
  <a class="badge b-hijau" href="<?= e(url('kirim', ['status' => 'sudah', 'metode' => $f['metode']])) ?>" style="text-decoration:none">🚚 Sudah Dikirim <?= (int)($ring['sudah'] ?? 0) ?></a>
  <a class="btn sm primary" href="<?= e(url('kirim/mode')) ?>">📷 Scan QR Gudang</a>
  <a class="btn ghost sm" href="<?= e(url('kirim/csv', ['period_id' => $f['period_id']])) ?>"><?= Icon::svg('download', 15) ?> Unduh Excel (CSV)</a>
</div>
<?php View::partial('kirim/_tab', ['tab' => $tab]); ?>
<?php if ($kurangP = Jnt::pengirimKurang()): ?><div class="alert alert-error" style="margin-bottom:12px">⚠️ <b>Data Pengirim untuk file J&amp;T belum lengkap</b> (<?= e(implode(', ', $kurangP)) ?>). <a href="<?= e(url('shipping', ['method' => 'jnt'])) ?>">Lengkapi di tab J&amp;T →</a></div><?php endif; ?>

<?php if ($f['metode'] === 'lainnya' && ($saran = KirimRepo::saranLainnya())): $adaSaran = array_filter($saran, fn($x) => $x['saran'] !== null); ?>
<div class="card rapikan-lainnya">
  <div class="hd"><h3>🧹 Rapikan "Lainnya"</h3><span class="muted kecil">Sekarang sudah ada pilihan <b>Ojek instan</b> &amp; <b>Ambil sendiri</b>. Catatan lama dibaca otomatis — tinggal ketuk untuk mengubah.</span></div>
  <div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Customer</th><th>Invoice</th><th>Catatan "Lainnya"</th><th>Ubah jadi</th></tr></thead>
    <tbody>
    <?php foreach ($saran as $sr): ?>
      <tr><td><?= e($sr['invoice_name']) ?></td>
        <td class="mono nowrap"><a href="<?= e(url('invoices/view', ['id' => (int)$sr['id']])) ?>"><?= e($sr['number']) ?></a><?php if (!empty($sr['shipped_at'])): ?> <span class="badge b-hijau">sudah dikirim</span><?php endif; ?></td>
        <td><?= e((string)$sr['ship_note'] ?: '—') ?></td>
        <td><form method="post" action="<?= e(url('kirim/rapikan')) ?>" class="rapikan-aksi"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$sr['id'] ?>">
          <?php foreach (['ojek' => '🛵 Ojek instan', 'ambil' => '🙌 Ambil sendiri'] as $kk => $kl): ?>
            <button class="btn sm <?= $sr['saran'] === $kk ? 'primary' : 'ghost' ?>" name="ke" value="<?= $kk ?>" type="submit"><?= $kl ?><?= $sr['saran'] === $kk ? ' <small>(saran)</small>' : '' ?></button>
          <?php endforeach; ?></form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
  <?php if ($adaSaran): ?>
  <div class="ft"><form method="post" action="<?= e(url('kirim/rapikan')) ?>"><?= Util::csrfField() ?><input type="hidden" name="semua" value="1">
    <button class="btn" type="submit">✓ Terapkan <?= count($adaSaran) ?> saran sekaligus</button>
    <span class="muted kecil">Yang tidak punya saran tetap "Lainnya".</span></form></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<form method="get" class="card filter-ringkas" data-noguard><input type="hidden" name="r" value="kirim"><input type="hidden" name="period_id" value="0">
  <div class="bd"><div class="grid g3">
    <div class="field"><label>Status Gudang / Kirim</label><select name="status" onchange="this.form.submit()">
      <?php foreach ([
        'belum'     => 'Belum dikirim (Semua)',
        'disiapkan' => '📦 Sedang Disiapkan (Sortir/Plastik)',
        'ready'     => '🏷️ Paket Ready (Siap Kirim / Tunggu Kurir)',
        'sudah'     => '🚚 Sudah Dikirim',
        ''          => 'Semua Invoice',
      ] as $k => $v): ?>
        <option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Cara kirim</label><select name="metode" onchange="this.form.submit()"><option value="">Semua</option>
      <?php foreach (KirimRepo::METODE as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['metode'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      <option value="kosong" <?= $f['metode'] === 'kosong' ? 'selected' : '' ?>>Belum dipilih</option></select></div>
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="nama / nomor invoice"></div>
  </div></div>
</form>

<div class="card" data-kirim-tabel data-url="<?= e(url('kirim/tandai')) ?>" data-cepat-url="<?= e(url('kirim/cepat')) ?>" data-csrf="<?= e(Util::csrf()) ?>">
  <div class="hd"><h3><?= (int)$total ?> invoice</h3>
    <span class="muted kecil">Status <b>📦 Disiapkan</b> &amp; <b>🏷️ Paket Ready</b> tersinkron otomatis dengan <b>Scan QR</b> &amp; <b>Menu Packing</b>. Di sisi Customer, keduanya menyalakan tahap <b>Dikemas</b>.</span>
  </div>
  <div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl" style="min-width:1080px">
    <thead><tr>
      <th style="min-width:130px">Customer</th>
      <th class="nowrap" style="min-width:165px">Invoice</th>
      <th style="min-width:145px">Cara Kirim</th>
      <th class="mid nowrap" style="min-width:155px">Tahap Kemas (Admin)</th>
      <th class="nowrap" style="min-width:200px">⚡ Input Cepat Ongkir (Rp)</th>
      <th class="num nowrap" style="min-width:135px">Total &amp; Sisa Tagihan</th>
      <th class="nowrap" style="min-width:230px">⚡ Input Cepat Nomor Resi</th>
      <th class="mid nowrap" style="min-width:95px">Sudah Kirim</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">Tidak ada invoice pada filter ini.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
      $sudah = !empty($r['shipped_at']);
      $mt = KirimRepo::daftar($r['ship_method'] ?? '');
      $metodeUtama = $mt[0] ?? '';
      $resiSekarang = (string)($r['awb_jnt'] ?: ($r['resi_co'] ?? ''));
      $adalahAmbil = ($metodeUtama === 'ambil' && count($mt) === 1);
      $stKemasan = KirimRepo::statusKemasan($r, (int)$r['siap'], (int)$r['jml'], $resiSekarang);
    ?>
      <tr class="<?= $sudah ? 'baris-selesai' : '' ?>" data-kirim-row="<?= (int)$r['id'] ?>">
        <td><a href="<?= e(url('customers/view', ['id' => (int)$r['cid']])) ?>"><b><?= e($r['invoice_name']) ?></b></a></td>
        <td class="mono nowrap"><a href="<?= e(url('invoices/view', ['id' => (int)$r['id']])) ?>"><?= e($r['number']) ?></a></td>
        <td>
          <select data-cepat-metode="<?= (int)$r['id'] ?>" style="padding:5px 8px;font-size:.82rem;width:100%;min-height:36px">
            <?php if ($metodeUtama === ''): ?><option value="" selected>— belum dipilih —</option><?php endif; ?>
            <?php foreach (KirimRepo::METODE as $mk => $mlbl): ?>
              <option value="<?= e($mk) ?>" <?= $metodeUtama === $mk ? 'selected' : '' ?>><?= e($mlbl) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ((int)$r['co_nanti'] > 0): ?><small><a style="color:var(--karang-600)" href="<?= e(url('shopee', ['mode' => 'nanti'])) ?>">saldo CO belum diisi</a></small><?php endif; ?>
          <?php if ($metodeUtama === 'jnt'): ?><small><a style="color:var(--peri-600);font-size:.72rem" href="<?= e(url('shipping', ['method' => 'jnt', 'q' => $r['number']])) ?>">Atur Berat / Kategori J&amp;T →</a></small><?php endif; ?>
        </td>
        <td class="mid nowrap" data-kolom-kemas="<?= (int)$r['id'] ?>">
          <div style="display:flex;flex-direction:column;align-items:center;gap:4px">
            <?php if ($stKemasan === 'dikirim'): ?>
              <span class="badge b-hijau" data-badge-kemas="<?= (int)$r['id'] ?>">🚚 Dikirim (<?= (int)$r['siap'] ?>/<?= (int)$r['jml'] ?>)</span>
            <?php elseif ($stKemasan === 'ready'): ?>
              <span class="badge b-biru" data-badge-kemas="<?= (int)$r['id'] ?>">🏷️ Paket Ready (<?= (int)$r['siap'] ?>/<?= (int)$r['jml'] ?>)</span>
            <?php elseif ($stKemasan === 'disiapkan'): ?>
              <span class="badge b-kuning" data-badge-kemas="<?= (int)$r['id'] ?>">📦 Disiapkan (<?= (int)$r['siap'] ?>/<?= (int)$r['jml'] ?>)</span>
            <?php else: ?>
              <span class="badge b-abu" data-badge-kemas="<?= (int)$r['id'] ?>">⏳ Belum (<?= (int)$r['siap'] ?>/<?= (int)$r['jml'] ?>)</span>
            <?php endif; ?>
            <?php if (!$sudah): ?>
              <button type="button" class="btn sm <?= $stKemasan === 'ready' ? 'primary' : 'ghost' ?>"
                      data-cepat-ready="<?= (int)$r['id'] ?>" data-ready-val="<?= $stKemasan === 'ready' ? '1' : '0' ?>"
                      style="padding:2px 8px;min-height:28px;font-size:.72rem">
                <?= $stKemasan === 'ready' ? '✓ Ready' : '🏷️ Set Ready' ?>
              </button>
            <?php endif; ?>
          </div>
        </td>
        <td class="nowrap">
          <div style="display:flex;gap:5px;align-items:center;flex-wrap:nowrap">
            <input type="text" class="rupiah" data-cepat-ongkir="<?= (int)$r['id'] ?>" value="<?= (float)($r['extra_fee'] ?? 0) > 0 ? e(number_format((float)$r['extra_fee'], 0, ',', '.')) : '' ?>" placeholder="0" style="width:98px;min-width:88px;min-height:34px;padding:5px 8px;font-size:.83rem">
            <button type="button" class="btn sm ghost" data-preset-ongkir="15000" data-target="<?= (int)$r['id'] ?>" style="padding:4px 8px;min-height:34px;font-size:.75rem;white-space:nowrap;flex-shrink:0" title="Isi ongkir jadi Rp 15.000">15rb</button>
            <button type="button" class="btn sm ghost" data-preset-ongkir="22000" data-target="<?= (int)$r['id'] ?>" style="padding:4px 8px;min-height:34px;font-size:.75rem;white-space:nowrap;flex-shrink:0" title="Isi ongkir jadi Rp 22.000">22rb</button>
          </div>
        </td>
        <td class="num nowrap">
          <div class="kecil muted">Total: <b data-kirim-total="<?= (int)$r['id'] ?>"><?= rp($r['total']) ?></b></div>
          <div data-kirim-sisa="<?= (int)$r['id'] ?>"><?= (float)$r['balance'] > 0.5 ? '<b style="color:var(--merah-600)">Sisa ' . rp($r['balance']) . '</b>' : '<span class="badge b-hijau">Lunas</span>' ?></div>
        </td>
        <td class="nowrap" data-kolom-resi="<?= (int)$r['id'] ?>">
          <?= KirimRepo::htmlKolomResi((int)$r['id'], $slotsMap[(int)$r['id']] ?? [], $r) ?>
        </td>
        <td class="mid nowrap">
          <label class="saklar"><input type="checkbox" data-kirim-cek="<?= (int)$r['id'] ?>" <?= $sudah ? 'checked' : '' ?> aria-label="Sudah dikirim"><span></span></label>
          <div class="kecil muted" data-kirim-waktu style="font-size:.7rem;margin-top:2px"><?= $sudah ? e(Util::fmtDate($r['shipped_at'])) : '—' ?></div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
</div>

<?php View::partial('kirim/_modal_split_resi', ['modeHalaman' => 'kirim']); ?>

<script>
(function(){
  var wrap = document.querySelector('[data-kirim-tabel]');
  if (!wrap) return;
  var urlCepat = wrap.getAttribute('data-cepat-url');
  var urlArea  = '<?= e(url('shipping/cari_area')) ?>';
  var csrf = wrap.getAttribute('data-csrf');

  function formatRibuan(n) {
    return String(Math.round(Number(n) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function perbaruiBadgeKemas(invId, d) {
    if (!d || !d.status_kemasan) return;
    var isR = !!d.ready || d.status_kemasan === 'ready';
    var bReady = wrap.querySelector('[data-cepat-ready="' + invId + '"]');
    if (bReady) {
      bReady.setAttribute('data-ready-val', isR ? '1' : '0');
      bReady.classList.toggle('primary', isR);
      bReady.classList.toggle('ghost', !isR);
      bReady.textContent = isR ? '✓ Ready' : '🏷️ Set Ready';
    }
    var bdg = wrap.querySelector('[data-badge-kemas="' + invId + '"]');
    if (bdg && typeof d.siap !== 'undefined' && typeof d.jml !== 'undefined') {
      if (d.status_kemasan === 'dikirim') {
        bdg.className = 'badge b-hijau';
        bdg.textContent = '🚚 Dikirim (' + d.siap + '/' + d.jml + ')';
      } else if (isR) {
        bdg.className = 'badge b-biru';
        bdg.textContent = '🏷️ Paket Ready (' + d.siap + '/' + d.jml + ')';
      } else if (d.status_kemasan === 'disiapkan') {
        bdg.className = 'badge b-kuning';
        bdg.textContent = '📦 Disiapkan (' + d.siap + '/' + d.jml + ')';
      } else {
        bdg.className = 'badge b-abu';
        bdg.textContent = '⏳ Belum (' + d.siap + '/' + d.jml + ')';
      }
    }
  }

  function simpanBaris(invId, btn, slotTarget, inputResiEl) {
    var selMetode = wrap.querySelector('[data-cepat-metode="' + invId + '"]');
    var inOngkir  = wrap.querySelector('[data-cepat-ongkir="' + invId + '"]');
    var inResi    = inputResiEl || (slotTarget ? wrap.querySelector('[data-cepat-resi="' + invId + '"][data-cepat-slot="' + slotTarget + '"]') : null) || wrap.querySelector('[data-cepat-resi="' + invId + '"]');
    var stTeks    = wrap.querySelector('[data-kirim-status-teks="' + invId + '"]');
    var nilaiResiDikirim = (inResi && !inResi.disabled) ? inResi.value.trim() : '';
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('ajax', '1');
    fd.append('invoice_id', invId);
    if (selMetode) fd.append('metode', selMetode.value);
    if (inOngkir)  fd.append('extra_fee', inOngkir.value);
    if (slotTarget) fd.append('slot', slotTarget);
    if (inResi && !inResi.disabled) fd.append('resi', inResi.value);

    if (btn) { btn.disabled = true; btn.textContent = '...'; }
    if (stTeks) { stTeks.textContent = 'Menyimpan...'; stTeks.style.color = '#64748B'; }

    fetch(urlCepat, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (btn) { btn.disabled = false; btn.textContent = 'Simpan'; }
        if (!d || !d.ok) {
          alert((d && d.pesan) ? d.pesan : 'Gagal menyimpan data pengiriman.');
          if (stTeks) { stTeks.textContent = 'Gagal menyimpan'; stTeks.style.color = '#DC2626'; }
          return;
        }
        var elTot = wrap.querySelector('[data-kirim-total="' + invId + '"]');
        var elSisa = wrap.querySelector('[data-kirim-sisa="' + invId + '"]');
        if (elTot && d.total) elTot.textContent = d.total;
        if (elSisa) {
          elSisa.innerHTML = d.balance_num > 0.5
            ? '<b style="color:var(--merah-600)">Sisa ' + d.balance + '</b>'
            : '<span class="badge b-hijau">Lunas</span>';
        }
        perbaruiBadgeKemas(invId, d);
        var kolResi = wrap.querySelector('[data-kolom-resi="' + invId + '"]');
        if (kolResi && d.resi_html) {
          kolResi.innerHTML = d.resi_html;
        }
        var stTeksBaru = wrap.querySelector('[data-kirim-status-teks="' + invId + '"]');
        if (stTeksBaru) {
          stTeksBaru.textContent = nilaiResiDikirim !== '' ? '✓ Tersimpan & muncul di portal customer' : '✓ Tersimpan';
          stTeksBaru.style.color = '#16A34A';
        }
      })
      .catch(function(){
        if (btn) { btn.disabled = false; btn.textContent = 'Simpan'; }
        if (stTeks) { stTeks.textContent = 'Koneksi gagal'; stTeks.style.color = '#DC2626'; }
      });
  }

  // Modal Tambah Resi / Koli
  var modal = document.getElementById('modal-split-resi');
  var msrInvNo = document.getElementById('msr-inv-no');
  var msrInvNama = document.getElementById('msr-inv-nama');
  var msrResiCepat = document.getElementById('msr-resi-cepat');
  var msrBtnJntSama = document.getElementById('msr-btn-jnt-sama');
  var msrBtnCoSama = document.getElementById('msr-btn-co-sama');
  var msrToggleAlamat2 = document.getElementById('msr-toggle-alamat2');
  var msrBoxAlamat2 = document.getElementById('msr-box-alamat2');
  var msrTogglePanah = document.getElementById('msr-toggle-panah');
  var msrBtnSimpanAlamat2 = document.getElementById('msr-btn-simpan-alamat2');
  var activeInvId = 0;

  function bukaModalResi(invId, invNo, invNama) {
    activeInvId = invId;
    if (msrInvNo) msrInvNo.textContent = invNo || ('#' + invId);
    if (msrInvNama) msrInvNama.textContent = invNama || '';
    if (msrResiCepat) msrResiCepat.value = '';
    if (msrBoxAlamat2) msrBoxAlamat2.style.display = 'none';
    if (msrTogglePanah) msrTogglePanah.textContent = '▾';
    ['msr-rec-nama','msr-rec-wa','msr-cari-area','msr-prov','msr-kota','msr-kec','msr-alamat','msr-catatan'].forEach(function(id){
      var el = document.getElementById(id);
      if (el) el.value = '';
    });
    var elBerat = document.getElementById('msr-berat');
    if (elBerat) elBerat.value = '1';
    if (modal) {
      modal.style.display = 'flex';
      setTimeout(function(){ if (msrResiCepat) msrResiCepat.focus(); }, 60);
    }
  }

  function tutupModalResi() {
    if (modal) modal.style.display = 'none';
    activeInvId = 0;
  }

  var btnTutup = document.getElementById('msr-tutup');
  if (btnTutup) btnTutup.addEventListener('click', tutupModalResi);
  if (modal) {
    modal.addEventListener('click', function(e){
      if (e.target === modal) tutupModalResi();
    });
  }
  if (msrToggleAlamat2) {
    msrToggleAlamat2.addEventListener('click', function(){
      if (!msrBoxAlamat2) return;
      var buka = msrBoxAlamat2.style.display === 'none';
      msrBoxAlamat2.style.display = buka ? 'block' : 'none';
      if (msrTogglePanah) msrTogglePanah.textContent = buka ? '▴' : '▾';
      if (buka) {
        var rNama = document.getElementById('msr-rec-nama');
        if (rNama) rNama.focus();
      }
    });
  }

  // Autocomplete 7.323 Kecamatan J&T di dalam Modal Alamat ke-2
  var inpCariArea = document.getElementById('msr-cari-area');
  var boxHasilArea = document.getElementById('msr-hasil-area');
  if (inpCariArea && boxHasilArea) {
    var timerArea = null;
    inpCariArea.addEventListener('input', function(){
      var q = inpCariArea.value.trim();
      clearTimeout(timerArea);
      if (q.length < 2) {
        boxHasilArea.style.display = 'none';
        boxHasilArea.innerHTML = '';
        return;
      }
      timerArea = setTimeout(function(){
        fetch(urlArea + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(d){
            if (!d || !d.items || !d.items.length) {
              boxHasilArea.style.display = 'none';
              boxHasilArea.innerHTML = '';
              return;
            }
            boxHasilArea.innerHTML = '';
            boxHasilArea.style.display = 'block';
            d.items.forEach(function(it){
              var div = document.createElement('div');
              div.style.cssText = 'padding:6px 8px;cursor:pointer;border-bottom:1px solid #E2E8F0;background:#fff;font-weight:600';
              div.textContent = '📍 ' + it.label;
              div.addEventListener('click', function(){
                var pEl = document.getElementById('msr-prov');
                var kEl = document.getElementById('msr-kota');
                var dEl = document.getElementById('msr-kec');
                if (pEl) pEl.value = it.province;
                if (kEl) kEl.value = it.city;
                if (dEl) dEl.value = it.district;
                boxHasilArea.style.display = 'none';
                boxHasilArea.innerHTML = '';
                inpCariArea.value = '';
              });
              boxHasilArea.appendChild(div);
            });
          });
      }, 180);
    });
  }

  function kirimTambahSlot(payload, btnTrigger) {
    if (!activeInvId) return;
    var invId = activeInvId;
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('ajax', '1');
    fd.append('invoice_id', invId);
    Object.keys(payload).forEach(function(k){ fd.append(k, payload[k]); });
    if (btnTrigger) btnTrigger.disabled = true;

    fetch(urlCepat, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (btnTrigger) btnTrigger.disabled = false;
        if (!d || !d.ok) {
          alert((d && d.pesan) ? d.pesan : 'Gagal menambah resi / koli.');
          return;
        }
        var kolResi = wrap.querySelector('[data-kolom-resi="' + invId + '"]');
        if (kolResi && d.resi_html) {
          kolResi.innerHTML = d.resi_html;
        }
        var selMetode = wrap.querySelector('[data-cepat-metode="' + invId + '"]');
        if (selMetode && (!selMetode.value || selMetode.value === '')) {
          selMetode.value = payload.tambah_resi_co ? 'co_resi' : 'jnt';
        }
        var stTeks = wrap.querySelector('[data-kirim-status-teks="' + invId + '"]');
        if (stTeks && d.pesan) {
          stTeks.textContent = d.pesan;
          stTeks.style.color = '#16A34A';
        }
        tutupModalResi();
        if (d.slot_baru && kolResi) {
          var inpBaru = kolResi.querySelector('[data-cepat-slot="' + d.slot_baru + '"]');
          if (inpBaru) inpBaru.focus();
        }
      })
      .catch(function(){
        if (btnTrigger) btnTrigger.disabled = false;
        alert('Koneksi gagal saat menambah resi.');
      });
  }

  if (msrBtnJntSama) {
    msrBtnJntSama.addEventListener('click', function(){
      kirimTambahSlot({
        tambah_resi_jnt: '1',
        awb: msrResiCepat ? msrResiCepat.value.trim() : ''
      }, msrBtnJntSama);
    });
  }

  if (msrBtnCoSama) {
    msrBtnCoSama.addEventListener('click', function(){
      kirimTambahSlot({
        tambah_resi_co: '1',
        awb: msrResiCepat ? msrResiCepat.value.trim() : ''
      }, msrBtnCoSama);
    });
  }

  if (msrBtnSimpanAlamat2) {
    msrBtnSimpanAlamat2.addEventListener('click', function(){
      var recNama = (document.getElementById('msr-rec-nama') || {}).value || '';
      var alamat2 = (document.getElementById('msr-alamat') || {}).value || '';
      if (!recNama.trim()) {
        alert('Isi Nama Penerima ke-2 terlebih dahulu.');
        document.getElementById('msr-rec-nama').focus();
        return;
      }
      if (!alamat2.trim()) {
        alert('Isi Alamat Lengkap Tujuan ke-2 terlebih dahulu.');
        document.getElementById('msr-alamat').focus();
        return;
      }
      kirimTambahSlot({
        tambah_resi_jnt: '1',
        recipient_name: recNama.trim(),
        wa: ((document.getElementById('msr-rec-wa') || {}).value || '').trim(),
        province: ((document.getElementById('msr-prov') || {}).value || '').trim(),
        city: ((document.getElementById('msr-kota') || {}).value || '').trim(),
        district: ((document.getElementById('msr-kec') || {}).value || '').trim(),
        address: alamat2.trim(),
        weight: ((document.getElementById('msr-berat') || {}).value || '1').trim(),
        goods_category: ((document.getElementById('msr-kategori') || {}).value || '').trim(),
        notes: ((document.getElementById('msr-catatan') || {}).value || '').trim(),
        awb: msrResiCepat ? msrResiCepat.value.trim() : ''
      }, msrBtnSimpanAlamat2);
    });
  }

  wrap.addEventListener('click', function(e){
    var bReady = e.target.closest('[data-cepat-ready]');
    if (bReady) {
      var invIdR = bReady.getAttribute('data-cepat-ready');
      var curReady = bReady.getAttribute('data-ready-val') === '1';
      var fdR = new FormData();
      fdR.append('_csrf', csrf);
      fdR.append('ajax', '1');
      fdR.append('invoice_id', invIdR);
      fdR.append('toggle_ready', curReady ? '0' : '1');
      bReady.disabled = true;
      fetch(urlCepat, { method: 'POST', body: fdR, credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(d){
          bReady.disabled = false;
          if (!d || !d.ok) return;
          perbaruiBadgeKemas(invIdR, d);
        })
        .catch(function(){ bReady.disabled = false; });
      return;
    }
    var preset = e.target.closest('[data-preset-ongkir]');
    if (preset) {
      var invId = preset.getAttribute('data-target');
      var nominal = preset.getAttribute('data-preset-ongkir');
      var inp = wrap.querySelector('[data-cepat-ongkir="' + invId + '"]');
      if (inp) {
        inp.value = formatRibuan(nominal);
        simpanBaris(invId, null);
      }
      return;
    }
    var btnBukaModal = e.target.closest('[data-buka-tambah-resi]');
    if (btnBukaModal) {
      bukaModalResi(
        btnBukaModal.getAttribute('data-buka-tambah-resi'),
        btnBukaModal.getAttribute('data-inv-no'),
        btnBukaModal.getAttribute('data-inv-nama')
      );
      return;
    }
    var btnHapusSlot = e.target.closest('[data-kirim-hapus-slot]');
    if (btnHapusSlot) {
      var slotH = btnHapusSlot.getAttribute('data-kirim-hapus-slot');
      var invIdH = btnHapusSlot.getAttribute('data-inv-id');
      if (!slotH || !invIdH) return;
      if (!window.confirm('Hapus baris resi / koli tambahan ini?')) return;
      btnHapusSlot.disabled = true;
      var fdH = new FormData();
      fdH.append('_csrf', csrf);
      fdH.append('ajax', '1');
      fdH.append('invoice_id', invIdH);
      fdH.append('hapus_slot', slotH);
      fetch(urlCepat, { method: 'POST', body: fdH, credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(d){
          btnHapusSlot.disabled = false;
          if (!d || !d.ok) {
            alert((d && d.pesan) ? d.pesan : 'Gagal menghapus baris resi.');
            return;
          }
          var kolResi = wrap.querySelector('[data-kolom-resi="' + invIdH + '"]');
          if (kolResi && d.resi_html) kolResi.innerHTML = d.resi_html;
        })
        .catch(function(){ btnHapusSlot.disabled = false; });
      return;
    }
    var btn = e.target.closest('[data-cepat-simpan]');
    if (btn) {
      simpanBaris(btn.getAttribute('data-cepat-simpan'), btn, btn.getAttribute('data-simpan-slot') || '', null);
    }
  });

  wrap.addEventListener('change', function(e){
    var sel = e.target.closest('[data-cepat-metode]');
    if (sel) {
      simpanBaris(sel.getAttribute('data-cepat-metode'), null);
      return;
    }
    var ong = e.target.closest('[data-cepat-ongkir]');
    if (ong) {
      simpanBaris(ong.getAttribute('data-cepat-ongkir'), null);
    }
  });

  wrap.addEventListener('keydown', function(e){
    if (e.key !== 'Enter') return;
    var resi = e.target.closest('[data-cepat-resi]');
    if (resi) {
      e.preventDefault();
      var invId = resi.getAttribute('data-cepat-resi');
      var sl = resi.getAttribute('data-cepat-slot') || '';
      var btn = sl ? wrap.querySelector('[data-cepat-simpan="' + invId + '"][data-simpan-slot="' + sl + '"]') : wrap.querySelector('[data-cepat-simpan="' + invId + '"]');
      simpanBaris(invId, btn, sl, resi);
      var all = Array.prototype.slice.call(wrap.querySelectorAll('[data-cepat-resi]:not([disabled])'));
      var idx = all.indexOf(resi);
      if (idx >= 0 && idx + 1 < all.length) {
        all[idx + 1].focus();
        all[idx + 1].select();
      }
      return;
    }
    var ong = e.target.closest('[data-cepat-ongkir]');
    if (ong) {
      e.preventDefault();
      simpanBaris(ong.getAttribute('data-cepat-ongkir'), null);
    }
  });
})();
</script>

<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="pager"><?php for ($i = 1; $i <= $pages; $i++): $q = $_GET; $q['page'] = $i; ?>
  <a class="<?= $i === $page ? 'on' : '' ?>" href="<?= e(url('kirim', $q)) ?>"><?= $i ?></a>
<?php endfor; ?></div>
<?php endif; ?>
