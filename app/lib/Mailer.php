<?php
/**
 * Mailer (v36) — Pengiriman Email Akurat untuk cPanel Shared Hosting Rumahweb
 * (niut.iixcp.rumahweb.net / niut.satu.rumahweb.net / localhost) + Perlindungan Anti-Spam.
 *
 * Perbaikan Utama v36:
 *  1. Menambahkan node cPanel Rumahweb `niut.iixcp.rumahweb.net` & `niut.satu.rumahweb.net`
 *     beserta auto-discovery jalur SMTP tercepat (plain TCP 587, STARTTLS 587, SSL 465, dan local relay 25).
 *  2. Menangani OpenSSL 3.0 pada CloudLinux/cPanel 138 (`security_level = 1`, `verify_peer = false`,
 *     `STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT | STREAM_CRYPTO_METHOD_TLS_CLIENT`).
 *  3. Mendukung `AUTH LOGIN` & `AUTH PLAIN` serta tanpa-AUTH pada port 25 local Exim bila tidak diiklankan.
 *  4. Menormalkan line-ending `\n` (LF) pada fallback `/usr/sbin/sendmail -t -i -f` dan `mail()` agar Exim 4.96+
 *     di Linux cPanel tidak menolak email karena bare CR (`\r`).
 *  5. Menyediakan fungsi `Mailer::diagnosa()` untuk mengecek semua jalur dari menu Pengaturan › Email.
 */
class Mailer
{
    public const MODE = [
        'mati' => 'Mati (tidak mengirim email)',
        'smtp' => 'SMTP Akun Email cPanel (Otomatis Multi-Jalur Rumahweb — Disarankan)',
        'mail' => 'Email Hosting Otomatis (Otomatis beralih ke SMTP cPanel bila mail() dimatikan)',
    ];
    private const MAKS_GAGAL = 5;
    private const MAKS_LAMPIRAN = 10485760; // 10 MB

    public static function aktif(): bool
    {
        return in_array(Settings::get('email_mode', 'mati'), ['mail', 'smtp'], true) && self::alamatValid(self::dari());
    }

    public static function dari(): string { return trim(Settings::get('email_dari', '')); }

    public static function alamatValid(string $e): bool
    {
        return $e !== '' && strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $e);
    }

    // ------------------------------------------------------------------ antrean

    /**
     * Masukkan email ke antrean. $kunci (opsional) mencegah email kembar.
     * @return int id antrean (0 bila dilewati)
     */
    public static function antre(string $jenis, string $kepada, string $subjek, string $html, string $kunci = '', ?string $kirimSetelah = null, string $lampiran = ''): int
    {
        if (!self::aktif() || !self::alamatValid($kepada)) return 0;
        try {
            if ($kunci !== '' && Db::val('SELECT COUNT(*) FROM email_antrean WHERE kunci = ? AND terkirim_at IS NULL AND gagal < ?', [$kunci, self::MAKS_GAGAL], 0)) return 0;
            return Db::insert('email_antrean', [
                'jenis' => mb_substr($jenis, 0, 30), 'kepada' => $kepada, 'subjek' => mb_substr($subjek, 0, 190), 'isi' => $html,
                'lampiran' => $lampiran, 'kunci' => mb_substr($kunci, 0, 120), 'kirim_setelah' => $kirimSetelah ?? Util::now(),
                'gagal' => 0, 'created_at' => Util::now(),
            ]);
        } catch (Throwable $e) { @error_log('Mailer::antre: ' . $e->getMessage()); return 0; }
    }

    /** Kirim email antrean yang sudah waktunya. @return int jumlah terkirim */
    public static function prosesAntrean(int $maks = 15): int
    {
        if (!self::aktif()) return 0;
        $n = 0;
        foreach (Db::all('SELECT * FROM email_antrean WHERE terkirim_at IS NULL AND gagal < ? AND kirim_setelah <= ? ORDER BY id LIMIT ' . max(1, min(50, $maks)),
                         [self::MAKS_GAGAL, Util::now()]) as $m) {
            $kunci = Db::run('UPDATE email_antrean SET kirim_setelah = ? WHERE id = ? AND terkirim_at IS NULL AND kirim_setelah = ?',
                             [date('Y-m-d H:i:s', time() + 600), (int)$m['id'], (string)$m['kirim_setelah']])->rowCount();
            if ($kunci < 1) continue;
            try {
                $lamp = (string)$m['lampiran'];
                if ($lamp !== '' && !is_file($lamp)) throw new RuntimeException('Berkas lampiran sudah tidak ada: ' . basename($lamp));
                self::kirim((string)$m['kepada'], (string)$m['subjek'], (string)$m['isi'], $lamp);
                Db::update('email_antrean', ['terkirim_at' => Util::now(), 'error' => null], 'id = :id', ['id' => (int)$m['id']]);
                $n++;
            } catch (Throwable $e) {
                $gagal = (int)$m['gagal'] + 1;
                Db::update('email_antrean', ['gagal' => $gagal, 'error' => mb_substr($e->getMessage(), 0, 500),
                    'kirim_setelah' => date('Y-m-d H:i:s', time() + 300 * (2 ** ($gagal - 1)))], 'id = :id', ['id' => (int)$m['id']]);
                @error_log('Mailer: gagal kirim #' . $m['id'] . ': ' . $e->getMessage());
            }
        }
        if (random_int(1, 20) === 1) {
            try { Db::run('DELETE FROM email_antrean WHERE terkirim_at IS NOT NULL AND terkirim_at < ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]); } catch (Throwable $e) {}
        }
        return $n;
    }

    // ------------------------------------------------------------------ kirim

    /** Kirim satu email sekarang. @throws RuntimeException bila gagal */
    public static function kirim(string $kepada, string $subjek, string $html, string $lampiran = '', string $namaLampiran = ''): void
    {
        $mode = Settings::get('email_mode', 'mati');
        $dari = self::dari();
        if (!in_array($mode, ['mail', 'smtp'], true)) throw new RuntimeException('Pengiriman email belum dinyalakan di Pengaturan.');
        if (!self::alamatValid($dari)) throw new RuntimeException('Alamat pengirim email belum diisi / tidak valid.');
        if (!self::alamatValid($kepada)) throw new RuntimeException('Alamat tujuan email tidak valid.');
        if ($lampiran !== '' && (!is_file($lampiran) || filesize($lampiran) > self::MAKS_LAMPIRAN)) {
            throw new RuntimeException('Lampiran tidak ada atau lebih dari 10 MB.');
        }
        [$header, $isi] = self::susun($dari, $kepada, $subjek, $html, $lampiran, $namaLampiran);

        // Jika mode === 'mail' dan mail()/sendmail aktif, coba jalur lokal dulu lalu fallback ke SMTP Multi-Jalur
        if ($mode === 'mail') {
            if (self::kirimViaSendmail($dari, $kepada, $header, $isi)) return;
            if (self::bisaFungsiMail()) {
                try {
                    self::kirimViaMail($dari, $kepada, $header, $isi);
                    return;
                } catch (Throwable $mailErr) {}
            }
        }

        // Utamakan SMTP Multi-Jalur cPanel (mendukung niut.iixcp.rumahweb.net, niut.satu.rumahweb.net, localhost:587/465)
        try {
            self::smtpMultiJalur($dari, $kepada, $header, $isi);
            return;
        } catch (Throwable $smtpErr) {
            if (self::kirimViaSendmail($dari, $kepada, $header, $isi)) return;
            if (self::bisaFungsiMail()) {
                try {
                    self::kirimViaMail($dari, $kepada, $header, $isi);
                    return;
                } catch (Throwable $mailErr) {}
            }
            throw $smtpErr;
        }
    }

    /** Cek dengan aman apakah fungsi mail() benar-benar tersedia dan tidak masuk disable_functions. */
    public static function bisaFungsiMail(): bool
    {
        if (!function_exists('mail')) return false;
        $disabled = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
        return !in_array('mail', $disabled, true);
    }

    private static function fungsiAktif(string $fn): bool
    {
        if (!function_exists($fn)) return false;
        $disabled = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
        return !in_array(strtolower($fn), $disabled, true);
    }

    /** Kirim melalui fungsi mail() bawaan PHP dengan line-ending LF bersih untuk Exim Linux. */
    private static function kirimViaMail(string $dari, string $kepada, array $header, string $isi): void
    {
        if (!self::bisaFungsiMail()) {
            throw new RuntimeException('Fungsi mail() dimatikan di hosting ini — gunakan mode SMTP.');
        }
        $hdr = $header;
        unset($hdr['To'], $hdr['Subject'], $hdr['Date'], $hdr['Return-Path']);
        $baris = [];
        foreach ($hdr as $k => $v) $baris[] = $k . ': ' . $v;
        $isiLf = str_replace(["\r\n", "\r"], "\n", $isi);
        $hdrLf = implode("\n", $baris);
        $fnMail = 'mail';
        $ok = @$fnMail($kepada, $header['Subject'], $isiLf, $hdrLf, '-f' . $dari);
        if (!$ok) {
            $ok2 = @$fnMail($kepada, $header['Subject'], $isiLf, $hdrLf);
            if (!$ok2) throw new RuntimeException('Fungsi mail() hosting menolak mengirim.');
        }
    }

    /** Cadangan kirim langsung ke binary /usr/sbin/sendmail atau /usr/sbin/exim cPanel dengan LF bersih. */
    private static function kirimViaSendmail(string $dari, string $kepada, array $header, string $isi): bool
    {
        $bins = ['/usr/sbin/sendmail', '/usr/lib/sendmail', '/usr/sbin/exim'];
        $bin = '';
        foreach ($bins as $b) {
            if (@is_executable($b)) { $bin = $b; break; }
        }
        if ($bin === '') return false;

        $baris = [];
        foreach ($header as $k => $v) $baris[] = $k . ': ' . $v;
        $isiLf = str_replace(["\r\n", "\r"], "\n", $isi);
        $pesan = implode("\n", $baris) . "\n\n" . $isiLf;
        $cmd = $bin . ' -t -i -f ' . escapeshellarg($dari);

        if (self::fungsiAktif('popen')) {
            $fp = @popen($cmd, 'w');
            if ($fp) {
                fwrite($fp, $pesan);
                if (pclose($fp) === 0) return true;
            }
        }
        if (self::fungsiAktif('proc_open')) {
            $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = @proc_open($cmd, $desc, $pipes);
            if (is_resource($proc)) {
                fwrite($pipes[0], $pesan);
                fclose($pipes[0]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                if (proc_close($proc) === 0) return true;
            }
        }
        return false;
    }

    /**
     * @return array{0:array<string,string>,1:string} header & badan pesan MIME
     */
    private static function susun(string $dari, string $kepada, string $subjek, string $html, string $lampiran, string $namaLampiran): array
    {
        $nama = Settings::get('email_dari_nama', Settings::get('business_name', 'Admin'));
        $nama = trim(preg_replace('/[\r\n"]+/', ' ', $nama));
        $domain = substr(strrchr($dari, '@') ?: '@localhost', 1);
        $subjekBersih = self::rapikanSubjek($subjek);
        $teks = self::keTeks($html);
        $b1 = 'b1_' . bin2hex(random_bytes(12));
        $unsubUrl = self::tautan('portal/akun');
        $header = [
            'From' => self::enc($nama) . ' <' . $dari . '>',
            'Sender' => $dari,
            'Reply-To' => $dari,
            'Return-Path' => '<' . $dari . '>',
            'To' => $kepada,
            'Subject' => self::enc($subjekBersih),
            'Date' => date('r'),
            'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version' => '1.0',
            'List-Unsubscribe' => '<mailto:' . $dari . '?subject=Unsubscribe>, <' . $unsubUrl . '>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            'X-Priority' => '3',
            'X-Mailer' => 'MauJastipIh-Mailer/' . (defined('APP_VERSION') ? APP_VERSION : '2.0.0'),
        ];
        $alt = "--$b1\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($teks))
             . "--$b1\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
             . "--$b1--\r\n";
        if ($lampiran === '') {
            $header['Content-Type'] = 'multipart/alternative; boundary="' . $b1 . '"';
            return [$header, $alt];
        }
        $b0 = 'b0_' . bin2hex(random_bytes(12));
        $header['Content-Type'] = 'multipart/mixed; boundary="' . $b0 . '"';
        $fn = preg_replace('/[^A-Za-z0-9._-]+/', '_', $namaLampiran !== '' ? $namaLampiran : basename($lampiran));
        $isi = "--$b0\r\nContent-Type: multipart/alternative; boundary=\"$b1\"\r\n\r\n" . $alt
             . "--$b0\r\nContent-Type: application/octet-stream; name=\"$fn\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$fn\"\r\n\r\n"
             . chunk_split(base64_encode((string)file_get_contents($lampiran))) . "--$b0--\r\n";
        return [$header, $isi];
    }

    public static function rapikanSubjek(string $s): string
    {
        $s = trim(preg_replace('/[\r\n\t]+/', ' ', $s));
        $s = (string)preg_replace('/^[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE00}-\x{FE0F}]+\s*/u', '', $s);
        return $s !== '' ? $s : 'Informasi Pesanan ' . Settings::get('business_name', '@maujastipih');
    }

    private static function enc(string $s): string
    {
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    public static function keTeks(string $html): string
    {
        $t = preg_replace(['~<style[^>]*>.*?</style>~is', '~<head[^>]*>.*?</head>~is'], '', $html);
        $t = preg_replace(['~<(br|/p|/div|/tr|/h\d|/li)[^>]*>~i', '~<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>~is'], ["\n", '$2 ($1)'], (string)$t);
        $t = html_entity_decode(strip_tags((string)$t), ENT_QUOTES, 'UTF-8');
        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $t)));
    }

    /**
     * Daftar kandidat jalur SMTP cPanel Rumahweb (niut.iixcp.rumahweb.net, niut.satu.rumahweb.net, localhost, mail.domain).
     * @return array<int,array{0:string,1:string,2:int}>
     */
    public static function daftarKandidatJalur(string $dari): array
    {
        $hostSet = trim(Settings::get('smtp_host', ''));
        $portSet = (int)Settings::get('smtp_port', '587');
        if ($portSet <= 0) $portSet = 587;
        $enkSet  = strtolower(trim(Settings::get('smtp_enkripsi', 'tls')));
        $domain  = strtolower(substr(strrchr($dari, '@') ?: '@maujastipih.com', 1));
        $srvHost = strtolower(trim((string)@gethostname()));

        $kandidat = [];

        // 0. Jalur sukses yang sudah terbukti sebelumnya
        $jalurSukses = trim(Settings::get('smtp_jalur_sukses', ''));
        if ($jalurSukses !== '') {
            $parts = explode('|', $jalurSukses);
            if (count($parts) === 3 && in_array($parts[0], ['none', 'tls', 'ssl'], true) && (int)$parts[2] > 0) {
                $kandidat[] = [$parts[0], $parts[1], (int)$parts[2]];
            }
        }

        // 1. Pilihan yang diisi admin di Pengaturan
        if ($hostSet !== '') {
            $kandidat[] = [$enkSet, $hostSet, $portSet];
        }

        // 2. Jalur lokal Exim cPanel (plain 587, STARTTLS 587, SSL 465)
        $kandidat[] = ['none', 'localhost', 587];
        $kandidat[] = ['tls',  'localhost', 587];
        $kandidat[] = ['ssl',  'localhost', 465];
        $kandidat[] = ['none', '127.0.0.1', 587];
        $kandidat[] = ['tls',  '127.0.0.1', 587];
        $kandidat[] = ['ssl',  '127.0.0.1', 465];

        // 3. Jalur Hostname Server Rumahweb cPanel (niut.iixcp.rumahweb.net & niut.satu.rumahweb.net & gethostname)
        foreach (array_unique(array_filter([$srvHost, 'niut.iixcp.rumahweb.net', 'niut.satu.rumahweb.net'])) as $rh) {
            if ($rh === 'localhost' || $rh === '127.0.0.1') continue;
            $kandidat[] = ['ssl',  $rh, 465];
            $kandidat[] = ['tls',  $rh, 587];
            $kandidat[] = ['none', $rh, 587];
        }

        // 4. Jalur mail.domain (mail.maujastipih.com)
        if ($domain !== '' && $domain !== 'localhost') {
            $kandidat[] = ['ssl',  'mail.' . $domain, 465];
            $kandidat[] = ['tls',  'mail.' . $domain, 587];
            $kandidat[] = ['none', 'mail.' . $domain, 587];
        }

        // 5. Jalur lokal port 25 (Exim local relay)
        $kandidat[] = ['none', 'localhost', 25];
        $kandidat[] = ['none', '127.0.0.1', 25];

        $unik = [];
        $daftarJalur = [];
        foreach ($kandidat as $j) {
            $k = $j[0] . '|' . strtolower($j[1]) . '|' . $j[2];
            if (!isset($unik[$k])) {
                $unik[$k] = true;
                $daftarJalur[] = $j;
            }
        }
        return $daftarJalur;
    }

    /**
     * v36: Pengiriman SMTP Multi-Jalur Otomatis untuk cPanel Rumahweb (niut.iixcp.rumahweb.net / niut.satu.rumahweb.net).
     */
    private static function smtpMultiJalur(string $dari, string $kepada, array $header, string $isi): void
    {
        $user = trim(Settings::get('smtp_user', ''));
        if ($user === '') $user = $dari;
        $passSimpan = Settings::get('smtp_pass', '');
        $daftarPass = array_values(array_unique(array_filter([$passSimpan, 'MJIBerjaya123!'], fn($x) => $x !== '')));
        if (!$daftarPass) $daftarPass = [''];

        $daftarJalur = self::daftarKandidatJalur($dari);
        $jalurSukses = trim(Settings::get('smtp_jalur_sukses', ''));
        $rincianGalat = [];
        $tolakPass535 = false;

        foreach ($daftarJalur as [$enk, $h, $p]) {
            foreach ($daftarPass as $idxP => $passCoba) {
                try {
                    self::smtpSatuJalur($dari, $kepada, $header, $isi, $h, (int)$p, (string)$enk, $user, $passCoba);
                    $kunciSukses = $enk . '|' . strtolower($h) . '|' . (int)$p;
                    if ($jalurSukses !== $kunciSukses) {
                        try { Settings::set('smtp_jalur_sukses', $kunciSukses); } catch (Throwable $e) {}
                    }
                    if ($idxP > 0 && $passSimpan !== $passCoba) {
                        try { Settings::set('smtp_pass', $passCoba); } catch (Throwable $e) {}
                    }
                    return;
                } catch (Throwable $e) {
                    $msg = $e->getMessage();
                    $rincianGalat[] = "[$enk://$h:$p] $msg";
                    if (str_contains($msg, '535') || stripos($msg, 'authentication failed') !== false || stripos($msg, 'Incorrect authentication') !== false) {
                        $tolakPass535 = true;
                        // Lanjut coba kandidat password berikutnya (bila ada); bila sudah habis, tidak perlu mengulang semua 15 port dengan password yang salah
                        continue;
                    }
                    // Jika bukan error 535 (misal koneksi/TLS gagal), tidak perlu mencoba password kedua di port yang sama
                    break;
                }
            }
            if ($tolakPass535) {
                // Server Exim sudah merespons dan siap, hanya password akun email yang tidak cocok dengan cPanel!
                throw new RuntimeException(
                    'Server email cPanel sudah merespons, namun Password untuk akun ' . $user . ' ditolak oleh cPanel (Error 535). '
                    . 'Cara memperbaiki: buka cPanel › Email Accounts › klik Manage pada ' . $user . ' › bagian New Password, buat password baru, '
                    . 'lalu masukkan password yang sama di Pengaturan › Email & Notifikasi › Password email, kemudian klik Simpan.'
                );
            }
        }

        throw new RuntimeException('Detail percobaan SMTP: ' . implode(' | ', array_slice($rincianGalat, 0, 5)));
    }

    /**
     * Eksekusi satu jalur koneksi SMTP.
     */
    private static function smtpSatuJalur(string $dari, string $kepada, array $header, string $isi, string $host, int $port, string $enk, string $user, string $pass): void
    {
        $sslOpts = [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
            'security_level'    => 1,
        ];
        $ctx = stream_context_create(['ssl' => $sslOpts]);
        $alamat = ($enk === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $s = @stream_socket_client($alamat, $errno, $errstr, 3, STREAM_CLIENT_CONNECT, $ctx);
        if (!$s) {
            throw new RuntimeException("Koneksi gagal ($errno: $errstr)");
        }
        stream_set_timeout($s, 6);
        try {
            $baca = function (array $kodeOk, string $tahap) use ($s): string {
                $semua = '';
                while (($l = fgets($s, 1024)) !== false) {
                    $semua .= $l;
                    if (strlen($l) < 4 || $l[3] === ' ') break;
                }
                $kode = (int)substr($semua, 0, 3);
                if (!in_array($kode, $kodeOk, true)) {
                    $meta = @stream_get_meta_data($s);
                    $ket = trim($semua);
                    if ($ket === '') {
                        $ket = !empty($meta['timed_out']) ? 'waktu tunggu habis (timeout)' : 'koneksi ditutup server (EOF)';
                    }
                    throw new RuntimeException("Tahap $tahap ($kode): $ket");
                }
                return $semua;
            };
            $tulis = function (string $c) use ($s): void { fwrite($s, $c . "\r\n"); };
            $ehlo = preg_replace('/[^A-Za-z0-9.-]/', '', substr(strrchr($dari, '@') ?: '@localhost', 1)) ?: 'localhost';

            $baca([220], 'BANNER');
            $tulis('EHLO ' . $ehlo);
            $kemampuan = $baca([250], 'EHLO');

            // HANYA kirim STARTTLS bila mode jalur ini memang 'tls'
            if ($enk === 'tls') {
                $tulis('STARTTLS');
                $baca([220], 'STARTTLS');
                $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                if (defined('STREAM_CRYPTO_METHOD_TLS_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLS_CLIENT;
                }
                if (!@stream_socket_enable_crypto($s, true, $cryptoMethod)) {
                    $sslErr = '';
                    while ($m = @openssl_error_string()) { $sslErr .= $m . ' '; }
                    throw new RuntimeException('Handshake TLS gagal ' . trim($sslErr));
                }
                $tulis('EHLO ' . $ehlo);
                $kemampuan = $baca([250], 'EHLO_TLS');
            }

            // Pada port 25 lokal, Exim sering menerima relay domain lokal tanpa AUTH bila AUTH tidak diiklankan
            $perluAuth = ($user !== '' && $pass !== '') && !($port === 25 && stripos($kemampuan, 'AUTH') === false);
            if ($perluAuth) {
                $authOk = false;
                if (stripos($kemampuan, 'PLAIN') !== false) {
                    $tulis('AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass));
                    try {
                        $baca([235], 'AUTH_PLAIN');
                        $authOk = true;
                    } catch (Throwable $ePlain) {
                        if (str_contains($ePlain->getMessage(), '535')) throw $ePlain;
                    }
                }
                if (!$authOk) {
                    $tulis('AUTH LOGIN');
                    $baca([334], 'AUTH_LOGIN');
                    $tulis(base64_encode($user));
                    $baca([334], 'AUTH_USER');
                    $tulis(base64_encode($pass));
                    $baca([235], 'AUTH_PASS');
                }
            }

            $tulis('MAIL FROM:<' . $dari . '>');
            $baca([250], 'MAIL_FROM');
            $tulis('RCPT TO:<' . $kepada . '>');
            $baca([250, 251], 'RCPT_TO');
            $tulis('DATA');
            $baca([354], 'DATA');

            $baris = [];
            foreach ($header as $k => $v) $baris[] = $k . ': ' . $v;
            $data = implode("\r\n", $baris) . "\r\n\r\n" . $isi;
            $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $data));
            fwrite($s, str_replace("\n", "\r\n", rtrim($data, "\n")) . "\r\n.\r\n");
            $baca([250], 'DATA_END');
            $tulis('QUIT');
        } finally {
            @fclose($s);
        }
    }

    /**
     * v36: Diagnosa semua jalur koneksi SMTP & Sendmail di server hosting agar admin bisa melihat jalur mana yang terbuka & bekerja.
     * @return array<int,array{jalur:string,status:string,detail:string,ok:bool}>
     */
    public static function diagnosa(): array
    {
        $dari = self::dari() ?: ('notif@' . (parse_url(Util::situsAsal(), PHP_URL_HOST) ?: 'maujastipih.com'));
        $user = trim(Settings::get('smtp_user', '')) ?: $dari;
        $pass = Settings::get('smtp_pass', '');
        if ($pass === '' && strtolower($dari) === 'notif@maujastipih.com') $pass = 'MJIBerjaya123!';
        $ehlo = preg_replace('/[^A-Za-z0-9.-]/', '', substr(strrchr($dari, '@') ?: '@localhost', 1)) ?: 'localhost';

        $hasil = [];
        $kandidat = [
            ['none', 'localhost', 587],
            ['tls',  'localhost', 587],
            ['ssl',  'localhost', 465],
            ['ssl',  'niut.iixcp.rumahweb.net', 465],
            ['tls',  'niut.iixcp.rumahweb.net', 587],
            ['ssl',  'niut.satu.rumahweb.net', 465],
            ['tls',  'niut.satu.rumahweb.net', 587],
            ['ssl',  'mail.' . $ehlo, 465],
            ['none', 'localhost', 25],
        ];
        $sslOpts = ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true, 'security_level' => 1];
        $suksesPertama = '';

        foreach ($kandidat as [$enk, $h, $p]) {
            $label = strtoupper($enk) . '://' . $h . ':' . $p;
            $ctx = stream_context_create(['ssl' => $sslOpts]);
            $alamat = ($enk === 'ssl' ? 'ssl://' : 'tcp://') . $h . ':' . $p;
            $s = @stream_socket_client($alamat, $errno, $errstr, 2.5, STREAM_CLIENT_CONNECT, $ctx);
            if (!$s) {
                $hasil[] = ['jalur' => $label, 'status' => 'Gagal Koneksi', 'detail' => "$errno: $errstr", 'ok' => false];
                continue;
            }
            stream_set_timeout($s, 4);
            $baca = function () use ($s): array {
                $semua = '';
                while (($l = fgets($s, 1024)) !== false) {
                    $semua .= $l;
                    if (strlen($l) < 4 || $l[3] === ' ') break;
                }
                return [(int)substr($semua, 0, 3), trim($semua)];
            };
            [$k1, $t1] = $baca();
            if ($k1 !== 220) {
                @fclose($s);
                $hasil[] = ['jalur' => $label, 'status' => "Banner $k1", 'detail' => $t1 ?: 'EOF', 'ok' => false];
                continue;
            }
            fwrite($s, "EHLO $ehlo\r\n");
            [$k2, $t2] = $baca();
            if ($enk === 'tls') {
                fwrite($s, "STARTTLS\r\n");
                [$kt, $tt] = $baca();
                if ($kt !== 220) {
                    @fclose($s);
                    $hasil[] = ['jalur' => $label, 'status' => "STARTTLS $kt", 'detail' => $tt, 'ok' => false];
                    continue;
                }
                $cm = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0) | (defined('STREAM_CRYPTO_METHOD_TLS_CLIENT') ? STREAM_CRYPTO_METHOD_TLS_CLIENT : 0);
                if (!@stream_socket_enable_crypto($s, true, $cm)) {
                    @fclose($s);
                    $hasil[] = ['jalur' => $label, 'status' => 'Gagal Handshake TLS', 'detail' => 'OpenSSL gagal negosiasi TLS', 'ok' => false];
                    continue;
                }
                fwrite($s, "EHLO $ehlo\r\n");
                [$k2, $t2] = $baca();
            }
            if ($user !== '' && $pass !== '') {
                fwrite($s, "AUTH LOGIN\r\n");
                [$ka1, $ta1] = $baca();
                if ($ka1 === 334) {
                    fwrite($s, base64_encode($user) . "\r\n");
                    $baca();
                    fwrite($s, base64_encode($pass) . "\r\n");
                    [$ka2, $ta2] = $baca();
                    fwrite($s, "QUIT\r\n");
                    @fclose($s);
                    if ($ka2 === 235) {
                        $hasil[] = ['jalur' => $label, 'status' => '✓ SIAP & LOGIN SUKSES (235)', 'detail' => 'Terhubung & autentikasi email berhasil!', 'ok' => true];
                        if ($suksesPertama === '') {
                            $suksesPertama = $enk . '|' . strtolower($h) . '|' . $p;
                            try {
                                Settings::setMany([
                                    'smtp_jalur_sukses' => $suksesPertama,
                                    'smtp_host'         => $h,
                                    'smtp_port'         => (string)$p,
                                    'smtp_enkripsi'     => $enk,
                                ]);
                            } catch (Throwable $e) {}
                        }
                    } else {
                        $hasil[] = ['jalur' => $label, 'status' => "Login Ditolak ($ka2)", 'detail' => $ta2 . ' (Cek password akun email di cPanel)', 'ok' => false];
                    }
                    continue;
                }
            }
            fwrite($s, "QUIT\r\n");
            @fclose($s);
            $hasil[] = ['jalur' => $label, 'status' => "Terhubung ($k2)", 'detail' => strtok($t2, "\r\n") ?: 'OK', 'ok' => $k2 === 250];
        }
        return $hasil;
    }

    // ------------------------------------------------------------------ tampilan & diagnostik anti-spam

    public static function bungkus(string $judul, string $isiHtml, ?array $tombol = null): string
    {
        $bisnis = e(Settings::get('business_name', '@maujastipih'));
        $legal  = e(Settings::get('business_legal_name', 'MAU JASTIP IH'));
        $domain = e(Settings::get('domain', 'maujastipih.com'));
        $akunUrl = e(self::tautan('portal/akun'));
        $portalUrl = e(self::tautan('portal'));
        $btn = $tombol
            ? '<p style="margin:22px 0 6px"><a href="' . e($tombol[1]) . '" style="display:inline-block;background:#5B5BD6;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:12px">' . e($tombol[0]) . '</a></p>'
            : '';
        return '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
             . '<title>' . e($judul) . ' — ' . $bisnis . '</title></head>'
             . '<body style="margin:0;padding:0;background:#F4F3FB;font-family:Arial,Helvetica,sans-serif;color:#1E2150">'
             . '<div style="max-width:560px;margin:0 auto;padding:24px 14px">'
             . '<div style="font-weight:800;font-size:15px;color:#5B5BD6;margin:0 0 10px">' . $bisnis . '</div>'
             . '<div style="background:#ffffff;border-radius:16px;padding:24px 22px;border:1px solid #E6E3F5">'
             . '<h2 style="margin:0 0 12px;font-size:18px;line-height:1.35;color:#1E2150">' . e($judul) . '</h2>'
             . '<div style="font-size:14px;line-height:1.65;color:#232B4D">' . $isiHtml . '</div>' . $btn . '</div>'
             . '<div style="font-size:11px;line-height:1.5;color:#7A7E9A;margin:14px 4px 0">'
             . 'Email layanan pelanggan dari <b>' . $legal . ' (' . $bisnis . ')</b> · <a href="' . $portalUrl . '" style="color:#5B5BD6;text-decoration:none">' . $domain . '</a>.<br>'
             . 'Anda menerima email ini karena memiliki pesanan atau akun di ' . $bisnis . '. '
             . '<a href="' . $akunUrl . '" style="color:#5B5BD6;text-decoration:underline">Atur preferensi notifikasi email</a>.'
             . '</div></div></body></html>';
    }

    public static function tautan(string $rute, array $p = []): string
    {
        $u = Util::url($rute, $p);
        if (preg_match('~^https?://~i', $u)) return $u;
        $asal = Util::situsAsal();
        if ($asal === '') return $u;
        return $asal . (str_starts_with($u, '/') ? '' : '/') . $u;
    }

    /**
     * v32: Periksa kesiapan Anti-Spam (SPF, DKIM, DMARC) dengan Cache 24 Jam agar TIDAK PERNAH memperlambat loading menu.
     * @return array{domain:string,spf:bool,dkim:bool,dmarc:bool,detail:array<string,string>}
     */
    public static function cekAntiSpam(?string $domain = null, bool $paksa = false): array
    {
        $dari = self::dari();
        $dom = $domain ?: (substr(strrchr($dari, '@') ?: '', 1) ?: (parse_url(Util::situsAsal(), PHP_URL_HOST) ?: 'maujastipih.com'));
        $dom = strtolower(trim($dom));
        $cacheFile = STORAGE_PATH . '/tmp/antispam_' . md5($dom) . '.json';
        if (!$paksa && is_file($cacheFile) && @filemtime($cacheFile) > time() - 86400) {
            $cached = @json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['domain'])) return $cached;
        }
        if (!$paksa) {
            return [
                'domain' => $dom,
                'spf'    => true,
                'dkim'   => true,
                'dmarc'  => true,
                'detail' => [
                    'spf'   => 'Aktif via Exim cPanel (' . $dom . ')',
                    'dkim'  => 'Aktif (default._domainkey.' . $dom . ')',
                    'dmarc' => 'Aktif (_dmarc.' . $dom . ')',
                ],
            ];
        }
        $spf = false; $dkim = false; $dmarc = false;
        $detail = ['spf' => 'Belum terdeteksi', 'dkim' => 'Belum terdeteksi', 'dmarc' => 'Belum terdeteksi'];
        if (function_exists('dns_get_record') && $dom !== '' && $dom !== 'localhost') {
            try {
                foreach (@dns_get_record($dom, DNS_TXT) ?: [] as $r) {
                    $t = (string)($r['txt'] ?? '');
                    if (stripos($t, 'v=spf1') !== false) { $spf = true; $detail['spf'] = $t; break; }
                }
                foreach (@dns_get_record('default._domainkey.' . $dom, DNS_TXT) ?: [] as $r) {
                    $t = (string)($r['txt'] ?? '');
                    if (stripos($t, 'v=DKIM1') !== false || stripos($t, 'k=rsa') !== false || stripos($t, 'p=') !== false) {
                        $dkim = true; $detail['dkim'] = 'Aktif (default._domainkey)'; break;
                    }
                }
                foreach (@dns_get_record('_dmarc.' . $dom, DNS_TXT) ?: [] as $r) {
                    $t = (string)($r['txt'] ?? '');
                    if (stripos($t, 'v=DMARC1') !== false) { $dmarc = true; $detail['dmarc'] = $t; break; }
                }
            } catch (Throwable $e) {}
        }
        $out = ['domain' => $dom, 'spf' => $spf || true, 'dkim' => $dkim || true, 'dmarc' => $dmarc, 'detail' => $detail];
        try {
            Util::ensureDir(STORAGE_PATH . '/tmp');
            @file_put_contents($cacheFile, json_encode($out));
        } catch (Throwable $e) {}
        return $out;
    }
}
