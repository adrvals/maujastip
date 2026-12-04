<?php /** $tab,$q,$stat,$antrean + data tab */
View::partial('voucher/_tab_promo', ['aktifPromo' => 'poinadmin']);
$tabs = ['antrean' => 'Penukaran' . ($antrean ? " ($antrean)" : ''), 'saldo' => 'Saldo customer', 'katalog' => 'Katalog hadiah', 'pengingat' => 'Pengingat hangus', 'pengaturan' => 'Pengaturan'];
$n = fn($x) => number_format((int)$x, 0, ',', '.');
$TS = Poin::STATUS_TUKAR;
?>
<div class="page-head"><h1>Poin M-POINT</h1><span><a class="btn ghost" target="_blank" href="<?= e(url('poin/tukar')) ?>">Lihat halaman Tukar Poin ↗</a></span></div>
<div class="grid g4" style="margin-bottom:14px">
  <div class="card"><div class="bd"><small class="muted">Poin beredar</small><div style="font-size:1.5rem;font-weight:800"><?= $n($stat['beredar']) ?></div><small class="muted"><?= (int)$stat['customer'] ?> customer</small></div></div>
  <div class="card"><div class="bd"><small class="muted">Poin diberikan</small><div style="font-size:1.5rem;font-weight:800"><?= $n($stat['masuk']) ?></div></div></div>
  <div class="card"><div class="bd"><small class="muted">Poin ditukar</small><div style="font-size:1.5rem;font-weight:800"><?= $n($stat['pakai']) ?></div></div></div>
  <div class="card"><div class="bd"><small class="muted">Poin hangus</small><div style="font-size:1.5rem;font-weight:800"><?= $n($stat['hangus']) ?></div></div></div>
</div>
<div class="tabs" style="display:flex;gap:6px;flex-wrap:wrap;margin:10px 0"><?php foreach ($tabs as $k => $l): ?><a class="btn sm <?= $tab === $k ? '' : 'ghost' ?>" href="<?= e(url('poinadmin', ['tab' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?></div>

<?php if ($tab === 'antrean'): ?>
<div class="card"><div class="bd" style="padding:0">
  <?php if (!$tukar): ?><div class="empty"><div class="big">🎁</div><p>Belum ada penukaran.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Waktu</th><th>Customer</th><th>Hadiah</th><th class="num">Poin</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($tukar as $t): ?><tr>
    <td><small><?= e(Util::fmtDateTime($t['created_at'])) ?></small></td>
    <td><a href="<?= e(url('poinadmin/customer', ['id' => $t['customer_id']])) ?>"><?= e($t['invoice_name']) ?></a><br><small class="muted"><?= e(Util::phonePretty($t['wa'])) ?></small></td>
    <td><b><?= e($t['hadiah_nama']) ?></b><?php if ($t['hasil']): ?><br><small class="muted"><?= e($t['hasil']) ?></small><?php endif; ?><?php if ($t['catatan']): ?><br><small class="muted"><?= e($t['catatan']) ?></small><?php endif; ?></td>
    <td class="num"><?= $n($t['poin']) ?></td>
    <td><span class="badge <?= $t['status'] === 'selesai' ? 'b-hijau' : ($t['status'] === 'batal' ? 'b-abu' : 'b-kuning') ?>"><?= e($TS[$t['status']] ?? $t['status']) ?></span></td>
    <td class="aksi" style="min-width:330px"><?php if ($t['status'] === 'menunggu'): ?><div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
      <form method="post" action="<?= e(url('poinadmin/tukar_aksi')) ?>" style="display:inline-flex;gap:6px"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="aksi" value="selesai"><input name="catatan" maxlength="200" placeholder="Catatan (mis. dikirim bareng invoice X)" style="min-width:190px"><button class="btn sm" type="submit" style="white-space:nowrap">Selesai</button></form>
      <form method="post" action="<?= e(url('poinadmin/tukar_aksi')) ?>" style="display:inline-flex;gap:6px" data-confirm="Batalkan penukaran ini? Poin dikembalikan ke customer."><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="aksi" value="batal"><input name="alasan" required maxlength="200" placeholder="Alasan"><button class="btn sm ghost" type="submit" style="white-space:nowrap">Batalkan</button></form>
      <a class="btn sm ghost" target="_blank" rel="noopener" href="<?= e(Util::waLink($t['wa'], 'Halo ' . $t['invoice_name'] . ', hadiah tukar poin "' . $t['hadiah_nama'] . '" sedang kami siapkan 🎁')) ?>">WA</a></div>
    <?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>

<?php elseif ($tab === 'saldo'): ?>
<form method="get" action="<?= e(url()) ?>" style="display:flex;gap:6px;margin-bottom:10px"><input type="hidden" name="r" value="poinadmin"><input type="hidden" name="tab" value="saldo"><input name="q" value="<?= e($q) ?>" placeholder="Cari nama / nomor WA" style="min-width:240px"><button class="btn sm" type="submit">Cari</button></form>
<div class="card"><div class="bd" style="padding:0">
  <?php if (!$saldo): ?><div class="empty"><p>Belum ada customer yang punya poin. Poin masuk setelah pembayaran invoice diterima. Untuk trip yang sedang berjalan, pakai "Bagikan poin untuk invoice yang sudah lunas" di tab Pengaturan.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th class="num">Saldo</th><th class="num">Total pernah dapat</th><th></th></tr></thead><tbody>
  <?php foreach ($saldo as $s): ?><tr><td><a href="<?= e(url('poinadmin/customer', ['id' => $s['id']])) ?>"><?= e($s['invoice_name']) ?></a><br><small class="muted"><?= e(Util::phonePretty($s['wa'])) ?></small></td>
    <td class="num"><b style="<?= (int)$s['saldo'] < 0 ? 'color:#c0392b' : '' ?>"><?= $n($s['saldo']) ?></b></td><td class="num"><?= $n($s['total']) ?></td>
    <td class="aksi"><a class="btn sm ghost" href="<?= e(url('poinadmin/customer', ['id' => $s['id']])) ?>">Riwayat</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>

<?php elseif ($tab === 'katalog'): ?>
<p><a class="btn" href="<?= e(url('poinadmin/hadiah_form')) ?>">+ Hadiah baru</a></p>
<div class="card"><div class="bd" style="padding:0">
  <?php if (!$hadiah): ?><div class="empty"><div class="big">🎁</div><p>Katalog masih kosong. Tambahkan hadiah (voucher, saldo, gratis ongkir, merchandise…) dan tentukan harga poinnya sendiri.</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Hadiah</th><th>Jenis</th><th class="num">Harga poin</th><th>Stok</th><th></th></tr></thead><tbody>
  <?php foreach ($hadiah as $h): $sisa = Poin::sisaStok($h); ?><tr style="<?= $h['aktif'] ? '' : 'opacity:.55' ?>">
    <td style="display:flex;gap:10px;align-items:center"><?php if ($h['foto']): ?><img class="thumb" src="<?= e(Util::asset($h['foto'])) ?>" alt=""><?php endif; ?><span><b><?= e($h['nama']) ?></b><?php if (!$h['aktif']): ?> <span class="badge b-abu">nonaktif</span><?php endif; ?></span></td>
    <td><?= e(Poin::JENIS_HADIAH[$h['jenis']] ?? $h['jenis']) ?><?php if ($h['jenis'] !== 'manual'): ?><br><small class="muted"><?= $h['nilai_tipe'] === 'persen' ? e(rtrim(rtrim((string)$h['nilai'], '0'), '.')) . '%' : e(Util::rp($h['nilai'])) ?></small><?php endif; ?></td>
    <td class="num"><b><?= $n($h['poin']) ?></b></td>
    <td><?= $sisa === null ? 'tanpa batas' : $sisa . ' tersisa' ?><br><small class="muted"><?= (int)$h['tertukar'] ?> sudah ditukar</small></td>
    <td class="aksi"><a class="btn sm ghost" href="<?= e(url('poinadmin/hadiah_form', ['id' => $h['id']])) ?>">Ubah</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>

<?php elseif ($tab === 'pengingat'): ?>
<div class="card"><div class="hd"><h3>Poin yang hangus dalam <?= (int)Poin::pengingatHari() ?> hari</h3></div><div class="bd" style="padding:0">
  <?php if (!$ingat): ?><div class="empty"><p>Tidak ada poin yang akan hangus dalam waktu dekat. 👍</p></div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th class="num">Poin</th><th>Hangus mulai</th><th></th></tr></thead><tbody>
  <?php foreach ($ingat as $r): $pesan = 'Halo ' . $r['invoice_name'] . ', kamu punya ' . $n($r['n']) . ' poin yang akan hangus pada ' . Util::fmtDate($r['tgl']) . '. Yuk tukar sebelum hangus: ' . url('poin/tukar'); ?>
    <tr><td><a href="<?= e(url('poinadmin/customer', ['id' => $r['id']])) ?>"><?= e($r['invoice_name']) ?></a></td><td class="num"><b><?= $n($r['n']) ?></b></td><td><?= e(Util::fmtDate($r['tgl'])) ?></td>
      <td class="aksi"><a class="btn sm" target="_blank" rel="noopener" href="<?= e(Util::waLink($r['wa'], $pesan)) ?>">Ingatkan via WA</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>

<?php else: ?>
<form method="post" action="<?= e(url('poinadmin/pengaturan')) ?>" class="card"><?= Util::csrfField() ?><div class="bd">
  <label class="chk"><input type="checkbox" name="poin_aktif" value="1" <?= Poin::aktif() ? 'checked' : '' ?>> <b>Sistem poin berjalan</b> (poin baru dibagikan &amp; halaman Tukar Poin tampil)</label>
  <div class="grid g2" style="margin-top:10px">
    <div class="field"><label>Rupiah per 1 poin</label><input name="poin_rp_per_poin" inputmode="numeric" value="<?= (int)Poin::rpPerPoin() ?>"><div class="hint">1000 = Rp10.000 dapat 10 poin (prorata). Dasar poin: nilai barang setelah diskon &amp; voucher, tanpa ongkir dan biaya tambahan. Poin hanya masuk setelah invoice lunas.</div></div>
    <div class="field"><label>Masa berlaku poin (hari)</label><input name="poin_masa_hari" inputmode="numeric" value="<?= (int)Poin::masaHari() ?>"><div class="hint">Dihitung per poin sejak didapat; dipakai yang paling cepat hangus lebih dulu.</div></div>
    <div class="field"><label>Pengingat hangus (hari sebelumnya)</label><input name="poin_pengingat_hari" inputmode="numeric" value="<?= (int)Poin::pengingatHari() ?>"></div>
    <div class="field"><label>Bonus poin akun baru (daftar di Ready Stock)</label><input name="poin_bonus_daftar" inputmode="numeric" value="<?= (int)Settings::int('poin_bonus_daftar', 0) ?>"><div class="hint">0 = tidak ada bonus.</div></div>
    <div class="field"><label>Bonus poin ulasan yang ditampilkan</label><input name="poin_bonus_ulasan" inputmode="numeric" value="<?= (int)Settings::int('poin_bonus_ulasan', 0) ?>"><div class="hint">Diberikan sekali per ulasan saat Anda menampilkannya. 0 = tidak ada.</div></div>
  </div>
  <p class="hint">Mengubah aturan hanya berlaku untuk poin berikutnya; poin yang sudah masuk tidak berubah.</p>
</div><div class="ft"><button class="btn" type="submit">Simpan aturan</button></div></form>

<div class="card"><div class="hd"><h3>Bagikan poin untuk invoice yang sudah lunas</h3></div><div class="bd">
  <p class="muted" style="margin-top:0">Fitur poin baru jalan setelah update ini, jadi invoice yang sudah lunas sebelumnya belum punya poin. Pilih trip, lihat pratinjau, lalu bagikan. Aman diulang (tidak menggandakan).</p>
  <form method="get" action="<?= e(url()) ?>" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center"><input type="hidden" name="r" value="poinadmin"><input type="hidden" name="tab" value="pengaturan">
    <select name="trip"><?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$tripPilih === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?><?= (int)$t['id'] === (int)$tripBerjalan ? ' (berjalan)' : '' ?></option><?php endforeach; ?></select>
    <button class="btn sm ghost" type="submit">Lihat pratinjau</button></form>
  <?php if ($retro): ?>
    <p><b><?= (int)$retro['invoice'] ?></b> invoice lunas → <b><?= $n($retro['poin']) ?></b> poin untuk <b><?= (int)$retro['customer'] ?></b> customer.</p>
    <?php if ($retro['invoice'] > 0): ?><form method="post" action="<?= e(url('poinadmin/retro')) ?>" data-confirm="Bagikan <?= (int)$retro['poin'] ?> poin ke <?= (int)$retro['customer'] ?> customer?"><?= Util::csrfField() ?><input type="hidden" name="trip_id" value="<?= (int)$tripPilih ?>"><button class="btn" type="submit">Bagikan poin sekarang</button></form><?php endif; ?>
  <?php endif; ?>
</div></div>
<?php endif; ?>
