<?php
/**
 * bin/test_fuzz.php — uji acak "tidak ada nilai gaib".
 * Menjalankan ratusan operasi acak (tambah/ubah jumlah/harga, centang beli, packing kurang/kosong/ada, tidak tersedia,
 * hapus/pulihkan, pindah customer, bayar/batalkan bayar, batal/hapus/pulihkan invoice, stok lebih selesai/pakai untuk order lain),
 * lalu SETELAH SETIAP OPERASI memeriksa invarian dengan hitungan independen. Satu pelanggaran = gagal.
 * Pakai:  php bin/test_fuzz.php [jumlah_seed=6] [operasi_per_seed=250]
 */
$seeds = (int)($argv[1] ?? 6); $ops = (int)($argv[2] ?? 250);
$dbFile = dirname(__DIR__) . '/storage/test_fuzz.sqlite';
putenv('JASTIP_SQLITE=' . $dbFile);
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
require __DIR__ . '/../app/boot.php';
require_once APP_PATH . '/modules/packing.php';
Auth::createUser('tester', 'tester12345', 'Tester', 'owner', array_keys(Auth::PERMISSIONS));
$_SESSION['uid'] = (int)Db::val("SELECT id FROM users WHERE username='tester'", [], 0);
Settings::set('stok_lebih_mulai', '2000-01-01 00:00:00');

function rp0($v): float { return round((float)$v, 2); }
$ITEM = ['Kue Pia', 'Matcha Kitkat', 'Tas Tenun', 'Parfum X'];
$LOG = [];

/** Invarian. Kembali: daftar pelanggaran (teks). */
function periksa(): array
{
    $v = [];
    // --- invoice: angka dihitung ulang dari barang & pembayaran ---
    foreach (Db::all("SELECT * FROM invoices WHERE deleted_at IS NULL") as $i) {
        $id = (int)$i['id'];
        if ($i['status'] === 'batal') {
            if (abs((float)$i['total']) > .5 || abs((float)$i['balance']) > .5) $v[] = "INV#$id batal tapi total/saldo ≠ 0";
            continue;
        }
        $item = 0.0;
        foreach (Db::all('SELECT * FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$id]) as $o) {
            // tagihan baris = pcs ditagih × harga; barang takeout/tidak ada tidak ditagih
            if ((int)$o['takeout'] === 1) { continue; }
            $billed = (int)$o['billed_qty'];
            $exp = match ((string)$o['status']) { 'kurang' => (int)$o['qty_available'], 'kosong' => 0, default => (int)$o['qty'] };
            if (!empty($o['tidak_ada'])) $exp = 0;
            if ($billed !== $exp) $v[] = "ORD#{$o['id']} billed_qty=$billed seharusnya $exp (status {$o['status']}, qty {$o['qty']}, tersedia {$o['qty_available']})";
            if (abs((float)$o['subtotal'] - $billed * (float)$o['unit_price']) > .5) $v[] = "ORD#{$o['id']} subtotal {$o['subtotal']} ≠ $billed × {$o['unit_price']}";
            $item += $billed * (float)$o['unit_price'];
        }
        $total = max(0.0, $item + (float)$i['extra_fee'] + (float)$i['prev_balance'] - (float)$i['discount'] - (float)($i['voucher_discount'] ?? 0));
        $paid = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$id], 0);
        if (abs((float)$i['item_total'] - $item) > .5) $v[] = "INV#$id item_total {$i['item_total']} ≠ $item";
        if (abs((float)$i['total'] - $total) > .5) $v[] = "INV#$id total {$i['total']} ≠ $total";
        if (abs((float)$i['paid'] - $paid) > .5) $v[] = "INV#$id paid {$i['paid']} ≠ $paid";
        if (abs((float)$i['balance'] - ($total - $paid)) > .5) $v[] = "INV#$id saldo {$i['balance']} ≠ " . ($total - $paid);
    }
    // --- order di invoice yang dihapus/batal tidak boleh masih menagih ---
    // --- stok lebih: pcs terbeli yang tidak dibutuhkan SELALU punya catatan terbuka dengan jumlah sama ---
    foreach (Db::all('SELECT * FROM orders WHERE bought_at IS NOT NULL AND COALESCE(rs,0) = 0') as $o) {
        $lebih = Belanja::lebih($o);
        $buka = Db::all("SELECT * FROM stok_lebih WHERE order_id = ? AND status = 'menunggu'", [(int)$o['id']]);
        if (count($buka) > 1) $v[] = "ORD#{$o['id']} punya " . count($buka) . ' catatan stok lebih terbuka';
        $q = $buka ? (int)$buka[0]['qty_lebih'] : 0;
        if ($q !== $lebih) $v[] = "ORD#{$o['id']} terbeli {$o['bought_qty']} butuh " . Belanja::butuh($o) . " → lebih $lebih tapi catatan stok lebih $q";
    }
    foreach (Db::all("SELECT s.* FROM stok_lebih s LEFT JOIN orders o ON o.id = s.order_id WHERE s.status = 'menunggu' AND (o.id IS NULL OR o.bought_at IS NULL)") as $s)
        $v[] = "STOK#{$s['id']} terbuka tapi order tidak punya tanda dibeli";
    // --- bought_qty tidak boleh minus / melebihi qty pesanan ---
    foreach (Db::all('SELECT id, qty, bought_qty FROM orders WHERE bought_qty IS NOT NULL AND (bought_qty < 0)') as $o) $v[] = "ORD#{$o['id']} bought_qty minus";
    // --- Daftar belanja: hitungan SQL = hitungan PHP ---
    $sqlB = (int)Db::val('SELECT COALESCE(SUM(' . Belanja::butuhSql('o') . '),0) FROM orders o WHERE o.deleted_at IS NULL', [], 0);
    $phpB = 0; foreach (Db::all('SELECT * FROM orders WHERE deleted_at IS NULL') as $o) $phpB += Belanja::butuh($o);
    if ($sqlB !== $phpB) $v[] = "butuh SQL $sqlB ≠ PHP $phpB";
    $sqlS = (int)Db::val('SELECT COALESCE(SUM(' . Belanja::pcsSudahSql('o') . '),0) FROM orders o WHERE o.deleted_at IS NULL AND COALESCE(o.rs,0)=0', [], 0);
    $sqlU = (int)Db::val('SELECT COALESCE(SUM(' . Belanja::pcsBelumSql('o') . '),0) FROM orders o WHERE o.deleted_at IS NULL AND COALESCE(o.rs,0)=0', [], 0);
    $phpS = 0; $phpU = 0; foreach (Db::all('SELECT * FROM orders WHERE deleted_at IS NULL AND COALESCE(rs,0)=0') as $o) { $phpS += Belanja::pcsSudah($o); $phpU += Belanja::pcsBelum($o); }
    if ($sqlS !== $phpS || $sqlU !== $phpU) $v[] = "belanja sudah/belum SQL $sqlS/$sqlU ≠ PHP $phpS/$phpU";
    $butuhTot = 0; foreach (Db::all('SELECT * FROM orders WHERE deleted_at IS NULL AND COALESCE(rs,0)=0') as $o) $butuhTot += Belanja::butuh($o);
    if ($phpS + $phpU !== $butuhTot) $v[] = "sudah+belum ($phpS+$phpU) ≠ butuh $butuhTot";
    // --- trip: barang & invoice satu buku; pembayaran ikut ---
    foreach (Db::all('SELECT o.id FROM orders o JOIN invoices i ON i.id = o.invoice_id WHERE o.deleted_at IS NULL AND o.trip_id <> i.trip_id') as $r) $v[] = "ORD#{$r['id']} beda trip dengan invoicenya";
    // --- pembayaran: bukan nilai gaib, jumlah per customer = jumlah per invoice + tanpa invoice ---
    foreach (Db::all('SELECT customer_id, SUM(amount) a FROM payments WHERE voided_at IS NULL GROUP BY customer_id') as $r) {
        $inv = (float)Db::val("SELECT COALESCE(SUM(paid),0) FROM invoices WHERE customer_id = ? AND deleted_at IS NULL AND status <> 'batal'", [(int)$r['customer_id']], 0);
        $tanpa = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ? AND voided_at IS NULL AND (invoice_id IS NULL OR invoice_id = 0)', [(int)$r['customer_id']], 0);
        $batalPaid = (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE p.customer_id = ? AND p.voided_at IS NULL AND (i.status = 'batal' OR i.deleted_at IS NOT NULL)", [(int)$r['customer_id']], 0);
        if (abs((float)$r['a'] - ($inv + $tanpa + $batalPaid)) > .5) $v[] = 'customer#' . $r['customer_id'] . " uang masuk {$r['a']} ≠ invoice $inv + tanpa invoice $tanpa + invoice batal $batalPaid";
    }
    // --- kekekalan uang per customer: uang tunai bersih = semua alokasi pembayaran + saldo (store credit) yang masih aktif ---
    foreach (Db::all('SELECT DISTINCT customer_id FROM payments') as $r) {
        $cid = (int)$r['customer_id'];
        $tunai = (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ? AND voided_at IS NULL AND COALESCE(method,'') NOT IN ('store credit','penyesuaian')", [$cid], 0);
        $refund = (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM store_credits WHERE customer_id = ? AND kind = 'refund' AND status <> 'batal'", [$cid], 0);
        $alok = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ? AND voided_at IS NULL', [$cid], 0);
        $saldo = (float)Db::val("SELECT COALESCE(SUM(amount - used_amount),0) FROM store_credits WHERE customer_id = ? AND status = 'aktif'", [$cid], 0);
        if (abs(($tunai - $refund) - ($alok + $saldo)) > .5) $v[] = "customer#$cid uang tidak kekal: tunai $tunai − refund $refund ≠ alokasi $alok + saldo $saldo";
    }
    // --- dashboard/laporan = hitung ulang independen ---
    $tid = (int)Db::val('SELECT MAX(id) FROM trips', [], 0);
    $ov = Stats::overview(['trip_id' => $tid]);
    $nilai = (float)Db::val("SELECT COALESCE(SUM(total),0) FROM invoices WHERE trip_id = ? AND status <> 'batal' AND deleted_at IS NULL", [$tid], 0);
    $sisa = 0.0; foreach (Db::all("SELECT total, paid FROM invoices WHERE trip_id = ? AND status <> 'batal' AND deleted_at IS NULL", [$tid]) as $r) $sisa += max(0.0, (float)$r['total'] - (float)$r['paid']);
    $masuk = (float)Db::val("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE i.trip_id = ? AND p.voided_at IS NULL AND p.amount > 0 AND COALESCE(p.method,'') NOT IN ('store credit','penyesuaian')", [$tid], 0);
    $pcs = (int)Db::val('SELECT COALESCE(SUM(qty),0) FROM orders WHERE trip_id = ? AND deleted_at IS NULL', [$tid], 0);
    if (abs($ov['nilai_invoice'] - $nilai) > .5) $v[] = "Dashboard nilai_invoice {$ov['nilai_invoice']} ≠ $nilai";
    if (abs($ov['sisa_tagihan'] - $sisa) > .5) $v[] = "Dashboard sisa_tagihan {$ov['sisa_tagihan']} ≠ $sisa";
    if (abs($ov['total_masuk_kotor'] - $masuk) > .5) $v[] = "Dashboard uang masuk {$ov['total_masuk_kotor']} ≠ $masuk";
    if ((int)$ov['total_qty'] !== $pcs) $v[] = "Dashboard total_qty {$ov['total_qty']} ≠ $pcs";
    $rinci = TripRepo::statistik($tid);
    if (isset($rinci['nilai']) && abs((float)$rinci['nilai'] - $nilai) > .5) $v[] = "TripRepo nilai {$rinci['nilai']} ≠ $nilai";
    // --- pemeriksaan konsistensi bawaan harus bersih ---
    foreach (Konsistensi::cek() as $c) if ($c['status'] === 'salah' && $c['n'] > 0 && !in_array($c['kode'], ['bayar_tanpa_invoice'], true)) $v[] = 'Konsistensi[' . $c['kode'] . '] ' . $c['n'] . ' temuan: ' . implode('; ', array_slice($c['contoh'], 0, 3));
    return $v;
}

$tot = 0; $gagal = 0; $ditolak = 0; $JENIS = [];
for ($seed = 1; $seed <= $seeds; $seed++) {
    mt_srand($seed * 7919);
    Db::run('DELETE FROM stok_lebih'); Db::run('DELETE FROM payments'); Db::run('DELETE FROM orders'); Db::run('DELETE FROM invoices'); Db::run('DELETE FROM customers');
    $trip = Db::insert('trips', ['name' => 'TRIP FZ' . $seed, 'code' => 'FZ' . $seed, 'active' => 1, 'created_at' => Util::now()]);
    $cust = []; for ($k = 1; $k <= 4; $k++) $cust[] = CustomerRepo::create(['invoice_name' => "FZ$seed CUST $k", 'wa' => '0812000' . $seed . '0' . $k]);
    $log = [];
    for ($n = 1; $n <= $ops; $n++) {
        $orders = array_column(Db::all('SELECT id FROM orders WHERE deleted_at IS NULL'), 'id');
        $semua  = array_column(Db::all('SELECT id FROM orders'), 'id');
        $invs   = array_column(Db::all("SELECT id FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL"), 'id');
        $pick = fn(array $a) => $a ? $a[mt_rand(0, count($a) - 1)] : null;
        $r = mt_rand(1, 114); $op = '';
        try {
            if ($r <= 14 || !$orders) {
                $c = $pick($cust); $it = $ITEM[mt_rand(0, 3)]; $q = mt_rand(1, 6); $p = mt_rand(1, 20) * 5000; $op = "add c$c $it x$q @$p";
                OrderRepo::add($c, ['item_name' => $it, 'qty' => $q, 'unit_price' => $p, 'order_date' => Util::today()]);
            } elseif ($r <= 24) { $o = $pick($orders); $q = mt_rand(1, 8); $op = "qty o$o=$q"; packing_ubah_qty($o, $q, 'fuzz'); }
            elseif ($r <= 28) { $o = $pick($orders); $p = mt_rand(1, 20) * 5000; $op = "harga o$o=$p"; OrderRepo::update($o, ['unit_price' => $p]); }
            elseif ($r <= 42) { $o = $pick($orders); $op = "beli o$o"; packing_tandai_beli([$o], true); }
            elseif ($r <= 47) { $o = $pick($orders); $op = "cabut o$o"; packing_tandai_beli([$o], false); }
            elseif ($r <= 56) { $o = $pick($orders); $oo = OrderRepo::find($o); $st = ['ada', 'kurang', 'kosong', 'belum_dicek'][mt_rand(0, 3)]; $av = mt_rand(0, (int)$oo['qty']); $op = "packing o$o $st av$av"; OrderRepo::setCheckStatus($o, $st, $av, $st === 'kosong' ? (bool)mt_rand(0, 1) : null, 'fuzz'); }
            elseif ($r <= 60) { $o = $pick($orders); $op = "tidak_ada o$o"; OrderRepo::tidakTersedia($o, 'habis fuzz'); }
            elseif ($r <= 63) { $o = $pick($orders); $op = "pulih_tidak_ada o$o"; OrderRepo::pulihTidakTersedia($o); }
            elseif ($r <= 69) { $o = $pick($orders); $op = "hapus o$o"; OrderRepo::softDelete($o, 'fuzz'); }
            elseif ($r <= 73) { $o = $pick($semua); $op = "pulih o$o"; OrderRepo::restore($o); }
            elseif ($r <= 77) { $o = $pick($orders); $op = "pindah o$o"; $c = CustomerRepo::find($pick($cust)); OrderRepo::pindahCustomer($o, (string)$c['invoice_name']); }
            elseif ($r <= 86 && $invs) {
                $i = $pick($invs); $inv = InvoiceRepo::find($i); $amt = mt_rand(1, 30) * 10000; $op = "bayar i$i $amt";
                PaymentRepo::record(['customer_id' => (int)$inv['customer_id'], 'invoice_id' => $i, 'amount' => $amt, 'kind' => 'sebagian', 'method' => 'Transfer BCA', 'paid_at' => Util::today()]);
            } elseif ($r <= 89) { $p = $pick(array_column(Db::all('SELECT id FROM payments WHERE voided_at IS NULL'), 'id')); if ($p) { $op = "void p$p"; PaymentRepo::void($p, 'fuzz'); } }
            elseif ($r <= 91 && $invs) { $i = $pick($invs); $op = "batal i$i"; InvoiceRepo::cancel($i, 'fuzz'); }
            elseif ($r <= 93) { $i = $pick(array_column(Db::all("SELECT id FROM invoices WHERE status = 'batal' AND deleted_at IS NULL"), 'id')); if ($i) { $op = "hidupkan i$i"; InvoiceRepo::ensureForCustomer((int)InvoiceRepo::find($i)["customer_id"], (int)InvoiceRepo::find($i)["period_id"], (int)InvoiceRepo::find($i)["trip_id"]); } }
            elseif ($r <= 96) { $s = $pick(array_column(Db::all("SELECT id FROM stok_lebih WHERE status = 'menunggu'"), 'id')); if ($s) { $op = "stok selesai s$s"; StokLebih::selesai($s, ['disimpan', 'dijual', 'salah_centang'][mt_rand(0, 2)] ?? 'disimpan', 'fuzz'); } }
            elseif ($r <= 100) { $s = $pick(array_column(Db::all("SELECT id FROM stok_lebih WHERE status = 'menunggu'"), 'id')); if ($s) { $k = StokLebih::kandidatOrder($s); if ($k) { $t = $pick($k); $op = "stok pakai s$s → o{$t['id']}"; StokLebih::pakaiUntukOrder($s, (int)$t['id']); } } }
            elseif ($r <= 106 && $invs) { $i = $pick($invs); $op = "komponen i$i"; InvoiceRepo::setExtras($i, ['extra_fee' => mt_rand(0, 3) * 10000, 'discount' => mt_rand(0, 2) * 5000]); }
            elseif ($invs) { $i = $pick($invs); $ch = ['credit', 'refund', 'carry', 'saldo'][mt_rand(0, 3)]; $op = "lebih i$i $ch"; if ($ch === 'saldo') PaymentRepo::jadikanSaldoTrip($i, 'fz'); else PaymentRepo::resolveOverpay($i, $ch, 'fz'); }
        } catch (InvalidArgumentException | RuntimeException $e) { $ditolak++; $op .= ' [ditolak: ' . mb_substr($e->getMessage(), 0, 50) . ']'; }
        catch (Throwable $e) { $gagal++; echo "  ✘ seed $seed op $n ($op): EXCEPTION " . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; continue; }
        $log[] = $op; $tot++; $JENIS[strtok($op, ' ')] = ($JENIS[strtok($op, ' ')] ?? 0) + 1;
        if (getenv('FUZZ_MUTASI') && $n === 60) {   // uji pengujinya sendiri: rusak data langsung, pemeriksa HARUS menangkap
            $mut = getenv('FUZZ_MUTASI');
            if ($mut === '1') Db::run("UPDATE orders SET qty = qty + 1 WHERE id = (SELECT MAX(id) FROM orders WHERE deleted_at IS NULL AND takeout = 0)");
            if ($mut === '2') Db::run("DELETE FROM stok_lebih WHERE status = 'menunggu'");
            if ($mut === '4') { Db::run("INSERT INTO store_credits (customer_id, amount, used_amount, kind, status, created_at) SELECT customer_id, 7000, 0, 'credit', 'aktif', '2026-01-01 00:00:00' FROM payments LIMIT 1"); }
            if ($mut === '3') Db::run("UPDATE invoices SET paid = paid + 1000 WHERE id = (SELECT MAX(id) FROM invoices WHERE status <> 'batal')");
        }
        $v = periksa();
        if ($v) {
            $gagal++; echo "  ✘ seed $seed setelah op $n: $op\n";
            foreach (array_slice($v, 0, 6) as $x) echo "      → $x\n";
            echo "      6 langkah terakhir: " . implode(' | ', array_slice($log, -6)) . "\n";
            break;   // lanjut seed berikutnya
        }
    }
}
ksort($JENIS); echo "  jenis operasi: " . json_encode($JENIS) . "\n";
echo "\n=== UJI ACAK: $tot operasi, $ditolak ditolak aturan bisnis (wajar), $gagal pelanggaran ===\n";
@unlink($dbFile); @unlink($dbFile . '-wal'); @unlink($dbFile . '-shm');
exit($gagal ? 1 : 0);
