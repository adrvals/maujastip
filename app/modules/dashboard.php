<?php
function act_dashboard_index(): void
{
    // Bila admin memilih batch/trip dari dropdown di Dashboard, langsung sinkronkan ke Buku Trip aktif (TripKerja)
    // agar seluruh menu lain, Kerja Hari Ini, dan Kalkulator otomatis berpindah ke Buku Trip yang sama!
    if (array_key_exists('trip_id', $_GET)) {
        $pilihTrip = (int)Util::get('trip_id', 0);
        if ($pilihTrip > 0 && TripRepo::find($pilihTrip)) {
            TripKerja::pilih($pilihTrip);
        }
    }

    $f = [
        'from'        => (string)Util::get('from', ''),
        'to'          => (string)Util::get('to', ''),
        'period_id'   => (int)Util::get('period_id', 0),
        'trip_id'     => array_key_exists('trip_id', $_GET) ? (int)Util::get('trip_id', 0) : TripKerja::id(),
        'customer_id' => (int)Util::get('customer_id', 0),
        'source'      => (string)Util::get('source', ''),
        'status'      => (string)Util::get('status', ''),
        'packing'     => (string)Util::get('packing', ''),
        'category_id' => (int)Util::get('category_id', 0),
    ];

    $rentang = (string)Util::get('rentang', $f['from'] !== '' || $f['to'] !== '' ? 'sendiri' : ($f['trip_id'] ? 'semua' : '90'));
    if ($rentang !== 'sendiri' && $rentang !== 'semua') {
        $hari = max(1, (int)$rentang);
        $f['from'] = date('Y-m-d', strtotime('-' . ($hari - 1) . ' days'));
        $f['to']   = Util::today();
    }
    $f['rentang'] = $rentang;

    $periode = Periods::current();
    $tripAktif = $f['trip_id'] ? TripRepo::find($f['trip_id']) : (TripRepo::berjalan()[0] ?? null);
    $ringkasPeriode = Db::first("SELECT
            (SELECT COUNT(DISTINCT customer_id) FROM invoices WHERE period_id = ? AND status <> 'batal') AS customer,
            (SELECT COALESCE(SUM(qty),0) FROM orders WHERE period_id = ? AND deleted_at IS NULL) AS barang,
            (SELECT COUNT(*) FROM orders WHERE period_id = ? AND deleted_at IS NULL) AS baris",
        [(int)$periode['id'], (int)$periode['id'], (int)$periode['id']]);

    $prio = Prioritas::aktif() ? Db::all("SELECT c.id, c.invoice_name, c.prio_tier, c.prio_rank, c.prio_total,
            (SELECT COALESCE(SUM(CASE WHEN i.balance > 0 THEN i.balance ELSE 0 END), 0) FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL AND i.status <> 'batal') AS sisa
        FROM customers c WHERE c.prio_rank > 0 AND (c.merged_into IS NULL OR c.merged_into = 0)
        ORDER BY (CASE WHEN (SELECT COALESCE(SUM(CASE WHEN i.balance > 0 THEN i.balance ELSE 0 END), 0) FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL AND i.status <> 'batal') > 0.5 THEN 0 ELSE 1 END), c.prio_rank DESC, c.prio_total DESC LIMIT 6") : [];

    $s = Stats::overview($f);
    $perKurs = array_map(static fn($r) => [
        'currency' => (string)($r['currency'] ?? 'IDR'),
        'n'        => (int)($r['jumlah'] ?? 0),
        'asli'     => (float)($r['total_asli'] ?? 0),
        'idr'      => (float)($r['total_idr'] ?? 0),
        'belum'    => (int)($r['tanpa_kurs'] ?? 0),
    ], $s['per_mata_uang'] ?? []);
    $perSumber = Stats::sourceBreakdown($f['from'] ?: null, $f['to'] ?: null, (int)$f['trip_id']);
    $topCust   = Stats::topCustomers(8, $f['from'] ?: null, $f['to'] ?: null, (int)$f['trip_id']);
    $topBarang = Stats::topItems(10, $f['from'] ?: null, $f['to'] ?: null, (int)$f['trip_id']);

    View::render('dashboard/index', [
        'prio'           => $prio,
        'f'              => $f,
        'trip'           => $tripAktif,
        'tripJalan'      => TripRepo::berjalanKah($tripAktif),
        'batchStat'      => $f['trip_id'] ? TripRepo::statistik((int)$f['trip_id']) : null,
        'peringatan'     => TripRepo::peringatan(),
        'ringkasPeriode' => $ringkasPeriode,
        's'              => $s,
        'statusInv'      => Stats::invoiceStatusBreakdown($f),
        'sumber'         => $perSumber,
        'perSumber'      => $perSumber,
        'perKurs'        => $perKurs,
        'top'            => $topCust,
        'topCust'        => $topCust,
        'topBarang'      => $topBarang,
        'kategori'       => Stats::expenseByCategory($f['from'] ?: null, $f['to'] ?: null, (int)$f['trip_id']),
        'harian'         => Stats::dailyCash(14, (int)$f['trip_id']),
        'periods'        => Periods::listRecent(20),
        'trips'          => TripRepo::semua(),
        'sources'        => Db::all('SELECT * FROM sources WHERE active = 1 ORDER BY sort'),
        'kategoriList'   => ExpenseRepo::categories(),
        'periodeAktif'   => Periods::current(),
    ], 'Dashboard');
}
