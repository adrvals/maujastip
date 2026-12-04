<?php
/** Util - fungsi bantu umum: format rupiah, normalisasi nama/telepon, tanggal, CSRF, flash. */
class Util
{
    public const TZ = 'Asia/Jakarta';

    public static function now(): string { return (new DateTime('now', new DateTimeZone(self::TZ)))->format('Y-m-d H:i:s'); }
    public static function today(): string { return (new DateTime('now', new DateTimeZone(self::TZ)))->format('Y-m-d'); }
    public static function ts(): int { return time(); }

    /* ---------- angka & uang ---------- */
    public static function idr($v): float { return round((float)$v, 0); }
    public static function money($v): float { return round((float)$v, 2); }

    public static function rp($v, bool $withPrefix = true): string
    {
        $v = (float)$v;
        $neg = $v < 0;
        $s = number_format(abs(round($v)), 0, ',', '.');
        return ($neg ? '-' : '') . ($withPrefix ? 'Rp ' : '') . $s;
    }

    public static function num($v, int $dec = 2): string
    {
        $v = (float)$v;
        if ($dec === 0) return number_format($v, 0, ',', '.');
        $s = number_format($v, $dec, ',', '.');
        return rtrim(rtrim($s, '0'), ',');
    }

    /** Parse angka dari input manusia: "1.039.000", "1039000", "12,5", "Rp 28.000" */
    public static function parseNum($s): float
    {
        if (is_int($s) || is_float($s)) return (float)$s;
        $s = trim((string)$s);
        // "14.000" di Indonesia berarti empat belas ribu, bukan 14,0 -> jangan pakai jalur is_numeric
        if (is_numeric($s) && !preg_match('/[.,]\d{3}$/', $s)) return (float)$s;
        if ($s === '') return 0.0;
        $s = preg_replace('/[^0-9,.\-]/', '', $s);
        if ($s === '' || $s === '-') return 0.0;
        $lastDot = strrpos($s, '.');
        $lastCom = strrpos($s, ',');
        if ($lastDot !== false && $lastCom !== false) {
            if ($lastCom > $lastDot) { $s = str_replace('.', '', $s); $s = str_replace(',', '.', $s); }
            else { $s = str_replace(',', '', $s); }
        } elseif ($lastCom !== false) {
            $dec = strlen($s) - $lastCom - 1;
            $s = ($dec === 3 && substr_count($s, ',') >= 1 && strlen($s) > 4 && !preg_match('/,\d{1,2}$/', $s))
                ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        } elseif ($lastDot !== false) {
            $dec = strlen($s) - $lastDot - 1;
            if ($dec === 3) $s = str_replace('.', '', $s);
        }
        return (float)$s;
    }

    /**
     * Baca nominal rupiah yang ditulis gaya live/WhatsApp.
     * "140k", "140rb", "140 ribu" = 140.000 · "1,5jt", "1.5 juta" = 1.500.000 · selain itu sama dengan parseNum().
     * Dulu "140k" terbaca 140 rupiah (huruf dibuang begitu saja) sehingga tagihan jadi salah diam-diam.
     */
    public static function parseHarga($s): float
    {
        if (is_int($s) || is_float($s)) return (float)$s;
        $t = mb_strtolower(trim((string)$s));
        if (preg_match('/^(?:rp\.?\s*)?(\d+(?:[.,]\d+)?)\s*(k|rb|ribu|jt|juta)\.?$/u', $t, $m)) {
            $angka = (float)str_replace(',', '.', $m[1]);
            // "1.500k" = 1500 ribu (titik pemisah ribuan), bukan 1,5 ribu
            if (preg_match('/^\d{1,3}[.,]\d{3}$/', $m[1])) $angka = (float)str_replace(['.', ','], '', $m[1]);
            $kali = in_array($m[2], ['jt', 'juta'], true) ? 1000000 : 1000;
            return round($angka * $kali, 0);
        }
        return self::parseNum($s);
    }

    /** Apakah satu kata berbentuk nominal ("25000", "25.000", "140k", "1,5jt"). */
    public static function isNominal(string $tok): bool
    {
        return (bool)preg_match('/^[\d][\d.,]*$/', $tok)
            || (bool)preg_match('/^\d+(?:[.,]\d+)?(k|rb|ribu|jt|juta)\.?$/iu', $tok);
    }

    /* ---------- nama ---------- */
    /** Normalisasi nama customer: huruf besar, tanpa tanda baca, spasi tunggal. */
    public static function normName(?string $s): string
    {
        $asli = (string)$s;
        $s = self::normNameAscii($asli);
        if ($s !== '') return $s;
        // nama tanpa huruf latin sama sekali (mis. 大阪, 김민지, atau emoji saja): tetap dibedakan,
        // jangan sampai semua jadi kosong lalu dianggap "sama" / tidak terdeteksi
        $u = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $asli)), 'UTF-8');
        $u2 = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $u)));
        return mb_substr($u2 !== '' ? $u2 : $u, 0, 190);
    }

    private static function normNameAscii(string $s): string
    {
        $s = str_replace(['’', '‘', '`', '´'], "'", $s);
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($t !== false && $t !== '') $s = $t;
        }
        $s = mb_strtoupper($s, 'UTF-8');
        $s = preg_replace('/[^A-Z0-9 ]+/u', ' ', $s);
        $s = preg_replace('/\s+/', ' ', $s);
        return trim($s);
    }

    /** Kunci ketat (tanpa spasi) untuk deteksi identik "AMIGOS GIRL" vs "AMIGOSGIRL" */
    public static function nameKey(?string $s): string { return str_replace(' ', '', self::normName($s)); }

    public static function similarPct(string $a, string $b): float
    {
        return self::similarPctNorm(self::normName($a), self::normName($b));
    }

    /** Sama dengan similarPct, tetapi kedua nama SUDAH dinormalisasi (lebih cepat untuk perbandingan massal). */
    public static function similarPctNorm(string $a, string $b): float
    {
        if ($a === '' || $b === '') return 0;
        if ($a === $b) return 100;
        $lev = levenshtein(substr($a, 0, 200), substr($b, 0, 200));
        $max = max(strlen($a), strlen($b));
        $l = $max ? (1 - $lev / $max) * 100 : 0;
        similar_text($a, $b, $p);
        return round(max($l, $p), 1);
    }

    /* ---------- telepon ---------- */
    public static function normPhone(?string $s): string
    {
        $d = preg_replace('/[^0-9+]/', '', (string)$s);
        if ($d === '') return '';
        $d = ltrim($d, '+');
        if (str_starts_with($d, '0')) $d = '62' . substr($d, 1);
        elseif (str_starts_with($d, '8')) $d = '62' . $d;
        elseif (str_starts_with($d, '620')) $d = '62' . substr($d, 3);
        return $d;
    }

    public static function phoneValid(?string $s): bool
    {
        $p = self::normPhone($s);
        return (bool)preg_match('/^62[0-9]{8,14}$/', $p);
    }

    public static function phonePretty(?string $s): string
    {
        $p = self::normPhone($s);
        if ($p === '') return '';
        return '+' . $p;
    }

    /** Persen belanja dari jumlah keping: 100 dari 1.000 = 10. Selalu 1–99 selama belum selesai semua, 100 hanya bila lengkap. */
    public static function persenBelanja(int $sudah, int $total): int
    {
        if ($total <= 0) return 0;
        if ($sudah >= $total) return 100;
        if ($sudah <= 0) return 0;
        return max(1, min(99, (int)round($sudah / $total * 100)));
    }

    public static function waLink(?string $phone, string $text = ''): string
    {
        $p = self::normPhone($phone);
        return 'https://wa.me/' . $p . ($text !== '' ? '?text=' . rawurlencode($text) : '');
    }

    /**
     * Atribut untuk tombol WhatsApp admin: membuat jendela "Susun pesan" (app.js) terbuka lebih dulu, supaya isi pesan
     * bisa diubah sebelum dikirim. Tanpa JavaScript, tautan wa.me biasa tetap berfungsi.
     */
    public static function waAttr(string $teks, string $nama = ''): string
    {
        return ' data-wa-teks="' . htmlspecialchars($teks, ENT_QUOTES, 'UTF-8') . '" data-wa-nama="' . htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') . '"';
    }

    /* ---------- tanggal ---------- */
    public static function fmtDate(?string $d, bool $long = false): string
    {
        if (!$d) return '-';
        try { $dt = new DateTime($d); } catch (Throwable $e) { return (string)$d; }
        $bulan = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        $bulanL = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        $m = (int)$dt->format('n');
        return $dt->format('j') . ' ' . ($long ? $bulanL[$m] : $bulan[$m]) . ' ' . $dt->format('Y');
    }

    /** "2026-09" → "September 2026" */
    public static function bulanNama(string $ym): string
    {
        $bulanL = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) return $ym;
        return ($bulanL[(int)$m[2]] ?? $m[2]) . ' ' . $m[1];
    }

    public static function fmtDateTime(?string $d): string
    {
        if (!$d) return '-';
        try { $dt = new DateTime($d); } catch (Throwable $e) { return (string)$d; }
        return self::fmtDate($d) . ' ' . $dt->format('H:i');
    }

    public static function addDays(string $date, int $n): string
    {
        $dt = new DateTime($date); $dt->modify(($n >= 0 ? '+' : '') . $n . ' days');
        return $dt->format('Y-m-d');
    }

    public static function diffDays(string $a, string $b): int
    {
        return (int)((new DateTime($a))->diff(new DateTime($b))->format('%r%a'));
    }

    /* ---------- web ---------- */
    public static function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    public static function url(string $route = '', array $params = []): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        $q = [];
        if ($route !== '') $q['r'] = $route;
        foreach ($params as $k => $v) if ($v !== null && $v !== '') $q[$k] = $v;
        return $base . '/index.php' . ($q ? '?' . http_build_query($q) : '');
    }

    public static function asset(string $p): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        return $base . '/' . ltrim($p, '/');
    }

    /** Penanda versi aset (mtime file) supaya browser memuat CSS/JS terbaru setelah update tanpa hard refresh. */
    public static function mt(string $p): string
    {
        $f = (defined('PUBLIC_PATH') ? PUBLIC_PATH : dirname(__DIR__, 2) . '/public') . '/' . ltrim($p, '/');
        return (string)(is_file($f) ? filemtime($f) : 0);
    }

    public static function redirect(string $url): void
    {
        // v30: aksi yang sedang dijalankan dari Persetujuan tidak berpindah halaman — kembali ke halaman Persetujuan
        if (class_exists('Persetujuan', false) && Persetujuan::$replay !== null) throw new PersetujuanSelesai('redirect', $url);
        $url = str_replace(["\r", "\n", "\0"], '', $url);
        if (!headers_sent()) header('Location: ' . $url, true, 302);
        echo '<meta http-equiv="refresh" content="0;url=' . self::e($url) . '">';
        exit;
    }

    public static function back(string $fallback = ''): void
    {
        $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
        // hanya kembali ke halaman di situs ini sendiri (cegah open redirect lewat header Referer)
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        $p = $ref !== '' ? parse_url($ref) : false;
        $aman = $p && isset($p['host']) && $host !== '' && strcasecmp($p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''), $host) === 0
                && in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true);
        self::redirect($aman ? $ref : ($fallback !== '' ? $fallback : self::url('dashboard')));
    }

    public static function csrf(): string
    {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
        return $_SESSION['csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e(self::csrf()) . '">';
    }

    public static function checkCsrf(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return;
        $t = (string)($_POST['_csrf'] ?? '');
        $s = (string)($_SESSION['csrf'] ?? '');
        // v1.7.8 (audit): token kosong di kedua sisi dulu dianggap cocok → sekarang ditolak
        if ($s === '' || $t === '' || !hash_equals($s, $t)) {
            http_response_code(419);
            exit('Sesi kedaluwarsa atau token tidak valid. Muat ulang halaman dan coba lagi.');
        }
    }

    public static function flash(string $type, string $msg): void
    {
        // v30: "selesai" dari aksi persetujuan yang tertangkap blok catch aksi itu sendiri — bukan error sungguhan
        if (class_exists('PersetujuanSelesai', false) && str_contains($msg, PersetujuanSelesai::PENANDA)) return;
        $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
    }

    public static function takeFlash(): array
    {
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }

    public static function post(string $k, $def = null) { return $_POST[$k] ?? $def; }
    public static function get(string $k, $def = null) { return $_GET[$k] ?? $def; }
    public static function isPost(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }

    public static function uid(string $prefix = ''): string
    {
        return $prefix . bin2hex(random_bytes(8)) . dechex(self::ts());
    }

    public static function json($data, int $code = 200): void
    {
        if (class_exists('Persetujuan', false) && Persetujuan::$replay !== null) {
            if (Persetujuan::$jsonPertama === null) Persetujuan::$jsonPertama = $data;
            throw new PersetujuanSelesai('json', $data);
        }
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function slug(string $s): string
    {
        $s = self::normName($s);
        $s = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $s));
        return trim($s, '-');
    }

    public static function pin(int $len = 6): string
    {
        $s = '';
        for ($i = 0; $i < $len; $i++) $s .= random_int(0, 9);
        return $s;
    }

    public static function statusBadge(string $status): string
    {
        $map = [
            'draft' => 'abu', 'menunggu_validasi' => 'kuning', 'siap_kirim' => 'biru', 'terkirim' => 'ungu',
            'belum_bayar' => 'merah', 'dp' => 'kuning', 'sebagian' => 'kuning', 'lunas' => 'hijau',
            'revisi' => 'oranye', 'batal' => 'abu', 'lebih_bayar' => 'toska',
            'belum_dicek' => 'abu', 'ada' => 'hijau', 'kurang' => 'kuning', 'kosong' => 'merah',
            'unmatched' => 'kuning', 'matched' => 'hijau', 'ignored' => 'abu', 'expense' => 'biru', 'bukan_expense' => 'toska',
        ];
        return $map[$status] ?? 'abu';
    }

    public static function statusLabel(string $status): string
    {
        $map = [
            'draft' => 'Draft', 'menunggu_validasi' => 'Menunggu Validasi', 'siap_kirim' => 'Siap Dikirim',
            'terkirim' => 'Terkirim', 'belum_bayar' => 'Belum Dibayar', 'dp' => 'DP',
            'sebagian' => 'Terbayar Sebagian', 'lunas' => 'Lunas', 'revisi' => 'Direvisi', 'batal' => 'Dibatalkan',
            'lebih_bayar' => 'Kelebihan Pembayaran', 'belum_dicek' => 'Belum Dicek', 'ada' => 'Ada',
            'kurang' => 'Kurang', 'kosong' => 'Kosong/Tidak Ada', 'unmatched' => 'Belum Dicocokkan',
            'matched' => 'Sudah Dicocokkan', 'ignored' => 'Diabaikan', 'expense' => 'Cocok ke Pengeluaran', 'bukan_expense' => 'Bukan Pengeluaran',
            'menunggu_keputusan' => 'Menunggu Keputusan',
        ];
        return $map[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? 'cli'; }

    /** v29: permintaan ini lewat HTTPS? (juga di belakang proxy/CDN yang mengirim X-Forwarded-Proto) */
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    }

    /**
     * v29: alamat HTTPS untuk permintaan ini. Host diambil dari base_url di config (bukan header Host yang bisa dipalsukan);
     * header Host hanya dipakai bila sama dengan host base_url atau versi www-nya.
     */
    /**
     * v29: alamat asal situs (https://domain) untuk tautan di email & pengalihan HTTPS. Diambil dari base_url di config,
     * atau dari Pengaturan › Umum › Domain — BUKAN dari header Host permintaan (bisa dipalsukan).
     */
    public static function situsAsal(): string
    {
        $b = trim(defined('BASE_HOST') ? (string)BASE_HOST : '');
        if (preg_match('~^(https?://[A-Za-z0-9.-]+(?::\d+)?)~i', $b, $m)) return $m[1];
        $d = trim(Settings::get('domain', ''));
        if ($d === '') return '';
        if (!preg_match('~^https?://~i', $d)) $d = 'https://' . $d;
        return preg_match('~^(https?://[A-Za-z0-9.-]+(?::\d+)?)~i', $d, $m) ? $m[1] : '';
    }

    public static function httpsUrl(): string
    {
        $base = (string)(parse_url(self::situsAsal(), PHP_URL_HOST) ?: '');
        $host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        if ($base !== '' && $host !== strtolower($base) && $host !== 'www.' . strtolower($base) && 'www.' . $host !== strtolower($base)) $host = $base;
        if ($host === '' || !preg_match('/^[a-z0-9.-]+$/i', $host)) return '';
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        if ($uri === '' || $uri[0] !== '/') $uri = '/';
        return 'https://' . $host . $uri;
    }

    /** Parse satu baris CSV (escape kosong = perilaku CSV standar, aman di PHP 8.4+). */
    public static function csvLine(string $line, string $sep = ','): array
    {
        return str_getcsv($line, $sep, '"', '');
    }

    public static function ensureDir(string $dir): void
    {
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
    }

    public static function maskPhone(?string $p): string
    {
        $p = self::normPhone($p);
        if (strlen($p) < 6) return '••••';
        return substr($p, 0, 4) . str_repeat('•', max(0, strlen($p) - 8)) . substr($p, -4);
    }

    /**
     * Masking untuk halaman verifikasi portal.
     *
     * maskPhone() di atas sengaja menampilkan 4 digit terakhir supaya admin mudah mengenali
     * nomor — tetapi 4 digit itu justru dipakai sebagai KODE MASUK portal. Kalau ditampilkan
     * di halaman verifikasi, siapa pun yang tahu nama customer bisa langsung masuk.
     *
     * Versi ini:
     *  - ekor nomor (4 digit terakhir) SELALU tertutup;
     *  - dua digit pertama tetap terlihat supaya customer yakin nomornya benar;
     *  - digit yang terbuka di tengah dipilih acak — bukan selalu bagian yang sama —
     *    namun tetap konsisten untuk customer yang sama (memakai $benih), sehingga
     *    tidak berubah-ubah setiap halaman dimuat dan tidak bisa dikuliti dengan
     *    memuat ulang halaman berkali-kali.
     */
    public static function maskPhoneAcak(?string $p, string $benih = ''): string
    {
        $p = self::normPhone($p);
        $n = strlen($p);
        if ($n < 6) return str_repeat('•', 8);

        $tetap  = 2;                                  // dua digit pertama selalu tampak
        $ekor   = 4;                                  // empat digit terakhir tidak pernah tampak
        $tengah = max(0, $n - $tetap - $ekor);
        $buka   = (int)floor($tengah / 3);             // sekitar sepertiga bagian tengah yang dibuka

        $urut = range(0, max(0, $tengah - 1));
        // pengacakan deterministik: hasilnya sama untuk customer yang sama, beda antar customer
        $kunci = md5($benih . '|' . $p);
        usort($urut, function ($a, $b) use ($kunci) {
            return strcmp(md5($kunci . ':' . $a), md5($kunci . ':' . $b));
        });
        $terbuka = array_flip(array_slice($urut, 0, $buka));

        $out = substr($p, 0, $tetap);
        for ($i = 0; $i < $tengah; $i++) $out .= isset($terbuka[$i]) ? $p[$tetap + $i] : '•';
        $out .= str_repeat('•', min($ekor, $n - $tetap - $tengah));
        return $out;
    }

    public static function maskName(string $n): string
    {
        $parts = preg_split('/\s+/', trim($n));
        $out = [];
        foreach ($parts as $p) {
            $len = mb_strlen($p);
            $out[] = $len <= 2 ? $p : mb_substr($p, 0, 2) . str_repeat('•', min(6, $len - 2));
        }
        return implode(' ', $out);
    }

    /** v1.7.8 (audit): isi sel CSV yang diawali = + - @ dibuat aman supaya tidak dijalankan sebagai rumus di Excel (nama customer bisa diisi siapa saja). */
    public static function csvAman($v)
    {
        if (!is_string($v) || $v === '') return $v;
        return in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;
    }
    /** Escape teks pencarian untuk LIKE ... ESCAPE '|' (tanda % dan _ yang diketik pengguna dianggap huruf biasa). */
    public static function likeEsc(string $s): string
    {
        return str_replace(['|', '%', '_'], ['||', '|%', '|_'], $s);
    }

    /**
     * Tautan halaman: « Pertama · ‹ Sebelumnya · jendela ±4 · Berikutnya › · Terakhir » · "hal. X dari N".
     * $route = rute tanpa ?r=, $params = filter lain, $extra = teks tambahan di ujung (mis. total).
     */
    /** Filter yang bawaannya bukan "Semua": pilihan Semua (kosong) harus tetap ada di URL agar tidak kembali ke bawaan. */
    public static function filterUrl(array $f, array $kunci): array
    {
        foreach ($kunci as $k) if (($f[$k] ?? null) === '') $f[$k] = 'semua';
        return $f;
    }

    public static function pagerLinks(string $route, array $params, int $page, int $pages, string $extra = ''): string
    {
        $pages = max(1, $pages); $page = min(max(1, $page), $pages);
        $a = function (int $i, string $teks, string $kls = '') use ($route, $params) {
            return '<a ' . ($kls !== '' ? 'class="' . $kls . '" ' : '') . 'href="' . self::e(self::url($route, array_merge($params, ['page' => $i]))) . '">' . $teks . '</a>';
        };
        $h = '';
        if ($page > 1) { $h .= $a(1, '« Pertama') . $a($page - 1, '‹ Sebelumnya'); }
        for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++) {
            $h .= $i === $page ? '<span class="now">' . $i . '</span>' : $a($i, (string)$i);
        }
        if ($page < $pages) { $h .= $a($page + 1, 'Berikutnya ›') . $a($pages, 'Terakhir (' . $pages . ') »'); }
        return $h . '<span class="muted">Hal. ' . $page . ' dari ' . $pages . ($extra !== '' ? ' · ' . $extra : '') . '</span>';
    }

    /** v1.9.3: tanggal Y-m-d yang benar-benar ada di kalender; selain itu (atau kosong) = hari ini. Mengenali juga d/m/Y. */
    public static function tanggalValid($v): string
    {
        $t = trim((string)$v);
        if (preg_match('~^(\d{4})-(\d{2})-(\d{2})~', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return $m[1] . '-' . $m[2] . '-' . $m[3];
        if (preg_match('~^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$~', $t, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        return self::today();
    }

    public static function csvBaris(array $r): array { return array_map([self::class, 'csvAman'], $r); }
}
