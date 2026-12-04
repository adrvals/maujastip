<div class="page-head"><h1>Preview Invoice <span class="mono"><?= e($inv['number']) ?></span></h1>
  <a class="btn ghost" href="<?= e(url('invoices/view', ['id' => $inv['id']])) ?>">← Kembali</a>
  <a class="btn ghost" href="<?= e(Util::asset($files['png'])) ?>" download>⬇ PNG</a>
  <a class="btn ghost" href="<?= e(Util::asset($files['pdf'])) ?>" download>⬇ PDF</a>
</div>
<?php if ($v['errors']): ?>
<div class="alert alert-error"><b>Masih ada <?= count($v['errors']) ?> kesalahan.</b> Invoice tidak boleh dikirim sebelum diperbaiki.
  <ul><?php foreach ($v['errors'] as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php else: ?>
<div class="alert alert-ok">Pemeriksaan otomatis lolos. Invoice siap difinalisasi dan dikirim.</div>
<?php endif; ?>
<?php $halP = (array)($files['halaman'] ?? []); if (count($halP) < 2) $halP = [['png' => $files['png'], 'jpg' => $files['jpg'] ?? $files['png']]]; ?>
<div class="card"><div class="bd" style="text-align:center;background:#eef3fa">
  <?php if (count($halP) > 1): ?><p class="muted" style="margin:0 0 10px">Invoice panjang: <b><?= count($halP) ?> halaman</b> A4 (PDF dan gambar dibagi per halaman supaya terbaca).</p><?php endif; ?>
  <?php foreach ($halP as $hi => $hp): ?>
    <img src="<?= e(Util::asset($hp['png'])) ?>?t=<?= time() ?>" alt="Invoice <?= e($inv['number']) ?> hal. <?= $hi + 1 ?>" style="max-width:100%;height:auto;border:1px solid var(--garis);border-radius:8px;background:#fff;margin-bottom:12px" loading="lazy">
  <?php endforeach; ?>
</div></div>
<?php if (empty($inv['finalized_at'])): ?>
<form method="post" action="<?= e(url('invoices/finalize')) ?>" class="card"
      data-konfirmasi="Kunci invoice <?= e($inv['number']) ?> dengan total <?= e(rp($inv['total'])) ?>?"><?= Util::csrfField() ?>
  <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>"><input type="hidden" name="konfirmasi" value="1">
  <div class="ft btn-group"><button class="btn" type="submit" <?= $v['errors'] ? 'disabled' : '' ?>>🔒 Sudah benar — finalisasi invoice</button>
    <a class="btn ghost" href="<?= e(url('invoices/view', ['id' => $inv['id']])) ?>">Kembali perbaiki</a></div>
</form>
<?php endif; ?>
