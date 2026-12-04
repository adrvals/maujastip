<?php
/**
 * Belanja - satu-satunya tempat yang menentukan apa arti "sudah dibeli" untuk sebuah barang.
 *
 * Sejak v1.7.11 sebuah baris barang mencatat BERAPA pcs yang sudah dibeli (orders.bought_qty),
 * bukan sekadar sudah/belum. Akibatnya:
 *   - qty dinaikkan setelah barang dibeli  → selisihnya muncul lagi di Daftar belanja ("kurang N pcs")
 *   - qty diturunkan / barang dihapus setelah dibeli → selisihnya masuk laporan Stok lebih
 *
 * Semua potongan SQL di sini aman untuk MySQL/MariaDB maupun SQLite.
 * bought_qty NULL pada baris yang bought_at-nya terisi dianggap "dibeli penuh" (data sebelum v1.7.11).
 *
 * v1.9.2: SATU definisi "kebutuhan" (butuh) dipakai di mana-mana — Order, Daftar belanja, Packing, Invoice, Stok lebih.
 *   butuh = 0 bila barang dihapus / tidak tersedia / dikeluarkan dari invoice / ditandai KOSONG di Packing,
 *   butuh = qty_available bila ditandai KURANG di Packing, selain itu = qty pesanan.
 * Jadi keputusan di Packing otomatis ikut menggeser persen belanja, "kurang N pcs", dan stok lebih.
 */
class Belanja
{
    /** Potongan SQL: jumlah pcs yang masih DIBUTUHKAN customer untuk satu baris (lihat penjelasan di atas). */
    public static function butuhSql(string $a = 'o'): string
    {
        return "(CASE WHEN $a.deleted_at IS NOT NULL OR COALESCE($a.tidak_ada, 0) = 1 OR COALESCE($a.takeout, 0) = 1 OR $a.status = 'kosong' THEN 0"
             . " WHEN $a.status = 'kurang' THEN (CASE WHEN COALESCE($a.qty_available, 0) > $a.qty THEN $a.qty ELSE COALESCE($a.qty_available, 0) END)"
             . " ELSE $a.qty END)";
    }

    /** Padanan PHP dari butuhSql(). */
    public static function butuh(array $o): int
    {
        $qty = max(0, (int)($o['qty'] ?? 0));
        if (!empty($o['deleted_at']) || !empty($o['tidak_ada']) || !empty($o['takeout'])) return 0;
        $st = (string)($o['status'] ?? '');
        if ($st === 'kosong') return 0;
        if ($st === 'kurang') return max(0, min($qty, (int)($o['qty_available'] ?? 0)));
        return $qty;
    }

    /** Baris sudah dibeli SEMUA pcs yang dibutuhkan. */
    public static function sudahSql(string $a = 'o'): string
    {
        $b = self::butuhSql($a);
        return "($a.bought_at IS NOT NULL AND $b > 0 AND COALESCE($a.bought_qty, $a.qty) >= $b)";
    }

    /** Baris masih ada pcs yang harus dibeli (belum ditandai sama sekali, atau baru dibeli sebagian). */
    public static function belumSql(string $a = 'o'): string
    {
        $b = self::butuhSql($a);
        return "(COALESCE($a.rs, 0) = 0 AND $b > 0 AND ($a.bought_at IS NULL OR COALESCE($a.bought_qty, $a.qty) < $b))";   // Ready Stock tidak ikut dibelanjakan
    }

    /** Jumlah pcs yang sudah terbeli untuk baris ini (tidak melebihi kebutuhan). */
    public static function pcsSudahSql(string $a = 'o'): string
    {
        $b = self::butuhSql($a);
        return "(CASE WHEN $a.bought_at IS NULL THEN 0 WHEN COALESCE($a.bought_qty, $a.qty) > $b THEN $b ELSE COALESCE($a.bought_qty, $a.qty) END)";
    }

    /** Jumlah pcs yang masih harus dibeli untuk baris ini. */
    public static function pcsBelumSql(string $a = 'o'): string
    {
        $b = self::butuhSql($a);
        return "(CASE WHEN COALESCE($a.rs, 0) = 1 OR $b <= 0 THEN 0 WHEN $a.bought_at IS NULL THEN $b WHEN COALESCE($a.bought_qty, $a.qty) >= $b THEN 0 ELSE $b - COALESCE($a.bought_qty, $a.qty) END)";
    }

    /** Padanan PHP dari sudahSql() untuk satu baris hasil query. */
    public static function penuh(array $o): bool
    {
        $b = self::butuh($o);
        if ($b <= 0 || empty($o['bought_at'])) return false;
        return self::bq($o) >= $b;
    }

    /** pcs yang tercatat dibeli (bought_qty; NULL pada baris yang sudah dicentang = dibeli penuh sebesar qty). */
    private static function bq(array $o): int
    {
        return array_key_exists('bought_qty', $o) && $o['bought_qty'] !== null ? (int)$o['bought_qty'] : (int)($o['qty'] ?? 0);
    }

    public static function pcsSudah(array $o): int
    {
        if (empty($o['bought_at'])) return 0;
        return max(0, min(self::bq($o), self::butuh($o)));
    }

    public static function pcsBelum(array $o): int
    {
        if (!empty($o['rs'])) return 0;
        return max(0, self::butuh($o) - self::pcsSudah($o));
    }

    /** Pcs yang terbeli melebihi kebutuhan, dibaca langsung dari barisnya. */
    public static function lebih(array $o): int
    {
        if (empty($o['bought_at'])) return 0;
        return max(0, self::bq($o) - self::butuh($o));
    }

    /** Nama lama (v1.7.11) — kini sama dengan butuh(), sehingga hasil Packing ikut diperhitungkan. */
    public static function qtyAktif(array $o): int
    {
        return self::butuh($o);
    }

    /**
     * Ringkasan angka belanja untuk sekumpulan baris (kondisi WHERE dari pemanggil).
     * v1.9.2: juga mengembalikan NILAI RUPIAH (harga jual ke customer × pcs): total, sudah terbeli, dan belum terbeli.
     */
    public static function ringkasan(string $from, string $where, array $args, string $a = 'o'): array
    {
        $b = self::butuhSql($a);
        $r = Db::first("SELECT COUNT(*) AS total,
                               COALESCE(SUM(CASE WHEN " . self::sudahSql($a) . " THEN 1 ELSE 0 END),0) AS sudah,
                               COALESCE(SUM($b),0) AS pcs,
                               COALESCE(SUM(" . self::pcsSudahSql($a) . "),0) AS pcs_sudah,
                               COALESCE(SUM(" . self::pcsBelumSql($a) . "),0) AS pcs_belum,
                               COALESCE(SUM($b * $a.unit_price),0) AS nilai,
                               COALESCE(SUM(" . self::pcsSudahSql($a) . " * $a.unit_price),0) AS nilai_sudah,
                               COALESCE(SUM(" . self::pcsBelumSql($a) . " * $a.unit_price),0) AS nilai_belum
                        FROM $from WHERE COALESCE($a.rs, 0) = 0 AND $where", $args) ?: [];
        return ['total' => (int)($r['total'] ?? 0), 'sudah' => (int)($r['sudah'] ?? 0), 'pcs' => (int)($r['pcs'] ?? 0),
                'pcs_sudah' => (int)($r['pcs_sudah'] ?? 0), 'pcs_belum' => (int)($r['pcs_belum'] ?? 0),
                'nilai' => Util::idr($r['nilai'] ?? 0), 'nilai_sudah' => Util::idr($r['nilai_sudah'] ?? 0), 'nilai_belum' => Util::idr($r['nilai_belum'] ?? 0)];
    }
}
