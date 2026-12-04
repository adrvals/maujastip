<?php
/** Kartu "Bayar sisa tagihan" portal (tema Soft Clarity). $nominal = sisa tagihan (boleh null). */
$nominal = isset($nominal) ? (float)$nominal : null;
$rek = preg_replace('/\D/', '', Settings::get('bank_account'));
$qris = Settings::get('qris_path');
// invoice yang sudah lunas / kelebihan bayar tidak punya sisa untuk dibayar: kartu & tombol "Kirim bukti" tidak perlu tampil
if ($nominal !== null && $nominal <= 0.5) return;
?>
<div class="kartu bayarcard" id="bayar"><div class="kop" style="margin-bottom:10px"><span class="ik3d" style="background:radial-gradient(circle at 35% 30%,#fff,#EDEBFF 70%);color:#6C63D9"><?= Jr::ikon('koin') ?></span>
  <div><h3 aria-level="2" style="font-size:1rem">Bayar sisa tagihan</h3><p>Transfer atau scan QRIS, lalu kirim bukti.</p></div></div>
  <?php if ($rek !== ''): ?>
  <div class="rek"><small><?= e(Settings::get('bank_name')) ?> · Rekening resmi</small><div class="no"><span class="mono"><?= e(Jr::rek($rek)) ?></span> <button type="button" title="Salin" aria-label="Salin nomor rekening" data-copy="<?= e($rek) ?>"><?= Jr::ikon('salin') ?></button></div>
    <div class="an">a.n. <?= e(Settings::get('bank_holder')) ?></div></div>
  <?php else: ?><p class="muted" style="font-size:.86rem">Info rekening belum diisi. Tanya admin lewat WhatsApp ya.</p><?php endif; ?>
  <?php if ($qris): ?>
  <a class="qmini" href="<?= e(Util::asset($qris)) ?>" target="_blank" rel="noopener" data-qris><img src="<?= e(Util::asset($qris)) ?>" alt="QRIS" loading="lazy"><span>Atau scan <b>QRIS</b><?= $nominal !== null && $nominal > 0.5 ? ' untuk bayar ' . e(rp($nominal)) : '' ?> · ketuk untuk memperbesar</span></a>
  <?php endif; ?>
  <?php if (!empty($buktiCid)): ?><button class="btn u penuh" type="button" data-buka-bukti style="width:100%;justify-content:center;margin-top:12px"><?= Jr::ikon('unggah') ?> Sudah transfer? Kirim bukti</button><?php endif; ?>
  <p class="aman"><?= Jr::ikon('tameng') ?> <span><?= e(Settings::get('portal_aman') ?: 'Pembayaran hanya ke rekening resmi di atas.') ?></span></p>
</div>
