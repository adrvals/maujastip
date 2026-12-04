<?php
/** Tab menu Pengeluaran: Daftar · Pocket Valas · Kartu Kredit. $tab = kunci aktif. */
$ccB = (int)Db::val("SELECT COUNT(*) FROM expenses WHERE sumber = 'cc' AND COALESCE(match_status,'') <> 'cocok'", [], 0);
$tabs = [
    'daftar' => ['Daftar pengeluaran', url('expenses'), 0],
    'pocket' => ['Pocket valas', url('expenses/pocket'), 0],
    'cc'     => ['Cocokkan kartu kredit', url('expenses/cc'), $ccB],
    'mutasi' => ['Mutasi keluar BCA', url('bank', ['direction' => 'DB', 'status' => 'unmatched']), 0],
];
?>
<nav class="tab-kirim" aria-label="Menu pengeluaran">
  <?php foreach ($tabs as $k => [$lbl, $href, $n]): ?>
    <a href="<?= e($href) ?>" class="<?= ($tab ?? '') === $k ? 'aktif' : '' ?>"><?= e($lbl) ?><?php if ($n): ?> <span class="badge-nav"><?= $n ?></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
