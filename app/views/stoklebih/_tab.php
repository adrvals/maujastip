<?php /** Tab Stok lebih: $aktif = 'keputusan' | 'fisik' */ $aktif = $aktif ?? 'keputusan'; ?>
<nav class="tab-lebihan" aria-label="Lebihan barang">
  <a href="<?= e(url('stoklebih')) ?>" class="<?= $aktif === 'keputusan' ? 'on' : '' ?>">Perlu diputuskan<?php if (!empty($nMenunggu)): ?> <b><?= (int)$nMenunggu ?></b><?php endif; ?></a>
  <a href="<?= e(url('stoklebih/fisik')) ?>" class="<?= $aktif === 'fisik' ? 'on' : '' ?>">Stok fisik &amp; Ready Stock</a>
</nav>
