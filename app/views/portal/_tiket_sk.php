<?php
/** Panel Syarat & ketentuan untuk deretan tiket ringkas (dibuka tombol S&K di tiket). $daftar = daftar voucher. */
foreach ($daftar as $v): ?>
<div class="sk-panel" data-sk-panel="<?= (int)$v['id'] ?>" hidden>
  <b><?= e($v['name']) ?></b>
  <ul><?php foreach (Voucher::skDaftar($v) as $baris): ?><li><?= e($baris) ?></li><?php endforeach; ?></ul>
</div>
<?php endforeach; ?>
