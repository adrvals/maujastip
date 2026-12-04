<?php
/**
 * TripKerja (v41) — "Buku Trip" yang sedang dibuka admin.
 *
 * Setiap trip berdiri di bukunya sendiri. Seluruh halaman kerja (Dashboard, Kalkulator, Tulis Cepat, Order, Invoice,
 * Blast, Request, Daftar Belanja, Stok Lebih, Packing, Pengiriman, CO Shopee, Mutasi Bank, Bukti Bayar, Pembayaran,
 * Saldo Refund, Pengeluaran, Kurs, Laporan) 100% mengikuti Buku Trip yang sedang aktif.
 * Pilihan Buku Trip disimpan di sesi & database per-admin agar saat login ulang tidak pernah melompat sendiri ke trip lain.
 * Dilengkapi cache sesi & memori (v41) agar perpindahan antar menu selalu instan (0 query berulang).
 */
class TripKerja
{
    private static ?int $memId = null;
    private static ?array $memPilihan = null;

    /** ID trip yang sedang dibuka (0 = tanpa trip). */
    public static function id(): int
    {
        if (self::$memId !== null) return self::$memId;
        $pilih = isset($_SESSION['kerja_trip']) ? (int)$_SESSION['kerja_trip'] : null;
        if ($pilih !== null) {
            if ($pilih === 0 || TripRepo::find($pilih)) {
                return self::$memId = $pilih;
            }
            unset($_SESSION['kerja_trip']);
        }
        // Cek pilihan terakhir admin yang tersimpan di database (agar saat baru login tidak lompat ke trip lain)
        $uid = (int)Auth::id();
        if ($uid > 0) {
            $simpanan = Settings::get('buku_trip_aktif_' . $uid, '');
            if ($simpanan !== '') {
                $idSimpan = (int)$simpanan;
                if ($idSimpan === 0 || TripRepo::find($idSimpan)) {
                    $_SESSION['kerja_trip'] = $idSimpan;
                    return self::$memId = $idSimpan;
                }
            }
        }
        $def = TripRepo::bawaan();
        $_SESSION['kerja_trip'] = $def;
        return self::$memId = $def;
    }

    public static function trip(): ?array { return TripRepo::find(self::id()); }

    /** Sedang melihat trip yang masih berjalan (bukan buku lama)? */
    public static function berjalan(): bool
    {
        $t = self::trip();
        if ($t) return TripRepo::berjalanKah($t);
        return !TripRepo::bawaan();
    }

    /** Pilih trip yang dibuka & kunci di sesi serta preferensi admin. */
    public static function pilih(int $id): void
    {
        self::$memId = $id;
        self::$memPilihan = null;
        $_SESSION['kerja_trip'] = $id;
        unset($_SESSION['_nav_badge_v32'], $_SESSION['_nav_badge_v40'], $_SESSION['_kalk_cache_v40'], $_SESSION['_trip_pilihan_v41']);
        $uid = (int)Auth::id();
        if ($uid > 0) {
            try { Settings::set('buku_trip_aktif_' . $uid, (string)$id); } catch (Throwable $e) {}
        }
    }

    public static function lupakan(): void
    {
        self::$memId = null;
        self::$memPilihan = null;
        unset($_SESSION['kerja_trip'], $_SESSION['_nav_badge_v32'], $_SESSION['_nav_badge_v40'], $_SESSION['_kalk_cache_v40'], $_SESSION['_trip_pilihan_v41']);
    }

    /** Potongan SQL "kolom trip = trip yang dibuka". Contoh: [$sql, $args] = TripKerja::sql('i.trip_id'). */
    public static function sql(string $kolom, ?int $id = null): array
    {
        return [$kolom . ' = ?', [$id ?? self::id()]];
    }

    /** Trip tujuan data baru: selalu mengikuti Buku Trip yang sedang dibuka bila ada, kalau tidak trip berjalan bawaan. */
    public static function untukBaru(): int
    {
        $id = self::id();
        if ($id > 0 && TripRepo::find($id)) return $id;
        return TripRepo::bawaan();
    }

    /** Pilihan untuk dropdown: trip berjalan dulu, lalu yang ditutup; plus "Tanpa trip" bila ada isinya atau sedang dipilih. */
    public static function pilihan(): array
    {
        if (self::$memPilihan !== null) return self::$memPilihan;
        $out = [];
        foreach (TripRepo::semua() as $t) $out[] = ['id' => (int)$t['id'], 'nama' => (string)$t['name'], 'jalan' => TripRepo::berjalanKah($t)];

        // Cache pengecekan 8 tabel "Tanpa trip" selama 60 detik di sesi agar tidak menjalankan 8 query di setiap klik menu
        $cache0 = $_SESSION['_trip_pilihan_v41'] ?? null;
        if (is_array($cache0) && ($cache0['t'] ?? 0) >= time() - 60 && isset($cache0['ada0'])) {
            $ada0 = (bool)$cache0['ada0'];
        } else {
            $ada0 = false;
            foreach (['invoices' => "trip_id = 0 AND deleted_at IS NULL AND status <> 'batal'", 'orders' => 'trip_id = 0 AND deleted_at IS NULL',
                      'payments' => 'trip_id = 0', 'bank_transactions' => 'trip_id = 0', 'customer_requests' => 'trip_id = 0',
                      'payment_proofs' => 'trip_id = 0', 'shopee_checkouts' => 'trip_id = 0', 'expenses' => 'trip_id = 0'] as $tbl => $kond) {
                if (Db::val("SELECT 1 FROM $tbl WHERE $kond LIMIT 1", [], 0)) { $ada0 = true; break; }
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_trip_pilihan_v41'] = ['t' => time(), 'ada0' => $ada0];
            }
        }
        if ($ada0 || self::id() === 0) $out[] = ['id' => 0, 'nama' => 'Tanpa trip', 'jalan' => false];
        return self::$memPilihan = $out;
    }

    /** Nama untuk ditampilkan. */
    public static function nama(): string
    {
        $t = self::trip();
        return $t ? (string)$t['name'] : 'Tanpa trip';
    }

    /** Modul yang menampilkan bilah "Buku trip" otomatis di atas halamannya. */
    public const MODUL = [
        'dashboard', 'kalkulator', 'orders', 'invoices', 'blast', 'requests',
        'packing', 'stoklebih', 'kirim', 'shipping', 'shopee', 'bank',
        'bukti', 'payments', 'refund', 'expenses', 'rates', 'reports',
    ];

    /**
     * Pengingat: pekerjaan yang masih menggantung di BUKU LAIN untuk halaman ini.
     * @return array<int,array{id:int,nama:string,n:int}>
     */
    public static function menggantung(string $mod): array
    {
        $sql = match ($mod) {
            'requests' => "SELECT COALESCE(trip_id,0) AS t, COUNT(*) AS n FROM customer_requests WHERE status IN ('baru','followup') GROUP BY COALESCE(trip_id,0)",
            'bukti'    => "SELECT COALESCE(trip_id,0) AS t, COUNT(*) AS n FROM payment_proofs WHERE status = 'menunggu' GROUP BY COALESCE(trip_id,0)",
            'bank'     => "SELECT COALESCE(trip_id,0) AS t, COUNT(*) AS n FROM bank_transactions WHERE status = 'unmatched' AND direction = 'CR' GROUP BY COALESCE(trip_id,0)",
            default    => '',
        };
        if ($sql === '') return [];
        $nama = [0 => 'Tanpa trip'];
        foreach (TripRepo::semua() as $t) $nama[(int)$t['id']] = (string)$t['name'];
        $out = [];
        foreach (Db::all($sql) as $r) {
            if ((int)$r['t'] === self::id() || (int)$r['n'] < 1) continue;
            $out[] = ['id' => (int)$r['t'], 'nama' => $nama[(int)$r['t']] ?? ('Trip #' . (int)$r['t']), 'n' => (int)$r['n']];
        }
        return $out;
    }

    /** HTML bilah Buku trip (dipasang oleh layout admin). */
    public static function bar(string $kembali, string $mod = ''): string
    {
        $id = self::id(); $t = self::trip(); $jalan = self::berjalan();
        $h = '<div class="buku-trip' . ($jalan ? '' : ' lama') . '"><span class="bt-label">📒 Buku trip</span>';
        $h .= '<form method="get" action="' . Util::e(Util::url('')) . '" class="bt-form"><input type="hidden" name="r" value="trip/pilih"><input type="hidden" name="kembali" value="' . Util::e($kembali) . '">';
        $h .= '<select name="id" onchange="this.form.submit()" aria-label="Pilih trip">';
        $pil = self::pilihan();
        foreach ($pil as $p) {
            $h .= '<option value="' . (int)$p['id'] . '"' . ((int)$p['id'] === $id ? ' selected' : '') . '>' . Util::e(($p['jalan'] ? '● ' : '') . $p['nama'] . ($p['jalan'] ? ' (berjalan)' : ($p['id'] ? ' (ditutup)' : ''))) . '</option>';
        }
        if (!$pil) $h .= '<option value="0" selected>Belum ada trip</option>';
        $h .= '</select><noscript><button class="btn sm">Buka</button></noscript></form>';
        if (!$jalan) {
            $h .= '<span class="bt-info">Kamu sedang membuka <b>buku lama</b>. Seluruh halaman &amp; kalkulator mengikuti trip ini.</span>';
            $jalanId = TripRepo::bawaan();
            if ($jalanId && $jalanId !== $id) $h .= ' <a class="bt-balik" href="' . Util::e(Util::url('trip/pilih', ['id' => $jalanId, 'kembali' => $kembali])) . '">Kembali ke trip berjalan</a>';
        } elseif (!$t && !TripRepo::bawaan()) {
            $h .= '<span class="bt-info">Belum ada trip berjalan. Buat trip baru di Pengaturan › Trip; halaman ini kosong sampai ada.</span>';
        }
        $gantung = self::menggantung($mod);
        if ($gantung) {
            $label = ['requests' => 'request belum selesai', 'bukti' => 'bukti menunggu dicek', 'bank' => 'mutasi belum dicocokkan'][$mod] ?? 'antrean';
            $h .= '<div class="bt-lain">Masih ada di buku lain: ';
            $bagian = [];
            foreach ($gantung as $g) $bagian[] = '<a href="' . Util::e(Util::url('trip/pilih', ['id' => $g['id'], 'kembali' => $kembali])) . '">' . Util::e($g['nama']) . '</a> (' . (int)$g['n'] . ' ' . $label . ')';
            $h .= implode(' · ', $bagian) . '</div>';
        }
        return $h . '</div>';
    }
}
