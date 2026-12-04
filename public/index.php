<?php
// ---------------------------------------------------------------------------
// Penjaga versi PHP. Blok ini sengaja ditulis dengan sintaks lama supaya tetap
// bisa dijalankan (dan menampilkan pesan yang jelas) pada hosting berversi PHP 7,
// alih-alih memunculkan HTTP 500 tanpa keterangan.
// ---------------------------------------------------------------------------
if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Versi PHP terlalu lama</title>'
       . '<body style="font-family:system-ui,sans-serif;max-width:640px;margin:8vh auto;padding:0 20px;color:#232B4D">'
       . '<h2>Versi PHP hosting masih ' . htmlspecialchars(PHP_VERSION) . '</h2>'
       . '<p>Sistem ini membutuhkan <b>PHP 8.1 atau lebih baru</b>.</p>'
       . '<p><b>Cara memperbaiki di cPanel:</b> buka <i>Select PHP Version</i> (atau <i>MultiPHP Manager</i>), '
       . 'pilih <b>PHP 8.1/8.2/8.3</b> untuk domain ini, lalu simpan. Pastikan ekstensi '
       . '<b>gd</b>, <b>zip</b>, <b>mbstring</b>, dan <b>pdo_mysql</b> tercentang.</p>'
       . '<p>Setelah itu buka <a href="cek.php">cek.php</a> untuk memastikan semuanya sudah hijau.</p>'
       . '</body>';
    exit;
}

require __DIR__ . '/../app/boot.php';

// v29: paksa HTTPS — saklar di Pengaturan › Backup & Keamanan (dinyalakan setelah SSL/gembok aktif di hosting)
if (PHP_SAPI !== 'cli' && Settings::bool('paksa_https', false) && !Util::isHttps()) {
    $keHttps = Util::httpsUrl();
    if ($keHttps !== '') { header('Location: ' . $keHttps, true, 301); exit; }
}

// Header keamanan dasar (juga ada di .htaccess, di sini supaya tetap berlaku di server yang mengabaikan mod_headers)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' blob:; worker-src 'self' blob:; "
         . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; "
         . "img-src 'self' data: blob: https:; media-src 'self' blob:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header_remove('X-Powered-By');
    if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

// Satu domain untuk semua: halaman depan maujastipih.com adalah PORTAL CUSTOMER,
// sedangkan admin masuk lewat /admin (atau ?r=login).
$route = (string)($_GET['r'] ?? 'portal');
if (!isset($_GET['r']) && preg_match('~/daftar/?$~i', (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH))) $route = 'daftar';

if (!isset($_GET['r']) && isset($_GET['k']) && is_string($_GET['k']) && preg_match('~^\d{1,10}(?:\.[cs]\d{1,10})?\.[0-9a-f]{6}$~i', $_GET['k'])) { $route = 'portal/qr_pilih'; $_GET['r'] = 'portal/qr_pilih'; }
$mod = strtolower(explode('/', trim($route, '/'))[0] ?: 'portal');
if ($mod === 'admin') {
    Util::redirect(Auth::check() ? Util::url('dashboard') : Util::url('login'));
}

// Rute publik yang tidak butuh login
$public = ['portal', 'auth', 'login', 'logout', 'file', 'api', 'rs', 'poin', 'daftar'];

if (!in_array($mod, $public, true) && !Auth::check()) {
    $acceptJson = str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
    $isBgAjax = Util::isPost()
        || ($_GET['ajax'] ?? '') === '1'
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== ''
        || $acceptJson
        || preg_match('~/(poll|baca|ketik|reaksi|cepat|mode_cari|mode_aksi|jnt_|ubah|tambah|hapus|check|siap|tandai|cari_area)~i', $route);
    if ($isBgAjax) {
        Util::json(['ok' => false, 'masuk' => false, 'pesan' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    $q = $_GET; unset($q['r']);
    $_SESSION['after_login'] = Util::url(preg_replace('~[^A-Za-z0-9_/\-]~', '', $route), array_map(fn($v) => is_scalar($v) ? (string)$v : '', $q));
    Util::redirect(Util::url('login'));
}

// v41: Tugas latar (backup & jadwal email) dibatasi maksimal 1x setiap 5 menit per sesi agar perpindahan menu 100% instan
$isAjaxReq = ($_POST['ajax'] ?? $_GET['ajax'] ?? '') === '1'
          || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== ''
          || str_starts_with($route, 'kirim/mode')
          || str_starts_with($route, 'chat/');
$adminLatar = Auth::check() && !in_array($mod, $public, true) && !Util::isPost() && !$isAjaxReq;
if (!$isAjaxReq && !Util::isPost() && ((int)($_SESSION['_latar_ts'] ?? 0) < time() - 300)) {
    $_SESSION['_latar_ts'] = time();
    register_shutdown_function(static function () use ($adminLatar): void {
        if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
        if ($adminLatar) { try { Backup::otomatisHarian(); } catch (Throwable $e) { @error_log('backup latar: ' . $e->getMessage()); } }
        try { Jadwal::latar(); } catch (Throwable $e) { @error_log('jadwal latar: ' . $e->getMessage()); }
    });
}

// Pengaman data massal
if (Util::isPost()) {
    $maksVar = (int)ini_get('max_input_vars');
    if ($maksVar > 0 && (count($_POST, COUNT_RECURSIVE) + count($_FILES)) >= $maksVar - 1) {
        $pesan = 'Data yang dikirim terlalu banyak sekaligus (' . $maksVar . ' kolom) sehingga sebagian bisa hilang. Tidak ada yang disimpan — kirim dalam beberapa bagian ya.';
        if (($_POST['ajax'] ?? '') === '1' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== '') Util::json(['ok' => false, 'pesan' => $pesan], 413);
        Util::flash('error', e($pesan));
        Util::back(Util::url('dashboard'));
    }
}

if (Util::isPost()) Util::checkCsrf();

Router::dispatch($route);
