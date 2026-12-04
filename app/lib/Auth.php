<?php
/** Auth - login admin, hak akses per modul, proteksi brute force sederhana. */
class Auth
{
    public const PERMISSIONS = [
        'dashboard' => 'Dashboard',
        'customers' => 'Customer',
        'orders'    => 'Order',
        'invoices'  => 'Invoice',
        'payments'  => 'Pembayaran & DP',
        'bank'      => 'Mutasi Bank',
        'expenses'  => 'Pengeluaran',
        'rates'     => 'Kurs',
        'packing'   => 'Packing',
        'shipping'  => 'Pengiriman',
        'reports'   => 'Laporan',
        'settings'  => 'Pengaturan',
        'users'     => 'Akun Admin',
        // v29: chat dua arah dengan customer
        'chat'      => 'Chat customer',
        'chat_atur' => 'Atur jam operasional chat',
    ];

    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user !== null) return self::$user;
        $id = $_SESSION['uid'] ?? null;
        if (!$id) return null;
        $u = Db::first('SELECT * FROM users WHERE id = ? AND active = 1', [(int)$id]);
        // password diganti setelah sesi ini dibuat → sesi lama otomatis tidak berlaku
        if ($u && isset($_SESSION['pwsig']) && !hash_equals((string)$_SESSION['pwsig'], self::sig($u))) {
            unset($_SESSION['uid'], $_SESSION['pwsig']);
            $u = null;
        }
        self::$user = $u ?: null;
        return self::$user;
    }

    public static function sig(array $u): string { return substr(hash('sha256', (string)$u['password_hash']), 0, 24); }

    public static function id(): ?int { $u = self::user(); return $u ? (int)$u['id'] : null; }
    public static function username(): string { $u = self::user(); return $u['username'] ?? 'system'; }
    public static function name(): string { $u = self::user(); return $u['name'] ?? 'System'; }
    public static function check(): bool { return self::user() !== null; }
    public static function isOwner(): bool { $u = self::user(); return ($u['role'] ?? '') === 'owner'; }

    public static function can(string $perm): bool
    {
        $u = self::user();
        if (!$u) return false;
        if (($u['role'] ?? '') === 'owner') return true;
        $p = json_decode($u['permissions'] ?? '[]', true) ?: [];
        return in_array($perm, $p, true);
    }

    public static function require(string $perm = 'dashboard'): void
    {
        if (!self::check()) Util::redirect(Util::url('login'));
        if (!self::can($perm)) {
            http_response_code(403);
            View::render('errors/403', ['perm' => $perm], 'Akses ditolak');
            exit;
        }
    }

    public static function attempt(string $username, string $password): bool
    {
        $key = 'login_fail_' . md5(strtolower($username) . Util::ip());
        $fails = (int)($_SESSION[$key] ?? 0);
        // batas: per IP (20), per username+IP (8), dan per username dari semua IP (60) dalam 15 menit
        $kIp = 'login-ip:' . Util::ip(); $kUser = 'login-u:' . strtolower(trim($username));
        $kUserIp = 'login-ui:' . strtolower(trim($username)) . '|' . Util::ip();
        if ($fails >= 8 || Batas::penuh($kIp, 20, 900) || Batas::penuh($kUserIp, 8, 900) || Batas::penuh($kUser, 60, 900)) {
            Util::flash('error', 'Terlalu banyak percobaan. Coba lagi 15 menit lagi.');
            return false;
        }
        $u = Db::first('SELECT * FROM users WHERE username = ?', [strtolower(trim($username))]);
        // username tak dikenal tetap menjalankan satu verifikasi hash palsu, supaya waktu respons tidak membocorkan username yang ada
        if (!$u) password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if ($u && (int)$u['active'] === 1 && password_verify($password, $u['password_hash'])) {
            unset($_SESSION[$key]);
            Batas::hapus($kUserIp);
            // v29: verifikasi kode ke email bila login dari perangkat baru (saklar di Pengaturan › Backup & Keamanan)
            if (LoginOtp::perlu($u)) {
                $punyaEmail = Mailer::alamatValid((string)($u['email'] ?? ''));
                if (!$punyaEmail && !(($u['role'] ?? '') === 'owner' && LoginOtp::sisaCadangan((int)$u['id']) > 0)) {
                    self::$alasan = 'email_kosong';
                    Audit::log('login_ditolak', 'user', $u['id'], null, null, 'Verifikasi email aktif tetapi akun belum punya email');
                    return false;
                }
                LoginOtp::mulai($u);
                self::$alasan = 'otp';
                return false;
            }
            self::masuk($u);
            return true;
        }
        $_SESSION[$key] = $fails + 1;
        Batas::catat($kIp); Batas::catat($kUser); Batas::catat($kUserIp);
        Audit::log('login_gagal', 'user', 0, null, ['username' => $username], 'Login gagal');
        // v29: peringatan email ke Owner bila satu akun / satu IP berkali-kali gagal login (maks. 1 email per jam per kunci)
        $gagalUser = Batas::jumlah($kUser, 900); $gagalIp = Batas::jumlah($kIp, 900);
        if ($gagalUser === 10 || $gagalIp === 15) {
            try {
                Notif::sistem('Banyak percobaan login gagal', '<p>Terdeteksi <b>' . max($gagalUser, $gagalIp) . ' kali login gagal</b> dalam 15 menit terakhir'
                    . ' (username dicoba: <b>' . e(mb_substr($username, 0, 60)) . '</b>, IP ' . e(Util::ip()) . ').</p>'
                    . '<p>Sistem sudah otomatis menahan percobaan berikutnya selama 15 menit. Kalau ini bukan admin kita yang lupa password, '
                    . 'pertimbangkan mengganti password dan menyalakan <b>Verifikasi kode email</b> di Pengaturan › Backup &amp; Keamanan.</p>',
                    'login-gagal:' . ($gagalUser === 10 ? 'u' . strtolower(trim($username)) : 'ip' . Util::ip()));
            } catch (Throwable $e) {}
        }
        return false;
    }

    /** v29: alasan attempt() mengembalikan false padahal password benar: 'otp' (menunggu kode) / 'email_kosong'. */
    public static string $alasan = '';

    /** Selesaikan login (dipakai setelah password benar, atau setelah kode OTP benar). */
    public static function masuk(array $u, string $catatan = 'Login berhasil'): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['pwsig'] = self::sig($u);
        self::$user = $u;
        Db::update('users', ['last_login' => Util::now()], 'id = :id', ['id' => (int)$u['id']]);
        Audit::log('login', 'user', $u['id'], null, null, $catatan);
    }

    public static function logout(): void
    {
        Audit::log('logout', 'user', self::id() ?? 0);
        unset($_SESSION['uid']);
        self::$user = null;
        session_regenerate_id(true);
    }

    public static function createUser(string $username, string $password, string $name, string $role = 'admin', array $perms = []): int
    {
        return Db::insert('users', [
            'username'      => strtolower(trim($username)),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'name'          => $name,
            'role'          => $role,
            'permissions'   => json_encode(array_values($perms)),
            'active'        => 1,
            'created_at'    => Util::now(),
        ]);
    }
}
