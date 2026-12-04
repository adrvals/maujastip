<?php
/** Pocket Valas BCA — dompet per mata uang dengan kurs rata-rata tertimbang. */
$r = $ringkas[$ccy] ?? ['saldo' => 0, 'kurs' => 0, 'base' => Fx::base($ccy), 'isi_valas' => 0, 'pakai_valas' => 0];
?>
<div class="page-head"><h1>Pengeluaran</h1>
  <a class="btn" href="<?= e(url('expenses/create')) ?>">+ Catat pengeluaran</a></div>
<?php View::partial('expenses/_tab', ['tab' => 'pocket']); ?>

<nav class="tab-jenis" aria-label="Mata uang pocket">
  <?php foreach ($semua as $c): $rc = $ringkas[$c] ?? null; ?>
    <a href="<?= e(url('expenses/pocket', ['ccy' => $c])) ?>" class="<?= $c === $ccy ? 'on' : '' ?>"><?= e($c) ?><?php if ($rc): ?> · <?= e(Util::num($rc['saldo'], 0)) ?><?php endif; ?></a>
  <?php endforeach; ?>
</nav>

<div class="grid g3" style="margin-bottom:14px">
  <div class="stat <?= $r['saldo'] < 0 ? 'bad' : 'good' ?>"><div class="lbl">Saldo pocket <?= e($ccy) ?></div><div class="val"><?= e(Util::num($r['saldo'], 2)) ?></div>
    <div class="sub"><?= $r['saldo'] < 0 ? 'MINUS — ada isi pocket yang belum dicatat?' : 'isi ' . e(Util::num($r['isi_valas'], 0)) . ' · terpakai ' . e(Util::num($r['pakai_valas'], 0)) ?></div></div>
  <div class="stat"><div class="lbl">Kurs rata-rata</div><div class="val" style="font-size:1.15rem"><?= $r['kurs'] > 0 ? e(Fx::format($ccy, $r['kurs'] * $r['base'], (int)$r['base'])) : '—' ?></div>
    <div class="sub">dipakai untuk belanja pakai pocket</div></div>
  <div class="stat"><div class="lbl">Nilai saldo</div><div class="val"><?= rp(max(0, $r['saldo']) * $r['kurs']) ?></div><div class="sub">uang yang masih ada di pocket</div></div>
</div>

<div class="grid g2">
  <form method="post" action="<?= e(url('expenses/pocket_isi')) ?>" class="card form-hp"><?= Util::csrfField() ?>
    <input type="hidden" name="currency" value="<?= e($ccy) ?>">
    <div class="hd"><h3>Isi Pocket <?= e($ccy) ?></h3></div>
    <div class="bd">
      <div class="grid g2">
        <div class="field"><label>Valas diterima (<?= e($ccy) ?>) *</label><input type="text" name="amount_foreign" inputmode="decimal" required placeholder="50.000"></div>
        <div class="field"><label>Rupiah dibayar *</label><input type="text" name="amount_idr" class="rupiah" inputmode="numeric" required placeholder="Rp"></div>
      </div>
      <div class="grid g2">
        <div class="field"><label>Tanggal</label><input type="date" name="tx_date" value="<?= e(Util::today()) ?>"></div>
        <div class="field"><label>Catatan</label><input type="text" name="note" placeholder="opsional"></div>
      </div>
      <div class="hint">Isi pocket <b>bukan</b> pengeluaran — hanya memindahkan rupiah ke valas. Kalau isi dua kali dengan kurs berbeda, belanja berikutnya otomatis memakai kurs rata-rata keduanya.
        Mutasi BCA untuk isi ini nanti ditandai "Isi Pocket Valas" supaya tidak terhitung pengeluaran.</div>
    </div>
    <div class="ft"><button class="btn" type="submit">Simpan isi pocket</button></div>
  </form>

  <form method="post" action="<?= e(url('expenses/pocket_rekon')) ?>" class="card"><?= Util::csrfField() ?>
    <input type="hidden" name="currency" value="<?= e($ccy) ?>">
    <div class="hd"><h3>Cocok akhir bulan</h3>
      <select onchange="location.href='<?= e(url('expenses/pocket', ['ccy' => $ccy])) ?>&bulan='+this.value" style="width:auto;margin-left:auto">
        <?php for ($i = 0; $i < 12; $i++): $bl = date('Y-m', strtotime("first day of -$i month")); ?>
          <option value="<?= e($bl) ?>" <?= $bl === $bulan ? 'selected' : '' ?>><?= e(Util::bulanNama($bl)) ?></option>
        <?php endfor; ?></select>
      <input type="hidden" name="bulan" value="<?= e($bulan) ?>"></div>
    <div class="bd">
      <p class="kecil muted" style="margin-top:0">File Pocket Valas BCA baru bisa diunduh bulan berikutnya. Setelah ada, centang transaksi yang muncul di file, lalu isi saldo akhirnya.</p>
      <?php if (!$bulanIni): ?><div class="empty kecil">Tidak ada transaksi pocket <?= e($ccy) ?> di bulan ini.</div><?php else: ?>
      <div class="tbl-wrap" style="max-height:280px;overflow:auto"><table class="tbl kecil">
        <thead><tr><th></th><th>Tgl</th><th>Keterangan</th><th class="num">Masuk</th><th class="num">Keluar</th></tr></thead>
        <tbody><?php foreach ($bulanIni as $x): ?>
          <tr><td class="mid"><?php if ($x['jenis'] === 'pakai'): ?><input type="checkbox" name="cocok[]" value="<?= (int)$x['id'] ?>" <?= $x['cocok'] ? 'checked' : '' ?> aria-label="ada di file BCA"><?php else: ?><span title="isi pocket">➕</span><?php endif; ?></td>
            <td class="nowrap"><?= e(Util::fmtDate($x['tgl'])) ?></td><td><?= e(mb_substr((string)$x['ket'], 0, 40)) ?></td>
            <td class="num"><?= $x['masuk'] ? e(Util::num($x['masuk'], 2)) : '' ?></td><td class="num"><?= $x['keluar'] ? e(Util::num($x['keluar'], 2)) : '' ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
      <div class="grid g2" style="margin-top:10px">
        <div class="field"><label>Saldo akhir menurut sistem</label><input type="text" value="<?= e(Util::num($saldoSistemBulan, 2)) ?>" readonly></div>
        <div class="field"><label>Saldo akhir di file BCA *</label><input type="text" name="saldo_bank" inputmode="decimal" required value="<?= $rekon ? e(Util::num($rekon['saldo_bank'], 2)) : '' ?>"></div>
      </div>
      <?php if ($rekon): $sel = (float)$rekon['saldo_bank'] - $saldoSistemBulan; ?>
        <p class="kecil"><?= abs($sel) < 0.005 ? '<span class="badge b-hijau">✓ cocok</span>' : '<span class="badge b-merah">selisih ' . e(Util::num($sel, 2)) . ' ' . e($ccy) . '</span>' ?>
          <span class="muted">disimpan <?= e(Util::fmtDateTime($rekon['updated_at'])) ?></span></p>
      <?php endif; ?>
      <div class="field"><label>Catatan</label><input type="text" name="note" value="<?= e($rekon['note'] ?? '') ?>"></div>
    </div>
    <div class="ft"><button class="btn" type="submit">Simpan hasil cocok</button></div>
  </form>
</div>

<div class="card"><div class="hd"><h3>Riwayat Pocket <?= e($ccy) ?></h3><span class="muted kecil">terbaru di atas · saldo berjalan</span></div>
  <div class="bd" style="padding:0">
  <?php if (!$riwayat): ?><div class="empty">Belum ada isi / pemakaian pocket <?= e($ccy) ?>.</div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl" style="min-width:720px">
    <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="num">Masuk</th><th class="num">Keluar</th><th class="num">Rupiah</th><th class="num">Saldo</th><th></th></tr></thead>
    <tbody><?php foreach (array_slice($riwayat, 0, 200) as $x): ?>
      <tr class="<?= $x['saldo'] < 0 ? 'baris-minus' : '' ?>">
        <td class="nowrap"><?= e(Util::fmtDate($x['tgl'])) ?></td>
        <td><?php if ($x['jenis'] === 'isi'): ?><span class="badge b-hijau">Isi pocket</span> <?= e($x['ket']) ?><?php if (!empty($x['bank_tx_id'])): ?> <small>· mutasi BCA ✓</small><?php endif; ?>
          <?php else: ?><a href="<?= e(url('expenses/edit', ['id' => $x['id']])) ?>"><?= e($x['ket']) ?></a> <small><?= e($x['kategori'] ?? '') ?></small><?php if ($x['cocok']): ?> <span class="badge b-hijau">✓ file BCA</span><?php endif; ?><?php endif; ?></td>
        <td class="num"><?= $x['masuk'] ? e(Util::num($x['masuk'], 2)) : '' ?></td>
        <td class="num"><?= $x['keluar'] ? e(Util::num($x['keluar'], 2)) : '' ?></td>
        <td class="num"><?= rp($x['rp']) ?></td>
        <td class="num"><b><?= e(Util::num($x['saldo'], 2)) ?></b></td>
        <td><?php if ($x['jenis'] === 'isi'): ?>
          <form method="post" action="<?= e(url('expenses/pocket_batal')) ?>" data-konfirmasi="Batalkan catatan isi pocket ini? Nilai rupiah belanja pocket akan dihitung ulang."><?= Util::csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="btn sm hapus" type="submit">Batalkan</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?></div></div>
