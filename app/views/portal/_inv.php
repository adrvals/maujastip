<?php
/**
 * Kartu invoice (tema Soft Clarity, sesuai draft): nomor & status, TOTAL / SUDAH DIBAYAR / SISA,
 * perjalanan barang, daftar barang, lalu rekap total besar di bawah daftar barang.
 * $inv = hasil InvoiceRepo::full(); $link = true di dashboard (ada tombol ke rincian).
 * Angka diambil apa adanya dari invoice (hasil InvoiceRepo::recalc) supaya selalu sama dengan invoice admin/PDF/gambar.
 */
$link = !empty($link);
$tg = Jr::tagihan($inv);
$langkah = Jr::langkah($inv, $inv['orders']);
$okN = 0; foreach ($langkah as $l) if ($l[2] === 'ok') $okN++;
$jmlLangkah = max(2, count($langkah));
$maju = round(min(76, max(0, $okN - 1) * (76 / ($jmlLangkah - 1))), 1) . '%';
$ditagih = []; $keluar = [];
foreach ($inv['orders'] as $o) { if ((int)$o['takeout'] === 1) $keluar[] = $o; else $ditagih[] = $o; }
$ikonBarang = ['📦'];
// nomor resi (pengiriman J&T / Paxel / CO Shopee) — hanya yang sudah punya nomor
$resi = Resi::untukInvoice((int)$inv['id']);
?>
<div class="kartu inv">
  <div class="atas"><div><span class="eb"><?= $link ? 'INVOICE TERBARU' : 'INVOICE' ?></span><div class="no mono"><?= e($inv['number']) ?></div>
    <small class="muted"><?= !empty($inv['trip']['name']) ? '🌏 ' . e($inv['trip']['name']) : e(Periods::label($inv['period'])) ?></small></div>
    <span class="stbadge <?= $tg['lunas'] ? 'lunas' : '' ?>"><?= $tg['lunas'] ? 'Lunas' : ((float)$inv['balance'] > 0.5 ? 'Belum lunas' : e(Util::statusLabel($inv['status']))) ?></span></div>

  <?php
  $cidInv = (int)($inv['customer_id'] ?? ($c['id'] ?? 0));
  $lebihInvNominal = max((float)($saldoTrip ?? 0), (float)$inv['paid'] - (float)$inv['total']);
  $adaSaldoLebihInv = ($tg['label'] === 'Lebih bayar' || $lebihInvNominal > 0.5) && $cidInv > 0;
  ?>
  <div class="angka"><div class="tot"><span>Total</span><b><?= rp($inv['total']) ?></b></div><div class="byr"><span>Sudah dibayar</span><b><?= rp($inv['paid']) ?></b></div>
    <div class="sisa <?= $tg['lunas'] ? 'lunas' : '' ?><?= $adaSaldoLebihInv ? ' sisa-interaktif' : '' ?>">
      <span class="sisa-kiri">
        <span><?= e($tg['label'] === 'Lebih bayar' ? 'Lebih bayar' : ($adaSaldoLebihInv ? 'Lebih bayar' : $tg['label'])) ?></span>
        <b><?= e($tg['label'] === 'Lebih bayar' ? $tg['nilai'] : ($adaSaldoLebihInv ? rp($lebihInvNominal) : $tg['nilai'])) ?></b>
      </span>
      <?php if ($adaSaldoLebihInv): ?>
        <a class="sisa-opsi-btn" href="<?= e(url('portal/akun', ['cid' => $cidInv]) . '#saldo-lebih') ?>">Kelola →</a>
      <?php endif; ?>
    </div>
  </div>

  <?php /* v41: 3 tahap bersih: Order dicatat -> Dikemas -> Dikirim */ ?>
  <ol class="jalan jalan-3" style="--maju:<?= $maju ?>"><?php foreach ($langkah as $i => [$l, $ket, $s]):
      $kt = $i === ($jmlLangkah - 1)
          ? (in_array($ket, ['menunggu', 'Sudah dikirim', 'sudah dikirim'], true) ? '' : (string)$ket)
          : (in_array($ket, ['Menunggu', 'menunggu'], true) ? '' : (string)$ket);
  ?><li class="<?= $s ?>"><i><?= $s === 'ok' ? '✓' : $i + 1 ?></i><span class="jt"><b><?= e($l) ?></b><?php if ($kt !== ''): ?><small><?= e($kt) ?></small><?php endif; ?></span></li><?php endforeach; ?></ol>
  <?php
  // v28: Kotak Nomor Resi & Lacak Paket HANYA muncul apabila admin sudah menginput nomor resi ($resi tidak kosong).
  // Apabila belum ada resi, sama sekali tidak dirender agar tidak memakan ruang ke bawah.
  if ($resi):
    // v29: alamat halaman lacak resmi tiap kurir. Situs kurir tidak menerima nomor resi lewat tautan,
    // jadi nomor resi disalin otomatis saat tombol diketuk, lalu tinggal ditempel di halaman kurir.
    $lacakInfo = static fn(string $kurir, string $no): array => Resi::lacak($kurir, $no);
    $adaJnt = false;
  ?>
  <div class="resi-box"><b><?= Jr::ikon('truk') ?> Nomor resi &amp; lacak pengirimanmu</b>
    <?php foreach ($resi as [$kurir, $no]): [$uLacak, $kodeKurir] = $lacakInfo((string)$kurir, (string)$no); if ($kodeKurir === 'J&T') $adaJnt = true; ?>
      <div class="resi">
        <div class="resi-info">
          <span class="resi-kurir"><?= e($kurir) ?></span>
          <span class="resi-titik" aria-hidden="true">·</span>
          <b class="mono resi-no"><?= e($no) ?></b>
        </div>
        <div class="resi-aksi">
          <button type="button" class="resi-btn-salin" data-copy="<?= e($no) ?>" aria-label="Salin nomor resi"><?= Jr::ikon('salin') ?> Salin</button>
          <?php if ($uLacak !== ''): ?><a class="lacak-btn" href="<?= e($uLacak) ?>" target="_blank" rel="noopener noreferrer" data-lacak="<?= e($no) ?>">🔍 Lacak Paket</a><?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <small class="muted">Ketuk <b>Lacak Paket</b> — nomor resi otomatis tersalin &amp; halaman pelacakan kurir terbuka. Tempel nomornya di kolom pencarian kurir.<?php if ($adaJnt): ?> Di J&amp;T, kalau diminta, isi <b>4 digit terakhir nomor HP penerima</b>.<?php endif; ?></small>
    <?php // v30 #24: tombol "Paket sudah diterima" → lalu ajakan memberi ulasan
    if (!empty($inv['diterima_at'])): ?><div class="terima-box"><span class="terima-ok">✓ Paket diterima <?= e(Util::fmtDate(substr((string)$inv['diterima_at'], 0, 10))) ?></span></div>
    <?php elseif (PaketDiterima::bisa($inv) && portal_verified((int)$inv['customer_id'])): ?>
      <form method="post" action="<?= e(url('portal/terima')) ?>" class="terima-box"><?= Util::csrfField() ?>
        <input type="hidden" name="cid" value="<?= (int)$inv['customer_id'] ?>"><input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
        <button class="btn u k" type="submit">✅ Paket sudah diterima</button><small class="muted">Ketuk setelah paketmu sampai.</small></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php
  // v28: Baris Foto Bukti Packing HANYA muncul apabila admin sudah mengunggah minimal 1 foto untuk invoice ini.
  // Sebelum ada foto, 100% tersembunyi (0 piksel). Saat ada foto, tampil ringkas 1 baris yang bisa diklik (expand).
  $packingPhotos = class_exists('PackingFoto') ? PackingFoto::untukInvoice((int)$inv['id']) : [];
  if ($packingPhotos):
  ?>
  <details class="packing-foto-box">
    <summary>
      <span>📸 <b>Lihat Foto Bukti Packing Paketmu</b> <small>(<?= count($packingPhotos) ?> foto)</small></span>
      <span class="pf-buka">Buka Foto ▾</span>
    </summary>
    <div class="pf-isi">
      <small class="muted">Foto barang-barangmu saat disiapkan oleh tim admin sebelum diserahkan ke kurir (klik foto untuk memperbesar):</small>
      <div class="pf-grid">
        <?php foreach ($packingPhotos as $idxPf => $pf):
          $pfLabel = $pf['caption'] ?: ('Foto #' . ($idxPf + 1));
        ?>
          <a class="pf-item" href="<?= e(Util::asset($pf['photo'])) ?>" data-pf-popup="<?= e(Util::asset($pf['photo'])) ?>" data-pf-caption="<?= e($pfLabel) ?>">
            <img src="<?= e(Util::asset($pf['photo'])) ?>" alt="Bukti packing <?= $idxPf + 1 ?>" loading="lazy">
            <span><?= e($pfLabel) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </details>
  <?php endif; ?>

  <?php if (!$ditagih && !$keluar): ?><p class="muted" style="padding:10px 0">Belum ada barang tercatat pada invoice ini.</p><?php endif; ?>
  <?php [, , $rsSub] = InvoiceRepo::pisahRs($inv['orders']); $rsMulai = false;
  $daftarItem = array_merge($ditagih, $keluar);
  usort($daftarItem, fn($a, $b) => (int)($a['rs'] ?? 0) <=> (int)($b['rs'] ?? 0));   // stabil di PHP 8: barang biasa dulu, Ready Stock di bawah garis
  // v1.9.3: barang yang "tidak ada/kosong" tidak lagi ikut daftar utama — dipisah ke bagian sendiri yang bisa dibuka/ditutup
  $utama = []; $tidakAda = [];
  foreach ($daftarItem as $o) { if (!empty($o['tidak_ada']) || ((int)$o['takeout'] !== 1 && Jr::statusBarang($o)[0] === 'kosong')) $tidakAda[] = $o; else $utama[] = $o; }
  $barisItem = function (array $o, int $n) use ($inv, $ikonBarang): string {
      [$kls, $lbl, $ket] = Jr::statusBarang($o); $q = InvoiceRepo::billedQty($o);
      ob_start(); ?>
    <div class="item <?= $kls ?>">
      <span class="th"><?php if (!empty($o['photo']) && str_starts_with((string)$o['photo'], 'uploads/')): ?><img src="<?= e(Util::asset($o['photo'])) ?>" alt="<?= e($o['item_name']) ?>" loading="lazy" data-pf-popup="<?= e(Util::asset($o['photo'])) ?>" data-pf-caption="<?= e($o['item_name']) ?>" style="cursor:zoom-in"><?php else: ?><?= $ikonBarang[$n % count($ikonBarang)] ?><?php endif; ?></span>
      <span class="nm" title="<?= e($o['item_name'] . ($o['notes'] ? ' — ' . $o['notes'] : '')) ?>"><b><?= e($o['item_name']) ?></b><small class="ket1"><?= !empty($o['tidak_ada']) ? (int)$o['qty'] . ' pcs dipesan · ' . e($ket) : $q . ' pcs × ' . rp($o['unit_price']) ?><?= $o['notes'] ? ' · ' . e($o['notes']) : '' ?></small></span><?php /* v29: tombol "Beli lagi" dihapus (sering tidak sengaja terpencet). Customer tetap bisa request lewat form Request Barang. */ ?>
      <span class="s <?= $kls ?>"><?= e(mb_convert_case(mb_strtolower($lbl), MB_CASE_TITLE)) ?></span>
      <span class="hrg"><?= !empty($o['tidak_ada']) ? '<small>tidak ditagih</small>' : ((int)$o['takeout'] === 1 || $kls === 'kosong' ? '<small>tidak ditagih</small>' : rp($o['subtotal'])) ?></span>
    </div>
  <?php return (string)ob_get_clean(); };
  $subUtama = 0.0; foreach ($utama as $o) if ((int)$o['takeout'] !== 1) $subUtama += (float)$o['subtotal'];
  ?>
  <?php if ($utama): ?>
  <details class="inv-det"<?= $link ? '' : ' open' ?>><summary>Daftar barang</summary>
  <?php foreach ($utama as $n => $o): ?>
    <?php if (!$rsMulai && (int)($o['rs'] ?? 0) === 1): $rsMulai = true; ?><div class="rs-pisah"><span>✦ Ready Stock</span><b>Subtotal <?= rp($rsSub) ?></b></div><?php endif; ?>
    <?= $barisItem($o, $n) ?>
  <?php endforeach; ?>
  </details>
  <?php endif; ?>
  <?php if ($tidakAda): ?>
  <details class="inv-det inv-tdk"><summary>Barang tidak tersedia <span class="n">(<?= count($tidakAda) ?>)</span><span class="sub">tidak ditagih</span></summary>
    <?php foreach ($tidakAda as $n => $o) echo $barisItem($o, $n); ?>
  </details>
  <?php endif; ?>
  <?php // v30: tombol "Ada yang salah? Tanya …" dihapus — customer bertanya lewat tombol chat (ikon chat) yang sudah ada ?>

  <?php $ada = abs((float)$inv['extra_fee']) > 0.5 || abs((float)$inv['discount']) > 0.5 || abs((float)($inv['voucher_discount'] ?? 0)) > 0.5 || abs((float)$inv['prev_balance']) > 0.5; ?>
  <?php if ($ada): ?><div class="rinci-wrap">
    <div class="rinci"><span>Subtotal barang</span><span><?= rp($inv['item_total']) ?></span></div>
    <?php if (abs((float)$inv['extra_fee']) > 0.5): ?><div class="rinci"><span>🚚 <?= e($inv['extra_note'] ?: 'Biaya Ongkir / Tambahan') ?></span><span>+ <?= rp($inv['extra_fee']) ?></span></div><?php endif; ?>
    <?php if (abs((float)($inv['voucher_discount'] ?? 0)) > 0.5): ?><div class="rinci"><span>🎟️ Voucher<?= !empty($inv['voucher_nama']) ? ' · ' . e($inv['voucher_nama']) : '' ?></span><span>− <?= rp($inv['voucher_discount']) ?></span></div><?php endif; ?>
    <?php if (abs((float)$inv['discount']) > 0.5): ?><div class="rinci"><span>Diskon<?= $inv['discount_note'] ? ' · ' . e($inv['discount_note']) : '' ?></span><span>− <?= rp($inv['discount']) ?></span></div><?php endif; ?>
    <?php if (abs((float)$inv['prev_balance']) > 0.5): ?><div class="rinci"><span>Tagihan sebelumnya</span><span><?= (float)$inv['prev_balance'] < 0 ? '− ' . rp(-(float)$inv['prev_balance']) : '+ ' . rp($inv['prev_balance']) ?></span></div><?php endif; ?>
  </div><?php endif; ?>
  <?php foreach (($inv['cashback'] ?? []) as $cb): if ((float)$cb['claim_amount'] <= 0.5) continue; ?>
    <p class="voucher-info"><?= $cb['claim_status'] === 'selesai'
        ? '🎟️ Cashback <b>' . rp($cb['claim_amount']) . '</b> dari voucher “' . e($cb['name']) . '” sudah masuk ke saldomu.'
        : '🎟️ Voucher “' . e($cb['name']) . '”: cashback <b>' . rp($cb['claim_amount']) . '</b> masuk ke saldomu setelah invoice ini lunas.' ?></p>
  <?php endforeach; ?>
  <?php foreach (($inv['hadiah'] ?? []) as $hd): ?>
    <div class="hadiah-baris"><?php if (!empty($hd['hadiah_foto'])): ?><img src="<?= e(Util::asset((string)$hd['hadiah_foto'])) ?>" alt="" loading="lazy"><?php else: ?><span class="hb-ik" aria-hidden="true">🎁</span><?php endif; ?>
      <span><b>🎁 Hadiah: <?= e((string)$hd['hadiah_nama']) ?></b><small>dari voucher “<?= e($hd['name']) ?>” · ikut dikemas bersama paketmu</small></span><em>Gratis</em></div>
  <?php endforeach; ?>
  <div class="total-bawah" id="rekap"><span>Total tagihan</span><span><?= rp($inv['total']) ?></span></div>
  <?php if ($link): ?><a class="btn p k lihat" href="<?= e(url('portal/invoice', ['id' => $inv['id']])) ?>">Lihat rincian invoice <?= Jr::ikon('panah') ?></a><?php endif; ?>
</div>
