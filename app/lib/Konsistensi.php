<?php
/**
 * Konsistensi (v1.9.2) — pemeriksaan bahwa angka di Order, Daftar belanja, Packing, Invoice, Stok lebih, dan Prioritas saling cocok.
 * Hanya MEMBACA, kecuali perbaiki() yang menghitung ulang dari data asli (tidak pernah mengarang angka).
 */
class Konsistensi
{
    /** Tiap pemeriksaan: kode, judul, penjelasan, jumlah temuan, contoh, tombol perbaiki (opsional), tautan (opsional). */
    public static function cek(): array
    {
        $hasil = [];
        $tambah = function (string $kode, string $judul, string $info, array $rows, ?string $perbaiki = null, ?array $link = null, string $tingkat = 'salah') use (&$hasil) {
            $rows = array_map(fn($x) => is_array($x) ? (string)($x['label'] ?? '') : (string)$x, $rows);   // baris contoh selalu teks
            $hasil[] = ['kode' => $kode, 'judul' => $judul, 'info' => $info, 'n' => count($rows), 'contoh' => array_slice($rows, 0, 8),
                        'perbaiki' => $perbaiki, 'link' => $link, 'tingkat' => $tingkat, 'status' => $rows ? ($tingkat === 'info' ? 'info' : 'salah') : 'ok'];
        };
        $ids = fn(array $r, string $k = 'label') => array_map(fn($x) => (string)$x[$k], $r);

        // ---- A. Angka invoice & order ----
        $tambah('subtotal', 'Subtotal baris barang sama dengan jumlah ditagih × harga',
            'Setiap baris order: subtotal = pcs yang ditagih × harga satuan.',
            $ids(Db::all("SELECT o.id, CONCAT(i.number, ' · ', o.item_name) AS label FROM orders o JOIN invoices i ON i.id = o.invoice_id
                          WHERE o.deleted_at IS NULL AND i.deleted_at IS NULL AND i.status <> 'batal' AND o.takeout = 0 AND ABS(o.subtotal - o.billed_qty * o.unit_price) > 0.5 LIMIT 200")), 'invoice');
        $tambah('billed', 'Jumlah ditagih sesuai status Packing',
            'Ada = qty, Kurang = qty tersedia, Kosong = 0.',
            $ids(Db::all("SELECT o.id, CONCAT(i.number, ' · ', o.item_name) AS label FROM orders o JOIN invoices i ON i.id = o.invoice_id
                          WHERE o.deleted_at IS NULL AND i.deleted_at IS NULL AND i.status <> 'batal' AND o.takeout = 0
                            AND o.billed_qty <> (CASE WHEN o.status = 'kurang' THEN o.qty_available WHEN o.status = 'kosong' THEN 0 ELSE o.qty END) LIMIT 200")), 'invoice');
        $tambah('item_total', 'Nilai barang invoice = jumlah subtotal barangnya',
            'Kolom "nilai barang" invoice dihitung dari baris order yang masih ditagih.',
            $ids(Db::all("SELECT i.id, i.number AS label FROM invoices i WHERE i.deleted_at IS NULL AND i.status <> 'batal'
                          AND ABS(i.item_total - COALESCE((SELECT SUM(CASE WHEN o.takeout = 1 THEN 0 ELSE o.subtotal END) FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL), 0)) > 0.5 LIMIT 200")), 'invoice');
        $tambah('dibayar', 'Dibayar = jumlah pembayaran yang berlaku',
            'Pembayaran yang dibatalkan (void) tidak dihitung.',
            $ids(Db::all("SELECT i.id, i.number AS label FROM invoices i WHERE i.deleted_at IS NULL
                          AND ABS(i.paid - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = i.id AND p.voided_at IS NULL), 0)) > 0.5 LIMIT 200")), 'invoice');
        $tambah('sisa', 'Sisa = total − dibayar',
            '', $ids(Db::all("SELECT i.id, i.number AS label FROM invoices i WHERE i.deleted_at IS NULL AND ABS(i.balance - (i.total - i.paid)) > 0.5 LIMIT 200")), 'invoice');
        $tambah('total', 'Total = nilai barang + biaya + tagihan sebelumnya − diskon − voucher',
            'Tidak pernah di bawah Rp 0.',
            $ids(Db::all("SELECT i.id, i.number AS label FROM invoices i WHERE i.deleted_at IS NULL AND i.status <> 'batal'
                          AND ABS(i.total - (CASE WHEN i.item_total + i.extra_fee + i.prev_balance - i.discount - COALESCE(i.voucher_discount, 0) < 0 THEN 0
                                                  ELSE i.item_total + i.extra_fee + i.prev_balance - i.discount - COALESCE(i.voucher_discount, 0) END)) > 0.5 LIMIT 200")), 'invoice');
        $tambah('pemilik', 'Barang berada di invoice milik customer yang sama',
            'Order dan invoice-nya harus milik customer yang sama.',
            $ids(Db::all("SELECT o.id, CONCAT(i.number, ' · ', o.item_name) AS label FROM orders o JOIN invoices i ON i.id = o.invoice_id
                          WHERE o.deleted_at IS NULL AND o.customer_id <> i.customer_id LIMIT 200")));
        $tambah('invoice_batal', 'Tidak ada barang aktif di invoice yang dibatalkan / dihapus', '',
            $ids(Db::all("SELECT o.id, CONCAT(i.number, ' · ', o.item_name) AS label FROM orders o JOIN invoices i ON i.id = o.invoice_id
                          WHERE o.deleted_at IS NULL AND (i.status = 'batal' OR i.deleted_at IS NOT NULL) LIMIT 200")));

        // ---- A2. Gambar / PDF invoice panjang ----
        $lama = InvoiceImage::daftarPerluDibuatUlang();
        $tambah('pdf_panjang', 'Gambar & PDF invoice panjang sudah per halaman',
            'Invoice panjang buatan versi lama berisi satu halaman dengan huruf sangat kecil (tak terbaca). Dibuat ulang otomatis saat invoice dibuka, atau sekaligus dengan tombol Perbaiki.',
            array_map(fn($id) => (string)Db::val('SELECT number FROM invoices WHERE id = ?', [$id], ''), array_slice($lama, 0, 200)), 'pdf_panjang');

        // ---- B. Daftar belanja = Order (dua cara menghitung harus sama) ----
        $selisih = [];
        foreach (Db::all('SELECT id, name FROM trips ORDER BY id') as $t) {
            $w = 'o.deleted_at IS NULL AND o.takeout = 0 AND o.trip_id = ' . (int)$t['id'];
            $ring = Belanja::ringkasan('orders o', $w, [], 'o');
            $pcs = 0; $sudah = 0; $belum = 0; $nilai = 0.0;
            foreach (Db::all("SELECT o.qty, o.status, o.qty_available, o.deleted_at, o.tidak_ada, o.takeout, o.bought_at, o.bought_qty, o.unit_price FROM orders o WHERE COALESCE(o.rs, 0) = 0 AND $w") as $o) {
                $pcs += Belanja::butuh($o); $sudah += Belanja::pcsSudah($o); $belum += Belanja::pcsBelum($o); $nilai += Belanja::pcsBelum($o) * (float)$o['unit_price'];
            }
            if ($ring['pcs'] !== $pcs || $ring['pcs_sudah'] !== $sudah || $ring['pcs_belum'] !== $belum || abs($ring['nilai_belum'] - $nilai) > 0.5)
                $selisih[] = ['label' => $t['name'] . ': SQL ' . $ring['pcs_sudah'] . '/' . $ring['pcs'] . ' pcs vs hitung ulang ' . $sudah . '/' . $pcs];
        }
        $tambah('belanja', 'Angka Daftar belanja (pcs & nilai) sama dengan hitung ulang dari Order', 'Dihitung dua cara berbeda; harus identik di setiap trip.', $ids($selisih));

        // ---- C. Stok lebih ----
        $hilang = []; $basi = [];
        // v1.9.3: dua peta sekali jalan (dulu 2 query per barang terbeli) dan hanya kolom yang dipakai
        $menunggu = []; $pernah = [];
        foreach (Db::all('SELECT order_id, status, qty_lebih FROM stok_lebih ORDER BY id ASC') as $x) {
            $pernah[(int)$x['order_id']] = true;
            if ((string)$x['status'] === 'menunggu') $menunggu[(int)$x['order_id']] = (int)$x['qty_lebih'];
        }
        $mulai = StokLebih::mulai();
        foreach (Db::all("SELECT id, item_name, qty, status, qty_available, deleted_at, tidak_ada, tidak_ada_at, takeout, bought_at, bought_qty FROM orders WHERE bought_at IS NOT NULL AND COALESCE(rs, 0) = 0") as $o) {
            $lebih = Belanja::lebih($o);
            if ($lebih <= 0) continue;
            $sebelum = (!empty($o['deleted_at']) && (string)$o['deleted_at'] < $mulai) || (empty($o['deleted_at']) && !empty($o['tidak_ada']) && (string)$o['tidak_ada_at'] < $mulai);
            $ada = $menunggu[(int)$o['id']] ?? null;
            if ($ada === null && !$sebelum) $hilang[] = ['label' => $o['item_name'] . ' — lebih ' . $lebih . ' pcs tanpa catatan'];
            elseif ($ada !== null && $ada !== $lebih) $basi[] = ['label' => $o['item_name'] . ' — tercatat ' . $ada . ', seharusnya ' . $lebih];
        }
        $tambah('stok_hilang', 'Barang terbeli berlebih punya catatan Stok lebih', 'Setiap kelebihan pcs (dibeli lebih dari kebutuhan) harus tercatat menunggu keputusan.', $ids($hilang), 'stok_lebih', ['stoklebih', 'Stok lebih']);
        $tambah('stok_basi', 'Jumlah di catatan Stok lebih sama dengan kenyataan', '', $ids($basi), 'stok_lebih', ['stoklebih', 'Stok lebih']);
        $riw = StokLebih::kandidatRiwayat();
        $tambah('riwayat', 'Barang lama (dibeli lalu dihapus) yang belum ditinjau', 'Terjadi sebelum pencatatan stok lebih otomatis; perlu keputusanmu satu per satu.',
            array_map(fn($r) => ['label' => $r['item_name'] . ' — ' . $r['pcs'] . ' pcs'], $riw), null, ['stoklebih/riwayat', 'Tinjau barang lama'], 'info');

        // ---- D. Bank & bukti bayar ----
        $tambah('pending_lama', 'Transaksi bank PENDING yang tertahan lebih dari 7 hari', 'Biasanya sudah final di BCA; versi finalnya mungkin belum diimpor.',
            array_map(fn($r) => ['label' => $r['tx_date'] . ' · ' . Util::rp($r['amount']) . ' · ' . mb_substr((string)$r['description'], 0, 40)],
                Db::all("SELECT tx_date, amount, description FROM bank_transactions WHERE pending = 1 AND tx_date < ? ORDER BY tx_date LIMIT 200", [Util::addDays(Util::today(), -7)])), null, ['bank', 'Mutasi bank'], 'info');
        $tambah('diakui_lama', 'Bukti Approved lebih dari 7 hari belum dicatat sebagai pembayaran', '',
            array_map(fn($r) => ['label' => '#' . $r['id'] . ' · ' . Util::rp($r['amount']) . ' · ' . $r['paid_date']],
                Db::all("SELECT id, amount, paid_date FROM payment_proofs WHERE status = 'diakui' AND reviewed_at < ? ORDER BY id LIMIT 200", [date('Y-m-d H:i:s', time() - 7 * 86400)])), null, ['bukti', 'Bukti bayar'], 'info');

        // ---- E. Prioritas ----
        if (Prioritas::aktif()) {
            $args = [];
            $sal = [];
            $tiers = Prioritas::tiers();
            foreach (Db::all("SELECT c.id, c.invoice_name, c.prio_rank, c.prio_manual, c.belanja_awal,
                    COALESCE((SELECT SUM(i.item_total) FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL AND i.status <> 'batal'), 0) AS tot
                    FROM customers c WHERE (c.merged_into IS NULL OR c.merged_into = 0)") as $c) {
                if (Prioritas::dasar() !== 'nilai' || Prioritas::periode() !== 'semua' || Prioritas::minTrip() > 0) break;   // pemeriksaan sederhana hanya untuk aturan bawaan
                [$rank] = Prioritas::tingkat((float)$c['tot'] + (float)$c['belanja_awal'], 99, $tiers, 0, (string)$c['prio_manual']);
                if ($rank !== (int)$c['prio_rank']) $sal[] = ['label' => $c['invoice_name'] . ': tersimpan tingkat ' . (int)$c['prio_rank'] . ', seharusnya ' . $rank];
            }
            $tambah('prioritas', 'Tingkat prioritas customer sesuai total belanjanya', '', $ids($sal), 'prioritas', ['prioritas', 'Customer prioritas']);
        }

        // ---- F. Data pendukung ----
        $tambah('wa_dobel', 'Nomor WhatsApp dipakai lebih dari satu customer', 'Bisa jadi orang yang sama dengan dua nama — pertimbangkan Satukan Customer.',
            array_map(fn($r) => ['label' => Util::phonePretty((string)$r['wa']) . ' — ' . $r['n'] . ' customer'],
                Db::all("SELECT wa, COUNT(*) AS n FROM customers WHERE wa <> '' AND (merged_into IS NULL OR merged_into = 0) GROUP BY wa HAVING COUNT(*) > 1")), null, ['customers', 'Customer'], 'info');
        // ---- v1.9.3: temuan audit ----
        $tambah('refund_positif', 'Pengembalian dana tercatat bernilai positif',
            'Pengembalian dana harus negatif; bila positif, dihitung sebagai uang masuk dan "dibayar" invoice membengkak.',
            $ids(Db::all("SELECT p.id, p.id AS label FROM payments p WHERE p.kind = 'refund' AND p.amount > 0 AND p.voided_at IS NULL LIMIT 200")));
        $tambah('bayar_tanpa_invoice', 'Pembayaran tanpa invoice',
            'Uang tercatat tetapi belum dialokasikan ke invoice mana pun.',
            $ids(Db::all("SELECT p.id, p.id AS label FROM payments p WHERE p.voided_at IS NULL AND (p.invoice_id IS NULL OR p.invoice_id = 0) LIMIT 200")));
        $tambah('bayar_trip_beda', 'Trip pembayaran berbeda dari trip invoicenya',
            'Laporan per trip jadi tidak cocok.',
            $ids(Db::all("SELECT p.id, p.id AS label FROM payments p JOIN invoices i ON i.id = p.invoice_id
                          WHERE p.voided_at IS NULL AND COALESCE(p.trip_id,0) <> COALESCE(i.trip_id,0) LIMIT 200")));
        $tambah('trip_kosong', 'Data tanpa buku trip (kolom trip kosong)', 'Seharusnya 0 (tanpa trip) atau nomor trip; kosong membuat data tak muncul di halaman mana pun.',
            array_map(fn($r) => $r['t'] . ': ' . $r['n'] . ' baris', array_filter(array_map(fn($t) => ['t' => $t, 'n' => (int)Db::val("SELECT COUNT(*) FROM $t WHERE trip_id IS NULL", [], 0)], ['orders', 'invoices', 'payments', 'bank_transactions']), fn($r) => $r['n'] > 0)));
        $tambah('customer_beda', 'Customer di invoice berbeda dari customer di barangnya', 'Biasanya akibat Satukan Customer lalu memulihkan invoice lama.',
            $ids(Db::all("SELECT DISTINCT i.id, i.number AS label FROM invoices i JOIN orders o ON o.invoice_id = i.id
                          WHERE i.deleted_at IS NULL AND o.deleted_at IS NULL AND o.customer_id <> i.customer_id LIMIT 200")), 'invoice');
        $tambah('order_trip_beda', 'Barang berada di invoice trip lain (buku trip bercampur)',
            'Barang dan invoicenya harus satu trip. Bila berbeda, invoice satu trip memuat barang trip lain. Buka invoicenya lalu pindahkan/hapus barang yang salah.',
            $ids(Db::all("SELECT DISTINCT i.id, i.number AS label FROM invoices i JOIN orders o ON o.invoice_id = i.id
                          WHERE i.deleted_at IS NULL AND i.status <> 'batal' AND o.deleted_at IS NULL AND o.trip_id <> i.trip_id LIMIT 200")));
        $tambah('batal_sisa', 'Invoice batal masih punya sisa tagihan',
            'Invoice batal seharusnya sisa Rp 0.',
            $ids(Db::all("SELECT i.id, i.number AS label FROM invoices i WHERE i.status = 'batal' AND i.balance <> 0 LIMIT 200")), 'invoice');
        $tambah('dihapus_tanpa_stok', 'Barang sudah dibeli lalu dihapus, tetapi belum ada di Stok lebih',
            'Buka Stok lebih → Tinjau barang lama.',
            $ids(Db::all("SELECT o.id, o.item_name AS label FROM orders o
                          WHERE o.deleted_at IS NOT NULL AND o.bought_at IS NOT NULL AND COALESCE(o.bought_qty, o.qty) > 0
                            AND NOT EXISTS (SELECT 1 FROM stok_lebih s WHERE s.order_id = o.id) LIMIT 200")), null, null, 'info');

        // ---- v32: Audit Duplikat CO Shopee & Sinkronisasi Pengiriman ----
        $tambah('co_dobel', 'Baris CO Shopee ganda (kosong/isi nanti) pada invoice yang sudah punya CO Shopee',
            'Terjadi bila pilihan kurir portal membuat baris CO baru sementara saldo sudah diisi di baris lain.',
            $ids(Db::all("SELECT i.id, CONCAT(i.number, ' (', COUNT(s.id), ' baris CO)') AS label
                          FROM shopee_checkouts s JOIN invoices i ON i.id = s.invoice_id
                          WHERE s.cancelled_at IS NULL AND i.deleted_at IS NULL
                          GROUP BY i.id, i.number
                          HAVING COUNT(s.id) > 1 AND SUM(CASE WHEN s.mode = 'nanti' AND (s.resi IS NULL OR s.resi = '') THEN 1 ELSE 0 END) > 0 LIMIT 200")), 'co_dobel');

        return $hasil;
    }

    /** Perbaikan yang aman (menghitung ulang dari data asli). @return string pesan hasil */
    public static function perbaiki(string $kode): string
    {
        if ($kode === 'invoice') {
            @set_time_limit(180);
            $batalIds = array_column(Db::all("SELECT id FROM invoices WHERE status = 'batal' AND (balance <> 0 OR total <> 0 OR item_total <> 0)"), 'id');
            foreach ($batalIds as $bid) InvoiceRepo::recalc((int)$bid);
            $ids = array_column(Db::all("SELECT DISTINCT i.id FROM invoices i WHERE i.deleted_at IS NULL AND i.status <> 'batal' AND (
                    ABS(i.item_total - COALESCE((SELECT SUM(CASE WHEN o.takeout = 1 THEN 0 ELSE o.subtotal END) FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL), 0)) > 0.5
                 OR ABS(i.paid - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = i.id AND p.voided_at IS NULL), 0)) > 0.5
                 OR ABS(i.balance - (i.total - i.paid)) > 0.5
                 OR EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0
                            AND (ABS(o.subtotal - o.billed_qty * o.unit_price) > 0.5 OR o.billed_qty <> (CASE WHEN o.status = 'kurang' THEN o.qty_available WHEN o.status = 'kosong' THEN 0 ELSE o.qty END))))"), 'id');
            foreach ($ids as $id) InvoiceRepo::recalc((int)$id);
            Audit::log('konsistensi_perbaiki', 'sistem', 'invoice', null, ['invoice' => count($ids)], 'Hitung ulang invoice yang selisih');
            return (count($ids) + count($batalIds)) . ' invoice dihitung ulang dari data barang & pembayarannya.';
        }
        if ($kode === 'stok_lebih') {
            StokLebih::$gagal = [];
            $n = StokLebih::sinkronSemua();
            Audit::log('konsistensi_perbaiki', 'sistem', 'stok_lebih', null, ['barang' => $n], 'Sinkron ulang stok lebih');
            return $n . ' barang diperiksa ulang untuk catatan Stok lebih' . (StokLebih::$gagal ? ' — ' . count(StokLebih::$gagal) . ' gagal, lihat log galat.' : '.');
        }
        if ($kode === 'pdf_panjang') {
            $r = InvoiceImage::buatUlangPanjang(25);
            return $r['dibuat'] . ' invoice panjang dibuat ulang per halaman.' . ($r['sisa'] > 0 ? ' Masih ada ' . $r['sisa'] . ' lagi — tekan Perbaiki sekali lagi.' : ' Semua sudah beres.');
        }
        if ($kode === 'prioritas') return 'Dihitung ulang: ' . Prioritas::selaraskanSemua() . ' customer berstatus prioritas.';
        if ($kode === 'co_dobel') {
            $n = KirimRepo::rapikanDobelCo(0);
            Audit::log('konsistensi_perbaiki', 'sistem', 'co_dobel', null, ['dibersihkan' => $n], 'Bersihkan baris CO Shopee ganda');
            return $n . ' baris CO Shopee duplikat tanpa saldo/resi berhasil digabung & dibersihkan.';
        }
        throw new InvalidArgumentException('Perbaikan tidak dikenal.');
    }
}
