<?php /** $c, $saldo, $riwayat, $lot */
$n = fn($x) => number_format((int)$x, 0, ',', '.');
?>
<div class="page-head"><h1>Poin — <?= e($c['invoice_name']) ?></h1><a class="btn ghost" href="<?= e(url('poinadmin', ['tab' => 'saldo'])) ?>">← Kembali</a></div>
<div class="grid g2">
  <div class="card"><div class="bd"><small class="muted">Saldo poin</small><div style="font-size:2rem;font-weight:800;<?= $saldo < 0 ? 'color:#c0392b' : '' ?>"><?= $n($saldo) ?></div>
    <?php if ($saldo < 0): ?><small class="muted">Minus karena poin yang sudah terpakai ditarik lagi (mis. pembayaran dibatalkan). Otomatis menutup dari poin berikutnya.</small><?php endif; ?></div></div>
  <div class="card"><div class="hd"><h3>Sesuaikan poin manual</h3></div><div class="bd">
    <form method="post" action="<?= e(url('poinadmin/manual')) ?>" class="grid g2"><?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
      <div class="field"><label>Jumlah</label><input name="jumlah" inputmode="numeric" required></div>
      <div class="field"><label>Arah</label><select name="arah"><option value="tambah">Tambah</option><option value="kurang">Kurangi</option></select></div>
      <div class="field" style="grid-column:1/-1"><label>Alasan (tercatat di riwayat)</label><input name="alasan" required maxlength="200" placeholder="mis. kompensasi keterlambatan"></div>
      <div><button class="btn sm" type="submit">Simpan</button></div></form></div></div>
</div>
<?php if ($lot): ?><div class="card" style="margin-top:12px"><div class="hd"><h3>Poin yang masih ada (urut paling cepat hangus)</h3></div><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Asal</th><th class="num">Sisa</th><th>Berlaku sampai</th></tr></thead><tbody>
  <?php foreach ($lot as $l): ?><tr><td><?= e($l['catatan'] ?: $l['sumber']) ?></td><td class="num"><?= $n($l['sisa']) ?></td><td><?= $l['expires_at'] ? e(Util::fmtDate($l['expires_at'])) : '—' ?></td></tr><?php endforeach; ?></tbody></table></div></div></div><?php endif; ?>
<div class="card" style="margin-top:12px"><div class="hd"><h3>Riwayat</h3></div><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Waktu</th><th>Jenis</th><th>Catatan</th><th class="num">Poin</th><th>Oleh</th></tr></thead><tbody>
  <?php foreach ($riwayat as $r): ?><tr><td><small><?= e(Util::fmtDateTime($r['created_at'])) ?></small></td><td><?= e(Poin::JENIS[$r['jenis']] ?? $r['jenis']) ?></td><td><?= e($r['catatan']) ?></td><td class="num"><b><?= (int)$r['delta'] > 0 ? '+' : '' ?><?= $n($r['delta']) ?></b></td><td><small class="muted"><?= e($r['oleh']) ?></small></td></tr><?php endforeach; ?>
  <?php if (!$riwayat): ?><tr><td colspan="5" class="empty">Belum ada riwayat.</td></tr><?php endif; ?></tbody></table></div></div></div>
