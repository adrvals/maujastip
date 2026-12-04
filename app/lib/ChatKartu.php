<?php
/**
 * ChatKartu (v30) — kartu interaktif di dalam chat. Kartu hanya MENUNJUK data asli (invoice, produk Ready Stock, voucher,
 * request, bukti bayar, alamat, foto packing) lewat id-nya; isi & statusnya selalu dibaca ulang dari data asli saat ditampilkan,
 * jadi tidak ada data dobel dan status di chat selalu sama dengan di menu masing-masing.
 *
 * meta['kartu']: invoice | rs | voucher | request | bukti | alamat | foto_packing | resi | tagihan | status | order | paket | link
 */
class ChatKartu
{
    public const LABEL = [
        'invoice' => '🧾 Invoice', 'rs' => '🛍️ Ready Stock', 'voucher' => '🎁 Voucher', 'request' => '📝 Request barang',
        'bukti' => '💳 Bukti bayar', 'alamat' => '📍 Alamat pengiriman', 'foto_packing' => '📸 Foto packing', 'resi' => '📦 Resi',
        'tagihan' => '🧾 Tagihan', 'status' => '📋 Status pesanan', 'order' => '✅ Pesanan dicatat', 'paket' => '📦 Paket', 'link' => '🔗 Tautan',
    ];

    /** Teks ringkas (daftar chat, notifikasi, kutipan). */
    public static function ringkas(array $meta): string
    {
        $k = (string)($meta['kartu'] ?? '');
        $nama = (string)($meta['judul'] ?? ($meta['nama'] ?? ($meta['number'] ?? '')));
        $l = self::LABEL[$k] ?? '📎 Kartu';
        return $nama !== '' ? $l . ': ' . $nama : $l;
    }

    /**
     * Isi kartu terbaru dari data asli. $untuk 'cust' | 'admin'. Data yang bukan milik customer ini tidak pernah ditampilkan.
     */
    public static function segarkan(array $meta, string $untuk, int $cid, int $msgId = 0): array
    {
        $k = (string)($meta['kartu'] ?? '');
        if ($k === '') return $meta;
        try {
            switch ($k) {
                case 'invoice': return self::invoice($meta, $untuk, $cid);
                case 'rs': return self::rs($meta, $untuk);
                case 'voucher': return self::voucher($meta, $untuk, $cid);
                case 'request': return self::request($meta, $untuk, $cid);
                case 'bukti': return self::bukti($meta, $untuk, $cid);
                case 'alamat': return self::alamat($meta, $untuk, $cid);
                case 'foto_packing': return self::fotoPacking($meta, $untuk, $cid);
                case 'resi': return self::resi($meta, $untuk, $cid);
                case 'tagihan': return self::tagihan($meta, $untuk, $cid);
                case 'status': return self::status($meta, $untuk, $cid);
                case 'order': return self::order($meta, $untuk, $cid);
                case 'paket': return self::paket($meta, $untuk, $cid);
                case 'link': return ['kartu' => 'link', 'url' => self::urlAman((string)($meta['url'] ?? '')), 'label' => mb_substr((string)($meta['label'] ?? 'Buka'), 0, 40)];
            }
        } catch (Throwable $e) { @error_log('ChatKartu ' . $k . ': ' . $e->getMessage()); }
        return ['kartu' => $k, 'hilang' => true];
    }

    /** Hanya http(s) — kartu tautan pengumuman tidak boleh berisi javascript: dsb. */
    public static function urlAman(string $u): string
    {
        $u = trim($u);
        return preg_match('~^https?://~i', $u) ? mb_substr($u, 0, 500) : '';
    }

    private static function invMilik(int $invId, int $cid): ?array
    {
        if ($invId <= 0) return null;
        return Db::first("SELECT * FROM invoices WHERE id = ? AND customer_id = ? AND deleted_at IS NULL", [$invId, $cid]);
    }

    /** Ringkasan angka satu invoice (selalu dari kolom hasil hitung invoice — sama dengan invoice/PDF/gambar). */
    public static function angkaInvoice(array $i, string $untuk): array
    {
        $lunas = (float)$i['total'] > 0.5 && (float)$i['balance'] <= 0.5;
        return [
            'invoice_id' => (int)$i['id'], 'number' => (string)$i['number'], 'total' => Util::rp($i['total']), 'dibayar' => Util::rp($i['paid']),
            'sisa' => (float)$i['balance'] > 0.5 ? Util::rp($i['balance']) : '', 'sisa_n' => (float)$i['balance'] > 0.5 ? (float)$i['balance'] : 0,
            'lunas' => $lunas, 'batal' => (string)$i['status'] === 'batal', 'status' => Util::statusLabel((string)$i['status']),
            'url' => $untuk === 'admin' ? Util::url('invoices/view', ['id' => (int)$i['id']]) : Util::url('portal/invoice', ['id' => (int)$i['id']]),
            'bayar' => $untuk === 'admin' ? '' : Util::url('portal/invoice', ['id' => (int)$i['id']]) . '#bayar',
        ];
    }

    private static function invoice(array $m, string $untuk, int $cid): array
    {
        $i = self::invMilik((int)($m['invoice_id'] ?? 0), $cid);
        if (!$i) return ['kartu' => 'invoice', 'hilang' => true, 'number' => (string)($m['number'] ?? '')];
        $trip = (int)$i['trip_id'] ? (string)Db::val('SELECT name FROM trips WHERE id = ?', [(int)$i['trip_id']], '') : '';
        return ['kartu' => 'invoice', 'trip' => $trip] + self::angkaInvoice($i, $untuk);
    }

    private static function rs(array $m, string $untuk): array
    {
        $id = (int)($m['stok_id'] ?? 0);
        $s = Db::first('SELECT * FROM stok_fisik WHERE id = ?', [$id]);
        if (!$s) return ['kartu' => 'rs', 'hilang' => true, 'nama' => (string)($m['nama'] ?? '')];
        $dijual = (int)$s['posting'] === 1 && (int)$s['active'] === 1 && (float)$s['harga'] > 0;
        $h = ReadyStock::harga($s);
        return [
            'kartu' => 'rs', 'stok_id' => $id, 'nama' => (string)$s['item_name'], 'harga' => Util::rp($h['harga']), 'coret' => $h['coret'] > 0 ? Util::rp($h['coret']) : '',
            'satuan' => ReadyStock::satuanTeks($s), 'stok' => $dijual ? max(0, (int)$s['qty']) : 0, 'dijual' => $dijual && ReadyStock::aktif(),
            'foto' => (string)$s['photo'] !== '' ? Util::asset((string)$s['photo']) : '',
            'url' => $untuk === 'admin' ? Util::url('stoklebih/fisik', ['q' => (string)$s['item_name']]) : Util::url('rs/produk', ['id' => $id]),
            'beli' => $untuk === 'admin' ? '' : Util::url('rs/tambah'),
        ];
    }

    private static function voucher(array $m, string $untuk, int $cid): array
    {
        $v = Voucher::find((int)($m['voucher_id'] ?? 0));
        if (!$v) return ['kartu' => 'voucher', 'hilang' => true];
        $klaim = Db::first('SELECT status, invoice_id FROM voucher_claims WHERE voucher_id = ? AND customer_id = ?', [(int)$v['id'], $cid]);
        $alasan = $klaim ? null : Voucher::alasanTidakBisaKlaim($v, $cid);
        return [
            'kartu' => 'voucher', 'voucher_id' => (int)$v['id'], 'judul' => (string)$v['name'], 'nilai' => Voucher::nilaiSingkat($v),
            'syarat' => Voucher::syarat($v), 'berlaku' => !empty($v['selesai']) ? 'Berlaku s/d ' . Util::fmtDate((string)$v['selesai']) : '',
            'pesan' => mb_substr((string)($m['pesan'] ?? ''), 0, 300),
            'diklaim' => (bool)$klaim, 'bisa' => !$klaim && $alasan === null, 'alasan' => $klaim ? '' : (string)$alasan,
            'url' => $untuk === 'admin' ? Util::url('voucher/form', ['id' => (int)$v['id']]) : '',
        ];
    }

    private static function request(array $m, string $untuk, int $cid): array
    {
        $r = Db::first('SELECT * FROM customer_requests WHERE id = ?', [(int)($m['request_id'] ?? 0)]);
        if (!$r || ((int)$r['customer_id'] !== $cid && $untuk !== 'admin')) return ['kartu' => 'request', 'hilang' => true];
        $st = (string)$r['status'];
        $label = RequestRepo::STATUS[$st] ?? $st;
        if ($untuk === 'cust') $label = ['baru' => 'Diterima admin', 'followup' => 'Sedang ditanyakan', 'dicari' => 'Sedang dicari', 'ada' => 'Ada ✓', 'tidak_ada' => 'Tidak tersedia'][$st] ?? $label;
        $fotosReq = array_map(fn($p) => Util::asset($p), RequestRepo::daftarFoto($r));
        return [
            'kartu' => 'request', 'request_id' => (int)$r['id'], 'nama' => (string)$r['item_name'], 'status' => $st, 'label' => $label,
            'catatan' => mb_substr((string)$r['notes'], 0, 200), 'foto' => $fotosReq[0] ?? '', 'foto_daftar' => $fotosReq,
            'harga' => (float)$r['price'] > 0 ? Util::rp($r['price']) : '', 'qty' => (int)$r['qty'],
            'url' => $untuk === 'admin' ? Util::url('requests', ['q' => (string)$r['item_name']]) : '',
        ];
    }

    private static function bukti(array $m, string $untuk, int $cid): array
    {
        $p = BuktiBayar::find((int)($m['bukti_id'] ?? 0));
        if (!$p || (int)$p['customer_id'] !== $cid) return ['kartu' => 'bukti', 'hilang' => true];
        $st = (string)$p['status'];
        $no = (int)$p['invoice_id'] ? (string)Db::val('SELECT number FROM invoices WHERE id = ?', [(int)$p['invoice_id']], '') : '';
        return [
            'kartu' => 'bukti', 'bukti_id' => (int)$p['id'], 'nominal' => Util::rp($p['amount']), 'number' => $no, 'status' => $st,
            'label' => $untuk === 'admin' ? (BuktiBayar::STATUS[$st] ?? $st) : (BuktiBayar::STATUS_CUSTOMER[$st] ?? $st),
            'ok' => in_array($st, ['diakui', 'disetujui'], true), 'tolak' => $st === 'ditolak', 'alasan' => $st === 'ditolak' ? (string)$p['reject_reason'] : '',
            'url' => $untuk === 'admin' ? Util::url('bukti', ['id' => (int)$p['id']]) : '',
        ];
    }

    private static function alamat(array $m, string $untuk, int $cid): array
    {
        $c = CustomerRepo::find($cid) ?: [];
        $kurang = $c ? PortalAkun::kurangUntukKirim($c) : [];
        return ['kartu' => 'alamat', 'lengkap' => !$kurang, 'kurang' => array_values($kurang), 'pesan' => mb_substr((string)($m['pesan'] ?? ''), 0, 300)];
    }

    private static function fotoPacking(array $m, string $untuk, int $cid): array
    {
        $i = self::invMilik((int)($m['invoice_id'] ?? 0), $cid);
        if (!$i) return ['kartu' => 'foto_packing', 'hilang' => true];
        $foto = array_map(fn($f) => ['url' => Util::asset((string)$f['photo']), 'ket' => (string)$f['caption']] + ($untuk === 'admin' ? ['oleh' => (string)$f['created_by'], 'jam' => Util::fmtDateTime((string)$f['created_at'])] : []),
            PackingFoto::untukInvoice((int)$i['id']));
        return ['kartu' => 'foto_packing', 'invoice_id' => (int)$i['id'], 'number' => (string)$i['number'], 'foto' => array_slice($foto, 0, 12), 'jumlah' => count($foto)];
    }

    /** Invoice customer yang "aktif" (belum batal), terbaru dulu. */
    public static function invoiceAktif(int $cid, int $batas = 3): array
    {
        return Db::all("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT " . max(1, $batas), [$cid]);
    }

    private static function idsDari(array $m, int $cid, int $batas = 3): array
    {
        $ids = array_values(array_filter(array_map('intval', (array)($m['invoice_ids'] ?? []))));
        if ($ids) return Db::all('SELECT * FROM invoices WHERE customer_id = ? AND deleted_at IS NULL AND id IN (' . implode(',', $ids) . ') ORDER BY id DESC', [$cid]);
        return self::invoiceAktif($cid, $batas);
    }

    private static function resi(array $m, string $untuk, int $cid): array
    {
        $daftar = [];
        foreach (self::idsDari($m, $cid) as $i) {
            $r = [];
            foreach (Resi::untukInvoice((int)$i['id']) as [$kurir, $no]) { [$u, $kode] = Resi::lacak((string)$kurir, (string)$no); $r[] = ['kurir' => $kurir, 'no' => $no, 'lacak' => $u, 'jnt' => $kode === 'J&T']; }
            $daftar[] = ['invoice_id' => (int)$i['id'], 'number' => (string)$i['number'], 'resi' => $r, 'kirim' => CaraKirim::teksStatus($i, $r !== []),
                         'diterima' => !empty($i['diterima_at']), 'bisa_terima' => empty($i['diterima_at']) && ($r !== [] || CaraKirim::sudahDiserahkan($i)),
                         'tanpa_resi' => KirimRepo::punya((string)($i['ship_method'] ?? ''), 'ambil')];
        }
        return ['kartu' => 'resi', 'invoice' => $daftar];
    }

    private static function tagihan(array $m, string $untuk, int $cid): array
    {
        $daftar = array_map(fn($i) => self::angkaInvoice($i, $untuk), self::idsDari($m, $cid));
        return ['kartu' => 'tagihan', 'invoice' => $daftar];
    }

    private static function status(array $m, string $untuk, int $cid): array
    {
        $daftar = [];
        foreach (self::idsDari($m, $cid) as $i) {
            $o = Db::first("SELECT COUNT(*) n, SUM(CASE WHEN tidak_ada = 1 OR status = 'kosong' THEN 1 ELSE 0 END) kosong,
                                   SUM(CASE WHEN bought_at IS NOT NULL OR status IN ('ada','kurang') THEN 1 ELSE 0 END) beli,
                                   SUM(CASE WHEN prepared_at IS NOT NULL THEN 1 ELSE 0 END) siap
                            FROM orders WHERE invoice_id = ? AND deleted_at IS NULL AND takeout = 0", [(int)$i['id']]) ?: [];
            $n = (int)($o['n'] ?? 0);
            $daftar[] = ['invoice_id' => (int)$i['id'], 'number' => (string)$i['number'], 'barang' => $n, 'dibeli' => (int)($o['beli'] ?? 0), 'kosong' => (int)($o['kosong'] ?? 0),
                         'disiapkan' => (int)($o['siap'] ?? 0), 'kirim' => CaraKirim::teksStatus($i, Resi::untukInvoice((int)$i['id']) !== []),
                         'url' => $untuk === 'admin' ? Util::url('invoices/view', ['id' => (int)$i['id']]) : Util::url('portal/invoice', ['id' => (int)$i['id']])];
        }
        return ['kartu' => 'status', 'invoice' => $daftar];
    }

    private static function order(array $m, string $untuk, int $cid): array
    {
        $o = Db::first('SELECT o.*, i.number FROM orders o LEFT JOIN invoices i ON i.id = o.invoice_id WHERE o.id = ? AND o.customer_id = ?', [(int)($m['order_id'] ?? 0), $cid]);
        if (!$o) return ['kartu' => 'order', 'hilang' => true, 'nama' => (string)($m['nama'] ?? '')];
        return ['kartu' => 'order', 'order_id' => (int)$o['id'], 'nama' => (string)$o['item_name'], 'qty' => (int)$o['qty'], 'harga' => Util::rp($o['unit_price']),
                'number' => (string)($o['number'] ?? ''), 'dihapus' => !empty($o['deleted_at']),
                'url' => $untuk === 'admin' ? Util::url('invoices/view', ['id' => (int)$o['invoice_id']]) : ((int)$o['invoice_id'] ? Util::url('portal/invoice', ['id' => (int)$o['invoice_id']]) : '')];
    }

    private static function paket(array $m, string $untuk, int $cid): array
    {
        $i = self::invMilik((int)($m['invoice_id'] ?? 0), $cid);
        if (!$i) return ['kartu' => 'paket', 'hilang' => true];
        return ['kartu' => 'paket', 'invoice_id' => (int)$i['id'], 'number' => (string)$i['number'], 'diterima' => !empty($i['diterima_at']),
                'diterima_at' => !empty($i['diterima_at']) ? Util::fmtDateTime((string)$i['diterima_at']) : ''];
    }

    /** #28 Foto packing di samping kartu komplain (rusak / kurang / tidak sesuai) — untuk admin. */
    public static function fotoPackingKomplain(int $cid): array
    {
        $out = [];
        $ids = [];
        foreach (Db::all("SELECT invoice_id, kategori FROM chat_tanya WHERE customer_id = ? AND status = 'buka' ORDER BY id DESC LIMIT 10", [$cid]) as $q) {
            if (in_array((string)$q['kategori'], Chat::KATEGORI_KIRIM, true)) $ids[(int)$q['invoice_id']] = true;
        }
        if (!$ids) return [];
        $foto = PackingFoto::untukBanyakInvoice(array_keys($ids));
        foreach (array_keys($ids) as $iid) {
            $no = (string)Db::val('SELECT number FROM invoices WHERE id = ?', [$iid], '');
            $out[] = ['invoice_id' => $iid, 'number' => $no,
                      'foto' => array_map(fn($f) => ['url' => Util::asset((string)$f['photo']), 'oleh' => (string)$f['created_by'], 'jam' => Util::fmtDateTime((string)$f['created_at']), 'ket' => (string)$f['caption']], $foto[$iid] ?? [])];
        }
        return $out;
    }
}
