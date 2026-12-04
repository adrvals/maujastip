<?php
/**
 * Stok lebih — barang yang SUDAH dibelanjakan tetapi tidak jadi dibutuhkan customer
 * (jumlah dikurangi, barang dihapus, atau invoice dibatalkan setelah barangnya ditandai dibeli).
 * Setiap catatan menunggu keputusan: dijual ke customer lain, dipakai untuk request, dikembalikan, dll.
 */
function act_stoklebih_index(): void
{
    $tampil = (string)Util::get('tampil', 'menunggu');            // menunggu | selesai | semua
    if (!in_array($tampil, ['menunggu', 'selesai', 'semua'], true)) $tampil = 'menunggu';
    $q = trim((string)Util::get('q', ''));
    // v1.9.2: bisa melihat SEMUA trip (catatan dari trip yang sudah ditutup tidak lagi tersembunyi)
    $semuaTrip = (string)Util::get('trip', '') === 'semua';
    [$wTrip, $aTrip] = $semuaTrip ? ['1 = 1', []] : TripKerja::sql('s.trip_id');
    $w = [$wTrip]; $a = $aTrip;
    if ($tampil === 'menunggu') $w[] = "s.status = 'menunggu'";
    elseif ($tampil === 'selesai') $w[] = "s.status IN ('selesai','pulih')";
    if ($q !== '') { $w[] = '(LOWER(s.item_name) LIKE ? OR LOWER(c.invoice_name) LIKE ?)'; $a[] = '%' . mb_strtolower($q) . '%'; $a[] = '%' . mb_strtolower($q) . '%'; }
    $dasar = ' FROM stok_lebih s
                     JOIN customers c ON c.id = s.customer_id
                     LEFT JOIN orders o ON o.id = s.order_id
                     LEFT JOIN invoices i ON i.id = o.invoice_id
                     WHERE ' . implode(' AND ', $w);
    // v1.9.3: halaman per 100 catatan (dulu dipotong diam-diam di 400)
    $total = (int)Db::val('SELECT COUNT(*)' . $dasar, $a, 0);
    $perHal = 100; $pages = max(1, (int)ceil($total / $perHal));
    $page = min(max(1, (int)Util::get('page', 1)), $pages);
    $rows = Db::all('SELECT s.*, c.invoice_name, o.bought_at, o.bought_by, o.qty AS qty_sekarang, o.deleted_at AS order_dihapus, i.number AS invoice_number, i.id AS invoice_id'
                    . $dasar . " ORDER BY (CASE WHEN s.status = 'menunggu' THEN 0 ELSE 1 END), s.id DESC LIMIT $perHal OFFSET " . (($page - 1) * $perHal), $a);
    $tk = TripKerja::id();
    // barang yang masih dicari customer lain dengan nama sama: SATU query untuk semua baris
    $butuh = [];
    $perluKey = [];
    foreach ($rows as $r) { if ((string)$r['status'] === 'menunggu') $perluKey[mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$r['item_name'])))] = true; }
    if ($perluKey) {
        foreach (Db::all("SELECT LOWER(TRIM(o.item_name)) AS k, COALESCE(SUM(" . Belanja::pcsBelumSql('o') . "),0) AS n FROM orders o
                          WHERE o.deleted_at IS NULL AND o.takeout = 0 AND o.trip_id = ? GROUP BY LOWER(TRIM(o.item_name))", [$tk]) as $x) {
            if (isset($perluKey[(string)$x['k']])) $butuh[(string)$x['k']] = (int)$x['n'];
        }
    }
    $kandidat = StokLebih::kandidatBanyak($rows);
    View::render('stoklebih/index', [
        'kandidat' => $kandidat, 'total' => $total, 'page' => $page, 'pages' => $pages, 'rows' => $rows, 'tampil' => $tampil, 'q' => $q, 'butuh' => $butuh, 'semuaTrip' => $semuaTrip,
        'nMenunggu' => StokLebih::jumlahMenunggu($tk), 'pcsMenunggu' => StokLebih::pcsMenunggu($tk),
        'nRiwayat' => count(StokLebih::kandidatRiwayat()),
    ], 'Stok Lebih');
}

/**
 * v1.9.2: tinjau barang LAMA yang sudah dibeli lalu dihapus / tidak tersedia sebelum pencatatan stok lebih ada.
 * Admin memilih: masukkan ke Stok lebih (lalu diputuskan seperti biasa) atau tandai bukan stok.
 */
function act_stoklebih_riwayat(): void
{
    if (Util::isPost()) {
        try {
            $ids = array_map('intval', (array)($_POST['pilih'] ?? []));
            if (!empty($_POST['pilih_json'])) { $j = json_decode((string)$_POST['pilih_json'], true); if (is_array($j)) $ids = array_map('intval', $j); }
            if (!$ids) throw new InvalidArgumentException('Centang dulu barang yang mau ditinjau.');
            $mode = (string)Util::post('mode', '');
            $n = StokLebih::tinjauRiwayat($ids, $mode);
            Util::flash('ok', $n . ' barang lama ' . ($mode === 'masuk' ? 'dimasukkan ke Stok lebih (menunggu keputusan).' : 'ditandai bukan stok.'));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        Util::redirect(url('stoklebih/riwayat'));
    }
    View::render('stoklebih/riwayat', ['rows' => StokLebih::kandidatRiwayat(), 'mulai' => StokLebih::mulai()], 'Tinjau barang lama');
}

/** v1.9.1: masukkan semua sisa (menunggu keputusan) satu barang ke stok fisik sekaligus. */
function act_stoklebih_simpan_sisa(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih/fisik'));
    try {
        $nama = (string)Util::post('item_name', '');
        $n = StokLebih::simpanSemua($nama, (string)Util::post('satuan', 'pcs'));
        Util::flash('ok', $n . ' pcs ' . e($nama) . ' masuk ke Stok fisik. Atur harga &amp; posting ke Ready Stock di kartunya.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih/fisik'));
}

function act_stoklebih_selesai(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih'));
    try {
        $tindakan = (string)Util::post('tindakan', '');
        StokLebih::selesai((int)Util::post('id', 0), $tindakan, (string)Util::post('catatan', ''), (string)Util::post('satuan', 'pcs'));
        Util::flash('ok', $tindakan === 'disimpan'
            ? 'Dicatat selesai dan barangnya masuk ke Stok fisik. Atur harga & posting ke Ready Stock di tab Stok fisik.'
            : 'Dicatat selesai. Jumlah terbeli pada barang itu sudah disesuaikan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih'));
}

function act_stoklebih_pakai(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih'));
    try {
        $n = StokLebih::pakaiUntukOrder((int)Util::post('id', 0), (int)Util::post('order_id', 0));
        Util::flash('ok', $n . ' pcs dipindahkan: order tujuan otomatis tercentang dibeli.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih'));
}

/* ======================================================================================
   STOK FISIK (v1.7.12) — barang lebihan yang benar-benar ada di tangan
   ====================================================================================== */

/** Angka isian: "2", "0,5", "1/2", "1 1/2". */
function stoklebih_angka($v): float
{
    $t = trim((string)$v);
    if (preg_match('~^(?:(\d+)\s+)?(\d+)\s*/\s*(\d+)$~', $t, $m) && (int)$m[3] > 0) return (float)($m[1] ?? 0) + (int)$m[2] / (int)$m[3];
    return (float)str_replace(',', '.', $t);
}

function act_stoklebih_fisik(): void
{
    $q = trim((string)Util::get('q', ''));
    $semua = Util::get('semua', '') === '1';
    $r = StokFisik::ringkas($q, $semua);
    $buka = (int)Util::get('riwayat', 0);
    View::render('stoklebih/fisik', [
        'q' => $q, 'semua' => $semua, 'rows' => $r['rows'], 'pendingSaja' => $r['pending_saja'], 'totalQty' => $r['total_item'],
        'riwayat' => $buka ? StokFisik::riwayat($buka, 40) : [], 'riwayatId' => $buka,
        'nMenunggu' => StokLebih::jumlahMenunggu(TripKerja::id()),
    ], 'Stok Fisik');
}

/** Tambah stok manual: barang yang terbeli tetapi tidak tercatat di mana pun. */
function act_stoklebih_fisik_tambah(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih/fisik'));
    try {
        $satuan = (string)Util::post('satuan', '');
        $isi = (int)Util::post('isi_per_pack', 0) ?: null;
        $jumlah = StokFisik::hitung($satuan, (string)Util::post('mode', 'unit'), stoklebih_angka(Util::post('jumlah', 0)), $isi);
        $foto = !empty($_FILES['photo']['name']) ? Uploader::image('photo', 'stok') : '';
        $r = StokFisik::tambah((string)Util::post('item_name', ''), $satuan, $jumlah, 'manual',
            ['isi' => $isi, 'catatan' => trim((string)Util::post('catatan', '')) ?: 'Input manual (terbeli, belum tercatat)']);
        $meta = ['posting' => Util::post('posting') === '1' ? 1 : 0];
        foreach (['harga', 'harga_coret', 'deskripsi'] as $f) if (Util::post($f, '') !== '') $meta[$f] = Util::post($f);
        if ($foto !== '') $meta['photo'] = $foto;
        if ((int)$meta['posting'] === 1 && empty($meta['harga'])) { $meta['posting'] = 0; Util::flash('warn', 'Stok tersimpan, tetapi belum diposting karena harga jual belum diisi.'); }
        try { StokFisik::simpanMeta((int)$r['id'], $meta); }
        catch (Throwable $e) { Util::flash('warn', 'Stok tersimpan, tetapi detail belum lengkap: ' . e($e->getMessage())); }
        Util::flash('ok', StokFisik::teks($jumlah, $satuan) . ' ' . e($r['item_name']) . ' ditambahkan ke stok fisik.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih/fisik'));
}

function act_stoklebih_fisik_ubah(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih/fisik'));
    $id = (int)Util::post('id', 0);
    try {
        $d = ['item_name' => Util::post('item_name', ''), 'harga' => Util::post('harga', ''), 'harga_coret' => Util::post('harga_coret', ''),
              'deskripsi' => Util::post('deskripsi', ''), 'catatan' => Util::post('catatan', ''), 'sale_sampai' => Util::post('sale_sampai', ''),
              'posting' => Util::post('posting') === '1' ? 1 : 0];
        if (Util::post('isi_per_pack', '') !== '') $d['isi_per_pack'] = (int)Util::post('isi_per_pack', 0);
        if (!empty($_FILES['photo']['name'])) $d['photo'] = Uploader::image('photo', 'stok');
        if (Util::post('hapus_foto') === '1') { Db::update('stok_fisik', ['photo' => null], 'id = :id', ['id' => $id]); }
        StokFisik::simpanMeta($id, $d);
        Util::flash('ok', 'Detail stok disimpan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih/fisik'));
}

function act_stoklebih_fisik_keluar(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih/fisik'));
    try {
        StokFisik::keluar((int)Util::post('id', 0), (int)stoklebih_angka(Util::post('jumlah', 0)), (string)Util::post('alasan', ''), (string)Util::post('catatan', ''));
        Util::flash('ok', 'Stok dikurangi.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih/fisik'));
}

function act_stoklebih_fisik_koreksi(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih/fisik'));
    try {
        StokFisik::koreksi((int)Util::post('id', 0), (int)stoklebih_angka(Util::post('saldo', 0)), (string)Util::post('catatan', ''));
        Util::flash('ok', 'Stok dikoreksi.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih/fisik'));
}

function act_stoklebih_fisik_pecah(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih/fisik'));
    try {
        $e = StokFisik::pecah((int)Util::post('id', 0), (int)stoklebih_angka(Util::post('jumlah', 0)), (int)Util::post('isi_per_pack', 0) ?: null);
        Util::flash('ok', 'Pack dipecah. Stok ECER ' . e($e['item_name']) . ' sekarang ' . StokFisik::teks((int)$e['qty'], 'ecer') . '.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih/fisik'));
}

function act_stoklebih_fisik_arsip(): void
{
    if (!Util::isPost()) Util::redirect(url('stoklebih/fisik'));
    try { StokFisik::arsipkan((int)Util::post('id', 0)); Util::flash('ok', 'Barang disembunyikan dari daftar.'); }
    catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::back(url('stoklebih/fisik'));
}

/** "Beli lebih?" di Daftar belanja — balasan JSON supaya Daftar belanja tidak pindah halaman. */
function act_stoklebih_beli_lebih(): void
{
    if (!Util::isPost()) Util::redirect(url('packing/belanja'));
    try {
        $trip = (int)Util::post('trip_id', TripKerja::id());
        $nama = (string)Util::post('item_name', '');
        $pilihan = (string)Util::post('pilihan', '');
        $isi = (int)Util::post('isi_per_pack', 0) ?: null;
        $r = StokFisik::setBeliLebih($trip, $nama, $pilihan, (string)Util::post('satuan', ''), (string)Util::post('mode', 'unit'),
                                     stoklebih_angka(Util::post('jumlah', 0)), $isi);
        $teks = $r['pilihan'] === 'ya' ? 'Beli lebih: ' . StokFisik::teks((int)$r['jumlah_dasar'], (string)$r['satuan']) : 'Tidak beli lebih';
        Util::json(['ok' => true, 'pilihan' => $r['pilihan'], 'satuan' => $r['satuan'], 'dasar' => (int)$r['jumlah_dasar'], 'teks' => $teks]);
    } catch (Throwable $ex) { Util::json(['ok' => false, 'pesan' => $ex->getMessage()]); }
}
