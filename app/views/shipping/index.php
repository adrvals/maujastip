<div class="page-head"><h1>Pengiriman &amp; Ekspor J&amp;T VIP</h1>
  <span class="badge b-biru"><?= count($rows) ?> data</span></div>
<?php View::partial('kirim/_tab', ['tab' => $f['method'] === 'jnt' ? 'jnt' : '']); ?>
<?php View::partial('shipping/_pengirim'); ?>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="shipping">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Metode</label><select name="method" onchange="this.form.submit()"><option value="">Semua</option>
      <?php foreach (ShipmentRepo::METHODS as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['method'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Status</label><select name="status" onchange="this.form.submit()"><option value="">Semua</option>
      <?php foreach (ShipmentRepo::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="penerima / customer / invoice / resi"></div>
    <div class="field"><label>&nbsp;</label>
      <label class="chk"><input type="checkbox" name="belum_export" value="1" <?= $f['belum_export'] ? 'checked' : '' ?> onchange="this.form.submit()"> Hanya yang belum diekspor</label>
      <button class="btn" type="submit" style="width:100%;margin-top:6px">Filter</button></div>
  </div></div>
</form>

<form method="post" action="<?= e(url('shipping/export')) ?>" class="card" id="form-jnt-main"
      data-cepat-url="<?= e(url('shipping/cepat')) ?>"
      data-area-url="<?= e(url('shipping/cari_area')) ?>"
      data-csrf="<?= e(Util::csrf()) ?>">
  <?= Util::csrfField() ?>
  <input type="hidden" name="aksi_massal" id="inp-aksi-massal" value="">
  <input type="hidden" name="massal_kategori" id="inp-massal-kategori" value="">
  <input type="hidden" name="massal_berat" id="inp-massal-berat" value="">

  <div class="hd" style="flex-wrap:wrap;gap:10px">
    <div>
      <h3 style="margin:0">Daftar Pengiriman J&amp;T Express</h3>
      <span class="muted" style="font-size:.82rem">Pilih <b>Informasi Barang (Snack / Baju / Skincare / Aksesoris)</b> dan <b>Berat (kg)</b> langsung di tabel. Area otomatis disesuaikan dengan 7.323 Kecamatan resmi J&amp;T VIP.</span>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-left:auto">
      <button type="button" class="btn sm ghost" data-massal-aksi="rapikan_semua" title="Normalisasi otomatis semua Provinsi, Kota, Kecamatan & Kategori ke standar J&T">✨ Sesuaikan Semua Area &amp; Kategori J&amp;T</button>
      <button type="button" class="btn sm ghost" data-massal-aksi="reset_semua_export" title="Reset status sudah diekspor agar bisa diekspor ulang">🔄 Reset Status "Sudah Diekspor"</button>
    </div>
  </div>

  <?php if ($rows): ?>
  <div style="padding:10px 16px;background:#EEF2FF;border-bottom:1px solid #C7D2FE;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;font-size:.82rem">
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
      <span class="badge b-biru" style="font-size:.82rem;padding:5px 12px">☑️ Terpilih untuk CSV / Excel: <b data-jnt-sel-count>0</b> paket</span>
      <button type="button" class="btn sm ghost" id="btn-jnt-uncheck-all" style="background:#fff">☐ Kosongkan Centang (Pilih Satu-Satu)</button>
      <button type="button" class="btn sm ghost" id="btn-jnt-check-visible" style="background:#fff">☑️ Centang Semua yang Tampil</button>
      <button type="button" class="btn sm ghost" id="btn-jnt-reset-filter" style="background:#fff;display:none">🔄 Tampilkan Semua Baris</button>
    </div>
    <small class="muted" style="font-weight:600">💡 Ketik di kolom <b>Cari</b> di atas untuk memfilter nama tanpa menghilangkan centang yang sudah dipilih.</small>
  </div>
  <div style="padding:10px 16px;background:#F8FAFC;border-bottom:1px solid var(--garis-2);display:flex;flex-wrap:wrap;gap:14px;align-items:center;font-size:.82rem">
    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
      <b>⚡ Set Kategori (Baris Tercentang):</b>
      <button type="button" class="btn sm ghost" data-massal-kat="MAKANAN LAINNYA" style="padding:3px 8px">🍪 Snack</button>
      <button type="button" class="btn sm ghost" data-massal-kat="KAOS" style="padding:3px 8px">👕 Baju</button>
      <button type="button" class="btn sm ghost" data-massal-kat="KOSMETIK" style="padding:3px 8px">🧴 Skincare</button>
      <button type="button" class="btn sm ghost" data-massal-kat="AKSESORIS" style="padding:3px 8px">🎀 Aksesoris</button>
      <button type="button" class="btn sm ghost" data-massal-kat="AUTO" style="padding:3px 8px" title="Deteksi otomatis dari nama barang di invoice">🤖 Auto dari Invoice</button>
    </div>
    <div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap;margin-left:auto">
      <b>⚖️ Set Berat (Baris Tercentang):</b>
      <?php foreach ([1, 2, 3, 5] as $bw): ?>
        <button type="button" class="btn sm ghost" data-massal-berat="<?= $bw ?>" style="padding:3px 8px"><?= $bw ?> kg</button>
      <?php endforeach; ?>
      <input type="number" id="custom-massal-berat" step="0.5" min="0.5" placeholder="kg..." style="width:68px;padding:3px 6px;font-size:.8rem">
      <button type="button" class="btn sm ghost" id="btn-custom-massal-berat" style="padding:3px 8px">Terapkan</button>
    </div>
  </div>
  <?php endif; ?>

  <div class="bd" style="padding:0">
    <?php if (!$rows): ?><div class="empty"><div class="big">🚚</div><p>Belum ada data pengiriman pada filter ini.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl" style="min-width:1080px">
      <thead><tr>
        <th class="mid" style="width:36px"><input type="checkbox" id="chk-semua-jnt" title="Centang / lepas semua"></th>
        <th>Invoice &amp; Customer</th>
        <th>Nama Penerima</th>
        <th style="min-width:230px">Tujuan (Standar Area J&amp;T)</th>
        <th style="min-width:185px">Informasi / Kategori Barang</th>
        <th style="min-width:165px">Berat (kg) &amp; Koli</th>
        <th>Resi &amp; Status</th>
        <th></th>
      </tr></thead>
      <tbody><?php
      $urutKoliMap = [];
      foreach ($rows as $s):
        $sid = (int)$s['id'];
        $iidRow = (int)($s['invoice_id'] ?? 0);
        if ($iidRow > 0) $urutKoliMap[$iidRow] = ($urutKoliMap[$iidRow] ?? 0) + 1;
        $jmlKoliInv = (int)($s['jml_koli_inv'] ?? 1);
        $noKoliRow = $iidRow > 0 ? ($urutKoliMap[$iidRow] ?? 1) : 1;
        $area = $s['area_jnt'] ?? JntArea::resolve((string)$s['province'], (string)$s['city'], (string)$s['district']);
        $katNow = (string)($s['kategori_jnt'] ?? JntArea::normalkanKategori((string)$s['goods_category'], (int)$s['invoice_id']));
        $beratNow = (float)($s['weight'] ?: 1);
        $beratTeks = (abs($beratNow - round($beratNow)) < 0.001) ? (string)(int)round($beratNow) : (string)round($beratNow, 2);
        $searchBlob = mb_strtolower(trim(($s['recipient_name'] ?? '') . ' ' . ($s['invoice_name'] ?? '') . ' ' . ($s['cust_real_name'] ?? '') . ' ' . ($s['number'] ?? '') . ' ' . ($s['awb'] ?? '') . ' ' . ($s['city'] ?? '') . ' ' . ($s['district'] ?? '')));
      ?>
        <tr data-ship-row="<?= $sid ?>" data-search-text="<?= e($searchBlob) ?>">
          <td class="mid">
            <?php if ($s['method'] === 'jnt'): ?>
              <input type="checkbox" name="ids[]" value="<?= $sid ?>" data-ship-chk data-default-chk="<?= (!$s['exported_at'] && !$s['kurang']) ? '1' : '0' ?>" <?= (!$s['exported_at'] && !$s['kurang']) ? 'checked' : '' ?>>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($s['number']): ?><a class="mono" href="<?= e(url('invoices/view', ['id' => $s['invoice_id']])) ?>"><b><?= e($s['number']) ?></b></a><?php else: ?>—<?php endif; ?>
            <?php if ($jmlKoliInv > 1): ?><span class="badge b-oranye" style="font-size:.68rem">Koli <?= $noKoliRow ?>/<?= $jmlKoliInv ?></span><?php endif; ?>
            <div style="font-size:.8rem" class="muted">Inv: <?= e($s['invoice_name'] ?? '—') ?></div>
          </td>
          <td>
            <input type="text" data-ship-recipient="<?= $sid ?>" value="<?= e($s['recipient_name'] ?: '') ?>" placeholder="Nama asli penerima..." style="width:100%;min-width:140px;padding:4px 7px;font-size:.82rem;font-weight:700;border-radius:6px" title="Nama Penerima yang tercetak di CSV / Excel J&T">
            <div class="muted" style="font-size:.75rem;margin-top:2px"><?= e(Util::phonePretty($s['wa'])) ?> <span data-ship-rec-msg="<?= $sid ?>" style="color:#059669;font-weight:700"></span></div>
          </td>
          <td>
            <div data-area-display="<?= $sid ?>">
              <div style="font-weight:600;font-size:.83rem" data-area-teks="<?= $sid ?>">
                <?= e(trim($area['district'] . ' · ' . $area['city'] . ' · ' . $area['province'], ' ·')) ?>
              </div>
              <div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap;margin-top:3px">
                <?php if ($area['valid']): ?>
                  <span class="badge b-hijau" data-area-badge="<?= $sid ?>" style="font-size:.7rem">✓ Area J&amp;T Valid<?= $area['changed'] ? ' (Otomatis)' : '' ?></span>
                <?php else: ?>
                  <span class="badge b-merah" data-area-badge="<?= $sid ?>" style="font-size:.7rem">⚠️ Kecamatan belum cocok J&amp;T</span>
                <?php endif; ?>
                <?php if ($s['postal']): ?><small class="muted mono"><?= e($s['postal']) ?></small><?php endif; ?>
                <button type="button" class="btn sm ghost" data-toggle-area="<?= $sid ?>" style="padding:1px 6px;font-size:.7rem">✏️ Ubah Area</button>
              </div>
            </div>
            <div data-area-editor="<?= $sid ?>" style="display:none;margin-top:6px;padding:8px;background:#F8FAFC;border:1px solid var(--garis-2);border-radius:8px">
              <input type="search" data-area-cari="<?= $sid ?>" placeholder="🔍 Ketik kecamatan / kota J&T..." style="width:100%;padding:5px 8px;font-size:.78rem;margin-bottom:5px">
              <div data-area-hasil="<?= $sid ?>" style="max-height:140px;overflow-y:auto;font-size:.76rem;margin-bottom:5px"></div>
              <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:4px">
                <input type="text" data-area-prov="<?= $sid ?>" value="<?= e($area['province']) ?>" placeholder="Provinsi" style="padding:4px 6px;font-size:.75rem">
                <input type="text" data-area-kota="<?= $sid ?>" value="<?= e($area['city']) ?>" placeholder="Kota/Kab." style="padding:4px 6px;font-size:.75rem">
                <input type="text" data-area-kec="<?= $sid ?>" value="<?= e($area['district']) ?>" placeholder="Kecamatan" style="padding:4px 6px;font-size:.75rem">
              </div>
              <div style="display:flex;gap:4px;margin-top:5px">
                <button type="button" class="btn sm ok" data-area-simpan="<?= $sid ?>" style="padding:3px 8px;font-size:.74rem">Simpan Area</button>
                <button type="button" class="btn sm ghost" data-toggle-area="<?= $sid ?>" style="padding:3px 8px;font-size:.74rem">Tutup</button>
              </div>
            </div>
          </td>
          <td>
            <select data-ship-kat="<?= $sid ?>" style="width:100%;padding:5px 7px;font-size:.8rem;border-radius:6px">
              <?php foreach (JntArea::KATEGORI_PILIHAN as $kk => $kl): ?>
                <option value="<?= e($kk) ?>" <?= $katNow === $kk ? 'selected' : '' ?>><?= e($kl) ?></option>
              <?php endforeach; ?>
              <?php if (!isset(JntArea::KATEGORI_PILIHAN[$katNow])): ?>
                <option value="<?= e($katNow) ?>" selected>📦 <?= e($katNow) ?></option>
              <?php endif; ?>
              <option value="AUTO">🤖 Deteksi Otomatis dari Invoice</option>
            </select>
            <div style="font-size:.73rem;margin-top:3px" class="muted">
              <?= e($s['goods_name'] ?: 'Barang Titipan') ?>
              <span data-ship-kat-msg="<?= $sid ?>" style="color:#059669;font-weight:600"></span>
            </div>
          </td>
          <td>
            <div style="display:flex;gap:4px;align-items:center">
              <input type="number" step="0.5" min="0.5" data-ship-weight="<?= $sid ?>" value="<?= e($beratTeks) ?>" style="width:66px;padding:4px 6px;font-size:.84rem;font-weight:700;text-align:center" title="Berat (kg)">
              <span style="font-size:.78rem;font-weight:600">kg</span>
              <span class="muted" style="font-size:.75rem">· <?= (int)$s['packages'] ?> koli</span>
            </div>
            <div style="display:flex;gap:3px;margin-top:4px;align-items:center">
              <?php foreach ([1, 2, 3, 5] as $pw): ?>
                <button type="button" class="btn sm ghost" data-preset-weight="<?= $pw ?>" data-sid="<?= $sid ?>" style="padding:1px 6px;font-size:.7rem"><?= $pw ?>kg</button>
              <?php endforeach; ?>
              <span data-ship-w-msg="<?= $sid ?>" style="font-size:.72rem;color:#059669;font-weight:600"></span>
            </div>
          </td>
          <td>
            <div style="display:flex;gap:4px;align-items:center;flex-wrap:wrap">
              <span class="badge b-biru"><?= e(ShipmentRepo::METHODS[$s['method']] ?? $s['method']) ?></span>
              <span class="badge b-<?= $s['status'] === 'selesai' ? 'hijau' : ($s['status'] === 'dikirim' ? 'ungu' : 'abu') ?>"><?= e(ShipmentRepo::STATUSES[$s['status']] ?? $s['status']) ?></span>
            </div>
            <div style="margin-top:4px;display:flex;align-items:center;gap:4px">
              <input type="text" class="mono" data-ship-awb="<?= $sid ?>" value="<?= e($s['awb'] ?? '') ?>" placeholder="Nomor resi..." style="width:135px;padding:3px 6px;font-size:.78rem;border-radius:6px">
              <span data-ship-awb-msg="<?= $sid ?>" style="font-size:.72rem;color:#059669;font-weight:700"></span>
            </div>
            <?php if ($s['exported_at']): ?>
              <div style="margin-top:3px"><span class="badge b-abu" style="font-size:.7rem">Sudah diekspor (centang jika ingin ekspor ulang)</span></div>
            <?php endif; ?>
            <div data-ship-kurang="<?= $sid ?>">
              <?php if ($s['kurang']): ?><span class="badge b-merah" style="margin-top:3px" title="<?= e(implode(', ', $s['kurang'])) ?>">⚠️ <?= e(implode(', ', $s['kurang'])) ?></span><?php endif; ?>
            </div>
          </td>
          <td class="nowrap">
            <div style="display:flex;flex-direction:column;gap:4px">
              <div style="display:flex;gap:4px;flex-wrap:nowrap">
                <a class="btn sm ghost" href="<?= e(url('shipping/edit', ['id' => $sid])) ?>">Detail</a>
                <?php if ((int)$s['invoice_id'] > 0): ?>
                  <a class="btn sm ghost" target="_blank" href="<?= e(url('kirim/label_cetak', ['id' => (int)$s['invoice_id'], 'slot' => 's' . $sid])) ?>" title="Cetak stiker QR Koli ini" style="padding:3px 6px;font-size:.74rem">🏷️ QR</a>
                <?php endif; ?>
                <?php if ($s['exported_at']): ?>
                  <button class="btn sm ghost" formaction="<?= e(url('shipping/reset_export')) ?>" name="id" value="<?= $sid ?>">Reset</button>
                <?php endif; ?>
              </div>
              <?php if ((int)$s['invoice_id'] > 0 && $s['method'] === 'jnt'): ?>
                <div style="display:flex;gap:4px;align-items:center">
                  <button type="button" class="btn sm ghost" data-split-jnt="<?= (int)$s['invoice_id'] ?>" data-inv-no="<?= e($s['number'] ?: ('#' . (int)$s['invoice_id'])) ?>" data-inv-nama="<?= e($s['recipient_name'] ?: ($s['invoice_name'] ?? '')) ?>" style="padding:2px 7px;font-size:.72rem;color:var(--peri-600);font-weight:700" title="Tambah resi / koli J&T untuk invoice ini (bisa alamat sama atau kirim ke alamat ke-2, otomatis punya QR Koli sendiri)">➕ + Resi / Koli</button>
                  <?php if ($jmlKoliInv > 1 && ($s['status'] ?? '') !== 'dikirim'): ?>
                    <button type="button" class="btn sm danger" data-hapus-koli-jnt="<?= $sid ?>" title="Hapus Koli J&T tambahan ini" style="padding:2px 6px;font-size:.72rem">&times;</button>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
  </div>
  <div class="ft btn-group" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
    <button class="btn" type="submit" id="btn-export-jnt">⬇ Buat File J&amp;T Express VIP (Excel .xlsx + CSV)</button>
    <span class="muted" style="font-size:.8rem">File otomatis mengikuti format validasi terbaru J&amp;T VIP (Dropship=0, Asuransi=0, Jenis=BARANG, Bayar=TUNAI/BULANAN, Kategori &amp; Area Resmi J&amp;T).</span>
  </div>
</form>

<div class="grid g2">
  <div class="card"><div class="hd"><h3>Import Nomor Resi</h3></div>
    <form method="post" action="<?= e(url('shipping/awb')) ?>" enctype="multipart/form-data"><?= Util::csrfField() ?>
      <div class="bd">
        <p class="muted" style="font-size:.85rem">Unggah CSV dua kolom: <b>nomor invoice</b> (atau ID pengiriman) dan <b>nomor resi</b>.</p>
        <input type="file" name="file" accept=".csv,.txt" required>
      </div>
      <div class="ft"><button class="btn" type="submit">Import Resi</button></div>
    </form>
  </div>
  <div class="card"><div class="hd"><h3>File Ekspor J&amp;T Terakhir</h3></div><div class="bd">
    <?php if (!$exports): ?><p class="muted">Belum ada file ekspor.</p><?php else: ?>
      <?php foreach ($exports as $x): ?>
        <p style="margin:6px 0"><a class="btn sm ghost" href="<?= e(url('file/download', ['f' => basename($x)])) ?>">⬇ <?= e(basename($x)) ?></a>
          <small class="muted">· <?= e(date('d/m/Y H:i', filemtime($x))) ?></small>
          · <a href="<?= e(url('file/download', ['f' => basename($x, '.xlsx') . '.csv'])) ?>">CSV</a></p>
      <?php endforeach; ?>
    <?php endif; ?>
  </div></div>
</div>

<?php View::partial('kirim/_modal_split_resi', ['modeHalaman' => 'jnt']); ?>
<script>
(function(){
  var form = document.getElementById('form-jnt-main');
  if (!form) return;
  var urlCepat = form.getAttribute('data-cepat-url');
  var urlArea  = form.getAttribute('data-area-url');
  var csrf     = form.getAttribute('data-csrf');
  var urlMassal = '<?= e(url('shipping/massal')) ?>';

  var urlTambahJnt = '<?= e(url('shipping/jnt_tambah')) ?>';
  var STORAGE_KEY = 'mji_jnt_picked_v45';
  var pickedSet = {};
  var hasCustomPick = false;

  try {
    var savedRaw = sessionStorage.getItem(STORAGE_KEY);
    if (savedRaw) {
      var parsed = JSON.parse(savedRaw);
      if (parsed && typeof parsed === 'object' && Array.isArray(parsed.ids)) {
        hasCustomPick = true;
        parsed.ids.forEach(function(id){ pickedSet[String(id)] = true; });
      }
    }
  } catch (e) {}

  // Inisialisasi checkbox dari sessionStorage (jika sudah pernah memilih) atau dari default
  form.querySelectorAll('[data-ship-chk]').forEach(function(c){
    var val = String(c.value);
    if (hasCustomPick) {
      c.checked = !!pickedSet[val];
    } else if (c.checked) {
      pickedSet[val] = true;
    }
  });

  function simpanPickedKeStorage() {
    var arr = Object.keys(pickedSet).filter(function(k){ return !!pickedSet[k]; });
    try {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ ids: arr, t: Date.now() }));
    } catch (e) {}
    var elCnt = form.querySelector('[data-jnt-sel-count]');
    if (elCnt) elCnt.textContent = arr.length;
    var btnExp = document.getElementById('btn-export-jnt');
    if (btnExp) {
      btnExp.textContent = '⬇ Buat File J&T Express VIP (' + arr.length + ' Paket Terpilih · Excel .xlsx + CSV)';
    }
  }
  simpanPickedKeStorage();

  form.addEventListener('change', function(e){
    var c = e.target.closest('[data-ship-chk]');
    if (!c) return;
    hasCustomPick = true;
    var val = String(c.value);
    if (c.checked) pickedSet[val] = true;
    else delete pickedSet[val];
    simpanPickedKeStorage();
  });

  // Master checkbox Pilih Semua (hanya baris yang sedang tampil)
  var chkAll = document.getElementById('chk-semua-jnt');
  if (chkAll) {
    chkAll.addEventListener('change', function(){
      hasCustomPick = true;
      form.querySelectorAll('tr[data-ship-row]').forEach(function(tr){
        if (tr.style.display === 'none') return;
        var c = tr.querySelector('[data-ship-chk]');
        if (!c) return;
        c.checked = chkAll.checked;
        if (chkAll.checked) pickedSet[String(c.value)] = true;
        else delete pickedSet[String(c.value)];
      });
      simpanPickedKeStorage();
    });
  }

  var btnUncheckAll = document.getElementById('btn-jnt-uncheck-all');
  if (btnUncheckAll) {
    btnUncheckAll.addEventListener('click', function(){
      hasCustomPick = true;
      pickedSet = {};
      form.querySelectorAll('[data-ship-chk]').forEach(function(c){ c.checked = false; });
      if (chkAll) chkAll.checked = false;
      simpanPickedKeStorage();
    });
  }

  var btnCheckVis = document.getElementById('btn-jnt-check-visible');
  if (btnCheckVis) {
    btnCheckVis.addEventListener('click', function(){
      hasCustomPick = true;
      form.querySelectorAll('tr[data-ship-row]').forEach(function(tr){
        if (tr.style.display === 'none') return;
        var c = tr.querySelector('[data-ship-chk]');
        if (c) {
          c.checked = true;
          pickedSet[String(c.value)] = true;
        }
      });
      simpanPickedKeStorage();
    });
  }

  // Pencarian instan tanpa reload halaman (sehingga centang tidak pernah hilang saat mencari beberapa nama!)
  var inpCariTop = document.querySelector('form input[name="q"]');
  var btnResetFilter = document.getElementById('btn-jnt-reset-filter');
  function terapkanFilterInstan(qVal) {
    var q = String(qVal || '').toLowerCase().trim();
    var tampilCount = 0;
    form.querySelectorAll('tr[data-ship-row]').forEach(function(tr){
      var blob = (tr.getAttribute('data-search-text') || '').toLowerCase();
      var cocok = (q === '' || blob.indexOf(q) >= 0);
      tr.style.display = cocok ? '' : 'none';
      if (cocok) tampilCount++;
    });
    if (btnResetFilter) btnResetFilter.style.display = q !== '' ? 'inline-flex' : 'none';
  }
  if (inpCariTop) {
    inpCariTop.addEventListener('input', function(){
      terapkanFilterInstan(inpCariTop.value);
    });
    var formFilterTop = inpCariTop.closest('form');
    if (formFilterTop) {
      formFilterTop.addEventListener('submit', function(ev){
        // Jika baris sudah ada di tabel, cukup filter instan tanpa reload agar centang aman 100%
        if (form.querySelectorAll('tr[data-ship-row]').length > 0 &&form.querySelectorAll('tr[data-ship-row]').length < 500) {
          ev.preventDefault();
          terapkanFilterInstan(inpCariTop.value);
        }
      });
    }
  }
  if (btnResetFilter) {
    btnResetFilter.addEventListener('click', function(){
      if (inpCariTop) inpCariTop.value = '';
      terapkanFilterInstan('');
    });
  }

  // Saat form ekspor di-submit, pastikan SEMUA ID di pickedSet (termasuk yang sedang tersembunyi karena filter pencarian) ikut terkirim!
  form.addEventListener('submit', function(){
    form.querySelectorAll('input[data-hidden-picked]').forEach(function(el){ el.remove(); });
    var semuaTerpilih = Object.keys(pickedSet).filter(function(k){ return !!pickedSet[k]; });
    semuaTerpilih.forEach(function(sid){
      var chkDom = form.querySelector('[data-ship-chk][value="' + sid + '"]');
      if (!chkDom || !chkDom.checked) {
        var h = document.createElement('input');
        h.type = 'hidden';
        h.name = 'ids[]';
        h.value = sid;
        h.setAttribute('data-hidden-picked', '1');
        form.appendChild(h);
      }
    });
    // Jika bukan aksi massal melainkan ekspor J&T, bersihkan memori setelah submit
    var inpAksi = document.getElementById('inp-aksi-massal');
    if (!inpAksi || !inpAksi.value) {
      try { sessionStorage.removeItem(STORAGE_KEY); } catch (e) {}
    }
  });

  // Simpan cepat Nama Penerima (real_name) & Nomor Resi J&T per baris
  form.querySelectorAll('[data-ship-recipient]').forEach(function(inp){
    inp.addEventListener('change', function(){
      var sid = inp.getAttribute('data-ship-recipient');
      var msg = form.querySelector('[data-ship-rec-msg="' + sid + '"]');
      updateCepat(sid, { recipient_name: inp.value }, msg);
    });
  });
  form.querySelectorAll('[data-ship-awb]').forEach(function(inp){
    inp.addEventListener('change', function(){
      var sid = inp.getAttribute('data-ship-awb');
      var msg = form.querySelector('[data-ship-awb-msg="' + sid + '"]');
      updateCepat(sid, { awb: inp.value }, msg);
    });
  });

  var urlHapusJnt = '<?= e(url('shipping/jnt_hapus')) ?>';
  var modalSplit = document.getElementById('modal-split-resi');
  var msrInvNo = document.getElementById('msr-inv-no');
  var msrInvNama = document.getElementById('msr-inv-nama');
  var msrResiCepat = document.getElementById('msr-resi-cepat');
  var msrBtnJntSama = document.getElementById('msr-btn-jnt-sama');
  var msrToggleAlamat2 = document.getElementById('msr-toggle-alamat2');
  var msrBoxAlamat2 = document.getElementById('msr-box-alamat2');
  var msrTogglePanah = document.getElementById('msr-toggle-panah');
  var msrBtnSimpanAlamat2 = document.getElementById('msr-btn-simpan-alamat2');
  var activeSplitInvId = 0;

  function bukaModalSplitJnt(invId, invNo, invNama) {
    activeSplitInvId = invId;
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
    if (modalSplit) {
      modalSplit.style.display = 'flex';
      setTimeout(function(){ if (msrResiCepat) msrResiCepat.focus(); }, 60);
    }
  }

  function tutupModalSplitJnt() {
    if (modalSplit) modalSplit.style.display = 'none';
    activeSplitInvId = 0;
  }

  var btnTutupSplit = document.getElementById('msr-tutup');
  if (btnTutupSplit) btnTutupSplit.addEventListener('click', tutupModalSplitJnt);
  if (modalSplit) {
    modalSplit.addEventListener('click', function(e){
      if (e.target === modalSplit) tutupModalSplitJnt();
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

  var inpCariAreaModal = document.getElementById('msr-cari-area');
  var boxHasilAreaModal = document.getElementById('msr-hasil-area');
  if (inpCariAreaModal && boxHasilAreaModal) {
    var timerAreaModal = null;
    inpCariAreaModal.addEventListener('input', function(){
      var q = inpCariAreaModal.value.trim();
      clearTimeout(timerAreaModal);
      if (q.length < 2) {
        boxHasilAreaModal.style.display = 'none';
        boxHasilAreaModal.innerHTML = '';
        return;
      }
      timerAreaModal = setTimeout(function(){
        fetch(urlArea + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(d){
            if (!d || !d.items || !d.items.length) {
              boxHasilAreaModal.style.display = 'none';
              boxHasilAreaModal.innerHTML = '';
              return;
            }
            boxHasilAreaModal.innerHTML = '';
            boxHasilAreaModal.style.display = 'block';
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
                boxHasilAreaModal.style.display = 'none';
                boxHasilAreaModal.innerHTML = '';
                inpCariAreaModal.value = '';
              });
              boxHasilAreaModal.appendChild(div);
            });
          });
      }, 180);
    });
  }

  function kirimSplitJnt(payload, btnTrigger) {
    if (!activeSplitInvId) return;
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('ajax', '1');
    fd.append('invoice_id', activeSplitInvId);
    Object.keys(payload).forEach(function(k){ fd.append(k, payload[k]); });
    if (btnTrigger) btnTrigger.disabled = true;
    fetch(urlTambahJnt, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (btnTrigger) btnTrigger.disabled = false;
        if (!d || !d.ok) {
          alert((d && d.pesan) ? d.pesan : 'Gagal menambah koli J&T.');
          return;
        }
        if (d.id) {
          pickedSet[String(d.id)] = true;
          simpanPickedKeStorage();
        }
        tutupModalSplitJnt();
        location.reload();
      })
      .catch(function(){
        if (btnTrigger) btnTrigger.disabled = false;
        alert('Koneksi gagal saat menambah koli J&T.');
      });
  }

  if (msrBtnJntSama) {
    msrBtnJntSama.addEventListener('click', function(){
      kirimSplitJnt({
        awb: msrResiCepat ? msrResiCepat.value.trim() : ''
      }, msrBtnJntSama);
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
      kirimSplitJnt({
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

  // Tombol + Resi / Koli J&T tambahan langsung dari tabel J&T
  form.querySelectorAll('[data-split-jnt]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var invId = btn.getAttribute('data-split-jnt');
      if (!invId) return;
      bukaModalSplitJnt(
        invId,
        btn.getAttribute('data-inv-no'),
        btn.getAttribute('data-inv-nama')
      );
    });
  });

  // Tombol × Hapus Koli tambahan langsung dari tabel J&T
  form.querySelectorAll('[data-hapus-koli-jnt]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var sid = btn.getAttribute('data-hapus-koli-jnt');
      if (!sid) return;
      if (!window.confirm('Hapus Koli J&T tambahan ini?')) return;
      btn.disabled = true;
      var fd = new FormData();
      fd.append('_csrf', csrf);
      fd.append('ajax', '1');
      fd.append('id', sid);
      fetch(urlHapusJnt, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(d){
          if (!d || !d.ok) {
            alert((d && d.pesan) ? d.pesan : 'Gagal menghapus koli J&T.');
            btn.disabled = false;
            return;
          }
          delete pickedSet[String(sid)];
          simpanPickedKeStorage();
          location.reload();
        })
        .catch(function(){ btn.disabled = false; });
    });
  });

  // Simpan cepat via AJAX
  function updateCepat(sid, payload, msgEl) {
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('id', sid);
    Object.keys(payload).forEach(function(k){ fd.append(k, payload[k]); });
    if (msgEl) msgEl.textContent = 'menyimpan...';
    fetch(urlCepat, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (!d || !d.ok) {
          if (msgEl) msgEl.textContent = 'gagal';
          return;
        }
        if (msgEl) {
          msgEl.textContent = '✓ tersimpan';
          setTimeout(function(){ msgEl.textContent = ''; }, 1600);
        }
        var katSel = form.querySelector('[data-ship-kat="' + sid + '"]');
        if (katSel && d.kategori && payload.goods_category === 'AUTO') {
          katSel.value = d.kategori;
        }
        var areaTeks = form.querySelector('[data-area-teks="' + sid + '"]');
        if (areaTeks && d.area_teks) areaTeks.textContent = d.area_teks;
        var areaBadge = form.querySelector('[data-area-badge="' + sid + '"]');
        if (areaBadge) {
          areaBadge.className = 'badge ' + (d.area_valid ? 'b-hijau' : 'b-merah');
          areaBadge.textContent = d.area_valid ? '✓ Area J&T Valid' : '⚠️ Kecamatan belum cocok J&T';
        }
        var kurangWrap = form.querySelector('[data-ship-kurang="' + sid + '"]');
        if (kurangWrap) {
          kurangWrap.innerHTML = (d.kurang && d.kurang.length)
            ? '<span class="badge b-merah" style="margin-top:3px">⚠️ ' + d.kurang.join(', ') + '</span>'
            : '';
        }
      })
      .catch(function(){ if (msgEl) msgEl.textContent = ''; });
  }

  // Dropdown Kategori Barang per baris
  form.querySelectorAll('[data-ship-kat]').forEach(function(sel){
    sel.addEventListener('change', function(){
      var sid = sel.getAttribute('data-ship-kat');
      var msg = form.querySelector('[data-ship-kat-msg="' + sid + '"]');
      updateCepat(sid, { goods_category: sel.value }, msg);
    });
  });

  // Input Berat (kg) per baris
  form.querySelectorAll('[data-ship-weight]').forEach(function(inp){
    inp.addEventListener('change', function(){
      var sid = inp.getAttribute('data-ship-weight');
      var msg = form.querySelector('[data-ship-w-msg="' + sid + '"]');
      updateCepat(sid, { weight: inp.value }, msg);
    });
  });

  // Tombol preset berat (1kg, 2kg, 3kg, 5kg) per baris
  form.querySelectorAll('[data-preset-weight]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var sid = btn.getAttribute('data-sid');
      var w   = btn.getAttribute('data-preset-weight');
      var inp = form.querySelector('[data-ship-weight="' + sid + '"]');
      var msg = form.querySelector('[data-ship-w-msg="' + sid + '"]');
      if (inp) inp.value = w;
      updateCepat(sid, { weight: w }, msg);
    });
  });

  // Toggle inline Area Editor & Autocomplete 7.323 Kecamatan J&T
  form.querySelectorAll('[data-toggle-area]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var sid = btn.getAttribute('data-toggle-area');
      var ed  = form.querySelector('[data-area-editor="' + sid + '"]');
      if (!ed) return;
      ed.style.display = ed.style.display === 'none' ? 'block' : 'none';
      if (ed.style.display === 'block') {
        var c = form.querySelector('[data-area-cari="' + sid + '"]');
        if (c) c.focus();
      }
    });
  });

  form.querySelectorAll('[data-area-cari]').forEach(function(inp){
    var timer = null;
    inp.addEventListener('input', function(){
      var sid = inp.getAttribute('data-area-cari');
      var box = form.querySelector('[data-area-hasil="' + sid + '"]');
      var q   = inp.value.trim();
      clearTimeout(timer);
      if (q.length < 2) { if (box) box.innerHTML = ''; return; }
      timer = setTimeout(function(){
        fetch(urlArea + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(d){
            if (!box || !d || !d.items) return;
            box.innerHTML = '';
            d.items.forEach(function(it){
              var div = document.createElement('div');
              div.style.cssText = 'padding:4px 6px;cursor:pointer;border-bottom:1px solid #E2E8F0;background:#fff';
              div.textContent = '📍 ' + it.label;
              div.addEventListener('click', function(){
                var pEl = form.querySelector('[data-area-prov="' + sid + '"]');
                var kEl = form.querySelector('[data-area-kota="' + sid + '"]');
                var dEl = form.querySelector('[data-area-kec="' + sid + '"]');
                if (pEl) pEl.value = it.province;
                if (kEl) kEl.value = it.city;
                if (dEl) dEl.value = it.district;
                box.innerHTML = '';
                inp.value = '';
                updateCepat(sid, { province: it.province, city: it.city, district: it.district });
                var ed = form.querySelector('[data-area-editor="' + sid + '"]');
                if (ed) ed.style.display = 'none';
              });
              box.appendChild(div);
            });
          });
      }, 180);
    });
  });

  form.querySelectorAll('[data-area-simpan]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var sid = btn.getAttribute('data-area-simpan');
      var pEl = form.querySelector('[data-area-prov="' + sid + '"]');
      var kEl = form.querySelector('[data-area-kota="' + sid + '"]');
      var dEl = form.querySelector('[data-area-kec="' + sid + '"]');
      updateCepat(sid, {
        province: pEl ? pEl.value : '',
        city:     kEl ? kEl.value : '',
        district: dEl ? dEl.value : ''
      });
      var ed = form.querySelector('[data-area-editor="' + sid + '"]');
      if (ed) ed.style.display = 'none';
    });
  });

  // Aksi Massal (Set Kategori, Set Berat, Normalisasi Semua, Reset Export)
  function submitMassal(aksi, kat, berat) {
    document.getElementById('inp-aksi-massal').value = aksi;
    document.getElementById('inp-massal-kategori').value = kat || '';
    document.getElementById('inp-massal-berat').value = berat || '';
    form.action = urlMassal;
    form.submit();
  }

  form.querySelectorAll('[data-massal-aksi]').forEach(function(b){
    b.addEventListener('click', function(){
      submitMassal(b.getAttribute('data-massal-aksi'), '', '');
    });
  });
  form.querySelectorAll('[data-massal-kat]').forEach(function(b){
    b.addEventListener('click', function(){
      submitMassal('set_kategori', b.getAttribute('data-massal-kat'), '');
    });
  });
  form.querySelectorAll('[data-massal-berat]').forEach(function(b){
    b.addEventListener('click', function(){
      submitMassal('set_berat', '', b.getAttribute('data-massal-berat'));
    });
  });
  var btnCustomBerat = document.getElementById('btn-custom-massal-berat');
  if (btnCustomBerat) {
    btnCustomBerat.addEventListener('click', function(){
      var v = document.getElementById('custom-massal-berat').value;
      if (!v || parseFloat(v) <= 0) { alert('Masukkan angka berat (kg) terlebih dahulu.'); return; }
      submitMassal('set_berat', '', v);
    });
  }
})();
</script>
