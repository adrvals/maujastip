<div class="page-head"><h1>Kurs Harian</h1>
  <span class="badge b-biru">Mata uang dasar: IDR</span>
  <?php if ($belum): ?><span class="badge b-merah"><?= count($belum) ?> transaksi menunggu kurs</span><?php endif; ?>
</div>

<div class="alert alert-info" style="font-size:.86rem">
  Kurs diisi manual oleh admin dan menjadi <b>kurs utama</b> sistem. Rumus: <b>Nilai IDR = Nominal Asing × Kurs ÷ Basis Kurs</b>.<br>
  Kurs tersimpan sebagai snapshot pada setiap transaksi — mengubah kurs harian <b>tidak</b> mengubah transaksi lama.
</div>

<form method="post" class="card"><?= Util::csrfField() ?>
  <div class="hd"><h3>Isi kurs untuk tanggal</h3>
    <input type="date" name="rate_date" value="<?= e($date) ?>" style="width:auto" onchange="location.href='<?= e(url('rates')) ?>&date='+this.value">
  </div>
  <div class="bd" style="padding:0">
    <div class="tbl-wrap"><table class="tbl" style="min-width:820px">
      <thead><tr><th>Mata Uang</th><th>Basis Kurs</th><th>Kurs (Rp)</th><th>Preview</th><th>Kurs Terakhir</th><th>Catatan</th></tr></thead>
      <tbody><?php foreach ($currencies as $c): $r = $rates[$c['code']] ?? null; $t = $terakhir[$c['code']] ?? null; ?>
        <tr>
          <td><b><?= e($c['code']) ?></b><br><small class="muted"><?= e($c['name']) ?></small></td>
          <td><select name="base[<?= e($c['code']) ?>]" class="base" data-code="<?= e($c['code']) ?>" style="width:110px">
            <?php foreach (Fx::BASES as $b): ?>
              <option value="<?= $b ?>" <?= (int)($r['base'] ?? $c['default_base']) === $b ? 'selected' : '' ?>><?= number_format($b, 0, ',', '.') ?></option>
            <?php endforeach; ?></select></td>
          <td><input type="text" name="rate[<?= e($c['code']) ?>]" class="rate" data-code="<?= e($c['code']) ?>"
                     value="<?= $r ? e(Util::num($r['rate'], 2)) : '' ?>" placeholder="0" style="width:130px" inputmode="decimal"></td>
          <td class="prev" data-code="<?= e($c['code']) ?>" style="font-size:.82rem;color:var(--teks-2)">—</td>
          <td><?= $t ? '<small>' . e(Fx::format($t['currency'], (float)$t['rate'], (int)$t['base'])) . '<br>' . e(Util::fmtDate($t['rate_date'])) . '</small>' : '<span class="muted">belum ada</span>' ?></td>
          <td><input type="text" name="note[<?= e($c['code']) ?>]" value="<?= e($r['note'] ?? '') ?>" style="width:150px"></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan Kurs <?= e(Util::fmtDate($date)) ?></button></div>
</form>

<?php if ($belum): ?>
<div class="card"><div class="hd"><h3>Transaksi dengan status “Kurs Belum Diisi”</h3>
  <span class="badge b-merah"><?= count($belum) ?></span></div>
  <div class="bd" style="padding:0">
    <p class="muted" style="padding:10px 16px;margin:0;font-size:.85rem">Nominal asli tetap ditampilkan, tetapi transaksi ini belum masuk total pengeluaran IDR. Isi kurs tanggal terkait lalu nilai IDR terisi otomatis.</p>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th class="num">Nominal</th><th></th></tr></thead>
      <tbody><?php foreach ($belum as $b): ?>
        <tr><td class="nowrap"><a href="<?= e(url('rates', ['date' => $b['tx_date']])) ?>"><?= e(Util::fmtDate($b['tx_date'])) ?></a></td>
          <td><?= e($b['kategori'] ?: '—') ?></td><td><?= e(mb_substr((string)$b['description'], 0, 70)) ?></td>
          <td class="num"><?= e($b['currency']) ?> <?= e(Util::num($b['amount_original'], 2)) ?></td>
          <td><a class="btn sm ghost" href="<?= e(url('expenses/edit', ['id' => $b['id']])) ?>">Isi kurs khusus</a></td></tr>
      <?php endforeach; ?></tbody></table></div>
  </div></div>
<?php endif; ?>

<div class="card"><div class="hd"><h3>Riwayat Kurs</h3></div><div class="bd" style="padding:0">
  <?php if (!$riwayat): ?><div class="empty">Belum ada kurs tersimpan.</div><?php else: ?>
  <div class="tbl-wrap scroll-y"><table class="tbl">
    <thead><tr><th>Tanggal</th><th>Mata Uang</th><th>Format</th><th>Catatan</th><th>Diisi oleh</th><th></th></tr></thead>
    <tbody><?php foreach ($riwayat as $r): ?>
      <tr><td class="nowrap"><?= e(Util::fmtDate($r['rate_date'])) ?></td><td><b><?= e($r['currency']) ?></b></td>
        <td><?= e(Fx::format($r['currency'], (float)$r['rate'], (int)$r['base'])) ?></td>
        <td><?= e($r['note']) ?></td><td><?= e($r['created_by']) ?></td>
        <td><form method="post" action="<?= e(url('rates/delete')) ?>"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button class="btn sm danger" data-confirm="Hapus kurs ini? Transaksi lama tidak berubah.">Hapus</button></form></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>

<script>
function prev(code) {
  var rate = document.querySelector('.rate[data-code="' + code + '"]'),
      base = document.querySelector('.base[data-code="' + code + '"]'),
      out = document.querySelector('.prev[data-code="' + code + '"]');
  var v = parseFloat(String(rate.value).replace(/\./g, '').replace(',', '.')) || 0, b = parseInt(base.value, 10) || 1;
  if (!v) { out.textContent = '—'; return; }
  out.innerHTML = '<b>' + b.toLocaleString('id-ID') + ' ' + code + ' = Rp ' + v.toLocaleString('id-ID') + '</b><br>'
    + '100 ' + code + ' ≈ Rp ' + Math.round(100 * v / b).toLocaleString('id-ID');
}
document.querySelectorAll('.rate,.base').forEach(function (el) {
  el.addEventListener('input', function () { prev(el.dataset.code); });
  el.addEventListener('change', function () { prev(el.dataset.code); });
  prev(el.dataset.code);
});
</script>
