<?php View::partial('konten/_tab', ['hal' => 'testi', 'grup' => '']); ?>
<div class="card"><div class="bd row" style="justify-content:space-between;gap:12px">
  <span>Angka customer & keterangannya ada di <a href="<?= e(url('konten/teks', ['g' => 'tentang'])) ?>">Tentang kami & statistik</a>. Saat ini tampil: <b><?= number_format(Konten::angkaCustomer(), 0, ',', '.') . e(Konten::t('web_stat_akhiran')) ?> <?= e(Konten::t('web_stat_ket')) ?></b></span></div></div>
<?php $form = function (?array $t) { $id = (int)($t['id'] ?? 0); ob_start(); ?>
  <form method="post" action="<?= e(url('konten/testi_simpan')) ?>" enctype="multipart/form-data" class="konten-baris"><?= Util::csrfField() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="cover bulat" style="<?= !empty($t['photo']) ? "background-image:url('" . e(Util::asset($t['photo'])) . "')" : '' ?>"><?= empty($t['photo']) ? e(mb_strtoupper(mb_substr($t['name'] ?? '+', 0, 1))) : '' ?></div>
    <div class="grid g3" style="flex:1;min-width:0">
      <div class="field"><label>Nama customer *</label><input name="name" required maxlength="80" value="<?= e($t['name'] ?? '') ?>"></div>
      <div class="field"><label>Lokasi</label><input name="location" maxlength="80" value="<?= e($t['location'] ?? '') ?>" placeholder="mis. Jakarta"></div>
      <div class="field"><label>Rating</label><select name="rating"><?php for ($n = 5; $n >= 1; $n--): ?><option value="<?= $n ?>" <?= (int)($t['rating'] ?? 5) === $n ? 'selected' : '' ?>><?= str_repeat('★', $n) ?></option><?php endfor; ?></select></div>
      <div class="field lebar"><label>Isi ulasan *</label><textarea name="body" required maxlength="600" rows="2"><?= e($t['body'] ?? '') ?></textarea></div>
      <div class="field"><label>Foto customer</label><input type="file" name="photo" accept="image/*"></div>
      <div class="field"><label>Urutan</label><input type="number" name="sort" value="<?= (int)($t['sort'] ?? 0) ?>"></div>
      <label class="chk"><input type="checkbox" name="active" value="1" <?= !$t || (int)$t['active'] ? 'checked' : '' ?>> Tampil di website</label>
    </div>
    <div class="aksi"><button class="btn sm" type="submit"><?= $id ? 'Simpan' : '+ Tambah' ?></button>
      <?php if ($id): ?><button class="btn sm hapus" type="submit" formaction="<?= e(url('konten/testi_hapus')) ?>" formnovalidate data-confirm="Hapus testimoni ini?">Hapus</button><?php endif; ?></div>
  </form>
<?php return ob_get_clean(); }; ?>
<div class="card"><div class="hd"><h3>Tambah testimoni</h3><span class="muted kecil">Tampil sebagai carousel otomatis (geser sendiri, bisa di-swipe, berhenti saat disentuh).</span></div><div class="bd"><?= $form(null) ?></div></div>
<div class="card"><div class="hd"><h3>Testimoni (<?= count($rows) ?>)</h3></div><div class="bd"><?php if (!$rows): ?><div class="empty">Belum ada testimoni.</div><?php endif; foreach ($rows as $t) echo $form($t); ?></div></div>
