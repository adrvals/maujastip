<?php
/**
 * Tiket voucher (v1.7.1) — dipakai di strip voucher, popup kupon, dan beranda.
 *   $v       baris voucher
 *   $tombol  HTML tombol / formulir klaim (sudah jadi); kosong = tanpa tombol (popup punya tombol sendiri)
 *   $pop     true = dipakai di dalam popup (sedikit lebih lega)
 *   $mini    true = tiket ringkas satu baris untuk deretan yang bisa digeser (v1.7.3); S&K dibuka lewat tombol S&K
 */
$tipeT = in_array($v['tipe'], ['cashback', 'pertama', 'hadiah'], true) ? $v['tipe'] : 'diskon';
$labelT = ['diskon' => 'Diskon', 'cashback' => 'Cashback', 'pertama' => 'Customer baru', 'hadiah' => 'Hadiah'][$tipeT];
$pk = Voucher::persenKlaim($v);
$syaratT = trim(implode(' · ', array_filter([$tipeT === 'hadiah' ? '🎁 ' . (string)($v['hadiah_nama'] ?? '') : '', Voucher::batasTeks($v), (float)$v['min_belanja'] > 0 ? 'Min. ' . Util::rp($v['min_belanja']) : '', !empty($v['hanya_baru']) ? 'Customer baru' : ''])), ' ·');
$pop = !empty($pop);
if (!empty($mini)): ?>
<?php $rpMini = $v['nilai_tipe'] !== 'persen' && $tipeT !== 'hadiah'; $angkaMini = $rpMini ? number_format((float)$v['nilai'], 0, ',', '.') : Voucher::nilaiSingkat($v); ?>
<article class="tiket tk-mini t-<?= $tipeT ?>">
  <div class="tk-nilai"><?php if ($rpMini): ?><span class="rp">Rp</span><?php endif; ?><b<?= strlen($angkaMini) >= 6 ? ' class="kcl"' : '' ?>><?= e($angkaMini) ?></b><small><?= e($labelT) ?></small></div>
  <div class="tk-info">
    <b class="tk-nama" title="<?= e($v['name']) ?>"><?= e($v['name']) ?></b>
    <?php if ($syaratT !== ''): ?><span class="tk-syarat" title="<?= e($syaratT) ?>"><?= e($syaratT) ?></span><?php endif; ?>
    <span class="tk-meta"><span class="tk-waktu"><?= Jr::ikon('jam') ?> <?= e(Voucher::sisaTeks($v)) ?></span><button type="button" class="tk-skb" data-sk="<?= (int)$v['id'] ?>" aria-expanded="false">S&amp;K</button></span>
  </div>
  <div class="tk-kanan">
    <?php if ($tombol !== ''): ?><div class="tk-aksi"><?= $tombol ?></div><?php endif; ?>
    <?php if ($pk !== null): ?><div class="tk-mp"><div class="vc-bar"><i style="width:<?= (int)$pk ?>%"></i></div><small><?= (int)$pk ?>% diklaim</small></div><?php endif; ?>
  </div>
</article>
<?php return; endif; ?>
<article class="tiket t-<?= $tipeT ?><?= $pop ? ' tk-pop' : '' ?>">
  <div class="tk-atas">
    <?php $rpF = $v['nilai_tipe'] !== 'persen' && $tipeT !== 'hadiah'; $angkaF = $rpF ? number_format((float)$v['nilai'], 0, ',', '.') : Voucher::nilaiSingkat($v); ?>
    <div class="tk-nilai"><?php if ($rpF): ?><span class="rp">Rp</span><?php endif; ?><b<?= strlen($angkaF) >= 7 ? ' class="kcl"' : '' ?>><?= e($angkaF) ?></b><small><?= e($labelT) ?></small></div>
    <div class="tk-info">
      <b class="tk-nama"><?= e($v['name']) ?></b>
      <?php if ($syaratT !== ''): ?><span class="tk-syarat"><?= e($syaratT) ?></span><?php endif; ?>
      <span class="tk-waktu"><?= Jr::ikon('jam') ?> <?= e(Voucher::sisaTeks($v)) ?></span>
    </div>
  </div>
  <div class="tk-bawah<?= $pk !== null ? ' ada-progres' : '' ?><?= $tombol === '' ? ' tanpa-tombol' : '' ?>">
    <?php if ($pk !== null): ?>
      <div class="tk-progres"><div class="vc-bar"><i style="width:<?= (int)$pk ?>%"></i></div>
        <small><span>Sudah diklaim <?= (int)$pk ?>%</span><?= $pk >= 80 ? '<em>Hampir habis!</em>' : '' ?></small></div>
    <?php endif; ?>
    <details class="tk-sk"><summary>Syarat &amp; ketentuan</summary>
      <ul><?php foreach (Voucher::skDaftar($v) as $baris): ?><li><?= e($baris) ?></li><?php endforeach; ?></ul></details>
    <?php if ($tombol !== ''): ?><div class="tk-aksi"><?= $tombol ?></div><?php endif; ?>
  </div>
</article>
