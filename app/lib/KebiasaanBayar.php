<?php
/**
 * KebiasaanBayar (v30 #30) — tanda kebiasaan bayar customer, HANYA untuk admin (tidak pernah tampil ke customer).
 *   ⚡ biasanya lunas cepat   : median waktu lunas ≤ 2 hari sejak invoice dikirim
 *   ⏳ sering telat >7 hari   : separuh atau lebih invoice lunas lewat 7 hari / masih belum lunas lewat 7 hari
 * Dihitung dari 8 invoice terakhir yang sudah mulai ditagihkan (dikirim / ditagih manual / batch ditutup — sama dengan
 * Pengingat::mulaiTagih). Minimal 2 invoice supaya adil. Hanya membaca data.
 */
class KebiasaanBayar
{
    public const CEPAT_HARI = 2;
    public const TELAT_HARI = 7;

    /** @return array{kode:string,label:string,ket:string}|null */
    public static function untuk(int $cid): ?array
    {
        return self::untukBanyak([$cid])[$cid] ?? null;
    }

    /** @param int[] $cids @return array<int,array{kode:string,label:string,ket:string}> */
    public static function untukBanyak(array $cids): array
    {
        $cids = array_values(array_unique(array_filter(array_map('intval', $cids), fn($x) => $x > 0)));
        if (!$cids) return [];
        $out = [];
        try {
            $ph = implode(',', $cids);
            $rows = Db::all("SELECT i.id, i.customer_id, i.sent_at, i.balance, i.total, t.closed_at AS trip_tutup,
                                    (SELECT MIN(g.created_at) FROM tagih_log g WHERE g.invoice_id = i.id AND g.catatan NOT LIKE 'Pengingat otomatis%') AS tagih_awal,
                                    (SELECT MAX(p.created_at) FROM payments p WHERE p.invoice_id = i.id AND p.voided_at IS NULL AND p.amount > 0) AS bayar_akhir
                             FROM invoices i LEFT JOIN trips t ON t.id = i.trip_id
                             WHERE i.customer_id IN ($ph) AND i.status <> 'batal' AND i.deleted_at IS NULL AND i.total > 0.5
                               AND (i.sent_at IS NOT NULL OR t.closed_at IS NOT NULL OR EXISTS (SELECT 1 FROM tagih_log g2 WHERE g2.invoice_id = i.id))
                             ORDER BY i.customer_id, i.id DESC");
            $per = [];
            foreach ($rows as $r) {
                $c = (int)$r['customer_id'];
                if (count($per[$c] ?? []) >= 8) continue;
                $patokan = array_filter([(string)$r['sent_at'], (string)$r['tagih_awal'], (string)$r['trip_tutup']]);
                if (!$patokan) continue;
                sort($patokan);
                $kirim = (int)strtotime(reset($patokan));
                if ((float)$r['balance'] <= 0.5) {
                    $selesai = $r['bayar_akhir'] ? (int)strtotime((string)$r['bayar_akhir']) : $kirim;
                    $per[$c][] = max(0, ($selesai - $kirim) / 86400);
                } elseif (time() - $kirim > self::TELAT_HARI * 86400) {
                    $per[$c][] = (time() - $kirim) / 86400;   // belum lunas & sudah lewat 7 hari = telat
                }
                // belum lunas tetapi belum 7 hari: belum bisa dinilai
            }
            foreach ($per as $c => $hari) {
                if (count($hari) < 2) continue;
                sort($hari);
                $median = $hari[intdiv(count($hari), 2)];
                $telat = count(array_filter($hari, fn($h) => $h > self::TELAT_HARI));
                if ($telat * 2 >= count($hari)) $out[$c] = ['kode' => 'telat', 'label' => '⏳ sering telat >7 hari', 'ket' => $telat . ' dari ' . count($hari) . ' invoice lunas lewat 7 hari / belum lunas'];
                elseif ($median <= self::CEPAT_HARI) $out[$c] = ['kode' => 'cepat', 'label' => '⚡ biasanya lunas cepat', 'ket' => 'Rata-rata lunas ' . ($median < 1 ? 'di hari yang sama' : round($median) . ' hari') . ' setelah mulai ditagih'];
            }
        } catch (Throwable $e) { @error_log('KebiasaanBayar: ' . $e->getMessage()); }
        return $out;
    }

    /** Lencana HTML kecil (admin). */
    public static function lencana(?array $k): string
    {
        if (!$k) return '';
        return '<span class="kb-bayar kb-' . e($k['kode']) . '" title="' . e($k['ket']) . '">' . e($k['label']) . '</span>';
    }
}
