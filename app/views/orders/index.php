<div class="page-head"><h1>Order</h1>
  <span class="badge b-biru"><?= number_format($total, 0, ',', '.') ?> order · <?= rp($nilai) ?></span>
  <a class="btn" href="<?= e(url('orders/bulk')) ?>">✎ Tulis Cepat</a></div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="orders">
  <div class="bd"><div class="grid g6">
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="barang / customer"></div>
    <input type="hidden" name="period_id" value="">
    <div class="field"><label>Status packing</label><select name="status"><option value="">Semua</option>
      <?php foreach (OrderRepo::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(Util::statusLabel($s)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Status belanja</label><select name="beli">
      <option value="">Semua</option>
      <option value="belum" <?= $f['beli'] === 'belum' ? 'selected' : '' ?>>Belum dibeli</option>
      <option value="sudah" <?= $f['beli'] === 'sudah' ? 'selected' : '' ?>>Sudah dibeli</option></select></div>
    <div class="field"><label>Sumber</label><select name="source"><option value="">Semua</option>
      <?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>" <?= $f['source'] === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Dari</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label>Sampai</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
  </div><div class="btn-group"><button class="btn" type="submit">Filter</button><a class="btn ghost" href="<?= e(url('orders')) ?>">Reset</a></div></div>
</form>

<?php /* Daftar nama customer dikirim sekali saja untuk seluruh halaman.
         Dipakai oleh semua kolom "nama" saat edit cepat: bisa memilih nama yang sudah ada,
         atau mengetik nama baru begitu saja. */ ?>
<datalist id="nama-customer">
  <?php foreach ($namaCustomer as $nc): ?><option value="<?= e($nc['invoice_name']) ?>"></option><?php endforeach; ?>
</datalist>

<div class="card"><div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">📝</div><p>Belum ada order.</p><a class="btn" href="<?= e(url('orders/bulk')) ?>">Mulai Tulis Cepat</a></div>
  <?php else: ?>
  <form method="post" action="<?= e(url('orders/bulk_delete')) ?>" id="form-hapus-massal"
        data-konfirmasi="Hapus semua order yang dicentang? Invoice yang terkait akan dihitung ulang otomatis, dan data masih bisa dipulihkan lewat audit log.">
    <?= Util::csrfField() ?>
    <input type="hidden" name="reason" value="Hapus massal dari daftar order">
  <div class="tbl-wrap"><table class="tbl" data-order-tabel>
    <thead><tr>
      <th class="mid" style="width:34px"><input type="checkbox" data-pilih-semua aria-label="Pilih semua di halaman ini"></th>
      <th class="mid">#</th><th>Tanggal</th><th style="min-width:120px">Customer</th><th style="min-width:140px">Barang</th>
      <th class="num">Harga satuan</th><th class="num">Qty</th><th class="num">Subtotal</th>
      <th style="min-width:110px">Status</th><th style="width:120px">Invoice</th><th style="min-width:96px"></th>
    </tr></thead>
    <tbody><?php $operLbl = Oper::label(array_column($rows, 'id')); $tungguO = Persetujuan::menungguUntuk('order', array_column($rows, 'id'));
      $kembaliOrd = url('orders', array_filter(array_diff_key($_GET, ['r' => 1]), 'is_scalar')); ?>
    <?php foreach ($rows as $o): ?>
      <?php $dibeliEf = !empty($o['bought_at']) ? (int)($o['bought_qty'] ?? $o['qty']) : 0; ?>
      <tr data-baris="<?= (int)$o['id'] ?>" data-dibeli="<?= $dibeliEf ?>" data-oleh="<?= e((string)$o['bought_by']) ?>"
          data-tgl="<?= !empty($o['bought_at']) ? e(Util::fmtDateTime($o['bought_at'])) : '' ?>">
        <td class="mid"><input type="checkbox" name="ids[]" value="<?= (int)$o['id'] ?>" data-pilih aria-label="Pilih order ini"></td>
        <td class="mid muted nowrap"><?= (int)$o["live_seq"] ?></td>
        <td class="nowrap"><?= e(Util::fmtDate($o['order_date'])) ?></td>

        <td class="potong" data-sel="nama" data-nilai="<?= e($o['invoice_name']) ?>" title="<?= e($o['invoice_name']) ?>">
          <a href="<?= e(url('customers/view', ['id' => $o['customer_id']])) ?>"><?= e($o['invoice_name']) ?></a><?= Prioritas::lencana($o) ?>
          <?php if (!empty($tunggakanMap[(int)$o['customer_id']])): ?><br><span class="badge b-merah" style="font-size:.66rem;padding:1px 6px" title="Masih ada sisa tagihan belum lunas di trip sebelumnya">⚠️ Sisa trip lalu <?= rp($tunggakanMap[(int)$o['customer_id']]) ?></span><?php endif; ?></td>

        <td class="potong" data-sel="barang" data-nilai="<?= e($o['item_name']) ?>" title="<?= e($o['item_name']) ?>">
          <?php if ($o['photo']): ?><img class="thumb" src="<?= e(Util::asset($o['photo'])) ?>" alt=""> <?php endif; ?><?= e($o['item_name']) ?>
          <?php if ($o['notes']): ?><br><small class="muted"><?= e($o['notes']) ?></small><?php endif; ?>
          <?php foreach ($operLbl[(int)$o['id']] ?? [] as $l): ?><br><span class="tanda-oper"><?= e($l) ?></span><?php endforeach; ?>
          <?php if (isset($tungguO[(int)$o['id']])): ?><br><span class="tanda-setuju"><?= e($tungguO[(int)$o['id']]) ?></span><?php endif; ?></td>

        <td class="num" data-sel="harga" data-nilai="<?= (float)$o['unit_price'] ?>"><?= rp($o['unit_price']) ?></td>
        <td class="num" data-sel="qty" data-nilai="<?= (int)$o['qty'] ?>"><?= (int)$o['qty'] ?><?= (int)$o['billed_qty'] !== (int)$o['qty'] ? ' <span class="badge b-kuning">→' . (int)$o['billed_qty'] . '</span>' : '' ?></td>
        <td class="num" data-sel="subtotal"><b><?= rp($o['subtotal']) ?></b></td>

        <?php /* Dua status berdampingan:
                 1) status packing (belum dicek / ada / kurang / kosong) — dari halaman Packing
                 2) status belanja (belum / sudah dibeli di negara tujuan) — otomatis dari Daftar Belanja */ ?>
        <td class="status2">
          <span class="badge b-<?= e(Util::statusBadge($o['status'])) ?>"><?= e(Util::statusLabel($o['status'])) ?></span>
          <?php if (Belanja::penuh($o)): ?>
            <span class="badge b-hijau" data-lencana-beli title="Ditandai di Daftar Belanja <?= e(Util::fmtDateTime($o['bought_at'])) ?><?= $o['bought_by'] ? ' oleh ' . e((string)$o['bought_by']) : '' ?>">Sudah dibeli</span>
          <?php elseif (!empty($o['bought_at'])): ?>
            <span class="badge b-kuning" data-lencana-beli title="Qty dinaikkan setelah sebagian dibeli — sisanya ada di Daftar Belanja">Kurang <?= (int)Belanja::pcsBelum($o) ?> pcs</span>
          <?php else: ?>
            <span class="badge b-abu" data-lencana-beli>Belum dibeli</span>
          <?php endif; ?>
          <?php if (Belanja::lebih($o) > 0): ?>
            <span class="badge b-kuning" title="Terbeli lebih banyak dari yang dibutuhkan — lihat laporan Stok lebih">Lebih <?= (int)Belanja::lebih($o) ?> pcs</span>
          <?php endif; ?>
        </td>

        <?php /* Nomor invoice bisa sangat panjang (mis. INV-PHILIPPINESBATCH58-006-R2).
                 Kalau dibiarkan, kolom aksi terdorong keluar layar — jadi ditampilkan terpotong
                 dengan nomor lengkapnya muncul saat kursor diarahkan ke atasnya. */ ?>
        <td class="mono"><?php if ($o['invoice_number']): ?>
          <a class="inv-nomor" title="<?= e($o['invoice_number']) ?>"
             href="<?= e(url('invoices/view', ['id' => $o['invoice_id']])) ?>"><?= e($o['invoice_number']) ?></a>
        <?php else: ?>—<?php endif; ?></td>
        <td class="nowrap aksi-baris">
          <button class="btn sm ghost" type="button" data-edit-cepat>Edit cepat</button>
          <a class="btn sm ghost" href="<?= e(url('orders/edit', ['id' => $o['id']])) ?>">Detail</a>
          <?php if (empty($o['rs']) && Oper::maks($o) > 0): ?><a class="btn sm ghost" href="<?= e(url('oper', ['order_id' => (int)$o['id'], 'kembali' => $kembaliOrd])) ?>" title="Oper barang ke customer lain">↪ Oper</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>

  <?php /* Bilah ini menempel di bawah layar dan hanya muncul begitu ada yang dicentang. */ ?>
  <div class="bar-pilih" data-bar-pilih hidden>
    <span><b data-jumlah-pilih>0</b> order dipilih</span>
    <button class="btn sm ghost" type="button" data-batal-pilih>Batalkan pilihan</button>
    <button class="btn sm hapus" type="submit">Hapus terpilih</button>
  </div>
  </form>
  <?php endif; ?>
</div>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="ft"><div class="pager">
  <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
    <?php if ($i === $page): ?><span class="now"><?= $i ?></span><?php else: ?>
    <a href="<?= e(url('orders', $f + ['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?><span class="muted">dari <?= $pages ?> halaman</span>
</div></div><?php endif; ?>
</div>

<?php /* Alamat yang dipakai edit cepat + token keamanannya. */ ?>
<div hidden data-order-cepat data-url="<?= e(url('orders/quick')) ?>" data-csrf="<?= e(Util::csrf()) ?>"></div>
