<?php
/** Halaman satu barang Ready Stock. $s, $cid, $lain, $link, $peminat, $diKeranjang, $mode */
$h = $s['h']; $sisa = (int)$s['qty']; $habis = $sisa < 1; $maks = max(1, min(ReadyStock::maksQty(), $sisa));
$brand = Settings::get('business_name');
$teksBagi = $s['item_name'] . ' — ' . Util::rp($h['harga']) . ' · Ready Stock ' . $brand;
?>
<div class="w rs-wrap rs-prod">
  <nav class="rs-remah" aria-label="Navigasi"><a href="<?= e(url('rs')) ?>">← Ready Stock</a></nav>
  <div class="rsp-grid">
    <div class="rsp-foto kartu">
      <?php if (!empty($s['photo'])): ?><img src="<?= e(Util::asset($s['photo'])) ?>" alt="<?= e($s['item_name']) ?>"><?php else: ?><span class="rsk-nofoto" aria-hidden="true">📦</span><?php endif; ?>
      <?php if ($h['sale'] && !$habis): ?><span class="rsk-pita sale">−<?= (int)$h['persen'] ?>%</span><?php endif; ?>
    </div>
    <div class="rsp-info">
      <h1><?= e($s['item_name']) ?></h1>
      <div class="rsp-harga"><b><?= e(Util::rp($h['harga'])) ?></b><?php if ($h['sale']): ?><s><?= e(Util::rp($h['coret'])) ?></s><em>Hemat <?= e(Util::rp($h['hemat'])) ?></em><?php endif; ?></div>
      <small class="muted"><?= e(ReadyStock::satuanTeks($s)) ?></small>
      <?php if ($h['sale'] && $h['sampai'] !== '' && !$habis): ?><div class="rsp-sale">⏰ Harga sale berakhir dalam <b data-sale="<?= e(date('c', strtotime($h['sampai']))) ?>">…</b></div><?php endif; ?>
      <div class="rsp-stok <?= $habis ? 'habis' : ($sisa <= 5 ? 'tipis' : '') ?>">
        <?= $habis ? 'Stok habis' : ($sisa <= 5 ? 'Stok tinggal ' . $sisa . ' — buruan!' : 'Tersedia · ' . $sisa . ' ' . ($s['satuan'] === 'pack' ? 'pack' : 'pcs')) ?>
      </div>
      <?php if (trim((string)$s['deskripsi']) !== ''): ?><div class="rsp-desk"><?= nl2br(e($s['deskripsi'])) ?></div><?php endif; ?>

      <?php if (!$habis): ?>
      <form method="post" action="<?= e(url('rs/tambah')) ?>" class="rsp-beli"><?= Util::csrfField() ?>
        <input type="hidden" name="stok_id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="balik" value="produk">
        <div class="qty" data-qty><button type="button" data-kurang aria-label="Kurangi">−</button><input type="number" name="qty" value="1" min="1" max="<?= $maks ?>" inputmode="numeric" aria-label="Jumlah"><button type="button" data-tambah aria-label="Tambah">+</button></div>
        <button class="btn u" type="submit" name="aksi" value="keranjang">+ Keranjang</button>
        <button class="btn p" type="submit" name="aksi" value="beli">Beli sekarang</button>
      </form>
      <?php if ($diKeranjang): ?><small class="muted">Sudah ada <?= (int)$diKeranjang ?> di keranjangmu.</small><?php endif; ?>
      <p class="rs-mode muted"><?= $mode['mode'] === 'trip' ? '✈️ Lagi ada trip — pesananmu langsung di-keep & digabung ke invoice trip-mu.' : '📦 Admin konfirmasi dulu, lalu ada ' . (ReadyStock::bayarTeks()) . ' untuk membayar.' ?></p>
      <?php else: ?>
      <div class="kartu rsp-kabari">
        <b>🔔 Kabari saya kalau ready lagi</b>
        <form class="form" method="post" action="<?= e(url('rs/kabari')) ?>"><?= Util::csrfField() ?>
          <input type="hidden" name="stok_id" value="<?= (int)$s['id'] ?>">
          <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
          <?php if (!$cid): ?>
          <div class="p2"><label for="kb-nama">Nama</label><input id="kb-nama" name="nama" maxlength="100" autocomplete="name"></div>
          <div class="p2"><label for="kb-wa">Nomor WhatsApp *</label><input id="kb-wa" name="wa" type="tel" inputmode="tel" required maxlength="20" placeholder="0812xxxxxxxx" autocomplete="tel"></div>
          <?php endif; ?>
          <button class="btn u" type="submit">Kabari saya</button>
        </form>
        <?php if ($peminat > 0): ?><small class="muted"><?= (int)$peminat ?> orang menunggu barang ini.</small><?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if (Chat::aktif()): ?>
      <a class="btn p rsp-tanya" href="<?= e(url('rs/tanya', ['id' => $s['id']])) ?>" data-chat-rs="<?= (int)$s['id'] ?>">💬 Tanya <?= e(Chat::nama()) ?> soal barang ini</a>
      <?php endif; ?>
      <div class="rsp-bagi">
        <span class="muted">Bagikan:</span>
        <a class="btn p k" target="_blank" rel="noopener" href="<?= e('https://wa.me/?text=' . rawurlencode($teksBagi . ' ' . $link)) ?>">WhatsApp</a>
        <a class="btn p k" target="_blank" rel="noopener" href="<?= e('https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($link)) ?>">Facebook</a>
        <a class="btn p k" target="_blank" rel="noopener" href="<?= e('https://twitter.com/intent/tweet?text=' . rawurlencode($teksBagi) . '&url=' . rawurlencode($link)) ?>">X</a>
        <button class="btn p k" type="button" data-copy="<?= e($link) ?>">Salin tautan</button>
        <button class="btn p k" type="button" data-bagi="<?= e($link) ?>" data-judul="<?= e($teksBagi) ?>" hidden>Bagikan…</button>
      </div>
    </div>
  </div>

  <?php if ($lain): ?>
  <h2 class="rs-h2">Barang lainnya</h2>
  <div class="rsk-grid"><?php foreach ($lain as $x) View::partial('portal/_rs_kartu', ['s' => $x]); ?></div>
  <?php endif; ?>
</div>
