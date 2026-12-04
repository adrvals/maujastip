<?php
/**
 * Daftar barang (tag koper) + REKAP BESAR di bawahnya: TOTAL, DIBAYAR, SISA.
 * $inv = hasil InvoiceRepo::full(). Angka diambil apa adanya dari invoice (hasil InvoiceRepo::recalc),
 * tidak dihitung ulang di tampilan supaya selalu sama dengan invoice admin/PDF/gambar.
 */
$tg = Jr::tagihan($inv);
$ditagih = []; $keluar = [];
foreach ($inv['orders'] as $o) { if ((int)$o['takeout'] === 1) $keluar[] = $o; else $ditagih[] = $o; }
$pcs = 0; foreach ($ditagih as $o) $pcs += InvoiceRepo::billedQty($o);
?>
<div class="j-judul"><span>BARANG TITIPAN</span><h2><?= count($ditagih) ?> barang · <?= $pcs ?> pcs</h2></div>
<div class="j-bagasi">
  <?php if (!$ditagih): ?><div class="j-kosong-kecil"><?= $keluar ? 'Semua barang dikeluarkan dari invoice ini (tidak ditagih).' : 'Belum ada barang tercatat pada invoice ini.' ?></div><?php endif; ?>
  <?php [, , $rsSub] = InvoiceRepo::pisahRs($inv['orders']); $rsMulai = false;
  $daftarItem = array_merge($ditagih, $keluar);
  usort($daftarItem, fn($a, $b) => (int)($a['rs'] ?? 0) <=> (int)($b['rs'] ?? 0));
  foreach ($daftarItem as $n => $o): [$kls, $lbl, $ket] = Jr::statusBarang($o); $q = InvoiceRepo::billedQty($o); ?>
    <?php if (!$rsMulai && (int)($o['rs'] ?? 0) === 1): $rsMulai = true; ?><div class="rs-pisah"><span>✦ Ready Stock</span><b>Subtotal <?= rp($rsSub) ?></b></div><?php endif; ?>
    <div class="j-tag <?= $kls ?>">
      <span class="lubang" aria-hidden="true"></span>
      <i><?= $n + 1 ?></i>
      <div><b><?= e($o['item_name']) ?></b>
        <small><?= e($ket) ?><?= $o['notes'] ? ' · ' . e($o['notes']) : '' ?></small></div>
      <em><?= e($lbl) ?></em>
      <strong><?= !empty($o['tidak_ada']) ? rp(0) : ((int)$o['takeout'] === 1 ? '—' : rp($o['subtotal'])) ?><small><?= !empty($o['tidak_ada']) ? (int)$o['qty'] . ' dipesan' : $q . ' × ' . rp($o['unit_price']) ?></small></strong>
    </div>
  <?php endforeach; ?>
</div>

<div class="j-rekap" id="rekap">
  <div class="baris"><span>Subtotal barang</span><b><?= rp($inv['item_total']) ?></b></div>
  <?php if (abs((float)$inv['extra_fee']) > 0.5): ?><div class="baris"><span>Biaya tambahan<?= $inv['extra_note'] ? ' · ' . e($inv['extra_note']) : '' ?></span><b>+ <?= rp($inv['extra_fee']) ?></b></div><?php endif; ?>
  <?php if (abs((float)($inv['voucher_discount'] ?? 0)) > 0.5): ?><div class="baris"><span>🎟️ Voucher<?= !empty($inv['voucher_nama']) ? ' · ' . e($inv['voucher_nama']) : '' ?></span><b>− <?= rp($inv['voucher_discount']) ?></b></div><?php endif; ?>
  <?php foreach (($inv['hadiah'] ?? []) as $hd): ?><div class="baris"><span>🎁 Hadiah: <?= e((string)$hd['hadiah_nama']) ?></span><b>Gratis</b></div><?php endforeach; ?>
  <?php if (abs((float)$inv['discount']) > 0.5): ?><div class="baris"><span>Diskon / pengurangan<?= $inv['discount_note'] ? ' · ' . e($inv['discount_note']) : '' ?></span><b>− <?= rp($inv['discount']) ?></b></div><?php endif; ?>
  <?php if (abs((float)$inv['prev_balance']) > 0.5): ?><div class="baris"><span>Tagihan sebelumnya</span><b><?= (float)$inv['prev_balance'] < 0 ? '− ' . rp(-(float)$inv['prev_balance']) : '+ ' . rp($inv['prev_balance']) ?></b></div><?php endif; ?>
  <div class="besar">
    <div class="t"><small>Total tagihan</small><b><?= rp($inv['total']) ?></b></div>
    <div class="d"><small>Sudah dibayar</small><b><?= rp($inv['paid']) ?></b></div>
    <div class="s <?= $tg['lunas'] ? 'lunas' : '' ?>"><small><?= e($tg['label']) ?> · <?= e($tg['ket']) ?></small><b><?= e($tg['nilai']) ?></b></div>
  </div>
</div>
