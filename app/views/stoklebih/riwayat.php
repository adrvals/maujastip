<div class="page-head"><h1>Tinjau barang lama</h1>
  <span class="badge b-kuning"><?= count($rows) ?> barang</span>
  <a class="btn ghost" href="<?= e(url('stoklebih')) ?>">← Stok lebih</a></div>
<?php View::partial('stoklebih/_tab', ['aktif' => 'keputusan', 'nMenunggu' => 0]); ?>

<div class="card"><div class="bd">
  <p class="muted" style="margin:0;font-size:.88rem;line-height:1.55">
    Daftar ini berisi barang yang <b>sudah ditandai dibeli</b>, lalu <b>dihapus</b> atau ditandai <b>tidak tersedia</b> sebelum pencatatan stok lebih otomatis berjalan
    (mulai <?= e(Util::fmtDateTime($mulai)) ?>), jadi tidak pernah masuk ke Stok lebih.
    Periksa satu per satu: kalau barangnya <b>memang ada di tangan</b>, pilih <i>Masukkan ke Stok lebih</i> — barisnya lalu diputuskan seperti biasa (dijual, disimpan sebagai stok fisik, dll.).
    Kalau barangnya sebenarnya <b>tidak pernah terbeli</b> atau sudah tidak ada, pilih <i>Bukan stok</i>.
    Barang yang dihapus <b>bersamaan dalam jumlah banyak</b> ditandai <span class="badge b-oranye">massal</span> — biasanya pembersihan import ulang, jadi tidak dicentang otomatis.</p>
</div></div>

<?php if (!$rows): ?>
  <div class="card"><div class="bd"><div class="empty"><div class="big">✅</div><p>Tidak ada barang lama yang perlu ditinjau.</p></div></div></div>
<?php else: ?>
<form method="post" action="<?= e(url('stoklebih/riwayat')) ?>" data-noguard id="f-riwayat">
  <?= Util::csrfField() ?>
  <div class="card"><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl" style="min-width:820px">
    <thead><tr><th style="width:34px"><input type="checkbox" id="pilih-semua" aria-label="Pilih semua"></th><th>Barang</th><th>Customer</th><th class="num">Pcs</th><th>Dibeli</th><th>Dihapus / tidak tersedia</th><th>Invoice</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><input type="checkbox" name="pilih[]" value="<?= (int)$r['id'] ?>" <?= empty($r['massal']) ? 'checked' : '' ?>></td>
        <td class="potong" title="<?= e($r['item_name']) ?>"><b><?= e($r['item_name']) ?></b><?= !empty($r['massal']) ? ' <span class="badge b-oranye" title="Dihapus bersamaan dengan banyak barang lain">massal</span>' : '' ?></td>
        <td><?= e((string)$r['invoice_name']) ?></td>
        <td class="num"><b><?= (int)$r['pcs'] ?></b></td>
        <td class="nowrap"><?= e(Util::fmtDateTime((string)$r['bought_at'])) ?><?= $r['bought_by'] ? '<br><small class="muted">oleh ' . e((string)$r['bought_by']) . '</small>' : '' ?></td>
        <td class="nowrap"><?= !empty($r['deleted_at']) ? e(Util::fmtDateTime((string)$r['deleted_at'])) . '<br><small class="muted">dihapus</small>' : '<small class="muted">ditandai tidak tersedia</small>' ?></td>
        <td class="mono" style="font-size:.8rem"><?= e((string)$r['invoice_number']) ?><?= ($r['invoice_status'] ?? '') === 'batal' ? ' <span class="badge b-abu">batal</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div></div></div>
  <div class="btn-group" style="margin:12px 0 28px">
    <button class="btn" type="submit" name="mode" value="masuk">Masukkan yang dicentang ke Stok lebih</button>
    <button class="btn ghost" type="submit" name="mode" value="abaikan" data-confirm="Tandai barang yang dicentang sebagai BUKAN stok? Tidak ada yang masuk ke stok.">Bukan stok</button>
  </div>
</form>
<script>
(function () {
  var all = document.getElementById('pilih-semua'); if (!all) return;
  all.addEventListener('change', function () {
    document.querySelectorAll('#f-riwayat input[name="pilih[]"]').forEach(function (c) { c.checked = all.checked; });
  });
})();
</script>
<?php endif; ?>
