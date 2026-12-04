<?php
/**
 * Tukar Poin — halaman publik katalog hadiah (v1.9.0). Siapa pun bisa MELIHAT hadiahnya (untuk menarik customer baru);
 * menukar poin butuh masuk dengan PIN.
 */
require_once APP_PATH . '/modules/rs.php';

function act_poin_tukar(): void
{
    Visit::catat('poin');
    Referral::tangkap();
    Poin::kedaluwarsa();
    $cid = rs_cid();
    portal_ingat_tujuan('poin/tukar');
    View::render('portal/poin_tukar', [
        'aktif' => Poin::aktif(), 'cid' => $cid, 'hadiah' => Poin::aktif() ? Poin::hadiahAktif() : [],
        'info' => $cid ? Poin::untukPortal($cid) : null, 'rpPerPoin' => Poin::rpPerPoin(), 'masa' => Poin::masaHari(),
        'jmlKeranjang' => rs_jumlah_keranjang(),
    ], 'Tukar Poin', 'layout/portal');
}

function act_poin_redeem(): void
{
    $cid = rs_cid();
    if (!Util::isPost()) Util::redirect(url('poin/tukar'));
    if (!$cid) { portal_ingat_tujuan('poin/tukar'); Util::flash('warn', 'Masuk dulu ya (cari namamu di kotak Cek Invoice), lalu tukar poinmu.'); Util::redirect(url('portal') . '#cek'); }
    try {
        if (!Batas::boleh('poin:' . $cid, 20, 3600)) throw new RuntimeException('Terlalu sering menukar. Coba lagi sebentar lagi.');
        $r = Poin::tukar($cid, (int)Util::post('hadiah_id', 0));
        Util::flash('ok', e($r['pesan']));
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('poin/tukar') . '#hadiah');
}

function act_poin_saya(): void
{
    Poin::kedaluwarsa();
    $cid = rs_cid();
    if (!$cid) { portal_ingat_tujuan('poin/saya'); Util::flash('warn', 'Masuk dulu ya untuk melihat poinmu (cari namamu di kotak Cek Invoice).'); Util::redirect(url('portal') . '#cek'); }
    View::render('portal/poin_saya', [
        'cid' => $cid, 'c' => CustomerRepo::find($cid), 'info' => Poin::untukPortal($cid), 'riwayat' => Poin::riwayat($cid, 80),
        'tukar' => Db::all('SELECT * FROM poin_tukar WHERE customer_id = ? ORDER BY id DESC LIMIT 20', [$cid]),
        'lot' => Db::all('SELECT * FROM poin_lot WHERE customer_id = ? AND sisa > 0 AND (expires_at IS NULL OR expires_at >= ?) ORDER BY expires_at ASC, id ASC', [$cid, Util::today()]),
        'jmlKeranjang' => rs_jumlah_keranjang(),
    ], 'M-POINT', 'layout/portal');
}
