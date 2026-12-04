<?php
/**
 * Pembatas percobaan berbasis database (per IP / per akun).
 * Dipakai untuk login admin, verifikasi portal, dan pencarian nama — tidak bisa diakali dengan menghapus cookie.
 */
final class Batas
{
    /** Sudah melewati batas? (tidak mencatat) */
    public static function penuh(string $kunci, int $maks, int $detik): bool
    {
        try {
            $n = (int)Db::val('SELECT COUNT(*) FROM rate_hits WHERE k = ? AND created_at >= ?',
                [self::k($kunci), date('Y-m-d H:i:s', time() - $detik)], 0);
            return $n >= $maks;
        } catch (Throwable $e) { return false; }   // tabel belum ada (sebelum migrasi) → jangan kunci semua orang
    }

    /** v29: jumlah percobaan tercatat dalam $detik terakhir. */
    public static function jumlah(string $kunci, int $detik): int
    {
        try {
            return (int)Db::val('SELECT COUNT(*) FROM rate_hits WHERE k = ? AND created_at >= ?', [self::k($kunci), date('Y-m-d H:i:s', time() - $detik)], 0);
        } catch (Throwable $e) { return 0; }
    }

    /** Catat satu percobaan. */
    public static function catat(string $kunci): void
    {
        try {
            Db::insert('rate_hits', ['k' => self::k($kunci), 'created_at' => Util::now()]);
            if (random_int(1, 50) === 1) Db::run('DELETE FROM rate_hits WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        } catch (Throwable $e) { /* abaikan */ }
    }

    /** Cek lalu catat. true = boleh lanjut. */
    public static function boleh(string $kunci, int $maks, int $detik): bool
    {
        if (self::penuh($kunci, $maks, $detik)) return false;
        self::catat($kunci);
        return true;
    }

    public static function hapus(string $kunci): void
    {
        try { Db::run('DELETE FROM rate_hits WHERE k = ?', [self::k($kunci)]); } catch (Throwable $e) {}
    }

    private static function k(string $kunci): string { return substr($kunci, 0, 40) . ':' . substr(hash('sha256', $kunci), 0, 40); }
}
