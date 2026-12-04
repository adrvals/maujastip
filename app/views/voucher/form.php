<?php /** $v voucher (null = baru), $trips */
$v = $v ?: ['id' => 0, 'name' => '', 'tipe' => 'kuota', 'nilai_tipe' => 'rupiah', 'nilai' => '', 'maks_potongan' => 0, 'min_belanja' => 0, 'kuota' => 0, 'trip_id' => 0,
            'mulai' => '', 'selesai' => date('Y-m-d', time() + 14 * 86400), 'aktif' => 1, 'catatan' => '', 'diklaim' => 0, 'khusus' => 0,
            'sendiri' => 0, 'hadiah_nama' => '', 'hadiah_foto' => '', 'hanya_baru' => 0];
$khusus = !empty($v['khusus']);
$angka = fn($x) => (float)$x > 0 ? (string)(float)$x : '';
?>
<div class="page-head"><h1><?= $v['id'] ? 'Ubah Voucher' : 'Voucher Baru' ?></h1><a class="btn ghost" href="<?= e(url('voucher')) ?>">← Kembali</a></div>
<form method="post" action="<?= e(url('voucher/simpan')) ?>" class="card" enctype="multipart/form-data" data-voucher-form><?= Util::csrfField() ?>
  <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
  <div class="bd">
    <?php if ($khusus): ?><div class="hint" style="margin-bottom:10px">🎁 <b>Voucher khusus</b> — hanya terlihat dan bisa diklaim oleh penerima yang Anda pilih (lihat daftar penerima di halaman voucher). Tidak memakai kuota.</div><?php endif; ?>
    <div class="field"><label>Nama voucher (tampil di portal)</label><input type="text" name="name" maxlength="120" required value="<?= e($v['name']) ?>" placeholder="mis. Diskon Hari Gajian"></div>
    <div class="grid g2">
      <div class="field"><label>Jenis</label><select name="tipe">
        <?php foreach (Voucher::TIPE as $k => $l): if ($khusus && $k === 'pertama') continue; ?><option value="<?= e($k) ?>" <?= $v['tipe'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <div class="hint"><b>Diskon</b> mengurangi tagihan. <b>Customer pertama</b> hanya untuk yang belum pernah punya invoice ditutup/dibayar. <b>Cashback</b> tidak mengurangi tagihan; nilainya masuk saldo setelah invoice lunas. <b>Hadiah barang</b> = barang gratis yang ikut dikemas (tagihan tidak berubah).</div></div>
      <div class="field" data-vf="hadiah"><label>Nama barang hadiah</label><input type="text" name="hadiah_nama" maxlength="150" value="<?= e((string)($v['hadiah_nama'] ?? '')) ?>" placeholder="mis. Totebag eksklusif / Snack Jepang">
        <div class="hint">Tampil di invoice customer sebagai "🎁 Hadiah: … · Gratis" dan di daftar Packing supaya tidak lupa dimasukkan.</div></div>
      <div class="field" data-vf="hadiah"><label>Foto hadiah (opsional)</label><input type="file" name="hadiah_foto" accept="image/*">
        <?php if (!empty($v['hadiah_foto'])): ?><div style="margin-top:6px;display:flex;gap:10px;align-items:center"><img src="<?= e(Util::asset((string)$v['hadiah_foto'])) ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:10px">
          <label class="chk"><input type="checkbox" name="hapus_foto" value="1"> Hapus foto</label></div><?php endif; ?></div>
      <div class="field" data-vf="uang"><label>Satuan nilai</label><select name="nilai_tipe">
        <option value="rupiah" <?= $v['nilai_tipe'] === 'rupiah' ? 'selected' : '' ?>>Rupiah (potongan tetap)</option>
        <option value="persen" <?= $v['nilai_tipe'] === 'persen' ? 'selected' : '' ?>>Persen dari total barang</option></select></div>
      <div class="field" data-vf="uang"><label>Nilai</label><input type="text" name="nilai" inputmode="decimal" value="<?= e($angka($v['nilai'])) ?>" placeholder="mis. 15000 atau 10"></div>
      <div class="field" data-vf="uang"><label>Maksimal potongan (Rp, untuk persen)</label><input type="text" name="maks_potongan" inputmode="numeric" value="<?= e($angka($v['maks_potongan'])) ?>" placeholder="kosong = tanpa batas"></div>
      <div class="field"><label>Minimal belanja (Rp)</label><input type="text" name="min_belanja" inputmode="numeric" value="<?= e($angka($v['min_belanja'])) ?>" placeholder="kosong = tanpa minimal"></div>
      <?php if (!$khusus): ?><div class="field"><label data-vf-label>Kuota / stok (jumlah yang bisa klaim)</label><input type="text" name="kuota" inputmode="numeric" value="<?= (int)$v['kuota'] > 0 ? (int)$v['kuota'] : '' ?>" placeholder="kosong = tanpa batas">
        <div class="hint">Dihitung saat diklaim.<?= (int)$v['diklaim'] > 0 ? ' Sudah diklaim ' . (int)$v['diklaim'] . '.' : '' ?></div></div><?php endif; ?>
      <div class="field"><label>Mulai bisa diklaim</label><input type="date" name="mulai" value="<?= e((string)$v['mulai']) ?>"><div class="hint">Kosong = langsung.</div></div>
      <div class="field"><label>Berakhir (diklaim &amp; dipakai sampai tanggal ini)</label><input type="date" name="selesai" required value="<?= e((string)$v['selesai']) ?>"><div class="hint">Yang belum terpakai setelah tanggal ini hangus.</div></div>
    </div>
    <div class="field"><label>Berlaku untuk trip</label><select name="trip_id">
      <option value="0" <?= (int)$v['trip_id'] === 0 ? 'selected' : '' ?>>Semua trip</option>
      <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$v['trip_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Catatan singkat untuk customer (opsional)</label><input type="text" name="catatan" maxlength="255" value="<?= e($v['catatan']) ?>" placeholder="mis. Berlaku untuk semua barang"></div>
    <label class="chk"><input type="checkbox" name="gabung" value="1" <?= empty($v['sendiri']) ? 'checked' : '' ?>> <span><b>Bisa digabung dengan voucher lain</b> di satu invoice
      <span class="muted">(batas per invoice diatur di halaman <a href="<?= e(url('voucher')) ?>#aturan">Voucher</a>: maks. <?= Voucher::maksUang() ?> voucher potongan/cashback + <?= Voucher::maksHadiah() ?> hadiah). Tidak dicentang = voucher ini selalu dipakai sendirian.</span></span></label>
    <?php if (!$khusus): ?><label class="chk" data-vf-baru><input type="checkbox" name="hanya_baru" value="1" <?= !empty($v['hanya_baru']) ? 'checked' : '' ?>> <span><b>Khusus customer pertama</b> (belum pernah punya invoice yang ditutup/dibayar)</span></label><?php endif; ?>
    <label class="chk"><input type="checkbox" name="aktif" value="1" <?= $v['aktif'] ? 'checked' : '' ?>> <b>Aktif</b> — customer bisa mengklaim</label>
    <?php if ($v['id']): ?><div class="hint" style="margin-top:8px">Mengubah nilai/syarat ikut mengubah potongan pada invoice yang masih berjalan dan sudah memakai voucher ini. Invoice yang sudah ditutup tidak berubah.</div><?php endif; ?>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan voucher</button></div>
</form>
<?php if ($v['id']): ?>
<form method="post" action="<?= e(url('voucher/hapus')) ?>" data-confirm="Hapus voucher ini? Hanya bisa kalau belum ada yang mengklaim."><?= Util::csrfField() ?>
  <input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><button class="btn sm ghost" type="submit" style="color:var(--merah-600,#c0392b)">Hapus voucher</button></form>
<?php endif; ?>
<script>
(function () {
  var f = document.querySelector('[data-voucher-form]'); if (!f) return;
  var sel = f.querySelector('select[name="tipe"]');
  function atur() {
    var hadiah = sel.value === 'hadiah', pertama = sel.value === 'pertama';
    f.querySelectorAll('[data-vf="hadiah"]').forEach(function (el) { el.hidden = !hadiah; });
    f.querySelectorAll('[data-vf="uang"]').forEach(function (el) { el.hidden = hadiah; });
    var b = f.querySelector('[data-vf-baru]'); if (b) b.hidden = pertama;   // jenis "customer pertama" sudah otomatis khusus customer pertama
  }
  sel.addEventListener('change', atur); atur();
})();
</script>
