<?php
$qris = ($jenis ?? 'bca') === 'qris';
$namaTripAktif = TripKerja::nama() ?: 'Trip Berjalan';
$idTripAktif   = (int)(TripKerja::id() ?: TripRepo::bawaan());
?>
<div class="page-head"><h1><?= $qris ? 'Import Laporan QRIS' : 'Import Mutasi KlikBCA' ?></h1>
  <span class="badge b-biru">📒 Masuk ke Buku Trip: <?= e($namaTripAktif) ?></span>
  <a class="btn ghost" href="<?= e(url('bank')) ?>">← Daftar Mutasi</a></div>

<div class="alert alert-info" style="font-size:.86rem;margin-bottom:14px">
  <b>📒 Buku Trip Tujuan Import: <?= e($namaTripAktif) ?></b> — Seluruh mutasi yang kamu impor di halaman ini akan otomatis masuk ke buku trip <b><?= e($namaTripAktif) ?></b>. Jika ada customer yang membayar untuk trip yang sudah berlalu, silakan pilih dulu buku trip tersebut pada bilah <b>📒 Buku trip</b> di bagian atas halaman sebelum mengimpor.
</div>

<?php if ($preview === null): ?>
<div class="tab-jenis">
  <a class="<?= $qris ? '' : 'on' ?>" href="<?= e(url('bank/import', ['jenis' => 'bca'])) ?>">Mutasi KlikBCA</a>
  <a class="<?= $qris ? 'on' : '' ?>" href="<?= e(url('bank/import', ['jenis' => 'qris'])) ?>">Laporan QRIS Merchant</a>
</div>

<form method="post" class="card" enctype="multipart/form-data"><?= Util::csrfField() ?>
  <input type="hidden" name="step" value="upload">
  <input type="hidden" name="jenis" value="<?= $qris ? 'qris' : 'bca' ?>">
  <div class="bd">
    <?php if ($qris): ?>
      <div class="alert alert-info" style="font-size:.86rem">
        Unggah <b>Laporan Merchant QRIS</b> hasil unduhan dari BCA apa adanya
        (nama file biasanya <span class="mono">ReportMerchantBCA_…</span>).<br>
        Didukung: <b>.xlsx</b> dan <b>.csv</b>. Kolom dikenali dari <b>judulnya</b> — jadi susunan kolom
        boleh berbeda-beda, asal judul seperti "Tanggal Transaksi" dan "Nominal Transaksi" tidak dihapus.<br>
        Yang dicatat adalah <b>nominal transaksi</b> (yang dibayar customer), sedangkan potongan MDR dan nominal
        yang benar-benar masuk rekening disimpan di kolom catatan. Transaksi gagal / reversal otomatis dilewati.<br>
        Setiap transaksi ditandai memakai nomor referensinya, jadi laporan yang diunggah dua kali tidak menggandakan data.
      </div>
      <div class="alert alert-warn" style="font-size:.86rem">
        Kalau berkasnya <b>terkunci kata sandi</b>, buka dulu di Excel lalu simpan ulang lewat
        <b>Save As</b> tanpa kata sandi. Jangan memasukkan kata sandi apa pun ke sistem ini.
      </div>
      <div class="field"><label>Berkas laporan QRIS</label><input type="file" name="file" accept=".xlsx,.csv,.txt,.xls" required></div>
    <?php else: ?>
      <div class="alert alert-info" style="font-size:.86rem">
        Unggah file mutasi apa adanya dari KlikBCA (<b>header jangan diubah</b>).<br>
        Didukung: <b>CSV KlikBCA</b>, <b>PDF mutasi berbasis teks</b>. PDF hasil scan hanya terbaca bila server menyediakan OCR (tesseract).<br>
        Setiap transaksi diberi sidik jari unik, sehingga file yang sama tidak akan masuk dua kali.
      </div>
      <div class="field"><label>File mutasi</label><input type="file" name="file" accept=".csv,.pdf,.txt" required></div>
    <?php endif; ?>
  </div>
  <div class="ft"><button class="btn" type="submit">Baca &amp; Tampilkan Preview (untuk <?= e($namaTripAktif) ?>)</button></div>
</form>
<?php else: ?>
<?php
  $baru = array_values(array_filter($preview, fn($r) => empty($r['duplikat'])));
  $dup = count($preview) - count($baru);
  $nMirip = count(array_filter($preview, fn($r) => empty($r['duplikat']) && !empty($r['mirip'])));
?>
<div class="alert alert-<?= $baru ? 'ok' : 'warn' ?>">
  Terbaca <b><?= count($preview) ?></b> transaksi dari <b><?= e($file) ?></b><?= $account ? ' (' . e($account) . ')' : '' ?> untuk dimasukkan ke buku trip <b><?= e($namaTripAktif) ?></b>.
  Semua <?= count($preview) ?> bisa dipilih<?= $dup ? ', <b>' . $dup . ' sudah pernah diimpor</b> (<b>tidak dicentang otomatis</b>, tetap bisa dicentang)' : '' ?>.
</div>
<?php if ($dup): ?><div class="alert alert-warn">⚠️ <b><?= $dup ?> transaksi sama persis</b> dengan yang sudah pernah diimpor sebelumnya (tanggal, nominal, keterangan, dan saldo sama), jadi TIDAK dicentang otomatis agar tidak dobel. Semua baris tetap bisa dipilih: centang sendiri bila memang transaksi terpisah (mis. dua transfer kembar). Rinciannya ada di kolom Catatan.</div><?php endif; ?>
<?php if ($nMirip): ?><div class="alert alert-warn">🔎 <b><?= $nMirip ?> transaksi PENDING</b> mirip dengan transaksi final yang sudah ada (keterangan dan nominal sama, tanggal berdekatan). Tetap bisa dipilih, tapi tidak dicentang otomatis — cek dulu apakah itu transaksi yang sama.</div><?php endif; ?>
<?php foreach ($warnings as $wn): ?><div class="alert alert-warn"><?= e($wn) ?></div><?php endforeach; ?>

<form method="post" class="card" data-kirim-pilih><?= Util::csrfField() ?>
  <input type="hidden" name="step" value="commit">
  <input type="hidden" name="pilih_json" value="">
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <input type="hidden" name="jenis" value="<?= $qris ? 'qris' : 'bca' ?>">
  <input type="hidden" name="trip_id_target" value="<?= $idTripAktif ?>">
  <div class="hd"><h3>Preview sebelum disimpan ke <?= e($namaTripAktif) ?></h3>
    <label class="chk right"><input type="checkbox" id="pilihSemua" checked> Pilih semua (kecuali yang sama persis)</label>
    <button class="btn sm" type="submit">Simpan ke <?= e($namaTripAktif) ?></button></div>
  <div class="bd" style="padding:0">
    <div class="tbl-wrap pv-wrap"><table class="tbl" style="min-width:900px">
      <thead><tr><th class="mid">✓</th><th>Tanggal</th><th>Keterangan</th><th>Pengirim</th><th>Berita</th><th class="num">Nominal</th><th class="mid">Arah</th><th>Catatan</th></tr></thead>
      <tbody><?php foreach ($preview as $i => $r): ?>
        <tr style="<?= !empty($r['duplikat']) ? 'opacity:.6;background:#fff5f4' : '' ?>">
          <td class="mid"><input type="checkbox" class="pilih<?= !empty($r['duplikat']) ? ' dup' : '' ?>" name="pilih[<?= $i ?>]" value="1" <?= (empty($r['mirip']) && empty($r['duplikat'])) ? 'checked' : '' ?>></td>
          <td class="nowrap"><?= e(Util::fmtDate($r['tx_date'])) ?>
            <?php if (!empty($r['pending'])): ?><br><span class="badge b-kuning" title="Belum dibukukan BCA, tanggal mengikuti transaksi terakhir di file">Pending</span><?php endif; ?></td>
          <td style="max-width:280px"><small class="mono"><?= e(mb_substr((string)$r['description'], 0, 110)) ?></small></td>
          <td><?= e($r['sender_name'] ?: '—') ?><?php if (!empty($r['saran'])): ?><br><span class="badge b-hijau">saran: <?= e($r['saran']['nama']) ?></span><?php endif; ?></td>
          <td><small><?= e($r['berita']) ?></small></td>
          <td class="num"><?= rp($r['amount']) ?></td>
          <td class="mid"><span class="badge <?= $r['direction'] === 'CR' ? 'b-hijau' : 'b-merah' ?>"><?= e($r['direction']) ?></span></td>
          <td><?php if (!empty($r['duplikat'])): $di = (array)($r['dup_info'] ?? []); ?>
              <span class="badge b-merah" title="Sama persis dengan transaksi yang sudah ada. Tidak dicentang otomatis; centang bila memang transaksi terpisah.">⚠ SAMA PERSIS — sudah pernah diimpor</span>
              <?php if ($di): ?><br><small class="muted"><?= e(Util::fmtDateTime((string)($di['imported_at'] ?? ''))) ?><?= !empty($di['source_file']) ? ' · ' . e((string)$di['source_file']) : '' ?> · mutasi #<?= (int)($di['id'] ?? 0) ?></small><?php endif; ?>
            <?php elseif (!empty($r['mirip'])): ?>
              <span class="badge b-kuning" title="Ada transaksi final dengan keterangan dan nominal sama pada <?= e(Util::fmtDate((string)$r['mirip']['tx_date'])) ?>">mirip transaksi #<?= (int)$r['mirip']['id'] ?> — cek</span>
            <?php endif; ?>
            <?php if (!empty($r['upgrade_id'])): ?><span class="badge b-biru" title="Baris pending yang lama akan diperbarui, bukan dibuat baru">memperbarui pending</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
  <div class="sticky-actions">
    <button class="btn" type="submit">Simpan Transaksi Terpilih ke <?= e($namaTripAktif) ?></button>
    <a class="btn ghost" href="<?= e(url('bank/import', ['jenis' => $qris ? 'qris' : 'bca'])) ?>">Batal / unggah file lain</a>
  </div>
</form>
<script>
document.getElementById('pilihSemua').addEventListener('change', function () {
  var on = this.checked;
  document.querySelectorAll('.pilih:not(.dup)').forEach(function (c) { c.checked = on; });
});
</script>
<?php endif; ?>
