<div class="page-head"><h1>Gabungkan invoice ganda</h1>
  <span class="badge b-biru"><?= (int)$ringkas['customer'] ?> customer</span>
  <a class="btn sm ghost" href="<?= e(url('invoices')) ?>">← Kembali ke Invoice</a>
</div>

<div class="card"><div class="bd">
  <p>Aturannya sekarang: <b>satu customer = satu invoice per trip</b>. Halaman ini mencari customer yang terlanjur punya lebih dari satu invoice di trip yang sedang dibuka
  (biasanya karena pergantian tanggal/periode), lalu menggabungkannya. <b>Tidak ada yang dihapus</b> — invoice yang digabung hanya dibatalkan dengan catatan,
  barangnya pindah ke invoice induk, dan total dihitung ulang.</p>
  <ul style="margin:6px 0 0 18px">
    <li><b>Induk</b> = invoice yang sudah ada pembayarannya / sudah final. Kalau belum ada, invoice yang paling tua.</li>
    <li>Invoice <b>kosong</b> (tanpa barang &amp; tanpa pembayaran) cukup dibatalkan.</li>
    <li>Kalau <b>dua invoice sama-sama sudah ada pembayaran / sudah final</b>, tidak disentuh — ditandai &quot;cek manual&quot;.</li>
  </ul>
</div></div>

<?php if (!$grup): ?>
  <div class="card"><div class="bd"><div class="empty"><div class="big">✅</div><p>Tidak ada customer dengan invoice ganda di trip ini.</p></div></div></div>
<?php else: ?>
<div class="card"><div class="bd">
  <div class="btn-group" style="flex-wrap:wrap;gap:8px;align-items:center">
    <span class="badge b-hijau"><?= (int)$ringkas['digabung'] ?> invoice akan digabung</span>
    <span class="badge b-kuning"><?= (int)$ringkas['dibatalkan'] ?> invoice kosong akan dibatalkan</span>
    <?php if ($ringkas['manual']): ?><span class="badge b-merah"><?= (int)$ringkas['manual'] ?> customer perlu dicek manual</span><?php endif; ?>
  </div>
  <?php if ($ringkas['siap'] > 0): ?>
  <form method="post" action="<?= e(url('invoices/gabung')) ?>" style="margin-top:12px" onsubmit="return confirm('Gabungkan semua yang aman (<?= (int)$ringkas['siap'] ?> customer)? Pastikan sudah backup database.');">
    <?= Util::csrfField() ?>
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="ya" value="1" required>
      <span>Saya sudah backup database, dan mau menggabungkan <b><?= (int)$ringkas['siap'] ?> customer</b> di bawah (yang bertanda &quot;cek manual&quot; tidak ikut).</span></label>
    <button class="btn" type="submit" style="margin-top:8px">Gabungkan semua yang aman</button>
  </form>
  <?php endif; ?>
</div></div>

<div class="card"><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th>Customer</th><th>Invoice induk</th><th>Yang digabung / dibatalkan</th><th class="num">Barang setelah</th><th>Keterangan</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($grup as $g): $in = $g['induk']; $total = (int)($in['n_barang'] ?? 0); foreach ($g['gabung'] as $x) $total += (int)$x['n_barang']; ?>
    <tr>
      <td><b><?= e($g['nama']) ?></b></td>
      <td><?php if ($in): ?><a href="<?= e(url('invoices/view', ['id' => $in['id']])) ?>" target="_blank"><?= e($in['number']) ?></a><br>
        <span class="muted" style="font-size:.78rem"><?= e(Util::statusLabel($in['status'])) ?> · <?= (int)$in['n_barang'] ?> barang · <?= rp($in['total']) ?><?= (float)$in['paid'] != 0.0 ? ' · dibayar ' . rp($in['paid']) : '' ?></span><?php endif; ?></td>
      <td style="font-size:.85rem">
        <?php foreach ($g['gabung'] as $x): ?><div>➜ <a href="<?= e(url('invoices/view', ['id' => $x['id']])) ?>" target="_blank"><?= e($x['number']) ?></a> · <?= (int)$x['n_barang'] ?> barang · <?= rp($x['total']) ?></div><?php endforeach; ?>
        <?php foreach ($g['batalkan'] as $x): ?><div class="muted">✕ <?= e($x['number']) ?> (kosong)</div><?php endforeach; ?>
        </td>
      <td class="num"><?= $g['manual'] === '' ? (int)$total : '—' ?></td>
      <td style="font-size:.82rem"><?= $g['manual'] !== '' ? '<span class="badge b-merah">cek manual</span> ' . e($g['manual']) : (($g['gabung'] || $g['batalkan']) ? '<span class="badge b-hijau">siap</span>' : '') ?></td>
      <td class="nowrap"><?php if ($g['manual'] === '' && ($g['gabung'] || $g['batalkan'])): ?>
        <form method="post" action="<?= e(url('invoices/gabung')) ?>" onsubmit="return confirm('Gabungkan invoice <?= e(addslashes($g['nama'])) ?>?');" style="margin:0">
          <?= Util::csrfField() ?><input type="hidden" name="customer_id" value="<?= (int)$g['customer_id'] ?>"><input type="hidden" name="ya" value="1">
          <button class="btn sm ghost" type="submit">Gabungkan</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div></div>
<?php endif; ?>
