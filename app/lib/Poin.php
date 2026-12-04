<?php
/**
 * Poin (v1.9.0) — poin belanja customer.
 *
 * Aturan (diputuskan pemilik):
 *  - Dapat 10 poin tiap Rp 10.000 belanja, prorata → Rp 1.000 = 1 poin (angka Rp per poin bisa diubah di Pengaturan Poin).
 *  - Dasar hitung = NILAI BARANG setelah diskon & voucher, TANPA ongkir / biaya tambahan / tagihan sebelumnya.
 *  - Poin baru cair setelah invoice DITUTUP dan LUNAS (uang sudah diterima). Bila pembayaran dibatalkan / invoice dibatalkan /
 *    nilai barang turun (revisi, barang kosong), poin ikut ditarik; bila naik lagi, ditambah selisihnya. Jadi hasilnya selalu
 *    sama persis dengan keadaan invoice sekarang (idempoten — aman dipanggil berulang).
 *  - Setiap pemberian poin = satu "lot" dengan tanggal hangus sendiri (bawaan 1 tahun). Poin dipakai urut yang paling cepat hangus (FIFO).
 *  - Nilai rupiah poin TIDAK dipatok: hadiah ditentukan pemilik di Katalog Hadiah, masing-masing dengan harga poinnya sendiri.
 *  - Saldo boleh sedikit minus bila poin yang sudah dipakai ternyata harus ditarik (tercatat sebagai "utang" dan otomatis
 *    terpotong dari poin yang didapat berikutnya).
 *
 * Buku besar: saldo = jumlah seluruh poin_log.delta = jumlah poin_lot.sisa (yang belum hangus). Setiap perubahan saldo punya satu baris log.
 */
class Poin
{
    public const JENIS = ['dapat' => 'Dapat poin', 'pakai' => 'Tukar poin', 'tarik' => 'Poin ditarik', 'bebas' => 'Poin hangus tidak ditagih', 'hangus' => 'Poin hangus', 'kembali' => 'Poin dikembalikan', 'manual' => 'Penyesuaian admin'];

    public static function aktif(): bool { return Settings::bool('poin_aktif', true); }
    public static function rpPerPoin(): int { return max(1, Settings::int('poin_rp_per_poin', 1000)); }
    public static function masaHari(): int { return max(1, Settings::int('poin_masa_hari', 365)); }
    public static function pengingatHari(): int { return max(1, Settings::int('poin_pengingat_hari', 30)); }

    public static function simpanAturan(array $in): void
    {
        $rp = (int)Util::parseNum($in['poin_rp_per_poin'] ?? 0);
        if ($rp < 100 || $rp > 1000000) throw new InvalidArgumentException('Rp per 1 poin harus antara Rp 100 dan Rp 1.000.000.');
        $masa = (int)Util::parseNum($in['poin_masa_hari'] ?? 0);
        if ($masa < 30 || $masa > 3650) throw new InvalidArgumentException('Masa berlaku poin harus antara 30 dan 3650 hari.');
        $ing = (int)Util::parseNum($in['poin_pengingat_hari'] ?? 0);
        if ($ing < 1 || $ing > 365) throw new InvalidArgumentException('Pengingat hangus harus antara 1 dan 365 hari.');
        $bd = (int)Util::parseNum($in['poin_bonus_daftar'] ?? 0);
        $bu = (int)Util::parseNum($in['poin_bonus_ulasan'] ?? 0);
        if ($bd < 0 || $bd > 100000 || $bu < 0 || $bu > 100000) throw new InvalidArgumentException('Poin bonus harus antara 0 dan 100.000.');
        $lama = ['aktif' => self::aktif(), 'rp' => self::rpPerPoin(), 'masa' => self::masaHari()];
        Settings::setMany(['poin_aktif' => !empty($in['poin_aktif']) ? '1' : '0', 'poin_rp_per_poin' => (string)$rp, 'poin_masa_hari' => (string)$masa,
            'poin_pengingat_hari' => (string)$ing, 'poin_bonus_daftar' => (string)$bd, 'poin_bonus_ulasan' => (string)$bu]);
        Audit::log('poin_aturan', 'settings', 0, $lama, ['aktif' => !empty($in['poin_aktif']), 'rp' => $rp, 'masa' => $masa], 'Aturan poin diubah');
    }

    /** Berapa poin dari sejumlah rupiah (dibulatkan ke bawah, prorata). */
    public static function hitungDari(float $rp, ?int $rate = null): int
    {
        $rate = $rate && $rate > 0 ? $rate : self::rpPerPoin();
        return $rp <= 0 ? 0 : (int)floor(($rp + 0.0001) / $rate);
    }

    /** Nilai barang yang jadi dasar poin: barang setelah diskon admin & voucher, tanpa ongkir/biaya tambahan. */
    public static function dasar(array $inv): float
    {
        $item = (float)($inv['item_total'] ?? 0);
        $pot = (float)($inv['discount'] ?? 0) + (float)($inv['voucher_discount'] ?? 0);
        return max(0.0, min($item, $item - $pot));
    }

    // ------------------------------------------------------------------ saldo

    /** Saldo poin yang berlaku sekarang (poin yang lewat tanggal hangus tidak dihitung, walau barisnya belum dirapikan). */
    public static function saldo(int $cid): int
    {
        return (int)Db::val('SELECT COALESCE(SUM(sisa),0) FROM poin_lot WHERE customer_id = ? AND (sisa < 0 OR expires_at IS NULL OR expires_at >= ?)', [$cid, Util::today()], 0);
    }

    /** Poin dari invoice yang SEKARANG masih ada tagihan: tetap dihitung & terlihat, tetapi belum bisa ditukar (v1.9.3). */
    private const SQL_TERKUNCI = "(l.ref_type = 'invoice' AND EXISTS (SELECT 1 FROM invoices i WHERE i.id = l.ref_id AND i.deleted_at IS NULL AND i.status <> 'batal' AND i.balance > 0.5))";

    /** Jumlah poin aktif yang terkunci karena invoice asalnya masih ada tagihan. */
    public static function terkunci(int $cid): int
    {
        return (int)Db::val('SELECT COALESCE(SUM(l.sisa),0) FROM poin_lot l WHERE l.customer_id = ? AND l.sisa > 0 AND (l.expires_at IS NULL OR l.expires_at >= ?) AND ' . self::SQL_TERKUNCI, [$cid, Util::today()], 0);
    }

    /** Saldo yang boleh ditukar sekarang = saldo − poin terkunci (tidak pernah di bawah saldo minus bila ada utang poin). */
    public static function saldoBisaDitukar(int $cid): int
    {
        return self::saldo($cid) - self::terkunci($cid);
    }

    /** Total poin yang pernah didapat (tanpa penyesuaian negatif). */
    public static function totalDapat(int $cid): int
    {
        return (int)Db::val('SELECT COALESCE(SUM(poin),0) FROM poin_lot WHERE customer_id = ? AND poin > 0', [$cid], 0);
    }

    /** Poin yang akan hangus dalam N hari ke depan: [jumlah, tanggal paling cepat] */
    public static function akanHangus(int $cid, ?int $hari = null): array
    {
        $hari = $hari ?? self::pengingatHari();
        $batas = date('Y-m-d', strtotime(Util::today() . ' +' . $hari . ' days'));
        $r = Db::first('SELECT COALESCE(SUM(sisa),0) AS n, MIN(expires_at) AS tgl FROM poin_lot WHERE customer_id = ? AND sisa > 0 AND expires_at >= ? AND expires_at <= ?', [$cid, Util::today(), $batas]);
        return ['n' => (int)($r['n'] ?? 0), 'tgl' => (string)($r['tgl'] ?? '')];
    }

    private static function kunciCustomer(int $cid): void
    {
        Db::val('SELECT id FROM customers WHERE id = ?' . Db::kunci(), [$cid], 0);
    }

    private static function log(int $cid, int $delta, string $jenis, int $lotId, string $refType, int $refId, string $catatan, ?string $oleh = null): void
    {
        Db::insert('poin_log', ['customer_id' => $cid, 'delta' => $delta, 'ref_delta' => $delta, 'jenis' => $jenis, 'lot_id' => $lotId, 'ref_type' => $refType, 'ref_id' => $refId,
            'catatan' => mb_substr($catatan, 0, 255), 'oleh' => $oleh ?? (Auth::username() ?: 'sistem'), 'created_at' => Util::now()]);
    }

    // ------------------------------------------------------------------ memberi / memakai / menarik

    /** Beri poin (satu lot baru). Otomatis menutup "utang" poin yang ada lebih dulu. @return int id lot */
    public static function beri(int $cid, int $n, string $sumber, string $refType = '', int $refId = 0, string $catatan = '', ?string $kedaluwarsa = null, string $jenisLog = 'dapat', ?int $rate = null): int
    {
        if ($n < 1) throw new InvalidArgumentException('Jumlah poin harus minimal 1.');
        $rate = $rate && $rate > 0 ? $rate : self::rpPerPoin();
        $cust = CustomerRepo::resolve($cid);
        if (!$cust) throw new RuntimeException('Customer tidak ditemukan.');
        $cid = (int)$cust['id'];
        $exp = $kedaluwarsa ?: date('Y-m-d', strtotime(Util::today() . ' +' . self::masaHari() . ' days'));
        return (int)Db::transaction(function () use ($cid, $n, $sumber, $refType, $refId, $catatan, $exp, $jenisLog, $rate) {
            self::kunciCustomer($cid);
            $lot = Db::insert('poin_lot', ['customer_id' => $cid, 'poin' => $n, 'sisa' => $n, 'terpakai' => 0, 'hangus' => 0, 'ditarik' => 0,
                'sumber' => $sumber, 'ref_type' => $refType, 'ref_id' => $refId, 'expires_at' => $exp, 'catatan' => mb_substr($catatan, 0, 255), 'created_at' => Util::now(), 'rate' => $rate]);
            self::log($cid, $n, $jenisLog, $lot, $refType, $refId, $catatan);
            // tutup utang (urut tertua); perpindahan antar-lot ini tidak mengubah saldo, jadi tidak dicatat di log
            $sisa = $n;
            foreach (Db::all('SELECT id, sisa FROM poin_lot WHERE customer_id = ? AND sisa < 0 ORDER BY id ASC' . Db::kunci(), [$cid]) as $u) {
                if ($sisa <= 0) break;
                $tutup = min($sisa, -(int)$u['sisa']);
                Db::run('UPDATE poin_lot SET sisa = sisa + ? WHERE id = ?', [$tutup, (int)$u['id']]);   // relatif: tahan terhadap snapshot transaksi luar yang sudah basi
                $sisa -= $tutup;
            }
            if ($sisa !== $n) Db::update('poin_lot', ['sisa' => $sisa, 'ditarik' => $n - $sisa], 'id = :id', ['id' => $lot]);
            return $lot;
        });
    }

    /** Pakai poin (tukar hadiah), urut yang paling cepat hangus. Gagal bila saldo tidak cukup. @return array<int,int> lot_id => jumlah */
    public static function pakai(int $cid, int $n, string $refType, int $refId, string $catatan): array
    {
        if ($n < 1) throw new InvalidArgumentException('Jumlah poin harus minimal 1.');
        return Db::transaction(function () use ($cid, $n, $refType, $refId, $catatan) {
            self::kunciCustomer($cid);
            // semua baca di bawah terkunci (FOR UPDATE membaca data TERBARU walau transaksi luar sudah punya snapshot lama)
            $lots = Db::all('SELECT l.* FROM poin_lot l WHERE l.customer_id = ? AND (l.sisa < 0 OR (l.sisa > 0 AND (l.expires_at IS NULL OR l.expires_at >= ?) AND NOT ' . self::SQL_TERKUNCI . ')) ORDER BY (CASE WHEN l.expires_at IS NULL THEN 1 ELSE 0 END), l.expires_at ASC, l.id ASC' . Db::kunci(), [$cid, Util::today()]);
            $saldo = 0; foreach ($lots as $l) $saldo += (int)$l['sisa'];
            if ($saldo < $n) {
                $kunci = self::terkunci($cid);
                throw new RuntimeException('Poin kamu belum cukup. Poin yang bisa ditukar: ' . number_format(max(0, $saldo), 0, ',', '.') . '.'
                    . ($kunci > 0 ? ' (' . number_format($kunci, 0, ',', '.') . ' poin terkunci sampai tagihan invoicenya lunas.)' : ''));
            }
            $sisa = $n; $dipakai = [];
            foreach ($lots as $l) {
                if ($sisa <= 0) break;
                if ((int)$l['sisa'] <= 0) continue;
                $ambil = min($sisa, (int)$l['sisa']);
                Db::run('UPDATE poin_lot SET sisa = sisa - ?, terpakai = terpakai + ? WHERE id = ?', [$ambil, $ambil, (int)$l['id']]);
                self::log($cid, -$ambil, 'pakai', (int)$l['id'], $refType, $refId, $catatan);
                $dipakai[(int)$l['id']] = $ambil; $sisa -= $ambil;
            }
            if ($sisa > 0) throw new RuntimeException('Poin tidak cukup.');   // seharusnya tak terjadi (sudah dicek di atas)
            return $dipakai;
        });
    }

    /**
     * Tarik poin (pembayaran dibatalkan, invoice direvisi turun, penyesuaian admin). Diambil dulu dari lot milik transaksi itu,
     * lalu dari lot lain yang paling cepat hangus. Sisanya yang tak bisa diambil (sudah dipakai) menjadi utang poin.
     * Poin dari transaksi itu yang SUDAH hangus tidak ditagih lagi sebagai utang.
     * @return int jumlah yang menjadi utang
     */
    public static function tarik(int $cid, int $n, string $refType, int $refId, string $catatan, string $jenisLog = 'tarik'): int
    {
        if ($n < 1) return 0;
        self::kedaluwarsa(true);   // poin yang sudah lewat tanggal harus tercatat hangus dulu, supaya tidak mengambil dari lot lain
        return (int)Db::transaction(function () use ($cid, $n, $refType, $refId, $catatan, $jenisLog) {
            self::kunciCustomer($cid);
            $sisa = $n;
            $ambilDari = function (array $lots) use (&$sisa, $cid, $refType, $refId, $catatan, $jenisLog) {
                foreach ($lots as $l) {
                    if ($sisa <= 0) break;
                    $ambil = min($sisa, (int)$l['sisa']);
                    if ($ambil <= 0) continue;
                    Db::run('UPDATE poin_lot SET sisa = sisa - ?, ditarik = ditarik + ? WHERE id = ?', [$ambil, $ambil, (int)$l['id']]);
                    self::log($cid, -$ambil, $jenisLog, (int)$l['id'], $refType, $refId, $catatan);
                    $sisa -= $ambil;
                }
            };
            $urut = ' ORDER BY (CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END), expires_at ASC, id ASC';
            $aktif = 'sisa > 0 AND (expires_at IS NULL OR expires_at >= ?)';
            if ($refType !== '' && $refId > 0) {
                $ambilDari(Db::all("SELECT * FROM poin_lot WHERE customer_id = ? AND ref_type = ? AND ref_id = ? AND $aktif" . $urut . Db::kunci(), [$cid, $refType, $refId, Util::today()]));
            }
            // poin transaksi itu yang sudah hangus tidak ditagih sebagai utang (dicatat sebagai baris 'bebas': saldo tak berubah, tapi dihitung untuk transaksinya)
            if ($refType !== '' && $refId > 0) {
                $hangus = (int)Db::val('SELECT COALESCE(SUM(hangus),0) FROM poin_lot WHERE customer_id = ? AND ref_type = ? AND ref_id = ?' . Db::kunci(), [$cid, $refType, $refId], 0);
                $dibebaskan = (int)Db::val("SELECT COALESCE(SUM(-ref_delta),0) FROM poin_log WHERE customer_id = ? AND ref_type = ? AND ref_id = ? AND jenis = 'bebas'" . Db::kunci(), [$cid, $refType, $refId], 0);
                $bebas = min($sisa, max(0, $hangus - $dibebaskan));
                if ($bebas > 0) {
                    Db::insert('poin_log', ['customer_id' => $cid, 'delta' => 0, 'ref_delta' => -$bebas, 'jenis' => 'bebas', 'lot_id' => 0, 'ref_type' => $refType, 'ref_id' => $refId,
                        'catatan' => mb_substr('Tidak ditagih: ' . $bebas . ' poin sudah hangus', 0, 255), 'oleh' => 'sistem', 'created_at' => Util::now()]);
                    $sisa -= $bebas;
                }
            }
            if ($sisa <= 0) return 0;
            $ambilDari(Db::all("SELECT * FROM poin_lot WHERE customer_id = ? AND $aktif" . $urut . Db::kunci(), [$cid, Util::today()]));
            if ($sisa <= 0) return 0;
            $utang = Db::insert('poin_lot', ['customer_id' => $cid, 'poin' => 0, 'sisa' => -$sisa, 'terpakai' => 0, 'hangus' => 0, 'ditarik' => 0, 'sumber' => 'utang',
                'ref_type' => $refType, 'ref_id' => $refId, 'expires_at' => null, 'catatan' => mb_substr('Utang poin: ' . $catatan, 0, 255), 'created_at' => Util::now()]);
            self::log($cid, -$sisa, $jenisLog, $utang, $refType, $refId, $catatan . ' (poin sudah terpakai → saldo minus)');
            return $sisa;
        });
    }

    // ------------------------------------------------------------------ sinkron dengan invoice

    /** v1.9.3: invoice "benar-benar tagihan 0" — tidak batal/dihapus, punya nilai, dan sisa tagihannya nol (tidak perlu menunggu invoice ditutup). */
    public static function tagihanNol(array $inv): bool
    {
        if (!empty($inv['deleted_at']) || !empty($inv['cancelled_at']) || (string)($inv['status'] ?? '') === 'batal') return false;
        return (float)($inv['total'] ?? 0) > 0.5 && (float)($inv['balance'] ?? 0) <= 0.5;
    }

    /**
     * Poin yang seharusnya dimiliki dari satu invoice sekarang.
     *  - tagihan nol  → poin dihitung dari nilai belanja (otomatis);
     *  - ada tagihan lagi (barang bertambah / bayar dibatalkan) → poin yang sudah didapat TETAP, hanya terkunci (lihat terkunci());
     *  - invoice batal / dihapus → 0.
     */
    public static function targetInvoice(array $inv, ?int $ada = null, bool $kunci = false): int
    {
        if (!empty($inv['deleted_at']) || !empty($inv['cancelled_at']) || (string)($inv['status'] ?? '') === 'batal') return 0;
        if (!self::tagihanNol($inv)) return max(0, $ada ?? self::bersihInvoice((int)$inv['id'], $kunci));
        // tarif yang pernah dipakai invoice ini (walau poinnya sempat ditarik sampai 0) tetap berlaku; baru kalau belum pernah dapat poin, pakai tarif sekarang
        $rate = self::rateTercatat((int)$inv['id'], $kunci);
        return self::hitungDari(self::dasar($inv), $rate > 0 ? $rate : null);
    }

    /** Tarif (Rp per 1 poin) yang tercatat pada poin pertama invoice ini; 0 bila invoice belum pernah mendapat poin. */
    public static function rateTercatat(int $invoiceId, bool $kunci = false): int
    {
        return (int)Db::val("SELECT rate FROM poin_lot WHERE ref_type = 'invoice' AND ref_id = ? AND rate > 0 ORDER BY id ASC LIMIT 1" . ($kunci ? Db::kunci() : ''), [$invoiceId], 0);
    }

    /** Rp per poin yang dipakai saat invoice ini pertama mendapat poin (aturan baru tidak mengubah invoice lama). */
    public static function rateInvoice(int $invoiceId): int
    {
        $r = self::rateTercatat($invoiceId);
        return $r > 0 ? $r : self::rpPerPoin();
    }

    /** Poin yang sudah tercatat dari satu invoice (jumlah bersih). $kunci = baca data terbaru (dipakai di dalam transaksi yang sudah punya snapshot). */
    public static function bersihInvoice(int $invoiceId, bool $kunci = false): int
    {
        return (int)Db::val("SELECT COALESCE(SUM(COALESCE(ref_delta, delta)),0) FROM poin_log WHERE ref_type = 'invoice' AND ref_id = ? AND jenis IN ('dapat','tarik','bebas')" . ($kunci ? Db::kunci() : ''), [$invoiceId], 0);
    }

    /**
     * Dipanggil dari InvoiceRepo::recalc. Menyamakan poin invoice dengan keadaannya sekarang. Aman dipanggil berulang.
     * @return int perubahan poin (+ / −)
     */
    public static function selaraskan(array $inv): int
    {
        $id = (int)($inv['id'] ?? 0);
        if ($id <= 0) return 0;
        $cid = (int)$inv['customer_id'];
        return (int)Db::transaction(function () use ($inv, $id, $cid) {
            self::kunciCustomer($cid);   // dua penghitungan bersamaan untuk customer yang sama berurutan, tidak saling menggandakan
            $ada = self::bersihInvoice($id, true);
            if (!self::aktif() && $ada === 0) return 0;
            $target = self::aktif() ? self::targetInvoice($inv, $ada, true) : $ada;   // poin dimatikan: yang sudah ada dibiarkan
            $selisih = $target - $ada;
            if ($selisih === 0) return 0;
            if ($selisih > 0) {
                self::beri($cid, $selisih, 'belanja', 'invoice', $id, 'Belanja ' . $inv['number'] . ($ada > 0 ? ' (tambahan)' : ''), null, 'dapat', self::rateTercatat($id, true) ?: null);
            } else {
                self::tarik($cid, -$selisih, 'invoice', $id, ($target === 0 ? 'Invoice dibatalkan/dihapus: ' : 'Nilai belanja berubah: ') . $inv['number']);
            }
            Audit::log('poin_invoice', 'invoice', $id, ['poin' => $ada], ['poin' => $target], 'Poin invoice ' . $inv['number'] . ' disamakan');
            return $selisih;
        });
    }

    /**
     * Bagikan poin untuk invoice yang SUDAH lunas sebelum fitur poin ada (trip berjalan). $tulis=false = hanya hitung (pratinjau).
     * @return array{invoice:int,poin:int,customer:int}
     */
    public static function retroaktif(int $tripId, bool $tulis): array
    {
        $rows = Db::all("SELECT * FROM invoices WHERE trip_id = ? AND status <> 'batal' AND total > 0.5 AND balance <= 0.5 AND deleted_at IS NULL ORDER BY id", [$tripId]);
        $n = 0; $poin = 0; $cust = [];
        foreach ($rows as $inv) {
            $beda = self::targetInvoice($inv) - self::bersihInvoice((int)$inv['id']);
            if ($beda <= 0) continue;   // pembagian ulang hanya menambah; penarikan tetap lewat perubahan invoice
            $n++; $poin += $beda; $cust[(int)$inv['customer_id']] = true;
            if ($tulis) self::selaraskan($inv);
        }
        if ($tulis && $n) Audit::log('poin_retro', 'trip', $tripId, null, ['invoice' => $n, 'poin' => $poin], 'Poin dibagikan untuk invoice yang sudah lunas');
        return ['invoice' => $n, 'poin' => $poin, 'customer' => count($cust)];
    }

    // ------------------------------------------------------------------ hangus

    /** Rapikan poin yang lewat tanggal hangus (sekali sehari kecuali dipaksa). @return int jumlah poin yang hangus */
    public static function kedaluwarsa(bool $paksa = false): int
    {
        try {
            if (!$paksa && Settings::get('poin_hangus', '') === Util::today()) return 0;
            Settings::set('poin_hangus', Util::today());
            $total = 0;
            foreach (Db::all('SELECT * FROM poin_lot WHERE sisa > 0 AND expires_at IS NOT NULL AND expires_at < ? ORDER BY id', [Util::today()]) as $l) {
                Db::transaction(function () use ($l, &$total) {
                    $cur = Db::first('SELECT sisa FROM poin_lot WHERE id = ?' . Db::kunci(), [(int)$l['id']]);   // baca terbaru (terkunci), bukan snapshot lama
                    $sisaNow = (int)($cur['sisa'] ?? 0);
                    if ($sisaNow <= 0) return;
                    Db::run('UPDATE poin_lot SET sisa = 0, hangus = hangus + ? WHERE id = ?', [$sisaNow, (int)$l['id']]);
                    $l['sisa'] = $sisaNow;
                    self::log((int)$l['customer_id'], -(int)$l['sisa'], 'hangus', (int)$l['id'], (string)$l['ref_type'], (int)$l['ref_id'], 'Poin hangus (berlaku sampai ' . Util::fmtDate($l['expires_at']) . ')', 'sistem');
                    $total += (int)$l['sisa'];
                });
            }
            return $total;
        } catch (Throwable $e) { @error_log('Poin::kedaluwarsa: ' . $e->getMessage()); return 0; }
    }

    // ------------------------------------------------------------------ penyesuaian admin & bonus

    /** Admin menambah / mengurangi poin. */
    public static function manual(int $cid, int $delta, string $alasan): void
    {
        $alasan = trim($alasan);
        if ($delta === 0) throw new InvalidArgumentException('Jumlah poin tidak boleh 0.');
        if (abs($delta) > 1000000) throw new InvalidArgumentException('Jumlah poin terlalu besar.');
        if ($alasan === '') throw new InvalidArgumentException('Tulis alasan penyesuaian (mis. kompensasi keterlambatan).');
        if (!CustomerRepo::find($cid)) throw new RuntimeException('Customer tidak ditemukan.');
        if ($delta > 0) self::beri($cid, $delta, 'manual', 'manual', 0, $alasan, null, 'manual');
        else self::tarik($cid, -$delta, 'manual', 0, $alasan, 'manual');
        Audit::log('poin_manual', 'customer', $cid, null, ['delta' => $delta], $alasan);
    }

    /** Bonus sekali per (jenis, ref): mis. akun baru, ulasan tampil. @return bool true bila diberikan */
    public static function bonus(int $cid, int $n, string $refType, int $refId, string $catatan): bool
    {
        if ($n < 1 || !self::aktif()) return false;
        if (Db::val("SELECT COUNT(*) FROM poin_lot WHERE sumber = 'bonus' AND ref_type = ? AND ref_id = ? AND customer_id = ?", [$refType, $refId, $cid], 0) > 0) return false;
        self::beri($cid, $n, 'bonus', $refType, $refId, $catatan);
        return true;
    }

    // ------------------------------------------------------------------ tampilan

    public static function riwayat(int $cid, int $limit = 60): array
    {
        $rows = Db::all('SELECT * FROM poin_log WHERE customer_id = ? ORDER BY id DESC LIMIT ' . (int)($limit * 3), [$cid]);
        // satu penukaran/penarikan yang mengambil dari beberapa kelompok poin tampil sebagai SATU baris (jumlahnya digabung)
        $out = [];
        foreach ($rows as $r) {
            $k = count($out) - 1;
            if ($k >= 0 && $out[$k]['jenis'] === $r['jenis'] && (string)$out[$k]['ref_type'] === (string)$r['ref_type'] && (int)$out[$k]['ref_id'] === (int)$r['ref_id']
                && $out[$k]['created_at'] === $r['created_at'] && (string)$out[$k]['catatan'] === (string)$r['catatan'] && ((int)$out[$k]['delta'] < 0) === ((int)$r['delta'] < 0)) {
                $out[$k]['delta'] = (int)$out[$k]['delta'] + (int)$r['delta'];
                continue;
            }
            $out[] = $r;
        }
        return array_slice($out, 0, $limit);
    }

    /** Ringkasan untuk kotak poin di akun customer. */
    public static function untukPortal(int $cid): array
    {
        $saldo = self::saldo($cid);
        $kunci = self::terkunci($cid);
        $bisaTukar = max(0, $saldo - $kunci);
        $hadiah = self::hadiahAktif();
        $target = null;
        foreach ($hadiah as $h) {   // hadiah termurah yang belum terjangkau (ajakan "tinggal X poin lagi")
            if ((int)$h['poin'] > $bisaTukar && ($target === null || (int)$h['poin'] < (int)$target['poin'])) $target = $h;
        }
        $bisa = array_values(array_filter($hadiah, fn($h) => (int)$h['poin'] <= $bisaTukar && self::sisaStok($h) !== 0));
        return ['aktif' => self::aktif(), 'saldo' => $saldo, 'terkunci' => $kunci, 'bisa_tukar' => $bisaTukar, 'hangus' => self::akanHangus($cid), 'total' => self::totalDapat($cid),
                'target' => $target, 'bisa' => count($bisa), 'rp_per_poin' => self::rpPerPoin(), 'masa' => self::masaHari()];
    }

    public static function teksSaldo(int $n): string { return number_format($n, 0, ',', '.'); }

    // ------------------------------------------------------------------ katalog hadiah

    public const JENIS_HADIAH = ['saldo' => 'Saldo belanja (otomatis)', 'voucher' => 'Voucher diskon (otomatis)', 'manual' => 'Hadiah diproses admin (gratis ongkir, merchandise, dll)'];

    public static function hadiahAktif(): array
    {
        return Db::all('SELECT * FROM poin_hadiah WHERE aktif = 1 ORDER BY sort ASC, poin ASC, id ASC');
    }

    public static function hadiah(int $id): ?array { return Db::first('SELECT * FROM poin_hadiah WHERE id = ?', [$id]); }

    /** Sisa stok hadiah: null = tanpa batas, 0 = habis. */
    public static function sisaStok(array $h): ?int
    {
        if ((int)$h['stok'] <= 0) return null;
        return max(0, (int)$h['stok'] - (int)$h['tertukar']);
    }

    public static function simpanHadiah(array $d, ?int $id = null): int
    {
        $s = fn($k) => is_scalar($d[$k] ?? null) ? trim((string)$d[$k]) : '';
        $nama = mb_substr($s('nama'), 0, 150);
        if ($nama === '') throw new InvalidArgumentException('Nama hadiah wajib diisi.');
        $jenis = $s('jenis');
        if (!isset(self::JENIS_HADIAH[$jenis])) throw new InvalidArgumentException('Pilih jenis hadiah.');
        $poin = (int)Util::parseNum($s('poin'));
        if ($poin < 1 || $poin > 100000000) throw new InvalidArgumentException('Harga poin harus lebih dari 0.');
        $nilai = Util::idr(max(0, (float)Util::parseHarga($s('nilai'))));
        $nt = $s('nilai_tipe') === 'persen' ? 'persen' : 'rupiah';
        $hari = max(0, (int)Util::parseNum($s('berlaku_hari')));
        if ($jenis === 'saldo' && $nilai <= 0) throw new InvalidArgumentException('Isi nilai saldo (Rp) untuk hadiah jenis saldo.');
        if ($jenis === 'voucher') {
            if ($nilai <= 0) throw new InvalidArgumentException('Isi nilai voucher.');
            if ($nt === 'persen' && $nilai > 100) throw new InvalidArgumentException('Persen tidak boleh lebih dari 100.');
            if ($hari < 1) $hari = 30;
        }
        $ada = $id ? self::hadiah($id) : null;
        if ($id && !$ada) throw new InvalidArgumentException('Hadiah tidak ditemukan.');
        $stok = max(0, (int)Util::parseNum($s('stok')));
        if ($ada && $stok > 0 && $stok < (int)$ada['tertukar']) throw new InvalidArgumentException('Stok tidak boleh di bawah jumlah yang sudah ditukar (' . (int)$ada['tertukar'] . ').');
        $row = ['nama' => $nama, 'deskripsi' => mb_substr($s('deskripsi'), 0, 2000), 'poin' => $poin, 'jenis' => $jenis, 'nilai' => $nilai, 'nilai_tipe' => $nt,
                'min_belanja' => Util::idr(max(0, (float)Util::parseHarga($s('min_belanja')))), 'maks_potongan' => $nt === 'persen' ? Util::idr(max(0, (float)Util::parseHarga($s('maks_potongan')))) : 0,
                'berlaku_hari' => $hari, 'stok' => $stok, 'aktif' => !empty($d['aktif']) ? 1 : 0, 'sort' => (int)Util::parseNum($s('sort')), 'updated_at' => Util::now()];
        if (!empty($d['foto'])) $row['foto'] = (string)$d['foto'];
        if ($ada) { Db::update('poin_hadiah', $row, 'id = :id', ['id' => $id]); Audit::log('poin_hadiah_diubah', 'poin_hadiah', $id, $ada, $row); return $id; }
        $row += ['tertukar' => 0, 'created_at' => Util::now()];
        if (!isset($row['foto'])) $row['foto'] = '';
        $nid = Db::insert('poin_hadiah', $row);
        Audit::log('poin_hadiah_dibuat', 'poin_hadiah', $nid, null, $row);
        return $nid;
    }

    public static function hapusHadiah(int $id): void
    {
        $h = self::hadiah($id);
        if (!$h) return;
        if (Db::val('SELECT COUNT(*) FROM poin_tukar WHERE hadiah_id = ?', [$id], 0) > 0) throw new RuntimeException('Hadiah ini sudah pernah ditukar, jadi tidak bisa dihapus. Nonaktifkan saja.');
        Db::delete('poin_hadiah', 'id = :id', ['id' => $id]);
        Audit::log('poin_hadiah_dihapus', 'poin_hadiah', $id, $h);
    }

    // ------------------------------------------------------------------ penukaran

    public const STATUS_TUKAR = ['menunggu' => 'Menunggu diproses', 'selesai' => 'Selesai', 'batal' => 'Dibatalkan (poin dikembalikan)'];

    /**
     * Customer menukar poin dengan hadiah. Poin dipotong, hadiah otomatis jadi (saldo / voucher) atau masuk antrean admin.
     * @return array{id:int,status:string,pesan:string}
     */
    public static function tukar(int $cid, int $hadiahId): array
    {
        if (!self::aktif()) throw new RuntimeException('Penukaran poin sedang tidak dibuka.');
        $h = self::hadiah($hadiahId);
        if (!$h || (int)$h['aktif'] !== 1) throw new RuntimeException('Hadiah tidak tersedia.');
        if (!CustomerRepo::find($cid)) throw new RuntimeException('Customer tidak ditemukan.');
        $id = (int)Db::transaction(function () use ($cid, $h) {
            self::kunciCustomer($cid);
            // stok hadiah diambil atomik
            $n = Db::run('UPDATE poin_hadiah SET tertukar = tertukar + 1, updated_at = ? WHERE id = ? AND aktif = 1 AND (stok = 0 OR tertukar < stok)', [Util::now(), (int)$h['id']])->rowCount();
            if ($n < 1) throw new RuntimeException('Yah, hadiah ini sudah habis.');
            $tid = Db::insert('poin_tukar', ['customer_id' => $cid, 'hadiah_id' => (int)$h['id'], 'hadiah_nama' => $h['nama'], 'poin' => (int)$h['poin'], 'jenis' => $h['jenis'],
                'status' => 'menunggu', 'hasil' => '', 'catatan' => '', 'created_at' => Util::now()]);
            self::pakai($cid, (int)$h['poin'], 'tukar', $tid, 'Tukar: ' . $h['nama']);
            return $tid;
        });
        $pesan = 'Hadiah akan diproses admin dan dikirim bersama pesanan terdekat 🎁';
        $status = 'menunggu';
        $kid = 0; $vid = 0;
        try {
            if ($h['jenis'] === 'saldo') {
                $kid = (int)Db::insert('store_credits', ['customer_id' => $cid, 'amount' => (float)$h['nilai'], 'used_amount' => 0, 'source_invoice_id' => 0, 'target_invoice_id' => 0,
                    'kind' => 'saldo_trip', 'status' => 'aktif', 'note' => 'Tukar poin: ' . $h['nama'], 'created_by' => 'sistem', 'created_at' => Util::now()]);
                Db::update('poin_tukar', ['status' => 'selesai', 'hasil' => 'Saldo #' . $kid . ' ' . Util::rp($h['nilai']), 'selesai_at' => Util::now(), 'selesai_by' => 'sistem'], 'id = :id', ['id' => $id]);
                foreach (Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 ORDER BY id", [$cid]) as $b) PaymentRepo::autoPakaiSaldo((int)$b['id']);
                $status = 'selesai'; $pesan = 'Saldo ' . Util::rp($h['nilai']) . ' sudah masuk dan otomatis memotong invoice yang masih ada tagihan 🎉';
            } elseif ($h['jenis'] === 'voucher') {
                $vid = (int)Voucher::simpan(['name' => 'Tukar poin: ' . $h['nama'], 'tipe' => 'kuota', 'nilai_tipe' => $h['nilai_tipe'], 'nilai' => (string)(float)$h['nilai'],
                    'maks_potongan' => (string)(float)$h['maks_potongan'], 'min_belanja' => (string)(float)$h['min_belanja'], 'kuota' => '0', 'trip_id' => '0', 'mulai' => '',
                    'selesai' => date('Y-m-d', strtotime(Util::today() . ' +' . max(1, (int)$h['berlaku_hari']) . ' days')), 'aktif' => '1',
                    'catatan' => 'Hasil tukar poin (otomatis)'], null, [$cid], 'Tukar poin');
                $kl = Voucher::klaim($vid, $cid);
                Db::update('poin_tukar', ['status' => 'selesai', 'hasil' => 'Voucher #' . $vid, 'selesai_at' => Util::now(), 'selesai_by' => 'sistem'], 'id = :id', ['id' => $id]);
                $status = 'selesai'; $pesan = 'Voucher sudah masuk ke akunmu 🎟️ ' . ($kl['terpasang'] ? 'Langsung dipakai di invoice ' . $kl['terpasang'] . '.' : 'Otomatis dipakai di invoice berikutnya.');
            }
        } catch (Throwable $e) {
            // hadiah otomatis gagal dibuat: batalkan hadiah yang sempat terbentuk, lalu kembalikan poin & stok supaya customer tidak dirugikan
            try {
                if ($kid > 0) Db::run("UPDATE store_credits SET status = 'batal' WHERE id = ? AND used_amount <= 0", [$kid]);
                if ($vid > 0) {
                    Db::run('UPDATE vouchers SET aktif = 0 WHERE id = ?', [$vid]);
                    Db::run("UPDATE voucher_claims SET status = 'hangus' WHERE voucher_id = ? AND status NOT IN ('terpakai','hangus')", [$vid]);
                }
            } catch (Throwable $e2) { @error_log('Poin::tukar pembersihan: ' . $e2->getMessage()); }
            self::batalTukar($id, 'Gagal membuat hadiah otomatis: ' . $e->getMessage(), 'sistem');
            throw new RuntimeException('Hadiah belum bisa dibuat, poinmu dikembalikan. Coba lagi atau chat admin.');
        }
        Audit::log('poin_tukar', 'poin_tukar', $id, null, ['customer_id' => $cid, 'hadiah' => $h['nama'], 'poin' => (int)$h['poin']]);
        return ['id' => $id, 'status' => $status, 'pesan' => $pesan];
    }

    /** Batalkan penukaran (poin & stok hadiah kembali). Hadiah otomatis yang sudah jadi tidak boleh dibatalkan. */
    public static function batalTukar(int $id, string $alasan, ?string $oleh = null): void
    {
        $t = Db::first('SELECT * FROM poin_tukar WHERE id = ?', [$id]);
        if (!$t || $t['status'] === 'batal') return;
        if ($t['status'] === 'selesai' && $t['jenis'] !== 'manual' && ($oleh ?? '') !== 'sistem') throw new RuntimeException('Hadiah otomatis ini sudah jadi (saldo/voucher) dan tidak bisa dibatalkan dari sini.');
        Db::transaction(function () use ($t, $alasan, $oleh) {
            $n = Db::update('poin_tukar', ['status' => 'batal', 'catatan' => trim((string)$t['catatan'] . ' [Dibatalkan: ' . $alasan . ']'), 'selesai_at' => Util::now(), 'selesai_by' => $oleh ?? (Auth::username() ?: 'sistem')],
                'id = :id AND status <> :s', ['id' => (int)$t['id'], 's' => 'batal']);
            if ($n < 1) return;
            // dikembalikan ke masa berlaku aslinya (paling cepat 30 hari lagi), bukan 1 tahun baru
            $per = []; $sudah = 0;
            foreach (Db::all("SELECT l.expires_at, -g.delta AS n FROM poin_log g JOIN poin_lot l ON l.id = g.lot_id WHERE g.ref_type = 'tukar' AND g.ref_id = ? AND g.jenis = 'pakai' AND g.customer_id = ?", [(int)$t['id'], (int)$t['customer_id']]) as $x) {
                $exp = (string)($x['expires_at'] ?? '');
                $minimal = date('Y-m-d', strtotime(Util::today() . ' +30 days'));
                if ($exp === '' || $exp < $minimal) $exp = $minimal;
                $per[$exp] = ($per[$exp] ?? 0) + (int)$x['n']; $sudah += (int)$x['n'];
            }
            if ($sudah < (int)$t['poin']) $per[date('Y-m-d', strtotime(Util::today() . ' +' . self::masaHari() . ' days'))] = (int)$t['poin'] - $sudah;
            foreach ($per as $exp => $n) self::beri((int)$t['customer_id'], (int)$n, 'kembali', 'tukar', (int)$t['id'], 'Dikembalikan: ' . $t['hadiah_nama'], (string)$exp, 'kembali');
            Db::run('UPDATE poin_hadiah SET tertukar = CASE WHEN tertukar > 0 THEN tertukar - 1 ELSE 0 END, updated_at = ? WHERE id = ?', [Util::now(), (int)$t['hadiah_id']]);
        });
        Audit::log('poin_tukar_batal', 'poin_tukar', $id, $t, null, $alasan);
    }

    /** Tandai hadiah manual selesai diproses. */
    public static function selesaiTukar(int $id, string $catatan = ''): void
    {
        $n = Db::update('poin_tukar', ['status' => 'selesai', 'selesai_at' => Util::now(), 'selesai_by' => Auth::username() ?: 'sistem', 'catatan' => trim($catatan)],
            "id = :id AND status = 'menunggu'", ['id' => $id]);
        if ($n) Audit::log('poin_tukar_selesai', 'poin_tukar', $id, null, null, $catatan);
    }

    public static function antreanTukar(): int { return (int)Db::val("SELECT COUNT(*) FROM poin_tukar WHERE status = 'menunggu'", [], 0); }

    // ------------------------------------------------------------------ admin

    /** Daftar saldo poin per customer. */
    public static function daftarSaldo(string $q = '', int $limit = 200): array
    {
        $w = ['(c.merged_into IS NULL OR c.merged_into = 0)']; $a = [Util::today()];
        if ($q !== '') { $w[] = '(LOWER(c.invoice_name) LIKE ? OR c.wa LIKE ?)'; $a[] = '%' . mb_strtolower($q) . '%'; $a[] = '%' . preg_replace('/\D/', '', $q) . '%'; }
        return Db::all("SELECT c.id, c.invoice_name, c.wa, c.code,
                               COALESCE(SUM(CASE WHEN l.sisa < 0 OR l.expires_at IS NULL OR l.expires_at >= ? THEN l.sisa ELSE 0 END),0) AS saldo,
                               COALESCE(SUM(CASE WHEN l.poin > 0 THEN l.poin ELSE 0 END),0) AS total
                        FROM customers c JOIN poin_lot l ON l.customer_id = c.id
                        WHERE " . implode(' AND ', $w) . " GROUP BY c.id, c.invoice_name, c.wa, c.code ORDER BY saldo DESC, c.id ASC LIMIT " . (int)$limit, $a);
    }

    /** Customer yang poinnya akan hangus dalam N hari (untuk pengingat lewat WhatsApp). */
    public static function pengingat(?int $hari = null): array
    {
        $hari = $hari ?? self::pengingatHari();
        $batas = date('Y-m-d', strtotime(Util::today() . ' +' . $hari . ' days'));
        return Db::all("SELECT c.id, c.invoice_name, c.wa, SUM(l.sisa) AS n, MIN(l.expires_at) AS tgl
                        FROM poin_lot l JOIN customers c ON c.id = l.customer_id
                        WHERE l.sisa > 0 AND l.expires_at >= ? AND l.expires_at <= ? GROUP BY c.id, c.invoice_name, c.wa ORDER BY tgl ASC, c.id ASC LIMIT 300",
            [Util::today(), $batas]);
    }

    public static function statistik(): array
    {
        $r = Db::first('SELECT COALESCE(SUM(CASE WHEN delta > 0 THEN delta ELSE 0 END),0) AS masuk,
                               COALESCE(SUM(CASE WHEN jenis = ? THEN -delta ELSE 0 END),0) AS pakai,
                               COALESCE(SUM(CASE WHEN jenis = ? THEN -delta ELSE 0 END),0) AS hangus FROM poin_log', ['pakai', 'hangus']) ?: [];
        $beredar = (int)Db::val('SELECT COALESCE(SUM(sisa),0) FROM poin_lot WHERE sisa > 0 AND (expires_at IS NULL OR expires_at >= ?)', [Util::today()], 0);
        return ['masuk' => (int)($r['masuk'] ?? 0), 'pakai' => (int)($r['pakai'] ?? 0), 'hangus' => (int)($r['hangus'] ?? 0), 'beredar' => $beredar,
                'customer' => (int)Db::val('SELECT COUNT(DISTINCT customer_id) FROM poin_lot WHERE sisa > 0', [], 0)];
    }
}
