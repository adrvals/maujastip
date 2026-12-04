<?php
/** Kartu satu barang Ready Stock di etalase. $s = baris stok_fisik + ['h' => ReadyStock::harga()] */
$h = $s['h']; $sisa = (int)$s['qty']; $habis = $sisa < 1;
$link = url('rs/produk', ['id' => $s['id']]);
?>
<article class="rsk<?= $habis ? ' habis' : '' ?>">
  <a class="rsk-foto" href="<?= e($link) ?>" aria-label="<?= e($s['item_name']) ?>">
    <?php if (!empty($s['photo'])): ?><img src="<?= e(Util::asset($s['photo'])) ?>" alt="<?= e($s['item_name']) ?>" loading="lazy"><?php else: ?><span class="rsk-nofoto" aria-hidden="true">📦</span><?php endif; ?>
    <?php if ($h['sale'] && !$habis): ?><span class="rsk-pita sale">−<?= (int)$h['persen'] ?>%</span><?php endif; ?>
    <?php if ($habis): ?><span class="rsk-pita habis">HABIS</span>
    <?php elseif ($sisa <= 5): ?><span class="rsk-pita sisa">Stok tinggal <?= $sisa ?></span><?php endif; ?>
  </a>
  <?php if (Chat::aktif()): ?><a class="rsk-tanya" href="<?= e(url('rs/tanya', ['id' => $s['id']])) ?>" data-chat-rs="<?= (int)$s['id'] ?>" aria-label="Tanya <?= e(Chat::nama()) ?> soal <?= e($s['item_name']) ?>" title="Tanya <?= e(Chat::nama()) ?>">💬</a><?php endif; ?>
  <div class="rsk-isi">
    <a class="rsk-nama" href="<?= e($link) ?>"><?= e($s['item_name']) ?></a>
    <div class="rsk-harga"><b><?= e(Util::rp($h['harga'])) ?></b><?php if ($h['sale']): ?><s><?= e(Util::rp($h['coret'])) ?></s><?php endif; ?></div>
    <small class="rsk-sat muted"><?= e(ReadyStock::satuanTeks($s)) ?></small>
    <?php if ($h['sale'] && $h['sampai'] !== '' && !$habis): ?><small class="rsk-hitung" data-sale="<?= e(date('c', strtotime($h['sampai']))) ?>">Sale berakhir…</small><?php endif; ?>
    <?php if (!$habis): ?>
    <form method="post" action="<?= e(url('rs/tambah')) ?>"><?= Util::csrfField() ?>
      <input type="hidden" name="stok_id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="qty" value="1">
      <button class="btn u k" type="submit">+ Keranjang</button>
    </form>
    <?php else: ?><a class="btn p k" href="<?= e($link) ?>">🔔 Kabari saya</a><?php endif; ?>
  </div>
</article>
