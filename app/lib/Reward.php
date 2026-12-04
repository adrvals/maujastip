<?php
/**
 * Reward (v1.7.4) — peringkat customer untuk hadiah/voucher. Hanya MEMBACA data; tidak mengubah apa pun.
 *
 * Nilai yang dihitung = NILAI BARANG saja (qty tertagih × harga), tanpa ongkir, biaya tambahan, diskon, atau voucher.
 * Barang yang di-takeout atau kosong tidak dihitung (sama dengan cara invoice menghitung total barang).
 * Invoice yang dibatalkan/dihapus tidak dihitung.
 *
 * Tiga peringkat:
 *   trip    invoice (atau customer) dengan nilai barang terbesar dalam satu trip
 *   rentang nilai barang terbesar yang DIINPUT pada rentang tanggal bebas (tanggal input admin = orders.created_at)
 *   duluan  siapa yang LEBIH DULU (menurut waktu input admin) mencapai nominal tertentu dalam satu trip
 *
 * Seri (waktu input sama persis, mis. hasil tempel massal) diurutkan menurut urutan baris saat dimasukkan (id order).
 */
class Reward
{
    public const LIMIT = [10, 25, 50, 100];

    public static function limit($v): int { $v = (int)$v; return in_array($v, self::LIMIT, true) ? $v : 10; }

    private static function lunasSql(bool $hanyaLunas): string
    {
        return $hanyaLunas ? " AND i.status IN ('lunas','lebih_bayar')" : '';
    }

    /** Nilai barang satu baris order (sama dengan perhitungan invoice). */
    public static function nilai(array $o): float
    {
        return Util::idr(InvoiceRepo::billedQty($o) * (float)$o['unit_price']);
    }

    /**
     * Peringkat nilai barang terbesar dalam satu trip.
     * @param bool $gabung true = jumlahkan semua invoice customer yang sama (mis. beberapa periode dalam satu trip)
     * @return list<array> [customer_id, nama, wa, nilai, invoice(daftar nomor), jumlah_invoice, status]
     */
    public static function perTrip(int $tripId, bool $gabung = false, bool $hanyaLunas = false): array
    {
        if ($tripId <= 0) return [];
        $rows = Db::all("SELECT i.id, i.number, i.customer_id, i.item_total, i.status, c.invoice_name, c.wa
                         FROM invoices i JOIN customers c ON c.id = i.customer_id
                         WHERE i.trip_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL AND i.item_total > 0" . self::lunasSql($hanyaLunas) . "
                         ORDER BY i.item_total DESC, i.id ASC", [$tripId]);
        return self::susun(array_map(fn($r) => ['customer_id' => (int)$r['customer_id'], 'nama' => $r['invoice_name'], 'wa' => $r['wa'],
            'nilai' => (float)$r['item_total'], 'nomor' => $r['number'], 'invoice_id' => (int)$r['id'], 'status' => $r['status']], $rows), $gabung);
    }

    /**
     * Peringkat nilai barang yang diinput pada rentang tanggal (tanggal input admin), semua trip atau satu trip.
     */
    public static function perRentang(string $dari, string $sampai, int $tripId = 0, bool $gabung = false, bool $hanyaLunas = false): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) return [];
        if ($dari > $sampai) [$dari, $sampai] = [$sampai, $dari];
        $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', 'o.deleted_at IS NULL', 'o.created_at >= ?', 'o.created_at <= ?'];
        $a = [$dari . ' 00:00:00', $sampai . ' 23:59:59'];
        if ($tripId > 0) { $w[] = 'i.trip_id = ?'; $a[] = $tripId; }
        $orders = Db::all("SELECT o.id, o.invoice_id, o.customer_id, o.qty, o.unit_price, o.status, o.qty_available, o.takeout,
                                  i.number, i.status AS inv_status, c.invoice_name, c.wa
                           FROM orders o JOIN invoices i ON i.id = o.invoice_id JOIN customers c ON c.id = o.customer_id
                           WHERE " . implode(' AND ', $w) . self::lunasSql($hanyaLunas) . " ORDER BY o.id ASC", $a);
        $per = [];
        foreach ($orders as $o) {
            $n = self::nilai($o);
            if ($n <= 0) continue;
            $k = (int)$o['invoice_id'];
            if (!isset($per[$k])) $per[$k] = ['customer_id' => (int)$o['customer_id'], 'nama' => $o['invoice_name'], 'wa' => $o['wa'], 'nilai' => 0.0,
                'nomor' => $o['number'], 'invoice_id' => $k, 'status' => $o['inv_status']];
            $per[$k]['nilai'] += $n;
        }
        $list = array_values($per);
        usort($list, fn($x, $y) => [$y['nilai'], $x['invoice_id']] <=> [$x['nilai'], $y['invoice_id']]);
        return self::susun($list, $gabung);
    }

    /** Gabungkan per customer bila diminta, lalu urutkan & beri peringkat. */
    private static function susun(array $baris, bool $gabung): array
    {
        if ($gabung) {
            $g = [];
            foreach ($baris as $b) {
                $k = $b['customer_id'];
                if (!isset($g[$k])) { $g[$k] = $b; $g[$k]['nomor'] = []; $g[$k]['nilai'] = 0.0; $g[$k]['jumlah'] = 0; }
                $g[$k]['nilai'] += $b['nilai']; $g[$k]['nomor'][] = $b['nomor']; $g[$k]['jumlah']++;
            }
            foreach ($g as &$x) $x['nomor'] = implode(', ', $x['nomor']);
            unset($x);
            $baris = array_values($g);
            usort($baris, fn($x, $y) => [$y['nilai'], $x['customer_id']] <=> [$x['nilai'], $y['customer_id']]);
        } else {
            foreach ($baris as &$x) $x['jumlah'] = 1;
            unset($x);
        }
        $no = 0;
        foreach ($baris as &$x) $x['rank'] = ++$no;
        unset($x);
        return $baris;
    }

    /**
     * Siapa yang lebih dulu mencapai nominal dalam satu trip, menurut waktu input admin.
     * Nilai tiap customer dijumlahkan berurutan (waktu input, lalu urutan baris); baris yang membuat jumlahnya
     * mencapai nominal itulah "saat tercapai".
     * @return list<array> rank, customer_id, nama, wa, tercapai (datetime), barang, jumlah_saat_itu, total_kini
     */
    public static function duluan(int $tripId, float $nominal): array
    {
        if ($tripId <= 0 || $nominal <= 0) return [];
        $orders = Db::all("SELECT o.id, o.customer_id, o.item_name, o.qty, o.unit_price, o.status, o.qty_available, o.takeout, o.created_at,
                                  c.invoice_name, c.wa
                           FROM orders o JOIN invoices i ON i.id = o.invoice_id JOIN customers c ON c.id = o.customer_id
                           WHERE i.trip_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL AND o.deleted_at IS NULL
                           ORDER BY o.created_at ASC, o.id ASC", [$tripId]);
        $cum = []; $capai = []; $kini = [];
        foreach ($orders as $o) {
            $n = self::nilai($o);
            if ($n <= 0) continue;
            $cid = (int)$o['customer_id'];
            $cum[$cid] = ($cum[$cid] ?? 0.0) + $n;
            $kini[$cid] = $cum[$cid];
            if (!isset($capai[$cid]) && $cum[$cid] + 0.5 >= $nominal) {
                $capai[$cid] = ['customer_id' => $cid, 'nama' => $o['invoice_name'], 'wa' => $o['wa'], 'tercapai' => $o['created_at'],
                    'barang' => $o['item_name'], 'jumlah_saat_itu' => $cum[$cid], 'order_id' => (int)$o['id']];
            }
        }
        $list = array_values($capai);   // sudah berurutan menurut waktu tercapai (urutan pemrosesan)
        $no = 0;
        foreach ($list as &$x) { $x['rank'] = ++$no; $x['total_kini'] = $kini[$x['customer_id']]; }
        unset($x);
        return $list;
    }

    /** Parse daftar nominal "500000, 1.000.000" → [500000.0, 1000000.0] (maksimal 5, unik, naik). */
    public static function nominalDaftar(string $s): array
    {
        $out = [];
        // v1.7.8 (audit): "1,000,000" / "500,000" (koma sebagai pemisah ribuan) dibaca sebagai satu angka, bukan dipecah jadi 1, 0, 0
        $s = preg_replace('/(?<=\d),(?=\d{3}(?!\d))/', '', $s);
        foreach (preg_split('/[;,\n]+/', $s) as $p) {
            $v = Util::idr(Util::parseNum(trim($p)));
            if ($v > 0) $out[(string)$v] = $v;
        }
        $out = array_values($out); sort($out);
        return array_slice($out, 0, 5);
    }
}
