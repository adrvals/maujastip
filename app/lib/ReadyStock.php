<?php
/**
 * ReadyStock (v1.9.0) — toko barang siap kirim dari stok fisik (menu Stok lebih › Stok fisik & Ready Stock).
 *
 * Dua cara pesanan berjalan, ditentukan OTOMATIS oleh ada/tidaknya trip yang sedang berjalan saat checkout:
 *
 *  1. SAAT ADA TRIP  (mode 'trip')
 *     Barang langsung di-keep untuk customer (stok langsung berkurang, tanpa menunggu konfirmasi admin, tanpa batas 2 jam)
 *     dan MASUK KE INVOICE TRIP customer itu sebagai baris bertanda Ready Stock (orders.rs = 1). Tidak ada nomor invoice kedua:
 *     satu total, satu pembayaran, dikirim bersama barang trip. Di invoice, bagian Ready Stock tampil di bawah garis pemisah.
 *     Bila invoice trip sudah ditutup, penambahan ini menjadi revisi (-R1, -R2…) seperti perubahan lain setelah invoice ditutup.
 *
 *  2. TANPA TRIP  (mode 'mandiri')
 *     Pesanan masuk → stok langsung di-keep → admin konfirmasi (maks. N jam, bawaan 24) → invoice dibuat & ditutup →
 *     customer punya M menit untuk membayar (bawaan 120). Lewat batas: pesanan hangus dan stok kembali dijual.
 *     Batas bayar hanya berlaku bila invoice masih punya sisa tagihan; admin bisa memperpanjang atau membatalkan manual.
 *
 * Stok: pada stok_fisik, berkurang saat pesanan masuk (sumber 'rs_keep') dan kembali bila pesanan dibatalkan / hangus ('rs_lepas').
 * Harga memakai Rupiah tetap (tanpa kurs / fee jasa).
 */
class ReadyStock
{
    public const AKTIF = ['menunggu_admin', 'menunggu_bayar', 'dikeep', 'lunas'];
    public const STATUS = [
        'menunggu_admin' => 'Menunggu konfirmasi admin',
        'menunggu_bayar' => 'Menunggu pembayaran',
        'dikeep'         => 'Di-keep (ikut invoice trip)',
        'lunas'          => 'Lunas',
        'ditolak'        => 'Ditolak admin',
        'kedaluwarsa'    => 'Hangus (lewat batas waktu)',
        'batal'          => 'Dibatalkan',
    ];

    public static function aktif(): bool { return Settings::bool('rs_aktif', true); }
    public static function bayarMenit(): int { return max(5, Settings::int('rs_bayar_menit', 120)); }
    /** Teks lama batas bayar untuk pelanggan: "2 jam" bila pas kelipatan jam (≥2 jam), selain itu dalam menit. */
    public static function bayarTeks(): string
    {
        $m = self::bayarMenit();
        return ($m >= 120 && $m % 60 === 0) ? ($m / 60) . ' jam' : $m . ' menit';
    }
    public static function adminJam(): int { return max(1, Settings::int('rs_admin_jam', 24)); }
    public static function maksQty(): int { return max(1, Settings::int('rs_maks_qty', 20)); }
    /** Batas total nilai pesanan yang masih belum lunas per customer (0 = tanpa batas). Mencegah satu akun menimbun semua stok. */
    public static function maksTahan(): int { return max(0, Settings::int('rs_maks_tahan', 5000000)); }

    public static function simpanAturan(array $in): void
    {
        $m = (int)Util::parseNum($in['rs_bayar_menit'] ?? 0);
        $j = (int)Util::parseNum($in['rs_admin_jam'] ?? 0);
        $q = (int)Util::parseNum($in['rs_maks_qty'] ?? 0);
        $t = (int)Util::parseHarga($in['rs_maks_tahan'] ?? 0);
        if ($t < 0 || $t > 1000000000) throw new InvalidArgumentException('Batas nilai pesanan belum lunas harus antara 0 (tanpa batas) dan Rp1.000.000.000.');
        if ($m < 5 || $m > 10080) throw new InvalidArgumentException('Batas bayar harus antara 5 menit dan 10.080 menit (7 hari).');
        if ($j < 1 || $j > 168) throw new InvalidArgumentException('Batas tunggu konfirmasi admin harus antara 1 dan 168 jam.');
        if ($q < 1 || $q > 1000) throw new InvalidArgumentException('Batas beli per barang harus antara 1 dan 1000.');
        $lama = ['aktif' => self::aktif(), 'menit' => self::bayarMenit(), 'jam' => self::adminJam(), 'qty' => self::maksQty(), 'tahan' => self::maksTahan()];
        Settings::setMany(['rs_aktif' => !empty($in['rs_aktif']) ? '1' : '0', 'rs_bayar_menit' => (string)$m, 'rs_admin_jam' => (string)$j, 'rs_maks_qty' => (string)$q, 'rs_maks_tahan' => (string)$t]);
        Audit::log('rs_aturan', 'settings', 0, $lama, ['aktif' => !empty($in['rs_aktif']), 'menit' => $m, 'jam' => $j, 'qty' => $q, 'tahan' => $t], 'Pengaturan Ready Stock diubah');
    }

    // ------------------------------------------------------------------ harga & etalase

    /** Harga yang berlaku sekarang. Sale dengan batas waktu yang sudah lewat otomatis kembali ke harga normal (= harga coret). */
    public static function harga(array $s): array
    {
        $h = (float)$s['harga']; $c = (float)$s['harga_coret'];
        $sale = $h > 0 && $c > $h;
        $sampai = (string)($s['sale_sampai'] ?? '');
        if ($sale && $sampai !== '' && strtotime($sampai) <= time()) {
            return ['harga' => $c, 'coret' => 0.0, 'sale' => false, 'sampai' => '', 'berakhir' => true, 'hemat' => 0, 'persen' => 0];
        }
        $hemat = $sale ? $c - $h : 0.0;
        return ['harga' => $h, 'coret' => $sale ? $c : 0.0, 'sale' => $sale, 'sampai' => $sale ? $sampai : '', 'berakhir' => false,
                'hemat' => $hemat, 'persen' => $sale ? (int)round($hemat * 100 / $c) : 0];
    }

    /** Barang yang tampil di etalase: yang diposting admin (harga terisi). Yang stoknya 0 tampil sebagai "Habis". */
    public static function etalase(string $q = '', string $urut = 'terbaru'): array
    {
        $w = ['s.posting = 1', 's.active = 1', 's.harga > 0']; $a = [];
        if ($q !== '') { $w[] = 'LOWER(s.item_name) LIKE ?'; $a[] = '%' . mb_strtolower($q) . '%'; }
        $order = match ($urut) {
            'murah' => 's.harga ASC, s.id DESC',
            'mahal' => 's.harga DESC, s.id DESC',
            default => '(CASE WHEN s.qty > 0 THEN 0 ELSE 1 END), s.updated_at DESC, s.id DESC',
        };
        $rows = Db::all('SELECT s.* FROM stok_fisik s WHERE ' . implode(' AND ', $w) . ' ORDER BY ' . $order . ' LIMIT 300', $a);
        foreach ($rows as &$r) $r['h'] = self::harga($r);
        unset($r);
        if ($urut === 'murah' || $urut === 'mahal') {   // urut menurut harga yang berlaku (bukan harga sale yang sudah lewat)
            usort($rows, fn($x, $y) => $urut === 'murah' ? $x['h']['harga'] <=> $y['h']['harga'] : $y['h']['harga'] <=> $x['h']['harga']);
        }
        return $rows;
    }

    public static function produk(int $id): ?array
    {
        $r = Db::first('SELECT * FROM stok_fisik WHERE id = ? AND posting = 1 AND active = 1 AND harga > 0', [$id]);
        if (!$r) return null;
        $r['h'] = self::harga($r);
        return $r;
    }

    /** Cara pesanan berjalan sekarang. */
    public static function mode(): array
    {
        $t = TripRepo::bawaan();
        return ['mode' => $t > 0 ? 'trip' : 'mandiri', 'trip_id' => $t, 'trip' => $t > 0 ? TripRepo::find($t) : null];
    }

    public static function satuanTeks(array $s): string
    {
        $x = strtoupper((string)$s['satuan']);
        if ($s['satuan'] === 'pack' && (int)$s['isi_per_pack'] > 0) return 'per PACK (isi ' . (int)$s['isi_per_pack'] . ')';
        return $x === 'ECER' ? 'per bungkus' : ($x === 'PACK' ? 'per PACK' : 'per pcs');
    }

    // ------------------------------------------------------------------ keranjang (sesi)

    public static function keranjang(): array
    {
        $k = [];
        foreach ((array)($_SESSION['rs_cart'] ?? []) as $id => $n) {
            $id = (int)$id; $n = (int)$n;
            if ($id > 0 && $n > 0) $k[$id] = min($n, 1000);
        }
        return $k;
    }

    public static function simpanKeranjang(array $k): void { $_SESSION['rs_cart'] = $k; }

    public static function tambahKeranjang(int $stokId, int $qty): void
    {
        $s = self::produk($stokId);
        if (!$s) throw new RuntimeException('Barang ini tidak tersedia lagi.');
        if ((int)$s['qty'] < 1) throw new RuntimeException('Yah, ' . $s['item_name'] . ' sudah habis.');
        $k = self::keranjang();
        $baru = ($k[$stokId] ?? 0) + max(1, $qty);
        if ($baru > self::maksQty()) $baru = self::maksQty();
        if ($baru > (int)$s['qty']) $baru = (int)$s['qty'];
        $k[$stokId] = $baru;
        self::simpanKeranjang($k);
    }

    public static function ubahKeranjang(int $stokId, int $qty): void
    {
        $k = self::keranjang();
        if ($qty <= 0) unset($k[$stokId]);
        elseif (isset($k[$stokId]) || self::produk($stokId)) $k[$stokId] = $qty;
        self::simpanKeranjang($k);
    }

    /** Keranjang + info terbaru (harga & stok sekarang). @return array{baris:array,total:float,jumlah:int,masalah:array} */
    public static function isiKeranjang(?array $k = null): array
    {
        $k = $k ?? self::keranjang();
        $baris = []; $total = 0.0; $jumlah = 0; $masalah = [];
        foreach ($k as $id => $n) {
            $s = self::produk($id);
            if (!$s) { $masalah[] = 'Ada barang di keranjang yang sudah tidak dijual lagi (dihapus dari keranjang).'; continue; }
            $maks = min(self::maksQty(), (int)$s['qty']);
            $q = $n;
            if ($maks < 1) { $masalah[] = $s['item_name'] . ' sudah habis (dikeluarkan dari keranjang).'; continue; }
            if ($q > $maks) { $masalah[] = 'Jumlah ' . $s['item_name'] . ' disesuaikan jadi ' . $maks . ' (stok / batas beli).'; $q = $maks; }
            $sub = Util::idr($q * $s['h']['harga']);
            $baris[] = ['s' => $s, 'qty' => $q, 'harga' => $s['h']['harga'], 'subtotal' => $sub];
            $total += $sub; $jumlah += $q;
        }
        return ['baris' => $baris, 'total' => Util::idr($total), 'jumlah' => $jumlah, 'masalah' => array_values(array_unique($masalah))];
    }

    // ------------------------------------------------------------------ pesanan

    public static function find(int $id): ?array { return Db::first('SELECT * FROM rs_orders WHERE id = ?', [$id]); }

    public static function items(int $rsId): array { return Db::all('SELECT * FROM rs_items WHERE rs_order_id = ? ORDER BY id', [$rsId]); }

    private static function buatKode(): string
    {
        for ($i = 0; $i < 30; $i++) {
            $k = 'RS' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
            if (!Db::val('SELECT COUNT(*) FROM rs_orders WHERE kode = ?', [$k], 0)) return $k;
        }
        return 'RS' . date('ymdHis') . random_int(10, 99);
    }

    /**
     * Customer menyelesaikan checkout. Stok di-keep seketika. Semua atau tidak sama sekali (satu transaksi).
     * @param array<int,int> $keranjang stok_id => jumlah
     */
    public static function pesan(int $cid, array $keranjang, string $catatan = ''): array
    {
        if (!self::aktif()) throw new RuntimeException('Ready Stock sedang ditutup sementara.');
        $cust = CustomerRepo::resolve($cid);
        if (!$cust || empty($cust['active'])) throw new RuntimeException('Akun tidak ditemukan.');
        $cid = (int)$cust['id'];
        $k = [];
        foreach ($keranjang as $id => $n) { $id = (int)$id; $n = (int)$n; if ($id > 0 && $n > 0) $k[$id] = $n; }
        if (!$k) throw new InvalidArgumentException('Keranjang masih kosong.');
        if (count($k) > 30) throw new InvalidArgumentException('Maksimal 30 jenis barang per pesanan.');
        $m = self::mode(); $tripId = (int)$m['trip_id']; $mode = $m['mode'];
        ksort($k);   // urutan kunci baris tetap sama → tidak saling menunggu selamanya

        $rsId = (int)Db::transaction(function () use ($cid, $k, $catatan, $tripId, $mode) {
            // Kunci customer PALING DULU (sebelum membaca apa pun): checkout bersamaan dari customer yang sama jadi berurutan dan
            // masing-masing membaca invoice & poin yang sudah mencakup pesanan sebelumnya (tanpa ini tagihan/poin bisa saling menimpa).
            Db::val('SELECT id FROM customers WHERE id = ?' . Db::kunci(), [$cid], 0);
            $items = []; $total = 0.0;
            foreach ($k as $sid => $n) {
                $s = Db::first('SELECT * FROM stok_fisik WHERE id = ?' . Db::kunci(), [$sid]);
                if (!$s || (int)$s['posting'] !== 1 || (int)$s['active'] !== 1 || (float)$s['harga'] <= 0) throw new RuntimeException('Barang di keranjang sudah tidak dijual lagi. Periksa keranjangmu.');
                if ($n > self::maksQty()) throw new RuntimeException('Maksimal ' . self::maksQty() . ' untuk ' . $s['item_name'] . ' per pesanan.');
                if ((int)$s['qty'] < 1) throw new RuntimeException('Stok ' . $s['item_name'] . ' baru saja habis. Hapus dari keranjang, atau tekan "Kabari saya" di halaman barangnya.');
                if ((int)$s['qty'] < $n) throw new RuntimeException('Stok ' . $s['item_name'] . ' tinggal ' . (int)$s['qty'] . '. Kurangi jumlahnya.');
                $h = self::harga($s);
                $sub = Util::idr($n * $h['harga']);
                $items[] = ['s' => $s, 'n' => $n, 'h' => $h, 'sub' => $sub];
                $total += $sub;
            }
            $maks = self::maksTahan();
            if ($maks > 0) {
                $tertahan = (float)Db::val("SELECT COALESCE(SUM(total),0) FROM rs_orders WHERE customer_id = ? AND status IN ('menunggu_admin','menunggu_bayar','dikeep')", [$cid], 0);
                if ($tertahan + $total > $maks + 0.5) {
                    throw new RuntimeException('Pesanan Ready Stock yang belum dibayar sudah mencapai batas (Rp ' . number_format($maks, 0, ',', '.') . '; kamu sudah menahan Rp ' . number_format($tertahan, 0, ',', '.') . '). Selesaikan pembayaran dulu, atau hubungi admin.');
                }
            }
            $rsId = Db::insert('rs_orders', ['kode' => self::buatKode(), 'customer_id' => $cid, 'mode' => $mode, 'trip_id' => $tripId, 'invoice_id' => 0,
                'status' => $mode === 'trip' ? 'dikeep' : 'menunggu_admin', 'total' => Util::idr($total), 'catatan' => mb_substr(trim($catatan), 0, 500),
                'admin_batas' => $mode === 'mandiri' ? date('Y-m-d H:i:s', time() + self::adminJam() * 3600) : null,
                'ip' => Util::ip(), 'created_at' => Util::now(), 'updated_at' => Util::now()]);
            $kode = (string)Db::val('SELECT kode FROM rs_orders WHERE id = ?', [$rsId]);
            foreach ($items as $it) {
                $s = $it['s'];
                Db::insert('rs_items', ['rs_order_id' => $rsId, 'stok_id' => (int)$s['id'], 'order_id' => 0, 'item_name' => $s['item_name'], 'satuan' => $s['satuan'],
                    'isi_per_pack' => $s['isi_per_pack'], 'qty' => $it['n'], 'harga' => $it['h']['harga'], 'harga_coret' => $it['h']['coret'], 'subtotal' => $it['sub'],
                    'photo' => (string)$s['photo'], 'batal' => 0]);
                StokFisik::catat((int)$s['id'], -$it['n'], 'rs_keep', ['ref_id' => $rsId, 'trip_id' => $tripId, 'catatan' => 'Dipesan ' . $kode]);
            }
            if ($mode === 'trip') {
                $invId = InvoiceRepo::ensureForCustomer($cid, null, $tripId);
                self::pasangBaris($rsId, $invId);
                Db::update('rs_orders', ['invoice_id' => $invId], 'id = :id', ['id' => $rsId]);
                InvoiceRepo::touchAfterChange($invId, 'Ready Stock ' . $kode . ' ditambahkan (' . count($items) . ' barang)');
            }
            Audit::log('rs_pesanan_dibuat', 'rs_order', $rsId, null, ['kode' => $kode, 'customer_id' => $cid, 'mode' => $mode, 'total' => Util::idr($total), 'barang' => count($items)], 'Pesanan Ready Stock masuk');
            return $rsId;
        });
        return self::find($rsId);
    }

    /** Masukkan barang pesanan sebagai baris order di sebuah invoice. */
    private static function pasangBaris(int $rsId, int $invoiceId): void
    {
        $inv = InvoiceRepo::find($invoiceId);
        $rs = self::find($rsId);
        if (!$inv || !$rs) throw new RuntimeException('Invoice tidak ditemukan.');
        foreach (self::items($rsId) as $it) {
            if ((int)$it['batal'] === 1 || (int)$it['order_id'] > 0) continue;
            $oid = Db::insert('orders', [
                'customer_id' => (int)$inv['customer_id'], 'period_id' => (int)$inv['period_id'], 'invoice_id' => $invoiceId, 'trip_id' => (int)$inv['trip_id'],
                'item_name' => $it['item_name'], 'photo' => (string)$it['photo'], 'qty' => (int)$it['qty'], 'unit_price' => (float)$it['harga'],
                'subtotal' => Util::idr($it['qty'] * (float)$it['harga']), 'source' => 'Ready Stock', 'order_date' => Util::today(),
                'notes' => strtoupper((string)$it['satuan']) . ' · ' . $rs['kode'], 'status' => 'ada', 'qty_available' => (int)$it['qty'], 'billed_qty' => (int)$it['qty'], 'takeout' => 0,
                'live_seq' => OrderRepo::nextLiveSeq((int)$inv['period_id']), 'batch_uid' => Util::uid('RS'), 'rs' => 1, 'rs_order_id' => $rsId,
                'created_by' => Auth::username() ?: 'customer', 'created_at' => Util::now(), 'updated_at' => Util::now()]);
            Db::update('rs_items', ['order_id' => $oid], 'id = :id', ['id' => (int)$it['id']]);
        }
    }

    /** Admin mengonfirmasi pesanan mandiri: invoice dibuat & ditutup, customer mulai punya batas waktu bayar. */
    public static function konfirmasi(int $rsId): array
    {
        return Db::transaction(function () use ($rsId) {
            $rs = Db::first('SELECT * FROM rs_orders WHERE id = ?' . Db::kunci(), [$rsId]);
            if (!$rs) throw new RuntimeException('Pesanan tidak ditemukan.');
            if ($rs['status'] !== 'menunggu_admin') throw new RuntimeException('Pesanan ini tidak sedang menunggu konfirmasi (status: ' . (self::STATUS[$rs['status']] ?? $rs['status']) . ').');
            $invId = InvoiceRepo::ensureForCustomer((int)$rs['customer_id'], null, 0);
            self::pasangBaris($rsId, $invId);
            Db::update('rs_orders', ['invoice_id' => $invId], 'id = :id', ['id' => $rsId]);
            InvoiceRepo::touchAfterChange($invId, 'Ready Stock ' . $rs['kode'] . ' dikonfirmasi');
            $inv = InvoiceRepo::find($invId);
            if (empty($inv['finalized_at'])) {
                $f = InvoiceRepo::finalize($invId);
                if (!empty($f['errors'])) throw new RuntimeException('Invoice belum bisa ditutup: ' . implode(' ', array_slice($f['errors'], 0, 3)));
            }
            Db::update('rs_orders', ['status' => 'menunggu_bayar', 'dikonfirmasi_at' => Util::now(), 'dikonfirmasi_by' => Auth::username() ?: 'sistem',
                'expires_at' => date('Y-m-d H:i:s', time() + self::bayarMenit() * 60), 'admin_batas' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => $rsId]);
            Audit::log('rs_dikonfirmasi', 'rs_order', $rsId, $rs, null, 'Batas bayar ' . self::bayarMenit() . ' menit');
            return self::find($rsId);
        });
    }

    public static function tolak(int $rsId, string $alasan): void
    {
        $alasan = trim($alasan);
        if ($alasan === '') throw new InvalidArgumentException('Tulis alasan menolak (akan terbaca customer).');
        if (!self::lepas($rsId, 'ditolak', $alasan, ['menunggu_admin'])) throw new RuntimeException('Pesanan ini sudah tidak menunggu konfirmasi.');
    }

    /** Batalkan pesanan (admin / customer), stok kembali. */
    public static function batalkan(int $rsId, string $alasan, bool $olehCustomer = false): void
    {
        $alasan = trim($alasan) !== '' ? trim($alasan) : ($olehCustomer ? 'Dibatalkan customer' : 'Dibatalkan admin');
        $boleh = $olehCustomer ? ['menunggu_admin', 'menunggu_bayar', 'dikeep'] : self::AKTIF;
        if ($olehCustomer) {
            $rs = self::find($rsId);
            $inv = $rs && (int)$rs['invoice_id'] > 0 ? InvoiceRepo::find((int)$rs['invoice_id']) : null;
            if ($inv && (float)$inv['paid'] > 0.5) throw new RuntimeException('Invoice ini sudah ada pembayaran masuk, jadi pesanan tidak bisa dibatalkan sendiri. Hubungi admin ya.');
        }
        if (!self::lepas($rsId, 'batal', $alasan, $boleh)) throw new RuntimeException('Pesanan ini tidak bisa dibatalkan lagi.');
    }

    /** Perpanjang batas bayar (menit dari SEKARANG). */
    public static function perpanjang(int $rsId, int $menit): void
    {
        if ($menit < 5 || $menit > 10080) throw new InvalidArgumentException('Perpanjangan antara 5 menit dan 7 hari.');
        $n = Db::update('rs_orders', ['expires_at' => date('Y-m-d H:i:s', time() + $menit * 60), 'updated_at' => Util::now()], "id = :id AND status = 'menunggu_bayar'", ['id' => $rsId]);
        if (!$n) throw new RuntimeException('Hanya pesanan "menunggu pembayaran" yang bisa diperpanjang.');
        Audit::log('rs_diperpanjang', 'rs_order', $rsId, null, ['menit' => $menit]);
    }

    /**
     * Lepas pesanan: status akhir, stok kembali, barisnya hilang dari invoice.
     * @param string[] $dariStatus status yang boleh dilepas
     * @param bool $dariInvoice true bila pemicunya invoice yang dibatalkan/dihapus (invoice tidak perlu dihitung ulang)
     * @return bool true bila benar-benar dilepas
     */
    public static function lepas(int $rsId, string $status, string $alasan, array $dariStatus = self::AKTIF, bool $dariInvoice = false): bool
    {
        return (bool)Db::transaction(function () use ($rsId, $status, $alasan, $dariStatus, $dariInvoice) {
            $rs = self::find($rsId);
            if (!$rs || !in_array($rs['status'], $dariStatus, true)) return false;
            $in = implode(',', array_fill(0, count($dariStatus), '?'));
            $n = Db::run("UPDATE rs_orders SET status = ?, batal_at = ?, batal_alasan = ?, expires_at = NULL, admin_batas = NULL, updated_at = ? WHERE id = ? AND status IN ($in)",
                array_merge([$status, Util::now(), mb_substr($alasan, 0, 255), Util::now(), $rsId], $dariStatus))->rowCount();
            if ($n < 1) return false;
            foreach (self::items($rsId) as $it) {
                if ((int)$it['batal'] === 1) continue;
                try { StokFisik::catat((int)$it['stok_id'], (int)$it['qty'], 'rs_lepas', ['ref_id' => $rsId, 'trip_id' => (int)$rs['trip_id'], 'catatan' => 'Pesanan ' . $rs['kode'] . ': ' . $alasan]); }
                catch (Throwable $e) { @error_log('ReadyStock::lepas stok: ' . $e->getMessage()); }
            }
            $invIds = array_map('intval', array_column(Db::all('SELECT DISTINCT invoice_id FROM orders WHERE rs_order_id = ? AND deleted_at IS NULL', [$rsId]), 'invoice_id'));
            Db::run('UPDATE orders SET deleted_at = ?, updated_at = ? WHERE rs_order_id = ? AND deleted_at IS NULL', [Util::now(), Util::now(), $rsId]);
            if ((int)$rs['invoice_id'] > 0 && !in_array((int)$rs['invoice_id'], $invIds, true)) $invIds[] = (int)$rs['invoice_id'];
            if (!$dariInvoice) foreach ($invIds as $invId) {
                InvoiceRepo::touchAfterChange($invId, 'Ready Stock ' . $rs['kode'] . ' dikeluarkan: ' . $alasan);
                // invoice mandiri yang jadi kosong & belum ada pembayaran: hapus saja supaya daftar invoice tidak berisi cangkang kosong
                if ($rs['mode'] === 'mandiri') {
                    $sisa = (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$invId], 0);
                    $bayar = (int)Db::val('SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$invId], 0);
                    if ($sisa === 0 && $bayar === 0) { try { InvoiceRepo::softDelete($invId, 'Pesanan Ready Stock ' . $rs['kode'] . ' ' . strtolower(self::STATUS[$status] ?? $status)); } catch (Throwable $e) { /* biarkan */ } }
                }
            }
            Audit::log('rs_' . $status, 'rs_order', $rsId, $rs, null, $alasan);
            return true;
        });
    }

    /** Invoice dibatalkan / dihapus: pesanan Ready Stock di dalamnya ikut dilepas (stok kembali). */
    public static function invoiceDibatalkan(int $invoiceId, string $alasan): void
    {
        foreach (Db::all('SELECT id FROM rs_orders WHERE invoice_id = ?', [$invoiceId]) as $r) {
            self::lepas((int)$r['id'], 'batal', 'Invoice dibatalkan/dihapus' . ($alasan !== '' ? ': ' . $alasan : ''), self::AKTIF, true);
        }
    }

    /** Invoice dipulihkan: pesanan yang ikut dilepas dicoba di-keep lagi bila stoknya masih ada. @return string[] pesan masalah */
    public static function invoiceDipulihkan(int $invoiceId): array
    {
        $masalah = [];
        // InvoiceRepo::restore menghidupkan barang yang terhapus pada detik yang sama; baris Ready Stock yang sebenarnya sudah dibatalkan / dihapus
        // sebelumnya (stoknya sudah kembali) harus tetap terhapus, kalau tidak tertagih padahal stoknya sudah dijual lagi.
        Db::run("UPDATE orders SET deleted_at = ?, updated_at = ? WHERE invoice_id = ? AND rs = 1 AND deleted_at IS NULL AND (
                    id IN (SELECT order_id FROM rs_items WHERE batal = 1)
                    OR rs_order_id IN (SELECT id FROM rs_orders WHERE status IN ('ditolak','kedaluwarsa','batal') AND NOT (status = 'batal' AND batal_alasan LIKE 'Invoice dibatalkan%')))",
            [Util::now(), Util::now(), $invoiceId]);
        foreach (Db::all("SELECT * FROM rs_orders WHERE invoice_id = ? AND status = 'batal' AND batal_alasan LIKE 'Invoice dibatalkan%'", [$invoiceId]) as $rs) {
            try {
                Db::transaction(function () use ($rs) {
                    $items = array_filter(self::items((int)$rs['id']), fn($i) => (int)$i['batal'] === 0);
                    foreach ($items as $it) {
                        $s = Db::first('SELECT * FROM stok_fisik WHERE id = ?' . Db::kunci(), [(int)$it['stok_id']]);
                        if (!$s || (int)$s['qty'] < (int)$it['qty']) throw new RuntimeException('Stok ' . $it['item_name'] . ' tidak cukup');
                    }
                    foreach ($items as $it) StokFisik::catat((int)$it['stok_id'], -(int)$it['qty'], 'rs_keep', ['ref_id' => (int)$rs['id'], 'catatan' => 'Invoice dipulihkan ' . $rs['kode']]);
                    // hanya baris yang masih aktif di pesanan (baris yang dulu dihapus satu per satu tetap terhapus)
                    Db::run('UPDATE orders SET deleted_at = NULL, updated_at = ? WHERE rs_order_id = ? AND invoice_id = ? AND id IN (SELECT order_id FROM rs_items WHERE rs_order_id = ? AND batal = 0)',
                        [Util::now(), (int)$rs['id'], (int)$rs['invoice_id'], (int)$rs['id']]);
                    $baru = ['status' => $rs['mode'] === 'trip' ? 'dikeep' : 'menunggu_bayar', 'batal_at' => null, 'batal_alasan' => '', 'updated_at' => Util::now()];
                    if ($rs['mode'] !== 'trip') $baru['expires_at'] = date('Y-m-d H:i:s', time() + self::bayarMenit() * 60);   // batas bayar dimulai lagi
                    Db::update('rs_orders', $baru, 'id = :id', ['id' => (int)$rs['id']]);
                });
            } catch (Throwable $e) {
                $masalah[] = 'Ready Stock ' . $rs['kode'] . ' tidak dipulihkan: ' . $e->getMessage() . '.';
                Db::run('UPDATE orders SET deleted_at = ?, updated_at = ? WHERE rs_order_id = ? AND deleted_at IS NULL', [Util::now(), Util::now(), (int)$rs['id']]);
            }
        }
        InvoiceRepo::recalc($invoiceId);
        if ($masalah) Audit::log('rs_pulih_gagal', 'invoice', $invoiceId, null, null, implode(' ', $masalah));
        return $masalah;
    }

    /** Satu baris Ready Stock dihapus lewat daftar Order: stok kembali, total pesanan menyesuaikan. (Invoice sudah dihitung oleh pemanggil.) */
    public static function barisDihapus(array $o, string $alasan = ''): void
    {
        $it = Db::first('SELECT * FROM rs_items WHERE order_id = ?', [(int)$o['id']]);
        if (!$it || (int)$it['batal'] === 1) return;
        $rs = self::find((int)$it['rs_order_id']);
        if (!$rs) return;
        Db::transaction(function () use ($it, $rs, $alasan) {
            Db::update('rs_items', ['batal' => 1], 'id = :id', ['id' => (int)$it['id']]);
            if (in_array($rs['status'], self::AKTIF, true)) {
                try { StokFisik::catat((int)$it['stok_id'], (int)$it['qty'], 'rs_lepas', ['ref_id' => (int)$rs['id'], 'catatan' => 'Baris dihapus dari pesanan ' . $rs['kode'] . ($alasan !== '' ? ': ' . $alasan : '')]); }
                catch (Throwable $e) { @error_log('ReadyStock::barisDihapus: ' . $e->getMessage()); }
            }
            self::hitungUlangTotal((int)$rs['id']);
        });
    }

    /** Pulihkan satu baris Ready Stock (Order › pulihkan). Gagal bila stok tidak cukup / pesanan sudah dibatalkan. */
    public static function pulihkanBaris(array $o): void
    {
        $it = Db::first('SELECT * FROM rs_items WHERE order_id = ?', [(int)$o['id']]);
        if (!$it) return;
        $rs = self::find((int)$it['rs_order_id']);
        if (!$rs || !in_array($rs['status'], self::AKTIF, true)) throw new RuntimeException('Pesanan Ready Stock ' . ($rs['kode'] ?? '') . ' sudah dibatalkan, jadi barisnya tidak bisa dipulihkan. Buat pesanan baru.');
        if ((int)$it['batal'] === 0) return;
        StokFisik::catat((int)$it['stok_id'], -(int)$it['qty'], 'rs_keep', ['ref_id' => (int)$rs['id'], 'catatan' => 'Baris dipulihkan ' . $rs['kode']]);   // gagal bila stok kurang
        Db::update('rs_items', ['batal' => 0], 'id = :id', ['id' => (int)$it['id']]);
        self::hitungUlangTotal((int)$rs['id']);
    }

    private static function hitungUlangTotal(int $rsId): void
    {
        $t = (float)Db::val('SELECT COALESCE(SUM(subtotal),0) FROM rs_items WHERE rs_order_id = ? AND batal = 0', [$rsId], 0);
        Db::update('rs_orders', ['total' => Util::idr($t), 'updated_at' => Util::now()], 'id = :id', ['id' => $rsId]);
        $ada = (int)Db::val('SELECT COUNT(*) FROM rs_items WHERE rs_order_id = ? AND batal = 0', [$rsId], 0);
        if ($ada === 0) Db::update('rs_orders', ['status' => 'batal', 'batal_at' => Util::now(), 'batal_alasan' => 'Semua barang dihapus dari pesanan', 'expires_at' => null, 'updated_at' => Util::now()],
            "id = :id AND status IN ('menunggu_admin','menunggu_bayar','dikeep','lunas')", ['id' => $rsId]);
    }

    // ------------------------------------------------------------------ sinkron dengan invoice & batas waktu

    /** Dipanggil dari InvoiceRepo::recalc: pesanan Ready Stock ikut berstatus lunas / belum sesuai invoicenya. */
    public static function selaraskanInvoice(array $inv): void
    {
        $id = (int)($inv['id'] ?? 0);
        if ($id <= 0) return;
        $rows = Db::all("SELECT id, status, mode FROM rs_orders WHERE invoice_id = ? AND status IN ('menunggu_bayar','dikeep','lunas')", [$id]);
        if (!$rows) return;
        $lunas = in_array((string)$inv['status'], ['lunas', 'lebih_bayar'], true) && (float)($inv['total'] ?? 0) > 0.5 && (float)($inv['balance'] ?? 0) <= 0.5 && empty($inv['deleted_at']);
        foreach ($rows as $r) {
            if ($lunas && $r['status'] !== 'lunas') Db::update('rs_orders', ['status' => 'lunas', 'lunas_at' => Util::now(), 'expires_at' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$r['id']]);
            elseif (!$lunas && $r['status'] === 'lunas') Db::update('rs_orders', ['status' => $r['mode'] === 'mandiri' ? 'menunggu_bayar' : 'dikeep', 'lunas_at' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$r['id']]);
        }
    }

    /**
     * Rapikan pesanan yang lewat batas waktu: menunggu admin > N jam, atau belum lunas lewat batas bayar. Dipanggil tiap ada kunjungan
     * ke etalase / admin Ready Stock (maksimal sekali per 45 detik). @return int jumlah pesanan yang hangus
     */
    public static function proses(bool $paksa = false): int
    {
        try {
            if (!$paksa) {
                $t = (int)Settings::get('rs_proses_at', '0');
                if ($t > time() - 45) return 0;
            }
            Settings::set('rs_proses_at', (string)time());
            $n = 0;
            foreach (Db::all("SELECT id FROM rs_orders WHERE status = 'menunggu_admin' AND admin_batas IS NOT NULL AND admin_batas < ?", [Util::now()]) as $r) {
                if (self::lepas((int)$r['id'], 'kedaluwarsa', 'Admin belum mengonfirmasi dalam ' . self::adminJam() . ' jam', ['menunggu_admin'])) $n++;
            }
            foreach (Db::all("SELECT r.id, r.invoice_id FROM rs_orders r WHERE r.status = 'menunggu_bayar' AND r.expires_at IS NOT NULL AND r.expires_at < ?", [Util::now()]) as $r) {
                $inv = InvoiceRepo::find((int)$r['invoice_id']);
                if ($inv && (float)$inv['balance'] <= 0.5 && (float)$inv['total'] > 0) { InvoiceRepo::recalc((int)$inv['id']); continue; }   // sudah lunas: statusnya disamakan
                // sudah ada uang masuk di invoice ini (DP / bayar sebagian / pesanan lain di invoice yang sama sudah lunas): jangan dihanguskan otomatis,
                // admin yang memutuskan (uang customer tidak boleh "hilang" bersama barangnya)
                if ($inv && (float)$inv['paid'] > 0.5) continue;
                if (self::lepas((int)$r['id'], 'kedaluwarsa', 'Batas waktu bayar (' . self::bayarMenit() . ' menit) lewat', ['menunggu_bayar'])) $n++;
            }
            return $n;
        } catch (Throwable $e) { @error_log('ReadyStock::proses: ' . $e->getMessage()); return 0; }
    }

    // ------------------------------------------------------------------ peminat ("kabari saya")

    public static function kabari(int $stokId, ?int $cid, string $wa, string $nama): bool
    {
        $s = self::produk($stokId);
        if (!$s) throw new RuntimeException('Barang tidak ditemukan.');
        $cust = $cid ? CustomerRepo::find($cid) : null;
        if ($cust) { $wa = $wa !== '' ? $wa : (string)$cust['wa']; $nama = $nama !== '' ? $nama : (string)$cust['invoice_name']; }
        $wa = Util::normPhone($wa);
        if (!Util::phoneValid($wa)) throw new InvalidArgumentException('Isi nomor WhatsApp yang aktif supaya bisa dikabari.');
        if (Db::val('SELECT COUNT(*) FROM rs_peminat WHERE stok_id = ? AND wa = ? AND diberi_tahu_at IS NULL', [$stokId, $wa], 0) > 0) return false;
        Db::insert('rs_peminat', ['stok_id' => $stokId, 'customer_id' => $cust ? (int)$cust['id'] : 0, 'nama' => mb_substr(trim($nama), 0, 150), 'wa' => $wa, 'created_at' => Util::now()]);
        return true;
    }

    /** Peminat yang barangnya sudah ready lagi dan belum dikabari. */
    public static function peminatSiap(): array
    {
        return Db::all("SELECT p.*, s.item_name, s.qty, s.satuan FROM rs_peminat p JOIN stok_fisik s ON s.id = p.stok_id
                        WHERE p.diberi_tahu_at IS NULL AND s.qty > 0 AND s.posting = 1 AND s.active = 1 ORDER BY p.stok_id, p.id LIMIT 300");
    }

    public static function jumlahPeminatSiap(): int
    {
        return (int)Db::val("SELECT COUNT(*) FROM rs_peminat p JOIN stok_fisik s ON s.id = p.stok_id WHERE p.diberi_tahu_at IS NULL AND s.qty > 0 AND s.posting = 1 AND s.active = 1", [], 0);
    }

    public static function tandaiDikabari(int $id): void
    {
        Db::update('rs_peminat', ['diberi_tahu_at' => Util::now()], 'id = :id AND diberi_tahu_at IS NULL', ['id' => $id]);
    }

    public static function jumlahPeminat(int $stokId): int
    {
        return (int)Db::val('SELECT COUNT(*) FROM rs_peminat WHERE stok_id = ? AND diberi_tahu_at IS NULL', [$stokId], 0);
    }

    // ------------------------------------------------------------------ angka admin

    public static function jumlahPerluTindakan(): int
    {
        return (int)Db::val("SELECT COUNT(*) FROM rs_orders WHERE status = 'menunggu_admin'", [], 0);
    }

    /**
     * Omzet Ready Stock untuk satu trip (dasar "highlight" di Dashboard & laporan trip). Dihitung dari baris order bertanda Ready Stock
     * pada invoice trip yang tidak dibatalkan — angka sama dengan yang masuk ke total invoice. Ini OMZET (harga jual), bukan laba.
     * @return array{omzet:float,baris:int,pcs:int,pesanan:int,customer:int,lunas:float}
     */
    public static function omzetTrip(int $tripId, ?string $from = null, ?string $to = null): array   // $tripId: 0 = pesanan mandiri (tanpa trip), -1 = semua trip + mandiri
    {
        $w = ["o.rs = 1", "o.deleted_at IS NULL", "o.takeout = 0", "i.deleted_at IS NULL", "i.status <> 'batal'"]; $a = [];
        if ($tripId >= 0) { $w[] = 'i.trip_id = ?'; $a[] = $tripId; }
        // sama seperti angka invoice di Dashboard: periode yang bersinggungan dengan rentang tanggal
        if ($from) { $w[] = 'p.end_date >= ?'; $a[] = $from; }
        if ($to)   { $w[] = 'p.start_date <= ?'; $a[] = $to; }
        $r = Db::first("SELECT COALESCE(SUM(o.subtotal),0) AS omzet, COUNT(*) AS baris, COALESCE(SUM(o.billed_qty),0) AS pcs,
                               COUNT(DISTINCT o.rs_order_id) AS pesanan, COUNT(DISTINCT o.customer_id) AS customer,
                               COALESCE(SUM(CASE WHEN i.balance <= 0.5 AND i.total > 0 THEN o.subtotal ELSE 0 END),0) AS lunas
                        FROM orders o JOIN invoices i ON i.id = o.invoice_id LEFT JOIN periods p ON p.id = i.period_id
                        WHERE " . implode(' AND ', $w), $a) ?: [];
        return ['omzet' => (float)($r['omzet'] ?? 0), 'baris' => (int)($r['baris'] ?? 0), 'pcs' => (int)($r['pcs'] ?? 0), 'pesanan' => (int)($r['pesanan'] ?? 0),
                'customer' => (int)($r['customer'] ?? 0), 'lunas' => (float)($r['lunas'] ?? 0)];
    }

    /** Daftar pesanan untuk admin menurut tab. */
    public static function daftar(string $tab, int $limit = 200): array
    {
        $w = match ($tab) {
            'admin'  => "r.status = 'menunggu_admin'",
            'bayar'  => "r.status = 'menunggu_bayar'",
            'jalan'  => "r.status IN ('dikeep','lunas')",
            'tutup'  => "r.status IN ('ditolak','kedaluwarsa','batal')",
            default  => '1=1',
        };
        $rows = Db::all("SELECT r.*, c.invoice_name, c.wa, i.number AS invoice_number, i.status AS invoice_status, i.balance AS invoice_balance, i.total AS invoice_total
                         FROM rs_orders r JOIN customers c ON c.id = r.customer_id LEFT JOIN invoices i ON i.id = r.invoice_id
                         WHERE $w ORDER BY r.id DESC LIMIT " . (int)$limit);
        foreach ($rows as &$r) $r['items'] = self::items((int)$r['id']);
        unset($r);
        return $rows;
    }

    public static function hitungTab(): array
    {
        $o = ['admin' => 0, 'bayar' => 0, 'jalan' => 0, 'tutup' => 0];
        foreach (Db::all('SELECT status, COUNT(*) AS n FROM rs_orders GROUP BY status') as $r) {
            $k = match ($r['status']) { 'menunggu_admin' => 'admin', 'menunggu_bayar' => 'bayar', 'dikeep', 'lunas' => 'jalan', default => 'tutup' };
            $o[$k] += (int)$r['n'];
        }
        return $o;
    }

    /** Teks "sisa waktu": "1 jam 12 menit", "5 menit", "lewat". */
    public static function sisaWaktu(?string $batas): string
    {
        if (!$batas) return '';
        $d = strtotime($batas) - time();
        if ($d <= 0) return 'lewat';
        $j = intdiv($d, 3600); $m = intdiv($d % 3600, 60);
        if ($j >= 24) return intdiv($j, 24) . ' hari ' . ($j % 24) . ' jam';
        return $j > 0 ? $j . ' jam ' . $m . ' menit' : max(1, $m) . ' menit';
    }
}
