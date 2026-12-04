<?php View::partial('konten/_tab', ['hal' => 'trip', 'grup' => '']); ?>
<p class="muted" style="margin:-4px 0 14px">Trip berstatus <b>BUKA</b> tampil dan bisa dititipi, <b>PENUH</b> tampil tapi tombolnya mati, <b>SELESAI</b> disembunyikan dari website.
  Kolom "Dipakai untuk order" = trip bisa dipilih saat input order; kalau dimatikan, batch otomatis <b>ditutup</b> (bisa dibuka lagi). Angka & tombol Tutup Batch ada di Pengaturan › Trip.</p>
<?php $form = function (?array $t) { $id = (int)($t['id'] ?? 0); ob_start(); ?>
  <form method="post" action="<?= e(url('konten/trip_simpan')) ?>" enctype="multipart/form-data" class="konten-baris" id="trip-<?= $id ?>"><?= Util::csrfField() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="cover" style="<?= !empty($t['cover_path']) ? "background-image:url('" . e(Util::asset($t['cover_path'])) . "')" : '' ?>"><?= empty($t['cover_path']) ? '✈' : '' ?></div>
    <div class="grid g3" style="flex:1;min-width:0">
      <div class="field"><label>Nama trip *</label><input name="name" required maxlength="150" value="<?= e($t['name'] ?? '') ?>" placeholder="mis. Japan Holiday Trip"></div>
      <div class="field"><label>Tujuan</label><input name="country" maxlength="100" value="<?= e($t['country'] ?? '') ?>" placeholder="mis. Japan"></div>
      <div class="field"><label>Status di website</label><select name="pub_status"><?php foreach (Konten::TRIP_STATUS as $k => $v): ?><option <?= ($t['pub_status'] ?? 'BUKA') === $k ? 'selected' : '' ?>><?= $k ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Tanggal buka</label><input type="date" name="start_date" value="<?= e($t['start_date'] ?? '') ?>"></div>
      <div class="field"><label>Tanggal tutup</label><input type="date" name="end_date" value="<?= e($t['end_date'] ?? '') ?>"></div>
      <div class="field"><label>Foto cover</label><input type="file" name="cover" accept="image/*"></div>
      <div class="field"><label>Urutan</label><input type="number" name="sort" value="<?= (int)($t['sort'] ?? 0) ?>"></div>
      <label class="chk"><input type="checkbox" name="pub_show" value="1" <?= !$t || (int)$t['pub_show'] ? 'checked' : '' ?>> Tampil di website</label>
      <input type="hidden" name="active" value="0"><label class="chk"><input type="checkbox" name="active" value="1" <?= !$t || (int)$t['active'] ? 'checked' : '' ?>> Dipakai untuk order</label>
    </div>
    <div class="aksi"><button class="btn sm" type="submit"><?= $id ? 'Simpan' : '+ Tambah trip' ?></button>
      <?php if ($id): ?><button class="btn sm hapus" type="submit" formaction="<?= e(url('konten/trip_hapus')) ?>" formnovalidate
        data-confirm="<?= (int)$t['jml_inv'] ? 'Trip ini dipakai ' . (int)$t['jml_inv'] . ' invoice, jadi akan DIARSIPKAN (disembunyikan), bukan dihapus. Lanjut?' : 'Hapus trip ini?' ?>">Hapus</button><?php endif; ?></div>
  </form>
<?php return ob_get_clean(); }; ?>
<div class="card"><div class="hd"><h3>Tambah trip baru</h3></div><div class="bd"><?= $form(null) ?></div></div>
<div class="card"><div class="hd"><h3>Daftar trip (<?= count($trips) ?>)</h3><?php if ($arsip): ?><span class="muted kecil"><?= (int)$arsip ?> trip diarsipkan</span><?php endif; ?></div>
  <div class="bd"><?php if (!$trips): ?><div class="empty">Belum ada trip.</div><?php endif; foreach ($trips as $t) echo $form($t); ?></div></div>
