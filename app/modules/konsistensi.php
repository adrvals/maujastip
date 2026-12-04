<?php
/** Cek konsistensi data (v1.9.2): angka Order / Daftar belanja / Packing / Invoice / Stok lebih harus saling cocok. */
function act_konsistensi_index(): void
{
    $t = microtime(true);
    $hasil = Konsistensi::cek();
    View::render('konsistensi/index', ['hasil' => $hasil, 'detik' => microtime(true) - $t], 'Cek konsistensi');
}

function act_konsistensi_perbaiki(): void
{
    if (!Util::isPost()) Util::redirect(url('konsistensi'));
    try { Util::flash('ok', e(Konsistensi::perbaiki((string)Util::post('kode', '')))); }
    catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('konsistensi'));
}
