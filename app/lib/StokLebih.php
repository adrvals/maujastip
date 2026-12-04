<?php
/**
 * StokLebih - barang yang SUDAH dibelanjakan tetapi ternyata tidak jadi dibutuhkan customer
 * (qty dikurangi, barang dihapus, atau invoice-nya dibatalkan).
 *
 * Satu barang punya paling banyak SATU catatan "menunggu". Jumlahnya selalu dihitung ulang dari
 * kenyataan (pcs terbeli − pcs yang masih dibutuhkan), jadi:
 *   - qty dikurangi lagi → catatan bertambah
 *   - qty dikembalikan   → catatan hilang otomatis (status "pulih")
 * Setelah admin menentukan nasib barangnya (dijual ke customer lain, dipakai untuk request, dll.),
 * catatan jadi "selesai" dan jumlah terbeli pada barang itu diturunkan — kalau customer kemudian
 * menaikkan qty lagi, kekurangannya otomatis muncul di Daftar belanja.
 */
class StokLebih
{
    public const TINDAKAN = [
        'dijual'         => 'Dijual ke customer lain',
        'dipakai_request'=> 'Dipakai untuk request / order lain',
        'dikembalikan'   => 'Dikembalikan ke toko',
        'disimpan'       => 'Disimpan sebagai stok fisik (bisa dijual di Ready Stock)',
        'fisik_tidak_ada'=> 'Fisik memang tidak ada (hilang / tidak diterima) — tidak jadi stok',   // v1.9.2
        'salah_centang'  => 'Salah centang — sebenarnya tidak pernah terbeli (tidak jadi stok)',      // v1.9.2
        'lainnya'        => 'Lainnya (tulis di catatan)',
    ];

    /** Tindakan internal (tidak muncul di pilihan): barang lama yang ditinjau admin dan dinyatakan bukan stok. */
    public const TINDAKAN_LAIN = ['diabaikan' => 'Ditinjau — bukan stok'];

    public static function labelTindakan(string $k): string
    {
        return self::TINDAKAN[$k] ?? self::TINDAKAN_LAIN[$k] ?? $k;
    }

    public const SEBAB = [
        'qty_dikurangi' => 'Jumlah dikurangi',
        'dihapus'       => 'Barang dihapus / invoice dibatalkan',
        'tidak_tersedia' => 'Ditandai tidak tersedia',
        'packing'       => 'Dikurangi / tidak ada saat Packing',   // v1.9.2
        'riwayat'       => 'Data lama (ditinjau manual)',          // v1.9.2
    ];

    public static function sebabDari(array $o): string
    {
        if (!empty($o['deleted_at'])) return 'dihapus';
        if (!empty($o['tidak_ada'])) return 'tidak_tersedia';
        // v1.9.2: keputusan di Packing (kurang / kosong / dikeluarkan) ikut dihitung
        if ((string)$o['status'] === 'kurang' || (string)$o['status'] === 'kosong' || !empty($o['takeout'])) return 'packing';
        return 'qty_dikurangi';
    }

    /**
     * Hitung ulang catatan stok lebih untuk satu / beberapa barang.
     * Aman dipanggil kapan saja setelah qty/hapus/status/takeout/bought berubah.
     * Kembali: total pcs lebih (yang menunggu) di barang-barang tersebut.
     */
    /**
     * v1.9.2: batas awal pencatatan otomatis. Barang yang dihapus / ditandai tidak tersedia SEBELUM waktu ini tidak dicatat otomatis
     * (dulu belum ada pencatatannya) — itu urusan halaman "Tinjau barang lama", supaya tidak muncul puluhan catatan sekaligus
     * tanpa diperiksa admin. Diambil dari pengaturan, atau catatan stok lebih pertama; kalau belum ada keduanya = sekarang.
     */
    public static function mulai(): string
    {
        $v = Settings::get('stok_lebih_mulai', '');
        if ($v !== '') return $v;
        $v = (string)Db::val('SELECT MIN(created_at) FROM stok_lebih', [], '');
        if ($v === '') $v = Util::now();
        try { Settings::set('stok_lebih_mulai', $v); } catch (Throwable $e) { /* pengaturan gagal disimpan: pakai nilai sementara */ }
        return $v;
    }

    /** Barang yang dihapus / ditandai tidak tersedia sebelum pencatatan dimulai (lihat mulai()). */
    private static function sebelumMulai(array $o): bool
    {
        $w = !empty($o['deleted_at']) ? (string)$o['deleted_at'] : (!empty($o['tidak_ada']) ? (string)($o['tidak_ada_at'] ?? '') : '');
        return $w !== '' && $w < self::mulai();
    }

    /** Order yang pencatatan stok lebihnya gagal pada permintaan ini (untuk diuji / ditampilkan). */
    public static array $gagal = [];

    public static function sinkron(array|int $orderIds, string $alasan = ''): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$orderIds))));
        $total = 0;
        foreach ($ids as $id) {
            try {
                $o = Db::first('SELECT * FROM orders WHERE id = ?', [$id]);
                if (!$o || !empty($o['rs'])) continue;   // v1.9.0: barang Ready Stock tidak dibelanjakan, tidak ada "stok lebih"
                $lebih = Belanja::lebih($o);
                $buka = Db::first("SELECT * FROM stok_lebih WHERE order_id = ? AND status = 'menunggu' ORDER BY id DESC", [$id]);
                $t = Util::now();
                if ($lebih > 0 && !$buka && self::sebelumMulai($o)) continue;   // data lama: lewat tinjauan manual, bukan otomatis
                if ($lebih > 0) {
                    $sebab = self::sebabDari($o);
                    if ($buka) {
                        $upd = ['qty_lebih' => $lebih, 'sebab' => $sebab, 'item_name' => (string)$o['item_name'], 'updated_at' => $t];
                        if (trim($alasan) !== '') $upd['alasan'] = trim($alasan);
                        if ((int)$buka['qty_lebih'] !== $lebih || (string)$buka['sebab'] !== $sebab || isset($upd['alasan'])) {
                            Db::update('stok_lebih', $upd, 'id = :id', ['id' => (int)$buka['id']]);
                        }
                    } else {
                        Db::insert('stok_lebih', [
                            'order_id' => $id, 'customer_id' => (int)$o['customer_id'], 'trip_id' => (int)($o['trip_id'] ?? 0),
                            'item_name' => (string)$o['item_name'], 'qty_lebih' => $lebih, 'sebab' => $sebab,
                            'alasan' => trim($alasan), 'status' => 'menunggu', 'created_by' => Auth::username(),
                            'created_at' => $t, 'updated_at' => $t,
                        ]);
                        Audit::log('stok_lebih_baru', 'order', $id, null, null, $lebih . ' pcs ' . $o['item_name'] . ' sudah dibeli tetapi tidak dibutuhkan (' . (self::SEBAB[$sebab] ?? $sebab) . ')');
                    }
                    $total += $lebih;
                } elseif ($buka) {
                    Db::update('stok_lebih', ['status' => 'pulih', 'selesai_at' => $t, 'updated_at' => $t,
                                              'catatan' => 'Otomatis: jumlah barang kembali sesuai / tidak lagi berlebih.'], 'id = :id', ['id' => (int)$buka['id']]);
                }
            } catch (Throwable $e) {
                // Pencatatan stok lebih tidak boleh menggagalkan perubahan barangnya — tetapi kegagalannya TIDAK lagi disembunyikan:
                // masuk log galat + jejak audit, dan menu Cek Konsistensi akan menunjukkan & memperbaikinya.
                self::$gagal[] = $id;
                @error_log('StokLebih::sinkron order ' . $id . ': ' . $e->getMessage());
                try { Audit::log('stok_lebih_gagal', 'order', $id, null, null, mb_substr($e->getMessage(), 0, 300)); } catch (Throwable $e2) { /* abaikan */ }
            }
        }
        return $total;
    }

    /** Sinkron semua barang yang sudah ditandai dibeli di satu invoice (dipakai saat invoice dibatalkan / dihapus / dipulihkan). */
    public static function sinkronInvoice(int $invoiceId): int
    {
        $ids = array_column(Db::all('SELECT id FROM orders WHERE invoice_id = ? AND bought_at IS NOT NULL', [$invoiceId]), 'id');
        // catatan yang masih terbuka juga perlu dicek (mis. invoice dipulihkan → barang aktif lagi)
        $buka = array_column(Db::all("SELECT s.order_id AS id FROM stok_lebih s JOIN orders o ON o.id = s.order_id WHERE o.invoice_id = ? AND s.status = 'menunggu'", [$invoiceId]), 'id');
        return self::sinkron(array_merge($ids, $buka));
    }

    /** v1.9.2: hitung ulang SEMUA barang yang pernah dicentang dibeli + semua catatan yang masih terbuka. Kembali: jumlah barang diproses. */
    public static function sinkronSemua(): int
    {
        $ids = array_column(Db::all('SELECT id FROM orders WHERE bought_at IS NOT NULL AND COALESCE(rs, 0) = 0'), 'id');
        $buka = array_column(Db::all("SELECT order_id AS id FROM stok_lebih WHERE status = 'menunggu'"), 'id');
        $semua = array_values(array_unique(array_map('intval', array_merge($ids, $buka))));
        foreach (array_chunk($semua, 200) as $pot) self::sinkron($pot);
        return count($semua);
    }

    /** v1.9.2: barang dipindah / digabung ke customer lain → catatan stok lebihnya ikut pindah. */
    public static function pindahCustomer(array $orderIds, int $customerBaru): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if (!$ids || $customerBaru <= 0) return;
        foreach (array_chunk($ids, 500) as $pot) {
            Db::run('UPDATE stok_lebih SET customer_id = ?, updated_at = ? WHERE order_id IN (' . implode(',', $pot) . ')', [$customerBaru, Util::now()]);
        }
    }

    /**
     * v1.9.2: barang yang SUDAH dibeli lalu dihapus / ditandai tidak tersedia SEBELUM pencatatan stok lebih ada (atau yang
     * gagal tercatat) — belum punya catatan sama sekali. Admin meninjau satu per satu: masuk ke Stok lebih, atau bukan stok.
     * Barang yang dihapus bersamaan (≥ 10 baris dalam menit yang sama) ditandai "massal": biasanya pembersihan import ulang.
     * @return array<int,array>
     */
    public static function kandidatRiwayat(): array
    {
        $rows = Db::all("SELECT o.id, o.item_name, o.qty, o.bought_qty, o.bought_at, o.bought_by, o.deleted_at, o.tidak_ada, o.tidak_ada_at, o.trip_id, o.customer_id,
                                c.invoice_name, i.number AS invoice_number, i.status AS invoice_status
                         FROM orders o
                         LEFT JOIN customers c ON c.id = o.customer_id
                         LEFT JOIN invoices i ON i.id = o.invoice_id
                         WHERE o.bought_at IS NOT NULL AND COALESCE(o.rs, 0) = 0 AND (o.deleted_at IS NOT NULL OR o.tidak_ada = 1)
                           AND NOT EXISTS (SELECT 1 FROM stok_lebih s WHERE s.order_id = o.id)
                         ORDER BY COALESCE(o.deleted_at, o.tidak_ada_at) DESC, o.id DESC");
        $menit = [];
        foreach ($rows as $r) { $k = substr((string)($r['deleted_at'] ?: ''), 0, 16); $menit[$k] = ($menit[$k] ?? 0) + 1; }
        $out = [];
        foreach ($rows as $r) {
            $r['pcs'] = Belanja::lebih($r);
            if ($r['pcs'] <= 0) continue;
            $k = substr((string)($r['deleted_at'] ?: ''), 0, 16);
            $r['massal'] = $k !== '' && ($menit[$k] ?? 0) >= 10;
            $out[] = $r;
        }
        return $out;
    }

    /**
     * v1.9.2: terapkan hasil tinjauan riwayat.
     * @param array  $orderIds barang yang dipilih
     * @param string $mode     'masuk' = buat catatan "menunggu" (lalu diputuskan seperti biasa) | 'abaikan' = bukan stok (tercatat selesai)
     * @return int jumlah barang diproses
     */
    public static function tinjauRiwayat(array $orderIds, string $mode): int
    {
        if (!in_array($mode, ['masuk', 'abaikan'], true)) throw new InvalidArgumentException('Pilih tindakan tinjauan.');
        $boleh = [];
        foreach (self::kandidatRiwayat() as $r) $boleh[(int)$r['id']] = $r;
        $n = 0; $t = Util::now();
        foreach (array_values(array_unique(array_map('intval', $orderIds))) as $id) {
            $r = $boleh[$id] ?? null;
            if (!$r) continue;
            if ($mode === 'abaikan') {   // sama seperti selesai(): jumlah terbeli diturunkan supaya catatannya tidak bangkit lagi
                $bq = $r['bought_qty'] !== null ? (int)$r['bought_qty'] : (int)$r['qty'];
                Db::update('orders', ['bought_qty' => max(0, $bq - (int)$r['pcs']), 'updated_at' => $t], 'id = :id', ['id' => $id]);
            }
            Db::insert('stok_lebih', [
                'order_id' => $id, 'customer_id' => (int)$r['customer_id'], 'trip_id' => (int)($r['trip_id'] ?? 0),
                'item_name' => (string)$r['item_name'], 'qty_lebih' => (int)$r['pcs'], 'sebab' => 'riwayat',
                'alasan' => 'Tinjauan data lama: dibeli ' . Util::fmtDate((string)$r['bought_at']) . ', lalu ' . (!empty($r['tidak_ada']) && empty($r['deleted_at']) ? 'ditandai tidak tersedia' : 'dihapus ' . Util::fmtDate((string)$r['deleted_at'])),
                'status' => $mode === 'masuk' ? 'menunggu' : 'selesai', 'tindakan' => $mode === 'masuk' ? null : 'diabaikan',
                'catatan' => $mode === 'masuk' ? '' : 'Ditinjau admin: bukan stok.',
                'created_by' => Auth::username(), 'created_at' => $t, 'updated_at' => $t,
                'selesai_by' => $mode === 'masuk' ? null : Auth::username(), 'selesai_at' => $mode === 'masuk' ? null : $t,
            ]);
            $n++;
        }
        if ($n) Audit::log('stok_lebih_tinjau', 'stok_lebih', mb_substr(implode(',', $orderIds), 0, 60), null, null, $n . ' barang lama → ' . ($mode === 'masuk' ? 'masuk Stok lebih' : 'bukan stok'));
        return $n;
    }

    /** Info peringatan: apa yang akan terjadi bila jumlah yang dibutuhkan jadi $qtyBaru (0 = hapus/kosong/takeout). */
    public static function peringatan(array $o, int $qtyBaru): ?array
    {
        if (empty($o['bought_at'])) return null;
        $dibeli = isset($o['bought_qty']) && $o['bought_qty'] !== null ? (int)$o['bought_qty'] : (int)($o['qty'] ?? 0);
        if ($dibeli <= 0 || $qtyBaru >= $dibeli) return null;
        return ['dibeli' => $dibeli, 'lebih' => $dibeli - max(0, $qtyBaru), 'oleh' => (string)($o['bought_by'] ?? ''),
                'tanggal' => (string)$o['bought_at']];
    }

    public static function jumlahMenunggu(int $tripId): int
    {
        return (int)Db::val("SELECT COUNT(*) FROM stok_lebih WHERE status = 'menunggu' AND trip_id = ?", [$tripId], 0);
    }

    public static function pcsMenunggu(int $tripId): int
    {
        return (int)Db::val("SELECT COALESCE(SUM(qty_lebih),0) FROM stok_lebih WHERE status = 'menunggu' AND trip_id = ?", [$tripId], 0);
    }

    /** Tandai selesai: tentukan nasib barangnya. Jumlah terbeli pada barang itu diturunkan sebanyak yang ditangani. */
    public static function selesai(int $id, string $tindakan, string $catatan = '', string $satuan = 'pcs'): void
    {
        if (!isset(self::TINDAKAN[$tindakan])) throw new InvalidArgumentException('Pilih tindakan yang dilakukan.');
        $r = Db::first("SELECT * FROM stok_lebih WHERE id = ?", [$id]);
        if (!$r) throw new RuntimeException('Catatan tidak ditemukan.');
        if ((string)$r['status'] !== 'menunggu') throw new RuntimeException('Catatan ini sudah selesai.');
        if ($tindakan === 'lainnya' && trim($catatan) === '') throw new InvalidArgumentException('Untuk "Lainnya", tulis keterangannya di catatan.');
        $satuan = $tindakan === 'disimpan' ? StokFisik::satuanValid($satuan !== '' ? $satuan : 'pcs') : '';
        Db::transaction(function () use ($r, $id, $tindakan, $catatan, $satuan) {
            $t = Util::now();
            $o = Db::first('SELECT * FROM orders WHERE id = ?', [(int)$r['order_id']]);
            if ($o) {
                $bq = $o['bought_qty'] !== null ? (int)$o['bought_qty'] : (int)$o['qty'];
                $baru = max(0, $bq - (int)$r['qty_lebih']);
                // semua terbeli sudah dilepas → jangan tinggalkan tanda "dibeli" kosong yang menyesatkan
                Db::update('orders', ['bought_qty' => $baru, 'updated_at' => $t], 'id = :id', ['id' => (int)$o['id']]);
            }
            Db::update('stok_lebih', ['status' => 'selesai', 'tindakan' => $tindakan, 'catatan' => trim($catatan),
                                      'selesai_by' => Auth::username(), 'selesai_at' => $t, 'updated_at' => $t], 'id = :id', ['id' => $id]);
            // v1.7.12: "disimpan sebagai stok" → masuk Stok fisik (satuan dipilih admin; bisa diposting ke Ready Stock)
            if ($tindakan === 'disimpan') {
                StokFisik::tambah((string)$r['item_name'], $satuan, (int)$r['qty_lebih'], 'stok_lebih',
                    ['ref_id' => (int)$r['id'], 'trip_id' => (int)$r['trip_id'], 'catatan' => 'Dari Stok lebih (customer tidak jadi butuh)']);
            }
        });
        Audit::log('stok_lebih_selesai', 'order', (int)$r['order_id'], null, null,
            $r['qty_lebih'] . ' pcs ' . $r['item_name'] . ' → ' . self::TINDAKAN[$tindakan] . (trim($catatan) !== '' ? ' (' . trim($catatan) . ')' : ''));
    }

    /** v1.9.3: order lain (trip sama, nama barang sama) yang masih kekurangan pcs dan bisa dipenuhi dari stok lebih ini. */
    public static function kandidatOrder(int $stokId): array
    {
        $r = Db::first('SELECT * FROM stok_lebih WHERE id = ?', [$stokId]);
        return $r ? (self::kandidatBanyak([$r])[$stokId] ?? []) : [];
    }

    /** Versi massal: [stok_lebih.id => baris order kandidat]. Satu query per trip (bukan satu pemindaian tabel per baris). */
    public static function kandidatBanyak(array $stokRows): array
    {
        $perTrip = [];
        foreach ($stokRows as $r) {
            if ((string)$r['status'] !== 'menunggu') continue;
            $perTrip[(int)$r['trip_id']][mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$r['item_name'])))] = true;
        }
        $out = [];
        foreach ($perTrip as $trip => $keys) {
            $byKey = [];
            foreach (array_chunk(array_keys($keys), 300) as $pot) {
                $ph = implode(',', array_fill(0, count($pot), '?'));
                foreach (Db::all("SELECT o.*, c.invoice_name, LOWER(TRIM(o.item_name)) AS k, " . Belanja::pcsBelumSql('o') . " AS pcs_belum FROM orders o
                                  JOIN customers c ON c.id = o.customer_id
                                  WHERE o.deleted_at IS NULL AND o.takeout = 0 AND o.trip_id = ? AND LOWER(TRIM(o.item_name)) IN ($ph)
                                  ORDER BY " . OrderRepo::urutSql('o'), array_merge([$trip], $pot)) as $o) {   // v30: yang diinput duluan didahulukan
                    if ((int)$o['pcs_belum'] > 0) $byKey[(string)$o['k']][] = $o;
                }
            }
            foreach ($stokRows as $r) {
                if ((string)$r['status'] !== 'menunggu' || (int)$r['trip_id'] !== $trip) continue;
                $k = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$r['item_name'])));
                $out[(int)$r['id']] = array_values(array_filter($byKey[$k] ?? [], fn($o) => (int)$o['id'] !== (int)$r['order_id']));
            }
        }
        return $out;
    }

    /** v1.9.3: pakai stok lebih untuk order lain — order tujuan ikut tercentang dibeli, order sumber diturunkan. Kembali: pcs yang dipindah. */
    public static function pakaiUntukOrder(int $stokId, int $orderId): int
    {
        $pindah = 0;
        Db::transaction(function () use ($stokId, $orderId, &$pindah) {
            $r = Db::first('SELECT * FROM stok_lebih WHERE id = ?', [$stokId]);
            if (!$r || (string)$r['status'] !== 'menunggu') throw new RuntimeException('Catatan stok lebih tidak ditemukan atau sudah selesai.');
            $ok = null;
            foreach (self::kandidatOrder($stokId) as $o) if ((int)$o['id'] === $orderId) { $ok = $o; break; }
            if (!$ok) throw new RuntimeException('Order tujuan tidak cocok (harus trip & nama barang sama, dan masih kurang pcs).');
            $n = min((int)$r['qty_lebih'], (int)$ok['pcs_belum']);
            if ($n < 1) throw new RuntimeException('Tidak ada pcs yang bisa dipindah.');
            $t = Util::now();
            $sudah = $ok['bought_at'] ? ($ok['bought_qty'] !== null ? (int)$ok['bought_qty'] : (int)$ok['qty']) : 0;
            $upd = ['bought_qty' => $sudah + $n, 'updated_at' => $t];
            if (!$ok['bought_at']) { $upd['bought_at'] = $t; $upd['bought_by'] = Auth::username(); }
            Db::update('orders', $upd, 'id = :id', ['id' => $orderId]);
            $src = Db::first('SELECT * FROM orders WHERE id = ?', [(int)$r['order_id']]);
            if ($src) {
                $bq = $src['bought_qty'] !== null ? (int)$src['bought_qty'] : (int)$src['qty'];
                Db::update('orders', ['bought_qty' => max(0, $bq - $n), 'updated_at' => $t], 'id = :id', ['id' => (int)$src['id']]);
            }
            if ($n >= (int)$r['qty_lebih']) {
                Db::update('stok_lebih', ['status' => 'selesai', 'tindakan' => 'dipakai_request', 'catatan' => 'Dipakai untuk order #' . $orderId,
                    'selesai_by' => Auth::username(), 'selesai_at' => $t, 'updated_at' => $t], 'id = :id', ['id' => $stokId]);
            } else {
                Db::update('stok_lebih', ['qty_lebih' => (int)$r['qty_lebih'] - $n, 'updated_at' => $t], 'id = :id', ['id' => $stokId]);
            }
            BelanjaLog::catat($ok, 'centang', $sudah, $sudah + $n, 'dari Stok lebih (order #' . (int)$r['order_id'] . ')');
            Audit::log('stok_lebih_dipakai', 'order', $orderId, null, null, $n . ' pcs ' . $r['item_name'] . ' dari stok lebih #' . $stokId);
            $pindah = $n;
        });
        return $pindah;
    }

    /**
     * v1.9.1: satu klik dari tab Stok fisik — semua catatan "menunggu" untuk barang ini langsung disimpan sebagai stok fisik
     * (sama seperti memilih "Disimpan sebagai stok fisik" satu per satu). Kembali: jumlah pcs yang masuk stok.
     */
    public static function simpanSemua(string $itemName, string $satuan = 'pcs'): int
    {
        $kunci = StokFisik::kunci($itemName);
        if ($kunci === '') throw new InvalidArgumentException('Nama barang kosong.');
        $satuan = StokFisik::satuanValid($satuan !== '' ? $satuan : 'pcs');
        $masuk = 0;
        foreach (Db::all("SELECT id, item_name, qty_lebih FROM stok_lebih WHERE status = 'menunggu' ORDER BY id") as $r) {
            if (StokFisik::kunci((string)$r['item_name']) !== $kunci) continue;
            self::selesai((int)$r['id'], 'disimpan', 'Dimasukkan dari tab Stok fisik', $satuan);
            $masuk += (int)$r['qty_lebih'];
        }
        if ($masuk < 1) throw new RuntimeException('Tidak ada sisa yang menunggu untuk barang ini (mungkin sudah diputuskan atau jumlahnya pulih).');
        return $masuk;
    }
}
