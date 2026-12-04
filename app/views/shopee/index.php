<div class="page-head"><h1>Pengiriman</h1>
  <span class="badge b-biru"><?= number_format($total, 0, ',', '.') ?> baris CO · <?= rp($nilai) ?> memotong tagihan</span>
  <a class="btn" href="<?= e(url('shopee/bulk')) ?>">✎ Tulis cepat (tabel)</a>
</div>
<?php View::partial('kirim/_tab', ['tab' => 'co']); ?>

<div class="co-ringkas">
  <a class="kotak-jelas nanti <?= $f['mode'] === 'nanti' ? 'dipilih' : '' ?>" href="<?= e(url('shopee', ['mode' => 'nanti'])) ?>">
    <b><?= (int)$ring['nanti'] ?> saldo isi nanti</b><span>CO sudah dipilih di Packing, saldonya belum diisi. Isi langsung di tabel.</span></a>
  <a class="kotak-jelas potong <?= $f['mode'] === 'potong' ? 'dipilih' : '' ?>" href="<?= e(url('shopee', ['mode' => 'potong'])) ?>">
    <b><?= (int)$ring['potong'] ?> memotong tagihan</b><span>Saldo checkout jadi pembayaran (metode Checkout Shopee) dan mengurangi sisa invoice.</span></a>
  <a class="kotak-jelas ongkir <?= $f['mode'] === 'ongkir' ? 'dipilih' : '' ?>" href="<?= e(url('shopee', ['mode' => 'ongkir'])) ?>">
    <b><?= (int)$ring['ongkir'] ?> tanpa saldo</b><span>Sudah lunas, Shopee hanya untuk gratis ongkir. Tagihan tidak berubah.</span></a>
</div>

<form method="get" class="card filter-ringkas" data-noguard><input type="hidden" name="r" value="shopee">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="nama customer / nomor resi"></div>
    <div class="field"><label>Jenis</label><select name="mode" onchange="this.form.submit()"><option value="">Semua</option>
      <?php foreach (ShopeeRepo::MODE_PENDEK as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['mode'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Dari</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label>Sampai</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
  </div><div class="btn-group"><button class="btn sm" type="submit">Filter</button>
    <a class="btn sm ghost" href="<?= e(url('shopee')) ?>">Reset</a></div></div>
</form>

<div class="card" data-co-url="<?= e(url('shopee/ubah')) ?>" data-co-tambah-url="<?= e(url('shopee/tambah')) ?>" data-csrf="<?= e(Util::csrf()) ?>"><div class="hd"><h3>Daftar CO Shopee</h3>
  <span class="muted kecil">Saldo, resi, dan ekspedisi bisa diubah langsung di tabel — tersimpan otomatis dan invoice ikut menyesuaikan.</span></div>
<div class="bd" style="padding:0">
  <?php if (!$rows): ?>
    <div class="empty"><div class="big">🛒</div><p>Belum ada CO Shopee<?= $f['mode'] || $f['q'] ? ' pada filter ini' : '' ?>.</p>
      <p class="muted kecil">Baris dibuat otomatis saat <b>CO Shopee</b> dipilih di Packing, atau lewat tulis cepat.</p>
      <a class="btn" href="<?= e(url('shopee/bulk')) ?>">Tulis cepat (tabel)</a></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl" style="min-width:980px">
    <thead><tr><th>Tanggal</th><th>Customer</th><th style="min-width:190px">Saldo checkout</th>
      <th>Ekspedisi</th><th>Resi</th><th>Invoice</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr data-co-baris="<?= (int)$r['id'] ?>" class="<?= $r['mode'] === 'nanti' ? 'baris-nanti' : '' ?>">
        <td class="nowrap"><?= e(Util::fmtDate(substr((string)$r['created_at'], 0, 10))) ?></td>
        <td><a href="<?= e(url('customers/view', ['id' => $r['customer_id']])) ?>"><?= e($r['invoice_name']) ?></a>
          <?php if ($r['mode'] === 'nanti'): ?><br><span class="badge b-kuning kecil">saldo belum diisi</span><?php endif; ?></td>
        <td><?= ShopeeRepo::htmlPilihSaldo($r) ?></td>
        <td><input type="text" data-co-ekspedisi list="dl-ekspedisi" value="<?= e($r['expedition']) ?>" placeholder="SPX…" style="min-width:110px"></td>
        <td><input type="text" data-co-resi class="mono" value="<?= e($r['resi']) ?>" placeholder="resi" style="min-width:130px"></td>
        <td class="mono kecil" data-co-info><?php if ($r['invoice_number']): ?>
            <a href="<?= e(url('invoices/view', ['id' => $r['invoice_id']])) ?>"><?= e($r['invoice_number']) ?></a> ·
            <?= (float)$r['balance'] > 0.5 ? 'sisa ' . rp($r['balance']) : ((float)$r['balance'] < -0.5 ? 'lebih bayar ' . rp(-(float)$r['balance']) : 'lunas') ?>
          <?php else: ?>—<?php endif; ?>
          <?php if (!empty($r['shipped_at'])): ?><br><span class="badge b-hijau">sudah dikirim</span><?php endif; ?></td>
        <td class="nowrap">
          <form method="post" action="<?= e(url('shopee/cancel')) ?>" style="display:inline"
                data-konfirmasi="Batalkan baris CO Shopee ini? Kalau saldonya memotong tagihan, pembayarannya ikut dibatalkan dan invoice dihitung ulang. Kalau ini CO terakhir invoice tsb, centang CO Shopee di Packing ikut lepas.">
            <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn sm hapus" type="submit">Batalkan</button></form>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <datalist id="dl-ekspedisi"><?php foreach (ShopeeRepo::ekspedisi() as $ek): ?><option value="<?= e($ek) ?>"><?php endforeach; ?></datalist>
  <?php endif; ?>
</div>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="ft"><div class="pager">
  <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
    <?php if ($i === $page): ?><span class="now"><?= $i ?></span>
    <?php else: ?><a href="<?= e(url('shopee', $f + ['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?><span class="muted">dari <?= $pages ?> halaman</span>
</div></div><?php endif; ?>
</div>
