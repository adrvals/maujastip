<?php
/** Admin Ready Stock (v1.9.0): pesanan masuk, konfirmasi, batas bayar, peminat "kabari saya", dan pengaturan. */

function rsadmin_balik(array $p = []): void { Util::redirect(url('rsadmin', $p)); }

function act_rsadmin_index(): void
{
    ReadyStock::proses(true);
    $tab = (string)Util::get('tab', '');
    $hitung = ReadyStock::hitungTab();
    if (!in_array($tab, ['admin', 'bayar', 'jalan', 'tutup'], true)) $tab = $hitung['admin'] > 0 ? 'admin' : ($hitung['bayar'] > 0 ? 'bayar' : 'jalan');
    $tk = TripKerja::id();
    View::render('rsadmin/index', [
        'tab' => $tab, 'hitung' => $hitung, 'rows' => ReadyStock::daftar($tab),
        'peminat' => ReadyStock::peminatSiap(), 'mode' => ReadyStock::mode(),
        'omzet' => $tk ? ReadyStock::omzetTrip($tk) : null,
        'wa' => Settings::get('business_name'),
    ], 'Ready Stock');
}

function act_rsadmin_aksi(): void
{
    if (!Util::isPost()) rsadmin_balik();
    $id = (int)Util::post('id', 0); $aksi = (string)Util::post('aksi', '');
    $tab = (string)Util::post('tab', '');
    try {
        switch ($aksi) {
            case 'konfirmasi':
                $rs = ReadyStock::konfirmasi($id);
                Util::flash('ok', 'Pesanan ' . e($rs['kode']) . ' dikonfirmasi. Customer punya ' . ReadyStock::bayarMenit() . ' menit untuk membayar. Jangan lupa kabari lewat WhatsApp.');
                break;
            case 'tolak':
                ReadyStock::tolak($id, (string)Util::post('alasan', ''));
                Util::flash('ok', 'Pesanan ditolak, stok kembali dijual.');
                break;
            case 'batal':
                ReadyStock::batalkan($id, (string)Util::post('alasan', ''));
                Util::flash('ok', 'Pesanan dibatalkan, stok kembali dijual.');
                break;
            case 'perpanjang':
                ReadyStock::perpanjang($id, (int)Util::parseNum(Util::post('menit', 60)));
                Util::flash('ok', 'Batas bayar diperpanjang.');
                break;
            default: throw new RuntimeException('Aksi tidak dikenal.');
        }
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    rsadmin_balik($tab !== '' ? ['tab' => $tab] : []);
}

function act_rsadmin_kabari(): void
{
    if (!Util::isPost()) rsadmin_balik();
    ReadyStock::tandaiDikabari((int)Util::post('id', 0));
    Util::flash('ok', 'Ditandai sudah dikabari.');
    rsadmin_balik(['tab' => 'peminat']);
}

function act_rsadmin_pengaturan(): void
{
    if (Util::isPost()) {
        try { ReadyStock::simpanAturan($_POST); Util::flash('ok', 'Pengaturan Ready Stock disimpan.'); }
        catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
        Util::redirect(url('rsadmin/pengaturan'));
    }
    View::render('rsadmin/pengaturan', [], 'Pengaturan Ready Stock');
}
