<?php /** Cocokkan belanja kartu kredit dengan tagihan (dicek manual dari email CC). */ ?>
<div class="page-head"><h1>Pengeluaran</h1>
  <a class="btn" href="<?= e(url('expenses/create')) ?>">+ Catat pengeluaran</a></div>
<?php View::partial('expenses/_tab', ['tab' => 'cc']); ?>

<nav class="tab-jenis">
  <a href="<?= e(url('expenses/cc')) ?>" class="<?= $status !== 'sudah' ? 'on' : '' ?>">Belum cocok (<?= (int)$belum ?>)</a>
  <a href="<?= e(url('expenses/cc', ['status' => 'sudah'])) ?>" class="<?= $status === 'sudah' ? 'on' : '' ?>">Sudah cocok</a>
</nav>

<div class="card"><div class="hd"><h3><?= $status === 'sudah' ? 'Sudah dicocokkan' : 'Belanja kartu kredit yang belum muncul di tagihan' ?></h3>
  <?php if ($status !== 'sudah'): ?><span class="muted kecil">Perkiraan total <?= rp($nilaiBelum) ?>. Buka email tagihan CC, isi nilai rupiah & tanggal posting (biasanya H+0 s/d H+5), lalu tekan Cocok.</span><?php endif; ?></div>
  <div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">💳</div><p><?= $status === 'sudah' ? 'Belum ada yang dicocokkan.' : 'Semua belanja kartu kredit sudah cocok.' ?></p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl" style="min-width:860px">
    <thead><tr><th>Tgl belanja</th><th>Pengeluaran</th><th class="num">Nominal</th><th class="num">Perkiraan Rp</th>
      <th><?= $status === 'sudah' ? 'Tagihan Rp · posting' : 'Nilai di tagihan (Rp) · tgl posting' ?></th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $x): $hari = (int)floor((strtotime(Util::today()) - strtotime($x['tx_date'])) / 86400); ?>
      <tr>
        <td class="nowrap"><?= e(Util::fmtDate($x['tx_date'])) ?><?php if ($status !== 'sudah' && $hari > 5): ?><br><span class="badge b-kuning kecil"><?= $hari ?> hari lalu</span><?php endif; ?></td>
        <td><a href="<?= e(url('expenses/edit', ['id' => $x['id']])) ?>"><?= e($x['description']) ?></a><br><small><?= e($x['kategori'] ?? '') ?></small></td>
        <td class="num nowrap"><?= e($x['currency']) ?> <?= e(Util::num($x['amount_original'], 2)) ?></td>
        <td class="num"><?= rp($status === 'sudah' ? $x['estimate_idr'] : $x['amount_idr']) ?></td>
        <?php if ($status === 'sudah'): ?>
          <td><b><?= rp($x['amount_idr']) ?></b> · <?= e(Util::fmtDate($x['posting_date'])) ?></td>
          <td><form method="post" action="<?= e(url('expenses/batal_cocok')) ?>" data-konfirmasi="Batalkan pencocokan ini?"><?= Util::csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="btn sm ghost" type="submit">Batalkan</button></form></td>
        <?php else: ?>
          <td colspan="2"><form method="post" action="<?= e(url('expenses/cc_cocok')) ?>" class="row" style="gap:6px;flex-wrap:nowrap"><?= Util::csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <input type="text" name="tagihan" class="rupiah" inputmode="numeric" required value="<?= e(number_format((float)$x['amount_idr'], 0, ',', '.')) ?>" style="width:130px">
            <input type="date" name="posting_date" value="<?= e(min(Util::today(), Util::addDays($x['tx_date'], 2))) ?>" style="width:150px">
            <button class="btn sm" type="submit">Cocok</button></form></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?></div></div>
