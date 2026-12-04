<?php
function act_payments_index(): void
{
    $f = ['q' => trim((string)Util::get('q', '')), 'kind' => (string)Util::get('kind', ''),
          'from' => (string)Util::get('from', ''), 'to' => (string)Util::get('to', '')];
    $page = max(1, (int)Util::get('page', 1)); $per = 50;
    // v1.7.9: hanya pembayaran di buku trip yang dibuka (mengikuti trip invoice-nya; yang belum menempel ke invoice ikut trip-nya sendiri)
    $w = ['((COALESCE(py.invoice_id,0) > 0 AND py.invoice_id IN (SELECT id FROM invoices WHERE trip_id = ?)) OR (COALESCE(py.invoice_id,0) = 0 AND py.trip_id = ?))']; $a = [TripKerja::id(), TripKerja::id()];
    if ($f['q'] !== '') { $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(py.sender_name) LIKE ? OR LOWER(i.number) LIKE ?)';
        $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%'; }
    if ($f['kind'] !== '') { $w[] = 'py.kind = ?'; $a[] = $f['kind']; }
    if ($f['from'] !== '') { $w[] = 'py.paid_at >= ?'; $a[] = $f['from']; }
    if ($f['to'] !== '') { $w[] = 'py.paid_at <= ?'; $a[] = $f['to']; }
    $base = 'FROM payments py LEFT JOIN customers c ON c.id = py.customer_id LEFT JOIN invoices i ON i.id = py.invoice_id WHERE ' . implode(' AND ', $w);
    // hitungan ringkasan tidak perlu menyambung customer/invoice kecuali sedang mencari
    $baseHitung = $f['q'] !== '' ? $base : 'FROM payments py WHERE ' . implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*) ' . $baseHitung, $a, 0);
    $page = min($page, max(1, (int)ceil($total / max(1, $per))));   // halaman di luar rentang → halaman terakhir
    $rows = Db::all('SELECT py.*, c.invoice_name, c.code, i.number ' . $base . ' ORDER BY py.paid_at DESC, py.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);
    View::render('payments/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total,
        // v1.7.8 (audit): hanya uang nyata (pemakaian saldo & penyesuaian cuma pindah alokasi, bukan uang masuk)
        'sum' => (float)Db::val("SELECT COALESCE(SUM(py.amount),0) " . $baseHitung . " AND py.voided_at IS NULL AND COALESCE(py.method,'') NOT IN ('store credit','penyesuaian')", $a, 0),
    ], 'Pembayaran & DP');
}

/** Parameter tab "Perlu ditagih" dari alamat (dipakai halaman dan unduhan CSV). */
function tagih_param(): array
{
    $tripId = TripKerja::id();   // v1.7.9: mengikuti buku trip yang dibuka (pilih di bilah Buku trip)
    $status = (string)Util::get('status', 'semua'); if (!in_array($status, ['semua', 'kunci'], true)) $status = 'semua';
    $maks = Tagih::maks(Util::get('maks', '50'));
    $urut = Tagih::urut(Util::get('urut', 'sisa'));
    return compact('tripId', 'status', 'maks', 'urut');
}

/** Tab "Perlu ditagih": invoice satu trip yang pembayarannya masih jauh dari total. Hanya membaca data. */
function act_payments_tagih(): void
{
    $p = tagih_param();
    $d = Tagih::daftar($p['tripId'], $p['maks'], $p['status'], $p['urut']);
    // Paginasi tampilan saja: ringkasan (jumlah & total sisa) dan unduhan CSV tetap menghitung SEMUA baris.
    $per = 100; $total = count($d['rows']); $pages = max(1, (int)ceil($total / $per));
    $page = min(max(1, (int)Util::get('page', 1)), $pages);
    $rows = array_slice($d['rows'], ($page - 1) * $per, $per);
    View::render('payments/tagih', $p + ['trips' => Tagih::trips(), 'rows' => $rows, 'ringkas' => $d['ringkas'],
        'page' => $page, 'pages' => $pages, 'total' => $total], 'Pembayaran & DP');
}

function act_payments_tagih_unduh(): void
{
    Persetujuan::hanyaOwner('Ekspor data customer');   // v30 #17 (A)
    $p = tagih_param();
    $d = Tagih::daftar($p['tripId'], $p['maks'], $p['status'], $p['urut']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="perlu-ditagih-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Customer', 'Invoice', 'Trip', 'Total', 'Dibayar', 'Sisa', 'Persen terbayar', 'Umur (hari)', 'Status invoice', 'WhatsApp'], ',', '"', '');
    foreach ($d['rows'] as $r) fputcsv($o, Util::csvBaris([$r['invoice_name'], $r['number'], $r['trip_name'], (int)$r['total'], (int)$r['paid'], (int)$r['sisa'],
        (int)floor($r['persen']), $r['umur'], $r['draft'] ? 'draft' : 'dikunci', $r['wa']]), ',', '"', '');
    fclose($o);
    exit;
}

function act_payments_create(): void
{
    $invoiceId = (int)Util::get('invoice_id', 0);
    $inv = $invoiceId ? InvoiceRepo::find($invoiceId) : null;
    if (Util::isPost()) {
        try {
            // Uang masuk selalu untuk membayar sebuah invoice, jadi invoice-nya wajib dipilih.
            // Kalau memang belum ada invoice yang cocok, buat invoicenya lebih dulu —
            // dengan begitu tidak ada lagi pembayaran menggantung yang sulit dilacak.
            if (!(int)Util::post('invoice_id', 0)) {
                throw new InvalidArgumentException('Pilih dulu invoice yang dibayar. Kalau invoicenya belum ada, buat dulu di halaman Invoice, baru catat pembayarannya.');
            }
            // v30 #17: pembayaran manual tanpa mutasi bank → perlu persetujuan (sesuai aturan admin)
            $nominalBayar = Util::idr(Util::parseHarga(Util::post('amount', 0)));
            if ($nominalBayar != 0.0) Gerbang::bayarManual((int)Util::post('invoice_id', 0), $nominalBayar, (string)Util::post('method', 'BCA'), url('invoices/view', ['id' => (int)Util::post('invoice_id', 0)]));
            PaymentRepo::record([
                'customer_id' => (int)Util::post('customer_id', 0),
                'invoice_id' => (int)Util::post('invoice_id', 0) ?: null,
                'amount' => Util::post('amount', 0),
                'kind' => (string)Util::post('kind', 'dp'),
                'method' => (string)Util::post('method', 'BCA'),
                'sender_name' => (string)Util::post('sender_name', ''),
                'paid_at' => (string)Util::post('paid_at', Util::today()),
                'note' => (string)Util::post('note', ''),
                'save_alias' => (bool)Util::post('save_alias', false),
                'cegah_dobel' => true,
            ]);
            Util::flash('ok', 'Pembayaran dicatat dan invoice diperbarui.');
            $back = (int)Util::post('invoice_id', 0);
            Util::redirect($back ? url('invoices/view', ['id' => $back]) : url('payments'));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    }
    View::render('payments/create', [
        'inv' => $inv,
        'customers' => CustomerRepo::pilihan(),
        'invoices' => $inv ? [] : [],
        'metode' => PaymentRepo::metode(),
    ], 'Catat Pembayaran');
}

function act_payments_void(): void
{
    if (!Util::isPost()) Util::redirect(url('payments'));
    try {
        Gerbang::batalBayar((int)Util::post('id', 0), mb_substr((string)Util::post('reason', ''), 0, 300), url('payments'));   // v30 #17
        PaymentRepo::void((int)Util::post('id', 0), mb_substr((string)Util::post('reason', 'Dibatalkan admin'), 0, 300));
        Util::flash('ok', 'Pembayaran dibatalkan. Transaksi bank asli tetap tersimpan dan bisa dicocokkan ulang.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('payments'));
}
