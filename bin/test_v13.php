<?php
/**
 * bin/test_v13.php — uji v1.3: CMS Konten Website, portal Journey, perbaikan hitungan & keamanan hasil audit.
 * Memakai database SQLite terpisah.
 */
$dbFile = dirname(__DIR__) . '/storage/test_v13.sqlite';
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
    if ($r === true) { $LULUS++; echo "  ✔ $judul\n"; } else { $GAGAL++; echo "  ✘ $judul\n      → $r\n"; }
}
function invBaru(string $nama, int $harga = 100000): int
{
    $cid = CustomerRepo::create(['invoice_name' => $nama, 'wa' => '0812' . random_int(10000000, 99999999)]);
    $o = OrderRepo::add($cid, ['item_name' => 'Barang ' . $nama, 'qty' => 1, 'unit_price' => $harga]);
    return (int)OrderRepo::find($o)['invoice_id'];
}
function inv(int $id): array { return InvoiceRepo::find($id); }
function bayar(int $inv, float $n): int
{
    return PaymentRepo::record(['customer_id' => inv($inv)['customer_id'], 'invoice_id' => $inv, 'amount' => $n, 'kind' => 'sebagian', 'method' => 'BCA']);
}

echo "\n=== UJI v1.3 — HITUNGAN & PEMBATALAN ===\n";

uji('H1. Batal pemakaian store credit → saldo customer kembali utuh', function () {
    $a = invBaru('KREDIT A', 100000); bayar($a, 150000);
    PaymentRepo::resolveOverpay($a, 'credit');                       // saldo 50rb
    $cid = (int)inv($a)['customer_id'];
    $o = OrderRepo::add($cid, ['item_name' => 'Trip berikut', 'qty' => 1, 'unit_price' => 80000, 'order_date' => Util::addDays(Util::today(), 20)]);
    $b = (int)OrderRepo::find($o)['invoice_id'];
    if ($b === $a) return 'invoice sama';
    PaymentRepo::useCredit($cid, $b, 50000);
    $s1 = PaymentRepo::creditBalance($cid);
    $pid = (int)Db::val("SELECT id FROM payments WHERE invoice_id = ? AND method = 'store credit' AND voided_at IS NULL", [$b], 0);
    PaymentRepo::void($pid, 'uji');
    $s2 = PaymentRepo::creditBalance($cid);
    return ($s1 == 0 && $s2 == 50000 && (float)inv($b)['balance'] == 80000) ? true : json_encode([$s1, $s2, inv($b)['balance']]);
});

uji('H2. Batalkan penyesuaian lebih bayar yang saldonya sudah dipakai → DITOLAK (tidak menciptakan uang)', function () {
    $a = invBaru('LEBIH B', 100000); bayar($a, 150000);
    PaymentRepo::resolveOverpay($a, 'credit');
    $cid = (int)inv($a)['customer_id'];
    $b = (int)OrderRepo::find(OrderRepo::add($cid, ['item_name' => 'Next', 'qty' => 1, 'unit_price' => 80000, 'order_date' => Util::addDays(Util::today(), 20)]))['invoice_id'];
    PaymentRepo::useCredit($cid, $b, 50000);
    $adj = (int)Db::val("SELECT id FROM payments WHERE invoice_id = ? AND method = 'penyesuaian'", [$a], 0);
    try { PaymentRepo::void($adj, 'uji'); return 'tidak ditolak'; } catch (RuntimeException $e) {}
    return (PaymentRepo::creditBalance($cid) == 0 && Db::val('SELECT voided_at FROM payments WHERE id = ?', [$adj]) === null) ? true : 'saldo berubah';
});

uji('H3. Batalkan penyesuaian yang saldonya BELUM dipakai → saldo ikut batal, tidak bisa dialihkan dua kali', function () {
    $a = invBaru('LEBIH C', 100000); bayar($a, 150000);
    PaymentRepo::resolveOverpay($a, 'credit');
    $cid = (int)inv($a)['customer_id'];
    $adj = (int)Db::val("SELECT id FROM payments WHERE invoice_id = ? AND method = 'penyesuaian'", [$a], 0);
    PaymentRepo::void($adj, 'uji');
    $s1 = PaymentRepo::creditBalance($cid);
    PaymentRepo::resolveOverpay($a, 'credit');
    $s2 = PaymentRepo::creditBalance($cid);
    return ($s1 == 0 && $s2 == 50000) ? true : json_encode([$s1, $s2]);
});

uji('H4. Batalkan pembayaran asli setelah lebih bayar dialihkan → pengalihan ikut batal, sisa tagihan benar', function () {
    $a = invBaru('LEBIH D', 100000); $p1 = bayar($a, 150000);
    PaymentRepo::resolveOverpay($a, 'credit');
    $cid = (int)inv($a)['customer_id'];
    PaymentRepo::void($p1, 'salah catat');
    return (PaymentRepo::creditBalance($cid) == 0 && (float)inv($a)['balance'] == 100000) ? true : json_encode([PaymentRepo::creditBalance($cid), inv($a)['balance']]);
});

uji('H5. Pembayaran CO Shopee tidak bisa dibatalkan dari menu Pembayaran (harus dari CO Shopee)', function () {
    $a = invBaru('CO VOID', 200000);
    KirimRepo::atur($a, 'co_resi', true);
    $co = ShopeeRepo::untukInvoice($a)[0];
    ShopeeRepo::ubah((int)$co['id'], ['saldo' => '60000']);
    $pid = (int)ShopeeRepo::find((int)$co['id'])['payment_id'];
    try { PaymentRepo::void($pid, 'x'); return 'tidak ditolak'; } catch (RuntimeException $e) {}
    ShopeeRepo::batal((int)$co['id'], 'uji');
    return (float)inv($a)['balance'] == 200000 ? true : 'saldo ' . inv($a)['balance'];
});

uji('H6. Pulihkan invoice terhapus → barang yang dihapus SEBELUMNYA tidak ikut kembali', function () {
    $a = invBaru('PULIH', 100000);
    $cid = (int)inv($a)['customer_id'];
    $dobel = OrderRepo::add($cid, ['item_name' => 'DOBEL', 'qty' => 1, 'unit_price' => 70000]);
    OrderRepo::softDelete($dobel, 'salah input');
    sleep(1);
    InvoiceRepo::softDelete($a, 'uji');
    InvoiceRepo::restore($a);
    return (float)inv($a)['total'] == 100000 ? true : 'total ' . inv($a)['total'];
});

uji('H7. Invoice batal dipakai ulang → biaya tambahan/diskon/tagihan lama tidak terbawa', function () {
    $a = invBaru('PAKAI ULANG', 50000);
    InvoiceRepo::setExtras($a, ['extra_fee' => 25000, 'discount' => 10000, 'prev_balance' => 40000]);
    $cid = (int)inv($a)['customer_id'];
    InvoiceRepo::cancel($a, 'uji');
    $o = OrderRepo::add($cid, ['item_name' => 'Baru', 'qty' => 1, 'unit_price' => 50000]);
    $b = (int)OrderRepo::find($o)['invoice_id'];
    return (float)inv($b)['total'] == 50000 ? true : 'total ' . inv($b)['total'] . ' (inv ' . $a . '→' . $b . ')';
});

uji('H8. Statistik customer: total, dibayar, sisa dari kumpulan invoice yang sama', function () {
    $a = invBaru('STAT', 100000); bayar($a, 50000);
    $s = CustomerRepo::stats((int)inv($a)['customer_id']);
    return ($s['total'] == 100000 && $s['paid'] == 50000 && $s['balance'] == 50000) ? true : json_encode($s);
});

uji('H9. Laporan: refund mengurangi pemasukan; pemakaian saldo tidak dihitung sebagai uang masuk', function () {
    $from = Util::today(); $to = Util::today();
    $s0 = Stats::overview(['from' => $from, 'to' => $to]);
    $a = invBaru('REFUND', 100000); bayar($a, 150000);
    PaymentRepo::resolveOverpay($a, 'refund');
    $s1 = Stats::overview(['from' => $from, 'to' => $to]);
    $masuk = $s1['total_pemasukan'] - $s0['total_pemasukan'];
    return ($masuk == 100000 && $s1['total_pembayaran'] == $s1['total_pemasukan']) ? true : json_encode([$masuk, $s1['total_pembayaran'], $s1['total_pemasukan']]);
});

uji('H10. Invoice di periode yang bersinggungan dengan rentang laporan ikut terhitung', function () {
    $a = invBaru('PERIODE', 100000);
    $p = Periods::find((int)inv($a)['period_id']);
    $s = Stats::overview(['from' => $p['start_date'], 'to' => $p['start_date']]);
    return $s['nilai_invoice'] >= 100000 ? true : 'nilai ' . $s['nilai_invoice'];
});

echo "\n=== UJI v1.3 — ORDER CEPAT & DATA MASSAL ===\n";

uji('B1. Format harga: Rp1.250.000, "2,5 jt", "15 rb", sel kosong tidak menggeser kolom', function () {
    $r = OrderRepo::parseBulk("BUDI\tSepatu\tRp1.250.000\t1\nANI\tTas\t15000\t\tShopee\nCICI - Bedak 2,5 jt x2\nDODO - Kaos 15 rb");
    $ok = $r[0]['harga'] == 1250000 && $r[1]['harga'] == 15000 && $r[1]['sumber'] === 'Shopee' && $r[1]['qty'] == 1
        && $r[2]['harga'] == 2500000 && $r[2]['qty'] == 2 && $r[3]['harga'] == 15000;
    return $ok ? true : json_encode($r);
});

uji('B2. Nama non-latin (大阪) tidak jadi kosong → tempel 3x tetap satu customer', function () {
    $rows = OrderRepo::parseBulk("大阪 - Kaos 50000\n大阪 - Topi 20000\n大阪 - Tas 30000");
    $p = OrderRepo::previewBulk($rows);
    return (Util::nameKey('大阪') !== '' && str_contains($p[1]['aksi'], 'baris #1') && str_contains($p[2]['aksi'], 'baris #1')) ? true : json_encode(array_column($p, 'aksi'));
});

uji('B3. Preview 3.000 baris (500 nama) selesai cepat', function () {
    $t = '';
    for ($i = 0; $i < 3000; $i++) $t .= 'PELANGGAN ' . ($i % 500) . " - Barang $i " . (10000 + $i) . "\n";
    $mulai = microtime(true);
    $p = OrderRepo::previewBulk(OrderRepo::parseBulk($t));
    $dt = microtime(true) - $mulai;
    return (count($p) === 3000 && $dt < 10) ? true : 'waktu ' . round($dt, 1) . 's, baris ' . count($p);
});

uji('B4. Tempel ulang barang yang sama → peringatan kemungkinan dobel', function () {
    $a = invBaru('DOBEL CEK', 140000);
    $p = OrderRepo::previewBulk(OrderRepo::parseBulk('DOBEL CEK - Barang DOBEL CEK 140000'));
    return str_contains(implode(' ', $p[0]['warnings']), 'DOBEL') ? true : json_encode($p[0]['warnings']);
});

echo "\n=== UJI v1.3 — KONTEN WEBSITE (CMS) ===\n";

uji('K1. Isian "kosongkan untuk menyembunyikan" benar-benar bisa dikosongkan', function () {
    $d1 = Konten::t('web_trip_next');
    Konten::simpanKelompok('trip', ['web_trip_next' => '']);
    return ($d1 !== '' && Konten::t('web_trip_next') === '' && Konten::t('web_trip_judul') !== '') ? true : json_encode([$d1, Konten::t('web_trip_next')]);
});

uji('K2. Simpan kelompok gagal validasi → TIDAK ada yang tersimpan sebagian', function () {
    $wa0 = Settings::get('wa_admin');
    try { Konten::simpanKelompok('kanal', ['wa_admin' => '081298765432', 'link_instagram' => 'javascript:alert(1)']); } catch (Throwable $e) {}
    return Settings::get('wa_admin') === $wa0 ? true : 'wa_admin berubah';
});

uji('K3. Tautan footer berbahaya (javascript:, //situs-lain) jadi #', function () {
    Konten::simpanKelompok('footer', ['web_footer_links' => "A | javascript:alert(1)\nB | //evil.com\nC | #cek\nD | https://ok.id/x"]);
    $l = array_column(Konten::footerLinks(), 1);
    return $l === ['#', '#', '#cek', 'https://ok.id/x'] ? true : json_encode($l);
});

uji('K4. Trip: status PENUH tampil, SELESAI/tersembunyi tidak; centang "dipakai order" bisa dimatikan', function () {
    $a = Konten::simpanTrip(0, ['name' => 'Trip Buka', 'pub_status' => 'BUKA', 'pub_show' => 1]);
    $b = Konten::simpanTrip(0, ['name' => 'Trip Penuh', 'pub_status' => 'PENUH', 'pub_show' => 1]);
    $c = Konten::simpanTrip(0, ['name' => 'Trip Selesai', 'pub_status' => 'SELESAI', 'pub_show' => 1]);
    Konten::simpanTrip($a, ['name' => 'Trip Buka', 'pub_status' => 'BUKA', 'pub_show' => 1, 'active' => '0']);
    $ids = array_map('intval', array_column(Konten::tripsPublik(), 'id'));
    $akt = (int)Db::val('SELECT active FROM trips WHERE id = ?', [$a]);
    return (!in_array($a, $ids, true) && in_array($b, $ids, true) && !in_array($c, $ids, true) && $akt === 0) ? true : json_encode([$ids, $akt]);
});

uji('K5. API publik tidak memuat data pribadi customer', function () {
    $j = json_encode(Konten::api());
    return (!str_contains($j, 'pin') || !str_contains($j, 'pin_hash')) && !preg_match('/"wa"\s*:/', $j) && !str_contains($j, 'invoice_name') ? true : 'bocor';
});

echo "\n=== UJI v1.3 — PORTAL ===\n";

uji('P1. Langkah perjalanan: barang KOSONG tidak membuat status macet', function () {
    $inv = ['shipped_at' => null, 'ship_method' => '', 'ship_note' => ''];
    $o = [['takeout' => 0, 'status' => 'ada', 'bought_at' => '2026-01-01', 'prepared_at' => '2026-01-02'],
          ['takeout' => 0, 'status' => 'kosong', 'bought_at' => null, 'prepared_at' => null]];
    $l = Jr::langkah($inv, $o);
    return (count($l) === 3 && $l[1][0] === 'Dikemas' && $l[1][2] === 'ok' && $l[2][2] === 'now')
        ? true : json_encode($l);
});

uji('P2. Tampilan tagihan: lebih bayar, lunas, belum ada tagihan', function () {
    $a = Jr::tagihan(['total' => 100, 'paid' => 150, 'balance' => -50]);
    $b = Jr::tagihan(['total' => 100, 'paid' => 100, 'balance' => 0]);
    $c = Jr::tagihan(['total' => 0, 'paid' => 0, 'balance' => 0]);
    return ($a['label'] === 'Lebih bayar' && $b['nilai'] === 'LUNAS' && !$c['lunas']) ? true : json_encode([$a, $b, $c]);
});

uji('P3. Pembatas percobaan (DB) menolak setelah batas, tidak bisa diakali hapus cookie', function () {
    for ($i = 0; $i < 5; $i++) Batas::catat('uji-batas');
    return (Batas::penuh('uji-batas', 5, 600) && !Batas::penuh('uji-batas', 6, 600)) ? true : 'batas tidak jalan';
});

uji('P4. Pesan portal hanya boleh menyebut invoice milik customer sendiri', function () {
    $a = invBaru('PESAN A'); $b = invBaru('PESAN B');
    $id = Inbox::kirim((int)inv($a)['customer_id'], ['message' => 'halo', 'invoice_id' => $b]);
    return (int)Db::val('SELECT invoice_id FROM notifications WHERE id = ?', [$id]) === 0 ? true : 'invoice orang lain tersimpan';
});


uji('P5. Maskot: semua pose punya file WebP + PNG, pose tak dikenal aman, tanpa teks nama', function () {
    foreach (array_keys(Kenji::FILE) as $n) foreach (['webp', 'png'] as $x)
        if (!is_file(PUBLIC_PATH . "/assets/maskot/$n.$x")) return "file $n.$x hilang";
    $h = Kenji::gambar('"><script>', 100);
    if (str_contains($h, '<script') || !str_contains($h, 'mj-lambai')) return 'pose tak dikenal tidak aman';
    $h = Kenji::pose('paket', 100) . Kenji::kepalaSaja(40);
    if (!str_contains($h, 'image/webp') || !str_contains($h, 'alt=""') || stripos($h, 'joni') !== false) return 'markup salah';
    return true;
});

uji('P6. Balon maskot boleh dikosongkan dari Konten Website', function () {
    Settings::set('web_hero_balon', '');
    $ok = Konten::t('web_hero_balon') === '';
    Settings::set('web_hero_balon', 'Halo!');
    return ($ok && Konten::t('web_hero_balon') === 'Halo!') ? true : 'gagal';
});

echo "\nHASIL: $LULUS lulus, $GAGAL gagal\n";
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
exit($GAGAL ? 1 : 0);
