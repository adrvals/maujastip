<?php
/**
 * v29 + v33: Kotak "Data Pengirim & Pengaturan Standar J&T VIP" di halaman Pengiriman.
 * Otomatis memvalidasi Provinsi, Kota, Kecamatan Pengirim terhadap 7.323 Area Baru J&T Express.
 */
$kurangP = Jnt::pengirimKurang();
$areaPengirim = JntArea::resolve(
    Settings::get('shipper_province'),
    Settings::get('shipper_city'),
    Settings::get('shipper_district')
);
$caraBayarNow = Jnt::normalkanCaraBayar(Settings::get('jnt_payment_method', 'TUNAI'));
$katDefNow    = JntArea::normalkanKategori(Settings::get('jnt_default_category', 'MAKANAN LAINNYA'));
$layananNow   = Jnt::normalkanLayanan(Settings::get('jnt_default_service', 'EZ'));
$beratDefNow  = (float)Settings::get('jnt_default_weight', 1) ?: 1;
?>
<details class="card pengirim-box<?= $kurangP ? ' kurang' : '' ?>" <?= $kurangP ? 'open' : '' ?>>
  <summary class="hd" style="cursor:pointer;display:flex;flex-wrap:wrap;gap:8px;align-items:center">
    <h3 style="margin:0">📦 Data Pengirim &amp; Standar J&amp;T VIP</h3>
    <?php if ($kurangP): ?>
      <span class="badge b-merah">Lengkapi dulu sebelum export J&amp;T — <?= count($kurangP) ?> kolom kosong</span>
    <?php else: ?>
      <span class="badge b-hijau">✓ Pengirim Lengkap</span>
      <span class="badge b-biru">Area J&amp;T: <?= e($areaPengirim['district'] . ' · ' . $areaPengirim['city'] . ' · ' . $areaPengirim['province']) ?></span>
      <span class="badge b-ungu">Bayar: <?= e($caraBayarNow) ?> · Layanan: <?= e($layananNow) ?> · Bawaan: <?= e(JntArea::KATEGORI_PENDEK[$katDefNow] ?? $katDefNow) ?> (<?= e((string)$beratDefNow) ?> kg)</span>
      <span class="muted" style="font-size:.8rem;margin-left:auto">Klik untuk mengubah ▾</span>
    <?php endif; ?>
  </summary>
  <form method="post" action="<?= e(url('shipping/pengirim')) ?>"><?= Util::csrfField() ?>
    <div class="bd" style="padding:18px">
      <div style="font-weight:700;font-size:.86rem;color:var(--peri-700);margin-bottom:8px">1. Identitas &amp; Alamat Asal Pengirim (Toko)</div>
      <div class="grid g3">
        <?php foreach (Jnt::PENGIRIM as $k => $label): $kos = isset($kurangP[$k]); ?>
          <div class="field"><label><?= e($label) ?><?= $kos ? ' <span style="color:#C4392B">*</span>' : '' ?></label>
            <input type="<?= $k === 'shipper_phone' ? 'tel' : 'text' ?>" name="<?= e($k) ?>" value="<?= e(Settings::get($k)) ?>" maxlength="<?= $k === 'shipper_address' ? 300 : 120 ?>"
              <?= $kos ? 'style="border-color:#E5A3A3;background:#FFF7F7"' : '' ?>
              placeholder="<?= e([
                'shipper_name'     => 'mis. MAU JASTIP IH',
                'shipper_phone'    => Util::phonePretty(Settings::get('wa_admin')) ?: '0811 2000 409',
                'shipper_province' => 'mis. Jawa Barat',
                'shipper_city'     => 'mis. Bandung (tanpa kata Kota)',
                'shipper_district' => 'mis. Antapani',
                'shipper_address'  => 'Jalan, nomor, RT/RW',
              ][$k]) ?>"></div>
        <?php endforeach; ?>
      </div>
      <?php if (!$kurangP): ?>
        <div style="margin:6px 0 14px;padding:8px 12px;border-radius:8px;background:#ECFDF5;border:1px solid #A7F3D0;color:#065F46;font-size:.82rem">
          ✓ <b>Format Area Pengirim di File J&amp;T:</b> Provinsi = <b><?= e($areaPengirim['province']) ?></b> · Kota = <b><?= e($areaPengirim['city']) ?></b> · Kecamatan = <b><?= e($areaPengirim['district']) ?></b>
          <?= $areaPengirim['changed'] ? ' <span class="badge b-hijau" style="margin-left:6px">Otomatis disesuaikan ke standar J&amp;T Baru</span>' : '' ?>
        </div>
      <?php endif; ?>

      <div style="font-weight:700;font-size:.86rem;color:var(--peri-700);margin:14px 0 8px;padding-top:12px;border-top:1px dashed var(--garis-2)">2. Pengaturan Bawaan Template J&amp;T VIP (Agar Import 0 Error)</div>
      <div class="grid g4">
        <div class="field">
          <label>Cara Pembayaran J&amp;T *</label>
          <select name="jnt_payment_method">
            <?php foreach (Jnt::CARA_BAYAR as $ck => $cl): ?>
              <option value="<?= e($ck) ?>" <?= $caraBayarNow === $ck ? 'selected' : '' ?>><?= e($cl) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="hint">Wajib <b>TUNAI</b> atau <b>BULANAN</b> sesuai aturan J&amp;T VIP.</div>
        </div>
        <div class="field">
          <label>Kategori Barang Bawaan *</label>
          <select name="jnt_default_category">
            <?php foreach (JntArea::KATEGORI_PILIHAN as $kk => $kl): ?>
              <option value="<?= e($kk) ?>" <?= $katDefNow === $kk ? 'selected' : '' ?>><?= e($kl) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="hint">Dipakai jika tidak terdeteksi dari nama barang invoice.</div>
        </div>
        <div class="field">
          <label>Berat Bawaan (kg) *</label>
          <input type="number" name="jnt_default_weight" step="0.5" min="0.5" value="<?= e((string)$beratDefNow) ?>">
          <div class="hint">Berat awal paket baru (bisa diubah per paket di tabel).</div>
        </div>
        <div class="field">
          <label>Jenis Layanan J&amp;T *</label>
          <select name="jnt_default_service">
            <?php foreach (Jnt::LAYANAN as $lk => $ll): ?>
              <option value="<?= e($lk) ?>" <?= $layananNow === $lk ? 'selected' : '' ?>><?= e($ll) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="hint">Standar reguler J&amp;T adalah <b>EZ</b>.</div>
        </div>
      </div>
      <small class="muted">Catatan: Kolom <b>Apakah Dropship?</b> dan <b>Apakah Input Asuransi?</b> otomatis diisi <b>0</b> (atau <b>1</b> bila aktif), dan <b>Jenis Barang</b> otomatis diisi <b>BARANG</b> sesuai validasi wajib J&amp;T VIP.</small>
    </div>
    <div class="ft" style="padding:14px 18px;border-top:1px solid var(--garis-2);background:var(--peri-50);border-radius:0 0 var(--r-lg) var(--r-lg)">
      <button class="btn" type="submit">💾 Simpan Data Pengirim &amp; Standar J&amp;T</button>
    </div>
  </form>
</details>
