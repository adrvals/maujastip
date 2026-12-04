<?php
$wa      = Settings::get('wa_admin');
$bisnis  = Settings::get('business_name');
$qris    = Settings::get('qris_path');
$verMode = Settings::get('portal_verify_mode', 'wa4');
$verTeks = $verMode === 'pin' ? 'PIN invoice dari admin'
        : ($verMode === 'both' ? '4 digit terakhir nomor WhatsApp kamu atau PIN invoice' : '4 digit terakhir nomor WhatsApp kamu');

/** Kartu kanal hanya tampil bila linknya sudah diisi admin. */
$kanal = [
    ['link_group',     'portal_grup_label',      'portal_grup_ket',      'icon_grup',      'chat',      'hijau'],
    ['link_community', 'portal_community_label', 'portal_community_ket', 'icon_community', 'users',     ''],
    ['link_instagram', 'portal_ig_label',        'portal_ig_ket',        'icon_ig',        'instagram', 'karang'],
    ['link_tiktok',    'portal_tiktok_label',    'portal_tiktok_ket',    'icon_tiktok',    'tiktok',    'ungu'],
];
?>
<section class="p-hero">
  <div class="isi">
    <div>
      <?php if (Settings::get('portal_badge')): ?>
        <span class="p-tag"><?= Icon::svg('sparkle', 15) ?> <?= e(Settings::get('portal_badge')) ?></span>
      <?php endif; ?>
      <?php
        // Kata terakhir judul dijadikan satu kesatuan dengan ikon pesawat,
        // supaya pesawat tidak pernah turun sendirian di layar HP.
        $judul = trim(Settings::get('portal_headline'));
        $spasi = mb_strrpos($judul, ' ');
        $awal  = $spasi === false ? '' : mb_substr($judul, 0, $spasi + 1);
        $akhir = $spasi === false ? $judul : mb_substr($judul, $spasi + 1);
      ?>
      <h1><?= e($awal) ?><span class="p-akhir"><?= e($akhir) ?><span class="p-plane"><?= Icon::svg('plane', 34) ?></span></span></h1>

      <?php if (Settings::get('portal_live_judul') || Settings::get('portal_live_teks')): ?>
      <div class="p-info">
        <span class="dot"><?= Icon::merek('whatsapp', 18) ?></span>
        <span><b><?= e(Settings::get('portal_live_judul')) ?></b>
          <span><?= e(Settings::get('portal_live_teks')) ?></span></span>
      </div>
      <?php endif; ?>

      <?php if ($wa): ?>
      <div class="aksi">
        <a class="p-btn karang besar" target="_blank" rel="noopener"
           href="<?= e(Util::waLink($wa, 'Halo admin ' . $bisnis . ', aku mau titip nih.')) ?>">
          <?= Icon::merek('whatsapp', 18) ?> <?= e(Settings::get('portal_cta_wa')) ?></a>
      </div>
      <?php endif; ?>
    </div>
    <div class="gambar">
      <?php
        /* --- Ikon interaktif di sekitar ilustrasi ---------------------------------
           Tiap ikon bisa diklik/di-tap. Ikon internal (cek invoice, cara order, DP)
           "berpikir" dulu saat diklik: raut wajahnya berganti, ikon-ikon kecil
           pendukung bermunculan, baru mengantar ke bagian yang dituju.
           Ikon hanya muncul bila tautan/isinya sudah diatur admin.          */
        $chip = [];
        if ($wa) $chip[] = [
            'luar', Util::waLink($wa, 'Halo admin ' . $bisnis . ', aku mau titip nih.'),
            Icon::kanal('icon_wa', 'whatsapp', 22), Settings::get('portal_wa_label'),
            'hijau', 'bawah', ['chat', 'send', 'bel'], 'Balas cepat saat live',
        ];
        $chip[] = [
            'dalam', '#cek', Icon::svg('search', 22), Settings::get('portal_cari_judul'),
            'ungu', 'bawah', ['invoice', 'clock', 'check'], 'Ketemu! Buka pencarian',
        ];
        if (Settings::get('link_tiktok')) $chip[] = [
            'luar', Settings::get('link_tiktok'), Icon::kanal('icon_tiktok', 'tiktok', 22),
            Settings::get('portal_tiktok_label'), 'gelap', 'bawah', ['video', 'suka', 'bintang'], 'Live & katalog',
        ];
        $chip[] = [
            'dalam', '#cara', Icon::svg('truck', 23), Settings::get('portal_cara_judul'),
            'karang', 'atas', ['bag', 'box', 'pin'], 'Siap! Lihat alurnya',
        ];
        $chip[] = [
            'dalam', '#dp', Icon::svg('wallet', 22), Settings::get('portal_dp_judul'),
            'biru', 'atas opsional', ['bank', 'qr', 'check'], 'Aman, lihat caranya',
        ];
        if (Settings::get('link_instagram')) $chip[] = [
            'luar', Settings::get('link_instagram'), Icon::kanal('icon_ig', 'instagram', 22),
            Settings::get('portal_ig_label'), 'merah', 'atas opsional', ['kamera', 'suka', 'bintang'], 'Katalog & jadwal',
        ];

        /* Taburan ikon kecil: hiasan yang tetap hidup — membesar & berwarna saat disentuh. */
        $tabur = [
            ['jaringan', 'k1'], ['send', 'k2'],   ['search', 'k3'],  ['chat', 'k4'],
            ['heart',    'k5'], ['bel',  'k6'],   ['catatan', 'k7'], ['video', 'k8'],
            ['chart',    'k9'], ['label','k10'],  ['coins', 'k11'],  ['sparkle', 'k12'],
        ];
      ?>
      <div class="p-panggung" data-ikon>
        <?php foreach ($tabur as $t => [$ik, $pos]): ?>
          <span class="p-tabur <?= e($pos) ?>" style="--tunda:<?= $t * .35 ?>s" aria-hidden="true"><?= Icon::svg($ik, 18) ?></span>
        <?php endforeach; ?>

        <img src="<?= e(Util::asset('assets/hero-jastip.svg')) ?>" alt="Ilustrasi jasa titip" width="300" height="292">

        <?php foreach ($chip as $i => [$jenis, $href, $ikon, $label, $warna, $opsi, $satelit, $labelSiap]): ?>
          <a class="p-chip <?= e($warna) ?> <?= e($opsi) ?>" style="--tunda:<?= $i * .4 ?>s"
             href="<?= e($href) ?>" data-jenis="<?= e($jenis) ?>" data-siap="<?= e($labelSiap) ?>"
             <?= $jenis === 'luar' ? 'target="_blank" rel="noopener"' : '' ?>>
            <span class="ic utama"><?= $ikon ?></span>
            <span class="ic sibuk"><?= Icon::svg('titik3', 22) ?></span>
            <span class="ic selesai"><?= Icon::svg('check', 22) ?></span>
            <span class="raut">
              <span class="r r-senyum"><?= Icon::svg('wajah-senyum', 15) ?></span>
              <span class="r r-kedip"><?= Icon::svg('wajah-kedip', 15) ?></span>
              <span class="r r-wow"><?= Icon::svg('wajah-wow', 15) ?></span>
              <span class="r r-cinta"><?= Icon::svg('wajah-cinta', 15) ?></span>
            </span>
            <span class="nama"><?= e($label) ?></span>
            <?php foreach ($satelit as $n => $sk): ?>
              <span class="sat s<?= $n + 1 ?>" aria-hidden="true"><?= Icon::svg($sk, 15) ?></span>
            <?php endforeach; ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<div class="p-cari" id="cek">
  <div class="p-card" style="padding:20px 22px">
    <h2 style="margin:0 0 12px;font-size:1.1rem"><?= Icon::svg('search', 18) ?> <?= e(Settings::get('portal_cari_judul')) ?></h2>
    <form method="get" data-noguard class="p-cari-form">
      <input type="hidden" name="r" value="portal">
      <span class="kotak"><?= Icon::svg('search', 20) ?>
        <input type="search" name="q" value="<?= e($q) ?>"
               placeholder="<?= e(Settings::get('portal_cari_placeholder')) ?>" aria-label="Cari invoice" required>
      </span>
      <button class="p-btn besar" type="submit"><?= e(Settings::get('portal_cari_tombol')) ?></button>
    </form>
    <?php if (Settings::get('portal_cari_catatan')): ?>
      <p class="ket" style="margin:12px 0 0;font-size:.85rem">
        <?= e(Settings::get('portal_cari_catatan')) ?> Setelah nama ditemukan, kamu akan diminta memasukkan <b><?= e($verTeks) ?></b>.</p>
    <?php endif; ?>
  </div>
</div>

<?php if ($target || $hasil): ?>
<section class="p-sec">
  <div class="p-card">
    <h2><?= e(Settings::get('portal_hasil_judul')) ?></h2>
    <p class="ket">Pilih nama kamu, lalu masukkan <b><?= e($verTeks) ?></b> untuk membuka invoice.</p>
    <?php if ($target): ?>
      <a class="p-item" href="<?= e(url('portal/verify', ['cid' => $target['id']])) ?>">
        <span class="av"><?= e(mb_strtoupper(mb_substr($target['invoice_name'], 0, 1))) ?></span>
        <span><b><?= e($target['invoice_name']) ?></b><br><span class="muted" style="font-size:.85rem">Klik untuk verifikasi &amp; buka invoice</span></span>
        <span class="kanan"><?= Icon::svg('arrow', 18) ?></span>
      </a>
    <?php endif; ?>
    <?php foreach ($hasil as $h): ?>
      <a class="p-item" href="<?= e(url('portal/verify', ['cid' => $h['id']])) ?>">
        <span class="av"><?= e(mb_strtoupper(mb_substr($h['nama'], 0, 1))) ?></span>
        <span><b><?= e($h['nama']) ?></b><br><span class="muted" style="font-size:.85rem"><?= (int)$h['invoice'] ? (int)$h['invoice'] . ' invoice' : 'belum ada invoice' ?> · WA <?= e($h['wa']) ?></span></span>
        <span class="kanan"><?= Icon::svg('arrow', 18) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php View::partial('portal/_request', ['pc' => null]); ?>

<section class="p-sec" id="dp">
  <div class="p-card">
    <div class="p-dp">
      <div>
        <span class="p-avatar kanan" title="Admin siap bantu">
          <span class="a"><?= Maskot::kepala('senyum', 62) ?></span>
          <span class="b"><?= Maskot::kepala('keren', 62) ?></span>
        </span>
        <?php if (Settings::get('portal_dp_badge')): ?>
          <span class="p-tag" style="background:var(--karang-100);color:var(--karang-600);border-color:#F8D6C9">
            <?= Icon::svg('heart', 14) ?> <?= e(Settings::get('portal_dp_badge')) ?></span>
        <?php endif; ?>
        <h2 style="margin-top:12px"><?= e(Settings::get('portal_dp_judul')) ?></h2>
        <p class="ket" style="margin-bottom:16px"><?= e(Settings::get('portal_dp_teks')) ?></p>
        <div class="row">
          <?php if ($qris): ?><a class="p-btn karang" href="#qris"><?= Icon::svg('qr', 17) ?> <?= e(Settings::get('portal_dp_tombol_qris')) ?></a><?php endif; ?>
          <?php if ($wa): ?><a class="p-btn putih" target="_blank" rel="noopener"
            href="<?= e(Util::waLink($wa, 'Halo admin ' . $bisnis . ', ini bukti DP saya ya.')) ?>">
            <?= Icon::svg('send', 17) ?> <?= e(Settings::get('portal_dp_tombol_bukti')) ?></a><?php endif; ?>
        </div>
      </div>
      <div class="p-rek">
        <span class="lbl"><span class="logo-bank"><?= Icon::kanal('icon_bank', 'bank', 20) ?></span>
          <?= e(Settings::get('bank_name')) ?> · <?= e(Settings::get('portal_rek_label')) ?></span>
        <div class="no"><?= e(trim(chunk_split(preg_replace('/\D/', '', Settings::get('bank_account')), 4, ' '))) ?></div>
        <div class="an">a.n. <b><?= e(Settings::get('bank_holder')) ?></b></div>
        <button class="p-salin" type="button" data-copy="<?= e(Settings::get('bank_account')) ?>"><?= Icon::svg('copy', 16) ?> Salin nomor rekening</button>
      </div>
    </div>
    <?php if ($qris): ?>
    <div id="qris" class="p-qris" style="margin-top:22px">
      <img src="<?= e(Util::asset($qris)) ?>" alt="QRIS <?= e($bisnis) ?>" data-qris-img>
      <p class="ket" style="margin:8px 0 0">Scan QRIS ini untuk membayar DP atau pelunasan.</p>
    </div>
    <?php endif; ?>
    <?php if (Settings::get('payment_terms')): ?>
      <p class="ket" style="margin:16px 0 0;font-size:.85rem"><?= nl2br(e(Settings::get('payment_terms'))) ?></p>
    <?php endif; ?>
  </div>
</section>

<section class="p-sec" id="cara">
  <h2><?= e(Settings::get('portal_cara_judul')) ?></h2>
  <p class="ket"><?= e(Settings::get('portal_cara_ket')) ?></p>
  <div class="p-grid p-3">
    <?php
      /* Tiap langkah ditemani maskot dengan pose & ekspresi berbeda.
         Pose kedua muncul saat kartunya disentuh, jadi karakternya terasa bereaksi. */
      $poseLangkah = [1 => ['ketik', 'wow'], 2 => ['bayar', 'senang'], 3 => ['paket', 'cinta']];
    ?>
    <?php foreach ([1 => '', 2 => 'k2', 3 => 'k3'] as $n => $kelas): ?>
      <div class="p-langkah <?= e($kelas) ?>"><span class="n"><?= $n ?></span>
        <span class="tokoh">
          <span class="a"><?= Maskot::pose($poseLangkah[$n][0], 128) ?></span>
          <span class="b"><?= Maskot::pose($poseLangkah[$n][0], 128, '', $poseLangkah[$n][1]) ?></span>
        </span>
        <b><?= e(Settings::get('portal_cara' . $n . '_judul')) ?></b>
        <span><?= e(Settings::get('portal_cara' . $n . '_teks')) ?></span></div>
    <?php endforeach; ?>
  </div>
</section>

<section class="p-sec">
  <div class="p-judul-tokoh">
    <span class="p-avatar" title="Sapa kami di sini">
      <span class="a"><?= Maskot::kepala('kedip', 58) ?></span>
      <span class="b"><?= Maskot::kepala('senang', 58) ?></span>
    </span>
    <div>
      <h2 style="margin:0"><?= e(Settings::get('portal_kanal_judul')) ?></h2>
      <p class="ket" style="margin:4px 0 0"><?= e(Settings::get('portal_kanal_ket')) ?></p>
    </div>
  </div>
  <div class="p-grid p-2">
    <?php foreach ($kanal as [$linkKey, $labelKey, $ketKey, $ikonKey, $bawaan, $warna]): ?>
      <?php if (!Settings::get($linkKey)) continue; ?>
      <a class="p-kanal <?= e($warna) ?>" target="_blank" rel="noopener" href="<?= e(Settings::get($linkKey)) ?>">
        <span class="ic"><?= Icon::kanal($ikonKey, $bawaan, 20) ?></span>
        <span><b><?= e(Settings::get($labelKey)) ?></b><span><?= e(Settings::get($ketKey)) ?></span></span></a>
    <?php endforeach; ?>
    <?php if ($wa): ?>
      <a class="p-kanal hijau" target="_blank" rel="noopener" href="<?= e(Util::waLink($wa)) ?>">
        <span class="ic"><?= Icon::kanal('icon_wa', 'whatsapp', 20) ?></span>
        <span><b><?= e(Settings::get('portal_wa_label')) ?></b><span><?= e(Settings::get('portal_wa_ket')) ?></span></span></a>
    <?php endif; ?>
  </div>
</section>

<section class="p-sec" id="bantuan">
  <div class="p-judul-tokoh">
    <span class="p-avatar" title="Masih bingung?">
      <span class="a"><?= Maskot::kepala('mikir', 58) ?></span>
      <span class="b"><?= Maskot::kepala('cinta', 58) ?></span>
    </span>
    <div>
      <h2 style="margin:0"><?= e(Settings::get('portal_faq_judul')) ?></h2>
      <p class="ket" style="margin:4px 0 0"><?= e(Settings::get('portal_faq_ket')) ?></p>
    </div>
  </div>
  <div class="p-grid p-2">
    <?php foreach ([1, 2, 3, 4] as $n): ?>
      <?php $tanya = Settings::get('portal_faq' . $n . '_t'); if (!$tanya) continue; ?>
      <details class="box"><summary><?= e($tanya) ?></summary>
        <p class="ket" style="margin-top:8px"><?= nl2br(e(Settings::get('portal_faq' . $n . '_j'))) ?></p></details>
    <?php endforeach; ?>
  </div>
</section>
