<?php /** $aturan, $daftar, $stat */ ?>
<?php View::partial('voucher/_tab_promo', ['aktifPromo' => 'referral']); ?>
<div class="page-head"><h1>Referral — ajak teman</h1>
  <span class="badge <?= Referral::berjalan() ? 'b-hijau' : 'b-abu' ?>"><?= Referral::berjalan() ? 'berjalan' : 'nonaktif' ?></span></div>

<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem">
  Customer punya <b>kode ajak</b> dan tautan sendiri di portal (Akun Saya › Ajak teman). Teman yang membuka tautan lalu mengirim request barang akan tertaut otomatis begitu Anda menjadikan requestnya order untuk <b>customer baru</b>.
  Kalau teman hanya bilang "dari kak Ani" lewat chat, tautkan manual di halaman customer-nya. Saat invoice teman <b>ditutup &amp; lunas</b> pertama kali, hadiah masuk sebagai <b>saldo trip</b> ke pengajak dan/atau teman, lalu otomatis memotong invoice berikutnya.
  Satu teman hanya mendapat hadiah sekali, dan hadiah yang sudah cair tidak ditarik kembali.</p></div></div>

<div class="grid g4" style="margin-bottom:14px">
  <div class="card"><div class="bd"><small class="muted">Teman tertaut</small><div style="font-size:1.6rem;font-weight:800"><?= (int)$stat['tertaut'] ?></div><small class="muted">dari <?= (int)$stat['pengajak'] ?> pengajak</small></div></div>
  <div class="card"><div class="bd"><small class="muted">Hadiah sudah cair</small><div style="font-size:1.6rem;font-weight:800"><?= (int)$stat['cair'] ?></div></div></div>
  <div class="card"><div class="bd"><small class="muted">Saldo ke pengajak</small><div style="font-size:1.3rem;font-weight:800"><?= e(Util::rp($stat['rp_pengajak'])) ?></div></div></div>
  <div class="card"><div class="bd"><small class="muted">Saldo ke teman</small><div style="font-size:1.3rem;font-weight:800"><?= e(Util::rp($stat['rp_teman'])) ?></div></div></div>
</div>

<div class="card"><div class="hd"><h3>Aturan hadiah</h3></div><div class="bd">
  <form method="post" action="<?= e(url('referral/simpan')) ?>"><?= Util::csrfField() ?>
    <label class="chk"><input type="checkbox" name="referral_aktif" value="1" <?= $aturan['aktif'] ? 'checked' : '' ?>> <b>Nyalakan referral</b> (kartu "Ajak teman" muncul di portal)</label>
    <label class="chk" style="margin-top:8px"><input type="checkbox" name="referral_tier_aktif" value="1" <?= Referral::tierAktif() ? 'checked' : '' ?>> <b>Pakai hadiah bertingkat</b> (atur di bagian "Hadiah bertingkat" di bawah — hadiah naik sesuai total belanja teman)</label>
    <div class="grid g2" style="margin-top:10px">
      <div class="field"><label>Hadiah untuk pengajak (Rp)</label><input name="referral_hadiah_pengajak" inputmode="numeric" value="<?= (int)$aturan['pengajak'] ?>"></div>
      <div class="field"><label>Hadiah untuk teman yang diajak (Rp)</label><input name="referral_hadiah_teman" inputmode="numeric" value="<?= (int)$aturan['teman'] ?>"></div>
      <div class="field"><label>Minimal belanja invoice teman (Rp)</label><input name="referral_min_belanja" inputmode="numeric" value="<?= (int)$aturan['min'] ?>"><div class="hint">0 = berapa pun, asal invoice lunas.</div></div>
      <div class="field"><label>Maksimal teman berhadiah per pengajak</label><input name="referral_maks_teman" inputmode="numeric" value="<?= (int)$aturan['maks'] ?>"><div class="hint">0 = tanpa batas.</div></div>
    </div>
    <div class="hint">Perubahan hanya berlaku untuk hadiah yang <b>belum</b> cair. Besaran hadiah ditentukan sendiri — angka di atas bukan rekomendasi.</div>
    <button class="btn" type="submit" style="margin-top:10px">Simpan aturan</button>
  </form></div></div>

<div class="card"><div class="hd"><h3>Siapa mengajak siapa</h3></div><div class="bd" style="overflow-x:auto">
  <?php if (!$daftar): ?><div class="empty"><div class="big">🤝</div><p>Belum ada teman yang tertaut.</p></div><?php else: ?>
  <table class="tbl"><thead><tr><th>Teman</th><th>Diajak oleh</th><th>Tertaut</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($daftar as $r): ?><tr>
    <td><a href="<?= e(url('customers/view', ['id' => $r['friend_id']])) ?>"><?= e($r['friend_name']) ?></a></td>
    <td><a href="<?= e(url('customers/view', ['id' => $r['referrer_id']])) ?>"><?= e($r['referrer_name']) ?></a></td>
    <td><?= e(Util::fmtDate(substr((string)$r['referred_at'], 0, 10))) ?></td>
    <td><?php if ($r['reward_id']): ?>
        <?php if ($r['amount_referrer'] > 0 || $r['amount_friend'] > 0): ?><span class="badge b-hijau">cair</span> <small class="muted"><?= e($r['invoice_number']) ?> · pengajak <?= e(Util::rp($r['amount_referrer'])) ?> · teman <?= e(Util::rp($r['amount_friend'])) ?></small>
        <?php else: ?><span class="badge b-abu">batas tercapai</span> <small class="muted">tanpa hadiah</small><?php endif; ?>
      <?php else: ?><span class="badge b-kuning">menunggu lunas</span><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table><?php endif; ?>
</div></div>

<?php $tiers = Referral::tiers(true); ?>
<div class="card" id="tier"><div class="hd"><h3>Hadiah bertingkat (v1.9.0)</h3></div><div class="bd">
  <p class="muted" style="margin-top:0;font-size:.88rem">Hadiah cair otomatis saat <b>total belanja teman yang sudah lunas</b> (nilai barang, tanpa ongkir) mencapai batas tingkat. Contoh: belanja pertama Rp500.000 → pengajak dapat voucher Rp50.000. Tiap tingkat cair sekali per teman. Kalau pembayaran teman dibatalkan, hadiah yang belum terpakai ditarik kembali. Hadiah saldo/voucher/poin; besarannya Anda tentukan sendiri.
  Nyalakan lewat kotak "Pakai hadiah bertingkat" di atas, lalu Simpan aturan.</p>
  <?php if ($tiers): ?><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Total belanja teman ≥</th><th>Penerima</th><th>Hadiah</th><th></th></tr></thead><tbody>
  <?php foreach ($tiers as $t): ?><tr style="<?= $t['aktif'] ? '' : 'opacity:.55' ?>"><td><b><?= e(Util::rp($t['min_belanja'])) ?></b></td><td><?= e(Referral::PENERIMA_TIER[$t['penerima']] ?? $t['penerima']) ?></td><td><?= e(Referral::JENIS_TIER[$t['jenis']] ?? $t['jenis']) ?>: <b><?= $t['jenis'] === 'poin' ? e(number_format((float)$t['nilai'], 0, ',', '.')) . ' poin' : ($t['nilai_tipe'] === 'persen' ? e(rtrim(rtrim(number_format((float)$t['nilai'], 2, ',', ''), '0'), ',')) . '%' : e(Util::rp($t['nilai']))) ?></b><?= $t['aktif'] ? '' : ' <span class="badge b-abu">nonaktif</span>' ?></td>
    <td class="aksi"><form method="post" action="<?= e(url('referral/tier_hapus')) ?>" data-confirm="Hapus tingkat ini?"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn sm ghost" type="submit">Hapus</button></form></td></tr><?php endforeach; ?></tbody></table></div>
  <?php else: ?><p class="muted">Belum ada tingkat.</p><?php endif; ?>
  <h4 style="margin:14px 0 6px">Tambah tingkat</h4>
  <form method="post" action="<?= e(url('referral/tier_simpan')) ?>" class="grid g2"><?= Util::csrfField() ?>
    <div class="field"><label>Total belanja teman minimal (Rp)</label><input name="min_belanja" inputmode="numeric" required placeholder="mis. 500000"></div>
    <div class="field"><label>Penerima</label><select name="penerima"><?php foreach (Referral::PENERIMA_TIER as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Jenis hadiah</label><select name="jenis"><?php foreach (Referral::JENIS_TIER as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Nilai</label><input name="nilai" inputmode="decimal" required placeholder="Rp / poin / % (voucher)"></div>
    <div class="field"><label>Satuan (khusus voucher)</label><select name="nilai_tipe"><option value="rupiah">Rupiah</option><option value="persen">Persen</option></select></div>
    <div class="field"><label>Voucher: minimal belanja (Rp) · maks potongan (Rp) · berlaku (hari)</label><div style="display:flex;gap:6px"><input name="min_voucher" inputmode="numeric" placeholder="min"><input name="maks_potongan" inputmode="numeric" placeholder="maks"><input name="berlaku_hari" inputmode="numeric" placeholder="30"></div></div>
    <input type="hidden" name="aktif" value="1">
    <div><button class="btn" type="submit">Tambah tingkat</button></div>
  </form>
  <?php $cair = Referral::daftarTierCair(30); if ($cair): ?><h4 style="margin:16px 0 6px">Hadiah bertingkat yang sudah cair</h4><div class="tbl-wrap"><table class="tbl"><tbody>
  <?php foreach ($cair as $x): ?><tr><td><?= e(Util::fmtDate(substr((string)$x['created_at'], 0, 10))) ?></td><td><?= e($x['penerima_name']) ?> <small class="muted">(<?= $x['peran'] === 'teman' ? 'teman' : 'pengajak' ?>)</small></td><td>belanja <?= e($x['friend_name']) ?> ≥ <?= e(Util::rp($x['min_belanja'])) ?></td><td><?= e(Referral::cairTeks($x)) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>
