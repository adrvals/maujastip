<?php
/**
 * bin/stress.php — mengisi database dengan data sebanyak beberapa TAHUN pemakaian,
 * lalu dipakai untuk mengukur apakah halaman tetap cepat saat data menumpuk.
 *
 * Pemakaian:
 *   JASTIP_SQLITE=/tmp/berat.sqlite php bin/stress.php [jumlah_bulan]
 *
 * Data yang dibuat sengaja fiktif (nama customer "STRESS 0001" dst) dan hanya
 * untuk pengujian kecepatan — jangan dijalankan pada database yang dipakai sungguhan.
 */
require __DIR__ . '/../app/boot.php';

$bulan = max(1, (int)($argv[1] ?? 36));
$hariTotal = $bulan * 30;
$mulai = strtotime('-' . $hariTotal . ' days');

echo "Mengisi data setara {$bulan} bulan pemakaian…\n";
$t0 = microtime(true);

$pdo = Db::pdo();
$pdo->beginTransaction();

/* ---------- periode 2 harian ---------- */
$periodIds = [];
for ($i = 0; $i < (int)($hariTotal / 2); $i++) {
    $s = date('Y-m-d', $mulai + $i * 2 * 86400);
    $e = date('Y-m-d', $mulai + ($i * 2 + 1) * 86400);
    $periodIds[] = Db::insert('periods', [
        'code' => 'STRESS-' . $i, 'start_date' => $s, 'end_date' => $e,
        'status' => 'tutup', 'created_at' => Util::now(),
    ]);
}
echo '  periode         : ' . count($periodIds) . "\n";

/* ---------- customer ---------- */
$custIds = [];
$jmlCust = max(200, $bulan * 25);
for ($i = 1; $i <= $jmlCust; $i++) {
    $nama = 'STRESS ' . str_pad((string)$i, 5, '0', STR_PAD_LEFT);
    $custIds[] = Db::insert('customers', [
        'code' => 'STR' . str_pad((string)$i, 6, '0', STR_PAD_LEFT),
        'invoice_name' => $nama, 'name_norm' => Util::nameKey($nama),
        'real_name' => 'Uji Beban ' . $i, 'wa' => '62812' . str_pad((string)$i, 8, '0', STR_PAD_LEFT),
        'city' => 'Jakarta', 'created_at' => Util::now(), 'updated_at' => Util::now(),
    ]);
}
echo '  customer        : ' . count($custIds) . "\n";

/* ---------- invoice + order + pembayaran ---------- */
$nInv = $nOrd = $nBayar = 0;
$barang = ['DAISO MEITO MILK TEA', 'MUJI CARD HOLDER', 'UNIQLO AIRISM UV', 'TOTEBAG TENUN',
           'GUNTING KUKU POLKADOT', 'KAOS KAKI JUDY', 'MUJI FACE TOWEL', 'SARASA 0.5 HITAM'];
foreach ($periodIds as $pi => $pid) {
    $perPeriode = 25;                      // 25 invoice tiap 2 hari
    for ($k = 0; $k < $perPeriode; $k++) {
        $cid = $custIds[($pi * $perPeriode + $k) % count($custIds)];
        $tgl = date('Y-m-d', $mulai + $pi * 2 * 86400);
        $total = 0;
        $invId = Db::insert('invoices', [
            'number' => 'INV-STR-' . $pi . '-' . $k, 'customer_id' => $cid, 'period_id' => $pid,
            'trip_id' => 0, 'version' => 1, 'status' => 'lunas',
            'item_total' => 0, 'extra_fee' => 0, 'discount' => 0, 'prev_balance' => 0,
            'total' => 0, 'paid' => 0, 'balance' => 0,
            'finalized_at' => $tgl . ' 20:00:00', 'sent_at' => $tgl . ' 20:05:00',
            'created_by' => 'stress', 'created_at' => $tgl . ' 10:00:00', 'updated_at' => $tgl . ' 20:05:00',
        ]);
        $nInv++;
        $jml = 2 + ($k % 3);
        for ($o = 0; $o < $jml; $o++) {
            $harga = 25000 + (($k + $o) % 8) * 15000;
            $qty = 1 + (($o + $k) % 3);
            $total += $harga * $qty;
            Db::insert('orders', [
                'customer_id' => $cid, 'period_id' => $pid, 'invoice_id' => $invId, 'trip_id' => 0,
                'item_name' => $barang[($pi + $o) % count($barang)], 'qty' => $qty,
                'unit_price' => $harga, 'subtotal' => $harga * $qty, 'source' => 'TikTok Live',
                'order_date' => $tgl, 'status' => 'ada', 'qty_available' => $qty, 'billed_qty' => $qty,
                'takeout' => 0, 'live_seq' => $o + 1, 'batch_uid' => 'STR-' . $invId . '-' . $o,
                'bought_at' => $tgl . ' 12:00:00', 'bought_by' => 'stress',
                'created_by' => 'stress', 'created_at' => $tgl . ' 10:00:00', 'updated_at' => $tgl . ' 10:00:00',
            ]);
            $nOrd++;
        }
        Db::update('invoices', ['item_total' => $total, 'total' => $total, 'paid' => $total, 'balance' => 0],
            'id = :id', ['id' => $invId]);
        Db::insert('payments', [
            'invoice_id' => $invId, 'customer_id' => $cid, 'amount' => $total, 'kind' => 'pelunasan',
            'method' => 'BCA', 'paid_at' => $tgl, 'sender_name' => 'STRESS', 'created_by' => 'stress',
            'created_at' => $tgl . ' 21:00:00',
        ]);
        $nBayar++;
    }
}
echo "  invoice         : $nInv\n  order           : $nOrd\n  pembayaran      : $nBayar\n";

/* ---------- mutasi bank: 450 transaksi tiap import (2 harian) ---------- */
$nBank = 0;
foreach ($periodIds as $pi => $pid) {
    $tgl = date('Y-m-d', $mulai + $pi * 2 * 86400);
    for ($b = 0; $b < 120; $b++) {
        Db::insert('bank_transactions', [
            'fingerprint' => md5('str' . $pi . '-' . $b), 'source_file' => 'stress.csv', 'account' => '8090900090',
            'tx_date' => $tgl, 'description' => 'TRSF E-BANKING CR ' . $pi . '/FTSCY/WS95031 uji beban STRESS ' . $b,
            'sender_name' => 'STRESS ' . str_pad((string)($b % 500), 5, '0', STR_PAD_LEFT),
            'amount' => 50000 + $b * 100, 'direction' => $b % 4 === 0 ? 'DB' : 'CR',
            'balance_after' => 1000000, 'branch' => '0998', 'ref' => 'WS95031',
            'status' => $b % 3 === 0 ? 'unmatched' : 'matched', 'note' => 'uji',
            'pending' => 0, 'pending_key' => md5('pk' . $pi . $b),
            'imported_by' => 'stress', 'imported_at' => $tgl . ' 22:00:00',
        ]);
        $nBank++;
    }
}
echo "  mutasi bank     : $nBank\n";

/* ---------- audit log: paling cepat menumpuk ---------- */
$nAudit = 0;
for ($i = 0; $i < $nInv * 6; $i++) {
    $tgl = date('Y-m-d H:i:s', $mulai + (int)($i / 6) * 2 * 86400 + 3600);
    Db::insert('audit_log', [
        'user_id' => 1, 'username' => 'stress', 'action' => 'invoice_diperbarui', 'entity' => 'invoice',
        'entity_id' => (string)(1 + $i % max(1, $nInv)),
        'before_json' => '{"total":100000}', 'after_json' => '{"total":150000}',
        'note' => 'uji beban', 'ip' => '127.0.0.1', 'created_at' => $tgl,
    ]);
    $nAudit++;
}
echo "  audit log       : $nAudit\n";

/* ---------- pengeluaran, pengiriman, pesan portal ---------- */
$nLain = 0;
foreach ($periodIds as $pi => $pid) {
    $tgl = date('Y-m-d', $mulai + $pi * 2 * 86400);
    Db::insert('expenses', [
        'tx_date' => $tgl, 'category_id' => 1, 'description' => 'Belanja uji beban', 'vendor' => 'Toko',
        'currency' => 'SGD', 'amount_original' => 100, 'rate' => 12500, 'rate_base' => 1,
        'amount_idr' => 1250000, 'rate_status' => 'ok', 'created_by' => 'stress', 'created_at' => Util::now(),
    ]);
    $nLain++;
}
for ($i = 0; $i < min(3000, $nInv); $i++) {
    Db::insert('notifications', [
        'kind' => 'minta_respon', 'customer_id' => $custIds[$i % count($custIds)], 'invoice_id' => $i + 1,
        'subject' => 'Minta segera direspon', 'message' => 'Uji beban pesan ' . $i, 'wa' => '628120000000',
        'status' => $i % 5 === 0 ? 'baru' : 'selesai', 'ip' => '127.0.0.1',
        'created_at' => date('Y-m-d H:i:s', $mulai + $i * 3600),
    ]);
    $nLain++;
}
echo "  data lain       : $nLain\n";

$pdo->commit();
printf("\nSelesai dalam %.1f detik.\n", microtime(true) - $t0);
