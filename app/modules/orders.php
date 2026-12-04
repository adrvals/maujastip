<?php
function act_orders_index(): void
{
    $f = [
        'q' => trim((string)Util::get('q', '')),
        'period_id' => (int)Util::get('period_id', 0),
        'status' => (string)Util::get('status', ''),
        'source' => (string)Util::get('source', ''),
        'from' => (string)Util::get('from', ''),
        'to' => (string)Util::get('to', ''),
        // status kedua: sudah / belum dibeli di negara tujuan (dari Daftar Belanja)
        'beli' => (string)Util::get('beli', ''),
    ];
    $page = max(1, (int)Util::get('page', 1)); $per = 50;
    $w = ['o.deleted_at IS NULL']; $a = [];
    [$wTrip, $aTrip] = TripKerja::sql('o.trip_id'); $w[] = $wTrip; $a = array_merge($a, $aTrip);   // v1.7.9: hanya isi buku trip yang dibuka
    if ($f['q'] !== '') { $w[] = '(LOWER(o.item_name) LIKE ? OR LOWER(c.invoice_name) LIKE ?)'; $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%'; }
    if ($f['period_id']) { $w[] = 'o.period_id = ?'; $a[] = $f['period_id']; }
    if ($f['status'] !== '') { $w[] = 'o.status = ?'; $a[] = $f['status']; }
    if ($f['source'] !== '') { $w[] = 'o.source = ?'; $a[] = $f['source']; }
    if ($f['from'] !== '') { $w[] = 'o.order_date >= ?'; $a[] = $f['from']; }
    if ($f['to'] !== '') { $w[] = 'o.order_date <= ?'; $a[] = $f['to']; }
    if ($f['beli'] === 'sudah') $w[] = Belanja::sudahSql('o');
    if ($f['beli'] === 'belum') $w[] = Belanja::belumSql('o');
    $where = implode(' AND ', $w);
    $base = 'FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN invoices i ON i.id = o.invoice_id WHERE ' . $where;
    $baseHitung = $f['q'] !== ''
        ? 'FROM orders o JOIN customers c ON c.id = o.customer_id WHERE ' . $where
        : 'FROM orders o WHERE ' . $where;
    $total = (int)Db::val('SELECT COUNT(*) ' . $baseHitung, $a, 0);
    $urutSql = ' ORDER BY o.order_date DESC, o.id DESC';
    $offset = ($page - 1) * $per;
    if ($f['q'] === '') {
        $idHal = array_map('intval', array_column(Db::all('SELECT o.id FROM orders o WHERE ' . $where . $urutSql . ' LIMIT ' . $per . ' OFFSET ' . $offset, $a), 'id'));
        $rows = $idHal ? Db::all('SELECT o.*, c.invoice_name, c.code, c.prio_rank, c.prio_tier, i.number AS invoice_number FROM orders o JOIN customers c ON c.id = o.customer_id LEFT JOIN invoices i ON i.id = o.invoice_id WHERE o.id IN (' . implode(',', $idHal) . ')' . $urutSql) : [];
    } else {
        $rows = Db::all('SELECT o.*, c.invoice_name, c.code, c.prio_rank, c.prio_tier, i.number AS invoice_number ' . $base . $urutSql . ' LIMIT ' . $per . ' OFFSET ' . $offset, $a);
    }

    $tunggakanMap = [];
    if ($rows) {
        $cidsOrd = array_values(array_unique(array_filter(array_map(fn($r) => (int)($r['customer_id'] ?? 0), $rows))));
        if ($cidsOrd) {
            $tkNow = TripKerja::id();
            $inCids = implode(',', $cidsOrd);
            foreach (Db::all("SELECT customer_id, SUM(balance) AS sisa_lama FROM invoices WHERE customer_id IN ($inCids) AND trip_id <> ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 GROUP BY customer_id", [$tkNow]) as $tg) {
                $tunggakanMap[(int)$tg['customer_id']] = (float)$tg['sisa_lama'];
            }
        }
    }
    View::render('orders/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total,
        'tunggakanMap' => $tunggakanMap,
        'periods' => Periods::listRecent(20),
        'sources' => Db::all('SELECT * FROM sources WHERE active = 1 ORDER BY sort'),
        'nilai' => (float)Db::val('SELECT COALESCE(SUM(o.subtotal),0) ' . $baseHitung, $a, 0),
        'namaCustomer' => Db::all("SELECT invoice_name FROM customers
                                   WHERE (merged_into IS NULL OR merged_into = 0) AND active = 1
                                   ORDER BY id DESC LIMIT 1500"),
    ], 'Order');
}

function act_orders_add(): void
{
    if (!Util::isPost()) Util::redirect(url('orders'));
    try {
        $cid = (int)Util::post('customer_id', 0);
        $foto = '';
        if (!empty($_FILES['photo']['name'])) $foto = Uploader::image('photo', 'items');
        if (Util::post('trip_id') !== null && Util::post('trip_id') !== '') TripRepo::pastikanBuka((int)Util::post('trip_id'));
        $id = OrderRepo::add($cid, [
            'item_name' => Util::post('item_name', ''),
            'qty' => Util::post('qty', 1),
            'unit_price' => Util::post('unit_price', 0),
            'source' => Util::post('source', ''),
            'order_date' => Util::post('order_date', Util::today()),
            'notes' => Util::post('notes', ''),
            'photo' => $foto,
            'trip_id' => Util::post('trip_id') === null || Util::post('trip_id') === '' ? null : (int)Util::post('trip_id'),
        ]);
        $o = OrderRepo::find($id);
        Util::flash('ok', 'Order tersimpan dan masuk ke invoice <a href="' . e(url('invoices/view', ['id' => (int)$o['invoice_id']])) . '">' . e(InvoiceRepo::find((int)$o['invoice_id'])['number']) . '</a>.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('customers/view', ['id' => (int)Util::post('customer_id', 0)]));
}

function act_orders_edit(): void
{
    $id = (int)Util::get('id', (int)Util::post('id', 0));
    $o = OrderRepo::find($id);
    if (!$o) { Util::flash('error', 'Order tidak ditemukan.'); Util::redirect(url('orders')); }
    if (Util::isPost()) {
        try {
            $d = [
                'item_name' => Util::post('item_name', ''), 'qty' => Util::post('qty', 1),
                'unit_price' => Util::post('unit_price', 0), 'source' => Util::post('source', ''),
                'notes' => Util::post('notes', ''), 'order_date' => Util::post('order_date', $o['order_date']),
            ];
            if (!empty($_FILES['photo']['name'])) { $d['photo'] = Uploader::image('photo', 'items'); $_POST['_foto'] = $d['photo']; }
            elseif (preg_match('~^uploads/items/[A-Za-z0-9._-]+$~', (string)Util::post('_foto', ''))) $d['photo'] = (string)Util::post('_foto', '');
            $d['_alasan'] = trim((string)Util::post('alasan', ''));
            Gerbang::barang($o, ['qty' => (int)Util::parseNum($d['qty']), 'harga' => Util::idr(Util::parseHarga($d['unit_price'])), 'alasan' => $d['_alasan']], url('orders/edit', ['id' => $id]));
            OrderRepo::update($id, $d);
            $lb = Belanja::lebih(OrderRepo::find($id) ?: []);
            Util::flash('ok', 'Order diperbarui.' . ($lb > 0 ? ' ' . $lb . ' pcs yang sudah dibeli tidak terpakai — dicatat di laporan Stok lebih.' : ''));
            Util::redirect(url('invoices/view', ['id' => (int)$o['invoice_id']]));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        $o = OrderRepo::find($id);
    }
    View::render('orders/edit', [
        'o' => $o, 'c' => CustomerRepo::find((int)$o['customer_id']),
        'sources' => Db::all('SELECT * FROM sources WHERE active = 1 ORDER BY sort'),
    ], 'Ubah Order');
}

function act_orders_delete(): void
{
    if (!Util::isPost()) Util::redirect(url('orders'));
    $id = (int)Util::post('id', 0);
    $o = OrderRepo::find($id);
    if ($o) Gerbang::barang($o, ['hapus' => true, 'alasan' => (string)Util::post('reason', '')], url('invoices/view', ['id' => (int)$o['invoice_id']]));
    OrderRepo::softDelete($id, (string)Util::post('reason', ''));
    $lb = $o ? Belanja::lebih(OrderRepo::find($id) ?: []) : 0;
    Util::flash('ok', 'Order dihapus dari invoice. Data tetap tersimpan di audit log dan dapat dipulihkan.'
        . ($lb > 0 ? ' ' . $lb . ' pcs yang sudah dibeli tidak terpakai — dicatat di laporan Stok lebih.' : ''));
    Util::back($o ? url('invoices/view', ['id' => (int)$o['invoice_id']]) : url('orders'));
}

/* ---------------- TULIS CEPAT / BULK ---------------- */

/** v37: Unggah foto barang per baris untuk mode "Isi seperti Excel + Foto" & halaman Preview Tulis Cepat. */
function act_orders_bulk_foto(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode tidak sah.'], 405);
    try {
        $path = Uploader::image('photo', 'items');
        if ($path === '') throw new RuntimeException('Pilih file foto terlebih dahulu.');
        Util::json(['ok' => true, 'path' => $path, 'url' => Util::asset($path)]);
    } catch (Throwable $ex) {
        Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
    }
}

function act_orders_bulk(): void
{
    $step = (string)Util::post('step', 'input');
    $data = [
        'periods' => Periods::listRecent(10),
        'sources' => Db::all('SELECT * FROM sources WHERE active = 1 ORDER BY sort'),
        'trips'   => TripRepo::berjalan(),
        'tanpaBatch' => !TripRepo::bawaan(),
        'teks'    => (string)Util::post('teks', ''),
        'order_date' => (string)Util::post('order_date', Util::today()),
        'source'  => (string)Util::post('source', ''),
        'trip_id' => Util::post('trip_id') === null ? TripKerja::untukBaru() : (int)Util::post('trip_id', 0),
        'preview' => null,
        'tertunda' => Db::all("SELECT * FROM bulk_batches WHERE status = 'jalan' AND updated_at < ? ORDER BY id DESC LIMIT 5", [date('Y-m-d H:i:s', time() - 120)]),
    ];

    $data['mode'] = (string)Util::post('mode', 'teks');

    if (Util::isPost() && in_array($step, ['preview', 'commit'], true)) {
        try { TripRepo::pastikanBuka((int)Util::post('trip_id', 0)); }
        catch (RuntimeException $ex) { Util::flash('error', e($ex->getMessage())); $step = 'input'; $data['trip_id'] = TripRepo::bawaan(); }
    }

    if (Util::isPost() && $step === 'preview') {
        // tiga cara mengisi: tempel teks, isi seperti Excel, atau isi seperti Excel + Foto
        if ($data['mode'] === 'grid' || $data['mode'] === 'grid_foto') {
            $rows = OrderRepo::rowsFromGrid($_POST);
            $meta = ['mode' => $data['mode'], 'judul' => false, 'kolom' => [], 'abaikan' => [], 'dilewati' => [], 'baris_baca' => count($rows)];
        } else {
            $hasilBaca = OrderRepo::parseBulkMeta((string)Util::post('teks', ''));
            $rows = $hasilBaca['rows']; $meta = $hasilBaca['meta'];
        }
        $sumberDefault = (string)Util::post('source', '');
        if ($sumberDefault !== '') {
            foreach ($rows as &$r) { if (trim((string)($r['sumber'] ?? '')) === '') $r['sumber'] = $sumberDefault; }
            unset($r);
        }
        $data['preview'] = OrderRepo::previewBulk($rows);
        $data['custlist'] = CustomerRepo::pilihan();
        $data['meta'] = $meta;
        $data['batch'] = Util::uid('B');
        View::render('orders/bulk', $data, 'Tulis Cepat — Preview');
        return;
    }

    if (Util::isPost() && $step === 'commit') {
        try {
            @set_time_limit(300);
            $rows = OrderRepo::rowsFromPost($_POST);
            $res = OrderRepo::commitBulk($rows, [
                'batch' => (string)Util::post('batch', Util::uid('B')),
                'order_date' => (string)Util::post('order_date', Util::today()),
                'source' => (string)Util::post('source', ''),
                'trip_id' => (int)Util::post('trip_id', 0),
            ]);
            Util::flash('ok', $res['order'] . ' order tersimpan ke ' . count($res['invoice']) . ' invoice aktif. ' .
                ($res['customer_baru'] ? $res['customer_baru'] . ' customer baru dibuat. ' : '') .
                ($res['lewat'] ? $res['lewat'] . ' baris dilewati.' : ''));
            Util::redirect(url('invoices', ['period_id' => (int)(Periods::ensureFor((string)Util::post('order_date', Util::today()))['id'] ?? 0)]));
        } catch (Throwable $ex) {
            Util::flash('error', e($ex->getMessage()));
        }
    }

    View::render('orders/bulk', $data, 'Tulis Cepat / Bulk Order');
}

function act_orders_bulk_chunk(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode tidak sah.'], 405);
    @set_time_limit(120);
    try {
        TripRepo::pastikanBuka((int)Util::post('trip_id', 0));
        $rows = OrderRepo::rowsFromJson((string)Util::post('rows_json', ''));
        $jumlah = (int)Util::post('jumlah', 0);
        if ($jumlah && count($rows) !== $jumlah) throw new RuntimeException('Hanya ' . count($rows) . ' dari ' . $jumlah . ' baris potongan ini yang sampai ke server. Tekan "Coba lagi".');
        $res = OrderRepo::simpanPotongan($rows, [
            'batch' => (string)Util::post('batch', ''), 'offset' => (int)Util::post('offset', 0), 'total' => (int)Util::post('total', 0),
            'order_date' => (string)Util::post('order_date', Util::today()), 'source' => (string)Util::post('source', ''),
            'trip_id' => (int)Util::post('trip_id', 0),
        ]);
        Util::json(['ok' => true] + $res);
    } catch (Throwable $ex) {
        Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
    }
}

function act_orders_bulk_finish(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode tidak sah.'], 405);
    @set_time_limit(300);
    try {
        $info = OrderRepo::selesaiBatch((string)Util::post('batch', ''), [
            'dibaca' => (int)Util::post('dibaca', 0), 'nilai_sheet' => (float)Util::post('nilai_sheet', 0),
            'nilai_harapan' => (float)Util::post('nilai_harapan', 0),
        ]);
        Util::json(['ok' => true, 'url' => url('orders/bulk_hasil', ['batch' => $info['batch_uid']])]);
    } catch (Throwable $ex) {
        Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
    }
}

function act_orders_bulk_tutup(): void
{
    if (!Util::isPost()) Util::redirect(url('orders/bulk'));
    try {
        $info = OrderRepo::selesaiBatch((string)Util::post('batch', ''));
        Util::redirect(url('orders/bulk_hasil', ['batch' => $info['batch_uid']]));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('orders/bulk'));
}

function act_orders_bulk_hasil(): void
{
    $info = OrderRepo::batchInfo((string)Util::get('batch', ''));
    if (!$info) { Util::flash('error', 'Catatan tempelan tidak ditemukan.'); Util::redirect(url('orders/bulk')); }
    View::render('orders/bulk_hasil', [
        'b' => $info,
        'periode' => Periods::ensureFor((string)($info['order_date'] ?: Util::today())),
        'baru' => Db::all("SELECT c.id, c.invoice_name FROM customers c WHERE c.id IN (SELECT DISTINCT customer_id FROM orders WHERE batch_uid LIKE ?) AND c.created_at >= ? ORDER BY c.id DESC LIMIT 200",
            [$info['batch_uid'] . '-%', $info['created_at']]),
    ], 'Hasil Tulis Cepat');
}

function act_orders_bulk_delete(): void
{
    if (!Util::isPost()) Util::redirect(url('orders'));
    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    if (!$ids) { Util::flash('warn', 'Belum ada order yang dicentang.'); Util::back(url('orders')); }
    Gerbang::hapusBanyak($ids, url('orders'));
    $n = OrderRepo::hapusBanyak($ids, trim((string)Util::post('reason', '')) ?: 'Hapus massal dari daftar order');
    $lb = (int)Db::val('SELECT COALESCE(SUM(qty_lebih),0) FROM stok_lebih WHERE status = \'menunggu\' AND order_id IN (' . implode(',', array_map('intval', $ids)) . ')', [], 0);
    Util::flash('ok', $n . ' order dihapus. Semua invoice yang terkait sudah dihitung ulang, dan data masih bisa dipulihkan lewat audit log.'
        . ($lb > 0 ? ' ' . $lb . ' pcs di antaranya sudah dibeli — dicatat di laporan Stok lebih.' : ''));
    Util::back(url('orders'));
}

function act_orders_quick(): void
{
    if (!Util::isPost()) Util::redirect(url('orders'));
    $id = (int)Util::post('id', 0);
    $ajax = Util::post('ajax') === '1';
    try {
        $o = OrderRepo::find($id);
        if (!$o) throw new RuntimeException('Order tidak ditemukan.');

        $nama = trim((string)Util::post('nama', ''));
        $pindah = null;
        $lamaC = CustomerRepo::find((int)$o['customer_id']);
        $akanPindah = $nama !== '' && (!$lamaC || Util::nameKey($nama) !== Util::nameKey((string)$lamaC['invoice_name']));
        $qtyCek = trim((string)Util::post('qty', ''));
        Gerbang::barang($o, ['pindah' => $akanPindah ? $nama : null, 'tidak_ada' => OrderRepo::isiNol($qtyCek),
            'qty' => $qtyCek !== '' && !OrderRepo::isiNol($qtyCek) ? (int)Util::parseNum($qtyCek) : null,
            'harga' => Util::post('harga') !== null ? Util::idr(Util::parseHarga(Util::post('harga'))) : null, 'alasan' => (string)Util::post('alasan', '')], url('orders'));
        if ($nama !== '') {
            $lama = CustomerRepo::find((int)$o['customer_id']);
            if (!$lama || Util::nameKey($nama) !== Util::nameKey((string)$lama['invoice_name'])) {
                $pindah = OrderRepo::pindahCustomer($id, $nama);
            }
        }

        $qtyPost = trim((string)Util::post('qty', ''));
        $jadiNol = OrderRepo::isiNol($qtyPost);
        $upd = [
            'item_name'  => (string)Util::post('barang', $o['item_name']),
            'unit_price' => Util::post('harga', $o['unit_price']),
            '_alasan'    => trim((string)Util::post('alasan', '')),
        ];
        if (!$jadiNol) $upd['qty'] = Util::post('qty', $o['qty']);
        OrderRepo::update($id, $upd);
        if ($jadiNol) {
            $r = OrderRepo::tidakTersedia($id, (string)Util::post('alasan', ''));
            $pesan = 'Ditandai TIDAK TERSEDIA. Tagihan invoice ' . ($r['invoice']['number'] ?? '') . ' turun jadi ' . rp($r['invoice']['total'] ?? 0) . '.'
                . ($r['centang_dihapus'] ? ' Centang "sudah dibeli" yang salah ikut dihapus.' : '');
            Util::flash('ok', e($pesan));
            if ($ajax) Util::json(['ok' => true, 'reload' => true, 'pesan' => $pesan]);
            Util::back(url('orders'));
        }

        $baru = Db::first('SELECT o.*, c.invoice_name, i.number AS invoice_number
                           FROM orders o JOIN customers c ON c.id = o.customer_id
                           LEFT JOIN invoices i ON i.id = o.invoice_id WHERE o.id = ?', [$id]);
        if ($ajax) {
            Util::json(['ok' => true, 'baris' => [
                'id'       => (int)$baru['id'],
                'nama'     => (string)$baru['invoice_name'],
                'barang'   => (string)$baru['item_name'],
                'qty'      => (int)$baru['qty'],
                'harga'    => rp($baru['unit_price']),
                'harga_nilai' => (float)$baru['unit_price'],
                'subtotal' => rp($baru['subtotal']),
                'invoice'  => (string)($baru['invoice_number'] ?? ''),
                'invoice_id' => (int)$baru['invoice_id'],
                'dibeli'   => !empty($baru['bought_at']) ? (int)($baru['bought_qty'] ?? $baru['qty']) : 0,
                'lebih'    => Belanja::lebih($baru),
                'penuh'    => Belanja::penuh($baru),
                'sudah_pcs'=> Belanja::pcsSudah($baru),
            ], 'pindah' => $pindah ? ['ke' => $pindah['customer']['invoice_name'], 'baru' => !empty($pindah['baru'])] : null]);
        }
        Util::flash('ok', 'Order diperbarui.' . ($pindah && $pindah['pindah']
            ? ' Dipindahkan ke customer ' . e($pindah['customer']['invoice_name']) . ($pindah['baru'] ? ' (customer baru dibuat).' : '.') : ''));
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()], 200);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('orders'));
}
