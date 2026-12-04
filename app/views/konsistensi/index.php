<?php /** $hasil, $detik */
$salah = count(array_filter($hasil, fn($h) => $h['status'] === 'salah'));
$info = count(array_filter($hasil, fn($h) => $h['status'] === 'info'));
?>
<div class="page-head"><h1>Cek konsistensi</h1>
  <span class="badge <?= $salah ? 'b-merah' : 'b-hijau' ?>"><?= $salah ? $salah . ' pemeriksaan bermasalah' : 'Semua angka cocok ✓' ?></span>
  <?php if ($info): ?><span class="badge b-kuning"><?= $info ?> perlu perhatian</span><?php endif; ?>
</div>
<p class="muted" style="margin-top:-6px">Memeriksa bahwa angka di <b>Order, Daftar belanja, Packing, Invoice, Stok lebih</b> saling berkaitan dan sama. Halaman ini hanya membaca; tombol <i>Perbaiki</i> menghitung ulang dari data asli
  (barang, pembayaran) — tidak pernah mengarang angka. Diperiksa dalam <?= number_format($detik, 2, ',', '.') ?> detik.</p>
<?php foreach ($hasil as $h): $m = $h['status']; ?>
<div class="card" style="margin-bottom:10px"><div class="bd">
  <div class="row" style="gap:10px;align-items:center;flex-wrap:wrap">
    <span class="badge <?= $m === 'ok' ? 'b-hijau' : ($m === 'info' ? 'b-kuning' : 'b-merah') ?>"><?= $m === 'ok' ? '✓ cocok' : ($m === 'info' ? '! ' . (int)$h['n'] : '✗ ' . (int)$h['n']) ?></span>
    <b><?= e($h['judul']) ?></b>
    <?php if ($m !== 'ok' && $h['perbaiki']): ?>
      <form method="post" action="<?= e(url('konsistensi/perbaiki')) ?>" style="margin-left:auto" data-noguard><?= Util::csrfField() ?><input type="hidden" name="kode" value="<?= e($h['perbaiki']) ?>">
        <button class="btn sm" type="submit">Perbaiki</button></form>
    <?php endif; ?>
    <?php if ($m !== 'ok' && $h['link']): ?><a class="btn sm ghost" href="<?= e(url($h['link'][0])) ?>"><?= e($h['link'][1]) ?></a><?php endif; ?>
  </div>
  <?php if ($h['info'] !== ''): ?><div class="muted" style="font-size:.84rem;margin-top:4px"><?= e($h['info']) ?></div><?php endif; ?>
  <?php if ($h['contoh']): ?><ul style="margin:8px 0 0 18px;font-size:.84rem"><?php foreach ($h['contoh'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?>
    <?php if ($h['n'] > count($h['contoh'])): ?><li class="muted">…dan <?= (int)($h['n'] - count($h['contoh'])) ?> lainnya</li><?php endif; ?></ul><?php endif; ?>
</div></div>
<?php endforeach; ?>
