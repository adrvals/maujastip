<?php
/**
 * InvoiceRepo - siklus hidup invoice: draft -> validasi -> preview -> finalisasi -> kirim -> revisi.
 * Satu customer + satu periode + satu trip = SATU invoice aktif (dijaga unique index).
 */
class InvoiceRepo
{
    public const PRE_SEND = ['draft', 'menunggu_validasi', 'siap_kirim'];

    public static function find(int $id): ?array { return Db::first('SELECT * FROM invoices WHERE id = ?', [$id]); }

    /** Cari invoice dari nomor. v1.7.8 (audit): nomor lama (sebelum revisi -R1, -R2…) tetap menemukan invoice terbarunya, jadi link yang sudah terkirim tidak mati. */
    public static function findByNumber(string $no): ?array
    {
        $r = Db::first('SELECT * FROM invoices WHERE number = ?', [$no]);
        if ($r) return $r;
        $id = (int)Db::val('SELECT invoice_id FROM invoice_versions WHERE number = ? ORDER BY id DESC LIMIT 1', [$no], 0);
        return $id ? Db::first('SELECT * FROM invoices WHERE id = ?', [$id]) : null;
    }

    public static function full(int $id): ?array
    {
        $inv = self::find($id);
        if (!$inv) return null;
        $inv['customer'] = CustomerRepo::find((int)$inv['customer_id']);
        $inv['period']   = Periods::find((int)$inv['period_id']);
        $inv['trip']     = $inv['trip_id'] ? Db::first('SELECT * FROM trips WHERE id = ?', [(int)$inv['trip_id']]) : null;
        $inv['orders']   = self::orders($id);
        $inv['payments'] = Db::all('SELECT * FROM payments WHERE invoice_id = ? AND voided_at IS NULL ORDER BY paid_at ASC, id ASC', [$id]);
        $inv['versions'] = Db::all('SELECT * FROM invoice_versions WHERE invoice_id = ? ORDER BY version DESC', [$id]);
        // v17: voucher yang menempel (nama untuk ditampilkan; cashback = info saja, tidak mengurangi tagihan)
        $inv['voucher'] = !empty($inv['voucher_claim_id'])
            ? Db::first('SELECT c.status AS claim_status, c.amount AS claim_amount, v.name, v.tipe FROM voucher_claims c JOIN vouchers v ON v.id = c.voucher_id WHERE c.id = ?', [(int)$inv['voucher_claim_id']])
            : null;
        // v29: semua voucher di invoice ini (bisa lebih dari satu) + hadiah barang
        $inv['vouchers'] = Db::all("SELECT c.id AS claim_id, c.status AS claim_status, c.amount AS claim_amount, v.id AS voucher_id, v.name, v.tipe, v.hadiah_nama, v.hadiah_foto
                                    FROM voucher_claims c JOIN vouchers v ON v.id = c.voucher_id
                                    WHERE c.invoice_id = ? AND c.status IN ('terpakai','selesai') ORDER BY c.amount DESC, c.id", [$id]);
        $inv['hadiah'] = array_values(array_filter($inv['vouchers'], fn($x) => $x['tipe'] === 'hadiah'));
        $diskon = array_values(array_filter($inv['vouchers'], fn($x) => !in_array($x['tipe'], ['hadiah', 'cashback'], true)));
        $inv['voucher_nama'] = $diskon ? implode(' + ', array_map(fn($x) => (string)$x['name'], $diskon)) : (string)($inv['voucher']['name'] ?? '');
        $inv['cashback'] = array_values(array_filter($inv['vouchers'], fn($x) => $x['tipe'] === 'cashback'));
        return $inv;
    }

    public static function orders(int $invoiceId): array
    {
        // v30 #14: urutan input (Ready Stock tetap bagian sendiri di bawah, juga urut input)
        return Db::all('SELECT * FROM orders WHERE invoice_id = ? AND deleted_at IS NULL ORDER BY COALESCE(rs, 0) ASC, ' . OrderRepo::URUT_SQL, [$invoiceId]);
    }

    /** Nomor invoice sesuai format di Pengaturan. */
    public static function makeNumber(int $customerId, int $periodId, int $tripId): string
    {
        $fmt   = Settings::get('invoice_number_format', 'INV-{TRIP}-{SEQ3}');
        $trip  = $tripId ? Db::first('SELECT * FROM trips WHERE id = ?', [$tripId]) : null;
        $per   = Periods::find($periodId);
        $cust  = CustomerRepo::find($customerId);
        $tripS = $trip ? Util::normName($trip['code'] ?: $trip['name']) : 'UMUM';
        $tripS = str_replace(' ', '', $tripS);
        $start = $per['start_date'] ?? Util::today();
        $seqKey = 'seq_' . md5($fmt . '|' . $tripS . '|' . substr($start, 0, 4));
        for ($try = 0; $try < 60; $try++) {
            $seq = Settings::int($seqKey, 0) + 1;
            Settings::set($seqKey, (string)$seq);
            $no = strtr($fmt, [
                '{PREFIX}' => Settings::get('invoice_prefix', 'INV'),
                '{TRIP}'   => $tripS,
                '{YEAR}'   => substr($start, 0, 4),
                '{YY}'     => substr($start, 2, 2),
                '{MONTH}'  => substr($start, 5, 2),
                '{DAY}'    => substr($start, 8, 2),
                '{PERIOD}' => str_replace('-', '', substr($start, 5, 5)),
                '{CUST}'   => (string)($cust['code'] ?? $customerId),
                '{SEQ}'    => (string)$seq,
                '{SEQ3}'   => str_pad((string)$seq, 3, '0', STR_PAD_LEFT),
                '{SEQ4}'   => str_pad((string)$seq, 4, '0', STR_PAD_LEFT),
                '{SEQ5}'   => str_pad((string)$seq, 5, '0', STR_PAD_LEFT),
            ]);
            if (!Db::val('SELECT COUNT(*) FROM invoices WHERE number = ?', [$no])) return $no;
        }
        return 'INV-' . date('ymdHis') . '-' . $customerId;
    }

    /**
     * Invoice aktif milik customer di sebuah trip (v1.7.10: SATU invoice per customer per trip).
     * Bila ada lebih dari satu (data lama), yang dipakai: belum final dulu, lalu yang paling tua.
     */
    public static function cariDiTrip(int $customerId, int $tripId): ?array
    {
        if ($tripId <= 0) return null;
        $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND trip_id = ? AND status <> 'batal' AND deleted_at IS NULL
                          ORDER BY (CASE WHEN finalized_at IS NULL THEN 0 ELSE 1 END), id ASC LIMIT 1", [$customerId, $tripId]);
        return $inv ?: null;
    }

    /**
     * Ambil invoice aktif customer; buat draft bila belum ada. Anti invoice ganda.
     * v1.7.10: untuk trip yang sebenarnya, kuncinya customer + trip — pergantian periode (tanggal) TIDAK lagi
     * memecah invoice. Tanpa trip (0) tetap per periode seperti dulu. $ketatPeriode memaksa kunci periode
     * (dipakai khusus "pindahkan kelebihan bayar ke invoice berikutnya").
     */
    public static function ensureForCustomer(int $customerId, ?int $periodId = null, int $tripId = 0, bool $ketatPeriode = false): int
    {
        $customer = CustomerRepo::resolve($customerId);
        if (!$customer) throw new RuntimeException('Customer tidak ditemukan.');
        $customerId = (int)$customer['id'];
        $periodId = $periodId ?: (int)(Periods::current()['id'] ?? 0);

        if ($tripId > 0 && !$ketatPeriode) {
            $diTrip = self::cariDiTrip($customerId, $tripId);
            if ($diTrip) return (int)$diTrip['id'];
        }
        $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND period_id = ? AND trip_id = ? AND status <> 'batal' ORDER BY id ASC LIMIT 1",
            [$customerId, $periodId, $tripId]);
        if ($inv) return (int)$inv['id'];

        // Satu customer hanya boleh punya satu invoice per periode+trip (dijaga indeks unik di database).
        // Kalau invoice lamanya dibatalkan atau dihapus, barisnya masih ada — jadi TIDAK boleh membuat
        // baris baru (dulu ini memunculkan error "Duplicate entry ... uq_invoices_customer_id_period_id_trip_id").
        // Yang benar: invoice lama itu dihidupkan kembali sebagai draft kosong lalu dipakai ulang.
        $bekas = Db::first('SELECT * FROM invoices WHERE customer_id = ? AND period_id = ? AND trip_id = ? ORDER BY id ASC LIMIT 1',
            [$customerId, $periodId, $tripId]);
        if ($bekas) return self::hidupkanKembali($bekas);

        try {
            $id = Db::insert('invoices', [
                'number'     => self::makeNumber($customerId, $periodId, $tripId),
                'customer_id'=> $customerId,
                'period_id'  => $periodId,
                'trip_id'    => $tripId,
                'version'    => 1,
                'status'     => 'draft',
                'item_total' => 0, 'extra_fee' => 0, 'discount' => 0, 'prev_balance' => 0,
                'total' => 0, 'paid' => 0, 'balance' => 0,
                'created_by' => Auth::username(),
                'created_at' => Util::now(),
                'updated_at' => Util::now(),
            ]);
            Audit::log('invoice_dibuat', 'invoice', $id, null, ['customer_id' => $customerId, 'period_id' => $periodId, 'trip_id' => $tripId]);
            PilihKirim::terapkanUntukInvoice($id);   // v1.6.0: ikut pilihan kurir customer untuk trip ini (bila ada)
            return $id;
        } catch (Throwable $e) {
            // Kalau dua proses membuat invoice bersamaan, pakai baris yang sudah ada — jangan gagal.
            $inv = Db::first('SELECT * FROM invoices WHERE customer_id = ? AND period_id = ? AND trip_id = ? ORDER BY id ASC LIMIT 1',
                [$customerId, $periodId, $tripId]);
            if ($inv) return $inv['status'] === 'batal' || !empty($inv['deleted_at'])
                ? self::hidupkanKembali($inv) : (int)$inv['id'];
            throw $e;
        }
    }

    /**
     * Pakai ulang invoice yang tadinya dibatalkan/dihapus untuk periode & customer yang sama.
     * Isi lamanya tetap terhapus; yang dipakai ulang hanya "cangkang" invoicenya, lalu dihitung ulang.
     */
    private static function hidupkanKembali(array $inv): int
    {
        $id = (int)$inv['id'];
        Db::update('invoices', [
            'status'       => 'draft',
            'cancelled_at' => null,
            'deleted_at'   => null,
            'finalized_at' => null,
            'sent_at'      => null,
            // komponen tambahan milik invoice lama tidak ikut terbawa ke order baru
            'extra_fee' => 0, 'extra_note' => '', 'discount' => 0, 'discount_note' => '', 'prev_balance' => 0,
            'voucher_discount' => 0, 'voucher_claim_id' => 0,
            'notes'        => trim((string)$inv['notes'] . ' [Dipakai ulang untuk order baru pada periode yang sama]'),
            'updated_at'   => Util::now(),
        ], 'id = :id', ['id' => $id]);
        Audit::log('invoice_dipakai_ulang', 'invoice', $id, $inv, null,
            'Ada order baru untuk customer & periode yang sama, invoice lama yang dibatalkan/dihapus dipakai ulang.');
        self::recalc($id);
        return $id;
    }

    /** Hitung ulang seluruh angka invoice dari komponen aslinya. Tidak pernah diedit manual. */
    public static function recalc(int $invoiceId): array
    {
        $inv = self::find($invoiceId);
        if (!$inv) return [];
        // v1.9.3: invoice batal / terhapus tidak pernah menagih lagi (biaya & diskon yang tersisa tidak boleh menghidupkan totalnya)
        if ((string)$inv['status'] === 'batal' || !empty($inv['deleted_at'])) {
            $paidB = Util::idr(Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$invoiceId], 0));
            if (abs((float)$inv['total']) > 0.5 || abs((float)$inv['balance']) > 0.5 || abs((float)$inv['item_total']) > 0.5 || abs((float)$inv['paid'] - $paidB) > 0.5) {
                Db::update('invoices', ['item_total' => 0, 'total' => 0, 'paid' => $paidB, 'balance' => 0, 'updated_at' => Util::now()], 'id = :id', ['id' => $invoiceId]);
            }
            try { ShipmentRepo::batalkanDraft($invoiceId); } catch (Throwable $e) { @error_log('batalkanDraft: ' . $e->getMessage()); }
            return self::find($invoiceId) ?: [];
        }
        $orders = self::orders($invoiceId);
        $itemTotal = 0.0;
        foreach ($orders as $o) {
            if ((int)$o['takeout'] === 1) continue;
            $qty = self::billedQty($o);
            $sub = Util::idr($qty * (float)$o['unit_price']);
            if (abs($sub - (float)$o['subtotal']) > 0.5 || (int)$o['billed_qty'] !== $qty) {
                Db::update('orders', ['subtotal' => $sub, 'billed_qty' => $qty, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$o['id']]);
            }
            $itemTotal += $sub;
        }
        $extra    = Util::idr($inv['extra_fee']);
        $discount = Util::idr($inv['discount']);
        $prev     = Util::idr($inv['prev_balance']);
        // v17: voucher yang diklaim customer (kolom terpisah dari diskon admin)
        try { [$voucher, $voucherClaim] = Voucher::selaraskan($inv, $itemTotal); }
        catch (Throwable $e) { @error_log('Voucher::selaraskan: ' . $e->getMessage()); $voucher = (float)($inv['voucher_discount'] ?? 0); $voucherClaim = (int)($inv['voucher_claim_id'] ?? 0); }
        // pengaman: voucher (termasuk yang terkunci) tidak pernah membuat tagihan negatif
        $voucher  = Util::idr(max(0.0, min($voucher, $itemTotal + $extra + $prev - $discount)));
        // v1.7.8 (audit): total tidak pernah minus — diskon/biaya yang lebih besar dari sisa barang cukup membuat total Rp 0,
        // bukan angka minus yang kemudian terbaca sebagai "kelebihan bayar" padahal tidak ada uang masuk.
        $total    = Util::idr(max(0.0, $itemTotal + $extra + $prev - $discount - $voucher));
        $paid     = Util::idr(Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$invoiceId], 0));
        $balance  = Util::idr($total - $paid);

        $status = self::deriveStatus($inv, $total, $paid);
        Db::update('invoices', [
            'item_total' => $itemTotal, 'total' => $total, 'paid' => $paid,
            'voucher_discount' => $voucher, 'voucher_claim_id' => $voucherClaim,
            'balance' => $balance, 'status' => $status, 'updated_at' => Util::now(),
        ], 'id = :id', ['id' => $invoiceId]);
        $baru = self::find($invoiceId);
        try {
            $pcsKirim = 0; foreach ($orders as $o) if ((int)$o['takeout'] !== 1) $pcsKirim += self::billedQty($o);
            ShipmentRepo::segarkanDraft($invoiceId, (float)$total, $pcsKirim);
        } catch (Throwable $e) { @error_log('segarkanDraft: ' . $e->getMessage()); }
        $lunasSet = ['lunas', 'lebih_bayar'];
        if (in_array($inv['status'], $lunasSet, true) && !in_array($status, $lunasSet, true)) {
            // pembayaran dibatalkan / tagihan naik lagi: tarik hadiah (cashback, referral) yang belum terpakai
            try { Voucher::tarik($invoiceId); Referral::tarik($invoiceId); } catch (Throwable $e) { @error_log('tarik hadiah: ' . $e->getMessage()); }
        }
        if (in_array($status, ['lunas', 'lebih_bayar'], true)) {   // v29: bisa ada lebih dari satu voucher cashback per invoice
            try { Voucher::cairkan($baru); } catch (Throwable $e) { @error_log('Voucher::cairkan: ' . $e->getMessage()); }
        }
        if (in_array($status, ['lunas', 'lebih_bayar'], true)) {
            try { Referral::cairkan($baru); } catch (Throwable $e) { @error_log('Referral::cairkan: ' . $e->getMessage()); }
        }
        // v28: poin belanja, referral bertingkat, dan status pesanan Ready Stock aktif otomatis tanpa perlu tombol Finalisasi Invoice
        if (Poin::tagihanNol($baru) || (string)$baru['status'] === 'batal' || !empty($baru['finalized_at']) || (float)$baru['paid'] > 0.5) {
            try { Poin::selaraskan($baru); } catch (Throwable $e) { @error_log('Poin::selaraskan: ' . $e->getMessage()); }
        }
        if (in_array($status, ['lunas', 'lebih_bayar', 'batal'], true) || !empty($baru['finalized_at'])) {
            try { Referral::tierSelaraskan($baru); } catch (Throwable $e) { @error_log('Referral::tierSelaraskan: ' . $e->getMessage()); }
        }
        // v1.9.2: tingkat prioritas customer mengikuti total belanjanya (tidak pernah menggagalkan perhitungan invoice)
        try { Prioritas::selaraskan((int)$baru['customer_id']); } catch (Throwable $e) { @error_log('Prioritas::selaraskan: ' . $e->getMessage()); }
        foreach ($orders as $o) {
            if (!empty($o['rs'])) {
                try { ReadyStock::selaraskanInvoice($baru); } catch (Throwable $e) { @error_log('ReadyStock::selaraskanInvoice: ' . $e->getMessage()); }
                break;
            }
        }
        return $baru;
    }

    /** v1.9.0: pisahkan barang biasa & Ready Stock, plus subtotal bagian Ready Stock (yang ditagih saja). @return array{0:array,1:array,2:float} */
    public static function pisahRs(array $orders): array
    {
        $biasa = []; $rs = []; $sub = 0.0;
        foreach ($orders as $o) {
            if ((int)($o['rs'] ?? 0) === 1) { $rs[] = $o; if ((int)$o['takeout'] !== 1) $sub += (float)$o['subtotal']; } else $biasa[] = $o;
        }
        return [$biasa, $rs, Util::idr($sub)];
    }

    public static function billedQty(array $o): int
    {
        if ((int)$o['takeout'] === 1) return 0;
        if (($o['status'] ?? '') === 'kurang') return max(0, (int)$o['qty_available']);
        if (($o['status'] ?? '') === 'kosong') return 0;
        return max(0, (int)$o['qty']);
    }

    private static function deriveStatus(array $inv, float $total, float $paid): string
    {
        if (!empty($inv['cancelled_at']) || $inv['status'] === 'batal') return 'batal';
        if ($inv['status'] === 'menunggu_validasi') return 'menunggu_validasi';
        if ($paid > $total + 0.5)      return 'lebih_bayar';
        if ($total <= 0.5 && $paid <= 0.5) return empty($inv['finalized_at']) ? 'draft' : 'siap_kirim';
        if ($paid <= 0.5)              return (!empty($inv['finalized_at']) && empty($inv['sent_at'])) ? 'siap_kirim' : 'belum_bayar';
        if ($paid + 0.5 < $total)      return self::hasDp($inv) ? 'dp' : 'sebagian';
        return 'lunas';
    }

    private static function hasDp(array $inv): bool
    {
        return (bool)Db::val("SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND kind = 'dp' AND voided_at IS NULL", [(int)$inv['id']], 0);
    }

    public static function setExtras(int $invoiceId, array $data): void
    {
        $before = self::find($invoiceId);
        if (!$before) throw new RuntimeException('Invoice tidak ditemukan.');
        $row = [];
        foreach (['extra_fee','discount','prev_balance'] as $f) {
            if (array_key_exists($f, $data)) $row[$f] = Util::idr(Util::parseNum($data[$f]));
        }
        foreach (['extra_note','discount_note','notes'] as $f) {
            if (array_key_exists($f, $data)) $row[$f] = (string)$data[$f];
        }
        if (!$row) return;
        $row['updated_at'] = Util::now();
        Db::update('invoices', $row, 'id = :id', ['id' => $invoiceId]);
        self::recalc($invoiceId);
        Audit::log('invoice_komponen_diubah', 'invoice', $invoiceId, $before, self::find($invoiceId));
    }

    /**
     * Pemeriksaan otomatis sebelum finalisasi.
     * @return array{errors:string[],warnings:string[]}
     */
    public static function validate(int $invoiceId): array
    {
        $errors = []; $warn = [];
        $inv = self::full($invoiceId);
        if (!$inv) return ['errors' => ['Invoice tidak ditemukan.'], 'warnings' => []];

        $c = $inv['customer'];
        if (!$c || empty($c['id']))            $errors[] = 'Customer tidak memiliki ID unik di database.';
        if (empty(trim((string)($c['invoice_name'] ?? '')))) $errors[] = 'Nama invoice customer kosong.';
        if (empty($c['wa']))                   $errors[] = 'Nomor WhatsApp customer belum diisi.';
        elseif (!Util::phoneValid($c['wa']))   $errors[] = 'Nomor WhatsApp customer tidak valid: ' . $c['wa'];
        if (!empty($c['merged_into']))         $errors[] = 'Customer ini sudah digabungkan ke customer lain.';

        if (!$inv['orders'])                   $errors[] = 'Invoice belum memiliki barang.';

        $pakaiFoto = Settings::bool('invoice_show_photo', false);
        $itemTotal = 0.0; $seen = [];
        foreach ($inv['orders'] as $o) {
            $nama = trim((string)$o['item_name']);
            $ln = 'Baris #' . $o['id'] . ' (' . ($nama !== '' ? $nama : 'tanpa nama') . ')';
            if ($nama === '')                          $errors[] = $ln . ': nama barang kosong.';
            if ((int)$o['qty'] <= 0)                   $errors[] = $ln . ': jumlah harus lebih dari nol.';
            if ($o['unit_price'] === null || $o['unit_price'] === '') $errors[] = $ln . ': harga kosong.';
            if ((float)$o['unit_price'] < 0)           $errors[] = $ln . ': harga tidak boleh negatif.';
            if ($o['status'] === 'kurang' && ((int)$o['qty_available'] <= 0)) $errors[] = $ln . ': berstatus "Kurang" tetapi jumlah tersedia belum diisi.';
            if ($o['status'] === 'kurang' && ((int)$o['qty_available'] > (int)$o['qty'])) $errors[] = $ln . ': jumlah tersedia melebihi jumlah order.';
            if ($o['status'] === 'kosong' && (int)$o['takeout'] !== 1) $errors[] = $ln . ': barang kosong belum diputuskan (pilih takeout supaya tercatat keluar dari invoice).';
            if ($o['status'] === 'belum_dicek')        $warn[]   = $ln . ': belum diperiksa di menu Packing.';
            if ($pakaiFoto && empty($o['photo']))       $warn[]   = $ln . ': belum ada foto barang.';
            $qty = self::billedQty($o);
            $sub = Util::idr($qty * (float)$o['unit_price']);
            if (abs($sub - (float)$o['subtotal']) > 0.5) $errors[] = $ln . ': subtotal tidak sesuai jumlah x harga.';
            $itemTotal += $sub;
            $k = Util::nameKey($nama) . '|' . $o['qty'] . '|' . $o['unit_price'];
            if (isset($seen[$k])) $warn[] = 'Kemungkinan order ganda: ' . $nama . ' (' . $o['qty'] . ' x ' . Util::rp($o['unit_price']) . ').';
            $seen[$k] = true;
        }

        if (abs($itemTotal - (float)$inv['item_total']) > 0.5) $errors[] = 'Total item tidak sesuai dengan rincian barang. Muat ulang / hitung ulang invoice.';
        // sama dengan recalc(): diskon/voucher lebih besar dari tagihan cukup membuat total Rp 0 (tidak minus)
        $total = Util::idr(max(0.0, $itemTotal + (float)$inv['extra_fee'] + (float)$inv['prev_balance'] - (float)$inv['discount'] - (float)($inv['voucher_discount'] ?? 0)));
        if (abs($total - (float)$inv['total']) > 0.5) $errors[] = 'Total invoice tidak sesuai perhitungan.';
        $paid = Util::idr(Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$invoiceId], 0));
        if (abs($paid - (float)$inv['paid']) > 0.5) $errors[] = 'Total pembayaran/DP tidak sesuai dengan alokasi pembayaran.';
        if (abs(($total - $paid) - (float)$inv['balance']) > 0.5) $errors[] = 'Sisa tagihan tidak sesuai perhitungan.';
        if ((float)$inv['discount'] < 0 || (float)$inv['extra_fee'] < 0) $warn[] = 'Diskon atau biaya tambahan bernilai MINUS: diskon minus menambah tagihan dan biaya minus mengurangi tagihan. Pastikan memang disengaja.';
        if ($itemTotal <= 0.5 && $inv['orders']) $warn[] = 'Tidak ada barang yang ditagih (semua Tidak tersedia / dikeluarkan); total hanya berasal dari biaya tambahan. Pastikan invoice ini memang perlu dikirim.';

        $ganda = Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND period_id = ? AND trip_id = ? AND status <> 'batal' AND id <> ?",
            [(int)$inv['customer_id'], (int)$inv['period_id'], (int)$inv['trip_id'], $invoiceId], 0);
        if ($ganda) $errors[] = 'Terdeteksi invoice ganda untuk customer dan periode yang sama.';

        $orderGanda = Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL AND id IN (SELECT id FROM orders WHERE invoice_id <> ? AND deleted_at IS NULL)', [$invoiceId, $invoiceId], 0);
        if ($orderGanda) $errors[] = 'Ada order yang masuk ke dua invoice berbeda.';

        // kurs: pastikan tidak ada pengeluaran periode ini yang belum berkurs bila invoice memakai konversi
        $tanpaKurs = (int)Db::val("SELECT COUNT(*) FROM expenses WHERE rate_status = 'belum' AND tx_date BETWEEN ? AND ?",
            [$inv['period']['start_date'] ?? '1970-01-01', $inv['period']['end_date'] ?? '2999-12-31'], 0);
        if ($tanpaKurs) $warn[] = $tanpaKurs . ' pengeluaran pada periode ini belum memiliki kurs.';

        if ((float)$paid > $total + 0.5) $warn[] = 'Pembayaran melebihi total invoice sebesar ' . Util::rp($paid - $total) . '. Tentukan refund / store credit / alihkan ke invoice berikutnya.';

        return ['errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warn))];
    }

    public static function snapshot(int $invoiceId): array
    {
        $inv = self::full($invoiceId);
        if (!$inv) return [];
        $c = $inv['customer'];
        $items = [];
        foreach ($inv['orders'] as $o) {
            if ((int)$o['takeout'] === 1) continue;
            $items[] = [
                'nama' => $o['item_name'], 'foto' => $o['photo'],
                'qty' => self::billedQty($o), 'qty_order' => (int)$o['qty'],
                'harga' => (float)$o['unit_price'], 'subtotal' => (float)$o['subtotal'],
                'status' => $o['status'], 'sumber' => $o['source'], 'catatan' => $o['notes'],
                'rs' => (int)($o['rs'] ?? 0),
            ];
        }
        $pays = [];
        foreach ($inv['payments'] as $p) {
            $pays[] = ['tanggal' => $p['paid_at'], 'metode' => $p['method'], 'jumlah' => (float)$p['amount'],
                       'jenis' => $p['kind'], 'pengirim' => $p['sender_name'], 'catatan' => $p['note']];
        }
        return [
            'nomor' => $inv['number'], 'versi' => (int)$inv['version'],
            'dibuat_pada' => Util::now(),
            'customer' => [
                'id' => $c['id'] ?? null, 'kode' => $c['code'] ?? '', 'nama_invoice' => $c['invoice_name'] ?? '',
                'nama_penerima' => $c['real_name'] ?? '', 'wa' => $c['wa'] ?? '',
                'alamat' => trim(($c['address'] ?? '') . ' ' . ($c['subdistrict'] ?? '') . ' ' . ($c['district'] ?? '') . ' ' . ($c['city'] ?? '') . ' ' . ($c['province'] ?? '') . ' ' . ($c['postal'] ?? '')),
            ],
            'periode' => ['kode' => $inv['period']['code'] ?? '', 'mulai' => $inv['period']['start_date'] ?? '', 'sampai' => $inv['period']['end_date'] ?? ''],
            'trip' => $inv['trip']['name'] ?? '',
            'items' => $items,
            'pembayaran' => $pays,
            'ringkasan' => [
                'subtotal' => (float)$inv['item_total'], 'biaya_tambahan' => (float)$inv['extra_fee'],
                'diskon' => (float)$inv['discount'], 'diskon_voucher' => (float)($inv['voucher_discount'] ?? 0), 'tagihan_sebelumnya' => (float)$inv['prev_balance'],
                'total' => (float)$inv['total'], 'dibayar' => (float)$inv['paid'], 'sisa' => (float)$inv['balance'],
            ],
            'rekening' => [
                'bank' => Settings::get('bank_name'), 'no' => Settings::get('bank_account'), 'atas_nama' => Settings::get('bank_holder'),
            ],
            'kurs_dipakai' => Fx::ratesUsedBetween($inv['period']['start_date'] ?? null, $inv['period']['end_date'] ?? null),
            'catatan' => Settings::get('invoice_notes'),
        ];
    }

    public static function markValidating(int $invoiceId): void
    {
        $inv = self::find($invoiceId);
        if (!$inv || !empty($inv['finalized_at'])) return;
        Db::update('invoices', ['status' => 'menunggu_validasi', 'updated_at' => Util::now()], 'id = :id', ['id' => $invoiceId]);
    }

    /** Finalisasi: kunci data + nomor, simpan snapshot. Gagal bila masih ada error. */
    public static function finalize(int $invoiceId, bool $force = false): array
    {
        $v = self::validate($invoiceId);
        if ($v['errors'] && !$force) return $v;
        return Db::transaction(function () use ($invoiceId, $v) {
            self::recalc($invoiceId);
            $inv = self::find($invoiceId);
            $snap = self::snapshot($invoiceId);
            Db::update('invoices', [
                'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE),
                'finalized_at' => Util::now(),
                'status' => 'siap_kirim',
                'updated_at' => Util::now(),
            ], 'id = :id', ['id' => $invoiceId]);
            if (!Db::val('SELECT COUNT(*) FROM invoice_versions WHERE invoice_id = ? AND version = ?', [$invoiceId, (int)$inv['version']])) {
                Db::insert('invoice_versions', [
                    'invoice_id' => $invoiceId, 'version' => (int)$inv['version'], 'number' => $inv['number'],
                    'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE), 'reason' => 'Finalisasi awal',
                    'total_before' => (float)$inv['total'], 'total_after' => (float)$inv['total'],
                    'created_by' => Auth::username(), 'created_at' => Util::now(),
                ]);
            }
            self::recalc($invoiceId);
            Audit::log('invoice_difinalisasi', 'invoice', $invoiceId, null, ['total' => $inv['total']], 'Peringatan: ' . count($v['warnings']));
            return ['errors' => [], 'warnings' => $v['warnings']];
        });
    }

    public static function markSent(int $invoiceId, string $mode = 'semi', string $phone = '', string $message = ''): void
    {
        $inv = self::find($invoiceId);
        if (!$inv) return;
        Db::update('invoices', ['sent_at' => Util::now(), 'updated_at' => Util::now()], 'id = :id', ['id' => $invoiceId]);
        Db::insert('wa_log', [
            'invoice_id' => $invoiceId, 'customer_id' => (int)$inv['customer_id'], 'mode' => $mode,
            'phone' => $phone, 'message' => $message, 'status' => 'terkirim',
            'created_by' => Auth::username(), 'created_at' => Util::now(),
        ]);
        self::recalc($invoiceId);
        Audit::log('invoice_dikirim', 'invoice', $invoiceId, null, ['mode' => $mode, 'phone' => $phone]);
    }

    /**
     * Revisi invoice yang sudah difinalisasi. Versi lama disimpan, nomor utama tetap + penanda -R{n}.
     */
    public static function revise(int $invoiceId, string $reason, bool $paksa = false): array
    {
        $inv = self::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        if (empty($inv['finalized_at'])) { self::recalc($invoiceId); return self::find($invoiceId); }

        // Tidak ada yang berubah (mis. tombol ADA ditekan lagi pada barang yang sudah ADA):
        // jangan menaikkan versi & mengganti nomor invoice. Revisi manual dari admin tetap dibuat.
        if (!$paksa) {
            self::recalc($invoiceId);
            if (!self::berubahDariSnapshot($invoiceId)) return self::find($invoiceId);
        }

        return Db::transaction(function () use ($inv, $invoiceId, $reason) {
            $totalBefore = (float)$inv['total'];
            $snapBefore  = $inv['snapshot'] ?: json_encode(self::snapshot($invoiceId), JSON_UNESCAPED_UNICODE);
            $newVersion  = (int)$inv['version'] + 1;
            $base        = preg_replace('/-R\d+$/', '', (string)$inv['number']);
            $newNumber   = $base . '-R' . ($newVersion - 1);

            self::recalc($invoiceId);
            $after = self::find($invoiceId);
            $snapAfter = self::snapshot($invoiceId);

            Db::insert('invoice_versions', [
                'invoice_id' => $invoiceId, 'version' => $newVersion, 'number' => $newNumber,
                'snapshot' => json_encode($snapAfter, JSON_UNESCAPED_UNICODE), 'reason' => $reason,
                'total_before' => $totalBefore, 'total_after' => (float)$after['total'],
                'created_by' => Auth::username(), 'created_at' => Util::now(),
            ]);
            // simpan juga versi sebelumnya bila belum tercatat
            if (!Db::val('SELECT COUNT(*) FROM invoice_versions WHERE invoice_id = ? AND version = ?', [$invoiceId, (int)$inv['version']])) {
                Db::insert('invoice_versions', [
                    'invoice_id' => $invoiceId, 'version' => (int)$inv['version'], 'number' => $inv['number'],
                    'snapshot' => $snapBefore, 'reason' => 'Versi sebelum revisi',
                    'total_before' => $totalBefore, 'total_after' => $totalBefore,
                    'created_by' => Auth::username(), 'created_at' => Util::now(),
                ]);
            }

            Db::update('invoices', [
                'version'  => $newVersion,
                'number'   => $newNumber,
                'snapshot' => json_encode($snapAfter, JSON_UNESCAPED_UNICODE),
                'png_path' => '', 'pdf_path' => '', 'halaman' => '',
                'updated_at' => Util::now(),
            ], 'id = :id', ['id' => $invoiceId]);

            self::recalc($invoiceId);
            Audit::log('invoice_direvisi', 'invoice', $invoiceId,
                ['total' => $totalBefore, 'nomor' => $inv['number'], 'versi' => (int)$inv['version']],
                ['total' => (float)$after['total'], 'nomor' => $newNumber, 'versi' => $newVersion], $reason);
            return self::find($invoiceId);
        });
    }

    /** Bandingkan isi & angka invoice sekarang dengan snapshot terakhir yang dikunci. */
    private static function berubahDariSnapshot(int $invoiceId): bool
    {
        $inv = self::find($invoiceId);
        $lama = json_decode((string)($inv['snapshot'] ?? ''), true);
        if (!is_array($lama)) return true;
        $baru = self::snapshot($invoiceId);
        // v1.7.0: snapshot lama belum punya 'diskon_voucher' — samakan agar invoice lama tidak dianggap berubah
        // v1.9.0: snapshot lama belum punya penanda 'rs' per barang — samakan juga
        $ambil = function (array $x) {
            $r = ($x['ringkasan'] ?? []) + ['diskon_voucher' => 0];
            unset($r['dibayar'], $r['sisa']);   // pembayaran masuk / dibatalkan tidak mengubah tagihan, jadi bukan alasan revisi (-R)
            ksort($r);
            $it = array_map(function ($i) { $i = (array)$i + ['rs' => 0]; ksort($i); return $i; }, (array)($x['items'] ?? []));
            return json_encode([$it, $r]);
        };
        return $ambil($lama) !== $ambil($baru);
    }

    /** @var array<int,string[]>|null antrean invoice yang menunggu dihitung ulang (lihat tunda()) */
    private static ?array $antre = null;

    /**
     * Jalankan banyak perubahan sekaligus, lalu hitung ulang / revisi tiap invoice SEKALI di akhir.
     * Dipakai tulis cepat, hapus massal, packing massal, dan gabung customer.
     */
    public static function tunda(callable $fn, string $label = '', ?array &$tahan = null)
    {
        if (self::$antre !== null) return $fn();          // sudah di dalam tunda() lain
        self::$antre = [];
        try {
            $hasil = $fn();
        } catch (Throwable $e) {
            self::$antre = null;
            throw $e;
        }
        $antre = self::$antre;
        self::$antre = null;
        foreach ($antre as $id => $alasan) {
            $alasan = array_values(array_unique($alasan));
            // simpan bertahap: invoice yang sudah final direvisi nanti, sekali saja, oleh pemanggil
            if ($tahan !== null && !empty(Db::val('SELECT finalized_at FROM invoices WHERE id = ?', [(int)$id]))) {
                $tahan[(int)$id] = $alasan;
                continue;
            }
            $teks = count($alasan) === 1 ? $alasan[0]
                : ($label !== '' ? $label . ': ' : '') . count($alasan) . ' perubahan (' . implode('; ', array_slice($alasan, 0, 5)) . (count($alasan) > 5 ? '; …' : '') . ')';
            self::touchAfterChange((int)$id, mb_substr($teks, 0, 900));
        }
        return $hasil;
    }

    /** Perubahan setelah finalisasi otomatis memicu revisi. */
    public static function touchAfterChange(int $invoiceId, string $reason): void
    {
        if (self::$antre !== null) { self::$antre[$invoiceId][] = $reason; return; }
        $inv = self::find($invoiceId);
        if (!$inv) return;
        if (!empty($inv['finalized_at'])) self::revise($invoiceId, $reason);
        else self::recalc($invoiceId);
        // v39: Bila customer yang sama jajan lagi di trip baru dan masih punya sisa kurang bayar di trip sebelumnya,
        // otomatis tarik sisa tanggungan itu ke kolom Tagihan Sebelumnya (prev_balance) di invoice baru ini.
        self::autoTarikTanggunganLama($invoiceId);
        // saldo trip sebelumnya (dari kelebihan bayar) otomatis memotong tagihan invoice baru
        PaymentRepo::autoPakaiSaldo($invoiceId);
    }

    /**
     * v39: Tarik otomatis sisa kurang bayar (tanggungan) dari trip sebelumnya HANYA ketika customer yang sama
     * jajan lagi (punya barang aktif) di trip baru ini. Bila customer tidak jajan di trip baru, tanggungannya
     * tetap diam sebagai gantungan di buku trip lama.
     */
    public static function autoTarikTanggunganLama(int $invoiceId): float
    {
        if ($invoiceId <= 0) return 0.0;
        return Db::transaction(function () use ($invoiceId) {
            $cid = (int)Db::val('SELECT customer_id FROM invoices WHERE id = ?', [$invoiceId], 0);
            if ($cid <= 0) return 0.0;
            Db::val('SELECT id FROM customers WHERE id = ?' . Db::kunci(), [$cid], 0);
            $invNow = Db::first('SELECT * FROM invoices WHERE id = ?' . Db::kunci(), [$invoiceId]);
            if (!$invNow || $invNow['status'] === 'batal' || !empty($invNow['deleted_at'])) return 0.0;
            $tripBaru = (int)($invNow['trip_id'] ?? 0);
            if ($tripBaru <= 0 || (float)($invNow['item_total'] ?? 0) <= 0.5) return 0.0;

            $invoiceTerbaru = (int)Db::val(
                "SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL
                 ORDER BY id DESC LIMIT 1" . Db::kunci(),
                [$cid],
                0
            );
            if ($invoiceTerbaru !== $invoiceId) return 0.0;

            $gantungan = Db::all(
                "SELECT * FROM invoices
                 WHERE customer_id = ? AND id < ? AND trip_id <> ? AND status <> 'batal' AND deleted_at IS NULL
                   AND total > 0.5 AND balance > 0.5
                 ORDER BY id ASC" . Db::kunci(),
                [$cid, $invoiceId, $tripBaru]
            );
            if (!$gantungan) return 0.0;

            $tambahanPrev = 0.0;
            $catatanList = [];
            foreach ($gantungan as $g) {
                $lama = $g;
                if (!$lama || $lama['status'] === 'batal' || !empty($lama['deleted_at'])) continue;
                $sisa = Util::idr((float)($lama['balance'] ?? 0));
                if ($sisa <= 0.5) continue;

                Db::insert('payments', [
                    'customer_id' => $cid,
                    'invoice_id'  => (int)$lama['id'],
                    'trip_id'     => (int)($lama['trip_id'] ?? 0),
                    'amount'      => $sisa,
                    'kind'        => 'pelunasan',
                    'method'      => 'penyesuaian',
                    'sender_name' => 'Sistem (Alih Tagihan)',
                    'paid_at'     => Util::today(),
                    'note'        => 'Tanggungan dialihkan otomatis ke invoice trip baru ' . $invNow['number'],
                    'created_by'  => Auth::username() ?: 'system',
                    'created_at'  => Util::now(),
                ]);
                self::recalc((int)$lama['id']);
                $tambahanPrev += $sisa;
                $catatanList[] = 'Tanggungan ' . Util::rp($sisa) . ' dari ' . $lama['number'];
            }
            if ($tambahanPrev > 0) {
                $prevBaru = Util::idr((float)$invNow['prev_balance'] + $tambahanPrev);
                $noteBaru = trim(((string)$invNow['notes']) . ' [' . implode('; ', $catatanList) . ']');
                Db::update('invoices', [
                    'prev_balance' => $prevBaru,
                    'notes'        => mb_substr($noteBaru, 0, 1000),
                    'updated_at'   => Util::now(),
                ], 'id = :id', ['id' => $invoiceId]);
                self::recalc($invoiceId);
                Audit::log('invoice_tarik_tanggungan', 'invoice', $invoiceId, null, [
                    'tambahan_prev_balance' => $tambahanPrev,
                    'rincian' => $catatanList,
                ]);
            }
            return $tambahanPrev;
        });
    }

    /**
     * Hapus invoice dari daftar kerja (soft delete).
     * Dipakai untuk invoice salah catat atau customer "hit and run".
     * Data tidak dimusnahkan: seluruh isinya tetap tersimpan dan tercatat di audit log,
     * sehingga masih bisa dipulihkan bila ternyata salah hapus.
     */
    public static function softDelete(int $invoiceId, string $reason = ''): array
    {
        $inv = self::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        if (!empty($inv['deleted_at'])) return ['order' => 0, 'pembayaran' => 0];

        $bayar = (int)Db::val('SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$invoiceId], 0);
        if ($bayar > 0) {
            throw new RuntimeException('Invoice ini sudah punya ' . $bayar . ' pembayaran tercatat. ' .
                'Batalkan dulu pencocokan pembayarannya di halaman invoice, baru invoice bisa dihapus.');
        }
        $orders = Db::all('SELECT id, item_name FROM orders WHERE invoice_id = ? AND deleted_at IS NULL', [$invoiceId]);
        Db::transaction(function () use ($invoiceId, $inv, $orders, $reason) {
            // satu cap waktu yang sama untuk invoice & barangnya → saat dipulihkan, hanya barang ini yang kembali
            $t = Util::now();
            foreach ($orders as $o) {
                Db::update('orders', ['deleted_at' => $t, 'updated_at' => $t], 'id = :id', ['id' => (int)$o['id']]);
            }
            Db::update('invoices', [
                'status'       => 'batal',
                'item_total' => 0, 'total' => 0, 'paid' => 0, 'balance' => 0,   // v1.7.8: invoice batal tidak membawa angka lama
                'cancelled_at' => $inv['cancelled_at'] ?: $t,
                'deleted_at'   => $t,
                'notes'        => trim((string)$inv['notes'] . ' [Dihapus: ' . ($reason ?: 'tanpa alasan') . ']'),
                'updated_at'   => Util::now(),
            ], 'id = :id', ['id' => $invoiceId]);
            Voucher::tarik($invoiceId); Referral::tarik($invoiceId);   // v1.7.0: hadiah yang belum terpakai ditarik
            Voucher::lepasDariInvoice($invoiceId);   // v17: voucher kembali ke customer
        });
        try { ShipmentRepo::batalkanDraft($invoiceId); } catch (Throwable $e) { @error_log('batalkanDraft: ' . $e->getMessage()); }   // v1.9.3
        Audit::log('invoice_dihapus', 'invoice', $invoiceId, $inv, null,
            $reason . ' — ' . count($orders) . ' barang ikut dihapus.');
        StokLebih::sinkronInvoice($invoiceId);
        try { Prioritas::selaraskan((int)$inv['customer_id']); } catch (Throwable $e) { @error_log('Prioritas: ' . $e->getMessage()); }
        self::hadiahDitarikSetelahBatal($invoiceId, $reason);
        return ['order' => count($orders), 'pembayaran' => 0];
    }

    /** Kembalikan invoice yang tadinya dihapus (beserta barangnya). */
    public static function restore(int $invoiceId): void
    {
        $inv = self::find($invoiceId);
        if (!$inv || empty($inv['deleted_at'])) return;
        Db::transaction(function () use ($invoiceId, $inv) {
            // hanya barang yang ikut terhapus bersama invoice (barang yang sebelumnya sudah dihapus sendiri tetap terhapus)
            $n = Db::run('UPDATE orders SET deleted_at = NULL, updated_at = ? WHERE invoice_id = ? AND deleted_at = ?', [Util::now(), $invoiceId, $inv['deleted_at']])->rowCount();
            if ($n === 0) {
                // data lama (sebelum v1.3) bisa berselisih beberapa detik dengan waktu hapus invoice
                $t = strtotime((string)$inv['deleted_at']);
                Db::run('UPDATE orders SET deleted_at = NULL, updated_at = ? WHERE invoice_id = ? AND deleted_at BETWEEN ? AND ?',
                    [Util::now(), $invoiceId, date('Y-m-d H:i:s', $t - 3), date('Y-m-d H:i:s', $t + 3)]);
            }
            Db::update('invoices', ['deleted_at' => null, 'cancelled_at' => null, 'status' => 'draft', 'updated_at' => Util::now()], 'id = :id', ['id' => $invoiceId]);
            // v1.9.3: customer yang sudah digabung — invoice ikut ke customer tujuan (barangnya sudah dipindah saat penggabungan)
            $tujuan = (int)Db::val('SELECT merged_into FROM customers WHERE id = ?', [(int)$inv['customer_id']], 0);
            for ($i = 0; $tujuan > 0 && $i < 5; $i++) {
                $lanjut = (int)Db::val('SELECT merged_into FROM customers WHERE id = ?', [$tujuan], 0);
                if ($lanjut <= 0) break;
                $tujuan = $lanjut;
            }
            if ($tujuan > 0) {
                $bentrok = (int)Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND period_id = ? AND trip_id = ? AND id <> ?", [$tujuan, (int)$inv['period_id'], (int)$inv['trip_id'], $invoiceId], 0);
                if (!$bentrok) {
                    Db::update('invoices', ['customer_id' => $tujuan], 'id = :id', ['id' => $invoiceId]);
                    Db::run('UPDATE orders SET customer_id = ? WHERE invoice_id = ?', [$tujuan, $invoiceId]);
                    Db::run('UPDATE payments SET customer_id = ? WHERE invoice_id = ?', [$tujuan, $invoiceId]);
                }
            }
        });
        self::recalc($invoiceId);
        Audit::log('invoice_dipulihkan', 'invoice', $invoiceId, null, self::find($invoiceId), 'Dipulihkan admin');
        StokLebih::sinkronInvoice($invoiceId);
        try { Prioritas::selaraskan((int)$inv['customer_id']); } catch (Throwable $e) { @error_log('Prioritas: ' . $e->getMessage()); }
        try { ReadyStock::invoiceDipulihkan($invoiceId); } catch (Throwable $e) { @error_log('ReadyStock::invoiceDipulihkan: ' . $e->getMessage()); }
    }

    public static function cancel(int $invoiceId, string $reason): void
    {
        $inv = self::find($invoiceId);
        if (!$inv || $inv['status'] === 'batal') return;
        $bayar = (int)Db::val('SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$invoiceId], 0);
        if ($bayar > 0) {
            throw new RuntimeException('Invoice ini sudah punya ' . $bayar . ' pembayaran tercatat. Batalkan dulu pencocokan ' .
                'pembayarannya (atau alihkan jadi store credit), baru invoice bisa dibatalkan.');
        }
        // Barangnya ikut dinonaktifkan. Dulu barang invoice batal tetap aktif: masih terhitung di daftar
        // order & laporan, dan ikut "hidup lagi" begitu customer yang sama order lagi di periode itu.
        Db::transaction(function () use ($invoiceId, $inv, $reason) {
            Db::run('UPDATE orders SET deleted_at = ?, updated_at = ? WHERE invoice_id = ? AND deleted_at IS NULL', [Util::now(), Util::now(), $invoiceId]);
            Db::update('invoices', ['status' => 'batal', 'item_total' => 0, 'total' => 0, 'paid' => 0, 'balance' => 0, 'cancelled_at' => Util::now(), 'notes' => trim((string)$inv['notes'] . ' [Dibatalkan: ' . $reason . ']'), 'updated_at' => Util::now()], 'id = :id', ['id' => $invoiceId]);
            Voucher::tarik($invoiceId); Referral::tarik($invoiceId);   // v1.7.0: hadiah yang belum terpakai ditarik
            Voucher::lepasDariInvoice($invoiceId);   // v17: voucher kembali ke customer
        });
        Audit::log('invoice_dibatalkan', 'invoice', $invoiceId, $inv, null, $reason);
        try { ShipmentRepo::batalkanDraft($invoiceId); } catch (Throwable $e) { @error_log('batalkanDraft: ' . $e->getMessage()); }   // v1.9.3
        StokLebih::sinkronInvoice($invoiceId);
        try { Prioritas::selaraskan((int)$inv['customer_id']); } catch (Throwable $e) { @error_log('Prioritas: ' . $e->getMessage()); }
        self::hadiahDitarikSetelahBatal($invoiceId, $reason);
    }

    /** v1.9.0: invoice dibatalkan/dihapus → stok Ready Stock di dalamnya kembali, poin & hadiah referral bertingkat ditarik. */
    private static function hadiahDitarikSetelahBatal(int $invoiceId, string $alasan): void
    {
        try { ReadyStock::invoiceDibatalkan($invoiceId, $alasan); } catch (Throwable $e) { @error_log('ReadyStock::invoiceDibatalkan: ' . $e->getMessage()); }
        $inv = self::find($invoiceId);
        if ($inv) {
            try { Poin::selaraskan($inv); } catch (Throwable $e) { @error_log('Poin::selaraskan: ' . $e->getMessage()); }
            try { Referral::tierSelaraskan($inv); } catch (Throwable $e) { @error_log('Referral::tierSelaraskan: ' . $e->getMessage()); }
        }
    }

    public static function checklist(int $invoiceId): array
    {
        $inv = self::full($invoiceId);
        if (!$inv) return [];
        $qty = 0; $foto = 0; $dicek = 0;
        foreach ($inv['orders'] as $o) {
            if ((int)$o['takeout'] === 1) continue;
            $qty += self::billedQty($o);
            if (!empty($o['photo'])) $foto++;
            if ($o['status'] !== 'belum_dicek') $dicek++;
        }
        $jenis = count(array_filter($inv['orders'], fn($o) => (int)$o['takeout'] !== 1));
        return [
            'nama_invoice'   => $inv['customer']['invoice_name'] ?? '-',
            'wa'             => Util::phonePretty($inv['customer']['wa'] ?? ''),
            'jenis_barang'   => $jenis,
            'total_qty'      => $qty,
            'total'          => (float)$inv['total'],
            'dibayar'        => (float)$inv['paid'],
            'sisa'           => (float)$inv['balance'],
            'pakai_foto'     => Settings::bool('invoice_show_photo', false),
            'foto_lengkap'   => $jenis > 0 && $foto === $jenis,
            'foto_terisi'    => $foto . '/' . $jenis,
            'packing_selesai'=> $jenis > 0 && $dicek === $jenis,
            'packing_status' => $dicek . '/' . $jenis,
            'versi'          => (int)$inv['version'],
            'nomor'          => $inv['number'],
        ];
    }
}
