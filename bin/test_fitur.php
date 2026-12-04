<?php
/**
 * bin/test_fitur.php — uji fitur v1.1 (request customer, packing, report kirim, Shopee tabel,
 * saldo refund, PIN portal). Memakai database SQLite terpisah.
 */
$dbFile = dirname(__DIR__) . '/storage/test_fitur.sqlite';
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
putenv('JASTIP_SQLITE=' . $dbFile);
require __DIR__ . '/../app/boot.php';
require_once APP_PATH . '/modules/portal.php';

Auth::createUser('tester', 'tester12345', 'Tester', 'owner', array_keys(Auth::PERMISSIONS));
$_SESSION['uid'] = (int)Db::val("SELECT id FROM users WHERE username='tester'", [], 0);
$LULUS = 0; $GAGAL = 0;
function uji(string $judul, callable $fn): void
{
    global $LULUS, $GAGAL;
    try { $r = $fn(); } catch (Throwable $e) { $r = 'EXCEPTION: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(); }
    if ($r === true) { $LULUS++; echo "  ✔ $judul\n"; } else { $GAGAL++; echo "  ✘ $judul\n      → $r\n"; }
}
echo "\n=== UJI FITUR v1.1 ===\n";

uji('F1. Request dari portal tersimpan & mengenali customer lama', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'RINA REQ', 'wa' => '081277778888']);
    $id = RequestRepo::buat(['nama' => 'rina req', 'item_name' => 'Uniqlo Airism', 'source' => 'portal']);
    $r = RequestRepo::find($id);
    return ((int)$r['customer_id'] === $cid && $r['wa'] === '6281277778888' && $r['status'] === 'baru') ? true : json_encode($r);
});

uji('F1b. Request → Ada (customer lama) masuk ke invoice aktif dengan harga, qty, catatan', function () {
    $id = RequestRepo::buat(['nama' => 'RINA REQ', 'item_name' => 'Muji Pen', 'source' => 'admin']);
    RequestRepo::tandaiFollowup($id);
    $h = RequestRepo::jadikanOrder($id, ['mode' => 'lama', 'nama_lama' => 'RINA REQ', 'harga' => '25k', 'qty' => 2, 'catatan' => 'hitam']);
    $o = OrderRepo::find($h['order_id']);
    $inv = InvoiceRepo::find($h['invoice_id']);
    $r = RequestRepo::find($id);
    return ($r['status'] === 'ada' && (int)$o['qty'] === 2 && (int)$o['unit_price'] === 25000 && $o['notes'] === 'hitam' && (int)$inv['total'] >= 50000)
        ? true : json_encode([$r['status'], $o, $inv['total']]);
});

uji('F1c. Request → Ada (customer baru) membuat customer baru', function () {
    $id = RequestRepo::buat(['nama' => 'PEMBELI BARU REQ', 'wa' => '081299991111', 'item_name' => 'Daiso Cup', 'source' => 'admin']);
    $h = RequestRepo::jadikanOrder($id, ['mode' => 'baru', 'nama_baru' => 'PEMBELI BARU REQ', 'harga' => 15000, 'qty' => 1]);
    $c = CustomerRepo::find($h['customer_id']);
    return ($h['baru'] && $c['invoice_name'] === 'PEMBELI BARU REQ' && $c['wa'] === '6281299991111') ? true : json_encode($c);
});

uji('F1d. Request tidak bisa masuk invoice dua kali, dan "tidak ada" bisa dibuka lagi', function () {
    $id = RequestRepo::buat(['nama' => 'RINA REQ', 'item_name' => 'Ganda', 'source' => 'admin']);
    RequestRepo::jadikanOrder($id, ['mode' => 'lama', 'nama_lama' => 'RINA REQ', 'harga' => 1000]);
    try { RequestRepo::jadikanOrder($id, ['mode' => 'lama', 'nama_lama' => 'RINA REQ', 'harga' => 1000]); return 'masuk dua kali'; } catch (Throwable $e) {}
    $id2 = RequestRepo::buat(['nama' => 'X', 'item_name' => 'Y', 'source' => 'admin']);
    RequestRepo::tidakAda($id2); RequestRepo::bukaLagi($id2);
    return RequestRepo::find($id2)['status'] === 'baru' ? true : 'status ' . RequestRepo::find($id2)['status'];
});

uji('F1f. Request Ada pada invoice final membuat revisi tercatat di trip yang sama', function () {
    $trip = Db::insert('trips', ['name' => 'JEPANG SEPT', 'code' => 'JPN', 'active' => 1, 'created_at' => Util::now()]);
    $cid = CustomerRepo::create(['invoice_name' => 'TRIP CUST']);
    $o = OrderRepo::add($cid, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 1000, 'trip_id' => $trip, 'order_date' => '2026-02-01']);
    $invAwal = (int)OrderRepo::find($o)['invoice_id'];
    $id = RequestRepo::buat(['nama' => 'TRIP CUST', 'item_name' => 'Tambahan', 'source' => 'admin']);
    $h = RequestRepo::jadikanOrder($id, ['mode' => 'lama', 'nama_lama' => 'TRIP CUST', 'harga' => 5000]);
    if ($h['invoice_id'] !== $invAwal) return 'masuk invoice lain: ' . $h['invoice_id'] . ' vs ' . $invAwal;
    InvoiceRepo::finalize($invAwal, true);
    $id2 = RequestRepo::buat(['nama' => 'TRIP CUST', 'item_name' => 'Setelah final', 'source' => 'admin']);
    $h2 = RequestRepo::jadikanOrder($id2, ['mode' => 'lama', 'nama_lama' => 'TRIP CUST', 'harga' => 5000]);
    $i2 = InvoiceRepo::find($h2['invoice_id']);
    return ($h2['invoice_id'] === $invAwal && (int)$i2['trip_id'] === $trip && (int)$i2['version'] === 2)
        ? true : json_encode($i2);
});

uji('F1e. Portal dibatasi per jam sesuai batas konfigurasi (anti spam)', function () {
    $_SERVER['REMOTE_ADDR'] = '10.9.9.9';
    for ($i = 0; $i < RequestRepo::BATAS_PER_JAM; $i++) RequestRepo::buat(['nama' => 'SPAM', 'item_name' => 'B' . $i, 'source' => 'portal']);
    try { RequestRepo::buat(['nama' => 'SPAM', 'item_name' => 'B berikutnya', 'source' => 'portal']); return 'tidak dibatasi'; }
    catch (RuntimeException $e) { unset($_SERVER['REMOTE_ADDR']); return true; }
});

uji('F2. Tandai disiapkan per barang & semua sekaligus tidak mengubah tagihan / versi', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'SIAP PACK', 'wa' => '081200000001']);
    $a = OrderRepo::add($cid, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 1000]);
    $b = OrderRepo::add($cid, ['item_name' => 'B', 'qty' => 1, 'unit_price' => 2000]);
    $inv = (int)OrderRepo::find($a)['invoice_id'];
    InvoiceRepo::finalize($inv, true);
    $v0 = InvoiceRepo::find($inv);
    OrderRepo::setDisiapkan([$a], true);
    OrderRepo::setDisiapkan([$a, $b], true);
    $n = (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND prepared_at IS NOT NULL', [$inv]);
    OrderRepo::setDisiapkan([$b], false);
    $n2 = (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND prepared_at IS NOT NULL', [$inv]);
    $v1 = InvoiceRepo::find($inv);
    return ($n === 2 && $n2 === 1 && $v1['version'] === $v0['version'] && (int)$v1['total'] === 3000) ? true : "n=$n n2=$n2 v{$v0['version']}->{$v1['version']}";
});

uji('F6. Cara kirim: CO Resi / J&T ikut menyiapkan data Pengiriman, "lainnya" wajib diisi', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'KIRIM SATU', 'wa' => '081200000002']);
    $o = OrderRepo::add($cid, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 1000]);
    $inv = (int)OrderRepo::find($o)['invoice_id'];
    KirimRepo::setMetode($inv, 'jnt');
    $s = ShipmentRepo::forInvoice($inv);
    try { KirimRepo::setMetode($inv, 'lainnya', ''); return 'lainnya kosong diterima'; } catch (InvalidArgumentException $e) {}
    $i = KirimRepo::setMetode($inv, 'lainnya', 'Ambil sendiri');
    return ($s && $s['method'] === 'jnt' && KirimRepo::punya($i['ship_method'], 'jnt') && KirimRepo::label($i['ship_method'], $i['ship_note']) === 'J&T + Ambil sendiri')
        ? true : json_encode($i);
});

uji('F4. Report kirim: tandai sudah / belum dikirim (satu & banyak)', function () {
    $ids = array_map('intval', array_column(Db::all("SELECT id FROM invoices WHERE status <> 'batal' LIMIT 3"), 'id'));
    $n = KirimRepo::setDikirim($ids, true);
    $lagi = KirimRepo::setDikirim($ids, true);   // tidak dihitung dua kali
    $sudah = (int)Db::val('SELECT COUNT(*) FROM invoices WHERE shipped_at IS NOT NULL');
    KirimRepo::setDikirim([$ids[0]], false);
    $sudah2 = (int)Db::val('SELECT COUNT(*) FROM invoices WHERE shipped_at IS NOT NULL');
    return ($n === count($ids) && $lagi === 0 && $sudah === count($ids) && $sudah2 === count($ids) - 1) ? true : "$n/$lagi/$sudah/$sudah2";
});

uji('F3. Shopee tabel: saldo pilihan jadi pembayaran, tanpa saldo = ongkir, jumlah lain terbaca', function () {
    $c1 = CustomerRepo::create(['invoice_name' => 'SHP SATU']); OrderRepo::add($c1, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 200000]);
    $c2 = CustomerRepo::create(['invoice_name' => 'SHP DUA']);  OrderRepo::add($c2, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 50000]);
    $c3 = CustomerRepo::create(['invoice_name' => 'SHP TIGA']); OrderRepo::add($c3, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 90000]);
    $b = ShopeeRepo::bacaTabel([
        ['nama' => 'shp satu', 'ekspedisi' => 'SPX Express', 'saldo' => '60000'],
        ['nama' => 'SHP DUA', 'ekspedisi' => 'J&T Express', 'saldo' => '0', 'resi' => 'spxid123'],
        ['nama' => 'SHP TIGA', 'saldo' => 'lain', 'saldo_lain' => '45.500'],
        ['nama' => '', 'saldo' => '0'],
    ]);
    if ($b['errors']) return implode('; ', $b['errors']);
    $s = ShopeeRepo::commitBulk($b['rows'], ['batch' => 'TBL1']);
    $i1 = Db::first('SELECT paid FROM invoices WHERE customer_id = ?', [$c1]);
    $i2 = Db::first('SELECT paid FROM invoices WHERE customer_id = ?', [$c2]);
    $i3 = Db::first('SELECT paid FROM invoices WHERE customer_id = ?', [$c3]);
    $eks = Db::val("SELECT expedition FROM shopee_checkouts WHERE customer_id = ?", [$c1]);
    return ($s['simpan'] === 3 && (int)$i1['paid'] === 60000 && (int)$i2['paid'] === 0 && (int)$i3['paid'] === 45500 && $eks === 'SPX Express')
        ? true : json_encode([$s, $i1, $i2, $i3, $eks]);
});

uji('F3b. Shopee tabel menolak nama yang belum terdaftar (tidak ada yang tersimpan setengah)', function () {
    $b = ShopeeRepo::bacaTabel([['nama' => 'SHP SATU', 'saldo' => '10000'], ['nama' => 'ORANG ASING', 'saldo' => '10000']]);
    return ($b['errors'] && str_contains($b['errors'][0], 'ORANG ASING')) ? true : json_encode($b);
});

uji('F5. Barang tidak ada → kelebihan bayar → jadi saldo trip → otomatis memotong invoice berikutnya', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'SALDO TRIP', 'wa' => '081200000003']);
    $o1 = OrderRepo::add($cid, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 100000, 'order_date' => '2026-03-02']);
    $o2 = OrderRepo::add($cid, ['item_name' => 'B', 'qty' => 1, 'unit_price' => 50000, 'order_date' => '2026-03-02']);
    $inv1 = (int)OrderRepo::find($o1)['invoice_id'];
    PaymentRepo::record(['customer_id' => $cid, 'invoice_id' => $inv1, 'amount' => 150000, 'kind' => 'pelunasan', 'paid_at' => '2026-03-02']);
    OrderRepo::setCheckStatus($o2, 'kosong', null, true);           // barang B tidak ada → lebih 50rb
    $lebih = PaymentRepo::overpayAmount($inv1);
    PaymentRepo::jadikanSaldoTrip($inv1);
    $saldo = PaymentRepo::saldoTrip($cid);
    $o3 = OrderRepo::add($cid, ['item_name' => 'C', 'qty' => 1, 'unit_price' => 80000, 'order_date' => '2026-03-20']);
    $inv2 = InvoiceRepo::find((int)OrderRepo::find($o3)['invoice_id']);
    $saldoSesudah = PaymentRepo::saldoTrip($cid);
    $i1 = InvoiceRepo::find($inv1);
    return ((int)$lebih === 50000 && (int)$saldo === 50000 && (int)$inv2['paid'] === 50000 && (int)$inv2['balance'] === 30000
            && (int)$saldoSesudah === 0 && (int)$i1['paid'] === (int)$i1['total'])
        ? true : json_encode(compact('lebih', 'saldo', 'saldoSesudah') + ['inv2' => [$inv2['paid'], $inv2['balance']], 'inv1' => [$i1['paid'], $i1['total']]]);
});

uji('F5b. Saldo trip tidak melebihi tagihan; sisanya tetap aktif untuk invoice berikutnya lagi', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'SALDO BESAR', 'wa' => '081200000004']);
    $o1 = OrderRepo::add($cid, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 10000, 'order_date' => '2026-04-01']);
    $inv1 = (int)OrderRepo::find($o1)['invoice_id'];
    PaymentRepo::record(['customer_id' => $cid, 'invoice_id' => $inv1, 'amount' => 110000, 'kind' => 'dp', 'paid_at' => '2026-04-01']);
    PaymentRepo::jadikanSaldoTrip($inv1);
    $o2 = OrderRepo::add($cid, ['item_name' => 'B', 'qty' => 1, 'unit_price' => 30000, 'order_date' => '2026-04-20']);
    $inv2 = InvoiceRepo::find((int)OrderRepo::find($o2)['invoice_id']);
    return ((int)$inv2['balance'] === 0 && (int)$inv2['paid'] === 30000 && (int)PaymentRepo::saldoTrip($cid) === 70000)
        ? true : json_encode([$inv2['paid'], $inv2['balance'], PaymentRepo::saldoTrip($cid)]);
});

uji('F5c. Refund transfer mencatat kelebihan selesai & saldo aktif bisa direfund', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'REFUND TF', 'wa' => '081200000005']);
    $o1 = OrderRepo::add($cid, ['item_name' => 'A', 'qty' => 1, 'unit_price' => 10000]);
    $inv1 = (int)OrderRepo::find($o1)['invoice_id'];
    PaymentRepo::record(['customer_id' => $cid, 'invoice_id' => $inv1, 'amount' => 25000, 'kind' => 'dp']);
    PaymentRepo::resolveOverpay($inv1, 'refund');
    $i = InvoiceRepo::find($inv1);
    $cid2 = (int)Db::val("SELECT customer_id FROM store_credits WHERE kind='saldo_trip' AND status='aktif' LIMIT 1");
    $cr = (int)Db::val("SELECT id FROM store_credits WHERE kind='saldo_trip' AND status='aktif' LIMIT 1");
    $n = PaymentRepo::refundSaldo($cr);
    return ((int)$i['paid'] === 10000 && (int)$i['balance'] === 0 && $n > 0 && PaymentRepo::saldoTrip($cid2) == 0) ? true : json_encode([$i['paid'], $i['balance'], $n]);
});

uji('F5d. Pemasukan dashboard tidak menghitung saldo trip sebagai uang masuk baru', function () {
    $s = Stats::overview(['customer_id' => (int)Db::val("SELECT id FROM customers WHERE invoice_name='SALDO TRIP'")]);
    return (int)$s['total_pemasukan'] === 150000 ? true : 'pemasukan ' . $s['total_pemasukan'];
});

uji('F8. PIN: customer buat PIN sendiri → kode bawaan tidak berlaku lagi → reset admin → kode bawaan berlaku', function () {
    $cid = CustomerRepo::create(['invoice_name' => 'PIN CUST', 'wa' => '081234560987']);
    $c = CustomerRepo::find($cid);
    if (!portal_cek_kode($c, '0987')) return 'kode bawaan (4 digit WA) ditolak';
    Db::update('customers', ['pin_hash' => password_hash('482913', PASSWORD_DEFAULT), 'pin_set_at' => Util::now()], 'id = :id', ['id' => $cid]);
    $c = CustomerRepo::find($cid);
    if (portal_cek_kode($c, '0987')) return 'kode bawaan masih diterima setelah PIN dibuat';
    if (!portal_cek_kode($c, '482913')) return 'PIN baru ditolak';
    if (portal_cek_kode($c, '482914')) return 'PIN salah diterima';
    Db::update('customers', ['pin_hash' => null, 'pin_set_at' => null], 'id = :id', ['id' => $cid]);
    return portal_cek_kode(CustomerRepo::find($cid), '0987') ? true : 'setelah reset kode bawaan ditolak';
});

echo "\nHASIL: $LULUS lulus, $GAGAL gagal\n";
exit($GAGAL ? 1 : 0);
