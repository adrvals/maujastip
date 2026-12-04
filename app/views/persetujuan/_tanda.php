<?php
/** v30 #17: kotak kecil "⏳ Menunggu persetujuan Owner" untuk data yang sedang diajukan. $kolom 'invoice_id'|'customer_id', $id */
$tunggu = Persetujuan::menungguDi((string)($kolom ?? ''), (int)($id ?? 0));
if (!$tunggu) return;
?>
<div class="alert alert-warn tanda-setuju-kotak">
  <b>⏳ Menunggu persetujuan Owner</b> — datanya belum berubah sampai disetujui:
  <ul><?php foreach ($tunggu as $t): ?><li><a href="<?= e(url('persetujuan', ['id' => (int)$t['id']])) ?>">#<?= (int)$t['id'] ?> <?= e($t['judul']) ?></a> <small class="muted">· <?= e(explode(' ', trim((string)$t['diajukan_nama']))[0]) ?> · <?= e(Util::fmtDateTime($t['created_at'])) ?></small></li><?php endforeach; ?></ul>
</div>
