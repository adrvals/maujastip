<?php
/**
 * API publik (baca saja). Hanya berisi konten website yang memang tampil untuk umum —
 * tidak ada data customer, invoice, maupun admin.
 *   GET ?r=api/konten
 *   GET ?r=api/area_jnt&q=...
 *   GET ?r=api/sitemap
 */
function act_api_konten(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=60');
    header('X-Content-Type-Options: nosniff');
    Util::json(Konten::api());
}

function act_api_index(): void { act_api_konten(); }

/**
 * v37: Pencarian daftar Kecamatan Resmi J&T Express (7.323 kecamatan) untuk halaman Customer & Admin.
 * Hanya menampilkan wilayah resmi dari database J&T agar customer tidak salah ketik / menyingkat kecamatan.
 */
function act_api_area_jnt(): void
{
    header('Cache-Control: public, max-age=300');
    header('X-Content-Type-Options: nosniff');
    $q = trim((string)Util::get('q', ''));
    if (mb_strlen($q) < 2) {
        Util::json(['ok' => true, 'items' => []]);
    }
    $items = JntArea::search($q, 35);
    Util::json(['ok' => true, 'items' => $items]);
}

/**
 * v37: Sitemap XML otomatis untuk Google Search Console (?r=api/sitemap).
 */
function act_api_sitemap(): void
{
    $domain = rtrim(preg_replace('~^https?://~i', '', trim(Settings::get('domain', 'maujastipih.com'))), '/');
    if ($domain === '') $domain = 'maujastipih.com';
    $base = 'https://' . $domain;
    $urls = [
        [$base . '/', 'daily', '1.0'],
        [$base . '/?r=portal/reseller', 'weekly', '0.8'],
        [$base . '/?r=daftar', 'weekly', '0.8'],
    ];
    if (ReadyStock::aktif()) {
        $urls[] = [$base . '/?r=rs', 'daily', '0.9'];
    }
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $today = date('Y-m-d');
    foreach ($urls as [$loc, $freq, $prio]) {
        echo '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc><lastmod>' . $today . '</lastmod><changefreq>' . $freq . '</changefreq><priority>' . $prio . '</priority></url>' . "\n";
    }
    echo '</urlset>';
    exit;
}

/**
 * v29/v30: manifest aplikasi web "Aplikasi MJI" (Tambah ke Layar Utama, notifikasi iPhone, splash dengan logo).
 * ?jenis=admin untuk panel admin (pintasan "Kirim paket" = Mode Kirim).
 */
function act_api_manifest(): void
{
    $admin = (string)Util::get('jenis', '') === 'admin';
    $nama = Settings::get('business_name', 'Jastip');
    $ikon = fn(int $u, string $tujuan = 'any') => ['src' => Util::url('api/ikon', ['ukuran' => $u, 'v' => api_ikon_versi()]), 'sizes' => $u . 'x' . $u, 'type' => 'image/png', 'purpose' => $tujuan];
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo json_encode([
        'name' => $admin ? 'MJI Admin' : 'MJI — ' . ltrim($nama, '@'),
        'short_name' => $admin ? 'MJI Admin' : 'MJI',
        'description' => $admin ? 'Panel admin ' . $nama : 'Cek invoice, chat ' . Chat::nama() . ', lacak paket — ' . $nama,
        'id' => $admin ? 'mji-admin' : 'mji',
        'start_url' => Util::url($admin ? 'dashboard' : 'portal', ['pwa' => 1]),
        'scope' => (defined('BASE_URL') ? BASE_URL : '') . '/',
        'display' => 'standalone',
        'background_color' => '#FFFFFF',
        'theme_color' => $admin ? '#16244A' : '#5B5BD6',
        'icons' => [$ikon(192), $ikon(512), $ikon(512, 'maskable')],
        'shortcuts' => $admin
            ? [['name' => 'Kirim paket', 'short_name' => 'Kirim', 'url' => Util::url('kirim/mode'), 'icons' => [$ikon(192)]],
               ['name' => 'Chat customer', 'short_name' => 'Chat', 'url' => Util::url('chat'), 'icons' => [$ikon(192)]]]
            : [['name' => 'Chat ' . Chat::nama(), 'short_name' => 'Chat', 'url' => Util::url('portal', ['chat' => 1]), 'icons' => [$ikon(192)]],
               ['name' => 'Kirim paket / lacak', 'short_name' => 'Paket', 'url' => Util::url('portal'), 'icons' => [$ikon(192)]]],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_ikon_versi(): string { $l = Settings::get('logo_path'); return substr(md5($l . '|' . (is_file(PUBLIC_PATH . '/' . $l) ? filemtime(PUBLIC_PATH . '/' . $l) : 0)), 0, 8); }

/** v30: ikon aplikasi dari LOGO toko (kotak putih, logo di tengah) — dipakai layar utama & splash. Disimpan di storage/tmp. */
function act_api_ikon(): void
{
    $u = (int)Util::get('ukuran', 192);
    $u = in_array($u, [180, 192, 512], true) ? $u : 192;
    $logo = Settings::get('logo_path');
    $src = ($logo !== '' && is_file(PUBLIC_PATH . '/' . $logo)) ? PUBLIC_PATH . '/' . $logo : PUBLIC_PATH . '/assets/maskot/ikon-512.png';
    $cache = STORAGE_PATH . '/tmp/ikon-' . $u . '-' . api_ikon_versi() . '.png';
    if (!is_file($cache)) {
        try {
            Util::ensureDir(STORAGE_PATH . '/tmp');
            $info = @getimagesize($src);
            $img = $info ? match ($info[2]) { IMAGETYPE_PNG => @imagecreatefrompng($src), IMAGETYPE_JPEG => @imagecreatefromjpeg($src), IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false, default => false } : false;
            if (!$img) throw new RuntimeException('logo tidak terbaca');
            $kanvas = imagecreatetruecolor($u, $u);
            imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));
            $w = imagesx($img); $h = imagesy($img);
            $isi = (int)round($u * 0.72);
            $k = min($isi / $w, $isi / $h);
            $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
            imagecopyresampled($kanvas, $img, (int)(($u - $nw) / 2), (int)(($u - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
            imagepng($kanvas, $cache, 6);
            imagedestroy($kanvas); imagedestroy($img);
        } catch (Throwable $e) { $cache = PUBLIC_PATH . '/assets/maskot/ikon-' . ($u === 512 ? 512 : 192) . '.png'; }
    }
    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=604800');
    header('Content-Length: ' . filesize($cache));
    readfile($cache);
    exit;
}
