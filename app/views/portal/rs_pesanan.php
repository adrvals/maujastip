<?php
/** Pesanan Ready Stock milik customer. $daftar (list) atau $rs (detail), $cid */
$ST = ['menunggu_admin' => ['Menunggu konfirmasi admin', 'wait'], 'menunggu_bayar' => ['Menunggu pembayaran', 'wait'], 'dikeep' => ['Di-keep untukmu', 'ok'],
       'lunas' => ['Lunas', 'ok'], 'ditolak' => ['Ditolak', 'bad'], 'kedaluwarsa' => ['Kedaluwarsa', 'bad'], 'batal' => ['Dibatalkan', 'bad']];
$wa = Settings::get('wa_admin');
?>
<section class="phero"><div class="w"><div><span class="eb">READY STOCK</span><h1><?= $rs ? 'Pesanan ' . e($rs['kode']) : 'Pesanan Ready Stock-ku' ?></h1></div></div></section>
<div class="w rs-wrap">
<?php if ($rs): [$stl, $kls] = $ST[$rs['status']] ?? [$rs['status'], 'wait']; $inv = $rs['invoice'] ?? null; ?>
  <div class="kartu rs-det">
    <div class="rs-kepala"><span class="stbadge <?= $kls ?>"><?= e($stl) ?></span><small class="muted"><?= e(Util::fmtDateTime($rs['created_at'])) ?></small></div>
    <?php foreach ($rs['items'] as $it): ?><div class="rs-baris r<?= !empty($it['batal']) ? ' batal' : '' ?>"><span class="nm"><b><?= e($it['item_name']) ?></b><small class="muted"><?= (int)$it['qty'] ?> × <?= e(Util::rp($it['harga'])) ?><?= !empty($it['batal']) ? ' · dibatalkan' : '' ?></small></span><b class="hrg"><?= e(Util::rp($it['subtotal'])) ?></b></div><?php endforeach; ?>
    <div class="rs-total in"><span>Total barang</span><b><?= e(Util::rp($rs['total'])) ?></b></div>
    <?php if ($rs['status'] === 'menunggu_admin'): ?><p class="muted">Admin akan mengonfirmasi pesananmu. Barang sudah di-keep. Batas tunggu konfirmasi: <?= e(Util::fmtDateTime($rs['admin_batas'])) ?>.</p>
    <?php elseif ($rs['status'] === 'menunggu_bayar'): ?><div class="rs-peringatan">⏰ Bayar dalam <b><?= e(ReadyStock::sisaWaktu($rs['expires_at'])) ?></b> (sebelum <?= e(Util::fmtDateTime($rs['expires_at'])) ?>), kalau tidak stok kembali dijual.</div>
    <?php elseif ($rs['status'] === 'dikeep'): ?><p class="muted"><?= $rs['mode'] === 'trip' ? 'Barang ini ikut di invoice trip-mu (di bawah garis "Ready Stock"). Bayar bersama tagihan trip.' : 'Barang di-keep untukmu.' ?></p>
    <?php elseif (in_array($rs['status'], ['ditolak', 'kedaluwarsa', 'batal'], true) && $rs['batal_alasan']): ?><p class="muted">Alasan: <?= e($rs['batal_alasan']) ?></p><?php endif; ?>
    <div class="rs-aksi">
      <?php if ($inv): ?><a class="btn u" href="<?= e(url('portal/invoices', ['cid' => (int)$rs['customer_id']])) ?>">Lihat / bayar invoice <?= e($inv['number']) ?></a><?php endif; ?>
      <?php if (in_array($rs['status'], ['menunggu_admin', 'menunggu_bayar', 'dikeep'], true) && !($inv && (float)$inv['paid'] > 0)): ?>
        <form method="post" action="<?= e(url('rs/batal')) ?>" onsubmit="return confirm('Batalkan pesanan ini?')"><?= Util::csrfField() ?><input type="hidden" name="kode" value="<?= e($rs['kode']) ?>"><button class="btn p" type="submit">Batalkan pesanan</button></form>
      <?php endif; ?>
      <a class="btn p" href="<?= e(url('rs/pesanan')) ?>">Semua pesanan</a>
    </div>
  </div>
<?php elseif (!$daftar): ?>
  <div class="kartu rs-kosong"><div class="big">🛍️</div><h3>Belum ada pesanan Ready Stock</h3><a class="btn u" href="<?= e(url('rs')) ?>">Lihat Ready Stock</a></div>
<?php else: foreach ($daftar as $r): [$stl, $kls] = $ST[$r['status']] ?? [$r['status'], 'wait']; ?>
  <a class="kartu rs-lst" href="<?= e(url('rs/pesanan', ['kode' => $r['kode']])) ?>">
    <span><b class="mono"><?= e($r['kode']) ?></b><small class="muted"><?= e(Util::fmtDateTime($r['created_at'])) ?> · <?= count($r['items']) ?> barang</small></span>
    <span class="stbadge <?= $kls ?>"><?= e($stl) ?></span><b><?= e(Util::rp($r['total'])) ?></b></a>
<?php endforeach; endif; ?>
  <p class="muted" style="margin-top:14px"><a href="<?= e(url('rs')) ?>">← Kembali ke Ready Stock</a></p>
</div>
