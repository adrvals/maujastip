<?php /** $tab, $hitung, $rows, $peminat, $mode, $omzet */
$namaBisnis = Settings::get('business_name');
$tabs = ['admin' => 'Perlu tindakan', 'bayar' => 'Menunggu bayar', 'jalan' => 'Berjalan', 'tutup' => 'Selesai / batal'];
$ST = ReadyStock::STATUS;
?>
<div class="page-head"><h1>Ready Stock</h1>
  <span><a class="btn ghost" href="<?= e(url('stoklebih/fisik')) ?>">Atur barang &amp; harga</a> <a class="btn ghost" href="<?= e(url('rsadmin/pengaturan')) ?>">Pengaturan</a> <a class="btn ghost" target="_blank" href="<?= e(url('rs')) ?>">Lihat etalase ↗</a></span></div>

<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem">
  <?php if ($mode['mode'] === 'trip'): ?>✈️ <b>Trip berjalan<?= !empty($mode['trip']['name']) ? ': ' . e($mode['trip']['name']) : '' ?></b> — pesanan Ready Stock langsung di-keep dan masuk invoice trip customer (di bawah garis "Ready Stock"). Tidak perlu konfirmasi.
  <?php else: ?>📦 <b>Tidak ada trip berjalan</b> — pesanan menunggu konfirmasimu, lalu customer punya <?= ReadyStock::bayarMenit() ?> menit untuk membayar. Menunggu konfirmasi lebih dari <?= ReadyStock::adminJam() ?> jam otomatis dibatalkan.<?php endif; ?>
  <?php if ($omzet && $omzet['omzet'] > 0): ?><br>💰 Omzet Ready Stock trip yang dibuka: <b><?= e(Util::rp($omzet['omzet'])) ?></b> (<?= (int)$omzet['pesanan'] ?> pesanan, <?= (int)$omzet['customer'] ?> customer; sudah lunas <?= e(Util::rp($omzet['lunas'])) ?>).<?php endif; ?></p></div></div>

<div class="tabs" style="display:flex;gap:6px;flex-wrap:wrap;margin:10px 0">
  <?php foreach ($tabs as $k => $l): ?><a class="btn sm <?= $tab === $k ? '' : 'ghost' ?>" href="<?= e(url('rsadmin', ['tab' => $k])) ?>"><?= e($l) ?><?= $hitung[$k] > 0 ? ' (' . (int)$hitung[$k] . ')' : '' ?></a><?php endforeach; ?>
  <a class="btn sm <?= $tab === 'peminat' ? '' : 'ghost' ?>" href="<?= e(url('rsadmin', ['tab' => 'peminat'])) ?>">🔔 Peminat<?= $peminat ? ' (' . count($peminat) . ')' : '' ?></a>
</div>

<?php if ($tab === 'peminat'): ?>
<div class="card"><div class="hd"><h3>Menunggu kabar "ready lagi"</h3></div><div class="bd" style="padding:0">
  <?php if (!$peminat): ?><div class="empty"><p>Belum ada peminat yang barangnya sudah ready lagi.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Barang (stok)</th><th>Peminat</th><th>WA</th><th></th></tr></thead><tbody>
  <?php foreach ($peminat as $p): $pesan = 'Halo ' . ($p['nama'] ?: 'kak') . ', ' . $p['item_name'] . ' sudah ready lagi di ' . $namaBisnis . '! Cek di ' . url('rs'); ?>
    <tr><td><b><?= e($p['item_name']) ?></b><br><small class="muted">stok <?= (int)$p['qty'] ?></small></td><td><?= e($p['nama'] ?: '—') ?></td><td><?= e(Util::phonePretty($p['wa'])) ?></td>
      <td class="aksi"><a class="btn sm" target="_blank" rel="noopener" href="<?= e(Util::waLink($p['wa'], $pesan)) ?>">Kabari via WA</a>
        <form method="post" action="<?= e(url('rsadmin/kabari')) ?>" style="display:inline"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn sm ghost" type="submit">Sudah dikabari</button></form></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>
<?php else: ?>
<?php if (!$rows): ?><div class="card"><div class="bd"><div class="empty"><div class="big">🛍️</div><p>Tidak ada pesanan di tab ini.</p></div></div></div><?php endif; ?>
<?php foreach ($rows as $r): ?>
<div class="card" style="margin-bottom:12px"><div class="hd"><h3><span class="mono"><?= e($r['kode']) ?></span> · <?= e($r['invoice_name']) ?></h3>
  <span class="badge <?= in_array($r['status'], ['lunas', 'dikeep'], true) ? 'b-hijau' : (in_array($r['status'], ['ditolak', 'kedaluwarsa', 'batal'], true) ? 'b-abu' : 'b-kuning') ?>"><?= e($ST[$r['status']] ?? $r['status']) ?></span></div>
  <div class="bd">
    <div class="muted" style="font-size:.84rem;margin-bottom:6px"><?= e(Util::fmtDateTime($r['created_at'])) ?> · mode <?= $r['mode'] === 'trip' ? 'trip' : 'mandiri' ?> ·
      <?= e(Util::phonePretty($r['wa'])) ?><?php if ($r['invoice_number']): ?> · invoice <a href="<?= e(url('invoices/view', ['id' => $r['invoice_id']])) ?>"><?= e($r['invoice_number']) ?></a> (sisa <?= e(Util::rp(max(0, (float)$r['invoice_balance']))) ?>)<?php endif; ?></div>
    <table class="tbl"><tbody><?php foreach ($r['items'] as $it): ?><tr style="<?= !empty($it['batal']) ? 'opacity:.5' : '' ?>"><td><?= e($it['item_name']) ?></td><td class="num"><?= (int)$it['qty'] ?> × <?= e(Util::rp($it['harga'])) ?></td><td class="num"><b><?= e(Util::rp($it['subtotal'])) ?></b></td></tr><?php endforeach; ?>
      <tr><td colspan="2"><b>Total barang</b></td><td class="num"><b><?= e(Util::rp($r['total'])) ?></b></td></tr></tbody></table>
    <?php if (trim((string)$r['catatan']) !== ''): ?><p style="margin:8px 0 0"><b>Catatan customer:</b> <?= e($r['catatan']) ?></p><?php endif; ?>
    <?php if ($r['status'] === 'menunggu_admin'): ?><p class="muted" style="margin:8px 0 0">Konfirmasi sebelum <?= e(Util::fmtDateTime($r['admin_batas'])) ?> (<?= e(ReadyStock::sisaWaktu($r['admin_batas'])) ?> lagi), kalau tidak otomatis batal.</p>
    <?php elseif ($r['status'] === 'menunggu_bayar'): ?><p class="muted" style="margin:8px 0 0">Batas bayar <?= e(Util::fmtDateTime($r['expires_at'])) ?> (<?= e(ReadyStock::sisaWaktu($r['expires_at'])) ?> lagi).</p>
    <?php elseif ($r['batal_alasan']): ?><p class="muted" style="margin:8px 0 0">Alasan: <?= e($r['batal_alasan']) ?></p><?php endif; ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;align-items:center">
      <?php if ($r['status'] === 'menunggu_admin'): ?>
        <form method="post" action="<?= e(url('rsadmin/aksi')) ?>" style="display:inline"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="konfirmasi"><input type="hidden" name="tab" value="<?= e($tab) ?>"><button class="btn sm" type="submit">✔ Konfirmasi</button></form>
        <form method="post" action="<?= e(url('rsadmin/aksi')) ?>" style="display:inline-flex;gap:6px"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="tolak"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input name="alasan" required maxlength="200" placeholder="Alasan menolak (terbaca customer)" style="min-width:230px"><button class="btn sm ghost" type="submit">Tolak</button></form>
      <?php elseif ($r['status'] === 'menunggu_bayar'): ?>
        <form method="post" action="<?= e(url('rsadmin/aksi')) ?>" style="display:inline-flex;gap:6px"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="perpanjang"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input name="menit" value="60" inputmode="numeric" style="width:70px" aria-label="menit"><button class="btn sm ghost" type="submit">Perpanjang (menit dari sekarang)</button></form>
      <?php endif; ?>
      <?php if (in_array($r['status'], ReadyStock::AKTIF, true) && $r['status'] !== 'lunas' && !($r['invoice_id'] && (float)$r['invoice_total'] > 0 && (float)$r['invoice_balance'] <= 0.5)): ?>
        <form method="post" action="<?= e(url('rsadmin/aksi')) ?>" style="display:inline-flex;gap:6px" data-confirm="Batalkan pesanan ini? Stok kembali dijual."><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="batal"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input name="alasan" maxlength="200" placeholder="Alasan (opsional)"><button class="btn sm ghost" type="submit" style="color:var(--merah-600,#c0392b)">Batalkan</button></form>
      <?php endif; ?>
      <?php $pesanWa = in_array($r['status'], ['menunggu_bayar'], true)
          ? 'Halo ' . $r['invoice_name'] . ', pesanan Ready Stock ' . $r['kode'] . ' sudah dikonfirmasi. Total ' . Util::rp($r['invoice_total']) . '. Mohon bayar sebelum ' . Util::fmtDateTime($r['expires_at']) . ' ya. Terima kasih 🙏'
          : 'Halo ' . $r['invoice_name'] . ', soal pesanan Ready Stock ' . $r['kode'] . ' ...'; ?>
      <a class="btn sm ghost" target="_blank" rel="noopener" href="<?= e(Util::waLink($r['wa'], $pesanWa)) ?>">WhatsApp customer</a>
    </div>
  </div></div>
<?php endforeach; ?>
<?php endif; ?>
