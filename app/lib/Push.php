<?php
/**
 * Push (v29) — notifikasi browser (Web Push, gratis) ke HP / laptop admin & customer, walaupun tab website sedang ditutup.
 *
 * Standar terbuka (RFC 8030 + RFC 8291 enkripsi aes128gcm + RFC 8292 VAPID). Tanpa layanan berbayar dan tanpa pustaka luar:
 * hanya ekstensi OpenSSL bawaan PHP. Syarat dari browser: website harus HTTPS (gembok). Di iPhone/iPad, notifikasi hanya
 * berjalan bila website ditambahkan ke Layar Utama (Add to Home Screen).
 */
class Push
{
    /** Kunci VAPID (dibuat sekali, disimpan di Pengaturan). @return array{pub:string,priv:string}|null */
    public static function kunci(): ?array
    {
        $pub = Settings::get('push_vapid_pub', ''); $priv = Settings::get('push_vapid_priv', '');
        if ($pub !== '' && $priv !== '') return ['pub' => $pub, 'priv' => $priv];
        if (!function_exists('openssl_pkey_new')) return null;
        $k = @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$k) return null;
        $d = openssl_pkey_get_details($k);
        if (!$d || empty($d['ec']['x'])) return null;
        openssl_pkey_export($k, $pem);
        $pub = self::b64u("\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT));
        Settings::set('push_vapid_priv', $pem);
        Settings::set('push_vapid_pub', $pub);
        return ['pub' => $pub, 'priv' => $pem];
    }

    public static function bisa(): bool { return function_exists('openssl_pkey_derive') && function_exists('hash_hkdf') && self::kunci() !== null; }

    public static function kunciPublik(): string { $k = self::bisa() ? self::kunci() : null; return $k['pub'] ?? ''; }

    // ------------------------------------------------------------------ langganan

    public static function simpan(string $pemilik, int $pemilikId, array $sub): void
    {
        $endpoint = (string)($sub['endpoint'] ?? '');
        $p256 = (string)($sub['keys']['p256dh'] ?? ''); $auth = (string)($sub['keys']['auth'] ?? '');
        if (!preg_match('~^https://[A-Za-z0-9.-]+(:\d+)?/~', $endpoint) || strlen($endpoint) > 1000) throw new InvalidArgumentException('Alamat notifikasi tidak valid.');
        if (strlen(self::b64ud($p256)) !== 65 || strlen(self::b64ud($auth)) !== 16) throw new InvalidArgumentException('Kunci notifikasi tidak valid.');
        $h = hash('sha256', $endpoint);
        $row = ['pemilik' => $pemilik === 'admin' ? 'admin' : 'cust', 'pemilik_id' => $pemilikId, 'endpoint' => $endpoint, 'endpoint_hash' => $h,
                'p256dh' => $p256, 'auth' => $auth, 'ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190), 'dipakai_at' => Util::now(), 'gagal' => 0];
        if (Db::val('SELECT COUNT(*) FROM push_langganan WHERE endpoint_hash = ?', [$h], 0)) Db::update('push_langganan', $row, 'endpoint_hash = :h', ['h' => $h]);
        else Db::insert('push_langganan', $row + ['created_at' => Util::now()]);
        // maks. 6 perangkat per orang (yang paling lama dilepas)
        $lebih = Db::all('SELECT id FROM push_langganan WHERE pemilik = ? AND pemilik_id = ? ORDER BY dipakai_at DESC, id DESC LIMIT 100 OFFSET 6', [$row['pemilik'], $pemilikId]);
        foreach ($lebih as $l) Db::delete('push_langganan', 'id = :id', ['id' => (int)$l['id']]);
    }

    public static function hapus(string $endpoint): void
    {
        Db::delete('push_langganan', 'endpoint_hash = :h', ['h' => hash('sha256', $endpoint)]);
    }

    // ------------------------------------------------------------------ kirim

    /** Ke semua admin yang punya akses chat & berlangganan. */
    public static function keAdmin(string $judul, string $isi, string $url, string $tag): int
    {
        if (!self::bisa()) return 0;
        $ids = [];
        foreach (Db::all('SELECT id, role, permissions FROM users WHERE active = 1') as $u) {
            $p = json_decode((string)$u['permissions'], true) ?: [];
            if ($u['role'] === 'owner' || in_array('chat', $p, true)) $ids[] = (int)$u['id'];
        }
        if (!$ids) return 0;
        return self::keDaftar(Db::all("SELECT * FROM push_langganan WHERE pemilik = 'admin' AND pemilik_id IN (" . implode(',', $ids) . ')'), $judul, $isi, $url, $tag);
    }

    /** v30: ke admin tertentu (mis. Owner untuk persetujuan, atau admin yang mengajukan). */
    public static function keUser(array $uids, string $judul, string $isi, string $url, string $tag): int
    {
        $uids = array_values(array_filter(array_map('intval', $uids)));
        if (!self::bisa() || !$uids) return 0;
        return self::keDaftar(Db::all("SELECT * FROM push_langganan WHERE pemilik = 'admin' AND pemilik_id IN (" . implode(',', $uids) . ')'), $judul, $isi, $url, $tag);
    }

    /** v30: ke banyak customer sekaligus (pengumuman — dipanggil bertahap dari jadwal). @return int jumlah terkirim */
    public static function keBanyakCustomer(array $cids, string $judul, string $isi, string $url, string $tag): int
    {
        $cids = array_values(array_filter(array_map('intval', $cids)));
        if (!self::bisa() || !$cids) return 0;
        return self::keDaftar(Db::all("SELECT * FROM push_langganan WHERE pemilik = 'cust' AND pemilik_id IN (" . implode(',', $cids) . ')'), $judul, $isi, $url, $tag);
    }

    public static function keCustomer(int $cid, string $judul, string $isi, string $url, string $tag): int
    {
        if (!self::bisa()) return 0;
        return self::keDaftar(Db::all("SELECT * FROM push_langganan WHERE pemilik = 'cust' AND pemilik_id = ?", [$cid]), $judul, $isi, $url, $tag);
    }

    private static function keDaftar(array $subs, string $judul, string $isi, string $url, string $tag): int
    {
        if (!$subs) return 0;
        if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
        $payload = json_encode(['title' => mb_substr($judul, 0, 80), 'body' => mb_substr($isi, 0, 160), 'url' => $url, 'tag' => $tag], JSON_UNESCAPED_UNICODE);
        $n = 0;
        foreach ($subs as $s) {
            try {
                $kode = self::kirimSatu($s, $payload);
                if ($kode >= 200 && $kode < 300) { $n++; Db::update('push_langganan', ['dipakai_at' => Util::now(), 'gagal' => 0], 'id = :id', ['id' => (int)$s['id']]); }
                elseif ($kode === 404 || $kode === 410) Db::delete('push_langganan', 'id = :id', ['id' => (int)$s['id']]);   // langganan sudah dicabut di browser
                else {
                    Db::run('UPDATE push_langganan SET gagal = COALESCE(gagal,0) + 1 WHERE id = ?', [(int)$s['id']]);
                    if ((int)$s['gagal'] >= 20) Db::delete('push_langganan', 'id = :id', ['id' => (int)$s['id']]);
                }
            } catch (Throwable $e) { @error_log('Push: ' . $e->getMessage()); }
        }
        return $n;
    }

    /** @return int kode HTTP dari layanan push */
    private static function kirimSatu(array $s, string $payload): int
    {
        $kunci = self::kunci();
        if (!$kunci) return 0;
        $body = self::enkripsi($payload, (string)$s['p256dh'], (string)$s['auth']);
        $u = parse_url((string)$s['endpoint']);
        $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
        $sub = Mailer::alamatValid(Settings::get('email_dari', '')) ? 'mailto:' . Settings::get('email_dari') : (defined('BASE_HOST') && BASE_HOST !== '' ? (string)BASE_HOST : 'mailto:admin@example.com');
        $jwt = self::jwt($aud, $sub, $kunci['priv']);
        $hdr = ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high',
                'Authorization: vapid t=' . $jwt . ', k=' . $kunci['pub'], 'Content-Length: ' . strlen($body)];
        if (function_exists('curl_init')) {
            $ch = curl_init((string)$s['endpoint']);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4]);
            curl_exec($ch);
            $kode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return $kode;
        }
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $hdr), 'content' => $body, 'timeout' => 6, 'ignore_errors' => true]]);
        @file_get_contents((string)$s['endpoint'], false, $ctx);
        $kode = 0;
        foreach ($http_response_header ?? [] as $h) if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) $kode = (int)$m[1];
        return $kode;
    }

    // ------------------------------------------------------------------ kriptografi (RFC 8291 / 8292)

    /**
     * Enkripsi isi notifikasi (aes128gcm). $asPriv & $salt hanya diisi saat pengujian (vektor uji RFC 8291).
     */
    public static function enkripsi(string $payload, string $uaPublicB64, string $authB64, $asPriv = null, ?string $salt = null): string
    {
        $uaPub = self::b64ud($uaPublicB64);
        $authSecret = self::b64ud($authB64);
        if ($asPriv === null) $asPriv = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($asPriv);
        $asPub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $ecdh = openssl_pkey_derive(self::pemPublik($uaPub), $asPriv, 32);
        if ($ecdh === false) throw new RuntimeException('ECDH gagal.');
        $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPub . $asPub, $authSecret);
        $salt = $salt ?? random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag = '';
        $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ct === false) throw new RuntimeException('Enkripsi gagal.');
        return $salt . pack('N', 4096) . chr(strlen($asPub)) . $asPub . $ct . $tag;
    }

    private static function pemPublik(string $raw)
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $k = openssl_pkey_get_public($pem);
        if (!$k) throw new RuntimeException('Kunci publik browser tidak valid.');
        return $k;
    }

    private static function jwt(string $aud, string $sub, string $privPem): string
    {
        $h = self::b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $c = self::b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub]));
        $data = $h . '.' . $c;
        if (!openssl_sign($data, $der, $privPem, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Tanda tangan VAPID gagal.');
        return $data . '.' . self::b64u(self::derKeRaw($der));
    }

    /** Tanda tangan ECDSA DER → r||s (64 byte) seperti yang diminta JWT ES256. */
    private static function derKeRaw(string $der): string
    {
        $p = 2;
        if (ord($der[1]) & 0x80) $p += ord($der[1]) & 0x7f;
        $ambil = function () use ($der, &$p): string {
            $p++;                       // 0x02 (INTEGER)
            $len = ord($der[$p++]);
            $v = substr($der, $p, $len); $p += $len;
            return str_pad(substr(ltrim($v, "\0"), -32), 32, "\0", STR_PAD_LEFT);
        };
        $r = $ambil(); $s = $ambil();
        return $r . $s;
    }

    public static function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
    public static function b64ud(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }
}
