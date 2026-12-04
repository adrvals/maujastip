<?php
/** Tukar Poin (publik). $aktif, $cid, $hadiah, $info, $rpPerPoin, $masa */
$brand = Settings::get('business_name');
$per10 = (int)round(10000 / max(1, $rpPerPoin));
?>
<section class="phero"><div class="w"><div>
  <span class="eb">POIN &amp; HADIAH</span>
  <h1>Belanja jastip, dapat poin, tukar hadiah 🎁</h1>
  <p class="muted" style="margin:0;max-width:620px">Kumpulkan M-POINT dari belanjamu, lalu tukar dengan voucher, saldo belanja, atau hadiah spesial.</p></div>
  <div class="kjwrap" aria-hidden="true"><?= Kenji::gambar('jempol', 150, '', true) ?></div></div></section>

<div class="w rs-wrap" id="hadiah">
<?php if (!$aktif): ?>
  <div class="kartu rs-kosong"><div class="big">🔒</div><h3>Penukaran poin sedang ditutup sementara</h3></div>
<?php else: ?>
  <?php if ($cid && $info): View::partial('portal/_poin_box', ['info' => $info]); else: ?>
  <div class="kartu poinbox"><div class="pb-atas"><div><b>Punya poin?</b><br><small class="muted">Masuk untuk melihat saldo dan menukar hadiah.</small></div><a class="btn u" href="<?= e(url('portal') . '#cek') ?>">Masuk / Cek Invoice</a></div>
    <small class="muted">Belum punya akun? Cukup berbelanja lewat <a href="<?= e(url('rs')) ?>">Ready Stock</a> atau titip barang lewat admin.</small></div>
  <?php endif; ?>

  <?php if (!$hadiah): ?>
    <div class="kartu rs-kosong"><div class="big">🎁</div><h3>Katalog hadiah segera hadir</h3><p class="muted">Kumpulkan poin dulu ya!</p></div>
  <?php else: ?>
  <div class="rsk-grid hd"><?php foreach ($hadiah as $h):
      $sisaH = Poin::sisaStok($h); $habis = $sisaH === 0; $saldo = (int)($info['bisa_tukar'] ?? ($info['saldo'] ?? 0)); $cukup = $cid && $saldo >= (int)$h['poin']; ?>
    <article class="rsk hadiah<?= $habis ? ' habis' : '' ?>">
      <div class="rsk-foto"><?php if (!empty($h['foto'])): ?><img src="<?= e(Util::asset($h['foto'])) ?>" alt="<?= e($h['nama']) ?>" loading="lazy"><?php else: ?><span class="rsk-nofoto" aria-hidden="true">🎁</span><?php endif; ?>
        <?php if ($habis): ?><span class="rsk-pita habis">HABIS</span><?php elseif ($sisaH !== null && $sisaH <= 5): ?><span class="rsk-pita sisa">Sisa <?= (int)$sisaH ?></span><?php endif; ?></div>
      <div class="rsk-isi">
        <b class="rsk-nama"><?= e($h['nama']) ?></b>
        <?php if (trim((string)$h['deskripsi']) !== ''): ?><small class="muted"><?= e(mb_substr($h['deskripsi'], 0, 140)) ?></small><?php endif; ?>
        <div class="rsk-harga"><b><?= e(Poin::teksSaldo((int)$h['poin'])) ?> poin</b></div>
        <?php if ($habis): ?><button class="btn p k" type="button" disabled>Habis</button>
        <?php elseif (!$cid): ?><a class="btn u k" href="<?= e(url('portal') . '#cek') ?>">Masuk untuk menukar</a>
        <?php elseif (!$cukup): ?><button class="btn p k" type="button" disabled>Kurang <?= e(Poin::teksSaldo((int)$h['poin'] - $saldo)) ?> poin</button>
        <?php else: ?>
        <form method="post" action="<?= e(url('poin/redeem')) ?>" onsubmit="return confirm('Tukar <?= (int)$h['poin'] ?> poin dengan &quot;<?= e(addslashes($h['nama'])) ?>&quot;?')"><?= Util::csrfField() ?>
          <input type="hidden" name="hadiah_id" value="<?= (int)$h['id'] ?>"><button class="btn u k" type="submit">Tukar sekarang</button></form>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?></div>
  <?php endif; ?>

  <div class="kartu poin-cara"><h3>Cara kerjanya</h3><ol>
    <li>Belanja di <?= e($brand) ?> — jastip maupun Ready Stock.</li>
    <li>Poin masuk otomatis begitu tagihan invoicemu Rp 0 — <?= $per10 ?> poin tiap Rp10.000 nilai barang setelah diskon (tanpa ongkir &amp; biaya lain).</li>
    <li>Kalau muncul tagihan baru di invoice yang sudah lunas, poinmu tetap aman dan tetap terlihat, tetapi dikunci (belum bisa ditukar) sampai tagihannya lunas lagi.</li>
    <li>Tukar poin di halaman ini. Hadiah fisik dikirim bersama pesanan terdekatmu.</li>
    <li>Poin yang tidak dipakai hangus <?= (int)$masa ?> hari setelah didapat — kami ingatkan <?= (int)Poin::pengingatHari() ?> hari sebelumnya.</li></ol></div>
<?php endif; ?>
</div>
