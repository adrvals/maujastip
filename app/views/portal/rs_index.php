<?php
/** Etalase Ready Stock (publik). $aktif, $q, $urut, $rows, $voucher, $cid, $mode, $jmlKeranjang */
$brand = Settings::get('business_name');
$tripNama = $mode['trip']['name'] ?? '';
?>
<section class="phero"><div class="w"><div>
  <span class="eb">READY STOCK</span>
  <h1>Siap kirim, tanpa nunggu trip</h1>
  <p class="muted" style="margin:0;max-width:600px">Barang pilihan <?= e($brand) ?> yang sudah ada di tangan kami. Pilih, masukkan keranjang, selesai.</p></div>
  <div class="kjwrap" aria-hidden="true"><?= Kenji::gambar('jempol', 150, '', true) ?></div></div></section>

<div class="w rs-wrap">
  <div class="rs-info kartu <?= $mode['mode'] === 'trip' ? 'trip' : '' ?>">
    <?php if ($mode['mode'] === 'trip'): ?>
      <span class="rs-ic">✈️</span><div><b>Lagi ada trip<?= $tripNama !== '' ? ' ' . e($tripNama) : '' ?></b><span class="muted"> — pesanan Ready Stock langsung di-keep untukmu dan <b>digabung ke invoice trip-mu</b> (satu total, satu pembayaran, dikirim bareng).</span></div>
    <?php else: ?>
      <span class="rs-ic">📦</span><div><b>Pesanan dikonfirmasi admin dulu</b><span class="muted">, lalu kamu punya <b><?= ReadyStock::bayarTeks() ?></b> untuk membayar. Barang di-keep begitu kamu pesan.</span></div>
    <?php endif; ?>
  </div>
  <?php foreach (array_slice($voucher, 0, 1) as $v): ?>
    <div class="rs-voucher kartu"><span class="rs-ic">🎟️</span><div><b>Pembeli pertama dapat voucher <?= e(Voucher::ringkas($v)) ?></b> <span class="muted">· <?= e($v['name']) ?></span></div><a class="btn u k" href="<?= e(url('portal') . '#cek') ?>">Klaim</a></div>
  <?php endforeach; ?>

  <form class="rs-alat" method="get" action="<?= e(url()) ?>" role="search">
    <input type="hidden" name="r" value="rs">
    <input type="search" name="q" value="<?= e($q) ?>" maxlength="80" placeholder="Cari barang…" aria-label="Cari barang">
    <select name="urut" aria-label="Urutkan" onchange="this.form.submit()">
      <option value="terbaru"<?= $urut === 'terbaru' ? ' selected' : '' ?>>Terbaru</option>
      <option value="murah"<?= $urut === 'murah' ? ' selected' : '' ?>>Harga terendah</option>
      <option value="mahal"<?= $urut === 'mahal' ? ' selected' : '' ?>>Harga tertinggi</option>
    </select>
    <button class="btn u k" type="submit">Cari</button>
    <?php if ($cid): ?><a class="btn p k" href="<?= e(url('rs/pesanan')) ?>">Pesananku</a><?php endif; ?>
    <a class="btn p k rs-kr" href="<?= e(url('rs/keranjang')) ?>">🛒 Keranjang<?php if ($jmlKeranjang): ?> <em><?= (int)$jmlKeranjang ?></em><?php endif; ?></a>
  </form>

  <?php if (!$aktif): ?>
    <div class="kartu rs-kosong"><div class="big">🔒</div><h3>Ready Stock sedang ditutup sementara</h3><p class="muted">Kabar terbaru ada di grup &amp; Instagram kami ya.</p></div>
  <?php elseif (!$rows): ?>
    <div class="kartu rs-kosong"><div class="big">🛍️</div><h3><?= $q !== '' ? 'Barang tidak ketemu' : 'Belum ada barang Ready Stock' ?></h3><p class="muted"><?= $q !== '' ? 'Coba kata lain.' : 'Barang lebihan dari trip akan tampil di sini. Cek lagi nanti ya!' ?></p></div>
  <?php else: ?>
    <div class="rsk-grid"><?php foreach ($rows as $s) View::partial('portal/_rs_kartu', ['s' => $s]); ?></div>
  <?php endif; ?>
</div>
