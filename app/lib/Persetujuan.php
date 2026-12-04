<?php
/**
 * Persetujuan (v30 #17) — sistem "maker–checker" untuk aksi bernilai / berisiko.
 *
 *  A. KHUSUS OWNER  : rekening/QRIS, akun & hak admin, backup/keamanan/HTTPS/kode login, ekspor data customer (Persetujuan::hanyaOwner()).
 *  B. PERLU SETUJU  : daftar AKSI di bawah. Admin non-Owner → pengajuan disimpan; data asli TIDAK berubah sampai Owner menyetujui.
 *                     Saat disetujui, aksi aslinya dijalankan PERSIS seperti yang diajukan (kode yang sama — tidak ada logika ganda),
 *                     dengan catatan audit "disetujui dari pengajuan #N (nama)". Kedaluwarsa otomatis setelah 3 hari.
 *  C. BEBAS (tercatat): kerja harian (Tulis cepat, packing, centang belanja, cocokkan mutasi, chat, dst.) — tetap tercatat di Audit Log.
 *
 * Per admin & per aksi bisa diatur: dilarang / perlu persetujuan / langsung boleh (Akun Admin). Owner selalu langsung boleh.
 */
class Persetujuan
{
    /** kode => [label, keterangan, field yang boleh diubah Owner saat "Ubah & setujui" (post key => label)] */
    public const AKSI = [
        'bayar_batal'    => ['Batalkan pembayaran', 'Void / hapus pembayaran yang sudah tercatat', []],
        'bayar_manual'   => ['Pembayaran manual tanpa mutasi bank', 'Catat pembayaran yang tidak terhubung mutasi bank (selain bukti bayar yang nominalnya persis)', ['amount' => 'Nominal']],
        'refund'         => ['Refund', 'Kembalikan uang lebih bayar / refund ke customer', ['amount' => 'Nominal']],
        'saldo_manual'   => ['Saldo / store credit manual', 'Menambah / mengurangi saldo customer secara manual', ['amount' => 'Nominal']],
        'diskon'         => ['Diskon invoice di atas batas', 'Diskon admin per invoice melebihi batas (atur di bawah)', ['discount' => 'Diskon']],
        'harga_ubah'     => ['Ubah harga setelah invoice dikirim', 'Mengubah harga barang di invoice yang sudah dikirim ke customer', ['unit_price' => 'Harga satuan']],
        'invoice_batal'  => ['Batal / hapus invoice yang sudah dibayar', 'Membatalkan atau menghapus invoice yang punya pembayaran', []],
        'customer_gabung'=> ['Gabungkan customer', 'Menyatukan dua data customer', []],
        'customer_wa'    => ['Ganti nomor WA / reset PIN customer', 'Mengubah nomor WhatsApp utama atau mereset PIN portal', []],
        'voucher'        => ['Voucher (menu Voucher)', 'Membuat / mengubah / menghapus voucher', []],
        'voucher_chat'   => ['Beri voucher via chat', 'Voucher dadakan / compliment dari jendela chat', ['nilai' => 'Nilai', 'min' => 'Minimal belanja', 'hari' => 'Berlaku (hari)', 'pesan' => 'Pesan']],
        'poin_manual'    => ['Poin manual', 'Menambah / mengurangi poin customer secara manual', ['poin' => 'Poin']],
        'pengeluaran'    => ['Pengeluaran di atas batas', 'Mencatat / mengubah pengeluaran melebihi batas (atur di bawah)', ['amount' => 'Nominal']],
        'barang_dibeli'  => ['Ubah barang yang sudah dibeli', 'Hapus, kurangi jumlah di bawah yang sudah dibeli, tandai tidak ada, atau pindah barang yang sudah dibeli', []],
        'oper'           => ['Oper barang (sudah dibeli / invoice sudah dibayar)', 'Memindahkan barang ke customer lain bila barangnya sudah dibeli atau invoicenya sudah ada pembayaran', []],
        'broadcast'      => ['Pengumuman (broadcast)', 'Mengirim pengumuman ke banyak customer lewat chat', []],
    ];
    public const MODE = ['dilarang' => 'Dilarang', 'setuju' => 'Perlu persetujuan Owner', 'boleh' => 'Langsung boleh'];
    public const STATUS = ['menunggu' => '⏳ Menunggu', 'diproses' => 'Diproses', 'disetujui' => '✅ Disetujui', 'ditolak' => '❌ Ditolak',
                           'batal' => 'Dibatalkan', 'kedaluwarsa' => '⌛ Kedaluwarsa', 'gagal' => '⚠️ Gagal dijalankan'];
    public const HARI_KEDALUWARSA = 3;

    /** Pengajuan yang sedang dijalankan setelah disetujui (selama ini, semua pemeriksaan persetujuan dilewati). */
    public static ?array $replay = null;
    /** Jawaban JSON PERTAMA dari aksi yang dijalankan (jawaban berikutnya dari blok catch diabaikan). */
    public static $jsonPertama = null;

    // ------------------------------------------------------------------ aturan

    public static function batasDiskon(): float { return max(0, (float)Settings::get('setuju_diskon_min', '25000')); }
    public static function batasPengeluaran(): float { return max(0, (float)Settings::get('setuju_pengeluaran_min', '500000')); }

    /** Aturan satu admin (aksi => mode). Bawaan admin non-Owner: semua "perlu persetujuan". */
    public static function aturan(array $u): array
    {
        $j = json_decode((string)($u['aturan_setuju'] ?? ''), true);
        $out = [];
        foreach (array_keys(self::AKSI) as $k) {
            $m = is_array($j) ? (string)($j[$k] ?? '') : '';
            $out[$k] = isset(self::MODE[$m]) ? $m : 'setuju';
        }
        return $out;
    }

    /** Mode aksi untuk admin yang sedang login: 'boleh' | 'setuju' | 'dilarang'. */
    public static function boleh(string $aksi, ?array $u = null): string
    {
        if (self::$replay !== null) return 'boleh';
        $u = $u ?? Auth::user();
        if (!$u) return 'dilarang';
        if (($u['role'] ?? '') === 'owner') return 'boleh';
        return self::aturan($u)[$aksi] ?? 'setuju';
    }

    /** Kategori A: hanya Owner. Admin lain mendapat pesan jelas (halaman / JSON). */
    public static function hanyaOwner(string $apa = 'Bagian ini'): void
    {
        if (Auth::isOwner() || self::$replay !== null) return;
        $pesan = $apa . ' hanya bisa diubah oleh Owner.';
        if (self::ajax()) Util::json(['ok' => false, 'pesan' => $pesan], 403);
        Util::flash('error', e($pesan));
        Util::back(Util::url('dashboard'));
    }

    private static function ajax(): bool
    {
        return (string)($_POST['ajax'] ?? $_GET['ajax'] ?? '') === '1' || (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== ''
            || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    /**
     * Gerbang aksi berisiko. Dipanggil di awal aksi (SEBELUM data diubah).
     *  - boleh    → kembali (aksi berjalan biasa)
     *  - dilarang → berhenti dengan pesan
     *  - setuju   → pengajuan disimpan (data tidak berubah), berhenti dengan pesan "⏳ Diajukan ke Owner"
     * @param array $info judul, ringkasan, nominal, alasan, sebelum, sesudah, ref_type, ref_id, customer_id, invoice_id, kembali (url)
     */
    public static function minta(string $aksi, array $info): void
    {
        $mode = self::boleh($aksi);
        if ($mode === 'boleh') return;
        if ($mode === 'dilarang') {
            $pesan = 'Kamu tidak diizinkan: ' . (self::AKSI[$aksi][0] ?? $aksi) . '. Minta Owner melakukannya.';
            if (self::ajax()) Util::json(['ok' => false, 'pesan' => $pesan, 'dilarang' => true], 403);
            Util::flash('error', e($pesan));
            Util::back((string)($info['kembali'] ?? Util::url('dashboard')));
        }
        // isian diperiksa dulu (dijalankan percobaan lalu dibatalkan) supaya Owner tidak menerima pengajuan yang pasti gagal
        if (isset($info['coba']) && is_callable($info['coba'])) {
            $coba = $info['coba']; unset($info['coba']);
            $sudahTx = Db::pdo()->inTransaction();
            if (!$sudahTx) Db::begin();
            try { $coba(); } finally { if (!$sudahTx && Db::pdo()->inTransaction()) Db::rollback(); }
        }
        unset($info['coba']);
        $id = self::ajukan($aksi, $info);
        $pesan = '⏳ Diajukan ke Owner (pengajuan #' . $id . '): ' . (string)($info['judul'] ?? self::AKSI[$aksi][0] ?? $aksi) . '. Data belum berubah sampai disetujui.';
        if (self::ajax()) Util::json(['ok' => false, 'diajukan' => true, 'persetujuan_id' => $id, 'pesan' => $pesan]);
        Util::flash('info', e($pesan));
        Util::back((string)($info['kembali'] ?? Util::url('persetujuan')));
    }

    /** Simpan pengajuan (tanpa menjalankan apa pun). Pengajuan kembar yang masih menunggu tidak dibuat dua kali. @return int id */
    public static function ajukan(string $aksi, array $info, ?string $rute = null, ?array $post = null, ?array $get = null): int
    {
        $rute = $rute ?? (string)($_GET['r'] ?? '');
        $post = $post ?? $_POST;
        $get = $get ?? $_GET;
        unset($post['_csrf'], $get['_csrf']);
        $u = Auth::user() ?: [];
        $sidik = hash('sha256', $aksi . '|' . $rute . '|' . json_encode($post) . '|' . json_encode($get) . '|' . (int)($u['id'] ?? 0));
        $ada = (int)Db::val("SELECT id FROM persetujuan WHERE sidik = ? AND status = 'menunggu' LIMIT 1", [$sidik], 0);
        if ($ada) return $ada;
        $j = fn($v) => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE);
        $now = Util::now();
        $id = Db::insert('persetujuan', [
            'aksi' => $aksi, 'judul' => mb_substr((string)($info['judul'] ?? self::AKSI[$aksi][0] ?? $aksi), 0, 190),
            'ringkasan' => (string)($info['ringkasan'] ?? ''), 'nominal' => (float)($info['nominal'] ?? 0), 'alasan' => mb_substr(trim((string)($info['alasan'] ?? '')), 0, 1000),
            'sebelum' => $j($info['sebelum'] ?? null), 'sesudah' => $j($info['sesudah'] ?? null),
            'rute' => mb_substr($rute, 0, 80), 'post' => json_encode($post, JSON_UNESCAPED_UNICODE), 'get_json' => json_encode($get, JSON_UNESCAPED_UNICODE), 'sidik' => $sidik,
            'ref_type' => (string)($info['ref_type'] ?? ''), 'ref_id' => (int)($info['ref_id'] ?? 0), 'customer_id' => (int)($info['customer_id'] ?? 0), 'invoice_id' => (int)($info['invoice_id'] ?? 0),
            'diajukan_uid' => (int)($u['id'] ?? 0), 'diajukan_nama' => (string)($u['name'] ?? 'Admin'), 'status' => 'menunggu', 'dilihat_pengaju' => 0,
            'created_at' => $now, 'expires_at' => date('Y-m-d H:i:s', time() + self::HARI_KEDALUWARSA * 86400), 'updated_at' => $now,
        ]);
        Audit::log('persetujuan_diajukan', 'persetujuan', $id, null, ['aksi' => $aksi, 'judul' => $info['judul'] ?? '', 'nominal' => $info['nominal'] ?? 0], (string)($info['alasan'] ?? ''));
        self::kabariOwner($id);
        return $id;
    }

    private static function kabariOwner(int $id): void
    {
        $p = self::find($id);
        if (!$p) return;
        $owner = array_map(fn($r) => (int)$r['id'], Db::all("SELECT id FROM users WHERE role = 'owner' AND active = 1"));
        $judul = '⏳ Persetujuan: ' . $p['judul'];
        $isi = $p['diajukan_nama'] . ((float)$p['nominal'] > 0 ? ' · ' . Util::rp($p['nominal']) : '') . ($p['alasan'] !== '' ? ' · ' . $p['alasan'] : '');
        register_shutdown_function(static function () use ($owner, $judul, $isi, $id): void {
            try { Push::keUser($owner, $judul, $isi, Util::url('persetujuan', ['id' => $id]), 'setuju-' . $id); } catch (Throwable $e) {}
        });
        try { Notif::persetujuanBaru($p); } catch (Throwable $e) { @error_log('Notif persetujuan: ' . $e->getMessage()); }
    }

    public static function find(int $id): ?array { return Db::first('SELECT * FROM persetujuan WHERE id = ?', [$id]); }

    public static function jumlahMenunggu(): int
    {
        try { return (int)Db::val("SELECT COUNT(*) FROM persetujuan WHERE status = 'menunggu'", [], 0); } catch (Throwable $e) { return 0; }
    }

    /** Pengajuan milik admin ini yang sudah diputus tetapi belum ia lihat. */
    public static function jumlahKabarPengaju(int $uid): int
    {
        try { return (int)Db::val("SELECT COUNT(*) FROM persetujuan WHERE diajukan_uid = ? AND dilihat_pengaju = 0 AND status IN ('disetujui','ditolak','kedaluwarsa','gagal')", [$uid], 0); }
        catch (Throwable $e) { return 0; }
    }

    /** Tanda "⏳ Diajukan … oleh Najla" untuk data yang sedang menunggu. @return array<int,string> ref_id => teks */
    public static function menungguUntuk(string $refType, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        $out = [];
        try {
            foreach (Db::all("SELECT ref_id, judul, diajukan_nama FROM persetujuan WHERE status = 'menunggu' AND ref_type = ? AND ref_id IN (" . implode(',', $ids) . ') ORDER BY id', [$refType]) as $r) {
                $out[(int)$r['ref_id']] = '⏳ ' . $r['judul'] . ' — diajukan ' . explode(' ', trim((string)$r['diajukan_nama']))[0];
            }
        } catch (Throwable $e) {}
        return $out;
    }

    /** Pengajuan yang masih menunggu untuk satu invoice / customer (kotak "⏳ Menunggu persetujuan" di halaman itu). */
    public static function menungguDi(string $kolom, int $id): array
    {
        if (!in_array($kolom, ['invoice_id', 'customer_id'], true) || $id <= 0) return [];
        try { return Db::all("SELECT id, judul, diajukan_nama, created_at FROM persetujuan WHERE status = 'menunggu' AND $kolom = ? ORDER BY id DESC LIMIT 10", [$id]); }
        catch (Throwable $e) { return []; }
    }

    // ------------------------------------------------------------------ keputusan Owner

    /**
     * Setujui → jalankan aksi aslinya (rute + data yang diajukan, ditambah perubahan Owner bila "Ubah & setujui").
     * Kunci atomik: dua klik / dua Owner bersamaan → hanya satu yang menjalankan.
     * @return array{ok:bool,pesan:string}
     */
    public static function setujui(int $id, array $ubah = [], string $catatan = ''): array
    {
        if (!Auth::isOwner()) throw new RuntimeException('Hanya Owner yang bisa menyetujui.');
        $n = Db::run("UPDATE persetujuan SET status = 'diproses', updated_at = ? WHERE id = ? AND status = 'menunggu' AND expires_at > ?", [Util::now(), $id, Util::now()])->rowCount();
        if (!$n) {
            $p = self::find($id);
            throw new RuntimeException($p ? 'Pengajuan ini sudah ' . strip_tags(self::STATUS[$p['status']] ?? $p['status']) . '.' : 'Pengajuan tidak ditemukan.');
        }
        $p = self::find($id);
        $post = json_decode((string)$p['post'], true) ?: [];
        $boleh = self::AKSI[$p['aksi']][2] ?? [];
        $diubah = [];
        foreach ($ubah as $k => $v) {
            if (!isset($boleh[$k])) continue;
            if ((string)($post[$k] ?? '') !== (string)$v) { $diubah[$k] = ['dari' => $post[$k] ?? '', 'ke' => $v]; $post[$k] = $v; }
        }
        $hasil = self::jalankan($p, $post);
        $status = $hasil['ok'] ? 'disetujui' : 'gagal';
        Db::update('persetujuan', ['status' => $status, 'diputus_uid' => (int)Auth::id(), 'diputus_nama' => Auth::name(), 'diputus_at' => Util::now(),
            'catatan' => mb_substr(trim($catatan . ($diubah ? ' [diubah Owner: ' . json_encode($diubah, JSON_UNESCAPED_UNICODE) . ']' : '')), 0, 2000),
            'hasil' => mb_substr($hasil['pesan'], 0, 2000), 'dilihat_pengaju' => 0, 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        Audit::log($hasil['ok'] ? 'persetujuan_disetujui' : 'persetujuan_gagal', 'persetujuan', $id, null, ['aksi' => $p['aksi'], 'diubah' => $diubah, 'hasil' => $hasil['pesan']], $catatan);
        self::kabariPengaju($id);
        return $hasil;
    }

    public static function tolak(int $id, string $catatan): void
    {
        if (!Auth::isOwner()) throw new RuntimeException('Hanya Owner yang bisa menolak.');
        if (trim($catatan) === '') throw new InvalidArgumentException('Tulis alasan penolakan (dibaca admin yang mengajukan).');
        $n = Db::run("UPDATE persetujuan SET status = 'ditolak', diputus_uid = ?, diputus_nama = ?, diputus_at = ?, catatan = ?, dilihat_pengaju = 0, updated_at = ? WHERE id = ? AND status = 'menunggu'",
            [(int)Auth::id(), Auth::name(), Util::now(), mb_substr(trim($catatan), 0, 2000), Util::now(), $id])->rowCount();
        if (!$n) throw new RuntimeException('Pengajuan ini sudah diputus sebelumnya.');
        Audit::log('persetujuan_ditolak', 'persetujuan', $id, null, null, $catatan);
        self::kabariPengaju($id);
    }

    /** Admin membatalkan pengajuannya sendiri. */
    public static function batal(int $id): void
    {
        $n = Db::run("UPDATE persetujuan SET status = 'batal', updated_at = ?, dilihat_pengaju = 1 WHERE id = ? AND status = 'menunggu' AND diajukan_uid = ?", [Util::now(), $id, (int)Auth::id()])->rowCount();
        if (!$n) throw new RuntimeException('Pengajuan tidak bisa dibatalkan (mungkin sudah diputus).');
        Audit::log('persetujuan_batal', 'persetujuan', $id);
    }

    /** Dipanggil dari Jadwal: pengajuan lebih dari 3 hari otomatis kedaluwarsa (data tetap tidak berubah). */
    public static function kedaluwarsakan(): int
    {
        try {
            return Db::run("UPDATE persetujuan SET status = 'kedaluwarsa', dilihat_pengaju = 0, updated_at = ? WHERE status = 'menunggu' AND expires_at <= ?", [Util::now(), Util::now()])->rowCount();
        } catch (Throwable $e) { return 0; }
    }

    private static function kabariPengaju(int $id): void
    {
        $p = self::find($id);
        if (!$p || !(int)$p['diajukan_uid']) return;
        $uid = (int)$p['diajukan_uid'];
        $judul = strip_tags(self::STATUS[$p['status']] ?? $p['status']) . ': ' . $p['judul'];
        register_shutdown_function(static function () use ($uid, $judul, $id): void {
            try { Push::keUser([$uid], $judul, 'Lihat di menu Persetujuan', Util::url('persetujuan', ['tab' => 'saya']), 'setuju-hasil-' . $id); } catch (Throwable $e) {}
        });
    }

    // ------------------------------------------------------------------ menjalankan aksi asli

    /**
     * Jalankan aksi asli dengan data yang diajukan. Util::redirect / back / json melempar PersetujuanSelesai selama ini,
     * jadi aksi berjalan sampai selesai lalu kembali ke sini (tidak keluar dari halaman Persetujuan).
     */
    private static function jalankan(array $p, array $post): array
    {
        $rute = trim(preg_replace('/[^a-zA-Z0-9_\/-]/', '', (string)$p['rute']), '/');
        [$mod, $aksi] = array_pad(explode('/', $rute, 2), 2, 'index');
        $mod = strtolower($mod); $aksi = str_replace(['-', '/'], '_', strtolower($aksi ?: 'index'));
        $file = APP_PATH . '/modules/' . $mod . '.php';
        $fn = 'act_' . $mod . '_' . $aksi;
        if ($mod === '' || !is_file($file)) return ['ok' => false, 'pesan' => 'Rute aksi tidak dikenal: ' . $rute];
        require_once $file;
        if (!function_exists($fn)) return ['ok' => false, 'pesan' => 'Aksi tidak ditemukan: ' . $fn];
        $simpan = [$_POST, $_GET, $_REQUEST, $_FILES, $_SERVER['REQUEST_METHOD'] ?? 'GET'];
        $get = json_decode((string)$p['get_json'], true) ?: [];
        $_POST = $post; $_GET = $get; $_REQUEST = $get + $post; $_FILES = []; $_SERVER['REQUEST_METHOD'] = 'POST';
        $flashAwal = count((array)($_SESSION['flash'] ?? []));
        self::$replay = $p; self::$jsonPertama = null;
        $lvl = ob_get_level();
        ob_start();   // halaman yang mungkin dicetak aksi (mis. formulir setelah blok try) dibuang
        Audit::$catatan = 'disetujui dari pengajuan #' . (int)$p['id'] . ' (' . $p['diajukan_nama'] . ')';
        $hasil = ['jenis' => 'selesai', 'data' => null]; $err = '';
        try { $fn(); }
        catch (PersetujuanSelesai $s) { $hasil = ['jenis' => $s->jenis, 'data' => $s->data]; }
        catch (Throwable $e) { $err = $e->getMessage(); @error_log('Persetujuan #' . $p['id'] . ': ' . $e->getMessage()); }
        finally {
            self::$replay = null; Audit::$catatan = '';
            while (ob_get_level() > $lvl) ob_end_clean();
            [$_POST, $_GET, $_REQUEST, $_FILES, $_SERVER['REQUEST_METHOD']] = $simpan;
        }
        $flash = array_slice((array)($_SESSION['flash'] ?? []), $flashAwal);
        if ($flash) $_SESSION['flash'] = array_slice((array)$_SESSION['flash'], 0, $flashAwal);
        $teks = trim(implode(' ', array_map(fn($f) => strip_tags((string)$f['msg']), $flash)));
        if (self::$jsonPertama !== null) { $hasil = ['jenis' => 'json', 'data' => self::$jsonPertama]; self::$jsonPertama = null; }
        if ($err !== '' && !str_contains($err, PersetujuanSelesai::PENANDA)) return ['ok' => false, 'pesan' => $err];
        if ($hasil['jenis'] === 'json') {
            $d = (array)$hasil['data'];
            $ok = !empty($d['ok']);
            return ['ok' => $ok, 'pesan' => (string)($d['pesan'] ?? $d['msg'] ?? $d['error'] ?? ($ok ? 'Berhasil dijalankan.' : 'Gagal.'))];
        }
        $gagal = (bool)array_filter($flash, fn($f) => in_array($f['type'] ?? '', ['error', 'danger'], true));
        return ['ok' => !$gagal, 'pesan' => $teks !== '' ? $teks : ($gagal ? 'Gagal.' : 'Berhasil dijalankan.')];
    }
}

/** Dilempar Util::redirect/back/json selama aksi persetujuan dijalankan (bukan error). */
class PersetujuanSelesai extends RuntimeException
{
    public const PENANDA = '[aksi-persetujuan-selesai]';
    public function __construct(public string $jenis, public $data = null) { parent::__construct(self::PENANDA . ' ' . $jenis); }
}
