<?php
/** Bukti transfer dari portal customer: cek, terima (jadi pembayaran), atau tolak. */
function act_bukti_index(): void
{
    $status = (string)Util::get('status', 'menunggu');
    if (!isset(BuktiBayar::STATUS[$status]) && $status !== 'semua') $status = 'menunggu';
    // v1.7.9: urutan yang bisa dipilih (diingat per browser) + pencarian + per halaman
    $urut = (string)Util::get('urut', '');
    if (!isset(BuktiBayar::URUT[$urut])) $urut = (string)($_COOKIE['bukti_urut'] ?? 'bawaan');
    if (!isset(BuktiBayar::URUT[$urut])) $urut = 'bawaan';
    if ((string)Util::get('urut', '') === $urut && !headers_sent()) {
        @setcookie('bukti_urut', $urut, ['expires' => time() + 86400 * 365, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }
    $q = trim((string)Util::get('q', ''));
    $page = max(1, (int)Util::get('page', 1)); $per = 30;

    // v1.9.2: bisa melihat bukti dari SEMUA trip (bukti di trip yang sudah ditutup tidak lagi tersembunyi)
    $semuaTrip = (string)Util::get('trip', '') === 'semua';
    [$wTrip, $aTrip] = $semuaTrip ? ['1 = 1', []] : TripKerja::sql('p.trip_id');   // bawaan: hanya bukti di buku trip yang dibuka
    $w = [$wTrip]; $a = $aTrip;
    if ($status !== 'semua') { $w[] = 'p.status = ?'; $a[] = $status; }
    if ($q !== '') {
        $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(p.sender_name) LIKE ? OR LOWER(i.number) LIKE ?)';
        $like = '%' . mb_strtolower($q) . '%'; array_push($a, $like, $like, $like);
    }
    $dari = ' FROM payment_proofs p LEFT JOIN customers c ON c.id = p.customer_id LEFT JOIN invoices i ON i.id = p.invoice_id WHERE ' . implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*)' . $dari, $a, 0);
    $rows = Db::all('SELECT p.*, c.invoice_name, c.code, i.number AS invoice_number, i.balance AS invoice_balance, i.total AS invoice_total' . $dari .
                    ' ORDER BY ' . BuktiBayar::urutSql($urut) . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);
    foreach ($rows as &$r) {
        $r['kembar'] = BuktiBayar::kembar($r);
        $r['mutasi'] = in_array($r['status'], ['menunggu', 'diakui'], true) ? BuktiBayar::kandidatMutasi($r) : [];
        $r['pembayaran_cocok'] = array_values(array_filter($r['mutasi'], fn($m) => !empty($m['existing_payment_id'])));
        $r['mutasi_baru'] = array_values(array_filter($r['mutasi'], fn($m) => empty($m['existing_payment_id'])));
        $r['pembayaran'] = $r['status'] === 'disetujui' && !empty($r['payment_id']) ? PaymentRepo::find((int)$r['payment_id']) : null;
        $r['banding'] = BuktiBayar::banding($r);
    }
    unset($r);
    $tk = TripKerja::id();
    View::render('bukti/index', [
        'rows' => $rows, 'status' => $status, 'urut' => $urut, 'q' => $q, 'page' => $page, 'per' => $per, 'total' => $total,
        'semuaTrip' => $semuaTrip,
        'mutasiBelumCocok' => (int)Db::val("SELECT COUNT(*) FROM bank_transactions WHERE direction = 'CR' AND status = 'unmatched' AND trip_id = ?", [$tk], 0),
        'hitung' => [
            'menunggu'  => $semuaTrip ? (int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE status = 'menunggu'", [], 0) : BuktiBayar::jumlahMenunggu($tk),
            'diakui'    => $semuaTrip ? BuktiBayar::jumlahDiakui() : BuktiBayar::jumlahDiakui($tk),
            'disetujui' => (int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE status = 'disetujui' AND trip_id = ?", [$tk], 0),
            'ditolak'   => (int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE status = 'ditolak' AND trip_id = ?", [$tk], 0),
        ],
        'metode' => PaymentRepo::metode(),
    ], 'BUKTI BAYAR');
}

/** Tampilkan gambar bukti — hanya untuk admin yang berhak (berkas ada di luar folder publik). */
function act_bukti_berkas(): void
{
    $p = BuktiBayar::find((int)Util::get('id', 0));
    $path = $p ? BuktiBayar::berkas($p) : null;
    if (!$path) { http_response_code(404); exit('Berkas tidak ditemukan.'); }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

function act_bukti_setujui(): void
{
    if (!Util::isPost()) Util::redirect(url('bukti'));
    $id = (int)Util::post('id', 0);
    try {
        BuktiBayar::setujui($id, [
            'amount' => Util::post('amount', 0), 'paid_at' => Util::post('paid_at', Util::today()),
            'method' => Util::post('method', 'BCA'), 'bank_tx_id' => (int)Util::post('bank_tx_id', 0),
            'konfirmasi_pembayaran_baru' => (bool)Util::post('konfirmasi_pembayaran_baru', false),
        ]);
        Util::flash('ok', 'Bukti diterima dan pembayaran sudah dicatat ✓');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('bukti'));
}

function act_bukti_tautkan(): void
{
    if (!Util::isPost()) Util::redirect(url('bukti'));
    try {
        $paymentId = BuktiBayar::hubungkanKePembayaran((int)Util::post('proof_id', 0), (int)Util::post('payment_id', 0));
        Util::flash('ok', 'Bukti customer ditautkan ke pembayaran #' . $paymentId . '. Tidak ada pembayaran baru yang dicatat.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('bukti'));
}

function act_bukti_tolak(): void
{
    if (!Util::isPost()) Util::redirect(url('bukti'));
    try {
        BuktiBayar::tolak((int)Util::post('id', 0), (string)Util::post('alasan', ''));
        Util::flash('ok', 'Bukti ditolak. Customer akan melihat alasannya di portal.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('bukti'));
}

/** v1.9.2: Approved — bukti diterima tanpa mencatat pembayaran. Satu bukti (id) atau banyak sekaligus (ids[]). */
function act_bukti_akui(): void
{
    if (!Util::isPost()) Util::redirect(url('bukti'));
    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    if (!$ids && (int)Util::post('id', 0) > 0) $ids = [(int)Util::post('id', 0)];
    if (!$ids) { Util::flash('error', 'Centang dulu bukti yang mau di-Approved.'); Util::back(url('bukti')); }
    $n = BuktiBayar::akuiBanyak($ids);
    Util::flash($n ? 'ok' : 'error', $n
        ? $n . ' bukti di-Approved. Customer melihat "Bukti diterima ✓"; tagihan belum berubah sampai pembayarannya dicatat.'
        : 'Tidak ada bukti yang berubah (mungkin sudah diproses).');
    Util::back(url('bukti'));
}

