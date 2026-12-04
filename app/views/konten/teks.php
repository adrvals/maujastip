<?php View::partial('konten/_tab', ['hal' => 'teks', 'grup' => $grup]); $s = $skema[$grup]; ?>
<?php if (!in_array($grup, ['hero', 'bayar', 'kanal'], true)): ?>
<nav class="tab-jenis"><?php foreach ($skema as $k => $x): if (in_array($k, ['hero', 'bayar', 'kanal'], true)) continue; ?>
  <a href="<?= e(url('konten/teks', ['g' => $k])) ?>" class="<?= $k === $grup ? 'on' : '' ?>"><?= e($x['judul']) ?></a><?php endforeach; ?></nav>
<?php endif; ?>
<form method="post" class="card" enctype="multipart/form-data"><?= Util::csrfField() ?><input type="hidden" name="g" value="<?= e($grup) ?>">
  <div class="hd"><h3><?= e($s['judul']) ?></h3><span class="muted kecil">Perubahan langsung tampil di website setelah disimpan.</span></div>
  <div class="bd"><div class="grid g2 konten-form">
    <?php foreach ($s['isian'] as $k => [$label, $jenis, $bawaan, $hint]): $v = Settings::get($k, ''); ?>
      <div class="field <?= $jenis === 'area' ? 'lebar' : '' ?>"><label for="f-<?= e($k) ?>"><?= e($label) ?></label>
        <?php if ($jenis === 'area'): ?><textarea id="f-<?= e($k) ?>" name="<?= e($k) ?>" rows="3" placeholder="<?= e($bawaan) ?>"><?= e($v) ?></textarea>
        <?php else: ?><input id="f-<?= e($k) ?>" type="<?= $jenis === 'url' ? 'url' : 'text' ?>" name="<?= e($k) ?>" value="<?= e($v) ?>" placeholder="<?= e($bawaan) ?>"><?php endif; ?>
        <?php if ($hint || $bawaan): ?><div class="hint"><?= e($hint ?: 'Kosongkan untuk memakai teks bawaan.') ?></div><?php endif; ?></div>
    <?php endforeach; ?>
    <?php if ($grup === 'bayar'): $q = Settings::get('qris_path'); ?>
      <div class="field lebar"><label>Gambar QRIS</label>
        <?php if ($q): ?><div class="row" style="gap:12px;align-items:center;margin-bottom:8px"><img src="<?= e(Util::asset($q)) ?>" alt="QRIS" style="width:110px;border-radius:10px;border:1px solid var(--garis)">
          <label class="chk"><input type="checkbox" name="hapus_qris" value="1"> Hapus QRIS</label></div><?php endif; ?>
        <input type="file" name="qris" accept="image/*"><div class="hint">Desain kartu pembayaran tetap; hanya isinya yang berubah.</div></div>
    <?php endif; ?>
  </div></div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>
