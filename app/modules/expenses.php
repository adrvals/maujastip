<?php
function act_expenses_index(): void
{
    $f = ['q' => trim((string)Util::get('q', '')), 'currency' => (string)Util::get('currency', ''),
          'category_id' => (int)Util::get('category_id', 0), 'trip_buku' => TripKerja::id(),   // v1.7.9: hanya buku trip yang dibuka
          'rate_status' => (string)Util::get('rate_status', ''), 'sumber' => (string)Util::get('sumber', ''),
          'grup' => (string)Util::get('grup', ''),
          'from' => (string)Util::get('from', ''), 'to' => (string)Util::get('to', '')];
    $page = max(1, (int)Util::get('page', 1)); $per = 50;
    $w = ['1=1']; $a = [];
    if ($f['q'] !== '') { $w[] = '(LOWER(e.description) LIKE ? OR LOWER(e.vendor) LIKE ?)'; $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%'; }
    if ($f['currency'] !== '') { $w[] = 'e.currency = ?'; $a[] = strtoupper($f['currency']); }
    if ($f['category_id']) { $w[] = 'e.category_id = ?'; $a[] = $f['category_id']; }
    $w[] = 'e.trip_id = ?'; $a[] = $f['trip_buku'];
    if ($f['rate_status'] !== '') { $w[] = 'e.rate_status = ?'; $a[] = $f['rate_status']; }
    if ($f['sumber'] !== '') { $w[] = 'e.sumber = ?'; $a[] = $f['sumber']; }
    if ($f['grup'] !== '') { $w[] = "e.category_id IN (SELECT id FROM expense_categories WHERE COALESCE(NULLIF(grup,''),'operasional') = ?)"; $a[] = $f['grup']; }
    if ($f['from'] !== '') { $w[] = 'e.tx_date >= ?'; $a[] = $f['from']; }
    if ($f['to'] !== '') { $w[] = 'e.tx_date <= ?'; $a[] = $f['to']; }
    $base = 'FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id LEFT JOIN trips t ON t.id = e.trip_id WHERE ' . implode(' AND ', $w);
    $baseHitung = 'FROM expenses e WHERE ' . implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*) ' . $baseHitung, $a, 0);
    $page = min($page, max(1, (int)ceil($total / max(1, $per))));   // halaman di luar rentang → halaman terakhir
    $rows = Db::all('SELECT e.*, k.name AS kategori, k.grup, t.name AS trip ' . $base . ' ORDER BY e.tx_date DESC, e.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);

    View::render('expenses/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total,
        'kategori' => ExpenseRepo::categories(), 'currencies' => Fx::currencies(),
        'trips' => Db::all('SELECT * FROM trips ORDER BY id DESC'),
        'totalIdr' => (float)Db::val('SELECT COALESCE(SUM(e.amount_idr),0) ' . $baseHitung, $a, 0),
        'perMataUang' => ExpenseRepo::byCurrency($f['from'] ?: null, $f['to'] ?: null, $f),
        'tanpaKurs' => Fx::missingCount(),
        'grup' => ExpenseRepo::perGrup($f['from'] ?: null, $f['to'] ?: null, $f),
        'ccBelum' => (int)Db::val("SELECT COUNT(*) FROM expenses WHERE sumber = 'cc' AND COALESCE(match_status,'') <> 'cocok'", [], 0),
        'pocket' => PocketRepo::ringkas(),
    ], 'Pengeluaran');
}

/** Data isian form dari POST (dipakai tambah & ubah). */
/** v30: path struk dari pengajuan yang disetujui — hanya berkas unggahan di folder receipts (bukan path bebas). */
function expenses_struk_aman(string $p): bool
{
    return $p !== '' && (bool)preg_match('~^(uploads/)?receipts/[A-Za-z0-9._-]+$~', $p) && !str_contains($p, '..');
}

function expenses_dari_post(): array
{
    return [
        'tx_date' => (string)Util::post('tx_date', Util::today()),
        'category_id' => (int)Util::post('category_id', 0),
        'description' => trim((string)Util::post('description', '')),
        'vendor' => (string)Util::post('vendor', ''),
        'currency' => (string)Util::post('currency', 'IDR'),
        'amount_original' => Util::post('amount_original', 0),
        'sumber' => (string)Util::post('sumber', ''),
        'rate' => Util::post('rate', 0),
        'rate_base' => (int)Util::post('rate_base', 1),
        'rate_note' => (string)Util::post('rate_note', ''),
        'trip_id' => (int)Util::post('trip_id', 0),
        'note' => (string)Util::post('note', ''),
    ];
}

function expenses_form_data(?array $e): array
{
    return [
        'e' => $e, 'kategori' => ExpenseRepo::categories(), 'currencies' => Fx::currencies(),
        'trips' => TripRepo::semua(),   // biaya susulan untuk batch yang sudah ditutup tetap bisa dicatat
        'pocket' => PocketRepo::ringkas(),
        'kursHarian' => array_column(Db::all('SELECT currency, rate, base FROM fx_rates WHERE rate_date = ?', [$e['tx_date'] ?? Util::today()]), null, 'currency'),
        'terakhir' => $e ? null : Db::first("SELECT sumber, currency, category_id FROM expenses WHERE created_by = ? ORDER BY id DESC LIMIT 1", [Auth::username()]),
    ];
}

/** Form cepat (enak diisi di HP): nama, jumlah, mata uang, bayar pakai, kategori, tanggal, foto struk. */
function act_expenses_create(): void
{
    if (Util::isPost()) {
        try {
            $d = expenses_dari_post();
            if (!empty($_FILES['receipt']['name'])) { $d['receipt'] = Uploader::any('receipt', 'receipts'); $_POST['_receipt'] = $d['receipt']; }
            elseif (expenses_struk_aman((string)Util::post('_receipt', ''))) $d['receipt'] = (string)Util::post('_receipt', '');   // dari pengajuan yang disetujui
            Gerbang::pengeluaran($d, null, url('expenses'), fn() => ExpenseRepo::create($d));   // v30 #17 (struk sudah tersimpan, ikut di pengajuan)
            $id = ExpenseRepo::create($d);
            $e = ExpenseRepo::find($id);
            $pesan = 'Tersimpan: ' . e($e['description']) . ' · ' . ($e['rate_status'] === 'belum' ? e($e['currency']) . ' ' . Util::num($e['amount_original'], 2) . ' (kurs belum ada)' : rp($e['amount_idr']));
            if ($e['sumber'] === 'pocket') {
                $sp = PocketRepo::saldoPada($e['currency'], '9999-12-31');
                if ($sp['saldo'] < -0.000001) Util::flash('warn', $pesan . '<br><b>Saldo Pocket ' . e($e['currency']) . ' jadi minus (' . Util::num($sp['saldo'], 2) . ').</b> Sepertinya ada <a href="' . e(url('expenses/pocket', ['ccy' => $e['currency']])) . '">Isi Pocket</a> yang belum dicatat.');
                else Util::flash('ok', $pesan . ' · sisa pocket ' . e($e['currency']) . ' ' . Util::num($sp['saldo'], 2));
            } else Util::flash('ok', $pesan);
            Util::redirect(Util::post('lagi') === '1' ? url('expenses/create') : url('expenses'));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    }
    View::render('expenses/form', expenses_form_data(null), 'Catat Pengeluaran');
}

function act_expenses_edit(): void
{
    $id = (int)Util::get('id', (int)Util::post('id', 0));
    $ex = ExpenseRepo::find($id);
    if (!$ex) { Util::flash('error', 'Pengeluaran tidak ditemukan.'); Util::redirect(url('expenses')); }
    if (Util::isPost()) {
        try {
            $d = expenses_dari_post();
            if ((int)$ex['bank_actual'] === 1 && Util::post('amount_idr') !== null) $d['amount_idr'] = Util::post('amount_idr', $ex['amount_idr']);
            if (!empty($_FILES['receipt']['name'])) { $d['receipt'] = Uploader::any('receipt', 'receipts'); $_POST['_receipt'] = $d['receipt']; }
            elseif (expenses_struk_aman((string)Util::post('_receipt', ''))) $d['receipt'] = (string)Util::post('_receipt', '');
            Gerbang::pengeluaran($d, $ex, url('expenses'), fn() => ExpenseRepo::update($id, $d));   // v30 #17
            ExpenseRepo::update($id, $d);
            Util::flash('ok', 'Pengeluaran diperbarui.');
            Util::redirect(url('expenses'));
        } catch (Throwable $exx) { Util::flash('error', e($exx->getMessage())); }
        $ex = ExpenseRepo::find($id);
    }
    View::render('expenses/form', expenses_form_data($ex), 'Ubah Pengeluaran');
}

function act_expenses_delete(): void
{
    if (!Util::isPost()) Util::redirect(url('expenses'));
    ExpenseRepo::delete((int)Util::post('id', 0), (string)Util::post('reason', ''));
    Util::flash('ok', 'Pengeluaran dihapus.');
    Util::redirect(url('expenses'));
}

/* ============================ Pocket Valas ============================ */
function act_expenses_pocket(): void
{
    $semua = PocketRepo::mataUang();
    $ccy = strtoupper((string)Util::get('ccy', ''));
    $ringkas = PocketRepo::ringkas();
    if ($ccy === '' || !in_array($ccy, $semua, true)) $ccy = (string)(array_key_first($ringkas) ?? ($semua[0] ?? 'JPY'));
    $bulan = (string)Util::get('bulan', date('Y-m', strtotime('first day of last month')));
    if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) $bulan = date('Y-m');
    View::render('expenses/pocket', [
        'ccy' => $ccy, 'semua' => $semua, 'ringkas' => $ringkas, 'bulan' => $bulan,
        'riwayat' => array_reverse(PocketRepo::riwayat($ccy)),
        'bulanIni' => PocketRepo::riwayat($ccy, $bulan),
        'rekon' => Db::first('SELECT * FROM pocket_recons WHERE currency = ? AND month = ?', [$ccy, $bulan]),
        'saldoSistemBulan' => PocketRepo::saldoAkhirBulan($ccy, $bulan),
        'daftarRekon' => Db::all('SELECT * FROM pocket_recons WHERE currency = ? ORDER BY month DESC LIMIT 12', [$ccy]),
    ], 'Pocket Valas');
}

function act_expenses_pocket_isi(): void
{
    if (!Util::isPost()) Util::redirect(url('expenses/pocket'));
    $ccy = strtoupper((string)Util::post('currency', ''));
    try {
        PocketRepo::isi(['currency' => $ccy, 'amount_foreign' => Util::post('amount_foreign', 0), 'amount_idr' => Util::post('amount_idr', 0),
                         'tx_date' => (string)Util::post('tx_date', Util::today()), 'note' => (string)Util::post('note', '')]);
        $r = PocketRepo::ringkas()[$ccy] ?? null;
        Util::flash('ok', 'Isi Pocket ' . e($ccy) . ' tercatat.' . ($r ? ' Saldo sekarang ' . Util::num($r['saldo'], 2) . ' ' . e($ccy) . ', kurs rata-rata ' . e(Fx::format($ccy, $r['kurs'] * $r['base'], $r['base'])) . '.' : ''));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('expenses/pocket', ['ccy' => $ccy]));
}

function act_expenses_pocket_batal(): void
{
    if (!Util::isPost()) Util::redirect(url('expenses/pocket'));
    $t = Db::first('SELECT * FROM pocket_topups WHERE id = ?', [(int)Util::post('id', 0)]);
    if ($t) { PocketRepo::batalIsi((int)$t['id']); Util::flash('ok', 'Isi pocket dibatalkan; nilai rupiah belanja pocket dihitung ulang.'); }
    Util::redirect(url('expenses/pocket', ['ccy' => $t['currency'] ?? '']));
}

/** Cocok akhir bulan dengan file Pocket Valas BCA. */
function act_expenses_pocket_rekon(): void
{
    if (!Util::isPost()) Util::redirect(url('expenses/pocket'));
    $ccy = strtoupper((string)Util::post('currency', ''));
    $bulan = (string)Util::post('bulan', '');
    try {
        $r = PocketRepo::simpanRekon($ccy, $bulan, Util::post('saldo_bank', 0), (string)Util::post('note', ''), (array)($_POST['cocok'] ?? []));
        $sel = $r['selisih'];
        if (abs($sel) < 0.005) Util::flash('ok', 'Pocket ' . e($ccy) . ' bulan ' . e($bulan) . ' COCOK dengan file BCA.');
        else Util::flash('warn', 'Pocket ' . e($ccy) . ' bulan ' . e($bulan) . ' selisih ' . Util::num($sel, 2) . ' ' . e($ccy)
            . ($sel > 0 ? ' (di BCA lebih banyak — ada belanja tercatat dobel / isi pocket belum dicatat?)' : ' (di BCA lebih sedikit — ada belanja pocket yang belum dicatat?)'));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('expenses/pocket', ['ccy' => $ccy, 'bulan' => $bulan]));
}

/* ======================== Cocok kartu kredit ======================== */
function act_expenses_cc(): void
{
    $status = (string)Util::get('status', 'belum');
    $w = ["e.sumber = 'cc'"];
    $w[] = $status === 'sudah' ? "e.match_status = 'cocok'" : "COALESCE(e.match_status,'') <> 'cocok'";
    $rows = Db::all('SELECT e.*, k.name AS kategori FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id
                     WHERE ' . implode(' AND ', $w) . ' ORDER BY e.tx_date ' . ($status === 'sudah' ? 'DESC' : 'ASC') . ', e.id LIMIT 300');
    View::render('expenses/cc', [
        'rows' => $rows, 'status' => $status,
        'belum' => (int)Db::val("SELECT COUNT(*) FROM expenses WHERE sumber = 'cc' AND COALESCE(match_status,'') <> 'cocok'", [], 0),
        'nilaiBelum' => (float)Db::val("SELECT COALESCE(SUM(amount_idr),0) FROM expenses WHERE sumber = 'cc' AND COALESCE(match_status,'') <> 'cocok'", [], 0),
    ], 'Cocokkan Kartu Kredit');
}

function act_expenses_cc_cocok(): void
{
    if (!Util::isPost()) Util::redirect(url('expenses/cc'));
    try {
        $warn = ExpenseRepo::cocokCc((int)Util::post('id', 0), Util::post('tagihan', 0), (string)Util::post('posting_date', ''));
        if ($warn) Util::flash('warn', 'Tercocok, tapi: ' . e($warn)); else Util::flash('ok', 'Tercocok dengan tagihan kartu kredit.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('expenses/cc'));
}

function act_expenses_batal_cocok(): void
{
    if (!Util::isPost()) Util::redirect(url('expenses'));
    ExpenseRepo::batalCocok((int)Util::post('id', 0));
    Util::flash('ok', 'Pencocokan dibatalkan.');
    Util::back(url('expenses'));
}
