<?php
/**
 * BelanjaLog - riwayat setiap perubahan di Daftar belanja (v1.7.13).
 * Menjawab "siapa yang mencentang barang ini, jam berapa" — termasuk centang yang kemudian dicabut / dicentang ulang,
 * yang tidak tertinggal di kolom bought_by (itu hanya menyimpan centang terakhir).
 */
class BelanjaLog
{
    public const AKSI = [
        'centang'   => 'Dicentang (sudah dibeli)',
        'cabut'     => 'Centang dicabut',
        'qty'       => 'Jumlah diubah',
        'tidak_ada' => 'Ditandai tidak tersedia',
        'ada_lagi'  => 'Dikembalikan (tersedia lagi)',
        'hapus'     => 'Barang dihapus',
    ];

    /** Catat satu kejadian. Tidak pernah menggagalkan pekerjaan utamanya. */
    public static function catat(array $o, string $aksi, ?int $dari = null, ?int $ke = null, string $catatan = ''): void
    {
        try {
            if (!isset(self::AKSI[$aksi])) return;
            $nama = (string)Db::val('SELECT invoice_name FROM customers WHERE id = ?', [(int)($o['customer_id'] ?? 0)], '');
            Db::insert('belanja_log', [
                'order_id' => (int)$o['id'], 'invoice_id' => (int)($o['invoice_id'] ?? 0), 'customer_id' => (int)($o['customer_id'] ?? 0),
                'trip_id' => (int)($o['trip_id'] ?? 0), 'item_name' => mb_substr((string)($o['item_name'] ?? ''), 0, 255),
                'customer_name' => mb_substr($nama, 0, 150), 'aksi' => $aksi, 'qty_dari' => $dari, 'qty_ke' => $ke,
                'catatan' => mb_substr(trim($catatan), 0, 255), 'oleh' => (string)(Auth::username() ?: 'sistem'), 'created_at' => Util::now(),
            ]);
        } catch (Throwable $e) { @error_log('BelanjaLog: ' . $e->getMessage()); }
    }

    /** Nama-nama yang pernah mencentang / mengubah di trip ini (untuk pilihan filter). */
    public static function pelaku(int $tripId): array
    {
        $a = array_column(Db::all("SELECT DISTINCT oleh FROM belanja_log WHERE trip_id = ? AND oleh <> ''", [$tripId]), 'oleh');
        $b = array_column(Db::all("SELECT DISTINCT o.bought_by AS oleh FROM orders o WHERE o.trip_id = ? AND o.bought_by IS NOT NULL AND o.bought_by <> ''", [$tripId]), 'oleh');
        $all = array_values(array_unique(array_merge($a, $b)));
        sort($all, SORT_NATURAL | SORT_FLAG_CASE);
        return $all;
    }

    /**
     * Daftar riwayat dengan filter. $f: trip_id (wajib), oleh, aksi, dari, sampai (Y-m-d atau Y-m-d H:i), q, order_id.
     * @return array{rows: array, total: int}
     */
    public static function cari(array $f, int $limit = 100, int $offset = 0): array
    {
        $w = ['l.trip_id = ?']; $a = [(int)$f['trip_id']];
        if (!empty($f['oleh']))  { $w[] = 'l.oleh = ?'; $a[] = (string)$f['oleh']; }
        if (!empty($f['aksi']) && isset(self::AKSI[$f['aksi']])) { $w[] = 'l.aksi = ?'; $a[] = (string)$f['aksi']; }
        if (!empty($f['order_id'])) { $w[] = 'l.order_id = ?'; $a[] = (int)$f['order_id']; }
        if (!empty($f['dari']))   { $w[] = 'l.created_at >= ?'; $a[] = self::waktu((string)$f['dari'], false); }
        if (!empty($f['sampai'])) { $w[] = 'l.created_at <= ?'; $a[] = self::waktu((string)$f['sampai'], true); }
        if (($f['q'] ?? '') !== '') {
            $w[] = '(LOWER(l.item_name) LIKE ? OR LOWER(l.customer_name) LIKE ?)';
            $like = '%' . mb_strtolower((string)$f['q']) . '%'; $a[] = $like; $a[] = $like;
        }
        $where = implode(' AND ', $w);
        $total = (int)Db::val("SELECT COUNT(*) FROM belanja_log l WHERE $where", $a, 0);
        $rows = Db::all("SELECT l.* FROM belanja_log l WHERE $where ORDER BY l.id DESC LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, $a);
        return ['rows' => $rows, 'total' => $total];
    }

    /** Terima 'Y-m-d', 'Y-m-d H:i' atau 'Y-m-dTH:i' (input datetime-local); tanggal saja → awal / akhir hari. */
    public static function waktu(string $s, bool $akhir): string
    {
        $s = trim(str_replace('T', ' ', $s));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s . ($akhir ? ' 23:59:59' : ' 00:00:00');
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $s)) return $s . ($akhir ? ':59' : ':00');
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $s)) return $s;
        return $akhir ? '9999-12-31 23:59:59' : '0001-01-01 00:00:00';
    }
}
