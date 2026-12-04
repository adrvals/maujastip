<?php
/** Perlu ditagih (v1.7.6). $tripId,$status,$maks,$urut,$trips,$rows,$ringkas */
$q = fn(array $x = []) => url('payments/tagih', array_merge(['trip_id' => $tripId, 'maks' => $maks, 'status' => $status, 'urut' => $urut], $x));
$tripNama = '';
foreach ($trips as $t) if ((int)$t['id'] === $tripId) $tripNama = $t['name'];
?>
<div class="page-head"><h1>Pembayaran &amp; DP</h1>
  <span class="badge b-merah"><?= (int)$ringkas['jumlah'] ?> invoice perlu ditagih</span>
  <span class="badge b-kuning">Sisa <?= rp($ringkas['sisa']) ?></span>
  <a class="btn primary" href="<?= e(url('blast', ['jenis' => 'tagih', 'sasaran' => 'belum_lunas', 'maks' => $maks, 'status' => $status])) ?>">📣 Blast Tagihan (WA &amp; Email)</a> <a class="btn" href="<?= e(url('payments/create')) ?>">+ Catat Pembayaran Manual</a></div>
<div class="btn-group" style="margin:0 0 12px"><a class="btn sm ghost" href="<?= e(url('payments')) ?>">Riwayat pembayaran</a>
  <a class="btn sm" href="<?= e(url('payments/tagih')) ?>">Perlu ditagih</a></div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="payments/tagih">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Trip</label><div class="muted" style="padding:9px 0"><b><?= e($tripNama !== '' ? $tripNama : '(tanpa trip)') ?></b><br><span style="font-size:.8rem">ganti di bilah “Buku trip” di atas</span></div></div>
    <div class="field"><label>Terbayar kurang dari (%)</label><input type="number" name="maks" min="0" max="100" step="1" value="<?= (int)$maks ?>" inputmode="numeric">
      <div class="hint">0 = belum bayar sama sekali. 100 = semua yang belum lunas.</div></div>
    <div class="field"><label>Invoice</label><select name="status">
      <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua (termasuk draft)</option>
      <option value="kunci" <?= $status === 'kunci' ? 'selected' : '' ?>>Hanya yang sudah dikunci</option></select></div>
    <div class="field"><label>Urutan</label><select name="urut">
      <?php foreach (Tagih::URUT as $k => $l): ?><option value="<?= e($k) ?>" <?= $urut === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="btn-group"><button class="btn" type="submit">Terapkan</button>
    <?php foreach ([[0, 'Belum bayar sama sekali'], [25, '< 25%'], [50, '< 50%'], [75, '< 75%'], [100, 'Semua belum lunas']] as [$n, $l]): ?>
      <a class="btn sm <?= $maks === $n ? '' : 'ghost' ?>" href="<?= e($q(['maks' => $n])) ?>"><?= e($l) ?></a><?php endforeach; ?>
    <?php if ($rows): ?><a class="btn sm ghost" href="<?= e(url('payments/tagih_unduh', ['trip_id' => $tripId, 'maks' => $maks, 'status' => $status, 'urut' => $urut])) ?>">⬇ Unduh CSV</a><?php endif; ?></div></div>
</form>

<div class="card"><div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">🎉</div>
    <p><?= $maks <= 0 ? 'Semua invoice di trip ini sudah ada pembayarannya.' : 'Tidak ada invoice yang terbayar kurang dari ' . (int)$maks . '% di trip ini.' ?></p></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th>Invoice</th><th class="r">Total</th><th class="r">Dibayar</th><th class="r">Sisa</th><th class="r">Terbayar</th><th class="r">Umur</th><th></th></tr></thead><tbody>
  <?php $kbList = KebiasaanBayar::untukBanyak(array_column($rows, 'cid')); foreach ($rows as $r): $adaWa = Util::phoneValid($r['wa']); ?>
    <tr>
      <td><a href="<?= e(url('customers/view', ['id' => (int)$r['cid']])) ?>"><?= e($r['invoice_name']) ?></a> <?= KebiasaanBayar::lencana($kbList[(int)$r['cid']] ?? null) ?>
        <?php if ($r['draft']): ?><span class="badge b-abu">draft</span><?php endif; ?></td>
      <td class="mono"><a href="<?= e(url('invoices/view', ['id' => (int)$r['id']])) ?>"><?= e($r['number']) ?></a></td>
      <td class="r"><?= rp($r['total']) ?></td>
      <td class="r"><?= rp($r['paid']) ?></td>
      <td class="r"><b><?= rp($r['sisa']) ?></b></td>
      <td class="r"><span class="badge b-<?= $r['persen'] < 0.5 ? 'merah' : 'kuning' ?>"><?= (int)floor($r['persen']) ?>%</span></td>
      <td class="r"><?= (int)$r['umur'] ?> hr</td>
      <td class="aksi">
        <?php if ($adaWa): ?><a class="btn sm ghost" target="_blank" rel="noopener noreferrer" href="<?= e(Util::waLink($r['wa'], $r['pesan'])) ?>"<?= Util::waAttr($r['pesan'], (string)$r['invoice_name']) ?>>💬 Tagih WA</a>
        <?php else: ?><button class="btn sm ghost" type="button" disabled title="Nomor WA kosong atau tidak valid">💬 Tagih WA</button><?php endif; ?></td>
    </tr>
  <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php if (($pages ?? 1) > 1): ?><div class="ft"><div class="pager"><?= Util::pagerLinks('payments/tagih', ['trip_id' => $tripId, 'maks' => $maks, 'status' => $status, 'urut' => $urut], $page, $pages, $total . ' invoice') ?></div></div><?php endif; ?>
</div>
<p class="muted" style="font-size:.84rem;margin-top:10px">Trip: <b><?= e($tripNama !== '' ? $tripNama : '(tanpa trip)') ?></b>. Halaman ini hanya membaca data. Isi pesan tagih bisa diubah dulu sebelum dikirim, dan templatnya di Pengaturan › WhatsApp.</p>
