<?php
/**
 * v30 #17: menu Persetujuan. Owner melihat & memutus semua pengajuan; admin lain melihat pengajuannya sendiri.
 */

function act_persetujuan_index(): void
{
    $owner = Auth::isOwner();
    $tab = (string)Util::get('tab', $owner ? 'menunggu' : 'saya');
    if (!in_array($tab, ['menunggu', 'riwayat', 'saya', 'aturan'], true)) $tab = 'menunggu';
    if (!$owner && in_array($tab, ['menunggu', 'riwayat', 'aturan'], true)) $tab = 'saya';
    $uid = (int)Auth::id();
    $rows = match ($tab) {
        'menunggu' => Db::all("SELECT * FROM persetujuan WHERE status = 'menunggu' ORDER BY id ASC LIMIT 200"),
        'riwayat'  => Db::all("SELECT * FROM persetujuan WHERE status <> 'menunggu' ORDER BY COALESCE(diputus_at, updated_at) DESC, id DESC LIMIT 200"),
        'saya'     => Db::all('SELECT * FROM persetujuan WHERE diajukan_uid = ? ORDER BY id DESC LIMIT 200', [$uid]),
        default    => [],
    };
    if ($tab === 'saya') Db::run('UPDATE persetujuan SET dilihat_pengaju = 1 WHERE diajukan_uid = ? AND dilihat_pengaju = 0', [$uid]);
    View::render('persetujuan/index', ['tab' => $tab, 'rows' => $rows, 'owner' => $owner, 'fokus' => (int)Util::get('id', 0)], 'Persetujuan');
}

function act_persetujuan_setujui(): void
{
    if (!Util::isPost()) Util::redirect(url('persetujuan'));
    $id = (int)Util::post('id', 0);
    try {
        $ubah = array_map(fn($v) => is_scalar($v) ? trim((string)$v) : '', (array)($_POST['ubah'] ?? []));
        $h = Persetujuan::setujui($id, $ubah, (string)Util::post('catatan', ''));
        Util::flash($h['ok'] ? 'ok' : 'error', ($h['ok'] ? '✅ Disetujui & dijalankan (#' . $id . '): ' : '⚠️ Disetujui tetapi GAGAL dijalankan (#' . $id . '): ') . e($h['pesan']));
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('persetujuan'));
}

function act_persetujuan_tolak(): void
{
    if (!Util::isPost()) Util::redirect(url('persetujuan'));
    try { Persetujuan::tolak((int)Util::post('id', 0), (string)Util::post('catatan', '')); Util::flash('ok', 'Pengajuan ditolak. Admin yang mengajukan akan melihat alasannya.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('persetujuan'));
}

function act_persetujuan_batal(): void
{
    if (!Util::isPost()) Util::redirect(url('persetujuan', ['tab' => 'saya']));
    try { Persetujuan::batal((int)Util::post('id', 0)); Util::flash('ok', 'Pengajuan dibatalkan.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('persetujuan', ['tab' => 'saya']));
}

/** Batas nominal (Owner). Aturan per admin diatur di Akun Admin. */
function act_persetujuan_aturan(): void
{
    Persetujuan::hanyaOwner('Aturan persetujuan');
    if (Util::isPost()) {
        $d = max(0, (int)Util::parseNum((string)Util::post('diskon', '25000')));
        $p = max(0, (int)Util::parseNum((string)Util::post('pengeluaran', '500000')));
        $sebelum = ['diskon' => Persetujuan::batasDiskon(), 'pengeluaran' => Persetujuan::batasPengeluaran()];
        Settings::setMany(['setuju_diskon_min' => (string)$d, 'setuju_pengeluaran_min' => (string)$p]);
        Audit::log('persetujuan_aturan', 'settings', 'persetujuan', $sebelum, ['diskon' => $d, 'pengeluaran' => $p]);
        Util::flash('ok', 'Batas persetujuan disimpan.');
    }
    Util::redirect(url('persetujuan', ['tab' => 'aturan']));
}
