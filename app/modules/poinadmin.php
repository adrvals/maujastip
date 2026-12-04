<?php
/** Admin Poin (v1.9.0): antrean penukaran, saldo customer, katalog hadiah, penyesuaian manual, pengaturan, bagi poin retroaktif. */

function poinadmin_balik(string $tab = ''): void { Util::redirect(url('poinadmin', $tab !== '' ? ['tab' => $tab] : [])); }

function act_poinadmin_index(): void
{
    Poin::kedaluwarsa();
    $tab = (string)Util::get('tab', '');
    if (!in_array($tab, ['antrean', 'saldo', 'katalog', 'pengingat', 'pengaturan'], true)) $tab = Poin::antreanTukar() > 0 ? 'antrean' : 'saldo';
    $q = trim(mb_substr((string)Util::get('q', ''), 0, 80));
    $d = ['tab' => $tab, 'q' => $q, 'stat' => Poin::statistik(), 'antrean' => Poin::antreanTukar()];
    if ($tab === 'antrean') {
        $d['tukar'] = Db::all("SELECT t.*, c.invoice_name, c.wa FROM poin_tukar t JOIN customers c ON c.id = t.customer_id
                               ORDER BY (t.status = 'menunggu') DESC, t.id DESC LIMIT 100");
    } elseif ($tab === 'saldo') {
        $d['saldo'] = Poin::daftarSaldo($q);
    } elseif ($tab === 'katalog') {
        $d['hadiah'] = Db::all('SELECT * FROM poin_hadiah ORDER BY aktif DESC, sort ASC, poin ASC, id ASC');
    } elseif ($tab === 'pengingat') {
        $d['ingat'] = Poin::pengingat();
    } else {
        $d['trips'] = Db::all('SELECT id, name FROM trips ORDER BY id DESC LIMIT 30');
        $d['tripBerjalan'] = TripRepo::bawaan();
        $tid = (int)Util::get('trip', 0) ?: $d['tripBerjalan'];
        $d['tripPilih'] = $tid;
        $d['retro'] = $tid ? Poin::retroaktif($tid, false) : null;
    }
    View::render('poinadmin/index', $d, 'Poin');
}

function act_poinadmin_hadiah_form(): void
{
    $id = (int)Util::get('id', 0);
    $h = $id ? Poin::hadiah($id) : null;
    if ($id && !$h) { Util::flash('error', 'Hadiah tidak ditemukan.'); poinadmin_balik('katalog'); }
    View::render('poinadmin/hadiah_form', ['h' => $h], $h ? 'Ubah Hadiah' : 'Hadiah Baru');
}

function act_poinadmin_hadiah_simpan(): void
{
    if (!Util::isPost()) poinadmin_balik('katalog');
    $id = (int)Util::post('id', 0);
    try {
        $d = $_POST;
        $foto = !empty($_FILES['foto']['name']) ? Uploader::image('foto', 'poin') : '';
        if ($foto !== '') $d['foto'] = $foto;
        Poin::simpanHadiah($d, $id ?: null);
        Util::flash('ok', $id ? 'Hadiah diperbarui.' : 'Hadiah ditambahkan ke katalog.');
        poinadmin_balik('katalog');
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
        Util::redirect($id ? url('poinadmin/hadiah_form', ['id' => $id]) : url('poinadmin/hadiah_form'));
    }
}

function act_poinadmin_hadiah_hapus(): void
{
    if (!Util::isPost()) poinadmin_balik('katalog');
    try { Poin::hapusHadiah((int)Util::post('id', 0)); Util::flash('ok', 'Hadiah dihapus.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    poinadmin_balik('katalog');
}

function act_poinadmin_tukar_aksi(): void
{
    if (!Util::isPost()) poinadmin_balik('antrean');
    $id = (int)Util::post('id', 0);
    try {
        if ((string)Util::post('aksi', '') === 'batal') {
            $a = trim((string)Util::post('alasan', ''));
            if ($a === '') throw new InvalidArgumentException('Tulis alasan pembatalan.');
            Poin::batalTukar($id, $a);
            Util::flash('ok', 'Penukaran dibatalkan; poin & stok hadiah dikembalikan.');
        } else {
            Poin::selesaiTukar($id, (string)Util::post('catatan', ''));
            Util::flash('ok', 'Ditandai selesai.');
        }
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    poinadmin_balik('antrean');
}

function act_poinadmin_customer(): void
{
    $cid = (int)Util::get('id', 0);
    $c = CustomerRepo::find($cid);
    if (!$c) { Util::flash('error', 'Customer tidak ditemukan.'); poinadmin_balik('saldo'); }
    Poin::kedaluwarsa();
    View::render('poinadmin/customer', [
        'c' => $c, 'saldo' => Poin::saldo($cid), 'riwayat' => Poin::riwayat($cid, 200),
        'lot' => Db::all('SELECT * FROM poin_lot WHERE customer_id = ? AND sisa <> 0 ORDER BY expires_at ASC, id ASC', [$cid]),
    ], 'Poin ' . $c['invoice_name']);
}

function act_poinadmin_manual(): void
{
    if (!Util::isPost()) poinadmin_balik('saldo');
    $cid = (int)Util::post('cid', 0);
    try {
        $n = (int)Util::parseNum(Util::post('jumlah', 0));
        if ((string)Util::post('arah', 'tambah') === 'kurang') $n = -abs($n);
        Gerbang::poin($cid, $n, (string)Util::post('alasan', ''), url('poinadmin/customer', ['id' => $cid]));   // v30 #17
        Poin::manual($cid, $n, (string)Util::post('alasan', ''));
        Util::flash('ok', 'Poin disesuaikan (' . ($n > 0 ? '+' : '') . number_format($n, 0, ',', '.') . ').');
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('poinadmin/customer', ['id' => $cid]));
}

function act_poinadmin_pengaturan(): void
{
    if (!Util::isPost()) poinadmin_balik('pengaturan');
    try { Poin::simpanAturan($_POST); Util::flash('ok', 'Aturan poin disimpan. Berlaku untuk poin berikutnya; poin yang sudah masuk tidak berubah.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    poinadmin_balik('pengaturan');
}

function act_poinadmin_retro(): void
{
    if (!Util::isPost()) poinadmin_balik('pengaturan');
    $tid = (int)Util::post('trip_id', 0);
    try {
        if (!Db::first('SELECT id FROM trips WHERE id = ?', [$tid])) throw new RuntimeException('Trip tidak ditemukan.');
        $r = Poin::retroaktif($tid, true);
        Util::flash('ok', $r['invoice'] > 0 ? 'Poin dibagikan: ' . $r['poin'] . ' poin untuk ' . $r['customer'] . ' customer (' . $r['invoice'] . ' invoice).' : 'Tidak ada invoice yang perlu dibagikan poinnya.');
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    poinadmin_balik('pengaturan');
}
