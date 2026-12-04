<?php
/** Voucher (v1.7.0): buat, atur, dan pantau voucher yang diklaim customer dari portal. */
function act_voucher_index(): void
{
    Voucher::hanguskan(true);
    $rows = Db::all('SELECT * FROM vouchers ORDER BY aktif DESC, selesai DESC, id DESC');
    foreach ($rows as &$r) $r['stat'] = Voucher::statistik((int)$r['id']);
    unset($r);
    View::render('voucher/index', ['rows' => $rows], 'Voucher');
}

function act_voucher_form(): void
{
    $id = (int)Util::get('id', 0);
    $v = $id ? Voucher::find($id) : null;
    if ($id && !$v) { Util::flash('error', 'Voucher tidak ditemukan.'); Util::redirect(url('voucher')); }
    View::render('voucher/form', ['v' => $v, 'trips' => Db::all('SELECT id, name FROM trips ORDER BY id DESC LIMIT 60')], $v ? 'Ubah Voucher' : 'Voucher Baru');
}

function act_voucher_simpan(): void
{
    if (!Util::isPost()) Util::redirect(url('voucher'));
    $id = (int)Util::post('id', 0);
    try {
        if (Persetujuan::boleh('voucher') === 'setuju' && !empty($_FILES['hadiah_foto']['name'])) { $_POST['_hadiah_foto'] = Uploader::image('hadiah_foto', 'voucher', 900); unset($_FILES['hadiah_foto']); }
        Gerbang::voucher(($id ? 'Ubah' : 'Buat') . ' voucher: ' . mb_substr(trim((string)Util::post('name', '')), 0, 80), $id, (string)Util::post('nilai_tipe', '') === 'persen' ? 0 : (float)Util::parseHarga(Util::post('nilai', 0)), $id ? url('voucher/lihat', ['id' => $id]) : url('voucher'), fn() => Voucher::simpan($_POST, $id ?: null));   // v30 #17
        $nid = Voucher::simpan($_POST, $id ?: null);
        Voucher::hanguskan(true);
        // voucher yang diubah bisa mengubah potongan invoice yang masih berjalan: hitung ulang yang terkait
        foreach (Db::all("SELECT DISTINCT invoice_id FROM voucher_claims WHERE voucher_id = ? AND status = 'terpakai' AND invoice_id > 0", [$nid]) as $r) InvoiceRepo::recalc((int)$r['invoice_id']);
        Util::flash('ok', $id ? 'Voucher diperbarui.' : 'Voucher dibuat. Customer bisa mengklaimnya dari portal.');
        Util::redirect(url('voucher/lihat', ['id' => $nid]));
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
        Util::redirect($id ? url('voucher/form', ['id' => $id]) : url('voucher/form'));
    }
}

function act_voucher_lihat(): void
{
    $id = (int)Util::get('id', 0);
    $v = Voucher::find($id);
    if (!$v) { Util::flash('error', 'Voucher tidak ditemukan.'); Util::redirect(url('voucher')); }
    Voucher::hanguskan(true);
    $claims = Db::all('SELECT c.*, cu.invoice_name, i.number AS invoice_number FROM voucher_claims c LEFT JOIN customers cu ON cu.id = c.customer_id
                       LEFT JOIN invoices i ON i.id = c.invoice_id WHERE c.voucher_id = ? ORDER BY c.id DESC LIMIT 200', [$id]);
    $penerima = !empty($v['khusus']) ? Voucher::daftarPenerima($id) : [];
    View::render('voucher/lihat', ['v' => Voucher::find($id), 'stat' => Voucher::statistik($id), 'claims' => $claims, 'penerima' => $penerima], $v['name']);
}

/** Tambah penerima voucher khusus: satu nama / kode customer per baris (v1.7.4). */
function act_voucher_penerima_tambah(): void
{
    if (!Util::isPost()) Util::redirect(url('voucher'));
    $id = (int)Util::post('id', 0);
    try {
        Gerbang::voucher('Tambah penerima voucher: ' . (string)(Voucher::find($id)['name'] ?? '#' . $id), $id, 0, url('voucher/lihat', ['id' => $id]));   // v30 #17
        $ids = []; $tdkAda = [];
        foreach (preg_split('/\R+/', (string)Util::post('nama', '')) as $baris) {
            $baris = trim($baris);
            if ($baris === '') continue;
            $c = CustomerRepo::byNorm($baris) ?: Db::first('SELECT * FROM customers WHERE LOWER(code) = ? AND (merged_into IS NULL OR merged_into = 0)', [mb_strtolower($baris)]);
            if ($c) $ids[] = (int)$c['id']; else $tdkAda[] = $baris;
        }
        if ($tdkAda) throw new RuntimeException('Customer tidak ditemukan (tulis persis seperti di daftar customer): ' . implode(', ', array_slice($tdkAda, 0, 5)) . (count($tdkAda) > 5 ? ' …' : '') . '. Tidak ada yang ditambahkan.');
        if (!$ids) throw new RuntimeException('Tulis minimal satu nama customer.');
        $n = Voucher::tambahPenerima($id, $ids, 'Ditambahkan manual');
        Util::flash('ok', $n . ' penerima ditambahkan.' . ($n < count(array_unique($ids)) ? ' (Sisanya sudah terdaftar.)' : ''));
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('voucher/lihat', ['id' => $id]));
}

function act_voucher_penerima_cabut(): void
{
    if (!Util::isPost()) Util::redirect(url('voucher'));
    $id = (int)Util::post('id', 0);
    try { Gerbang::voucher('Cabut penerima voucher: ' . (string)(Voucher::find($id)['name'] ?? '#' . $id), $id, 0, url('voucher/lihat', ['id' => $id])); Voucher::cabutPenerima($id, (int)Util::post('cid', 0)); Util::flash('ok', 'Penerima dicabut.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('voucher/lihat', ['id' => $id]));
}

function act_voucher_aktif(): void
{
    if (!Util::isPost()) Util::redirect(url('voucher'));
    Gerbang::voucher(((string)Util::post('aktif', '0') === '1' ? 'Aktifkan' : 'Nonaktifkan') . ' voucher: ' . (string)(Voucher::find((int)Util::post('id', 0))['name'] ?? ''), (int)Util::post('id', 0), 0, url('voucher'));   // v30 #17
    Voucher::setAktif((int)Util::post('id', 0), (string)Util::post('aktif', '0') === '1');
    Util::flash('ok', 'Status voucher diperbarui.');
    Util::back(url('voucher'));
}

function act_voucher_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('voucher'));
    try { Gerbang::voucher('Hapus voucher: ' . (string)(Voucher::find((int)Util::post('id', 0))['name'] ?? ''), (int)Util::post('id', 0), 0, url('voucher')); Voucher::hapus((int)Util::post('id', 0)); Util::flash('ok', 'Voucher dihapus.'); }
    catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('voucher'));
}

/** v29: batas jumlah voucher per invoice (potongan/cashback & hadiah barang). */
function act_voucher_aturan(): void
{
    if (!Util::isPost()) Util::redirect(url('voucher'));
    $lama = ['voucher_maks_diskon' => (string)Voucher::maksUang(), 'voucher_maks_hadiah' => (string)Voucher::maksHadiah()];
    $baru = ['voucher_maks_diskon' => (string)max(1, min(10, (int)Util::post('maks_diskon', 1))), 'voucher_maks_hadiah' => (string)max(1, min(10, (int)Util::post('maks_hadiah', 1)))];
    Settings::setMany($baru);
    Audit::log('voucher_aturan', 'settings', 'voucher', $lama, $baru, 'Aturan gabung voucher per invoice');
    // invoice berjalan yang memakai / bisa memakai voucher: hitung ulang supaya aturan baru langsung berlaku
    $n = 0;
    // (per customer, invoice terbaru dulu — sama seperti saat voucher diklaim)
    foreach (Db::all("SELECT DISTINCT i.id, i.customer_id FROM invoices i JOIN voucher_claims c ON c.customer_id = i.customer_id AND c.status IN ('diklaim','terpakai')
                      WHERE i.finalized_at IS NULL AND i.status <> 'batal' AND i.deleted_at IS NULL ORDER BY i.customer_id, i.id DESC LIMIT 500") as $r) { InvoiceRepo::recalc((int)$r['id']); $n++; }
    Util::flash('ok', 'Aturan disimpan: maks. ' . $baru['voucher_maks_diskon'] . ' voucher potongan/cashback + ' . $baru['voucher_maks_hadiah'] . ' hadiah per invoice.' . ($n ? ' ' . $n . ' invoice berjalan dihitung ulang.' : ''));
    Util::redirect(url('voucher'));
}
