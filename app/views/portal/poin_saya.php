<?php /** Poin Saya. $cid, $c, $info, $riwayat, $tukar, $lot */
$J = Poin::JENIS;
$TS = ['menunggu' => 'Diproses admin', 'selesai' => 'Selesai', 'batal' => 'Dibatalkan'];
?>
<section class="phero">
  <div class="w">
    <div>
      <span class="badge"><i style="background:var(--ok);box-shadow:0 0 0 4px var(--okl)"></i>M-POINT Customer</span>
      <h1 style="margin:10px 0 4px"><?= e($c['invoice_name'] ?? 'Customer') ?></h1>
      <p class="muted" style="margin:0">Ringkasan saldo, masa berlaku, dan riwayat perolehan poin belanjamu.</p>
    </div>
  </div>
</section>
<div class="w rs-wrap">
  <?php View::partial('portal/_poin_box', ['info' => $info]); ?>
  <?php if ($lot): ?>
  <div class="kartu poin-kartu-list">
    <h3 class="poin-kartu-judul">Poin yang kamu punya</h3>
    <?php foreach ($lot as $l): ?>
      <div class="rs-baris r">
        <span class="nm">
          <b><?= e(Poin::teksSaldo((int)$l['sisa'])) ?> poin</b>
          <small class="muted"><?= e($l['catatan'] ?: 'Poin belanja') ?></small>
        </span>
        <small class="muted poin-exp-tgl">berlaku s/d <?= e(Util::fmtDate($l['expires_at'])) ?></small>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($tukar): ?>
  <div class="kartu poin-kartu-list">
    <h3 class="poin-kartu-judul">Penukaran</h3>
    <?php foreach ($tukar as $t): ?>
      <div class="rs-baris r">
        <span class="nm">
          <b><?= e($t['hadiah_nama']) ?></b>
          <small class="muted"><?= e(Util::fmtDateTime($t['created_at'])) ?></small>
        </span>
        <span style="text-align:right">
          <b><?= e(Poin::teksSaldo((int)$t['poin'])) ?> poin</b><br>
          <small class="muted"><?= e($TS[$t['status']] ?? $t['status']) ?></small>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="kartu poin-kartu-list">
    <h3 class="poin-kartu-judul">Riwayat</h3>
    <?php if (!$riwayat): ?>
      <p class="muted" style="padding:4px 18px 16px;margin:0">Belum ada riwayat. Poin pertamamu masuk setelah pembayaran diterima.</p>
    <?php endif; ?>
    <?php foreach ($riwayat as $r): $d = (int)$r['delta']; ?>
      <div class="rs-baris r">
        <span class="nm">
          <b><?= e($J[$r['jenis']] ?? $r['jenis']) ?></b>
          <small class="muted"><?= e($r['catatan']) ?> · <?= e(Util::fmtDateTime($r['created_at'])) ?></small>
        </span>
        <b class="hrg <?= $d >= 0 ? 'plus' : 'min' ?>"><?= $d >= 0 ? '+' : '−' ?><?= e(Poin::teksSaldo(abs($d))) ?></b>
      </div>
    <?php endforeach; ?>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap;padding-top:4px">
    <a class="btn p k" href="<?= e(url('poin/tukar')) ?>">← Katalog Tukar Poin</a>
    <?php if (!empty($cid)): ?><a class="btn u k" href="<?= e(url('portal/invoices', ['cid' => (int)$cid])) ?>">Kembali ke Invoice Saya →</a><?php endif; ?>
  </div>
</div>
