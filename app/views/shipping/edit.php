<?php
$areaJnt = $areaJnt ?? JntArea::resolve((string)$s['province'], (string)$s['city'], (string)$s['district']);
$katNow  = JntArea::normalkanKategori((string)$s['goods_category'], (int)$s['invoice_id']);
$beratNow = (float)($s['weight'] ?: 1);
$beratTeks = (abs($beratNow - round($beratNow)) < 0.001) ? (string)(int)round($beratNow) : (string)round($beratNow, 2);
?>
<div class="page-head"><h1>Data Pengiriman &amp; Standar J&amp;T</h1>
  <?php if ($inv): ?><span class="badge b-biru mono"><?= e($inv['number']) ?></span><?php endif; ?>
  <a class="btn ghost" href="<?= e(url('shipping', ['method' => 'jnt'])) ?>">← Daftar Pengiriman</a></div>

<?php if ($kurang): ?>
<div class="alert alert-warn"><b>Perhatian Validasi J&amp;T:</b> <?= e(implode(', ', $kurang)) ?>.</div>
<?php endif; ?>

<form method="post" class="card" id="form-edit-ship" data-area-url="<?= e(url('shipping/cari_area')) ?>"><?= Util::csrfField() ?>
  <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
  <div class="bd">
    <div class="grid g3">
      <div class="field"><label>Metode Pengiriman</label><select name="method">
        <?php foreach (ShipmentRepo::METHODS as $k => $l): ?><option value="<?= e($k) ?>" <?= $s['method'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Status</label><select name="status">
        <?php foreach (ShipmentRepo::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $s['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Nomor Resi</label><input type="text" name="awb" value="<?= e($s['awb']) ?>"></div>
    </div>
    <div class="grid g2">
      <div class="field"><label>Nama Asli Penerima *</label><input type="text" name="recipient_name" value="<?= e($s['recipient_name']) ?>" required>
        <div class="hint">Nama invoice: <b><?= e($c['invoice_name'] ?? '-') ?></b> — label pengiriman memakai nama asli ini.</div></div>
      <div class="field"><label>Nomor WhatsApp Penerima *</label><input type="tel" name="wa" value="<?= e($s['wa']) ?>" required></div>
    </div>
    <div class="field"><label>Alamat Lengkap *</label><textarea name="address" rows="2" required><?= e($s['address']) ?></textarea></div>

    <div style="margin:12px 0;padding:12px;border-radius:10px;background:#F8FAFC;border:1px solid var(--garis-2)">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
        <b>📍 Daerah Tujuan (Standar 7.323 Area J&amp;T Express)</b>
        <?php if ($areaJnt['valid']): ?>
          <span class="badge b-hijau">✓ Area J&amp;T Valid: <?= e($areaJnt['district'] . ' · ' . $areaJnt['city'] . ' · ' . $areaJnt['province']) ?></span>
        <?php else: ?>
          <span class="badge b-merah">⚠️ Kecamatan belum cocok dengan database J&amp;T</span>
        <?php endif; ?>
      </div>
      <div class="field" style="margin-bottom:8px">
        <input type="search" id="cari-area-edit" placeholder="🔍 Ketik nama Kecamatan atau Kota di sini untuk mengisi otomatis sesuai standar J&T (contoh: Antapani, Bekasi Selatan, Cengkareng)...">
        <div id="hasil-area-edit" style="max-height:180px;overflow-y:auto;border-radius:8px;margin-top:4px"></div>
      </div>
      <div class="grid g4">
        <div class="field"><label>Provinsi (Standar J&amp;T) *</label><input type="text" name="province" id="inp-prov" value="<?= e($areaJnt['province']) ?>" required></div>
        <div class="field"><label>Kota / Kab. (Standar J&amp;T) *</label><input type="text" name="city" id="inp-city" value="<?= e($areaJnt['city']) ?>" required>
          <div class="hint">Kota tanpa kata "Kota" (mis. <b>Bandung</b>), Kab pakai "Kab." (mis. <b>Kab. Bogor</b>).</div></div>
        <div class="field"><label>Kecamatan (Standar J&amp;T) *</label><input type="text" name="district" id="inp-dist" value="<?= e($areaJnt['district']) ?>" required></div>
        <div class="field"><label>Kelurahan &amp; Kode Pos</label>
          <div style="display:flex;gap:6px">
            <input type="text" name="subdistrict" value="<?= e($s['subdistrict']) ?>" placeholder="Kelurahan">
            <input type="text" name="postal" value="<?= e($s['postal']) ?>" placeholder="Kode Pos" style="width:95px">
          </div>
        </div>
      </div>
    </div>

    <div class="grid g2">
      <div class="field">
        <label>⚖️ Berat Paket (kg) *</label>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
          <input type="number" step="0.5" min="0.5" name="weight" id="inp-weight-edit" value="<?= e($beratTeks) ?>" style="width:110px;font-weight:700" required>
          <?php foreach ([0.5, 1, 1.5, 2, 3, 4, 5, 10] as $pw): ?>
            <button type="button" class="btn sm ghost" onclick="document.getElementById('inp-weight-edit').value='<?= $pw ?>'"><?= $pw ?> kg</button>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="field">
        <label>📦 Informasi / Kategori Barang J&amp;T *</label>
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px">
          <?php foreach (JntArea::KATEGORI_PILIHAN as $kk => $kl): ?>
            <button type="button" class="btn sm ghost" onclick="document.getElementById('inp-kat-edit').value='<?= e($kk) ?>'"><?= e(JntArea::KATEGORI_PENDEK[$kk] ?? $kk) ?></button>
          <?php endforeach; ?>
        </div>
        <input type="text" name="goods_category" id="inp-kat-edit" list="list-jnt-kategori" value="<?= e($katNow) ?>" required>
        <datalist id="list-jnt-kategori">
          <?php foreach (JntArea::semuaKategori() as $katItem): ?>
            <option value="<?= e($katItem) ?>"></option>
          <?php endforeach; ?>
        </datalist>
        <div class="hint">Pilih cepat <b>Snack (`MAKANAN LAINNYA`)</b>, <b>Baju (`KAOS`)</b>, <b>Skincare (`KOSMETIK`)</b>, <b>Aksesoris (`AKSESORIS`)</b>, atau ketik dari 443 kategori resmi J&amp;T.</div>
      </div>
    </div>

    <div class="grid g4">
      <div class="field"><label>Nama Barang</label><input type="text" name="goods_name" value="<?= e($s['goods_name']) ?>"></div>
      <div class="field"><label>Jumlah Koli / Paket</label><input type="number" name="packages" value="<?= max(1, (int)$s['packages']) ?>" min="1"></div>
      <div class="field"><label>Jenis Layanan J&amp;T</label>
        <select name="service">
          <?php $srvNow = Jnt::normalkanLayanan((string)$s['service']); foreach (Jnt::LAYANAN as $lk => $ll): ?>
            <option value="<?= e($lk) ?>" <?= $srvNow === $lk ? 'selected' : '' ?>><?= e($ll) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Jenis Asuransi J&amp;T</label>
        <select name="insurance">
          <?php foreach (Jnt::JENIS_ASURANSI as $ik => $il): ?>
            <option value="<?= e($ik) ?>" <?= (string)$s['insurance'] === $ik ? 'selected' : '' ?>><?= e($il) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="grid g4">
      <div class="field"><label>Nilai Barang (Rp)</label><input type="text" name="goods_value" class="rupiah" value="<?= e(number_format((float)$s['goods_value'], 0, ',', '.')) ?>"></div>
      <div class="field"><label>COD (Rp)</label><input type="text" name="cod" class="rupiah" value="<?= e(number_format((float)$s['cod'], 0, ',', '.')) ?>"></div>
      <div class="field"><label>Biaya Pengiriman (Rp)</label><input type="text" name="shipping_fee" class="rupiah" value="<?= e(number_format((float)$s['shipping_fee'], 0, ',', '.')) ?>"></div>
      <div class="field"><label>Biaya Lainnya (Rp)</label><input type="text" name="other_fee" class="rupiah" value="<?= e(number_format((float)$s['other_fee'], 0, ',', '.')) ?>"></div>
    </div>
    <div class="field"><label>Keterangan</label><input type="text" name="notes" value="<?= e($s['notes']) ?>"></div>
  </div>
  <div class="ft btn-group"><button class="btn" type="submit">💾 Simpan Data Pengiriman</button>
    <a class="btn ghost" href="<?= e(url('shipping', ['method' => 'jnt'])) ?>">Batal</a></div>
</form>

<details class="box" open><summary>Preview 32 Kolom File J&amp;T VIP (IMPORT LIST) untuk pengiriman ini</summary>
  <div class="tbl-wrap"><table class="tbl" style="min-width:700px">
    <thead><tr><th>Kolom J&amp;T</th><th>Nilai yang Akan Diekspor</th></tr></thead>
    <tbody><?php foreach ($jntRow as $k => $v): ?>
      <tr><td><?= e(trim((string)$k)) ?><?= in_array($k, Jnt::REQUIRED, true) ? ' <span class="badge b-biru">wajib</span>' : '' ?></td>
        <td><?= $v === '' || $v === null ? '<span class="muted">—</span>' : '<b>' . e((string)$v) . '</b>' ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</details>

<script>
(function(){
  var inp = document.getElementById('cari-area-edit');
  var box = document.getElementById('hasil-area-edit');
  var form = document.getElementById('form-edit-ship');
  if (!inp || !box || !form) return;
  var url = form.getAttribute('data-area-url');
  var timer = null;
  inp.addEventListener('input', function(){
    var q = inp.value.trim();
    clearTimeout(timer);
    if (q.length < 2) { box.innerHTML = ''; return; }
    timer = setTimeout(function(){
      fetch(url + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(d){
          box.innerHTML = '';
          if (!d || !d.items) return;
          d.items.forEach(function(it){
            var div = document.createElement('div');
            div.style.cssText = 'padding:6px 10px;cursor:pointer;border:1px solid #E2E8F0;background:#fff;margin-bottom:2px;border-radius:6px;font-size:.82rem';
            div.innerHTML = '📍 <b>' + it.district + '</b> — ' + it.city + ', ' + it.province;
            div.addEventListener('click', function(){
              document.getElementById('inp-prov').value = it.province;
              document.getElementById('inp-city').value = it.city;
              document.getElementById('inp-dist').value = it.district;
              box.innerHTML = '';
              inp.value = '';
            });
            box.appendChild(div);
          });
        });
    }, 180);
  });
})();
</script>
