<?php
/** v30 #26 — label 40 × 30 mm siap cetak dari browser (satu label per halaman). $daftar, $uji */
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Label QR · <?= count($daftar) ?> label</title><meta name="robots" content="noindex">
<style>
@page{size:40mm 30mm;margin:0}
*{box-sizing:border-box;margin:0;padding:0}
html,body{background:#e9ebf3;font-family:Helvetica,Arial,sans-serif;color:#000}
.alat{position:sticky;top:0;z-index:2;background:#232B4D;color:#fff;padding:10px 14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-size:14px}
.alat button,.alat a{background:#fff;color:#232B4D;border:0;border-radius:10px;padding:10px 14px;font-weight:700;font-size:14px;text-decoration:none;cursor:pointer;min-height:44px}
.alat small{opacity:.85}
.lembar{display:flex;flex-wrap:wrap;gap:6mm;padding:8mm;justify-content:center}
.label{width:40mm;height:30mm;background:#fff;position:relative;overflow:hidden;padding:1.5mm;box-shadow:0 1px 4px rgba(0,0,0,.25)}
.label.uji{outline:0.2mm solid #000;outline-offset:-0.5mm}
.nama{font-weight:700;font-size:11pt;line-height:1;white-space:nowrap;overflow:hidden;height:4.4mm}
.isi{display:flex;gap:1.4mm;position:absolute;left:1.5mm;right:1.5mm;bottom:1.5mm;height:21mm}
.qr{width:21mm;height:21mm;flex:none}
.qr svg{width:100%;height:100%;display:block}
.kanan{min-width:0;display:flex;flex-direction:column;gap:0.6mm;overflow:hidden}
.ujung{font-weight:700;font-size:13pt;line-height:1}
.pcs{font-weight:700;font-size:8pt}
.krm{font-weight:700;font-size:6.5pt;line-height:1.1}
.trip{font-size:5.5pt;line-height:1.1}
.no{font-size:4.6pt;line-height:1.1;word-break:break-all}
@media print{
  html,body{background:#fff}
  .alat{display:none}
  .lembar{display:block;padding:0}
  .label{box-shadow:none;page-break-after:always;break-after:page}
  .label:last-child{page-break-after:auto;break-after:auto}
}
</style></head><body>
<div class="alat"><b>🖨️ <?= count($daftar) ?> label 40 × 30 mm<?= $uji ? ' (TES)' : '' ?></b>
  <button type="button" onclick="window.print()">Cetak sekarang</button>
  <small>Di dialog cetak: printer <b>XP-420B</b> · ukuran kertas <b>40 × 30 mm</b> · Margin <b>None/Tidak ada</b> · Skala <b>100%</b> · matikan <b>Header &amp; footer</b>.</small></div>
<div class="lembar">
<?php foreach ($daftar as $d): ?>
  <div class="label<?= $uji ? ' uji' : '' ?>">
    <div class="nama" data-muat><?= e($d['nama'] !== '' ? $d['nama'] : '-') ?></div>
    <div class="isi"><div class="qr"><?= Qr::svg($d['url'], 0) ?></div>
      <div class="kanan"><div class="ujung"><?= e($d['ujung']) ?></div><div class="pcs"><?= (int)$d['pcs'] ?> pcs</div>
        <div class="krm"><?= e($d['kirim']) ?></div><?php if ($d['trip'] !== ''): ?><div class="trip"><?= e($d['trip']) ?></div><?php endif; ?><div class="no"><?= e($d['nomor']) ?></div></div></div>
  </div>
<?php endforeach; ?>
</div>
<script>
// nama panjang dikecilkan sampai muat satu baris (minimal 6pt)
document.querySelectorAll('[data-muat]').forEach(function (el) { var u = 11; while (el.scrollWidth > el.clientWidth && u > 6) { u -= 0.5; el.style.fontSize = u + 'pt'; } });
<?php if (Util::get('otomatis') === '1'): ?>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });<?php endif; ?>
</script>
</body></html>
