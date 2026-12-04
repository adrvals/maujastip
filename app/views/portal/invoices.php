<?php
/** Portal invoice customer — tema SOFT CLARITY (sesuai draft). $full = rincian invoice terbaru (InvoiceRepo::full). */
$saldoTrip = PaymentRepo::creditBalance((int)$c['id']) + (float)Db::val("SELECT COALESCE(SUM(paid - total),0) FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND paid > total + 0.5", [(int)$c['id']], 0);
$wa = Settings::get('wa_admin');
$nama = $c['invoice_name'];
$balon = 'Ordermu sudah tercatat ✍️';
$poseMj = 'heran';
if ($full) {
    $lk = Jr::langkah($full, $full['orders']);
    $dikirimOk = ($lk[2][2] ?? '') === 'ok';
    $dikemasOk = ($lk[1][2] ?? '') === 'ok';
    $balon = $dikirimOk ? 'Paketmu sudah jalan 🚚' : ($dikemasOk ? 'Barangmu lagi dikemas 📦' : 'Ordermu sudah tercatat ✍️');
    // maskot mengikuti status (tampilan saja, tidak mengubah hitungan)
    $poseMj = $dikirimOk ? 'paspor' : ($dikemasOk ? 'kardus' : 'belanja');
    if ($sisaSemua <= 0.5 && !$dikirimOk) $poseMj = 'hp';
}
$chatOk = Chat::aktif() && PortalAkun::sesiSah((int)$c['id']);   // v30: "Kirim pesan" → "Chat dengan MinJi"
$ik3d = fn(string $ik, string $bg, string $fg) => '<span class="ik3d" style="background:radial-gradient(circle at 35% 30%,#fff,' . $bg . ' 70%);color:' . $fg . '">' . Jr::ikon($ik) . '</span>';
?>
<span hidden data-ingat-simpan data-nama="<?= e($nama) ?>" data-token="<?= e(PortalAkun::tokenIngat((int)$c['id'])) ?>"></span>
<section class="phero"><div class="w"><div><span class="badge"><i style="background:var(--ok);box-shadow:0 0 0 4px var(--okl)"></i>Terverifikasi<?= !empty($full['trip']['name']) ? ' · ' . e($full['trip']['name']) : '' ?></span>
    <h1>Halo, <?= e($nama) ?>! 👋</h1>
    <?php if (Poin::aktif()): ?><?php View::partial('portal/_poin_box', ['info' => Poin::untukPortal((int)$c['id'])]); ?><?php endif; ?>
</div>
  <div class="kjwrap" aria-hidden="true"><span class="balon"><?= e($balon) ?></span><?= Kenji::gambar($poseMj, 130, '', true) ?></div></div></section>

<?php View::partial('portal/_voucher', ['c' => $c, 'tersedia' => $voucher['tersedia'] ?? [], 'popup' => $sisaSemua <= 0.5 && !empty($promoOk), 'balik' => 0]); ?>
<?php if ((int)($_SESSION['daftar_baru'] ?? 0) === (int)$c['id'] && PortalAkun::sesiSah((int)$c['id'])):
  unset($_SESSION['daftar_baru']);
  $vSambut = array_values(array_filter($voucher['tersedia'] ?? [], fn($x) => $x['tipe'] === 'pertama' || !empty($x['hanya_baru']))); ?>
<div class="w"><div class="sambut-baru" role="status">
  <span class="sb-teks"><b>Selamat datang, <?= e($c['invoice_name']) ?>! 🎉</b><br>Akunmu sudah aktif. Mau tanya stok, harga, atau titip barang? Langsung chat dengan <?= e(Chat::nama()) ?> di sini.
    <?php if ($vSambut): ?><br><b>🎁 Ada voucher selamat datang untukmu</b> — klaim di bawah sebelum habis ya.<?php endif; ?></span>
  <span class="sb-aksi"><?php if (Chat::aktif()): ?><button type="button" class="btn u k" data-chat-buka>💬 Chat dengan <?= e(Chat::nama()) ?></button><?php endif; ?>
    <?php if ($vSambut): ?><a class="btn p k" href="#voucher">🎁 Lihat voucher</a><?php endif; ?></span>
</div></div>
<?php endif; ?>
<?php if (PortalAkun::sesiSah((int)$c['id']) && PortalAkun::bannerEmail($c)): ?>
<div class="w"><div class="email-banner" role="note">
  <span class="eb-ik" aria-hidden="true">📧</span>
  <span class="eb-teks"><b>Mau kabar invoice, pembayaran &amp; resi lewat email?</b> Isi emailmu di Akun Saya (opsional).</span>
  <form method="post" action="<?= e(url('portal/akun')) ?>" class="eb-aksi"><?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="aksi" value="email_banner">
    <button class="btn u k" type="submit" name="ke" value="akun">Isi email</button>
    <button class="eb-tutup" type="submit" name="ke" value="tutup" aria-label="Tutup, jangan tampilkan lagi">Nanti saja</button></form>
</div></div>
<?php endif; ?>
<?php if ($chatOk): /* v30 #9: ajakan pasang Aplikasi MJI (tampil hanya bila tidak ada banner lain & belum terpasang) */ ?>
<div class="w"><div class="pwa-banner" data-pwa-banner hidden>
  <img src="<?= e(url('api/ikon', ['ukuran' => 192])) ?>" alt="" width="46" height="46">
  <span class="pwa-teks"><b>Pasang Aplikasi MJI 📲</b>Buka invoice & chat <?= e(Chat::nama()) ?> sekali ketuk, plus notifikasi saat dibalas.</span>
  <span class="pwa-aksi"><button class="btn u k" type="button" data-pwa-pasang>Pasang</button><button class="pwa-nanti" type="button" data-pwa-nanti>Nanti saja</button></span>
</div></div>
<?php endif; ?>
<div class="w"><div class="pgrid">
  <div>
    <?php if (!$full): ?>
      <div class="kartu kosong"><div class="kj" aria-hidden="true"><?= Kenji::gambar('heran', 160) ?></div><h2>Belum ada invoice</h2>
        <p class="muted">Kalau baru saja order, tunggu sebentar ya — invoice muncul di sini begitu ordernya dicatat admin.</p>
        <a class="btn u" href="#request"><?= Jr::ikon('tas') ?> Request barang</a></div>
    <?php else: ?>
      <?php View::partial('portal/_inv', ['inv' => $full, 'link' => true, 'c' => $c, 'saldoTrip' => $saldoTrip]); ?>
      <?php View::partial('portal/_rincian_bayar', ['inv' => $full, 'buktiDaftar' => $buktiDaftar, 'terbuka' => false]); ?>
    <?php endif; ?>
    <?php if ($riwayat): ?>
      <details class="kartu riw" <?= $full ? '' : 'open' ?>><summary>Invoice sebelumnya (<?= count($riwayat) ?>)</summary>
        <?php foreach ($riwayat as $i): $t = Jr::tagihan($i); ?>
          <a href="<?= e(url('portal/invoice', ['id' => $i['id']])) ?>"><span><b class="mono"><?= e($i['number']) ?></b><small><?= !empty($i['trip_nama']) ? '<b>' . e($i['trip_nama']) . '</b> · ' : '' ?><?= e(Util::fmtDate($i['start_date'])) ?> – <?= e(Util::fmtDate($i['end_date'])) ?> · <?= rp($i['total']) ?></small></span>
            <span class="st <?= $t['lunas'] ? 'BUKA' : 'PENUH' ?>"><?= $t['lunas'] ? ($t['label'] === 'Lebih bayar' ? 'lebih bayar' : 'lunas') : 'sisa ' . e($t['nilai']) ?></span></a>
        <?php endforeach; ?>
      </details>
    <?php endif; ?>
  </div>
  <div class="samping">
    <?php View::partial('portal/_bayar', ['nominal' => $full ? (float)$full['balance'] : null, 'buktiCid' => (int)$c['id']]); ?>
    <?php if ($full) View::partial('portal/_kurir', ['inv' => $full]); ?>
    <div class="aksi4">
      <?php if ($chatOk): ?><button class="kartu" type="button" data-chat-buka><?= $ik3d('chat', '#EEEDFF', '#5B5BD6') ?><b>Chat dengan <?= e(Chat::nama()) ?></b><small>tanya, bukti bayar, urgent</small></button>
      <?php else: ?><button class="kartu" type="button" data-buka-minta><?= $ik3d('kirim', '#FFEDE2', '#E0703F') ?><b>Kirim pesan</b><small>langsung ke admin</small></button><?php endif; ?>
      <?php if ($wa): ?><a class="kartu" target="_blank" rel="noopener" href="<?= e(Util::waLink($wa, 'Halo admin, saya ' . $nama . ' mau tanya soal titipan saya.')) ?>"><?= $ik3d('wa', '#E1F6EA', '#25A55F') ?><b>WhatsApp</b><small>chat admin</small></a><?php endif; ?>
      <?php if ($full): ?><a class="kartu" href="<?= e(url('portal/gambar', ['id' => $full['id']])) ?>"><?= $ik3d('gambar', '#E6F0FF', '#3F6FD1') ?><b>Simpan gambar</b><small>unduh invoice</small></a><?php endif; ?>
      <a class="kartu" href="<?= e(url('portal/akun', ['cid' => $c['id']])) ?>"><?= $ik3d('orang', '#EFEAFF', '#7A5BE0') ?><b>Akun saya</b><small>alamat, nomor WA, PIN</small></a>
    </div>
    <?php if (!$full && $saldoTrip > 0.5): ?><?php View::partial('portal/_saldo_lebih', ['c' => $c, 'saldoTotal' => $saldoTrip, 'asalHalaman' => 'invoices']); ?><?php endif; ?>
  </div>
</div></div>

<div class="w"><?php View::partial('portal/_bukti', ['c' => $c, 'invAktif' => $full && (float)$full['balance'] > 0.5 ? (int)$full['id'] : 0,
    'daftarInv' => $rows, 'nominal' => $full ? (float)$full['balance'] : 0, 'daftar' => $buktiDaftar]); ?></div>

<div class="w"><div class="dua">
  <?php View::partial('portal/_request', ['pc' => $c, 'beli' => $beli ?? '']); ?>
  <?php if (!$chatOk) View::partial('portal/_minta', ['c' => $c, 'daftarInv' => $rows, 'invAktif' => 0]); /* v30: kotak "Kirim pesan" lama hanya bila chat tidak tersedia */ ?>
</div></div>
<div style="height:30px"></div>

<?php if ($sisaSemua > 0.5): ?>
<?php /* Popup tagihan (prioritas utama): sekali per sesi browser, bisa ditutup dengan X / Nanti saja / Esc / ketuk di luar. */ ?>
<div class="p-modal tagih" data-popup-portal="tagihan" hidden>
  <div class="kotak" role="dialog" aria-modal="true" aria-labelledby="tagih-judul">
    <button class="tutup" type="button" data-tutup-popup aria-label="Tutup">&times;</button>
    <h3 id="tagih-judul" style="margin-right:0">Halo <?= e($nama) ?> 👋</h3>
    <p class="ket" style="margin-bottom:6px">Ada tagihan yang belum lunas:</p>
    <div class="nilai"><?= rp($sisaSemua) ?></div>
    <p class="ket" style="margin:0"><?= count(array_filter($rows, fn($r) => (float)$r['balance'] > 0.5)) ?> invoice menunggu pembayaran</p>
    <div class="aksi">
      <button class="btn u" type="button" data-buka-bukti><?= Jr::ikon('unggah') ?> Kirim bukti transfer</button>
      <a class="btn p" href="#bayar" data-tutup-popup><?= Jr::ikon('koin') ?> Lihat cara bayar</a>
      <button class="nanti" type="button" data-tutup-popup>Nanti saja</button>
    </div>
  </div>
</div>
<?php endif; ?>
