<?php
/**
 * v1.7.9: Packing & Daftar Belanja mengikuti BUKU TRIP yang dibuka (TripKerja), bukan periode.
 * Periode hanya penyaring tambahan (0 = seluruh periode dalam trip itu), jadi barang trip lain tidak ikut tampil.
 * Mengembalikan [potongan SQL, argumen] untuk tabel orders dengan alias $a.
 */
function packing_scope(int $periodId, string $a = 'o', ?int $tripId = null): array
{
    $sql = $a . '.trip_id = ?'; $args = [$tripId ?? TripKerja::id()];
    if ($a === 'o' || $a === 'orders') {
        $sql .= ' AND EXISTS (SELECT 1 FROM invoices pi WHERE pi.id = ' . $a . '.invoice_id AND pi.trip_id = ' . $a . '.trip_id)';
    }
    if ($periodId > 0) { $sql .= ' AND ' . $a . '.period_id = ?'; $args[] = $periodId; }
    return [$sql, $args];
}

function act_packing_index(): void
{
    $periodId = (int)Util::get('period_id', 0);   // 0 = seluruh periode dalam trip yang dibuka
    $status = (string)Util::get('status', '');
    $q = trim((string)Util::get('q', ''));

    [$wScope, $aScope] = packing_scope($periodId, 'i');
    $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', $wScope]; $a = $aScope;
    $w[] = "EXISTS (SELECT 1 FROM orders op WHERE op.invoice_id = i.id AND op.deleted_at IS NULL AND op.trip_id = i.trip_id)";
    // v30 #15: cari juga NAMA BARANG (sebagian kata, huruf besar/kecil sama saja) — invoice yang memuat barang itu saja
    $like = '%' . strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $cariBarang = '';
    if ($q !== '') {
        $w[] = "(LOWER(c.invoice_name) LIKE ? ESCAPE '!' OR LOWER(i.number) LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM orders xb WHERE xb.invoice_id = i.id AND xb.deleted_at IS NULL AND xb.trip_id = i.trip_id AND LOWER(xb.item_name) LIKE ? ESCAPE '!'))";
        array_push($a, $like, $like, $like);
        $cariBarang = "(SELECT MIN(COALESCE(NULLIF(xu.urut,0), xu.id)) FROM orders xu WHERE xu.invoice_id = i.id AND xu.deleted_at IS NULL AND xu.trip_id = i.trip_id AND LOWER(xu.item_name) LIKE ? ESCAPE '!')";   // parameter terikat (aman)
    }
    if ($status !== '') { $w[] = 'EXISTS (SELECT 1 FROM orders x WHERE x.invoice_id = i.id AND x.deleted_at IS NULL AND x.trip_id = i.trip_id AND x.status = ?)'; $a[] = $status; }
    // per halaman 30 invoice supaya periode besar (ribuan barang) tetap ringan dibuka di HP
    $per = 30; $page = max(1, (int)Util::get('page', 1));
    $total = (int)Db::val('SELECT COUNT(*) FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE ' . implode(' AND ', $w), $a, 0);
    // mencari barang: urut sesuai urutan input barang itu (yang diinput duluan di atas); selain itu terbaru dulu
    $invoices = Db::all('SELECT i.*, c.invoice_name, c.real_name, c.wa, c.prio_rank, c.prio_tier FROM invoices i JOIN customers c ON c.id = i.customer_id
                         WHERE ' . implode(' AND ', $w) . ' ORDER BY ' . ($cariBarang !== '' ? '(' . $cariBarang . ' IS NULL), ' . $cariBarang . ' ASC, i.id DESC' : 'i.id DESC')
                         . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $cariBarang !== '' ? array_merge($a, [$like, $like]) : $a);
    // barang semua invoice di halaman ini diambil sekali jalan (bukan satu query per invoice)
    $ids = array_map(fn($i) => (int)$i['id'], $invoices);
    $items = []; $hadiahMap = [];
    $fotoMap = ($ids && class_exists('PackingFoto')) ? PackingFoto::untukBanyakInvoice($ids) : [];
    if ($ids) {
        $in = implode(',', $ids);
        foreach (Db::all("SELECT o.* FROM orders o JOIN invoices pi ON pi.id = o.invoice_id
                          WHERE o.invoice_id IN ($in) AND o.deleted_at IS NULL AND o.trip_id = pi.trip_id
                          ORDER BY COALESCE(o.rs,0), " . OrderRepo::urutSql('o')) as $o) $items[(int)$o['invoice_id']][] = $o;   // v30: urutan input
        // v29: hadiah barang dari voucher — ikut dikemas, tidak masuk daftar belanja & tidak mengubah tagihan
        try {
            foreach (Db::all("SELECT c.invoice_id, v.name, v.hadiah_nama, v.hadiah_foto FROM voucher_claims c JOIN vouchers v ON v.id = c.voucher_id
                              WHERE c.invoice_id IN ($in) AND c.status IN ('terpakai','selesai') AND v.tipe = 'hadiah' ORDER BY c.id") as $h) $hadiahMap[(int)$h['invoice_id']][] = $h;
        } catch (Throwable $e) { /* kolom belum ada sebelum migrasi */ }
    }
    $qKecil = mb_strtolower($q);
    foreach ($invoices as &$inv) {
        $semua = $items[(int)$inv['id']] ?? [];
        // v30 #15: tandai barang yang cocok dengan pencarian → tampil paling atas & disorot (urutan input tetap)
        $inv['cocok'] = 0;
        if ($q !== '') {
            foreach ($semua as &$o) { $o['cocok'] = str_contains(mb_strtolower((string)$o['item_name']), $qKecil); if ($o['cocok']) $inv['cocok']++; }
            unset($o);
            if ($inv['cocok']) { $cok = array_values(array_filter($semua, fn($o) => $o['cocok'])); $lain = array_values(array_filter($semua, fn($o) => !$o['cocok'])); $semua = array_merge($cok, $lain); }
        }
        $inv['items'] = $status !== '' ? array_values(array_filter($semua, fn($o) => $o['status'] === $status)) : $semua;
        $inv['belum'] = count(array_filter($semua, fn($o) => $o['status'] === 'belum_dicek'));
        $inv['siap'] = count(array_filter($semua, fn($o) => !empty($o['prepared_at'])));
        $inv['jml'] = count($semua);
        $inv['overpay'] = max(0, Util::idr((float)$inv['paid'] - (float)$inv['total']));
        $inv['packing_photos'] = $fotoMap[(int)$inv['id']] ?? [];
        $inv['hadiah'] = $hadiahMap[(int)$inv['id']] ?? [];
    }
    unset($inv);

    [$wRing, $aRing] = packing_scope($periodId, 'o');
    // ringkasan barang yang dicari, di SEMUA invoice yang cocok (bukan hanya halaman ini)
    $cariRingkas = null;
    if ($q !== '') {
        [$wB, $aB] = packing_scope($periodId, 'i');
        $cariRingkas = Db::first("SELECT COUNT(*) AS baris, COALESCE(SUM(o.qty),0) AS pcs, COUNT(DISTINCT o.invoice_id) AS inv,
                SUM(CASE WHEN o.status='ada' THEN 1 ELSE 0 END) AS ada, SUM(CASE WHEN o.status='kurang' THEN 1 ELSE 0 END) AS kurang,
                SUM(CASE WHEN o.status='kosong' THEN 1 ELSE 0 END) AS kosong, SUM(CASE WHEN o.status='belum_dicek' THEN 1 ELSE 0 END) AS belum
            FROM orders o JOIN invoices i ON i.id = o.invoice_id
            WHERE o.deleted_at IS NULL AND i.deleted_at IS NULL AND i.status <> 'batal' AND o.trip_id = i.trip_id AND $wB AND LOWER(o.item_name) LIKE ? ESCAPE '!'", array_merge($aB, [$like]));
        if ((int)($cariRingkas['baris'] ?? 0) === 0) $cariRingkas = null;
    }
    View::render('packing/index', [
        'cariRingkas' => $cariRingkas,
        'invoices' => $invoices, 'periods' => Periods::listRecent(20), 'periodId' => $periodId,
        'status' => $status, 'q' => $q, 'page' => $page, 'per' => $per, 'total' => $total,
        // Order sudah menyimpan period_id sendiri, jadi ringkasan ini tidak perlu
        // menyambung tabel invoice — kalau disambung, database menyapu SELURUH tabel order.
        'ringkas' => Db::first("SELECT
            SUM(CASE WHEN o.status='belum_dicek' THEN 1 ELSE 0 END) AS belum,
            SUM(CASE WHEN o.status='ada' THEN 1 ELSE 0 END) AS ada,
            SUM(CASE WHEN o.status='kurang' THEN 1 ELSE 0 END) AS kurang,
            SUM(CASE WHEN o.status='kosong' THEN 1 ELSE 0 END) AS kosong
            FROM orders o WHERE o.deleted_at IS NULL AND " . $wRing, $aRing),
    ], 'Persiapan Packing');
}

/**
 * Simpan hasil pemeriksaan satu barang.
 *
 * Saat packing sedang ramai, tiap ketukan tambahan terasa. Karena itu halaman packing
 * memakai tiga tombol (ADA / KURANG / KOSONG) yang langsung menyimpan lewat fetch:
 * satu ketukan = tersimpan, tanpa memilih dropdown lalu menekan "Simpan".
 * Versi form biasa tetap dipertahankan supaya halaman tetap jalan bila JavaScript mati.
 */
function act_packing_check(): void
{
    if (!Util::isPost()) Util::redirect(url('packing'));
    $id = (int)Util::post('order_id', 0);
    $status = (string)Util::post('status', 'belum_dicek');
    $qty = Util::post('qty_available', null);
    $takeout = Util::post('takeout', null);
    $ajax = Util::post('ajax') === '1';
    try {
        $r = OrderRepo::setCheckStatus($id, $status,
            $qty === null || $qty === '' ? null : (int)$qty,
            $takeout === null || $takeout === '' ? null : ($takeout === '1' || $takeout === 'ya'),
            (string)Util::post('reason', ''));

        if ($ajax) {
            $inv = $r['invoice'];
            $belum = (int)Db::val("SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL AND status = 'belum_dicek'", [(int)$inv['id']], 0);
            [$wR, $aR] = packing_scope((int)Util::post('period_id', 0), 'orders', (int)($r['order']['trip_id'] ?? 0));
            $ring = Db::first("SELECT
                SUM(CASE WHEN status='belum_dicek' THEN 1 ELSE 0 END) AS belum,
                SUM(CASE WHEN status='ada' THEN 1 ELSE 0 END) AS ada,
                SUM(CASE WHEN status='kurang' THEN 1 ELSE 0 END) AS kurang,
                SUM(CASE WHEN status='kosong' THEN 1 ELSE 0 END) AS kosong
                FROM orders WHERE deleted_at IS NULL AND " . $wR, $aR);
            Util::json(['ok' => true,
                'status'    => (string)$r['order']['status'],
                'label'     => Util::statusLabel((string)$r['order']['status']),
                'badge'     => Util::statusBadge((string)$r['order']['status']),
                'ditagih'   => (int)InvoiceRepo::billedQty($r['order']),
                'subtotal'  => rp($r['order']['subtotal']),
                'takeout'   => (int)$r['order']['takeout'],
                'oleh'      => (string)$r['order']['checked_by'],
                'waktu'     => Util::fmtDateTime((string)$r['order']['checked_at']),
                'invoice'   => ['id' => (int)$inv['id'], 'total' => rp($inv['total']), 'dibayar' => rp($inv['paid']),
                                'sisa' => rp($inv['balance']), 'belum' => $belum],
                'overpay'   => $r['overpay'] > 0 ? rp($r['overpay']) : '',
                'ringkas'   => ['belum' => (int)($ring['belum'] ?? 0), 'ada' => (int)($ring['ada'] ?? 0),
                                'kurang' => (int)($ring['kurang'] ?? 0), 'kosong' => (int)($ring['kosong'] ?? 0)],
            ]);
        }

        $msg = 'Status barang diperbarui. Invoice ' . e($r['invoice']['number']) . ' dihitung ulang: total ' . rp($r['invoice']['total']) . '.';
        if ($r['overpay'] > 0) $msg .= ' <b>Kelebihan pembayaran ' . rp($r['overpay']) . '</b> — tentukan saldo lebih bayar (otomatis ke batch berikutnya) atau refund transfer di halaman invoice.';
        Util::flash('ok', $msg);
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('packing'));
}

function act_packing_bulk(): void
{
    if (!Util::isPost()) Util::redirect(url('packing'));
    $ids = (array)($_POST['order_ids'] ?? []);
    // invoice yang sudah final cukup direvisi sekali, bukan sekali per barang
    $n = OrderRepo::tandaiBanyak(array_map('intval', $ids), 'ada');
    Util::flash('ok', $n . ' barang ditandai "Ada".');
    Util::back(url('packing'));
}

/* ---------------- DAFTAR BELANJA DI NEGARA TUJUAN ---------------- */

/**
 * Daftar belanja: semua barang yang harus dibeli, digabung per nama barang
 * supaya sekali ambil bisa langsung untuk beberapa customer.
 * Dibuat untuk dipakai sambil jalan di toko lewat HP: satu ketukan = tersimpan,
 * tanpa tombol konfirmasi.
 */
function act_packing_belanja(): void
{
    $periodId = (int)Util::get('period_id', 0);   // 0 = seluruh periode dalam trip yang dibuka
    $tampil = (string)Util::get('tampil', 'belum');     // belum | semua | sudah
    $q = trim((string)Util::get('q', ''));
    // v1.7.13: filter "siapa & kapan mencentang" untuk memeriksa miskom dengan pembelanja
    $fOleh = trim((string)Util::get('oleh', ''));
    $fDari = trim((string)Util::get('dari', ''));
    $fSampai = trim((string)Util::get('sampai', ''));
    // v1.7.4: urutan daftar — 'input' = sesuai urutan barang dimasukkan ke sistem (rute market), 'az' = abjad. Pilihan diingat.
    $urut = (string)Util::get('urut', '');
    if (!in_array($urut, ['input', 'az'], true)) $urut = (string)($_COOKIE['belanja_urut'] ?? 'input');
    if (!in_array($urut, ['input', 'az'], true)) $urut = 'input';
    if ((string)Util::get('urut', '') === $urut && !headers_sent()) {
        @setcookie('belanja_urut', $urut, ['expires' => time() + 86400 * 365, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }

    [$wScope, $aScope] = packing_scope($periodId, 'o');
    // v1.7.13: barang "tidak tersedia" tetap tampil (abu-abu, bisa dikembalikan) walau sudah tidak ditagih
    $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', 'o.deleted_at IS NULL', $wScope, 'o.trip_id = i.trip_id', '(o.takeout = 0 OR o.tidak_ada = 1)', 'COALESCE(o.rs, 0) = 0'];   // v1.9.0: Ready Stock tidak ikut dibelanjakan
    $a = $aScope;
    if ($q !== '') { $w[] = '(LOWER(o.item_name) LIKE ? OR LOWER(c.invoice_name) LIKE ?)'; $a[] = '%' . mb_strtolower($q) . '%'; $a[] = '%' . mb_strtolower($q) . '%'; }
    if ($tampil === 'belum') { $w[] = 'o.tidak_ada = 0'; $w[] = Belanja::belumSql('o'); }
    if ($tampil === 'sudah') { $w[] = 'o.tidak_ada = 0'; $w[] = Belanja::sudahSql('o'); }
    if ($tampil === 'tidak_ada') $w[] = 'o.tidak_ada = 1';
    if ($fOleh !== '' || $fDari !== '' || $fSampai !== '') {
        $w[] = 'o.tidak_ada = 0'; $w[] = 'o.bought_at IS NOT NULL';
        if ($fOleh !== '') { $w[] = 'o.bought_by = ?'; $a[] = $fOleh; }
        if ($fDari !== '') { $w[] = 'o.bought_at >= ?'; $a[] = BelanjaLog::waktu($fDari, false); }
        if ($fSampai !== '') { $w[] = 'o.bought_at <= ?'; $a[] = BelanjaLog::waktu($fSampai, true); }
    }

    $items = Db::all('SELECT o.id, o.item_name, o.qty, o.unit_price, o.notes, o.bought_at, o.bought_by, o.bought_qty, o.status, o.created_at,
                             o.tidak_ada, o.tidak_ada_at, o.tidak_ada_by, o.takeout_reason,
                             c.invoice_name, c.prio_rank, c.prio_tier, i.number AS invoice_number
                      FROM orders o
                      JOIN invoices i ON i.id = o.invoice_id
                      JOIN customers c ON c.id = o.customer_id
                      WHERE ' . implode(' AND ', $w) . '
                      ORDER BY ' . ($urut === 'az' ? 'LOWER(o.item_name) ASC, ' . OrderRepo::urutSql('o') : OrderRepo::urutSql('o')), $a);   // v30: barang sama → yang diinput duluan di atas (adil saat stok kurang)

    /* Gabungkan per nama barang.
       Yang dihitung bukan cuma jumlah baris, tetapi jumlah KEPING (pcs) — karena
       angka yang dicari sambil berdiri di depan rak adalah "berapa buah yang harus
       diambil", bukan "berapa customer yang pesan". */
    $grup = [];
    foreach ($items as $it) {
        $kunci = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$it['item_name'])));
        if (!isset($grup[$kunci])) {
            $grup[$kunci] = ['nama' => trim((string)$it['item_name']), 'qty' => 0, 'baris' => [], 'baris_ta' => [], 'hari' => substr((string)$it['created_at'], 0, 10),
                             'sudah' => 0, 'qty_sudah' => 0, 'qty_belum' => 0,
                             'belum_dicek' => 0, 'harga' => (float)$it['unit_price']];
        }
        if (!empty($it['tidak_ada'])) { $grup[$kunci]['baris_ta'][] = $it; continue; }   // tidak ikut hitungan pcs
        $pcs = max(1, (int)$it['qty']);
        $grup[$kunci]['qty'] += $pcs;
        // v1.7.11: barang yang dibeli sebagian dihitung per keping — sisanya tetap muncul sebagai "kurang N pcs"
        $it['pcs_sudah'] = Belanja::pcsSudah($it); $it['pcs_belum'] = Belanja::pcsBelum($it);
        $it['penuh'] = Belanja::penuh($it); $it['lebih'] = Belanja::lebih($it);
        if ($it['penuh']) $grup[$kunci]['sudah']++;
        $grup[$kunci]['qty_sudah'] += $it['pcs_sudah'];
        $grup[$kunci]['qty_belum'] += $it['pcs_belum'];
        if ((string)$it['status'] === 'belum_dicek') $grup[$kunci]['belum_dicek']++;
        $grup[$kunci]['baris'][] = $it;
    }
    $grup = array_values($grup);
    // v1.9.3: daftar dipecah per 80 barang (sebelumnya SEMUA ditampilkan sekaligus: 10.000 baris = puluhan MB memori & halaman sangat berat)
    $totalGrup = count($grup);
    $perHal = 80;
    $halGrup = max(1, (int)Util::get('page', 1));
    $halGrupMaks = max(1, (int)ceil($totalGrup / $perHal));
    $halGrup = min($halGrup, $halGrupMaks);
    $grup = array_slice($grup, ($halGrup - 1) * $perHal, $perHal);
    // v1.7.12: pilihan "Beli lebih?" per barang (per trip) + isi ecer per pack yang sudah dikenal (satu query untuk seluruh halaman)
    $tripBL = TripKerja::id();
    $blMap = [];
    foreach (Db::all('SELECT * FROM beli_lebih WHERE trip_id = ?', [$tripBL]) as $b) $blMap[(string)$b['item_key']] = $b;
    $isiMap = [];
    if ($grup) {
        $kunciHal = array_values(array_unique(array_map(fn($g) => StokFisik::kunci((string)$g['nama']), $grup)));
        foreach (array_chunk($kunciHal, 200) as $pot) {
            $ph = implode(',', array_fill(0, count($pot), '?'));
            foreach (Db::all("SELECT name_norm, isi_per_pack FROM stok_fisik WHERE name_norm IN ($ph) AND isi_per_pack > 0 ORDER BY updated_at ASC, id ASC", $pot) as $x) $isiMap[(string)$x['name_norm']] = (int)$x['isi_per_pack'];   // yang terbaru menimpa
        }
    }
    foreach ($grup as &$gg) {
        $kk = StokFisik::kunci((string)$gg['nama']);
        $gg['bl'] = $blMap[$kk] ?? null;
        $gg['isi_dikenal'] = $gg['bl']['isi_per_pack'] ?? ($isiMap[$kk] ?? null);
    }
    unset($gg);

    // ringkasan seluruh periode (tidak ikut filter tampil/cari)
    // pcs_belum = jumlah keping yang benar-benar masih harus dibeli — angka inilah
    // yang dipajang besar di samping judul, karena itu yang dicari sambil belanja.
    $ring = Belanja::ringkasan('orders o', "o.deleted_at IS NULL AND o.takeout = 0 AND " . $wScope, $aScope, 'o');
    $nTa = (int)Db::val("SELECT COUNT(*) FROM orders o JOIN invoices i ON i.id = o.invoice_id WHERE o.deleted_at IS NULL AND o.tidak_ada = 1 AND i.deleted_at IS NULL AND i.status <> 'batal' AND " . $wScope, $aScope, 0);

    // v1.9.2: NILAI RUPIAH yang belum terbeli (harga jual ke customer × pcs yang masih harus dibeli), dirinci per customer & per barang.
    // Mengikuti seluruh periode / trip yang dibuka (tidak ikut filter tampil / cari) — sama dengan angka ringkasan di atas.
    $pb = Belanja::pcsBelumSql('o');
    $dasarRinci = " FROM orders o JOIN invoices i ON i.id = o.invoice_id JOIN customers c ON c.id = o.customer_id
                    WHERE o.deleted_at IS NULL AND o.takeout = 0 AND COALESCE(o.rs, 0) = 0 AND i.deleted_at IS NULL AND i.status <> 'batal' AND o.trip_id = i.trip_id AND " . $wScope;
    $rinciCust = Db::all("SELECT c.id AS cid, c.invoice_name, SUM($pb) AS pcs, SUM($pb * o.unit_price) AS nilai" . $dasarRinci . " GROUP BY c.id, c.invoice_name HAVING SUM($pb) > 0 ORDER BY nilai DESC, c.invoice_name LIMIT 12", $aScope);
    $rinciBarang = Db::all("SELECT MIN(o.item_name) AS nama, SUM($pb) AS pcs, SUM($pb * o.unit_price) AS nilai, COUNT(DISTINCT o.customer_id) AS jml_cust" . $dasarRinci . " GROUP BY LOWER(TRIM(o.item_name)) HAVING SUM($pb) > 0 ORDER BY nilai DESC, nama LIMIT 12", $aScope);

    // v40: Estimasi Modal Valas & HPP yang masih dibutuhkan untuk barang yang belum dibeli (berdasarkan catatan harga asli di Kalkulator)
    $estModal = ['ccy' => 'JPY', 'valas_belum' => 0.0, 'hpp_belum' => 0.0, 'jml_cocok' => 0, 'saldo_pocket' => 0.0];
    try {
        if (!function_exists('kalkulator_deteksi_ccy')) require_once APP_PATH . '/modules/kalkulator.php';
        $tripObj = $tripBL > 0 ? TripRepo::find($tripBL) : null;
        $ccyBL = kalkulator_deteksi_ccy($tripObj);
        $estModal['ccy'] = $ccyBL;
        $pkSaldo = PocketRepo::saldoPada($ccyBL);
        $estModal['saldo_pocket'] = (float)($pkSaldo['saldo'] ?? 0);
        $kalkMap = [];
        foreach (Db::all('SELECT item_name, valas_price, hpp_unit, mode_unit, isi_pack, ada_order FROM kalkulator_items WHERE trip_id = ? ORDER BY ada_order DESC, id DESC', [$tripBL]) as $ki) {
            $k = mb_strtolower(trim((string)$ki['item_name']));
            if ($k !== '' && !isset($kalkMap[$k])) $kalkMap[$k] = $ki;
        }
        if ($kalkMap) {
            foreach (Db::all("SELECT o.item_name, SUM($pb) AS pcs_sisa" . $dasarRinci . " GROUP BY LOWER(TRIM(o.item_name)) HAVING SUM($pb) > 0", $aScope) as $ob) {
                $k = mb_strtolower(trim((string)$ob['item_name']));
                if (isset($kalkMap[$k])) {
                    $ki = $kalkMap[$k];
                    $pcsSisa = (int)$ob['pcs_sisa'];
                    $isiP = max(1, (int)($ki['isi_pack'] ?? 1));
                    $valasPerUnit = ($ki['mode_unit'] ?? 'pcs') === 'ecer' ? ((float)$ki['valas_price'] / $isiP) : (float)$ki['valas_price'];
                    $estModal['valas_belum'] += $pcsSisa * $valasPerUnit;
                    $estModal['hpp_belum']   += $pcsSisa * (float)($ki['hpp_unit'] ?? 0);
                    $estModal['jml_cocok']++;
                }
            }
        }
    } catch (Throwable $e) {}

    View::render('packing/belanja', [
        'nTa' => $nTa, 'pelaku' => BelanjaLog::pelaku($tripBL), 'fOleh' => $fOleh, 'fDari' => $fDari, 'fSampai' => $fSampai,
        'estModal' => $estModal,
        'user' => Auth::username(),
        'grup' => $grup, 'totalGrup' => $totalGrup, 'halGrup' => $halGrup, 'halGrupMaks' => $halGrupMaks, 'periods' => Periods::listRecent(20), 'periodId' => $periodId,
        'tampil' => $tampil, 'q' => $q, 'urut' => $urut,
        'ring' => $ring, 'rinciCust' => $rinciCust, 'rinciBarang' => $rinciBarang,
        'lebihMenunggu' => StokLebih::jumlahMenunggu(TripKerja::id()), 'tripBL' => $tripBL,
    ], 'Daftar Belanja');
}

/**
 * Tandai barang sudah / belum dibeli (inti dari act_packing_beli, dipisah supaya bisa diuji).
 * Menandai "sudah dibeli" = SEMUA pcs barang itu terbeli (bought_qty = qty). Barang yang sebelumnya
 * baru dibeli sebagian (qty dinaikkan sesudah dibeli) jadi penuh lagi. Mencabut tanda = nol.
 * Kembali: jumlah barang aktif yang diproses.
 */
function packing_tandai_beli(array $ids, bool $beli): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return 0;
    $n = 0; $berubah = [];
    Db::transaction(function () use ($ids, $beli, &$n, &$berubah) {
        $t = Util::now();
        foreach (array_chunk($ids, 500) as $pot) {
            $in = implode(',', $pot);
            // v1.7.13: keadaan SEBELUM diubah — untuk riwayat (siapa mencentang / mencabut apa)
            foreach (Db::all("SELECT * FROM orders WHERE id IN ($in) AND deleted_at IS NULL AND tidak_ada = 0") as $r) {
                if ($beli ? (Belanja::butuh($r) > 0 && !Belanja::penuh($r)) : !empty($r['bought_at'])) $berubah[] = $r;
            }
            if ($beli) {
                // dua langkah terpisah: MySQL membaca nilai kolom yang BARU diubah pada SET berikutnya, SQLite tidak
                // v1.9.2: "semua pcs yang DIBUTUHKAN" (Belanja::butuhSql) — barang yang di Packing ditandai kurang / kosong ikut aturannya
                $b = Belanja::butuhSql('orders');
                Db::run("UPDATE orders SET bought_at = ?, bought_by = ?, updated_at = ? WHERE id IN ($in) AND deleted_at IS NULL AND tidak_ada = 0
                         AND $b > 0 AND (bought_at IS NULL OR COALESCE(bought_qty, qty) < $b)", [$t, Auth::username(), $t]);
                Db::run("UPDATE orders SET bought_qty = $b WHERE id IN ($in) AND deleted_at IS NULL AND tidak_ada = 0 AND bought_at IS NOT NULL
                         AND $b > 0 AND (bought_qty IS NULL OR bought_qty < $b)");
            } else {
                Db::run("UPDATE orders SET bought_at = NULL, bought_by = NULL, bought_qty = NULL, updated_at = ? WHERE id IN ($in) AND deleted_at IS NULL AND tidak_ada = 0", [$t]);
            }
            $n += (int)Db::val("SELECT COUNT(*) FROM orders WHERE id IN ($in) AND deleted_at IS NULL AND tidak_ada = 0", [], 0);
        }
    });
    foreach ($berubah as $r) {
        $q = Belanja::butuh($r);
        $beliSebelum = Belanja::pcsSudah($r);
        $beli ? BelanjaLog::catat($r, 'centang', $beliSebelum, $q, $beliSebelum > 0 ? 'dilengkapi dari ' . $beliSebelum . ' pcs' : '')
              : BelanjaLog::catat($r, 'cabut', $beliSebelum, 0, !empty($r['bought_by']) ? 'centang sebelumnya oleh ' . $r['bought_by'] : '');
    }
    if ($n) Audit::log($beli ? 'belanja_dibeli' : 'belanja_batal_dibeli', 'order', mb_substr(implode(',', $ids), 0, 60), null, null, $n . ' barang');
    if (!$beli) StokLebih::sinkron($ids);   // tanda dibeli dicabut → catatan stok lebih barang itu ikut dibersihkan
    return $n;
}

/**
 * Tandai satu barang sudah / belum dibeli.
 * Dipanggil lewat fetch() dari daftar belanja (balasan JSON, tanpa pindah halaman),
 * tetapi tetap bekerja sebagai form biasa bila JavaScript mati.
 */
function act_packing_beli(): void
{
    if (!Util::isPost()) Util::redirect(url('packing/belanja'));
    // daftar id dikirim sebagai SATU field JSON (tidak terpotong batas max_input_vars hosting)
    $json = json_decode((string)Util::post('order_ids_json', ''), true);
    $ids  = is_array($json) ? array_map('intval', $json) : (isset($_POST['order_ids']) ? array_map('intval', (array)$_POST['order_ids']) : []);
    if (!$ids) $ids = [(int)Util::post('order_id', 0)];
    $ids  = array_values(array_unique(array_filter($ids)));
    $beli = (string)Util::post('beli', '1') === '1';

    $n = packing_tandai_beli($ids, $beli);

    if (Util::post('ajax') === '1') {
        // ringkasan mengikuti trip barang yang baru diubah (bukan trip yang kebetulan dibuka di sesi lain)
        $tripBarang = $ids ? (int)Db::val('SELECT trip_id FROM orders WHERE id = ?', [(int)$ids[0]], 0) : TripKerja::id();
        [$wR, $aR] = packing_scope((int)Util::post('period_id', 0), 'o', $tripBarang);
        $ring = Belanja::ringkasan('orders o', 'o.deleted_at IS NULL AND o.takeout = 0 AND ' . $wR, $aR, 'o');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'jumlah' => $n, 'beli' => $beli,
                          'sudah' => $ring['sudah'], 'total' => $ring['total'],
                          'pcs' => $ring['pcs'], 'pcs_sudah' => $ring['pcs_sudah'],
                          'pcs_belum' => $ring['pcs_belum'],
                          'nilai' => $ring['nilai'], 'nilai_sudah' => $ring['nilai_sudah'], 'nilai_belum' => $ring['nilai_belum']]);
        exit;
    }
    Util::flash('ok', $n . ' barang ditandai ' . ($beli ? 'sudah dibeli' : 'belum dibeli') . '.');
    Util::back(url('packing/belanja'));
}

/**
 * Ubah jumlah pcs satu baris langsung dari Daftar Belanja.
 *
 * Kebutuhannya nyata di toko: kuota barang ternyata dibatasi, atau stoknya tinggal
 * sedikit, jadi jumlah yang dibeli untuk satu customer perlu diturunkan saat itu juga.
 * Menurunkan qty di sini otomatis memperkecil tagihan invoice customer tersebut.
 */
/** Ubah jumlah barang dari Daftar belanja. Dipisah dari endpoint supaya bisa diuji; mengembalikan baris order terbaru. */
function packing_ubah_qty(int $id, int $qty, string $alasan = ''): array
{
    OrderRepo::update($id, ['qty' => $qty, '_alasan' => $alasan]);
    // qty_available/billed_qty ikut menyesuaikan supaya invoice tidak menagih lebih dari yang dibeli
    $baru = OrderRepo::find($id);
    if ((int)$baru['billed_qty'] > $qty || (string)$baru['status'] === 'belum_dicek') {
        Db::update('orders', ['billed_qty' => $qty, 'qty_available' => min((int)$baru['qty_available'], $qty),
                              'subtotal' => Util::idr($qty * (float)$baru['unit_price'])], 'id = :id', ['id' => $id]);
        InvoiceRepo::recalc((int)$baru['invoice_id']);
        $baru = OrderRepo::find($id);
    }
    return $baru;
}

function act_packing_qty(): void
{
    if (!Util::isPost()) Util::redirect(url('packing/belanja'));
    $id  = (int)Util::post('order_id', 0);
    $qty = (int)Util::parseNum(Util::post('qty', 0));
    $ajax = Util::post('ajax') === '1';
    try {
        $o = OrderRepo::find($id);
        if (!$o) throw new RuntimeException('Barang tidak ditemukan.');
        if ($qty < 0) throw new InvalidArgumentException('Jumlah tidak boleh minus.');
        Gerbang::barang($o, ['tidak_ada' => $qty === 0, 'qty' => $qty, 'alasan' => (string)Util::post('alasan', '')], url('packing/belanja'));   // v30 #17
        if ($qty === 0) {   // v1.7.13: 0 = barang tidak tersedia. Jumlah pesanan asli tersimpan; tagihan turun otomatis.
            $r = OrderRepo::tidakTersedia($id, (string)Util::post('alasan', ''));
            $pesan = 'Ditandai TIDAK TERSEDIA. Tagihan invoice ' . ($r['invoice']['number'] ?? '') . ' turun jadi ' . rp($r['invoice']['total'] ?? 0) . '.'
                . ($r['centang_dihapus'] ? ' Barang ini sempat dicentang dibeli — dicatat di Stok lebih supaya fisiknya dicek.' : '')
                . ($r['overpay'] > 0 ? ' Customer sudah kelebihan bayar ' . rp($r['overpay']) . ' — tentukan refund/saldo di halaman invoice.' : '');
            if ($ajax) { Util::flash('ok', e($pesan)); Util::json(['ok' => true, 'tidak_ada' => true, 'reload' => true, 'pesan' => $pesan]); }
            Util::flash('ok', e($pesan));
            Util::back(url('packing/belanja'));
        }

        $baru = packing_ubah_qty($id, $qty, trim((string)Util::post('alasan', '')));

        if ($ajax) {
            [$wR, $aR] = packing_scope((int)Util::post('period_id', 0), 'orders', (int)($baru['trip_id'] ?? 0));
            $ring = Belanja::ringkasan('orders', 'deleted_at IS NULL AND takeout = 0 AND ' . $wR, $aR, 'orders');
            $lebih = Belanja::lebih($baru);
            Util::json(['ok' => true, 'qty' => (int)$baru['qty'], 'subtotal' => rp($baru['subtotal']),
                        'pcs' => $ring['pcs'], 'pcs_belum' => $ring['pcs_belum'], 'pcs_sudah' => $ring['pcs_sudah'],
                        'nilai' => $ring['nilai'], 'nilai_sudah' => $ring['nilai_sudah'], 'nilai_belum' => $ring['nilai_belum'],
                        'total' => $ring['total'], 'sudah' => $ring['sudah'],
                        // keadaan baris setelah diubah: penuh / sebagian / belum, dan pcs terbeli (untuk peringatan berikutnya)
                        'penuh' => Belanja::penuh($baru), 'pcs_baris_sudah' => Belanja::pcsSudah($baru), 'pcs_baris_belum' => Belanja::pcsBelum($baru),
                        'dibeli' => !empty($baru['bought_at']) ? (int)($baru['bought_qty'] ?? $baru['qty']) : 0,
                        'lebih' => $lebih]);
        }
        $lb = Belanja::lebih(OrderRepo::find($id) ?: []);
        Util::flash('ok', 'Jumlah diubah jadi ' . $qty . ' pcs. Invoice customer sudah dihitung ulang.'
            . ($lb > 0 ? ' ' . $lb . ' pcs yang sudah dibeli tidak terpakai — dicatat di laporan Stok lebih.' : ''));
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('packing/belanja'));
}

/** v1.7.13: ternyata barangnya ada — kembalikan dari "tidak tersedia" (ditagih lagi sebesar jumlah pesanan asli). */
function act_packing_tidak_ada_pulih(): void
{
    if (!Util::isPost()) Util::redirect(url('packing/belanja'));
    $id = (int)Util::post('order_id', 0);
    $ajax = Util::post('ajax') === '1';
    try {
        $r = OrderRepo::pulihTidakTersedia($id);
        $pesan = 'Barang tersedia lagi dan ditagih kembali. Tagihan invoice ' . ($r['invoice']['number'] ?? '') . ' jadi ' . rp($r['invoice']['total'] ?? 0) . '.';
        Util::flash('ok', e($pesan));
        if ($ajax) Util::json(['ok' => true, 'reload' => true, 'pesan' => $pesan]);
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('packing/belanja'));
}

/** v1.7.13: riwayat perubahan Daftar belanja — siapa mencentang / mencabut / mengubah jumlah / menandai tidak tersedia, kapan. */
function act_packing_riwayat(): void
{
    $trip = TripKerja::id();
    $f = ['trip_id' => $trip, 'oleh' => trim((string)Util::get('oleh', '')), 'aksi' => trim((string)Util::get('aksi', '')),
          'dari' => trim((string)Util::get('dari', '')), 'sampai' => trim((string)Util::get('sampai', '')), 'q' => trim((string)Util::get('q', '')),
          'order_id' => (int)Util::get('order_id', 0)];
    $page = max(1, (int)Util::get('page', 1)); $per = 100;
    $r = BelanjaLog::cari($f, $per, ($page - 1) * $per);
    View::render('packing/riwayat', ['rows' => $r['rows'], 'total' => $r['total'], 'f' => $f, 'page' => $page, 'per' => $per,
                                     'pelaku' => BelanjaLog::pelaku($trip)], 'Riwayat Belanja');
}

/** Balasan JSON ringkas untuk satu kartu invoice di halaman Packing. */
function packing_ringkas_invoice(int $invoiceId): array
{
    $inv = InvoiceRepo::find($invoiceId);
    $r = Db::first("SELECT COUNT(*) AS n,
                           SUM(CASE WHEN prepared_at IS NOT NULL THEN 1 ELSE 0 END) AS siap,
                           SUM(CASE WHEN status = 'belum_dicek' THEN 1 ELSE 0 END) AS belum
                    FROM orders WHERE invoice_id = ? AND deleted_at IS NULL
                      AND EXISTS (SELECT 1 FROM invoices i WHERE i.id = orders.invoice_id AND i.trip_id = orders.trip_id)", [$invoiceId]);
    $n = (int)($r['n'] ?? 0);
    $siap = (int)($r['siap'] ?? 0);
    $resi = $inv ? KirimRepo::resiSekarang($invoiceId) : '';
    $stKemasan = $inv ? KirimRepo::statusKemasan($inv, $siap, $n, $resi) : 'belum';
    return ['id' => $invoiceId, 'jumlah' => $n, 'siap' => $siap, 'belum' => (int)($r['belum'] ?? 0),
            'ready' => !empty($inv['ready_at']), 'preparing' => !empty($inv['preparing_at']), 'status_kemasan' => $stKemasan,
            'total' => rp($inv['total'] ?? 0), 'dibayar' => rp($inv['paid'] ?? 0), 'sisa' => rp($inv['balance'] ?? 0)];
}

/**
 * Centang "sudah disiapkan": satu barang, atau semua barang satu customer sekaligus.
 * Dipanggil lewat fetch (JSON) — tetap jalan sebagai form biasa kalau JavaScript mati.
 */
function act_packing_siap(): void
{
    if (!Util::isPost()) Util::redirect(url('packing'));
    $invoiceId = (int)Util::post('invoice_id', 0);
    if (array_key_exists('toggle_ready', $_POST) && $invoiceId > 0) {
        $nyalaReady = (string)Util::post('toggle_ready', '1') === '1';
        $res = KirimRepo::setPaketReady($invoiceId, $nyalaReady);
        if (Util::post('ajax') === '1') {
            Util::json(['ok' => true, 'ready' => $nyalaReady, 'invoice' => packing_ringkas_invoice($invoiceId)]);
        }
        Util::flash('ok', 'Status Paket Ready diperbarui.');
        Util::back(url('packing'));
    }
    $ids = array_map('intval', (array)($_POST['order_ids'] ?? []));
    if (!$ids && Util::post('order_id')) $ids = [(int)Util::post('order_id')];
    if (!$ids && $invoiceId) $ids = array_map('intval', array_column(InvoiceRepo::orders($invoiceId), 'id'));
    $siap = (string)Util::post('siap', '1') === '1';
    $n = OrderRepo::setDisiapkan($ids, $siap);
    if (!$invoiceId && $ids) $invoiceId = (int)(OrderRepo::find($ids[0])['invoice_id'] ?? 0);
    if (Util::post('ajax') === '1') Util::json(['ok' => true, 'jumlah' => $n, 'siap' => $siap, 'invoice' => packing_ringkas_invoice($invoiceId)]);
    Util::flash('ok', $n . ' barang ditandai ' . ($siap ? 'sudah disiapkan' : 'belum disiapkan') . '.');
    Util::back(url('packing'));
}

/** "Tandai semua" satu customer dengan pilihan yang sama: ADA, atau TIDAK ADA (dikeluarkan dari invoice). */
function act_packing_semua(): void
{
    if (!Util::isPost()) Util::redirect(url('packing'));
    $invoiceId = (int)Util::post('invoice_id', 0);
    $status = (string)Util::post('status', 'ada');
    try {
        if (!in_array($status, ['ada', 'kosong', 'belum_dicek'], true)) throw new InvalidArgumentException('Pilihan tidak dikenal.');
        $ids = array_map('intval', array_column(InvoiceRepo::orders($invoiceId), 'id'));
        if (!$ids) throw new RuntimeException('Invoice ini belum punya barang.');
        $n = InvoiceRepo::tunda(function () use ($ids, $status) {
            $n = 0;
            foreach ($ids as $id) {
                try { OrderRepo::setCheckStatus($id, $status, null, $status === 'kosong' ? true : null, $status === 'kosong' ? 'Ditandai semua tidak ada' : ''); $n++; }
                catch (Throwable $e) { /* lewati */ }
            }
            return $n;
        }, 'Packing');
        $inv = InvoiceRepo::find($invoiceId);
        Util::flash('ok', $n . ' barang ' . e($inv['number'] ?? '') . ' ditandai ' . e(Util::statusLabel($status)) . '. Total invoice sekarang ' . rp($inv['total'] ?? 0) . '.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('packing', array_filter(['period_id' => (int)Util::post('period_id', 0)])) . '#inv-' . $invoiceId);
}

/**
 * Nyalakan / matikan satu cara kirim (CO Shopee, J&T, Lainnya). Satu invoice boleh beberapa cara.
 * CO Shopee dinyalakan → baris CO Shopee dibuat (saldo "isi nanti").
 * CO Shopee dimatikan → minta konfirmasi dulu, lalu baris CO & pembayarannya dibatalkan.
 */
function act_packing_kirim(): void
{
    if (!Util::isPost()) Util::redirect(url('packing'));
    $invoiceId = (int)Util::post('invoice_id', 0);
    $ajax = Util::post('ajax') === '1';
    try {
        $nyala = (string)Util::post('nyala', '1') === '1';
        $metodePilih = (string)Util::post('metode', '');
        $gantiTunggal = (string)Util::post('ganti_tunggal', '0') === '1';
        if ($nyala && $gantiTunggal) {
            // v32: Admin memilih GANTI metode kirim (bukan split), jadi pastikan hanya 1 metode ini saja yang aktif!
            $h = KirimRepo::setDaftar($invoiceId, [$metodePilih], (string)Util::post('catatan', ''), Util::post('konfirmasi') === '1');
        } else {
            $h = KirimRepo::atur($invoiceId, $metodePilih, $nyala, [
                'catatan' => (string)Util::post('catatan', ''),
                'saldo' => Util::post('saldo', 'nanti'),
                'konfirmasi' => Util::post('konfirmasi') === '1',
            ]);
        }
        $inv = $h['inv'];
        $data = ['ok' => true, 'metode' => KirimRepo::daftar($inv['ship_method']),
                 'label' => KirimRepo::label($inv['ship_method'], $inv['ship_note']) ?: 'belum dipilih',
                 'perlu_konfirmasi' => !empty($h['perlu_konfirmasi']), 'jumlah_co' => (int)($h['jumlah_co'] ?? 0),
                 'co_html' => ShopeeRepo::htmlDaftarCo($invoiceId),
                 'jnt_html' => ShipmentRepo::htmlDaftarJnt($invoiceId)];
        if ($ajax) Util::json($data);
        if ($data['perlu_konfirmasi']) Util::flash('warn', 'CO Shopee belum dilepas karena perlu konfirmasi.');
        else Util::flash('ok', 'Cara kirim: ' . e($data['label']) . '.');
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('packing'));
}

/** Unggah satu atau banyak foto bukti packing untuk invoice (mendukung form biasa & AJAX). */
function act_packing_foto_upload(): void
{
    if (!Util::isPost()) Util::redirect(url('packing'));
    $invoiceId = (int)Util::post('invoice_id', 0);
    $caption = trim((string)Util::post('caption', ''));
    $ajax = Util::post('ajax') === '1';
    $back = trim((string)Util::post('back', ''));
    try {
        $disimpan = PackingFoto::unggah($invoiceId, 'photos', $caption);
        $semua = PackingFoto::untukInvoice($invoiceId);
        if ($ajax) {
            Util::json(['ok' => true, 'disimpan' => count($disimpan), 'jumlah' => count($semua), 'photos' => $semua]);
        }
        Util::flash('ok', count($disimpan) . ' foto bukti packing berhasil diunggah dan langsung tampil di portal customer.');
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    if ($back !== '') Util::redirect($back);
    Util::redirect(url('packing') . '#inv-' . $invoiceId);
}

/** Hapus satu foto bukti packing dari invoice. */
function act_packing_foto_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('packing'));
    $id = (int)Util::post('id', 0);
    $ajax = Util::post('ajax') === '1';
    $back = trim((string)Util::post('back', ''));
    try {
        $row = PackingFoto::hapus($id);
        if (!$row) throw new RuntimeException('Foto tidak ditemukan.');
        $invId = (int)$row['invoice_id'];
        if ($ajax) {
            $semua = PackingFoto::untukInvoice($invId);
            Util::json(['ok' => true, 'jumlah' => count($semua), 'photos' => $semua]);
        }
        Util::flash('ok', 'Foto bukti packing dihapus.');
        if ($back !== '') Util::redirect($back);
        Util::redirect(url('packing') . '#inv-' . $invId);
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
        if ($back !== '') Util::redirect($back);
        Util::back(url('packing'));
    }
}

