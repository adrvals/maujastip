<div class="page-head"><h1>Ubah Order</h1>
  <a class="btn ghost" href="<?= e(url('invoices/view', ['id' => $o['invoice_id']])) ?>">← Kembali ke invoice</a></div>
<?php $dibeliEf = !empty($o['bought_at']) ? (int)($o['bought_qty'] ?? $o['qty']) : 0; ?>
<form method="post" class="card" enctype="multipart/form-data" data-autototal
      data-dibeli="<?= $dibeliEf ?>" data-oleh="<?= e((string)$o['bought_by']) ?>" data-tgl="<?= !empty($o['bought_at']) ? e(Util::fmtDateTime($o['bought_at'])) : '' ?>">
  <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="alasan" value="">
  <div class="bd">
    <p class="muted">Customer: <a href="<?= e(url('customers/view', ['id' => $c['id']])) ?>"><b><?= e($c['invoice_name']) ?></b></a></p>
    <div class="field"><label>Nama Barang</label><input type="text" name="item_name" list="saran-barang-kalk" value="<?= e($o['item_name']) ?>" required></div>
    <div class="grid g3">
      <div class="field"><label>Jumlah</label><input type="number" name="qty" value="<?= (int)$o['qty'] ?>" min="1"></div>
      <div class="field"><label>Harga Satuan</label><input type="text" name="unit_price" class="rupiah" value="<?= e(number_format((float)$o['unit_price'], 0, ',', '.')) ?>"></div>
      <div class="field"><label>Subtotal</label><input type="text" readonly data-total value="<?= e(rp($o['subtotal'])) ?>"></div>
    </div>
    <div class="grid g2">
      <div class="field"><label>Sumber</label><select name="source"><option value="">—</option>
        <?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>" <?= $o['source'] === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Tanggal Order</label><input type="date" name="order_date" value="<?= e($o['order_date']) ?>"></div>
    </div>
    <div class="field"><label>Foto Barang</label>
      <?php if ($o['photo']): ?><div style="margin-bottom:6px"><img class="thumb big" src="<?= e(Util::asset($o['photo'])) ?>" alt=""></div><?php endif; ?>
      <input type="file" name="photo" accept="image/*"></div>
    <div class="field"><label>Catatan</label><input type="text" name="notes" value="<?= e($o['notes']) ?>"></div>
    <?php if ($dibeliEf > 0): ?>
      <p style="font-size:.86rem;background:#fff7e0;border:1px solid #f5d98b;border-radius:8px;padding:8px 10px;margin:0 0 8px">
        ⚠ Barang ini <b>sudah dibeli</b> (<?= $dibeliEf ?> pcs<?= $o['bought_by'] ? ' oleh ' . e((string)$o['bought_by']) : '' ?>, <?= e(Util::fmtDateTime($o['bought_at'])) ?>).
        Kalau jumlah dikurangi atau barang dihapus, selisihnya tercatat di laporan <b>Stok lebih</b>.</p>
    <?php endif; ?>
    <p class="muted" style="font-size:.82rem">Status packing: <span class="badge b-<?= e(Util::statusBadge($o['status'])) ?>"><?= e(Util::statusLabel($o['status'])) ?></span> — ubah di menu Packing.</p>
  </div>
  <div class="ft btn-group">
    <button class="btn" type="submit">Simpan</button>
    <a class="btn ghost" href="<?= e(url('invoices/view', ['id' => $o['invoice_id']])) ?>">Batal</a>
  </div>
</form>
<form method="post" action="<?= e(url('orders/delete')) ?>" class="card"><?= Util::csrfField() ?>
  <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
  <div class="bd row">
    <input type="text" name="reason" placeholder="<?= $dibeliEf > 0 ? 'Alasan penghapusan (wajib — barang ini sudah dibeli)' : 'Alasan penghapusan' ?>" <?= $dibeliEf > 0 ? 'required' : '' ?> style="flex:1;min-width:200px">
    <button class="btn danger" type="submit" data-confirm="<?= $dibeliEf > 0 ? 'Barang ini SUDAH DIBELI (' . $dibeliEf . ' pcs). Kalau dihapus, ' . $dibeliEf . ' pcs jadi stok lebih dan tercatat di laporan. Yakin hapus?' : 'Hapus order ini dari invoice?' ?>">Hapus Order</button>
  </div>
</form>
