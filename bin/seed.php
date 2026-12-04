<?php
/**
 * bin/seed.php — data uji sesuai brief.
 * Jalankan: php bin/seed.php [--reset]
 * Data ini hanya untuk pengujian; hapus lewat --reset sebelum dipakai produksi.
 */
require __DIR__ . '/../app/boot.php';

$reset = in_array('--reset', $argv ?? [], true);
if ($reset) {
    foreach (['wa_log','invoice_versions','payments','store_credits','shipments','orders','invoices','bank_transactions',
              'expenses','fx_rates','customer_aliases','customers','periods','trips','import_batches','audit_log','portal_tokens'] as $t) {
        Db::run('DELETE FROM ' . Db::q($t));
    }
    Db::run("DELETE FROM settings WHERE skey LIKE 'seq_%'");
    Settings::flush();
    echo "Data lama dihapus.\n";
}

if (!Seeder::hasUsers()) {
    Auth::createUser('owner', 'jastip12345', 'Owner Jastip', 'owner', array_keys(Auth::PERMISSIONS));
    Auth::createUser('admin', 'jastip12345', 'Admin Operasional', 'admin', ['dashboard','customers','orders','invoices','packing','shipping','bank','payments']);
    echo "Akun uji dibuat: owner/jastip12345 dan admin/jastip12345\n";
}

Settings::setMany([
    'business_name' => '@maujastipih', 'business_legal_name' => 'MAU JASTIP ID',
    'domain' => 'maujastipih.com', 'wa_admin' => '081234567800',
    'link_tiktok' => 'https://www.tiktok.com/@maujastipih',
    'link_instagram' => 'https://www.instagram.com/maujastipih',
    'link_group' => 'https://chat.whatsapp.com/contoh-grup',
    'link_community' => 'https://chat.whatsapp.com/contoh-community',
    'bank_name' => 'BCA', 'bank_account' => '8090900090', 'bank_holder' => 'ADRIAN VALENTINO',
    'shipper_name' => 'MAU JASTIP ID', 'shipper_phone' => '081234567800',
    'shipper_province' => 'DKI Jakarta', 'shipper_city' => 'Jakarta Selatan',
    'shipper_district' => 'Tebet', 'shipper_address' => 'Jl. Tebet Raya No. 1',
    'invoice_number_format' => 'INV-{TRIP}-{SEQ3}',
]);

/* ---------- trip ---------- */
$tripId = (int)Db::val("SELECT id FROM trips WHERE code = 'PHILIPPINES-BATCH58'", [], 0);
if (!$tripId) {
    $tripId = Db::insert('trips', ['name' => 'PHILIPPINES - BATCH 58', 'code' => 'PHILIPPINES-BATCH58',
        'country' => 'Filipina', 'currency' => 'PHP', 'start_date' => '2026-08-20', 'end_date' => '2026-08-31',
        'active' => 1, 'pub_status' => 'BUKA', 'pub_show' => 1, 'sort' => 0, 'created_at' => Util::now()]);
}

/* ---------- foto barang contoh ---------- */
function fotoContoh(string $label, string $hex): string
{
    $dir = PUBLIC_PATH . '/uploads/items';
    Util::ensureDir($dir);
    $nama = 'seed_' . Util::slug($label) . '.jpg';
    $path = $dir . '/' . $nama;
    if (!is_file($path)) {
        $im = imagecreatetruecolor(400, 400);
        $c = fn($h) => imagecolorallocate($im, hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)));
        imagefilledrectangle($im, 0, 0, 400, 400, $c($hex));
        imagefilledrectangle($im, 30, 30, 370, 370, $c('FFFFFF'));
        $font = APP_PATH . '/lib/DejaVuSans-Bold.ttf';
        $kata = explode(' ', $label);
        $y = 170;
        foreach (array_slice($kata, 0, 3) as $k) {
            $bb = imagettfbbox(26, 0, $font, $k);
            imagettftext($im, 26, 0, (int)((400 - abs($bb[2] - $bb[0])) / 2), $y, $c($hex), $font, $k);
            $y += 38;
        }
        imagejpeg($im, $path, 85);
        imagedestroy($im);
    }
    return 'uploads/items/' . $nama;
}

$today = '2026-08-27';
$kemarin = '2026-08-25';

/* ---------- 1) dua order nama identik + nama mirip ---------- */
$teks = "AMIGOSGIRL|TOTEBAG TENUN KNIT|1|140.000|TikTok Live|warna natural\n"
      . "amigosgirl |PULPEN SARASA 0,5 MM HITAM|2|14.000|TikTok Live|\n"
      . "AMIGOS GIRL|UNIQLO AIRISM UV HITAM L|1|299.000|Instagram|size L\n"
      . "AMIGOSGIRLS|KAOS KAKI JUDY|1|28.000|TikTok Live|orang berbeda\n"
      . "RIRIN SAFITRI|MUJI CARD HOLDER ALUMUNIUM|1|80.000|WhatsApp Community|\n"
      . "RIRIN SAFITRI|MUJI FACE TOWEL KECIL TOSCA|2|75.000|WhatsApp Community|\n"
      . "RIRIN SAFITRY|UJI MATCHA DOUBLE RICH|1|145.000|Instagram|nama mirip, orang lain\n"
      . "DEWI LARASATI|MUJI TURBAN TOWEL TOSCA|1|100.000|PC/Chat Customer|\n"
      . "DEWI LARASATI|GUNTING KUKU POLKADOT|3|30.000|PC/Chat Customer|\n"
      . "BUNDA SASHA|SENDOK KAYU BEAR|2|30.000|TikTok Live|\n"
      . "BUNDA SASHA|KAOS KAKI ZOOTOPIA COKLAT|4|28.000|TikTok Live|";
$rows = OrderRepo::parseBulk($teks);
$hasil = OrderRepo::commitBulk($rows, ['order_date' => $today, 'trip_id' => $tripId, 'batch' => 'SEED-A']);
echo "Bulk order: {$hasil['order']} order, {$hasil['customer_baru']} customer baru\n";

/* ---------- 2) lengkapi data customer ---------- */
$dataCust = [
    'AMIGOSGIRL' => ['real_name' => 'Amanda Giovani', 'wa' => '081234567890', 'address' => 'Jl. Melati No. 10 RT 03 RW 05',
        'province' => 'DKI Jakarta', 'city' => 'Jakarta Selatan', 'district' => 'Tebet', 'subdistrict' => 'Tebet Timur', 'postal' => '12820'],
    'AMIGOSGIRLS' => ['real_name' => 'Amelia Gunawan', 'wa' => '081298765432', 'address' => 'Jl. Kenanga No. 5',
        'province' => 'Jawa Barat', 'city' => 'Bandung', 'district' => 'Coblong', 'subdistrict' => 'Dago', 'postal' => '40135'],
    'RIRIN SAFITRI' => ['real_name' => 'Ririn Safitri', 'wa' => '081211112222', 'address' => 'Jl. Anggrek Blok C2',
        'province' => 'Jawa Timur', 'city' => 'Surabaya', 'district' => 'Gubeng', 'subdistrict' => 'Airlangga', 'postal' => '60286'],
    'RIRIN SAFITRY' => ['real_name' => 'Ririn Safitry Ningsih', 'wa' => '081233334444', 'address' => 'Jl. Kamboja No. 7',
        'province' => 'Bali', 'city' => 'Denpasar', 'district' => 'Denpasar Barat', 'subdistrict' => 'Padangsambian', 'postal' => '80117'],
    'DEWI LARASATI' => ['real_name' => 'Dewi Larasati Putri', 'wa' => '081255556666', 'address' => 'Perumahan Griya Indah B-12',
        'province' => 'Jawa Tengah', 'city' => 'Semarang', 'district' => 'Banyumanik', 'subdistrict' => 'Srondol Wetan', 'postal' => '50263'],
    'BUNDA SASHA' => ['real_name' => 'Sasha Kirana', 'wa' => '081277778888', 'address' => 'Jl. Cendrawasih No. 21',
        'province' => 'Sumatera Utara', 'city' => 'Medan', 'district' => 'Medan Baru', 'subdistrict' => 'Titi Rantai', 'postal' => '20153'],
];
foreach ($dataCust as $nama => $d) {
    $c = CustomerRepo::byNorm($nama);
    if ($c) CustomerRepo::update((int)$c['id'], $d);
}

/* ---------- 3) foto barang ---------- */
$warna = ['1F3864','2E5B9E','1B7A3D','B26A00','5B3FA8','0E6F73'];
$i = 0;
foreach (Db::all('SELECT id, item_name FROM orders WHERE photo IS NULL OR photo = ""') as $o) {
    Db::update('orders', ['photo' => fotoContoh($o['item_name'], $warna[$i % count($warna)])], 'id = :id', ['id' => (int)$o['id']]);
    $i++;
}

/* ---------- 4) alias pembayaran (satu customer, beberapa nama rekening) ---------- */
$amigos = CustomerRepo::byNorm('AMIGOSGIRL');
if ($amigos) {
    CustomerRepo::addAlias((int)$amigos['id'], 'AMANDA GIOVANI', 'bank');
    CustomerRepo::addAlias((int)$amigos['id'], 'BUDI SANTOSO', 'bank');   // suami/keluarga
    CustomerRepo::addAlias((int)$amigos['id'], 'AMIGOS GIRL SHOP', 'bank');
}

/* ---------- 5) kurs harian ---------- */
$kurs = [
    ['SGD', 12500, 1], ['MYR', 3650, 1], ['THB', 470, 1], ['VND', 620, 1000], ['PHP', 285, 1],
    ['JPY', 10800, 100], ['USD', 16250, 1], ['EUR', 17600, 1], ['TWD', 505, 1], ['CNY', 2260, 1],
];
foreach ($kurs as [$c, $r, $b]) { try { Fx::setRate($today, $c, (float)$r, (int)$b, 'Kurs uji'); } catch (Throwable $e) {} }
// KRW sengaja dikosongkan agar ada transaksi berstatus "Kurs Belum Diisi"

/* ---------- 6) pengeluaran multi mata uang ---------- */
$kat = [];
foreach (ExpenseRepo::categories() as $k) $kat[$k['name']] = (int)$k['id'];
$pengeluaran = [
    ['IDR', 1250000, 'Belanja Barang Customer', 'Belanja titipan batch 58', 'Toko Grosir Jakarta', $today],
    ['SGD', 100, 'Belanja Barang Customer', 'Belanja Uniqlo Orchard', 'Uniqlo Singapore', $today],
    ['MYR', 250, 'Makan Operasional', 'Makan tim selama trip', 'Restoran KL', $today],
    ['THB', 1800, 'Transportasi', 'Sewa mobil Bangkok', 'Grab Thailand', $today],
    ['VND', 500000, 'Hotel', 'Hotel Hanoi 2 malam', 'Hanoi Hotel', $today],
    ['PHP', 4500, 'Belanja Barang Customer', 'Belanja SM Mall of Asia', 'SM Store', $today],
    ['JPY', 12000, 'Bagasi', 'Extra baggage Narita', 'ANA', $today],
    ['USD', 120, 'Packaging', 'Bubble wrap & box', 'Amazon', $today],
    ['EUR', 80, 'Belanja Barang Customer', 'Parfum Sephora Paris', 'Sephora', $today],
    ['TWD', 3000, 'Transportasi', 'MRT & taksi Taipei', 'Taipei Metro', $today],
    ['CNY', 900, 'Belanja Barang Customer', 'Belanja Taobao offline', 'Guangzhou Market', $today],
    ['KRW', 150000, 'Makan Operasional', 'Makan Myeongdong (kurs belum diisi)', 'Myeongdong', $today],
];
foreach ($pengeluaran as [$cur, $amt, $katNama, $desc, $vendor, $tgl]) {
    if (Db::val('SELECT COUNT(*) FROM expenses WHERE description = ?', [$desc], 0)) continue;
    ExpenseRepo::create(['tx_date' => $tgl, 'category_id' => $kat[$katNama] ?? 0, 'description' => $desc,
        'vendor' => $vendor, 'currency' => $cur, 'amount_original' => $amt, 'trip_id' => $tripId, 'method' => 'Kartu Kredit']);
}

/* ---------- 7) mutasi bank ---------- */
$tanpaCsv = in_array('--tanpa-csv-asli', $argv ?? [], true);
if ($tanpaCsv) {
    // Mode demo: transaksi bank dibuat fiktif agar data nasabah asli tidak pernah ikut terbawa.
    $nama = ['MELATI KUSUMA','RANGGA PRATAMA','SITI NURHALIZA W','BAGAS ADI SAPUTRA','NADIA PUSPITASARI',
             'YOGA PERMANA','CLARA WIJAYA','FAJAR NUGROHO','INTAN MAHARANI','DIMAS ARYA','LINA MARLINA',
             'HENDRA GUNAWAN','AYU LESTARI','RIZKY FEBRIAN','TIARA SALSABILA'];
    $berita = ['dp titipan','pelunasan','dp batch 58','titip uniqlo','dp manila','pelunasan muji','dp skincare',''];
    $saldo = 5250000.0;
    $rows = [];
    for ($i = 0; $i < 46; $i++) {
        $tgl = Util::addDays($today, -random_int(0, 12));
        $masuk = random_int(0, 100) < 62;
        $jml = $masuk ? random_int(5, 60) * 25000 : random_int(3, 40) * 25000;
        $saldo += $masuk ? $jml : -$jml;
        $pengirim = $nama[array_rand($nama)];
        $ket = $masuk
            ? 'TRSF E-BANKING CR ' . date('dm', strtotime($tgl)) . '/FTSCY/WS95031' . str_pad((string)random_int(1, 999), 3, '0', STR_PAD_LEFT)
              . '         ' . number_format($jml, 2, '.', '') . str_pad($berita[array_rand($berita)], 18) . $pengirim
            : 'TRSF E-BANKING DB ' . date('dm', strtotime($tgl)) . '/FTFVA/WS9527' . str_pad((string)random_int(1, 999), 3, '0', STR_PAD_LEFT)
              . '         ' . number_format($jml, 2, '.', '') . 'BELANJA TITIPAN';
        $rows[] = [
            'account' => '8090900090', 'tx_date' => $tgl, 'description' => $ket,
            'sender_name' => $masuk ? $pengirim : '', 'berita' => '',
            'amount' => $jml, 'direction' => $masuk ? 'CR' : 'DB',
            'balance_after' => round($saldo), 'branch' => '0000', 'ref' => 'WS' . random_int(10000, 99999),
            'fingerprint' => md5('demo|' . $i . '|' . $tgl . '|' . $jml), 'raw' => $ket,
        ];
    }
    if (!Db::val('SELECT COUNT(*) FROM bank_transactions', [], 0)) {
        $stat = BcaImport::commit($rows, 'mutasi-contoh-demo.csv', 'demo');
        echo "Mutasi contoh (fiktif): {$stat['baru']} transaksi\n";
    }
}
if (!$tanpaCsv)
foreach ([__DIR__ . '/../docs/contoh-mutasi-bca.csv'] as $csv) {
    if (is_file($csv) && !Db::val('SELECT COUNT(*) FROM bank_transactions', [], 0)) {
        $p = BcaImport::parseCsv($csv, basename($csv));
        $stat = BcaImport::commit($p['rows'], basename($csv), md5_file($csv) ?: '');
        echo "Mutasi BCA: {$stat['baru']} transaksi diimpor, {$stat['duplikat']} duplikat dilewati\n";
        break;
    }
}

/* ---------- 8) pembayaran: DP, sebagian, pelunasan, lebih bayar ---------- */
function invUntuk(string $nama): ?array
{
    $c = CustomerRepo::byNorm($nama);
    if (!$c) return null;
    $id = (int)Db::val("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' ORDER BY id DESC LIMIT 1", [(int)$c['id']], 0);
    return $id ? InvoiceRepo::find($id) : null;
}

$skenario = [
    ['AMIGOSGIRL', 'dp', 200000, 'AMANDA GIOVANI'],
    ['RIRIN SAFITRI', 'sebagian', 100000, 'RIRIN SAFITRI'],
    ['DEWI LARASATI', 'pelunasan', null, 'DEWI LARASATI PUTRI'],
    ['BUNDA SASHA', 'pelunasan', null, 'SASHA KIRANA'],
];
foreach ($skenario as [$nama, $jenis, $nominal, $pengirim]) {
    $inv = invUntuk($nama);
    if (!$inv) continue;
    if ((float)$inv['paid'] > 0) continue;
    $amt = $nominal ?? (float)$inv['total'];
    PaymentRepo::record(['customer_id' => (int)$inv['customer_id'], 'invoice_id' => (int)$inv['id'],
        'amount' => $amt, 'kind' => $jenis, 'method' => 'BCA', 'sender_name' => $pengirim,
        'paid_at' => $kemarin, 'note' => 'Pembayaran uji', 'save_alias' => true]);
}
// pembayaran kedua dari nama rekening berbeda untuk customer yang sama
$inv = invUntuk('AMIGOSGIRL');
if ($inv && (float)$inv['paid'] < 300000) {
    PaymentRepo::record(['customer_id' => (int)$inv['customer_id'], 'invoice_id' => (int)$inv['id'],
        'amount' => 150000, 'kind' => 'sebagian', 'method' => 'BCA', 'sender_name' => 'BUDI SANTOSO',
        'paid_at' => $today, 'note' => 'Transfer dari rekening keluarga', 'save_alias' => true]);
}

/* ---------- 9) finalisasi + kirim beberapa invoice ---------- */
foreach (Db::all("SELECT id FROM invoices WHERE status <> 'batal'") as $r) {
    $id = (int)$r['id'];
    $v = InvoiceRepo::validate($id);
    if (!$v['errors']) {
        InvoiceRepo::finalize($id);
        InvoiceImage::generate($id);
    }
}
$inv = invUntuk('AMIGOSGIRL');
if ($inv) InvoiceRepo::markSent((int)$inv['id'], 'semi', $inv ? (CustomerRepo::find((int)$inv['customer_id'])['wa'] ?? '') : '', 'Pesan uji');

/* ---------- 10) packing: ada / kurang / kosong + revisi ---------- */
$invDewi = invUntuk('DEWI LARASATI');
if ($invDewi) {
    $items = InvoiceRepo::orders((int)$invDewi['id']);
    if (isset($items[0])) OrderRepo::setCheckStatus((int)$items[0]['id'], 'ada');
    if (isset($items[1])) OrderRepo::setCheckStatus((int)$items[1]['id'], 'kurang', 1, null, 'Stok toko hanya 1 dari 3');
}
$invSasha = invUntuk('BUNDA SASHA');
if ($invSasha) {
    $items = InvoiceRepo::orders((int)$invSasha['id']);
    if (isset($items[0])) OrderRepo::setCheckStatus((int)$items[0]['id'], 'ada');
    if (isset($items[1])) OrderRepo::setCheckStatus((int)$items[1]['id'], 'kosong', null, true, 'Barang habis di toko, di-takeout');
}

/* ---------- 11) pengiriman: Shopee, J&T, Paxel ---------- */
$metode = ['AMIGOSGIRL' => 'jnt', 'RIRIN SAFITRI' => 'shopee', 'DEWI LARASATI' => 'paxel', 'BUNDA SASHA' => 'jnt'];
foreach ($metode as $nama => $m) {
    $inv = invUntuk($nama);
    if ($inv) ShipmentRepo::ensureForInvoice((int)$inv['id'], $m);
}

/* ---------- 12) contoh pesan masuk dari portal customer ---------- */
$contohPesan = [
    ['AMIGOSGIRL',     'minta_respon', 'Kak, aku sudah transfer kemarin sore tapi belum dibalas di WA. Tolong dicek ya.', 'baru'],
    ['RIRIN SAFITRI',  'kirim',        'Boleh dikirim duluan yang sudah ada aja kak? Yang kosong nyusul saja.',        'baru'],
    ['DEWI LARASATI',  'revisi',       'Di invoice kayaknya gunting kukunya kehitung 3, padahal aku pesan 2.',        'dibaca'],
    ['BUNDA SASHA',    'tanya',        'Kalau titip lagi minggu depan masih sempat kekejar trip ini nggak kak?',      'selesai'],
];
foreach ($contohPesan as $i => [$nama, $jenis, $pesan, $status]) {
    $c = Db::first('SELECT * FROM customers WHERE invoice_name = ?', [$nama]);
    if (!$c) continue;
    $inv = invUntuk($nama);
    $id = Db::insert('notifications', [
        'kind' => $jenis, 'customer_id' => (int)$c['id'], 'invoice_id' => (int)($inv['id'] ?? 0),
        'subject' => Inbox::JENIS[$jenis] ?? 'Pesan', 'message' => $pesan,
        'wa' => (string)$c['wa'], 'status' => $status, 'ip' => '127.0.0.1',
        'created_at' => date('Y-m-d H:i:s', time() - (($i + 1) * 3600)),
        'read_at' => $status === 'baru' ? null : Util::now(),
        'read_by' => $status === 'baru' ? null : 'owner',
        'done_at' => $status === 'selesai' ? Util::now() : null,
        'done_by' => $status === 'selesai' ? 'owner' : null,
    ]);
}

/* ---------- checkout Shopee ----------
   Sengaja dibuat dua-duanya supaya perbedaannya terlihat jelas saat halaman dibuka:
   satu yang memotong tagihan, satu yang hanya numpang gratis ongkir. */
foreach ([
    ['RIRIN SAFITRI', 100000, 'potong', 'SPXID2608290001', 'Bayar lewat checkout Shopee'],
    ['AMIGOSGIRL',    117000, 'potong', 'SPXID2608290002', 'Pelunasan lewat checkout'],
    ['DEWI LARASATI',      0, 'ongkir', 'SPXID2608290003', 'Sudah lunas transfer, minta kirim Shopee biar gratis ongkir'],
    ['BUNDA SASHA',        0, 'ongkir', 'SPXID2608290004', 'Sudah lunas, numpang gratis ongkir'],
] as [$nama, $saldo, $mode, $resi, $catatan]) {
    $c = CustomerRepo::byNorm($nama);
    if (!$c) continue;
    try {
        ShopeeRepo::catat([
            'customer_id' => (int)$c['id'],
            'amount'      => $saldo,
            'mode'        => $mode,
            'resi'        => $resi,
            'note'        => $catatan,
            'paid_at'     => Util::today(),
        ]);
    } catch (Throwable $e) { /* lewati bila invoicenya belum cocok */ }
}

/* ---------- ringkasan ---------- */
echo "\n=== RINGKASAN DATA UJI ===\n";
foreach ([['customers','Customer'],['orders','Order'],['invoices','Invoice'],['payments','Pembayaran'],
          ['expenses','Pengeluaran'],['fx_rates','Kurs'],['bank_transactions','Mutasi Bank'],['shipments','Pengiriman'],['notifications','Pesan portal'],['shopee_checkouts','Checkout Shopee']] as [$t, $l]) {
    printf("%-16s : %s\n", $l, number_format((int)Db::val('SELECT COUNT(*) FROM ' . Db::q($t), [], 0), 0, ',', '.'));
}
$lebih = 0;
foreach (Db::all("SELECT id FROM invoices WHERE status <> 'batal'") as $r) $lebih += PaymentRepo::overpayAmount((int)$r['id']) > 0 ? 1 : 0;
echo "Invoice lebih bayar: $lebih\n";
echo "Transaksi tanpa kurs: " . Fx::missingCount() . "\n";
echo "Selesai.\n";
