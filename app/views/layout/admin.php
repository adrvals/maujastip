<?php
/** Kerangka panel admin: sidebar terang, sapaan, bilah Buku Trip di semua modul kerja, dan modal Kalkulator ringkas. */
$u   = Auth::user();
$r   = (string)($_GET['r'] ?? 'dashboard');
$mod = explode('/', $r)[0] ?: 'dashboard';

// v40: Fast Session Cache untuk seluruh angka lencana sidebar per Buku Trip aktif agar perpindahan menu selalu instan (<20ms)
$tk = TripKerja::id();
if (Util::isPost()) unset($_SESSION['_nav_badge_v40'], $_SESSION['_kalk_cache_v40']);
$bCache = $_SESSION['_nav_badge_v40'] ?? null;
if (!is_array($bCache) || ($bCache['tk'] ?? -1) !== $tk || ($bCache['t'] ?? 0) < time() - 20) {
    $bCache = [
        'tk'       => $tk,
        't'        => time(),
        'mutasi'   => (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE status = 'unmatched' AND direction = 'CR' AND trip_id = ?", [$tk], 0),
        'kurs'     => Fx::missingCount(),
        'pack'     => (int)Db::val("SELECT COUNT(*) FROM orders o WHERE o.status='belum_dicek' AND o.deleted_at IS NULL AND o.trip_id = ?", [$tk], 0),
        'order'    => (int)Db::val("SELECT COUNT(*) FROM invoices WHERE finalized_at IS NULL AND status <> 'batal' AND deleted_at IS NULL AND trip_id = ?", [$tk], 0),
        'belanja'  => (int)Db::val("SELECT COUNT(*) FROM orders o WHERE o.deleted_at IS NULL AND o.takeout = 0 AND COALESCE(o.rs,0) = 0 AND " . Belanja::belumSql('o') . " AND o.trip_id = ?", [$tk], 0),
        'lebih'    => StokLebih::jumlahMenunggu($tk),
        'refund'   => (int)Db::val("SELECT COUNT(*) FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL AND paid > total + 0.5 AND trip_id = ?", [$tk], 0),
        'co_nanti' => (int)Db::val("SELECT COUNT(*) FROM shopee_checkouts WHERE mode = 'nanti' AND cancelled_at IS NULL AND trip_id = ?", [$tk], 0),
        'cust'     => Daftar::jumlahDobel() + Daftar::jumlahBaruWeb(),
        'reseller' => Reseller::jumlahBaru(),
        'req'      => RequestRepo::jumlahBaru($tk),
        'rs'       => ReadyStock::jumlahPerluTindakan() + ReadyStock::jumlahPeminatSiap(),
        'bukti'    => BuktiBayar::jumlahMenunggu($tk),
        'poin'     => Poin::antreanTukar(),
        'ulasan'   => Ulasan::jumlahBelumDibaca(),
        'setuju'   => Auth::isOwner() ? Persetujuan::jumlahMenunggu() : Persetujuan::jumlahKabarPengaju((int)Auth::id()),
        'chat'     => Chat::jumlahBelumDibaca(),
    ];
    $_SESSION['_nav_badge_v40'] = $bCache;
}
$badgeMutasi  = (int)$bCache['mutasi'];
$badgeKurs    = (int)$bCache['kurs'];
$badgePack    = (int)$bCache['pack'];
$badgeOrder   = (int)$bCache['order'];
$badgeBelanja = (int)$bCache['belanja'];
$badgeLebih   = (int)$bCache['lebih'];
$badgeRefund  = (int)$bCache['refund'];
$badgeCoNanti = (int)$bCache['co_nanti'];
$badgeChat    = (int)$bCache['chat'];

$nav = [
  'Operasional' => [
    ['dashboard',           'Dashboard',               'dashboard', 'dashboard', 0],
    ['kalkulator',          'Kalkulator harga',        'coins',     'orders',    0],
    ['kalkulator/database', 'Database harga',          'bag',       'orders',    0],
    ['orders/bulk',         'Tulis cepat',             'pen',       'orders',    0],
    ['orders',              'Order',                   'bag',       'orders',    $badgeOrder],
    ['customers',           'Customer',                'users',     'customers', (int)$bCache['cust']],
    ['reseller',            'Reseller',                'users',     'customers', (int)$bCache['reseller']],
    ['invoices',            'Invoice',                 'invoice',   'invoices',  0],
    ['blast',               'Blast Chat, WA & Email',  'chat',      'invoices',  0],
    ['prioritas',           'Prioritas',               'bintang',   'settings',  0],
    ['chat',                'Chat customer',           'chat',      'chat',      $badgeChat],
    ['requests',            'Request cust',            'heart',     'orders',    (int)$bCache['req']],
    ['packing/belanja',     'Daftar belanja',          'bag',       'packing',   $badgeBelanja],
    ['stoklebih',           'Stok lebih',              'box',       'packing',   $badgeLebih],
    ['rsadmin',             'Ready Stock',             'bag',       'orders',    (int)$bCache['rs']],
    ['packing',             'Packing',                 'box',       'packing',   $badgePack],
    ['kirim',               'Pengiriman',              'truck',     'shipping',  $badgeCoNanti],
  ],
  'Keuangan' => [
    ['bukti',    'BUKTI BAYAR', 'invoice', 'payments', (int)$bCache['bukti'] + $badgeMutasi],
    ['bank',     'Import & mutasi bank',   'bank',    'bank',     $badgeMutasi],
    ['payments', 'Pembayaran & DP',  'wallet',   'payments', 0],
    ['refund',   'Saldo refund',     'coins',    'payments', $badgeRefund],
    ['expenses', 'Pengeluaran',      'coins',    'expenses', 0],
    ['rates',    'Kurs harian',      'exchange', 'rates',    $badgeKurs],
    ['reports',  'Laporan',          'chart',    'reports',  0],
  ],
  'Website' => [
    ['konten',   'Konten website', 'globe',   'settings', 0],
    ['voucher',  'Promo & Poin',   'label',   'settings', (int)$bCache['poin']],
    ['ulasan',   'Ulasan',         'chat',    'settings', (int)$bCache['ulasan']],
    ['statistik','Statistik',      'chart',   'reports',  0],
  ],
  'Sistem' => [
    ['persetujuan', 'Persetujuan',     'clock', '*',        (int)$bCache['setuju']],
    ['settings',    'Pengaturan',      'gear',  'settings', 0],
    ['users',       'Akun admin',      'user',  'users',    0],
    ['audit',       'Audit log',       'clock', 'settings', 0],
    ['konsistensi', 'Cek konsistensi', 'clock', 'settings', 0],
  ],
];

$jam = (int)date('G');
$sapa = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 19 ? 'Selamat sore' : 'Selamat malam'));
$namaBisnis = Settings::get('business_name');
$inisial = mb_strtoupper(mb_substr(ltrim($namaBisnis, '@'), 0, 1));
$logo = Settings::get('logo_path');
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#16244A">
<title><?= e($title ?: 'Dashboard') ?> · <?= e($namaBisnis) ?></title>
<?php $fav = Settings::get('favicon_path'); if ($fav): ?><link rel="icon" href="<?= e(Util::asset($fav)) ?>">
<?php else: ?><link rel="icon" type="image/png" href="<?= e(Util::asset('assets/maskot/favicon.png')) ?>"><link rel="apple-touch-icon" href="<?= e(Util::asset('assets/maskot/wajah.png')) ?>"><?php endif; ?>
<link rel="manifest" href="<?= e(url('api/manifest', ['jenis' => 'admin'])) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(Util::asset('assets/app.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/app.css') ?>">
<link rel="stylesheet" href="<?= e(Util::asset('assets/v30.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/v30.css') ?>">
<?php if (is_file(PUBLIC_PATH . '/assets/admin-journey.css')): ?><link rel="stylesheet" href="<?= e(Util::asset('assets/admin-journey.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/admin-journey.css') ?>"><?php endif; ?>
</head>
<body>
<a class="lompat" href="#isi">Lewati ke isi</a>
<div class="app">
  <aside class="sidebar">
    <div class="brand">
      <span class="mark"><?php if ($logo): ?><img src="<?= e(Util::asset($logo)) ?>" alt=""><?php else: ?><?= Kenji::kepalaSaja(36, 'senyum') ?><?php endif; ?></span>
      <span><b><?= e($namaBisnis) ?></b><span><?= e(Settings::get('business_tagline')) ?></span></span>
    </div>
    <nav>
      <?php foreach ($nav as $grup => $items): ?>
        <?php $tampil = array_values(array_filter($items, fn($it) => $it[3] === '*' || Auth::can($it[3]))); if (!$tampil) continue; ?>
        <div class="grp"><?= e($grup) ?></div>
        <?php foreach ($tampil as [$route, $label, $ico, $perm, $badge]): ?>
          <?php $aktif = $mod === explode('/', $route)[0] && ($route !== 'orders/bulk' || str_contains($r, 'bulk')); ?>
          <?php if ($route === 'kalkulator') $aktif = $mod === 'kalkulator' && !str_contains($r, 'database'); ?>
          <?php if ($route === 'kalkulator/database') $aktif = $mod === 'kalkulator' && str_contains($r, 'database'); ?>
          <?php if ($route === 'orders') $aktif = $mod === 'orders' && !str_contains($r, 'bulk'); ?>
          <?php if ($route === 'packing/belanja') $aktif = $mod === 'packing' && str_contains($r, 'belanja'); ?>
          <?php if ($route === 'packing') $aktif = $mod === 'packing' && !str_contains($r, 'belanja'); ?>
          <?php if ($route === 'chat') $aktif = $mod === 'chat'; ?>
          <?php if ($route === 'kirim') $aktif = in_array($mod, ['kirim', 'shopee', 'shipping'], true); ?>
          <?php if ($route === 'voucher') $aktif = in_array($mod, ['voucher', 'reward', 'referral', 'poinadmin'], true); ?>
          <a href="<?= e(url($route)) ?>" class="<?= $aktif ? 'active' : '' ?>">
            <span class="ico"><?= Icon::svg($ico, 19) ?></span><span><?= e($label) ?></span>
            <?php if ($route === 'chat'): ?><span class="badge-nav" data-chat-badge<?= $badge > 0 ? '' : ' hidden' ?>><?= $badge > 99 ? '99+' : $badge ?></span>
            <?php elseif ($badge > 0): ?><span class="badge-nav"><?= $badge > 99 ? '99+' : $badge ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <div class="grp">Publik</div>
      <a href="<?= e(url('portal')) ?>" target="_blank"><span class="ico"><?= Icon::svg('globe', 19) ?></span><span>Portal customer</span></a>
      <a href="<?= e(url('auth/profil')) ?>" class="<?= $r === 'auth/profil' ? 'active' : '' ?>"><span class="ico"><?= Icon::svg('user', 19) ?></span><span>Profil saya</span></a>
      <a href="<?= e(url('logout')) ?>"><span class="ico"><?= Icon::svg('power', 19) ?></span><span>Keluar</span></a>
    </nav>
    <a class="me" href="<?= e(url('auth/profil')) ?>" title="Profil saya: email, notifikasi, password" style="text-decoration:none;color:inherit">
      <span class="av"><?= e(mb_strtoupper(mb_substr($u['name'] ?? 'A', 0, 1))) ?></span>
      <span><b><?= e($u['name'] ?? '') ?></b><span><?= e($u['role'] === 'owner' ? 'Owner' : 'Admin') ?> · Profil saya</span></span>
    </a>
  </aside>
  <div class="overlay"></div>
  <div class="main">
    <header class="topbar">
      <button class="burger" data-burger aria-label="Buka menu"><?= Icon::svg('menu', 20) ?></button>
      <div class="halo"><span class="halo-sapa"><?= e($sapa) ?>, <?= e(explode(' ', (string)($u['name'] ?? 'Admin'))[0]) ?> 👋</span>
        <b><?= e($title ?: 'Dashboard') ?></b></div>
      <span class="spacer"></span>
      <div class="topbar-aksi">
        <button class="btn sm ghost" type="button" data-kalk-buka title="Buka Kalkulator Harga Jastip">🧮 Kalkulator</button>
        <a class="btn sm primary" href="<?= e(url('kirim/mode')) ?>">📷 Scan QR</a>
        <a class="btn sm ghost" href="<?= e(url('kirim/bukti_drop')) ?>">📋 Bukti Drop</a>
        <a class="btn sm ghost" href="<?= e(url('orders/bulk')) ?>"><?= Icon::svg('plus', 16) ?> Order baru</a>
      </div>
    </header>
    <main class="content" id="isi">
      <?php if (!Auth::isOwner() && $mod !== 'persetujuan' && ($kabarP = Persetujuan::jumlahKabarPengaju((int)Auth::id())) > 0): ?>
        <div class="alert alert-info">📬 <?= $kabarP ?> pengajuanmu sudah diputus Owner. <a href="<?= e(url('persetujuan', ['tab' => 'saya'])) ?>">Lihat hasilnya →</a></div>
      <?php endif; ?>
      <?php foreach (Util::takeFlash() as $f): ?>
        <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : ($f['type'] === 'warn' ? 'warn' : ($f['type'] === 'info' ? 'info' : 'ok'))) ?>"><?= $f['msg'] ?></div>
      <?php endforeach; ?>
      <?php if (in_array($mod, TripKerja::MODUL, true)) echo TripKerja::bar((string)($_SERVER['REQUEST_URI'] ?? ''), $mod); ?>
      <?php if (stripos((string)$content, '<h1') === false): ?><h1 class="sr-only"><?= e($title ?: 'Dashboard') ?></h1><?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>

<!-- v39: Datalist Saran Barang dari Kalkulator ("🔥 Ada yang Order") — Muncul di Tulis Cepat & Order (Tidak Wajib) -->
<?php
$kCache = $_SESSION['_kalk_cache_v40'] ?? null;
if (!is_array($kCache) || ($kCache['tk'] ?? -1) !== $tk || ($kCache['t'] ?? 0) < time() - 20) {
    try {
        if (!function_exists('kalkulator_data_awal')) require_once APP_PATH . '/modules/kalkulator.php';
        $kdModal = kalkulator_data_awal($tk);
        $kCache = ['tk' => $tk, 't' => time(), 'kd' => $kdModal, 'saran' => $kdModal['saran'] ?? []];
        $_SESSION['_kalk_cache_v40'] = $kCache;
    } catch (Throwable $e) {
        $kCache = ['tk' => $tk, 't' => time(), 'kd' => null, 'saran' => []];
    }
}
$saranKalk = $kCache['saran'] ?? [];
$kdModalData = $kCache['kd'] ?? null;
?>
<datalist id="saran-barang-kalk">
  <?php foreach ($saranKalk as $sk): ?>
    <option value="<?= e($sk['item_name']) ?>" data-harga="<?= (int)round((float)$sk['sell_price']) ?>" label="<?= e(rp($sk['sell_price']) . ($sk['detail'] !== '' ? ' · ' . $sk['detail'] : '')) ?>"></option>
  <?php endforeach; ?>
</datalist>

<!-- v39: Modal Popup Kalkulator Cepat Harga Jastip (Clean, Proporsional, Tidak Perlu Geser-Geser & Mudah Ditutup) -->
<div class="kalk-modal-latar" data-kalk-modal hidden role="dialog" aria-modal="true" aria-label="Kalkulator Harga Jastip">
  <div class="kalk-modal-kotak">
    <div class="kalk-modal-head">
      <div class="kalk-modal-judul">
        <h3>🧮 Kalkulator Cepat</h3>
        <span class="badge b-biru" data-kalk-badge-trip><?= e(TripKerja::nama()) ?></span>
      </div>
      <button type="button" class="kalk-modal-tutup" data-kalk-tutup aria-label="Tutup Kalkulator">&times;</button>
    </div>
    <div class="kalk-modal-body">
      <?php try { View::partial('kalkulator/_widget', ['idSuf' => 'modal', 'kd' => $kdModalData]); } catch (Throwable $e) { echo '<p class="muted">Kalkulator siap digunakan.</p>'; } ?>
    </div>
  </div>
</div>

<script src="<?= e(Util::asset('assets/app.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/app.js') ?>"></script>
<script src="<?= e(Util::asset('assets/v30.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/v30.js') ?>"></script>
<?php if (Auth::can('chat')) { if (((int)($_SESSION['_admin_aktif_ts'] ?? 0)) < time() - 60) { Chat::tandaiAdminAktif(); $_SESSION['_admin_aktif_ts'] = time(); } if ($mod !== 'chat') View::partial('chat/_akar', ['mode' => 'admin']); } ?>
</body>
</html>
