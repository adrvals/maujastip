<?php
/** Navigasi terpadu Promo, Reward, Referral & Poin (v37). */
$aktifPromo = $aktifPromo ?? 'voucher';
$antrePoin = Poin::antreanTukar();
$menuPromo = [
    'voucher'   => ['🎟️ Voucher', url('voucher')],
    'reward'    => ['🏆 Reward Top Customer', url('reward')],
    'referral'  => ['🤝 Referral / Ajak Teman', url('referral')],
    'poinadmin' => ['⭐ Poin M-POINT' . ($antrePoin > 0 ? ' (' . $antrePoin . ')' : ''), url('poinadmin')],
];
?>
<nav class="tab-kirim" aria-label="Menu Promo & Loyalitas" style="margin-bottom:14px">
  <?php foreach ($menuPromo as $k => [$l, $u]): ?>
    <a href="<?= e($u) ?>" class="<?= $aktifPromo === $k ? 'aktif' : '' ?>"><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>
