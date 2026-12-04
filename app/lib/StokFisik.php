<?php
/**
 * StokFisik - barang lebihan yang benar-benar ada di tangan (v1.7.12).
 *
 * Satu baris per barang + satuan:
 *   PCS  — barang satuan (baju, aksesoris, dll — di luar makanan)
 *   PACK — pack yang belum dibuka (customer membeli satu pack utuh)
 *   ECER — makanan/snack yang dibeli per pack lalu kita pecah sendiri; dihitung per bungkus kecil
 * Saldo (stok_fisik.qty) hanya berubah lewat buku catatan stok_fisik_log, jadi setiap tambah/kurang punya
 * jejak (sumber, siapa, kapan) dan saldo tidak pernah minus.
 *
 * Sumber stok masuk: 'beli_lebih' (tombol di Daftar belanja), 'stok_lebih' (barang yang sudah dibeli lalu
 * tidak jadi dibutuhkan customer, ditandai "disimpan sebagai stok"), 'manual' (terbeli tapi tidak tercatat di mana pun).
 */
class StokFisik
{
    public const SATUAN = ['pcs' => 'PCS', 'pack' => 'PACK', 'ecer' => 'ECER'];
    public const SATUAN_KET = [
        'pcs'  => 'Barang satuan: baju, aksesoris, dll (non-makanan)',
        'pack' => 'Pack utuh yang belum dibuka',
        'ecer' => 'Makanan/snack yang dibeli per pack lalu dipecah (dihitung per bungkus)',
    ];
    /** Pilihan cepat jumlah pack (khusus ECER: sebagian pack yang dipecah / dibeli lebih). */
    public const PECAHAN = ['1/4' => 0.25, '1/2' => 0.5, '3/4' => 0.75, '1' => 1.0, '1 1/2' => 1.5, '2' => 2.0];
    public const KELUAR = ['terjual' => 'Terjual', 'dipakai_request' => 'Dipakai untuk request / order customer', 'rusak' => 'Rusak / kedaluwarsa',
                           'dikembalikan' => 'Dikembalikan ke toko', 'lainnya' => 'Lainnya (tulis catatan)'];
    public const SUMBER = ['beli_lebih' => 'Beli lebih', 'stok_lebih' => 'Dari Stok lebih', 'manual' => 'Input manual', 'keluar' => 'Keluar',
                           'koreksi' => 'Koreksi', 'pecah' => 'Pecah pack', 'rs_keep' => 'Dipesan (Ready Stock)', 'rs_lepas' => 'Pesanan Ready Stock batal'];

    public static function kunci(string $nama): string
    {
        return mb_substr(mb_strtolower(trim(preg_replace('/\s+/u', ' ', $nama))), 0, 150);
    }

    public static function satuanValid(string $s): string
    {
        $s = strtolower(trim($s));
        if (!isset(self::SATUAN[$s])) throw new InvalidArgumentException('Pilih satuan: PCS, PACK, atau ECER.');
        return $s;
    }

    /**
     * Ubah isian pengguna jadi jumlah dasar (bilangan bulat) pada satuan stok.
     *  - PCS / PACK: bilangan bulat apa adanya.
     *  - ECER dengan $mode 'pack': jumlah = banyaknya PACK (boleh pecahan 1/4, 1/2, ...) × isi ecer per pack.
     *  - ECER dengan $mode 'unit': jumlah ecer langsung.
     */
    public static function hitung(string $satuan, string $mode, float $nilai, ?int $isi = null): int
    {
        $satuan = self::satuanValid($satuan);
        if ($nilai <= 0) throw new InvalidArgumentException('Jumlah harus lebih dari nol.');
        if ($satuan === 'ecer' && $mode === 'pack') {
            if (!$isi || $isi < 1) throw new InvalidArgumentException('Isi ecer per pack wajib diisi (mis. 1 pack = 12 bungkus) supaya pecahan pack bisa dihitung.');
            $n = (int)round($nilai * $isi);
            if ($n < 1) throw new InvalidArgumentException('Hasilnya kurang dari 1 bungkus. Perbesar jumlah pack atau isi per pack.');
            return $n;
        }
        if (abs($nilai - round($nilai)) > 0.0001) {
            throw new InvalidArgumentException($satuan === 'ecer'
                ? 'Jumlah ecer harus bilangan bulat. Untuk pecahan pack (1/4, 1/2, …) pilih "dalam pack".'
                : 'Jumlah ' . strtoupper($satuan) . ' harus bilangan bulat.');
        }
        return (int)round($nilai);
    }

    public static function find(int $id): ?array { return Db::first('SELECT * FROM stok_fisik WHERE id = ?', [$id]); }

    /** Baris stok untuk barang + satuan; dibuat bila belum ada. */
    public static function pastikan(string $nama, string $satuan, ?int $isi = null): array
    {
        $satuan = self::satuanValid($satuan);
        $nama = trim(preg_replace('/\s+/u', ' ', $nama));
        if ($nama === '') throw new InvalidArgumentException('Nama barang wajib diisi.');
        $key = self::kunci($nama);
        $r = Db::first('SELECT * FROM stok_fisik WHERE name_norm = ? AND satuan = ? ORDER BY id LIMIT 1', [$key, $satuan]);
        if ($r) {
            $upd = [];
            if ($isi && $isi > 0 && (int)$r['isi_per_pack'] !== $isi) $upd['isi_per_pack'] = $isi;
            if ((int)$r['active'] !== 1) $upd['active'] = 1;
            if ($upd) { Db::update('stok_fisik', $upd + ['updated_at' => Util::now()], 'id = :id', ['id' => (int)$r['id']]); $r = self::find((int)$r['id']); }
            return $r;
        }
        $id = Db::insert('stok_fisik', ['item_name' => mb_substr($nama, 0, 255), 'name_norm' => $key, 'satuan' => $satuan,
            'isi_per_pack' => $isi && $isi > 0 ? $isi : null, 'qty' => 0, 'harga' => 0, 'harga_coret' => 0, 'posting' => 0, 'active' => 1,
            'created_by' => Auth::username(), 'created_at' => Util::now(), 'updated_at' => Util::now()]);
        return self::find($id);
    }

    /** Isi ecer per pack terakhir yang diketahui untuk barang ini (untuk mengisi otomatis formulir). */
    public static function isiDikenal(string $nama): ?int
    {
        $v = (int)Db::val('SELECT isi_per_pack FROM stok_fisik WHERE name_norm = ? AND isi_per_pack > 0 ORDER BY updated_at DESC, id DESC LIMIT 1', [self::kunci($nama)], 0);
        return $v > 0 ? $v : null;
    }

    /**
     * Catat satu perubahan saldo. $delta boleh negatif; saldo tidak boleh jadi minus.
     * @return int id baris catatan
     */
    public static function catat(int $stokId, int $delta, string $sumber, array $opt = []): int
    {
        if ($delta === 0) throw new InvalidArgumentException('Perubahan stok tidak boleh nol.');
        return (int)Db::transaction(function () use ($stokId, $delta, $sumber, $opt) {
            $r = Db::first('SELECT * FROM stok_fisik WHERE id = ?' . Db::kunci(), [$stokId]);
            if (!$r) throw new RuntimeException('Barang stok tidak ditemukan.');
            $baru = (int)$r['qty'] + $delta;
            if ($baru < 0) throw new RuntimeException('Stok ' . $r['item_name'] . ' (' . strtoupper($r['satuan']) . ') hanya ' . (int)$r['qty'] . ' — tidak cukup untuk dikurangi ' . abs($delta) . '.');
            Db::update('stok_fisik', ['qty' => $baru, 'updated_at' => Util::now()], 'id = :id', ['id' => $stokId]);
            $logId = Db::insert('stok_fisik_log', ['stok_id' => $stokId, 'delta' => $delta, 'saldo' => $baru, 'sumber' => $sumber,
                'ref_id' => (int)($opt['ref_id'] ?? 0), 'trip_id' => (int)($opt['trip_id'] ?? 0), 'catatan' => (string)($opt['catatan'] ?? ''),
                'created_by' => Auth::username(), 'created_at' => Util::now()]);
            Audit::log('stok_fisik_' . $sumber, 'stok_fisik', $stokId, ['qty' => (int)$r['qty']], ['qty' => $baru], ($delta > 0 ? '+' : '') . $delta . ' ' . strtoupper($r['satuan']) . ' ' . $r['item_name'] . (($opt['catatan'] ?? '') !== '' ? ' — ' . $opt['catatan'] : ''));
            return $logId;
        });
    }

    /** Tambah stok (barang lebihan masuk). */
    public static function tambah(string $nama, string $satuan, int $jumlah, string $sumber, array $opt = []): array
    {
        if ($jumlah < 1) throw new InvalidArgumentException('Jumlah harus minimal 1.');
        $r = self::pastikan($nama, $satuan, isset($opt['isi']) ? (int)$opt['isi'] : null);
        self::catat((int)$r['id'], $jumlah, $sumber, $opt);
        return self::find((int)$r['id']);
    }

    /** Stok keluar: terjual / dipakai / rusak / dikembalikan / lainnya. */
    public static function keluar(int $stokId, int $jumlah, string $alasan, string $catatan = ''): void
    {
        if ($jumlah < 1) throw new InvalidArgumentException('Jumlah harus minimal 1.');
        if (!isset(self::KELUAR[$alasan])) throw new InvalidArgumentException('Pilih alasan stok keluar.');
        if ($alasan === 'lainnya' && trim($catatan) === '') throw new InvalidArgumentException('Untuk "Lainnya", tulis catatannya.');
        self::catat($stokId, -$jumlah, 'keluar', ['catatan' => self::KELUAR[$alasan] . (trim($catatan) !== '' ? ': ' . trim($catatan) : '')]);
    }

    /** Samakan saldo dengan hasil hitung fisik. */
    public static function koreksi(int $stokId, int $saldoBaru, string $catatan): void
    {
        if ($saldoBaru < 0) throw new InvalidArgumentException('Saldo tidak boleh minus.');
        if (trim($catatan) === '') throw new InvalidArgumentException('Tulis alasan koreksi (mis. hasil hitung fisik).');
        $r = self::find($stokId);
        if (!$r) throw new RuntimeException('Barang stok tidak ditemukan.');
        $d = $saldoBaru - (int)$r['qty'];
        if ($d === 0) return;
        self::catat($stokId, $d, 'koreksi', ['catatan' => trim($catatan)]);
    }

    /** Buka pack: kurangi PACK, tambah ECER (isi ecer per pack wajib diketahui). */
    public static function pecah(int $packId, int $jumlahPack, ?int $isi = null): array
    {
        $p = self::find($packId);
        if (!$p || $p['satuan'] !== 'pack') throw new InvalidArgumentException('Pilih barang berstatus PACK untuk dipecah.');
        if ($jumlahPack < 1) throw new InvalidArgumentException('Jumlah pack minimal 1.');
        $isi = $isi && $isi > 0 ? $isi : (int)$p['isi_per_pack'];
        if ($isi < 1) throw new InvalidArgumentException('Isi ecer per pack wajib diisi.');
        return Db::transaction(function () use ($p, $jumlahPack, $isi) {
            self::catat((int)$p['id'], -$jumlahPack, 'pecah', ['catatan' => 'Dipecah jadi ecer (' . $jumlahPack . ' pack × ' . $isi . ')']);
            $e = self::pastikan((string)$p['item_name'], 'ecer', $isi);
            self::catat((int)$e['id'], $jumlahPack * $isi, 'pecah', ['catatan' => 'Hasil memecah ' . $jumlahPack . ' pack']);
            if ((int)$p['isi_per_pack'] !== $isi) Db::update('stok_fisik', ['isi_per_pack' => $isi], 'id = :id', ['id' => (int)$p['id']]);
            return self::find((int)$e['id']);
        });
    }

    /** Foto / harga / posting / deskripsi / catatan untuk etalase Ready Stock. */
    public static function simpanMeta(int $stokId, array $d): void
    {
        $r = self::find($stokId);
        if (!$r) throw new RuntimeException('Barang stok tidak ditemukan.');
        $row = [];
        if (array_key_exists('item_name', $d)) {
            $n = trim(preg_replace('/\s+/u', ' ', (string)$d['item_name']));
            if ($n === '') throw new InvalidArgumentException('Nama barang tidak boleh kosong.');
            $row['item_name'] = mb_substr($n, 0, 255);
            $bentrok = Db::first('SELECT id FROM stok_fisik WHERE name_norm = ? AND satuan = ? AND id <> ?', [self::kunci($n), $r['satuan'], $stokId]);
            if ($bentrok) throw new RuntimeException('Sudah ada stok ' . strtoupper($r['satuan']) . ' dengan nama itu. Pakai nama lain atau koreksi stok yang ada.');
            $row['name_norm'] = self::kunci($n);
        }
        foreach (['deskripsi', 'catatan'] as $f) if (array_key_exists($f, $d)) $row[$f] = trim((string)$d[$f]);
        if (array_key_exists('photo', $d) && (string)$d['photo'] !== '') $row['photo'] = (string)$d['photo'];
        if (array_key_exists('isi_per_pack', $d)) { $v = (int)$d['isi_per_pack']; $row['isi_per_pack'] = $v > 0 ? $v : null; }
        $harga = array_key_exists('harga', $d) ? Util::idr(Util::parseHarga($d['harga'])) : (float)$r['harga'];
        $coret = array_key_exists('harga_coret', $d) ? Util::idr(Util::parseHarga($d['harga_coret'])) : (float)$r['harga_coret'];
        if ($coret > 0 && $coret <= $harga) throw new InvalidArgumentException('Harga coret harus lebih besar dari harga jual (atau kosongkan bila tidak ada diskon).');
        if (array_key_exists('harga', $d)) $row['harga'] = $harga;
        if (array_key_exists('harga_coret', $d)) $row['harga_coret'] = $coret;
        if (array_key_exists('sale_sampai', $d)) {
            $ss = trim((string)$d['sale_sampai']);
            if ($ss === '') $row['sale_sampai'] = null;
            else {
                $t = strtotime(str_replace('T', ' ', $ss));
                if (!$t) throw new InvalidArgumentException('Tanggal akhir sale belum benar.');
                if ($coret <= 0) throw new InvalidArgumentException('Akhir sale hanya berlaku kalau harga coret diisi.');
                $row['sale_sampai'] = date('Y-m-d H:i:s', $t);
            }
        }
        if (array_key_exists('posting', $d)) {
            $post = !empty($d['posting']) ? 1 : 0;
            if ($post && $harga <= 0) throw new InvalidArgumentException('Isi harga jual dulu sebelum barang diposting ke Ready Stock.');
            $row['posting'] = $post;
        }
        if (!$row) return;
        Db::update('stok_fisik', $row + ['updated_at' => Util::now()], 'id = :id', ['id' => $stokId]);
        Audit::log('stok_fisik_meta', 'stok_fisik', $stokId, $r, self::find($stokId), 'Detail stok fisik diubah');
    }

    public static function arsipkan(int $stokId): void
    {
        $r = self::find($stokId);
        if (!$r) return;
        if ((int)$r['qty'] > 0) throw new RuntimeException('Stok masih ' . (int)$r['qty'] . '. Kurangi sampai 0 (keluar / koreksi) sebelum disembunyikan.');
        Db::update('stok_fisik', ['active' => 0, 'posting' => 0, 'updated_at' => Util::now()], 'id = :id', ['id' => $stokId]);
        Audit::log('stok_fisik_arsip', 'stok_fisik', $stokId, null, null, 'Disembunyikan dari daftar');
    }

    /* ------------------------------------------------------------------ BELI LEBIH (Daftar belanja) */

    public static function beliLebih(int $tripId, string $itemName): ?array
    {
        return Db::first('SELECT * FROM beli_lebih WHERE trip_id = ? AND item_key = ?', [$tripId, self::kunci($itemName)]);
    }

    /**
     * Simpan pilihan "Beli lebih?" untuk satu barang di satu trip.
     *  $pilihan 'ya'    → jumlah lebih dicatat sebagai stok fisik (menggantikan isian sebelumnya untuk barang ini).
     *  $pilihan 'tidak' → tidak ada beli lebih (isian sebelumnya, bila ada, ditarik dari stok).
     * @return array baris beli_lebih terbaru
     */
    public static function setBeliLebih(int $tripId, string $itemName, string $pilihan, string $satuan = '', string $mode = 'unit', float $nilai = 0, ?int $isi = null): array
    {
        $itemName = trim(preg_replace('/\s+/u', ' ', $itemName));
        if ($itemName === '') throw new InvalidArgumentException('Nama barang kosong.');
        if (!in_array($pilihan, ['ya', 'tidak'], true)) throw new InvalidArgumentException('Pilih YA atau TIDAK.');
        $key = self::kunci($itemName);
        return Db::transaction(function () use ($tripId, $itemName, $key, $pilihan, $satuan, $mode, $nilai, $isi) {
            $lama = Db::first('SELECT * FROM beli_lebih WHERE trip_id = ? AND item_key = ?' . Db::kunci(), [$tripId, $key]);
            $dasar = 0; $stok = null;
            if ($pilihan === 'ya') {
                $satuan = self::satuanValid($satuan);
                $mode = ($satuan === 'ecer' && $mode === 'pack') ? 'pack' : 'unit';
                $dasar = self::hitung($satuan, $mode, $nilai, $isi);
                $stok = self::pastikan($itemName, $satuan, $isi);
            }
            // tarik kontribusi lama dari stok, lalu terapkan yang baru (dua catatan terpisah supaya jejaknya jelas)
            $lamaDasar = $lama && $lama['pilihan'] === 'ya' ? (int)$lama['jumlah_dasar'] : 0;
            $lamaStok = $lama ? (int)$lama['stok_id'] : 0;
            if ($lamaDasar > 0 && $lamaStok > 0 && (!$stok || (int)$stok['id'] !== $lamaStok || $lamaDasar !== $dasar)) {
                self::catat($lamaStok, -$lamaDasar, 'beli_lebih', ['trip_id' => $tripId, 'ref_id' => (int)$lama['id'], 'catatan' => 'Isian Beli lebih sebelumnya ditarik (diubah)']);
                $lamaDasar = 0;
            }
            $row = ['trip_id' => $tripId, 'item_key' => $key, 'item_name' => mb_substr($itemName, 0, 255), 'pilihan' => $pilihan,
                    'satuan' => $pilihan === 'ya' ? $satuan : null, 'mode' => $pilihan === 'ya' ? $mode : null,
                    'jumlah_input' => $pilihan === 'ya' ? $nilai : 0, 'jumlah_dasar' => $dasar, 'isi_per_pack' => $isi && $isi > 0 ? $isi : null,
                    'stok_id' => $stok ? (int)$stok['id'] : null, 'updated_at' => Util::now()];
            if ($lama) { Db::update('beli_lebih', $row, 'id = :id', ['id' => (int)$lama['id']]); $id = (int)$lama['id']; }
            else $id = Db::insert('beli_lebih', $row + ['created_by' => Auth::username(), 'created_at' => Util::now()]);
            if ($pilihan === 'ya' && $stok && $lamaDasar !== $dasar) {
                self::catat((int)$stok['id'], $dasar, 'beli_lebih', ['trip_id' => $tripId, 'ref_id' => $id,
                    'catatan' => 'Beli lebih di Daftar belanja' . ($mode === 'pack' ? ' (' . rtrim(rtrim(number_format($nilai, 2, '.', ''), '0'), '.') . ' pack × ' . (int)$isi . ')' : '')]);
            }
            Audit::log('beli_lebih_set', 'beli_lebih', $id, $lama, null, $itemName . ' → ' . strtoupper($pilihan) . ($pilihan === 'ya' ? ' ' . $dasar . ' ' . strtoupper($satuan) : ''));
            return Db::first('SELECT * FROM beli_lebih WHERE id = ?', [$id]);
        });
    }

    /* ------------------------------------------------------------------ RINGKASAN */

    /**
     * Daftar stok untuk admin. Setiap barang menampilkan stok fisik per satuan, serta jumlah "menunggu keputusan"
     * dari Stok lebih (barang sudah dibeli tetapi tidak jadi dibutuhkan; masih tersimpan fisik di tangan kita).
     * @return array{rows: array, pending_saja: array, total_item: int}
     */
    public static function ringkas(string $q = '', bool $semua = false): array
    {
        $w = ['1=1']; $a = [];
        if (!$semua) $w[] = '(s.active = 1 OR s.qty > 0)';
        if ($q !== '') { $w[] = 'LOWER(s.item_name) LIKE ?'; $a[] = '%' . mb_strtolower($q) . '%'; }
        $rows = Db::all('SELECT s.* FROM stok_fisik s WHERE ' . implode(' AND ', $w) . ' ORDER BY s.posting DESC, s.updated_at DESC, s.id DESC LIMIT 500', $a);
        $pend = [];
        foreach (Db::all("SELECT item_name, SUM(qty_lebih) AS n FROM stok_lebih WHERE status = 'menunggu' GROUP BY item_name") as $p) {
            $k = self::kunci((string)$p['item_name']);
            $pend[$k] = ['nama' => (string)$p['item_name'], 'n' => (int)($pend[$k]['n'] ?? 0) + (int)$p['n']];
        }
        $adaStok = [];
        foreach ($rows as &$r) { $adaStok[(string)$r['name_norm']] = true; $r['pending'] = (int)($pend[(string)$r['name_norm']]['n'] ?? 0); }
        unset($r);
        $pendingSaja = [];
        foreach ($pend as $k => $p) if (empty($adaStok[$k]) && ($q === '' || str_contains(mb_strtolower($p['nama']), mb_strtolower($q)))) $pendingSaja[] = $p;
        return ['rows' => $rows, 'pending_saja' => $pendingSaja,
                'total_item' => (int)Db::val('SELECT COALESCE(SUM(qty),0) FROM stok_fisik WHERE active = 1', [], 0)];
    }

    public static function riwayat(int $stokId, int $batas = 30): array
    {
        return Db::all('SELECT * FROM stok_fisik_log WHERE stok_id = ? ORDER BY id DESC LIMIT ' . (int)$batas, [$stokId]);
    }

    /** Teks jumlah yang enak dibaca: "12 ECER", "3 PACK". */
    public static function teks(int $qty, string $satuan): string { return number_format($qty, 0, ',', '.') . ' ' . strtoupper($satuan); }
}
