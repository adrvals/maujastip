<?php
/**
 * "Kerja hari ini" (v39) — ringkasan pekerjaan yang menunggu di Buku Trip yang sedang dibuka.
 */
final class KerjaHariIni
{
    /** @return array<int,array{ikon:string,label:string,n:int,url:string,urgen:bool}> */
    public static function daftar(): array
    {
        $trip = TripKerja::id();
        $aman = function (callable $f): int { try { return (int)$f(); } catch (Throwable $e) { return 0; } };
        $out = [];
        $tambah = function (string $izin, string $ikon, string $label, int $n, string $url, bool $urgen = false) use (&$out): void {
            if ($izin !== '' && !Auth::can($izin)) return;
            $out[] = ['ikon' => $ikon, 'label' => $label, 'n' => $n, 'url' => $url, 'urgen' => $urgen && $n > 0];
        };
        $wTrip = $trip > 0 ? ' AND i.trip_id = ' . (int)$trip : '';
        $wBankTrip = $trip > 0 ? ' AND trip_id = ' . (int)$trip : '';
        $tambah('chat', '💬', 'Chat belum dibalas', $aman(fn() => Chat::jumlahBelumDibaca()), url('chat'),
            $aman(fn() => Db::val('SELECT COUNT(*) FROM chat_threads WHERE urgent_at IS NOT NULL', [], 0)) > 0);
        if (Auth::isOwner()) $tambah('', '⏳', 'Persetujuan menunggu', $aman(fn() => Persetujuan::jumlahMenunggu()), url('persetujuan'), true);
        $tambah('payments', '🧾', 'Bukti bayar dicek', $aman(fn() => BuktiBayar::jumlahMenunggu($trip)), url('bukti'), true);
        $tambah('bank', '🏦', 'Mutasi belum dicocokkan', $aman(fn() => Db::val("SELECT COUNT(*) FROM bank_transactions WHERE status = 'unmatched' AND direction = 'CR'$wBankTrip", [], 0)), url('bank'));
        $tambah('orders', '🛍️', 'Request baru', $aman(fn() => RequestRepo::jumlahBaru($trip)), url('requests'));
        $tambah('customers', '🆕', 'Daftar web baru', $aman(fn() => Daftar::jumlahBaruWeb() + Daftar::jumlahDobel()), url('customers', ['daftar_web' => 1]), true);
        $tambah('packing', '📦', 'Lunas, belum disiapkan', $aman(fn() => Db::val("SELECT COUNT(*) FROM invoices i WHERE i.status IN ('lunas','lebih_bayar') AND i.deleted_at IS NULL AND i.shipped_at IS NULL$wTrip
            AND EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0 AND o.prepared_at IS NULL)", [], 0)), url('packing'));
        $tambah('shipping', '🚚', 'Lunas, siap dikirim', $aman(fn() => Db::val("SELECT COUNT(*) FROM invoices i WHERE i.status IN ('lunas','lebih_bayar') AND i.deleted_at IS NULL AND i.shipped_at IS NULL$wTrip
            AND (i.ship_method IS NULL OR i.ship_method NOT LIKE '%ambil%')
            AND EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0)
            AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0 AND o.prepared_at IS NULL)", [], 0)), url('kirim/mode'));
        $tambah('shipping', '🙌', 'Siap diambil', $aman(fn() => Db::val("SELECT COUNT(*) FROM invoices i WHERE i.status <> 'batal' AND i.deleted_at IS NULL AND i.shipped_at IS NULL$wTrip AND i.ship_method LIKE '%ambil%'", [], 0)),
            url('kirim', ['metode' => 'ambil', 'status' => 'belum']));
        $tambah('shipping', '🏷️', 'Label belum dicetak', $aman(fn() => Db::val("SELECT COUNT(*) FROM invoices i WHERE i.status <> 'batal' AND i.deleted_at IS NULL AND i.shipped_at IS NULL AND i.label_at IS NULL$wTrip
            AND EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0)", [], 0)), url('kirim/label', ['filter' => 'belum_cetak']));
        $tambah('payments', '💸', 'Perlu ditagih', $aman(fn() => Db::val("SELECT COUNT(*) FROM invoices i WHERE i.status IN ('belum_bayar','dp','sebagian') AND i.deleted_at IS NULL AND i.total > 0 AND i.balance > 0.5$wTrip", [], 0)),
            url('payments/tagih'));
        return $out;
    }
}
