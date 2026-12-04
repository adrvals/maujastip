<div class="page-head"><h1>Stok Lebih</h1>
  <span class="badge b-kuning"><?= (int)$nMenunggu ?> menunggu · <?= (int)$pcsMenunggu ?> pcs</span>
  <a class="btn ghost" href="<?= e(url('packing/belanja')) ?>">← Daftar belanja</a></div>
<?php View::partial('stoklebih/_tab', ['aktif' => 'keputusan', 'nMenunggu' => $nMenunggu]); ?>
<?php if (!empty($nRiwayat)): ?>
<div class="alert alert-warn">📋 Ada <b><?= (int)$nRiwayat ?> barang lama</b> yang pernah ditandai dibeli lalu dihapus / tidak tersedia <b>sebelum</b> pencatatan stok lebih berjalan, sehingga belum tercatat.
  <a class="btn sm" href="<?= e(url('stoklebih/riwayat')) ?>">Tinjau &amp; putuskan</a></div>
<?php endif; ?>

<div class="card"><div class="bd">
  <p class="muted" style="margin:0;font-size:.88rem;line-height:1.55">
    Daftar ini muncul <b>otomatis</b> kalau barang yang <b>sudah ditandai dibeli</b> ternyata dikurangi jumlahnya, dihapus,
    atau invoice-nya dibatalkan — artinya barangnya sudah ada di tangan tetapi customer tidak jadi membutuhkannya.
    Putuskan nasibnya (dijual ke customer lain, dipakai untuk request, dikembalikan, atau <b>disimpan sebagai stok fisik</b> — satuannya pilih PCS / PACK / ECER di sebelah pilihan tindakan), lalu tandai selesai.
    Selama belum diputuskan, barangnya tetap terhitung sebagai <b>lebihan fisik</b> di tab "Stok fisik &amp; Ready Stock".
    Kalau customer ternyata jadi mau dan jumlahnya dikembalikan, catatannya hilang sendiri.<br>
    <b>Dari Packing:</b> barang yang sudah dibeli lalu ditandai <i>Kurang</i> / <i>Tidak ada</i> di Packing juga masuk sini. Pastikan fisiknya:
    kalau barangnya memang ada di tangan, pilih tindakan biasa (mis. disimpan sebagai stok fisik); kalau fisiknya memang tidak ada
    (hilang / tidak diterima) pilih <b>Fisik memang tidak ada</b> — tidak jadi stok.</p>
</div></div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="stoklebih">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Tampilkan</label><select name="tampil">
      <option value="menunggu" <?= $tampil === 'menunggu' ? 'selected' : '' ?>>Menunggu keputusan</option>
      <option value="selesai" <?= $tampil === 'selesai' ? 'selected' : '' ?>>Sudah selesai</option>
      <option value="semua" <?= $tampil === 'semua' ? 'selected' : '' ?>>Semua</option></select></div>
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="nama barang / customer"></div>
    <div class="field"><label>Trip</label><select name="trip"><option value="">Trip yang dibuka</option><option value="semua" <?= !empty($semuaTrip) ? 'selected' : '' ?>>Semua trip</option></select></div>
  </div><div class="btn-group"><button class="btn" type="submit">Terapkan</button></div></div>
</form>

<div class="card"><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl" style="min-width:900px">
  <thead><tr><th>Barang</th><th>Customer</th><th class="num">Lebih</th><th>Sebab &amp; alasan</th><th>Dibeli</th><th>Dicatat</th><th style="min-width:300px">Tindak lanjut</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="7" class="empty">Tidak ada catatan<?= $tampil === 'menunggu' ? ' yang menunggu. 🎉' : '.' ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $r):
    $key = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$r['item_name']))); ?>
    <tr>
      <td class="potong" title="<?= e($r['item_name']) ?>"><b><?= e($r['item_name']) ?></b>
        <?php if ((string)$r['status'] === 'menunggu' && ($butuh[$key] ?? 0) > 0): ?>
          <br><span class="badge b-hijau" title="Customer lain masih mencari barang dengan nama yang sama di Daftar belanja">Masih dicari <?= (int)$butuh[$key] ?> pcs di Daftar belanja</span>
        <?php endif; ?></td>
      <td><a href="<?= e(url('customers/view', ['id' => (int)$r['customer_id']])) ?>"><?= e($r['invoice_name']) ?></a>
        <?php if ($r['invoice_number']): ?><br><a class="mono muted" style="font-size:.8rem" href="<?= e(url('invoices/view', ['id' => (int)$r['invoice_id']])) ?>"><?= e($r['invoice_number']) ?></a><?php endif; ?></td>
      <td class="num"><b><?= (int)$r['qty_lebih'] ?></b> pcs</td>
      <td><?= e(StokLebih::SEBAB[$r['sebab']] ?? $r['sebab']) ?><?= (string)$r['sebab'] === 'qty_dikurangi' && $r['qty_sekarang'] !== null ? ' <span class="muted">(sekarang ' . (int)$r['qty_sekarang'] . ' pcs)</span>' : '' ?>
        <?php if (trim((string)$r['alasan']) !== ''): ?><br><small class="muted">“<?= e($r['alasan']) ?>”</small><?php endif; ?></td>
      <td class="nowrap"><?= $r['bought_at'] ? e(Util::fmtDateTime($r['bought_at'])) : '—' ?><?= $r['bought_by'] ? '<br><small class="muted">oleh ' . e((string)$r['bought_by']) . '</small>' : '' ?></td>
      <td class="nowrap"><?= e(Util::fmtDateTime($r['created_at'])) ?><br><small class="muted"><?= e((string)$r['created_by']) ?></small></td>
      <td>
        <?php if ((string)$r['status'] === 'menunggu'):
          foreach (($kandidat[(int)$r['id']] ?? []) as $ko): ?>
          <form method="post" action="<?= e(url('stoklebih/pakai')) ?>" class="row" style="gap:6px;margin-bottom:6px"
                data-konfirmasi="Pindahkan stok ini ke order <?= e($ko['invoice_name']) ?> (kurang <?= (int)$ko['pcs_belum'] ?> pcs)?">
            <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="order_id" value="<?= (int)$ko['id'] ?>">
            <button class="btn sm" type="submit">Pakai untuk <?= e($ko['invoice_name']) ?> (<?= (int)$ko['pcs_belum'] ?> pcs)</button>
          </form>
          <?php endforeach; ?>
          <form method="post" action="<?= e(url('stoklebih/selesai')) ?>" class="row" style="gap:6px;flex-wrap:wrap"
                data-konfirmasi="Tandai selesai? Jumlah terbeli pada barang ini akan diturunkan <?= (int)$r['qty_lebih'] ?> pcs.">
            <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <select name="tindakan" required style="width:auto;max-width:210px">
              <option value="">Pilih tindakan…</option>
              <?php foreach (StokLebih::TINDAKAN as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
            </select>
            <select name="satuan" style="width:auto" title="Satuan stok bila dipilih 'Disimpan sebagai stok fisik'">
              <?php foreach (StokFisik::SATUAN as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="catatan" placeholder="Catatan (opsional)" style="flex:1;min-width:120px">
            <button class="btn sm" type="submit">Selesai</button>
          </form>
        <?php elseif ((string)$r['status'] === 'pulih'): ?>
          <span class="badge b-abu">Pulih sendiri</span> <small class="muted"><?= e((string)$r['catatan']) ?></small>
        <?php else: ?>
          <span class="badge b-hijau"><?= e(StokLebih::labelTindakan((string)$r['tindakan'])) ?></span>
          <br><small class="muted"><?= e(Util::fmtDateTime($r['selesai_at'])) ?> · <?= e((string)$r['selesai_by']) ?><?= trim((string)$r['catatan']) !== '' ? ' — ' . e($r['catatan']) : '' ?></small>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
  <?php if (($pages ?? 1) > 1): ?><div class="ft"><div class="pager"><?= Util::pagerLinks('stoklebih', array_filter(['tampil' => $tampil, 'q' => $q, 'trip' => !empty($semuaTrip) ? 'semua' : ''], fn($v) => $v !== ''), (int)$page, (int)$pages, number_format((int)$total, 0, ',', '.') . ' catatan') ?></div></div><?php endif; ?></div>
