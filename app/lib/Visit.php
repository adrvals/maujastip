<?php
/**
 * Visit — statistik pengunjung yang ramah privasi (v1.7.0).
 *
 *  - Tanpa cookie dan TANPA menyimpan IP / user-agent. Yang disimpan hanya penanda acak berbasis hash
 *    (HMAC dari IP + perangkat + TANGGAL, dengan kunci rahasia aplikasi) → penanda berganti tiap hari,
 *    jadi pengunjung tidak bisa dilacak lintas hari dan penanda tidak bisa dibalik menjadi IP.
 *  - Bot / crawler / pratinjau tautan / admin yang sedang login tidak dihitung.
 *  - Catatan lebih tua dari 6 bulan dihapus otomatis.
 *  - "Pengunjung" = penanda unik per HARI (jumlah beberapa hari = jumlah kunjungan harian unik).
 */
class Visit
{
    public const RETENSI_HARI = 183;
    public const MAKS_BARIS_HARI = 20000;
    public const HALAMAN = ['beranda' => 'Halaman depan', 'masuk' => 'Masuk (PIN)', 'invoice' => 'Invoice & akun customer', 'readystock' => 'Ready Stock', 'poin' => 'Tukar Poin', 'daftar' => 'Daftar customer baru'];
    public const SUMBER = ['langsung' => 'Langsung / tidak diketahui', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'whatsapp' => 'WhatsApp', 'facebook' => 'Facebook',
                           'google' => 'Google', 'youtube' => 'YouTube', 'x' => 'X / Twitter', 'lainnya' => 'Lainnya'];

    private const BOT = '/(?<!cu)bot|crawl|spider|slurp|facebookexternalhit|facebot|whatsapp\/|telegrambot|preview|headless|lighthouse|pingdom|uptime|monitor|curl|wget|python|go-http|libwww|httpclient|java\/|scrapy|axios|node-fetch|gtmetrix|semrush|ahrefs|bingpreview|petalbot|dataprovider|\bhttp[a-z]*\//i';

    public static function bot(string $ua): bool
    {
        $ua = trim($ua);
        return $ua === '' || strlen($ua) < 12 || (bool)preg_match(self::BOT, $ua);
    }

    public static function sumber(): string
    {
        $u = $_GET['utm_source'] ?? $_GET['src'] ?? '';
        $s = is_string($u) ? strtolower(trim($u)) : '';
        if ($s === '') {
            $h = strtolower((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
            $sendiri = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
            $s = ($h !== '' && $h !== $sendiri && !str_ends_with($h, '.' . $sendiri)) ? $h : '';
        }
        if ($s === '') return 'langsung';
        // nama panjang dicocokkan sebagai potongan kata; domain pendek (wa.me, t.co, fb.com) hanya bila cocok persis agar "best.com" tidak jadi X
        foreach ([['instagram', 'instagram'], ['tiktok', 'tiktok'], ['whatsapp', 'whatsapp'], ['facebook', 'facebook'], ['google', 'google'], ['youtube', 'youtube'], ['twitter', 'x']] as [$kata, $nama]) {
            if (str_contains($s, $kata)) return $nama;
        }
        foreach ([['/(^|\.)wa\.me$/', 'whatsapp'], ['/(^|\.)fb\.(com|me|watch)$/', 'facebook'], ['/(^|\.)youtu\.be$/', 'youtube'], ['/(^|\.)t\.co$/', 'x'], ['/^(wa|fb|ig|yt|x)$/', null]] as [$re, $nama]) {
            if (preg_match($re, $s)) return $nama ?? ['wa' => 'whatsapp', 'fb' => 'facebook', 'ig' => 'instagram', 'yt' => 'youtube', 'x' => 'x'][$s];
        }
        return 'lainnya';
    }

    /** Catat satu kunjungan halaman. Tidak pernah melempar galat ke pengguna. */
    public static function catat(string $halaman): void
    {
        try {
            if (PHP_SAPI === 'cli' || !isset(self::HALAMAN[$halaman])) return;
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
            if (!Settings::bool('statistik_aktif', true) || Auth::check()) return;
            $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
            if (self::bot($ua)) return;
            if (stripos((string)($_SERVER['HTTP_PURPOSE'] ?? '') . ' ' . (string)($_SERVER['HTTP_SEC_PURPOSE'] ?? ''), 'prefetch') !== false) return;   // pramuat browser
            self::simpan($halaman, Util::ip(), $ua, self::sumber(), Util::today());
            self::bersihkan();
        } catch (Throwable $e) { /* statistik tidak boleh mengganggu halaman */ }
    }

    /**
     * Garam acak yang berlaku untuk SATU hari saja. Begitu hari berganti, garam kemarin ditimpa dan hilang — jadi penanda
     * hari-hari lalu tidak bisa dihubungkan kembali ke IP/perangkat siapa pun, bahkan oleh yang memegang cadangan database.
     */
    private static function garam(string $hari): string
    {
        $g = Settings::get('visit_garam', '');
        if (strpos($g, $hari . ':') === 0) return $g;
        $g = $hari . ':' . bin2hex(random_bytes(16));
        Settings::set('visit_garam', $g);
        return $g;
    }

    /** Menyimpan satu hitungan (dipisah dari catat() supaya bisa diuji). Penanda = HMAC(ip|perangkat|tanggal). */
    public static function simpan(string $halaman, string $ip, string $ua, string $sumber, string $hari): void
    {
        $kunci = substr(hash_hmac('sha256', $ip . '|' . $ua, self::garam($hari)), 0, 32);
        $n = Db::run('UPDATE visit_hits SET hits = hits + 1 WHERE day = ? AND vkey = ? AND page = ?', [$hari, $kunci, $halaman])->rowCount();
        if ($n > 0) return;
        // pengaman banjir: jumlah baris per hari dibatasi (mis. bot yang mengganti User-Agent tiap permintaan)
        if ((int)Db::val('SELECT COUNT(*) FROM visit_hits WHERE day = ?', [$hari], 0) >= self::MAKS_BARIS_HARI) return;
        try {
            Db::insert('visit_hits', ['day' => $hari, 'vkey' => $kunci, 'page' => $halaman, 'ref' => isset(self::SUMBER[$sumber]) ? $sumber : 'lainnya',
                'device' => preg_match('/Mobi|Android|iPhone|iPad/i', $ua) ? 'hp' : 'desktop', 'hits' => 1, 'first_at' => Util::now()]);
        } catch (Throwable $e) {   // dua permintaan bersamaan: yang kedua cukup menambah hitungan
            Db::run('UPDATE visit_hits SET hits = hits + 1 WHERE day = ? AND vkey = ? AND page = ?', [$hari, $kunci, $halaman]);
        }
    }

    /** Hapus catatan lebih dari 6 bulan — dijalankan paling banyak sekali sehari. */
    public static function bersihkan(bool $paksa = false): int
    {
        $hari = Util::today();
        if (!$paksa && Settings::get('visit_bersih', '') === $hari) return 0;
        Settings::set('visit_bersih', $hari);
        return Db::run('DELETE FROM visit_hits WHERE day < ?', [date('Y-m-d', strtotime($hari . ' -' . self::RETENSI_HARI . ' days'))])->rowCount();
    }

    /** Ringkasan untuk halaman admin. */
    public static function ringkas(int $hari): array
    {
        $hari = max(1, min(self::RETENSI_HARI, $hari));
        $dari = date('Y-m-d', strtotime(Util::today() . ' -' . ($hari - 1) . ' days'));
        $per = [];
        foreach (Db::all('SELECT day, COUNT(DISTINCT vkey) AS orang, SUM(hits) AS tayang FROM visit_hits WHERE day >= ? GROUP BY day', [$dari]) as $r) {
            $per[(string)$r['day']] = ['orang' => (int)$r['orang'], 'tayang' => (int)$r['tayang']];
        }
        $seri = []; $jumOrang = 0; $jumTayang = 0;
        for ($i = $hari - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime(Util::today() . ' -' . $i . ' days'));
            $x = $per[$d] ?? ['orang' => 0, 'tayang' => 0];
            $seri[] = ['hari' => $d] + $x; $jumOrang += $x['orang']; $jumTayang += $x['tayang'];
        }
        $pertama = 'SELECT MIN(id) FROM visit_hits WHERE day >= ? GROUP BY day, vkey';
        $sumber = Db::all("SELECT ref AS k, COUNT(*) AS n FROM visit_hits WHERE id IN ($pertama) GROUP BY ref ORDER BY n DESC", [$dari]);
        $perangkat = Db::all("SELECT device AS k, COUNT(*) AS n FROM visit_hits WHERE id IN ($pertama) GROUP BY device ORDER BY n DESC", [$dari]);
        $halaman = Db::all('SELECT page AS k, COUNT(*) AS orang, SUM(hits) AS tayang FROM visit_hits WHERE day >= ? GROUP BY page ORDER BY tayang DESC', [$dari]);
        $puncak = 0; foreach ($seri as $s) $puncak = max($puncak, $s['orang']);
        return [
            'hari' => $hari, 'dari' => $dari, 'seri' => $seri, 'puncak' => $puncak,
            'orang' => $jumOrang, 'tayang' => $jumTayang,
            'hari_ini' => $per[Util::today()] ?? ['orang' => 0, 'tayang' => 0],
            'sumber' => $sumber, 'perangkat' => $perangkat, 'halaman' => $halaman,
            'customer_aktif' => (int)Db::val('SELECT COUNT(*) FROM customers WHERE last_login_at >= ?', [$dari . ' 00:00:00'], 0),
            'mulai_tercatat' => (string)Db::val('SELECT MIN(day) FROM visit_hits', [], ''),
        ];
    }
}
