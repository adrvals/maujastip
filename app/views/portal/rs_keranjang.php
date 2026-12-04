<?php /** Keranjang Ready Stock. $isi = ReadyStock::isiKeranjang() */ ?>
<section class="phero"><div class="w"><div><span class="eb">READY STOCK</span><h1>Keranjang</h1></div></div></section>
<div class="w rs-wrap">
  <?php foreach ($isi['masalah'] as $m): ?><div class="rs-peringatan"><?= e($m) ?></div><?php endforeach; ?>
  <?php if (!$isi['baris']): ?>
    <div class="kartu rs-kosong"><div class="big">🛒</div><h3>Keranjangmu masih kosong</h3><p class="muted">Yuk pilih barang dulu.</p><a class="btn u" href="<?= e(url('rs')) ?>">Lihat Ready Stock</a></div>
  <?php else: ?>
  <form method="post" action="<?= e(url('rs/keranjang')) ?>" class="rs-krj"><?= Util::csrfField() ?>
    <input type="hidden" name="aksi" value="simpan">
    <div class="kartu"><?php foreach ($isi['baris'] as $b): $s = $b['s']; $maks = max(1, min(ReadyStock::maksQty(), (int)$s['qty'])); ?>
      <div class="rs-baris">
        <a class="th" href="<?= e(url('rs/produk', ['id' => $s['id']])) ?>"><?php if (!empty($s['photo'])): ?><img src="<?= e(Util::asset($s['photo'])) ?>" alt="" loading="lazy"><?php else: ?>📦<?php endif; ?></a>
        <div class="nm"><a href="<?= e(url('rs/produk', ['id' => $s['id']])) ?>"><b><?= e($s['item_name']) ?></b></a>
          <small class="muted"><?= e(Util::rp($b['harga'])) ?> · <?= e(ReadyStock::satuanTeks($s)) ?><?php if ($s['h']['sale']): ?> · <s><?= e(Util::rp($s['h']['coret'])) ?></s><?php endif; ?></small>
          <?php if ((int)$s['qty'] <= 5): ?><small class="rs-tipis">Stok tinggal <?= (int)$s['qty'] ?></small><?php endif; ?></div>
        <div class="qty" data-qty><button type="button" data-kurang aria-label="Kurangi">−</button><input type="number" name="qty[<?= (int)$s['id'] ?>]" value="<?= (int)$b['qty'] ?>" min="0" max="<?= $maks ?>" inputmode="numeric" aria-label="Jumlah <?= e($s['item_name']) ?>"><button type="button" data-tambah aria-label="Tambah">+</button></div>
        <b class="hrg"><?= e(Util::rp($b['subtotal'])) ?></b>
        <button class="rs-x" type="submit" form="rs-hapus-<?= (int)$s['id'] ?>" aria-label="Hapus <?= e($s['item_name']) ?>">✕</button>
      </div>
    <?php endforeach; ?></div>
    <div class="kartu rs-total"><span>Total (<?= (int)$isi['jumlah'] ?> barang)</span><b><?= e(Util::rp($isi['total'])) ?></b>
      <small class="muted">Ongkir &amp; potongan voucher dihitung di invoice.</small></div>
    <div class="rs-aksi"><a class="btn p" href="<?= e(url('rs')) ?>">← Lanjut belanja</a><button class="btn p" type="submit">Perbarui jumlah</button><button class="btn u" type="submit" name="lanjut" value="1">Checkout →</button></div>
  </form>
  <?php foreach ($isi['baris'] as $b): ?>
  <form id="rs-hapus-<?= (int)$b['s']['id'] ?>" method="post" action="<?= e(url('rs/keranjang')) ?>"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="stok_id" value="<?= (int)$b['s']['id'] ?>"></form>
  <?php endforeach; ?>
  <?php endif; ?>
</div>
