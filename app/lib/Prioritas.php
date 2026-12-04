<?php
/**
 * Prioritas (v1.9.2) — tag customer PRIORITAS berdasarkan total belanja. HANYA terlihat admin (halaman operasional):
 * tidak pernah tampil di portal customer, gambar / PDF invoice, atau pesan WhatsApp.
 *
 * Pengaturan (tabel settings):
 *   prioritas_aktif   '1' / '0'
 *   prioritas_tiers   JSON [{"nama":"Prioritas","ambang":2000000}, ...] — ambang dipilih sendiri, boleh lebih dari satu tingkat
 *   prioritas_dasar   'nilai' (nilai barang di invoice) | 'dibayar' (yang sudah dibayar)
 *   prioritas_periode 'semua' (sejak awal pencatatan) | '90' (90 hari terakhir) | 'trip' (trip yang dibuka)
 *   prioritas_min_trip syarat minimal ikut N trip (0 = tanpa syarat)
 * Tingkat tersimpan di customers.prio_tier / prio_rank / prio_total dan diperbarui otomatis tiap invoice dihitung ulang.
 * Manual: customers.prio_manual = 'ya' (dipaksa prioritas) | 'tidak' (dikeluarkan) | '' (otomatis).
 * customers.belanja_awal = belanja sebelum memakai website (diisi manual, ikut dihitung bila periode = semua).
 */
class Prioritas
{
    public const DASAR = ['nilai' => 'Nilai barang di invoice', 'dibayar' => 'Hanya yang sudah dibayar'];
    public const PERIODE = ['semua' => 'Sejak awal pencatatan', '90' => '90 hari terakhir', 'trip' => 'Trip yang sedang dibuka'];

    public static function aktif(): bool { return Settings::bool('prioritas_aktif', false); }
    public static function dasar(): string { $v = Settings::get('prioritas_dasar', 'nilai'); return isset(self::DASAR[$v]) ? $v : 'nilai'; }
    public static function periode(): string { $v = Settings::get('prioritas_periode', 'semua'); return isset(self::PERIODE[$v]) ? $v : 'semua'; }
    public static function minTrip(): int { return max(0, Settings::int('prioritas_min_trip', 0)); }

    /** @return array<int,array{nama:string,ambang:int}> urut dari ambang terkecil */
    public static function tiers(): array
    {
        $j = json_decode(Settings::get('prioritas_tiers', ''), true);
        $out = [];
        foreach ((array)$j as $t) {
            $n = trim((string)($t['nama'] ?? '')); $a = (int)($t['ambang'] ?? 0);
            if ($n !== '' && $a > 0) $out[] = ['nama' => mb_substr($n, 0, 30), 'ambang' => $a];
        }
        usort($out, fn($x, $y) => $x['ambang'] <=> $y['ambang']);
        return $out;
    }

    /** Validasi & simpan pengaturan. @throws InvalidArgumentException */
    public static function simpan(array $in): int
    {
        $nama = (array)($in['tier_nama'] ?? []); $amb = (array)($in['tier_ambang'] ?? []);
        $tiers = []; $pakai = [];
        foreach ($nama as $i => $n) {
            $n = trim((string)$n); $a = (int)Util::parseNum($amb[$i] ?? 0);
            if ($n === '' && $a <= 0) continue;                                      // baris kosong dilewati
            if ($n === '') throw new InvalidArgumentException('Beri nama untuk tingkat dengan ambang ' . Util::rp($a) . '.');
            if ($a < 1) throw new InvalidArgumentException('Ambang untuk "' . $n . '" harus lebih dari Rp 0.');
            if (isset($pakai[$a])) throw new InvalidArgumentException('Dua tingkat memakai ambang yang sama (' . Util::rp($a) . ').');
            $pakai[$a] = true; $tiers[] = ['nama' => mb_substr($n, 0, 30), 'ambang' => $a];
        }
        $aktif = !empty($in['aktif']);
        if ($aktif && !$tiers) throw new InvalidArgumentException('Isi minimal satu tingkat (nama dan ambang) sebelum menyalakan Prioritas.');
        usort($tiers, fn($x, $y) => $x['ambang'] <=> $y['ambang']);
        $dasar = isset(self::DASAR[(string)($in['dasar'] ?? '')]) ? (string)$in['dasar'] : 'nilai';
        $periode = isset(self::PERIODE[(string)($in['periode'] ?? '')]) ? (string)$in['periode'] : 'semua';
        $minTrip = max(0, min(50, (int)($in['min_trip'] ?? 0)));
        $lama = ['aktif' => self::aktif(), 'tiers' => self::tiers(), 'dasar' => self::dasar(), 'periode' => self::periode(), 'min_trip' => self::minTrip()];
        Settings::setMany(['prioritas_aktif' => $aktif ? '1' : '0', 'prioritas_tiers' => json_encode($tiers, JSON_UNESCAPED_UNICODE),
            'prioritas_dasar' => $dasar, 'prioritas_periode' => $periode, 'prioritas_min_trip' => (string)$minTrip]);
        Audit::log('prioritas_pengaturan', 'settings', 'prioritas', $lama, ['aktif' => $aktif, 'tiers' => $tiers, 'dasar' => $dasar, 'periode' => $periode, 'min_trip' => $minTrip]);
        return $aktif ? self::selaraskanSemua() : 0;
    }

    /** Potongan SQL total belanja per customer (kolom: id, total, trips). Argumen: dasar, periode. */
    private static function sqlTotal(string $dasar, string $periode, array &$args): string
    {
        $basis = $dasar === 'dibayar' ? '(CASE WHEN i.paid > i.total THEN i.total WHEN i.paid < 0 THEN 0 ELSE i.paid END)' : 'i.item_total';
        $on = "i.customer_id = c.id AND i.deleted_at IS NULL AND i.status <> 'batal'";
        if ($periode === '90') { $on .= ' AND i.created_at >= ?'; $args[] = date('Y-m-d H:i:s', time() - 90 * 86400); }
        elseif ($periode === 'trip') { $on .= ' AND i.trip_id = ?'; $args[] = TripKerja::id(); }
        return "SELECT c.id, c.prio_tier, c.prio_rank, c.prio_total, c.prio_manual, c.belanja_awal, COALESCE(SUM($basis), 0) AS total,
                       COUNT(DISTINCT CASE WHEN i.item_total > 0 THEN COALESCE(i.trip_id, 0) END) AS trips
                FROM customers c LEFT JOIN invoices i ON $on
                WHERE (c.merged_into IS NULL OR c.merged_into = 0)";
    }

    /** Tingkat [rank, nama] untuk satu total. rank 0 = bukan prioritas. */
    public static function tingkat(float $total, int $trips, array $tiers, int $minTrip, string $manual = ''): array
    {
        $rank = 0; $nama = '';
        if (!($minTrip > 0 && $trips < $minTrip)) {
            foreach ($tiers as $i => $t) if ($total + 0.5 >= $t['ambang']) { $rank = $i + 1; $nama = $t['nama']; }
        }
        if ($manual === 'ya' && $rank === 0 && $tiers) { $rank = 1; $nama = $tiers[0]['nama']; }
        if ($manual === 'tidak') { $rank = 0; $nama = ''; }
        return [$rank, $nama];
    }

    /** Hitung ulang satu customer; catat perubahan tingkat. @return array [rank, nama, total] */
    public static function selaraskan(int $customerId): ?array
    {
        if ($customerId <= 0 || !self::aktif()) return null;
        $args = [];
        $r = Db::first(self::sqlTotal(self::dasar(), self::periode(), $args) . ' AND c.id = ? GROUP BY c.id, c.prio_tier, c.prio_rank, c.prio_total, c.prio_manual, c.belanja_awal', array_merge($args, [$customerId]));
        if (!$r) return null;
        return self::terapkan($r);
    }

    private static function terapkan(array $r): array
    {
        $total = (float)$r['total'] + (self::periode() === 'semua' ? (float)($r['belanja_awal'] ?? 0) : 0.0);
        [$rank, $nama] = self::tingkat($total, (int)$r['trips'], self::tiers(), self::minTrip(), (string)($r['prio_manual'] ?? ''));
        if ((int)$r['prio_rank'] !== $rank || (string)$r['prio_tier'] !== $nama || abs((float)($r['prio_total'] ?? -1) - $total) > 0.5) {
            Db::update('customers', ['prio_tier' => $nama, 'prio_rank' => $rank, 'prio_total' => $total], 'id = :id', ['id' => (int)$r['id']]);
            if ((string)$r['prio_tier'] !== $nama) {
                Db::insert('prioritas_log', ['customer_id' => (int)$r['id'], 'dari' => (string)$r['prio_tier'], 'ke' => $nama, 'total' => $total,
                    'alasan' => (string)($r['prio_manual'] ?? '') === 'ya' ? 'dipaksa admin' : ((string)($r['prio_manual'] ?? '') === 'tidak' ? 'dikeluarkan admin' : 'total belanja'),
                    'created_at' => Util::now()]);
            }
        }
        return [$rank, $nama, $total];
    }

    /** Hitung ulang SEMUA customer. @return int jumlah customer prioritas sesudahnya */
    public static function selaraskanSemua(): int
    {
        $args = [];
        $rows = Db::all(self::sqlTotal(self::dasar(), self::periode(), $args) . ' GROUP BY c.id, c.prio_tier, c.prio_rank, c.prio_total, c.prio_manual, c.belanja_awal', $args);
        $n = 0;
        Db::transaction(function () use ($rows, &$n) {
            foreach ($rows as $r) { [$rank] = self::terapkan($r); if ($rank > 0) $n++; }
        });
        // customer yang sudah digabung tidak pernah jadi prioritas
        Db::run('UPDATE customers SET prio_rank = 0, prio_tier = ? WHERE merged_into > 0 AND (prio_rank <> 0 OR prio_tier <> ?)', ['', '']);
        return $n;
    }

    /** Simulasi (tanpa menyimpan): berapa customer di tiap ambang. @param int[] $ambang @return array{total:int,per:array,tertinggi:float,median:float} */
    public static function simulasi(array $ambang, string $dasar, string $periode, int $minTrip): array
    {
        $args = [];
        $rows = Db::all(self::sqlTotal(isset(self::DASAR[$dasar]) ? $dasar : 'nilai', isset(self::PERIODE[$periode]) ? $periode : 'semua', $args) . ' GROUP BY c.id, c.prio_tier, c.prio_rank, c.prio_total, c.prio_manual, c.belanja_awal', $args);
        $totals = [];
        foreach ($rows as $r) {
            $t = (float)$r['total'] + ($periode === 'semua' ? (float)($r['belanja_awal'] ?? 0) : 0.0);
            if ($t <= 0) continue;
            $totals[] = ['t' => $t, 'trips' => (int)$r['trips']];
        }
        $per = [];
        foreach ($ambang as $a) {
            $a = (int)$a; if ($a < 1) continue;
            $per[$a] = count(array_filter($totals, fn($x) => $x['t'] + 0.5 >= $a && !($minTrip > 0 && $x['trips'] < $minTrip)));
        }
        $vals = array_column($totals, 't'); sort($vals);
        $med = $vals ? $vals[(int)floor((count($vals) - 1) / 2)] : 0.0;
        return ['total' => count($totals), 'per' => $per, 'tertinggi' => $vals ? (float)end($vals) : 0.0, 'median' => (float)$med];
    }

    /** Atur manual: '' otomatis | 'ya' paksa prioritas | 'tidak' keluarkan. Plus belanja_awal. */
    public static function atur(int $customerId, string $mode, ?float $belanjaAwal = null): void
    {
        if (!in_array($mode, ['', 'ya', 'tidak'], true)) throw new InvalidArgumentException('Pilihan tidak dikenal.');
        $c = CustomerRepo::find($customerId);
        if (!$c || (int)($c['merged_into'] ?? 0) > 0) throw new RuntimeException('Customer tidak ditemukan.');
        $row = ['prio_manual' => $mode];
        if ($belanjaAwal !== null) $row['belanja_awal'] = max(0.0, Util::idr($belanjaAwal));
        Db::update('customers', $row, 'id = :id', ['id' => $customerId]);
        Audit::log('prioritas_atur', 'customer', $customerId, ['prio_manual' => $c['prio_manual'] ?? '', 'belanja_awal' => $c['belanja_awal'] ?? 0], $row, 'Prioritas diatur manual');
        self::selaraskan($customerId);
    }

    /** Lencana untuk halaman ADMIN (kosong bila fitur mati / bukan prioritas). Tidak dipakai di portal, PDF, atau pesan. */
    public static function lencana(array $row): string
    {
        if ((int)($row['prio_rank'] ?? 0) < 1 || !self::aktif()) return '';
        $kls = ['b-oranye', 'b-ungu', 'b-merah'][min(2, max(0, (int)$row['prio_rank'] - 1))];
        return ' <span class="badge ' . $kls . '" title="Customer prioritas — hanya terlihat admin">⭐ ' . Util::e((string)$row['prio_tier']) . '</span>';
    }
}
