<?php
/**
 * Report Kirim & Mode Kirim QR (diperbarui v41):
 *  - Mendukung Multi-Paket / Split Metode Kirim (mis. CO Shopee + J&T) & Multi-Alamat dalam 1 Invoice.
 *  - Mode Scan QR 3 Tahap Terkunci (Anti-Lompat Status):
 *      1) 📦 Mode Siapkan Barang (Bongkar Koper / Sortir / Masuk Plastik-Dus) -> Status Admin: Sedang Disiapkan, Portal Cust: Dikemas.
 *      2) 🏷️ Mode Paket Ready (Siap Kirim + Tempel Resi Opsional) -> Status Admin: Paket Ready, Portal Cust: Dikemas.
 *      3) 🚚 Mode Kirim / Drop Ekspedisi (Serah Terima Kurir) -> Status Admin & Portal Cust: Sudah Dikirim.
 */
function act_kirim_index(): void
{
    $f = [
        'period_id' => (int)Util::get('period_id', 0),
        'status'    => (string)Util::get('status', 'belum'),
        'metode'    => (string)Util::get('metode', ''),
        'q'         => trim((string)Util::get('q', '')),
    ];
    if ($f['status'] === 'semua') $f['status'] = '';
    $page = max(1, (int)Util::get('page', 1)); $per = 50;
    [$wTrip, $aTrip] = TripKerja::sql('i.trip_id');
    $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', $wTrip]; $a = $aTrip;
    if ($f['period_id']) { $w[] = 'i.period_id = ?'; $a[] = $f['period_id']; }

    $sqlHasResi = "(EXISTS (SELECT 1 FROM shipments spx WHERE spx.invoice_id = i.id AND spx.status <> 'batal' AND spx.awb IS NOT NULL AND spx.awb <> '')
                    OR EXISTS (SELECT 1 FROM shopee_checkouts scx WHERE scx.invoice_id = i.id AND scx.cancelled_at IS NULL AND scx.resi IS NOT NULL AND scx.resi <> ''))";

    if ($f['status'] === 'belum') {
        $w[] = 'i.shipped_at IS NULL';
    } elseif ($f['status'] === 'disiapkan') {
        $w[] = 'i.shipped_at IS NULL';
        $w[] = 'i.ready_at IS NULL';
        $w[] = 'NOT ' . $sqlHasResi;
        $w[] = '(i.preparing_at IS NOT NULL OR EXISTS (SELECT 1 FROM orders ox WHERE ox.invoice_id = i.id AND ox.deleted_at IS NULL AND ox.prepared_at IS NOT NULL))';
    } elseif ($f['status'] === 'ready') {
        $w[] = 'i.shipped_at IS NULL';
        $w[] = '(i.ready_at IS NOT NULL OR ' . $sqlHasResi . ')';
    } elseif ($f['status'] === 'sudah') {
        $w[] = 'i.shipped_at IS NOT NULL';
    }

    if ($f['metode'] === 'kosong') $w[] = "(i.ship_method IS NULL OR i.ship_method = '')";
    elseif (isset(KirimRepo::METODE[$f['metode']])) { $w[] = 'i.ship_method LIKE ?'; $a[] = '%' . $f['metode'] . '%'; }
    if ($f['q'] !== '') {
        $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(i.number) LIKE ?)';
        $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%';
    }
    $base = 'FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE ' . implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*) ' . $base, $a, 0);
    $rows = Db::all('SELECT i.id, i.number, i.status, i.item_total, i.extra_fee, i.extra_note, i.total, i.paid, i.balance,
                            i.ship_method, i.ship_note, i.shipped_at, i.shipped_by,
                            i.preparing_at, i.preparing_by, i.ready_at, i.ready_by,
                            i.period_id, c.invoice_name, c.real_name, c.id AS cid,
                            (SELECT COUNT(*) FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0) AS jml,
                            (SELECT COUNT(*) FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0 AND o.prepared_at IS NOT NULL) AS siap,
                            (SELECT COUNT(*) FROM shopee_checkouts s WHERE s.invoice_id = i.id AND s.cancelled_at IS NULL) AS jml_co,
                            (SELECT COUNT(*) FROM shopee_checkouts s WHERE s.invoice_id = i.id AND s.cancelled_at IS NULL AND s.mode = \'nanti\') AS co_nanti,
                            (SELECT sp.awb FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> \'batal\' AND sp.awb IS NOT NULL AND sp.awb <> \'\' ORDER BY sp.id DESC LIMIT 1) AS awb_jnt,
                            (SELECT sc.resi FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND sc.resi IS NOT NULL AND sc.resi <> \'\' ORDER BY sc.id DESC LIMIT 1) AS resi_co
                     ' . $base . ' ORDER BY i.shipped_at IS NOT NULL, i.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);

    $ring = Db::first("SELECT SUM(CASE WHEN shipped_at IS NULL THEN 1 ELSE 0 END) AS belum,
                              SUM(CASE WHEN shipped_at IS NOT NULL THEN 1 ELSE 0 END) AS sudah
                       FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL AND trip_id = " . (int)TripKerja::id() . ($f['period_id'] ? ' AND period_id = ' . (int)$f['period_id'] : ''));
    $ringTahap = KirimRepo::ringkasanTahap((int)TripKerja::id(), (int)$f['period_id']);
    foreach ($rows as $rx) {
        $mtRx = KirimRepo::daftar((string)($rx['ship_method'] ?? ''));
        foreach (array_intersect($mtRx, KirimRepo::PUNYA_DATA) as $mDataRx) {
            if (!ShipmentRepo::forInvoiceMethod((int)$rx['id'], $mDataRx)) {
                try { ShipmentRepo::ensureForInvoice((int)$rx['id'], $mDataRx); } catch (Throwable $e) {}
            }
        }
    }
    $slotsMap = KirimRepo::daftarSlotBatch(array_map(fn($r) => (int)$r['id'], $rows));

    View::render('kirim/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total,
        'periods' => Periods::listRecent(30), 'ring' => $ring, 'ringTahap' => $ringTahap, 'slotsMap' => $slotsMap,
    ], 'Pengiriman');
}

/** Centang / hapus centang "sudah dikirim" (satu baris lewat fetch, atau banyak sekaligus). */
function act_kirim_tandai(): void
{
    if (!Util::isPost()) Util::redirect(url('kirim'));
    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    if (!$ids && Util::post('id')) $ids = [(int)Util::post('id')];
    $sudah = (string)Util::post('sudah', '1') === '1';
    $n = KirimRepo::setDikirim($ids, $sudah);
    if (Util::post('ajax') === '1') {
        $inv = $ids ? InvoiceRepo::find($ids[0]) : null;
        Util::json(['ok' => true, 'jumlah' => $n, 'sudah' => $sudah,
                    'waktu' => $inv && $inv['shipped_at'] ? Util::fmtDateTime($inv['shipped_at']) . ' · ' . $inv['shipped_by'] : '']);
    }
    Util::flash('ok', $n . ' invoice ditandai ' . ($sudah ? 'sudah dikirim' : 'belum dikirim') . '.');
    Util::back(url('kirim'));
}

/** Unduh report kirim (CSV, bisa dibuka di Excel). */
function act_kirim_csv(): void
{
    Persetujuan::hanyaOwner('Ekspor data customer');
    $pid = (int)Util::get('period_id', 0);
    $w = "i.status <> 'batal' AND i.deleted_at IS NULL" . ($pid ? ' AND i.period_id = ' . $pid : '');
    $rows = Db::all("SELECT i.id, i.number, c.invoice_name, c.real_name, c.wa, i.ship_method, i.ship_note, i.total, i.balance, i.shipped_at, i.shipped_by,
                            (SELECT sp.recipient_name FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.recipient_name IS NOT NULL AND sp.recipient_name <> '' ORDER BY sp.id DESC LIMIT 1) AS ship_recipient
                     FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE $w ORDER BY i.id DESC LIMIT 20000");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="report-kirim-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Invoice', 'Nama invoice', 'Nama penerima', 'WhatsApp', 'Cara kirim', 'Total', 'Sisa tagihan', 'Status kirim', 'Dikirim pada', 'Oleh']);
    foreach ($rows as $r) {
        $namaPenerimaCsv = trim((string)($r['real_name'] ?? ''));
        if ($namaPenerimaCsv === '') $namaPenerimaCsv = trim((string)($r['ship_recipient'] ?? ''));
        if ($namaPenerimaCsv === '') $namaPenerimaCsv = (string)$r['invoice_name'];
        fputcsv($out, Util::csvBaris([$r['number'], $r['invoice_name'], $namaPenerimaCsv, $r['wa'], KirimRepo::label($r['ship_method'], $r['ship_note']),
            (int)$r['total'], (int)$r['balance'], $r['shipped_at'] ? 'Sudah' : 'Belum', $r['shipped_at'], $r['shipped_by']]));
    }
    fclose($out);
    exit;
}

/** Input cepat Pengiriman: simpan Cara Kirim, Biaya Ongkir (extra_fee), Nomor Resi, atau toggle Paket Ready. */
function act_kirim_cepat(): void
{
    if (!Util::isPost()) Util::redirect(url('kirim'));
    $invoiceId = (int)Util::post('invoice_id', 0);
    $ajax = Util::post('ajax') === '1';
    try {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');

        if (array_key_exists('toggle_ready', $_POST)) {
            $nyalaReady = (string)Util::post('toggle_ready', '1') === '1';
            KirimRepo::setPaketReady($invoiceId, $nyalaReady);
            $after = InvoiceRepo::find($invoiceId);
            $orders = InvoiceRepo::orders($invoiceId);
            $jml = count(array_filter($orders, fn($o) => (int)$o['takeout'] === 0));
            $siap = count(array_filter($orders, fn($o) => (int)$o['takeout'] === 0 && !empty($o['prepared_at'])));
            $resi = KirimRepo::resiSekarang($invoiceId);
            $stKemasan = KirimRepo::statusKemasan($after ?: [], $siap, $jml, $resi);
            if ($ajax) {
                Util::json([
                    'ok'             => true,
                    'invoice_id'     => $invoiceId,
                    'ready'          => !empty($after['ready_at']),
                    'siap'           => $siap,
                    'jml'            => $jml,
                    'status_kemasan' => $stKemasan,
                    'ringkasan_tahap'=> KirimRepo::ringkasanTahap((int)($after['trip_id'] ?? TripKerja::id())),
                ]);
            }
            Util::flash('ok', 'Status paket ' . e($after['number'] ?? '') . ' diperbarui.');
            Util::back(url('kirim'));
        }

        $resiCek = trim((string)Util::post('resi', ''));
        if ($resiCek !== '') KirimRepo::cekResiDobel($invoiceId, $resiCek);

        $metode = trim((string)Util::post('metode', ''));
        $daftarLama = KirimRepo::daftar($inv['ship_method'] ?? '');
        $utamaLama = $daftarLama[0] ?? '';
        if ($metode !== '' && isset(KirimRepo::METODE[$metode]) && $metode !== $utamaLama) {
            $baru = array_values(array_unique(array_merge([$metode], array_diff($daftarLama, [$utamaLama]))));
            $catatan = trim((string)($inv['ship_note'] ?? ''));
            if ($metode === 'lainnya' && $catatan === '') $catatan = 'Lainnya';
            $h = KirimRepo::setDaftar($invoiceId, $baru, $catatan, false);
            if (!empty($h['perlu_konfirmasi'])) {
                throw new RuntimeException('Invoice ini masih punya ' . (int)$h['jumlah_co'] . ' CO Shopee. Kalau memang mau ganti cara kirim, lepas CO-nya dulu dari halaman invoice.');
            }
        }

        if (array_key_exists('extra_fee', $_POST)) {
            $ongkir = Util::idr(Util::parseHarga(Util::post('extra_fee', 0)));
            $invNow = InvoiceRepo::find($invoiceId);
            if (abs($ongkir - (float)($invNow['extra_fee'] ?? 0)) > 0.5) {
                $note = trim((string)($invNow['extra_note'] ?? ''));
                if ($ongkir > 0 && $note === '') $note = 'Biaya Ongkir';
                InvoiceRepo::setExtras($invoiceId, ['extra_fee' => $ongkir, 'extra_note' => $note]);
            }
        }

        if (Util::post('tambah_resi_jnt') === '1') {
            if (!KirimRepo::punya((string)$inv['ship_method'], 'jnt')) {
                KirimRepo::atur($invoiceId, 'jnt', true);
            }
            ShipmentRepo::ensureForInvoice($invoiceId, 'jnt');
            $jmlNow = count(ShipmentRepo::untukInvoiceJnt($invoiceId));
            $cCust = CustomerRepo::find((int)$inv['customer_id']) ?: [];
            $inSplit = [
                'method'         => 'jnt',
                'recipient_name' => trim((string)Util::post('recipient_name', '')) ?: ShipmentRepo::namaPenerimaTerbaik([], $cCust),
                'notes'          => trim((string)Util::post('notes', '')) ?: ('Koli #' . ($jmlNow + 1)),
                'awb'            => strtoupper(trim((string)Util::post('awb', ''))),
            ];
            foreach (['wa', 'address', 'province', 'city', 'district', 'postal', 'weight', 'goods_category'] as $fk) {
                $fv = trim((string)Util::post($fk, ''));
                if ($fv !== '') $inSplit[$fk] = $fv;
            }
            $sidBaru = ShipmentRepo::tambahPaketSplit($invoiceId, $inSplit);
            $slotsNow = KirimRepo::daftarSlot($invoiceId);
            if ($ajax) {
                Util::json([
                    'ok'         => true,
                    'invoice_id' => $invoiceId,
                    'slot_baru'  => 's' . $sidBaru,
                    'slots'      => $slotsNow,
                    'resi_html'  => KirimRepo::htmlKolomResi($invoiceId, $slotsNow),
                    'pesan'      => '➕ Koli / Resi J&T ke-' . ($jmlNow + 1) . ' berhasil ditambahkan ✓',
                ]);
            }
            Util::flash('ok', 'Koli / Resi J&T tambahan berhasil dibuat.');
            Util::back(url('kirim'));
        }

        if (Util::post('tambah_resi_co') === '1') {
            if (!KirimRepo::punya((string)$inv['ship_method'], 'co_resi')) {
                KirimRepo::atur($invoiceId, 'co_resi', true);
            }
            $coRows = ShopeeRepo::untukInvoice($invoiceId);
            $jmlCoNow = count($coRows);
            $awbCo = strtoupper(trim((string)Util::post('awb', '')));
            if ($awbCo !== '') KirimRepo::cekResiDobel($invoiceId, $awbCo);
            $cidBaru = ShopeeRepo::buatUntukInvoice($invoiceId, 'nanti', $awbCo, 'Split CO #' . ($jmlCoNow + 1));
            $slotsNow = KirimRepo::daftarSlot($invoiceId);
            if ($ajax) {
                Util::json([
                    'ok'         => true,
                    'invoice_id' => $invoiceId,
                    'slot_baru'  => 'c' . $cidBaru,
                    'slots'      => $slotsNow,
                    'resi_html'  => KirimRepo::htmlKolomResi($invoiceId, $slotsNow),
                    'pesan'      => '➕ Resi CO Shopee ke-' . ($jmlCoNow + 1) . ' berhasil ditambahkan ✓',
                ]);
            }
            Util::flash('ok', 'Resi CO Shopee tambahan berhasil dibuat.');
            Util::back(url('kirim'));
        }

        $hapusSlot = strtolower(trim((string)Util::post('hapus_slot', '')));
        if ($hapusSlot !== '') {
            $jenisH = substr($hapusSlot, 0, 1);
            $idH = (int)substr($hapusSlot, 1);
            if ($jenisH === 's' && $idH > 0) {
                ShipmentRepo::hapusPaketSplit($idH);
            } elseif ($jenisH === 'c' && $idH > 0) {
                ShopeeRepo::batal($idH, 'Baris split CO Shopee dihapus dari Pengiriman', false);
            }
            $slotsNow = KirimRepo::daftarSlot($invoiceId);
            if ($ajax) {
                Util::json([
                    'ok'         => true,
                    'invoice_id' => $invoiceId,
                    'slots'      => $slotsNow,
                    'resi_html'  => KirimRepo::htmlKolomResi($invoiceId, $slotsNow),
                    'pesan'      => 'Baris resi tambahan berhasil dihapus ✓',
                ]);
            }
            Util::flash('ok', 'Baris resi tambahan dihapus.');
            Util::back(url('kirim'));
        }

        $slotIn = strtolower(trim((string)Util::post('slot', '')));
        if (array_key_exists('resi', $_POST) && $metode !== 'ambil') {
            KirimRepo::simpanResi($invoiceId, trim((string)Util::post('resi', '')), false, $slotIn);
        }

        $after = InvoiceRepo::recalc($invoiceId);
        $ordersNow = InvoiceRepo::orders($invoiceId);
        $jmlOrd = count(array_filter($ordersNow, fn($o) => (int)$o['takeout'] === 0));
        $siapOrd = count(array_filter($ordersNow, fn($o) => (int)$o['takeout'] === 0 && !empty($o['prepared_at'])));
        $slotsNow = KirimRepo::daftarSlot($invoiceId);
        $resiGab = KirimRepo::resiSekarang($invoiceId);
        $stKemNow = KirimRepo::statusKemasan($after ?: [], $siapOrd, $jmlOrd, $resiGab);
        if ($ajax) {
            Util::json([
                'ok'             => true,
                'invoice_id'     => $invoiceId,
                'extra_fee'      => (float)($after['extra_fee'] ?? 0),
                'extra_rp'       => rp($after['extra_fee'] ?? 0),
                'total'          => rp($after['total'] ?? 0),
                'balance'        => rp($after['balance'] ?? 0),
                'balance_num'    => (float)($after['balance'] ?? 0),
                'sudah'          => !empty($after['shipped_at']),
                'ready'          => !empty($after['ready_at']) || $stKemNow === 'ready',
                'siap'           => $siapOrd,
                'jml'            => $jmlOrd,
                'status_kemasan' => $stKemNow,
                'resi_html'      => KirimRepo::htmlKolomResi($invoiceId, $slotsNow),
                'waktu'          => !empty($after['shipped_at']) ? Util::fmtDateTime($after['shipped_at']) . ' · ' . ($after['shipped_by'] ?? '') : '—',
            ]);
        }
        Util::flash('ok', 'Data pengiriman & ongkir ' . e($after['number'] ?? '') . ' tersimpan otomatis.');
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('kirim'));
}

function act_kirim_rapikan(): void
{
    if (!Util::isPost()) Util::redirect(url('kirim', ['metode' => 'lainnya', 'status' => '']));
    $n = 0; $gagal = [];
    $daftar = [];
    if (Util::post('semua') === '1') {
        foreach (KirimRepo::saranLainnya(1000) as $r) if ($r['saran'] !== null) $daftar[(int)$r['id']] = (string)$r['saran'];
    } else {
        $daftar[(int)Util::post('id', 0)] = (string)Util::post('ke', '');
    }
    foreach ($daftar as $id => $ke) {
        try { KirimRepo::rapikanLainnya($id, $ke); $n++; }
        catch (Throwable $ex) { $gagal[] = $ex->getMessage(); }
    }
    if ($n) Util::flash('ok', $n . ' invoice dirapikan dari "Lainnya".');
    if ($gagal) Util::flash('warn', e($gagal[0]));
    Util::redirect(url('kirim', ['metode' => 'lainnya', 'status' => '']));
}

/* =====================================================================
   v30 #26 · diperbarui v41 — Label QR 40×30 mm & Mode Scan QR 3 Tahap Terkunci
   ===================================================================== */

function kirim_label_invoice(string $filter = 'belum_kirim'): array
{
    [$wTrip, $aTrip] = TripKerja::sql('i.trip_id');
    $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', $wTrip]; $a = $aTrip;
    if ($filter === 'belum_kirim' || $filter === 'belum_cetak') $w[] = 'i.shipped_at IS NULL';
    if ($filter === 'belum_cetak') $w[] = 'i.label_at IS NULL';
    $w[] = 'EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0)';
    return Db::all('SELECT i.*, c.invoice_name FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE ' . implode(' AND ', $w) . ' ORDER BY c.invoice_name, i.id LIMIT 5000', $a);
}

function kirim_ids_post(): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? $_GET['ids'] ?? [])))));
    if (!$ids && ($s = (string)Util::post('id', Util::get('id', ''))) !== '') $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $s)))));
    return array_slice($ids, 0, 5000);
}

function act_kirim_label(): void
{
    $filter = (string)Util::get('filter', 'belum_kirim');
    if (!in_array($filter, ['belum_kirim', 'belum_cetak', 'semua'], true)) $filter = 'belum_kirim';
    $rows = kirim_label_invoice($filter);
    $slotsMap = KirimRepo::daftarSlotBatch(array_map(fn($r) => (int)$r['id'], $rows));
    View::render('kirim/label', ['rows' => $rows, 'slotsMap' => $slotsMap, 'filter' => $filter], 'Label QR Paket');
}

/** Label siap cetak dari browser (ukuran halaman 40 × 30 mm). Otomatis mencetak multi-label bila 1 invoice punya > 1 paket/koli. */
function act_kirim_label_cetak(): void
{
    @set_time_limit(180);
    $uji = Util::get('tes') === '1';
    $ids = kirim_ids_post();
    $slotFilter = strtolower(trim((string)Util::get('slot', '')));
    $daftar = [];
    if ($uji) {
        $inv = $ids ? InvoiceRepo::find($ids[0]) : Db::first("SELECT * FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");
        $daftar[] = $inv ? Label::data($inv) : ['id' => 0, 'nama' => 'CONTOH CUSTOMER', 'nomor' => 'INV-CONTOH-001', 'ujung' => '#1', 'trip' => 'TRIP CONTOH', 'pcs' => 3, 'kirim' => 'J&T', 'url' => Label::url(0)];
    } else {
        $idDicetak = [];
        foreach ($ids as $id) {
            if (!($inv = InvoiceRepo::find($id))) continue;
            $idDicetak[] = $id;
            foreach (Label::daftarUntukInvoice($inv) as $lbl) {
                if ($slotFilter !== '' && ($lbl['slot'] ?? '') !== $slotFilter) continue;
                $daftar[] = $lbl;
            }
        }
        if (Util::get('tandai') === '1' && $idDicetak) Label::tandaiDicetak($idDicetak);
    }
    header('Content-Type: text/html; charset=utf-8');
    require APP_PATH . '/views/kirim/label_cetak.php';
    exit;
}

function act_kirim_label_pdf(): void
{
    @set_time_limit(180);
    $uji = Util::get('tes') === '1';
    $ids = kirim_ids_post();
    $slotFilter = strtolower(trim((string)Util::get('slot', '')));
    $daftar = [];
    $idDicetak = [];
    foreach ($ids as $id) {
        if (!($inv = InvoiceRepo::find($id))) continue;
        $idDicetak[] = $id;
        foreach (Label::daftarUntukInvoice($inv) as $lbl) {
            if ($slotFilter !== '' && ($lbl['slot'] ?? '') !== $slotFilter) continue;
            $daftar[] = $lbl;
        }
    }
    if (!$daftar) { Util::flash('warn', 'Pilih minimal satu invoice.'); Util::redirect(url('kirim/label')); }
    if (!$uji && $idDicetak) Label::tandaiDicetak($idDicetak);
    Audit::log('label_dicetak', 'invoice', mb_substr(implode(',', $idDicetak), 0, 55), null, ['jumlah' => count($daftar), 'format' => 'pdf']);
    $pdf = Label::pdf($daftar, $uji);
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (Util::get('unduh') === '1' ? 'attachment' : 'inline') . '; filename="label-mji-' . date('Ymd-His') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf; exit;
}

function act_kirim_label_png(): void
{
    $inv = InvoiceRepo::find((int)Util::get('id', 0));
    if (!$inv) { http_response_code(404); exit('Invoice tidak ditemukan.'); }
    $slot = strtolower(trim((string)Util::get('slot', '')));
    $d = Label::data($inv);
    if ($slot !== '') {
        foreach (Label::daftarUntukInvoice($inv) as $lbl) {
            if (($lbl['slot'] ?? '') === $slot) { $d = $lbl; break; }
        }
    }
    $png = Label::png($d, 8, Util::get('tes') === '1');
    header('Content-Type: image/png');
    header('Content-Disposition: ' . (Util::get('unduh') === '1' ? 'attachment' : 'inline') . '; filename="label-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$inv['number']) . ($slot ? '-' . $slot : '') . '.png"');
    echo $png; exit;
}

/** Data kartu Mode Kirim untuk satu invoice (beserta daftar slot paket bila multi-koli / split pengiriman). */
function kirim_kartu(int $id, string $slotPilih = ''): array
{
    $inv = InvoiceRepo::find($id);
    if (!$inv || !empty($inv['deleted_at'])) throw new RuntimeException('Invoice tidak ditemukan.');
    $c = CustomerRepo::find((int)$inv['customer_id']) ?: [];
    $orders = InvoiceRepo::orders($id);
    $jml = 0; $siap = 0; $pcs = 0; $barang = [];
    foreach ($orders as $o) {
        if ((int)$o['takeout'] === 1 || (string)$o['status'] === 'kosong') continue;
        $jml++; if (!empty($o['prepared_at'])) $siap++;
        $q = InvoiceRepo::billedQty($o); $pcs += $q;
        $barang[] = [
            'id'     => (int)$o['id'],
            'nama'   => (string)$o['item_name'],
            'qty'    => $q,
            'siap'   => !empty($o['prepared_at']),
            'status' => (string)$o['status'],
            'notes'  => (string)($o['notes'] ?? ''),
        ];
    }
    $mt = KirimRepo::daftar((string)$inv['ship_method']);
    $slots = KirimRepo::daftarSlot($id);
    $resi = KirimRepo::resiSekarang($id);
    $butuhAlamat = (bool)array_intersect($mt, ['jnt', 'paxel', 'ojek']);
    $kurang = $butuhAlamat ? array_values(PortalAkun::kurangUntukKirim($c)) : [];
    $ambil = $mt === ['ambil']; $ojek = in_array('ojek', $mt, true);
    $sudah = !empty($inv['shipped_at']);

    // Tentukan slot aktif (bila di-scan dari QR per-koli, atau otomatis pilih slot pertama yang belum ada resinya)
    $slotAktif = '';
    $slotData = null;
    if ($slotPilih !== '') {
        foreach ($slots as $sl) if ($sl['slot'] === $slotPilih) { $slotAktif = $sl['slot']; $slotData = $sl; break; }
    }
    if ($slotAktif === '' && $slots) {
        foreach ($slots as $sl) if ($sl['resi'] === '') { $slotAktif = $sl['slot']; $slotData = $sl; break; }
        if ($slotAktif === '') { $slotAktif = $slots[0]['slot']; $slotData = $slots[0]; }
    }

    $masihAdaSlotKosong = false;
    foreach ($slots as $sl) if ($sl['resi'] === '') { $masihAdaSlotKosong = true; break; }
    $slotIniKosong = $slotData ? ($slotData['resi'] === '') : ($resi === '');

    $langkah = $sudah
        ? 'selesai'
        : (!$mt ? 'metode' : ($ambil ? 'ambil' : ($ojek ? 'ojek' : (($slotIniKosong || $masihAdaSlotKosong) ? 'resi' : 'drop'))));

    $lb = KebiasaanBayar::untuk((int)$inv['customer_id']);
    $eksInfo = KirimRepo::infoEkspedisiLengkap($inv, $slotData);
    $statusKemasan = KirimRepo::statusKemasan($inv, $siap, $jml, $resi);
    $ringTahap = KirimRepo::ringkasanTahap(TripKerja::id());

    return [
        'id' => $id, 'nomor' => (string)$inv['number'], 'nama' => (string)($c['invoice_name'] ?? ''),
        'ekspedisi_info' => $eksInfo,
        'penerima' => (string)($slotData['penerima'] ?? (($c['real_name'] ?? '') ?: ($c['invoice_name'] ?? ''))),
        'trip' => (int)$inv['trip_id'] ? (string)Db::val('SELECT name FROM trips WHERE id = ?', [(int)$inv['trip_id']], '') : '',
        'total' => rp($inv['total']), 'sisa_angka' => (float)$inv['balance'], 'sisa' => rp(max(0, (float)$inv['balance'])), 'lunas' => (float)$inv['balance'] <= 0.5,
        'metode' => $mt, 'kirim' => KirimRepo::label((string)$inv['ship_method'], (string)($inv['ship_note'] ?? '')) ?: 'Belum dipilih',
        'kirim_pendek' => Label::kirimPendek($inv), 'dikunci' => !empty($inv['kirim_kunci_at']),
        'alamat' => (string)($slotData['alamat'] ?? trim(implode(', ', array_filter([(string)($c['address'] ?? ''), (string)($c['district'] ?? ''), (string)($c['city'] ?? ''), (string)($c['province'] ?? '')])))),
        'kurang' => $kurang, 'jml' => $jml, 'siap' => $siap, 'pcs' => $pcs, 'barang' => array_slice($barang, 0, 80),
        'resi' => $resi, 'slots' => $slots, 'slot_aktif' => $slotAktif, 'jml_slot' => count($slots),
        'sudah' => $sudah, 'dikirim' => $sudah ? Util::fmtDateTime($inv['shipped_at']) . ' · ' . (string)$inv['shipped_by'] : '',
        'status_kemasan' => $statusKemasan,
        'preparing_info' => !empty($inv['preparing_at']) ? Util::fmtDateTime($inv['preparing_at']) . ' · ' . (string)($inv['preparing_by'] ?? 'admin') : '',
        'ready_info' => !empty($inv['ready_at']) ? Util::fmtDateTime($inv['ready_at']) . ' · ' . (string)($inv['ready_by'] ?? 'admin') : '',
        'foto' => count(PackingFoto::untukInvoice($id)), 'langkah' => $langkah,
        'kebiasaan' => $lb ? (string)$lb['label'] : '', 'kebiasaan_kode' => $lb ? (string)$lb['kode'] : '',
        'url_invoice' => url('invoices/view', ['id' => $id]), 'url_packing' => url('packing', ['q' => (string)$inv['number']]),
        'metode_pilihan' => KirimRepo::METODE,
        'siap_drop_n' => count(KirimRepo::idsSiapDrop(TripKerja::id())),
        'ringkasan_tahap' => $ringTahap,
    ];
}

function act_kirim_mode(): void
{
    $awal = 0; $awalSlot = '';
    $k = (string)Util::get('k', Util::get('q', ''));
    if ($k !== '') {
        $b = Label::bacaLengkap($k);
        $awal = $b['id']; $awalSlot = $b['slot'];
    }
    if ($k !== '' && !$awal) Util::flash('warn', 'Kode label tidak dikenali. Pindai ulang labelnya.');
    $siapDropN = count(KirimRepo::idsSiapDrop(TripKerja::id()));
    $ringTahap = KirimRepo::ringkasanTahap(TripKerja::id());
    View::render('kirim/mode', ['awal' => $awal, 'awalSlot' => $awalSlot, 'siapDropN' => $siapDropN, 'ringTahap' => $ringTahap], 'Scan QR & Mode Kirim');
}

/**
 * v41: Hasil pindaian (label / nomor invoice / nomor resi) sesuai 3 Mode Kerja Terkunci:
 *  - mode_scan = 'siapkan' : Mode 1 (Siapkan Barang / Bongkar Koper) -> Set Sedang Disiapkan (Tidak pernah lompat ke Ready/Drop).
 *  - mode_scan = 'ready'   : Mode 2 (Paket Ready / Siap Kirim) -> Set Paket Ready (Tidak pernah lompat ke Drop walau di-scan ulang).
 *  - mode_scan = 'drop'    : Mode 3 (Kirim / Drop Ekspedisi) -> Langsung tandai Sudah Dikirim (0 klik).
 */
function act_kirim_mode_cari(): void
{
    $kode = trim((string)Util::get('kode', Util::post('kode', '')));
    $autoDrop = (string)Util::get('auto_drop', Util::post('auto_drop', '0')) === '1';
    $modeScan = strtolower(trim((string)Util::get('mode_scan', Util::post('mode_scan', ''))));
    if (!in_array($modeScan, ['siapkan', 'ready', 'drop'], true)) {
        $modeScan = $autoDrop ? 'drop' : 'siapkan';
    }
    $filterEks = trim((string)Util::get('filter_eks', Util::post('filter_eks', '')));
    try {
        $b = Label::bacaLengkap($kode);
        $id = $b['id']; $slot = $b['slot'];
        $lewat = 'label';
        if (!$id) {
            $br = Label::dariResiLengkap($kode);
            $id = $br['id']; $slot = $br['slot'];
            $lewat = 'resi';
        }
        if (!$id) Util::json(['ok' => false, 'bukan_label' => true, 'pesan' => 'Bukan label MJI dan nomor resi ini belum tercatat.']);

        try { KirimRepo::rapikanDobelCo($id); } catch (Throwable $e) {}
        $inv = InvoiceRepo::find($id);
        $kartuAwal = kirim_kartu($id, $slot);
        $eksPaket = (string)($kartuAwal['ekspedisi_info']['kode_filter'] ?? '');
        $namaEksPaket = (string)($kartuAwal['ekspedisi_info']['nama'] ?? '');

        // Penjaga Ekspedisi (mencegah salah paket saat filter kurir diaktifkan)
        if ($filterEks !== '' && $eksPaket !== '' && $eksPaket !== $filterEks && !in_array($filterEks, $kartuAwal['metode'] ?? [], true)) {
            $namaFilter = KirimRepo::METODE[$filterEks] ?? strtoupper($filterEks);
            Util::json([
                'ok' => true,
                'lewat' => $lewat,
                'mode_scan' => $modeScan,
                'auto_dropped' => false,
                'salah_ekspedisi' => true,
                'pesan' => '⚠️ AWAS SALAH KURIR! Paket ' . $kartuAwal['nama'] . ' memakai ' . $namaEksPaket . ' (bukan ' . $namaFilter . ')!',
                'undo' => null,
                'kartu' => $kartuAwal,
            ]);
        }

        $autoDropped = false;
        $undo = null;
        $pesanAuto = '';
        $peringatanKurang = false;
        $belumLunasWarn = (float)($inv['balance'] ?? 0) > 0.5;

        if ($modeScan === 'siapkan') {
            // MODE 1: SIAPKAN BARANG (Bongkar Koper / Sortir)
            // Bila belum pernah masuk tahap disiapkan, otomatis centang siap semua barang agar 0 klik jika barang lengkap.
            // Bila sudah pernah di-scan di Mode 1 sebelumnya (misal ada 1 barang sengaja dilepas centangnya karena terselip), pertahankan centang yang ada!
            if ($inv && empty($inv['shipped_at'])) {
                $baruPertama = empty($inv['preparing_at']) && (int)$kartuAwal['siap'] === 0;
                KirimRepo::setSiapkan($id, true, $baruPertama);
                $kartuAwal = kirim_kartu($id, $slot);
                $undo = ['aksi' => 'batal_siapkan'];
                $kurangBrg = max(0, (int)$kartuAwal['jml'] - (int)$kartuAwal['siap']);
                if ($kurangBrg > 0) {
                    $pesanAuto = '📦 ' . $kartuAwal['nama'] . ' — Sedang Disiapkan (⚠️ Masih kurang ' . $kurangBrg . ' jenis barang terselip)';
                } else {
                    $pesanAuto = '📦 ' . $kartuAwal['nama'] . ' — Tercatat Sedang Disiapkan (' . $kartuAwal['siap'] . '/' . $kartuAwal['jml'] . ' barang) ✓';
                }
            } else {
                $pesanAuto = 'ℹ️ Paket ' . $kartuAwal['nama'] . ' sudah berstatus Dikirim.';
            }
        } elseif ($modeScan === 'ready') {
            // MODE 2: PAKET READY (Siap Kirim / Masuk Tumpukan Dus)
            // Cek apakah tim di Mode 1 menandai ada barang kecil yang masih terselip (preparing_at sudah terisi tapi siap < jml)
            $kurangTerselip = !empty($inv['preparing_at']) && empty($inv['ready_at']) && (int)$kartuAwal['jml'] > 0 && (int)$kartuAwal['siap'] < (int)$kartuAwal['jml'];
            if ($inv && empty($inv['shipped_at'])) {
                if ($kurangTerselip) {
                    $peringatanKurang = true;
                    $sisaBrg = (int)$kartuAwal['jml'] - (int)$kartuAwal['siap'];
                    $pesanAuto = '⚠️ TAHAN! Paket ' . $kartuAwal['nama'] . ' masih kurang ' . $sisaBrg . ' barang yang belum tercentang masuk plastik/dus!';
                } else {
                    KirimRepo::setPaketReady($id, true);
                    $kartuAwal = kirim_kartu($id, $slot);
                    $undo = ['aksi' => 'batal_ready'];
                    $pesanAuto = '🏷️ ' . $kartuAwal['nama'] . ' — Tercatat PAKET READY (Siap Kirim) ✓';
                }
            } else {
                $pesanAuto = 'ℹ️ Paket ' . $kartuAwal['nama'] . ' sudah berstatus Dikirim.';
            }
        } elseif ($modeScan === 'drop') {
            // MODE 3: KIRIM / DROP EKSPEDISI
            if ($inv && $belumLunasWarn) {
                Util::json([
                    'ok' => true,
                    'lewat' => $lewat,
                    'mode_scan' => $modeScan,
                    'auto_dropped' => false,
                    'salah_ekspedisi' => true,
                    'belum_lunas_warn' => true,
                    'pesan' => '⛔ STOP! Invoice ' . $kartuAwal['nama'] . ' (' . $inv['number'] . ') BELUM LUNAS (kurang bayar ' . rp((float)$inv['balance']) . ')! Paket ditahan & TIDAK ditandai kirim.',
                    'undo' => null,
                    'kartu' => $kartuAwal,
                ]);
            }
            if ($inv && empty($inv['shipped_at'])) {
                KirimRepo::setPaketReady($id, true);
                $n = KirimRepo::setDikirim([$id], true);
                if ($n > 0) {
                    $autoDropped = true;
                    $undo = ['aksi' => 'batal_kirim', 'baru_dikirim' => '1'];
                    $pesanAuto = '🚚 [' . $namaEksPaket . '] ' . $kartuAwal['nama'] . ' — Sudah Dikirim / Didrop ✓';
                    $kartuAwal = kirim_kartu($id, $slot);
                }
            } elseif ($inv && !empty($inv['shipped_at'])) {
                $pesanAuto = '✓ Paket ' . $kartuAwal['nama'] . ' (' . $namaEksPaket . ') sudah tercatat dikirim sebelumnya.';
            }
        }

        Util::json([
            'ok'                => true,
            'lewat'             => $lewat,
            'mode_scan'         => $modeScan,
            'auto_dropped'      => $autoDropped,
            'salah_ekspedisi'   => false,
            'peringatan_kurang' => $peringatanKurang,
            'belum_lunas_warn'  => $belumLunasWarn,
            'pesan'             => $pesanAuto,
            'undo'              => $undo,
            'kartu'             => $kartuAwal,
        ]);
    } catch (Throwable $ex) { Util::json(['ok' => false, 'pesan' => $ex->getMessage()]); }
}

function act_kirim_mode_aksi(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode tidak didukung.'], 405);
    $id = (int)Util::post('id', 0);
    $aksi = (string)Util::post('aksi', '');
    try {
        if ($aksi === 'drop_semua') {
            $ids = KirimRepo::idsSiapDrop(TripKerja::id());
            if (!$ids) throw new RuntimeException('Tidak ada paket Paket Ready / ber-resi yang menunggu didrop pada trip ini.');
            $n = KirimRepo::setDikirim($ids, true);
            $ringTahap = KirimRepo::ringkasanTahap(TripKerja::id());
            Util::json([
                'ok' => true,
                'jumlah' => $n,
                'siap_drop_n' => 0,
                'ringkasan_tahap' => $ringTahap,
                'undo' => ['aksi' => 'batal_drop_semua', 'ids' => implode(',', $ids)],
                'pesan' => '🚚 ' . $n . ' paket Ready berhasil ditandai Sudah Dikirim ke Ekspedisi sekaligus ✓',
                'kartu' => $id > 0 ? kirim_kartu($id) : null,
            ]);
        }
        if ($aksi === 'batal_drop_semua') {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string)Util::post('ids', '')))));
            $n = $ids ? KirimRepo::setDikirim($ids, false) : 0;
            $ringTahap = KirimRepo::ringkasanTahap(TripKerja::id());
            Util::json([
                'ok' => true,
                'jumlah' => $n,
                'siap_drop_n' => count(KirimRepo::idsSiapDrop(TripKerja::id())),
                'ringkasan_tahap' => $ringTahap,
                'pesan' => '↶ Dibatalkan — ' . $n . ' paket dikembalikan ke status Paket Ready.',
                'kartu' => $id > 0 ? kirim_kartu($id) : null,
            ]);
        }

        $inv = InvoiceRepo::find($id);
        if (!$inv || !empty($inv['deleted_at']) || (string)$inv['status'] === 'batal') throw new RuntimeException('Invoice tidak ditemukan / sudah dibatalkan.');
        $hasil = ['ok' => true];
        $slot = strtolower(trim((string)Util::post('slot', '')));
        switch ($aksi) {
            case 'siap':
            case 'siapkan':
                $r = KirimRepo::setSiapkan($id, true, true);
                $hasil['jumlah'] = $r['dicentang'];
                $hasil['undo'] = ['aksi' => 'batal_siapkan'];
                $hasil['pesan'] = '📦 Ditandai Sedang Disiapkan (semua barang tercentang) ✓';
                break;
            case 'batal_siap':
            case 'batal_siapkan':
                $ids = array_values(array_filter(array_map('intval', explode(',', (string)Util::post('order_ids', '')))));
                if ($ids) {
                    $milik = array_map('intval', array_column(InvoiceRepo::orders($id), 'id'));
                    OrderRepo::setDisiapkan(array_values(array_intersect($ids, $milik)), false);
                } else {
                    $semuaIds = array_map('intval', array_column(InvoiceRepo::orders($id), 'id'));
                    OrderRepo::setDisiapkan($semuaIds, false);
                }
                KirimRepo::setSiapkan($id, false, false);
                $hasil['pesan'] = '↶ Status Sedang Disiapkan dibatalkan.';
                break;
            case 'ready':
                KirimRepo::setPaketReady($id, true);
                $hasil['undo'] = ['aksi' => 'batal_ready'];
                $hasil['pesan'] = '🏷️ Paket ditandai PAKET READY (Siap Kirim) ✓';
                break;
            case 'batal_ready':
                KirimRepo::setPaketReady($id, false);
                $hasil['pesan'] = '↶ Dikembalikan ke status Sedang Disiapkan.';
                break;
            case 'toggle_barang':
                $oid = (int)Util::post('order_id', 0);
                $nyala = (string)Util::post('siap', '1') === '1';
                $milik = array_map('intval', array_column(InvoiceRepo::orders($id), 'id'));
                if (!in_array($oid, $milik, true)) throw new RuntimeException('Barang tidak ditemukan di invoice ini.');
                OrderRepo::setDisiapkan([$oid], $nyala);
                $hasil['pesan'] = $nyala ? '✓ Barang ditandai sudah masuk plastik/dus.' : '⚠️ Barang ditandai masih dicari / terselip.';
                break;
            case 'resi':
                $resi = trim((string)Util::post('resi', ''));
                if ($resi === '') throw new InvalidArgumentException('Nomor resi kosong.');
                if (Label::baca($resi)) throw new InvalidArgumentException('Itu label MJI, bukan nomor resi. Pindai barcode resi dari kurir / Shopee.');
                $r = KirimRepo::simpanResi($id, $resi, false, $slot);
                $hasil['baru_tempel'] = true;
                $hasil['deteksi_kurir'] = $r['deteksi_kurir'] ?? '';
                $hasil['undo'] = ['aksi' => 'batal_resi', 'resi_lama' => $r['resi_lama'], 'slot' => $r['slot'], 'baru_dikirim' => '0'];
                $infoSlot = !empty($r['deteksi_kurir'])
                    ? ' → Otomatis: ' . $r['deteksi_kurir']
                    : (!empty($r['slot_label']) ? ' (' . $r['slot_label'] . ')' : '');
                $hasil['pesan'] = '🏷️ Resi ' . $resi . $infoSlot . ' · Paket Ready ✓';
                $slot = ''; // otomatis pindah ke slot kosong berikutnya bila masih ada
                break;
            case 'batal_resi':
                KirimRepo::simpanResi($id, (string)Util::post('resi_lama', ''), false, $slot);
                if (Util::post('baru_dikirim') === '1') KirimRepo::setDikirim([$id], false);
                $hasil['pesan'] = 'Dibatalkan — resi dikembalikan.';
                break;
            case 'drop':
            case 'kirim':
                KirimRepo::setPaketReady($id, true);
                $n = KirimRepo::setDikirim([$id], true);
                $hasil['undo'] = ['aksi' => 'batal_kirim', 'baru_dikirim' => $n ? '1' : '0'];
                $hasil['pesan'] = KirimRepo::punya((string)$inv['ship_method'], 'ambil')
                    ? 'Ditandai sudah diambil ✓'
                    : (KirimRepo::punya((string)$inv['ship_method'], 'ojek') ? 'Ditandai sudah diserahkan ke ojek ✓' : '🚚 Dikonfirmasi sudah dikirim / didrop ke ekspedisi ✓');
                break;
            case 'batal_kirim':
                if (Util::post('baru_dikirim') === '1') KirimRepo::setDikirim([$id], false);
                $hasil['pesan'] = 'Dibatalkan — kembali ke Paket Ready.';
                break;
            case 'metode':
                $m = (string)Util::post('metode', '');
                if (!isset(KirimRepo::METODE[$m]) || $m === 'lainnya') throw new InvalidArgumentException('Pilih cara kirim.');
                KirimRepo::atur($id, $m, true);
                $hasil['pesan'] = 'Cara kirim: ' . KirimRepo::METODE[$m] . '.';
                break;
            case 'tambah_koli':
                $m = (string)Util::post('metode', 'jnt');
                if ($m === 'co_resi') {
                    KirimRepo::atur($id, 'co_resi', true);
                    $cidBaru = ShopeeRepo::buatUntukInvoice($id, 'nanti', '', true);
                    $slot = 'c' . $cidBaru;
                    $hasil['pesan'] = 'Paket Split CO Shopee tambahan dibuat ✓';
                } else {
                    $sidBaru = ShipmentRepo::tambahPaketSplit($id, [
                        'method' => in_array($m, ['jnt', 'paxel', 'ojek'], true) ? $m : 'jnt',
                        'recipient_name' => (string)Util::post('recipient_name', ''),
                        'address' => (string)Util::post('address', ''),
                        'city' => (string)Util::post('city', ''),
                    ]);
                    $slot = 's' . $sidBaru;
                    $hasil['pesan'] = 'Paket ' . (KirimRepo::METODE[$m] ?? $m) . ' tambahan dibuat ✓';
                }
                break;
            default:
                throw new InvalidArgumentException('Aksi tidak dikenal.');
        }
        $hasil['kartu'] = kirim_kartu($id, $slot);
        $hasil['siap_drop_n'] = $hasil['kartu']['siap_drop_n'];
        $hasil['ringkasan_tahap'] = $hasil['kartu']['ringkasan_tahap'];
        Util::json($hasil);
    } catch (Throwable $ex) { Util::json(['ok' => false, 'pesan' => $ex->getMessage()]); }
}

/* =====================================================================
   v32 — Laporan Bukti Sudah Didrop ke Ekspedisi (List, Excel, CSV, Cetak/PDF Serah Terima)
   ===================================================================== */

function kirim_filter_bukti_drop(): array
{
    return [
        'dari'    => trim((string)Util::get('dari', '')),
        'sampai'  => trim((string)Util::get('sampai', '')),
        'metode'  => trim((string)Util::get('metode', '')),
        'q'       => trim((string)Util::get('q', '')),
        'trip_id' => (int)Util::get('trip_id', TripKerja::id()),
    ];
}

function act_kirim_bukti_drop(): void
{
    $f = kirim_filter_bukti_drop();
    $lap = KirimRepo::laporanBuktiDrop($f);
    View::render('kirim/bukti_drop', [
        'f'           => $f,
        'rows'        => $lap['rows'],
        'ringkasan'   => $lap['ringkasan'],
        'total_paket' => $lap['total_paket'],
        'total_koli'  => $lap['total_koli'],
        'trips'       => Db::all('SELECT id, name FROM trips ORDER BY id DESC'),
    ], 'Bukti Sudah Didrop ke Ekspedisi');
}

function act_kirim_bukti_drop_csv(): void
{
    $f = kirim_filter_bukti_drop();
    $lap = KirimRepo::laporanBuktiDrop($f);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bukti-drop-ekspedisi-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No', 'Waktu Drop', 'Petugas Drop', 'No. Invoice', 'Nama Customer', 'Nama Penerima', 'No. WA', 'Ekspedisi Pilihan', 'Nomor Resi', 'Jml Koli', 'Total Pcs', 'Alamat Tujuan', 'Batch / Trip']);
    foreach ($lap['rows'] as $idx => $r) {
        fputcsv($out, Util::csvBaris([
            $idx + 1,
            (string)$r['shipped_at'],
            (string)($r['shipped_by'] ?? 'admin'),
            (string)$r['number'],
            (string)$r['invoice_name'],
            (string)$r['penerima'],
            (string)$r['wa'],
            (string)$r['ekspedisi_teks'],
            (string)$r['resi_teks'],
            (int)$r['jml_koli'],
            (int)$r['total_pcs'],
            (string)$r['alamat_ringkas'],
            (string)($r['trip_name'] ?? ''),
        ]));
    }
    fclose($out);
    exit;
}

function act_kirim_bukti_drop_xls(): void
{
    $f = kirim_filter_bukti_drop();
    $lap = KirimRepo::laporanBuktiDrop($f);
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="bukti-drop-ekspedisi-' . date('Ymd-His') . '.xls"');
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="utf-8"><style>table{border-collapse:collapse;font-family:Arial,sans-serif;font-size:11pt}th,td{border:1px solid #333;padding:6px 8px;vertical-align:top}th{background:#1E2150;color:#fff;font-weight:bold}.mono{mso-number-format:"\@"}</style></head><body>';
    echo '<h3>LAPORAN BUKTI PAKET SUDAH DIDROP KE EKSPEDISI — ' . e(Settings::get('business_name', '@maujastipih')) . '</h3>';
    echo '<p>Dicetak pada: ' . e(Util::fmtDateTime(Util::now())) . ' · Total Paket: <b>' . (int)$lap['total_paket'] . '</b> · Total Koli: <b>' . (int)$lap['total_koli'] . '</b></p>';
    echo '<table><thead><tr><th>No</th><th>Waktu Drop</th><th>Petugas</th><th>No. Invoice</th><th>Nama Customer</th><th>Nama Penerima</th><th>Ekspedisi Pilihan</th><th>Nomor Resi</th><th>Koli</th><th>Pcs</th><th>Alamat Tujuan</th><th>Batch / Trip</th></tr></thead><tbody>';
    foreach ($lap['rows'] as $idx => $r) {
        echo '<tr>'
           . '<td>' . ($idx + 1) . '</td>'
           . '<td>' . e((string)$r['shipped_at']) . '</td>'
           . '<td>' . e((string)($r['shipped_by'] ?? 'admin')) . '</td>'
           . '<td class="mono">' . e((string)$r['number']) . '</td>'
           . '<td><b>' . e((string)$r['invoice_name']) . '</b></td>'
           . '<td>' . e((string)$r['penerima']) . '</td>'
           . '<td><b>' . e((string)$r['ekspedisi_teks']) . '</b></td>'
           . '<td class="mono">' . e((string)$r['resi_teks']) . '</td>'
           . '<td>' . (int)$r['jml_koli'] . '</td>'
           . '<td>' . (int)$r['total_pcs'] . '</td>'
           . '<td>' . e((string)$r['alamat_ringkas']) . '</td>'
           . '<td>' . e((string)($r['trip_name'] ?? '')) . '</td>'
           . '</tr>';
    }
    echo '</tbody></table></body></html>';
    exit;
}

function act_kirim_bukti_drop_cetak(): void
{
    $f = kirim_filter_bukti_drop();
    $lap = KirimRepo::laporanBuktiDrop($f);
    header('Content-Type: text/html; charset=utf-8');
    require APP_PATH . '/views/kirim/bukti_drop_cetak.php';
    exit;
}

/* =====================================================================
   v37 — Laporan Biaya Ongkir yang Keluar Khusus Selain PAXEL
   ===================================================================== */

function kirim_filter_ongkir(): array
{
    return [
        'dari'         => trim((string)Util::get('dari', '')),
        'sampai'       => trim((string)Util::get('sampai', '')),
        'metode'       => trim((string)Util::get('metode', '')),
        'status_kirim' => trim((string)Util::get('status_kirim', '')),
        'hanya_isi'    => (string)Util::get('hanya_isi', '1') === '0' ? '0' : '1',
        'q'            => trim((string)Util::get('q', '')),
        'trip_id'      => (int)Util::get('trip_id', TripKerja::id()),
    ];
}

function act_kirim_ongkir(): void
{
    $f = kirim_filter_ongkir();
    $lap = KirimRepo::laporanOngkirNonPaxel($f);
    View::render('kirim/ongkir', [
        'f'                 => $f,
        'rows'              => $lap['rows'],
        'per_kurir'         => $lap['per_kurir'],
        'total_paket'       => $lap['total_paket'],
        'total_ongkir'      => $lap['total_ongkir'],
        'total_sudah_kirim' => $lap['total_sudah_kirim'],
        'total_belum_kirim' => $lap['total_belum_kirim'],
    ], 'Laporan Biaya Ongkir (Selain Paxel)');
}

function act_kirim_ongkir_csv(): void
{
    $f = kirim_filter_ongkir();
    $lap = KirimRepo::laporanOngkirNonPaxel($f);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-ongkir-non-paxel-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No', 'No. Invoice', 'Customer', 'Penerima', 'Ekspedisi (Non-Paxel)', 'Tujuan', 'Berat (kg)', 'Nomor Resi', 'Status Kirim', 'Waktu Kirim', 'Status Invoice', 'Biaya Ongkir (Rp)', 'Batch / Trip']);
    foreach ($lap['rows'] as $idx => $r) {
        fputcsv($out, Util::csvBaris([
            $idx + 1,
            (string)$r['number'],
            (string)$r['invoice_name'],
            (string)($r['real_name'] ?: $r['invoice_name']),
            (string)$r['ekspedisi_teks'],
            (string)$r['tujuan_teks'],
            (float)$r['berat_kg'],
            (string)$r['resi_teks'],
            !empty($r['shipped_at']) ? 'Sudah Dikirim' : 'Belum Dikirim',
            (string)($r['shipped_at'] ?? ''),
            $r['lunas'] ? 'Lunas' : 'Belum Lunas',
            (int)round((float)$r['biaya_ongkir']),
            (string)($r['trip_name'] ?? ''),
        ]));
    }
    fputcsv($out, ['', '', '', '', '', '', '', '', '', '', 'TOTAL ONGKIR', (int)round((float)$lap['total_ongkir']), '']);
    fclose($out);
    exit;
}

function act_kirim_ongkir_xls(): void
{
    $f = kirim_filter_ongkir();
    $lap = KirimRepo::laporanOngkirNonPaxel($f);
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-ongkir-non-paxel-' . date('Ymd-His') . '.xls"');
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="utf-8"><style>table{border-collapse:collapse;font-family:Arial,sans-serif;font-size:11pt}th,td{border:1px solid #333;padding:6px 8px;vertical-align:top}th{background:#1E2150;color:#fff;font-weight:bold}.mono{mso-number-format:"\@"}.num{text-align:right}</style></head><body>';
    echo '<h3>LAPORAN BIAYA ONGKIR KELUAR (SELAIN PAXEL) — ' . e(Settings::get('business_name', '@maujastipih')) . '</h3>';
    echo '<p>Dicetak pada: ' . e(Util::fmtDateTime(Util::now())) . ' · Total Paket: <b>' . (int)$lap['total_paket'] . '</b> · Total Biaya Ongkir: <b>' . e(rp($lap['total_ongkir'])) . '</b></p>';
    echo '<table><thead><tr><th>No</th><th>No. Invoice</th><th>Customer</th><th>Ekspedisi (Non-Paxel)</th><th>Tujuan</th><th>Berat (kg)</th><th>Nomor Resi</th><th>Status Kirim</th><th>Biaya Ongkir (Rp)</th><th>Batch / Trip</th></tr></thead><tbody>';
    foreach ($lap['rows'] as $idx => $r) {
        echo '<tr>'
           . '<td>' . ($idx + 1) . '</td>'
           . '<td class="mono">' . e((string)$r['number']) . '</td>'
           . '<td><b>' . e((string)$r['invoice_name']) . '</b></td>'
           . '<td>' . e((string)$r['ekspedisi_teks']) . '</td>'
           . '<td>' . e((string)$r['tujuan_teks']) . '</td>'
           . '<td class="num">' . e((string)$r['berat_kg']) . '</td>'
           . '<td class="mono">' . e((string)$r['resi_teks']) . '</td>'
           . '<td>' . (!empty($r['shipped_at']) ? 'Sudah Dikirim (' . e(Util::fmtDate($r['shipped_at'])) . ')' : 'Belum Dikirim') . '</td>'
           . '<td class="num"><b>' . (int)round((float)$r['biaya_ongkir']) . '</b></td>'
           . '<td>' . e((string)($r['trip_name'] ?? '')) . '</td>'
           . '</tr>';
    }
    echo '<tr><td colspan="8" style="text-align:right"><b>TOTAL BIAYA ONGKIR (SELAIN PAXEL)</b></td><td class="num"><b>' . (int)round((float)$lap['total_ongkir']) . '</b></td><td></td></tr>';
    echo '</tbody></table></body></html>';
    exit;
}
