<?php
/** bin/test_v193.php — pakai stok lebih untuk order lain + cek konsistensi baru. */
$dbFile = dirname(__DIR__) . '/storage/test_v193.sqlite';
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
putenv('JASTIP_SQLITE=' . $dbFile);
require __DIR__ . '/../app/boot.php';
require_once APP_PATH . '/modules/packing.php';

Auth::createUser('tester', 'tester12345', 'Tester', 'owner', array_keys(Auth::PERMISSIONS));
$_SESSION['uid'] = (int)Db::val("SELECT id FROM users WHERE username='tester'", [], 0);
$LULUS = 0; $GAGAL = 0; $LEWAT = 0;
function uji(string $judul, callable $fn): void
{
    global $LULUS, $GAGAL, $LEWAT;
    try { $r = $fn(); } catch (Throwable $e) { $r = 'EXCEPTION: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(); }
    if ($r === true) { $LULUS++; echo "  ✔ $judul\n"; }
    elseif (is_string($r) && str_starts_with($r, 'LEWAT')) { $LEWAT++; echo "  – $judul ($r)\n"; }
    else { $GAGAL++; echo "  ✘ $judul\n      → " . (is_string($r) ? $r : json_encode($r)) . "\n"; }
}
function cust(string $nama, string $wa = ''): int { return CustomerRepo::create(['invoice_name' => $nama, 'wa' => $wa]); }
function barang(int $cid, string $nama, int $qty, int $harga): int { return OrderRepo::add($cid, ['item_name' => $nama, 'qty' => $qty, 'unit_price' => $harga, 'order_date' => Util::today()]); }
function beli(array $ids): void { packing_tandai_beli($ids, true); }
function rec(int $oid): ?array { return Db::first('SELECT * FROM stok_lebih WHERE order_id = ? ORDER BY id DESC', [$oid]); }
function inv(int $oid): array { return InvoiceRepo::find((int)OrderRepo::find($oid)['invoice_id']); }

uji('P1. Order dobel: dikurangi → stok lebih → dipakai order saudara (tercentang, sumber turun)', function () {
    $a = cust('NENG A'); $b = cust('NENG B');
    $o1 = barang($a, 'Kue Pia', 3, 10000); $o2 = barang($b, 'Kue Pia', 2, 10000);
    beli([$o1]);
    OrderRepo::update($o1, ['qty' => 1]);
    $r = rec($o1); if (!$r || (int)$r['qty_lebih'] !== 2) return 'stok lebih salah: ' . json_encode($r);
    $kand = StokLebih::kandidatOrder((int)$r['id']);
    if (count($kand) !== 1 || (int)$kand[0]['id'] !== $o2) return 'kandidat salah';
    $n = StokLebih::pakaiUntukOrder((int)$r['id'], $o2);
    $x = OrderRepo::find($o2); $s = OrderRepo::find($o1);
    $st = Db::first('SELECT * FROM stok_lebih WHERE id = ?', [(int)$r['id']]);
    if ($n !== 2) return "n=$n";
    if (empty($x['bought_at']) || (int)$x['bought_qty'] !== 2) return 'tujuan tidak tercentang';
    if ((int)$s['bought_qty'] !== 1) return 'sumber bought_qty=' . $s['bought_qty'];
    return $st['status'] === 'selesai' && $st['tindakan'] === 'dipakai_request' ? true : 'status ' . $st['status'];
});
uji('P2. Sebagian: stok lebih 3, tujuan butuh 1 → sisa 2 menunggu', function () {
    $a = cust('NENG C'); $b = cust('NENG D');
    $o1 = barang($a, 'Dodol', 4, 5000); $o2 = barang($b, 'Dodol', 1, 5000);
    beli([$o1]); OrderRepo::update($o1, ['qty' => 1]);
    $r = rec($o1); $n = StokLebih::pakaiUntukOrder((int)$r['id'], $o2);
    $st = Db::first('SELECT * FROM stok_lebih WHERE id = ?', [(int)$r['id']]);
    return $n === 1 && $st['status'] === 'menunggu' && (int)$st['qty_lebih'] === 2 ? true : json_encode($st);
});
uji('P3. Order tujuan yang tidak cocok ditolak', function () {
    $a = cust('NENG E'); $b = cust('NENG F');
    $o1 = barang($a, 'Keripik', 3, 5000); $o2 = barang($b, 'Lain', 1, 5000);
    beli([$o1]); OrderRepo::update($o1, ['qty' => 1]);
    try { StokLebih::pakaiUntukOrder((int)rec($o1)['id'], $o2); } catch (RuntimeException $e) { return true; }
    return 'tidak ditolak';
});
uji('P4. Cek konsistensi mendeteksi refund positif & batal bersisa', function () {
    $a = cust('CEK G'); $o = barang($a, 'X', 1, 10000);
    $iid = (int)OrderRepo::find($o)['invoice_id'];
    Db::insert('payments', ['invoice_id' => $iid, 'customer_id' => $a, 'trip_id' => (int)InvoiceRepo::find($iid)['trip_id'], 'kind' => 'refund', 'amount' => 5000, 'paid_at' => Util::now(), 'created_at' => Util::now()]);
    $h = array_column(Konsistensi::cek(), null, 'kode');
    return ($h['refund_positif']['n'] ?? 0) >= 1 ? true : 'tidak terdeteksi';
});
uji('I1. Impor CSV BCA contoh (83 baris, 55 pending kembar): semua 83 masuk, tidak ada yang hilang', function () {
    $file = dirname(__DIR__) . '/tests/contoh_bca.csv';
    if (!is_file($file)) return 'LEWAT: fixture mutasi bank lokal tidak disertakan di repo';
    $b = BcaImport::parseFile($file, 'contoh.csv');
    $st = BcaImport::commit(BcaImport::preview($b), 'contoh.csv', 'h1');
    return $st['baru'] === 83 && $st['duplikat'] === 0 ? true : json_encode(array_diff_key($st, ['ids' => 1]));
});
uji('I2. File yang sama diunggah lagi: semua terdeteksi sama persis; dicentang paksa → tetap masuk', function () {
    $file = dirname(__DIR__) . '/tests/contoh_bca.csv';
    if (!is_file($file)) return 'LEWAT: fixture mutasi bank lokal tidak disertakan di repo';
    $pv = BcaImport::preview(BcaImport::parseFile($file, 'contoh.csv'));
    if (count(array_filter($pv, fn($r) => $r['duplikat'])) !== 83) return 'tidak semua terdeteksi';
    $st = BcaImport::commit([array_merge($pv[0], ['paksa' => 1])], 'contoh2.csv', 'h2');
    return $st['baru'] === 1 && $st['dipaksa'] === 1 ? true : json_encode(array_diff_key($st, ['ids' => 1]));
});
uji('J1. Portal: invoice 500 barang tampil penuh (tidak kosong) dan tidak membuat gambar/PDF saat dibuka', function () {
    $c = cust('BORONG PORTAL', '081234500001');
    for ($i = 0; $i < 500; $i++) barang($c, "Barang borongan nomor $i", 2, 10000 + $i);
    $iid = (int)Db::val('SELECT id FROM invoices WHERE customer_id = ?', [$c]);
    $inv = InvoiceRepo::full($iid);
    ob_start(); View::render('portal/invoice', ['inv' => $inv, 'invLain' => [], 'buktiDaftar' => BuktiBayar::untukInvoice($c, $iid, 6), 'voucher' => Voucher::untukPortal($c)], 'Invoice', 'layout/portal');
    $o = ob_get_clean();
    $pdf = (string)Db::val('SELECT COALESCE(pdf_path, \'\') FROM invoices WHERE id = ?', [$iid], '');
    return strlen($o) > 100000 && substr_count($o, 'Barang borongan nomor') >= 500 && $pdf === '' ? true : 'len=' . strlen($o) . ' pdf=' . $pdf;
});

echo "\n-- Perbaikan hasil audit --\n";
function bayar(int $cid, int $iid, int $amt, array $x = []): int { return PaymentRepo::record(array_merge(['customer_id' => $cid, 'invoice_id' => $iid, 'amount' => $amt, 'kind' => 'dp', 'method' => 'BCA', 'paid_at' => Util::today()], $x)); }
uji('L1. Invoice batal: biaya tambahan tidak menghidupkan totalnya lagi', function () {
    $c = cust('BATAL A'); $o = barang($c, 'X', 2, 10000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    InvoiceRepo::cancel($iid, 'tes'); InvoiceRepo::setExtras($iid, ['extra_fee' => 20000]); InvoiceRepo::recalc($iid);
    $i = InvoiceRepo::find($iid); return (float)$i['total'] == 0.0 && (float)$i['balance'] == 0.0 && $i['status'] === 'batal' ? true : json_encode([$i['total'], $i['balance'], $i['status']]);
});
uji('L2. Mutasi bank dialokasikan sebagian tetap ada di antrean (unmatched) sampai habis', function () {
    $c = cust('BANK A'); $o = barang($c, 'Y', 1, 100000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    $tx = Db::insert('bank_transactions', ['fingerprint' => md5('l2' . microtime()), 'account' => 'T', 'tx_date' => Util::today(), 'description' => 'TRF', 'sender_name' => 'BANK A', 'amount' => 100000, 'direction' => 'CR', 'balance_after' => 0, 'status' => 'unmatched', 'pending' => 0, 'imported_at' => Util::now(), 'trip_id' => 0]);
    bayar($c, $iid, 40000, ['bank_tx_id' => $tx]);
    $a = Db::val('SELECT status FROM bank_transactions WHERE id = ?', [$tx]);
    bayar($c, $iid, 60000, ['bank_tx_id' => $tx]);
    $b = Db::val('SELECT status FROM bank_transactions WHERE id = ?', [$tx]);
    return $a === 'unmatched' && $b === 'matched' ? true : "$a / $b";
});
uji('L3. Pembayaran dibatalkan → bukti bayar yang disetujui kembali menunggu', function () {
    $c = cust('BUKTI A'); $o = barang($c, 'Z', 1, 50000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    $pid = bayar($c, $iid, 50000);
    $bid = Db::insert('payment_proofs', ['customer_id' => $c, 'invoice_id' => $iid, 'status' => 'disetujui', 'payment_id' => $pid, 'amount' => 50000, 'created_at' => Util::now(), 'trip_id' => 0]);
    PaymentRepo::void($pid, 'tes');
    $r = Db::first('SELECT status, payment_id FROM payment_proofs WHERE id = ?', [$bid]);
    return $r['status'] === 'menunggu' && empty($r['payment_id']) ? true : json_encode($r);
});
uji('B1. Bukti customer ditautkan ke pembayaran mutasi tanpa membuat pembayaran kedua', function () {
    $c = cust('BUKTI MUTASI A'); $o = barang($c, 'Mutasi bukti', 1, 100000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    $trip = (int)InvoiceRepo::find($iid)['trip_id'];
    $tx = Db::insert('bank_transactions', ['fingerprint' => md5('bukti-mutasi-' . microtime()), 'account' => 'T',
        'tx_date' => Util::today(), 'description' => 'TRANSFER BUKTI UJI', 'sender_name' => 'BUKTI MUTASI A',
        'amount' => 50000, 'direction' => 'CR', 'balance_after' => 0, 'status' => 'unmatched', 'pending' => 0,
        'imported_at' => Util::now(), 'trip_id' => $trip]);
    $pid = PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'bank_tx_id' => $tx, 'amount' => 50000,
        'kind' => 'dp', 'method' => 'BCA', 'paid_at' => Util::today()]);
    $proof = Db::insert('payment_proofs', ['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 50000,
        'paid_date' => Util::today(), 'status' => 'menunggu', 'created_at' => Util::now(), 'updated_at' => Util::now(), 'trip_id' => $trip]);
    $foreignTrip = Db::insert('trips', ['name' => 'TRIP LAIN BUKTI UJI', 'code' => 'BM' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
        'active' => 1, 'created_at' => Util::now()]);
    Db::insert('bank_transactions', ['fingerprint' => md5('bukti-mutasi-lain-' . microtime()), 'account' => 'T',
        'tx_date' => Util::today(), 'description' => 'TRANSFER TRIP LAIN', 'sender_name' => 'BUKTI MUTASI A',
        'amount' => 50000, 'direction' => 'CR', 'balance_after' => 0, 'status' => 'unmatched', 'pending' => 0,
        'imported_at' => Util::now(), 'trip_id' => $foreignTrip]);
    $candidates = BuktiBayar::kandidatMutasi(BuktiBayar::find($proof));
    if (count($candidates) !== 1 || (int)$candidates[0]['existing_payment_id'] !== $pid) return 'pembayaran bank tidak muncul sebagai kandidat';
    $before = (int)Db::val('SELECT COUNT(*) FROM payments', [], 0);
    if (BuktiBayar::hubungkanKePembayaran($proof, $pid) !== $pid) return 'id pembayaran hasil taut salah';
    $linked = BuktiBayar::find($proof);
    if ($linked['status'] !== 'disetujui' || (int)$linked['payment_id'] !== $pid || (int)$linked['bank_tx_id'] !== $tx) return 'relasi bukti tidak tersimpan';
    return (int)Db::val('SELECT COUNT(*) FROM payments', [], 0) === $before ? true : 'tautan menambah baris pembayaran';
});
uji('B2. Bukti kedua tidak boleh mencatat ulang pembayaran mutasi yang sama tanpa konfirmasi', function () {
    $c = cust('BUKTI MUTASI B'); $o = barang($c, 'Mutasi guard', 1, 100000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    $trip = (int)InvoiceRepo::find($iid)['trip_id'];
    $tx = Db::insert('bank_transactions', ['fingerprint' => md5('bukti-guard-' . microtime()), 'account' => 'T',
        'tx_date' => Util::today(), 'description' => 'TRANSFER GUARD UJI', 'sender_name' => 'BUKTI MUTASI B',
        'amount' => 50000, 'direction' => 'CR', 'balance_after' => 0, 'status' => 'unmatched', 'pending' => 0,
        'imported_at' => Util::now(), 'trip_id' => $trip]);
    $pid = PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'bank_tx_id' => $tx, 'amount' => 50000,
        'kind' => 'dp', 'method' => 'BCA', 'paid_at' => Util::today()]);
    Db::insert('payment_proofs', ['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 50000, 'paid_date' => Util::today(),
        'status' => 'disetujui', 'payment_id' => $pid, 'bank_tx_id' => $tx, 'created_at' => Util::now(), 'updated_at' => Util::now(), 'trip_id' => $trip]);
    $proof = Db::insert('payment_proofs', ['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 50000,
        'paid_date' => Util::today(), 'status' => 'menunggu', 'created_at' => Util::now(), 'updated_at' => Util::now(), 'trip_id' => $trip]);
    $before = (int)Db::val('SELECT COUNT(*) FROM payments', [], 0);
    try { BuktiBayar::setujui($proof, ['amount' => 50000, 'paid_at' => Util::today(), 'method' => 'BCA']); }
    catch (RuntimeException $e) {
        return (int)Db::val('SELECT COUNT(*) FROM payments', [], 0) === $before
            && BuktiBayar::find($proof)['status'] === 'menunggu' ? true : 'penolakan tidak rollback';
    }
    return 'pembayaran kedua berhasil dicatat';
});
uji('B3. Bukti pending yang cocok dengan mutasi tampil di baris pembayaran yang sama', function () {
    $c = cust('BUKTI PORTAL C'); $o = barang($c, 'Portal bukti mutasi', 1, 100000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    $trip = (int)InvoiceRepo::find($iid)['trip_id'];
    $tx = Db::insert('bank_transactions', ['fingerprint' => md5('portal-bukti-' . microtime()), 'account' => 'T',
        'tx_date' => Util::today(), 'description' => 'TRANSFER VELYANI', 'sender_name' => 'VELYANI',
        'amount' => 25000, 'direction' => 'CR', 'balance_after' => 0, 'status' => 'unmatched', 'pending' => 0,
        'imported_at' => Util::now(), 'trip_id' => $trip]);
    PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'bank_tx_id' => $tx, 'amount' => 25000,
        'kind' => 'dp', 'method' => 'BCA', 'sender_name' => 'VELYANI', 'paid_at' => Util::today()]);
    Db::insert('payment_proofs', ['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 25000, 'paid_date' => Util::today(),
        'sender_name' => 'Velyani', 'status' => 'menunggu', 'created_at' => Util::now(), 'updated_at' => Util::now(), 'trip_id' => $trip]);
    $inv = InvoiceRepo::full($iid);
    $html = View::capture('portal/_rincian_bayar', ['inv' => $inv, 'buktiDaftar' => BuktiBayar::untukInvoice($c, $iid, 6), 'terbuka' => true]);
    $ringkas = str_contains($html, 'Rincian pembayaran masuk (1)');
    $buktiSatuBaris = str_contains($html, 'Bukti customer juga diunggah');
    $satuBaris = substr_count($html, '<td class="tg">') === 1;
    return $ringkas && $buktiSatuBaris && $satuBaris ? true
        : 'baris=' . (int)$ringkas . ', bukti=' . (int)$buktiSatuBaris . ', tanggal=' . substr_count($html, '<td class="tg">');
});
uji('D1. Tanggungan trip lama berpindah satu kali ke invoice trip terbaru dan saldo invoice lama menjadi nol', function () {
    $kode = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $tripLama = Db::insert('trips', ['name' => 'TRIP UTANG LAMA ' . $kode, 'code' => 'UL' . $kode, 'active' => 1, 'created_at' => Util::now()]);
    $tripBaru = Db::insert('trips', ['name' => 'TRIP UTANG BARU ' . $kode, 'code' => 'UB' . $kode, 'active' => 1, 'created_at' => Util::now()]);
    $c = cust('UTANG OTOMATIS ' . $kode);
    $oLama = OrderRepo::add($c, ['item_name' => 'Tagihan trip lama', 'qty' => 1, 'unit_price' => 80000, 'trip_id' => $tripLama]);
    $invoiceLama = (int)OrderRepo::find($oLama)['invoice_id'];
    $oBaru = OrderRepo::add($c, ['item_name' => 'Order trip baru', 'qty' => 1, 'unit_price' => 20000, 'trip_id' => $tripBaru]);
    $invoiceBaru = (int)OrderRepo::find($oBaru)['invoice_id'];
    InvoiceRepo::touchAfterChange($invoiceBaru, 'uji pemanggilan ulang');
    $lama = InvoiceRepo::find($invoiceLama); $baru = InvoiceRepo::find($invoiceBaru);
    $penyesuaian = (int)Db::val("SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND method = 'penyesuaian' AND amount > 0 AND voided_at IS NULL", [$invoiceLama], 0);
    return abs((float)$lama['balance']) < 0.5 && abs((float)$lama['paid'] - (float)$lama['total']) < 0.5
        && abs((float)$baru['prev_balance'] - 80000) < 0.5 && $penyesuaian === 1 ? true
        : json_encode(['old_balance' => $lama['balance'], 'old_paid' => $lama['paid'], 'old_total' => $lama['total'], 'new_prev_balance' => $baru['prev_balance'], 'adjustments' => $penyesuaian]);
});
uji('D2. Penambahan order pada invoice lama tidak menarik utang; utang masuk ke invoice aktif terbaru', function () {
    $kode = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $tripLama = Db::insert('trips', ['name' => 'TRIP SUMBER ' . $kode, 'code' => 'TS' . $kode, 'active' => 1, 'created_at' => Util::now()]);
    $tripTengah = Db::insert('trips', ['name' => 'TRIP TENGAH ' . $kode, 'code' => 'TT' . $kode, 'active' => 1, 'created_at' => Util::now()]);
    $tripTerbaru = Db::insert('trips', ['name' => 'TRIP TERBARU ' . $kode, 'code' => 'TR' . $kode, 'active' => 1, 'created_at' => Util::now()]);
    $c = cust('UTANG TERBARU ' . $kode); $period = (int)Periods::current()['id'];
    $oLama = OrderRepo::add($c, ['item_name' => 'Tagihan sumber', 'qty' => 1, 'unit_price' => 40000, 'trip_id' => $tripLama]);
    $invoiceLama = (int)OrderRepo::find($oLama)['invoice_id'];
    $invoiceTengah = InvoiceRepo::ensureForCustomer($c, $period, $tripTengah);
    $invoiceTerbaru = InvoiceRepo::ensureForCustomer($c, $period, $tripTerbaru);
    OrderRepo::add($c, ['item_name' => 'Order trip tengah', 'qty' => 1, 'unit_price' => 5000, '_invoice_id' => $invoiceTengah]);
    $belumDipindah = InvoiceRepo::find($invoiceLama);
    if (abs((float)$belumDipindah['balance'] - 40000) > 0.5 || abs((float)InvoiceRepo::find($invoiceTengah)['prev_balance']) > 0.5) {
        return 'utang berpindah ke invoice tengah, bukan menunggu invoice terbaru';
    }
    OrderRepo::add($c, ['item_name' => 'Order trip terbaru', 'qty' => 1, 'unit_price' => 10000, '_invoice_id' => $invoiceTerbaru]);
    $lama = InvoiceRepo::find($invoiceLama); $tengah = InvoiceRepo::find($invoiceTengah); $terbaru = InvoiceRepo::find($invoiceTerbaru);
    return abs((float)$lama['balance']) < 0.5 && abs((float)$tengah['balance']) < 0.5
        && abs((float)$terbaru['prev_balance'] - 45000) < 0.5 ? true
        : json_encode(['old_balance' => $lama['balance'], 'middle_balance' => $tengah['balance'], 'new_prev_balance' => $terbaru['prev_balance']]);
});
uji('D3. Konfirmasi jadikan saldo membersihkan lebih bayar invoice lama dan menyimpan saldo sekali', function () {
    $c = cust('KONFIRMASI SALDO'); $o = barang($c, 'Lebih bayar jadi saldo', 1, 10000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 25000, 'kind' => 'dp', 'method' => 'BCA', 'paid_at' => Util::today()]);
    $r = PaymentRepo::jadikanSaldoTrip($iid, 'uji konfirmasi saldo');
    $inv = InvoiceRepo::find($iid);
    return abs((float)$inv['balance']) < 0.5 && PaymentRepo::overpayAmount($iid) < 0.5
        && abs(PaymentRepo::saldoTrip($c) - 15000) < 0.5 && abs((float)$r['amount'] - 15000) < 0.5 ? true
        : json_encode(['balance' => $inv['balance'], 'overpay' => PaymentRepo::overpayAmount($iid), 'saldo' => PaymentRepo::saldoTrip($c), 'result' => $r]);
});
uji('D4. Konfirmasi refund membersihkan lebih bayar invoice lama dan tidak menyisakan saldo aktif', function () {
    $c = cust('KONFIRMASI REFUND'); $o = barang($c, 'Lebih bayar refund', 1, 10000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 25000, 'kind' => 'dp', 'method' => 'BCA', 'paid_at' => Util::today()]);
    PaymentRepo::resolveOverpay($iid, 'refund', 'uji refund selesai');
    $inv = InvoiceRepo::find($iid);
    $refunded = (int)Db::val("SELECT COUNT(*) FROM store_credits WHERE customer_id = ? AND kind = 'refund' AND status = 'selesai'", [$c], 0);
    return abs((float)$inv['balance']) < 0.5 && PaymentRepo::overpayAmount($iid) < 0.5
        && PaymentRepo::creditBalance($c) < 0.5 && $refunded === 1 ? true
        : json_encode(['balance' => $inv['balance'], 'overpay' => PaymentRepo::overpayAmount($iid), 'credit' => PaymentRepo::creditBalance($c), 'refund_rows' => $refunded]);
});
uji('L4. Tanggal bayar tidak valid diganti hari ini; format d/m/Y dikenali', function () {
    return Util::tanggalValid('2026-02-30') === Util::today() && Util::tanggalValid('16/10/2026') === '2026-10-16' && Util::tanggalValid('2026-10-16') === '2026-10-16' && Util::tanggalValid('') === Util::today() ? true : 'salah';
});
uji('L5. Pembayaran internal (saldo/store credit) selalu punya trip_id sesuai invoice', function () {
    $c = cust('TRIP A'); $o = barang($c, 'T', 1, 10000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    bayar($c, $iid, 15000);
    $s = Db::all('SELECT trip_id FROM payments WHERE invoice_id = ?', [$iid]); $trip = (int)InvoiceRepo::find($iid)['trip_id'];
    foreach (Db::all('SELECT * FROM payments WHERE invoice_id = ?', [$iid]) as $p) if ((int)$p['trip_id'] !== $trip) return 'trip beda: ' . json_encode($p);
    return true;
});
uji('L6. Audit tidak menyimpan hash/PIN', function () {
    Audit::log('uji_rahasia', 'x', 1, ['pin' => '123456', 'password_hash' => 'abc', 'nama' => 'ok'], ['pin_hash' => 'zzz']);
    $r = Db::first("SELECT before_json, after_json FROM audit_log WHERE action = 'uji_rahasia' ORDER BY id DESC");
    return strpos($r['before_json'] . $r['after_json'], '123456') === false && strpos($r['before_json'] . $r['after_json'], 'zzz') === false && strpos($r['before_json'], 'ok') !== false ? true : json_encode($r);
});
uji('L7. Insert/update dengan trip_id NULL otomatis jadi 0', function () {
    $c = cust('NULL TRIP'); $o = barang($c, 'N', 1, 1000);
    Db::update('orders', ['trip_id' => null], 'id = :id', ['id' => $o]);
    return Db::val('SELECT trip_id FROM orders WHERE id = ?', [$o]) !== null ? true : 'masih NULL';
});
uji('L8. Pengiriman draft mengikuti total invoice terbaru; invoice batal membatalkan pengirimannya', function () {
    $c = cust('KIRIM A', '081200000011'); $o1 = barang($c, 'K1', 1, 100000); $o2 = barang($c, 'K2', 1, 100000); $iid = (int)OrderRepo::find($o1)['invoice_id'];
    $sid = ShipmentRepo::ensureForInvoice($iid, 'jnt');
    OrderRepo::update($o2, ['qty' => 1]); Db::update('orders', ['status' => 'kosong'], 'id = :id', ['id' => $o2]); InvoiceRepo::recalc($iid);
    $sh = Db::first('SELECT goods_value, goods_name FROM shipments WHERE id = ?', [$sid]);
    if ((float)$sh['goods_value'] != 100000.0 || $sh['goods_name'] !== 'Barang Titipan (1 pcs)') return json_encode($sh);
    InvoiceRepo::cancel($iid, 'tes');
    return Db::val('SELECT status FROM shipments WHERE id = ?', [$sid]) === 'batal' ? true : 'pengiriman tidak batal';
});
uji('L9. Menetapkan invoice tanpa batch ikut memindahkan pembayaran & stok lebih', function () {
    $c = cust('TETAP A'); $o = barang($c, 'TT', 2, 10000); $iid = (int)OrderRepo::find($o)['invoice_id'];
    $pid = bayar($c, $iid, 5000);
    $trip = Db::insert('trips', ['name' => 'Trip Uji', 'created_at' => Util::now()]);
    Db::update('invoices', ['trip_id' => 0], 'id = :id', ['id' => $iid]); Db::update('orders', ['trip_id' => 0], 'id = :id', ['id' => $o]); Db::update('payments', ['trip_id' => 0], 'id = :id', ['id' => $pid]);
    $per = (int)InvoiceRepo::find($iid)['period_id'];
    TripRepo::tetapkan($per, $trip);
    return (int)Db::val('SELECT trip_id FROM payments WHERE id = ?', [$pid]) === $trip ? true : 'pembayaran tidak ikut pindah';
});
uji('L10. Penggantian PIN portal wajib PIN lama; hash memakai biaya 9', function () {
    $c = cust('PIN A', '081200000099'); $cu = CustomerRepo::find($c);
    PortalAkun::simpanPin($cu, '482915'); $cu = CustomerRepo::find($c);
    $ok = password_verify('482915', $cu['pin_hash']) && !password_needs_rehash($cu['pin_hash'], PASSWORD_BCRYPT, ['cost' => 9]) && (string)$cu['pin'] === '';
    $lemah = PortalAkun::cekPin($cu, '123456', '123456') !== null && PortalAkun::cekPin($cu, '121212', '121212') !== null && PortalAkun::cekPin($cu, '482915', '482915') === null;
    return $ok && $lemah ? true : json_encode([$ok, $lemah]);
});
uji('R1. Portal: rincian pembayaran masuk (disetujui) tampil, yang dibatalkan/menunggu tidak ikut hitungan', function () {
    $c = cust('RINCI A', '081200000077'); $o = barang($c, 'Tas', 2, 100000);
    $iid = (int)OrderRepo::find($o)['invoice_id'];
    PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 50000, 'kind' => 'dp', 'method' => 'Transfer BCA', 'paid_at' => Util::today(), 'sender_name' => 'RINCI PENGIRIM']);
    $p2 = PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 30000, 'kind' => 'sebagian', 'method' => 'QRIS', 'paid_at' => Util::today()]);
    $p3 = PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 999000, 'kind' => 'lainnya', 'method' => 'Salah', 'paid_at' => Util::today()]);
    PaymentRepo::void((int)$p3, 'salah input');
    $inv = InvoiceRepo::full($iid);
    $html = View::capture('portal/_rincian_bayar', ['inv' => $inv, 'terbuka' => true, 'buktiDaftar' => [
        ['status' => 'menunggu', 'amount' => 20000, 'invoice_id' => $iid, 'paid_date' => Util::today()],
        ['status' => 'ditolak', 'amount' => 11000, 'invoice_id' => $iid, 'paid_date' => Util::today(), 'reject_reason' => 'nominal tidak cocok'],
        ['status' => 'disetujui', 'amount' => 50000, 'invoice_id' => $iid, 'paid_date' => Util::today()]]]);
    // bukti terkirim digabung ke satu tabel: 2 pembayaran (centang) + 1 pending + 1 ditolak; yang "disetujui" sudah jadi pembayaran (tidak dobel)
    foreach (['Rincian pembayaran masuk (4)', 'Transfer BCA', 'RINCI PENGIRIM', 'Rp 50.000', 'Rp 80.000', 'Rp 20.000', 'Pending', 'Diterima', 'Ditolak', 'nominal tidak cocok'] as $x) if (strpos($html, $x) === false) return "tidak ada: $x";
    if (substr_count($html, 'Rp 50.000') !== 1) return 'bukti disetujui tampil dobel';
    if (strpos($html, 'Menunggu verifikasi') !== false || strpos($html, '>Total<') !== false) return 'kolom/teks lama masih ada';
    if (strpos($html, '999.000') !== false || strpos($html, 'Salah') !== false) return 'pembayaran batal ikut tampil';
    return (float)$inv['paid'] === 80000.0 && (float)$inv['balance'] === 120000.0 ? true : 'angka invoice ' . $inv['paid'] . '/' . $inv['balance'];
});
uji('T1. Buku trip terpisah: order baru tidak menempel ke invoice trip lain; angka customer per trip tidak bercampur', function () {
    $mal = Db::insert('trips', ['name' => 'MALAYSIA UJI', 'code' => 'MALU', 'active' => 1, 'created_at' => Util::now()]);
    $c = cust('BUKU A', '081200000066');
    $o1 = OrderRepo::add($c, ['item_name' => 'Kopi', 'qty' => 1, 'unit_price' => 10000, 'order_date' => Util::today(), 'trip_id' => $mal]);
    $jep = Db::insert('trips', ['name' => 'JEPANG UJI', 'code' => 'JPU', 'active' => 1, 'created_at' => Util::now()]);   // trip baru, Malaysia masih berjalan
    TripKerja::pilih($jep);
    $o2 = OrderRepo::add($c, ['item_name' => 'Matcha', 'qty' => 2, 'unit_price' => 20000, 'order_date' => Util::today()]);   // order baru ikut buku yang dipilih admin
    $a = OrderRepo::find($o1); $b = OrderRepo::find($o2);
    if ((int)$a['trip_id'] !== $mal || (int)$b['trip_id'] !== $jep) return 'trip order salah: ' . $a['trip_id'] . '/' . $b['trip_id'];
    if ((int)$a['invoice_id'] === (int)$b['invoice_id']) return 'dua trip memakai satu invoice';
    $sm = CustomerRepo::stats($c, $mal); $sj = CustomerRepo::stats($c, $jep);
    $invJep = InvoiceRepo::find((int)$b['invoice_id']);
    if ((float)$sm['total'] !== 10000.0 || (float)$sj['total'] !== 50000.0 || (float)$invJep['item_total'] !== 40000.0
        || (float)$invJep['prev_balance'] !== 10000.0 || $sm['orders'] !== 1 || $sj['orders'] !== 1) {
        return 'total, barang, dan tagihan bawaan tidak cocok ' . json_encode([$sm['total'], $sj['total'], $invJep['item_total'], $invJep['prev_balance']]);
    }
    // invoice ditentukan tanpa trip → trip ikut invoice
    $o3 = OrderRepo::add($c, ['item_name' => 'Teh', 'qty' => 1, 'unit_price' => 5000, 'order_date' => Util::today(), '_invoice_id' => (int)$a['invoice_id']]);
    if ((int)OrderRepo::find($o3)['trip_id'] !== $mal) return 'order lewat invoice tidak ikut trip invoice';
    // buku baru benar-benar kosong
    $kosong = Db::insert('trips', ['name' => 'KOSONG UJI', 'code' => 'KSG', 'active' => 1, 'created_at' => Util::now()]);
    $k = CustomerRepo::stats($c, $kosong);
    if ($k['orders'] !== 0 || $k['invoices'] !== 0 || (float)$k['total'] !== 0.0 || (float)$k['balance'] !== 0.0) return 'trip baru tidak nol';
    // pemeriksaan konsistensi menandai barang yang nyasar
    Db::update('orders', ['trip_id' => $jep], 'id = :id', ['id' => $o3]);
    foreach (Konsistensi::cek() as $r) if ($r['kode'] === 'order_trip_beda') return $r['n'] >= 1 ? true : 'tidak terdeteksi';
    return 'pemeriksaan tidak ada';
});
uji('T2. Packing dan Daftar Belanja tidak menampilkan barang dari trip invoice lain', function () {
    $jep = Db::insert('trips', ['name' => 'JEPANG FILTER UJI', 'code' => 'JPF', 'active' => 1, 'created_at' => Util::now()]);
    $viet = Db::insert('trips', ['name' => 'VIETNAM FILTER UJI', 'code' => 'VNF', 'active' => 1, 'created_at' => Util::now()]);
    TripRepo::flushCache();

    $cidJep = cust('PACKING CUSTOMER JEPANG');
    $orderJep = OrderRepo::add($cidJep, ['item_name' => 'PACKING BARANG NORMAL', 'qty' => 1, 'unit_price' => 1000, 'trip_id' => $jep]);
    $invoiceJep = (int)OrderRepo::find($orderJep)['invoice_id'];
    $orderSalahPacking = OrderRepo::add($cidJep, ['item_name' => 'PACKING_CROSS_TRIP_MARKER', 'qty' => 1, 'unit_price' => 1000,
        'trip_id' => $jep, '_invoice_id' => $invoiceJep]);
    Db::update('orders', ['trip_id' => $viet], 'id = :id', ['id' => $orderSalahPacking]);

    $cidViet = cust('BELANJA CUSTOMER VIETNAM');
    $orderSalahBelanja = OrderRepo::add($cidViet, ['item_name' => 'BELANJA_CROSS_TRIP_MARKER', 'qty' => 1, 'unit_price' => 1000, 'trip_id' => $viet]);
    Db::update('orders', ['trip_id' => $jep], 'id = :id', ['id' => $orderSalahBelanja]);

    try {
        OrderRepo::add($cidJep, ['item_name' => 'ORDER_TRIP_MISMATCH_REJECTED', 'qty' => 1, 'unit_price' => 1000,
            'trip_id' => $viet, '_invoice_id' => $invoiceJep]);
        return 'order dengan trip berbeda dari invoice berhasil disimpan';
    } catch (InvalidArgumentException $e) {}

    TripKerja::pilih($jep);
    $getLama = $_GET;
    try {
        $_GET = ['r' => 'packing', 'period_id' => 0];
        ob_start(); act_packing_index(); $html = ob_get_clean();
        if (str_contains($html, 'title="PACKING_CROSS_TRIP_MARKER"')) return 'barang trip Vietnam muncul di Packing Jepang';

        $_GET = ['r' => 'packing/belanja', 'period_id' => 0, 'tampil' => 'semua'];
        ob_start(); act_packing_belanja(); $html = ob_get_clean();
        if (str_contains($html, '<b>BELANJA_CROSS_TRIP_MARKER</b>')) return 'barang invoice Vietnam muncul di Daftar Belanja Jepang';
    } finally { $_GET = $getLama; }
    return true;
});
uji('T3. Packing menyembunyikan invoice kosong yang tertinggal dari trip lain', function () {
    $jep = Db::insert('trips', ['name' => 'JEPANG INVOICE KOSONG UJI', 'code' => 'JIKU', 'active' => 1, 'created_at' => Util::now()]);
    $viet = Db::insert('trips', ['name' => 'VIETNAM INVOICE AKTIF UJI', 'code' => 'VIAU', 'active' => 1, 'created_at' => Util::now()]);
    TripRepo::flushCache();

    $cid = cust('CUSTOMER GHOST INVOICE TEST');
    OrderRepo::add($cid, ['item_name' => 'BARANG VIETNAM AKTIF', 'qty' => 1, 'unit_price' => 1000, 'trip_id' => $viet]);
    $orderJep = OrderRepo::add($cid, ['item_name' => 'BARANG JEPANG DIHAPUS', 'qty' => 1, 'unit_price' => 1000, 'trip_id' => $jep]);
    $invoiceJep = (int)OrderRepo::find($orderJep)['invoice_id'];
    OrderRepo::softDelete($orderJep, 'menguji invoice kosong');

    TripKerja::pilih($jep);
    $getLama = $_GET;
    try {
        $_GET = ['r' => 'packing', 'period_id' => 0];
        ob_start(); act_packing_index(); $html = ob_get_clean();
        return str_contains($html, 'data-kartu-invoice="' . $invoiceJep . '"')
            ? 'invoice kosong masih muncul di Packing'
            : true;
    } finally { $_GET = $getLama; }
});
uji('K1. Pilihan portal menampilkan Shopee langsung dan kurir lain dalam dropdown', function () {
    $trip = Db::insert('trips', ['name' => 'TRIP PILIHAN KURIR UJI', 'code' => 'TPKU', 'active' => 1, 'created_at' => Util::now()]);
    TripRepo::flushCache();
    $cid = cust('CUSTOMER PILIHAN KURIR UJI');
    $order = OrderRepo::add($cid, ['item_name' => 'BARANG UJI KURIR', 'qty' => 1, 'unit_price' => 1000, 'trip_id' => $trip]);
    $invoice = InvoiceRepo::full((int)OrderRepo::find($order)['invoice_id']);
    $html = View::capture('portal/_kurir', ['inv' => $invoice]);
    $shopee = strpos($html, 'name="metode" value="co_resi"');
    $lain = strpos($html, '<summary><span>Pengiriman lain');
    $jnt = strpos($html, 'value="jnt"');
    if (!(substr_count($html, 'class="kurir-kategori"') === 1
    && $shopee !== false && $lain !== false && $jnt !== false
    && !str_contains($html, 'value="shopee_jne"')
    && $shopee < $lain && $lain < $jnt)) return 'kategori atau urutan opsi kurir tidak sesuai';
    PilihKirim::pilih($invoice['customer'], $trip, 'co_resi');
    $co = Db::first('SELECT expedition FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL', [(int)$invoice['id']]);
    return KirimRepo::punya((string)InvoiceRepo::find((int)$invoice['id'])['ship_method'], 'co_resi')
    && PilihKirim::pref($cid, $trip) === 'co_resi'
    && $co && trim((string)$co['expedition']) === ''
    ? true : 'Shopee umum tidak tersimpan tanpa ekspedisi tersembunyi';
});
uji('M1. M-POINT: poin otomatis saat tagihan 0 (invoice belum ditutup); tagihan muncul lagi → poin tetap tapi terkunci; lunas lagi → bisa ditukar', function () {
    $c = cust('MPOINT A', '081200000077');
    $o1 = barang($c, 'Kopi', 10, 10000);                       // 100.000 → 100 poin
    $iid = (int)OrderRepo::find($o1)['invoice_id'];
    if (Poin::saldo($c) !== 0) return 'poin sebelum bayar harus 0';
    PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 100000, 'kind' => 'pelunasan', 'method' => 'BCA', 'paid_at' => Util::today()]);
    $inv = InvoiceRepo::find($iid);
    if (!empty($inv['finalized_at'])) return 'uji ini butuh invoice yang belum ditutup';
    if (Poin::saldo($c) !== 100) return 'poin otomatis salah: ' . Poin::saldo($c);
    if (Poin::terkunci($c) !== 0 || Poin::saldoBisaDitukar($c) !== 100) return 'seharusnya tidak terkunci';
    // tagihan muncul lagi
    $o2 = barang($c, 'Teh', 5, 10000);                         // +50.000, belum dibayar
    if (Poin::saldo($c) !== 100) return 'poin berkurang saat ada tagihan lagi: ' . Poin::saldo($c);
    if (Poin::terkunci($c) !== 100 || Poin::saldoBisaDitukar($c) !== 0) return 'poin tidak terkunci: ' . Poin::terkunci($c);
    try { Poin::pakai($c, 10, 'tukar', 0, 'uji'); return 'poin terkunci ternyata bisa ditukar'; } catch (RuntimeException $e) {}
    if (Poin::saldo($c) !== 100) return 'saldo berubah setelah tukar gagal';
    $u = Poin::untukPortal($c); if ($u['terkunci'] !== 100 || $u['bisa_tukar'] !== 0 || $u['saldo'] !== 100) return 'ringkasan portal salah ' . json_encode([$u['saldo'], $u['terkunci'], $u['bisa_tukar']]);
    // lunas lagi
    PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 50000, 'kind' => 'pelunasan', 'method' => 'BCA', 'paid_at' => Util::today()]);
    if (Poin::saldo($c) !== 150) return 'poin tambahan tidak masuk: ' . Poin::saldo($c);
    if (Poin::terkunci($c) !== 0) return 'masih terkunci setelah lunas';
    Poin::pakai($c, 20, 'tukar', 0, 'uji');
    return Poin::saldo($c) === 130 ? true : 'saldo setelah tukar ' . Poin::saldo($c);
});
uji('M2. M-POINT: bayar dibatalkan → poin tetap (terkunci); invoice dibatalkan → poin ditarik', function () {
    $c = cust('MPOINT B', '081200000078');
    $o = barang($c, 'Roti', 4, 25000);                         // 100.000
    $iid = (int)OrderRepo::find($o)['invoice_id'];
    $pid = PaymentRepo::record(['customer_id' => $c, 'invoice_id' => $iid, 'amount' => 100000, 'kind' => 'pelunasan', 'method' => 'BCA', 'paid_at' => Util::today()]);
    if (Poin::saldo($c) !== 100) return 'poin awal ' . Poin::saldo($c);
    PaymentRepo::void($pid, 'uji batal');
    if (Poin::saldo($c) !== 100 || Poin::terkunci($c) !== 100) return 'bayar batal: saldo/terkunci ' . Poin::saldo($c) . '/' . Poin::terkunci($c);
    InvoiceRepo::cancel($iid, 'uji');
    return Poin::saldo($c) === 0 && Poin::terkunci($c) === 0 ? true : 'invoice batal: saldo ' . Poin::saldo($c);
});
echo "\n=== HASIL: $LULUS lulus, $GAGAL gagal ===\n";
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
exit($GAGAL ? 1 : 0);
