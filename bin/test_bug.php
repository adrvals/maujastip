<?php
/**
 * bin/test_bug.php — uji regresi untuk bug yang ditemukan pada audit September 2026.
 * Jalankan: php bin/test_bug.php   (memakai database SQLite terpisah, data produksi aman)
 */
$dbFile = dirname(__DIR__) . '/storage/test_bug.sqlite';
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
putenv('JASTIP_SQLITE=' . $dbFile);
require __DIR__ . '/../app/boot.php';

Auth::createUser('tester', 'tester12345', 'Tester', 'owner', array_keys(Auth::PERMISSIONS));
$_SESSION['uid'] = (int)Db::val("SELECT id FROM users WHERE username='tester'", [], 0);
$LULUS = 0; $GAGAL = 0;
function uji(string $judul, callable $fn): void
{
    global $LULUS, $GAGAL;
    try { $r = $fn(); } catch (Throwable $e) { $r = 'EXCEPTION: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(); }
    if ($r === true) { $LULUS++; echo "  ✔ $judul\n"; }
    else { $GAGAL++; echo "  ✘ $judul\n      → $r\n"; }
}
$HARI = Util::today();

function siapFinal(string $nama): array
{
    $cid = CustomerRepo::create(['invoice_name' => $nama, 'wa' => '081234567' . random_int(100, 999)]);
    OrderRepo::add($cid, ['item_name' => 'BARANG AWAL', 'qty' => 1, 'unit_price' => 50000]);
    $inv = (int)Db::val('SELECT id FROM invoices WHERE customer_id = ?', [$cid]);
    foreach (InvoiceRepo::orders($inv) as $o) OrderRepo::setCheckStatus((int)$o['id'], 'ada');
    $r = InvoiceRepo::finalize($inv, true);
    return [$cid, $inv];
}

echo "\n=== UJI BUG AUDIT ===\n";

uji('B1. Tulis cepat: data > 1000 kolom form dikirim utuh lewat satu field JSON', function () {
    $rows = [];
    for ($i = 0; $i < 400; $i++) $rows[] = ['nama' => 'PEMBELI' . ($i % 40), 'barang' => 'BRG ' . $i, 'qty' => 1, 'harga' => 1000 + $i,
        'sumber' => '', 'catatan' => '', 'customer_id' => 0];
    $post = ['rows_json' => json_encode($rows), 'jumlah' => 400];
    $baca = OrderRepo::rowsFromPost($post);
    if (count($baca) !== 400) return 'terbaca ' . count($baca);
    $res = OrderRepo::commitBulk($baca, ['order_date' => Util::today()]);
    return $res['order'] === 400 ? true : 'tersimpan ' . $res['order'];
});

uji('B1b. Kiriman terpotong (jumlah tidak cocok) ditolak, bukan dilewati diam-diam', function () {
    $post = ['jumlah' => 300, 'nama' => array_fill(0, 140, 'A'), 'barang' => array_fill(0, 140, 'B')];
    try { OrderRepo::rowsFromPost($post); return 'tidak ada error'; }
    catch (RuntimeException $e) { return str_contains($e->getMessage(), '140') ? true : $e->getMessage(); }
});

uji('B2. Nama diubah di preview → order masuk ke nama yang baru, bukan customer lama', function () {
    $lama = CustomerRepo::create(['invoice_name' => 'SALAH KETIK']);
    $res = OrderRepo::commitBulk([['nama' => 'NAMA BENAR', 'barang' => 'X', 'qty' => 1, 'harga' => 1000, 'customer_id' => $lama]],
        ['order_date' => Util::today()]);
    $customerId = (int)Db::val('SELECT customer_id FROM orders WHERE invoice_id = ? AND item_name = ? ORDER BY id DESC LIMIT 1', [$res['invoice'][0], 'X'], 0);
    $c = CustomerRepo::find($customerId);
    return ($c['invoice_name'] ?? '') === 'NAMA BENAR' ? true : 'masuk ke ' . ($c['invoice_name'] ?? '(tidak ditemukan)');
});

uji('B3. Tulis cepat ke invoice final: 5 barang = 1 revisi, bukan 5 revisi', function () {
    [$cid, $inv] = siapFinal('REVISI BERANTAI');
    $v0 = (int)InvoiceRepo::find($inv)['version'];
    $rows = [];
    for ($i = 0; $i < 5; $i++) $rows[] = ['nama' => 'REVISI BERANTAI', 'barang' => 'TAMBAH ' . $i, 'qty' => 1, 'harga' => 1000];
    OrderRepo::commitBulk($rows, ['order_date' => Util::today()]);
    $i = InvoiceRepo::find($inv);
    return ((int)$i['version'] - $v0) === 1 ? true : 'naik ' . ((int)$i['version'] - $v0) . ' versi, nomor ' . $i['number'];
});

uji('B4. Tekan ADA lagi pada barang yang sudah ADA tidak membuat revisi baru', function () {
    [$cid, $inv] = siapFinal('TEKAN ULANG');
    $v0 = (int)InvoiceRepo::find($inv)['version'];
    foreach (InvoiceRepo::orders($inv) as $o) OrderRepo::setCheckStatus((int)$o['id'], 'ada');
    $v1 = (int)InvoiceRepo::find($inv)['version'];
    return $v1 === $v0 ? true : "versi $v0 -> $v1";
});

uji('B5. Tandai semua ADA (packing massal) pada invoice final = paling banyak 1 revisi', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'PACKING MASSAL', 'wa' => '081299990001']);
    for ($i = 0; $i < 6; $i++) OrderRepo::add($cid, ['item_name' => 'B' . $i, 'qty' => 2, 'unit_price' => 1000]);
    $inv = (int)Db::val('SELECT id FROM invoices WHERE customer_id = ?', [$cid]);
    InvoiceRepo::finalize($inv, true);
    $v0 = (int)InvoiceRepo::find($inv)['version'];
    $ids = array_column(InvoiceRepo::orders($inv), 'id');
    OrderRepo::tandaiBanyak($ids, 'kurang', 1);
    $v1 = (int)InvoiceRepo::find($inv)['version'];
    return ($v1 - $v0) <= 1 ? true : 'naik ' . ($v1 - $v0) . ' versi';
});

uji('B6. Harga "140k", "140rb", "1,5jt" terbaca benar', function () {
    $t = ['140k' => 140000, '140rb' => 140000, '140 ribu' => 140000, '1,5jt' => 1500000, '1.5jt' => 1500000, 'Rp 25.000' => 25000, '140.000' => 140000];
    foreach ($t as $s => $harap) { $v = Util::parseHarga($s); if ((int)$v !== $harap) return "$s → $v"; }
    $r = OrderRepo::parseBulk("AMIGOS | TOTEBAG | 140k | 2");
    return ((int)$r[0]['harga'] === 140000 && $r[0]['qty'] === 2) ? true : json_encode($r[0]);
});

uji('B7. Qty mencurigakan (ukuran sepatu terbaca qty) ditandai di preview', function () {
    $p = OrderRepo::previewBulk(OrderRepo::parseBulk('RINA SEPATU UK 38 250000'));
    return $p[0]['warnings'] ? true : 'tidak ada peringatan, qty=' . $p[0]['row']['qty'];
});

uji('B8. Ubah qty order "kurang" ke bawah jumlah tersedia tidak menagih lebih dari qty', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'KURANG QTY']);
    $id = OrderRepo::add($cid, ['item_name' => 'X', 'qty' => 5, 'unit_price' => 1000]);
    OrderRepo::setCheckStatus($id, 'kurang', 4);
    OrderRepo::update($id, ['qty' => 2]);
    $inv = InvoiceRepo::find((int)OrderRepo::find($id)['invoice_id']);
    return (int)$inv['item_total'] === 2000 ? true : 'ditagih ' . $inv['item_total'];
});

uji('B9. Mutasi PENDING yang terunduh lagi besoknya tidak masuk dobel', function () {
    $mk = function (string $tglAkhir) {
        return "No. rekening : ,'8090900090\nTanggal,Keterangan,Cabang,Jumlah,,Saldo\n"
             . "'$tglAkhir,TRSF E-BANKING CR 0101/FTSCY/WS95051 10000.00 BUDI,'0000,10000.00,CR,500000.00\n"
             . "'PEND,TRSF E-BANKING CR 0102/FTSCY/WS95051 75000.00 SITI AMINAH,'0000,75000.00,CR,\n";
    };
    $n = 0;
    foreach (['01/09/2026', '02/09/2026'] as $t) {
        $f = tempnam(sys_get_temp_dir(), 'bca'); file_put_contents($f, $mk($t));
        $rows = BcaImport::preview(BcaImport::parseFile($f, 'm.csv'));
        BcaImport::commit(array_values(array_filter($rows, fn($r) => empty($r['duplikat']))), 'm.csv');
    }
    $n = (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE amount = 75000");
    return $n === 1 ? true : "$n baris";
});

uji('B10. Dua pembayaran QRIS identik (tanpa nomor ref) di satu file sama-sama masuk', function () {
    $rows = [];
    $base = ['account' => 'QRIS', 'tx_date' => '2026-09-03', 'description' => 'QRIS · GOPAY', 'sender_name' => '', 'amount' => 25000,
        'direction' => 'CR', 'balance_after' => 0, 'branch' => 'QRIS', 'ref' => '', 'pending' => false, 'pending_key' => '', 'raw' => '', 'fingerprint' => md5('qris|2026-09-03|25000|QRIS · GOPAY')];
    $parsed = ['account' => 'QRIS', 'warnings' => [], 'rows' => [$base, $base]];
    $p = BcaImport::preview($parsed);
    BcaImport::commit(array_values(array_filter($p, fn($r) => empty($r['duplikat']))), 'q.xlsx');
    $n = (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE tx_date='2026-09-03' AND amount = 25000");
    // unggah ulang file yang sama tetap tidak dobel
    $p2 = BcaImport::preview($parsed);
    $dup = count(array_filter($p2, fn($r) => !empty($r['duplikat'])));
    return ($n === 2 && $dup === 2) ? true : "tersimpan $n, duplikat saat unggah ulang $dup";
});

uji('B11. Pemasukan dashboard tidak menghitung store credit / pengalihan sebagai uang masuk baru', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'LEBIH BAYAR', 'wa' => '081299990002']);
    $oid = OrderRepo::add($cid, ['item_name' => 'X', 'qty' => 1, 'unit_price' => 100000, 'order_date' => '2026-01-05']);
    $inv = (int)OrderRepo::find($oid)['invoice_id'];
    PaymentRepo::record(['customer_id' => $cid, 'invoice_id' => $inv, 'amount' => 150000, 'kind' => 'pelunasan', 'method' => 'BCA', 'paid_at' => '2026-01-05']);
    PaymentRepo::resolveOverpay($inv, 'carry');
    $s = Stats::overview(['customer_id' => $cid]);
    return (int)$s['total_pemasukan'] === 150000 ? true : 'pemasukan ' . $s['total_pemasukan'] . ', pembayaran ' . $s['total_pembayaran'];
});

uji('B12. Checkout Shopee massal tidak dobel bila tombol Simpan tertekan dua kali', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'SHOPEE DOBEL']);
    OrderRepo::add($cid, ['item_name' => 'X', 'qty' => 1, 'unit_price' => 100000]);
    $rows = [['nama' => 'SHOPEE DOBEL', 'amount' => 50000, 'resi' => '', 'mode' => 'potong', 'note' => '', 'customer_id' => $cid, 'invoice_id' => 0]];
    ShopeeRepo::commitBulk($rows, ['batch' => 'SBATCH1']);
    ShopeeRepo::commitBulk($rows, ['batch' => 'SBATCH1']);
    $n = (int)Db::val('SELECT COUNT(*) FROM shopee_checkouts WHERE customer_id = ? AND cancelled_at IS NULL', [$cid]);
    return $n === 1 ? true : "$n catatan";
});

uji('B13. Checkout Shopee: nama diubah di preview → dicatat ke nama baru', function () {
    $lama = CustomerRepo::create(['invoice_name' => 'SHOPEE SALAH']);
    $baru = CustomerRepo::create(['invoice_name' => 'SHOPEE BENAR']);
    OrderRepo::add($baru, ['item_name' => 'X', 'qty' => 1, 'unit_price' => 100000]);
    ShopeeRepo::commitBulk([['nama' => 'SHOPEE BENAR', 'amount' => 0, 'resi' => '', 'mode' => 'ongkir', 'note' => '', 'customer_id' => $lama, 'invoice_id' => 0]], ['batch' => 'SB2']);
    $c = (int)Db::val("SELECT customer_id FROM shopee_checkouts WHERE batch_uid LIKE 'SB2%'");
    return $c === $baru ? true : 'masuk ke customer ' . $c;
});

uji('B14. Saldo Shopee "150k" tetap dibaca sebagai potong 150.000 (bukan jadi numpang ongkir)', function () {
    $r = ShopeeRepo::parseBulk('RINA 150k SPXID0123456789');
    return ($r[0]['mode'] === 'potong' && (int)$r[0]['amount'] === 150000) ? true : json_encode($r[0]);
});

uji('B15. Mutasi debit tidak bisa dicatat jadi pengeluaran dua kali', function () {
    $tx = Db::insert('bank_transactions', ['fingerprint' => 'dbx1', 'tx_date' => '2026-09-01', 'description' => 'DB', 'sender_name' => '',
        'amount' => 20000, 'direction' => 'DB', 'balance_after' => 0, 'status' => 'unmatched']);
    $expense = ['tx_date' => '2026-09-01', 'description' => 'Uji mutasi debit', 'amount_original' => 20000, 'amount_idr' => 20000, 'bank_actual' => 1, 'bank_tx_id' => $tx];
    ExpenseRepo::create($expense);
    try { ExpenseRepo::create($expense); }
    catch (Throwable $e) { return true; }
    return 'tercatat dua kali';
});

uji('B16. Gabung customer ke invoice final memicu revisi (angka final tidak berubah diam-diam)', function () {
    [$cid, $inv] = siapFinal('GABUNG TUJUAN');
    $src = CustomerRepo::create(['invoice_name' => 'GABUNG SUMBER']);
    OrderRepo::add($src, ['item_name' => 'Y', 'qty' => 1, 'unit_price' => 7000]);
    $v0 = (int)InvoiceRepo::find($inv)['version'];
    CustomerRepo::merge($src, $cid);
    $i = InvoiceRepo::find($inv);
    return ((int)$i['version'] > $v0 && (int)$i['total'] === 57000) ? true : 'versi ' . $i['version'] . ' total ' . $i['total'];
});

echo "\nHASIL: $LULUS lulus, $GAGAL gagal\n";
exit($GAGAL ? 1 : 0);
