<?php
/** Admin: daftar tunggu Reseller (v1.7.12). */
function act_reseller_index(): void
{
    $f = ['status' => (string)Util::get('status', ''), 'q' => trim((string)Util::get('q', ''))];
    $rows = Reseller::daftar($f['status'], $f['q']);
    $tot = ['semua' => (int)Db::val('SELECT COUNT(*) FROM reseller_waitlist'), 'baru' => Reseller::jumlahBaru()];
    View::render('reseller/index', ['rows' => $rows, 'f' => $f, 'tot' => $tot], 'Reseller · daftar tunggu');
}

function act_reseller_status(): void
{
    if (!Util::isPost()) Util::redirect(url('reseller'));
    try {
        Reseller::tandai((int)Util::post('id', 0), (string)Util::post('status', ''), (string)Util::post('note', ''));
        Util::flash('ok', 'Tersimpan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('reseller'));
}

function act_reseller_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('reseller'));
    try { Reseller::hapus((int)Util::post('id', 0)); Util::flash('ok', 'Dihapus dari daftar tunggu.'); }
    catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('reseller'));
}

function act_reseller_csv(): void
{
    Persetujuan::hanyaOwner('Ekspor data customer');   // v30 #17 (A)
    $rows = Reseller::daftar('', '');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reseller-waitlist-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Nama', 'WhatsApp', 'Status', 'Daftar pada', 'Dihubungi pada', 'Catatan']);
    foreach ($rows as $r) fputcsv($out, Util::csvBaris([$r['name'], '+' . $r['wa'], Reseller::STATUS[$r['status']] ?? $r['status'], $r['created_at'], $r['contacted_at'], $r['note'] ?? '']));
    fclose($out);
    exit;
}
