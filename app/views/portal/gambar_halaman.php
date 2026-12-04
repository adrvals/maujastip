<?php
/** Invoice panjang: gambar dibagi per halaman A4 supaya tetap terbaca. $inv = InvoiceRepo::full(); $hasil = InvoiceImage::generate(). */
$hal = (array)($hasil['halaman'] ?? []);
?>
<section class="phero"><div class="w"><div>
  <a class="kembali" href="<?= e(url('portal/invoice', ['id' => $inv['id']])) ?>"><?= Jr::ikon('kembali') ?> Kembali ke invoice</a>
  <h1>Gambar invoice</h1>
  <p class="muted" style="margin:0"><span class="mono"><?= e($inv['number']) ?></span> · <?= count($hal) ?> halaman</p>
  <div class="chips tombol-atas">
    <a href="<?= e(url('portal/gambar', ['id' => $inv['id'], 'format' => 'pdf'])) ?>"><?= Jr::ikon('unduh') ?> Unduh semua halaman (PDF)</a>
  </div></div></div></section>
<div class="w"><div class="kartu" style="padding:16px">
  <p class="muted" style="margin:0 0 12px">Invoice ini panjang, jadi gambarnya dibagi per halaman supaya tulisannya tetap jelas. Simpan halaman yang kamu perlukan, atau unduh PDF-nya sekaligus.</p>
  <?php foreach ($hal as $i => $h): ?>
    <div style="margin:0 0 18px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px">
        <b>Halaman <?= $i + 1 ?> dari <?= count($hal) ?></b>
        <a class="btn p" href="<?= e(Util::asset($h['png'])) ?>" download="<?= e(preg_replace('/[^A-Za-z0-9_.-]/', '', $inv['number'])) ?>-hal<?= $i + 1 ?>.png">Simpan gambar</a>
      </div>
      <img src="<?= e(Util::asset($h['jpg'])) ?>" alt="Invoice halaman <?= $i + 1 ?>" loading="lazy" style="width:100%;height:auto;border:1px solid #D7E0EE;border-radius:8px">
    </div>
  <?php endforeach; ?>
</div></div>
<div style="height:30px"></div>
