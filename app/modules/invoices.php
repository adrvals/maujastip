<?php
function act_invoices_index(): void
{
    // v1.9.2: penyaringan berbasis ANGKA UANG (sisa, % terbayar, umur) — tidak bergantung status draft / final, dan bawaannya
    // mencakup SEMUA trip supaya tagihan dari trip lama tidak terlewat. Lihat InvoiceFilter.
    $f = InvoiceFilter::param();
    $page = max(1, (int)Util::get('page', 1)); $per = 40;
    [$w, $a] = InvoiceFilter::kondisi($f);
    $base = 'FROM invoices i JOIN customers c ON c.id = i.customer_id LEFT JOIN periods p ON p.id = i.period_id LEFT JOIN trips t ON t.id = i.trip_id WHERE ' . implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*) ' . $base, $a, 0);
    $page = min($page, max(1, (int)ceil($total / max(1, $per))));   // halaman di luar rentang → halaman terakhir
    $rows = Db::all('SELECT i.*, c.invoice_name, c.code, c.wa, c.prio_tier, c.prio_rank, p.start_date, p.end_date, t.name AS trip_name,
        (SELECT COUNT(*) FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.takeout = 0) AS jml_barang ' . $base .
        ' ORDER BY ' . InvoiceFilter::orderBy($f['urut']) . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);
    foreach ($rows as &$r) {
        $r['persen'] = (float)$r['total'] > 0.5 ? (float)floor(max(0.0, (float)$r['paid']) * 100 / (float)$r['total'] + 1e-9) : 0.0;
        $r['umur'] = max(0, Util::diffDays(substr((string)$r['created_at'], 0, 10), Util::today()));
        $r['pesan'] = ((float)$r['balance'] > 0.5 && (string)$r['status'] !== 'batal') ? WaTpl::isi('tagih', WaTpl::nilaiTagih($r + ['trip_name' => (string)($r['trip_name'] ?? '')])) : '';
    }
    unset($r);

    View::render('invoices/index', [
        'rows' => $rows, 'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total,
        'tombol' => InvoiceFilter::hitungTombol($f),
        'periods' => Periods::listRecent(20),
        'trips' => Db::all('SELECT * FROM trips ORDER BY id DESC'),
        // invoice batal tidak ikut dijumlah; "sisa" hanya yang masih kurang (kelebihan bayar tidak mengurangi tagihan orang lain)
        'sum' => Db::first("SELECT COALESCE(SUM(CASE WHEN i.status <> 'batal' THEN i.total ELSE 0 END),0) AS total,
            COALESCE(SUM(CASE WHEN i.status <> 'batal' THEN i.paid ELSE 0 END),0) AS paid,
            COALESCE(SUM(CASE WHEN i.status <> 'batal' AND i.balance > 0 THEN i.balance ELSE 0 END),0) AS balance " . $base, $a),
        'jmlTerhapus' => (int)Db::val('SELECT COUNT(*) FROM invoices WHERE deleted_at IS NOT NULL', [], 0),
        'jmlGanda' => InvoiceGabung::jumlah(TripKerja::id()),   // v1.7.10: customer dengan >1 invoice di trip ini
    ], 'Invoice');
}

/** v1.9.2: tandai invoice sudah ditagih (tombol "Sudah ditagih" dan otomatis saat tombol Tagih WA ditekan). */
function act_invoices_tagih_catat(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $ajax = Util::post('ajax') === '1';
    try {
        $r = Tagih::catat((int)Util::post('id', 0), (string)Util::post('catatan', ''));
        if ($ajax) Util::json(['ok' => true, 'ditagih_n' => $r['ditagih_n'], 'teks' => 'Ditagih ' . Util::fmtDate($r['ditagih_at'])]);
        Util::flash('ok', 'Dicatat: invoice sudah ditagih.');
    } catch (Throwable $ex) {
        if ($ajax) Util::json(['ok' => false, 'pesan' => $ex->getMessage()]);
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('invoices'));
}

/** v1.7.10: proses POST penggabungan (dipisah dari redirect supaya bisa diuji). */
function invoices_gabung_proses(int $tripId): void
{
    $cid = (int)Util::post('customer_id', 0);
    if (Util::post('ya', '') !== '1') { Util::flash('error', 'Centang kotak konfirmasi dulu sebelum menggabungkan.'); return; }
    try {
        $r = InvoiceGabung::jalankan($tripId, $cid > 0 ? [$cid] : null);
        $msg = $r['customer'] . ' customer digabung: ' . $r['digabung'] . ' invoice digabung (' . $r['barang'] . ' barang dipindah) dan ' . $r['dibatalkan'] . ' invoice kosong dibatalkan.';
        if ($r['manual']) $msg .= ' ' . $r['manual'] . ' customer dilewati karena perlu dicek manual.';
        Util::flash($r['gagal'] ? 'warn' : 'ok', e($msg) . ($r['gagal'] ? '<br>Tidak berhasil (tidak ada yang berubah untuk mereka): ' . e(implode('; ', $r['gagal'])) : ''));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
}

/** v1.7.10: pratinjau + penggabungan invoice ganda (customer yang sama, trip yang sama). */
function act_invoices_gabung(): void
{
    $tripId = TripKerja::id();
    if (Util::isPost()) { invoices_gabung_proses($tripId); Util::redirect(url('invoices/gabung')); }
    $grup = InvoiceGabung::analisis($tripId);
    View::render('invoices/gabung', ['grup' => $grup, 'ringkas' => InvoiceGabung::ringkas($grup), 'tripId' => $tripId], 'Gabungkan invoice ganda');
}

function act_invoices_view(): void
{
    $id = (int)Util::get('id', 0);
    $inv = InvoiceRepo::full($id);
    if (!$inv) { Util::flash('error', 'Invoice tidak ditemukan.'); Util::redirect(url('invoices')); }
    if (InvoiceImage::pastikanTerbaru($id)) $inv = InvoiceRepo::full($id);   // v1.9.2: PDF lama yang terlalu kecil dibuat ulang per halaman
    View::render('invoices/view', [
        'inv' => $inv,
        'v' => InvoiceRepo::validate($id),
        'checklist' => InvoiceRepo::checklist($id),
        'shipment' => ShipmentRepo::forInvoice($id),
        'audit' => Audit::forEntity('invoice', $id, 30),
        'overpay' => PaymentRepo::overpayAmount($id),
        'waMode' => Wa::mode(),
        'waLink' => Wa::link($id),
        'waMsg' => Wa::message($id),
        'credit' => PaymentRepo::creditBalance((int)$inv['customer_id']),
        'packingPhotos' => class_exists('PackingFoto') ? PackingFoto::untukInvoice($id) : [],
    ], 'Invoice ' . $inv['number']);
}

function act_invoices_extras(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try {
        Gerbang::diskon($id, Util::idr(Util::parseNum(Util::post('discount', 0))), url('invoices/view', ['id' => $id]));   // v30 #17
        InvoiceRepo::setExtras($id, [
            'extra_fee' => Util::post('extra_fee', 0), 'extra_note' => Util::post('extra_note', ''),
            'discount' => Util::post('discount', 0), 'discount_note' => Util::post('discount_note', ''),
            'prev_balance' => Util::post('prev_balance', 0), 'notes' => Util::post('notes', ''),
        ]);
        Util::flash('ok', 'Komponen invoice diperbarui dan total dihitung ulang otomatis.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_validate(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    InvoiceRepo::recalc($id);
    InvoiceRepo::markValidating($id);
    Util::flash('info', 'Validasi dijalankan. Periksa hasil pemeriksaan di bawah sebelum finalisasi.');
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_preview(): void
{
    $id = (int)Util::get('id', 0);
    $inv = InvoiceRepo::full($id);
    if (!$inv) { Util::flash('error', 'Invoice tidak ditemukan.'); Util::redirect(url('invoices')); }
    $files = InvoiceImage::generate($id);
    View::render('invoices/preview', [
        'inv' => InvoiceRepo::full($id), 'files' => $files,
        'checklist' => InvoiceRepo::checklist($id), 'v' => InvoiceRepo::validate($id),
    ], 'Preview Invoice ' . $inv['number']);
}

function act_invoices_finalize(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    $r = InvoiceRepo::finalize($id);
    if ($r['errors']) {
        Util::flash('error', 'Finalisasi dibatalkan karena masih ada kesalahan:<ul><li>' . implode('</li><li>', array_map('e', $r['errors'])) . '</li></ul>');
    } else {
        InvoiceImage::generate($id);
        Util::flash('ok', 'Invoice difinalisasi. Nomor dan data terkunci, gambar &amp; PDF sudah dibuat.'
            . ($r['warnings'] ? ' Catatan: ' . count($r['warnings']) . ' peringatan.' : ''));
    }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_generate(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try {
        $f = InvoiceImage::generate($id);
        Util::flash('ok', 'Gambar dan PDF invoice dibuat ulang. <a href="' . e(Util::asset($f['png'])) . '" target="_blank">Lihat PNG</a> · <a href="' . e(Util::asset($f['pdf'])) . '" target="_blank">Unduh PDF</a>');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_send(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    $inv = InvoiceRepo::full($id);
    if (!$inv) { Util::flash('error', 'Invoice tidak ditemukan.'); Util::redirect(url('invoices')); }
// v28: kirim WA langsung aktif tanpa perlu tombol finalisasi
    $mode = Wa::mode();
    if ($mode === 'api') {
        $r = Wa::sendApi($id);
        if ($r['ok']) Util::flash('ok', 'Invoice terkirim otomatis melalui WhatsApp Business Cloud API.');
        else Util::flash('error', 'Pengiriman otomatis gagal: ' . e((string)($r['error'] ?: ($r['response'] ?? ''))) . ' — gunakan mode semi-otomatis sementara.');
        Util::redirect(url('invoices/view', ['id' => $id]));
    }
    InvoiceImage::generate($id);
    InvoiceRepo::markSent($id, 'semi', $inv['customer']['wa'] ?? '', Wa::message($id));
    Util::flash('ok', 'Invoice ditandai terkirim. Lampirkan gambar/PDF invoice di chat WhatsApp yang terbuka.');
    // tombol di halaman invoice adalah tautan langsung ke wa.me; permintaan ini hanya menyiapkan gambar & menandai terkirim
    if (Util::post('ajax') === '1') Util::json(['ok' => true]);
    // jalur lama (tanpa JavaScript)
    Util::redirect(Wa::link($id));
}

function act_invoices_revise(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    $reason = trim((string)Util::post('reason', ''));
    if ($reason === '') { Util::flash('error', 'Alasan revisi wajib diisi.'); Util::redirect(url('invoices/view', ['id' => $id])); }
    try {
        InvoiceRepo::revise($id, $reason, true);
        InvoiceImage::generate($id);
        $inv = InvoiceRepo::find($id);
        Util::flash('ok', 'Invoice direvisi menjadi <b>' . e($inv['number']) . '</b> (versi ' . (int)$inv['version'] . '). Versi sebelumnya tetap tersimpan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_delete(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try {
        $inv = InvoiceRepo::find($id);
        Gerbang::invoiceBatal($id, 'Hapus', url('invoices/view', ['id' => $id]));   // v30 #17
        $r = InvoiceRepo::softDelete($id, (string)Util::post('reason', 'Salah input / hit and run'));
        Util::flash('ok', 'Invoice ' . e((string)($inv['number'] ?? $id)) . ' dihapus beserta ' . $r['order'] .
            ' barang di dalamnya. Datanya tetap tersimpan di audit log dan bisa dipulihkan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('invoices'));
}

function act_invoices_restore(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try { InvoiceRepo::restore($id); Util::flash('ok', 'Invoice dipulihkan kembali sebagai draft.'); }
    catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('invoices', ['terhapus' => 1]));
}

function act_invoices_cancel(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try {
        Gerbang::invoiceBatal($id, 'Batalkan', url('invoices/view', ['id' => $id]));   // v30 #17
        InvoiceRepo::cancel($id, (string)Util::post('reason', 'Dibatalkan admin'));
        Util::flash('ok', 'Invoice dibatalkan beserta barang di dalamnya.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_overpay(): void
{
    Auth::require('payments');   // memindahkan uang (saldo / refund / pengalihan): izin kasir, bukan sekadar izin invoice
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try {
        $pilih = (string)Util::post('choice', 'saldo');
        Gerbang::uangLebih($pilih === 'refund' ? 'refund' : 'saldo_manual', $id, $pilih === 'refund' ? 'Refund' : 'Alihkan kelebihan bayar', url('invoices/view', ['id' => $id]));   // v30 #17
        $r = $pilih === 'saldo'
            ? PaymentRepo::jadikanSaldoTrip($id, (string)Util::post('note', ''))
            : PaymentRepo::resolveOverpay($id, $pilih, (string)Util::post('note', ''));
        if ($pilih === 'saldo') $r['choice'] = 'saldo';
        if ($r['amount'] <= 0) Util::flash('info', 'Tidak ada kelebihan pembayaran pada invoice ini.');
        else Util::flash('ok', 'Kelebihan pembayaran ' . rp($r['amount']) . ' diproses sebagai ' .
            ($r['choice'] === 'refund' ? 'sudah direfund transfer' : 'saldo lebih bayar (otomatis memotong tagihan batch sekarang / berikutnya)') . '.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_credit(): void
{
    Auth::require('payments');
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    $inv = InvoiceRepo::find($id);
    if ($inv) {
        Gerbang::pakaiSaldo($id, (float)Util::parseHarga(Util::post('amount', 0)), url('invoices/view', ['id' => $id]));   // v30 #17
        $pakai = PaymentRepo::useCredit((int)$inv['customer_id'], $id, Util::parseHarga(Util::post('amount', 0)), (string)Util::post('note', ''));
        Util::flash($pakai > 0 ? 'ok' : 'info', $pakai > 0 ? 'Store credit ' . rp($pakai) . ' dipakai untuk invoice ini.' : 'Store credit tidak mencukupi.');
    }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

function act_invoices_shipping(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try {
        $sid = ShipmentRepo::ensureForInvoice($id, (string)Util::post('method', 'jnt'));
        Util::flash('ok', 'Metode pengiriman dicatat. Lengkapi data di menu Pengiriman.');
        Util::redirect(url('shipping/edit', ['id' => $sid]));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('invoices/view', ['id' => $id]));
}


function act_invoices_kirim(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('id', 0);
    try {
        $h = KirimRepo::setDaftar($id, array_map('strval', (array)($_POST['metode'] ?? [])), (string)Util::post('catatan', ''), Util::post('konfirmasi') === '1');
        KirimRepo::kunci($id, Util::post('kunci_kirim') === '1');   // v30 #31
        $inv = $h['inv'];
        if (!empty($h['perlu_konfirmasi'])) Util::flash('warn', 'CO Shopee belum dilepas: ada ' . (int)$h['jumlah_co'] . ' baris CO yang perlu dikonfirmasi pembatalannya.');
        else Util::flash('ok', 'Cara kirim disimpan: ' . e(KirimRepo::label($inv['ship_method'], $inv['ship_note']) ?: 'belum dipilih') . '.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

/** v31: Tambah paket / alamat pengiriman tambahan dalam 1 invoice (Split Pengiriman / Multi-Alamat). */
function act_invoices_paket_tambah(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('invoice_id', 0);
    try {
        $metode = (string)Util::post('method', 'jnt');
        if ($metode === 'co_resi') {
            KirimRepo::atur($id, 'co_resi', true);
            ShopeeRepo::buatUntukInvoice($id, 'nanti', '', true);
            Util::flash('ok', 'Paket CO Shopee tambahan dibuat. Label QR sekarang otomatis mencetak per-koli.');
        } else {
            $sid = ShipmentRepo::tambahPaketSplit($id, $_POST);
            Util::flash('ok', 'Paket pengiriman tambahan dibuat (bisa diatur alamat berbeda & punya Label QR Koli sendiri).');
        }
    } catch (Throwable $ex) {
        Util::flash('error', e($ex->getMessage()));
    }
    Util::redirect(url('invoices/view', ['id' => $id]));
}

/** v31: Hapus paket split tambahan dari invoice. */
function act_invoices_paket_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $id = (int)Util::post('invoice_id', 0);
    $sid = (int)Util::post('shipment_id', 0);
    try {
        ShipmentRepo::hapusPaketSplit($sid);
        Util::flash('ok', 'Paket pengiriman tambahan dihapus.');
    } catch (Throwable $ex) {
        Util::flash('error', e($ex->getMessage()));
    }
    Util::redirect(url('invoices/view', ['id' => $id]));
}
