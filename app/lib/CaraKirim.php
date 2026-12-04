<?php
/**
 * CaraKirim (v30 #31 · diperbarui v31) — teks status pengiriman yang dimengerti customer untuk SEMUA cara kirim
 * (Shopee · JNE/POS/J&T Cargo/JTR, J&T Express, Paxel, Ojek instan, Ambil sendiri).
 * v31: Membedakan status "Resi sudah ditempel (siap didrop ke ekspedisi)" vs "Sudah dikirim (sudah didrop ke ekspedisi)".
 */
class CaraKirim
{
    /** Paket sudah diserahkan (dikirim / diambil)? */
    public static function sudahDiserahkan(array $inv): bool { return !empty($inv['shipped_at']); }

    /** "Siap diambil", "Diantar ojek", "Sudah dikirim lewat J&T", "Siap dikirim · resi sudah ditempel" … */
    public static function teksStatus(array $inv, bool $adaResi): string
    {
        $m = KirimRepo::daftar((string)($inv['ship_method'] ?? ''));
        $label = $m ? KirimRepo::label((string)$inv['ship_method'], (string)($inv['ship_note'] ?? '')) : '';
        $sudah = self::sudahDiserahkan($inv);
        if (in_array('ambil', $m, true)) {
            if ($sudah) return 'Sudah diambil ✓';
            return self::siapSemua((int)$inv['id']) ? 'Siap diambil 🙌' : 'Ambil sendiri · paket sedang disiapkan';
        }
        if (in_array('ojek', $m, true)) return $sudah ? 'Diantar ojek instan 🛵' . ($adaResi ? ' · lacak lewat tautan di bawah' : '') : 'Ojek instan · paket sedang disiapkan';
        if ($sudah) return 'Sudah dikirim' . ($label !== '' ? ' lewat ' . $label : '');
        if ($adaResi) return 'Siap dikirim · resi sudah ditempel' . ($label !== '' ? ' (' . $label . ')' : '');
        return $label !== '' ? 'Belum dikirim · ' . $label : 'Belum dikirim';
    }

    /** Semua barang (yang ditagih) sudah disiapkan untuk packing? */
    public static function siapSemua(int $invoiceId): bool
    {
        $r = Db::first("SELECT COUNT(*) n, SUM(CASE WHEN prepared_at IS NOT NULL THEN 1 ELSE 0 END) s FROM orders
                        WHERE invoice_id = ? AND deleted_at IS NULL AND takeout = 0 AND COALESCE(tidak_ada,0) = 0", [$invoiceId]) ?: [];
        return (int)($r['n'] ?? 0) > 0 && (int)($r['s'] ?? 0) >= (int)$r['n'];
    }
}
