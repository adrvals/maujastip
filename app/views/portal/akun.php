<?php
/** Halaman "Akun saya" (v1.5.0). $c customer, $kontak nomor WA tambahan, $prefs pilihan notifikasi. */
$cid = (int)$c['id'];
$alamatOk = PortalAkun::alamatLengkap($c);
$ik3d = fn(string $ik, string $bg, string $fg) => '<span class="ik3d" style="background:radial-gradient(circle at 35% 30%,#fff,' . $bg . ' 70%);color:' . $fg . '">' . Jr::ikon($ik) . '</span>';
$waAdmin = Settings::get('wa_admin');
?>
<section class="phero"><div class="w"><div>
  <a class="kembali" href="<?= e(url('portal/invoices', ['cid' => $cid])) ?>"><?= Jr::ikon('kembali') ?> Invoice saya</a>
  <h1>Akun saya</h1>
  <div class="chips"><span><?= e($c['invoice_name']) ?></span><span class="<?= $alamatOk ? 'w2' : 'w1' ?>"><?= $alamatOk ? 'Alamat lengkap ✓' : 'Alamat belum lengkap' ?></span></div></div>
  <div class="kjwrap" aria-hidden="true"><?= Kenji::gambar('hp', 200, '', true) ?></div></div></section>

<?php
$saldoTotal = (float)($saldoTotal ?? PaymentRepo::creditBalance($cid));
$lebihInv = $lebihInv ?? [];
$riwayatSaldo = $riwayatSaldo ?? [];
$poinInfo = Poin::aktif() ? Poin::untukPortal($cid) : null;
?>
<div class="w" style="padding-top:14px">
  <div class="dompet<?= $poinInfo ? '' : ' satu' ?>">
    <?php if ($poinInfo): $pn = (int)$poinInfo['saldo']; $pk = (int)($poinInfo['terkunci'] ?? 0); ?>
    <div class="kartu dompet-kotak dk-poin">
      <span class="dk-label">M-POINT</span>
      <div class="dk-angka"><b><?= e(Poin::teksSaldo($pn)) ?></b> <small>poin</small></div>
      <?php if ($pk > 0): ?><small class="dk-ket">🔒 <?= e(Poin::teksSaldo($pk)) ?> terkunci</small>
      <?php elseif ((int)($poinInfo['hangus']['n'] ?? 0) > 0): ?><small class="dk-ket dk-merah">⏳ <?= e(Poin::teksSaldo((int)$poinInfo['hangus']['n'])) ?> segera hangus</small><?php endif; ?>
      <div class="dk-aksi"><a class="btn u dk-btn" href="<?= e(url('poin/tukar')) ?>">Tukar poin 🎁</a><a class="dk-link" href="<?= e(url('poin/saya')) ?>">Riwayat →</a></div>
    </div>
    <?php endif; ?>
    <div class="kartu dompet-kotak dk-saldo">
      <span class="dk-label">💰 Saldo</span>
      <div class="dk-angka"><b><?= rp($saldoTotal) ?></b></div>
      <small class="dk-ket">Lebih bayar</small>
      <div class="dk-aksi"><a class="dk-link" href="#saldo-lebih">Kelola →</a></div>
    </div>
  </div>
  <?php if ($saldoTotal > 0.5): ?>
    <div style="margin-top:14px">
      <?php View::partial('portal/_saldo_lebih', ['c' => $c, 'saldoTotal' => $saldoTotal, 'asalHalaman' => 'akun']); ?>
    </div>
  <?php endif; ?>
  <details class="kartu akun saldo-rinci" id="saldo-rinci">
    <summary>Riwayat &amp; keterangan saldo lebih bayar</summary>
    <p class="muted" style="margin:8px 0 0;font-size:.84rem">
      <?php if ($saldoTotal > 0.5): ?>
        Saldo berasal dari kelebihan bayar / barang kosong dan otomatis memotong tagihan berikutnya bila tidak direfund.
      <?php else: ?>
        Saat ini tidak ada kelebihan bayar. Jika ada barang kosong atau pembayaran berlebih, saldomu otomatis muncul di sini.
      <?php endif; ?>
    </p>
    <?php if ($lebihInv || $riwayatSaldo): ?>
      <div style="margin-top:10px;display:grid;gap:6px">
        <?php foreach ($lebihInv as $li): ?>
          <div class="saldo-baris">
            <span><b>Kelebihan bayar <?= e($li['number']) ?></b><br><small class="muted">Dibayar <?= rp($li['paid']) ?> dari total <?= rp($li['total']) ?></small></span>
            <b style="color:#059669">+ <?= rp($li['lebih']) ?></b>
          </div>
        <?php endforeach; ?>
        <?php foreach ($riwayatSaldo as $rs): ?>
          <div class="saldo-baris">
            <span>
              <b><?= $rs['kind'] === 'refund' ? 'Direfund transfer' : ($rs['asal_number'] ? 'Saldo dari ' . e($rs['asal_number']) : 'Saldo lebih bayar') ?></b>
              <br><small class="muted"><?= e($rs['note'] ?: Util::fmtDate($rs['created_at'])) ?><?= !empty($rs['target_number']) ? ' · Dipakai di ' . e($rs['target_number']) : '' ?></small>
            </span>
            <b style="color:<?= $rs['status'] === 'aktif' ? '#059669' : '#64748B' ?>"><?= rp($rs['amount']) ?> (<?= e($rs['status']) ?>)</b>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </details>
</div>
<div class="w"><div class="akun-grid">
  <?php $vm = array_values(array_filter($voucher['milik'] ?? [], fn($m) => ($m['status'] ?? '') === 'diklaim')); if ($vm): ?>
  <details class="kartu akun riw" id="voucher-saya"><summary>🎟️ Voucher saya (<?= count($vm) ?>)</summary>
    <p class="muted" style="margin:0 0 6px;font-size:.82rem">Otomatis dipakai di invoice berikutnya.</p>
    <?php foreach ($vm as $m): ?>
      <div class="baris bukti-baris"><span><b><?= e($m['name']) ?></b>
        <small><?= e(Voucher::ringkas($m)) ?> · <?= $m['tipe'] === 'cashback' ? 'cashback' : ($m['tipe'] === 'hadiah' ? 'hadiah barang' : 'diskon') ?><?= !empty($m['selesai']) ? ' · sampai ' . e(Util::fmtDate($m['selesai'])) : '' ?></small></span></div>
    <?php endforeach; ?>
  </details>
  <?php endif; ?>

  <?php $rf = $referral ?? null; if ($rf): $pesan = 'Hai! Titip belanja luar negeri di ' . Settings::get('business_name') . ' yuk, aku sudah langganan. Lewat link ini kamu bisa langsung kenalan: ' . $rf['link']; ?>
  <div class="kartu akun" id="ajak-teman">
    <div class="kop"><?= $ik3d('orang', '#FFE3EC', '#E0527A') ?><div><h3 aria-level="2">Ajak teman, dapat saldo</h3><p class="muted"><?= e(Referral::syaratTeks($rf['aturan'])) ?></p></div></div>
    <div class="ref-kode"><small>Kode ajakmu</small><b class="mono"><?= e($rf['kode']) ?></b></div>
    <div class="ref-aksi">
      <button type="button" class="btn p" data-copy="<?= e($rf['link']) ?>"><?= Jr::ikon('salin') ?> Salin tautan</button>
      <a class="btn u" target="_blank" rel="noopener" href="<?= e(Util::waLink('', $pesan)) ?>"><?= Jr::ikon('kirim') ?> Bagikan lewat WhatsApp</a>
    </div>
    <p class="muted kecil" style="margin:10px 0 0"><?= (int)$rf['teman'] ?> teman sudah bergabung lewat kamu<?= $rf['cair'] > 0 ? ' · hadiah cair ' . (int)$rf['cair'] . '× (' . e(Util::rp($rf['total'])) . ')' : '' ?>.
      Teman yang sudah pernah belanja tidak dihitung baru. Temanmu cukup membuka tautan itu lalu kirim request barang, atau sebut namamu ke admin.</p>
  </div>
  <?php endif; ?>

  <?php
    $kecValid = JntArea::isExactValid(trim((string)($c['province'] ?? '')), trim((string)($c['city'] ?? '')), trim((string)($c['district'] ?? '')));
    $adaWilayahLama = trim((string)($c['district'] ?? '')) !== '' || trim((string)($c['city'] ?? '')) !== '';
  ?>
  <div class="kartu akun" id="alamat">
    <div class="kop"><?= $ik3d('rumah', '#E1F6EA', '#25A55F') ?><div><h3 aria-level="2">Alamat pengiriman</h3>
      <p class="muted">Dipakai admin untuk mengirim pesananmu. Perubahan langsung terlihat admin.</p></div></div>
    <form class="form" method="post" action="<?= e(url('portal/akun')) ?>" autocomplete="on" data-jnt-picker data-jnt-url="<?= e(url('api/area_jnt')) ?>" data-jnt-valid="<?= $kecValid ? '1' : '0' ?>">
      <?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="alamat">
      <?php $hp = PortalAkun::pilihanHp($c); $nomorList = PortalAkun::nomorTerdaftar($c); ?>
      <div class="p2"><label for="al-nama">Nama penerima <span style="color:#E0556A">*</span></label>
        <input id="al-nama" type="text" name="real_name" required maxlength="190" value="<?= e($c['real_name'] ?? '') ?>" autocomplete="name" placeholder="Nama yang tertulis di paket">
        <small class="muted">Boleh berbeda dari nama di invoice, mis. nama asli, suami, atau kantor.</small></div>
      <div class="p2" data-hp-blok><label>Nomor HP penerima <span style="color:#E0556A">*</span></label>
        <label class="pilih"><input type="radio" name="hp_mode" value="terdaftar" <?= $hp['mode'] === 'terdaftar' ? 'checked' : '' ?>><span>Pakai nomor yang terdaftar</span></label>
        <select name="hp_terdaftar" class="hp-isi" aria-label="Nomor terdaftar">
          <?php foreach ($nomorList as $n): ?><option value="<?= e($n['wa']) ?>" <?= $hp['mode'] === 'terdaftar' && $hp['wa'] === $n['wa'] ? 'selected' : '' ?>><?= e(Util::phonePretty($n['wa'])) ?> — <?= e($n['label']) ?></option><?php endforeach; ?>
        </select>
        <label class="pilih"><input type="radio" name="hp_mode" value="lain" <?= $hp['mode'] === 'lain' ? 'checked' : '' ?>><span>Pakai nomor lain yang aktif</span></label>
        <input type="tel" name="hp_lain" class="hp-isi" inputmode="tel" maxlength="20" value="<?= $hp['mode'] === 'lain' ? e(Util::phonePretty($hp['wa'])) : '' ?>" placeholder="0812 3456 7890" autocomplete="tel" aria-label="Nomor lain">
        <small class="muted">Nomor ini dicetak di label paket dan dihubungi kurir saat mengantar — pastikan aktif.</small></div>
      <div class="p2"><label for="al-alamat">Alamat lengkap <span style="color:#E0556A">*</span></label>
        <textarea id="al-alamat" name="address" rows="3" required maxlength="500" autocomplete="street-address" placeholder="Nama jalan, nomor rumah, RT/RW, patokan"><?= e($c['address'] ?? '') ?></textarea></div>

      <div class="p2 jnt-picker-box">
        <label for="al-cari-kec">Kecamatan Resmi (Wajib Pilih dari Daftar) <span style="color:#E0556A">*</span></label>
        <?php if (!$kecValid && $adaWilayahLama): ?>
          <div class="jnt-warn-box" data-jnt-warn>⚠️ Kecamatan sebelumnya (<b><?= e(($c['district'] ?? '') . ', ' . ($c['city'] ?? '')) ?></b>) belum sesuai daftar resmi ekspedisi. Ketik &amp; pilih ulang dari daftar di bawah ya.</div>
        <?php endif; ?>
        <div class="jnt-terpilih" data-jnt-badge<?= $kecValid ? '' : ' hidden' ?>>
          <span>✅ Wilayah resmi: <b data-jnt-label><?= $kecValid ? e($c['district'] . ' — ' . $c['city'] . ', ' . $c['province']) : '' ?></b></span>
          <button type="button" class="jnt-ubah-btn" data-jnt-ubah>Ubah kecamatan</button>
        </div>
        <div class="jnt-cari-wrap" data-jnt-cari-wrap<?= $kecValid ? ' hidden' : '' ?>>
          <input id="al-cari-kec" type="search" data-jnt-cari autocomplete="off" placeholder="🔍 Ketik nama kecamatanmu (min. 2 huruf), mis. Coblong, Setiabudi, Serpong…">
          <div class="jnt-hasil" data-jnt-hasil hidden></div>
          <small class="muted">Wajib klik salah satu pilihan yang muncul di bawah kotak pencarian (tidak bisa diketik bebas atau disingkat).</small>
        </div>
      </div>

      <div><label for="al-kec">Kecamatan <span style="color:#E0556A">*</span></label>
        <input id="al-kec" type="text" name="district" data-jnt-district required readonly maxlength="100" value="<?= $kecValid ? e($c['district'] ?? '') : '' ?>" placeholder="Otomatis dari pilihan di atas" style="background:#F8FAFC;cursor:not-allowed"></div>
      <div><label for="al-kota">Kota / Kabupaten <span style="color:#E0556A">*</span></label>
        <input id="al-kota" type="text" name="city" data-jnt-city required readonly maxlength="100" value="<?= $kecValid ? e($c['city'] ?? '') : '' ?>" placeholder="Otomatis dari pilihan di atas" style="background:#F8FAFC;cursor:not-allowed"></div>
      <div><label for="al-prov">Provinsi <span style="color:#E0556A">*</span></label>
        <input id="al-prov" type="text" name="province" data-jnt-province required readonly maxlength="100" value="<?= $kecValid ? e($c['province'] ?? '') : '' ?>" placeholder="Otomatis dari pilihan di atas" style="background:#F8FAFC;cursor:not-allowed"></div>
      <div><label for="al-kel">Kelurahan / Desa</label><input id="al-kel" type="text" name="subdistrict" maxlength="100" value="<?= e($c['subdistrict'] ?? '') ?>"></div>
      <div><label for="al-pos">Kode pos</label><input id="al-pos" type="text" name="postal" inputmode="numeric" pattern="\d{5}" maxlength="5" value="<?= e($c['postal'] ?? '') ?>" autocomplete="postal-code" placeholder="5 angka"></div>
      <div class="p2"><button class="btn u" type="submit"><?= Jr::ikon('rumah') ?> Simpan alamat</button></div>
    </form>
  </div>

  <div class="kartu akun" id="kontak">
    <div class="kop"><?= $ik3d('wa', '#E1F6EA', '#25A55F') ?><div><h3 aria-level="2">Nomor WhatsApp</h3>
      <p class="muted">Nomor utama dipakai admin untuk chat denganmu. Kamu boleh menambah nomor lain (mis. suami / kantor).</p></div></div>
    <ul class="daftar-wa">
      <li><span><b class="mono"><?= e(Util::phonePretty($c['wa'])) ?></b><small>Nomor utama</small></span>
        <?php if ($waAdmin): ?><a class="kecil" target="_blank" rel="noopener" href="<?= e(Util::waLink($waAdmin, 'Halo admin, saya ' . $c['invoice_name'] . ' mau ganti nomor WhatsApp utama saya.')) ?>">Ganti lewat admin</a><?php endif; ?></li>
      <?php foreach ($kontak as $k): ?>
      <li><span><b class="mono"><?= e(Util::phonePretty($k['wa'])) ?></b><small><?= e($k['label'] ?: 'Nomor tambahan') ?></small></span>
        <form method="post" action="<?= e(url('portal/akun')) ?>" data-konfirmasi="Hapus nomor ini dari daftarmu?"><?= Util::csrfField() ?>
          <input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="kontak_hapus"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
          <button class="hapus" type="submit" aria-label="Hapus nomor">Hapus</button></form></li>
      <?php endforeach; ?>
    </ul>
    <?php if (count($kontak) < PortalAkun::MAKS_KONTAK): ?>
    <form class="form" method="post" action="<?= e(url('portal/akun')) ?>">
      <?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="kontak_tambah">
      <div><label for="kw-wa">Nomor tambahan</label><input id="kw-wa" type="tel" name="wa" inputmode="tel" required maxlength="20" placeholder="0812 3456 7890"></div>
      <div><label for="kw-label">Keterangan <em>(opsional)</em></label><input id="kw-label" type="text" name="label" maxlength="60" placeholder="mis. Suami"></div>
      <button class="btn p" type="submit">+ Tambah nomor</button>
    </form>
    <?php else: ?><p class="muted kecil">Sudah <?= PortalAkun::MAKS_KONTAK ?> nomor tambahan (maksimal). Hapus salah satu untuk menambah.</p><?php endif; ?>
  </div>

  <div class="kartu akun" id="aplikasi" data-pwa-kartu>
    <div class="kop"><span class="ik3d" style="background:radial-gradient(circle at 35% 30%,#fff,#EEEDFF 70%);color:#5B5BD6">📲</span><div><h3 aria-level="2">Aplikasi MJI</h3>
      <p class="muted">Pasang di layar utama HP — buka invoice & chat <?= e(Chat::nama()) ?> sekali ketuk, dan dapat notifikasi saat dibalas. Gratis, tanpa App Store / Play Store.</p></div></div>
    <p class="pwa-status" data-pwa-status>Memeriksa…</p>
    <button class="btn u" type="button" data-pwa-pasang>📲 Pasang Aplikasi MJI</button>
  </div>

  <div class="kartu akun" id="notif">
    <div class="kop"><?= $ik3d('kirim', '#FFEDE2', '#E0703F') ?><div><h3 aria-level="2">Notifikasi WhatsApp</h3>
      <p class="muted">Pilih kabar yang mau kamu terima dari admin. Pesan penting soal tagihanmu tetap bisa dikirim bila perlu.</p></div></div>
    <form method="post" action="<?= e(url('portal/akun')) ?>">
      <?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="notif">
      <?php foreach (PortalAkun::NOTIF as $k => $label): ?>
        <label class="pilih"><input type="checkbox" name="notif[]" value="<?= e($k) ?>" <?= $prefs[$k] ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
      <?php endforeach; ?>
      <button class="btn p" type="submit" style="margin-top:10px">Simpan pilihan</button>
    </form>
  </div>

  <?php if (Mailer::aktif()): $eOk = !empty($c['email_ok_at']); $ePref = Notif::prefCustomer($c); ?>
  <div class="kartu akun" id="email">
    <div class="kop"><?= $ik3d('kirim', '#E3F1FF', '#3E7FD6') ?><div><h3 aria-level="2">Notifikasi Email <small class="muted">(opsional)</small></h3>
      <p class="muted">Dapat kabar lewat email — gratis &amp; tidak tertimbun chat. Email baru dipakai setelah kamu verifikasi.</p></div></div>
    <form method="post" action="<?= e(url('portal/akun')) ?>">
      <?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="email">
      <div class="form"><div class="p2"><label for="email-cust">Email</label>
      <input id="email-cust" type="email" name="email" value="<?= e((string)($c['email'] ?? '')) ?>" placeholder="namakamu@gmail.com" maxlength="150" autocomplete="email"></div></div>
      <?php if (!empty($c['email'])): ?>
        <p style="margin:6px 0 4px"><?= $eOk ? '<span style="color:#1E8E5A;font-weight:700">✓ Terverifikasi</span>' : '<span style="color:#B7791F;font-weight:700">⏳ Belum diverifikasi</span> — buka email dari kami lalu ketuk tombol verifikasi.' ?></p>
      <?php endif; ?>
      <p class="muted" style="margin:10px 0 4px">Kirimi aku email saat:</p>
      <?php foreach (Notif::CUSTOMER as $k => $label): ?>
        <label class="pilih"><input type="checkbox" name="email_notif[]" value="<?= e($k) ?>" <?= !empty($ePref[$k]) ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
      <?php endforeach; ?>
      <button class="btn p" type="submit" style="margin-top:10px">Simpan email</button>
    </form>
    <?php if (!empty($c['email']) && !$eOk): ?>
      <form method="post" action="<?= e(url('portal/akun')) ?>" style="margin-top:8px"><?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="email_ulang">
        <button class="btn u" type="submit">Kirim ulang tautan verifikasi</button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="kartu akun" id="ulasan-kartu">
    <div class="kop"><?= $ik3d('centang', '#FFF1D6', '#E0A030') ?><div><h3 aria-level="2">Ulasan &amp; rekomendasi trip</h3>
      <p class="muted">Tulis ulasan, kritik, atau saran (boleh pakai nama atau anonim), dan kasih tahu kami negara mana yang seru untuk trip berikutnya.</p></div></div>
    <a class="btn u" href="<?= e(url('portal/ulasan', ['cid' => $cid])) ?>">Tulis sekarang <?= Jr::ikon('panah') ?></a>
  </div>

  <div class="kartu akun" id="request">
    <div class="kop"><?= $ik3d('tas', '#EDEBFF', '#6C63D9') ?><div><h3 aria-level="2">Request barangku</h3>
      <p class="muted">Barang yang pernah kamu minta ke admin beserta kabar terbarunya.</p></div></div>
    <?php if (!$requests): ?><p class="muted">Belum ada request. <a href="<?= e(url('portal/invoices', ['cid' => $cid]) . '#request') ?>">Request barang sekarang</a></p><?php endif; ?>
    <ul class="daftar-req">
      <?php foreach ($requests as $q): $st = (string)$q['status']; ?>
      <li><span><b><?= e($q['item_name']) ?></b><small><?= (int)$q['qty'] > 1 ? (int)$q['qty'] . ' pcs · ' : '' ?>diminta <?= e(Util::fmtDate(substr((string)$q['created_at'], 0, 10))) ?>
        <?php if (!empty($q['admin_note'])): ?><br>Kata admin: <?= e($q['admin_note']) ?><?php endif; ?>
        <?php if ($st === 'ada' && (float)$q['price'] > 0): ?><br>Harga: <?= rp($q['price']) ?><?php endif; ?>
        <?php if ($st === 'dicari'): ?><br>Admin masih mencarikan barangmu — kabar menyusul.<?php endif; ?></small></span>
        <span class="st <?= $st === 'ada' ? 'BUKA' : ($st === 'tidak_ada' ? 'SELESAI' : 'PENUH') ?>"><?= e(RequestRepo::STATUS[$st] ?? $st) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </div>

  <div class="kartu akun" id="aman">
    <div class="kop"><?= $ik3d('gembok', '#EFEAFF', '#7A5BE0') ?><div><h3 aria-level="2">Keamanan</h3>
      <p class="muted">PIN 6 angka membuka invoicemu. Jangan beri tahu siapa pun.</p></div></div>
    <dl class="kv-akun">
      <dt>PIN dibuat</dt><dd><?= !empty($c['pin_set_at']) ? e(Util::fmtDate(substr((string)$c['pin_set_at'], 0, 10))) : '—' ?></dd>
      <dt>Terakhir masuk</dt><dd><?= !empty($c['last_login_at']) ? e(Util::fmtDateTime($c['last_login_at'])) : 'baru saja' ?></dd>
    </dl>
    <a class="btn p" href="<?= e(url('portal/pin', ['cid' => $cid])) ?>"><?= Jr::ikon('gembok') ?> Ganti PIN</a>
    <a class="btn p" href="<?= e(url('portal/logout')) ?>" style="margin-left:8px"><?= Jr::ikon('keluar') ?> Keluar</a>
  </div>

</div></div>
<div style="height:30px"></div>
