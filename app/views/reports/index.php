<?php $jenisList = ['invoice' => 'Invoice','pembayaran' => 'Pembayaran & DP','pengeluaran' => 'Pengeluaran',
                    'mata_uang' => 'Rekap Mata Uang','order' => 'Order','pengiriman' => 'Pengiriman',
                    'ongkir_non_paxel' => 'Biaya Ongkir Keluar (Selain Paxel)']; ?>
<div class="page-head"><h1>Laporan</h1>
  <span class="badge b-biru"><?= count($d['rows']) ?> baris</span>
  <?php if ($d['total']): ?><span class="badge b-hijau">Total <?= rp($d['total']) ?></span><?php endif; ?>
</div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="reports">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Jenis laporan</label><select name="jenis" onchange="this.form.submit()">
      <?php foreach ($jenisList as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['jenis'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Dari</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label>Sampai</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="field"><label>Periode invoice</label><select name="period_id"><option value="">Semua</option>
      <?php foreach ($periods as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $f['period_id'] === (int)$p['id'] ? 'selected' : '' ?>><?= e(Periods::label($p)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Customer</label><select name="customer_id"><option value="">Semua</option>
      <?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['customer_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['invoice_name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Trip</label><select name="trip_id"><option value="">Semua</option>
      <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $f['trip_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Mata uang</label><select name="currency"><option value="">Semua</option>
      <?php foreach ($currencies as $c): ?><option value="<?= e($c['code']) ?>" <?= $f['currency'] === $c['code'] ? 'selected' : '' ?>><?= e($c['code']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Kategori pengeluaran</label><select name="category_id"><option value="">Semua</option>
      <?php foreach ($kategori as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $f['category_id'] === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="btn-group"><button class="btn" type="submit">Tampilkan</button>
    <a class="btn ghost" href="<?= e(url('reports/export', $f + ['format' => 'xlsx'])) ?>">⬇ Excel</a>
    <a class="btn ghost" href="<?= e(url('reports/export', $f + ['format' => 'csv'])) ?>">⬇ CSV</a>
    <a class="btn ghost" href="<?= e(url('reports/export', $f + ['format' => 'pdf'])) ?>">⬇ PDF</a>
  </div></div>
</form>

<div class="grid g4" style="margin-bottom:16px">
  <div class="stat"><div class="lbl">Nilai Invoice</div><div class="val"><?= rp($ringkas['nilai_invoice']) ?></div></div>
  <div class="stat good"><div class="lbl">Pemasukan</div><div class="val"><?= rp($ringkas['total_pembayaran']) ?></div></div>
  <div class="stat"><div class="lbl">Pengeluaran (IDR)</div><div class="val"><?= rp($ringkas['total_pengeluaran']) ?></div></div>
  <div class="stat <?= $ringkas['sisa_tagihan'] > 0 ? 'warn' : 'good' ?>"><div class="lbl">Sisa Tagihan</div><div class="val"><?= rp($ringkas['sisa_tagihan']) ?></div></div>
</div>
<?php if (!empty($f['trip_id'])): $rsx = ReadyStock::omzetTrip((int)$f['trip_id']); if ($rsx['omzet'] > 0): ?>
<div class="card" style="margin-bottom:16px"><div class="bd" style="background:#FFF1E8;color:#8A4B12;border-radius:12px"><b>✦ Ready Stock trip ini: <?= rp($rsx['omzet']) ?></b> dari nilai invoice <?= rp($ringkas['nilai_invoice']) ?>
  <small>· <?= (int)$rsx['pesanan'] ?> pesanan, <?= (int)$rsx['customer'] ?> customer, sudah lunas <?= rp($rsx['lunas']) ?> (omzet, bukan laba)</small></div></div>
<?php endif; elseif (empty($f['customer_id']) && empty($f['period_id'])): $rsx = ReadyStock::omzetTrip(-1, $f['from'] ?: null, $f['to'] ?: null); if ($rsx['omzet'] > 0): ?>
<div class="card" style="margin-bottom:16px"><div class="bd" style="background:#FFF1E8;color:#8A4B12;border-radius:12px"><b>✦ Ready Stock (semua batch): <?= rp($rsx['omzet']) ?></b> dari nilai invoice <?= rp($ringkas['nilai_invoice']) ?>
  <small>· <?= (int)$rsx['pesanan'] ?> pesanan, <?= (int)$rsx['customer'] ?> customer, sudah lunas <?= rp($rsx['lunas']) ?> (omzet, bukan laba)</small></div></div>
<?php endif; endif; ?>
<?php $pg = $ringkas['per_grup']; $kotor = $ringkas['total_pemasukan'] - $pg['modal']; $bersih = $kotor - $pg['operasional']; ?>
<div class="grid g4" style="margin-bottom:16px">
  <div class="stat"><div class="lbl">Modal barang</div><div class="val"><?= rp($pg['modal']) ?></div></div>
  <div class="stat <?= $kotor >= 0 ? 'good' : 'bad' ?>"><div class="lbl">Laba kotor</div><div class="val"><?= rp($kotor) ?></div><div class="sub">uang masuk − modal barang</div></div>
  <div class="stat"><div class="lbl">Biaya operasional</div><div class="val"><?= rp($pg['operasional']) ?></div></div>
  <div class="stat <?= $bersih >= 0 ? 'good' : 'bad' ?>"><div class="lbl">Laba bersih</div><div class="val"><?= rp($bersih) ?></div><div class="sub">laba kotor − biaya operasional</div></div>
</div>

<div class="card"><div class="hd"><h3><?= e($d['judul']) ?></h3>
  <span class="muted"><?= e(Util::fmtDate($f['from'])) ?> s/d <?= e(Util::fmtDate($f['to'])) ?></span></div>
  <div class="bd" style="padding:0">
    <?php if (!$d['rows']): ?><div class="empty">Tidak ada data pada filter ini.</div><?php else: ?>
    <div class="tbl-wrap"><table class="tbl" style="min-width:800px">
      <thead><tr><?php foreach ($d['headers'] as $i => $h): ?><th class="<?= ($d['align'][$i] ?? 'L') === 'R' ? 'num' : (($d['align'][$i] ?? '') === 'C' ? 'mid' : '') ?>"><?= e($h) ?></th><?php endforeach; ?></tr></thead>
      <tbody><?php foreach (array_slice($d['rows'], 0, 500) as $r): ?>
        <tr><?php foreach (array_values($r) as $i => $v): ?><td class="<?= ($d['align'][$i] ?? 'L') === 'R' ? 'num' : (($d['align'][$i] ?? '') === 'C' ? 'mid' : '') ?>"><?= e((string)$v) ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php if (count($d['rows']) > 500): ?><p class="muted" style="padding:10px 16px">Menampilkan 500 baris pertama. Unduh Excel/CSV untuk data lengkap.</p><?php endif; ?>
    <?php endif; ?>
  </div>
</div>
