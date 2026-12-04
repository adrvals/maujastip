<div class="page-head"><h1>Pengeluaran</h1>
  <?php if ($tanpaKurs): ?><a class="badge b-merah" href="<?= e(url('rates')) ?>"><?= $tanpaKurs ?> belum berkurs</a><?php endif; ?>
  <a class="btn" href="<?= e(url('expenses/create')) ?>">+ Catat pengeluaran</a></div>
<?php View::partial('expenses/_tab', ['tab' => 'daftar']); ?>

<div class="grid g4" style="margin-bottom:14px">
  <a class="stat" href="<?= e(url('expenses', ['grup' => 'modal'] + array_filter(['from' => $f['from'], 'to' => $f['to']]))) ?>"><div class="lbl">Modal barang</div><div class="val"><?= rp($grup['modal']) ?></div><div class="sub">mengurangi laba kotor</div></a>
  <a class="stat" href="<?= e(url('expenses', ['grup' => 'operasional'] + array_filter(['from' => $f['from'], 'to' => $f['to']]))) ?>"><div class="lbl">Biaya operasional</div><div class="val"><?= rp($grup['operasional']) ?></div><div class="sub">mengurangi laba bersih</div></a>
  <a class="stat <?= $ccBelum ? 'warn' : '' ?>" href="<?= e(url('expenses/cc')) ?>"><div class="lbl">Kartu kredit belum cocok</div><div class="val"><?= (int)$ccBelum ?></div><div class="sub">cek dengan email tagihan</div></a>
  <a class="stat" href="<?= e(url('expenses/pocket')) ?>"><div class="lbl">Saldo pocket</div><div class="val" style="font-size:1.05rem"><?php if (!$pocket): ?>—<?php else: foreach (array_slice($pocket, 0, 3) as $pc): ?><span class="<?= $pc['saldo'] < 0 ? 'teks-merah' : '' ?>"><?= e($pc['currency']) ?> <?= e(Util::num($pc['saldo'], 0)) ?></span><br><?php endforeach; endif; ?></div></a>
</div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="expenses">
  <div class="bd"><div class="grid g6">
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="keterangan / vendor"></div>
    <div class="field"><label>Mata uang</label><select name="currency"><option value="">Semua</option>
      <?php foreach ($currencies as $c): ?><option value="<?= e($c['code']) ?>" <?= $f['currency'] === $c['code'] ? 'selected' : '' ?>><?= e($c['code']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Kategori</label><select name="category_id"><option value="">Semua</option>
      <?php foreach ($kategori as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $f['category_id'] === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Bayar pakai</label><select name="sumber"><option value="">Semua</option>
      <?php foreach (ExpenseRepo::SUMBER as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['sumber'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Status kurs</label><select name="rate_status"><option value="">Semua</option>
      <option value="terisi" <?= $f['rate_status'] === 'terisi' ? 'selected' : '' ?>>Kurs terisi</option>
      <option value="belum" <?= $f['rate_status'] === 'belum' ? 'selected' : '' ?>>Kurs belum diisi</option></select></div>
    <div class="field"><label>Dari</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label>Sampai</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit" style="width:100%">Filter</button></div>
  </div></div>
</form>

<?php if ($perMataUang): ?>
<div class="card"><div class="hd"><h3>Rekap per Mata Uang</h3></div><div class="bd" style="padding:0">
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Mata Uang</th><th class="num">Transaksi</th><th class="num">Nominal Asli</th><th class="num">Nilai IDR</th><th class="mid">Belum Berkurs</th></tr></thead>
    <tbody><?php foreach ($perMataUang as $m): ?>
      <tr><td><b><?= e($m['currency']) ?></b></td><td class="num"><?= (int)$m['jumlah'] ?></td>
        <td class="num"><?= e(Util::num($m['total_asli'], 2)) ?></td><td class="num"><?= rp($m['total_idr']) ?></td>
        <td class="mid"><?= (int)$m['tanpa_kurs'] ? '<span class="badge b-merah">' . (int)$m['tanpa_kurs'] . '</span>' : '—' ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div></div>
<?php endif; ?>

<div class="card"><div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">📉</div><p>Belum ada pengeluaran.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl" style="min-width:900px">
    <thead><tr><th>Tanggal</th><th>Pengeluaran</th><th>Kategori</th><th>Bayar pakai</th><th class="num">Nominal asli</th><th>Kurs</th><th class="num">Nilai IDR</th><th>Cocok</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $x): ?>
      <tr>
        <td class="nowrap"><?= e(Util::fmtDate($x['tx_date'])) ?></td>
        <td><?= e(mb_substr((string)$x['description'], 0, 70)) ?>
          <?php if ($x['receipt']): ?> <a href="<?= e(Util::asset($x['receipt'])) ?>" target="_blank" title="struk">📎</a><?php endif; ?>
          <?php if ($x['vendor'] || $x['trip']): ?><br><small><?= e(trim($x['vendor'] . ($x['trip'] ? ' · ' . $x['trip'] : ''), ' ·')) ?></small><?php endif; ?></td>
        <td><?= e($x['kategori'] ?: '—') ?><?php if ($x['kategori']): ?><br><small><?= ($x['grup'] ?? '') === 'modal' ? 'modal' : 'operasional' ?></small><?php endif; ?></td>
        <td class="nowrap"><?= e(ExpenseRepo::labelSumber($x)) ?></td>
        <td class="num"><?= e($x['currency']) ?> <?= e(Util::num($x['amount_original'], 2)) ?></td>
        <td class="nowrap">
          <?php if ($x['rate_status'] === 'belum'): ?><span class="badge b-merah">Kurs Belum Diisi</span>
          <?php elseif ($x['currency'] === 'IDR'): ?><span class="muted">—</span>
          <?php elseif ($x['rate_source'] === 'pocket_avg'): ?><small><?= e(Fx::format($x['currency'], (float)$x['rate'], (int)$x['rate_base'])) ?></small><br><span class="badge b-toska">rata-rata pocket</span>
          <?php elseif ((int)$x['bank_actual'] === 1): ?><span class="badge b-biru"><?= $x['rate_source'] === 'tagihan_cc' ? 'Nilai tagihan CC' : 'Nilai bank final' ?></span>
          <?php else: ?><small><?= e(Fx::format($x['currency'], (float)$x['rate'], (int)$x['rate_base'])) ?></small>
            <?php if ($x['rate_source'] === 'override'): ?><br><span class="badge b-kuning">override</span><?php endif; ?>
          <?php endif; ?>
        </td>
        <td class="num"><?= $x['rate_status'] === 'belum' ? '<span class="muted">belum dihitung</span>' : rp($x['amount_idr']) ?></td>
        <td class="nowrap"><?php if ($x['match_status'] === 'cocok'): ?><span class="badge b-hijau">✓ cocok</span>
          <?php elseif (in_array($x['sumber'], ['cc', 'transfer', 'pocket'], true)): ?><span class="badge b-abu">belum</span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
        <td class="nowrap"><a class="btn sm ghost" href="<?= e(url('expenses/edit', ['id' => $x['id']])) ?>">Ubah</a></td>
      </tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="ft"><div class="pager"><?= Util::pagerLinks('expenses', $f, $page, $pages, '') ?></div></div><?php endif; ?>
</div>
