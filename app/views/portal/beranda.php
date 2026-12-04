<?php
/**
 * Halaman depan — tema SOFT CLARITY (sama dengan draft pilihan "1 · Soft Clarity").
 * Semua teks & data dari Konten Website (menu admin); desain, ikon, dan maskot terkunci.
 * Data dari controller: $q, $hasil, $trips, $testi, $faq
 */
$k = fn(string $x) => e(Konten::t($x));
$brand = Settings::get('business_name');
$wa = Settings::get('wa_admin');
$tiket = array_slice(array_values(array_filter($trips, fn($t) => $t['pub_status'] === 'BUKA')), 0, 2);
if (count($tiket) < 2) $tiket = array_slice($trips, 0, 2);
$tujuan = array_slice(array_values(array_unique(array_filter(array_map(fn($t) => trim((string)($t['country'] ?: $t['name'])), $trips)))), 0, 3);
$status = Konten::t('web_status_admin');
$angka = Konten::angkaCustomer();
$cover = ['linear-gradient(120deg,#8B9CF6,#B8A6F8)', 'linear-gradient(120deg,#F7A4A4,#F9C4A6)', 'linear-gradient(120deg,#7ED3C0,#8DB7F2)'];
$av = ['#6C63D9', '#E0759A', '#2E9E6A', '#E08A3C', '#3F7FD1'];
$unggul = [['invoice', '#EDEBFF', '#6C63D9'], ['koin', '#E1F6EE', '#1E9E78'], ['kotak', '#FFEDE2', '#E0703F'], ['truk', '#E6F0FF', '#3F6FD1']];
$warnaKanal = ['wa' => ['#E1F6EA', '#25A55F'], 'grup' => ['#E6F0FF', '#3F6FD1'], 'kom' => ['#EFEAFF', '#7A5BE0'], 'ig' => ['#FFE9EF', '#E1306C'], 'tt' => ['#1E2150', '#fff']];
$ik3d = fn(string $ik, string $bg, string $fg) => '<span class="ik3d" style="background:radial-gradient(circle at 35% 30%,#fff,' . $bg . ' 70%);color:' . $fg . '">' . Jr::ikon($ik) . '</span>';
$instruksi = array_values(array_filter(array_map('trim', preg_split('/\R/', Konten::t('web_bayar_instruksi')))));
$rek = preg_replace('/\D/', '', Settings::get('bank_account'));
$qris = Settings::get('qris_path');
$kanal = array_values(array_filter([
    $wa ? ['wa', 'WhatsApp Admin', Util::waLink($wa, 'Halo admin ' . $brand . ', saya mau tanya soal titipan.')] : null,
    Settings::get('link_group') ? ['grup', Settings::get('portal_grup_label') ?: 'Grup WhatsApp', Jr::aman(Settings::get('link_group'))] : null,
    Settings::get('link_community') ? ['kom', Settings::get('portal_community_label') ?: 'Community WhatsApp', Jr::aman(Settings::get('link_community'))] : null,
    Settings::get('link_instagram') ? ['ig', Settings::get('portal_ig_label') ?: 'Instagram', Jr::aman(Settings::get('link_instagram'))] : null,
    Settings::get('link_tiktok') ? ['tt', Settings::get('portal_tiktok_label') ?: 'TikTok', Jr::aman(Settings::get('link_tiktok'))] : null,
]));
?>
<section class="hero" id="cek"><div class="w">
  <div class="hero-teks">
    <?php $badge = Konten::badgeHero(); if ($badge !== ''): ?><span class="badge"><i></i><?= e($badge) ?></span><?php endif; ?>
    <h1><?= $k('web_hero_judul') ?> <span class="hl"><?= $k('web_hero_sorot') ?></span></h1>
    <p class="desk muted"><?= nl2br($k('web_hero_desk')) ?></p>
    <div class="aksi">
      <a class="btn u" href="#request"><?= Jr::ikon('tas') ?> <?= $k('web_hero_tombol1') ?> <?= Jr::ikon('panah') ?></a>
      <?php if ($wa): ?><a class="btn p" target="_blank" rel="noopener" href="<?= e($kanal[0][2]) ?>"><span style="color:#25A55F;display:flex;width:18px"><?= Jr::ikon('wa') ?></span> <?= $k('web_hero_tombol2') ?></a><?php endif; ?>
    </div>
    <?php if ($status !== ''): ?><p class="status-admin"><i></i><?= e($status) ?></p><?php endif; ?>
    <div class="ingat" data-ingat-kartu hidden>
      <div><small class="muted">Masuk lagi sebagai</small><br><b data-ingat-nama></b></div>
      <div class="aksi"><a class="btn u" data-ingat-lanjut data-base="<?= e(url('portal/lanjut') . '&t=') ?>" href="#"><?= Jr::ikon('tameng') ?> Lanjut, masukkan PIN</a>
        <button class="bukan" type="button" data-ingat-bukan>Bukan kamu?</button></div>
    </div>
    <label class="ceklbl" for="cek-nama"><?= $k('web_cek_label') ?> <span style="width:14px;display:flex;color:var(--ok)"><?= Jr::ikon('tameng') ?></span></label>
    <form class="cek" method="get" action="<?= e(url()) ?>" role="search">
      <input type="hidden" name="r" value="portal">
      <?= Jr::ikon('cari') ?>
      <input id="cek-nama" type="search" name="q" value="<?= e($q) ?>" required minlength="2" maxlength="80" autocomplete="name" placeholder="<?= $k('web_cek_ph') ?>">
      <button type="submit"><?= $k('web_cek_tombol') ?></button>
    </form>
    <div class="cekket muted"><?= Jr::ikon('tameng') ?> <span><?= e(Konten::ketCek()) ?></span></div>
    <?php if (Daftar::aktif()): ?>
    <div class="cek-baru" id="daftar">
      <span class="cb-teks"><b>Customer baru? 👋</b>Daftar sendiri di sini — tidak perlu sebut nomor WhatsApp di live. Setelah daftar bisa langsung chat admin.</span>
      <a class="btn u k" href="<?= e(url('daftar')) ?>">Daftar sekarang <?= Jr::ikon('panah') ?></a>
    </div>
    <?php endif; ?>
    <?php if ($q !== '' && $hasil): ?>
    <div class="kartu hasil" id="hasil">
      <b>Pilih nama kamu</b>
      <p class="muted">Ketemu <?= count($hasil) ?> nama. Setelah dipilih, masukkan kode verifikasi.</p>
      <?php foreach ($hasil as $h): ?>
        <a href="<?= e(url('portal/verify', ['cid' => $h['id']])) ?>">
          <i><?= e(mb_strtoupper(mb_substr(ltrim($h['nama'], '@'), 0, 1))) ?></i>
          <span><b><?= e($h['nama']) ?></b><small>WA <?= e($h['wa']) ?> · <?= (int)$h['invoice'] ?> invoice</small></span>
          <em><?= Jr::ikon('panah') ?></em>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="adegan" aria-hidden="true">
    <div class="kota"><?= Jr::ikon('kota') ?></div><div class="pesawat"><?= Jr::ikon('pesawat') ?></div>
    <?php foreach ($tiket as $i => $t): ?>
      <div class="kt <?= $i ? 'b' : 'a' ?>"><div class="cv" style="background:<?= !empty($t['cover_path']) ? "url('" . e(Util::asset($t['cover_path'])) . "') center/cover" : $cover[$i] ?>"><?= e($t['name']) ?></div>
        <small><?= e(Jr::tgl($t['start_date'])) ?> – <?= e(Jr::tgl($t['end_date'])) ?></small></div>
    <?php endforeach; ?>
    <?php if ($tujuan): ?><div class="tiang"><span class="pole"></span><?php foreach ($tujuan as $i => $x): ?><span class="papan" style="bottom:<?= 150 - $i * 56 ?>px"><?= e($x) ?></span><?php endforeach; ?></div><?php endif; ?>
    <div class="tokoh"><?= Kenji::gambar('lambai', 380, '', true) ?><?php if (Konten::t('web_hero_balon') !== ''): ?><span class="jbalon"><?= $k('web_hero_balon') ?></span><?php endif; ?></div>
    <?php if (Konten::t('web_hero_coretan') !== ''): ?><div class="coret"><?= $k('web_hero_coretan') ?></div><?php endif; ?>
  </div>
</div></section>

<div class="w"><div class="baris3">
  <div class="tentang"><span class="eb">Tentang kami</span><h2><?= $k('web_tentang_judul') ?></h2><p class="muted"><?= nl2br($k('web_tentang_teks')) ?></p>
    <a class="btn u k" href="#cara"><?= $k('web_tentang_tombol') ?> <?= Jr::ikon('panah') ?></a></div>
  <div class="statcard"><div><b data-hitung="<?= (int)$angka ?>" data-akhir="<?= $k('web_stat_akhiran') ?>"><?= number_format($angka, 0, ',', '.') ?><?= $k('web_stat_akhiran') ?></b><br><span><?= $k('web_stat_ket') ?></span></div>
    <div class="avs"><?php foreach (array_slice($testi, 0, 4) as $i => $t): ?><i style="background:<?= $av[$i % 5] ?>;color:#fff"><?= e(mb_strtoupper(mb_substr($t['name'], 0, 1))) ?></i><?php endforeach; ?><i class="plus">+</i></div></div>
  <div class="testi" id="testimoni" data-carbox><div class="atas"><h3><?= $k('web_testi_judul') ?></h3>
    <?php if (count($testi) > 1): ?><div class="panah"><button type="button" data-prev aria-label="Sebelumnya">‹</button><button type="button" data-next aria-label="Berikutnya">›</button></div><?php endif; ?></div>
    <?php if ($testi): ?>
    <div class="car" data-car><div class="jalur">
      <?php foreach ($testi as $i => $t): $r = max(0, min(5, (int)$t['rating'])); ?>
      <div class="kartu tc"><div class="org">
        <?php if (!empty($t['photo'])): ?><img class="foto" src="<?= e(Util::asset($t['photo'])) ?>" alt="" loading="lazy"><?php else: ?><span class="foto" style="background:<?= $av[$i % 5] ?>"><?= e(mb_strtoupper(mb_substr($t['name'], 0, 1))) ?></span><?php endif; ?>
        <div><?php if ($r > 0): ?><div class="bintang" aria-label="Rating <?= $r ?> dari 5"><?= str_repeat('★', $r) . str_repeat('☆', 5 - $r) ?></div><?php endif; ?><q><?= e($t['body']) ?></q></div></div>
        <small>– <?= e($t['name']) ?><?= $t['location'] !== '' ? ' · ' . e($t['location']) : '' ?></small></div>
      <?php endforeach; ?>
    </div><div class="titik" data-titik></div></div>
    <?php else: ?><p class="muted">Testimoni akan tampil di sini.</p><?php endif; ?>
  </div>
</div></div>

<div class="w sek"><div class="sek-kop"><div><span class="eb"><?= $k('web_unggul_eb') ?></span><h2><?= $k('web_unggul_judul') ?></h2></div><?= Kenji::gambar('jempol', 130, 'sek-mj') ?></div>
  <div class="unggul"><?php for ($i = 1; $i <= 4; $i++): ?><div class="kartu"><?= $ik3d(...$unggul[$i - 1]) ?><b><?= $k("web_unggul{$i}_judul") ?></b><span><?= $k("web_unggul{$i}_teks") ?></span></div><?php endfor; ?></div></div>

<?php $rsTeaser = ReadyStock::aktif() ? array_slice(array_values(array_filter(ReadyStock::etalase('', 'terbaru'), fn($x) => (int)$x['qty'] > 0)), 0, 4) : []; ?>
<?php if ($rsTeaser): ?>
<div class="w sek" id="ready-stock"><div class="sek-kop"><div><span class="eb">READY STOCK</span><h2>Siap kirim, tanpa nunggu trip</h2></div><a class="btn p k" href="<?= e(url('rs')) ?>">Lihat semua <?= Jr::ikon('panah') ?></a></div>
  <div class="rsk-grid"><?php foreach ($rsTeaser as $x) View::partial('portal/_rs_kartu', ['s' => $x]); ?></div></div>
<?php endif; ?>
<?php $hdTeaser = Poin::aktif() ? array_slice(Poin::hadiahAktif(), 0, 1) : []; if ($hdTeaser): ?>
<div class="w"><div class="kartu strip-rs"><span class="rs-ic">🎁</span><div class="t"><b>M-POINT: belanja dapat poin, tukar hadiah!</b><span class="muted">Tukar dengan voucher, saldo, atau hadiah spesial.</span></div><a class="btn u" href="<?= e(url('poin/tukar')) ?>">Lihat hadiah</a></div></div>
<?php endif; ?>

<?php $vPublik = array_slice(Voucher::publik() ?: [], 0, 8); if ($vPublik): ?>
<div class="w"><section class="vc-strip" id="voucher-publik" aria-label="Voucher">
  <h3 class="vc-judul"><?= Jr::ikon('kupon') ?> Voucher untuk customer<?php if (count($vPublik) > 1): ?><span class="vc-geser<?= count($vPublik) <= 3 ? ' kes' : '' ?>">Geser ›</span><?php endif; ?></h3>
  <div class="tk-grid">
  <?php foreach ($vPublik as $v) View::partial('portal/_tiket', ['v' => $v, 'pop' => false, 'mini' => true,
      'tombol' => '<a class="btn u" href="#cek">Klaim ' . Jr::ikon('panah') . '</a>']); ?>
  </div>
  <?php View::partial('portal/_tiket_sk', ['daftar' => $vPublik]); ?>
  <small class="muted">Masuk dulu lewat kotak Cek Invoice, lalu klaim vouchernya.</small>
</section></div>
<?php endif; ?>

<div class="w sek" id="trip"><div class="sek-kop"><div><span class="eb">TRIP</span><h2><?= $k('web_trip_judul') ?></h2></div><?= Kenji::gambar('paspor', 130, 'sek-mj') ?></div>
  <div class="trips">
    <?php foreach ($trips as $i => $t): $st = $t['pub_status'] === 'PENUH' ? 'PENUH' : 'BUKA'; ?>
      <div class="kartu trip"><div class="cv" style="background:<?= !empty($t['cover_path']) ? "url('" . e(Util::asset($t['cover_path'])) . "') center/cover" : $cover[$i % 3] ?>"><?= e($t['name']) ?></div>
        <div class="bw"><span><?= e(Jr::tgl($t['start_date'])) ?> – <?= e(Jr::tgl($t['end_date'])) ?></span><span class="st <?= $st ?>"><?= $st ?></span></div></div>
    <?php endforeach; ?>
    <?php if (Konten::t('web_trip_next') !== ''): ?><div class="kartu trip next"><?= Jr::ikon('pesawatGaris') ?><b><?= $k('web_trip_next') ?></b></div><?php endif; ?>
  </div></div>

<div class="w"><div class="dua">
  <?php View::partial('portal/_request', ['pc' => null]); ?>
  <div class="kartu dp" id="dp"><div class="kenji-kecil" aria-hidden="true"><?= Kenji::gambar('hp', 120) ?></div>
    <div class="kop"><?= $ik3d('koin', '#EDEBFF', '#6C63D9') ?><div style="padding-right:80px"><h3><?= $k('web_bayar_judul') ?></h3><p><?= nl2br($k('web_bayar_desk')) ?></p></div></div>
    <div class="dp-isi<?= $qris ? '' : ' satu' ?>"><div>
      <?php if ($rek !== ''): ?>
      <div class="rek"><small><?= e(Settings::get('bank_name')) ?> · Rekening resmi</small><div class="no"><span class="mono"><?= e(Jr::rek($rek)) ?></span> <button type="button" title="Salin" aria-label="Salin nomor rekening" data-copy="<?= e($rek) ?>"><?= Jr::ikon('salin') ?></button></div>
        <div class="an">a.n. <?= e(Settings::get('bank_holder')) ?></div></div>
      <?php else: ?><p class="muted">Info rekening belum diisi. Tanya admin lewat WhatsApp ya.</p><?php endif; ?>
      <div class="tombol">
        <?php if ($qris): ?><a class="btn u k" href="<?= e(Util::asset($qris)) ?>" target="_blank" rel="noopener" data-qris><?= Jr::ikon('qr') ?> Lihat QRIS</a><?php endif; ?>
        <?php if ($wa): ?><a class="btn p k" target="_blank" rel="noopener" href="<?= e(Util::waLink($wa, 'Halo admin, saya mau kirim bukti DP.')) ?>"><?= Jr::ikon('kirim') ?> Kirim bukti DP</a><?php endif; ?>
      </div></div>
      <?php if ($qris): ?><a class="kartu qris" href="<?= e(Util::asset($qris)) ?>" target="_blank" rel="noopener" data-qris><img src="<?= e(Util::asset($qris)) ?>" alt="QRIS <?= e($brand) ?>" loading="lazy">Scan untuk DP</a><?php endif; ?>
    </div>
    <?php if ($instruksi): ?><ol class="instruksi"><?php foreach ($instruksi as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ol><?php endif; ?>
  </div>
</div></div>

<div class="w"><div class="tiga" id="bantuan">
  <div id="cara"><h3 class="h3-mj"><span><?= $k('web_cara_judul') ?></span><?= Kenji::gambar('tunjuk', 84, 'cara-mj') ?></h3><div class="langkah"><?php for ($i = 1; $i <= 3; $i++): ?><div><i><?= $i ?></i><b><?= $k("web_cara{$i}_judul") ?></b><span><?= $k("web_cara{$i}_teks") ?></span></div><?php endfor; ?></div></div>
  <div><h3><?= $k('web_kanal_judul') ?></h3>
    <?php if (Konten::t('web_kanal_desk') !== ''): ?><div class="kanal"><p><?= $k('web_kanal_desk') ?></p></div><?php endif; ?>
    <div class="kanal"><?php foreach ($kanal as [$ik, $l, $u]): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener"><?= $ik3d($ik, ...$warnaKanal[$ik]) ?><?= e($l) ?></a><?php endforeach; ?></div>
    <?php if (!$kanal): ?><p class="muted">Kanal kontak belum diisi admin.</p><?php endif; ?></div>
  <div class="faq" data-faq><h3><?= $k('web_faq_judul') ?> <?php if (count($faq) > 4): ?><a href="#bantuan" data-faq-semua>Lihat semua</a><?php endif; ?></h3>
    <?php foreach ($faq as $i => $f): ?><details<?= $i >= 4 ? ' class="lebih" hidden' : '' ?>><summary><?= e($f['question']) ?></summary><p><?= nl2br(e($f['answer'])) ?></p></details><?php endforeach; ?>
    <?php if (!$faq): ?><p class="muted">Punya pertanyaan? Tanya admin lewat kanal di samping.</p><?php endif; ?></div>
</div></div>
