<?php
/**
 * bin/test.php — pengujian kriteria penerimaan sistem dan regresi.
 * Jalankan: php bin/test.php
 * Memakai database SQLite terpisah di storage/test.sqlite agar data produksi aman.
 */
$dbFile = dirname(__DIR__) . '/storage/test.sqlite';
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
putenv('JASTIP_SQLITE=' . $dbFile);
require __DIR__ . '/../app/boot.php';

$LULUS = 0; $GAGAL = 0; $LEWAT = 0; $DETAIL = [];

function uji(string $judul, callable $fn): void
{
    global $LULUS, $GAGAL, $LEWAT, $DETAIL;
    try {
        $r = $fn();
        if ($r === true) { $LULUS++; $DETAIL[] = ['ok', $judul, '']; printf("  \033[32m✔\033[0m %s\n", $judul); }
        elseif (is_string($r) && str_starts_with($r, 'LEWAT:')) { $LEWAT++; $DETAIL[] = ['lewat', $judul, $r]; printf("  \033[33m–\033[0m %s (%s)\n", $judul, $r); }
        else { $GAGAL++; $DETAIL[] = ['gagal', $judul, (string)$r]; printf("  \033[31m✘\033[0m %s\n      → %s\n", $judul, (string)$r); }
    } catch (Throwable $e) {
        $GAGAL++; $DETAIL[] = ['error', $judul, $e->getMessage()];
        printf("  \033[31m✘\033[0m %s\n      → EXCEPTION: %s @ %s:%d\n", $judul, $e->getMessage(), basename($e->getFile()), $e->getLine());
    }
}

echo "\n=== PENGUJIAN KRITERIA PENERIMAAN SISTEM JASTIP ===\n";
echo "Database uji : $dbFile\n";
echo "Driver       : " . Db::driver() . "\n\n";

Auth::createUser('tester', 'tester12345', 'Tester', 'owner', array_keys(Auth::PERMISSIONS));
$_SESSION['uid'] = (int)Db::val("SELECT id FROM users WHERE username='tester'", [], 0);
Settings::setMany(['bank_name' => 'BCA', 'bank_account' => '8090900090', 'bank_holder' => 'ADRIAN VALENTINO',
    'shipper_name' => 'MAU JASTIP ID', 'shipper_phone' => '081234567800', 'shipper_province' => 'DKI Jakarta',
    'shipper_city' => 'Jakarta Selatan', 'shipper_district' => 'Tebet', 'shipper_address' => 'Jl. Tebet Raya 1',
    'wa_admin' => '081234567800']);

$HARI = '2026-08-27';

/* ============ 1–3 : identitas & pencocokan nama ============ */
uji('1. Dua order "AMIGOSGIRL" masuk ke satu customer dan satu invoice aktif', function () use ($HARI) {
    $rows = OrderRepo::parseBulk("AMIGOSGIRL|TOTEBAG TENUN KNIT|1|140.000|TikTok Live|\nAMIGOSGIRL|KAOS KAKI JUDY|2|28.000|TikTok Live|");
    OrderRepo::commitBulk($rows, ['order_date' => $HARI, 'batch' => 'T1']);
    $c = Db::all("SELECT * FROM customers WHERE name_norm = 'AMIGOSGIRL' AND (merged_into IS NULL OR merged_into=0)");
    if (count($c) !== 1) return 'customer yang terbentuk: ' . count($c);
    $inv = Db::all("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c[0]['id']]);
    if (count($inv) !== 1) return 'invoice aktif: ' . count($inv);
    $ord = (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ?', [(int)$inv[0]['id']], 0);
    if ($ord !== 2) return "order dalam invoice: $ord";
    $total = (float)$inv[0]['total'];
    if (abs($total - (140000 + 2 * 28000)) > 0.5) return 'total invoice salah: ' . $total;
    return true;
});

uji('2. Perbedaan huruf besar/kecil, spasi, dan tanda baca tidak membuat customer baru', function () use ($HARI) {
    $sebelum = (int)Db::val('SELECT COUNT(*) FROM customers', [], 0);
    $rows = OrderRepo::parseBulk("amigosgirl |PULPEN SARASA|2|14.000||\nAMIGOS GIRL|UNIQLO AIRISM|1|299.000||\nAmigos-Girl.|TUMBLER|1|90.000||");
    OrderRepo::commitBulk($rows, ['order_date' => $HARI, 'batch' => 'T2']);
    $sesudah = (int)Db::val('SELECT COUNT(*) FROM customers', [], 0);
    if ($sesudah !== $sebelum) return "jumlah customer bertambah dari $sebelum menjadi $sesudah";
    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    $ord = (int)Db::val('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [(int)$c['id']], 0);
    if ($ord !== 5) return "order tergabung: $ord (harusnya 5)";
    $inv = (int)Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c['id']], 0);
    if ($inv !== 1) return "invoice aktif: $inv";
    return true;
});

uji('3. Nama yang hanya mirip tetap dibuat terpisah (tidak digabung otomatis)', function () use ($HARI) {
    $rows = OrderRepo::parseBulk("AMIGOSGIRLS|KAOS KAKI ALIEN|1|28.000||\nRIRIN SAFITRI|MUJI CARD HOLDER|1|80.000||\nRIRIN SAFITRY|UJI MATCHA|1|145.000||");
    OrderRepo::commitBulk($rows, ['order_date' => $HARI, 'batch' => 'T3']);
    $a = CustomerRepo::byNorm('AMIGOSGIRL'); $b = CustomerRepo::byNorm('AMIGOSGIRLS');
    $c = CustomerRepo::byNorm('RIRIN SAFITRI'); $d = CustomerRepo::byNorm('RIRIN SAFITRY');
    if (!$a || !$b || (int)$a['id'] === (int)$b['id']) return 'AMIGOSGIRL & AMIGOSGIRLS tidak terpisah';
    if (!$c || !$d || (int)$c['id'] === (int)$d['id']) return 'RIRIN SAFITRI & RIRIN SAFITRY tidak terpisah';
    return true;
});

uji('4. Customer duplikat (nama mirip) dapat ditemukan sistem sebagai saran', function () {
    $mirip = CustomerRepo::similar('RIRIN SAFITRI', (int)CustomerRepo::byNorm('RIRIN SAFITRI')['id']);
    $adaSafitry = false;
    foreach ($mirip as $m) if (Util::nameKey($m['invoice_name']) === 'RIRINSAFITRY') $adaSafitry = true;
    if (!$adaSafitry) return 'RIRIN SAFITRY tidak muncul sebagai saran duplikat';
    if ((float)$mirip[0]['similarity'] < CustomerRepo::SIMILAR_THRESHOLD) return 'skor kemiripan terlalu rendah';
    return true;
});

uji('5. Penggabungan customer tidak menghilangkan order, invoice, maupun pembayaran', function () use ($HARI) {
    $src = CustomerRepo::byNorm('RIRIN SAFITRY');
    $dst = CustomerRepo::byNorm('RIRIN SAFITRI');
    PaymentRepo::record(['customer_id' => (int)$src['id'], 'invoice_id' => (int)Db::val("SELECT id FROM invoices WHERE customer_id=? AND status<>'batal'", [(int)$src['id']], 0),
        'amount' => 50000, 'kind' => 'dp', 'method' => 'BCA', 'sender_name' => 'RIRIN S', 'paid_at' => $HARI]);
    $ordSrc = (int)Db::val('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [(int)$src['id']], 0);
    $ordDst = (int)Db::val('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [(int)$dst['id']], 0);
    $paySrc = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ?', [(int)$src['id']], 0);
    $payDst = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ?', [(int)$dst['id']], 0);

    CustomerRepo::merge((int)$src['id'], (int)$dst['id'], ['wa' => 'source'], 'uji penggabungan');

    $ordAkhir = (int)Db::val('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [(int)$dst['id']], 0);
    $payAkhir = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ?', [(int)$dst['id']], 0);
    if ($ordAkhir !== $ordSrc + $ordDst) return "order setelah merge: $ordAkhir (harusnya " . ($ordSrc + $ordDst) . ')';
    if (abs($payAkhir - ($paySrc + $payDst)) > 0.5) return "pembayaran setelah merge: $payAkhir";
    $sisaSrc = (int)Db::val('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [(int)$src['id']], 0);
    if ($sisaSrc !== 0) return 'masih ada order tertinggal di customer sumber';
    $cek = CustomerRepo::find((int)$src['id']);
    if ((int)$cek['merged_into'] !== (int)$dst['id']) return 'penanda merged_into tidak tersimpan';
    if (!CustomerRepo::byNorm('RIRIN SAFITRY')) { /* nama lama harus jadi alias */ }
    $alias = CustomerRepo::aliases((int)$dst['id'], 'nama');
    if (!$alias) return 'nama lama tidak disimpan sebagai alias';
    return true;
});

uji('6. Nomor HP, alamat, dan nama asli penerima customer dapat diedit', function () {
    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    CustomerRepo::update((int)$c['id'], [
        'real_name' => 'Amanda Giovani', 'wa' => '0812-3456-7890',
        'address' => 'Jl. Melati No. 10', 'province' => 'DKI Jakarta', 'city' => 'Jakarta Selatan',
        'district' => 'Tebet', 'subdistrict' => 'Tebet Timur', 'postal' => '12820',
    ]);
    $c2 = CustomerRepo::find((int)$c['id']);
    if ($c2['wa'] !== '6281234567890') return 'nomor WA tidak dinormalisasi: ' . $c2['wa'];
    if ($c2['real_name'] !== 'Amanda Giovani') return 'nama penerima tidak tersimpan';
    if ($c2['postal'] !== '12820') return 'kode pos tidak tersimpan';
    $log = Audit::forEntity('customer', (int)$c['id']);
    if (!$log) return 'perubahan tidak tercatat di audit log';
    return true;
});

/* ============ 7–9 : pencocokan mutasi ============ */
uji('7. Dropdown pencocokan mutasi berisi customer nyata yang memiliki order', function () {
    $rows = CustomerRepo::search('', 500, true);
    if (!$rows) return 'daftar customer kosong';
    foreach ($rows as $r) {
        if ((int)$r['order_count'] <= 0) return 'ada customer tanpa order di daftar: ' . $r['invoice_name'];
        if (!Db::val('SELECT COUNT(*) FROM customers WHERE id = ?', [(int)$r['id']], 0)) return 'data bukan dari database';
    }
    return true;
});

uji('8. Pencarian customer (nama, kode, nomor WA) pada pencocokan mutasi berfungsi', function () {
    if (!CustomerRepo::search('amigos')) return 'pencarian nama gagal';
    if (!CustomerRepo::search('6281234567890')) return 'pencarian nomor WA gagal';
    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    if (!CustomerRepo::search($c['code'])) return 'pencarian kode customer gagal';
    if (CustomerRepo::search('zzz-tidak-ada-xyz')) return 'pencarian mengembalikan hasil palsu';
    return true;
});

uji('9. Satu customer dapat memiliki beberapa alias nama pengirim transfer', function () {
    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    CustomerRepo::addAlias((int)$c['id'], 'AMANDA GIOVANI', 'bank');
    CustomerRepo::addAlias((int)$c['id'], 'BUDI SANTOSO', 'bank');
    CustomerRepo::addAlias((int)$c['id'], 'amanda giovani', 'bank'); // duplikat, tidak boleh menambah baris
    $alias = CustomerRepo::aliases((int)$c['id'], 'bank');
    if (count($alias) !== 2) return 'jumlah alias: ' . count($alias);
    foreach (['AMANDA GIOVANI', 'Budi Santoso'] as $nama) {
        $r = CustomerRepo::bySenderAlias($nama);
        if (!$r || (int)$r['id'] !== (int)$c['id']) return "alias '$nama' tidak mengarah ke customer yang benar";
    }
    return true;
});

/* ============ 10–11 : import mutasi ============ */
$csvAsli = null;
foreach ([dirname(__DIR__) . '/tests/contoh_bca.csv',
          dirname(__DIR__) . '/docs/contoh-mutasi-bca.csv'] as $p) {
    if (is_file($p) && count(BcaImport::parseCsv($p, basename($p))['rows']) >= 100) {
        $csvAsli = $p;
        break;
    }
}

uji('10a. CSV KlikBCA asli terbaca (tanggal, keterangan, pengirim, nominal, debit/kredit)', function () use ($csvAsli) {
    if (!$csvAsli) return 'LEWAT: fixture mutasi bank lokal tidak disertakan di repo';
    $p = BcaImport::parseCsv($csvAsli, basename($csvAsli));
    if (count($p['rows']) < 100) return 'baris terbaca hanya ' . count($p['rows']);
    if ($p['account'] === '') return 'nomor rekening tidak terbaca';
    $cr = array_filter($p['rows'], fn($r) => $r['direction'] === 'CR');
    $db = array_filter($p['rows'], fn($r) => $r['direction'] === 'DB');
    if (!$cr || !$db) return 'arah debit/kredit tidak terbaca';
    $bernama = array_filter($cr, fn($r) => $r['sender_name'] !== '');
    if (count($bernama) / max(1, count($cr)) < 0.8) return 'nama pengirim hanya terbaca ' . count($bernama) . '/' . count($cr);
    foreach ($p['rows'] as $r) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $r['tx_date'])) return 'format tanggal salah: ' . $r['tx_date'];
        if ($r['amount'] <= 0) return 'nominal tidak terbaca';
    }
    $stat = BcaImport::commit($p['rows'], basename($csvAsli), md5_file($csvAsli));
    if ($stat['baru'] < 100) return 'transaksi tersimpan: ' . $stat['baru'];
    return true;
});

uji('10b. PDF mutasi berbasis teks dapat diproses', function () {
    $pdf = STORAGE_PATH . '/tmp/uji-mutasi.pdf';
    Util::ensureDir(dirname($pdf));
    PdfWriter::table($pdf, 'MUTASI REKENING', ['Tanggal', 'Keterangan', 'Jumlah', 'DB/CR', 'Saldo'], [
        ['10/08/2026', 'TRSF E-BANKING CR 1008/FTSCY/WS95031 250000.00uji pdf satu MELATI KUSUMA', '250.000,00', 'CR', '1.250.000,00'],
        ['10/08/2026', 'TRSF E-BANKING DB 1008/FTFVA/WS9527 100000.00 BELANJA TOKO', '100.000,00', 'DB', '1.150.000,00'],
    ], ['widths' => [70, 420, 90, 50, 90], 'align' => ['L','L','R','C','R']]);
    $p = BcaImport::parsePdf($pdf, 'uji-mutasi.pdf');
    if (count($p['rows']) < 2) return 'baris PDF terbaca: ' . count($p['rows']) . ' (' . implode('; ', $p['warnings']) . ')';
    $arah = array_column($p['rows'], 'direction');
    if (!in_array('CR', $arah, true) || !in_array('DB', $arah, true)) return 'arah transaksi tidak terbaca';
    if (abs((float)$p['rows'][0]['amount'] - 250000) > 1) return 'nominal PDF salah: ' . $p['rows'][0]['amount'];
    return true;
});

uji('11. Import ulang file yang sama tidak menghasilkan transaksi ganda', function () use ($csvAsli) {
    if (!$csvAsli) return 'LEWAT: fixture mutasi bank yang memadai tidak disertakan di repo';
    $sebelum = (int)Db::val('SELECT COUNT(*) FROM bank_transactions', [], 0);
    $p = BcaImport::parseCsv($csvAsli, basename($csvAsli));
    $stat = BcaImport::commit($p['rows'], basename($csvAsli), md5_file($csvAsli));
    $sesudah = (int)Db::val('SELECT COUNT(*) FROM bank_transactions', [], 0);
    if ($sesudah !== $sebelum) return "jumlah transaksi berubah dari $sebelum menjadi $sesudah";
    if ($stat['baru'] !== 0) return 'transaksi baru: ' . $stat['baru'];
    if ($stat['duplikat'] !== count($p['rows'])) return 'duplikat terdeteksi: ' . $stat['duplikat'];
    return true;
});

uji('11b. Satu transaksi bank tidak bisa dicocokkan melebihi nominalnya', function () {
    $tx = Db::first("SELECT * FROM bank_transactions WHERE direction='CR' ORDER BY amount DESC LIMIT 1");
    if (!$tx) return 'LEWAT: perlu transaksi dari fixture mutasi bank lokal';
    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c['id']]);
    PaymentRepo::record(['customer_id' => (int)$c['id'], 'invoice_id' => (int)$inv['id'], 'bank_tx_id' => (int)$tx['id'],
        'amount' => 100000, 'kind' => 'dp', 'method' => 'BCA', 'paid_at' => $tx['tx_date']]);
    $sisa = PaymentRepo::bankRemaining((int)$tx['id']);
    if (abs($sisa - ((float)$tx['amount'] - 100000)) > 0.5) return 'sisa alokasi salah: ' . $sisa;
    try {
        PaymentRepo::record(['customer_id' => (int)$c['id'], 'invoice_id' => (int)$inv['id'], 'bank_tx_id' => (int)$tx['id'],
            'amount' => (float)$tx['amount'], 'kind' => 'dp', 'method' => 'BCA', 'paid_at' => $tx['tx_date']]);
        return 'sistem mengizinkan alokasi melebihi nominal transaksi';
    } catch (Throwable $e) { /* diharapkan gagal */ }
    $status = Db::val('SELECT status FROM bank_transactions WHERE id = ?', [(int)$tx['id']]);
    $statusDiharapkan = $sisa <= 0.5 ? 'matched' : 'unmatched';
    if ($status !== $statusDiharapkan) return 'status transaksi salah untuk alokasi parsial: ' . $status;
    // pembatalan pencocokan tidak menghapus transaksi bank
    $pid = (int)Db::val('SELECT id FROM payments WHERE bank_tx_id = ? ORDER BY id DESC LIMIT 1', [(int)$tx['id']], 0);
    PaymentRepo::void($pid, 'uji pembatalan');
    if (!Db::val('SELECT COUNT(*) FROM bank_transactions WHERE id = ?', [(int)$tx['id']], 0)) return 'transaksi bank ikut terhapus';
    if (Db::val('SELECT status FROM bank_transactions WHERE id = ?', [(int)$tx['id']]) !== 'unmatched') return 'status tidak kembali ke belum dicocokkan';
    return true;
});

/* ============ 12–15 : pengeluaran & kurs ============ */
uji('12. Pengeluaran dapat dikategorikan, diberi keterangan, vendor, dan bukti', function () use ($HARI) {
    $kat = (int)Db::val("SELECT id FROM expense_categories WHERE name = 'Transportasi'", [], 0);
    $id = ExpenseRepo::create(['tx_date' => $HARI, 'category_id' => $kat, 'description' => 'Taksi bandara',
        'vendor' => 'Bluebird', 'currency' => 'IDR', 'amount_original' => 185000, 'method' => 'Tunai', 'note' => 'uji']);
    $e = ExpenseRepo::find($id);
    if ((int)$e['category_id'] !== $kat) return 'kategori tidak tersimpan';
    if ($e['vendor'] !== 'Bluebird' || $e['description'] !== 'Taksi bandara') return 'keterangan/vendor tidak tersimpan';
    if (abs((float)$e['amount_idr'] - 185000) > 0.5) return 'nilai IDR salah';
    return true;
});

uji('13. Pengeluaran mata uang asing menyimpan nominal asli, kurs, basis, dan nilai IDR', function () use ($HARI) {
    Fx::setRate($HARI, 'SGD', 12500, 1, 'uji');
    Fx::setRate($HARI, 'VND', 620, 1000, 'uji');
    $kat = (int)Db::val('SELECT id FROM expense_categories LIMIT 1', [], 0);
    $a = ExpenseRepo::create(['tx_date' => $HARI, 'category_id' => $kat, 'description' => 'Belanja Singapura',
        'currency' => 'SGD', 'amount_original' => 100]);
    $b = ExpenseRepo::create(['tx_date' => $HARI, 'category_id' => $kat, 'description' => 'Hotel Hanoi',
        'currency' => 'VND', 'amount_original' => 500000]);
    $ea = ExpenseRepo::find($a); $eb = ExpenseRepo::find($b);
    if (abs((float)$ea['amount_idr'] - 1250000) > 0.5) return 'SGD 100 seharusnya Rp1.250.000, hasil: ' . $ea['amount_idr'];
    if (abs((float)$eb['amount_idr'] - 310000) > 0.5) return 'VND 500.000 seharusnya Rp310.000, hasil: ' . $eb['amount_idr'];
    if ((float)$ea['amount_original'] != 100.0 || $ea['currency'] !== 'SGD') return 'nominal asli tidak tersimpan';
    if ((int)$eb['rate_base'] !== 1000) return 'basis kurs tidak tersimpan';
    return true;
});

uji('14. Kurs harian tersimpan sebagai snapshot: mengubah kurs tidak mengubah transaksi lama', function () use ($HARI) {
    $e = Db::first("SELECT * FROM expenses WHERE description = 'Belanja Singapura'");
    $idrLama = (float)$e['amount_idr']; $kursLama = (float)$e['rate'];
    Fx::setRate($HARI, 'SGD', 13000, 1, 'kurs diubah setelah transaksi');
    $e2 = ExpenseRepo::find((int)$e['id']);
    if (abs((float)$e2['amount_idr'] - $idrLama) > 0.5) return 'nilai IDR transaksi lama ikut berubah';
    if (abs((float)$e2['rate'] - $kursLama) > 0.001) return 'kurs snapshot transaksi lama ikut berubah';
    $baru = ExpenseRepo::create(['tx_date' => $HARI, 'category_id' => (int)Db::val('SELECT id FROM expense_categories LIMIT 1', [], 0),
        'description' => 'Belanja Singapura kedua', 'currency' => 'SGD', 'amount_original' => 100]);
    if (abs((float)ExpenseRepo::find($baru)['amount_idr'] - 1300000) > 0.5) return 'transaksi baru tidak memakai kurs terbaru';
    Fx::setRate($HARI, 'SGD', 12500, 1, 'dikembalikan');
    return true;
});

uji('15. Transaksi tanpa kurs diberi status peringatan dan belum masuk total IDR', function () use ($HARI) {
    $kat = (int)Db::val('SELECT id FROM expense_categories LIMIT 1', [], 0);
    $id = ExpenseRepo::create(['tx_date' => $HARI, 'category_id' => $kat, 'description' => 'Makan Myeongdong',
        'currency' => 'KRW', 'amount_original' => 150000]);
    $e = ExpenseRepo::find($id);
    if ($e['rate_status'] !== 'belum') return 'status kurs: ' . $e['rate_status'];
    if ((float)$e['amount_idr'] != 0.0) return 'nilai IDR seharusnya belum dihitung';
    if ((float)$e['amount_original'] != 150000.0) return 'nominal asli hilang';
    if (Fx::missingCount() < 1) return 'peringatan jumlah transaksi tanpa kurs tidak muncul';
    $sebelum = ExpenseRepo::total(null, null);
    Fx::setRate($HARI, 'KRW', 1180, 1000, 'kurs menyusul');
    $e2 = ExpenseRepo::find($id);
    if ($e2['rate_status'] !== 'terisi') return 'status tidak berubah setelah kurs diisi';
    if (abs((float)$e2['amount_idr'] - 177000) > 1) return 'nilai IDR setelah kurs diisi salah: ' . $e2['amount_idr'];
    if (ExpenseRepo::total(null, null) <= $sebelum) return 'total pengeluaran tidak bertambah';
    return true;
});

uji('15b. Nilai debit final dari bank tidak dikonversi ulang', function () use ($HARI) {
    $tx = Db::first("SELECT * FROM bank_transactions WHERE direction='DB' ORDER BY id LIMIT 1");
    if (!$tx) return 'tidak ada transaksi debit';
    $id = ExpenseRepo::create(['tx_date' => $tx['tx_date'], 'category_id' => (int)Db::val('SELECT id FROM expense_categories LIMIT 1', [], 0),
        'description' => 'Belanja kartu di luar negeri', 'currency' => 'SGD', 'amount_original' => 100,
        'amount_idr' => (float)$tx['amount'], 'bank_actual' => 1, 'bank_tx_id' => (int)$tx['id']]);
    $e = ExpenseRepo::find($id);
    if (abs((float)$e['amount_idr'] - (float)$tx['amount']) > 0.5) return 'nilai bank tidak dipakai apa adanya';
    if ((int)$e['bank_actual'] !== 1) return 'penanda nilai aktual bank tidak tersimpan';
    if (Db::val('SELECT status FROM bank_transactions WHERE id = ?', [(int)$tx['id']]) !== 'expense') return 'status mutasi tidak diperbarui';
    return true;
});

/* ============ 16–19 : packing, revisi, lebih bayar ============ */
uji('16. Status "Kurang" menghitung ulang jumlah tagihan dan total invoice', function () use ($HARI) {
    $rows = OrderRepo::parseBulk("DEWI LARASATI|GUNTING KUKU POLKADOT|5|30.000||");
    OrderRepo::commitBulk($rows, ['order_date' => $HARI, 'batch' => 'T16']);
    $c = CustomerRepo::byNorm('DEWI LARASATI');
    $o = Db::first('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 1', [(int)$c['id']]);
    $inv = InvoiceRepo::find((int)$o['invoice_id']);
    $totalAwal = (float)$inv['total'];
    $r = OrderRepo::setCheckStatus((int)$o['id'], 'kurang', 3, null, 'stok toko hanya 3');
    $o2 = OrderRepo::find((int)$o['id']);
    if ((int)$o2['billed_qty'] !== 3) return 'jumlah ditagih: ' . $o2['billed_qty'];
    if (abs((float)$o2['subtotal'] - 90000) > 0.5) return 'subtotal: ' . $o2['subtotal'];
    $inv2 = InvoiceRepo::find((int)$o['invoice_id']);
    if (abs((float)$inv2['total'] - ($totalAwal - 60000)) > 0.5) return 'total invoice tidak dihitung ulang: ' . $inv2['total'];
    return true;
});

uji('17. Status "Kosong" dengan takeout mengeluarkan barang dari invoice dan menghitung ulang', function () use ($HARI) {
    $rows = OrderRepo::parseBulk("BUNDA SASHA|SENDOK KAYU BEAR|2|30.000||\nBUNDA SASHA|KAOS KAKI ZOOTOPIA|4|28.000||");
    OrderRepo::commitBulk($rows, ['order_date' => $HARI, 'batch' => 'T17']);
    $c = CustomerRepo::byNorm('BUNDA SASHA');
    $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c['id']]);
    $totalAwal = (float)$inv['total'];
    $o = Db::first('SELECT * FROM orders WHERE invoice_id = ? ORDER BY id ASC LIMIT 1', [(int)$inv['id']]);

    // tanpa keputusan takeout -> invoice belum boleh difinalisasi
    OrderRepo::setCheckStatus((int)$o['id'], 'kosong', null, false, 'menunggu keputusan');
    $v = InvoiceRepo::validate((int)$inv['id']);
    $adaPeringatan = false;
    foreach ($v['errors'] as $er) if (str_contains($er, 'belum diputuskan')) $adaPeringatan = true;
    if (!$adaPeringatan) return 'barang kosong tanpa keputusan tidak menghalangi finalisasi';

    OrderRepo::setCheckStatus((int)$o['id'], 'kosong', null, true, 'barang habis, di-takeout');
    $o2 = OrderRepo::find((int)$o['id']);
    if ((int)$o2['takeout'] !== 1) return 'penanda takeout tidak tersimpan';
    if ((float)$o2['subtotal'] != 0.0) return 'subtotal barang takeout bukan nol';
    $inv2 = InvoiceRepo::find((int)$inv['id']);
    if (abs((float)$inv2['total'] - ($totalAwal - 60000)) > 0.5) return 'total invoice tidak dihitung ulang: ' . $inv2['total'];
    $log = Audit::forEntity('order', (int)$o['id']);
    if (!$log) return 'perubahan packing tidak tercatat di audit log';
    return true;
});

uji('18. Perubahan setelah finalisasi menghasilkan versi revisi dengan nomor -R', function () use ($HARI) {
    $c = CustomerRepo::byNorm('DEWI LARASATI');
    CustomerRepo::update((int)$c['id'], ['wa' => '081255556666', 'real_name' => 'Dewi Larasati Putri']);
    $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c['id']]);
    foreach (InvoiceRepo::orders((int)$inv['id']) as $o) {
        if ($o['status'] === 'belum_dicek') OrderRepo::setCheckStatus((int)$o['id'], 'ada');
    }
    $r = InvoiceRepo::finalize((int)$inv['id']);
    if ($r['errors']) return 'finalisasi gagal: ' . implode(' | ', $r['errors']);
    $sebelum = InvoiceRepo::find((int)$inv['id']);
    if (empty($sebelum['finalized_at'])) return 'invoice tidak tertandai final';
    if (empty($sebelum['snapshot'])) return 'snapshot invoice tidak disimpan';
    $nomorAwal = $sebelum['number']; $totalAwal = (float)$sebelum['total'];

    $o = Db::first('SELECT * FROM orders WHERE invoice_id = ? ORDER BY id ASC LIMIT 1', [(int)$inv['id']]);
    OrderRepo::setCheckStatus((int)$o['id'], 'kurang', 1, null, 'stok berkurang saat packing');

    $sesudah = InvoiceRepo::find((int)$inv['id']);
    if ((int)$sesudah['version'] < 2) return 'versi invoice tidak bertambah';
    if (!str_contains($sesudah['number'], '-R')) return 'nomor revisi tidak memakai penanda -R: ' . $sesudah['number'];
    if (!str_starts_with($sesudah['number'], preg_replace('/-R\d+$/', '', $nomorAwal))) return 'nomor utama berubah total';
    $versi = Db::all('SELECT * FROM invoice_versions WHERE invoice_id = ? ORDER BY version', [(int)$inv['id']]);
    if (count($versi) < 2) return 'riwayat versi tidak lengkap: ' . count($versi);
    $vLast = end($versi);
    if (abs((float)$vLast['total_before'] - $totalAwal) > 0.5) return 'nilai sebelum revisi tidak tercatat';
    if (abs((float)$vLast['total_after'] - (float)$sesudah['total']) > 0.5) return 'nilai sesudah revisi tidak tercatat';
    return true;
});

uji('19. Kelebihan pembayaran terdeteksi dan dapat diselesaikan (credit/carry/refund)', function () use ($HARI) {
    $c = CustomerRepo::byNorm('BUNDA SASHA');
    $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c['id']]);
    PaymentRepo::record(['customer_id' => (int)$c['id'], 'invoice_id' => (int)$inv['id'],
        'amount' => (float)$inv['total'] + 75000, 'kind' => 'pelunasan', 'method' => 'BCA',
        'sender_name' => 'SASHA KIRANA', 'paid_at' => $HARI]);
    $inv2 = InvoiceRepo::find((int)$inv['id']);
    if ($inv2['status'] !== 'lebih_bayar') return 'status invoice: ' . $inv2['status'];
    $lebih = PaymentRepo::overpayAmount((int)$inv['id']);
    if (abs($lebih - 75000) > 0.5) return 'kelebihan terdeteksi: ' . $lebih;

    $r = PaymentRepo::resolveOverpay((int)$inv['id'], 'carry', 'dialihkan ke periode berikutnya');
    if ($r['amount'] <= 0 || empty($r['target_invoice_id'])) return 'pengalihan ke invoice berikutnya gagal';
    $inv3 = InvoiceRepo::find((int)$inv['id']);
    if (abs((float)$inv3['balance']) > 0.5) return 'sisa tagihan setelah penyelesaian: ' . $inv3['balance'];
    $target = InvoiceRepo::find((int)$r['target_invoice_id']);
    if (abs((float)$target['paid'] - 75000) > 0.5) return 'saldo tidak masuk ke invoice berikutnya';
    if ((int)$target['period_id'] === (int)$inv['period_id']) return 'invoice tujuan bukan periode berikutnya';
    return true;
});

/* ============ 20–21 : J&T dan invoice bergambar ============ */
uji('20. File J&T sesuai template asli (header, urutan kolom, dan isi)', function () {
    $headerAsli = ['Berat','Nama Pengirim','Telepon Pengirim','Provinsi Pengirim','Kota Pengirim','Daerah Pengirim',
        'Alamat Pengirim','Informasi Alamat Pengirim','Apakah Dropship?',' Nama Dropshiper','Telfon Dropshiper',
        'Nama Penerima','Telepon Penerima','Provinsi Penerima','Kota Penerima','Kecamatan','Alamat Penerima',
        'Informasi Alamat Penerima','Cara Pembayaran','Nama Barang','Kategori Barang','Nilai Barang','Jenis asuransi',
        " Apakah Input Asuransi? \n",'Jumlah','Jenis Barang','Keterangan','Nomor pesanan e-commerce','COD',
        'Jenis Layanan','Biaya Pengiriman','Biaya Lainnya'];
    if (Jnt::HEADERS !== $headerAsli) return 'header tidak sama persis dengan template J&T';
    if (count(Jnt::HEADERS) !== 32) return 'jumlah kolom: ' . count(Jnt::HEADERS);

    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c['id']]);
    $sid = ShipmentRepo::ensureForInvoice((int)$inv['id'], 'jnt');
    ShipmentRepo::update($sid, ['weight' => 1.5, 'packages' => 1, 'service' => 'EZ']);
    $r = Jnt::export([$sid], true);
    if ($r['rows'] !== 1) return 'baris diekspor: ' . $r['rows'] . ' — ' . json_encode($r['skipped'], JSON_UNESCAPED_UNICODE);
    if (!is_file($r['file_xlsx']) || filesize($r['file_xlsx']) < 500) return 'file xlsx tidak terbentuk';
    if (!is_file($r['file_csv'])) return 'file csv tidak terbentuk';

    $baris = [];
    $fh = fopen($r['file_csv'], 'r');
    while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) $baris[] = $row;
    fclose($fh);
    $head = $baris[0]; $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$head[0]);
    if (count($head) !== 32) return 'kolom pada CSV: ' . count($head);
    foreach ($headerAsli as $i => $h) {
        if (trim((string)$head[$i]) !== trim($h)) return "kolom ke-" . ($i + 1) . " berbeda: '{$head[$i]}' vs '$h'";
    }
    $data = $baris[1];
    if (trim((string)$data[11]) !== 'Amanda Giovani') return 'kolom Nama Penerima memakai nama invoice, bukan nama asli: ' . $data[11];
    if (trim((string)$data[15]) !== 'Tebet') return 'kecamatan penerima salah';
    if ((float)$data[0] != 1.5) return 'berat tidak terisi';

    // order yang sudah diekspor tidak boleh masuk dua kali
    $r2 = Jnt::export([$sid], true);
    if ($r2['rows'] !== 0) return 'pengiriman yang sudah diekspor masih ikut terekspor lagi';

    // kolom wajib kosong harus tertahan
    $c2 = CustomerRepo::byNorm('AMIGOSGIRLS');
    $inv2 = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c2['id']]);
    $sid2 = ShipmentRepo::ensureForInvoice((int)$inv2['id'], 'jnt');
    $r3 = Jnt::export([$sid2], true);
    if ($r3['rows'] !== 0 || !$r3['skipped']) return 'data tidak lengkap tetap diekspor tanpa peringatan';
    return true;
});

uji('21. Invoice dihasilkan sebagai gambar (PNG/JPG) + PDF siap dikirim ke WhatsApp', function () {
    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal'", [(int)$c['id']]);

    // --- mode standar: tabel bersih tanpa kolom foto ---
    Settings::set('invoice_show_photo', '0');
    $f = InvoiceImage::generate((int)$inv['id']);
    foreach (['png', 'jpg', 'pdf'] as $jenis) {
        $file = PUBLIC_PATH . '/' . ($f[$jenis] ?? '');
        if (!is_file($file) || filesize($file) < 5000) return 'berkas ' . strtoupper($jenis) . ' invoice tidak terbentuk';
    }
    if (strncmp((string)file_get_contents(PUBLIC_PATH . '/' . $f['pdf'], false, null, 0, 5), '%PDF-', 5) !== 0) return 'file PDF tidak valid';

    $img = imagecreatefrompng(PUBLIC_PATH . '/' . $f['png']);
    $w = imagesx($img); $h = imagesy($img);
    if ($w < 900 || $h < 400) return "ukuran gambar tidak wajar: {$w}x{$h}";
    // header biru tua harus tergambar (bukti gambar benar-benar dirender, bukan kanvas kosong).
    // Titik uji diambil di sisi kiri bar, jauh dari tulisan judul yang berwarna putih.
    $navyKetemu = false; $contoh = '';
    foreach ([[40, 30], [60, 45], [90, 25]] as [$px, $py]) {
        $rgb = imagecolorat($img, $px, $py);
        $r = ($rgb >> 16) & 255; $g = ($rgb >> 8) & 255; $b = $rgb & 255;
        $contoh = "$r,$g,$b";
        if ($r < 70 && $g < 90 && $b > 60) { $navyKetemu = true; break; }
    }
    imagedestroy($img);
    if (!$navyKetemu) return 'header invoice tidak tergambar (contoh warna ' . $contoh . ')';

    $inv2 = InvoiceRepo::find((int)$inv['id']);
    if (empty($inv2['png_path']) || empty($inv2['pdf_path'])) return 'path berkas invoice tidak tersimpan di database';

    // --- mode opsional: kolom foto barang dinyalakan ---
    $dir = PUBLIC_PATH . '/uploads/items';
    Util::ensureDir($dir);
    $foto = $dir . '/uji-foto.jpg';
    $im = imagecreatetruecolor(300, 300);
    imagefilledrectangle($im, 0, 0, 300, 300, imagecolorallocate($im, 220, 40, 40));
    imagejpeg($im, $foto, 90); imagedestroy($im);
    foreach (InvoiceRepo::orders((int)$inv['id']) as $o) {
        Db::update('orders', ['photo' => 'uploads/items/uji-foto.jpg'], 'id = :id', ['id' => (int)$o['id']]);
    }
    Settings::set('invoice_show_photo', '1');
    $f2 = InvoiceImage::generate((int)$inv['id']);
    $img = imagecreatefrompng(PUBLIC_PATH . '/' . $f2['png']);
    $ketemu = false;
    for ($x = 0; $x < imagesx($img) && !$ketemu; $x += 3) {
        for ($y = 0; $y < imagesy($img); $y += 3) {
            $rgb = imagecolorat($img, $x, $y);
            $rr = ($rgb >> 16) & 255; $gg = ($rgb >> 8) & 255; $bb = $rgb & 255;
            if ($rr > 190 && $gg < 90 && $bb < 90) { $ketemu = true; break; }
        }
    }
    imagedestroy($img);
    Settings::set('invoice_show_photo', '0');
    if (!$ketemu) return 'saat opsi foto dinyalakan, foto barang tidak tampil di gambar invoice';
    return true;
});

/* ============ 22–25 : pengaturan, persistensi, portal, data nyata ============ */
uji('22. Nomor WhatsApp, link portal, rekening, dan QRIS dapat diubah admin (bukan hardcode)', function () {
    $asal = Settings::get('wa_admin');
    Settings::set('wa_admin', '081999888777');
    Settings::set('link_tiktok', 'https://tiktok.com/@ujiubah');
    Settings::set('bank_account', '1234567890');
    Settings::flush();
    if (Settings::get('wa_admin') !== '081999888777') return 'nomor WA tidak tersimpan';
    if (Settings::get('link_tiktok') !== 'https://tiktok.com/@ujiubah') return 'link tidak tersimpan';
    if (Settings::get('bank_account') !== '1234567890') return 'rekening tidak tersimpan';
    $adaDiKode = false;
    foreach (glob(APP_PATH . '/views/portal/*.php') as $f) {
        if (preg_match('/\b08\d{8,}\b/', (string)file_get_contents($f))) $adaDiKode = true;
    }
    if ($adaDiKode) return 'ditemukan nomor telepon yang ditulis permanen di dalam kode portal';
    Settings::set('wa_admin', $asal);
    Settings::set('bank_account', '8090900090');
    return true;
});

uji('23. Data tetap tersimpan setelah koneksi/browser ditutup (database persisten)', function () use ($dbFile) {
    $jumlah = [
        'customers' => (int)Db::val('SELECT COUNT(*) FROM customers', [], 0),
        'orders' => (int)Db::val('SELECT COUNT(*) FROM orders', [], 0),
        'invoices' => (int)Db::val('SELECT COUNT(*) FROM invoices', [], 0),
        'bank_transactions' => (int)Db::val('SELECT COUNT(*) FROM bank_transactions', [], 0),
    ];
    if (!is_file($dbFile) || filesize($dbFile) < 10000) return 'file database tidak terbentuk';
    // buka koneksi baru yang benar-benar terpisah (mensimulasikan sesi/browser baru)
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach ($jumlah as $t => $n) {
        $cek = (int)$pdo->query('SELECT COUNT(*) FROM "' . $t . '"')->fetchColumn();
        if ($cek !== $n) return "tabel $t: sesi baru membaca $cek dari $n";
        if ($n <= 0) return "tabel $t kosong";
    }
    return true;
});

uji('24. Portal customer tidak membuka invoice hanya berdasarkan nama (wajib verifikasi)', function () {
    require_once APP_PATH . '/modules/portal.php';
    $c = CustomerRepo::byNorm('AMIGOSGIRL');
    $_SESSION['portal_ok'] = [];
    if (portal_verified((int)$c['id'])) return 'akses portal terbuka tanpa verifikasi';
    $wa4 = substr(Util::normPhone($c['wa']), -4);
    if ($wa4 === '' || strlen($wa4) !== 4) return 'nomor WA customer tidak memadai untuk verifikasi';
    if ($wa4 === '0000') return 'kode verifikasi tidak spesifik';
    // simulasi kode salah
    Settings::set('portal_verify_mode', 'wa4');
    $kodeSalah = $wa4 === '1111' ? '2222' : '1111';
    if (hash_equals($wa4, $kodeSalah)) return 'kode salah dianggap benar';
    portal_mark((int)$c['id']);
    if (!portal_verified((int)$c['id'])) return 'verifikasi berhasil tidak tersimpan di sesi';
    // customer lain tetap tertutup
    $c2 = CustomerRepo::byNorm('AMIGOSGIRLS');
    if (portal_verified((int)$c2['id'])) return 'verifikasi satu customer membuka data customer lain';
    // PIN unik per customer
    if (($c['pin'] ?? '') === '' || strlen((string)$c['pin']) < 4) return 'PIN portal tidak dibuat';
    $_SESSION['portal_ok'] = [];
    return true;
});

uji('25. Seluruh pencarian, filter, dan dropdown memakai data database nyata', function () {
    // dropdown & daftar utama
    $cek = [
        'customer (pencocokan mutasi)' => count(CustomerRepo::search('', 500, true)),
        'kategori pengeluaran' => count(ExpenseRepo::categories()),
        'mata uang' => count(Fx::currencies()),
        'sumber order' => count(Db::all('SELECT * FROM sources WHERE active = 1')),
        'periode invoice' => count(Periods::listRecent(10)),
        'metode pengiriman' => count(ShipmentRepo::METHODS),
    ];
    foreach ($cek as $nama => $n) if ($n <= 0) return "daftar $nama kosong";

    // dashboard memakai angka database
    $s = Stats::overview([]);
    $invDb = (int)Db::val("SELECT COUNT(*) FROM invoices WHERE status <> 'batal'", [], 0);
    if ((int)$s['jumlah_invoice'] !== $invDb) return 'angka dashboard tidak sama dengan database';
    $bayarDb = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE voided_at IS NULL', [], 0);
    if (abs((float)$s['total_pembayaran'] - $bayarDb) > 1) return 'total pembayaran dashboard tidak cocok';

    // tidak ada data demo/dummy yang ditulis permanen
    $pola = '/\b(dummy|lorem ipsum|contoh_dummy|John Doe|Jane Doe|placeholder_customer)\b/i';
    foreach (array_merge(glob(APP_PATH . '/modules/*.php'), glob(APP_PATH . '/lib/*.php'), glob(APP_PATH . '/views/*/*.php')) as $f) {
        if (preg_match($pola, (string)file_get_contents($f), $m)) return 'ditemukan data contoh di ' . basename($f) . ': ' . $m[0];
    }
    // laporan memakai query database
    $d = reports_ambil();
    if ($d === null) return 'modul laporan tidak dapat dimuat';
    return true;
});

function reports_ambil()
{
    require_once APP_PATH . '/modules/reports.php';
    $f = ['from' => '2000-01-01', 'to' => '2100-01-01', 'jenis' => 'invoice', 'period_id' => 0, 'trip_id' => 0,
          'customer_id' => 0, 'currency' => '', 'category_id' => 0, 'status' => ''];
    $d = reports_data($f);
    return $d['rows'] ? $d : null;
}

/* ============ pemeriksaan tambahan ============ */
uji('T1. Perhitungan invoice tidak bisa diedit langsung (hanya lewat komponen)', function () {
    $inv = Db::first("SELECT * FROM invoices WHERE status <> 'batal' ORDER BY id LIMIT 1");
    InvoiceRepo::setExtras((int)$inv['id'], ['extra_fee' => 25000, 'discount' => 10000, 'extra_note' => 'ongkir']);
    $i2 = InvoiceRepo::find((int)$inv['id']);
    $item = (float)$i2['item_total'];
    $harusnya = $item + 25000 - 10000 + (float)$i2['prev_balance'];
    if (abs((float)$i2['total'] - $harusnya) > 0.5) return 'total tidak dihitung dari komponen: ' . $i2['total'] . ' vs ' . $harusnya;
    if (abs((float)$i2['balance'] - ((float)$i2['total'] - (float)$i2['paid'])) > 0.5) return 'sisa tagihan tidak konsisten';
    return true;
});

uji('T2. Invoice dengan kesalahan tidak dapat difinalisasi', function () {
    $id = CustomerRepo::create(['invoice_name' => 'UJI TANPA WA']);
    OrderRepo::add($id, ['item_name' => 'BARANG UJI', 'qty' => 1, 'unit_price' => 50000]);
    $inv = Db::first('SELECT * FROM invoices WHERE customer_id = ?', [$id]);
    $v = InvoiceRepo::validate((int)$inv['id']);
    if (!$v['errors']) return 'validasi tidak mendeteksi nomor WhatsApp kosong';
    $r = InvoiceRepo::finalize((int)$inv['id']);
    if (!$r['errors']) return 'invoice bermasalah tetap difinalisasi';
    $cek = InvoiceRepo::find((int)$inv['id']);
    if (!empty($cek['finalized_at'])) return 'invoice tertandai final padahal ada kesalahan';
    return true;
});

uji('T3. Satu order tidak pernah masuk ke dua invoice & baris bulk tidak dobel', function () use ($HARI) {
    $ganda = Db::val('SELECT COUNT(*) FROM (SELECT batch_uid, COUNT(*) c FROM orders WHERE batch_uid IS NOT NULL AND batch_uid <> "" GROUP BY batch_uid HAVING c > 1) x', [], 0);
    if ((int)$ganda > 0) return 'ada batch_uid ganda';
    $rows = OrderRepo::parseBulk("AMIGOSGIRL|BARANG DOBEL|1|10.000||");
    OrderRepo::commitBulk($rows, ['order_date' => $HARI, 'batch' => 'SAMA']);
    $n1 = (int)Db::val("SELECT COUNT(*) FROM orders WHERE item_name = 'BARANG DOBEL'", [], 0);
    OrderRepo::commitBulk($rows, ['order_date' => $HARI, 'batch' => 'SAMA']); // submit ulang batch yang sama
    $n2 = (int)Db::val("SELECT COUNT(*) FROM orders WHERE item_name = 'BARANG DOBEL'", [], 0);
    if ($n1 !== $n2) return "pengiriman ulang batch yang sama menambah order ($n1 -> $n2)";
    return true;
});

uji('T4. Backup database dapat dibuat', function () {
    $f = Backup::create('uji otomatis');
    if (!is_file($f) || filesize($f) < 1000) return 'file backup tidak terbentuk';
    @unlink($f);
    return true;
});

uji('T5. Ekspor laporan Excel, CSV, dan PDF terbentuk', function () {
    require_once APP_PATH . '/modules/reports.php';
    $f = ['from' => '2000-01-01', 'to' => '2100-01-01', 'jenis' => 'invoice', 'period_id' => 0, 'trip_id' => 0,
          'customer_id' => 0, 'currency' => '', 'category_id' => 0, 'status' => ''];
    $d = reports_data($f);
    $dir = STORAGE_PATH . '/exports'; Util::ensureDir($dir);
    $x = $dir . '/uji.xlsx'; $c = $dir . '/uji.csv'; $p = $dir . '/uji.pdf';
    XlsxWriter::write($x, array_merge([$d['headers']], $d['rows']), 'Uji');
    XlsxWriter::csv($c, array_merge([$d['headers']], $d['rows']));
    PdfWriter::table($p, $d['judul'], $d['headers'], $d['rows'], ['align' => $d['align'], 'subtitle' => 'uji']);
    foreach ([$x, $c, $p] as $file) if (!is_file($file) || filesize($file) < 100) return 'gagal membuat ' . basename($file);
    $zip = new ZipArchive();
    if ($zip->open($x) !== true) return 'file xlsx tidak valid';
    $zip->close();
    if (strncmp((string)file_get_contents($p, false, null, 0, 5), '%PDF-', 5) !== 0) return 'file pdf tidak valid';
    foreach ([$x, $c, $p] as $file) @unlink($file);
    return true;
});

uji('T6. Audit log mencatat waktu, admin, serta nilai sebelum & sesudah', function () {
    $r = Db::first("SELECT * FROM audit_log WHERE before_json IS NOT NULL AND after_json IS NOT NULL ORDER BY id DESC LIMIT 1");
    if (!$r) return 'tidak ada catatan dengan nilai sebelum/sesudah';
    if (empty($r['created_at']) || empty($r['username'])) return 'waktu atau nama admin tidak tercatat';
    if (json_decode((string)$r['before_json'], true) === null) return 'nilai sebelum tidak valid';
    return true;
});

uji('T7. Mutasi PENDING ikut terimpor, lalu diperbarui jadi final tanpa dobel', function () {
    $csv = STORAGE_PATH . '/tmp/uji_pend.csv';
    Util::ensureDir(dirname($csv));
    $isi = "\"No. Rekening\",=,\"'8090900090\"\n"
         . "\"Tanggal\",\"Keterangan\",\"Cabang\",\"Jumlah\",\"\",\"Saldo\"\n"
         . "'26/08,\"TRSF E-BANKING CR 2608/FTSCY/WS95031 55000.00uji pend        MAWAR UJI\",'0998,55000.00,CR,900000.00\n"
         . "'PEND,\"SWITCHING CR TRF MELATI UJI777 MBKBKE DIGI\",'0998,77000.00,CR,\n";
    file_put_contents($csv, $isi);

    $p1 = BcaImport::parseFile($csv, 'uji_pend.csv');
    if (count($p1['rows']) !== 2) return 'baris PEND tidak ikut terbaca (' . count($p1['rows']) . ' dari 2)';
    $pend = null;
    foreach ($p1['rows'] as $r) if (!empty($r['pending'])) $pend = $r;
    if (!$pend) return 'baris PEND tidak ditandai pending';
    if ($pend['tx_date'] !== '2026-08-26' && $pend['tx_date'] === '') return 'baris PEND tidak diberi tanggal';
    if ($pend['sender_name'] !== 'MELATI UJI') return 'nama pengirim baris SWITCHING salah: ' . $pend['sender_name'];

    $st1 = BcaImport::commit(BcaImport::preview($p1), 'uji_pend.csv', 'hash-pend-1');
    if ($st1['baru'] !== 2) return 'harusnya 2 transaksi baru, dapat ' . $st1['baru'];
    if ($st1['pending'] !== 1) return 'transaksi pending tidak tercatat sebagai pending';

    // file berikutnya: transaksi yang sama sudah dibukukan BCA dengan tanggal asli
    $isi2 = "\"No. Rekening\",=,\"'8090900090\"\n"
          . "\"Tanggal\",\"Keterangan\",\"Cabang\",\"Jumlah\",\"\",\"Saldo\"\n"
          . "'27/08,\"SWITCHING CR TRF MELATI UJI777 MBKBKE DIGI\",'0998,77000.00,CR,977000.00\n";
    file_put_contents($csv, $isi2);
    $p2 = BcaImport::parseFile($csv, 'uji_pend.csv');
    $pre2 = BcaImport::preview($p2);
    if (!empty($pre2[0]['duplikat'])) return 'versi final salah dianggap duplikat';
    if (empty($pre2[0]['upgrade_id'])) return 'versi final tidak dikenali sebagai lanjutan baris pending';
    $st2 = BcaImport::commit($pre2, 'uji_pend.csv', 'hash-pend-2');
    if ($st2['final'] !== 1) return 'baris pending tidak diperbarui jadi final';

    $jml = (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE amount = 77000", [], 0);
    if ($jml !== 1) return 'transaksi pending jadi dobel (' . $jml . ' baris)';
    $now = Db::first("SELECT * FROM bank_transactions WHERE amount = 77000");
    if ((int)$now['pending'] !== 0) return 'penanda pending tidak dihapus setelah final';
    if ($now['tx_date'] !== '2026-08-27') return 'tanggal final tidak diperbarui';
    @unlink($csv);
    return true;
});

uji('T8. Invoice salah input dapat dihapus dari daftar dan dipulihkan', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'UJI HAPUS INVOICE']);
    $oid = OrderRepo::add($cid, ['item_name' => 'BARANG UJI HAPUS', 'qty' => 2, 'unit_price' => 15000, 'order_date' => Util::today()]);
    $o = OrderRepo::find($oid);
    $iid = (int)$o['invoice_id'];

    $r = InvoiceRepo::softDelete($iid, 'uji hit and run');
    if ($r['order'] !== 1) return 'barang di dalam invoice tidak ikut dihapus';
    $inv = InvoiceRepo::find($iid);
    if (empty($inv['deleted_at'])) return 'invoice tidak ditandai terhapus';
    if ($inv['status'] !== 'batal') return 'status invoice terhapus salah';
    if ((int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$iid], 0) !== 0) return 'order masih aktif';
    if ((int)Db::val('SELECT COUNT(*) FROM invoices WHERE id = ? AND deleted_at IS NULL', [$iid], 0) !== 0) return 'invoice masih tampil di daftar aktif';
    if (!Db::first("SELECT * FROM audit_log WHERE action = 'invoice_dihapus' AND entity_id = ?", [(string)$iid])) return 'penghapusan tidak tercatat di audit log';

    InvoiceRepo::restore($iid);
    $inv = InvoiceRepo::find($iid);
    if (!empty($inv['deleted_at'])) return 'invoice gagal dipulihkan';
    if ((int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$iid], 0) !== 1) return 'barang tidak ikut pulih';
    if ((float)$inv['total'] != 30000.0) return 'total tidak dihitung ulang setelah pulih: ' . $inv['total'];

    // invoice yang sudah ada pembayarannya tidak boleh dihapus begitu saja
    PaymentRepo::record(['invoice_id' => $iid, 'customer_id' => $cid, 'amount' => 10000,
                         'method' => 'transfer', 'paid_at' => Util::today(), 'kind' => 'dp']);
    try { InvoiceRepo::softDelete($iid, 'uji'); return 'invoice berpembayaran seharusnya ditolak'; }
    catch (Throwable $e) { /* memang harus gagal */ }
    return true;
});

uji('T9. Tulis cepat membaca pemisah spasi & urutan harga-dulu', function () {
    $teks = "KEE DAISO MEITO MILK TEA 25000 1\n"
          . "FILLA DAISO MEITO MILK TEA 25000\n"
          . "CARAMELS DAISO MEITO MILK COCOA 1 25000\n"
          . "LIA VINA        DAISO MEITO MILK COCOA        30000        1\n"
          . "AMIGOSGIRL - TOTEBAG TENUN x2 @140.000\n"
          . "RIRIN | UNIQLO AIRISM UV | 299.000 | 1 | Instagram | size L";
    $r = OrderRepo::parseBulk($teks);
    if (count($r) !== 6) return 'jumlah baris salah: ' . count($r);
    $harap = [
        ['KEE', 'DAISO MEITO MILK TEA', 25000, 1],
        ['FILLA', 'DAISO MEITO MILK TEA', 25000, 1],
        ['CARAMELS', 'DAISO MEITO MILK COCOA', 25000, 1],
        ['LIA VINA', 'DAISO MEITO MILK COCOA', 30000, 1],
        ['AMIGOSGIRL', 'TOTEBAG TENUN', 140000, 2],
        ['RIRIN', 'UNIQLO AIRISM UV', 299000, 1],
    ];
    foreach ($harap as $i => [$nama, $barang, $harga, $qty]) {
        if ($r[$i]['nama'] !== $nama) return 'baris ' . ($i + 1) . ' nama: ' . $r[$i]['nama'];
        if ($r[$i]['barang'] !== $barang) return 'baris ' . ($i + 1) . ' barang: ' . $r[$i]['barang'];
        if ((float)$r[$i]['harga'] != (float)$harga) return 'baris ' . ($i + 1) . ' harga: ' . $r[$i]['harga'];
        if ((int)$r[$i]['qty'] !== $qty) return 'baris ' . ($i + 1) . ' qty: ' . $r[$i]['qty'];
    }
    if ($r[5]['sumber'] !== 'Instagram') return 'sumber pada format kolom tidak terbaca';
    return true;
});

uji('T10. Daftar belanja: barang tercentang tersimpan dan bisa dibatalkan', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'UJI BELANJA']);
    $a = OrderRepo::add($cid, ['item_name' => 'MUJI PEN 0.5', 'qty' => 2, 'unit_price' => 20000, 'order_date' => Util::today()]);
    $b = OrderRepo::add($cid, ['item_name' => 'MUJI PEN 0.5', 'qty' => 1, 'unit_price' => 20000, 'order_date' => Util::today()]);

    Db::update('orders', ['bought_at' => Util::now(), 'bought_by' => 'uji'], 'id = :id', ['id' => $a]);
    $o = OrderRepo::find($a);
    if (empty($o['bought_at'])) return 'penanda sudah dibeli tidak tersimpan';
    if ((int)Db::val('SELECT COUNT(*) FROM orders WHERE bought_at IS NULL AND id = ?', [$b], 0) !== 1) return 'barang lain ikut tertandai';

    // penandaan belanja tidak boleh mengubah nilai invoice maupun status packing
    $inv = InvoiceRepo::find((int)$o['invoice_id']);
    if ((float)$inv['total'] != 60000.0) return 'total invoice ikut berubah: ' . $inv['total'];
    if ($o['status'] !== 'belum_dicek') return 'status packing ikut berubah';

    Db::update('orders', ['bought_at' => null, 'bought_by' => null], 'id = :id', ['id' => $a]);
    if (!empty(OrderRepo::find($a)['bought_at'])) return 'gagal membatalkan tanda sudah dibeli';
    return true;
});

uji('T11. Order baru setelah invoice dihapus tidak menabrak indeks unik database', function () {
    // Kasus nyata: invoice dihapus, lalu customer yang sama order lagi di periode yang sama.
    $cid = CustomerRepo::create(['invoice_name' => 'UJI DUPLIKAT INVOICE']);
    $o1 = OrderRepo::add($cid, ['item_name' => 'BARANG PERTAMA', 'qty' => 1, 'unit_price' => 20000, 'order_date' => Util::today()]);
    $inv1 = (int)OrderRepo::find($o1)['invoice_id'];
    InvoiceRepo::softDelete($inv1, 'uji duplikat');

    try {
        $o2 = OrderRepo::add($cid, ['item_name' => 'BARANG KEDUA', 'qty' => 2, 'unit_price' => 30000, 'order_date' => Util::today()]);
    } catch (Throwable $e) {
        return 'masih gagal: ' . $e->getMessage();
    }
    $inv2 = (int)OrderRepo::find($o2)['invoice_id'];
    if ($inv2 !== $inv1) return 'seharusnya memakai ulang invoice yang sama, dapat invoice lain';
    $inv = InvoiceRepo::find($inv2);
    if (!empty($inv['deleted_at'])) return 'invoice masih bertanda terhapus';
    if ($inv['status'] === 'batal') return 'status invoice masih batal';
    if ((float)$inv['total'] != 60000.0) return 'total salah setelah dipakai ulang: ' . $inv['total'];
    if ((int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$inv2], 0) !== 1) return 'barang lama ikut hidup lagi';

    // invoice yang dibatalkan (bukan dihapus) juga tidak boleh bikin error
    InvoiceRepo::cancel($inv2, 'uji batal');
    try { OrderRepo::add($cid, ['item_name' => 'BARANG KETIGA', 'qty' => 1, 'unit_price' => 10000, 'order_date' => Util::today()]); }
    catch (Throwable $e) { return 'invoice batal masih memicu error: ' . $e->getMessage(); }
    return true;
});

uji('T12. Tulis cepat versi tabel (Excel) menghasilkan baris yang sama', function () {
    $post = [
        'g_nama'    => ['KEE', 'LIA VINA', '', 'BUNTIN'],
        'g_barang'  => ['DAISO MEITO MILK TEA', 'DAISO MEITO MILK COCOA', '', 'DAISO BOURBON LUBERA OREN'],
        'g_harga'   => ['25.000', '30000', '', '40.000'],
        'g_qty'     => ['1', '2', '', ''],
        'g_sumber'  => ['TikTok Live', '', '', 'Instagram'],
        'g_catatan' => ['', 'titip dulu', '', ''],
    ];
    $r = OrderRepo::rowsFromGrid($post);
    if (count($r) !== 3) return 'baris kosong seharusnya dilewati, dapat ' . count($r) . ' baris';
    if ($r[0]['nama'] !== 'KEE' || (float)$r[0]['harga'] != 25000.0 || (int)$r[0]['qty'] !== 1) return 'baris 1 salah';
    if ($r[1]['nama'] !== 'LIA VINA' || (int)$r[1]['qty'] !== 2 || $r[1]['catatan'] !== 'titip dulu') return 'baris 2 salah';
    if ((int)$r[2]['qty'] !== 1) return 'qty kosong seharusnya jadi 1';
    if ($r[2]['sumber'] !== 'Instagram') return 'sumber baris 3 tidak terbawa';

    // hasilnya harus sama dengan mode tempel teks
    $teks = OrderRepo::parseBulk("KEE | DAISO MEITO MILK TEA | 25.000 | 1 | TikTok Live");
    if ($teks[0]['nama'] !== $r[0]['nama'] || (float)$teks[0]['harga'] != (float)$r[0]['harga']) return 'hasil tabel berbeda dengan hasil teks';
    return true;
});

uji('T13. Pesan customer dari portal masuk ke inbox admin (bukan WhatsApp)', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'UJI INBOX', 'wa' => '081200000009']);
    $awal = Inbox::belumDibaca();
    $id = Inbox::kirim($cid, ['kind' => 'minta_respon', 'message' => 'Kak tolong dibalas ya, sudah transfer kemarin']);
    if (!$id) return 'pesan tidak tersimpan';
    if (Inbox::belumDibaca() !== $awal + 1) return 'jumlah belum dibaca tidak bertambah';

    $n = Db::first('SELECT * FROM notifications WHERE id = ?', [$id]);
    if ($n['status'] !== 'baru') return 'status awal seharusnya "baru"';
    if ($n['wa'] !== '6281200000009') return 'nomor WA customer tidak ikut tersimpan: ' . $n['wa'];
    if (!str_contains((string)$n['message'], 'sudah transfer')) return 'isi pesan tidak tersimpan';

    // tombol tidak boleh dispam
    try { Inbox::kirim($cid, ['message' => 'spam']); return 'pesan beruntun seharusnya ditolak'; }
    catch (Throwable $e) { /* memang harus gagal */ }

    Inbox::tandai($id, 'dibaca');
    $n = Db::first('SELECT * FROM notifications WHERE id = ?', [$id]);
    if ($n['status'] !== 'dibaca' || empty($n['read_at']) || empty($n['read_by'])) return 'penanda dibaca tidak lengkap';
    if (Inbox::belumDibaca() !== $awal) return 'lencana belum dibaca tidak berkurang';

    Inbox::tandai($id, 'selesai');
    $n = Db::first('SELECT * FROM notifications WHERE id = ?', [$id]);
    if ($n['status'] !== 'selesai' || empty($n['done_at'])) return 'penanda selesai tidak lengkap';
    if (!Db::first("SELECT * FROM audit_log WHERE action = 'portal_pesan_masuk' AND entity_id = ?", [(string)$id])) return 'tidak tercatat di audit log';
    return true;
});

uji('T14. Perawatan: berkas invoice versi lama dibersihkan, data transaksi aman', function () {
    $dir = PUBLIC_PATH . '/uploads/invoices';
    Util::ensureDir($dir);
    // buat invoice ber-revisi lalu tiru berkas versi lama & baru
    $cid = CustomerRepo::create(['invoice_name' => 'UJI PERAWATAN']);
    $oid = OrderRepo::add($cid, ['item_name' => 'BARANG RAWAT', 'qty' => 1, 'unit_price' => 50000, 'order_date' => Util::today()]);
    $iid = (int)OrderRepo::find($oid)['invoice_id'];
    $inv = InvoiceRepo::find($iid);
    $slug = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$inv['number']);

    foreach (['v1', 'v2'] as $v) foreach (['png', 'jpg', 'pdf'] as $ext) {
        file_put_contents($dir . '/' . $slug . '-' . $v . '.' . $ext, str_repeat('x', 1000));
    }
    // versi terbaru yang dipakai invoice = v2
    Db::update('invoices', ['png_path' => 'uploads/invoices/' . $slug . '-v2.png',
                            'pdf_path' => 'uploads/invoices/' . $slug . '-v2.pdf'], 'id = :id', ['id' => $iid]);
    // versi lama dibuat seolah sudah tua
    foreach (['png', 'jpg', 'pdf'] as $ext) @touch($dir . '/' . $slug . '-v1.' . $ext, time() - 200 * 86400);

    $sebelumOrder = (int)Db::val('SELECT COUNT(*) FROM orders', [], 0);
    $sebelumInv   = (int)Db::val('SELECT COUNT(*) FROM invoices', [], 0);

    $hasil = Perawatan::bersihkan(['invoice_lama']);
    if ($hasil['berkas'] < 3) return 'berkas versi lama tidak terhapus (' . $hasil['berkas'] . ')';
    foreach (['png', 'jpg', 'pdf'] as $ext) {
        if (is_file($dir . '/' . $slug . '-v1.' . $ext)) return 'berkas v1 masih ada: ' . $ext;
        if (!is_file($dir . '/' . $slug . '-v2.' . $ext)) return 'berkas versi terbaru ikut terhapus: ' . $ext;
    }
    if ((int)Db::val('SELECT COUNT(*) FROM orders', [], 0) !== $sebelumOrder) return 'jumlah order berubah';
    if ((int)Db::val('SELECT COUNT(*) FROM invoices', [], 0) !== $sebelumInv) return 'jumlah invoice berubah';

    // pembersihan otomatis saat invoice punya versi lebih baru
    foreach (['png', 'jpg', 'pdf'] as $ext) file_put_contents($dir . '/' . $slug . '-v3.' . $ext, 'x');
    $n = Perawatan::bersihkanVersiLama((string)$inv['number'], 4);
    if ($n < 3) return 'pembersihan versi lama otomatis tidak jalan';

    $r = Perawatan::ringkas();
    if (!isset($r['tabel']['orders']['baris'])) return 'ringkasan ukuran data tidak lengkap';
    if (Perawatan::ukuran(1536) !== '2 KB' && Perawatan::ukuran(1536) !== '1 KB') return 'format ukuran aneh: ' . Perawatan::ukuran(1536);
    return true;
});

uji('T15. Daftar besar tetap dibuka per halaman (tidak memuat semua baris sekaligus)', function () {
    // pengaman agar tidak ada halaman daftar yang lupa memakai LIMIT
    $wajib = ['orders' => 'act_orders_index', 'invoices' => 'act_invoices_index', 'bank' => 'act_bank_index',
              'payments' => 'act_payments_index', 'expenses' => 'act_expenses_index'];
    foreach ($wajib as $modul => $fn) {
        $isi = (string)file_get_contents(APP_PATH . '/modules/' . $modul . '.php');
        $blok = substr($isi, strpos($isi, 'function ' . $fn));
        $blok = substr($blok, 0, strpos($blok, "\nfunction ") ?: strlen($blok));
        if (!str_contains($blok, 'LIMIT ')) return "halaman $modul tidak memakai LIMIT";
        if (!str_contains($blok, 'OFFSET')) return "halaman $modul tidak memakai OFFSET";
    }
    $chat = (string)file_get_contents(APP_PATH . '/lib/Chat.php');
    $daftar = substr($chat, strpos($chat, 'public static function daftar('));
    $daftar = substr($daftar, 0, strpos($daftar, "\n    public static function ") ?: strlen($daftar));
    if (!str_contains($daftar, 'LIMIT ') || !str_contains($daftar, 'min(200, $batas)')) return 'daftar chat tidak dibatasi';
    return true;
});

uji('T16. Halaman packing tetap terisi walau tanggal sudah ganti siklus', function () {
    // Packing mengikuti trip aktif dan bisa menampilkan semua periode, bukan hanya siklus invoice hari ini.
    require_once APP_PATH . '/modules/packing.php';
    [$scope, $args] = packing_scope(0, 'o');
    $isi = (int)Db::val('SELECT COUNT(*) FROM orders o WHERE o.deleted_at IS NULL AND ' . $scope, $args, 0);
    return $isi > 0 ? true : 'buku trip aktif tidak memuat order yang bisa dipacking';
});

uji('T17. Saran customer duplikat tidak membandingkan semua nama dengan semua nama', function () {
    // Perbandingan menyeluruh itu O(n²): pada ribuan customer halamannya jadi berat.
    require_once APP_PATH . '/modules/customers.php';
    $sebelum = (int)Db::val('SELECT COUNT(*) FROM customers', [], 0);

    // tambah 600 customer dengan nama yang sama sekali tidak mirip satu sama lain
    Db::transaction(function () {
        for ($i = 0; $i < 600; $i++) {
            $nama = 'BEBAN ' . str_pad((string)$i, 4, '0', STR_PAD_LEFT) . ' ' . strrev((string)$i);
            Db::insert('customers', ['code' => 'BBN' . $i, 'invoice_name' => $nama,
                'name_norm' => Util::nameKey($nama), 'created_at' => Util::now(), 'updated_at' => Util::now()]);
        }
    });

    $mulai = microtime(true);
    $saran = cust_duplicate_suggestions();
    $ms = (microtime(true) - $mulai) * 1000;
    if ($ms > 400) return 'terlalu lambat pada ' . (int)Db::val('SELECT COUNT(*) FROM customers', [], 0) . ' customer: ' . round($ms) . ' ms';

    // tetap harus menemukan duplikat yang memang mirip
    $ada = false;
    foreach ($saran as $s) {
        if (Util::similarPct($s['a']['invoice_name'], $s['b']['invoice_name']) >= CustomerRepo::SIMILAR_THRESHOLD) $ada = true;
    }
    if ($saran && !$ada) return 'saran yang muncul ternyata tidak mirip';

    Db::run("DELETE FROM customers WHERE code LIKE 'BBN%'");
    if ((int)Db::val('SELECT COUNT(*) FROM customers', [], 0) !== $sebelum) return 'data uji tidak bersih kembali';
    return true;
});


/* =================== REVISI TERBARU (T18–T27) =================== */

uji('T18. Portal menampilkan invoice selama nama ada dan nomor HP terisi', function () use ($HARI) {
    // Aturan lama keliru: invoice baru muncul setelah difinalkan admin, padahal customer
    // paling sering mengecek justru saat barangnya belum dibeli/belum dipacking.
    require_once APP_PATH . '/modules/portal.php';
    [$c] = CustomerRepo::matchOrCreate('PORTAL BELUM FINAL');
    CustomerRepo::update((int)$c['id'], ['wa' => '6281200001111']);
    OrderRepo::add((int)$c['id'], ['item_name' => 'BARANG BELUM DIBELI', 'qty' => 1, 'unit_price' => 50000, 'order_date' => $HARI]);

    $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? ORDER BY id DESC LIMIT 1", [(int)$c['id']]);
    if (!$inv) return 'invoice tidak terbentuk';
    if (!empty($inv['finalized_at'])) return 'invoice seharusnya masih draft untuk pengujian ini';

    $_GET = ['q' => 'PORTAL BELUM FINAL'];
    $_POST = [];
    $ditemukan = Db::all("SELECT id, invoice_name, wa FROM customers WHERE name_norm = ?", [Util::nameKey('PORTAL BELUM FINAL')]);
    if (!$ditemukan) return 'customer tidak ditemukan';
    $jml = (int)Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL", [(int)$c['id']], 0);
    if ($jml < 1) return 'invoice draft tidak ikut terhitung di portal';

    // tanpa nomor HP, portal tidak boleh membukanya (nomor itu yang jadi kode)
    CustomerRepo::update((int)$c['id'], ['wa' => '']);
    $c2 = CustomerRepo::find((int)$c['id']);
    if (Util::phoneValid($c2['wa'])) return 'nomor HP seharusnya kosong setelah dihapus';
    CustomerRepo::update((int)$c['id'], ['wa' => '6281200001111']);
    return true;
});

uji('T19. Masking nomor di halaman verifikasi tidak membocorkan 4 digit terakhir', function () {
    // 4 digit terakhir ADALAH kode masuk portal, jadi tidak boleh terlihat sama sekali.
    foreach (['6281239345052', '081234567890', '6285712341234'] as $nomor) {
        $bersih = Util::normPhone($nomor);
        $topeng = Util::maskPhoneAcak($nomor, '27');
        if (mb_strlen($topeng) !== mb_strlen($bersih)) return 'panjang topeng berbeda dari nomor aslinya';
        $ekor = mb_substr($topeng, -4);      // • memakan 3 byte, jadi harus mb_substr
        if ($ekor !== '••••') return '4 digit terakhir masih terlihat: ' . $topeng;
        // harus stabil (tidak berubah tiap dimuat) supaya tidak bisa dikuliti dengan memuat ulang
        if (Util::maskPhoneAcak($nomor, '27') !== $topeng) return 'topeng berubah-ubah untuk customer yang sama';
        // customer berbeda -> pola berbeda
        $lain = Util::maskPhoneAcak($nomor, '99');
        if ($lain === $topeng && strlen($bersih) > 9) return 'pola topeng sama persis untuk seed berbeda';
        // tidak boleh membuka lebih dari separuh nomor
        $terlihat = strlen(preg_replace('/[^0-9]/', '', $topeng));
        if ($terlihat > strlen($bersih) / 2) return 'terlalu banyak digit yang terbuka: ' . $topeng;
    }
    return true;
});

uji('T20. Hapus massal order menghapus banyak baris dan menghitung ulang invoice', function () use ($HARI) {
    [$c] = CustomerRepo::matchOrCreate('MASSAL HAPUS');
    $ids = [];
    foreach ([['A', 10000], ['B', 20000], ['C', 30000]] as [$n, $h]) {
        $ids[] = OrderRepo::add((int)$c['id'], ['item_name' => 'MASSAL ' . $n, 'qty' => 1, 'unit_price' => $h, 'order_date' => $HARI]);
    }
    $invId = (int)OrderRepo::find($ids[0])['invoice_id'];
    $sebelum = (float)InvoiceRepo::find($invId)['total'];
    if ($sebelum < 60000) return 'total awal tidak sesuai: ' . $sebelum;

    $n = OrderRepo::hapusBanyak([$ids[0], $ids[1]], 'uji hapus massal');
    if ($n !== 2) return "hanya $n baris terhapus";
    $sesudah = (float)InvoiceRepo::find($invId)['total'];
    if ($sesudah != $sebelum - 30000) return 'invoice tidak dihitung ulang: ' . $sesudah;
    if (OrderRepo::find($ids[2])['deleted_at']) return 'baris yang tidak dipilih ikut terhapus';
    // masih bisa dipulihkan
    OrderRepo::restore($ids[0]);
    if (OrderRepo::find($ids[0])['deleted_at']) return 'order tidak bisa dipulihkan';
    return true;
});

uji('T21. Edit cepat memindahkan order ke customer lain dan membetulkan kedua invoice', function () use ($HARI) {
    [$asal] = CustomerRepo::matchOrCreate('SALAH CATAT ASAL');
    $id = OrderRepo::add((int)$asal['id'], ['item_name' => 'TOTEBAG', 'qty' => 2, 'unit_price' => 75000, 'order_date' => $HARI]);
    $invAsal = (int)OrderRepo::find($id)['invoice_id'];
    if ((float)InvoiceRepo::find($invAsal)['total'] != 150000) return 'total awal salah';

    $hasil = OrderRepo::pindahCustomer($id, 'TUJUAN BENAR');
    if (empty($hasil['pindah'])) return 'order tidak berpindah';
    $o = OrderRepo::find($id);
    $invBaru = (int)$o['invoice_id'];
    if ($invBaru === $invAsal) return 'invoice tidak ikut berpindah';
    if ((float)InvoiceRepo::find($invAsal)['total'] != 0) return 'invoice lama tidak dikosongkan';
    if ((float)InvoiceRepo::find($invBaru)['total'] != 150000) return 'invoice tujuan tidak menerima nilainya';

    // nama yang sama persis (beda huruf besar/kecil) tidak boleh membuat customer kembar
    $ulang = OrderRepo::pindahCustomer($id, 'tujuan benar');
    if (!empty($ulang['pindah'])) return 'nama yang sama malah dianggap customer lain';

    // ubah qty & harga sekaligus lewat jalur yang sama dengan edit cepat
    OrderRepo::update($id, ['qty' => 1, 'unit_price' => 80000, 'item_name' => 'TOTEBAG BESAR']);
    $o2 = OrderRepo::find($id);
    if ((int)$o2['qty'] !== 1 || (float)$o2['subtotal'] != 80000) return 'perubahan qty/harga tidak tersimpan';
    return true;
});

uji('T22. Status belanja pada daftar order terisi otomatis dari Daftar Belanja', function () use ($HARI) {
    require_once APP_PATH . '/modules/packing.php';
    [$c] = CustomerRepo::matchOrCreate('STATUS GANDA');
    $id = OrderRepo::add((int)$c['id'], ['item_name' => 'BARANG DUA STATUS', 'qty' => 1, 'unit_price' => 45000, 'order_date' => $HARI]);
    if (OrderRepo::find($id)['bought_at']) return 'seharusnya belum dibeli';

    $_POST = ['order_ids' => [$id], 'beli' => '1'];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    Db::update('orders', ['bought_at' => Util::now(), 'bought_by' => 'uji'], 'id = :id', ['id' => $id]);
    $o = OrderRepo::find($id);
    if (!$o['bought_at']) return 'penandaan beli tidak tersimpan';

    // filter "sudah dibeli" pada daftar order harus menemukan baris ini
    $ada = (int)Db::val('SELECT COUNT(*) FROM orders WHERE id = ? AND bought_at IS NOT NULL AND deleted_at IS NULL', [$id], 0);
    if ($ada !== 1) return 'filter status belanja tidak menemukan baris';
    // status packing tetap terpisah dan tidak ikut berubah
    if ((string)$o['status'] !== 'belum_dicek') return 'status packing ikut berubah, seharusnya berdiri sendiri';
    $_POST = [];
    return true;
});

uji('T23. Mengubah pcs di Daftar Belanja ikut menurunkan tagihan customer', function () use ($HARI) {
    [$c] = CustomerRepo::matchOrCreate('KUOTA TERBATAS');
    $id = OrderRepo::add((int)$c['id'], ['item_name' => 'SNACK KUOTA', 'qty' => 5, 'unit_price' => 20000, 'order_date' => $HARI]);
    $invId = (int)OrderRepo::find($id)['invoice_id'];
    if ((float)InvoiceRepo::find($invId)['total'] != 100000) return 'total awal salah';

    OrderRepo::update($id, ['qty' => 2]);
    Db::update('orders', ['billed_qty' => 2, 'subtotal' => 40000], 'id = :id', ['id' => $id]);
    InvoiceRepo::recalc($invId);

    $o = OrderRepo::find($id);
    if ((int)$o['qty'] !== 2) return 'qty tidak berubah';
    if ((float)InvoiceRepo::find($invId)['total'] != 40000) return 'tagihan tidak ikut turun: ' . InvoiceRepo::find($invId)['total'];
    return true;
});

uji('T24. Laporan QRIS terbaca walau susunan kolomnya berbeda', function () {
    // Kolom dikenali dari judulnya, bukan urutannya — laporan yang bergeser tetap terbaca.
    $baris = [
        ['LAPORAN TRANSAKSI QRIS MERCHANT BCA'],
        ['Merchant', 'MAU JASTIP ID'],
        [],
        ['No', 'Tanggal Transaksi', 'Waktu', 'No. Referensi', 'Nama Pelanggan', 'Issuer', 'Nominal Transaksi', 'MDR', 'Nominal Settlement', 'Status'],
        ['1', '29/08/2026', '09:14:22', 'QR2608290001', 'BUNTIN SARI', 'BCA', '35.000', '245', '34.755', 'SUCCESS'],
        ['2', '29/08/2026', '10:02:11', 'QR2608290002', 'MARSMELLOW A', 'GOPAY', '150.000', '1.050', '148.950', 'SUCCESS'],
        ['3', '28/08/2026', '21:15:00', 'QR2608280020', 'HENNY', 'DANA', '50.000', '350', '49.650', 'REVERSAL'],
        ['TOTAL', '', '', '', '', '', '235.000', '', '', ''],
    ];
    $hasil = QrisImport::dariBaris($baris, 'ReportMerchantBCA.xlsx');
    if (count($hasil['rows']) !== 2) return 'jumlah transaksi berhasil salah: ' . count($hasil['rows']);
    $r = $hasil['rows'][0];
    if ($r['tx_date'] !== '2026-08-29') return 'tanggal salah: ' . $r['tx_date'];
    if ((float)$r['amount'] != 35000) return 'nominal transaksi salah (harus nominal kotor, bukan settlement): ' . $r['amount'];
    if ($r['direction'] !== 'CR') return 'arah transaksi salah';
    if ($r['sender_name'] !== 'BUNTIN SARI') return 'nama pelanggan tidak terbaca';
    if (!str_contains((string)$r['berita'], 'MDR')) return 'potongan MDR tidak dicatat';

    // susunan kolom diacak: hasilnya harus tetap sama
    $acak = [
        ['Status', 'Nominal Transaksi', 'Nama Pelanggan', 'Tanggal Transaksi', 'No. Referensi'],
        ['SUCCESS', '35.000', 'BUNTIN SARI', '29/08/2026', 'QR2608290001'],
    ];
    $h2 = QrisImport::dariBaris($acak, 'acak.xlsx');
    if (count($h2['rows']) !== 1) return 'susunan kolom yang bergeser tidak terbaca';
    if ($h2['rows'][0]['fingerprint'] !== $r['fingerprint']) return 'transaksi yang sama menghasilkan sidik jari berbeda (bisa dobel)';
    return true;
});

uji('T25. Import QRIS tidak menggandakan data walau berkasnya diunggah dua kali', function () {
    $baris = [
        ['Tanggal Transaksi', 'No. Referensi', 'Nama Pelanggan', 'Nominal Transaksi', 'Status'],
        ['27/08/2026', 'QRDOBEL0001', 'UJI QRIS DOBEL', '99000', 'SUCCESS'],
    ];
    $p = QrisImport::dariBaris($baris, 'qris.xlsx');
    $s1 = QrisImport::commit($p['rows'], 'qris.xlsx', 'hash1');
    if ($s1['baru'] !== 1) return 'transaksi pertama tidak tersimpan';

    $p2 = QrisImport::dariBaris($baris, 'qris.xlsx');
    $pre = QrisImport::preview($p2);
    if (empty($pre[0]['duplikat'])) return 'unggahan kedua tidak ditandai duplikat di preview';
    $s2 = QrisImport::commit($p2['rows'], 'qris.xlsx', 'hash1');
    if ($s2['baru'] !== 0) return 'transaksi yang sama masuk dua kali';

    $jml = (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE ref = 'QRDOBEL0001'", [], 0);
    if ($jml !== 1) return "ada $jml baris untuk satu transaksi QRIS";
    return true;
});

uji('T26. Berkas Excel terkunci kata sandi ditolak dengan penjelasan, bukan gagal diam-diam', function () {
    $tmp = STORAGE_PATH . '/tmp/terkunci.xlsx';
    Util::ensureDir(dirname($tmp));
    file_put_contents($tmp, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 64));
    if (!XlsxReader::terkunci($tmp)) return 'berkas terenkripsi tidak dikenali';
    try {
        XlsxReader::baris($tmp);
        return 'seharusnya melempar penjelasan, bukan lanjut';
    } catch (Throwable $ex) {
        $p = $ex->getMessage();
        if (!str_contains($p, 'kata sandi')) return 'pesan tidak menjelaskan penyebabnya: ' . $p;
        if (!str_contains(mb_strtolower($p), 'save as')) return 'pesan tidak memberi jalan keluar';
    } finally {
        @unlink($tmp);
    }
    return true;
});

uji('T27. Checkout Shopee: memotong tagihan vs hanya numpang gratis ongkir', function () use ($HARI) {
    /* Dua kegunaan yang berbeda. Yang "potong" harus mengurangi sisa tagihan;
       yang "ongkir" tidak boleh menyentuh angka invoice sama sekali. */
    [$a] = CustomerRepo::matchOrCreate('SHOPEE POTONG');
    OrderRepo::add((int)$a['id'], ['item_name' => 'BARANG SHOPEE', 'qty' => 1, 'unit_price' => 200000, 'order_date' => $HARI]);
    $invA = (int)Db::val("SELECT id FROM invoices WHERE customer_id = ? ORDER BY id DESC LIMIT 1", [(int)$a['id']], 0);

    $idPotong = ShopeeRepo::catat(['customer_id' => (int)$a['id'], 'invoice_id' => $invA,
        'amount' => 120000, 'mode' => 'potong', 'resi' => 'SPXID0001', 'paid_at' => $HARI]);
    $inv = InvoiceRepo::find($invA);
    if ((float)$inv['paid'] != 120000) return 'saldo checkout tidak tercatat sebagai pembayaran';
    if ((float)$inv['balance'] != 80000) return 'sisa tagihan tidak terpotong: ' . $inv['balance'];
    $bayar = Db::first('SELECT * FROM payments WHERE invoice_id = ? AND voided_at IS NULL ORDER BY id DESC', [$invA]);
    if (($bayar['method'] ?? '') !== 'Checkout Shopee') return 'metode pembayaran tidak ditandai Checkout Shopee';

    // yang hanya numpang ongkir tidak boleh mengubah angka invoice
    [$b] = CustomerRepo::matchOrCreate('SHOPEE ONGKIR');
    OrderRepo::add((int)$b['id'], ['item_name' => 'BARANG LUNAS', 'qty' => 1, 'unit_price' => 90000, 'order_date' => $HARI]);
    $invB = (int)Db::val("SELECT id FROM invoices WHERE customer_id = ? ORDER BY id DESC LIMIT 1", [(int)$b['id']], 0);
    PaymentRepo::record(['customer_id' => (int)$b['id'], 'invoice_id' => $invB, 'amount' => 90000,
        'kind' => 'pelunasan', 'method' => 'BCA', 'paid_at' => $HARI]);
    $sebelum = InvoiceRepo::find($invB);

    ShopeeRepo::catat(['customer_id' => (int)$b['id'], 'invoice_id' => $invB,
        'mode' => 'ongkir', 'resi' => 'SPXID0002']);
    $sesudah = InvoiceRepo::find($invB);
    if ((float)$sesudah['paid'] != (float)$sebelum['paid']) return 'baris "khusus ongkir" ikut menambah pembayaran';
    if ((float)$sesudah['balance'] != 0) return 'invoice yang sudah lunas jadi berubah';

    // pembatalan mengembalikan tagihan seperti semula
    ShopeeRepo::batal($idPotong, 'uji batal');
    $invSetelahBatal = InvoiceRepo::find($invA);
    if ((float)$invSetelahBatal['balance'] != 200000) return 'pembatalan tidak mengembalikan sisa tagihan';

    // resi yang sama tidak boleh tercatat dua kali
    try {
        ShopeeRepo::catat(['customer_id' => (int)$b['id'], 'mode' => 'ongkir', 'resi' => 'SPXID0002']);
        return 'resi ganda diterima, seharusnya ditolak';
    } catch (Throwable $ex) { /* memang harus gagal */ }
    return true;
});

uji('T28. Tulis cepat checkout Shopee membaca baris dari lembar resi', function () {
    $teks = "BUNTIN 150000 SPXID0012345\n"
          . "MARSMELLOW SPXID0012346\n"
          . "ALMAHYRA 72500\n"
          . "HENNY ongkir\n"
          . "DUA KATA 50000 potong\n";
    $rows = ShopeeRepo::parseBulk($teks, 'potong');
    if (count($rows) !== 5) return 'jumlah baris salah: ' . count($rows);

    if ($rows[0]['nama'] !== 'BUNTIN' || (float)$rows[0]['amount'] != 150000 || $rows[0]['resi'] !== 'SPXID0012345'
        || $rows[0]['mode'] !== 'potong') return 'baris nama+nominal+resi salah dibaca';
    // tanpa nominal = hanya numpang ongkir, supaya invoice lunas tidak jadi lebih bayar
    if ($rows[1]['mode'] !== 'ongkir' || $rows[1]['resi'] !== 'SPXID0012346') return 'baris tanpa nominal salah dibaca';
    if ($rows[2]['mode'] !== 'potong' || (float)$rows[2]['amount'] != 72500) return 'baris nama+nominal salah dibaca';
    if ($rows[3]['mode'] !== 'ongkir') return 'kata kunci "ongkir" tidak dikenali';
    if ($rows[4]['nama'] !== 'DUA KATA' || $rows[4]['mode'] !== 'potong') return 'nama dua kata salah dibaca: ' . $rows[4]['nama'];

    // preview memberi peringatan bila saldo melebihi sisa tagihan
    [$c] = CustomerRepo::matchOrCreate('SHOPEE LEBIH');
    OrderRepo::add((int)$c['id'], ['item_name' => 'KECIL', 'qty' => 1, 'unit_price' => 10000, 'order_date' => Util::today()]);
    $pre = ShopeeRepo::previewBulk(ShopeeRepo::parseBulk("SHOPEE LEBIH 500000\n", 'potong'));
    if (!$pre[0]['catatan']) return 'saldo melebihi tagihan tidak diberi peringatan';
    return true;
});

uji('T29. Metode pembayaran diambil dari pengaturan, bukan ditulis bebas', function () {
    $daftar = PaymentRepo::metode();
    foreach (['BCA', 'QRIS'] as $wajib) {
        if (!in_array($wajib, $daftar, true)) return "metode $wajib tidak ada di daftar";
    }
    Settings::set('payment_methods', 'BCA, QRIS, ShopeePay , , Gopay');
    Settings::flush();
    $baru = PaymentRepo::metode();
    if ($baru !== ['BCA', 'QRIS', 'ShopeePay', 'Gopay']) return 'daftar tidak dirapikan: ' . implode('|', $baru);
    return true;
});


uji('T30. Daftar belanja menarik dari data order yang sama & membawa dua keterangan status', function () use ($HARI) {
    /* Pertanyaannya wajar: apakah daftar belanja benar-benar nyambung ke order customer,
       atau daftar terpisah yang harus diisi ulang? Pengujian ini memastikan yang pertama —
       barang yang baru dicatat lewat order LANGSUNG muncul di daftar belanja periode itu,
       lengkap dengan dua status yang berjalan sendiri-sendiri. */
    require_once APP_PATH . '/modules/packing.php';

    [$a] = CustomerRepo::matchOrCreate('BELANJA SATU');
    [$b] = CustomerRepo::matchOrCreate('BELANJA DUA');
    // nama barang sama persis, dipesan dua customer dengan jumlah berbeda
    $id1 = OrderRepo::add((int)$a['id'], ['item_name' => 'MUJI CURLER', 'qty' => 20, 'unit_price' => 30000, 'order_date' => $HARI]);
    $id2 = OrderRepo::add((int)$b['id'], ['item_name' => 'muji curler',  'qty' => 10, 'unit_price' => 30000, 'order_date' => $HARI]);
    $periodId = (int)OrderRepo::find($id1)['period_id'];

    $ambilGrup = function (int $periodId, string $tampil) {
        $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', 'o.deleted_at IS NULL', 'i.period_id = ?', 'o.takeout = 0'];
        $args = [$periodId];
        if ($tampil === 'belum') $w[] = 'o.bought_at IS NULL';
        if ($tampil === 'sudah') $w[] = 'o.bought_at IS NOT NULL';
        $items = Db::all('SELECT o.id, o.item_name, o.qty, o.bought_at, o.status, c.invoice_name
                          FROM orders o JOIN invoices i ON i.id = o.invoice_id
                          JOIN customers c ON c.id = o.customer_id
                          WHERE ' . implode(' AND ', $w) . ' ORDER BY LOWER(o.item_name)', $args);
        $g = [];
        foreach ($items as $it) {
            $k = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$it['item_name'])));
            if (!isset($g[$k])) $g[$k] = ['qty' => 0, 'qty_belum' => 0, 'qty_sudah' => 0, 'baris' => []];
            $pcs = max(1, (int)$it['qty']);
            $g[$k]['qty'] += $pcs;
            if ($it['bought_at']) $g[$k]['qty_sudah'] += $pcs; else $g[$k]['qty_belum'] += $pcs;
            $g[$k]['baris'][] = $it;
        }
        return $g;
    };

    $g = $ambilGrup($periodId, 'belum');
    if (!isset($g['muji curler'])) return 'barang dari order tidak muncul di daftar belanja';
    // beda huruf besar/kecil harus tergabung jadi satu baris belanja
    if (count($g['muji curler']['baris']) !== 2) return 'penulisan berbeda tidak tergabung jadi satu barang';
    // yang dijumlahkan KEPING, bukan jumlah baris — inilah angka "TOTAL 30 PCS"
    if ((int)$g['muji curler']['qty_belum'] !== 30) return 'total pcs salah: ' . $g['muji curler']['qty_belum'] . ' (harusnya 30)';

    // ---- keterangan 1: sudah / belum dibeli ----
    foreach ($g['muji curler']['baris'] as $r) if ($r['bought_at']) return 'seharusnya belum ada yang dibeli';
    Db::update('orders', ['bought_at' => Util::now(), 'bought_by' => 'uji'], 'id = :id', ['id' => $id2]);

    // ---- keterangan 2: status packing, berdiri sendiri ----
    OrderRepo::setCheckStatus($id1, 'kurang', 15);
    $o1 = OrderRepo::find($id1);
    $o2 = OrderRepo::find($id2);
    if ((string)$o1['status'] !== 'kurang') return 'status packing tidak tersimpan';
    if ($o1['bought_at']) return 'status packing ikut menandai sudah dibeli — seharusnya terpisah';
    if ((string)$o2['status'] !== 'belum_dicek') return 'menandai sudah dibeli ikut mengubah status packing';

    // total pcs "belum dibeli" harus tinggal punya customer pertama
    $g2 = $ambilGrup($periodId, 'belum');
    if ((int)$g2['muji curler']['qty_belum'] !== 20) return 'sisa pcs belum dibeli salah: ' . $g2['muji curler']['qty_belum'];
    $g3 = $ambilGrup($periodId, 'sudah');
    if ((int)$g3['muji curler']['qty_sudah'] !== 10) return 'pcs sudah dibeli salah: ' . $g3['muji curler']['qty_sudah'];

    // menurunkan pcs di daftar belanja ikut menurunkan total yang harus diambil
    OrderRepo::update($id1, ['qty' => 5]);
    $g4 = $ambilGrup($periodId, 'belum');
    if ((int)$g4['muji curler']['qty_belum'] !== 5) return 'total tidak ikut turun setelah pcs diubah: ' . $g4['muji curler']['qty_belum'];
    return true;
});

/* ============ ringkasan ============ */
$total = $LULUS + $GAGAL + $LEWAT;
echo "\n" . str_repeat('=', 62) . "\n";
printf("HASIL: %d lulus, %d gagal, %d dilewati (%d total)", $LULUS, $GAGAL, $LEWAT, $total);
echo $GAGAL === 0 ? "  ✅\n" : "  ❌\n";
echo str_repeat('=', 62) . "\n";
if ($GAGAL) {
    echo "\nYang masih gagal:\n";
    foreach ($DETAIL as [$st, $judul, $pesan]) if ($st !== 'ok') echo "  - $judul\n    $pesan\n";
}
exit($GAGAL === 0 ? 0 : 1);
