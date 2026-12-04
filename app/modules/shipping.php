<?php
/** Modul Pengiriman & Ekspor J&T Express (diperbarui v33). */

function act_shipping_index(): void
{
    // Pastikan seluruh invoice aktif di trip ini yang memilih J&T sudah punya baris di tabel shipments
    try {
        $tid = (int)TripKerja::id();
        $invs = Db::all("SELECT id FROM invoices WHERE trip_id = ? AND status <> 'batal' AND deleted_at IS NULL AND ship_method LIKE '%jnt%' LIMIT 500", [$tid]);
        foreach ($invs as $iv) {
            if (!ShipmentRepo::forInvoiceMethod((int)$iv['id'], 'jnt')) {
                ShipmentRepo::ensureForInvoice((int)$iv['id'], 'jnt');
            }
        }
    } catch (Throwable $e) {}

    $f = [
        'method'       => Util::get('method', ''),
        'status'       => Util::get('status', ''),
        'q'            => trim((string)Util::get('q', '')),
        'belum_export' => Util::get('belum_export') ? 1 : 0,
    ];
    $rows = ShipmentRepo::list($f, 500);
    $exports = glob(STORAGE_PATH . '/exports/JNT-*.xlsx') ?: [];
    rsort($exports);
    View::render('shipping/index', [
        'rows'    => $rows,
        'f'       => $f,
        'exports' => array_slice($exports, 0, 15),
    ], 'Pengiriman & J&T');
}

/** v29 + v33: simpan Data Pengirim & Standar J&T langsung dari halaman Pengiriman. */
function act_shipping_pengirim(): void
{
    if (!Util::isPost()) Util::redirect(url('shipping', ['method' => 'jnt']));
    try {
        Jnt::simpanPengirim($_POST);
        Util::flash('ok', 'Data pengirim & pengaturan bawaan J&T disimpan (area otomatis disesuaikan ke standar J&T).');
    } catch (Throwable $e) {
        Util::flash('err', $e->getMessage());
    }
    Util::redirect(url('shipping', ['method' => 'jnt']));
}

function act_shipping_edit(): void
{
    $id = (int)Util::get('id');
    $s = Db::first('SELECT * FROM shipments WHERE id = ?', [$id]);
    if (!$s) { Util::flash('err', 'Data pengiriman tidak ditemukan.'); Util::redirect(url('shipping')); }
    $c = CustomerRepo::find((int)$s['customer_id']) ?: [];
    $inv = $s['invoice_id'] ? InvoiceRepo::find((int)$s['invoice_id']) : null;

    if (Util::isPost()) {
        $in = $_POST;
        if (!empty($in[' address']) && empty($in['address'])) $in['address'] = $in[' address'];
        if (!empty($in['address']) && !empty($in['recipient_name']) && ($in['status'] ?? '') === 'draft') {
            $in['status'] = 'siap_kirim';
        }
        ShipmentRepo::update($id, $in);
        Util::flash('ok', 'Data pengiriman disimpan & disesuaikan dengan standar J&T.');
        Util::redirect(url('shipping', ['method' => $s['method']]));
    }
    $jntRow = Jnt::rowFor($s, $c, $inv);
    $kurang = Jnt::validateRow($jntRow);
    $areaJnt = JntArea::resolve(
        (string)($s['province'] ?: ($c['province'] ?? '')),
        (string)($s['city'] ?: ($c['city'] ?? '')),
        (string)($s['district'] ?: ($c['district'] ?? ''))
    );
    View::render('shipping/edit', [
        's'       => $s,
        'c'       => $c,
        'inv'     => $inv,
        'jntRow'  => $jntRow,
        'kurang'  => $kurang,
        'areaJnt' => $areaJnt,
    ], 'Edit Pengiriman');
}

/**
 * v33: Update cepat per baris langsung dari tabel J&T (Berat kg, Kategori Barang, Koli, Nama Barang, atau Area J&T) via AJAX.
 */
function act_shipping_cepat(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode harus POST']);
    $id = (int)Util::post('id', 0);
    $s = Db::first('SELECT * FROM shipments WHERE id = ?', [$id]);
    if (!$s) Util::json(['ok' => false, 'pesan' => 'Data pengiriman tidak ditemukan.']);

    $upd = [];
    if (array_key_exists('weight', $_POST)) {
        $upd['weight'] = max(0.1, (float)str_replace(',', '.', (string)$_POST['weight']));
    }
    if (array_key_exists('packages', $_POST)) {
        $upd['packages'] = max(1, (int)$_POST['packages']);
    }
    if (array_key_exists('goods_category', $_POST)) {
        $katIn = trim((string)$_POST['goods_category']);
        $upd['goods_category'] = $katIn === 'AUTO'
            ? JntArea::normalkanKategori('', (int)$s['invoice_id'])
            : JntArea::normalkanKategori($katIn, (int)$s['invoice_id']);
    }
    if (array_key_exists('goods_name', $_POST)) {
        $upd['goods_name'] = trim((string)$_POST['goods_name']) ?: 'Barang Titipan';
    }
    if (array_key_exists('recipient_name', $_POST)) {
        $recIn = trim((string)$_POST['recipient_name']);
        if ($recIn !== '') {
            $upd['recipient_name'] = $recIn;
            // Simpan juga sebagai real_name customer bila sebelumnya kosong atau masih sama dengan invoice_name
            $cCust = CustomerRepo::find((int)$s['customer_id']);
            if ($cCust && (empty($cCust['real_name']) || strcasecmp(trim((string)$cCust['real_name']), trim((string)$cCust['invoice_name'])) === 0)) {
                Db::update('customers', ['real_name' => $recIn, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$cCust['id']]);
            }
        }
    }
    if (array_key_exists('awb', $_POST)) {
        $awbIn = strtoupper(trim((string)$_POST['awb']));
        if ($awbIn !== '') KirimRepo::cekResiDobel((int)$s['invoice_id'], $awbIn);
        $upd['awb'] = $awbIn;
    }
    if (array_key_exists('province', $_POST) || array_key_exists('city', $_POST) || array_key_exists('district', $_POST)) {
        $p = trim((string)($_POST['province'] ?? $s['province']));
        $k = trim((string)($_POST['city'] ?? $s['city']));
        $d = trim((string)($_POST['district'] ?? $s['district']));
        $area = JntArea::resolve($p, $k, $d);
        $upd['province'] = $area['province'];
        $upd['city']     = $area['city'];
        $upd['district'] = $area['district'];
    }
    if ($upd) {
        ShipmentRepo::update($id, $upd);
    }
    $sBaru = Db::first('SELECT * FROM shipments WHERE id = ?', [$id]);
    $c = CustomerRepo::find((int)$sBaru['customer_id']) ?: [];
    $inv = $sBaru['invoice_id'] ? InvoiceRepo::find((int)$sBaru['invoice_id']) : null;
    $jntRow = Jnt::rowFor($sBaru, $c, $inv);
    $kurang = Jnt::validateRow($jntRow);
    $areaJnt = JntArea::resolve((string)$sBaru['province'], (string)$sBaru['city'], (string)$sBaru['district']);

    Util::json([
        'ok'           => true,
        'id'           => $id,
        'weight'       => (float)$sBaru['weight'],
        'packages'     => (int)$sBaru['packages'],
        'kategori'     => (string)$jntRow['Kategori Barang'],
        'area_teks'    => $areaJnt['district'] . ' · ' . $areaJnt['city'] . ' · ' . $areaJnt['province'],
        'area_valid'   => $areaJnt['valid'],
        'kurang'       => $kurang,
        'kurang_count' => count($kurang),
    ]);
}

/**
 * v33: Aksi massal pada halaman Pengiriman J&T (Set Kategori, Set Berat, Normalisasi Area & Kategori, atau Reset Status Ekspor).
 */
function act_shipping_massal(): void
{
    if (!Util::isPost()) Util::redirect(url('shipping', ['method' => 'jnt']));
    $aksi = trim((string)Util::post('aksi_massal', ''));
    $ids  = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($x) => $x > 0));

    if ($aksi === 'rapikan_semua') {
        $h = Jnt::rapikanSemuaDataJnt();
        Util::flash('ok', "Standar J&T diterapkan: {$h['diperbarui']} dari {$h['total']} data pengiriman & pengirim berhasil disesuaikan (Area, Kategori Barang, dan Cara Pembayaran).");
        Util::redirect(url('shipping', ['method' => 'jnt']));
    }

    if ($aksi === 'reset_semua_export') {
        if ($ids) {
            $inSql = implode(',', $ids);
            Db::run("UPDATE shipments SET exported_at = NULL, export_batch = NULL, updated_at = ? WHERE id IN ($inSql)", [Util::now()]);
            Util::flash('ok', count($ids) . ' pengiriman terpilih berhasil direset status ekspornya dan siap diekspor ulang.');
        } else {
            Db::run("UPDATE shipments SET exported_at = NULL, export_batch = NULL, updated_at = ? WHERE method = 'jnt' AND exported_at IS NOT NULL", [Util::now()]);
            Util::flash('ok', 'Seluruh pengiriman J&T berhasil direset status ekspornya dan siap diekspor ulang.');
        }
        Util::redirect(url('shipping', ['method' => 'jnt']));
    }

    if (!$ids) {
        Util::flash('err', 'Centang minimal satu baris pengiriman terlebih dahulu.');
        Util::redirect(url('shipping', ['method' => 'jnt']));
    }

    if ($aksi === 'set_kategori') {
        $kat = trim((string)Util::post('massal_kategori', 'MAKANAN LAINNYA'));
        foreach ($ids as $sid) {
            $s = Db::first('SELECT id, invoice_id FROM shipments WHERE id = ?', [$sid]);
            if (!$s) continue;
            $katFinal = $kat === 'AUTO'
                ? JntArea::normalkanKategori('', (int)$s['invoice_id'])
                : JntArea::normalkanKategori($kat, (int)$s['invoice_id']);
            Db::update('shipments', ['goods_category' => $katFinal, 'updated_at' => Util::now()], 'id = :id', ['id' => $sid]);
        }
        Util::flash('ok', 'Kategori barang untuk ' . count($ids) . ' paket berhasil diubah.');
    } elseif ($aksi === 'set_berat') {
        $berat = max(0.1, (float)str_replace(',', '.', (string)Util::post('massal_berat', '1')));
        foreach ($ids as $sid) {
            Db::update('shipments', ['weight' => $berat, 'updated_at' => Util::now()], 'id = :id', ['id' => $sid]);
        }
        Util::flash('ok', 'Berat ' . $berat . ' kg diterapkan ke ' . count($ids) . ' paket.');
    }
    Util::redirect(url('shipping', ['method' => 'jnt']));
}

/**
 * v33: Pencarian cepat Area J&T (7.323 Kecamatan, Kota, Provinsi) untuk autocomplete.
 */
function act_shipping_cari_area(): void
{
    $q = mb_strtolower(trim((string)Util::get('q', '')));
    if (mb_strlen($q) < 2) Util::json(['items' => []]);
    $tree = JntArea::load()['tree'] ?? [];
    $out = [];
    foreach ($tree as $prov => $kotas) {
        foreach ($kotas as $kota => $kecs) {
            foreach ($kecs as $kec) {
                $gabung = mb_strtolower($kec . ' ' . $kota . ' ' . $prov);
                if (str_contains($gabung, $q)) {
                    $out[] = [
                        'province' => $prov,
                        'city'     => $kota,
                        'district' => $kec,
                        'label'    => "$kec — $kota, $prov",
                    ];
                    if (count($out) >= 25) break 3;
                }
            }
        }
    }
    Util::json(['items' => $out]);
}

function act_shipping_export(): void
{
    if (!Util::isPost()) Util::redirect(url('shipping'));
    Persetujuan::hanyaOwner('Ekspor data pengiriman J&T');
    if ($k = Jnt::pengirimKurang()) {
        Util::flash('err', 'Lengkapi dulu Data Pengirim di kotak atas halaman ini (' . implode(', ', $k) . ') sebelum membuat file J&T.');
        Util::redirect(url('shipping', ['method' => 'jnt']));
    }
    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    if (!$ids) {
        $rows = Db::all("SELECT id FROM shipments WHERE method = 'jnt' AND exported_at IS NULL AND status <> 'batal'");
        $ids = array_column($rows, 'id');
    }
    if (!$ids) {
        Util::flash('err', 'Tidak ada pengiriman J&T yang dipilih. Centang baris yang ingin diekspor atau klik "Reset Status Sudah Diekspor" bila ingin mengekspor ulang.');
        Util::redirect(url('shipping', ['method' => 'jnt']));
    }
    $res = Jnt::export($ids, true);
    $dlXlsx = e(url('file/download', ['f' => $res['batch'] . '.xlsx']));
    $dlCsv  = e(url('file/download', ['f' => $res['batch'] . '.csv']));
    $msg = "File J&T Express (<b>{$res['batch']}</b>) berhasil dibuat untuk <b>{$res['rows']} paket</b>: "
         . "<a class='btn sm ok' href='{$dlXlsx}' style='margin-left:6px;text-decoration:none'>⬇ Download Excel (.xlsx)</a> "
         . "<a class='btn sm primary' href='{$dlCsv}' style='margin-left:4px;text-decoration:none'>⬇ Download CSV (.csv)</a>";
    if ($res['skipped']) {
        $alasan = array_slice(array_map(fn($x) => '#' . $x['id'] . ' (' . $x['alasan'] . ')', $res['skipped']), 0, 3);
        $msg .= ' Dilewati ' . count($res['skipped']) . ' baris: ' . implode('; ', $alasan) . '.';
    }
    Util::flash($res['rows'] > 0 ? 'ok' : 'err', $msg);
    Util::redirect(url('shipping', ['method' => 'jnt']));
}

function act_shipping_reset_export(): void
{
    if (!Util::isPost()) Util::redirect(url('shipping'));
    $id = (int)Util::post('id');
    Db::update('shipments', ['exported_at' => null, 'export_batch' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
    Audit::log('shipment_reset_export', 'shipment', $id);
    Util::flash('ok', 'Pengiriman bisa diekspor ulang.');
    Util::redirect(url('shipping', ['method' => 'jnt']));
}

function act_shipping_awb(): void
{
    if (!Util::isPost()) Util::redirect(url('shipping'));
    try {
        $up = Uploader::save('file', 'tmp', ['csv','txt'], 4 * 1024 * 1024);
        $st = Jnt::importAwb($up['path']);
        @unlink($up['path']);
        Util::flash('ok', "Resi diimpor: {$st['ok']} berhasil, {$st['gagal']} gagal.");
    } catch (Throwable $e) {
        Util::flash('err', $e->getMessage());
    }
    Util::redirect(url('shipping'));
}

/**
 * v45: Ubah cepat nomor resi J&T atau nama penerima/kotak per koli (dari Packing, Invoice, atau Pengiriman).
 */
function act_shipping_jnt_ubah(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode harus POST'], 405);
    try {
        $id = (int)Util::post('id', 0);
        $s = Db::first('SELECT * FROM shipments WHERE id = ?', [$id]);
        if (!$s) throw new RuntimeException('Baris pengiriman J&T tidak ditemukan.');
        $upd = [];
        if (array_key_exists('awb', $_POST)) {
            $resi = strtoupper(trim((string)$_POST['awb']));
            if ($resi !== '' && $resi !== (string)$s['awb']) {
                $dobel = Db::first("SELECT id FROM shipments WHERE awb = ? AND status <> 'batal' AND id <> ?", [$resi, $id])
                      ?: Db::first("SELECT id FROM shopee_checkouts WHERE resi = ? AND cancelled_at IS NULL", [$resi]);
                if ($dobel) throw new RuntimeException('Nomor resi ' . $resi . ' sudah dipakai di paket lain.');
            }
            $upd['awb'] = $resi;
            if ($resi !== '' && ($s['status'] ?? '') === 'draft') $upd['status'] = 'siap_kirim';
            if ($resi !== '' && (int)$s['invoice_id'] > 0) {
                try {
                    Db::run('UPDATE invoices SET preparing_at = COALESCE(preparing_at, ?), preparing_by = COALESCE(preparing_by, ?), ready_at = COALESCE(ready_at, ?), ready_by = COALESCE(ready_by, ?) WHERE id = ?',
                        [Util::now(), Auth::username(), Util::now(), Auth::username(), (int)$s['invoice_id']]);
                } catch (Throwable $e) {}
            }
        }
        if (array_key_exists('recipient_name', $_POST)) {
            $rec = trim((string)$_POST['recipient_name']);
            if ($rec !== '') $upd['recipient_name'] = $rec;
        }
        if ($upd) ShipmentRepo::update($id, $upd);
        Util::json([
            'ok'       => true,
            'id'       => $id,
            'pesan'    => isset($upd['awb']) ? ($upd['awb'] !== '' ? 'Resi J&T ' . $upd['awb'] . ' tersimpan ✓' : 'Resi J&T dikosongkan') : 'Nama penerima J&T tersimpan ✓',
            'jnt_html' => (int)$s['invoice_id'] > 0 ? ShipmentRepo::htmlDaftarJnt((int)$s['invoice_id']) : '',
        ]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()]);
    }
}

/**
 * v45: Tambah Resi / Koli J&T baru untuk 1 invoice (mendukung split kotak atau split alamat, otomatis mendapat QR Koli sendiri).
 */
function act_shipping_jnt_tambah(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode harus POST'], 405);
    try {
        $invoiceId = (int)Util::post('invoice_id', 0);
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        if (!KirimRepo::punya((string)$inv['ship_method'], 'jnt')) {
            KirimRepo::atur($invoiceId, 'jnt', true);
        }
        // Pastikan koli ke-1 sudah ada sebelum menambah koli ke-2
        ShipmentRepo::ensureForInvoice($invoiceId, 'jnt');
        $jmlSkrg = count(ShipmentRepo::untukInvoiceJnt($invoiceId));
        $c = CustomerRepo::find((int)$inv['customer_id']) ?: [];
        $namaAsli = ShipmentRepo::namaPenerimaTerbaik([], $c);
        $inSplit = [
            'method'         => 'jnt',
            'recipient_name' => trim((string)Util::post('recipient_name', '')) ?: $namaAsli,
            'notes'          => trim((string)Util::post('notes', '')) ?: ('Koli #' . ($jmlSkrg + 1)),
            'awb'            => strtoupper(trim((string)Util::post('awb', ''))),
        ];
        foreach (['wa', 'address', 'province', 'city', 'district', 'postal', 'weight', 'goods_category'] as $fk) {
            $fv = trim((string)Util::post($fk, ''));
            if ($fv !== '') $inSplit[$fk] = $fv;
        }
        $sidBaru = ShipmentRepo::tambahPaketSplit($invoiceId, $inSplit);
        $slots = ShipmentRepo::untukInvoiceJnt($invoiceId);
        $allSlots = KirimRepo::daftarSlot($invoiceId);
        if (Util::post('ajax') === '1') {
            Util::json([
                'ok'        => true,
                'id'        => $sidBaru,
                'slot'      => 's' . $sidBaru,
                'jumlah'    => count($slots),
                'pesan'     => '➕ Koli / Resi J&T ke-' . count($slots) . ' berhasil ditambahkan (otomatis mendapat QR Koli sendiri) ✓',
                'jnt_html'  => ShipmentRepo::htmlDaftarJnt($invoiceId, $slots, true),
                'resi_html' => KirimRepo::htmlKolomResi($invoiceId, $allSlots),
                'slots'     => $allSlots,
            ]);
        }
        Util::flash('ok', 'Koli / Resi J&T ke-' . count($slots) . ' untuk invoice ' . e($inv['number']) . ' berhasil ditambahkan.');
        Util::back(url('shipping', ['method' => 'jnt']));
    } catch (Throwable $e) {
        if (Util::post('ajax') === '1') Util::json(['ok' => false, 'pesan' => $e->getMessage()]);
        Util::flash('err', $e->getMessage());
        Util::back(url('shipping', ['method' => 'jnt']));
    }
}

/**
 * v45: Hapus Koli / Resi J&T tambahan yang belum dikirim.
 */
function act_shipping_jnt_hapus(): void
{
    if (!Util::isPost()) Util::json(['ok' => false, 'pesan' => 'Metode harus POST'], 405);
    try {
        $id = (int)Util::post('id', 0);
        $s = Db::first('SELECT * FROM shipments WHERE id = ?', [$id]);
        if (!$s) throw new RuntimeException('Baris pengiriman tidak ditemukan.');
        $invoiceId = (int)($s['invoice_id'] ?? Util::post('invoice_id', 0));
        ShipmentRepo::hapusPaketSplit($id);
        if (Util::post('ajax') === '1') {
            $allSlots = $invoiceId > 0 ? KirimRepo::daftarSlot($invoiceId) : [];
            Util::json([
                'ok'        => true,
                'id'        => $id,
                'jnt_html'  => $invoiceId > 0 ? ShipmentRepo::htmlDaftarJnt($invoiceId) : '',
                'resi_html' => $invoiceId > 0 ? KirimRepo::htmlKolomResi($invoiceId, $allSlots) : '',
                'slots'     => $allSlots,
            ]);
        }
        Util::flash('ok', 'Koli J&T tambahan dihapus.');
        Util::back(url('shipping', ['method' => 'jnt']));
    } catch (Throwable $e) {
        if (Util::post('ajax') === '1') Util::json(['ok' => false, 'pesan' => $e->getMessage()]);
        Util::flash('err', $e->getMessage());
        Util::back(url('shipping', ['method' => 'jnt']));
    }
}

