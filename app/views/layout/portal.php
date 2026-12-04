<?php
/** Layout halaman depan & portal customer — tema SOFT CLARITY (sesuai draft pilihan) , dengan animasi muncul saat di-scroll. Semua teks dari Konten/Settings, desain terkunci. */
$namaBisnis = Settings::get('business_name');
$logo = Settings::get('logo_path');
$wa   = Settings::get('wa_admin');
$rute = (string)($_GET['r'] ?? 'portal');
$beranda = in_array($rute, ['portal', 'portal/index', 'portal/baru', ''], true);
$awal = $beranda ? '' : url('portal');
$ok = array_values(array_filter(array_map('intval', (array)($_SESSION['portal_ok'] ?? []))));
$cidSaya = $ok ? end($ok) : 0;
$kanal = array_values(array_filter([
    $wa ? ['wa', 'WhatsApp Admin', Util::waLink($wa, 'Halo admin ' . $namaBisnis . ', saya mau tanya soal titipan saya.')] : null,
    Settings::get('link_group') ? ['grup', Settings::get('portal_grup_label') ?: 'Grup WhatsApp', Jr::aman(Settings::get('link_group'))] : null,
    Settings::get('link_community') ? ['kom', Settings::get('portal_community_label') ?: 'Community WhatsApp', Jr::aman(Settings::get('link_community'))] : null,
    Settings::get('link_instagram') ? ['ig', Settings::get('portal_ig_label') ?: 'Instagram', Jr::aman(Settings::get('link_instagram'))] : null,
    Settings::get('link_tiktok') ? ['tt', Settings::get('portal_tiktok_label') ?: 'TikTok', Jr::aman(Settings::get('link_tiktok'))] : null,
]));
// v29: customer yang sudah masuk (verifikasi PIN) tidak perlu lagi menu Home & Cara Order; "Bantuan" tetap ada.
$masuk = $cidSaya > 0;
$chatSaya = $masuk && PortalAkun::sesiSah((int)$cidSaya);
$keInvoice = $masuk ? url('portal/invoices', ['cid' => $cidSaya]) : '';
$menu = [
    ...(!$masuk ? [['Home', $beranda ? '#top' : url('portal'), $beranda]] : []),
    ['Cek Invoice', $masuk ? $keInvoice : $awal . '#cek', !$beranda && $rute !== 'portal/reseller' && $rute !== 'portal/akun' && !str_starts_with($rute, 'rs') && !str_starts_with($rute, 'poin')],
    ...($masuk ? [['Akun Saya', url('portal/akun', ['cid' => $cidSaya]), $rute === 'portal/akun']] : []),
    ['Request Barang', $masuk ? $keInvoice . '#request' : $awal . '#request', false],
    ...(ReadyStock::aktif() ? [['Ready Stock', url('rs'), str_starts_with($rute, 'rs')]] : []),
    ...(Poin::aktif() ? [['M-POINT', url('poin/tukar'), str_starts_with($rute, 'poin')]] : []),
    ['Reseller', url('portal/reseller'), $rute === 'portal/reseller'],
    ...(!$masuk ? [['Cara Order', $awal . '#cara', false]] : []),
    ['Bantuan', $awal . '#bantuan', false],
];

// v37: Pengaturan SEO Google Search (bisa diubah kapan saja dari Pengaturan › Umum atau Konten Website › SEO Google)
$seoJudulUtama = trim(Konten::t('seo_title'));
if ($seoJudulUtama === '') $seoJudulUtama = $namaBisnis . ' — ' . Settings::get('business_tagline', 'Jasa Titip Luar Negeri');
$seoTitleTag = ($beranda || empty($title) || $title === $namaBisnis)
    ? $seoJudulUtama
    : ($title . ' · ' . $namaBisnis);
$seoDesk = trim(Konten::t('seo_description'));
if ($seoDesk === '') $seoDesk = $namaBisnis . ' — ' . Konten::t('web_hero_desk');
$seoKataKunci = trim(Konten::t('seo_keywords'));
$seoVerif = trim(Konten::t('seo_google_verify'));
if ($seoVerif !== '' && preg_match('/content=["\']([^"\']+)["\']/i', $seoVerif, $mV)) $seoVerif = trim($mV[1]);
$domainBersih = rtrim(preg_replace('~^https?://~i', '', trim(Settings::get('domain', 'maujastipih.com'))), '/');
if ($domainBersih === '') $domainBersih = 'maujastipih.com';
$canonicalUrl = 'https://' . $domainBersih . ($beranda ? '/' : '/?r=' . rawurlencode($rute));
$ogImage = $logo ? ('https://' . $domainBersih . '/' . ltrim(Util::asset($logo), '/')) : ('https://' . $domainBersih . '/?r=api/ikon&ukuran=512');
$schemaOrg = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebSite',
            'name' => $seoJudulUtama,
            'alternateName' => [$namaBisnis, Settings::get('business_legal_name', 'Mau Jastip Ih'), 'Mau Jastip Ih'],
            'url' => 'https://' . $domainBersih . '/',
            'description' => $seoDesk,
        ],
        [
            '@type' => 'OnlineStore',
            'name' => $namaBisnis,
            'legalName' => Settings::get('business_legal_name', 'MAU JASTIP ID'),
            'description' => $seoDesk,
            'url' => 'https://' . $domainBersih . '/',
            'logo' => $ogImage,
        ],
    ],
];
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#5B5BD6">
<meta name="referrer" content="strict-origin-when-cross-origin">
<title><?= e($seoTitleTag) ?></title>
<meta name="description" content="<?= e($seoDesk) ?>">
<?php if ($seoKataKunci !== ''): ?><meta name="keywords" content="<?= e($seoKataKunci) ?>"><?php endif; ?>
<?php if ($seoVerif !== ''): ?><meta name="google-site-verification" content="<?= e($seoVerif) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e($canonicalUrl) ?>">
<link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(url('api/sitemap')) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($namaBisnis) ?>">
<meta property="og:title" content="<?= e($seoTitleTag) ?>">
<meta property="og:description" content="<?= e($seoDesk) ?>">
<meta property="og:url" content="<?= e($canonicalUrl) ?>">
<meta property="og:image" content="<?= e($ogImage) ?>">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="<?= e($seoTitleTag) ?>">
<meta name="twitter:description" content="<?= e($seoDesk) ?>">
<script type="application/ld+json"><?= json_encode($schemaOrg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php $fav = Settings::get('favicon_path'); if ($fav): ?><link rel="icon" href="<?= e(Util::asset($fav)) ?>">
<?php else: ?><link rel="icon" type="image/png" href="<?= e(Util::asset('assets/maskot/favicon.png')) ?>"><link rel="apple-touch-icon" href="<?= e(Util::asset('assets/maskot/wajah.png')) ?>"><?php endif; ?>
<link rel="manifest" href="<?= e(url('api/manifest')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Caveat:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(Util::asset('assets/soft.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/soft.css') ?>">
<link rel="stylesheet" href="<?= e(Util::asset('assets/v29.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/v29.css') ?>">
<link rel="stylesheet" href="<?= e(Util::asset('assets/v30p.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/v30p.css') ?>">
<link rel="apple-touch-icon" href="<?= e(url('api/ikon', ['ukuran' => 180])) ?>">
<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="MJI"><meta name="apple-mobile-web-app-status-bar-style" content="default">
<?= $head ?? '' ?>
</head>
<body class="tema" id="top" data-rute="<?= e($rute) ?>">
<script>document.documentElement.classList.add('anim')</script>
<a class="lompat" href="#isi">Lewati ke isi</a>
<header class="navwrap" data-shead>
  <div class="w nav">
    <a class="brand" href="<?= e($masuk ? $keInvoice : url('portal')) ?>" aria-label="<?= e($namaBisnis) ?> — <?= $masuk ? 'invoice saya' : 'beranda' ?>">
      <i><?php if ($logo): ?><img src="<?= e(Util::asset($logo)) ?>" alt=""><?php else: ?><?= Kenji::kepalaSaja(40, 'senyum') ?><?php endif; ?></i>
      <span><b><?= e($namaBisnis) ?></b><small><?= e(Settings::get('business_tagline')) ?></small></span>
    </a>
    <nav class="menu" aria-label="Menu utama">
      <?php foreach ($menu as [$l, $u, $on]): ?><a href="<?= e($u) ?>" class="<?= $on ? 'on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
    </nav>
    <div class="kanan">
      <?php if (Settings::get('link_instagram')): ?><a class="bulat sosial" style="color:#E1306C" target="_blank" rel="noopener" href="<?= e(Jr::aman(Settings::get('link_instagram'))) ?>" aria-label="Instagram"><?= Jr::ikon('ig') ?></a><?php endif; ?>
      <?php if (Settings::get('link_tiktok')): ?><a class="bulat sosial" target="_blank" rel="noopener" href="<?= e(Jr::aman(Settings::get('link_tiktok'))) ?>" aria-label="TikTok"><?= Jr::ikon('tt') ?></a><?php endif; ?>
      <?php if (Auth::check()): ?><a class="bulat sosial" href="<?= e(url('dashboard')) ?>" title="Panel admin" aria-label="Panel admin"><?= Jr::ikon('gear') ?></a>
      <?php else: ?><a class="bulat sosial" href="<?= e(url('login')) ?>" title="Login admin" aria-label="Login admin" rel="nofollow"><?= Jr::ikon('gembok') ?></a><?php endif; ?>
      <?php if ($ok): ?><a class="bulat" href="<?= e(url('portal/logout')) ?>" title="Keluar dari invoice" aria-label="Keluar"><?= Jr::ikon('keluar') ?></a><?php endif; ?>
      <?php if ($chatSaya): ?>
        <?php if ($wa): ?><a class="bulat sosial wa-urgent" target="_blank" rel="noopener" href="<?= e($kanal[0][2]) ?>" title="Urgent? WhatsApp" aria-label="Urgent? WhatsApp" style="color:#25A55F"><?= Jr::ikon('wa') ?></a><?php endif; ?>
        <button class="btn u tombol-minji" type="button" data-chat-buka aria-label="<?= e(Chat::judulTombol()) ?>"><?= Jr::ikon('chat') ?><span><?= e(Chat::judulTombol()) ?></span><i class="titik-minji" data-chat-badge-cust hidden></i></button>
      <?php elseif ($wa): ?><a class="btn u" target="_blank" rel="noopener" href="<?= e($kanal[0][2]) ?>" aria-label="Chat Admin"><?= Jr::ikon('wa') ?><span>Chat Admin</span></a><?php endif; ?>
      <button class="bulat burger" type="button" data-smenu aria-label="Buka menu" aria-expanded="false"><span></span><span></span><span></span></button>
    </div>
  </div>
  <nav class="laci" data-slaci aria-label="Menu" hidden>
    <?php foreach ($menu as [$l, $u, $on]): ?><a href="<?= e($u) ?>" class="<?= $on ? 'on' : '' ?>"><?= e($l) ?><?= Jr::ikon('panah') ?></a><?php endforeach; ?>
    <?php if ($chatSaya && $wa): ?><a href="<?= e($kanal[0][2]) ?>" target="_blank" rel="noopener">Urgent? WhatsApp<?= Jr::ikon('wa') ?></a><?php endif; ?>
    <?php if ($masuk): ?><a href="<?= e(url('portal/logout')) ?>" style="color:#C2272D">Keluar dari Akun<?= Jr::ikon('keluar') ?></a><?php endif; ?>
    <a class="laci-admin" href="<?= e(url(Auth::check() ? 'dashboard' : 'login')) ?>" rel="nofollow"><?= Auth::check() ? 'Panel Admin' : 'Login Admin' ?><?= Jr::ikon(Auth::check() ? 'gear' : 'gembok') ?></a>
  </nav>
</header>

<?php $flash = Util::takeFlash(); if ($flash): ?>
<div class="flash" role="status">
  <?php foreach ($flash as $fl): $t = in_array($fl['type'], ['error', 'warn', 'info'], true) ? $fl['type'] : 'ok'; ?>
    <div class="<?= $t ?>"><?= $fl['msg'] ?></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<main id="isi"><?= $content ?></main>

<footer class="foot">
  <div class="w">
    <a class="brand" href="<?= e($masuk ? $keInvoice : url('portal')) ?>"><i><?php if ($logo): ?><img src="<?= e(Util::asset($logo)) ?>" alt=""><?php else: ?><?= Kenji::kepalaSaja(40, 'senang') ?><?php endif; ?></i>
      <span><b><?= e($namaBisnis) ?></b><small><?= e(Settings::get('business_tagline')) ?></small></span></a>
    <?php $fl = Konten::footerLinks(); if ($fl): ?>
    <nav aria-label="Tautan">
      <?php foreach ($fl as [$l, $u]):
        if ($masuk && (in_array($u, ['#top', '#cara'], true) || in_array(mb_strtolower(trim($l)), ['home', 'beranda', 'cara order'], true))) continue;
        $u = str_starts_with($u, '#') ? $awal . $u : $u; ?>
        <a href="<?= e($u) ?>"<?= preg_match('~^https?://~i', $u) ? ' target="_blank" rel="noopener"' : '' ?>><?= e($l) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <div class="sos">
      <?php foreach ($kanal as [$k, $l, $u]): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" title="<?= e($l) ?>" aria-label="<?= e($l) ?>"><?= Jr::ikon($k) ?></a><?php endforeach; ?>
    </div>
    <div class="cp">© <?= e(Konten::tahun()) ?> <?= e($namaBisnis) ?>. · <a class="foot-admin" href="<?= e(url(Auth::check() ? 'dashboard' : 'login')) ?>" rel="nofollow"><?= Auth::check() ? 'Panel Admin' : 'Login Admin' ?></a><br><?= e(Konten::t('web_footer_desk')) ?><?php if (Konten::t('web_footer_kontak') !== ''): ?><br><?= e(Konten::t('web_footer_kontak')) ?><?php endif; ?></div>
  </div>
</footer>

<script src="<?= e(Util::asset('assets/app.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/app.js') ?>"></script>
<script src="<?= e(Util::asset('assets/soft.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/soft.js') ?>"></script>
<script src="<?= e(Util::asset('assets/v29.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/v29.js') ?>"></script>
<script src="<?= e(Util::asset('assets/v30p.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/v30p.js') ?>" defer></script>
<script src="<?= e(Util::asset('assets/ocr/ocr-bukti.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
<?php if ($chatSaya) View::partial('chat/_akar', ['mode' => 'cust', 'cid' => (int)$cidSaya]); ?>
</body>
</html>
