<?php
/**
 * Halaman depan customer (v1.2: jadi halaman utama /portal) dengan maskot Kenji si Backpacker.
 * Semua bagian lama tetap ada (cek invoice, request, DP & QRIS, cara order, kanal, FAQ),
 * ditambah: Tentang kami + angka pencapaian, alasan memilih, testimoni, dan kartu trip.
 */
$wa     = Settings::get('wa_admin');
$bisnis = Settings::get('business_name');
$qris   = Settings::get('qris_path');
$verMode = Settings::get('portal_verify_mode', 'wa4');
$verTeks = $verMode === 'pin' ? 'PIN dari admin' : ($verMode === 'both' ? '4 digit terakhir WhatsApp atau PIN' : '4 digit terakhir nomor WhatsApp kamu');

$judul = Settings::get('portal_hero_judul2') ?: Settings::get('portal_headline');
$judulHtml = e($judul);
foreach (['dibawa pulang', 'dibawain pulang', 'bawain pulang'] as $frasa) {
    if (mb_stripos($judul, $frasa) !== false) {
        $judulHtml = preg_replace('/(' . preg_quote(e($frasa), '/') . ')/iu', '<em>$1</em>', e($judul), 1);
        break;
    }
}
$fmt = function ($n) { $n = (int)preg_replace('/\D/', '', (string)$n); return $n > 0 ? number_format($n, 0, ',', '.') . '+' : ''; };
$angka = array_values(array_filter([
    Settings::get('portal_berdiri') ? [Settings::get('portal_berdiri'), 'berdiri sejak'] : null,
    $fmt($paket) ? [$fmt($paket), 'paket sudah dikirim'] : null,
    $fmt($cust) ? [$fmt($cust), 'customer terlayani'] : null,
    Settings::get('portal_rating') ? [Settings::get('portal_rating') . ' ★', 'rata-rata kepuasan'] : null,
]));
$jejak = [];
foreach (preg_split('/\R/', Settings::get('portal_jejak')) as $b) {
    $p = array_map('trim', explode('|', $b, 2));
    if (($p[0] ?? '') !== '') $jejak[] = [$p[0], $p[1] ?? ''];
}
$testi = [];
foreach (preg_split('/\R/', Settings::get('portal_testimoni')) as $b) {
    $p = array_map('trim', explode('|', $b, 3));
    if (count($p) === 3 && $p[2] !== '') $testi[] = $p;
}
$toko = array_values(array_filter(array_map('trim', explode(',', Settings::get('portal_toko')))));
$warnaTrip = ['linear-gradient(160deg,#9FD3C7,#6C63D9)', 'linear-gradient(160deg,#F6B28E,#E0759A)', 'linear-gradient(160deg,#B8C6F5,#7E8BE0)'];
$warnaAv = ['#6C63D9', '#E0759A', '#2E9E6A', '#E08A3C'];
?>
<div class="b2">

<!-- ============ PEMBUKA ============ -->
<section class="b2-hero">
  <span class="b2-blob a" aria-hidden="true"></span><span class="b2-blob b" aria-hidden="true"></span>
  <div class="b2-isi">
    <div class="b2-teks">
      <?php $tripBuka = null; foreach ($trips as $t) if ((int)$t['active']) { $tripBuka = $t; break; } ?>
      <span class="b2-badge"><i></i><?= $tripBuka ? 'Trip ' . e($tripBuka['name']) . ' sedang buka' : e(Settings::get('portal_badge') ?: 'Jasa titip luar negeri') ?></span>
      <h1 class="b2-serif"><?= $judulHtml ?></h1>
      <p class="b2-sub"><?= e(Settings::get('portal_hero_sub')) ?></p>
      <div class="b2-aksi">
        <a class="b2-btn utama" href="#request"><?= Icon::svg('bag', 18) ?> Mulai request barang</a>
        <?php if ($wa): ?><a class="b2-btn" target="_blank" rel="noopener" href="<?= e(Util::waLink($wa, 'Halo admin ' . $bisnis . ', aku mau titip nih.')) ?>"><?= Icon::merek('whatsapp', 18) ?> <?= e(Settings::get('portal_cta_wa')) ?></a><?php endif; ?>
      </div>
      <div class="b2-cek-baris">
      <div class="b2-cek-kenji" aria-hidden="true"><span class="balon">Cek invoice di sini 👉</span><?= Kenji::pose('nunjuk', 92) ?></div>
      <form method="get" class="b2-cek" id="cek" data-noguard>
        <input type="hidden" name="r" value="portal">
        <label class="b2-sr" for="b2-q">Cek invoice</label>
        <span><?= Icon::svg('search', 19) ?></span>
        <input id="b2-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Sudah order? Ketik nama kamu…" required>
        <button type="submit"><?= e(Settings::get('portal_cari_tombol') ?: 'Cek') ?></button>
      </form>
      </div>
      <p class="b2-kecil"><?= Icon::svg('shield', 14) ?> Setelah nama ketemu, masukkan <b><?= e($verTeks) ?></b>.</p>
      <?php if (Settings::get('portal_live_judul')): ?>
        <div class="b2-live"><span><?= Icon::merek('whatsapp', 16) ?></span><div><b><?= e(Settings::get('portal_live_judul')) ?></b> <?= e(Settings::get('portal_live_teks')) ?></div></div>
      <?php endif; ?>
    </div>
    <div class="b2-visual" aria-hidden="true">
      <?php $kartu = array_slice($trips, 0, 2); if (!$kartu) $kartu = [['name' => 'Titip dari mana saja'], ['name' => 'Harga jujur']]; ?>
      <?php foreach ($kartu as $i => $t): ?>
        <div class="b2-kartu k<?= $i + 1 ?>"><div class="foto" style="background:<?= $warnaTrip[$i % 3] ?>"><?= e($t['name']) ?></div>
          <div class="ket"><?= !empty($t['start_date']) ? e(Util::fmtDate($t['start_date'])) . (!empty($t['end_date']) ? ' – ' . e(Util::fmtDate($t['end_date'])) : '') : e(Settings::get('business_tagline')) ?></div></div>
      <?php endforeach; ?>
      <div class="b2-notif"><span>📦</span><div><b>Paket sedang dikemas</b><small>pantau statusnya di portal</small></div></div>
      <?= Kenji::pose('lambai', 200, 'b2-maskot') ?>
      <?php if (Settings::get('portal_berdiri')): ?><div class="b2-stempel">SEJAK<b><?= e(Settings::get('portal_berdiri')) ?></b>TERPERCAYA</div><?php endif; ?>
    </div>
  </div>
</section>

<?php if ($hasil): ?>
<section class="b2-sec" style="padding-top:0">
  <div class="b2-kotak b2-dengan-kenji">
    <?= Kenji::pose('keren', 96, 'b2-kenji-pojok') ?>
    <h2><?= e(Settings::get('portal_hasil_judul')) ?></h2>
    <p class="b2-muted">Pilih nama kamu, lalu masukkan <b><?= e($verTeks) ?></b>.</p>
    <?php foreach ($hasil as $h): ?>
      <a class="b2-hasil" href="<?= e(url('portal/verify', ['cid' => $h['id']])) ?>">
        <span class="av"><?= e(mb_strtoupper(mb_substr($h['nama'], 0, 1))) ?></span>
        <span><b><?= e($h['nama']) ?></b><small><?= $h['invoice'] ? $h['invoice'] . ' invoice' : 'belum ada invoice' ?> · WA <?= e($h['wa']) ?></small></span>
        <span class="panah"><?= Icon::svg('arrow', 18) ?></span></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($toko): ?>
<div class="b2-toko" aria-label="Toko langganan"><div class="jalan">
  <?php for ($ulang = 0; $ulang < 2; $ulang++): foreach ($toko as $tk): ?><span><?= e($tk) ?></span><?php endforeach; endfor; ?>
</div></div>
<?php endif; ?>

<!-- ============ TENTANG KAMI ============ -->
<?php if ($angka || Settings::get('portal_kami_cerita')): ?>
<section class="b2-sec b2-kami" id="kami">
  <div>
    <span class="b2-eyebrow">Tentang kami</span>
    <h2 class="b2-serif"><?= e(Settings::get('portal_kami_judul')) ?></h2>
    <?php if (Settings::get('portal_kami_cerita')): ?><p class="b2-muted b2-lebar"><?= nl2br(e(Settings::get('portal_kami_cerita'))) ?></p><?php endif; ?>
    <?php if ($jejak): ?><div class="b2-jejak"><?php foreach ($jejak as [$th, $ket]): ?><div><b><?= e($th) ?></b><?= e($ket) ?></div><?php endforeach; ?></div><?php endif; ?>
  </div>
  <?php if ($angka): ?>
  <div class="b2-angka n<?= count($angka) ?>">
    <?php foreach ($angka as [$n, $l]): ?><div><b><?= e($n) ?></b><span><?= e($l) ?></span></div><?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<!-- ============ KENAPA KAMI ============ -->
<section class="b2-sec">
  <span class="b2-eyebrow">Kenapa titip di sini</span>
  <h2 class="b2-serif">Belanja tenang, tanpa drama.</h2>
  <div class="b2-kenapa">
    <div><i class="u"><?= Icon::svg('invoice', 22) ?></i><b>Invoice transparan</b><span>Cek tagihan, DP, dan status barang sendiri kapan saja.</span></div>
    <div><i class="m"><?= Icon::svg('coins', 22) ?></i><b>Uang kembali otomatis</b><span>Barang kosong? Kelebihan bayar jadi saldo trip berikutnya atau direfund.</span></div>
    <div><i class="p"><?= Icon::svg('box', 22) ?></i><b>Dicek satu per satu</b><span>Setiap barang diperiksa sebelum dikemas.</span></div>
    <div><i class="k"><?= Icon::svg('truck', 22) ?></i><b>Kirim fleksibel</b><span>CO Shopee, J&amp;T, atau cara lain sesuai kebutuhanmu.</span></div>
  </div>
</section>

<!-- ============ TESTIMONI ============ -->
<?php if ($testi): ?>
<section class="b2-sec b2-testi-wrap" id="testimoni">
  <span class="b2-eyebrow">Kata mereka</span>
  <h2 class="b2-serif">Cerita dari yang sudah titip 💜</h2>
  <div class="b2-testi">
    <?php foreach ($testi as $i => [$nama, $trip, $isi]): ?>
      <figure class="b2-t"><div class="bintang" aria-label="5 bintang">★★★★★</div>
        <blockquote>“<?= e($isi) ?>”</blockquote>
        <figcaption><i style="background:<?= $warnaAv[$i % 4] ?>"><?= e(mb_strtoupper(mb_substr($nama, 0, 1))) ?></i>
          <span><b><?= e($nama) ?></b><small><?= e($trip) ?></small></span></figcaption></figure>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ============ TRIP ============ -->
<?php if ($trips): ?>
<section class="b2-sec" id="trip">
  <span class="b2-eyebrow">Trip</span>
  <h2 class="b2-serif">Mau titip dari mana?</h2>
  <div class="b2-trips">
    <?php foreach ($trips as $i => $t): $buka = (int)$t['active'] === 1; ?>
      <div class="b2-tr"><div class="img" style="background:<?= $warnaTrip[$i % 3] ?>"><?= e($t['name']) ?></div>
        <div class="k"><span><?= !empty($t['start_date']) ? e(Util::fmtDate($t['start_date'])) : e($t['country'] ?: '') ?></span>
          <span class="st <?= $buka ? 'buka' : 'segera' ?>"><?= $buka ? 'BUKA' : 'SEGERA' ?></span></div></div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ============ REQUEST (bagian lama, tetap) ============ -->
<div class="b2-bagian-lama"><?php View::partial('portal/_request', ['pc' => null]); ?></div>

<!-- ============ DP & QRIS (bagian lama, tetap) ============ -->
<section class="b2-sec" id="dp">
  <div class="b2-dp">
    <div>
      <?php if (Settings::get('portal_dp_badge')): ?><span class="b2-eyebrow"><?= e(Settings::get('portal_dp_badge')) ?></span><?php endif; ?>
      <h2 class="b2-serif"><?= e(Settings::get('portal_dp_judul')) ?></h2>
      <p class="b2-muted"><?= e(Settings::get('portal_dp_teks')) ?></p>
      <div class="b2-aksi">
        <?php if ($qris): ?><a class="b2-btn utama" href="#qris"><?= Icon::svg('qr', 17) ?> <?= e(Settings::get('portal_dp_tombol_qris')) ?></a><?php endif; ?>
        <?php if ($wa): ?><a class="b2-btn" target="_blank" rel="noopener" href="<?= e(Util::waLink($wa, 'Halo admin ' . $bisnis . ', ini bukti DP saya ya.')) ?>"><?= Icon::svg('send', 17) ?> <?= e(Settings::get('portal_dp_tombol_bukti')) ?></a><?php endif; ?>
      </div>
      <?php if (Settings::get('payment_terms')): ?><p class="b2-kecil" style="margin-top:14px"><?= nl2br(e(Settings::get('payment_terms'))) ?></p><?php endif; ?>
    </div>
    <div class="b2-rek b2-dengan-kenji">
      <?= Kenji::pose('bayar', 90, 'b2-kenji-rek') ?>
      <span class="lbl"><?= Icon::kanal('icon_bank', 'bank', 18) ?> <?= e(Settings::get('bank_name')) ?> · <?= e(Settings::get('portal_rek_label')) ?></span>
      <div class="no"><?= e(trim(chunk_split(preg_replace('/\D/', '', Settings::get('bank_account')), 4, ' '))) ?></div>
      <div class="an">a.n. <b><?= e(Settings::get('bank_holder')) ?></b></div>
      <button class="b2-salin" type="button" data-copy="<?= e(Settings::get('bank_account')) ?>"><?= Icon::svg('copy', 16) ?> Salin nomor rekening</button>
      <?php if ($qris): ?><div id="qris" class="b2-qris"><img src="<?= e(Util::asset($qris)) ?>" alt="QRIS <?= e($bisnis) ?>" data-qris-img><small>Scan QRIS untuk DP atau pelunasan</small></div><?php endif; ?>
    </div>
  </div>
</section>

<!-- ============ CARA ORDER (bagian lama, tetap) ============ -->
<section class="b2-sec" id="cara">
  <?= Kenji::pose('paket', 120, 'b2-kenji-kanan') ?>
  <span class="b2-eyebrow">Cara order</span>
  <h2 class="b2-serif"><?= e(Settings::get('portal_cara_judul')) ?></h2>
  <p class="b2-muted"><?= e(Settings::get('portal_cara_ket')) ?></p>
  <div class="b2-cara">
    <?php foreach ([1, 2, 3] as $n): ?>
      <div><span class="no"><?= $n ?></span><b><?= e(Settings::get('portal_cara' . $n . '_judul')) ?></b><span><?= e(Settings::get('portal_cara' . $n . '_teks')) ?></span></div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ============ KANAL (bagian lama, tetap) ============ -->
<?php
$kanal = [
    ['link_group', 'portal_grup_label', 'portal_grup_ket', 'icon_grup', 'chat'],
    ['link_community', 'portal_community_label', 'portal_community_ket', 'icon_community', 'users'],
    ['link_instagram', 'portal_ig_label', 'portal_ig_ket', 'icon_ig', 'instagram'],
    ['link_tiktok', 'portal_tiktok_label', 'portal_tiktok_ket', 'icon_tiktok', 'tiktok'],
];
?>
<section class="b2-sec">
  <span class="b2-eyebrow">Kanal resmi</span>
  <h2 class="b2-serif"><?= e(Settings::get('portal_kanal_judul')) ?></h2>
  <p class="b2-muted"><?= e(Settings::get('portal_kanal_ket')) ?></p>
  <div class="b2-kanal">
    <?php if ($wa): ?><a target="_blank" rel="noopener" href="<?= e(Util::waLink($wa)) ?>"><i><?= Icon::kanal('icon_wa', 'whatsapp', 20) ?></i><span><b><?= e(Settings::get('portal_wa_label')) ?></b><small><?= e(Settings::get('portal_wa_ket')) ?></small></span></a><?php endif; ?>
    <?php foreach ($kanal as [$lk, $lb, $kt, $ik, $bw]): if (!Settings::get($lk)) continue; ?>
      <a target="_blank" rel="noopener" href="<?= e(Settings::get($lk)) ?>"><i><?= Icon::kanal($ik, $bw, 20) ?></i><span><b><?= e(Settings::get($lb)) ?></b><small><?= e(Settings::get($kt)) ?></small></span></a>
    <?php endforeach; ?>
  </div>
</section>

<!-- ============ FAQ (bagian lama, tetap) ============ -->
<section class="b2-sec" id="bantuan">
  <?= Kenji::pose('penasaran', 110, 'b2-kenji-kanan') ?>
  <span class="b2-eyebrow">Bantuan</span>
  <h2 class="b2-serif"><?= e(Settings::get('portal_faq_judul')) ?></h2>
  <p class="b2-muted"><?= e(Settings::get('portal_faq_ket')) ?></p>
  <div class="b2-faq">
    <?php foreach ([1, 2, 3, 4] as $n): $tanya = Settings::get('portal_faq' . $n . '_t'); if (!$tanya) continue; ?>
      <details><summary><?= e($tanya) ?></summary><p><?= nl2br(e(Settings::get('portal_faq' . $n . '_j'))) ?></p></details>
    <?php endforeach; ?>
  </div>
</section>

<!-- ============ AJAKAN PENUTUP ============ -->
<section class="b2-akhir">
  <?= Kenji::pose('keren', 110, 'b2-kenji-akhir') ?>
  <div><h2 class="b2-serif">Ada barang yang kamu cari?</h2><p>Tulis saja — admin cek ketersediaannya lalu kabari lewat WhatsApp.</p></div>
  <a class="b2-btn putih" href="#request"><?= Icon::svg('bag', 18) ?> Request sekarang</a>
</section>
</div>
