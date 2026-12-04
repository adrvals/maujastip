<?php
$kecValidAdmin = $c ? JntArea::isExactValid(trim((string)($c['province'] ?? '')), trim((string)($c['city'] ?? '')), trim((string)($c['district'] ?? ''))) : false;
?>
<div class="page-head"><h1><?= $c ? 'Ubah Customer' : 'Customer Baru' ?></h1>
  <?php if ($c): ?><a class="btn ghost" href="<?= e(url('customers/view', ['id' => $c['id']])) ?>">← Kembali ke profil</a><?php endif; ?>
</div>
<form method="post" class="card" data-jnt-picker data-jnt-url="<?= e(url('api/area_jnt')) ?>" data-jnt-valid="1" data-jnt-opsional="1">
  <?= Util::csrfField() ?>
  <div class="bd">
    <div class="grid g2">
      <div class="field"><label>Nama Invoice *</label>
        <input type="text" name="invoice_name" value="<?= e($c['invoice_name'] ?? '') ?>" required>
        <div class="hint">Nama yang dipakai saat live / chat. Nama identik (beda huruf besar-kecil atau spasi) otomatis dianggap customer yang sama.</div></div>
      <div class="field"><label>Nama Asli Penerima (untuk pengiriman)</label>
        <input type="text" name="real_name" value="<?= e($c['real_name'] ?? '') ?>">
        <div class="hint">Dipakai pada label J&amp;T / Paxel, boleh berbeda dari nama invoice.</div></div>
      <div class="field"><label>Nomor WhatsApp</label>
        <input type="tel" name="wa" value="<?= e($c['wa'] ?? '') ?>" placeholder="08xxxxxxxxxx">
        <div class="hint">Boleh diketik 08…, otomatis disimpan sebagai 62…</div></div>
      <div class="field"><label>Nomor HP Penerima (opsional)</label>
        <input type="tel" name="recipient_wa" value="<?= e($c['recipient_wa'] ?? '') ?>" placeholder="kosong = pakai nomor WhatsApp di atas">
        <div class="hint">Nomor yang tercetak untuk kurir bila berbeda dari WhatsApp (mis. nomor suami / kantor). Customer juga bisa mengisinya sendiri dari akunnya.</div></div>
      <div class="field"><label>Sumber Customer</label>
        <select name="source"><option value="">— pilih —</option>
          <?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>" <?= ($c['source'] ?? '') === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <div class="field"><label>Alamat Lengkap</label><textarea name="address" rows="2"><?= e($c['address'] ?? '') ?></textarea></div>
    <div class="field jnt-picker-box">
      <label>Cari Cepat Kecamatan Resmi J&amp;T (Otomatis Mengisi Kecamatan, Kota &amp; Provinsi)</label>
      <div class="jnt-terpilih" data-jnt-badge<?= $kecValidAdmin ? '' : ' hidden' ?>>
        <span>✅ Wilayah resmi J&amp;T: <b data-jnt-label><?= $kecValidAdmin ? e(($c['district'] ?? '') . ' — ' . ($c['city'] ?? '') . ', ' . ($c['province'] ?? '')) : '' ?></b></span>
        <button type="button" class="btn ghost sm" data-jnt-ubah>Cari kecamatan lain</button>
      </div>
      <div class="jnt-cari-wrap" data-jnt-cari-wrap<?= $kecValidAdmin ? ' hidden' : '' ?>>
        <input type="search" data-jnt-cari autocomplete="off" placeholder="🔍 Ketik nama kecamatan (min. 2 huruf), mis. Coblong, Setiabudi, Serpong…">
        <div class="jnt-hasil" data-jnt-hasil hidden></div>
      </div>
    </div>
    <div class="grid g4">
      <div class="field"><label>Provinsi</label><input type="text" name="province" data-jnt-province value="<?= e($c['province'] ?? '') ?>"></div>
      <div class="field"><label>Kota/Kabupaten</label><input type="text" name="city" data-jnt-city value="<?= e($c['city'] ?? '') ?>"></div>
      <div class="field"><label>Kecamatan</label><input type="text" name="district" data-jnt-district value="<?= e($c['district'] ?? '') ?>"></div>
      <div class="field"><label>Kelurahan</label><input type="text" name="subdistrict" value="<?= e($c['subdistrict'] ?? '') ?>"></div>
    </div>
    <div class="grid g2">
      <div class="field"><label>Kode Pos</label><input type="text" name="postal" value="<?= e($c['postal'] ?? '') ?>" inputmode="numeric"></div>
      <?php if ($c): ?><div class="field"><label>PIN Portal Customer</label><input type="text" name="pin" value="<?= e($c['pin'] ?? '') ?>">
        <div class="hint">Dipakai customer untuk membuka invoice di portal (alternatif 4 digit terakhir WhatsApp).</div></div><?php endif; ?>
    </div>
    <div class="field"><label>Catatan</label><textarea name="notes" rows="2"><?= e($c['notes'] ?? '') ?></textarea></div>
    <?php if (!$c): ?>
      <label class="chk"><input type="checkbox" name="force_new" value="1"> Buat sebagai customer berbeda walaupun nama invoicenya sama (dua orang berbeda memakai nama yang sama)</label>
    <?php endif; ?>
  </div>
  <div class="ft btn-group">
    <button class="btn" type="submit"><?= $c ? 'Simpan Perubahan' : 'Simpan Customer' ?></button>
    <a class="btn ghost" href="<?= e(url('customers')) ?>">Batal</a>
  </div>
</form>
