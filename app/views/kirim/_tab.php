<?php
/** Tab menu Pengiriman: Semua (report kirim) · CO Shopee · J&T · Ojek instan · Ambil sendiri · Lainnya · Label QR · Mode Kirim · Bukti Drop · Laporan Ongkir. */
$jmlNanti = (int)Db::val("SELECT COUNT(*) FROM shopee_checkouts WHERE mode = 'nanti' AND cancelled_at IS NULL AND trip_id = ?", [TripKerja::id()], 0);
$tabs = [
    'semua'      => ['Semua · Report kirim', url('kirim'), 0],
    'co'         => ['CO Shopee', url('shopee'), $jmlNanti],
    'jnt'        => ['J&T', url('shipping', ['method' => 'jnt']), 0],
    'ojek'       => ['🛵 Ojek instan', url('kirim', ['metode' => 'ojek', 'status' => 'belum']), 0],
    'ambil'      => ['🙌 Ambil sendiri', url('kirim', ['metode' => 'ambil', 'status' => 'belum']), 0],
    'lainnya'    => ['Lainnya', url('kirim', ['metode' => 'lainnya', 'status' => '']), 0],
    'label'      => ['🏷️ Label QR', url('kirim/label'), 0],
    'mode'       => ['📷 Mode Kirim', url('kirim/mode'), 0],
    'bukti_drop' => ['📋 Bukti Drop Ekspedisi', url('kirim/bukti_drop'), 0],
    'ongkir'     => ['💰 Laporan Ongkir (Non-Paxel)', url('kirim/ongkir'), 0],
];
?>
<nav class="tab-kirim" aria-label="Menu pengiriman">
  <?php foreach ($tabs as $k => [$lbl, $href, $n]): ?>
    <a href="<?= e($href) ?>" class="<?= ($tab ?? '') === $k ? 'aktif' : '' ?>"><?= e($lbl) ?><?php if ($n): ?> <span class="badge-nav" title="saldo belum diisi"><?= $n ?></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
