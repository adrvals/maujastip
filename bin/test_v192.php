<?php
/**
 * bin/test_v192.php — uji v1.9.2 (SQLite terpisah). Jalankan: php bin/test_v192.php
 *   • definisi "kebutuhan" tunggal (Order = Daftar belanja = Packing = Invoice = Stok lebih)
 *   • stok lebih dari semua jalur + tinjau barang lama
 *   • import mutasi bank: hanya duplikat persis yang terkunci
 *   • filter / urutan Invoice berbasis uang + catatan penagihan
 *   • bukti bayar Approved, tag Prioritas, backup otomatis, gambar & PDF multi-halaman, pembaca nominal (butuh Node)
 */
$dbFile = dirname(__DIR__) . '/storage/test_v192.sqlite';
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
echo "\n=== UJI v1.9.2 ===\n";

echo "\n-- Kebutuhan tunggal & stok lebih --\n";
$C = cust('UJI STOK'); $A = barang($C, 'MUJI PEN', 3, 10000); $B = barang($C, 'KALDI COFFEE', 2, 20000);
beli([$A, $B]);
uji('S1. Dicentang dibeli → sudah penuh, belum 0, nilai belum 0', function () use ($A) {
    $o = OrderRepo::find($A);
    return (Belanja::penuh($o) && Belanja::pcsBelum($o) === 0 && Belanja::butuh($o) === 3) ? true : json_encode($o);
});
uji('S2. KURANG di Packing (tersedia 1 dari 3) → kebutuhan 1, stok lebih 2 pcs sebab packing, invoice menagih 1', function () use ($A) {
    OrderRepo::setCheckStatus($A, 'kurang', 1);
    $o = OrderRepo::find($A); $r = rec($A); $i = inv($A);
    return (Belanja::butuh($o) === 1 && $r && $r['status'] === 'menunggu' && (int)$r['qty_lebih'] === 2 && $r['sebab'] === 'packing' && (int)$o['billed_qty'] === 1)
        ? true : json_encode([$o['billed_qty'], $r]);
});
uji('S3. Ringkasan belanja (SQL) = hitung ulang PHP, termasuk nilai rupiah', function () {
    $w = 'o.deleted_at IS NULL AND o.takeout = 0'; $ring = Belanja::ringkasan('orders o', $w, [], 'o');
    $pcs = 0; $sd = 0; $bl = 0; $nb = 0.0;
    foreach (Db::all("SELECT * FROM orders o WHERE COALESCE(o.rs,0)=0 AND $w") as $o) { $pcs += Belanja::butuh($o); $sd += Belanja::pcsSudah($o); $bl += Belanja::pcsBelum($o); $nb += Belanja::pcsBelum($o) * (float)$o['unit_price']; }
    return ($ring['pcs'] === $pcs && $ring['pcs_sudah'] === $sd && $ring['pcs_belum'] === $bl && abs($ring['nilai_belum'] - $nb) < 0.5) ? true : json_encode([$ring, $pcs, $sd, $bl, $nb]);
});
uji('S4. Dikembalikan ke ADA → catatan pulih sendiri', function () use ($A) {
    OrderRepo::setCheckStatus($A, 'ada'); $r = rec($A);
    return ($r && $r['status'] === 'pulih') ? true : json_encode($r);
});
uji('S5. KOSONG → seluruh pcs terbeli jadi stok lebih; "Fisik tidak ada" menutupnya TANPA menambah stok fisik', function () use ($A) {
    OrderRepo::setCheckStatus($A, 'kosong', null, true, 'uji');
    $r = rec($A); $s0 = (int)Db::val('SELECT COALESCE(SUM(qty),0) FROM stok_fisik', [], 0);
    if (!$r || $r['status'] !== 'menunggu' || (int)$r['qty_lebih'] !== 3) return json_encode($r);
    StokLebih::selesai((int)$r['id'], 'fisik_tidak_ada');
    $o = OrderRepo::find($A);
    return ((int)Db::val('SELECT COALESCE(SUM(qty),0) FROM stok_fisik', [], 0) === $s0 && (int)$o['bought_qty'] === 0 && StokLebih::sinkron($A) === 0) ? true : json_encode([$o['bought_qty']]);
});
uji('S6. KOSONG lalu "Disimpan sebagai stok fisik" → stok fisik bertambah sebesar pcs terbeli', function () use ($B) {
    OrderRepo::setCheckStatus($B, 'kosong', null, true, 'uji'); $r = rec($B);
    $s0 = (int)Db::val('SELECT COALESCE(SUM(qty),0) FROM stok_fisik', [], 0);
    StokLebih::selesai((int)$r['id'], 'disimpan', '', 'pcs');
    return ((int)Db::val('SELECT COALESCE(SUM(qty),0) FROM stok_fisik', [], 0) === $s0 + 2) ? true : 'stok fisik tidak bertambah 2';
});
$C2 = cust('UJI STOK 2'); $D = barang($C2, 'SAKUMA DROPS', 2, 15000); $E = barang($C2, 'CALPIS', 1, 30000); $F = barang($C2, 'MEIJI CHOCO', 4, 12000); beli([$D, $E, $F]);
uji('S7. Ditandai TIDAK TERSEDIA padahal sempat dicentang → centang tidak hilang, masuk Stok lebih; "Salah centang" tidak jadi stok', function () use ($D) {
    OrderRepo::tidakTersedia($D, 'habis di toko'); $o = OrderRepo::find($D); $r = rec($D);
    if (empty($o['bought_at']) || !$r || $r['status'] !== 'menunggu' || $r['sebab'] !== 'tidak_tersedia') return json_encode([$o['bought_at'], $r]);
    $s0 = (int)Db::val('SELECT COALESCE(SUM(qty),0) FROM stok_fisik', [], 0);
    StokLebih::selesai((int)$r['id'], 'salah_centang');
    return ((int)Db::val('SELECT COALESCE(SUM(qty),0) FROM stok_fisik', [], 0) === $s0 && (int)OrderRepo::find($D)['bought_qty'] === 0) ? true : 'stok berubah';
});
uji('S8. Barang dihapus setelah dibeli → catatan; dipulihkan → catatan pulih', function () use ($E) {
    OrderRepo::softDelete($E, 'uji'); $r = rec($E);
    if (!$r || $r['status'] !== 'menunggu' || $r['sebab'] !== 'dihapus') return json_encode($r);
    OrderRepo::restore($E); return rec($E)['status'] === 'pulih' ? true : 'tidak pulih';
});
uji('S9. Barang dipindah ke customer lain → catatan stok lebih ikut pindah', function () use ($F) {
    OrderRepo::softDelete($F, 'uji'); $r = rec($F); OrderRepo::restore($F);
    OrderRepo::setCheckStatus($F, 'kosong', null, true, 'uji'); $r = rec($F);
    $tujuan = OrderRepo::pindahCustomer($F, 'PELANGGAN TUJUAN');
    return ((int)rec($F)['customer_id'] === (int)$tujuan['customer']['id']) ? true : 'customer catatan tidak ikut';
});
uji('S10. Tinjau barang lama: data sebelum batas awal TIDAK dicatat otomatis; ditinjau manual masuk/diabaikan; tidak bangkit lagi', function () {
    $c = cust('UJI RIWAYAT'); $x = barang($c, 'BARANG LAMA X', 2, 10000); $y = barang($c, 'BARANG LAMA Y', 1, 10000); beli([$x, $y]);
    Settings::set('stok_lebih_mulai', date('Y-m-d H:i:s', time() + 3600));   // seolah pencatatan baru mulai nanti
    OrderRepo::softDelete($x, 'lama'); OrderRepo::softDelete($y, 'lama');
    if (rec($x) || rec($y)) return 'tercatat otomatis padahal data lama';
    $kand = array_column(StokLebih::kandidatRiwayat(), 'id'); if (!in_array((string)$x, array_map('strval', $kand), true)) return 'tidak muncul di tinjauan';
    StokLebih::tinjauRiwayat([$x], 'masuk'); StokLebih::tinjauRiwayat([$y], 'abaikan');
    StokLebih::sinkronSemua();
    $okMasuk = rec($x) && rec($x)['status'] === 'menunggu'; $okAbai = rec($y) && rec($y)['status'] === 'selesai' && (int)Db::val("SELECT COUNT(*) FROM stok_lebih WHERE order_id=? AND status='menunggu'", [$y], 0) === 0;
    Settings::set('stok_lebih_mulai', '2000-01-01 00:00:00');
    return ($okMasuk && $okAbai) ? true : 'hasil tinjauan salah';
});

echo "\n-- Import mutasi bank --\n";
$buat = new ReflectionMethod('BcaImport', 'buildRow'); $buat->setAccessible(true);
$row = fn($tgl, $desc, $amt, $dir, $saldo, $pend = false) => $buat->invoke(null, '8090900090', $tgl, $desc, (float)$amt, $dir, (float)$saldo, '', 'raw', $pend);
$kk = 'KARTU KREDIT/PL 0100 BCA CARD     0000000020380582  ADRIAN VALENTINO S';
BcaImport::commit([$row('2026-10-07', $kk, 500000, 'DB', 100000), $row('2026-10-08', $kk, 500000, 'DB', 90000)], 'a.csv');
uji('B1. Transaksi persis sama dengan yang sudah diimpor → terkunci, lengkap info impor', function () use ($row, $kk) {
    $p = BcaImport::preview(['rows' => [$row('2026-10-07', $kk, 500000, 'DB', 100000)]])[0];
    return ($p['duplikat'] === true && ($p['dup_info']['source_file'] ?? '') === 'a.csv') ? true : json_encode($p['dup_info']);
});
uji('B2. Pembayaran berulang (keterangan & nominal sama, tanggal/saldo baru) → TIDAK terkunci', function () use ($row, $kk) {
    $p = BcaImport::preview(['rows' => [$row('2026-10-09', $kk, 500000, 'DB', 80000), $row('2026-10-20', $kk, 500000, 'DB', 0, true)]]);
    return (!$p[0]['duplikat'] && !$p[1]['duplikat']) ? true : json_encode([$p[0]['duplikat'], $p[1]['duplikat']]);
});
uji('B3. PENDING yang sama muncul lagi besok → duplikat; pending 30 hari kemudian → bukan duplikat', function () use ($row) {
    $d = 'TRSF E-BANKING CR 1510/FTSCY/WS95031      1000000.00 PENDING TES';
    BcaImport::commit([$row('2026-10-14', $d, 1000000, 'CR', 0, true)], 'p.csv');
    $esok = BcaImport::preview(['rows' => [$row('2026-10-15', $d, 1000000, 'CR', 0, true)]])[0];
    $jauh = BcaImport::preview(['rows' => [$row('2026-11-14', $d, 1000000, 'CR', 0, true)]])[0];
    return ($esok['duplikat'] === true && $jauh['duplikat'] === false) ? true : json_encode([$esok['duplikat'], $jauh['duplikat']]);
});
uji('B4. Dua transaksi kembar dalam SATU file tidak saling mengunci', function () use ($row) {
    $a = $row('2026-10-22', 'QRIS DUMMY 111', 25000, 'CR', 500);
    $p = BcaImport::preview(['rows' => [$a, $a]]);
    return (!$p[0]['duplikat'] && !$p[1]['duplikat']) ? true : 'saling mengunci';
});

echo "\n-- Filter Invoice & penagihan --\n";
$cf = [cust('FILTER NOL', '081200000001'), cust('FILTER SEBAGIAN', '081200000002'), cust('FILTER LUNAS', '081200000003'), cust('FILTER LEBIH', '081200000004')];
$o1 = barang($cf[0], 'ITEM F1', 1, 400000); $o2 = barang($cf[1], 'ITEM F2', 1, 300000); $o3 = barang($cf[2], 'ITEM F3', 1, 200000); $o4 = barang($cf[3], 'ITEM F4', 1, 100000);
$bayar = function (int $oid, int $jml) { $i = inv($oid); PaymentRepo::record(['customer_id' => (int)$i['customer_id'], 'invoice_id' => (int)$i['id'], 'amount' => $jml, 'kind' => 'dp', 'method' => 'BCA', 'paid_at' => Util::today()]); };
$bayar($o2, 100000); $bayar($o3, 200000); $bayar($o4, 150000);
$ambil = function (array $get): array {
    $_GET = $get; $f = InvoiceFilter::param(); [$w, $a] = InvoiceFilter::kondisi($f);
    return array_map('intval', array_column(Db::all('SELECT i.id FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE ' . implode(' AND ', $w) . ' ORDER BY ' . InvoiceFilter::orderBy($f['urut']), $a), 'id'));
};
$i1 = (int)inv($o1)['id']; $i2 = (int)inv($o2)['id']; $i3 = (int)inv($o3)['id']; $i4 = (int)inv($o4)['id'];
uji('F1. Semua invoice draft: "Belum lunas" tetap menemukan yang berutang (tanpa melihat draft/final)', function () use ($ambil, $i1, $i2, $i3, $i4) {
    $r = $ambil(['bayar' => 'belum', 'trip' => 'semua']);
    return (in_array($i1, $r, true) && in_array($i2, $r, true) && !in_array($i3, $r, true) && !in_array($i4, $r, true)) ? true : json_encode($r);
});
uji('F2. nol / sebagian / lunas / lebih bayar memilah dengan benar', function () use ($ambil, $i1, $i2, $i3, $i4) {
    return (in_array($i1, $ambil(['bayar' => 'nol']), true) && !in_array($i2, $ambil(['bayar' => 'nol']), true) && in_array($i2, $ambil(['bayar' => 'sebagian']), true)
        && in_array($i3, $ambil(['bayar' => 'lunas']), true) && in_array($i4, $ambil(['bayar' => 'lebih']), true)) ? true : 'pemilahan salah';
});
uji('F3. Urutan "sisa terbesar → lunas": Rp400rb, Rp200rb, lalu yang lunas / lebih bayar', function () use ($ambil, $i1, $i2, $i3, $i4) {
    $r = $ambil(['bayar' => 'semua', 'trip' => 'semua', 'urut' => 'sisa_desc']);
    $pos = fn($i) => array_search($i, $r, true);
    return ($pos($i1) < $pos($i2) && $pos($i2) < $pos($i3) && $pos($i3) < $pos($i4)) ? true : json_encode($r);
});
uji('F4. Terbayar < 50%: hanya yang belum bayar & yang baru 33%', function () use ($ambil, $i1, $i2, $i3) {
    $r = $ambil(['bayar' => 'semua', 'trip' => 'semua', 'maks' => '50']);
    return (in_array($i1, $r, true) && in_array($i2, $r, true) && !in_array($i3, $r, true)) ? true : json_encode($r);
});
uji('F5. Sisa minimal Rp250rb → hanya Rp400rb', function () use ($ambil, $i1, $i2) {
    $r = $ambil(['bayar' => 'semua', 'trip' => 'semua', 'sisa_min' => '250000']); return (in_array($i1, $r, true) && !in_array($i2, $r, true)) ? true : json_encode($r);
});
uji('F6. Catat penagihan: tercatat, angka invoice tidak berubah, filter "belum pernah ditagih" ikut berubah', function () use ($ambil, $i1) {
    $sisa0 = (float)InvoiceRepo::find($i1)['balance']; Tagih::catat($i1, 'uji'); Tagih::catat($i1);
    $x = InvoiceRepo::find($i1);
    return ((int)$x['ditagih_n'] === 2 && abs((float)$x['balance'] - $sisa0) < 0.01 && !in_array($i1, $ambil(['bayar' => 'belum', 'ditagih' => 'belum']), true)
        && in_array($i1, $ambil(['bayar' => 'belum', 'ditagih' => 'baru']), true)) ? true : json_encode($x);
});
uji('F7. Cari nama / nomor WA (potongan digit)', function () use ($ambil, $i1) {
    return (in_array($i1, $ambil(['bayar' => 'semua', 'trip' => 'semua', 'q' => 'filter nol']), true) && in_array($i1, $ambil(['bayar' => 'semua', 'trip' => 'semua', 'q' => '1200000001']), true)) ? true : 'pencarian gagal';
});

echo "\n-- Bukti bayar Approved --\n";
$mkBukti = function (int $invId, int $cid, float $amt) { return Db::insert('payment_proofs', ['customer_id' => $cid, 'invoice_id' => $invId, 'amount' => $amt, 'paid_date' => Util::today(), 'file_path' => 'x/y.jpg', 'file_hash' => bin2hex(random_bytes(8)), 'status' => 'menunggu', 'ocr_amount' => $amt, 'ocr_conf' => 'tinggi', 'created_at' => Util::now(), 'updated_at' => Util::now(), 'trip_id' => 0]); };
uji('P1. Approved tidak mencatat pembayaran & tidak mengubah invoice; label customer tidak terbaca "lunas"', function () use ($mkBukti, $i1, $cf) {
    $b = $mkBukti($i1, $cf[0], 100000); $n0 = (int)Db::val('SELECT COUNT(*) FROM payments', [], 0); $bal0 = (float)InvoiceRepo::find($i1)['balance'];
    BuktiBayar::akui($b);
    return (BuktiBayar::find($b)['status'] === 'diakui' && (int)Db::val('SELECT COUNT(*) FROM payments', [], 0) === $n0 && abs((float)InvoiceRepo::find($i1)['balance'] - $bal0) < 0.01
        && BuktiBayar::STATUS_CUSTOMER['diakui'] === 'Bukti diterima ✓') ? true : 'berubah';
});
uji('P2. Dari Approved bisa dicatat sebagai pembayaran, atau ditolak; Approved ganda ditolak', function () use ($mkBukti, $i1, $cf) {
    $b = $mkBukti($i1, $cf[0], 100000); BuktiBayar::akui($b);
    try { BuktiBayar::akui($b); return 'Approved ganda lolos'; } catch (Throwable $e) {}
    $bal0 = (float)InvoiceRepo::find($i1)['balance']; BuktiBayar::setujui($b, ['amount' => 100000, 'paid_at' => Util::today(), 'method' => 'BCA']);
    $c = $mkBukti($i1, $cf[0], 5000); BuktiBayar::akui($c); BuktiBayar::tolak($c, 'belum masuk rekening');
    return (BuktiBayar::find($b)['status'] === 'disetujui' && abs($bal0 - (float)InvoiceRepo::find($i1)['balance'] - 100000) < 0.01 && BuktiBayar::find($c)['status'] === 'ditolak') ? true : 'alur salah';
});
uji('P3. Perbandingan nominal diketik vs terbaca dari gambar', function () {
    return (BuktiBayar::banding(['amount' => 750000, 'ocr_amount' => 750000]) === 'cocok' && BuktiBayar::banding(['amount' => 748000, 'ocr_amount' => 750000]) === 'beda'
        && BuktiBayar::banding(['amount' => 1, 'ocr_amount' => null]) === 'tidak_terbaca') ? true : 'salah';
});

echo "\n-- Tag Prioritas --\n";
uji('R1. Ambang bebas + dua tingkat; customer masuk tingkat tertinggi yang terlewati', function () use ($cf) {
    Prioritas::simpan(['aktif' => 1, 'tier_nama' => ['VIP', 'Prioritas'], 'tier_ambang' => ['5.000.000', '300.000'], 'dasar' => 'nilai', 'periode' => 'semua', 'min_trip' => 0]);
    $r = fn($i) => (int)Db::val('SELECT prio_rank FROM customers WHERE id = ?', [$i], 0);
    return ($r($cf[0]) === 2 - 1 && $r($cf[1]) === 1 && $r($cf[2]) === 0) ? true : json_encode([$r($cf[0]), $r($cf[1]), $r($cf[2])]);
});
uji('R2. Paksa / keluarkan manual + belanja sebelum website ikut dihitung', function () use ($cf) {
    Prioritas::atur($cf[2], 'ya'); $a = (int)Db::val('SELECT prio_rank FROM customers WHERE id = ?', [$cf[2]], 0);
    Prioritas::atur($cf[2], '', 6000000); $b = (int)Db::val('SELECT prio_rank FROM customers WHERE id = ?', [$cf[2]], 0);
    Prioritas::atur($cf[1], 'tidak'); $c = (int)Db::val('SELECT prio_rank FROM customers WHERE id = ?', [$cf[1]], 0); Prioritas::atur($cf[1], '');
    return ($a === 1 && $b === 2 && $c === 0) ? true : json_encode([$a, $b, $c]);
});
uji('R3. Lencana kosong bila fitur mati; tidak pernah ada di portal / gambar invoice', function () {
    Settings::set('prioritas_aktif', '0'); $mati = Prioritas::lencana(['prio_rank' => 2, 'prio_tier' => 'VIP']); Settings::set('prioritas_aktif', '1');
    $src = file_get_contents(APP_PATH . '/lib/InvoiceImage.php') . file_get_contents(APP_PATH . '/lib/Jr.php');
    foreach (glob(APP_PATH . '/views/portal/*.php') as $f) $src .= file_get_contents($f);
    return ($mati === '' && !preg_match('/Prioritas::|prio_(rank|tier|total|manual)|lencana/i', $src)) ? true : 'ada rujukan fitur prioritas di portal / gambar';
});
uji('R4. Menu Customer (admin) tidak menampilkan lencana prioritas', function () {
    $src = file_get_contents(APP_PATH . '/views/customers/index.php') . file_get_contents(APP_PATH . '/views/customers/view.php');
    return !str_contains($src, 'Prioritas::') && !preg_match('/prio_(rank|tier|total|manual)/i', $src)
        ? true : 'lencana prioritas ada di menu Customer';
});

echo "\n-- Backup otomatis --\n";
uji('K1. Backup otomatis dibuat sekali per hari; dimatikan → tidak dibuat; rotasi menyimpan yang terbaru', function () {
    return 'LEWAT: perlu direktori backup khusus agar pengujian tidak menghapus cadangan pengguna';
});

echo "\n-- Gambar & PDF invoice panjang --\n";
uji('G1. Invoice 120 barang → beberapa halaman A4 (PDF ikut), tiap halaman terbaca; invoice pendek tetap satu halaman', function () {
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) return 'LEWAT: GD / FreeType tidak tersedia';
    $tag = bin2hex(random_bytes(4));
    $c = cust('UJI GAMBAR PANJANG');
    for ($i = 1; $i <= 120; $i++) barang($c, 'BARANG UJI NOMOR ' . $i . ($i === 1 ? ' ' . $tag : ''), 1 + $i % 3, 10000 + $i * 100);
    $pendek = cust('UJI GAMBAR PENDEK'); barang($pendek, 'SATU BARANG', 1, 10000);
    $idP = (int)Db::val('SELECT id FROM invoices WHERE customer_id = ?', [$pendek], 0);
    $id = (int)Db::val('SELECT id FROM invoices WHERE customer_id = ?', [$c], 0);
    $r = InvoiceImage::generate($id, false); $rp = InvoiceImage::generate($idP);
    $pdf = file_get_contents(PUBLIC_PATH . '/' . $r['pdf']); preg_match_all('~/Type /Page /Parent~', $pdf, $m);
    $ukuran = getimagesize(PUBLIC_PATH . '/' . $r['jpg']);
    $pngTidakAda = !is_file(PUBLIC_PATH . '/' . $r['png']) && (string)InvoiceRepo::find($id)['png_path'] === '';
    foreach ($r['halaman'] as $h) if (is_file(PUBLIC_PATH . '/' . $h['png'])) $pngTidakAda = false;
    $rGambar = InvoiceImage::generate($id);
    $pngAda = is_file(PUBLIC_PATH . '/' . $rGambar['png']);
    foreach ($rGambar['halaman'] as $h) if (!is_file(PUBLIC_PATH . '/' . $h['png'])) $pngAda = false;
    $ok = count($r['halaman']) >= 3 && count($m[0]) === count($r['halaman']) && $ukuran[1] <= 1734
        && count($rp['halaman']) <= 1 && $pngTidakAda && $pngAda && $rGambar['pdf'] === $r['pdf'];
    $lagi = InvoiceImage::generate($id);   // isi sama → berkas dipakai ulang
    return ($ok && $lagi['pdf'] === $r['pdf'] && count($lagi['halaman']) === count($r['halaman'])) ? true : json_encode([count($r['halaman']), count($m[0]), $ukuran, count($rp['halaman'])]);
});

echo "\n-- Pembaca nominal bukti transfer (Node) --\n";
uji('O1. Format angka & pemilihan nominal (bukan biaya admin / tahun / saldo / potongan)', function () {
    $node = trim((string)@shell_exec('command -v node 2>/dev/null')); if ($node === '') return 'LEWAT: Node tidak terpasang';
    $js = APP_PATH . '/../public/assets/ocr/ocr-nominal.js';
    $kode = "const O=require(" . json_encode(realpath($js)) . ");"
          . "const t=[['Transfer Berhasil\\n10 Okt 2026 20:02:20\\nIDR 750,000.00\\nNominal Tujuan IDR 750,000.00\\nBiaya Admin IDR 2,500.00\\nNo. Referensi 95271202610102002202',750000],"
          . "['Total Transaksi\\nRp785.500\\nNominal Rp783.000\\nBiaya Admin Rp2.500',783000],"
          . "['Nominal sebelum diskon Rp 200.000\\nPotongan Voucher -Rp 3.000\\nTotal Saldo Terpakai Rp197.000',197000],"
          . "['m-Transfer BERHASIL\\n15/10/2026 15:53:21\\nKe 8090900090\\nADRIAN VALENTINO SINURAT\\nRp 600.000,00',600000],"
          . "['Pembayaran QRIS Berhasil\\nIDR 400,000.00\\nLokasi Merchant BANDUNG, 40291, ID',400000]];"
          . "let s=[];for(const [x,e] of t){const r=O.baca(x);if(r.amount!==e)s.push(e+'≠'+r.amount);}console.log(s.length?s.join(' '):'OK');";
    $out = trim((string)shell_exec(escapeshellarg($node) . ' -e ' . escapeshellarg($kode) . ' 2>&1'));
    return $out === 'OK' ? true : $out;
});

echo "\n-- Cek konsistensi --\n";
uji('Z1. Data yang dibuat lewat menu biasa lolos semua pemeriksaan angka', function () {
    $salah = array_filter(Konsistensi::cek(), fn($h) => $h['status'] === 'salah');
    return !$salah ? true : json_encode(array_map(fn($h) => [$h['kode'], $h['contoh'][0] ?? ''], array_values($salah)));
});

echo "\n=== HASIL: $LULUS lulus, $GAGAL gagal" . ($LEWAT ? ", $LEWAT dilewati" : '') . " ===\n";
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
exit($GAGAL ? 1 : 0);
