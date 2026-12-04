<div class="page-head"><h1>Saldo Refund</h1></div>

<div class="grid g3" style="margin-bottom:16px">
  <div class="stat warn"><div class="lbl">Kelebihan bayar belum diputuskan</div><div class="val"><?= rp($totalLebih) ?></div>
    <div class="sub"><?= count($lebih) ?> invoice</div></div>
  <div class="stat good"><div class="lbl">Saldo lebih bayar aktif (otomatis ke batch berikutnya)</div><div class="val"><?= rp($totalSaldo) ?></div>
    <div class="sub"><?= count($saldo) ?> customer · otomatis terpakai di invoice berikutnya</div></div>
  <div class="stat"><div class="lbl">Cara kerja</div>
    <div class="sub" style="font-size:.84rem;line-height:1.5">Kelebihan bayar masuk ke sini <b>otomatis</b> — dari barang yang tidak ada / dikeluarkan dari invoice, atau DP yang berlebih.</div></div>
</div>

<form method="get" class="cari-satu" data-noguard><input type="hidden" name="r" value="refund">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama customer / nomor invoice…"><button class="btn ghost" type="submit">Cari</button></form>

<div class="card"><div class="hd"><h3>1. Kelebihan bayar — perlu diputuskan</h3></div>
  <div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl" style="min-width:820px">
    <thead><tr><th>Customer</th><th>Invoice</th><th>Sebab</th><th class="num">Total</th><th class="num">Dibayar</th><th class="num">Lebih</th><th style="min-width:330px">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$lebih): ?><tr><td colspan="7" class="empty">Tidak ada kelebihan bayar. 🎉</td></tr><?php endif; ?>
    <?php foreach ($lebih as $r): ?>
      <tr>
        <td><a href="<?= e(url('customers/view', ['id' => (int)$r['cid']])) ?>"><b><?= e($r['invoice_name']) ?></b></a></td>
        <td class="mono"><a href="<?= e(url('invoices/view', ['id' => (int)$r['id']])) ?>"><?= e($r['number']) ?></a></td>
        <td><span class="badge b-<?= (int)$r['barang_kurang'] ? 'oranye' : 'ungu' ?>"><?= (int)$r['barang_kurang'] ? 'Barang tidak ada / kurang' : 'DP berlebih' ?></span></td>
        <td class="num"><?= rp($r['total']) ?></td>
        <td class="num"><?= rp($r['paid']) ?></td>
        <td class="num"><b style="color:var(--mint-600)"><?= rp($r['lebih']) ?></b></td>
        <td>
          <div class="btn-group">
            <form method="post" action="<?= e(url('refund/proses')) ?>" data-konfirmasi="Catat <?= e(rp($r['lebih'])) ?> untuk <?= e($r['invoice_name']) ?> sebagai SUDAH DIREFUND lewat transfer?"><?= Util::csrfField() ?>
              <input type="hidden" name="invoice_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="refund">
              <button class="btn sm ghost" type="submit" data-tahan title="Catat sudah direfund transfer"><?= Icon::svg('bank', 14) ?> Sudah direfund transfer <small>(tahan)</small></button></form>
            <form method="post" action="<?= e(url('refund/proses')) ?>" data-konfirmasi="Jadikan <?= e(rp($r['lebih'])) ?> saldo trip berikutnya untuk <?= e($r['invoice_name']) ?>? Saldonya otomatis memotong invoice customer yang berikutnya."><?= Util::csrfField() ?>
              <input type="hidden" name="invoice_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="saldo">
              <button class="btn sm ok" type="submit" data-tahan title="Jadikan saldo batch berikutnya"><?= Icon::svg('plane', 14) ?> Otomatis pakai ke batch sekarang / berikutnya <small>(tahan)</small></button></form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
</div>

<div class="card"><div class="hd"><h3>2. Saldo lebih bayar customer — masih aktif</h3>
  <span class="muted kecil">Terpakai otomatis begitu customer punya invoice baru. Kalau customer minta uangnya kembali, tandai sudah direfund.</span></div>
  <div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl" style="min-width:680px">
    <thead><tr><th>Customer</th><th>Asal</th><th class="num">Saldo awal</th><th class="num">Sisa</th><th>Dibuat</th><th></th></tr></thead>
    <tbody>
    <?php if (!$saldo): ?><tr><td colspan="6" class="empty">Belum ada saldo trip aktif.</td></tr><?php endif; ?>
    <?php foreach ($saldo as $s): ?>
      <tr><td><a href="<?= e(url('customers/view', ['id' => (int)$s['customer_id']])) ?>"><b><?= e($s['invoice_name']) ?></b></a></td>
        <td class="mono kecil"><?= e($s['asal_number'] ?: '—') ?></td>
        <td class="num"><?= rp($s['amount']) ?></td>
        <td class="num"><b><?= rp($s['sisa']) ?></b></td>
        <td class="kecil muted"><?= e(Util::fmtDate($s['created_at'])) ?></td>
        <td><form method="post" action="<?= e(url('refund/saldo')) ?>" data-konfirmasi="Saldo <?= e(rp($s['sisa'])) ?> milik <?= e($s['invoice_name']) ?> sudah dikembalikan lewat transfer?"><?= Util::csrfField() ?>
          <input type="hidden" name="credit_id" value="<?= (int)$s['id'] ?>"><button class="btn sm ghost" type="submit" data-tahan title="Catat saldo sudah direfund transfer">Sudah direfund transfer <small>(tahan)</small></button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
</div>

<details class="box"><summary>Riwayat (<?= count($riwayat) ?> terakhir)</summary>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Waktu</th><th>Customer</th><th>Jenis</th><th class="num">Nilai</th><th>Asal → dipakai di</th><th>Catatan</th></tr></thead>
    <tbody><?php foreach ($riwayat as $h): ?>
      <tr><td class="nowrap kecil"><?= e(Util::fmtDateTime($h['created_at'])) ?></td><td><?= e($h['invoice_name']) ?></td>
        <td><span class="badge b-<?= $h['kind'] === 'refund' ? 'biru' : 'hijau' ?>"><?= $h['kind'] === 'refund' ? 'Refund transfer' : 'Saldo trip terpakai' ?></span></td>
        <td class="num"><?= rp($h['amount']) ?></td>
        <td class="mono kecil"><?= e($h['asal_number'] ?: '—') ?><?= $h['target_number'] ? ' → ' . e($h['target_number']) : '' ?></td>
        <td class="kecil"><?= e(mb_substr((string)$h['note'], 0, 120)) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</details>
