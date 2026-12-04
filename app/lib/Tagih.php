<?php
/**
 * Tagih (v1.7.6) — daftar invoice yang pembayarannya masih jauh dari total, per trip ("buku" tiap trip terpisah;
 * trip lama tetap bisa dibuka). Hanya MEMBACA data. Batas persen ditentukan admin: 0 = belum bayar sama sekali,
 * 50 = terbayar kurang dari 50% dari total invoice, 100 = semua yang belum lunas.
 */
class Tagih
{
    public const URUT = ['sisa' => 'Sisa terbesar', 'lama' => 'Paling lama', 'persen' => 'Persen terbayar terendah', 'nama' => 'Nama A–Z'];

    /** Semua trip untuk pilihan: yang berjalan di atas, lalu yang lama (ditutup/arsip). */
    public static function trips(): array
    {
        return Db::all('SELECT * FROM trips ORDER BY (CASE WHEN closed_at IS NULL AND archived_at IS NULL AND active = 1 THEN 0 ELSE 1 END), id DESC');
    }

    public static function labelTrip(array $t): string
    {
        $s = TripRepo::berjalanKah($t) ? '● berjalan' : (!empty($t['archived_at']) ? 'arsip' : 'ditutup');
        return $t['name'] . ' (' . $s . ')';
    }

    /** Trip bawaan: yang sedang berjalan paling baru; kalau tidak ada, trip paling baru; kalau tidak ada trip sama sekali, 0. */
    public static function tripBawaan(): int
    {
        $id = TripRepo::bawaan();
        return $id ?: (int)Db::val('SELECT id FROM trips ORDER BY id DESC LIMIT 1', [], 0);
    }

    public static function urut($v): string { $v = (string)$v; return isset(self::URUT[$v]) ? $v : 'sisa'; }

    /** Batas persen: angka 0–100 (koma/persen diabaikan). Kosong/tidak valid → 50. */
    public static function maks($v): int
    {
        $v = trim(str_replace(['%', ','], ['', '.'], (string)$v));
        if ($v === '' || !is_numeric($v)) return 50;
        return (int)max(0, min(100, floor((float)$v)));
    }

    /**
     * @param string $status 'semua' (termasuk draft) | 'kunci' (hanya invoice yang sudah dikunci)
     * @return array{rows: array, ringkas: array}
     */
    public static function daftar(int $tripId, int $maks, string $status = 'semua', string $urut = 'sisa'): array
    {
        $w = ["i.deleted_at IS NULL", "i.status <> 'batal'", 'i.trip_id = ?', 'i.total > 0'];
        $a = [$tripId];
        if ($status === 'kunci') $w[] = 'i.finalized_at IS NOT NULL';
        $rows = Db::all('SELECT i.id, i.number, i.total, i.paid, i.balance, i.status, i.finalized_at, i.sent_at, i.created_at,
                c.id AS cid, c.invoice_name, c.code, c.wa, t.name AS trip_name, p.start_date, p.end_date
            FROM invoices i JOIN customers c ON c.id = i.customer_id
            LEFT JOIN trips t ON t.id = i.trip_id LEFT JOIN periods p ON p.id = i.period_id
            WHERE ' . implode(' AND ', $w), $a);
        $today = Util::today(); $out = []; $sisaTotal = 0.0; $nol = 0;
        foreach ($rows as $r) {
            $total = (float)$r['total']; $paid = max(0.0, (float)$r['paid']); $sisa = $total - $paid;
            if ($sisa <= 0.5) continue;                                        // sudah lunas / lebih bayar
            $persen = $total > 0 ? (float)floor($paid * 100 / $total + 1e-9) : 0.0;   // v1.7.8: dibulatkan ke bawah tanpa selisih pecahan (29% tidak jadi 28%)
            if ($maks <= 0 ? ($paid > 0.5) : ($persen >= $maks)) continue;     // 0 = hanya yang belum bayar sama sekali
            $r['sisa'] = $sisa; $r['persen'] = $persen;
            $r['umur'] = max(0, Util::diffDays(substr((string)$r['created_at'], 0, 10), $today));
            $r['draft'] = empty($r['finalized_at']);
            $out[] = $r; $sisaTotal += $sisa; if ($paid <= 0.5) $nol++;
        }
        usort($out, function ($x, $y) use ($urut) {
            return match ($urut) {
                'lama'   => [$y['umur'], $y['sisa']] <=> [$x['umur'], $x['sisa']],
                'persen' => [$x['persen'], $y['sisa']] <=> [$y['persen'], $x['sisa']],
                'nama'   => strcasecmp((string)$x['invoice_name'], (string)$y['invoice_name']),
                default  => $y['sisa'] <=> $x['sisa'],
            };
        });
        foreach ($out as &$r) $r['pesan'] = WaTpl::isi('tagih', WaTpl::nilaiTagih($r));
        unset($r);
        return ['rows' => $out, 'ringkas' => ['jumlah' => count($out), 'sisa' => $sisaTotal, 'nol' => $nol]];
    }

    /**
     * v1.9.2: catat bahwa invoice ini SUDAH DITAGIH (kapan & oleh siapa). Dipakai tombol "Sudah ditagih" dan otomatis saat
     * tombol "Tagih WA" ditekan. Hanya mencatat — tidak mengubah angka invoice sama sekali.
     * @return array{ditagih_at:string,ditagih_n:int}
     */
    public static function catat(int $invoiceId, string $catatan = ''): array
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $t = Util::now();
        Db::transaction(function () use ($inv, $invoiceId, $catatan, $t) {
            Db::insert('tagih_log', [
                'invoice_id' => $invoiceId, 'customer_id' => (int)$inv['customer_id'], 'trip_id' => (int)($inv['trip_id'] ?? 0),
                'sisa' => max(0.0, (float)$inv['balance']), 'catatan' => mb_substr(trim($catatan), 0, 190),
                'created_by' => Auth::username(), 'created_at' => $t,
            ]);
            Db::update('invoices', ['ditagih_at' => $t, 'ditagih_n' => (int)($inv['ditagih_n'] ?? 0) + 1], 'id = :id', ['id' => $invoiceId]);
        });
        Audit::log('invoice_ditagih', 'invoice', $invoiceId, null, null, 'Ditagih (sisa ' . Util::rp(max(0.0, (float)$inv['balance'])) . ')');
        return ['ditagih_at' => $t, 'ditagih_n' => (int)($inv['ditagih_n'] ?? 0) + 1];
    }
}
