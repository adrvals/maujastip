<?php /** $h hadiah (null = baru) */
$h = $h ?: ['id' => 0, 'nama' => '', 'deskripsi' => '', 'foto' => '', 'poin' => '', 'jenis' => 'voucher', 'nilai' => '', 'nilai_tipe' => 'rupiah', 'min_belanja' => 0, 'maks_potongan' => 0,
            'berlaku_hari' => 30, 'stok' => 0, 'tertukar' => 0, 'aktif' => 1, 'sort' => 0];
$a = fn($x) => (float)$x > 0 ? (string)(float)$x : '';
?>
<div class="page-head"><h1><?= $h['id'] ? 'Ubah Hadiah' : 'Hadiah Baru' ?></h1><a class="btn ghost" href="<?= e(url('poinadmin', ['tab' => 'katalog'])) ?>">← Kembali</a></div>
<form method="post" action="<?= e(url('poinadmin/hadiah_simpan')) ?>" enctype="multipart/form-data" class="card"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><div class="bd">
  <div class="field"><label>Nama hadiah (tampil di halaman Tukar Poin)</label><input name="nama" required maxlength="150" value="<?= e($h['nama']) ?>" placeholder="mis. Voucher Rp25.000"></div>
  <div class="grid g2">
    <div class="field"><label>Harga poin</label><input name="poin" required inputmode="numeric" value="<?= $h['poin'] ? (int)$h['poin'] : '' ?>"><div class="hint">Bebas diisi sendiri; tidak harus sebanding dengan nilai rupiahnya.</div></div>
    <div class="field"><label>Jenis</label><select name="jenis"><?php foreach (Poin::JENIS_HADIAH as $k => $l): ?><option value="<?= e($k) ?>" <?= $h['jenis'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <div class="hint"><b>Saldo</b>: langsung jadi saldo belanja. <b>Voucher</b>: voucher pribadi otomatis dipakai di invoice berikutnya. <b>Diproses admin</b>: gratis ongkir, merchandise, dll — muncul di antrean Penukaran, dikirim bersama pesanan terdekat.</div></div>
    <div class="field"><label>Nilai (saldo / voucher)</label><input name="nilai" inputmode="decimal" value="<?= e($a($h['nilai'])) ?>" placeholder="mis. 25000 atau 10"></div>
    <div class="field"><label>Satuan nilai (voucher)</label><select name="nilai_tipe"><option value="rupiah" <?= $h['nilai_tipe'] === 'rupiah' ? 'selected' : '' ?>>Rupiah</option><option value="persen" <?= $h['nilai_tipe'] === 'persen' ? 'selected' : '' ?>>Persen</option></select></div>
    <div class="field"><label>Minimal belanja (voucher, Rp)</label><input name="min_belanja" inputmode="numeric" value="<?= e($a($h['min_belanja'])) ?>"></div>
    <div class="field"><label>Maks potongan (voucher persen, Rp)</label><input name="maks_potongan" inputmode="numeric" value="<?= e($a($h['maks_potongan'])) ?>"></div>
    <div class="field"><label>Voucher berlaku (hari sejak ditukar)</label><input name="berlaku_hari" inputmode="numeric" value="<?= (int)$h['berlaku_hari'] ?>"></div>
    <div class="field"><label>Stok hadiah</label><input name="stok" inputmode="numeric" value="<?= (int)$h['stok'] > 0 ? (int)$h['stok'] : '' ?>" placeholder="kosong = tanpa batas"><?php if ((int)$h['tertukar'] > 0): ?><div class="hint">Sudah ditukar <?= (int)$h['tertukar'] ?>.</div><?php endif; ?></div>
    <div class="field"><label>Urutan tampil</label><input name="sort" inputmode="numeric" value="<?= (int)$h['sort'] ?>"><div class="hint">Angka kecil tampil lebih dulu.</div></div>
  </div>
  <div class="field"><label>Deskripsi</label><textarea name="deskripsi" rows="3" maxlength="2000"><?= e($h['deskripsi']) ?></textarea></div>
  <div class="field"><label>Foto hadiah</label><?php if ($h['foto']): ?><div><img class="thumb" style="width:90px;height:90px" src="<?= e(Util::asset($h['foto'])) ?>" alt=""></div><?php endif; ?><input type="file" name="foto" accept="image/*"></div>
  <label class="chk"><input type="checkbox" name="aktif" value="1" <?= $h['aktif'] ? 'checked' : '' ?>> <b>Aktif</b> — tampil &amp; bisa ditukar</label>
</div><div class="ft"><button class="btn" type="submit">Simpan hadiah</button></div></form>
<?php if ($h['id']): ?>
<form method="post" action="<?= e(url('poinadmin/hadiah_hapus')) ?>" data-confirm="Hapus hadiah ini? Hanya bisa kalau belum pernah ditukar."><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><button class="btn sm ghost" type="submit" style="color:var(--merah-600,#c0392b)">Hapus hadiah</button></form>
<?php endif; ?>
