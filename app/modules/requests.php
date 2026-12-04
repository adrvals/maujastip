<?php
/**
 * Menu "Request Cust": request barang dari portal customer dan dari chat WA (dicatat admin).
 * Satu pintu: Follow-up WA → putuskan ADA (masuk invoice), MASIH DICARI, atau TIDAK ADA.
 */
function act_requests_index(): void
{
    // v1.7.9: urutan yang bisa dipilih (diingat per browser)
    $urut = (string)Util::get('urut', '');
    if (!isset(RequestRepo::URUT[$urut])) $urut = (string)($_COOKIE['req_urut'] ?? 'bawaan');
    if (!isset(RequestRepo::URUT[$urut])) $urut = 'bawaan';
    if ((string)Util::get('urut', '') === $urut && !headers_sent()) {
        @setcookie('req_urut', $urut, ['expires' => time() + 86400 * 365, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }
    $f = [
        'status' => (string)Util::get('status', 'aktif'),
        'q'      => trim((string)Util::get('q', '')),
        'urut'   => $urut,
    ];
    $page = max(1, (int)Util::get('page', 1)); $per = 30;
    [$wTrip, $aTrip] = TripKerja::sql('r.trip_id');   // hanya request di buku trip yang dibuka
    $w = [$wTrip]; $a = $aTrip;
    if ($f['status'] === 'aktif') $w[] = "r.status IN ('baru','followup')";
    elseif (isset(RequestRepo::STATUS[$f['status']])) { $w[] = 'r.status = ?'; $a[] = $f['status']; }
    if ($f['q'] !== '') {
        $w[] = '(LOWER(r.nama) LIKE ? OR LOWER(r.item_name) LIKE ? OR r.wa LIKE ?)';
        $like = '%' . mb_strtolower($f['q']) . '%';
        array_push($a, $like, $like, '%' . (preg_replace('/\D/', '', $f['q']) ?: '#') . '%');
    }
    $base = 'FROM customer_requests r WHERE ' . implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*) ' . $base, $a, 0);
    $rows = Db::all('SELECT r.*, c.invoice_name AS cust_nama, c.code AS cust_code, i.number AS invoice_number
                     FROM customer_requests r
                     LEFT JOIN customers c ON c.id = r.customer_id
                     LEFT JOIN invoices i ON i.id = r.invoice_id
                     WHERE ' . implode(' AND ', $w) . '
                     ORDER BY ' . RequestRepo::urutSql($urut) . '
                     LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);

    $hitung = [];
    foreach (Db::all('SELECT status, COUNT(*) AS n FROM customer_requests WHERE trip_id = ? GROUP BY status', [TripKerja::id()]) as $h) $hitung[$h['status']] = (int)$h['n'];

    View::render('requests/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total, 'hitung' => $hitung,
        'namaCustomer' => Db::all('SELECT id, invoice_name FROM customers WHERE (merged_into IS NULL OR merged_into = 0) AND active = 1 ORDER BY invoice_name LIMIT 20000'),
    ], 'Request Customer');
}

/** Admin mencatat request yang masuk lewat japri WhatsApp. */
function act_requests_add(): void
{
    if (!Util::isPost()) Util::redirect(url('requests'));
    try {
        $umum = [
            'nama'       => Util::post('nama', ''),
            'wa'         => Util::post('wa', ''),
            'req_date'   => Util::post('req_date', ''),
            'source'     => 'admin',
            'oleh_admin' => true,
        ];
        $itemNames = $_POST['item_names'] ?? null;
        if (is_array($itemNames)) {
            $qtys  = is_array($_POST['qtys'] ?? null) ? $_POST['qtys'] : [];
            $notes = is_array($_POST['notes'] ?? null) ? $_POST['notes'] : [];
            $items = [];
            foreach ($itemNames as $idx => $nm) {
                $nm = trim((string)$nm);
                if ($nm === '') continue;
                $fotos = Uploader::imagesForRequestItem((int)$idx, 'requests', 5);
                $qtyVal = trim((string)($qtys[$idx] ?? ''));
                $items[] = [
                    'item_name' => $nm,
                    'qty'       => ($qtyVal === '' || (int)$qtyVal <= 0) ? 1 : (int)$qtyVal,
                    'notes'     => (string)($notes[$idx] ?? ''),
                    'photo'     => $fotos[0] ?? '',
                    'photos'    => $fotos,
                ];
                if (count($items) >= 3) break;
            }
            $ids = RequestRepo::buatBanyak($umum, $items);
            $jml = count($ids);
            Util::flash('ok', ($jml > 1 ? $jml . ' barang request berhasil dicatat sekaligus. ' : 'Request dicatat. ') . 'Lanjutkan dengan Follow-up WA lalu tentukan Ada / Masih dicari / Tidak ada.');
        } else {
            $foto = !empty($_FILES['photo']['name']) ? Uploader::image('photo', 'requests') : '';
            RequestRepo::buat($umum + [
                'item_name' => Util::post('item_name', ''),
                'notes'     => Util::post('notes', ''),
                'photo'     => $foto,
                'qty'       => Util::post('qty', 1),
            ]);
            Util::flash('ok', 'Request dicatat. Lanjutkan dengan Follow-up WA lalu tentukan Ada / Masih dicari / Tidak ada.');
        }
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('requests'));
}

/** Penandaan latar belakang saat tombol WhatsApp (tautan langsung ke wa.me) diklik. */
function act_requests_tandai(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode tidak sah.'], 405);
    try {
        $id = (int)Util::post('id', 0);
        $r = RequestRepo::find($id);
        if (!$r) throw new RuntimeException('Request tidak ditemukan.');
        // hanya request yang masih berjalan yang berubah statusnya; yang sudah selesai cukup dicatat di audit
        RequestRepo::tandaiFollowup($id);
        Util::json(['ok' => true]);
    } catch (Throwable $ex) { Util::json(['ok' => false, 'pesan' => $ex->getMessage()]); }
}

/** (Jalur lama, tanpa JavaScript) Tandai sudah di-followup lalu coba buka WhatsApp customer. */
function act_requests_followup(): void
{
    if (!Util::isPost()) Util::redirect(url('requests'));
    $id = (int)Util::post('id', 0);
    $r = RequestRepo::find($id);
    if (!$r) { Util::flash('error', 'Request tidak ditemukan.'); Util::redirect(url('requests')); }
    RequestRepo::tandaiFollowup($id);
    $jenis = (string)Util::post('pesan', 'followup');
    $r = RequestRepo::find($id);
    $teks = match ($jenis) {
        'tidak_ada' => RequestRepo::pesanTidakAda($r),
        'dicari'    => RequestRepo::pesanDicari($r),
        'ada'       => $r['invoice_id'] ? RequestRepo::pesanAda($r, InvoiceRepo::find((int)$r['invoice_id']) ?: ['number' => '']) : RequestRepo::pesanFollowup($r),
        default     => RequestRepo::pesanFollowup($r),
    };
    if (!Util::phoneValid($r['wa'])) {
        Util::flash('warn', 'Request ditandai sudah di-followup, tetapi nomor WhatsApp-nya kosong/tidak valid.');
        Util::redirect(url('requests'));
    }
    Util::redirect(Util::waLink($r['wa'], $teks));
}

function act_requests_ada(): void
{
    if (!Util::isPost()) Util::redirect(url('requests'));
    $id = (int)Util::post('id', 0);
    try {
        $h = RequestRepo::jadikanOrder($id, [
            'mode' => (string)Util::post('mode', 'lama'),
            'nama_lama' => (string)Util::post('nama_lama', ''),
            'customer_id' => (int)Util::post('customer_id', 0),
            'nama_baru' => (string)Util::post('nama_baru', ''),
            'wa' => (string)Util::post('wa', ''),
            'harga' => Util::post('harga', 0), 'qty' => Util::post('qty', 1),
            'catatan' => (string)Util::post('catatan', ''),
        ]);
        $inv = InvoiceRepo::find($h['invoice_id']);
        $chat = Util::post('kabari_chat') ? RequestRepo::kabariChat($id, 'ada') : false;
        Util::flash('ok', 'Barang masuk ke invoice <a href="' . e(url('invoices/view', ['id' => $h['invoice_id']])) . '">' . e($inv['number']) . '</a>'
            . ($h['baru'] ? ' (customer baru dibuat)' : '') . ($chat ? '. 💬 Customer sudah dikabari di chat.' : '. Kabari customer lewat tombol <b>WA: barang ada</b>.'));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('requests', ['status' => (string)Util::post('kembali', 'aktif')]));
}

function act_requests_tidak(): void
{
    if (!Util::isPost()) Util::redirect(url('requests'));
    try {
        RequestRepo::tidakAda((int)Util::post('id', 0), (string)Util::post('catatan', ''));
        $chat = Util::post('kabari_chat') ? RequestRepo::kabariChat((int)Util::post('id', 0), 'tidak_ada') : false;
        Util::flash('ok', 'Request ditandai tidak ada.' . ($chat ? ' 💬 Customer sudah dikabari di chat.' : ' Kabari customer lewat tombol <b>WA: tidak ada</b> di tab "Tidak ada".'));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('requests'));
}

function act_requests_dicari(): void
{
    if (!Util::isPost()) Util::redirect(url('requests'));
    try {
        RequestRepo::dicari((int)Util::post('id', 0));
        $chat = Util::post('kabari_chat') ? RequestRepo::kabariChat((int)Util::post('id', 0), 'dicari') : false;
        Util::flash('ok', 'Request ditandai <b>masih dicari</b>.' . ($chat ? ' 💬 Customer sudah dikabari di chat.' : ' Kabari customer lewat tombol <b>WA: masih dicari</b> di tab "Masih dicari".'));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('requests'));
}

/** v30 #11: "💬 Follow up via chat" — kartu request + pesan (templat bisa diubah sebelum dikirim). */
function act_requests_chat_fu(): void
{
    if (!Util::isPost()) Util::redirect(url('requests'));
    try {
        RequestRepo::followupChat((int)Util::post('id', 0), (string)Util::post('pesan', ''));
        Util::flash('ok', '💬 Follow up terkirim ke chat customer. <a href="' . e(url('chat/mulai', ['cid' => (int)(RequestRepo::find((int)Util::post('id', 0))['customer_id'] ?? 0)])) . '">Buka chat →</a>');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('requests', ['status' => (string)Util::post('kembali', 'aktif')]));
}

function act_requests_buka(): void
{
    if (!Util::isPost()) Util::redirect(url('requests'));
    RequestRepo::bukaLagi((int)Util::post('id', 0));
    Util::flash('ok', 'Request dikembalikan ke daftar "Perlu ditangani".');
    Util::redirect(url('requests'));
}
