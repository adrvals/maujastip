<?php View::partial('konten/_tab', ['hal' => 'faq', 'grup' => '']); ?>
<?php $form = function (?array $f) { $id = (int)($f['id'] ?? 0); ob_start(); ?>
  <form method="post" action="<?= e(url('konten/faq_simpan')) ?>" class="konten-baris"><?= Util::csrfField() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="grid g2" style="flex:1;min-width:0">
      <div class="field lebar"><label>Pertanyaan *</label><input name="question" required maxlength="250" value="<?= e($f['question'] ?? '') ?>"></div>
      <div class="field lebar"><label>Jawaban *</label><textarea name="answer" required maxlength="2000" rows="3"><?= e($f['answer'] ?? '') ?></textarea></div>
      <div class="field"><label>Urutan</label><input type="number" name="sort" value="<?= (int)($f['sort'] ?? 0) ?>"></div>
      <label class="chk"><input type="checkbox" name="active" value="1" <?= !$f || (int)$f['active'] ? 'checked' : '' ?>> Tampil di website</label>
    </div>
    <div class="aksi"><button class="btn sm" type="submit"><?= $id ? 'Simpan' : '+ Tambah' ?></button>
      <?php if ($id): ?><button class="btn sm hapus" type="submit" formaction="<?= e(url('konten/faq_hapus')) ?>" formnovalidate data-confirm="Hapus FAQ ini?">Hapus</button><?php endif; ?></div>
  </form>
<?php return ob_get_clean(); }; ?>
<div class="card"><div class="hd"><h3>Tambah FAQ</h3><span class="muted kecil">Jumlah bebas. Tampilan accordion tetap.</span></div><div class="bd"><?= $form(null) ?></div></div>
<div class="card"><div class="hd"><h3>FAQ (<?= count($rows) ?>)</h3></div><div class="bd"><?php if (!$rows): ?><div class="empty">Belum ada FAQ.</div><?php endif; foreach ($rows as $f) echo $form($f); ?></div></div>
