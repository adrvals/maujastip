<?php
/**
 * TripRepo - batch/trip: mana yang sedang berjalan, tutup batch, dan angka per batch.
 *
 * Aturan:
 *  - Batch "berjalan"  = belum ditutup, belum diarsipkan, dan switch "Aktif" menyala.
 *  - "Tutup batch"     = closed_at terisi. Batch hilang dari pilihan saat input order, tidak lagi tampil BUKA di website,
 *                        tetapi SEMUA data (order, invoice, pembayaran) tetap utuh dan bisa dibuka lagi kapan saja.
 */
class TripRepo
{
    private static array $cacheFind = [];
    private static ?array $cacheSemua = null;
    private static ?int $cacheBawaan = null;

    public static function flushCache(): void
    {
        self::$cacheFind = [];
        self::$cacheSemua = null;
        self::$cacheBawaan = null;
    }

    /** Batch yang boleh menerima order baru (dipakai untuk pilihan trip di form). */
    public static function berjalan(): array
    {
        return array_values(array_filter(self::semua(), fn($t) => self::berjalanKah($t)));
    }

    /** Batch bawaan: utamakan trip berjalan yang sudah punya order/invoice aktif atau tanggal mulainya sudah jalan, baru id terbaru. */
    public static function bawaan(): int
    {
        if (self::$cacheBawaan !== null) return self::$cacheBawaan;
        return self::$cacheBawaan = (int)Db::val(
            "SELECT t.id FROM trips t
             WHERE t.closed_at IS NULL AND t.archived_at IS NULL AND t.active = 1
             ORDER BY (EXISTS (SELECT 1 FROM orders o WHERE o.trip_id = t.id AND o.deleted_at IS NULL)) DESC,
                      (CASE WHEN t.start_date IS NOT NULL AND t.start_date <= ? THEN 0 ELSE 1 END) ASC,
                      t.id DESC
             LIMIT 1",
            [Util::today()],
            0
        );
    }

    /**
     * Batch untuk order baru selalu mengikuti Buku Trip yang sedang dibuka admin (TripKerja::untukBaru()).
     */
    public static function untukCustomer(int $customerId, int $periodId): int
    {
        return TripKerja::untukBaru();
    }

    /** Semua batch (tidak termasuk arsip), yang berjalan di atas. */
    public static function semua(): array
    {
        if (self::$cacheSemua !== null) return self::$cacheSemua;
        $rows = Db::all('SELECT * FROM trips WHERE archived_at IS NULL ORDER BY (CASE WHEN closed_at IS NULL AND active = 1 THEN 0 ELSE 1 END), id DESC');
        foreach ($rows as $r) self::$cacheFind[(int)$r['id']] = $r;
        return self::$cacheSemua = $rows;
    }

    public static function berjalanKah(?array $t): bool
    {
        return $t && empty($t['closed_at']) && empty($t['archived_at']) && (int)$t['active'] === 1;
    }

    /** Tolak penyimpanan order ke batch yang sudah ditutup (mis. halaman input dibiarkan terbuka saat batch ditutup). */
    public static function pastikanBuka(int $tripId): void
    {
        if ($tripId <= 0) return;
        $t = self::find($tripId);
        if ($t && (!empty($t['closed_at']) || !empty($t['archived_at']))) {
            throw new RuntimeException('Batch "' . $t['name'] . '" sudah ditutup, jadi order tidak disimpan. Pilih batch yang sedang berjalan, atau buka kembali batch ini di Pengaturan › Trip.');
        }
    }

    public static function find(int $id): ?array
    {
        if ($id <= 0) return null;
        if (array_key_exists($id, self::$cacheFind)) return self::$cacheFind[$id];
        return self::$cacheFind[$id] = Db::first('SELECT * FROM trips WHERE id = ?', [$id]);
    }

    /** Angka satu batch. Seluruhnya dihitung dari data nyata (invoice, order, pembayaran, pengeluaran). */
    public static function statistik(int $tripId): array
    {
        $inv = Db::first("SELECT COUNT(*) AS jml, COALESCE(SUM(total),0) AS nilai,
                COALESCE(SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END),0) AS sisa,
                COALESCE(SUM(CASE WHEN finalized_at IS NULL THEN 1 ELSE 0 END),0) AS draft,
                COALESCE(SUM(CASE WHEN balance > 0 THEN 1 ELSE 0 END),0) AS belum_lunas,
                COALESCE(SUM(CASE WHEN balance <= 0 AND (total > 0 OR paid > 0) THEN 1 ELSE 0 END),0) AS lunas,
                COALESCE(SUM(CASE WHEN balance < -0.5 THEN 1 ELSE 0 END),0) AS lebih,
                COALESCE(SUM(CASE WHEN balance <= 0 AND total <= 0 AND paid <= 0 THEN 1 ELSE 0 END),0) AS nol,
                COUNT(DISTINCT customer_id) AS customer
            FROM invoices WHERE trip_id = ? AND status <> 'batal' AND deleted_at IS NULL", [$tripId]) ?: [];
        $ord = Db::first('SELECT COUNT(*) AS baris, COALESCE(SUM(qty),0) AS qty,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END),0) AS belum_cek
            FROM orders WHERE trip_id = ? AND deleted_at IS NULL', ['belum_dicek', $tripId]) ?: [];
        $idInv = 'SELECT id FROM invoices WHERE trip_id = ?';
        $masuk = (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE voided_at IS NULL AND amount > 0
            AND COALESCE(method,'') NOT IN ('store credit','penyesuaian') AND invoice_id IN ($idInv)", [$tripId], 0);
        $refund = (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM store_credits WHERE kind = 'refund' AND status <> 'batal'
            AND source_invoice_id IN ($idInv)", [$tripId], 0);
        $keluar = ExpenseRepo::total(null, null, ['trip_id' => $tripId]);
        $kirim = (int)Db::val("SELECT COUNT(*) FROM shipments WHERE status IN ('draft','siap_kirim') AND (awb IS NULL OR awb = '')
            AND invoice_id IN (SELECT id FROM invoices WHERE trip_id = ? AND status <> 'batal' AND deleted_at IS NULL)", [$tripId], 0);   // v1.9.3: invoice batal tidak ikut dihitung
        $nilai = (float)($inv['nilai'] ?? 0);
        $bersih = $masuk - $refund;
        return [
            'invoice' => (int)($inv['jml'] ?? 0), 'customer' => (int)($inv['customer'] ?? 0),
            'nilai' => $nilai, 'sisa' => (float)($inv['sisa'] ?? 0),
            'draft' => (int)($inv['draft'] ?? 0), 'belum_lunas' => (int)($inv['belum_lunas'] ?? 0), 'lunas' => (int)($inv['lunas'] ?? 0),
            'lebih' => (int)($inv['lebih'] ?? 0), 'nol' => (int)($inv['nol'] ?? 0),
            'baris' => (int)($ord['baris'] ?? 0), 'qty' => (int)($ord['qty'] ?? 0), 'belum_cek' => (int)($ord['belum_cek'] ?? 0),
            'masuk' => $masuk, 'refund' => $refund, 'bersih' => $bersih,
            'pengeluaran' => $keluar,
            // laba kas = uang yang benar-benar masuk dikurangi biaya; potensi = bila semua tagihan lunas
            'laba_kas' => $bersih - $keluar, 'laba_potensi' => $nilai - $keluar,
            'kirim_belum' => $kirim,
            'rs' => ReadyStock::omzetTrip($tripId),   // v1.9.0: omzet Ready Stock (sudah termasuk di 'nilai')
        ];
    }

    /** Ringkasan murah semua batch (untuk tabel di Pengaturan): satu query per jenis data, bukan per batch. */
    public static function ringkasan(): array
    {
        $out = [];
        foreach (Db::all("SELECT trip_id, COUNT(*) AS jml, COALESCE(SUM(total),0) AS nilai,
                COALESCE(SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END),0) AS sisa
            FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL GROUP BY trip_id") as $r) {
            $out[(int)$r['trip_id']] = ['invoice' => (int)$r['jml'], 'nilai' => (float)$r['nilai'], 'sisa' => (float)$r['sisa']];
        }
        return $out;
    }

    /**
     * Tutup batch. Tidak menghapus apa pun. Mengembalikan hal-hal yang MASIH menggantung supaya admin tahu
     * (invoice belum lunas, masih draft, barang belum dicek) — bukan penghalang.
     */
    public static function tutup(int $id, string $catatan = ''): array
    {
        $t = self::find($id);
        if (!$t) throw new RuntimeException('Batch tidak ditemukan.');
        if (!empty($t['closed_at'])) throw new RuntimeException('Batch ini sudah ditutup.');
        $baru = ['closed_at' => Util::now(), 'closed_by' => Auth::username(), 'close_note' => mb_substr(trim($catatan), 0, 500),
                 'active' => 0, 'pub_status' => 'SELESAI'];
        Db::update('trips', $baru, 'id = :id', ['id' => $id]);
        Audit::log('trip_ditutup', 'trip', $id, $t, $baru);
        return self::statistik($id);
    }

    /** Buka kembali batch yang sudah ditutup (misal ada yang lupa dimasukkan). */
    public static function bukaLagi(int $id): void
    {
        $t = self::find($id);
        if (!$t) throw new RuntimeException('Batch tidak ditemukan.');
        if (empty($t['closed_at']) && (int)$t['active'] === 1) return;
        $baru = ['closed_at' => null, 'closed_by' => null, 'close_note' => null, 'active' => 1, 'archived_at' => null, 'pub_status' => 'BUKA'];
        Db::update('trips', $baru, 'id = :id', ['id' => $id]);
        Audit::log('trip_dibuka_lagi', 'trip', $id, $t, $baru);
    }

    /* ----------------------------- buku trip (v1.7.9) ----------------------------- */

    /**
     * Trip yang "sedang jalan" pada suatu tanggal = trip terbaru yang sudah dibuat pada/ sebelum tanggal itu
     * (tanggal tutup sengaja diabaikan: pembayaran yang datang sesudah trip ditutup tetap milik trip itu sampai ada
     * trip baru). 0 = tanggal itu sebelum trip pertama.
     */
    public static function untukTanggal(?string $tanggal): int
    {
        $d = substr((string)$tanggal, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return self::bawaan();
        $id = (int)Db::val("SELECT id FROM trips WHERE SUBSTR(created_at,1,10) <= ? ORDER BY created_at DESC, id DESC LIMIT 1", [$d], 0);
        return $id;
    }

    /** Trip tempat sebuah invoice berada (0 bila tanpa trip / tidak ada). */
    public static function tripInvoice(?int $invoiceId): int
    {
        return $invoiceId ? (int)Db::val('SELECT trip_id FROM invoices WHERE id = ?', [$invoiceId], 0) : 0;
    }

    /**
     * v1.7.9 — isi kolom trip_id untuk data lama (request, bukti bayar, mutasi bank, CO Shopee, pembayaran tanpa invoice).
     * Yang menempel ke invoice/order mengikuti trip-nya; yang bebas ditentukan dari tanggalnya. Sekali jalan, tidak
     * menghapus atau mengubah angka apa pun.
     */
    public static function isiBukuLama(array &$log): void
    {
        if (Settings::get('trip_buku_v21') === '1') return;
        $n = 0;
        // 1) yang menempel ke invoice / order / pembayaran: ikut trip-nya (satu query per jenis)
        $n += Db::run('UPDATE payments SET trip_id = (SELECT i.trip_id FROM invoices i WHERE i.id = payments.invoice_id) WHERE trip_id IS NULL AND invoice_id > 0')->rowCount();
        $n += Db::run('UPDATE customer_requests SET trip_id = (SELECT i.trip_id FROM invoices i WHERE i.id = customer_requests.invoice_id) WHERE trip_id IS NULL AND invoice_id > 0')->rowCount();
        $n += Db::run('UPDATE customer_requests SET trip_id = (SELECT o.trip_id FROM orders o WHERE o.id = customer_requests.order_id) WHERE trip_id IS NULL AND order_id > 0')->rowCount();
        $n += Db::run('UPDATE payment_proofs SET trip_id = (SELECT i.trip_id FROM invoices i WHERE i.id = payment_proofs.invoice_id) WHERE trip_id IS NULL AND invoice_id > 0')->rowCount();
        $n += Db::run('UPDATE shopee_checkouts SET trip_id = (SELECT i.trip_id FROM invoices i WHERE i.id = shopee_checkouts.invoice_id) WHERE trip_id IS NULL AND invoice_id > 0')->rowCount();
        // mutasi bank yang sudah dicocokkan ke pembayaran / pengeluaran
        $n += Db::run('UPDATE bank_transactions SET trip_id = (SELECT p.trip_id FROM payments p WHERE p.bank_tx_id = bank_transactions.id AND p.voided_at IS NULL ORDER BY p.id LIMIT 1)
                       WHERE trip_id IS NULL AND EXISTS (SELECT 1 FROM payments p2 WHERE p2.bank_tx_id = bank_transactions.id AND p2.voided_at IS NULL)')->rowCount();
        $n += Db::run('UPDATE bank_transactions SET trip_id = (SELECT e.trip_id FROM expenses e WHERE e.id = bank_transactions.expense_id)
                       WHERE trip_id IS NULL AND expense_id > 0 AND EXISTS (SELECT 1 FROM expenses e2 WHERE e2.id = bank_transactions.expense_id)')->rowCount();
        // 2) sisanya: dari tanggal
        $tabel = [
            ['payments', 'paid_at'], ['customer_requests', 'created_at'], ['payment_proofs', 'created_at'],
            ['shopee_checkouts', 'created_at'], ['bank_transactions', 'tx_date'],
        ];
        foreach ($tabel as [$t, $kolomTgl]) {
            foreach (Db::all("SELECT id, $kolomTgl AS tgl FROM $t WHERE trip_id IS NULL") as $r) {
                $d = substr((string)$r['tgl'], 0, 10);
                $trip = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? self::untukTanggal($d) : 0;
                Db::run("UPDATE $t SET trip_id = ? WHERE id = ?", [$trip, (int)$r['id']]);
                $n++;
            }
            // NULL yang tersisa (mis. subquery tidak menemukan apa-apa) dianggap tanpa trip
            Db::run("UPDATE $t SET trip_id = 0 WHERE trip_id IS NULL");
        }
        // tanggal request lama = tanggal request itu masuk
        Db::run("UPDATE customer_requests SET req_date = SUBSTR(created_at,1,10) WHERE req_date IS NULL AND created_at IS NOT NULL");
        Settings::set('trip_buku_v21', '1');
        $log[] = "isi buku trip untuk $n baris data lama";
    }

    /* ----------------------------- invoice tanpa batch ----------------------------- */

    /** Invoice lama yang trip_id-nya 0, dikelompokkan per periode. */
    public static function tanpaBatch(): array
    {
        return Db::all("SELECT i.period_id, p.start_date, p.end_date, COUNT(*) AS jml, COALESCE(SUM(i.total),0) AS nilai
            FROM invoices i LEFT JOIN periods p ON p.id = i.period_id
            WHERE i.trip_id = 0 AND i.status <> 'batal' AND i.deleted_at IS NULL AND (i.total <> 0 OR i.paid <> 0)
            GROUP BY i.period_id, p.start_date, p.end_date ORDER BY p.start_date DESC, i.period_id DESC");
    }

    /**
     * Pindahkan semua invoice tanpa batch milik satu periode ke sebuah batch (order di dalamnya ikut).
     * Satu customer hanya boleh punya satu invoice per periode+batch, jadi yang bentrok dilewati dan dilaporkan.
     * @return array{pindah:int,lewat:int,bentrok:array}
     */
    public static function tetapkan(int $periodId, int $tripId): array
    {
        $t = self::find($tripId);
        if (!$t) throw new RuntimeException('Batch tujuan tidak ditemukan.');
        $pindah = 0; $bentrok = [];
        Db::transaction(function () use ($periodId, $tripId, &$pindah, &$bentrok) {
            $rows = Db::all("SELECT id, customer_id, number FROM invoices WHERE trip_id = 0 AND period_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id", [$periodId]);
            foreach ($rows as $r) {
                // v1.7.10: satu invoice per customer per trip → bentrok bila customer itu sudah punya invoice di trip tujuan
                $ada = (int)Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND trip_id = ? AND status <> 'batal' AND deleted_at IS NULL",
                    [(int)$r['customer_id'], $tripId], 0);
                if ($ada) { $bentrok[] = $r['number']; continue; }
                Db::update('invoices', ['trip_id' => $tripId], 'id = :id', ['id' => (int)$r['id']]);
                Db::run('UPDATE orders SET trip_id = ? WHERE invoice_id = ?', [$tripId, (int)$r['id']]);
                // v1.9.3: semua catatan turunan ikut pindah buku trip (dulu tertinggal di buku lama: laporan trip, buku bank, stok lebih, riwayat belanja salah)
                $iid = (int)$r['id'];
                foreach (['payments', 'payment_proofs', 'shopee_checkouts', 'customer_requests'] as $tb) {
                    try { Db::run("UPDATE $tb SET trip_id = ? WHERE invoice_id = ?", [$tripId, $iid]); } catch (Throwable $e) { @error_log("tetapkan $tb: " . $e->getMessage()); }
                }
                try { Db::run('UPDATE bank_transactions SET trip_id = ? WHERE id IN (SELECT bank_tx_id FROM payments WHERE invoice_id = ? AND bank_tx_id IS NOT NULL AND voided_at IS NULL)', [$tripId, $iid]); } catch (Throwable $e) { @error_log('tetapkan bank: ' . $e->getMessage()); }
                try { Db::run('UPDATE stok_lebih SET trip_id = ? WHERE order_id IN (SELECT id FROM orders WHERE invoice_id = ?)', [$tripId, $iid]); } catch (Throwable $e) { @error_log('tetapkan stok_lebih: ' . $e->getMessage()); }
                try { Db::run('UPDATE belanja_log SET trip_id = ? WHERE invoice_id = ?', [$tripId, $iid]); } catch (Throwable $e) { @error_log('tetapkan belanja_log: ' . $e->getMessage()); }
                $pindah++;
            }
        });
        Audit::log('invoice_tanpa_batch_ditetapkan', 'trip', $tripId, null, ['period_id' => $periodId, 'pindah' => $pindah, 'bentrok' => count($bentrok)]);
        return ['pindah' => $pindah, 'lewat' => count($bentrok), 'bentrok' => $bentrok];
    }

    /* ----------------------------- peringatan ----------------------------- */

    /**
     * Peringatan untuk dashboard.
     *  - tingkat 'popup' (perlu tindakan): semua batch sudah ditutup tetapi masih ada order baru masuk sesudahnya.
     *  - tingkat 'info'  (sekadar pengingat, tidak mengganggu): batch yang sudah ditutup masih punya invoice yang belum lunas.
     */
    public static function peringatan(): array
    {
        $w = [];
        $tutupTerakhir = Db::first('SELECT id, name, closed_at FROM trips WHERE closed_at IS NOT NULL ORDER BY closed_at DESC, id DESC LIMIT 1');
        if ($tutupTerakhir && !self::bawaan()) {
            $n = (int)Db::val("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND created_at > ?", [$tutupTerakhir['closed_at']], 0);
            if ($n > 0) $w[] = ['jenis' => 'tanpa_batch', 'tingkat' => 'popup', 'n' => $n, 'trip' => $tutupTerakhir,
                'teks' => $n . ' order baru masuk sesudah batch "' . $tutupTerakhir['name'] . '" ditutup, dan belum ada batch baru yang berjalan.'];
        }
        foreach (Db::all("SELECT t.id, t.name, COUNT(*) AS n, COALESCE(SUM(i.balance),0) AS sisa
                          FROM invoices i JOIN trips t ON t.id = i.trip_id
                          WHERE t.closed_at IS NOT NULL AND i.status <> 'batal' AND i.deleted_at IS NULL AND i.balance > 0
                          GROUP BY t.id, t.name ORDER BY t.closed_at DESC LIMIT 5") as $r) {
            $w[] = ['jenis' => 'belum_lunas_tertutup', 'tingkat' => 'info', 'n' => (int)$r['n'], 'trip' => $r, 'sisa' => (float)$r['sisa'],
                'teks' => 'Batch "' . $r['name'] . '" sudah ditutup tetapi masih ada ' . (int)$r['n'] . ' invoice belum lunas (' . Util::rp((float)$r['sisa']) . ').'];
        }
        return $w;
    }

    /* ----------------------------- rapikan data lama ----------------------------- */

    /**
     * Sekali jalan saat pembaruan: batch yang sudah dimatikan di Pengaturan tetapi masih "BUKA" di website
     * ditandai tutup; tahun tanggal yang salah ketik (2926 → 2026) dibetulkan. Tidak ada data yang dihapus.
     */
    public static function migrasi(array &$log): void
    {
        if (Settings::get('trip_migrasi_v14') === '1') return;
        foreach (Db::all('SELECT * FROM trips') as $t) {
            $ubah = [];
            foreach (['start_date', 'end_date'] as $k) {
                if (!empty($t[$k]) && preg_match('/^(\d{4})-(\d{2}-\d{2})/', (string)$t[$k], $m) && (int)$m[1] >= 2500 && (int)$m[1] <= 2999) {
                    $ubah[$k] = ((int)$m[1] - 900) . '-' . $m[2];
                }
            }
            if ((int)$t['active'] === 0 && empty($t['closed_at']) && empty($t['archived_at'])) {
                $ubah['closed_at'] = $t['created_at'] ?: Util::now();
                $ubah['closed_by'] = 'sistem (v1.4.0)';
                $ubah['pub_status'] = 'SELESAI';
            }
            if ($ubah) { Db::update('trips', $ubah, 'id = :id', ['id' => (int)$t['id']]); $log[] = 'rapikan trip #' . $t['id']; }
        }
        Settings::set('trip_migrasi_v14', '1');
    }
}
