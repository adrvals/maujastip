<?php
/**
 * Saldo Refund — semua kelebihan bayar customer terkumpul otomatis di sini
 * (akibat barang tidak ada / dikeluarkan dari invoice, atau DP berlebih).
 * Aksi: sudah direfund lewat transfer, atau dijadikan saldo trip berikutnya.
 */
function act_refund_index(): void
{
    $q = trim((string)Util::get('q', ''));
    [$wTrip, $aTrip] = TripKerja::sql('i.trip_id');   // v1.7.9: kelebihan bayar & riwayat hanya untuk buku trip yang dibuka
    $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', 'i.paid > i.total + 0.5', $wTrip]; $a = $aTrip;
    if ($q !== '') { $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(i.number) LIKE ?)'; $a[] = '%' . mb_strtolower($q) . '%'; $a[] = '%' . mb_strtolower($q) . '%'; }
    $lebih = Db::all('SELECT i.id, i.number, i.total, i.paid, (i.paid - i.total) AS lebih, i.updated_at, c.id AS cid, c.invoice_name, c.wa,
                             (SELECT COUNT(*) FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL
                                AND (o.takeout = 1 OR o.status IN (\'kosong\',\'kurang\'))) AS barang_kurang
                      FROM invoices i JOIN customers c ON c.id = i.customer_id
                      WHERE ' . implode(' AND ', $w) . ' ORDER BY i.updated_at DESC LIMIT 300', $a);

    $saldo = Db::all("SELECT s.*, (s.amount - s.used_amount) AS sisa, c.invoice_name, c.wa, i.number AS asal_number
                      FROM store_credits s JOIN customers c ON c.id = s.customer_id
                      LEFT JOIN invoices i ON i.id = s.source_invoice_id
                      WHERE s.status = 'aktif' AND s.kind IN ('saldo_trip', 'credit') ORDER BY s.id DESC LIMIT 300");

    $riwayat = Db::all("SELECT s.*, c.invoice_name, i.number AS asal_number, t.number AS target_number
                        FROM store_credits s JOIN customers c ON c.id = s.customer_id
                        LEFT JOIN invoices i ON i.id = s.source_invoice_id
                        LEFT JOIN invoices t ON t.id = s.target_invoice_id
                        WHERE s.kind IN ('refund','saldo_trip','credit') AND s.status <> 'aktif' AND (i.trip_id = ? OR s.source_invoice_id = 0) ORDER BY s.id DESC LIMIT 60", [TripKerja::id()]);

    View::render('refund/index', [
        'lebih' => $lebih, 'saldo' => $saldo, 'riwayat' => $riwayat, 'q' => $q,
        'totalLebih' => array_sum(array_map(fn($r) => (float)$r['lebih'], $lebih)),
        'totalSaldo' => array_sum(array_map(fn($r) => (float)$r['sisa'], $saldo)),
    ], 'Saldo Refund');
}

function act_refund_proses(): void
{
    if (!Util::isPost()) Util::redirect(url('refund'));
    $id = (int)Util::post('invoice_id', 0);
    $aksi = (string)Util::post('aksi', '');
    $note = trim((string)Util::post('note', ''));
    try {
        if ($aksi === 'refund') Gerbang::uangLebih('refund', $id, 'Refund', url('refund'));               // v30 #17
        elseif ($aksi === 'saldo') Gerbang::uangLebih('saldo_manual', $id, 'Jadikan saldo', url('refund'));
        if ($aksi === 'refund') {
            $r = PaymentRepo::resolveOverpay($id, 'refund', $note !== '' ? $note : 'Direfund lewat transfer');
            Util::flash('ok', 'Kelebihan ' . rp($r['amount']) . ' dicatat sudah direfund lewat transfer.');
        } elseif ($aksi === 'saldo') {
            $r = PaymentRepo::jadikanSaldoTrip($id, $note !== '' ? $note : 'Dipakai untuk trip berikutnya');
            Util::flash('ok', 'Kelebihan ' . rp($r['amount']) . ' disimpan sebagai saldo trip berikutnya. Saldo otomatis memotong invoice customer yang berikutnya.');
        } else {
            throw new InvalidArgumentException('Pilih aksinya dulu.');
        }
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('refund'));
}

function act_refund_saldo(): void
{
    if (!Util::isPost()) Util::redirect(url('refund'));
    try {
        Gerbang::refundSaldo((int)Util::post('credit_id', 0), url('refund'));   // v30 #17
        $n = PaymentRepo::refundSaldo((int)Util::post('credit_id', 0), trim((string)Util::post('note', '')));
        Util::flash('ok', 'Saldo ' . rp($n) . ' dicatat sudah direfund lewat transfer.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('refund'));
}
