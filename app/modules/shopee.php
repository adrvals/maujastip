<?php
/**
 * CO Shopee — sekarang tab di menu Pengiriman (dulu menu "Checkout Shopee" di Keuangan).
 * Tersambung dua arah dengan cara kirim "CO Shopee" di Packing / Invoice.
 *
 * Letaknya sengaja dipisah dari Pembayaran, karena separuh isinya BUKAN pembayaran:
 * ada customer yang sudah lunas dan hanya ingin dikirim lewat Shopee agar gratis ongkir.
 * Menggabung keduanya di halaman pembayaran akan membuat invoice terlihat kelebihan bayar.
 */
function act_shopee_index(): void
{
    $f = [
        'q'    => trim((string)Util::get('q', '')),
        'mode' => (string)Util::get('mode', ''),
        'from' => (string)Util::get('from', ''),
        'to'   => (string)Util::get('to', ''),
    ];
    $page = max(1, (int)Util::get('page', 1)); $per = 50;

    [$wTrip, $aTrip] = TripKerja::sql('s.trip_id');   // v1.7.9: hanya CO Shopee di buku trip yang dibuka
    $w = ['s.cancelled_at IS NULL', $wTrip]; $a = $aTrip;
    if ($f['q'] !== '') { $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(s.resi) LIKE ?)';
        $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%'; }
    if ($f['mode'] !== '') { $w[] = 's.mode = ?'; $a[] = $f['mode']; }
    if ($f['from'] !== '') { $w[] = 's.created_at >= ?'; $a[] = $f['from'] . ' 00:00:00'; }
    if ($f['to'] !== '')   { $w[] = 's.created_at <= ?'; $a[] = $f['to'] . ' 23:59:59'; }
    $where = implode(' AND ', $w);

    $rows = Db::all('SELECT s.*, c.invoice_name, i.number AS invoice_number, i.balance, i.shipped_at
                     FROM shopee_checkouts s
                     JOIN customers c ON c.id = s.customer_id
                     LEFT JOIN invoices i ON i.id = s.invoice_id
                     WHERE ' . $where . ' ORDER BY s.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);
    // hitungan ringkas tidak perlu menyambung tabel lain kecuali sedang mencari
    $baseHitung = $f['q'] !== ''
        ? 'FROM shopee_checkouts s JOIN customers c ON c.id = s.customer_id WHERE ' . $where
        : 'FROM shopee_checkouts s WHERE ' . $where;

    View::render('shopee/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per,
        'total' => (int)Db::val('SELECT COUNT(*) ' . $baseHitung, $a, 0),
        'nilai' => (float)Db::val('SELECT COALESCE(SUM(s.amount),0) ' . $baseHitung, $a, 0),
        'ring'  => [
            'potong' => (int)Db::val("SELECT COUNT(*) FROM shopee_checkouts WHERE mode='potong' AND cancelled_at IS NULL AND trip_id = ?", [TripKerja::id()], 0),
            'ongkir' => (int)Db::val("SELECT COUNT(*) FROM shopee_checkouts WHERE mode='ongkir' AND cancelled_at IS NULL AND trip_id = ?", [TripKerja::id()], 0),
            'nanti'  => (int)Db::val("SELECT COUNT(*) FROM shopee_checkouts WHERE mode='nanti' AND cancelled_at IS NULL AND trip_id = ?", [TripKerja::id()], 0),
        ],
    ], 'Pengiriman · CO Shopee');
}

/**
 * Tulis cepat Checkout Shopee — versi TABEL.
 *
 * Tiap baris: customer (dipilih dari customer yang sudah ada), ekspedisi, saldo checkout
 * (Tanpa saldo / 10rb / 30rb / 60rb / 90rb / 120rb / jumlah lain), resi opsional.
 * Saldo > 0 otomatis jadi pembayaran yang memotong invoice aktif terakhir customer;
 * "Tanpa saldo" dicatat sebagai numpang gratis ongkir saja (tagihan tidak berubah).
 */
function act_shopee_bulk(): void
{
    Auth::require('payments');   // v1.9.3: membuat / membatalkan pembayaran — hanya yang berhak 'payments' (dulu cukup izin packing)
    $data = ['paid_at' => (string)Util::post('paid_at', Util::today()), 'tabel' => [], 'batch' => Util::uid('S')];

    if (Util::isPost()) {
        $data['batch'] = (string)Util::post('batch', $data['batch']);
        $tabel = json_decode((string)Util::post('tabel_json', '[]'), true);
        $data['tabel'] = is_array($tabel) ? $tabel : [];
        $baca = ShopeeRepo::bacaTabel($data['tabel']);
        if ($baca['errors']) {
            Util::flash('error', '<b>Belum disimpan.</b> Perbaiki dulu:<ul><li>' . implode('</li><li>', array_map('e', array_slice($baca['errors'], 0, 15))) . '</li></ul>');
        } else {
            $stat = ShopeeRepo::commitBulk($baca['rows'], ['batch' => $data['batch'], 'paid_at' => $data['paid_at']]);
            $pesan = $stat['simpan'] . ' baris tersimpan: ' . $stat['potong'] . ' memotong tagihan senilai ' . rp($stat['nilai'])
                   . ', ' . $stat['ongkir'] . ' tanpa saldo (hanya gratis ongkir).';
            if ($stat['gagal']) {
                Util::flash('warn', $pesan . '<br>Yang gagal: ' . e(implode('; ', array_slice($stat['gagal'], 0, 8))));
            } else {
                Util::flash('ok', $pesan);
            }
            Util::redirect(url('shopee'));
        }
    }

    View::render('shopee/bulk', $data + [
        'ekspedisi' => ShopeeRepo::ekspedisi(),
        'namaCustomer' => Db::all('SELECT invoice_name FROM customers WHERE (merged_into IS NULL OR merged_into = 0) AND active = 1 ORDER BY invoice_name LIMIT 20000'),
    ], 'CO Shopee — Tulis Cepat');
}

/** Info customer untuk tabel (dipanggil saat nama dipilih). */
function act_shopee_cari(): void
{
    $info = ShopeeRepo::infoCustomer((string)Util::get('nama', ''));
    Util::json(['ok' => (bool)$info, 'data' => $info]);
}

/** Satu baris manual, dipakai saat hanya ada satu-dua checkout. */
function act_shopee_add(): void
{
    Auth::require('payments');   // v1.9.3: membuat / membatalkan pembayaran — hanya yang berhak 'payments' (dulu cukup izin packing)
    if (!Util::isPost()) Util::redirect(url('shopee'));
    try {
        ShopeeRepo::catat([
            'customer_id' => (int)Util::post('customer_id', 0),
            'invoice_id'  => (int)Util::post('invoice_id', 0),
            'amount'      => Util::post('amount', 0),
            'resi'        => (string)Util::post('resi', ''),
            'mode'        => (string)Util::post('mode', 'potong'),
            'note'        => (string)Util::post('note', ''),
            'paid_at'     => (string)Util::post('paid_at', Util::today()),
        ]);
        Util::flash('ok', 'Checkout Shopee tercatat.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('shopee'));
}

function act_shopee_cancel(): void
{
    Auth::require('payments');   // v1.9.3: membuat / membatalkan pembayaran — hanya yang berhak 'payments' (dulu cukup izin packing)
    if (!Util::isPost()) Util::redirect(url('shopee'));
    ShopeeRepo::batal((int)Util::post('id', 0), (string)Util::post('reason', 'Dibatalkan admin'));
    Util::flash('ok', 'Catatan checkout dibatalkan. Kalau tadinya memotong tagihan, pembayarannya ikut dibatalkan dan invoice dihitung ulang.');
    Util::back(url('shopee'));
}

/**
 * Ubah satu baris CO: saldo (Isi nanti / Tanpa saldo / nominal), resi, ekspedisi.
 * Saldo hanya ada di baris ini — invoice ikut menyesuaikan otomatis.
 */
function act_shopee_ubah(): void
{
    if (!Util::isPost()) Util::redirect(url('shopee'));
    if (isset($_POST['saldo'])) Auth::require('payments');   // v1.9.3: mengubah saldo = membuat/membatalkan pembayaran. Resi/ekspedisi/catatan tetap boleh untuk packing.
    $ajax = Util::post('ajax') === '1';
    $id = (int)Util::post('id', 0);
    try {
        $d = [];
        foreach (['saldo', 'resi', 'expedition', 'note'] as $k) if (isset($_POST[$k])) $d[$k] = (string)$_POST[$k];
        $r = ShopeeRepo::ubah($id, $d);
        $inv = $r['invoice_id'] ? InvoiceRepo::find((int)$r['invoice_id']) : null;
        $sisa = $inv ? (float)$inv['balance'] : 0;
        $info = $inv ? e($inv['number']) . ' · ' . ($sisa > 0.5 ? 'sisa ' . rp($sisa) : ($sisa < -0.5 ? 'lebih bayar ' . rp(-$sisa) : 'lunas')) : '';
        $pesan = isset($d['saldo'])
            ? ($r['mode'] === 'nanti' ? 'Saldo CO ditandai isi nanti' : ($r['mode'] === 'ongkir' ? 'CO tanpa saldo' : 'Saldo CO ' . rp($r['amount']) . ' memotong tagihan'))
            : 'Tersimpan';
        if ($ajax) Util::json(['ok' => true, 'pesan' => $pesan . ($inv ? ' · ' . strip_tags($info) : ''), 'info' => $info, 'mode' => $r['mode']]);
        Util::flash('ok', e($pesan) . '.');
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('shopee'));
}

/** Tambah satu baris CO lagi untuk invoice yang sama (customer checkout beberapa resi). */
function act_shopee_tambah(): void
{
    if (!Util::isPost()) Util::redirect(url('shopee'));
    $ajax = Util::post('ajax') === '1';
    $invoiceId = (int)Util::post('invoice_id', 0);
    try {
        ShopeeRepo::buatUntukInvoice($invoiceId, 'nanti', '', true);
        if ($ajax) Util::json(['ok' => true, 'co_html' => ShopeeRepo::htmlDaftarCo($invoiceId)]);
        Util::flash('ok', 'Baris CO Shopee ditambah.');
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('shopee'));
}
