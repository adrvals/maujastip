<?php
/**
 * Oper barang (v30 #18) — memindahkan barang (sebagian atau semua pcs) dari invoice customer B ke customer C yang SUDAH ADA.
 *
 * Prinsip:
 *  - Hanya ke customer yang sudah terdaftar (tidak membuat customer baru), trip yang sama.
 *  - Bisa sebagian: baris dipecah. Baris baru di invoice C memakai urutan input baris asal (kolom urut),
 *    jadi posisinya di invoice C tetap sesuai urutan input aslinya.
 *  - Keadaan barang ikut: sudah dibeli (pcs dibagi), dicek ADA / KURANG, sudah disiapkan packing.
 *  - Customer TIDAK diberi tahu dan tidak melihat label apa pun. Admin melihat "↪ dioper ke C" / "↩ dari B" + Audit Log.
 *  - Barang Ready Stock tidak bisa dioper (terikat stok & pesanan RS).
 *  - Perlu persetujuan Owner bila barangnya sudah dibeli atau invoice asal sudah ada pembayaran (aksi 'oper').
 */
class Oper
{
    public const ALASAN = ['kesepakatan' => 'Kesepakatan customer', 'salah_input' => 'Salah input'];

    /** Alasan barang ini TIDAK bisa dioper (null = bisa). */
    public static function alasanTidakBisa(?array $o): ?string
    {
        if (!$o || !empty($o['deleted_at'])) return 'Barang tidak ditemukan (mungkin sudah dihapus).';
        if (!empty($o['rs'])) return 'Barang Ready Stock tidak bisa dioper — terikat ke stok & pesanan Ready Stock customernya.';
        if (self::maks($o) < 1) return 'Barang ini sedang tidak ditagih (tidak ada / kosong / dikeluarkan), jadi tidak ada yang bisa dioper.';
        $inv = InvoiceRepo::find((int)$o['invoice_id']);
        if (!$inv || (string)$inv['status'] === 'batal' || !empty($inv['deleted_at'])) return 'Invoice barang ini sudah dibatalkan / dihapus.';
        if (!empty($inv['shipped_at'])) return 'Paket invoice ini sudah dikirim, barangnya tidak bisa dioper lagi.';
        return null;
    }

    /** Jumlah pcs maksimal yang bisa dioper = pcs yang sedang ditagih. */
    public static function maks(array $o): int
    {
        if (!empty($o['deleted_at']) || !empty($o['tidak_ada']) || !empty($o['rs'])) return 0;
        return InvoiceRepo::billedQty($o);
    }

    /** Perlu persetujuan Owner? (sudah dibeli, atau invoice asal sudah ada pembayaran) */
    public static function perluSetuju(array $o): bool
    {
        if (!empty($o['bought_at'])) return true;
        return (float)Db::val('SELECT paid FROM invoices WHERE id = ?', [(int)$o['invoice_id']], 0) > 0.5;
    }

    private static function bq(array $o): int
    {
        if (empty($o['bought_at'])) return 0;
        return $o['bought_qty'] !== null ? max(0, (int)$o['bought_qty']) : (int)$o['qty'];
    }

    /** Periksa masukan; @return array{o:array,ke:array,qty:int,inv_asal:array,inv_tujuan:?array} */
    private static function periksa(int $orderId, int $qty, int $keCid): array
    {
        $o = OrderRepo::find($orderId);
        if ($x = self::alasanTidakBisa($o)) throw new RuntimeException($x);
        $maks = self::maks($o);
        if ($qty < 1) throw new InvalidArgumentException('Isi jumlah pcs yang dioper (minimal 1).');
        if ($qty > $maks) throw new InvalidArgumentException('Paling banyak ' . $maks . ' pcs yang bisa dioper dari barang ini.');
        $ke = $keCid > 0 ? CustomerRepo::find($keCid) : null;
        if (!$ke || !empty($ke['deleted_at']) || !empty($ke['merged_into'])) throw new InvalidArgumentException('Pilih customer tujuan yang sudah terdaftar.');
        if ((int)$ke['id'] === (int)$o['customer_id']) throw new InvalidArgumentException('Customer tujuan sama dengan pemilik barang.');
        $invTujuan = InvoiceRepo::cariDiTrip((int)$ke['id'], (int)$o['trip_id']);
        if ($invTujuan && !empty($invTujuan['shipped_at'])) throw new RuntimeException('Invoice ' . $ke['invoice_name'] . ' di trip ini sudah dikirim — barang tidak bisa dioper ke sana.');
        return ['o' => $o, 'ke' => $ke, 'qty' => $qty, 'inv_asal' => InvoiceRepo::find((int)$o['invoice_id']), 'inv_tujuan' => $invTujuan];
    }

    /**
     * Pratinjau dua tagihan (perkiraan; voucher & diskon dihitung ulang otomatis saat dijalankan).
     * @return array
     */
    public static function pratinjau(int $orderId, int $qty, int $keCid): array
    {
        $p = self::periksa($orderId, $qty, $keCid);
        $o = $p['o']; $a = $p['inv_asal']; $t = $p['inv_tujuan'];
        $nilai = Util::idr($qty * (float)$o['unit_price']);
        $asalTotal = (float)$a['total']; $asalBayar = (float)$a['paid'];
        $asalBaru = max(0.0, $asalTotal - $nilai);
        $tujTotal = $t ? (float)$t['total'] : 0.0; $tujBayar = $t ? (float)$t['paid'] : 0.0;
        $tujBaru = $tujTotal + $nilai;
        $dari = CustomerRepo::find((int)$o['customer_id']) ?: [];
        return [
            'barang' => (string)$o['item_name'], 'qty' => $qty, 'semua' => $qty >= (int)$o['qty'] && (string)$o['status'] !== 'kurang',
            'nilai' => $nilai, 'perlu_setuju' => self::perluSetuju($o), 'dibeli' => min($qty, self::bq($o)),
            'asal' => ['nama' => (string)($dari['invoice_name'] ?? ''), 'nomor' => (string)$a['number'], 'total' => $asalTotal, 'total_baru' => $asalBaru,
                       'bayar' => $asalBayar, 'sisa_baru' => $asalBaru - $asalBayar, 'lebih' => $asalBayar > $asalBaru + 0.5],
            'tujuan' => ['nama' => (string)$p['ke']['invoice_name'], 'nomor' => $t ? (string)$t['number'] : '(invoice baru)', 'total' => $tujTotal,
                         'total_baru' => $tujBaru, 'bayar' => $tujBayar, 'sisa_baru' => $tujBaru - $tujBayar, 'baru' => !$t],
        ];
    }

    /**
     * Jalankan oper. @return array{order_id:int,ke_order_id:int,invoice_asal:array,invoice_tujuan:array,oper_id:int}
     */
    public static function jalankan(int $orderId, int $qty, int $keCid, string $alasan, string $catatan = '', int $dariCid = 0): array
    {
        if (!isset(self::ALASAN[$alasan])) throw new InvalidArgumentException('Pilih alasan oper: Kesepakatan customer atau Salah input.');
        $catatan = trim(mb_substr(preg_replace('/\s+/u', ' ', $catatan), 0, 250));
        $hasil = InvoiceRepo::tunda(function () use ($orderId, $qty, $keCid, $alasan, $catatan, $dariCid) {
            return Db::transaction(function () use ($orderId, $qty, $keCid, $alasan, $catatan, $dariCid) {
                // kunci baris supaya dua admin tidak mengoper pcs yang sama bersamaan
                if (Db::isMysql()) Db::first('SELECT id FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
                $p = self::periksa($orderId, $qty, $keCid);
                $o = $p['o']; $ke = $p['ke'];
                // pemilik barang berubah sejak formulir dibuka (admin lain baru saja mengoper / memindahkan) → jangan oper lagi
                if ($dariCid > 0 && (int)$o['customer_id'] !== $dariCid) throw new RuntimeException('Barang ini baru saja dipindah / dioper admin lain. Muat ulang halamannya dulu.');
                $dari = CustomerRepo::find((int)$o['customer_id']) ?: [];
                $invAsal = (int)$o['invoice_id'];
                $invTujuan = InvoiceRepo::ensureForCustomer((int)$ke['id'], (int)$o['period_id'], (int)$o['trip_id']);
                $now = Util::now();
                $semua = $qty >= (int)$o['qty'] && (string)$o['status'] !== 'kurang';

                if ($semua) {
                    // seluruh baris pindah (id tetap; urutan input tetap)
                    Db::update('orders', ['customer_id' => (int)$ke['id'], 'invoice_id' => $invTujuan,
                                          'urut' => (int)($o['urut'] ?: $o['id']), 'updated_at' => $now], 'id = :id', ['id' => $orderId]);
                    StokLebih::pindahCustomer([$orderId], (int)$ke['id']);
                    $keOrder = $orderId;
                } else {
                    $bqLama = self::bq($o);
                    $bqKe = min($qty, $bqLama);
                    $bqSisa = $bqLama - $bqKe;
                    $status = (string)$o['status'];
                    // baris asal: jumlah berkurang
                    $asal = ['qty' => (int)$o['qty'] - $qty, 'updated_at' => $now];
                    if ($status === 'ada') { $asal['qty_available'] = $asal['qty']; }
                    elseif ($status === 'kurang') {
                        $asal['qty_available'] = max(0, (int)$o['qty_available'] - $qty);
                        if ($asal['qty_available'] === 0) $asal['takeout'] = 1;
                    }
                    if (!empty($o['bought_at'])) {
                        if ($bqSisa > 0) $asal['bought_qty'] = $bqSisa;
                        else { $asal['bought_at'] = null; $asal['bought_by'] = null; $asal['bought_qty'] = null; }
                    }
                    $tmp = $o; foreach ($asal as $k => $v) $tmp[$k] = $v;
                    $asal['billed_qty'] = InvoiceRepo::billedQty($tmp);
                    $asal['subtotal'] = Util::idr($asal['billed_qty'] * (float)$o['unit_price']);
                    Db::update('orders', $asal, 'id = :id', ['id' => $orderId]);

                    $statusKe = $status === 'kurang' ? 'ada' : $status;
                    $keOrder = Db::insert('orders', [
                        'customer_id' => (int)$ke['id'], 'period_id' => (int)$o['period_id'], 'invoice_id' => $invTujuan, 'trip_id' => (int)$o['trip_id'],
                        'item_name' => (string)$o['item_name'], 'photo' => (string)$o['photo'], 'qty' => $qty, 'unit_price' => (float)$o['unit_price'],
                        'subtotal' => Util::idr($qty * (float)$o['unit_price']), 'source' => (string)$o['source'], 'order_date' => $o['order_date'],
                        'notes' => (string)$o['notes'], 'status' => $statusKe, 'qty_available' => $statusKe === 'ada' ? $qty : 0, 'billed_qty' => $qty,
                        'takeout' => 0, 'takeout_reason' => '', 'live_seq' => (int)$o['live_seq'], 'batch_uid' => Util::uid('OPER'),
                        'bought_at' => $bqKe > 0 ? $o['bought_at'] : null, 'bought_by' => $bqKe > 0 ? $o['bought_by'] : null, 'bought_qty' => $bqKe > 0 ? $bqKe : null,
                        'checked_at' => $o['checked_at'], 'checked_by' => $o['checked_by'], 'prepared_at' => $o['prepared_at'], 'prepared_by' => $o['prepared_by'],
                        'tidak_ada' => 0, 'rs' => 0, 'rs_order_id' => 0,
                        'urut' => (int)($o['urut'] ?: $o['id']),
                        'created_by' => Auth::username(), 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                $operId = Db::insert('order_oper', [
                    'dari_order_id' => $orderId, 'ke_order_id' => $keOrder, 'dari_invoice_id' => $invAsal, 'ke_invoice_id' => $invTujuan,
                    'dari_customer_id' => (int)$o['customer_id'], 'ke_customer_id' => (int)$ke['id'],
                    'dari_nama' => (string)($dari['invoice_name'] ?? ''), 'ke_nama' => (string)$ke['invoice_name'], 'qty' => $qty,
                    'alasan' => $alasan, 'catatan' => $catatan, 'created_at' => $now,
                    'oleh' => Persetujuan::$replay !== null ? mb_substr((string)(Persetujuan::$replay['diajukan_nama'] ?? '') . ' · disetujui ' . Auth::username(), 0, 100) : Auth::username(),
                ]);
                $teks = 'Oper ' . $qty . ' pcs ' . $o['item_name'] . ' dari ' . ($dari['invoice_name'] ?? '?') . ' ke ' . $ke['invoice_name']
                      . ' (' . self::ALASAN[$alasan] . ($catatan !== '' ? ': ' . $catatan : '') . ')';
                Audit::log('oper_barang', 'order', $orderId, ['customer' => $dari['invoice_name'] ?? '', 'invoice_id' => $invAsal, 'qty' => (int)$o['qty']],
                    ['customer' => $ke['invoice_name'], 'invoice_id' => $invTujuan, 'qty_dioper' => $qty, 'order_baru' => $keOrder === $orderId ? null : $keOrder], $teks);
                InvoiceRepo::touchAfterChange($invAsal, $teks);
                InvoiceRepo::touchAfterChange($invTujuan, $teks);
                StokLebih::sinkron(array_unique([$orderId, $keOrder]), $teks);
                return ['order_id' => $orderId, 'ke_order_id' => $keOrder, 'inv_asal' => $invAsal, 'inv_tujuan' => $invTujuan, 'oper_id' => $operId];
            });
        });
        $hasil['invoice_asal'] = InvoiceRepo::find($hasil['inv_asal']) ?: [];
        $hasil['invoice_tujuan'] = InvoiceRepo::find($hasil['inv_tujuan']) ?: [];
        return $hasil;
    }

    /**
     * Label admin per baris order: "↪ dioper 2 pcs ke Sinta" (baris asal yang masih ada) / "↩ dari Rina" (baris hasil oper).
     * @return array<int,string[]>
     */
    public static function label(array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if (!$ids) return [];
        $out = [];
        try {
            foreach (array_chunk($ids, 500) as $pot) {
                $in = implode(',', $pot);
                foreach (Db::all("SELECT * FROM order_oper WHERE dari_order_id IN ($in) OR ke_order_id IN ($in) ORDER BY id") as $r) {
                    $d = (int)$r['dari_order_id']; $k = (int)$r['ke_order_id'];
                    if ($d === $k) { $out[$k][] = '↩ dari ' . $r['dari_nama']; continue; }      // seluruh baris dipindah
                    if (in_array($d, $pot, true)) $out[$d][] = '↪ ' . (int)$r['qty'] . ' pcs dioper ke ' . $r['ke_nama'];
                    if (in_array($k, $pot, true)) $out[$k][] = '↩ dari ' . $r['dari_nama'];
                }
            }
        } catch (Throwable $e) { /* tabel belum ada (sebelum migrasi) */ }
        return $out;
    }

    /** Riwayat oper keluar & masuk untuk satu invoice (kartu admin di halaman invoice). */
    public static function riwayatInvoice(int $invoiceId): array
    {
        try {
            return Db::all('SELECT r.*, o.item_name FROM order_oper r LEFT JOIN orders o ON o.id = r.dari_order_id
                            WHERE r.dari_invoice_id = ? OR r.ke_invoice_id = ? ORDER BY r.id DESC LIMIT 50', [$invoiceId, $invoiceId]);
        } catch (Throwable $e) { return []; }
    }
}
