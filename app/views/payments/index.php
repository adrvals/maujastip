<div class="page-head"><h1>Pembayaran &amp; DP</h1>
  <span class="badge b-hijau" title="Uang nyata yang masuk (tanpa pemakaian saldo & penyesuaian)">Total <?= rp($sum) ?></span>
  <a class="btn" href="<?= e(url('payments/create')) ?>">+ Catat Pembayaran Manual</a></div>
<div class="btn-group" style="margin:0 0 12px"><a class="btn sm" href="<?= e(url('payments')) ?>">Riwayat pembayaran</a>
  <a class="btn sm ghost" href="<?= e(url('payments/tagih')) ?>">Perlu ditagih</a></div>
<form method="get" class="card" data-noguard><input type="hidden" name="r" value="payments">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="customer / pengirim / invoice"></div>
    <div class="field"><label>Jenis</label><select name="kind"><option value="">Semua</option>
      <?php foreach (PaymentRepo::KINDS as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['kind'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Dari</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label>Sampai</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
  </div><button class="btn" type="submit">Filter</button></div>
</form>
<div class="card"><div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">💰</div><p>Belum ada pembayaran.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Tanggal</th><th>Customer</th><th>Invoice</th><th>Jenis</th><th>Metode / Pengirim</th><th class="num">Jumlah</th><th></th></tr></thead>
    <tbody><?php $tungguP = Persetujuan::menungguUntuk('payment', array_column($rows, 'id')); foreach ($rows as $p): ?>
      <tr<?= $p['voided_at'] ? ' class="baris-void"' : '' ?>>
        <td class="nowrap"><?= e(Util::fmtDate($p['paid_at'])) ?></td>
        <td><a href="<?= e(url('customers/view', ['id' => $p['customer_id']])) ?>"><?= e($p['invoice_name']) ?></a></td>
        <td class="mono"><?php if ($p['number']): ?><a href="<?= e(url('invoices/view', ['id' => $p['invoice_id']])) ?>"><?= e($p['number']) ?></a><?php else: ?><span class="badge b-abu">saldo customer</span><?php endif; ?></td>
        <td><?= e(PaymentRepo::KINDS[$p['kind']] ?? $p['kind']) ?></td>
        <td><?= e($p['method']) ?><?= $p['sender_name'] ? ' · ' . e($p['sender_name']) : '' ?></td>
        <td class="num"><?= rp($p['amount']) ?></td>
        <td><?php if (isset($tungguP[(int)$p['id']])): ?><span class="tanda-setuju"><?= e($tungguP[(int)$p['id']]) ?></span>
          <?php elseif (!$p['voided_at']): ?>
          <form method="post" action="<?= e(url('payments/void')) ?>"><?= Util::csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button class="btn sm danger-garis" data-tahan title="Batalkan pembayaran <?= e(rp($p['amount'])) ?>">Batal <small>(tahan)</small></button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="ft"><div class="pager"><?= Util::pagerLinks('payments', $f, $page, $pages, '') ?></div></div><?php endif; ?>
</div>
