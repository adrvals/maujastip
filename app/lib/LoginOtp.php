<?php
/**
 * LoginOtp (v29) — verifikasi kode 6 angka ke EMAIL admin saat login dari perangkat baru.
 *
 *  - Saklar di Pengaturan › Backup & Keamanan (bawaan MATI). Hanya bisa dinyalakan bila email sistem sudah aktif & Owner punya email.
 *  - Kode berlaku 10 menit, sekali pakai. 5x salah → dikunci 15 menit + email peringatan + catatan audit.
 *  - "Ingat perangkat ini 30 hari" → cookie acak (yang disimpan di database hanya hash-nya).
 *    Semua perangkat tepercaya otomatis tidak berlaku begitu password diganti.
 *  - Owner punya 10 KODE CADANGAN (sekali pakai) untuk berjaga-jaga bila email bermasalah.
 */
class LoginOtp
{
    public const BERLAKU = 600;          // 10 menit
    public const MAKS_SALAH = 5;
    public const KUNCI_DETIK = 900;      // 15 menit
    public const INGAT_HARI = 30;

    public static function aktif(): bool { return Settings::bool('login_otp', false); }

    private static function cookieNama(int $uid): string { return 'JASTIPDEV' . $uid; }

    /** Perlu OTP untuk login admin ini (fitur nyala & perangkat belum tepercaya)? */
    public static function perlu(array $u): bool
    {
        return self::aktif() && !self::perangkatTepercaya($u);
    }

    public static function perangkatTepercaya(array $u): bool
    {
        $tok = (string)($_COOKIE[self::cookieNama((int)$u['id'])] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return false;
        try {
            $r = Db::first('SELECT * FROM perangkat_tepercaya WHERE token_hash = ? AND user_id = ? AND dicabut_at IS NULL AND berlaku_sampai > ?',
                           [hash('sha256', $tok), (int)$u['id'], Util::now()]);
            if (!$r || !hash_equals((string)$r['sig'], Auth::sig($u))) return false;   // password sudah diganti → tidak berlaku
            Db::update('perangkat_tepercaya', ['dipakai_at' => Util::now(), 'ip' => Util::ip()], 'id = :id', ['id' => (int)$r['id']]);
            return true;
        } catch (Throwable $e) { return false; }
    }

    // ------------------------------------------------------------------ alur login

    /** Password benar → simpan "menunggu kode" di sesi & kirim kode. */
    public static function mulai(array $u): void
    {
        session_regenerate_id(true);
        $_SESSION['otp_tunggu'] = ['uid' => (int)$u['id'], 'sig' => Auth::sig($u), 't' => time()];
        if (Mailer::alamatValid((string)($u['email'] ?? ''))) {
            [$ok, $pesan] = self::kirimKode();
            if (!$ok) Util::flash('error', e($pesan));
        }
    }

    /** Admin yang sedang menunggu kode (null bila tidak ada / kedaluwarsa 30 menit). */
    public static function menunggu(): ?array
    {
        $s = $_SESSION['otp_tunggu'] ?? null;
        if (!is_array($s) || (int)($s['t'] ?? 0) < time() - 1800) { unset($_SESSION['otp_tunggu']); return null; }
        $u = Db::first('SELECT * FROM users WHERE id = ? AND active = 1', [(int)$s['uid']]);
        if (!$u || !hash_equals((string)$s['sig'], Auth::sig($u))) { unset($_SESSION['otp_tunggu']); return null; }
        return $u;
    }

    public static function batal(): void { unset($_SESSION['otp_tunggu']); }

    public static function terkunci(int $uid): bool { return Batas::penuh('otp-salah:' . $uid, self::MAKS_SALAH, self::KUNCI_DETIK); }

    /** @return array{0:bool,1:string} */
    public static function kirimKode(): array
    {
        $u = self::menunggu();
        if (!$u) return [false, 'Sesi login sudah habis. Silakan masuk ulang.'];
        $uid = (int)$u['id'];
        if (!Mailer::alamatValid((string)($u['email'] ?? ''))) return [false, 'Akun ini belum punya email. Minta Owner mengisi email akunmu di menu Akun Admin.'];
        if (self::terkunci($uid)) return [false, 'Terlalu banyak kode salah. Coba lagi 15 menit lagi.'];
        $akhir = (string)Db::val('SELECT MAX(created_at) FROM login_otp WHERE user_id = ?', [$uid], '');
        if ($akhir !== '' && strtotime($akhir) > time() - 60) return [false, 'Kode baru saja dikirim. Tunggu 1 menit sebelum minta kode lagi.'];
        if (!Batas::boleh('otp-kirim:' . $uid, 6, 1800)) return [false, 'Sudah terlalu sering minta kode. Coba lagi 30 menit lagi.'];
        $kode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        // kode lama otomatis tidak berlaku
        Db::run('UPDATE login_otp SET berlaku_sampai = ? WHERE user_id = ? AND dipakai_at IS NULL AND berlaku_sampai > ?', [Util::now(), $uid, Util::now()]);
        $id = Db::insert('login_otp', ['user_id' => $uid, 'kode_hash' => password_hash($kode, PASSWORD_DEFAULT),
            'berlaku_sampai' => date('Y-m-d H:i:s', time() + self::BERLAKU), 'coba' => 0, 'ip' => Util::ip(), 'created_at' => Util::now()]);
        $isi = '<p>Kode masuk panel admin untuk akun <b>' . e((string)$u['username']) . '</b>:</p>'
             . '<p style="font-size:30px;font-weight:800;letter-spacing:8px;margin:14px 0;color:#1E2150">' . $kode . '</p>'
             . '<p>Berlaku <b>10 menit</b>. Jangan berikan kode ini kepada siapa pun — admin tidak pernah memintanya.</p>'
             . '<p style="color:#8A8DAA;font-size:12px">Permintaan dari IP ' . e(Util::ip()) . ' pada ' . e(Util::fmtDateTime(Util::now())) . '. '
             . 'Kalau bukan kamu yang mencoba masuk, segera ganti password akunmu.</p>';
        try {
            Mailer::kirim((string)$u['email'], 'Kode masuk: ' . $kode . ' — ' . Settings::get('business_name'), Mailer::bungkus('Kode verifikasi login', $isi));
        } catch (Throwable $e) {
            Db::update('login_otp', ['berlaku_sampai' => Util::now()], 'id = :id', ['id' => $id]);
            @error_log('OTP gagal dikirim: ' . $e->getMessage());
            return [false, 'Kode gagal dikirim ke email: ' . $e->getMessage()];
        }
        Audit::log('otp_dikirim', 'user', $uid, null, null, 'Kode login dikirim ke ' . self::samarkan((string)$u['email']));
        return [true, 'Kode dikirim ke ' . self::samarkan((string)$u['email']) . '.'];
    }

    /**
     * Periksa kode (atau kode cadangan Owner). Berhasil → admin langsung masuk.
     * @return array{0:string,1:string} [hasil: ok|salah|kunci|habis, pesan]
     */
    public static function verifikasi(string $kode, bool $ingat): array
    {
        $u = self::menunggu();
        if (!$u) return ['habis', 'Sesi login sudah habis. Silakan masuk ulang.'];
        $uid = (int)$u['id'];
        if (self::terkunci($uid)) return ['kunci', 'Terlalu banyak kode salah. Coba lagi 15 menit lagi.'];
        $kode = strtoupper(preg_replace('/[\s-]+/', '', $kode));
        $benar = false; $cadangan = false;
        if (preg_match('/^\d{6}$/', $kode)) {
            $r = Db::first('SELECT * FROM login_otp WHERE user_id = ? AND dipakai_at IS NULL AND berlaku_sampai > ? ORDER BY id DESC LIMIT 1', [$uid, Util::now()]);
            if ($r) {
                Db::run('UPDATE login_otp SET coba = coba + 1 WHERE id = ?', [(int)$r['id']]);
                if ((int)$r['coba'] < self::MAKS_SALAH && password_verify($kode, (string)$r['kode_hash'])) {
                    $pakai = Db::run('UPDATE login_otp SET dipakai_at = ? WHERE id = ? AND dipakai_at IS NULL', [Util::now(), (int)$r['id']])->rowCount();
                    $benar = $pakai > 0;
                }
            } elseif (!Db::val('SELECT COUNT(*) FROM login_otp WHERE user_id = ? AND created_at > ?', [$uid, date('Y-m-d H:i:s', time() - 1800)], 0)) {
                return ['salah', 'Belum ada kode yang dikirim. Tekan "Kirim kode" dulu.'];
            }
        } elseif (($u['role'] ?? '') === 'owner' && preg_match('/^[A-Z0-9]{8}$/', $kode)) {
            $benar = $cadangan = self::pakaiCadangan($uid, $kode);
        }
        if (!$benar) {
            Batas::catat('otp-salah:' . $uid);
            Audit::log('otp_salah', 'user', $uid, null, null, 'Kode verifikasi login salah');
            if (self::terkunci($uid)) {
                Db::run('UPDATE login_otp SET berlaku_sampai = ? WHERE user_id = ? AND dipakai_at IS NULL', [Util::now(), $uid]);
                self::batal();
                Audit::log('otp_dikunci', 'user', $uid, null, null, self::MAKS_SALAH . 'x kode salah — dikunci 15 menit');
                $isi = '<p>Ada <b>' . self::MAKS_SALAH . ' kali kode verifikasi salah</b> saat mencoba masuk ke akun <b>' . e((string)$u['username']) . '</b> '
                     . '(IP ' . e(Util::ip()) . ', ' . e(Util::fmtDateTime(Util::now())) . '). Login akun ini dikunci 15 menit.</p>'
                     . '<p>Artinya password akun ini sudah diketahui orang yang mencoba masuk. <b>Kalau itu bukan kamu, segera ganti password.</b></p>';
                $keSistem = array_map(fn($x) => strtolower((string)$x['email']), Notif::penerimaAdmin('sistem'));
                try { if (Mailer::alamatValid((string)($u['email'] ?? '')) && !in_array(strtolower((string)$u['email']), $keSistem, true)) Mailer::antre('keamanan', (string)$u['email'], '⚠️ Percobaan masuk mencurigakan', Mailer::bungkus('Percobaan masuk mencurigakan', $isi)); } catch (Throwable $e) {}
                try { Notif::sistem('Percobaan masuk mencurigakan: ' . $u['username'], $isi, 'otp-kunci:' . $uid); } catch (Throwable $e) {}
                return ['kunci', 'Terlalu banyak kode salah. Login dikunci 15 menit dan pemilik akun sudah diberi tahu lewat email.'];
            }
            $sisa = self::MAKS_SALAH - self::jumlahSalah($uid);
            return ['salah', 'Kode salah atau sudah kedaluwarsa.' . ($sisa > 0 ? ' Sisa ' . $sisa . ' kali percobaan.' : '')];
        }
        Batas::hapus('otp-salah:' . $uid);
        self::batal();
        Auth::masuk($u, $cadangan ? 'Login (kode cadangan)' : 'Login (kode email)');
        if ($ingat) self::ingatPerangkat($u);
        return ['ok', ''];
    }

    private static function jumlahSalah(int $uid): int
    {
        return Batas::jumlah('otp-salah:' . $uid, self::KUNCI_DETIK);
    }

    // ------------------------------------------------------------------ perangkat tepercaya

    public static function ingatPerangkat(array $u): void
    {
        $tok = bin2hex(random_bytes(32));
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        Db::insert('perangkat_tepercaya', ['user_id' => (int)$u['id'], 'token_hash' => hash('sha256', $tok), 'sig' => Auth::sig($u),
            'label' => mb_substr(self::labelPerangkat($ua), 0, 190), 'ip' => Util::ip(), 'created_at' => Util::now(), 'dipakai_at' => Util::now(),
            'berlaku_sampai' => date('Y-m-d H:i:s', time() + self::INGAT_HARI * 86400)]);
        if (!headers_sent()) {
            setcookie(self::cookieNama((int)$u['id']), $tok, ['expires' => time() + self::INGAT_HARI * 86400, 'path' => '/',
                'secure' => Util::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        Audit::log('perangkat_diingat', 'user', (int)$u['id'], null, null, self::labelPerangkat($ua));
    }

    public static function labelPerangkat(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'Mac', str_contains($ua, 'Linux') => 'Linux', default => 'Perangkat',
        };
        $br = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Firefox/') => 'Firefox', str_contains($ua, 'Safari/') => 'Safari', default => 'Browser',
        };
        return $br . ' di ' . $os;
    }

    /** @return list<array> perangkat yang masih berlaku */
    public static function daftarPerangkat(int $uid): array
    {
        try {
            $u = Db::first('SELECT * FROM users WHERE id = ?', [$uid]);
            if (!$u) return [];
            return Db::all('SELECT * FROM perangkat_tepercaya WHERE user_id = ? AND dicabut_at IS NULL AND berlaku_sampai > ? AND sig = ? ORDER BY dipakai_at DESC',
                           [$uid, Util::now(), Auth::sig($u)]);
        } catch (Throwable $e) { return []; }
    }

    public static function cabut(int $uid, int $id = 0, string $alasan = ''): int
    {
        try {
            $n = $id > 0
                ? Db::run('UPDATE perangkat_tepercaya SET dicabut_at = ? WHERE user_id = ? AND id = ? AND dicabut_at IS NULL', [Util::now(), $uid, $id])->rowCount()
                : Db::run('UPDATE perangkat_tepercaya SET dicabut_at = ? WHERE user_id = ? AND dicabut_at IS NULL', [Util::now(), $uid])->rowCount();
            if ($n > 0) Audit::log('perangkat_dicabut', 'user', $uid, null, null, $n . ' perangkat' . ($alasan !== '' ? ' — ' . $alasan : ''));
            return $n;
        } catch (Throwable $e) { return 0; }
    }

    // ------------------------------------------------------------------ kode cadangan Owner

    /** Buat 10 kode cadangan baru (kode lama hangus). @return list<string> kode polos — hanya ditampilkan SEKALI */
    public static function buatCadangan(int $uid): array
    {
        $huruf = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $kode = []; $hash = [];
        for ($i = 0; $i < 10; $i++) {
            $k = '';
            for ($j = 0; $j < 8; $j++) $k .= $huruf[random_int(0, strlen($huruf) - 1)];
            $kode[] = substr($k, 0, 4) . '-' . substr($k, 4);
            $hash[] = hash('sha256', $k);
        }
        Settings::set('otp_cadangan_' . $uid, json_encode($hash));
        Audit::log('otp_cadangan_dibuat', 'user', $uid, null, null, '10 kode cadangan baru');
        return $kode;
    }

    public static function sisaCadangan(int $uid): int
    {
        $h = json_decode(Settings::get('otp_cadangan_' . $uid, '[]'), true);
        return is_array($h) ? count($h) : 0;
    }

    private static function pakaiCadangan(int $uid, string $kode): bool
    {
        $h = json_decode(Settings::get('otp_cadangan_' . $uid, '[]'), true);
        if (!is_array($h) || !$h) return false;
        $x = hash('sha256', $kode);
        foreach ($h as $i => $v) {
            if (is_string($v) && hash_equals($v, $x)) {
                unset($h[$i]);
                Settings::set('otp_cadangan_' . $uid, json_encode(array_values($h)));
                Audit::log('otp_cadangan_dipakai', 'user', $uid, null, null, 'Sisa ' . count($h) . ' kode cadangan');
                return true;
            }
        }
        return false;
    }

    public static function samarkan(string $email): string
    {
        if (!str_contains($email, '@')) return $email;
        [$a, $d] = explode('@', $email, 2);
        return mb_substr($a, 0, 2) . str_repeat('•', max(2, min(6, mb_strlen($a) - 2))) . '@' . $d;
    }
}
