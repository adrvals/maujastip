<?php
function reports_filter(): array
{
    if (array_key_exists('trip_id', $_GET)) {
        $pilih = (int)Util::get('trip_id', 0);
        if ($pilih > 0 && TripRepo::find($pilih)) {
            TripKerja::pilih($pilih);
        }
    }
    $tripId = array_key_exists('trip_id', $_GET) ? (int)Util::get('trip_id', 0) : TripKerja::id();
    $adaRentangManual = isset($_GET['from']) || isset($_GET['to']);
    $tgl = fn($v, $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : $d;

    // Bila sedang membuka Buku Trip tertentu dan admin tidak memfilter tanggal manual,
    // otomatis cakup tanggal awal Buku Trip tersebut sampai hari ini agar seluruh data trip tampil utuh!
    $defFrom = Util::addDays(Util::today(), -30);
    $defTo   = Util::today();
    if ($tripId > 0 && !$adaRentangManual) {
        $tr = TripRepo::find($tripId);
        $minOrd = (string)Db::val('SELECT MIN(order_date) FROM orders WHERE trip_id = ? AND deleted_at IS NULL', [$tripId], '');
        $minExp = (string)Db::val('SELECT MIN(tx_date) FROM expenses WHERE trip_id = ?', [$tripId], '');
        $minPay = (string)Db::val('SELECT MIN(paid_at) FROM payments WHERE trip_id = ? AND voided_at IS NULL', [$tripId], '');
        $kandidat = array_values(array_filter([
            (string)($tr['start_date'] ?? ''),
            substr((string)($tr['created_at'] ?? ''), 0, 10),
            $minOrd, $minExp, $minPay,
        ], fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)));
        if ($kandidat) {
            sort($kandidat);
            $defFrom = $kandidat[0];
        } else {
            $defFrom = Util::addDays(Util::today(), -365);
        }
        if (!empty($tr['end_date']) && $tr['end_date'] > $defTo) {
            $defTo = (string)$tr['end_date'];
        }
    }

    $from = $tgl(Util::get('from', ''), $defFrom);
    $to   = $tgl(Util::get('to', ''), $defTo);
    if ($to < $from) [$from, $to] = [$to, $from];

    return [
        'from'        => $from,
        'to'          => $to,
        'ada_tanggal' => $adaRentangManual,
        'jenis'       => (string)Util::get('jenis', 'invoice'),
        'period_id'   => (int)Util::get('period_id', 0),
        'trip_id'     => $tripId,
        'customer_id' => (int)Util::get('customer_id', 0),
        'currency'    => (string)Util::get('currency', ''),
        'category_id' => (int)Util::get('category_id', 0),
        'status'      => (string)Util::get('status', ''),
    ];
}

function reports_data(array $f): array
{
    $from = $f['from']; $to = $f['to'];
    $adaTanggal = !empty($f['ada_tanggal']);
    switch ($f['jenis']) {
        case 'pembayaran':
            $w = ['py.voided_at IS NULL']; $a = [];
            if ($adaTanggal || !$f['trip_id']) { $w[] = 'py.paid_at BETWEEN ? AND ?'; $a[] = $from; $a[] = $to; }
            if ($f['customer_id']) { $w[] = 'py.customer_id = ?'; $a[] = $f['customer_id']; }
            if ($f['trip_id']) {
                $w[] = '(py.trip_id = ? OR py.invoice_id IN (SELECT id FROM invoices WHERE trip_id = ?))';
                $a[] = $f['trip_id'];
                $a[] = $f['trip_id'];
            }
            if ($f['period_id']) { $w[] = 'py.invoice_id IN (SELECT id FROM invoices WHERE period_id = ?)'; $a[] = $f['period_id']; }
            $rows = Db::all('SELECT py.paid_at, c.invoice_name, i.number, py.kind, py.method, py.sender_name, py.amount
                             FROM payments py LEFT JOIN customers c ON c.id = py.customer_id LEFT JOIN invoices i ON i.id = py.invoice_id
                             WHERE ' . implode(' AND ', $w) . ' ORDER BY py.paid_at DESC, py.id DESC', $a);
            return ['judul' => 'Laporan Pembayaran & DP',
                'headers' => ['Tanggal','Customer','Invoice','Jenis','Metode','Pengirim','Jumlah'],
                'align' => ['L','L','L','L','L','L','R'],
                'rows' => array_map(fn($r) => [Util::fmtDate($r['paid_at']), $r['invoice_name'], $r['number'],
                    PaymentRepo::KINDS[$r['kind']] ?? $r['kind'], $r['method'], $r['sender_name'], Util::rp($r['amount'])], $rows),
                'total' => array_sum(array_map(fn($r) => in_array((string)$r['method'], ['store credit', 'penyesuaian'], true) ? 0 : (float)$r['amount'], $rows))];

        case 'pengeluaran':
            $w = ['1=1']; $a = [];
            if ($adaTanggal || !$f['trip_id']) { $w[] = 'e.tx_date BETWEEN ? AND ?'; $a[] = $from; $a[] = $to; }
            if ($f['currency'] !== '') { $w[] = 'e.currency = ?'; $a[] = strtoupper($f['currency']); }
            if ($f['category_id']) { $w[] = 'e.category_id = ?'; $a[] = $f['category_id']; }
            if ($f['trip_id']) { $w[] = 'e.trip_id = ?'; $a[] = $f['trip_id']; }
            $rows = Db::all('SELECT e.tx_date, k.name AS kategori, e.description, e.vendor, e.currency, e.amount_original,
                             e.rate, e.rate_base, e.amount_idr, e.rate_status, t.name AS trip
                             FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id LEFT JOIN trips t ON t.id = e.trip_id
                             WHERE ' . implode(' AND ', $w) . ' ORDER BY e.tx_date DESC, e.id DESC', $a);
            return ['judul' => 'Laporan Pengeluaran',
                'headers' => ['Tanggal','Kategori','Keterangan','Vendor','Mata Uang','Nominal Asli','Kurs','Nilai IDR','Trip'],
                'align' => ['L','L','L','L','C','R','L','R','L'],
                'rows' => array_map(fn($r) => [Util::fmtDate($r['tx_date']), $r['kategori'], $r['description'], $r['vendor'],
                    $r['currency'], Util::num($r['amount_original'], 2),
                    $r['rate_status'] === 'belum' ? 'BELUM DIISI' : ($r['currency'] === 'IDR' ? '-' : Fx::format($r['currency'], (float)$r['rate'], (int)$r['rate_base'])),
                    $r['rate_status'] === 'belum' ? '-' : Util::rp($r['amount_idr']), $r['trip']], $rows),
                'total' => array_sum(array_column($rows, 'amount_idr'))];

        case 'mata_uang':
            $rows = ExpenseRepo::byCurrency($adaTanggal || !$f['trip_id'] ? $from : null, $adaTanggal || !$f['trip_id'] ? $to : null, $f);
            return ['judul' => 'Rekap Pengeluaran per Mata Uang',
                'headers' => ['Mata Uang','Transaksi','Nominal Asli','Nilai IDR','Belum Berkurs'],
                'align' => ['L','R','R','R','C'],
                'rows' => array_map(fn($r) => [$r['currency'], (int)$r['jumlah'], Util::num($r['total_asli'], 2),
                    Util::rp($r['total_idr']), (int)$r['tanpa_kurs']], $rows),
                'total' => array_sum(array_column($rows, 'total_idr'))];

        case 'order':
            $w = ['o.deleted_at IS NULL']; $a = [];
            if ($adaTanggal || !$f['trip_id']) { $w[] = 'o.order_date BETWEEN ? AND ?'; $a[] = $from; $a[] = $to; }
            if ($f['customer_id']) { $w[] = 'o.customer_id = ?'; $a[] = $f['customer_id']; }
            if ($f['trip_id']) { $w[] = 'o.trip_id = ?'; $a[] = $f['trip_id']; }
            $rows = Db::all('SELECT o.order_date, c.invoice_name, o.item_name, o.qty, o.billed_qty, o.unit_price, o.subtotal, o.source, o.status, i.number
                             FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN invoices i ON i.id = o.invoice_id
                             WHERE ' . implode(' AND ', $w) . ' ORDER BY o.order_date DESC, o.id DESC', $a);
            return ['judul' => 'Laporan Order',
                'headers' => ['Tanggal','Customer','Barang','Qty','Ditagih','Harga','Subtotal','Sumber','Status','Invoice'],
                'align' => ['L','L','L','R','R','R','R','L','L','L'],
                'rows' => array_map(fn($r) => [Util::fmtDate($r['order_date']), $r['invoice_name'], $r['item_name'],
                    (int)$r['qty'], (int)$r['billed_qty'], Util::rp($r['unit_price']), Util::rp($r['subtotal']),
                    $r['source'], Util::statusLabel($r['status']), $r['number']], $rows),
                'total' => array_sum(array_column($rows, 'subtotal'))];

        case 'ongkir_non_paxel':
            $lap = KirimRepo::laporanOngkirNonPaxel([
                'trip_id'   => (int)$f['trip_id'],
                'dari'      => $adaTanggal || !$f['trip_id'] ? $from : '',
                'sampai'    => $adaTanggal || !$f['trip_id'] ? $to : '',
                'hanya_isi' => '1',
            ]);
            return [
                'judul'   => 'Laporan Biaya Ongkir Keluar (Selain Paxel)',
                'headers' => ['Invoice','Customer','Ekspedisi (Non-Paxel)','Tujuan','Berat (kg)','Nomor Resi','Status Kirim','Biaya Ongkir'],
                'align'   => ['L','L','L','L','R','L','L','R'],
                'rows'    => array_map(fn($r) => [
                    $r['number'],
                    $r['invoice_name'],
                    $r['ekspedisi_teks'],
                    $r['tujuan_teks'],
                    (string)$r['berat_kg'] . ' kg',
                    $r['resi_teks'],
                    !empty($r['shipped_at']) ? 'Sudah (' . Util::fmtDate($r['shipped_at']) . ')' : 'Belum Dikirim',
                    Util::rp($r['biaya_ongkir']),
                ], $lap['rows']),
                'total'   => (float)$lap['total_ongkir'],
            ];

        case 'pengiriman':
            $w = ['1=1']; $a = [];
            if ($adaTanggal || !$f['trip_id']) { $w[] = 'SUBSTR(s.created_at,1,10) BETWEEN ? AND ?'; $a[] = $from; $a[] = $to; }
            if ($f['customer_id']) { $w[] = 's.customer_id = ?'; $a[] = $f['customer_id']; }
            if ($f['trip_id']) { $w[] = 'i.trip_id = ?'; $a[] = $f['trip_id']; }
            $rows = Db::all('SELECT s.*, c.invoice_name, i.number FROM shipments s LEFT JOIN customers c ON c.id = s.customer_id
                             LEFT JOIN invoices i ON i.id = s.invoice_id WHERE ' . implode(' AND ', $w) . ' ORDER BY s.id DESC LIMIT 1000', $a);
            return ['judul' => 'Laporan Pengiriman',
                'headers' => ['Invoice','Customer','Penerima','Kota','Metode','Koli','Berat','Resi','Status'],
                'align' => ['L','L','L','L','L','R','R','L','L'],
                'rows' => array_map(fn($r) => [$r['number'], $r['invoice_name'], $r['recipient_name'], $r['city'],
                    ShipmentRepo::METHODS[$r['method']] ?? $r['method'], (int)$r['packages'], Util::num($r['weight'], 1),
                    $r['awb'], ShipmentRepo::STATUSES[$r['status']] ?? $r['status']], $rows),
                'total' => 0];

        default:
            $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL']; $a = [];
            if ($adaTanggal || !$f['trip_id']) {
                $w[] = '(p.end_date IS NULL OR p.end_date >= ? OR SUBSTR(i.created_at,1,10) >= ?)';
                $w[] = '(p.start_date IS NULL OR p.start_date <= ? OR SUBSTR(i.created_at,1,10) <= ?)';
                array_push($a, $from, $from, $to, $to);
            }
            if ($f['period_id']) { $w[] = 'i.period_id = ?'; $a[] = $f['period_id']; }
            if ($f['trip_id']) { $w[] = 'i.trip_id = ?'; $a[] = $f['trip_id']; }
            if ($f['customer_id']) { $w[] = 'i.customer_id = ?'; $a[] = $f['customer_id']; }
            if ($f['status'] !== '') { $w[] = 'i.status = ?'; $a[] = $f['status']; }
            $rows = Db::all('SELECT i.number, c.invoice_name, p.start_date, p.end_date, i.total, i.paid, i.balance, i.status, i.version
                             FROM invoices i JOIN customers c ON c.id = i.customer_id LEFT JOIN periods p ON p.id = i.period_id
                             WHERE ' . implode(' AND ', $w) . ' ORDER BY i.id DESC', $a);
            return ['judul' => 'Laporan Invoice',
                'headers' => ['Nomor','Customer','Periode','Total','Dibayar','Sisa','Status','Versi'],
                'align' => ['L','L','L','R','R','R','L','C'],
                'rows' => array_map(fn($r) => [$r['number'], $r['invoice_name'],
                    ($r['start_date'] ? Util::fmtDate($r['start_date']) . ' - ' . Util::fmtDate($r['end_date']) : '—'),
                    Util::rp($r['total']), Util::rp($r['paid']), Util::rp($r['balance']),
                    Util::statusLabel($r['status']), 'v' . (int)$r['version']], $rows),
                'total' => array_sum(array_column($rows, 'total'))];
    }
}

function act_reports_index(): void
{
    $f = reports_filter();
    $d = reports_data($f);
    $fOverview = $f;
    if ($f['trip_id'] && empty($f['ada_tanggal'])) {
        $fOverview['from'] = '';
        $fOverview['to'] = '';
    }
    View::render('reports/index', [
        'f' => $f, 'd' => $d,
        'periods' => Periods::listRecent(20),
        'trips' => Db::all('SELECT * FROM trips ORDER BY id DESC'),
        'kategori' => ExpenseRepo::categories(),
        'currencies' => Fx::currencies(),
        'customers' => CustomerRepo::pilihan(),
        'ringkas' => Stats::overview($fOverview),
    ], 'Laporan');
}

function act_reports_export(): void
{
    $f = reports_filter();
    if (!in_array((string)$f['jenis'], ['pengeluaran', 'mata_uang'], true)) Persetujuan::hanyaOwner('Ekspor data customer');
    $d = reports_data($f);
    $format = (string)Util::get('format', 'xlsx');
    $nama = 'laporan-' . preg_replace('/[^a-z0-9_-]/i', '', (string)$f['jenis']) . '-' . $f['from'] . '_' . $f['to'] . '-' . bin2hex(random_bytes(5));
    $dir = STORAGE_PATH . '/exports';
    Util::ensureDir($dir);
    $rows = array_merge([$d['headers']], $d['rows']);

    if ($format === 'csv') {
        $file = $dir . '/' . $nama . '.csv';
        XlsxWriter::csv($file, $rows);
    } elseif ($format === 'pdf') {
        $file = $dir . '/' . $nama . '.pdf';
        PdfWriter::table($file, $d['judul'], $d['headers'], $d['rows'], [
            'align' => $d['align'],
            'subtitle' => Settings::get('business_name') . ' · ' . Util::fmtDate($f['from']) . ' s/d ' . Util::fmtDate($f['to'])
                . ' · dibuat ' . Util::fmtDateTime(Util::now()),
        ]);
    } else {
        $file = $dir . '/' . $nama . '.xlsx';
        XlsxWriter::write($file, $rows, mb_substr($d['judul'], 0, 30));
    }
    Audit::log('laporan_diekspor', 'report', $f['jenis'], null, ['format' => $format, 'baris' => count($d['rows'])]);
    Util::redirect(url('file/download', ['f' => basename($file)]));
}
