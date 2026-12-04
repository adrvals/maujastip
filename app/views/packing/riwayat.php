<?php /** Riwayat Daftar belanja (v1.7.13). $rows, $total, $f, $page, $per, $pelaku */
$qs = fn(array $o = []) => url('packing/riwayat', array_filter(array_merge($f, ['trip_id' => null], $o), fn($v) => $v !== '' && $v !== null && $v !== 0));
?>
<div class="page-head"><h1>Riwayat Daftar Belanja</h1>
  <span class="badge b-biru"><?= number_format($total, 0, ',', '.') ?> catatan</span>
  <a class="btn ghost" href="<?= e(url('packing/belanja')) ?>">← Daftar belanja</a></div>

<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem;line-height:1.55">
  Setiap centang <b>sudah dibeli</b>, pencabutan centang, perubahan jumlah, penandaan <b>tidak tersedia</b>, dan penghapusan barang tercatat di sini lengkap dengan <b>siapa</b> dan <b>jam berapa</b>.
  Gunakan untuk mengecek miskom dengan pembelanja: pilih namanya dan rentang waktunya. Riwayat dicatat sejak update v1.7.13.</p></div></div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="packing/riwayat">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Oleh</label><select name="oleh"><option value="">Siapa saja</option>
      <?php foreach ($pelaku as $pl): ?><option value="<?= e($pl) ?>" <?= $f['oleh'] === $pl ? 'selected' : '' ?>><?= e($pl) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Kejadian</label><select name="aksi"><option value="">Semua</option>
      <?php foreach (BelanjaLog::AKSI as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['aksi'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Dari (tanggal/jam)</label><input type="datetime-local" name="dari" value="<?= e($f['dari']) ?>"></div>
    <div class="field"><label>Sampai</label><input type="datetime-local" name="sampai" value="<?= e($f['sampai']) ?>"></div>
  </div>
  <div class="grid g3" style="margin-top:8px">
    <div class="field"><label>Cari barang / customer</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="nama barang / customer"></div>
  </div>
  <div class="btn-group"><button class="btn" type="submit">Terapkan</button><a class="btn ghost" href="<?= e(url('packing/riwayat')) ?>">Reset</a></div></div>
</form>

<div class="card"><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl" style="min-width:760px">
  <thead><tr><th>Waktu</th><th>Oleh</th><th>Kejadian</th><th>Barang</th><th>Customer</th><th class="num">Jumlah</th><th>Catatan</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="7" class="empty">Belum ada catatan untuk filter ini.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="nowrap"><?= e(Util::fmtDateTime($r['created_at'])) ?></td>
      <td class="nowrap"><b><?= e($r['oleh']) ?></b></td>
      <td><span class="riw-aksi <?= e($r['aksi']) ?>"><?= e(BelanjaLog::AKSI[$r['aksi']] ?? $r['aksi']) ?></span></td>
      <td class="potong" title="<?= e($r['item_name']) ?>"><?= e($r['item_name']) ?></td>
      <td><?= e($r['customer_name']) ?></td>
      <td class="num"><?= $r['qty_dari'] !== null || $r['qty_ke'] !== null ? (int)$r['qty_dari'] . ' → ' . (int)$r['qty_ke'] : '' ?></td>
      <td class="muted"><?= e($r['catatan']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div></div>

<?php $hal = (int)ceil($total / max(1, $per)); if ($hal > 1): ?>
<div class="btn-group" style="margin-top:10px">
  <?php if ($page > 1): ?><a class="btn ghost" href="<?= e($qs(['page' => $page - 1])) ?>">← Sebelumnya</a><?php endif; ?>
  <span class="muted" style="align-self:center">Halaman <?= (int)$page ?> dari <?= $hal ?></span>
  <?php if ($page < $hal): ?><a class="btn ghost" href="<?= e($qs(['page' => $page + 1])) ?>">Berikutnya →</a><?php endif; ?>
</div>
<?php endif; ?>
