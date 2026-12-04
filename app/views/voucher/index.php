<?php /** $rows voucher + ['stat']. */ ?>
<?php View::partial('voucher/_tab_promo', ['aktifPromo' => 'voucher']); ?>
<div class="page-head"><h1>Voucher</h1><a class="btn" href="<?= e(url('voucher/form')) ?>">+ Voucher baru</a></div>
<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem">
  Customer <b>mengklaim</b> voucher dari portal, lalu voucher <b>otomatis dipakai</b> di invoice berikutnya (yang paling menguntungkan customer dipilih lebih dulu).
  Kuota dihitung saat diklaim. Voucher yang tidak terpakai sampai tanggal berakhir <b>hangus</b>. Cashback masuk ke saldo customer setelah invoice lunas.
  <b>Hadiah barang</b> tampil di invoice &amp; Packing tanpa mengubah tagihan.
</p></div></div>
<form method="post" action="<?= e(url('voucher/aturan')) ?>" class="card" id="aturan"><?= Util::csrfField() ?>
  <div class="hd"><h3>Aturan gabung voucher per invoice</h3></div>
  <div class="bd" style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end">
    <div class="field" style="margin:0"><label>Maks. voucher potongan/cashback</label><input type="number" name="maks_diskon" min="1" max="10" value="<?= Voucher::maksUang() ?>" style="max-width:120px"></div>
    <div class="field" style="margin:0"><label>Maks. voucher hadiah barang</label><input type="number" name="maks_hadiah" min="1" max="10" value="<?= Voucher::maksHadiah() ?>" style="max-width:120px"></div>
    <button class="btn" type="submit">Simpan aturan</button>
  </div>
  <div class="bd" style="padding-top:0"><p class="hint" style="margin:0">Bawaan 1 + 1. Voucher yang tidak dicentang "Bisa digabung" selalu dipakai sendirian. Total potongan tidak pernah melebihi total barang. Perubahan berlaku untuk invoice yang masih berjalan (yang sudah ditutup tidak berubah).</p></div>
</form>

<?php if (!$rows): ?>
  <div class="card"><div class="bd"><div class="empty"><div class="big">🎟️</div><p>Belum ada voucher. Buat yang pertama supaya customer punya alasan untuk order lagi.</p></div></div></div>
<?php else: ?>
<div class="card"><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th>Voucher</th><th>Nilai</th><th>Klaim</th><th>Terpakai</th><th>Hangus</th><th>Berlaku</th><th></th></tr></thead>
  <tbody><?php foreach ($rows as $r): $s = $r['stat']; $pk = Voucher::persenKlaim($r); $kadaluarsa = Voucher::kedaluwarsa($r); ?>
    <tr>
      <td><a href="<?= e(url('voucher/lihat', ['id' => $r['id']])) ?>"><b><?= e($r['name']) ?></b></a><br>
        <span class="badge b-biru"><?= e(Voucher::TIPE[$r['tipe']] ?? $r['tipe']) ?></span><?php if (!empty($r['khusus'])): ?> <span class="badge b-kuning">🎁 khusus</span><?php endif; ?><?php if (!empty($r['sendiri'])): ?> <span class="badge b-abu">tidak digabung</span><?php endif; ?><?php if (!empty($r['hanya_baru'])): ?> <span class="badge b-abu">customer pertama</span><?php endif; ?>
        <?php if (!$r['aktif']): ?><span class="badge b-abu">nonaktif</span><?php elseif ($kadaluarsa): ?><span class="badge b-abu">berakhir</span><?php elseif (Voucher::habis($r)): ?><span class="badge b-kuning">kuota habis</span><?php else: ?><span class="badge b-hijau">aktif</span><?php endif; ?></td>
      <td><?= e(Voucher::ringkas($r)) ?><br><small class="muted"><?= e(Voucher::syarat($r) ?: '—') ?></small></td>
      <td><?php if (!empty($r['khusus'])): $nP = (int)Db::val('SELECT COUNT(*) FROM voucher_penerima WHERE voucher_id = ?', [(int)$r['id']], 0); ?><?= (int)$r['diklaim'] ?> / <?= $nP ?> <small class="muted">penerima</small>
        <?php else: ?><?= (int)$r['diklaim'] ?><?= (int)$r['kuota'] > 0 ? ' / ' . (int)$r['kuota'] . ' (' . (int)$pk . '%)' : ' <small class="muted">tanpa batas</small>' ?><?php endif; ?></td>
      <td><?= (int)$s['dipakai'] ?><br><small class="muted"><?= $s['nilai_terpakai'] > 0 ? rp($s['nilai_terpakai']) : '' ?></small></td>
      <td><?= (int)$s['per']['hangus'] ?></td>
      <td><small><?= e($r['mulai'] ? Util::fmtDate($r['mulai']) : 'sekarang') ?> – <?= e(Util::fmtDate($r['selesai'])) ?></small></td>
      <td class="aksi">
        <a class="btn sm ghost" href="<?= e(url('voucher/form', ['id' => $r['id']])) ?>">Ubah</a>
        <form method="post" action="<?= e(url('voucher/aktif')) ?>" style="display:inline"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aktif" value="<?= $r['aktif'] ? '0' : '1' ?>">
          <button class="btn sm ghost" type="submit"><?= $r['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
      </td></tr>
  <?php endforeach; ?></tbody></table></div></div></div>
<?php endif; ?>
