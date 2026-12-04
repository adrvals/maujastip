<?php
function act_bank_index(): void
{
    $f = [
        'q' => trim((string)Util::get('q', '')),
        'status' => (string)Util::get('status', 'unmatched'),
        'direction' => (string)Util::get('direction', 'CR'),
        'from' => (string)Util::get('from', ''),
        'to' => (string)Util::get('to', ''),
    ];
    foreach (['status', 'direction'] as $k) if ($f[$k] === 'semua') $f[$k] = '';
    $page = max(1, (int)Util::get('page', 1)); $per = 40;
    [$wTrip, $aTrip] = TripKerja::sql('t.trip_id');   // hanya mutasi di buku trip yang dibuka
    $w = [$wTrip]; $a = $aTrip;
    if ($f['q'] !== '') { $w[] = '(LOWER(t.description) LIKE ? OR LOWER(t.sender_name) LIKE ?)'; $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%'; }
    if ($f['status'] !== '') { $w[] = 't.status = ?'; $a[] = $f['status']; }
    if ($f['direction'] !== '') { $w[] = 't.direction = ?'; $a[] = $f['direction']; }
    if ($f['from'] !== '') { $w[] = 't.tx_date >= ?'; $a[] = $f['from']; }
    if ($f['to'] !== '') { $w[] = 't.tx_date <= ?'; $a[] = $f['to']; }
    $where = implode(' AND ', $w);
    $base = 'FROM bank_transactions t LEFT JOIN customers c ON c.id = t.customer_id WHERE ' . $where;
    $total = (int)Db::val('SELECT COUNT(*) FROM bank_transactions t WHERE ' . $where, $a, 0);
    $page = min($page, max(1, (int)ceil($total / max(1, $per))));
    $rows = Db::all('SELECT t.*, c.invoice_name ' . $base . ' ORDER BY t.tx_date DESC, t.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);

    foreach ($rows as &$r) {
        $r['sisa'] = PaymentRepo::bankRemaining((int)$r['id']);
        $r['saran'] = ($r['direction'] === 'CR' && $r['status'] === 'unmatched' && $r['sender_name'])
            ? CustomerRepo::bySenderAlias($r['sender_name']) : null;
        if ($r['direction'] === 'DB') {
            $r['kandidat'] = $r['status'] === 'unmatched' ? ExpenseRepo::kandidatMutasi($r) : [];
            $r['tebak'] = $r['status'] === 'unmatched' ? ExpenseRepo::tebakMutasi($r) : '';
            $r['topup_cocok'] = $r['status'] === 'unmatched' ? Db::all('SELECT * FROM pocket_topups WHERE cancelled_at IS NULL AND (bank_tx_id IS NULL OR bank_tx_id = 0)
                AND ABS(amount_idr - ?) < 1 AND tx_date BETWEEN ? AND ? ORDER BY tx_date DESC LIMIT 5',
                [(float)$r['amount'], Util::addDays($r['tx_date'], -5), Util::addDays($r['tx_date'], 5)]) : [];
            $r['exp'] = !empty($r['expense_id']) ? ExpenseRepo::find((int)$r['expense_id']) : null;
        }
        $r['alokasi'] = Db::all('SELECT py.*, i.number FROM payments py LEFT JOIN invoices i ON i.id = py.invoice_id WHERE py.bank_tx_id = ? AND py.voided_at IS NULL', [(int)$r['id']]);
    }
    unset($r);

    View::render('bank/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total,
        'kategori' => ExpenseRepo::categories(),
        'currencies' => Fx::currencies(),
        'trips' => TripRepo::semua(),
        'stat' => [
            'unmatched' => (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE status='unmatched' AND direction='CR' AND trip_id = ?", [TripKerja::id()], 0),
            'cr' => (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM bank_transactions WHERE direction='CR' AND trip_id = ?", [TripKerja::id()], 0),
            'db' => (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM bank_transactions WHERE direction='DB' AND trip_id = ?", [TripKerja::id()], 0),
        ],
        'batches' => Db::all("SELECT * FROM import_batches WHERE kind='mutasi_bca' ORDER BY id DESC LIMIT 10"),
    ], 'Mutasi Bank');
}

/**
 * Import uang masuk: mutasi KlikBCA maupun Laporan Merchant QRIS.
 * v37: Otomatis masuk ke Buku Trip yang sedang dibuka saat ini (TripKerja::id()).
 */
function act_bank_import(): void
{
    $jenis = (string)Util::post('jenis', (string)Util::get('jenis', 'bca'));
    if (!in_array($jenis, ['bca', 'qris'], true)) $jenis = 'bca';
    $data = ['preview' => null, 'warnings' => [], 'file' => '', 'account' => '', 'token' => '', 'jenis' => $jenis];

    if (Util::isPost() && Util::post('step') === 'upload') {
        try {
            if ($jenis === 'qris') {
                $up = Uploader::toTemp('file', ['xlsx', 'csv', 'txt', 'xls']);
                $parsed = QrisImport::parseFile($up['path'], $up['name']);
                $rows = QrisImport::preview($parsed);
            } else {
                $up = Uploader::toTemp('file', ['csv', 'pdf', 'txt']);
                $parsed = BcaImport::parseFile($up['path'], $up['name']);
                $rows = BcaImport::preview($parsed);
            }
            $token = bin2hex(random_bytes(8));
            Util::ensureDir(STORAGE_PATH . '/tmp');
            file_put_contents(STORAGE_PATH . '/tmp/import_' . $token . '.json',
                json_encode(['rows' => $rows, 'file' => $up['name'], 'hash' => $up['hash'], 'jenis' => $jenis, 'trip_id' => TripKerja::id()], JSON_UNESCAPED_UNICODE));
            @unlink($up['path']);
            $data = ['preview' => $rows, 'warnings' => $parsed['warnings'], 'file' => $up['name'],
                     'account' => $parsed['account'], 'token' => $token, 'jenis' => $jenis];
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    }

    if (Util::isPost() && Util::post('step') === 'commit') {
        $token = preg_replace('/[^a-f0-9]/', '', (string)Util::post('token', ''));
        $file = STORAGE_PATH . '/tmp/import_' . $token . '.json';
        if (!is_file($file)) {
            Util::flash('error', 'Data preview sudah kedaluwarsa. Silakan unggah ulang file mutasi.');
            Util::redirect(url('bank/import'));
        }
        $payload = json_decode((string)file_get_contents($file), true) ?: [];
        $pilih = (array)($_POST['pilih'] ?? []);
        if (!empty($_POST['pilih_json'])) {
            $dipilih = json_decode((string)$_POST['pilih_json'], true);
            if (is_array($dipilih)) $pilih = array_fill_keys(array_map('intval', $dipilih), 1);
        }
        $tripIdSimpan = (int)Util::post('trip_id_target', (int)($payload['trip_id'] ?? TripKerja::id()));
        if ($tripIdSimpan <= 0) $tripIdSimpan = TripKerja::id() ?: TripRepo::bawaan();
        $rows = [];
        foreach ($payload['rows'] as $i => $r) {
            if (!isset($pilih[$i])) continue;
            if (!empty($r['duplikat'])) $r['paksa'] = 1;
            $r['trip_id'] = $tripIdSimpan;
            $rows[] = $r;
        }
        $jenisSimpan = (string)($payload['jenis'] ?? 'bca');
        $stat = $jenisSimpan === 'qris'
            ? QrisImport::commit($rows, (string)($payload['file'] ?? 'qris'), (string)($payload['hash'] ?? ''))
            : BcaImport::commit($rows, (string)($payload['file'] ?? 'mutasi'), (string)($payload['hash'] ?? ''));
        @unlink($file);
        $namaTrip = (string)Db::val('SELECT name FROM trips WHERE id = ?', [$tripIdSimpan], TripKerja::nama());
        $pesan = $stat['baru'] . ' transaksi baru diimpor ke buku trip <b>' . e($namaTrip) . '</b>. ' . $stat['duplikat'] . ' transaksi dilewati karena sudah pernah masuk.';
        if (!empty($stat['dipaksa'])) $pesan .= ' ' . $stat['dipaksa'] . ' di antaranya sama persis dengan yang sudah ada tetapi sengaja Anda centang, jadi tetap diimpor.';
        if (!empty($stat['pending'])) $pesan .= ' ' . $stat['pending'] . ' di antaranya masih berstatus PENDING di BCA.';
        if (!empty($stat['final']))   $pesan .= ' ' . $stat['final'] . ' transaksi pending sebelumnya diperbarui jadi final (tidak dobel).';
        Util::flash('ok', $pesan);
        Util::redirect(url('bank'));
    }

    View::render('bank/import', $data, $jenis === 'qris' ? 'Import Laporan QRIS' : 'Import Mutasi KlikBCA');
}

function act_bank_match(): void
{
    if (!Util::isPost()) Util::redirect(url('bank'));
    $txId = (int)Util::post('tx_id', 0);
    $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$txId]);
    if (!$tx) { Util::flash('error', 'Transaksi tidak ditemukan.'); Util::redirect(url('bank')); }
    try {
        $amount = Util::parseNum(Util::post('amount', $tx['amount']));
        $invId = (int)Util::post('invoice_id', 0) ?: null;
        $tripAktif = (int)($tx['trip_id'] ?: TripKerja::id() ?: TripRepo::bawaan());
        // v37: Pastikan invoice yang dipilih HANYA milik trip dari buku trip ini!
        if ($invId) {
            $inv = InvoiceRepo::find($invId);
            if ($inv && $tripAktif > 0 && (int)$inv['trip_id'] !== $tripAktif) {
                $namaTripInv = (string)Db::val('SELECT name FROM trips WHERE id = ?', [(int)$inv['trip_id']], 'trip lain');
                $namaTripAktif = (string)Db::val('SELECT name FROM trips WHERE id = ?', [$tripAktif], TripKerja::nama());
                throw new RuntimeException('Invoice ' . $inv['number'] . ' berasal dari ' . $namaTripInv . ', sedangkan mutasi ini berada di buku trip ' . $namaTripAktif . '. Pemilihan saldo masuk hanya diperbolehkan untuk trip yang sedang dipilih.');
            }
        }
        PaymentRepo::record([
            'customer_id' => (int)Util::post('customer_id', 0),
            'invoice_id'  => $invId,
            'bank_tx_id'  => $txId,
            'trip_id'     => $tripAktif,
            'amount'      => $amount,
            'kind'        => (string)Util::post('kind', 'dp'),
            'method'      => ((string)($tx['branch'] ?? '') === 'QRIS') ? 'QRIS' : 'BCA',
            'sender_name' => (string)$tx['sender_name'],
            'paid_at'     => (string)$tx['tx_date'],
            'note'        => (string)Util::post('note', ''),
            'save_alias'  => (bool)Util::post('save_alias', false),
        ]);
        Util::flash('ok', 'Transaksi dicocokkan ke buku trip aktif. Invoice dan dashboard diperbarui otomatis.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('bank'));
}

function act_bank_ignore(): void
{
    if (!Util::isPost()) Util::redirect(url('bank'));
    $id = (int)Util::post('tx_id', 0);
    $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$id]);
    if ($tx && (int)Db::val('SELECT COUNT(*) FROM payments WHERE bank_tx_id = ? AND voided_at IS NULL', [$id], 0) > 0) {
        Util::flash('error', 'Mutasi ini sudah dipakai sebagai pembayaran, jadi tidak bisa diabaikan. Batalkan pencocokannya dulu (tombol batal pada pembayaran).');
        Util::back(url('bank'));
    }
    Db::update('bank_transactions', ['status' => 'ignored', 'note' => (string)Util::post('note', 'Diabaikan admin')], 'id = :id', ['id' => $id]);
    Audit::log('mutasi_diabaikan', 'bank', $id, $tx, null, (string)Util::post('note', ''));
    Util::flash('ok', 'Transaksi ditandai diabaikan (tidak dihapus).');
    Util::back(url('bank'));
}

function act_bank_reopen(): void
{
    if (!Util::isPost()) Util::redirect(url('bank'));
    $id = (int)Util::post('tx_id', 0);
    $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$id]);
    if (!$tx) Util::redirect(url('bank'));
    if (in_array((string)$tx['status'], ['expense', 'bukan_expense'], true)) { $_POST['mode'] = 'buka'; act_bank_keluar(); return; }
    if ((float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE bank_tx_id = ? AND voided_at IS NULL', [$id], 0) > 0.5) {
        Util::flash('error', 'Mutasi ini masih dipakai sebagai pembayaran. Batalkan pembayarannya dulu (menu Pembayaran), statusnya otomatis kembali.');
        Util::back(url('bank'));
    }
    Db::update('bank_transactions', ['status' => 'unmatched'], 'id = :id', ['id' => $id]);
    Audit::log('mutasi_dibuka_kembali', 'bank', $id);
    Util::flash('ok', 'Transaksi dikembalikan ke daftar belum dicocokkan.');
    Util::back(url('bank'));
}

function act_bank_keluar(): void
{
    if (!Util::isPost()) Util::redirect(url('bank'));
    $id = (int)Util::post('tx_id', 0);
    try {
        $mode = (string)Util::post('mode', '');
        if ($mode === 'cocok') {
            ExpenseRepo::cocokMutasi((int)Util::post('expense_id', 0), $id);
            Util::flash('ok', 'Mutasi dicocokkan ke pengeluaran yang sudah dicatat. Nilai rupiahnya pakai nilai dari bank.');
        } elseif ($mode === 'bukan') {
            $jenis = (string)Util::post('jenis', '');
            ExpenseRepo::tandaiBukan($id, $jenis, ['currency' => Util::post('currency', ''), 'amount_foreign' => Util::post('amount_foreign', 0),
                'topup_id' => (int)Util::post('topup_id', 0), 'note' => (string)Util::post('note', '')]);
            Util::flash('ok', 'Mutasi ditandai: ' . e(ExpenseRepo::BUKAN[$jenis] ?? $jenis) . ' — tidak dihitung sebagai pengeluaran.');
        } elseif ($mode === 'baru') {
            act_bank_expense();
            return;
        } elseif ($mode === 'buka') {
            $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$id]);
            if ($tx && $tx['status'] === 'expense' && $tx['expense_id']) ExpenseRepo::batalCocok((int)$tx['expense_id']);
            elseif ($tx && $tx['status'] === 'bukan_expense') {
                if (!empty($tx['pocket_topup_id'])) {
                    $t = Db::first('SELECT * FROM pocket_topups WHERE id = ?', [(int)$tx['pocket_topup_id']]);
                    if ($t && (string)$t['note'] === 'Dari mutasi BCA') PocketRepo::batalIsi((int)$t['id']);
                    else Db::update('pocket_topups', ['bank_tx_id' => null], 'id = :id', ['id' => (int)$tx['pocket_topup_id']]);
                }
                Db::update('bank_transactions', ['status' => 'unmatched', 'db_kind' => '', 'pocket_topup_id' => null], 'id = :id', ['id' => $id]);
            }
            Audit::log('mutasi_keluar_dibuka', 'bank', $id);
            Util::flash('ok', 'Mutasi dikembalikan ke daftar belum ditandai.');
        } else throw new InvalidArgumentException('Pilih tindakan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('bank', ['direction' => 'DB', 'status' => 'unmatched']));
}

function act_bank_expense(): void
{
    if (!Util::isPost()) Util::redirect(url('bank'));
    $id = (int)Util::post('tx_id', 0);
    $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$id]);
    if (!$tx) { Util::flash('error', 'Transaksi tidak ditemukan.'); Util::redirect(url('bank')); }
    try {
        if (ExpenseRepo::kandidatMutasi($tx, 1) && Util::post('yakin') !== '1') {
            throw new RuntimeException('Ada pengeluaran dengan nominal sama yang sudah dicatat. Pilih "Cocokkan" supaya tidak dobel, atau centang "yakin belum pernah dicatat".');
        }
        $tripTarget = (int)(Util::post('trip_id', 0) ?: ($tx['trip_id'] ?? 0) ?: TripKerja::id() ?: TripRepo::bawaan());
        ExpenseRepo::create([
            'tx_date' => $tx['tx_date'],
            'category_id' => (int)Util::post('category_id', 0),
            'description' => trim((string)Util::post('description', '')) ?: mb_substr((string)$tx['description'], 0, 80),
            'vendor' => (string)Util::post('vendor', $tx['sender_name']),
            'currency' => 'IDR', 'amount_original' => $tx['amount'], 'amount_idr' => $tx['amount'],
            'bank_actual' => 1, 'sumber' => 'transfer', 'bank_tx_id' => $id,
            'trip_id' => $tripTarget, 'note' => (string)Util::post('note', ''),
        ]);
        Util::flash('ok', 'Pengeluaran dicatat dari mutasi (Transfer BCA) dan langsung tercocok.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('bank'));
}

/**
 * v37: Daftar invoice milik customer untuk dropdown pencocokan — HANYA menampilkan invoice
 * pada TRIP yang sedang aktif / Buku Trip yang sedang dibuka (mis. JEPANG BATCH 60).
 */
function act_bank_invoices(): void
{
    $cid = (int)Util::get('customer_id', 0);
    $tripId = (int)Util::get('trip_id', 0);
    if ($tripId <= 0) $tripId = (int)(TripKerja::id() ?: TripRepo::bawaan());
    $rows = Db::all("SELECT i.id, i.number, i.total, i.paid, i.balance, i.status, p.start_date, p.end_date
                     FROM invoices i LEFT JOIN periods p ON p.id = i.period_id
                     WHERE i.customer_id = ? AND i.trip_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL
                     ORDER BY i.id DESC LIMIT 30", [$cid, $tripId]);
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['id' => (int)$r['id'], 'number' => $r['number'], 'label' => $r['number'] . ' · ' . Util::rp($r['balance']) . ' sisa · ' . Util::statusLabel($r['status'])];
    }
    Util::json(['data' => $out, 'trip_id' => $tripId]);
}
