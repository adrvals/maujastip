<?php /** $v voucher, $stat statistik, $claims daftar klaim, $penerima (voucher khusus) */
$penerima = $penerima ?? [];
$pk = Voucher::persenKlaim($v);
?>
<div class="page-head"><h1><?= e($v['name']) ?></h1>
  <a class="btn ghost" href="<?= e(url('voucher')) ?>">← Semua voucher</a> <a class="btn" href="<?= e(url('voucher/form', ['id' => $v['id']])) ?>">Ubah</a></div>
<div class="card"><div class="bd">
  <p style="margin:0 0 6px"><span class="badge b-biru"><?= e(Voucher::TIPE[$v['tipe']] ?? $v['tipe']) ?></span><?php if (!empty($v['khusus'])): ?> <span class="badge b-kuning">🎁 khusus</span><?php endif; ?>
    <b><?= e(Voucher::ringkas($v)) ?></b> · <small class="muted"><?= e(Voucher::syarat($v) ?: 'tanpa syarat') ?></small></p>
  <?php if ($pk !== null): ?>
    <div class="vc-bar" title="Sudah diklaim <?= (int)$pk ?>%"><i style="width:<?= (int)$pk ?>%"></i></div>
    <small class="muted">Sudah diklaim <?= (int)$pk ?>% (<?= (int)$v['diklaim'] ?> dari <?= (int)$v['kuota'] ?>)</small>
  <?php elseif (!empty($v['khusus'])): ?><small class="muted"><?= (int)$v['diklaim'] ?> dari <?= count($penerima) ?> penerima sudah mengklaim</small>
  <?php else: ?><small class="muted">Diklaim <?= (int)$v['diklaim'] ?> orang · tanpa batas kuota</small><?php endif; ?>
</div></div>
<div class="grid g4" style="margin-bottom:14px">
  <div class="card"><div class="bd"><small class="muted">Diklaim</small><div style="font-size:1.5rem;font-weight:800"><?= (int)$stat['total'] ?></div></div></div>
  <div class="card"><div class="bd"><small class="muted">Siap dipakai</small><div style="font-size:1.5rem;font-weight:800"><?= (int)$stat['per']['diklaim'] ?></div></div></div>
  <div class="card"><div class="bd"><small class="muted">Terpakai</small><div style="font-size:1.5rem;font-weight:800"><?= (int)$stat['dipakai'] ?></div><small class="muted"><?= $stat['nilai_terpakai'] > 0 ? rp($stat['nilai_terpakai']) : '' ?></small></div></div>
  <div class="card"><div class="bd"><small class="muted">Hangus</small><div style="font-size:1.5rem;font-weight:800"><?= (int)$stat['per']['hangus'] ?></div></div></div>
</div>
<?php if (!empty($v['khusus'])):
  $domain = rtrim((string)Settings::get('domain', ''), '/'); $linkP = $domain !== '' ? (preg_match('~^https?://~', $domain) ? $domain : 'https://' . $domain) : url('portal');
  $sudahKlaim = count(array_filter($penerima, fn($p) => $p['klaim_status'] !== null)); ?>
<div class="card" style="margin-bottom:14px"><div class="hd"><h3>🎁 Penerima voucher (<?= count($penerima) ?>) · <?= $sudahKlaim ?> sudah klaim</h3></div><div class="bd" style="padding:0">
  <?php if (!$penerima): ?><div class="empty">Belum ada penerima.</div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th>Status</th><th>Invoice</th><th></th></tr></thead><tbody>
  <?php foreach ($penerima as $p):
      $pesan = WaTpl::isi('voucher', ['{nama}' => (string)$p['invoice_name'], '{voucher}' => (string)$v['name'], '{nilai}' => Voucher::ringkas($v),
          '{sampai}' => Util::fmtDate($v['selesai']), '{link}' => $linkP]); ?>
    <tr>
      <td><a href="<?= e(url('customers/view', ['id' => $p['customer_id']])) ?>"><?= e($p['invoice_name']) ?></a><?php if ($p['alasan']): ?><br><small class="muted"><?= e($p['alasan']) ?></small><?php endif; ?></td>
      <td><?php if ($p['klaim_status'] === null): ?><span class="badge b-kuning">belum klaim</span><?php else: ?><span class="badge <?= in_array($p['klaim_status'], ['terpakai', 'selesai'], true) ? 'b-hijau' : ($p['klaim_status'] === 'hangus' ? 'b-abu' : 'b-biru') ?>"><?= e(Voucher::STATUS[$p['klaim_status']] ?? $p['klaim_status']) ?></span><?php endif; ?></td>
      <td class="mono"><?= e($p['invoice_number'] ?: '—') ?></td>
      <td class="aksi">
        <?php if ($p['wa']): ?><a class="btn sm ghost" target="_blank" rel="noopener noreferrer" href="<?= e(Util::waLink($p['wa'], $pesan)) ?>"<?= Util::waAttr($pesan, (string)$p['invoice_name']) ?>>💬 Kabari WA</a><?php endif; ?>
        <?php if ($p['klaim_status'] === null): ?><form method="post" action="<?= e(url('voucher/penerima_cabut')) ?>" style="display:inline" data-confirm="Cabut <?= e($p['invoice_name']) ?> dari daftar penerima?"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><input type="hidden" name="cid" value="<?= (int)$p['customer_id'] ?>"><button class="btn sm ghost" type="submit">Cabut</button></form><?php endif; ?>
      </td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
  <form method="post" action="<?= e(url('voucher/penerima_tambah')) ?>" style="border-top:1px solid var(--garis,#eee)"><?= Util::csrfField() ?><div class="bd">
    <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
    <div class="field"><label>Tambah penerima (satu nama customer atau kode per baris)</label><textarea name="nama" rows="2" placeholder="mis. RINDA PUTRI"></textarea></div>
    <button class="btn sm" type="submit">Tambah</button>
  </div></form>
</div></div>
<?php endif; ?>
<div class="card"><div class="hd"><h3>Siapa yang mengklaim</h3></div><div class="bd" style="padding:0">
  <?php if (!$claims): ?><div class="empty">Belum ada yang mengklaim.</div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th>Status</th><th>Invoice</th><th>Nilai</th><th>Diklaim</th></tr></thead><tbody>
  <?php foreach ($claims as $c): ?><tr>
    <td><a href="<?= e(url('customers/view', ['id' => $c['customer_id']])) ?>"><?= e($c['invoice_name'] ?: '#' . $c['customer_id']) ?></a></td>
    <td><span class="badge <?= in_array($c['status'], ['terpakai', 'selesai'], true) ? 'b-hijau' : ($c['status'] === 'hangus' ? 'b-abu' : 'b-kuning') ?>"><?= e(Voucher::STATUS[$c['status']] ?? $c['status']) ?></span></td>
    <td class="mono"><?= e($c['invoice_number'] ?: '—') ?></td>
    <td><?= (float)$c['amount'] > 0 ? rp($c['amount']) : '—' ?></td>
    <td><small><?= e(Util::fmtDateTime($c['claimed_at'])) ?></small></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div></div>
