<?php
/** ShipmentRepo - data pengiriman per invoice (mendukung multi-paket / split alamat per invoice) & ekspor J&T. */
class ShipmentRepo
{
    public const METHODS = [
        'jnt'     => 'J&T Express',
        'paxel'   => 'Paxel',
        'ojek'    => 'Ojek instan',
        'ambil'   => 'Ambil sendiri',
        'shopee'  => 'Shopee (Resi Otomatis)',
        'lainnya' => 'Lainnya',
    ];
    public const STATUSES = [
        'draft'      => 'Belum Lengkap',
        'siap_kirim' => 'Siap Kirim',
        'dikirim'    => 'Sudah Dikirim',
        'selesai'    => 'Selesai',
        'batal'      => 'Dibatalkan',
    ];

    public static function forInvoice(int $invoiceId): ?array
    {
        return Db::first("SELECT * FROM shipments WHERE invoice_id = ? AND status <> 'batal' ORDER BY id DESC LIMIT 1", [$invoiceId]);
    }

    /** v29: pengiriman aktif milik invoice untuk metode tertentu (jnt / paxel / ojek). */
    public static function forInvoiceMethod(int $invoiceId, string $method): ?array
    {
        return Db::first("SELECT * FROM shipments WHERE invoice_id = ? AND method = ? AND status <> 'batal' ORDER BY id DESC LIMIT 1", [$invoiceId, $method]);
    }

    /** v31: seluruh baris pengiriman aktif milik 1 invoice (mendukung multi-alamat / split metode kirim). */
    public static function semuaUntukInvoice(int $invoiceId): array
    {
        return Db::all("SELECT * FROM shipments WHERE invoice_id = ? AND status <> 'batal' ORDER BY id ASC", [$invoiceId]);
    }

    public static function ensureForInvoice(int $invoiceId, string $method = 'jnt'): int
    {
        $ex = self::forInvoiceMethod($invoiceId, $method);
        if ($ex) return (int)$ex['id'];
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $c = CustomerRepo::find((int)$inv['customer_id']);
        $jmlBarang = (int)Db::val('SELECT COALESCE(SUM(CASE WHEN takeout = 1 THEN 0 ELSE COALESCE(billed_qty, qty, 0) END), 0) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$invoiceId], 0);
        $now = Util::now();

        $prov = (string)($c['province'] ?? '');
        $kota = (string)($c['city'] ?? '');
        $kec  = (string)($c['district'] ?? '');
        if ($method === 'jnt' && ($prov !== '' || $kota !== '' || $kec !== '')) {
            $area = JntArea::resolve($prov, $kota, $kec);
            if ($area['valid']) {
                $prov = $area['province'];
                $kota = $area['city'];
                $kec  = $area['district'];
            }
        }
        $beratDef = max(0.5, (float)Settings::get('jnt_default_weight', 1));
        $katDef   = JntArea::normalkanKategori((string)Settings::get('jnt_default_category', 'MAKANAN LAINNYA'), $invoiceId);

        return Db::insert('shipments', [
            'invoice_id'     => $invoiceId,
            'customer_id'    => (int)$inv['customer_id'],
            'method'         => $method,
            'recipient_name' => ($c['real_name'] ?: $c['invoice_name']) ?? '',
            'wa'             => $c['wa'] ?? '',
            'address'        => $c['address'] ?? '',
            'province'       => $prov,
            'city'           => $kota,
            'district'       => $kec,
            'subdistrict'    => $c['subdistrict'] ?? '',
            'postal'         => $c['postal'] ?? '',
            'packages'       => 1,
            'weight'         => $beratDef,
            'goods_name'     => 'Barang Titipan' . ($jmlBarang > 0 ? " ($jmlBarang pcs)" : ''),
            'goods_category' => $katDef,
            'goods_value'    => (float)$inv['total'],
            'cod'            => 0,
            'service'        => $method === 'jnt' ? Jnt::normalkanLayanan(Settings::get('jnt_default_service', 'EZ')) : '',
            'shipping_fee'   => (float)$inv['extra_fee'],
            'other_fee'      => 0,
            'insurance'      => '',
            'notes'          => $method === 'lainnya' ? (string)$inv['ship_note'] : '',
            'awb'            => '',
            'status'         => !empty($c['address']) && !empty($c['real_name']) ? 'siap_kirim' : 'draft',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
    }

    /**
     * v31: Tambah paket / tujuan pengiriman tambahan pada 1 invoice (untuk split kiriman ke beberapa alamat / beberapa resi).
     */
    public static function tambahSlot(int $invoiceId, array $in): int
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $c = CustomerRepo::find((int)$inv['customer_id']) ?: [];
        $method = isset(self::METHODS[$in['method'] ?? '']) ? (string)$in['method'] : 'jnt';
        $penerima = trim((string)($in['recipient_name'] ?? '')) ?: (string)(($c['real_name'] ?? '') ?: ($c['invoice_name'] ?? ''));
        $wa = Util::normPhone((string)($in['wa'] ?? ($c['wa'] ?? '')));
        $alamat = trim((string)($in['address'] ?? ($c['address'] ?? '')));
        $kota = trim((string)($in['city'] ?? ($c['city'] ?? '')));
        $kec = trim((string)($in['district'] ?? ($c['district'] ?? '')));
        $prov = trim((string)($in['province'] ?? ($c['province'] ?? '')));
        if ($method === 'jnt' && ($prov !== '' || $kota !== '' || $kec !== '')) {
            $area = JntArea::resolve($prov, $kota, $kec);
            if ($area['valid']) {
                $prov = $area['province'];
                $kota = $area['city'];
                $kec  = $area['district'];
            }
        }
        $catatan = trim((string)($in['notes'] ?? ''));
        $resi = trim((string)($in['awb'] ?? ''));
        if ($resi !== '') KirimRepo::cekResiDobel($invoiceId, $resi);
        $now = Util::now();

        $beratDef = max(0.5, (float)($in['weight'] ?? Settings::get('jnt_default_weight', 1)));
        $katDef   = JntArea::normalkanKategori((string)($in['goods_category'] ?? ''), $invoiceId);

        // Pastikan metode tercatat di invoices.ship_method
        if (!KirimRepo::punya((string)$inv['ship_method'], $method) && isset(KirimRepo::METODE[$method])) {
            KirimRepo::atur($invoiceId, $method, true);
        }

        $id = Db::insert('shipments', [
            'invoice_id'     => $invoiceId,
            'customer_id'    => (int)$inv['customer_id'],
            'method'         => $method,
            'recipient_name' => $penerima,
            'wa'             => $wa,
            'address'        => $alamat,
            'province'       => $prov,
            'city'           => $kota,
            'district'       => $kec,
            'subdistrict'    => trim((string)($in['subdistrict'] ?? ($c['subdistrict'] ?? ''))),
            'postal'         => trim((string)($in['postal'] ?? ($c['postal'] ?? ''))),
            'packages'       => max(1, (int)($in['packages'] ?? 1)),
            'weight'         => $beratDef,
            'goods_name'     => trim((string)($in['goods_name'] ?? 'Barang Titipan')),
            'goods_category' => $katDef,
            'goods_value'    => (float)$inv['total'],
            'cod'            => 0,
            'service'        => $method === 'jnt' ? Jnt::normalkanLayanan(Settings::get('jnt_default_service', 'EZ')) : '',
            'shipping_fee'   => 0,
            'other_fee'      => 0,
            'insurance'      => '',
            'notes'          => $catatan,
            'awb'            => $resi,
            'status'         => $alamat !== '' ? 'siap_kirim' : 'draft',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        Audit::log('shipment_split_tambah', 'shipment', $id, null, ['invoice_id' => $invoiceId, 'method' => $method, 'recipient' => $penerima]);
        return $id;
    }

    /** Alias untuk tambahSlot (dipakai modul invoices & kirim). */
    public static function tambahPaketSplit(int $invoiceId, array $in): int
    {
        return self::tambahSlot($invoiceId, $in);
    }

    /** Hapus / batalkan paket split tambahan pada invoice. */
    public static function hapusPaketSplit(int $shipmentId): void
    {
        $row = Db::first('SELECT * FROM shipments WHERE id = ?', [$shipmentId]);
        if (!$row) throw new RuntimeException('Data pengiriman tidak ditemukan.');
        if (!empty($row['awb']) && ($row['status'] ?? '') === 'dikirim') {
            throw new RuntimeException('Paket ini sudah dikirim dan memiliki resi aktif.');
        }
        Db::update('shipments', ['status' => 'batal', 'updated_at' => Util::now()], 'id = :id', ['id' => $shipmentId]);
        Audit::log('shipment_split_hapus', 'shipment', $shipmentId, $row, ['status' => 'batal']);
    }

    /** Batalkan draft pengiriman saat invoice dibatalkan / dihapus. */
    public static function batalkanDraft(int $invoiceId): void
    {
        Db::run("UPDATE shipments SET status = 'batal', updated_at = ? WHERE invoice_id = ? AND status IN ('draft','siap_kirim') AND (awb IS NULL OR awb = '')", [Util::now(), $invoiceId]);
    }

    /** Segarkan nilai barang & jumlah pcs pada draft pengiriman saat invoice dihitung ulang. */
    public static function segarkanDraft(int $invoiceId, float $total, int $pcsKirim): void
    {
        $namaBrg = 'Barang Titipan' . ($pcsKirim > 0 ? " ($pcsKirim pcs)" : '');
        Db::run("UPDATE shipments SET goods_value = ?, goods_name = CASE WHEN goods_name LIKE 'Barang Titipan%' OR goods_name = '' OR goods_name IS NULL THEN ? ELSE goods_name END, updated_at = ? WHERE invoice_id = ? AND status IN ('draft','siap_kirim') AND (exported_at IS NULL)", [$total, $namaBrg, Util::now(), $invoiceId]);
    }

    public static function update(int $id, array $in): void
    {
        $old = Db::first('SELECT * FROM shipments WHERE id = ?', [$id]);
        if (!$old) return;
        $fields = ['method','recipient_name','wa','address','province','city','district','subdistrict','postal',
                   'packages','weight','goods_name','goods_category','goods_value','cod','service','shipping_fee',
                   'other_fee','insurance','notes','awb','status'];
        $upd = ['updated_at' => Util::now()];
        foreach ($fields as $f) {
            if (array_key_exists($f, $in)) {
                $v = $in[$f];
                if (in_array($f, ['goods_value','cod','shipping_fee','other_fee'], true)) $v = Util::parseHarga($v);
                elseif ($f === 'weight') $v = max(0.1, (float)str_replace(',', '.', (string)$v));
                elseif ($f === 'packages') $v = max(1, (int)$v);
                elseif ($f === 'wa') $v = Util::normPhone((string)$v);
                else $v = trim((string)$v);
                $upd[$f] = $v;
            }
        }
        // Bila metode J&T dan ada pembaruan area atau kategori, pastikan ternormalisasi ke standar J&T
        $metodeAktif = (string)($upd['method'] ?? $old['method']);
        if ($metodeAktif === 'jnt') {
            if (isset($upd['province']) || isset($upd['city']) || isset($upd['district'])) {
                $p = (string)($upd['province'] ?? $old['province']);
                $k = (string)($upd['city'] ?? $old['city']);
                $d = (string)($upd['district'] ?? $old['district']);
                $area = JntArea::resolve($p, $k, $d);
                if ($area['valid']) {
                    $upd['province'] = $area['province'];
                    $upd['city']     = $area['city'];
                    $upd['district'] = $area['district'];
                }
            }
            if (isset($upd['goods_category'])) {
                $upd['goods_category'] = JntArea::normalkanKategori((string)$upd['goods_category'], (int)$old['invoice_id']);
            }
        }
        Db::update('shipments', $upd, 'id = :id', ['id' => $id]);

        if (!empty($upd['recipient_name'])) {
            $c = CustomerRepo::find((int)$old['customer_id']);
            if ($c && (empty($c['real_name']) || strcasecmp(trim((string)$c['real_name']), trim((string)$c['invoice_name'])) === 0)) {
                $cUpd = ['real_name' => $upd['recipient_name']];
                if (!empty($upd['wa'])) $cUpd['wa'] = $upd['wa'];
                if (!empty($upd['address']) && empty($c['address'])) {
                    $cUpd['address']     = $upd['address'];
                    $cUpd['province']    = $upd['province'] ?? $c['province'];
                    $cUpd['city']        = $upd['city'] ?? $c['city'];
                    $cUpd['district']    = $upd['district'] ?? $c['district'];
                    $cUpd['subdistrict'] = $upd['subdistrict'] ?? $c['subdistrict'];
                    $cUpd['postal']      = $upd['postal'] ?? $c['postal'];
                }
                Db::update('customers', $cUpd + ['updated_at' => Util::now()], 'id = :id', ['id' => (int)$c['id']]);
            }
        }
        Audit::log('shipment_update', 'shipment', $id, $old, $upd);
    }

    public static function list(array $f = [], int $limit = 300): array
    {
        $tid = (int)TripKerja::id();
        $w = [
            "s.status <> 'batal'",
            "(i.id IS NULL OR (i.deleted_at IS NULL AND i.status <> 'batal' AND i.trip_id = ?))",
        ];
        $a = [$tid];
        if (!empty($f['method'])) { $w[] = 's.method = ?'; $a[] = $f['method']; }
        if (!empty($f['status'])) { $w[] = 's.status = ?'; $a[] = $f['status']; }
        if (!empty($f['belum_export'])) { $w[] = 's.exported_at IS NULL'; }
        if (!empty($f['q'])) {
            $q = '%' . mb_strtolower($f['q']) . '%';
            $w[] = '(LOWER(s.recipient_name) LIKE ? OR LOWER(c.invoice_name) LIKE ? OR LOWER(s.awb) LIKE ? OR LOWER(i.number) LIKE ?)';
            array_push($a, $q, $q, $q, $q);
        }
        $rows = Db::all('SELECT s.*, c.invoice_name, c.real_name AS cust_real_name, i.number, i.total AS inv_total, i.status AS inv_status
                         FROM shipments s
                         LEFT JOIN customers c ON c.id = s.customer_id
                         LEFT JOIN invoices i ON i.id = s.invoice_id
                         WHERE ' . implode(' AND ', $w) . '
                         ORDER BY s.id DESC LIMIT ' . (int)$limit, $a);
        // Hitung jumlah koli J&T per invoice untuk penanda Koli #1, #2
        $jmlPerInv = [];
        $urutPerInv = [];
        foreach (array_reverse($rows) as $rx) {
            $iid = (int)($rx['invoice_id'] ?? 0);
            if ($iid > 0) $jmlPerInv[$iid] = ($jmlPerInv[$iid] ?? 0) + 1;
        }
        foreach ($rows as &$r) {
            $c = CustomerRepo::find((int)$r['customer_id']) ?: [];
            $namaTerbaik = self::namaPenerimaTerbaik($r, $c);
            if ($namaTerbaik !== '' && $namaTerbaik !== trim((string)$r['recipient_name'])) {
                $r['recipient_name'] = $namaTerbaik;
                try { Db::update('shipments', ['recipient_name' => $namaTerbaik], 'id = :id', ['id' => (int)$r['id']]); } catch (Throwable $e) {}
            }
            $iid = (int)($r['invoice_id'] ?? 0);
            $r['jml_koli_inv'] = $iid > 0 ? ($jmlPerInv[$iid] ?? 1) : 1;
            $inv = $r['invoice_id'] ? ['id' => $r['invoice_id'], 'number' => $r['number'], 'total' => $r['inv_total']] : null;
            $jntRow = Jnt::rowFor($r, $c, $inv);
            $r['kurang'] = $r['method'] === 'jnt' ? Jnt::validateRow($jntRow) : [];
            $r['jnt_row'] = $jntRow;
            $r['area_jnt'] = JntArea::resolve(
                (string)($r['province'] ?: ($c['province'] ?? '')),
                (string)($r['city'] ?: ($c['city'] ?? '')),
                (string)($r['district'] ?: ($c['district'] ?? ''))
            );
            $r['kategori_jnt'] = JntArea::normalkanKategori((string)($r['goods_category'] ?? ''), (int)($r['invoice_id'] ?? 0));
        }
        return $rows;
    }

    /**
     * v45: Tentukan Nama Penerima terbaik: jika recipient_name di shipments masih kosong atau masih berisi nama invoice (invoice_name)
     * padahal customer sudah punya Nama Asli (real_name), otomatis gunakan real_name!
     */
    public static function namaPenerimaTerbaik(array $ship, array $customer): string
    {
        $shipRec  = trim((string)($ship['recipient_name'] ?? ''));
        $realName = trim((string)($customer['real_name'] ?? ''));
        $invName  = trim((string)($customer['invoice_name'] ?? ''));
        if ($realName !== '' && ($shipRec === '' || strcasecmp($shipRec, $invName) === 0)) {
            return $realName;
        }
        return $shipRec !== '' ? $shipRec : ($realName !== '' ? $realName : $invName);
    }

    /** Semua baris J&T aktif milik satu invoice. */
    public static function untukInvoiceJnt(int $invoiceId): array
    {
        if ($invoiceId <= 0) return [];
        $inv = InvoiceRepo::find($invoiceId);
        if ($inv && KirimRepo::punya((string)$inv['ship_method'], 'jnt')) {
            if (!self::forInvoiceMethod($invoiceId, 'jnt')) {
                try { self::ensureForInvoice($invoiceId, 'jnt'); } catch (Throwable $e) {}
            }
        }
        $rows = Db::all("SELECT * FROM shipments WHERE invoice_id = ? AND method = 'jnt' AND status <> 'batal' ORDER BY id ASC", [$invoiceId]);
        if ($rows && $inv) {
            $c = CustomerRepo::find((int)$inv['customer_id']) ?: [];
            foreach ($rows as &$r) {
                $terbaik = self::namaPenerimaTerbaik($r, $c);
                if ($terbaik !== '' && $terbaik !== trim((string)$r['recipient_name'])) {
                    $r['recipient_name'] = $terbaik;
                    try { Db::update('shipments', ['recipient_name' => $terbaik], 'id = :id', ['id' => (int)$r['id']]); } catch (Throwable $e) {}
                }
            }
            unset($r);
        }
        return $rows;
    }

    /**
     * v45: Daftar baris Resi / Koli J&T untuk satu invoice (bisa lebih dari 1 resi / split kotak / split alamat,
     * masing-masing punya QR Koli s<id> sendiri) — ditampilkan di Packing & Detail Invoice.
     */
    public static function htmlDaftarJnt(int $invoiceId, ?array $rows = null, ?bool $tampil = null): string
    {
        $inv = InvoiceRepo::find($invoiceId);
        $pakaiJnt = $inv && KirimRepo::punya((string)$inv['ship_method'], 'jnt');
        if ($tampil === null) $tampil = $pakaiJnt;
        $rows ??= ($pakaiJnt ? self::untukInvoiceJnt($invoiceId) : []);
        $jml = count($rows);
        $h = '<div class="co-daftar jnt-daftar" data-jnt-daftar' . ($tampil ? '' : ' hidden') . ' style="margin-top:8px;padding-top:8px;border-top:1px dashed var(--garis,#e2e8f0)">';
        foreach ($rows as $idx => $sp) {
            $sid = (int)$sp['id'];
            $noKoli = $idx + 1;
            $penerima = trim((string)($sp['recipient_name'] ?? ''));
            $resi = trim((string)($sp['awb'] ?? ''));
            $kota = trim((string)($sp['city'] ?: ($sp['district'] ?? '')));
            $h .= '<div class="co-baris jnt-baris" data-jnt-baris="' . $sid . '" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:6px">'
                . '<span class="badge b-merah" title="Slot QR: s' . $sid . '">J&amp;T ' . ($jml > 1 ? 'Koli #' . $noKoli : '#1') . '</span>'
                . '<input type="text" data-jnt-penerima placeholder="Nama penerima / ket. kotak" value="' . htmlspecialchars($penerima, ENT_QUOTES) . '" style="width:170px;padding:5px 8px;font-size:.8rem" title="Nama penerima atau pembeda kotak/alamat">'
                . '<input type="text" class="mono co-resi" data-jnt-resi placeholder="Nomor resi J&amp;T #' . $noKoli . '..." value="' . htmlspecialchars($resi, ENT_QUOTES) . '" style="width:165px;padding:5px 8px;font-size:.82rem">'
                . '<a class="btn sm ghost" href="' . htmlspecialchars(url('shipping/edit', ['id' => $sid]), ENT_QUOTES) . '" title="Edit alamat lengkap / berat / kategori J&amp;T" style="padding:3px 8px;font-size:.74rem">✏️ Alamat' . ($kota !== '' ? ' (' . htmlspecialchars(mb_substr($kota, 0, 14), ENT_QUOTES) . ')' : '') . '</a>'
                . '<a class="btn sm ghost" target="_blank" href="' . htmlspecialchars(url('kirim/label_cetak', ['id' => $invoiceId, 'slot' => 's' . $sid]), ENT_QUOTES) . '" title="Cetak stiker QR khusus Koli J&amp;T #' . $noKoli . '" style="padding:3px 8px;font-size:.74rem">🏷️ QR' . ($jml > 1 ? ' #' . $noKoli : '') . '</a>';
            if ($jml > 1 && ($sp['status'] ?? '') !== 'dikirim') {
                $h .= '<button type="button" class="btn sm danger" data-jnt-hapus="' . $sid . '" title="Hapus koli J&amp;T tambahan ini" style="padding:2px 7px;font-size:.74rem">&times;</button>';
            }
            $h .= '</div>';
        }
        $h .= '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:4px">'
            . '<button type="button" class="btn sm ghost" data-jnt-tambah data-jml-jnt="' . $jml . '" title="Tambah resi / kotak / alamat J&amp;T ke-' . ($jml + 1) . ' untuk invoice ini (otomatis mendapat QR Koli sendiri)">➕ + Tambah Resi / Koli J&amp;T ke-' . ($jml + 1) . '</button>';
        if ($jml > 1) {
            $h .= '<a class="btn sm ok" target="_blank" href="' . htmlspecialchars(url('kirim/label_cetak', ['id' => $invoiceId]), ENT_QUOTES) . '" style="padding:3px 10px;font-size:.74rem">🖨️ Cetak Semua (' . $jml . ') QR Koli</a>';
        }
        $h .= '</div></div>';
        return $h;
    }

}
