<?php
/**
 * Kalkulator Cepat Harga Jastip, Meteran Bagasi & Database Perbandingan Toko per Buku Trip (v39)
 *
 * Prinsip Integrasi Data Real (Tanpa Angka Asumsi / Halusinasi):
 *  1. 100% terikat ke Buku Trip yang sedang dibuka (TripKerja::id()).
 *  2. Kurs diambil dari data nyata: patokan trip yang disimpan admin -> Kurs Harian (fx_rates) -> Kurs Rata-Rata Pocket Valas -> Pengeluaran Trip. Jika belum ada sama sekali, bernilai 0 (bukan angka karangan).
 *  3. Total Biaya Operasional Trip diambil langsung dari jumlah pengeluaran nyata kategori operasional di Buku Trip tersebut (atau angka patokan yang disimpan admin). Jika belum ada, bernilai 0 (bukan angka karangan).
 *  4. Target Kiloan Bagasi diambil dari angka yang disimpan admin untuk Buku Trip tersebut (0 bila belum diatur).
 *  5. Meteran Bagasi menghitung akumulasi berat nyata dari order aktif di Buku Trip yang cocok dengan berat barang di database kalkulator.
 */

function kalkulator_pastikan_tabel(): void
{
    static $sudah = false;
    if ($sudah) return;
    $sudah = true;
    try {
        $drv = Db::driver();
        if ($drv === 'sqlite') {
            Db::pdo()->exec("CREATE TABLE IF NOT EXISTS kalkulator_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trip_id INTEGER NOT NULL DEFAULT 0,
                item_name TEXT NOT NULL DEFAULT '',
                detail TEXT NOT NULL DEFAULT '',
                mode_unit TEXT NOT NULL DEFAULT 'pcs',
                isi_pack INTEGER NOT NULL DEFAULT 1,
                valas_price REAL NOT NULL DEFAULT 0,
                ccy TEXT NOT NULL DEFAULT 'JPY',
                kurs REAL NOT NULL DEFAULT 0,
                weight_gr REAL NOT NULL DEFAULT 0,
                beban_berat REAL NOT NULL DEFAULT 0,
                hpp_unit REAL NOT NULL DEFAULT 0,
                fee_unit REAL NOT NULL DEFAULT 0,
                sell_price REAL NOT NULL DEFAULT 0,
                ada_order INTEGER NOT NULL DEFAULT 0,
                created_by TEXT NOT NULL DEFAULT '',
                created_at TEXT,
                updated_at TEXT
            )");
        } else {
            Db::pdo()->exec("CREATE TABLE IF NOT EXISTS `kalkulator_items` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `trip_id` BIGINT NOT NULL DEFAULT 0,
                `item_name` VARCHAR(255) NOT NULL DEFAULT '',
                `detail` VARCHAR(255) NOT NULL DEFAULT '',
                `mode_unit` VARCHAR(20) NOT NULL DEFAULT 'pcs',
                `isi_pack` BIGINT NOT NULL DEFAULT 1,
                `valas_price` DOUBLE NOT NULL DEFAULT 0,
                `ccy` VARCHAR(10) NOT NULL DEFAULT 'JPY',
                `kurs` DOUBLE NOT NULL DEFAULT 0,
                `weight_gr` DOUBLE NOT NULL DEFAULT 0,
                `beban_berat` DECIMAL(18,2) NOT NULL DEFAULT 0,
                `hpp_unit` DECIMAL(18,2) NOT NULL DEFAULT 0,
                `fee_unit` DECIMAL(18,2) NOT NULL DEFAULT 0,
                `sell_price` DECIMAL(18,2) NOT NULL DEFAULT 0,
                `ada_order` TINYINT(1) NOT NULL DEFAULT 0,
                `created_by` VARCHAR(100) NOT NULL DEFAULT '',
                `created_at` DATETIME NULL,
                `updated_at` DATETIME NULL,
                INDEX `idx_kalkulator_items_trip` (`trip_id`, `ada_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    } catch (Throwable $e) {}
}

/** Deteksi mata uang berdasarkan data trip di database. */
function kalkulator_deteksi_ccy(?array $trip): string
{
    if (!$trip) return 'JPY';
    $ccy = strtoupper(trim((string)($trip['currency'] ?? '')));
    $teks = strtoupper(trim(((string)($trip['name'] ?? '')) . ' ' . ((string)($trip['country'] ?? ''))));
    $tebak = '';
    if (str_contains($teks, 'VIET') || str_contains($teks, 'HANOI') || str_contains($teks, 'SAIGON')) $tebak = 'VND';
    elseif (str_contains($teks, 'JEPANG') || str_contains($teks, 'JAPAN') || str_contains($teks, 'TOKYO') || str_contains($teks, 'OSAKA')) $tebak = 'JPY';
    elseif (str_contains($teks, 'KOREA') || str_contains($teks, 'SEOUL')) $tebak = 'KRW';
    elseif (str_contains($teks, 'THAI') || str_contains($teks, 'BANGKOK')) $tebak = 'THB';
    elseif (str_contains($teks, 'MALAY') || str_contains($teks, 'KUALA')) $tebak = 'MYR';
    elseif (str_contains($teks, 'SINGAP')) $tebak = 'SGD';
    elseif (str_contains($teks, 'CHINA') || str_contains($teks, 'SHANGHAI') || str_contains($teks, 'GUANGZHOU') || str_contains($teks, 'BEIJING')) $tebak = 'CNY';
    elseif (str_contains($teks, 'PHILIP') || str_contains($teks, 'MANILA')) $tebak = 'PHP';
    elseif (str_contains($teks, 'HONG KONG') || str_contains($teks, 'HONGKONG')) $tebak = 'HKD';
    elseif (str_contains($teks, 'TAIWAN') || str_contains($teks, 'TAIPEI')) $tebak = 'TWD';
    elseif (str_contains($teks, 'AUSTRA') || str_contains($teks, 'SYDNEY') || str_contains($teks, 'MELBOURNE')) $tebak = 'AUD';
    elseif (str_contains($teks, 'USA') || str_contains($teks, 'AMERIKA')) $tebak = 'USD';
    elseif (str_contains($teks, 'EURO') || str_contains($teks, 'EROPA') || str_contains($teks, 'PARIS')) $tebak = 'EUR';

    if ($ccy === '' || ($ccy === 'JPY' && $tebak !== '' && $tebak !== 'JPY')) {
        return $tebak ?: 'JPY';
    }
    return $ccy;
}

function kalkulator_daftar_barang(int $tripId = -1): array
{
    if ($tripId < 0) $tripId = TripKerja::id();
    try {
        kalkulator_pastikan_tabel();
        return Db::all(
            'SELECT * FROM kalkulator_items WHERE trip_id = ? ORDER BY ada_order DESC, item_name ASC, hpp_unit ASC, id DESC LIMIT 400',
            [$tripId]
        );
    } catch (Throwable $e) {
        return [];
    }
}

function kalkulator_daftar_saran(int $tripId = -1): array
{
    if ($tripId < 0) $tripId = TripKerja::id();
    try {
        kalkulator_pastikan_tabel();
        // 1. Prioritas utama: harga barang dari Kalkulator yang ditandai "Ada yang Order" pada Buku Trip yang sedang berjalan
        $kalk = Db::all(
            'SELECT id, item_name, detail, sell_price, mode_unit, isi_pack FROM kalkulator_items WHERE trip_id = ? AND ada_order = 1 ORDER BY item_name ASC, id DESC LIMIT 300',
            [$tripId]
        );
        $map = [];
        $out = [];
        foreach ($kalk as $r) {
            $k = mb_strtolower(trim((string)$r['item_name']));
            if ($k === '' || isset($map[$k])) continue;
            $map[$k] = true;
            $out[] = $r;
        }
        // 2. Tambahkan juga barang yang sudah terjual di Buku Trip yang sedang berjalan ini (harga terbaru saat trip berjalan)
        if ($tripId > 0) {
            $ord = Db::all(
                'SELECT item_name, unit_price, MAX(id) AS max_id FROM orders WHERE trip_id = ? AND deleted_at IS NULL AND unit_price > 0 GROUP BY LOWER(TRIM(item_name)) ORDER BY max_id DESC LIMIT 250',
                [$tripId]
            );
            foreach ($ord as $o) {
                $k = mb_strtolower(trim((string)$o['item_name']));
                if ($k === '' || isset($map[$k])) continue;
                $map[$k] = true;
                $out[] = [
                    'id' => 0,
                    'item_name' => (string)$o['item_name'],
                    'detail' => 'Harga trip berjalan',
                    'sell_price' => (float)$o['unit_price'],
                    'mode_unit' => 'pcs',
                    'isi_pack' => 1,
                ];
            }
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/** v40: Ringkasan histori harga barang dari trip sebelumnya untuk referensi cepat "Dulu segini" di Kalkulator. */
function kalkulator_histori_referensi(int $excludeTripId = 0): array
{
    $ref = [];
    try {
        kalkulator_pastikan_tabel();
        foreach (Db::all('SELECT k.item_name, k.valas_price, k.ccy, k.weight_gr, k.hpp_unit, k.sell_price, k.detail, t.name AS trip_nama
                          FROM kalkulator_items k LEFT JOIN trips t ON t.id = k.trip_id
                          WHERE k.trip_id <> ? AND k.sell_price > 0 ORDER BY k.id DESC LIMIT 400', [$excludeTripId]) as $r) {
            $k = mb_strtolower(trim((string)$r['item_name']));
            if ($k !== '' && !isset($ref[$k])) {
                $ref[$k] = [
                    'nama' => (string)$r['item_name'],
                    'harga_lalu' => (float)$r['sell_price'],
                    'valas_lalu' => (float)$r['valas_price'],
                    'ccy' => (string)$r['ccy'],
                    'berat_gr' => (float)$r['weight_gr'],
                    'trip' => (string)($r['trip_nama'] ?: 'Trip lalu'),
                ];
            }
        }
        foreach (Db::all('SELECT o.item_name, o.unit_price, t.name AS trip_nama
                          FROM orders o LEFT JOIN trips t ON t.id = o.trip_id
                          WHERE o.trip_id <> ? AND o.deleted_at IS NULL AND o.unit_price > 0
                          ORDER BY o.id DESC LIMIT 600', [$excludeTripId]) as $o) {
            $k = mb_strtolower(trim((string)$o['item_name']));
            if ($k !== '' && !isset($ref[$k])) {
                $ref[$k] = [
                    'nama' => (string)$o['item_name'],
                    'harga_lalu' => (float)$o['unit_price'],
                    'valas_lalu' => 0,
                    'ccy' => '',
                    'berat_gr' => 0,
                    'trip' => (string)($o['trip_nama'] ?: 'Trip lalu'),
                ];
            }
        }
    } catch (Throwable $e) {}
    return $ref;
}

/**
 * Hitung akumulasi berat bagasi nyata (Kg) dari order aktif di Buku Trip ini
 * berdasarkan kecocokan nama barang dengan berat (weight_gr) di database kalkulator_items.
 */
function kalkulator_hitung_bagasi_kg(int $tripId): array
{
    if ($tripId <= 0) return ['terpakai_kg' => 0.0, 'total_pcs' => 0];
    try {
        kalkulator_pastikan_tabel();
        $totalPcs = (int)Db::val('SELECT COALESCE(SUM(CASE WHEN takeout = 1 THEN 0 ELSE COALESCE(billed_qty, qty, 0) END), 0) FROM orders WHERE trip_id = ? AND deleted_at IS NULL AND takeout = 0', [$tripId], 0);
        $items = Db::all('SELECT item_name, weight_gr, ada_order FROM kalkulator_items WHERE trip_id = ? AND weight_gr > 0 ORDER BY ada_order DESC, id DESC', [$tripId]);
        $beratMap = [];
        foreach ($items as $it) {
            $k = mb_strtolower(trim((string)$it['item_name']));
            if ($k !== '' && !isset($beratMap[$k])) {
                $beratMap[$k] = (float)$it['weight_gr'];
            }
        }
        $totalGr = 0.0;
        if ($beratMap) {
            $orders = Db::all('SELECT item_name, SUM(CASE WHEN takeout = 1 THEN 0 ELSE COALESCE(billed_qty, qty, 0) END) AS jml FROM orders WHERE trip_id = ? AND deleted_at IS NULL AND takeout = 0 GROUP BY item_name', [$tripId]);
            foreach ($orders as $o) {
                $k = mb_strtolower(trim((string)$o['item_name']));
                if (isset($beratMap[$k])) {
                    $totalGr += ((int)$o['jml']) * $beratMap[$k];
                }
            }
        }
        return [
            'terpakai_kg' => round($totalGr / 1000, 2),
            'total_pcs'   => $totalPcs,
        ];
    } catch (Throwable $e) {
        return ['terpakai_kg' => 0.0, 'total_pcs' => 0];
    }
}

function kalkulator_data_awal(?int $paksaTripId = null): array
{
    $tk = $paksaTripId !== null ? $paksaTripId : TripKerja::id();
    $trip = null;
    try {
        $trip = $tk > 0 ? TripRepo::find($tk) : null;
    } catch (Throwable $e) {
        $trip = null;
    }
    $ccy = kalkulator_deteksi_ccy($trip);

    // 1. Ambil Kurs Nyata (Settings trip -> fx_rates -> Pocket Valas -> Pengeluaran Trip -> 0 bila belum ada)
    $kursSimpan = (float)Settings::get('kalk_kurs_' . $tk, '0');
    $kursDefault = $kursSimpan;
    $sumberKurs = $kursSimpan > 0 ? 'Patokan Trip' : '';

    if ($kursDefault <= 0) {
        try {
            $r = Db::first('SELECT rate, base FROM fx_rates WHERE currency = ? ORDER BY rate_date DESC, id DESC LIMIT 1', [$ccy]);
            if ($r && (float)$r['rate'] > 0) {
                $kursDefault = round((float)$r['rate'] / max(1, (int)($r['base'] ?? 1)), 4);
                $sumberKurs = 'Kurs Harian';
            }
        } catch (Throwable $e) {}
    }
    if ($kursDefault <= 0) {
        try {
            $pk = PocketRepo::saldoPada($ccy);
            if (!empty($pk['kurs']) && (float)$pk['kurs'] > 0) {
                $kursDefault = round((float)$pk['kurs'], 4);
                $sumberKurs = 'Pocket Valas';
            }
        } catch (Throwable $e) {}
    }
    if ($kursDefault <= 0 && $tk > 0) {
        try {
            $ex = Db::first('SELECT rate, rate_base FROM expenses WHERE trip_id = ? AND currency = ? AND rate > 0 ORDER BY id DESC LIMIT 1', [$tk, $ccy]);
            if ($ex && (float)$ex['rate'] > 0) {
                $kursDefault = round((float)$ex['rate'] / max(1, (int)($ex['rate_base'] ?? 1)), 4);
                $sumberKurs = 'Pengeluaran Trip';
            }
        } catch (Throwable $e) {}
    }

    // 2. Total pengeluaran operasional nyata yang sudah tercatat di Buku Trip ini
    $pengeluaranTrip = 0.0;
    if ($tk > 0) {
        try {
            $pengeluaranTrip = (float)Db::val(
                "SELECT COALESCE(SUM(e.amount_idr),0) FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id WHERE e.trip_id = ? AND COALESCE(k.grup,'operasional') = 'operasional'",
                [$tk],
                0
            );
        } catch (Throwable $e) {
            $pengeluaranTrip = 0.0;
        }
    }

    // Tidak ada angka karangan (seperti 15.000.000): bila belum diatur manual, pakai pengeluaran nyata trip ini (0 bila belum ada)
    $rawCost = Settings::get('kalk_cost_' . $tk, '');
    $costTrip = $rawCost !== '' ? (float)$rawCost : round($pengeluaranTrip);

    $rawKg = Settings::get('kalk_kg_' . $tk, '');
    $targetKg = $rawKg !== '' ? (float)$rawKg : 0.0;

    $bagasi = kalkulator_hitung_bagasi_kg($tk);
    $sudahDiatur = ($kursDefault > 0 && $targetKg > 0);

    return [
        'trip_id'           => $tk,
        'trip_nama'         => (string)($trip['name'] ?? 'Tanpa Trip'),
        'ccy'               => $ccy,
        'kurs'              => $kursDefault,
        'sumber_kurs'       => $sumberKurs,
        'cost_trip'         => $costTrip,
        'target_kg'         => $targetKg,
        'sudah_diatur'      => $sudahDiatur,
        'terpakai_kg'       => $bagasi['terpakai_kg'],
        'total_pcs'         => $bagasi['total_pcs'],
        'pengeluaran_nyata' => $pengeluaranTrip,
        'items'             => kalkulator_daftar_barang($tk),
        'saran'             => kalkulator_daftar_saran($tk),
        'histori_ref'       => kalkulator_histori_referensi($tk),
        'pilihan_trip'      => TripKerja::pilihan(),
    ];
}

function act_kalkulator_index(): void
{
    if (array_key_exists('trip_id', $_GET)) {
        $pilih = (int)Util::get('trip_id', 0);
        if ($pilih === 0 || TripRepo::find($pilih)) {
            TripKerja::pilih($pilih);
        }
    }
    $d = kalkulator_data_awal();
    View::render('kalkulator/index', $d, 'Kalkulator Harga Jastip');
}

/** Ganti Buku Trip langsung dari dalam Kalkulator (Modal maupun Halaman Penuh). */
function act_kalkulator_ganti_trip(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $tk = (int)Util::post('trip_id', 0);
    if ($tk === 0 || TripRepo::find($tk)) {
        TripKerja::pilih($tk);
    }
    $d = kalkulator_data_awal(TripKerja::id());
    Util::json(['ok' => true] + $d);
}

function act_kalkulator_simpan(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $tk = (int)Util::post('trip_id', TripKerja::id());
    $kurs = (float)Util::parseNum((string)Util::post('kurs', '0'));
    $cost = (float)Util::parseHarga(Util::post('cost_trip', '0'));
    $kg   = (float)str_replace(',', '.', preg_replace('/[^0-9.,]/', '', (string)Util::post('target_kg', '0')));
    if ($kurs >= 0) Settings::set('kalk_kurs_' . $tk, (string)$kurs);
    if ($cost >= 0) Settings::set('kalk_cost_' . $tk, (string)round($cost));
    if ($kg >= 0) Settings::set('kalk_kg_' . $tk, (string)$kg);
    Util::json(['ok' => true]);
}

function act_kalkulator_catat_barang(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        kalkulator_pastikan_tabel();
        $tk       = (int)Util::post('trip_id', TripKerja::id());
        $nama     = trim(mb_substr((string)Util::post('item_name', ''), 0, 255));
        $detail   = trim(mb_substr((string)Util::post('detail', ''), 0, 255));
        $mode     = in_array((string)Util::post('mode_unit', 'pcs'), ['pcs', 'pack', 'ecer'], true) ? (string)Util::post('mode_unit', 'pcs') : 'pcs';
        $isiPack  = max(1, (int)Util::post('isi_pack', 1));
        $valas    = (float)Util::parseNum((string)Util::post('valas_price', '0'));
        $ccy      = strtoupper(trim(mb_substr((string)Util::post('ccy', 'JPY'), 0, 10))) ?: 'JPY';
        $kurs     = (float)Util::parseNum((string)Util::post('kurs', '0'));
        $beratGr  = max(0.0, (float)Util::parseNum((string)Util::post('weight_gr', '0')));
        $bebanRp  = round(max(0.0, (float)Util::parseHarga(Util::post('beban_berat', '0'))));
        $hppRp    = round(max(0.0, (float)Util::parseHarga(Util::post('hpp_unit', '0'))));
        $feeRp    = round(max(0.0, (float)Util::parseHarga(Util::post('fee_unit', '0'))));
        $jualRp   = round(max(0.0, (float)Util::parseHarga(Util::post('sell_price', '0'))));
        $adaOrder = (string)Util::post('ada_order', '0') === '1' ? 1 : 0;

        if ($nama === '') throw new InvalidArgumentException('Isi Nama Barang terlebih dahulu (mis. KitKat Matcha).');
        if ($jualRp <= 0) throw new InvalidArgumentException('Harga jual masih Rp 0. Isi harga barang asli atau fee terlebih dahulu.');

        $now = Util::now();
        if ($adaOrder === 1) {
            Db::run(
                'UPDATE kalkulator_items SET ada_order = 0, updated_at = ? WHERE trip_id = ? AND LOWER(TRIM(item_name)) = ?',
                [$now, $tk, mb_strtolower($nama)]
            );
        }

        $id = Db::insert('kalkulator_items', [
            'trip_id'     => $tk,
            'item_name'   => $nama,
            'detail'      => $detail,
            'mode_unit'   => $mode,
            'isi_pack'    => $isiPack,
            'valas_price' => $valas,
            'ccy'         => $ccy,
            'kurs'        => $kurs,
            'weight_gr'   => $beratGr,
            'beban_berat' => $bebanRp,
            'hpp_unit'    => $hppRp,
            'fee_unit'    => $feeRp,
            'sell_price'  => $jualRp,
            'ada_order'   => $adaOrder,
            'created_by'  => Auth::username(),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        $bagasi = kalkulator_hitung_bagasi_kg($tk);
        Util::json([
            'ok'          => true,
            'id'          => $id,
            'pesan'       => 'Tersimpan' . ($adaOrder ? ' & aktif jadi harga saran order 🔥' : ' ke perbandingan toko ✓'),
            'items'       => kalkulator_daftar_barang($tk),
            'saran'       => kalkulator_daftar_saran($tk),
            'terpakai_kg' => $bagasi['terpakai_kg'],
        ]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
}

function act_kalkulator_saklar_order(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        kalkulator_pastikan_tabel();
        $id = (int)Util::post('id', 0);
        $row = Db::first('SELECT * FROM kalkulator_items WHERE id = ?', [$id]);
        if (!$row) throw new RuntimeException('Data barang tidak ditemukan.');
        $tk = (int)$row['trip_id'];
        $baru = (int)$row['ada_order'] === 1 ? 0 : 1;
        $now = Util::now();
        if ($baru === 1) {
            Db::run(
                'UPDATE kalkulator_items SET ada_order = 0, updated_at = ? WHERE trip_id = ? AND LOWER(TRIM(item_name)) = ?',
                [$now, $tk, mb_strtolower(trim((string)$row['item_name']))]
            );
        }
        Db::update('kalkulator_items', ['ada_order' => $baru, 'updated_at' => $now], 'id = :id', ['id' => $id]);
        $bagasi = kalkulator_hitung_bagasi_kg($tk);
        Util::json([
            'ok'          => true,
            'ada_order'   => $baru,
            'items'       => kalkulator_daftar_barang($tk),
            'saran'       => kalkulator_daftar_saran($tk),
            'terpakai_kg' => $bagasi['terpakai_kg'],
        ]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
}

function act_kalkulator_hapus_barang(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        kalkulator_pastikan_tabel();
        $id = (int)Util::post('id', 0);
        $row = Db::first('SELECT * FROM kalkulator_items WHERE id = ?', [$id]);
        $tk = $row ? (int)$row['trip_id'] : TripKerja::id();
        if ($row) {
            Db::delete('kalkulator_items', 'id = :id', ['id' => $id]);
        }
        $bagasi = kalkulator_hitung_bagasi_kg($tk);
        Util::json([
            'ok'          => true,
            'items'       => kalkulator_daftar_barang($tk),
            'saran'       => kalkulator_daftar_saran($tk),
            'terpakai_kg' => $bagasi['terpakai_kg'],
        ]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
}

/**
 * v40: Menu "📚 Database Harga Barang" (Clean 1 Baris per Barang — Tanpa Nama Pembeli)
 * Menggabungkan catatan Kalkulator + seluruh barang yang pernah terjual di MJI,
 * dengan filter Negara (Jepang, Vietnam, dll.) dan Buku Trip.
 */
function kalkulator_label_negara(string $ccy, string $tripName = '', string $country = ''): array
{
    $c = strtoupper(trim($ccy));
    $gab = strtoupper(trim($country . ' ' . $tripName));
    if ($c === 'JPY' || str_contains($gab, 'JEPANG') || str_contains($gab, 'JAPAN')) return ['kode' => 'JEPANG', 'label' => '🇯🇵 Jepang (JPY)', 'ccy' => 'JPY'];
    if ($c === 'VND' || str_contains($gab, 'VIET')) return ['kode' => 'VIETNAM', 'label' => '🇻🇳 Vietnam (VND)', 'ccy' => 'VND'];
    if ($c === 'KRW' || str_contains($gab, 'KOREA')) return ['kode' => 'KOREA', 'label' => '🇰🇷 Korea (KRW)', 'ccy' => 'KRW'];
    if ($c === 'THB' || str_contains($gab, 'THAI') || str_contains($gab, 'BANGKOK')) return ['kode' => 'THAILAND', 'label' => '🇹🇭 Thailand (THB)', 'ccy' => 'THB'];
    if ($c === 'MYR' || str_contains($gab, 'MALAY')) return ['kode' => 'MALAYSIA', 'label' => '🇲🇾 Malaysia (MYR)', 'ccy' => 'MYR'];
    if ($c === 'SGD' || str_contains($gab, 'SINGAP')) return ['kode' => 'SINGAPURA', 'label' => '🇸🇬 Singapura (SGD)', 'ccy' => 'SGD'];
    if ($c === 'CNY' || str_contains($gab, 'CHINA')) return ['kode' => 'CHINA', 'label' => '🇨🇳 China (CNY)', 'ccy' => 'CNY'];
    if ($c === 'PHP' || str_contains($gab, 'PHILIP')) return ['kode' => 'FILIPINA', 'label' => '🇵🇭 Filipina (PHP)', 'ccy' => 'PHP'];
    if ($c === 'HKD' || str_contains($gab, 'HONG')) return ['kode' => 'HONGKONG', 'label' => '🇭🇰 Hong Kong (HKD)', 'ccy' => 'HKD'];
    if ($c === 'TWD' || str_contains($gab, 'TAIWAN')) return ['kode' => 'TAIWAN', 'label' => '🇹🇼 Taiwan (TWD)', 'ccy' => 'TWD'];
    if ($c === 'AUD' || str_contains($gab, 'AUSTRA')) return ['kode' => 'AUSTRALIA', 'label' => '🇦🇺 Australia (AUD)', 'ccy' => 'AUD'];
    if ($c === 'USD' || str_contains($gab, 'USA')) return ['kode' => 'USA', 'label' => '🇺🇸 Amerika (USD)', 'ccy' => 'USD'];
    if ($c === 'EUR' || str_contains($gab, 'EROPA')) return ['kode' => 'EROPA', 'label' => '🇪🇺 Eropa (EUR)', 'ccy' => 'EUR'];
    return ['kode' => $c ?: 'LAINNYA', 'label' => '🌏 ' . ($country ?: ($c ?: 'Lainnya')), 'ccy' => $c ?: 'IDR'];
}

function act_kalkulator_database(): void
{
    kalkulator_pastikan_tabel();
    $fNegara = strtoupper(trim((string)Util::get('negara', '')));
    $fTrip   = (int)Util::get('trip', -1); // -1 = semua trip
    $q       = trim((string)Util::get('q', ''));
    $fSumber = trim((string)Util::get('sumber_db', '')); // '' | 'kalk' | 'terjual'

    $tripsAll = Db::all('SELECT * FROM trips ORDER BY (closed_at IS NULL) DESC, id DESC');
    $tripMap  = [];
    $negaraMap = [];
    foreach ($tripsAll as $tr) {
        $tid = (int)$tr['id'];
        $ccy = kalkulator_deteksi_ccy($tr);
        $neg = kalkulator_label_negara($ccy, (string)$tr['name'], (string)($tr['country'] ?? ''));
        $tr['_ccy'] = $ccy;
        $tr['_neg_kode'] = $neg['kode'];
        $tr['_neg_label'] = $neg['label'];
        $tripMap[$tid] = $tr;
        $negaraMap[$neg['kode']] = $neg['label'];
    }

    // Kumpulkan data barang gabungan (1 baris bersih per Nama Barang + Negara)
    $gabung = [];

    // 1. Data dari Riwayat Barang Pernah Terjual (orders)
    $wOrd = ['o.deleted_at IS NULL', 'o.unit_price > 0', "TRIM(o.item_name) <> ''"];
    $aOrd = [];
    if ($fTrip >= 0) { $wOrd[] = 'o.trip_id = ?'; $aOrd[] = $fTrip; }
    if ($q !== '') { $wOrd[] = 'LOWER(o.item_name) LIKE ?'; $aOrd[] = '%' . mb_strtolower($q) . '%'; }

    $sqlOrd = 'SELECT LOWER(TRIM(o.item_name)) AS item_key,
                      MAX(o.item_name) AS item_name,
                      o.trip_id,
                      MIN(o.unit_price) AS min_price,
                      MAX(o.unit_price) AS max_price,
                      SUM(CASE WHEN o.takeout = 1 THEN 0 ELSE COALESCE(o.billed_qty, o.qty, 0) END) AS total_pcs,
                      COUNT(*) AS jml_order,
                      MAX(o.order_date) AS last_date,
                      MAX(o.id) AS last_id
               FROM orders o
               WHERE ' . implode(' AND ', $wOrd) . '
               GROUP BY LOWER(TRIM(o.item_name)), o.trip_id
               ORDER BY last_id DESC LIMIT 1500';
    $ordRows = Db::all($sqlOrd, $aOrd);

    // Ambil harga jual paling baru per (item_key, trip_id)
    foreach ($ordRows as $or) {
        $tid = (int)$or['trip_id'];
        $tr = $tripMap[$tid] ?? null;
        $ccy = $tr['_ccy'] ?? 'JPY';
        $negKode = $tr['_neg_kode'] ?? 'LAINNYA';
        $negLabel = $tr['_neg_label'] ?? '🌏 Lainnya';
        if ($fNegara !== '' && $negKode !== $fNegara) continue;

        $kunci = $negKode . '|' . $or['item_key'];
        if (!isset($gabung[$kunci])) {
            $gabung[$kunci] = [
                'item_name'    => (string)$or['item_name'],
                'negara_kode'  => $negKode,
                'negara_label' => $negLabel,
                'ccy'          => $ccy,
                'trip_id'      => $tid,
                'trip_nama'    => (string)($tr['name'] ?? 'Tanpa Trip'),
                'harga_terbaru'=> (float)$or['max_price'],
                'harga_min'    => (float)$or['min_price'],
                'harga_max'    => (float)$or['max_price'],
                'harga_lalu'   => 0.0,
                'total_pcs'    => (int)$or['total_pcs'],
                'jml_order'    => (int)$or['jml_order'],
                'last_date'    => (string)$or['last_date'],
                'valas_price'  => 0.0,
                'kurs'         => 0.0,
                'weight_gr'    => 0.0,
                'hpp_unit'     => 0.0,
                'fee_unit'     => 0.0,
                'mode_unit'    => 'pcs',
                'isi_pack'     => 1,
                'detail_toko'  => '',
                'ada_kalk'     => false,
                'ada_terjual'  => true,
            ];
        } else {
            // Karena diurutkan dari last_id DESC, baris berikutnya adalah dari trip yang lebih lama (referensi "dulu segini")
            if ($gabung[$kunci]['harga_lalu'] <= 0 && (float)$or['max_price'] > 0) {
                $gabung[$kunci]['harga_lalu'] = (float)$or['max_price'];
            }
            $gabung[$kunci]['harga_min'] = min($gabung[$kunci]['harga_min'], (float)$or['min_price']);
            $gabung[$kunci]['harga_max'] = max($gabung[$kunci]['harga_max'], (float)$or['max_price']);
            $gabung[$kunci]['total_pcs'] += (int)$or['total_pcs'];
            $gabung[$kunci]['jml_order'] += (int)$or['jml_order'];
        }
    }

    // 2. Data dari Catatan Kalkulator (kalkulator_items)
    $wKalk = ["TRIM(k.item_name) <> ''"];
    $aKalk = [];
    if ($fTrip >= 0) { $wKalk[] = 'k.trip_id = ?'; $aKalk[] = $fTrip; }
    if ($q !== '') { $wKalk[] = '(LOWER(k.item_name) LIKE ? OR LOWER(k.detail) LIKE ?)'; $aKalk[] = '%' . mb_strtolower($q) . '%'; $aKalk[] = '%' . mb_strtolower($q) . '%'; }

    $kalkRows = Db::all('SELECT k.* FROM kalkulator_items k WHERE ' . implode(' AND ', $wKalk) . ' ORDER BY k.ada_order DESC, k.id DESC LIMIT 1000', $aKalk);
    foreach ($kalkRows as $kr) {
        $tid = (int)$kr['trip_id'];
        $tr = $tripMap[$tid] ?? null;
        $ccy = (string)($kr['ccy'] ?: ($tr['_ccy'] ?? 'JPY'));
        $neg = kalkulator_label_negara($ccy, (string)($tr['name'] ?? ''), (string)($tr['country'] ?? ''));
        $negKode = $neg['kode'];
        $negLabel = $neg['label'];
        if ($fNegara !== '' && $negKode !== $fNegara) continue;

        $itemKey = mb_strtolower(trim((string)$kr['item_name']));
        $kunci = $negKode . '|' . $itemKey;
        if (!isset($gabung[$kunci])) {
            $gabung[$kunci] = [
                'item_name'    => (string)$kr['item_name'],
                'negara_kode'  => $negKode,
                'negara_label' => $negLabel,
                'ccy'          => $ccy,
                'trip_id'      => $tid,
                'trip_nama'    => (string)($tr['name'] ?? 'Tanpa Trip'),
                'harga_terbaru'=> (float)$kr['sell_price'],
                'harga_min'    => (float)$kr['sell_price'],
                'harga_max'    => (float)$kr['sell_price'],
                'harga_lalu'   => 0.0,
                'total_pcs'    => 0,
                'jml_order'    => 0,
                'last_date'    => substr((string)$kr['created_at'], 0, 10),
                'valas_price'  => (float)$kr['valas_price'],
                'kurs'         => (float)$kr['kurs'],
                'weight_gr'    => (float)$kr['weight_gr'],
                'hpp_unit'     => (float)$kr['hpp_unit'],
                'fee_unit'     => (float)$kr['fee_unit'],
                'mode_unit'    => (string)$kr['mode_unit'],
                'isi_pack'     => (int)$kr['isi_pack'],
                'detail_toko'  => (string)$kr['detail'],
                'ada_kalk'     => true,
                'ada_terjual'  => false,
            ];
        } else {
            if (!$gabung[$kunci]['ada_kalk']) {
                $gabung[$kunci]['valas_price'] = (float)$kr['valas_price'];
                $gabung[$kunci]['kurs']        = (float)$kr['kurs'];
                $gabung[$kunci]['weight_gr']   = (float)$kr['weight_gr'];
                $gabung[$kunci]['hpp_unit']    = (float)$kr['hpp_unit'];
                $gabung[$kunci]['fee_unit']    = (float)$kr['fee_unit'];
                $gabung[$kunci]['mode_unit']   = (string)$kr['mode_unit'];
                $gabung[$kunci]['isi_pack']    = (int)$kr['isi_pack'];
                $gabung[$kunci]['detail_toko'] = (string)$kr['detail'];
                $gabung[$kunci]['ada_kalk']    = true;
            } elseif ($kr['detail'] !== '' && !str_contains($gabung[$kunci]['detail_toko'], (string)$kr['detail'])) {
                $gabung[$kunci]['detail_toko'] .= ($gabung[$kunci]['detail_toko'] !== '' ? ' / ' : '') . $kr['detail'];
            }
        }
    }

    if ($fSumber === 'kalk') {
        $gabung = array_filter($gabung, fn($x) => $x['ada_kalk']);
    } elseif ($fSumber === 'terjual') {
        $gabung = array_filter($gabung, fn($x) => $x['ada_terjual']);
    }

    $itemsDb = array_values($gabung);
    View::render('kalkulator/database', [
        'itemsDb'   => $itemsDb,
        'negaraMap' => $negaraMap,
        'tripsAll'  => $tripsAll,
        'fNegara'   => $fNegara,
        'fTrip'     => $fTrip,
        'fSumber'   => $fSumber,
        'q'         => $q,
    ], 'Database Harga Barang');
}
