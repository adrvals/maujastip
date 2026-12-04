<?php
/**
 * Chat (v29) — chat dua arah customer ⇄ admin, gaya Messenger, aman untuk hosting bersama (cPanel).
 *
 * Cara "hampir seketika" tanpa server khusus:
 *  - Setiap percakapan punya angka VERSI (naik bila ada pesan / dibaca / mengetik / reaksi) yang juga ditulis ke berkas kecil
 *    di storage/chat/v. Browser bertanya "ada yang baru?"; server MENAHAN pertanyaan itu (maks. ±20 detik) sambil mengintip
 *    berkas versi (murah, tanpa query database), lalu langsung menjawab begitu ada perubahan.
 *  - Jumlah permintaan yang boleh MENAHAN dibatasi (slot, bawaan 4) supaya proses hosting tidak habis. Kalau slot penuh
 *    (hari ramai), permintaan langsung dijawab dan browser memakai mode hemat (cek tiap beberapa detik).
 *  - Chat terpisah dari sistem utama: kalau chat bermasalah / dimatikan (saklar darurat), halaman lain tetap normal.
 */
class Chat
{
    public const MAKS_TEKS = 2000;
    public const FOTO_PER_HARI = 30;          // per customer per 24 jam
    public const MAKS_UNGGAH = 12582912;      // 12 MB per foto (sebelum diperkecil)
    public const EMOJI = ['👍', '❤️', '😂', '😮', '😢', '🙏'];
    public const KATEGORI = [
        'double'    => 'Double order',
        'salah'     => 'Salah barang / varian',
        'jumlah'    => 'Jumlah salah',
        'batal'     => 'Mau batal',
        'rusak'     => 'Barang rusak',
        'kurang'    => 'Barang kurang',
        'tdksesuai' => 'Tidak sesuai pesanan',
        'lainnya'   => 'Lainnya',
    ];
    /** kategori komplain yang hanya muncul untuk invoice yang sudah dikirim */
    public const KATEGORI_KIRIM = ['rusak', 'kurang', 'tdksesuai'];
    public const HARI = ['1' => 'Senin', '2' => 'Selasa', '3' => 'Rabu', '4' => 'Kamis', '5' => 'Jumat', '6' => 'Sabtu', '0' => 'Minggu'];

    // ------------------------------------------------------------------ saklar & status

    /** Saklar darurat: chat bisa dimatikan sementara dari Pengaturan Chat (tombol WA kembali tampil). */
    public static function aktif(): bool { return Settings::bool('chat_aktif', true); }

    // ------------------------------------------------------------------ v30: identitas "Hello MinJi"

    /** Nama yang dilihat customer untuk SEMUA admin (bawaan "MinJi"). Nama admin asli hanya terlihat di sisi admin. */
    public static function nama(): string { $n = trim(Settings::get('chat_nama', 'MinJi')); return $n !== '' ? mb_substr($n, 0, 30) : 'MinJi'; }

    /** Nama untuk balasan otomatis. */
    public static function namaBot(): string { return self::nama() . ' 🤖'; }

    /** Foto profil MinJi (Pengaturan Chat), bila kosong memakai logo toko. */
    public static function foto(): string
    {
        $p = Settings::get('chat_foto', '');
        if ($p === '') $p = Settings::get('logo_path', '');
        return $p !== '' ? Util::asset($p) : '';
    }

    /** Label tombol chat untuk customer, mis. "Hello MinJi". */
    public static function judulTombol(): string { return 'Hello ' . self::nama(); }

    public static function jadwal(): array
    {
        $j = json_decode(Settings::get('chat_jadwal', ''), true);
        if (!is_array($j)) {
            $j = [];
            foreach (array_keys(self::HARI) as $h) $j[$h] = $h === '0' ? null : ['09:00', '21:00'];
        }
        return $j;
    }

    /** Admin yang punya akses chat & terakhir aktif (detik lalu), atau null. */
    public static function adminTerakhirAktif(): ?int
    {
        try {
            $t = null;
            foreach (Db::all('SELECT role, permissions, aktif_at FROM users WHERE active = 1 AND aktif_at IS NOT NULL') as $u) {
                $p = json_decode((string)$u['permissions'], true) ?: [];
                if ($u['role'] !== 'owner' && !in_array('chat', $p, true)) continue;
                $d = time() - (int)strtotime((string)$u['aktif_at']);
                if ($t === null || $d < $t) $t = $d;
            }
            return $t;
        } catch (Throwable $e) { return null; }
    }

    /**
     * Status admin untuk customer.
     * v30: admin yang SEDANG membuka panel admin / membalas chat (≤ 3 menit lalu) selalu dianggap online —
     *      walaupun mode "Paksa offline" atau di luar jam operasional.
     * @return array{online:bool,teks:string,sub:string}
     */
    public static function statusAdmin(): array
    {
        $mode = Settings::get('chat_mode', 'jadwal');
        $aktif = self::adminTerakhirAktif();
        $sedangBuka = $aktif !== null && $aktif <= 180;   // ada admin yang sedang membuka panel / membalas
        $libur = Settings::get('chat_libur_sampai', '');
        $liburTeks = trim(Settings::get('chat_libur_teks', ''));
        $est = self::perkiraanBalas();
        $biasanya = $est === null ? 'Pesanmu akan dibalas secepatnya' : 'Biasanya membalas dalam ' . self::teksMenit($est);
        if ($sedangBuka) return ['online' => true, 'teks' => 'Aktif sekarang', 'sub' => $biasanya];
        if ($mode === 'offline') {
            return ['online' => false, 'teks' => 'Sedang offline', 'sub' => $liburTeks !== '' ? $liburTeks : 'Pesanmu tetap masuk dan akan dibalas secepatnya.'];
        }
        if ($mode === 'online') return ['online' => true, 'teks' => 'Online', 'sub' => $biasanya];
        if ($libur !== '' && $libur >= Util::today()) {
            return ['online' => false, 'teks' => 'Sedang libur', 'sub' => $liburTeks !== '' ? $liburTeks : 'Balasan mungkin lebih lambat sampai ' . Util::fmtDate($libur) . '.'];
        }
        if (self::dalamJadwal(time())) {
            return ['online' => true, 'teks' => $aktif !== null && $aktif < 86400 ? 'Aktif ' . self::lalu($aktif) : 'Online', 'sub' => $biasanya];
        }
        return ['online' => false, 'teks' => 'Sedang offline', 'sub' => 'Pesanmu tetap masuk. ' . self::bukaLagi(self::jadwal())];
    }

    /** Waktu $ts berada di dalam jam operasional (jadwal per hari)? */
    public static function dalamJadwal(int $ts): bool
    {
        $hari = self::jadwal()[(string)date('w', $ts)] ?? null;
        $jam = date('H:i', $ts);
        return is_array($hari) && count($hari) === 2 && $jam >= $hari[0] && $jam < $hari[1];
    }

    /**
     * #25 Perkiraan waktu balas yang JUJUR: median waktu tunggu customer sampai dibalas admin (manusia, bukan bot),
     * 30 hari terakhir, hanya untuk pesan yang masuk di jam operasional. Disimpan 1 jam. null = data belum cukup.
     */
    public static function perkiraanBalas(bool $segarkan = false): ?int
    {
        $c = json_decode(Settings::get('chat_rata', ''), true);
        if (!$segarkan && is_array($c) && (int)($c['t'] ?? 0) > time() - 3600) return isset($c['m']) ? (int)$c['m'] : null;
        $menit = null;
        try {
            $rows = Db::all("SELECT thread_id, dari, created_at FROM chat_messages
                             WHERE created_at >= ? AND dihapus_at IS NULL AND COALESCE(otomatis,0) = 0 AND jenis NOT IN ('pengumuman','sistem')
                             ORDER BY thread_id, id LIMIT 30000", [date('Y-m-d H:i:s', time() - 30 * 86400)]);
            $sampel = []; $tid = 0; $tunggu = null;
            foreach ($rows as $r) {
                if ((int)$r['thread_id'] !== $tid) { $tid = (int)$r['thread_id']; $tunggu = null; }
                $ts = (int)strtotime((string)$r['created_at']);
                if ($r['dari'] === 'cust') { if ($tunggu === null) $tunggu = $ts; }
                elseif ($tunggu !== null) {
                    if (self::dalamJadwal($tunggu)) $sampel[] = max(0, $ts - $tunggu);
                    $tunggu = null;
                }
            }
            if (count($sampel) >= 5) {
                sort($sampel);
                $tengah = $sampel[intdiv(count($sampel), 2)];
                $menit = max(1, (int)round($tengah / 60));
            }
        } catch (Throwable $e) { $menit = null; }
        try { Settings::set('chat_rata', json_encode(['t' => time(), 'm' => $menit])); } catch (Throwable $e) {}
        return $menit;
    }

    public static function teksMenit(int $m): string
    {
        if ($m <= 1) return '±1 menit';
        if ($m < 60) return '±' . ($m < 10 ? $m : (int)(round($m / 5) * 5)) . ' menit';
        $j = (int)round($m / 60);
        return '±' . max(1, $j) . ' jam';
    }

    private static function lalu(int $detik): string
    {
        if ($detik < 90) return 'baru saja';
        if ($detik < 3600) return (int)round($detik / 60) . ' menit lalu';
        if ($detik < 86400) return (int)round($detik / 3600) . ' jam lalu';
        return (int)round($detik / 86400) . ' hari lalu';
    }

    /** "Buka lagi hari ini 09.00" / "Buka lagi Senin 09.00". */
    private static function bukaLagi(array $j): string
    {
        $now = time();
        for ($i = 0; $i < 8; $i++) {
            $t = $now + $i * 86400;
            $hari = $j[(string)date('w', $t)] ?? null;
            if (!is_array($hari) || count($hari) !== 2) continue;
            if ($i === 0 && date('H:i', $now) >= $hari[0]) continue;
            $label = $i === 0 ? 'hari ini' : ($i === 1 ? 'besok' : self::HARI[(string)date('w', $t)]);
            return 'Admin online lagi ' . $label . ' ' . str_replace(':', '.', $hari[0]) . '.';
        }
        return 'Admin akan membalas secepatnya.';
    }

    /**
     * Catat admin sedang aktif (panel admin terbuka / membalas chat), paling sering tiap 45 detik.
     * v30: begitu admin "kembali online" (sebelumnya tidak ada admin aktif), status di jendela chat customer ikut berubah seketika.
     */
    public static function tandaiAdminAktif(bool $paksa = false): void
    {
        $id = Auth::id();
        if (!$id || !self::bolehAdmin()) return;
        $t = (int)($_SESSION['chat_aktif_tandai'] ?? 0);
        if (!$paksa && $t > time() - 45) return;
        $_SESSION['chat_aktif_tandai'] = time();
        try {
            $sebelum = self::adminTerakhirAktif();
            Db::update('users', ['aktif_at' => Util::now()], 'id = :id', ['id' => $id]);
            if ($sebelum === null || $sebelum > 180) self::naikStatus();
        } catch (Throwable $e) {}
    }

    /** Versi status (online/offline) — jendela chat customer yang sedang terbuka ikut menyegarkan status. */
    public static function naikStatus(): void { self::tulisVersi('st', self::versiBerkas('st') + 1); }

    public static function bolehAdmin(): bool { return Auth::can('chat'); }

    /** Balasan cepat (templat) untuk admin — diatur di Pengaturan Chat. @return list<array{0:string,1:string}> */
    public static function templat(): array
    {
        $j = json_decode(Settings::get('chat_templat', ''), true);
        if (!is_array($j)) {
            $rek = trim(Settings::get('bank_name') . ' ' . Settings::get('bank_account') . ' a.n. ' . Settings::get('bank_holder'));
            $j = [
                ['Rekening', 'Pembayaran bisa transfer ke ' . $rek . ' ya kak. Setelah transfer, upload buktinya di halaman invoice 🙏'],
                ['Kapan dikirim', 'Barang dikirim setelah semua barang tiba di Indonesia & dikemas ya kak. Nomor resi otomatis muncul di halaman invoice.'],
                ['Cara bayar', 'Bisa transfer bank atau QRIS. Nominalnya sesuai sisa tagihan di halaman invoice kakak ya.'],
                ['Terima kasih', 'Terima kasih kak, sudah kami terima 🙏'],
            ];
        }
        return array_values(array_filter($j, fn($x) => is_array($x) && count($x) === 2 && trim((string)$x[1]) !== ''));
    }

    // ------------------------------------------------------------------ versi (pengecekan murah)

    private static function dirV(): string { return STORAGE_PATH . '/chat/v'; }

    private static function tulisVersi(string $nama, int $v): void
    {
        try {
            Util::ensureDir(self::dirV());
            @file_put_contents(self::dirV() . '/' . $nama, (string)$v, LOCK_EX);
        } catch (Throwable $e) {}
    }

    public static function versiBerkas(string $nama): int
    {
        $f = self::dirV() . '/' . $nama;
        clearstatcache(true, $f);
        $v = @file_get_contents($f);
        return $v === false ? 0 : (int)$v;
    }

    /** Naikkan versi percakapan (+ versi global untuk daftar admin). */
    public static function naik(int $threadId): int
    {
        Db::run('UPDATE chat_threads SET versi = COALESCE(versi, 0) + 1, updated_at = ? WHERE id = ?', [Util::now(), $threadId]);
        $v = (int)Db::val('SELECT versi FROM chat_threads WHERE id = ?', [$threadId], 0);
        self::tulisVersi('t' . $threadId, $v);
        $g = self::versiBerkas('g') + 1;
        self::tulisVersi('g', $g);
        return $v;
    }

    /** Naikkan versi global saja (mis. status admin berubah) supaya daftar admin & widget menyegarkan diri. */
    public static function naikGlobal(): void { self::tulisVersi('g', self::versiBerkas('g') + 1); self::naikStatus(); }

    // ------------------------------------------------------------------ percakapan

    public static function thread(int $cid, bool $buat = true): ?array
    {
        $t = Db::first('SELECT * FROM chat_threads WHERE customer_id = ?', [$cid]);
        if ($t || !$buat) return $t;
        try {
            Db::insert('chat_threads', ['customer_id' => $cid, 'unread_admin' => 0, 'unread_cust' => 0, 'cust_baca_id' => 0, 'admin_baca_id' => 0,
                'versi' => 1, 'created_at' => Util::now(), 'updated_at' => Util::now()]);
        } catch (Throwable $e) { /* dibuat bersamaan oleh permintaan lain */ }
        return Db::first('SELECT * FROM chat_threads WHERE customer_id = ?', [$cid]);
    }

    public static function threadById(int $id): ?array { return Db::first('SELECT * FROM chat_threads WHERE id = ?', [$id]); }

    /** Jenis pesan yang dikenal. kartu = kartu interaktif (invoice, produk, voucher, request, bukti, alamat, foto packing). */
    public const JENIS = ['teks', 'foto', 'tanya', 'bot', 'kartu', 'sistem', 'pengumuman'];

    /**
     * Kirim pesan.
     * @param array $o cid, dari ('cust'|'admin'), isi, foto (path relatif), balas_id, jenis, meta (array), klien_id,
     *                 bot (bool: balasan otomatis "MinJi 🤖"), otomatis (bool: kabar otomatis sistem — tidak dianggap balasan admin),
     *                 tanpa_push (bool), pengumuman_id (int)
     * @return array baris pesan yang tersimpan
     */
    public static function kirim(array $o): array
    {
        $cid = (int)($o['cid'] ?? 0);
        $dari = ($o['dari'] ?? '') === 'admin' ? 'admin' : 'cust';
        $bot = !empty($o['bot']);
        $otomatis = $bot || !empty($o['otomatis']);
        $isi = trim(str_replace("\r\n", "\n", (string)($o['isi'] ?? '')));
        $isi = preg_replace("/\n{4,}/", "\n\n\n", $isi);
        if (mb_strlen($isi) > self::MAKS_TEKS && !$otomatis) throw new InvalidArgumentException('Pesan terlalu panjang (maks. ' . self::MAKS_TEKS . ' huruf).');
        $foto = (string)($o['foto'] ?? '');
        $jenis = in_array($o['jenis'] ?? '', self::JENIS, true) ? (string)$o['jenis'] : ($foto !== '' ? 'foto' : 'teks');
        if ($bot) $jenis = 'bot';
        if ($isi === '' && $foto === '' && !in_array($jenis, ['tanya', 'kartu', 'bot', 'pengumuman'], true)) throw new InvalidArgumentException('Pesan masih kosong.');
        $c = CustomerRepo::find($cid);
        if (!$c) throw new RuntimeException('Customer tidak ditemukan.');
        $t = self::thread($cid);
        if (!$t) throw new RuntimeException('Percakapan tidak bisa dibuat.');
        $tid = (int)$t['id'];
        $klien = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($o['klien_id'] ?? ''));
        $klien = $klien !== '' ? substr($klien, 0, 40) : null;
        if ($klien !== null && ($ada = Db::first('SELECT * FROM chat_messages WHERE thread_id = ? AND klien_id = ?', [$tid, $klien]))) return $ada;   // kiriman ulang (sinyal putus)
        if ($dari === 'cust') {
            if (!self::aktif()) throw new RuntimeException('Chat sedang tidak tersedia. Untuk hal urgent, hubungi admin lewat WhatsApp.');
            if (!Batas::boleh('chat-c:' . $cid, 20, 60)) throw new RuntimeException('Pesanmu terlalu cepat. Tunggu sebentar ya.');
        }
        $balas = (int)($o['balas_id'] ?? 0);
        if ($balas && !Db::val('SELECT COUNT(*) FROM chat_messages WHERE id = ? AND thread_id = ?', [$balas, $tid], 0)) $balas = 0;
        // v30 #19: balasan customer untuk pengumuman (pesan admin terakhir = pengumuman ≤ 24 jam) diberi label "↩ membalas pengumuman"
        if ($dari === 'cust' && in_array($jenis, ['teks', 'foto'], true) && ($pgId = Pengumuman::dibalas($tid, $cid))) {
            $o['meta'] = (array)($o['meta'] ?? []) + ['balas_pengumuman' => $pgId];
        }
        $u = ($dari === 'admin' && !$bot) ? Auth::user() : null;
        $nama = $dari === 'cust' ? mb_substr((string)$c['invoice_name'], 0, 100) : ($bot ? self::namaBot() : ($u ? mb_substr((string)$u['name'], 0, 100) : self::nama()));
        $now = Util::now();
        $row = [
            'thread_id' => $tid, 'customer_id' => $cid, 'dari' => $dari, 'user_id' => $u ? (int)$u['id'] : 0, 'nama' => $nama,
            'isi' => mb_substr($isi, 0, 8000), 'foto' => $foto, 'balas_id' => $balas, 'jenis' => $jenis,
            'meta' => !empty($o['meta']) ? json_encode($o['meta'], JSON_UNESCAPED_UNICODE) : null,
            'reaksi_cust' => '', 'reaksi_admin' => '', 'klien_id' => $klien, 'created_at' => $now,
            'bot_jawab_id' => 0, 'otomatis' => $otomatis ? 1 : 0, 'pengumuman_id' => (int)($o['pengumuman_id'] ?? 0),
        ];
        try { $id = Db::insert('chat_messages', $row); }
        catch (Throwable $e) {
            if ($klien !== null && ($ada = Db::first('SELECT * FROM chat_messages WHERE thread_id = ? AND klien_id = ?', [$tid, $klien]))) return $ada;
            throw $e;
        }
        $ringkas = self::ringkas($row);
        $pengumuman = $jenis === 'pengumuman';
        if ($dari === 'cust') {
            Db::run('UPDATE chat_threads SET unread_admin = COALESCE(unread_admin,0) + 1, unread_cust = 0, cust_baca_id = ?, cust_ketik_at = NULL, cust_aktif_at = ?, last_cust_at = ? WHERE id = ?', [$id, $now, $now, $tid]);
        } elseif ($otomatis) {
            // balasan otomatis / kabar sistem: customer dikabari, tetapi TIDAK dianggap sudah dibalas admin (belum dibaca & email 10 menit tetap jalan)
            Db::run('UPDATE chat_threads SET unread_cust = COALESCE(unread_cust,0) + 1 WHERE id = ?', [$tid]);
        } else {
            // admin (manusia) membalas = semua pesan customer sebelumnya dianggap sudah dibaca, urgent & tanda manual selesai
            Db::run('UPDATE chat_threads SET unread_cust = COALESCE(unread_cust,0) + 1, unread_admin = 0, admin_baca_id = ?, admin_baca_by = ?, admin_baca_at = ?, admin_ketik_at = NULL,
                     admin_balas_at = ?, admin_balas_nama = ?, urgent_at = NULL, manual_unread = 0 WHERE id = ?',
                    [$id, (string)($u['name'] ?? 'Admin'), $now, $now, (string)($u['name'] ?? 'Admin'), $tid]);
            self::tandaiAdminAktif(true);
        }
        // pengumuman tidak mengubah urutan daftar chat admin & tidak memicu email
        if (!$pengumuman) Db::update('chat_threads', ['last_at' => $now, 'last_dari' => $dari, 'last_nama' => mb_substr($nama, 0, 100), 'last_teks' => mb_substr(preg_replace('/\s+/u', ' ', $ringkas), 0, 190)], 'id = :id', ['id' => $tid]);
        self::naik($tid);
        $m = Db::first('SELECT * FROM chat_messages WHERE id = ?', [$id]) ?: $row + ['id' => $id];
        // notifikasi browser (HP / laptop) — dikirim setelah halaman selesai, tidak memperlambat
        if (empty($o['tanpa_push'])) {
            $judul = $dari === 'cust' ? (string)$c['invoice_name'] : self::nama();
            $teks = mb_substr(preg_replace('/\s+/u', ' ', $ringkas), 0, 120);
            register_shutdown_function(static function () use ($dari, $cid, $tid, $judul, $teks): void {
                try {
                    if ($dari === 'cust') Push::keAdmin('💬 ' . $judul, $teks, Util::url('chat', ['t' => $tid]), 'chat-' . $tid);
                    else Push::keCustomer($cid, '💬 ' . $judul, $teks, Util::url('portal/invoices', ['cid' => $cid, 'chat' => 1]), 'chat');
                } catch (Throwable $e) { @error_log('Chat push: ' . $e->getMessage()); }
            });
        }
        // balasan otomatis (kata kunci) — hanya untuk pesan biasa customer, bukan "Tanya soal pesanan" / komplain
        if ($dari === 'cust' && in_array($jenis, ['teks', 'foto'], true) && empty($o['tanpa_bot'])) {
            try { ChatBot::proses($m); } catch (Throwable $e) { @error_log('ChatBot: ' . $e->getMessage()); }
        }
        return $m;
    }

    /** Teks ringkas satu pesan (daftar chat, notifikasi). */
    public static function ringkas(array $m): string
    {
        $isi = (string)$m['isi'];
        $meta = is_array($m['meta'] ?? null) ? $m['meta'] : (json_decode((string)($m['meta'] ?? ''), true) ?: []);
        return match ((string)$m['jenis']) {
            'tanya' => '📦 ' . ($isi !== '' ? $isi : 'Pertanyaan soal pesanan'),
            'bot' => '🤖 ' . $isi,
            'sistem' => $isi,
            'pengumuman' => '📢 ' . ($isi !== '' ? $isi : 'Pengumuman'),
            'kartu' => ChatKartu::ringkas($meta) . ($isi !== '' ? ' · ' . $isi : ''),
            default => (string)$m['foto'] !== '' ? '📷 ' . ($isi !== '' ? $isi : 'Foto') : $isi,
        };
    }

    /**
     * Ambil pesan: setelah id tertentu (baru), sebelum id tertentu (lama, gulir ke atas),
     * atau sebelum $sebelum sampai $sampai (melompat ke pesan yang dikutip / hasil pencarian).
     */
    public static function pesan(int $threadId, int $setelah = 0, int $sebelum = 0, int $batas = 40, int $sampai = 0): array
    {
        $batas = max(1, min(80, $batas));
        if ($sebelum > 0 && $sampai > 0) {
            $rows = Db::all('SELECT * FROM chat_messages WHERE thread_id = ? AND id < ? AND id >= ? ORDER BY id DESC LIMIT 400', [$threadId, $sebelum, $sampai]);
            return array_reverse($rows);
        }
        if ($sebelum > 0) {
            $rows = Db::all('SELECT * FROM chat_messages WHERE thread_id = ? AND id < ? ORDER BY id DESC LIMIT ' . $batas, [$threadId, $sebelum]);
            return array_reverse($rows);
        }
        if ($setelah > 0) return Db::all('SELECT * FROM chat_messages WHERE thread_id = ? AND id > ? ORDER BY id ASC LIMIT 200', [$threadId, $setelah]);
        return array_reverse(Db::all('SELECT * FROM chat_messages WHERE thread_id = ? ORDER BY id DESC LIMIT ' . $batas, [$threadId]));
    }

    /** Nama pengirim seperti yang dilihat $untuk. Customer selalu melihat "MinJi" untuk semua admin (tanpa nama admin asli). */
    public static function namaTampil(array $m, string $untuk): string
    {
        if ((string)$m['dari'] !== 'admin') return (string)$m['nama'];
        if ((string)$m['jenis'] === 'bot') return self::namaBot();
        return $untuk === 'admin' ? ((string)$m['nama'] !== '' ? (string)$m['nama'] : self::nama()) : self::nama();
    }

    /** Bentuk pesan untuk browser. $untuk = 'cust' | 'admin' (menentukan alamat foto & data yang boleh dilihat). */
    public static function format(array $m, string $untuk, array $kutipan = []): array
    {
        $hapus = !empty($m['dihapus_at']);
        $foto = (!$hapus && (string)$m['foto'] !== '')
            ? ($untuk === 'admin' ? Util::url('chat/foto', ['id' => (int)$m['id']]) : Util::url('portal/chat_foto', ['id' => (int)$m['id'], 'cid' => (int)$m['customer_id']]))
            : '';
        $meta = json_decode((string)($m['meta'] ?? ''), true);
        $jenis = (string)$m['jenis'];
        $out = [
            'id' => (int)$m['id'], 'dari' => (string)$m['dari'], 'nama' => self::namaTampil($m, $untuk),
            'isi' => $hapus ? '' : (string)$m['isi'], 'foto' => $foto, 'jenis' => $jenis, 'dihapus' => $hapus,
            'meta' => is_array($meta) ? $meta : null, 'r_c' => (string)$m['reaksi_cust'], 'r_a' => (string)$m['reaksi_admin'],
            'waktu' => (string)$m['created_at'], 'jam' => date('H.i', (int)strtotime((string)$m['created_at'])),
            'tgl' => Util::fmtDate(substr((string)$m['created_at'], 0, 10)), 'balas' => null, 'klien_id' => (string)($m['klien_id'] ?? ''),
            'bot' => $jenis === 'bot', 'otomatis' => !empty($m['otomatis']),
        ];
        if ($untuk === 'admin') {
            // admin melihat siapa yang membalas; pesan customer: sudah dijawab bot?
            $out['oleh'] = $m['dari'] === 'admin' ? ($jenis === 'bot' ? 'Balasan otomatis' : (string)$m['nama']) : '';
            $out['bot_jawab'] = (int)($m['bot_jawab_id'] ?? 0);
        }
        if ((int)$m['balas_id'] > 0) {
            $q = $kutipan[(int)$m['balas_id']] ?? Db::first('SELECT id, dari, nama, isi, foto, jenis, meta, dihapus_at FROM chat_messages WHERE id = ?', [(int)$m['balas_id']]);
            if ($q) {
                $qi = !empty($q['dihapus_at']) ? 'Pesan ditarik' : ((string)$q['isi'] !== '' ? (string)$q['isi'] : ((string)$q['foto'] !== '' ? '📷 Foto' : self::ringkas($q + ['meta' => $q['meta'] ?? null])));
                $out['balas'] = ['id' => (int)$q['id'], 'dari' => (string)$q['dari'], 'nama' => self::namaTampil($q, $untuk), 'isi' => mb_substr($qi, 0, 140)];
            }
        }
        if ($out['jenis'] === 'tanya' && $out['meta']) {
            $tq = Db::first('SELECT id, status, selesai_by, selesai_at FROM chat_tanya WHERE message_id = ?', [(int)$m['id']]);
            if ($tq) $out['meta']['tanya'] = $untuk === 'admin' ? ['id' => (int)$tq['id'], 'status' => (string)$tq['status'], 'oleh' => (string)$tq['selesai_by']]
                                                                : ['status' => (string)$tq['status']];
        }
        if ($out['meta'] && !$hapus && in_array($jenis, ['kartu', 'bot', 'pengumuman'], true)) $out['meta'] = ChatKartu::segarkan($out['meta'], $untuk, (int)$m['customer_id'], (int)$m['id']);
        return $out;
    }

    /** @return list<array> */
    public static function formatBanyak(array $rows, string $untuk): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn($m) => (int)$m['balas_id'], $rows))));
        $q = [];
        if ($ids) foreach (Db::all('SELECT id, dari, nama, isi, foto, jenis, meta, dihapus_at FROM chat_messages WHERE id IN (' . implode(',', $ids) . ')') as $r) $q[(int)$r['id']] = $r;
        return array_map(fn($m) => self::format($m, $untuk, $q), $rows);
    }

    /** Tandai dibaca sampai pesan $sampaiId. */
    public static function baca(int $threadId, string $sisi, int $sampaiId): void
    {
        $t = self::threadById($threadId);
        if (!$t || $sampaiId <= 0) return;
        if ($sisi === 'admin') {
            if ($sampaiId <= (int)$t['admin_baca_id'] && (int)$t['unread_admin'] === 0 && empty($t['manual_unread'])) return;
            $sisa = (int)Db::val("SELECT COUNT(*) FROM chat_messages WHERE thread_id = ? AND dari = 'cust' AND id > ?", [$threadId, $sampaiId], 0);
            $u = Auth::user();
            Db::update('chat_threads', ['admin_baca_id' => max($sampaiId, (int)$t['admin_baca_id']), 'unread_admin' => $sisa, 'manual_unread' => 0,
                'admin_baca_by' => (string)($u['name'] ?? 'Admin'), 'admin_baca_at' => Util::now()], 'id = :id', ['id' => $threadId]);
        } else {
            if ($sampaiId <= (int)$t['cust_baca_id'] && (int)$t['unread_cust'] === 0) return;
            $sisa = (int)Db::val("SELECT COUNT(*) FROM chat_messages WHERE thread_id = ? AND dari = 'admin' AND id > ?", [$threadId, $sampaiId], 0);
            Db::update('chat_threads', ['cust_baca_id' => max($sampaiId, (int)$t['cust_baca_id']), 'unread_cust' => $sisa], 'id = :id', ['id' => $threadId]);
            Pengumuman::tandaiDilihat((int)$t['customer_id'], $sampaiId);
        }
        self::naik($threadId);
    }

    /** "Sedang mengetik…" — paling sering dicatat tiap 3 detik per sisi. */
    public static function ketik(int $threadId, string $sisi, string $nama = ''): void
    {
        $k = 'chat_ketik_' . $sisi . '_' . $threadId;
        if ((int)($_SESSION[$k] ?? 0) > time() - 3) return;
        $_SESSION[$k] = time();
        if ($sisi === 'admin') Db::update('chat_threads', ['admin_ketik_at' => Util::now(), 'admin_ketik_nama' => mb_substr($nama, 0, 100), 'admin_ketik_uid' => (int)Auth::id()], 'id = :id', ['id' => $threadId]);
        else Db::update('chat_threads', ['cust_ketik_at' => Util::now()], 'id = :id', ['id' => $threadId]);
        self::naik($threadId);
    }

    public static function reaksi(int $threadId, int $msgId, string $sisi, string $emoji): void
    {
        if ($emoji !== '' && !in_array($emoji, self::EMOJI, true)) throw new InvalidArgumentException('Reaksi tidak dikenal.');
        $m = Db::first('SELECT id, dihapus_at FROM chat_messages WHERE id = ? AND thread_id = ?', [$msgId, $threadId]);
        if (!$m || !empty($m['dihapus_at'])) throw new RuntimeException('Pesan tidak ditemukan.');
        Db::update('chat_messages', [$sisi === 'admin' ? 'reaksi_admin' : 'reaksi_cust' => $emoji], 'id = :id', ['id' => $msgId]);
        self::naik($threadId);
    }

    /** Admin menarik pesannya sendiri (pesan customer tidak bisa dihapus admin). */
    public static function tarikPesan(int $threadId, int $msgId): void
    {
        $m = Db::first("SELECT * FROM chat_messages WHERE id = ? AND thread_id = ? AND dari = 'admin'", [$msgId, $threadId]);
        if (!$m) throw new RuntimeException('Hanya pesan admin yang bisa ditarik.');
        Db::update('chat_messages', ['dihapus_at' => Util::now()], 'id = :id', ['id' => $msgId]);
        Audit::log('chat_pesan_ditarik', 'chat', $msgId, ['isi' => $m['isi'], 'foto' => $m['foto']], null);
        self::naik($threadId);
    }

    /**
     * Keadaan percakapan untuk jawaban "ada yang baru?".
     * Customer: "MinJi sedang mengetik…" (tanpa nama admin). Admin: customer mengetik, admin LAIN yang sedang mengetik, urgent, tanda manual.
     */
    public static function keadaan(array $t, string $sisi): array
    {
        $now = time();
        $adminKetik = !empty($t['admin_ketik_at']) && strtotime((string)$t['admin_ketik_at']) > $now - 7;
        if ($sisi === 'admin') {
            $ketik = !empty($t['cust_ketik_at']) && strtotime((string)$t['cust_ketik_at']) > $now - 7 ? 'customer' : null;
            $lain = $adminKetik && (int)($t['admin_ketik_uid'] ?? 0) !== (int)Auth::id() ? ((string)$t['admin_ketik_nama'] ?: 'Admin lain') : null;
            return ['versi' => (int)$t['versi'], 'ketik' => $ketik, 'ketik_admin' => $lain, 'baca_lawan' => (int)$t['cust_baca_id'], 'unread' => (int)$t['unread_admin'],
                    'online' => !empty($t['cust_aktif_at']) && strtotime((string)$t['cust_aktif_at']) > $now - 75,
                    'urgent' => !empty($t['urgent_at']), 'manual' => !empty($t['manual_unread']),
                    'balas_at' => (string)($t['admin_balas_at'] ?? ''), 'beres_at' => (string)($t['beres_at'] ?? '')];
        }
        return ['versi' => (int)$t['versi'], 'ketik' => $adminKetik ? self::nama() : null, 'baca_lawan' => (int)$t['admin_baca_id'], 'unread' => (int)$t['unread_cust'],
                'urgent' => !empty($t['urgent_at'])];
    }

    /** Reaksi terbaru untuk pesan yang sedang tampil (supaya perubahan reaksi ikut terlihat). */
    public static function reaksiTerkini(int $threadId): array
    {
        $out = [];
        foreach (Db::all("SELECT id, reaksi_cust, reaksi_admin, dihapus_at FROM chat_messages WHERE thread_id = ? ORDER BY id DESC LIMIT 60", [$threadId]) as $r) {
            $out[(int)$r['id']] = [(string)$r['reaksi_cust'], (string)$r['reaksi_admin'], !empty($r['dihapus_at'])];
        }
        return $out;
    }

    // ------------------------------------------------------------------ menunggu perubahan (long-poll)

    /**
     * Ambil satu "slot tunggu". Hanya sejumlah slot (Pengaturan Chat, bawaan 4) yang boleh menahan permintaan bersamaan,
     * supaya proses hosting tidak habis. @return resource|null
     */
    public static function slot()
    {
        $n = max(1, min(12, (int)Settings::get('chat_slot', '4')));
        $dir = STORAGE_PATH . '/chat/slot';
        try { Util::ensureDir($dir); } catch (Throwable $e) { return null; }
        $mulai = random_int(0, $n - 1);
        for ($i = 0; $i < $n; $i++) {
            $f = @fopen($dir . '/' . (($mulai + $i) % $n) . '.lock', 'c');
            if ($f && flock($f, LOCK_EX | LOCK_NB)) return $f;
            if ($f) fclose($f);
        }
        return null;
    }

    public static function lepasSlot($f): void
    {
        if (is_resource($f)) { @flock($f, LOCK_UN); @fclose($f); }
    }

    /**
     * Tunggu sampai berkas versi berubah dari $kenal (maks. $detik). Murah: hanya membaca berkas kecil, tanpa database.
     * @param array<string,int> $kenal nama berkas versi => versi yang sudah diketahui browser
     */
    public static function tunggu(array $kenal, int $detik): bool
    {
        $akhir = microtime(true) + $detik;
        while (microtime(true) < $akhir) {
            foreach ($kenal as $nama => $v) if (self::versiBerkas($nama) !== $v) return true;
            if (connection_aborted()) return false;
            usleep(700000);
        }
        return false;
    }

    // ------------------------------------------------------------------ foto

    public static function dir(): string { return STORAGE_PATH . '/chat/foto'; }

    /** Simpan foto kiriman chat (ditegakkan, diperkecil ke 1600px, JPEG). @return string path relatif */
    public static function simpanFoto(array $f, int $cid, string $dari): string
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $kode = (int)($f['error'] ?? 0);
            throw new InvalidArgumentException($kode === UPLOAD_ERR_INI_SIZE || $kode === UPLOAD_ERR_FORM_SIZE ? 'Foto terlalu besar.' : 'Foto gagal diunggah (kode ' . $kode . ').');
        }
        if ((int)$f['size'] > self::MAKS_UNGGAH) throw new InvalidArgumentException('Foto terlalu besar (maks. 12 MB).');
        if ($dari === 'cust' && !Batas::boleh('chat-foto:' . $cid, self::FOTO_PER_HARI, 86400)) {
            throw new RuntimeException('Batas kirim foto hari ini sudah tercapai (' . self::FOTO_PER_HARI . ' foto). Coba lagi besok ya.');
        }
        $info = @getimagesize((string)$f['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) throw new InvalidArgumentException('File bukan gambar (JPG/PNG/WEBP).');
        if ($info[0] * $info[1] > 40000000) throw new InvalidArgumentException('Resolusi foto terlalu besar.');
        @ini_set('memory_limit', '256M');
        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg((string)$f['tmp_name']),
            IMAGETYPE_PNG  => @imagecreatefrompng((string)$f['tmp_name']),
            IMAGETYPE_GIF  => @imagecreatefromgif((string)$f['tmp_name']),
            default        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp((string)$f['tmp_name']) : false,
        };
        if (!$src) throw new InvalidArgumentException('Foto tidak bisa dibaca. Coba foto lain.');
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $ex = @exif_read_data((string)$f['tmp_name']);
            $sudut = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
            if ($sudut) { $r = @imagerotate($src, $sudut, 0); if ($r) { imagedestroy($src); $src = $r; } }
        }
        $w = imagesx($src); $h = imagesy($src); $maks = 1600;
        $k = max($w, $h) > $maks ? $maks / max($w, $h) : 1;
        $dst = imagecreatetruecolor(max(1, (int)round($w * $k)), max(1, (int)round($h * $k)));
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
        imagedestroy($src);
        $sub = date('Ym');
        Util::ensureDir(self::dir() . '/' . $sub);
        self::lindungi();
        $nama = $sub . '/' . date('d') . '_' . bin2hex(random_bytes(10)) . '.jpg';
        $ok = imagejpeg($dst, self::dir() . '/' . $nama, 82);
        imagedestroy($dst);
        if (!$ok) throw new RuntimeException('Foto gagal disimpan di server.');
        return $nama;
    }

    private static function lindungi(): void
    {
        $f = STORAGE_PATH . '/chat/.htaccess';
        if (!is_file($f)) @file_put_contents($f, "Require all denied\nDeny from all\n");
    }

    /** Jalur berkas foto yang aman (di dalam folder chat), atau null. */
    public static function berkas(string $rel): ?string
    {
        if ($rel === '' || !preg_match('~^\d{6}/[0-9]{2}_[a-f0-9]{20}\.jpg$~', $rel)) return null;
        $p = self::dir() . '/' . $rel;
        return is_file($p) ? $p : null;
    }

    public static function kirimFoto(string $path): void
    {
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    // ------------------------------------------------------------------ tanya soal pesanan / komplain (#12)

    /** v30: kategori yang masuk akal untuk request barang & pesanan Ready Stock yang belum masuk invoice. */
    public const KATEGORI_SUMBER = ['request' => ['salah', 'jumlah', 'batal', 'lainnya'], 'rs' => ['salah', 'jumlah', 'batal', 'lainnya']];

    /**
     * Invoice & barang customer untuk dipilih di "Tanya soal pesanan" — ditambah (v30) request barang yang masih berjalan
     * dan pesanan Ready Stock yang belum masuk invoice. Barang diurutkan sesuai urutan input.
     */
    public static function dataTanya(int $cid): array
    {
        $out = [];
        foreach (Db::all("SELECT i.id, i.number, i.status, i.shipped_at, i.total, t.name AS trip FROM invoices i LEFT JOIN trips t ON t.id = i.trip_id
                          WHERE i.customer_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL ORDER BY i.id DESC LIMIT 12", [$cid]) as $i) {
            $brg = [];
            foreach (Db::all('SELECT * FROM orders WHERE invoice_id = ? AND deleted_at IS NULL ORDER BY COALESCE(rs,0), ' . OrderRepo::URUT_SQL, [(int)$i['id']]) as $o) {
                [, $lbl] = Jr::statusBarang($o);
                $brg[] = ['id' => (int)$o['id'], 'nama' => (string)$o['item_name'], 'qty' => (int)$o['qty'], 'harga' => (float)$o['unit_price'],
                          'status' => mb_convert_case(mb_strtolower((string)$lbl), MB_CASE_TITLE), 'catatan' => (string)($o['notes'] ?? '')];
            }
            $out[] = ['id' => (int)$i['id'], 'sumber' => 'invoice', 'number' => (string)$i['number'], 'trip' => (string)($i['trip'] ?? ''),
                      'dikirim' => !empty($i['shipped_at']), 'lunas' => (float)$i['total'] > 0 && in_array($i['status'], ['lunas', 'lebih_bayar'], true), 'barang' => $brg];
        }
        // request barang yang masih berjalan (baru / di-follow up / dicari)
        $req = Db::all("SELECT * FROM customer_requests WHERE customer_id = ? AND status IN ('baru','followup','dicari') ORDER BY id ASC LIMIT 30", [$cid]);
        if ($req) {
            $out[] = ['id' => 0, 'sumber' => 'request', 'number' => 'Request barang', 'trip' => count($req) . ' request berjalan', 'dikirim' => false, 'lunas' => false,
                      'barang' => array_map(fn($r) => ['id' => (int)$r['id'], 'nama' => (string)$r['item_name'], 'qty' => max(1, (int)$r['qty']), 'harga' => 0,
                                                       'status' => RequestRepo::STATUS[$r['status']] ?? (string)$r['status'], 'catatan' => (string)$r['notes']], $req)];
        }
        // pesanan Ready Stock yang belum masuk invoice (menunggu konfirmasi admin)
        foreach (Db::all("SELECT * FROM rs_orders WHERE customer_id = ? AND status = 'menunggu_admin' AND COALESCE(invoice_id,0) = 0 ORDER BY id DESC LIMIT 5", [$cid]) as $r) {
            $out[] = ['id' => (int)$r['id'], 'sumber' => 'rs', 'number' => 'Ready Stock ' . $r['kode'], 'trip' => 'menunggu konfirmasi admin', 'dikirim' => false, 'lunas' => false,
                      'barang' => array_map(fn($x) => ['id' => (int)$x['id'], 'nama' => (string)$x['item_name'], 'qty' => (int)$x['qty'], 'harga' => (float)$x['harga'], 'status' => 'Menunggu konfirmasi', 'catatan' => ''],
                                            array_values(array_filter(ReadyStock::items((int)$r['id']), fn($x) => empty($x['batal']))))];
        }
        return $out;
    }

    /** Customer mengirim pertanyaan / komplain soal barang tertentu. Tidak mengubah order apa pun. */
    public static function kirimTanya(int $cid, int $invoiceId, array $orderIds, string $kategori, string $pesan, string $foto, string $klienId, string $sumber = 'invoice'): array
    {
        if (!in_array($sumber, ['invoice', 'request', 'rs'], true)) $sumber = 'invoice';
        if (!isset(self::KATEGORI[$kategori])) throw new InvalidArgumentException('Pilih jenis masalahnya dulu.');
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds), fn($x) => $x > 0)));
        if (!$orderIds) throw new InvalidArgumentException('Centang minimal satu barang yang mau ditanyakan.');
        if (count($orderIds) > 30) throw new InvalidArgumentException('Maksimal 30 barang sekali tanya.');
        $brg = [];
        if ($sumber === 'invoice') {
            $inv = Db::first("SELECT * FROM invoices WHERE id = ? AND customer_id = ? AND status <> 'batal' AND deleted_at IS NULL", [$invoiceId, $cid]);
            if (!$inv) throw new InvalidArgumentException('Pilih invoice-mu dulu.');
            if (in_array($kategori, self::KATEGORI_KIRIM, true) && empty($inv['shipped_at'])) throw new InvalidArgumentException('Jenis masalah ini untuk pesanan yang sudah dikirim.');
            foreach (Db::all('SELECT * FROM orders WHERE invoice_id = ? AND deleted_at IS NULL AND id IN (' . implode(',', $orderIds) . ') ORDER BY ' . OrderRepo::URUT_SQL, [$invoiceId]) as $o) {
                [, $lbl] = Jr::statusBarang($o);
                $brg[] = ['id' => (int)$o['id'], 'nama' => (string)$o['item_name'], 'qty' => (int)$o['qty'], 'harga' => (float)$o['unit_price'],
                          'status' => mb_convert_case(mb_strtolower((string)$lbl), MB_CASE_TITLE)];
            }
            $number = (string)$inv['number']; $dikirim = !empty($inv['shipped_at']); $refId = $invoiceId;
        } else {
            if (!in_array($kategori, self::KATEGORI_SUMBER[$sumber], true)) throw new InvalidArgumentException('Jenis masalah itu tidak berlaku di sini.');
            if ($sumber === 'request') {
                foreach (Db::all("SELECT * FROM customer_requests WHERE customer_id = ? AND id IN (" . implode(',', $orderIds) . ') ORDER BY id', [$cid]) as $r) {
                    $brg[] = ['id' => (int)$r['id'], 'nama' => (string)$r['item_name'], 'qty' => max(1, (int)$r['qty']), 'harga' => 0, 'status' => RequestRepo::STATUS[$r['status']] ?? (string)$r['status']];
                }
                $number = 'Request barang'; $refId = 0;
            } else {
                $rs = Db::first('SELECT * FROM rs_orders WHERE id = ? AND customer_id = ?', [$invoiceId, $cid]);
                if (!$rs) throw new InvalidArgumentException('Pesanan Ready Stock tidak ditemukan.');
                foreach (ReadyStock::items((int)$rs['id']) as $x) if (in_array((int)$x['id'], $orderIds, true)) $brg[] = ['id' => (int)$x['id'], 'nama' => (string)$x['item_name'], 'qty' => (int)$x['qty'], 'harga' => (float)$x['harga'], 'status' => 'Menunggu konfirmasi'];
                $number = 'Ready Stock ' . $rs['kode']; $refId = (int)$rs['id'];
            }
            $invoiceId = 0; $dikirim = false;
        }
        if (!$brg) throw new InvalidArgumentException('Barang tidak ditemukan.');
        // satu barang yang masih "sedang ditanyakan" tidak bisa ditanyakan lagi (cegah pesan kembar)
        foreach (Db::all("SELECT order_ids FROM chat_tanya WHERE customer_id = ? AND invoice_id = ? AND COALESCE(sumber,'invoice') = ? AND COALESCE(ref_id,0) = ? AND status = 'buka'",
                         [$cid, $invoiceId, $sumber, $sumber === 'invoice' ? 0 : $refId]) as $q) {
            $sudah = array_intersect($orderIds, array_map('intval', json_decode((string)$q['order_ids'], true) ?: []));
            if ($sudah) throw new RuntimeException('Barang yang kamu pilih masih sedang ditanyakan ke admin. Tunggu balasan admin dulu ya.');
        }
        $meta = ['invoice_id' => $invoiceId, 'sumber' => $sumber, 'ref_id' => $refId, 'number' => $number, 'kategori' => $kategori, 'kategori_label' => self::KATEGORI[$kategori],
                 'dikirim' => $dikirim, 'barang' => $brg];
        $m = self::kirim(['cid' => $cid, 'dari' => 'cust', 'isi' => $pesan, 'foto' => $foto, 'jenis' => 'tanya', 'meta' => $meta, 'klien_id' => $klienId]);
        if (!Db::val('SELECT COUNT(*) FROM chat_tanya WHERE message_id = ?', [(int)$m['id']], 0)) {
            Db::insert('chat_tanya', ['thread_id' => (int)$m['thread_id'], 'message_id' => (int)$m['id'], 'customer_id' => $cid, 'invoice_id' => $invoiceId,
                'kategori' => $kategori, 'order_ids' => json_encode(array_column($brg, 'id')), 'status' => 'buka', 'created_at' => Util::now(),
                'sumber' => $sumber, 'ref_id' => $sumber === 'invoice' ? 0 : $refId]);
            Audit::log('chat_tanya', $sumber === 'invoice' ? 'invoice' : ($sumber === 'rs' ? 'rs_order' : 'customer'), $sumber === 'invoice' ? $invoiceId : ($sumber === 'rs' ? $refId : $cid), null,
                ['kategori' => $kategori, 'barang' => array_column($brg, 'nama')], 'Customer bertanya/komplain lewat chat');
        }
        if ($sumber === 'rs') Db::update('chat_threads', ['label_rs_at' => Util::now()], 'id = :id', ['id' => (int)$m['thread_id']]);
        return $m;
    }

    /** Barang yang sedang ditanyakan (status buka) — untuk tanda "sedang ditanyakan". @return int[] id order */
    public static function sedangDitanya(int $cid): array
    {
        $ids = [];
        foreach (Db::all("SELECT order_ids, sumber, ref_id FROM chat_tanya WHERE customer_id = ? AND status = 'buka'", [$cid]) as $q) {
            $awal = in_array((string)$q['sumber'], ['request', 'rs'], true) ? $q['sumber'] . ':' : '';
            foreach (json_decode((string)$q['order_ids'], true) ?: [] as $x) $ids[] = $awal === '' ? (int)$x : $awal . (int)$x;
        }
        return array_values(array_unique($ids));
    }

    public static function selesaiTanya(int $id, bool $selesai): void
    {
        $q = Db::first('SELECT * FROM chat_tanya WHERE id = ?', [$id]);
        if (!$q) throw new RuntimeException('Pertanyaan tidak ditemukan.');
        $u = Auth::user();
        Db::update('chat_tanya', $selesai ? ['status' => 'selesai', 'selesai_by' => (string)($u['name'] ?? 'Admin'), 'selesai_at' => Util::now()]
                                          : ['status' => 'buka', 'selesai_by' => null, 'selesai_at' => null], 'id = :id', ['id' => $id]);
        Audit::log($selesai ? 'chat_tanya_selesai' : 'chat_tanya_dibuka', 'invoice', (int)$q['invoice_id'], null, ['tanya_id' => $id]);
        self::naik((int)$q['thread_id']);
    }

    // ------------------------------------------------------------------ admin

    /**
     * Daftar percakapan untuk admin. Urutan: ⚡ URGENT (sampai dibalas admin) → belum dibaca / ditandai belum dibaca → terbaru.
     */
    public static function daftar(string $cari = '', int $batas = 60, bool $belumSaja = false): array
    {
        $w = ['t.last_at IS NOT NULL']; $a = [];
        if ($belumSaja) $w[] = '(t.unread_admin > 0 OR t.manual_unread = 1 OR t.urgent_at IS NOT NULL)';
        if ($cari !== '') {
            $l = '%' . strtr(mb_strtolower($cari), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $digit = preg_replace('/\D+/', '', $cari);
            $w[] = "(LOWER(c.invoice_name) LIKE ? ESCAPE '!' OR LOWER(c.tiktok) LIKE ? ESCAPE '!' OR LOWER(c.code) LIKE ? ESCAPE '!'" . (strlen($digit) >= 4 ? ' OR c.wa LIKE ?' : '') . ')';
            array_push($a, $l, $l, $l);
            if (strlen($digit) >= 4) $a[] = '%' . preg_replace('/^(62|0)/', '', $digit) . '%';
        }
        $rows = Db::all('SELECT t.id, t.customer_id, t.last_at, t.last_dari, t.last_nama, t.last_teks, t.unread_admin, t.cust_aktif_at, t.cust_ketik_at, t.versi,
                                t.urgent_at, t.manual_unread, t.manual_by, t.admin_baca_id, t.admin_balas_at, t.admin_balas_nama, t.label_rs_at, t.admin_ketik_at, t.admin_ketik_nama, t.admin_ketik_uid,
                                c.invoice_name, c.code, c.wa, c.prio_tier,
                                (SELECT COUNT(*) FROM chat_tanya q WHERE q.thread_id = t.id AND q.status = \'buka\') AS tanya_buka
                         FROM chat_threads t JOIN customers c ON c.id = t.customer_id
                         WHERE ' . implode(' AND ', $w) . ' ORDER BY (t.urgent_at IS NOT NULL) DESC, (t.unread_admin > 0 OR t.manual_unread = 1) DESC, t.last_at DESC LIMIT ' . max(1, min(200, $batas)), $a);
        // percakapan belum dibaca yang SEMUA pesannya sudah dijawab bot → "🤖 Sudah dijawab otomatis"
        $tanpaBot = [];
        $belum = array_filter($rows, fn($r) => (int)$r['unread_admin'] > 0);
        if ($belum) {
            foreach ($belum as $r) {
                $tanpaBot[(int)$r['id']] = (int)Db::val("SELECT COUNT(*) FROM chat_messages WHERE thread_id = ? AND dari = 'cust' AND id > ? AND COALESCE(bot_jawab_id,0) = 0 AND jenis <> 'sistem'",
                    [(int)$r['id'], (int)$r['admin_baca_id']], 0);
            }
        }
        $now = time(); $saya = (int)Auth::id();
        return array_map(function ($r) use ($now, $tanpaBot, $saya) {
            $id = (int)$r['id'];
            $dariAdmin = $r['last_dari'] === 'admin';
            return [
                'id' => $id, 'cid' => (int)$r['customer_id'], 'nama' => (string)$r['invoice_name'], 'kode' => (string)$r['code'],
                'teks' => (string)$r['last_teks'], 'dari' => (string)$r['last_dari'], 'oleh' => $dariAdmin ? explode(' ', trim((string)$r['last_nama']))[0] : '', 'waktu' => (string)$r['last_at'],
                'jam' => substr((string)$r['last_at'], 0, 10) === Util::today() ? date('H.i', (int)strtotime((string)$r['last_at'])) : Util::fmtDate(substr((string)$r['last_at'], 0, 10)),
                'unread' => (int)$r['unread_admin'], 'tanya' => (int)$r['tanya_buka'],
                'urgent' => !empty($r['urgent_at']), 'manual' => !empty($r['manual_unread']), 'manual_by' => (string)($r['manual_by'] ?? ''),
                'bot' => (int)$r['unread_admin'] > 0 && isset($tanpaBot[$id]) && $tanpaBot[$id] === 0,
                'rs' => !empty($r['label_rs_at']) && strtotime((string)$r['label_rs_at']) > $now - 14 * 86400,
                'balas_oleh' => explode(' ', trim((string)($r['admin_balas_nama'] ?? '')))[0],
                'online' => !empty($r['cust_aktif_at']) && strtotime((string)$r['cust_aktif_at']) > $now - 75,
                'ketik' => !empty($r['cust_ketik_at']) && strtotime((string)$r['cust_ketik_at']) > $now - 7,
                // "Najla sedang memproses" — admin lain sedang mengetik di percakapan ini (cegah dua admin membalas bersamaan)
                'proses' => !empty($r['admin_ketik_at']) && strtotime((string)$r['admin_ketik_at']) > $now - 12 && (int)$r['admin_ketik_uid'] !== $saya ? explode(' ', trim((string)$r['admin_ketik_nama']))[0] : '',
            ];
        }, $rows);
    }

    /** Jumlah percakapan yang perlu perhatian admin (belum dibaca, ditandai belum dibaca, atau urgent). */
    public static function jumlahBelumDibaca(): int
    {
        try { return (int)Db::val('SELECT COUNT(*) FROM chat_threads WHERE unread_admin > 0 OR manual_unread = 1 OR urgent_at IS NOT NULL', [], 0); }
        catch (Throwable $e) {
            try { return (int)Db::val('SELECT COUNT(*) FROM chat_threads WHERE unread_admin > 0', [], 0); } catch (Throwable $e2) { return 0; }
        }
    }

    /** #8 Tandai belum dibaca (terlihat oleh semua admin, tercatat siapa). Tidak mengubah "Dilihat" di sisi customer & tidak memicu email. */
    public static function tandaiBelum(int $threadId): void
    {
        $t = self::threadById($threadId);
        if (!$t) throw new RuntimeException('Percakapan tidak ditemukan.');
        Db::update('chat_threads', ['manual_unread' => 1, 'manual_by' => Auth::name(), 'manual_at' => Util::now()], 'id = :id', ['id' => $threadId]);
        Audit::log('chat_tandai_belum', 'chat', $threadId, null, ['customer_id' => (int)$t['customer_id']], 'Ditandai belum dibaca');
        self::naik($threadId);
    }

    /** #3 "Tandai beres" — pesan yang sudah dijawab bot dianggap selesai ditangani (dibaca), tanpa harus mengetik balasan. */
    public static function beres(int $threadId): void
    {
        $t = self::threadById($threadId);
        if (!$t) throw new RuntimeException('Percakapan tidak ditemukan.');
        $maks = (int)Db::val("SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE thread_id = ? AND dari = 'cust'", [$threadId], 0);
        Db::update('chat_threads', ['unread_admin' => 0, 'manual_unread' => 0, 'urgent_at' => null, 'admin_baca_id' => max($maks, (int)$t['admin_baca_id']),
            'admin_baca_by' => Auth::name(), 'admin_baca_at' => Util::now(), 'beres_at' => Util::now(), 'beres_by' => Auth::name()], 'id = :id', ['id' => $threadId]);
        Audit::log('chat_beres', 'chat', $threadId, null, ['customer_id' => (int)$t['customer_id']], 'Ditandai beres (sudah dijawab otomatis)');
        self::naik($threadId);
    }

    /**
     * #1 ⚡ Urgent dari customer. Email ke admin maks. 1x per 3 jam per customer; tekan lagi dalam 3 jam → tidak ada email,
     * customer melihat "Admin sudah diberi tahu". Percakapan tetap di paling atas daftar admin sampai admin membalas.
     * @return array{email:bool,sudah:bool}
     */
    public static function urgent(int $cid, string $klienId = ''): array
    {
        $t = self::thread($cid);
        if (!$t) throw new RuntimeException('Percakapan tidak bisa dibuat.');
        $tid = (int)$t['id'];
        if (!empty($t['urgent_email_at']) && strtotime((string)$t['urgent_email_at']) > time() - 3 * 3600) {
            if (empty($t['urgent_at'])) { Db::update('chat_threads', ['urgent_at' => Util::now()], 'id = :id', ['id' => $tid]); self::naik($tid); }
            return ['email' => false, 'sudah' => true];
        }
        // kunci atomik: dua ketukan bersamaan → hanya satu email
        $n = Db::run('UPDATE chat_threads SET urgent_email_at = ?, urgent_at = ? WHERE id = ? AND (urgent_email_at IS NULL OR urgent_email_at < ?)',
                     [Util::now(), Util::now(), $tid, date('Y-m-d H:i:s', time() - 3 * 3600)])->rowCount();
        if (!$n) return ['email' => false, 'sudah' => true];
        self::kirim(['cid' => $cid, 'dari' => 'cust', 'jenis' => 'sistem', 'isi' => '⚡ URGENT — minta admin segera membalas', 'klien_id' => $klienId, 'tanpa_bot' => true]);
        Db::update('chat_threads', ['urgent_at' => Util::now()], 'id = :id', ['id' => $tid]);
        $c = CustomerRepo::find($cid) ?: [];
        try { Notif::urgentChat($cid, $tid); } catch (Throwable $e) { @error_log('Urgent chat: ' . $e->getMessage()); }
        register_shutdown_function(static function () use ($c, $tid): void {
            try { Push::keAdmin('⚡ URGENT · ' . (string)($c['invoice_name'] ?? 'Customer'), 'Minta admin segera membalas chat', Util::url('chat', ['t' => $tid]), 'urgent-' . $tid); }
            catch (Throwable $e) {}
            try { Mailer::prosesAntrean(6); } catch (Throwable $e) {}
        });
        Audit::log('chat_urgent', 'chat', $tid, null, ['customer_id' => $cid], 'Customer menandai chat URGENT');
        return ['email' => true, 'sudah' => false];
    }

    /** #23 Cari di isi riwayat chat (admin). */
    public static function cari(string $q, int $batas = 40): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];
        $l = '%' . strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $rows = Db::all("SELECT m.id, m.thread_id, m.isi, m.dari, m.nama, m.jenis, m.created_at, c.invoice_name FROM chat_messages m JOIN customers c ON c.id = m.customer_id
                         WHERE m.dihapus_at IS NULL AND m.jenis <> 'pengumuman' AND LOWER(m.isi) LIKE ? ESCAPE '!' ORDER BY m.id DESC LIMIT " . max(1, min(100, $batas)), [$l]);
        return array_map(function ($r) use ($q) {
            $isi = preg_replace('/\s+/u', ' ', (string)$r['isi']);
            $pos = mb_stripos($isi, $q);
            $awal = max(0, ($pos === false ? 0 : $pos) - 40);
            return ['id' => (int)$r['id'], 't' => (int)$r['thread_id'], 'nama' => (string)$r['invoice_name'],
                    'dari' => $r['dari'] === 'admin' ? ($r['jenis'] === 'bot' ? '🤖' : explode(' ', trim((string)$r['nama']))[0]) : '',
                    'cuplikan' => ($awal > 0 ? '…' : '') . mb_substr($isi, $awal, 120), 'jam' => Util::fmtDateTime((string)$r['created_at'])];
        }, $rows);
    }

    /** #22 Catatan internal customer (hanya admin) — memakai kolom Catatan di data customer (satu tempat, tidak dobel). */
    public static function simpanCatatan(int $cid, string $teks): void
    {
        $c = CustomerRepo::find($cid);
        if (!$c) throw new RuntimeException('Customer tidak ditemukan.');
        $teks = mb_substr(trim(str_replace("\r\n", "\n", $teks)), 0, 2000);
        if ($teks === (string)($c['notes'] ?? '')) return;
        Db::update('customers', ['notes' => $teks], 'id = :id', ['id' => $cid]);
        Audit::log('customer_catatan', 'customer', $cid, ['notes' => $c['notes']], ['notes' => $teks], 'Catatan internal (dari chat)');
    }

    /** Data customer di samping percakapan (admin). */
    public static function infoCustomer(int $cid): array
    {
        $c = CustomerRepo::find($cid) ?: [];
        $inv = Db::all("SELECT id, number, status, total, paid, balance, shipped_at, ship_method FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 6", [$cid]);
        $out = [
            'id' => $cid, 'nama' => (string)($c['invoice_name'] ?? ''), 'kode' => (string)($c['code'] ?? ''), 'wa' => Util::phonePretty((string)($c['wa'] ?? '')),
            'kota' => trim((string)($c['city'] ?? '')), 'tiktok' => (string)($c['tiktok'] ?? ''), 'url' => Util::url('customers/view', ['id' => $cid]),
            'catatan' => (string)($c['notes'] ?? ''),
            'invoice' => array_map(fn($i) => ['id' => (int)$i['id'], 'number' => (string)$i['number'], 'url' => Util::url('invoices/view', ['id' => (int)$i['id']]),
                'status' => Util::statusLabel((string)$i['status']), 'total' => Util::rp($i['total']), 'sisa' => (float)$i['balance'] > 0.5 ? Util::rp($i['balance']) : '',
                'kirim' => $i['shipped_at'] ? 'Sudah dikirim' : KirimRepo::label((string)$i['ship_method'], '')], $inv),
            'tanya' => Db::all("SELECT id, kategori, invoice_id, created_at FROM chat_tanya WHERE customer_id = ? AND status = 'buka' ORDER BY id DESC", [$cid]),
        ];
        try { $out['kebiasaan'] = KebiasaanBayar::untuk($cid); } catch (Throwable $e) { $out['kebiasaan'] = null; }
        try { $out['foto_packing'] = ChatKartu::fotoPackingKomplain($cid); } catch (Throwable $e) { $out['foto_packing'] = []; }
        return $out;
    }

    /** Pekerjaan latar harian. Foto & riwayat chat TIDAK pernah dihapus otomatis (data customer); hanya merapikan status mengetik yang usang. */
    public static function bersihkan(): int
    {
        if (Settings::get('chat_bersih_tgl', '') === Util::today()) return 0;
        Settings::set('chat_bersih_tgl', Util::today());
        try { return Db::run('UPDATE chat_threads SET cust_ketik_at = NULL, admin_ketik_at = NULL WHERE cust_ketik_at < ? OR admin_ketik_at < ?',
                             [date('Y-m-d H:i:s', time() - 3600), date('Y-m-d H:i:s', time() - 3600)])->rowCount(); }
        catch (Throwable $e) { return 0; }
    }
}
