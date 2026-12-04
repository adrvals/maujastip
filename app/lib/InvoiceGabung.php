<?php
/**
 * v1.7.10 — Gabungkan invoice ganda: customer yang sama punya lebih dari satu invoice di TRIP yang sama
 * (biasanya karena pergantian periode/tanggal memecah invoice).
 *
 * Aturan (sengaja konservatif, uang tidak boleh bergeser):
 *  - Invoice "kosong" (tanpa barang, pembayaran, biaya, bukti, dsb.) cukup dibatalkan.
 *  - Invoice "terkunci" = sudah ada pembayaran / sudah final / bukan draft / sudah ada pengiriman atau store credit.
 *  - Bila ada tepat SATU yang terkunci → itu induknya; invoice draft lain digabung ke situ.
 *  - Bila tidak ada yang terkunci → induknya invoice paling tua; sisanya digabung.
 *  - Bila ada DUA atau lebih yang terkunci → TIDAK disentuh (ditandai "perlu dicek manual").
 *  - Tidak ada yang dihapus: invoice yang digabung hanya dibatalkan dengan catatan, barangnya pindah ke induk.
 */
final class InvoiceGabung
{
    /** Banyak customer yang punya >1 invoice aktif pada trip itu (cepat; untuk banner). */
    public static function jumlah(int $tripId): int
    {
        if ($tripId <= 0) return 0;
        return (int)Db::val("SELECT COUNT(*) FROM (SELECT customer_id FROM invoices
            WHERE trip_id = ? AND status <> 'batal' AND deleted_at IS NULL GROUP BY customer_id HAVING COUNT(*) > 1) x", [$tripId], 0);
    }

    /** Tambahkan hitungan isi ke setiap baris invoice (satu kali query per jenis, bukan per invoice). */
    private static function perkaya(array $rows): array
    {
        if (!$rows) return [];
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $hit = function (string $sql) use ($ids, $in): array {
            $o = [];
            foreach (Db::all($sql, $ids) as $r) $o[(int)$r['k']] = $r;
            return $o;
        };
        $ord  = $hit("SELECT invoice_id AS k, COUNT(*) AS n, COALESCE(SUM(subtotal),0) AS nilai FROM orders WHERE invoice_id IN ($in) AND deleted_at IS NULL GROUP BY invoice_id");
        $bayar = $hit("SELECT invoice_id AS k, COUNT(*) AS n FROM payments WHERE invoice_id IN ($in) AND voided_at IS NULL GROUP BY invoice_id");
        $bukti = $hit("SELECT invoice_id AS k, COUNT(*) AS n FROM payment_proofs WHERE invoice_id IN ($in) GROUP BY invoice_id");
        $shop  = $hit("SELECT invoice_id AS k, COUNT(*) AS n FROM shopee_checkouts WHERE invoice_id IN ($in) AND cancelled_at IS NULL GROUP BY invoice_id");
        // pengiriman: "ringan" = masih draft, belum ada resi, belum diekspor (bisa dipindah / dibatalkan tanpa risiko)
        $kirim = $hit("SELECT invoice_id AS k, COUNT(*) AS n,
                              SUM(CASE WHEN status = 'draft' AND (awb IS NULL OR awb = '') AND exported_at IS NULL THEN 0 ELSE 1 END) AS berat
                       FROM shipments WHERE invoice_id IN ($in) AND status <> 'batal' GROUP BY invoice_id");
        $kred  = $hit("SELECT source_invoice_id AS k, COUNT(*) AS n FROM store_credits WHERE source_invoice_id IN ($in) GROUP BY source_invoice_id");
        $kred2 = $hit("SELECT target_invoice_id AS k, COUNT(*) AS n FROM store_credits WHERE target_invoice_id IN ($in) GROUP BY target_invoice_id");
        foreach ($rows as &$r) {
            $id = (int)$r['id'];
            $r['n_barang'] = (int)($ord[$id]['n'] ?? 0);
            $r['n_bayar']  = (int)($bayar[$id]['n'] ?? 0);
            $r['n_bukti']  = (int)($bukti[$id]['n'] ?? 0);
            $r['n_shopee'] = (int)($shop[$id]['n'] ?? 0);
            $r['n_kirim']  = (int)($kirim[$id]['n'] ?? 0);
            $r['n_kirim_berat'] = (int)($kirim[$id]['berat'] ?? 0);
            $r['n_kredit'] = (int)($kred[$id]['n'] ?? 0) + (int)($kred2[$id]['n'] ?? 0);
            $biaya = abs((float)$r['extra_fee']) + abs((float)$r['discount']) + abs((float)$r['prev_balance']) + abs((float)($r['voucher_discount'] ?? 0));
            $r['ada_biaya'] = $biaya > 0.5;
            $r['kosong'] = $r['n_barang'] === 0 && $r['n_bayar'] === 0 && $r['n_bukti'] === 0 && $r['n_shopee'] === 0
                && $r['n_kirim_berat'] === 0 && $r['n_kredit'] === 0 && !$r['ada_biaya'] && empty($r['voucher_claim_id']);
            $r['terkunci'] = !$r['kosong'] && ($r['n_bayar'] > 0 || !empty($r['finalized_at']) || $r['status'] !== 'draft'
                || $r['n_kirim_berat'] > 0 || $r['n_kredit'] > 0 || abs((float)$r['paid']) > 0.5);
        }
        unset($r);
        return $rows;
    }

    /** Tentukan induk / yang digabung / yang dibatalkan untuk satu customer. */
    private static function putuskan(int $customerId, string $nama, array $invoices): array
    {
        usort($invoices, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
        $kosong = array_values(array_filter($invoices, fn($i) => $i['kosong']));
        $isi    = array_values(array_filter($invoices, fn($i) => !$i['kosong']));
        $g = ['customer_id' => $customerId, 'nama' => $nama, 'induk' => null, 'gabung' => [], 'batalkan' => [], 'manual' => ''];
        if (!$isi) {
            $g['induk'] = $kosong[0] ?? null;
            $g['batalkan'] = array_slice($kosong, 1);
            return $g;
        }
        $terkunci = array_values(array_filter($isi, fn($i) => $i['terkunci']));
        if (count($terkunci) >= 2) {
            $g['manual'] = 'Ada ' . count($terkunci) . ' invoice yang sudah ada pembayaran / sudah final — gabungkan manual atau biarkan.';
            $g['induk'] = $terkunci[0];
            return $g;
        }
        $induk = $terkunci[0] ?? $isi[0];
        $g['induk'] = $induk;
        foreach ($isi as $i) if ((int)$i['id'] !== (int)$induk['id']) $g['gabung'][] = $i;
        $g['batalkan'] = $kosong;
        return $g;
    }

    /** Daftar semua customer yang invoicenya ganda pada trip itu, beserta rencana penggabungannya. */
    public static function analisis(int $tripId, ?int $hanyaCustomer = null): array
    {
        if ($tripId <= 0) return [];
        $w = "trip_id = ? AND status <> 'batal' AND deleted_at IS NULL"; $a = [$tripId];
        if ($hanyaCustomer) { $w .= ' AND customer_id = ?'; $a[] = $hanyaCustomer; }
        $cids = array_map('intval', array_column(Db::all("SELECT customer_id FROM invoices WHERE $w GROUP BY customer_id HAVING COUNT(*) > 1", $a), 'customer_id'));
        if (!$cids) return [];
        $semua = [];
        foreach (array_chunk($cids, 300) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $rows = Db::all("SELECT i.*, c.invoice_name AS nama FROM invoices i JOIN customers c ON c.id = i.customer_id
                             WHERE i.trip_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL AND i.customer_id IN ($in)", array_merge([$tripId], $chunk));
            foreach (self::perkaya($rows) as $r) $semua[(int)$r['customer_id']][] = $r;
        }
        $hasil = [];
        foreach ($semua as $cid => $inv) $hasil[] = self::putuskan((int)$cid, (string)$inv[0]['nama'], $inv);
        usort($hasil, fn($a, $b) => strcasecmp($a['nama'], $b['nama']));
        return $hasil;
    }

    /** Ringkasan angka untuk halaman pratinjau. */
    public static function ringkas(array $grup): array
    {
        $r = ['customer' => count($grup), 'digabung' => 0, 'dibatalkan' => 0, 'manual' => 0, 'siap' => 0];
        foreach ($grup as $g) {
            if ($g['manual'] !== '') { $r['manual']++; continue; }
            $r['digabung'] += count($g['gabung']);
            $r['dibatalkan'] += count($g['batalkan']);
            if ($g['gabung'] || $g['batalkan']) $r['siap']++;
        }
        return $r;
    }

    /**
     * Jalankan penggabungan. Per customer dalam satu transaksi: kalau ada yang tidak cocok (jumlah barang berubah),
     * customer itu dibatalkan perubahannya dan dilaporkan; yang lain tetap lanjut.
     * @return array{customer:int,digabung:int,dibatalkan:int,barang:int,manual:int,gagal:array}
     */
    public static function jalankan(int $tripId, ?array $hanyaCustomer = null): array
    {
        $hasil = ['customer' => 0, 'digabung' => 0, 'dibatalkan' => 0, 'barang' => 0, 'manual' => 0, 'gagal' => []];
        foreach (self::analisis($tripId) as $g) {
            if ($hanyaCustomer !== null && !in_array((int)$g['customer_id'], $hanyaCustomer, true)) continue;
            if ($g['manual'] !== '') { $hasil['manual']++; continue; }
            if (!$g['gabung'] && !$g['batalkan']) continue;
            try {
                $r = self::gabungSatu($tripId, (int)$g['customer_id']);
                $hasil['customer']++; $hasil['digabung'] += $r['digabung']; $hasil['dibatalkan'] += $r['dibatalkan']; $hasil['barang'] += $r['barang'];
            } catch (Throwable $e) {
                $hasil['gagal'][] = $g['nama'] . ': ' . $e->getMessage();
            }
        }
        Audit::log('invoice_digabung_massal', 'trip', $tripId, null, [
            'customer' => $hasil['customer'], 'digabung' => $hasil['digabung'], 'dibatalkan' => $hasil['dibatalkan'],
            'barang' => $hasil['barang'], 'manual' => $hasil['manual'], 'gagal' => count($hasil['gagal']),
        ], 'Gabung invoice ganda (v1.7.10)');
        return $hasil;
    }

    /**
     * Pengiriman draft milik invoice yang digabung: dipindah ke induk bila induk belum punya pengiriman sejenis,
     * kalau sudah punya → dibatalkan (isian admin di induk tidak ditimpa). $indukId = 0 → hanya dibatalkan.
     */
    public static function alihkanPengiriman(int $dariInvoice, int $indukId): void
    {
        foreach (Db::all("SELECT * FROM shipments WHERE invoice_id = ? AND status = 'draft' AND (awb IS NULL OR awb = '') AND exported_at IS NULL", [$dariInvoice]) as $sh) {
            $adaDiInduk = $indukId > 0 ? Db::first("SELECT id FROM shipments WHERE invoice_id = ? AND method = ? AND status <> 'batal' LIMIT 1", [$indukId, $sh['method']]) : null;
            if ($indukId > 0 && !$adaDiInduk) {
                Db::update('shipments', ['invoice_id' => $indukId, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$sh['id']]);
            } else {
                Db::update('shipments', ['status' => 'batal', 'notes' => trim((string)$sh['notes'] . ' [Invoice digabung, v1.7.10]'), 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$sh['id']]);
            }
        }
    }

    /** Pengiriman draft bawaan sistem ("Barang Titipan (N pcs)") disesuaikan dengan isi invoice setelah digabung. */
    private static function segarkanPengirimanOtomatis(int $invoiceId): void
    {
        $pcs = 0;
        foreach (InvoiceRepo::orders($invoiceId) as $o) if ((int)$o['takeout'] !== 1) $pcs += InvoiceRepo::billedQty($o);
        foreach (Db::all("SELECT id, goods_name FROM shipments WHERE invoice_id = ? AND status = 'draft' AND (awb IS NULL OR awb = '')", [$invoiceId]) as $sh) {
            if (preg_match('/^Barang Titipan \(\d+ pcs\)$/', (string)$sh['goods_name'])) {
                $tot = (float)Db::val('SELECT total FROM invoices WHERE id = ?', [$invoiceId], 0);
                Db::update('shipments', ['goods_name' => 'Barang Titipan (' . $pcs . ' pcs)', 'goods_value' => $tot, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$sh['id']]);
            }
        }
    }

    /** Gabungkan invoice ganda satu customer (rencana dihitung ulang dari data saat ini, bukan dari pratinjau lama). */
    public static function gabungSatu(int $tripId, int $customerId): array
    {
        $ringkas = ['digabung' => 0, 'dibatalkan' => 0, 'barang' => 0];
        Db::transaction(function () use ($tripId, $customerId, &$ringkas) {
            $g = self::analisis($tripId, $customerId)[0] ?? null;
            if (!$g || $g['manual'] !== '' || (!$g['gabung'] && !$g['batalkan'])) return;
            $induk = $g['induk'];
            $indukId = (int)$induk['id'];

            $barangSebelum = (int)$induk['n_barang'];
            foreach ($g['gabung'] as $i) $barangSebelum += (int)$i['n_barang'];

            foreach ($g['gabung'] as $src) {
                $sid = (int)$src['id'];
                Db::run('UPDATE orders SET invoice_id = ?, updated_at = ? WHERE invoice_id = ? AND deleted_at IS NULL', [$indukId, Util::now(), $sid]);
                Db::run('UPDATE rs_orders SET invoice_id = ? WHERE invoice_id = ?', [$indukId, $sid]);   // v1.9.0: pesanan Ready Stock ikut ke invoice induk
                Db::run('UPDATE payment_proofs SET invoice_id = ? WHERE invoice_id = ?', [$indukId, $sid]);
                Db::run('UPDATE shopee_checkouts SET invoice_id = ? WHERE invoice_id = ?', [$indukId, $sid]);
                $ringkas['barang'] += (int)$src['n_barang'];
                self::alihkanPengiriman($sid, $indukId);

                // biaya tambahan / diskon / saldo sebelumnya ikut dijumlahkan ke induk (tidak boleh hilang diam-diam)
                $ind = Db::first('SELECT * FROM invoices WHERE id = ?', [$indukId]);
                $bawa = [];
                foreach (['extra_fee', 'discount', 'prev_balance'] as $kol) {
                    if (Util::idr($src[$kol]) > 0) $bawa[$kol] = Util::idr($ind[$kol]) + Util::idr($src[$kol]);
                }
                if (Util::idr($src['extra_fee']) > 0 && trim((string)$src['extra_note']) !== '' && strpos((string)$ind['extra_note'], (string)$src['extra_note']) === false)
                    $bawa['extra_note'] = mb_substr(trim((string)$ind['extra_note'] . ' + ' . (string)$src['extra_note'], ' +'), 0, 190);
                if (Util::idr($src['discount']) > 0 && trim((string)$src['discount_note']) !== '' && strpos((string)$ind['discount_note'], (string)$src['discount_note']) === false)
                    $bawa['discount_note'] = mb_substr(trim((string)$ind['discount_note'] . ' + ' . (string)$src['discount_note'], ' +'), 0, 190);
                if ($bawa) { $bawa['updated_at'] = Util::now(); Db::update('invoices', $bawa, 'id = :id', ['id' => $indukId]); }

                Voucher::tarik($sid); Referral::tarik($sid);
                Voucher::lepasDariInvoice($sid);
                Db::update('invoices', [
                    'status' => 'batal', 'cancelled_at' => Util::now(),
                    'item_total' => 0, 'extra_fee' => 0, 'discount' => 0, 'prev_balance' => 0, 'voucher_discount' => 0,
                    'total' => 0, 'paid' => 0, 'balance' => 0,
                    'notes' => trim((string)$src['notes'] . ' [Digabung ke invoice ' . $induk['number'] . ' — satu invoice per customer per trip (v1.7.10)]'),
                    'updated_at' => Util::now(),
                ], 'id = :id', ['id' => $sid]);
                Audit::log('invoice_digabung', 'invoice', $sid, null, ['ke_invoice' => $indukId, 'barang' => (int)$src['n_barang']], 'Digabung ke ' . $induk['number']);
                $ringkas['digabung']++;
            }

            foreach ($g['batalkan'] as $kos) {
                if ((int)$kos['id'] === $indukId) continue;
                self::alihkanPengiriman((int)$kos['id'], 0);
                InvoiceRepo::cancel((int)$kos['id'], 'Invoice kosong, digabung ke ' . $induk['number'] . ' (v1.7.10)');
                $ringkas['dibatalkan']++;
            }

            // hitung ulang induk; bila sudah final, perubahan dicatat sebagai revisi
            if ($g['gabung']) {
                $alasan = 'Digabung dari ' . count($g['gabung']) . ' invoice lain (satu invoice per customer per trip)';
                $ind = Db::first('SELECT * FROM invoices WHERE id = ?', [$indukId]);
                if (!empty($ind['finalized_at'])) InvoiceRepo::revise($indukId, $alasan); else InvoiceRepo::recalc($indukId);
                self::segarkanPengirimanOtomatis($indukId);
            }

            // pemeriksaan: jumlah barang aktif di induk harus persis jumlah barang sebelum digabung
            $sesudah = (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$indukId], 0);
            if ($g['gabung'] && $sesudah !== $barangSebelum) {
                throw new RuntimeException('jumlah barang tidak cocok (' . $barangSebelum . ' → ' . $sesudah . '), dibatalkan');
            }
        });
        return $ringkas;
    }
}
