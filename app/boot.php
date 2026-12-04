<?php
/** boot.php - inisialisasi aplikasi (dipakai web & CLI). */
declare(strict_types=1);

define('APP_PATH',  __DIR__);
define('ROOT_PATH', dirname(__DIR__));
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('CONFIG_FILE', ROOT_PATH . '/config/config.php');
define('APP_VERSION', '2.1.2');

mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Jakarta');
setlocale(LC_NUMERIC, 'C');

spl_autoload_register(static function (string $class): void {
    $f = APP_PATH . '/lib/' . $class . '.php';
    if (is_file($f)) require_once $f;
});

// ---- penanganan error yang jelas, tanpa membocorkan detail di produksi ----
$APP_DEBUG = (bool)(getenv('APP_DEBUG') ?: false);
if (is_file(CONFIG_FILE)) {
    $cfg = require CONFIG_FILE;
    $APP_DEBUG = (bool)($cfg['debug'] ?? false);
} else {
    $cfg = null;
}
ini_set('display_errors', $APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);
Util::ensureDir(STORAGE_PATH . '/logs');
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');

set_exception_handler(static function (Throwable $e) use ($APP_DEBUG): void {
    @error_log('[' . date('c') . '] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    if (PHP_SAPI === 'cli') { fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n"); exit(1); }
    http_response_code(500);
    $msg = $APP_DEBUG
        ? '<pre style="white-space:pre-wrap">' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>'
        : '<p>Terjadi kesalahan pada sistem. Detail sudah dicatat di log. Silakan coba lagi atau hubungi admin.</p>';
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Kesalahan Sistem</title><body style="font-family:system-ui,sans-serif;padding:24px;max-width:900px;margin:auto">'
       . '<h2 style="color:#b00020">Kesalahan Sistem</h2>' . $msg . '</body>';
});

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
          || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax', 'secure' => $https,
    ]);
    session_name('JASTIPSESS');
    session_start();
}

// ---- BASE_URL ----
if (!defined('BASE_URL')) {
    if (PHP_SAPI === 'cli') {
        define('BASE_URL', rtrim((string)($cfg['base_url'] ?? ''), '/'));
    } else {
        $configured = rtrim((string)($cfg['base_url'] ?? ''), '/');
        $requestHost = strtolower((string)parse_url('http://' . (string)($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
        $isLocalHost = in_array($requestHost, ['localhost', '127.0.0.1', '::1'], true);
        if ($isLocalHost || $configured === '' || !str_starts_with($configured, 'http')) {
            $script = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
            define('BASE_URL', rtrim($script === '/' ? '' : $script, '/'));
        } else {
            define('BASE_URL', $configured);
        }
    }
}

if ($cfg === null) {
    if (PHP_SAPI === 'cli') { fwrite(STDERR, "config/config.php belum ada. Jalankan installer atau bin/install.php\n"); exit(1); }
    if (!str_contains($_SERVER['REQUEST_URI'] ?? '', 'install.php')) {
        Util::redirect((defined('BASE_URL') ? BASE_URL : '') . '/install.php');
    }
    return;
}

if (!defined('BASE_HOST')) define('BASE_HOST', (string)($cfg['base_url'] ?? ''));

$envDb = getenv('JASTIP_SQLITE');
if (is_string($envDb) && $envDb !== '') {
    $cfg['db'] = ['driver' => 'sqlite', 'path' => $envDb];
}

Db::init($cfg['db'] ?? ['driver' => 'sqlite']);

// ---- migrasi otomatis bila versi skema berbeda (di-cache di sesi agar klik menu instan) ----
if ((int)($_SESSION['_schema_ver'] ?? 0) !== Schema::VERSION) {
    try {
        $ver = (int)Db::val('SELECT version FROM schema_meta ORDER BY id DESC LIMIT 1', [], 0);
    } catch (Throwable $e) { $ver = 0; }
    if ($ver !== Schema::VERSION) {
        Schema::migrate($ver);
        Settings::flush();
        Settings::seedDefaults();
        Seeder::baseData();
    }
    if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['_schema_ver'] = Schema::VERSION;
}

// ---- helper global untuk template ----
function e($s): string { return Util::e($s); }
function url(string $r = '', array $p = []): string { return Util::url($r, $p); }
function rp($v, bool $prefix = true): string { return Util::rp($v, $prefix); }
function cfgv(string $k, $d = ''): string { return Settings::get($k, $d); }
