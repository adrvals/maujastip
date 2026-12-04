<?php
/** Kotak poin ringkas & proporsional untuk akun customer (v44). $info = Poin::untukPortal(); */
if (empty($info['aktif'])) return;
$n = (int)$info['saldo']; $t = $info['target']; $kunci = (int)($info['terkunci'] ?? 0); $bisaN = (int)($info['bisa_tukar'] ?? $n);
$ruteSekarang = (string)($_GET['r'] ?? '');
$diHalamanTukar = ($ruteSekarang === 'poin/tukar');
$diHalamanSaya  = ($ruteSekarang === 'poin/saya');
?>
<div class="kartu poinbox">
  <div class="pb-atas">
    <div class="pb-kiri">
      <span class="eb">M-POINT</span>
      <div class="pb-n"><b><?= e(Poin::teksSaldo($n)) ?></b> <small>poin</small></div>
    </div>
    <div class="pb-kanan">
      <?php if (!$diHalamanTukar): ?><a class="btn u k pb-btn-tukar" href="<?= e(url('poin/tukar')) ?>">Tukar poin 🎁</a><?php endif; ?>
      <?php if (!$diHalamanSaya): ?><a class="pb-rwy" href="<?= e(url('poin/saya')) ?>">Riwayat →</a><?php endif; ?>
    </div>
  </div>
  <?php if ($kunci > 0): ?><small class="pb-kunci">🔒 <?= e(Poin::teksSaldo($kunci)) ?> poin terkunci (aktif setelah invoice lunas).</small><?php endif; ?>
  <?php if ($t): $kurang = (int)$t['poin'] - $bisaN; $pct = min(100, (int)round($bisaN * 100 / max(1, (int)$t['poin']))); ?>
    <div class="pb-bar" role="progressbar" aria-label="Progres poin" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= $pct ?>%"></i></div>
    <small class="muted pb-sub">Kurang <b><?= e(Poin::teksSaldo($kurang)) ?></b> poin untuk <b><?= e($t['nama']) ?></b></small>
  <?php elseif ((int)$info['bisa'] > 0): ?><small class="muted pb-sub">Bisa tukar <b><?= (int)$info['bisa'] ?></b> hadiah sekarang!</small>
  <?php endif; ?>
  <?php if ((int)($info['hangus']['n'] ?? 0) > 0): ?><small class="pb-hangus">⏳ <?= e(Poin::teksSaldo((int)$info['hangus']['n'])) ?> poin hangus <?= e(Util::fmtDate($info['hangus']['tgl'])) ?></small><?php endif; ?>
</div>
