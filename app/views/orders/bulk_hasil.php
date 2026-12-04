<?php
  $dibaca = (int)$b['rows_read']; $simpan = (int)$b['rows_saved']; $lewat = (int)$b['rows_skipped'];
  $cocokBaris = ($dibaca === $simpan + $lewat);
  $selisihNilai = (float)$b['saved_value'] - (float)$b['expected_value'];
  $cocokNilai = abs($selisihNilai) < 1;
  $semuaCocok = $cocokBaris && $cocokNilai && $b['status'] === 'selesai';
  $adaSheet = (float)$b['sheet_value'] > 0;
?>
<div class="page-head"><h1>Hasil Tulis Cepat</h1>
  <div class="btn-group">
    <a class="btn" href="<?= e(url('orders/bulk')) ?>">Tulis cepat lagi</a>
    <a class="btn ghost" href="<?= e(url('invoices', ['period_id' => (int)$periode['id']])) ?>">Lihat invoice periode ini</a>
    <a class="btn ghost" href="<?= e(url('orders')) ?>">Daftar Order</a>
  </div></div>

<div class="alert <?= $semuaCocok ? 'alert-ok' : 'alert-warn' ?>" style="font-size:.95rem">
  <?php if ($semuaCocok): ?>
    <b>Semua cocok.</b> <?= $dibaca ?> baris dibaca, <?= $simpan ?> tersimpan<?= $lewat ? ', ' . $lewat . ' dilewati sesuai pilihanmu' : '' ?>, dan nilainya sama dengan yang kamu lihat di preview.
  <?php else: ?>
    <b>Perlu dicek.</b>
    <?php if (!$cocokBaris): ?> Jumlah baris tidak sama: dibaca <?= $dibaca ?>, tersimpan <?= $simpan ?>, dilewati <?= $lewat ?>.<?php endif; ?>
    <?php if (!$cocokNilai): ?> Nilai tersimpan berbeda <?= e(Util::rp(abs($selisihNilai))) ?> dari yang diharapkan.<?php endif; ?>
    <?php if ($b['status'] !== 'selesai'): ?> Penyimpanan belum ditutup.<?php endif; ?>
    Kalau ada yang kurang, tempel ulang bagian itu — baris yang sudah ada otomatis ditandai kemungkinan dobel di preview.
  <?php endif; ?>
</div>

<div class="grid g3">
  <div class="card"><div class="bd"><div class="muted" style="font-size:.8rem">Baris dibaca dari tempelan</div><div style="font-size:1.6rem;font-weight:700"><?= $dibaca ?></div></div></div>
  <div class="card"><div class="bd"><div class="muted" style="font-size:.8rem">Order tersimpan</div><div style="font-size:1.6rem;font-weight:700"><?= $simpan ?></div>
    <div class="muted" style="font-size:.8rem"><?= (int)$b['invoices'] ?> invoice terkena<?= (int)$b['new_customers'] ? ' · ' . (int)$b['new_customers'] . ' customer baru' : '' ?></div></div></div>
  <div class="card"><div class="bd"><div class="muted" style="font-size:.8rem">Dilewati</div><div style="font-size:1.6rem;font-weight:700"><?= $lewat ?></div>
    <div class="muted" style="font-size:.8rem">dicentang Lewati / nama atau barang kosong</div></div></div>
</div>

<div class="card" style="margin-top:14px"><div class="hd"><h3>Rekonsiliasi nilai</h3></div>
  <div class="bd">
    <table class="tbl" style="min-width:0"><tbody>
      <?php if ($adaSheet): ?><tr><td>Total di Sheets (kolom total)</td><td class="num"><b><?= e(Util::rp($b['sheet_value'])) ?></b></td></tr><?php endif; ?>
      <tr><td>Nilai yang diharapkan (harga × qty di preview, tanpa baris yang dilewati)</td><td class="num"><b><?= e(Util::rp($b['expected_value'])) ?></b></td></tr>
      <tr><td>Nilai yang tersimpan di database</td><td class="num"><b><?= e(Util::rp($b['saved_value'])) ?></b></td></tr>
      <tr><td>Selisih</td><td class="num"><b style="color:var(--<?= $cocokNilai ? 'mint-600' : 'merah-600' ?>)"><?= $cocokNilai ? '✔ cocok' : e(Util::rp($selisihNilai)) ?></b></td></tr>
    </tbody></table>
    <p class="muted" style="font-size:.8rem;margin:10px 0 0">Kode tempelan: <span class="mono"><?= e($b['batch_uid']) ?></span> · disimpan <?= e(Util::fmtDate($b['finished_at'] ?: $b['updated_at'])) ?> oleh <?= e($b['created_by']) ?></p>
  </div>
</div>

<?php if ($baru): ?>
<div class="card" style="margin-top:14px"><div class="hd"><h3>Customer baru dari tempelan ini (<?= count($baru) ?>)</h3>
  <span class="muted" style="font-size:.82rem">cek apakah ada yang sebenarnya customer lama dengan ejaan berbeda</span></div>
  <div class="bd"><?php foreach ($baru as $c): ?><a class="badge b-kuning" style="margin:0 6px 6px 0;display:inline-block" href="<?= e(url('customers/view', ['id' => $c['id']])) ?>"><?= e($c['invoice_name']) ?></a><?php endforeach; ?></div></div>
<?php endif; ?>
