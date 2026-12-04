<?php
/** PaymentRepo - alokasi DP & pembayaran ke invoice, termasuk lebih/kurang bayar dan pembatalan. */
class PaymentRepo
{
    public const KINDS = [
        'dp' => 'DP', 'sebagian' => 'Pembayaran Sebagian', 'pelunasan' => 'Pelunasan',
        'refund' => 'Refund (keluar)', 'lainnya' => 'Lainnya',
    ];

    /** Jenis yang boleh dipilih di formulir "Catat Pembayaran". Refund tidak ada di sini: uang keluar dicatat lewat menu Saldo refund. */
    public static function jenisInput(): array { $k = self::KINDS; unset($k['refund']); return $k; }

    public static function find(int $id): ?array { return Db::first('SELECT * FROM payments WHERE id = ?', [$id]); }

    /**
     * Daftar metode pembayaran untuk dropdown.
     * Diambil dari Pengaturan supaya bisa ditambah sendiri tanpa mengubah kode.
     */
    public static function metode(): array
    {
        $teks = Settings::get('payment_methods', 'BCA, QRIS, Tunai');
        $out = [];
        foreach (preg_split('/[,\n]/', $teks) as $m) {
            $m = trim((string)$m);
            if ($m !== '' && !in_array($m, $out, true)) $out[] = $m;
        }
        return $out ?: ['BCA'];
    }

    /** Sisa nominal mutasi bank yang belum dialokasikan. */
    public static function bankRemaining(int $bankTxId): float
    {
        $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$bankTxId]);
        if (!$tx) return 0.0;
        $used = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE bank_tx_id = ? AND voided_at IS NULL', [$bankTxId], 0);
        return Util::idr((float)$tx['amount'] - $used);
    }

    /**
     * Catat pembayaran. Bisa dari mutasi bank atau input manual.
     * invoiceId null = saldo customer (belum dialokasikan ke invoice tertentu).
     */
    public static function record(array $d): int
    {
        return (int)Db::transaction(function () use ($d) {
            if (!empty($d['bank_tx_id'])) Db::val('SELECT id FROM bank_transactions WHERE id = ?' . Db::kunci(), [(int)$d['bank_tx_id']], 0);
            if (!empty($d['invoice_id'])) Db::val('SELECT id FROM invoices WHERE id = ?' . Db::kunci(), [(int)$d['invoice_id']], 0);
            if (!empty($d['cegah_dobel']) && !empty($d['invoice_id'])) {
                $kembar = Db::val('SELECT id FROM payments WHERE invoice_id = ? AND amount = ? AND method = ? AND (bank_tx_id IS NULL OR bank_tx_id = 0)
                                   AND voided_at IS NULL AND created_by = ? AND created_at >= ? LIMIT 1',
                    [(int)$d['invoice_id'], Util::idr(Util::parseHarga($d['amount'] ?? 0)), (string)($d['method'] ?? ''), Auth::username(), date('Y-m-d H:i:s', time() - 60)], 0);
                if ($kembar) throw new RuntimeException('Pembayaran yang sama persis baru saja dicatat (kurang dari 1 menit lalu) — tidak dicatat dua kali. Kalau memang ada dua transfer dengan nominal sama, tunggu 1 menit lalu catat lagi.');
            }
            return self::catatSatu($d);
        });
    }

    private static function catatSatu(array $d): int
    {
        $customerId = (int)($d['customer_id'] ?? 0);
        $customer = CustomerRepo::resolve($customerId);
        if (!$customer) throw new RuntimeException('Customer wajib dipilih.');
        $customerId = (int)$customer['id'];

        $invoiceId = !empty($d['invoice_id']) ? (int)$d['invoice_id'] : null;
        if ($invoiceId) {
            $inv = InvoiceRepo::find($invoiceId);
            if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
            if ((int)$inv['customer_id'] !== $customerId) throw new RuntimeException('Invoice bukan milik customer yang dipilih.');
        }

        $amount = Util::idr(Util::parseHarga($d['amount'] ?? 0));
        if ($amount <= 0) throw new InvalidArgumentException('Nominal pembayaran harus lebih dari nol.');
        if ($invoiceId && !empty($inv['deleted_at'])) throw new RuntimeException('Invoice ini sudah dihapus. Pulihkan dulu atau pilih invoice lain.');
        if ($invoiceId && ($inv['status'] ?? '') === 'batal') throw new RuntimeException('Invoice ini sudah dibatalkan. Pulihkan dulu atau pilih invoice lain.');
        if (($d['kind'] ?? '') === 'refund') throw new RuntimeException('Refund (uang keluar) tidak dicatat sebagai pembayaran masuk. Pakai menu Saldo refund.');

        $bankTxId = !empty($d['bank_tx_id']) ? (int)$d['bank_tx_id'] : null;
        $txTripId = 0;
        if ($bankTxId) {
            $txRow = Db::first('SELECT direction, trip_id FROM bank_transactions WHERE id = ?', [$bankTxId]);
            $arah = (string)($txRow['direction'] ?? '');
            $txTripId = (int)($txRow['trip_id'] ?? 0);
            if ($arah !== '' && $arah !== 'CR') throw new RuntimeException('Mutasi ini adalah uang KELUAR dari rekening, jadi tidak bisa dicatat sebagai pembayaran customer.');
            $sisa = self::bankRemaining($bankTxId);
            if ($amount > $sisa + 0.5) {
                throw new RuntimeException('Nominal melebihi sisa mutasi yang belum dialokasikan (' . Util::rp($sisa) . '). Satu transaksi tidak boleh dicocokkan dua kali.');
            }
        }

        $kind = $d['kind'] ?? 'dp';
        if (!array_key_exists($kind, self::KINDS)) $kind = 'lainnya';

        $tripFinal = $invoiceId
            ? TripRepo::tripInvoice($invoiceId)
            : ((int)($d['trip_id'] ?? 0) ?: ($txTripId ?: (TripKerja::id() ?: TripRepo::bawaan())));

        $id = Db::insert('payments', [
            'customer_id' => $customerId,
            'invoice_id'  => $invoiceId,
            'bank_tx_id'  => $bankTxId,
            'amount'      => $amount,
            'kind'        => $kind,
            'method'      => (string)($d['method'] ?? 'BCA'),
            'sender_name' => (string)($d['sender_name'] ?? ''),
            'paid_at'     => Util::tanggalValid($d['paid_at'] ?? null),
            'note'        => (string)($d['note'] ?? ''),
            'created_by'  => Auth::username(),
            'created_at'  => Util::now(),
            // v37: buku trip — mengikuti trip invoice atau buku trip aktif yang sedang dibuka
            'trip_id'     => $tripFinal,
        ]);

        if (!empty($d['sender_name']) && !empty($d['save_alias'])) {
            CustomerRepo::addAlias($customerId, (string)$d['sender_name'], 'bank');
        }
        if ($bankTxId) self::syncBankStatus($bankTxId, $customerId);
        if ($bankTxId && $invoiceId) Db::update('bank_transactions', ['trip_id' => TripRepo::tripInvoice($invoiceId)], 'id = :id', ['id' => $bankTxId]);
        if ($invoiceId) InvoiceRepo::recalc($invoiceId);

        Audit::log('pembayaran_dicatat', 'payment', $id, null, [
            'customer_id' => $customerId, 'invoice_id' => $invoiceId, 'amount' => $amount, 'kind' => $kind, 'bank_tx_id' => $bankTxId, 'trip_id' => $tripFinal,
        ]);
        return $id;
    }

    public static function void(int $paymentId, string $reason = '', bool $dariSistem = false): void
    {
        Db::transaction(function () use ($paymentId, $reason, $dariSistem) {
            Db::val('SELECT id FROM payments WHERE id = ?' . Db::kunci(), [$paymentId], 0);
            $p = self::find($paymentId);
            if (!$p || $p['voided_at']) return;
            if (!$dariSistem && (int)Db::val('SELECT COUNT(*) FROM shopee_checkouts WHERE payment_id = ? AND cancelled_at IS NULL', [$paymentId], 0) > 0) {
                throw new RuntimeException('Pembayaran ini berasal dari Checkout Shopee. Ubah atau batalkan dari menu Pengiriman › CO Shopee supaya datanya tetap cocok.');
            }
            $metode = (string)$p['method'];
            $amount = (float)$p['amount'];
            if ($metode === 'penyesuaian' && $amount < 0) {
                self::batalkanKreditPenyesuaian($p);
            } elseif ($amount > 0 && !empty($p['invoice_id'])) {
                foreach (Db::all("SELECT * FROM payments WHERE invoice_id = ? AND method = 'penyesuaian' AND amount < 0 AND voided_at IS NULL ORDER BY id DESC", [(int)$p['invoice_id']]) as $adj) {
                    self::batalkanKreditPenyesuaian($adj);
                    Db::update('payments', ['voided_at' => Util::now(), 'void_reason' => 'Ikut batal: pembayaran #' . $paymentId . ' dibatalkan'], 'id = :id', ['id' => (int)$adj['id']]);
                }
                if ($metode === 'store credit') self::kembalikanKredit($p);
            }
            Db::update('payments', ['voided_at' => Util::now(), 'void_reason' => $reason], 'id = :id', ['id' => $paymentId]);
            if (!empty($p['invoice_id'])) InvoiceRepo::recalc((int)$p['invoice_id']);
            if (!empty($p['bank_tx_id'])) self::syncBankStatus((int)$p['bank_tx_id'], null);
            try { Db::run("UPDATE payment_proofs SET status = 'menunggu', payment_id = NULL WHERE payment_id = ? AND status = 'disetujui'", [$paymentId]); } catch (Throwable $e) { @error_log('void->bukti: ' . $e->getMessage()); }
            Audit::log('pencocokan_dibatalkan', 'payment', $paymentId, $p, null, $reason);
        });
    }

    private static function batalkanKreditPenyesuaian(array $adj): void
    {
        $nilai = -(float)$adj['amount'];
        $c = !empty($adj['credit_id'])
            ? Db::first('SELECT * FROM store_credits WHERE id = ?', [(int)$adj['credit_id']])
            : Db::first("SELECT * FROM store_credits WHERE customer_id = ? AND source_invoice_id = ? AND ABS(amount - ?) < 0.5 AND status <> 'batal' ORDER BY id DESC",
                        [(int)$adj['customer_id'], (int)$adj['invoice_id'], $nilai]);
        if (!$c) return;
        if ((string)$c['kind'] === 'refund') {
            throw new RuntimeException('Kelebihan bayar invoice ini sudah DIREFUND (uang sudah ditransfer balik). Pembatalan tidak bisa dilakukan otomatis — catat koreksinya secara manual.');
        }
        if ((float)$c['used_amount'] > 0.5) {
            $ke = !empty($c['target_invoice_id']) ? InvoiceRepo::find((int)$c['target_invoice_id']) : null;
            throw new RuntimeException('Saldo dari kelebihan bayar invoice ini sudah terpakai' . ($ke ? ' di invoice ' . $ke['number'] : '') .
                '. Batalkan dulu pemakaian saldo tersebut (baris "store credit" di invoice itu), lalu ulangi.');
        }
        Db::update('store_credits', ['status' => 'batal', 'note' => trim((string)$c['note'] . ' | dibatalkan ' . Util::today())], 'id = :id', ['id' => (int)$c['id']]);
    }

    private static function kembalikanKredit(array $p): void
    {
        $sisa = (float)$p['amount'];
        $daftar = !empty($p['credit_id'])
            ? Db::all('SELECT * FROM store_credits WHERE id = ?', [(int)$p['credit_id']])
            : Db::all("SELECT * FROM store_credits WHERE customer_id = ? AND target_invoice_id = ? AND used_amount > 0 AND kind <> 'refund' AND status <> 'batal' ORDER BY id DESC",
                      [(int)$p['customer_id'], (int)$p['invoice_id']]);
        foreach ($daftar as $c) {
            if ($sisa <= 0.004) break;
            $balik = min($sisa, (float)$c['used_amount']);
            if ($balik <= 0) continue;
            Db::update('store_credits', ['used_amount' => Util::money((float)$c['used_amount'] - $balik), 'status' => 'aktif'], 'id = :id', ['id' => (int)$c['id']]);
            $sisa -= $balik;
        }
    }

    public static function syncBankStatus(int $bankTxId, ?int $customerId): void
    {
        $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$bankTxId]);
        if (!$tx) return;
        $used = (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE bank_tx_id = ? AND voided_at IS NULL', [$bankTxId], 0);
        $status = ($used <= 0.5 || (float)$tx['amount'] - $used > 0.5) ? 'unmatched' : 'matched';
        if ((string)$tx['status'] === 'ignored' && $used <= 0.5) $status = 'ignored';
        $row = ['status' => $status];
        if ($used > 0.5) {
            $tr = Db::val('SELECT trip_id FROM payments WHERE bank_tx_id = ? AND voided_at IS NULL ORDER BY id ASC LIMIT 1', [$bankTxId], null);
            if ($tr !== null) $row['trip_id'] = (int)$tr;
        }
        if ($used <= 0.5) $row['customer_id'] = null;
        elseif ($customerId) $row['customer_id'] = $customerId;
        Db::update('bank_transactions', $row, 'id = :id', ['id' => $bankTxId]);
    }

    public static function applyUnallocated(int $customerId, int $invoiceId): float
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) return 0;
        $invTrip = (int)($inv['trip_id'] ?? 0);
        $wTrip = $invTrip > 0 ? ' AND (trip_id = ? OR trip_id = 0 OR trip_id IS NULL)' : '';
        $args = $invTrip > 0 ? [$customerId, $invTrip] : [$customerId];
        $rows = Db::all('SELECT * FROM payments WHERE customer_id = ? AND invoice_id IS NULL AND voided_at IS NULL' . $wTrip . ' ORDER BY paid_at ASC, id ASC', $args);
        $total = 0;
        foreach ($rows as $p) {
            Db::update('payments', ['invoice_id' => $invoiceId, 'trip_id' => $invTrip], 'id = :id', ['id' => (int)$p['id']]);
            $total += (float)$p['amount'];
        }
        if ($total > 0) {
            InvoiceRepo::recalc($invoiceId);
            Audit::log('saldo_dialokasikan', 'invoice', $invoiceId, null, ['jumlah' => $total]);
        }
        return $total;
    }

    public static function overpayAmount(int $invoiceId): float
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) return 0;
        return max(0, Util::idr((float)$inv['paid'] - (float)$inv['total']));
    }

    public static function resolveOverpay(int $invoiceId, string $choice, string $note = ''): array
    {
        return Db::transaction(function () use ($invoiceId, $choice, $note) {
            Db::val('SELECT id FROM invoices WHERE id = ?' . Db::kunci(), [$invoiceId], 0);
            return self::resolveOverpayInti($invoiceId, $choice, $note);
        });
    }

    private static function resolveOverpayInti(int $invoiceId, string $choice, string $note): array
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $lebih = self::overpayAmount($invoiceId);
        if ($lebih <= 0) return ['amount' => 0, 'choice' => $choice];

        $customerId = (int)$inv['customer_id'];
        $kind = match ($choice) { 'refund' => 'refund', 'carry' => 'carry', default => 'saldo_trip' };

        $creditId = Db::insert('store_credits', [
            'customer_id' => $customerId,
            'amount' => $lebih,
            'used_amount' => 0,
            'source_invoice_id' => $invoiceId,
            'kind' => $kind,
            'status' => $kind === 'refund' ? 'selesai' : 'aktif',
            'note' => $note,
            'created_by' => Auth::username(),
            'created_at' => Util::now(),
        ]);

        Db::insert('payments', [
            'customer_id' => $customerId, 'invoice_id' => $invoiceId, 'bank_tx_id' => null, 'trip_id' => TripRepo::tripInvoice((int)$invoiceId),
            'amount' => -$lebih, 'kind' => 'lainnya', 'method' => 'penyesuaian', 'credit_id' => $creditId,
            'sender_name' => '', 'paid_at' => Util::today(),
            'note' => 'Kelebihan pembayaran dialihkan: ' . ($kind === 'refund' ? 'refund' : ($kind === 'carry' ? 'invoice berikutnya' : 'saldo lebih bayar')) . '. ' . $note,
            'created_by' => Auth::username(), 'created_at' => Util::now(),
        ]);
        InvoiceRepo::recalc($invoiceId);

        $target = null;
        if ($kind === 'carry') {
            $period = Periods::find((int)$inv['period_id']);
            $next   = Periods::next($period ?: Periods::current());
            $targetInvId = InvoiceRepo::ensureForCustomer($customerId, (int)$next['id'], (int)$inv['trip_id'], true);
            Db::insert('payments', [
                'customer_id' => $customerId, 'invoice_id' => $targetInvId, 'bank_tx_id' => null, 'trip_id' => TripRepo::tripInvoice((int)$targetInvId),
                'amount' => $lebih, 'kind' => 'dp', 'method' => 'store credit', 'credit_id' => $creditId, 'sender_name' => '',
                'paid_at' => Util::today(), 'note' => 'Pengalihan kelebihan bayar dari invoice ' . $inv['number'],
                'created_by' => Auth::username(), 'created_at' => Util::now(),
            ]);
            Db::update('store_credits', ['used_amount' => $lebih, 'status' => 'terpakai', 'target_invoice_id' => $targetInvId], 'id = :id', ['id' => $creditId]);
            InvoiceRepo::recalc($targetInvId);
            $target = $targetInvId;
        }

        Audit::log('kelebihan_bayar', 'invoice', $invoiceId, null, ['jumlah' => $lebih, 'pilihan' => $kind, 'target_invoice' => $target], $note);
        return ['amount' => $lebih, 'choice' => $kind, 'target_invoice_id' => $target, 'credit_id' => $creditId];
    }

    public static function jadikanSaldoTrip(int $invoiceId, string $note = ''): array
    {
        return Db::transaction(function () use ($invoiceId, $note) {
            Db::val('SELECT id FROM invoices WHERE id = ?' . Db::kunci(), [$invoiceId], 0);
            return self::jadikanSaldoTripInti($invoiceId, $note);
        });
    }

    private static function jadikanSaldoTripInti(int $invoiceId, string $note): array
    {
        $r = self::resolveOverpay($invoiceId, 'credit', $note);
        if (!empty($r['credit_id'])) {
            Db::update('store_credits', ['kind' => 'saldo_trip'], 'id = :id', ['id' => (int)$r['credit_id']]);
            $inv = InvoiceRepo::find($invoiceId);
            $baru = Db::all("SELECT id FROM invoices WHERE customer_id = ? AND id > ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 ORDER BY id ASC",
                [(int)$inv['customer_id'], $invoiceId]);
            foreach ($baru as $b) self::autoPakaiSaldo((int)$b['id']);
        }
        return $r;
    }

    public static function refundSaldo(int $creditId, string $note = ''): float
    {
        return Db::transaction(function () use ($creditId, $note) {
            Db::val('SELECT id FROM store_credits WHERE id = ?' . Db::kunci(), [$creditId], 0);
            return self::refundSaldoInti($creditId, $note);
        });
    }

    private static function refundSaldoInti(int $creditId, string $note): float
    {
        $c = Db::first('SELECT * FROM store_credits WHERE id = ?', [$creditId]);
        if (!$c || $c['status'] !== 'aktif') throw new RuntimeException('Saldo ini sudah tidak aktif.');
        $sisa = Util::idr((float)$c['amount'] - (float)$c['used_amount']);
        Db::update('store_credits', [
            'used_amount' => (float)$c['amount'], 'status' => 'selesai',
            'note' => trim((string)$c['note'] . ' | Sisa ' . Util::rp($sisa) . ' direfund transfer ' . Util::today() . ($note !== '' ? ' (' . $note . ')' : '')),
        ], 'id = :id', ['id' => $creditId]);
        Db::insert('store_credits', [
            'customer_id' => (int)$c['customer_id'], 'amount' => $sisa, 'used_amount' => $sisa,
            'source_invoice_id' => (int)$c['source_invoice_id'], 'kind' => 'refund', 'status' => 'selesai',
            'note' => 'Refund transfer dari saldo. ' . $note, 'created_by' => Auth::username(), 'created_at' => Util::now(),
        ]);
        Audit::log('saldo_direfund', 'customer', (int)$c['customer_id'], $c, null, Util::rp($sisa) . ' ' . $note);
        return $sisa;
    }

    public static function autoPakaiSaldo(int $invoiceId): float
    {
        return Db::transaction(function () use ($invoiceId) {
            $cid = (int)Db::val('SELECT customer_id FROM invoices WHERE id = ?' . Db::kunci(), [$invoiceId], 0);
            if ($cid) Db::all("SELECT id FROM store_credits WHERE customer_id = ? AND status = 'aktif' ORDER BY id" . Db::kunci(), [$cid]);
            return self::autoPakaiSaldoInti($invoiceId);
        });
    }

    private static function autoPakaiSaldoInti(int $invoiceId): float
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv || $inv['status'] === 'batal' || !empty($inv['deleted_at'])) return 0.0;
        $sisaTagihan = (float)$inv['balance'];
        if ($sisaTagihan <= 0.5) return 0.0;
        $kredit = Db::all("SELECT * FROM store_credits WHERE customer_id = ? AND status = 'aktif' AND kind IN ('saldo_trip', 'credit')
                           AND COALESCE(source_invoice_id, 0) < ? ORDER BY id ASC", [(int)$inv['customer_id'], $invoiceId]);
        $total = 0.0;
        foreach ($kredit as $c) {
            if ($sisaTagihan <= 0.5) break;
            $tersedia = (float)$c['amount'] - (float)$c['used_amount'];
            $ambil = Util::idr(min($tersedia, $sisaTagihan));
            if ($ambil <= 0) continue;
            $dipakai = (float)$c['used_amount'] + $ambil;
            Db::update('store_credits', ['used_amount' => $dipakai, 'target_invoice_id' => $invoiceId,
                'status' => $dipakai >= (float)$c['amount'] - 0.5 ? 'terpakai' : 'aktif'], 'id = :id', ['id' => (int)$c['id']]);
            $asal = $c['source_invoice_id'] ? InvoiceRepo::find((int)$c['source_invoice_id']) : null;
            Db::insert('payments', [
                'customer_id' => (int)$inv['customer_id'], 'invoice_id' => $invoiceId, 'bank_tx_id' => null, 'trip_id' => TripRepo::tripInvoice((int)$invoiceId),
                'amount' => $ambil, 'kind' => 'lainnya', 'method' => 'store credit', 'credit_id' => (int)$c['id'], 'sender_name' => '',
                'paid_at' => Util::today(),
                'note' => preg_match('/^(Cashback voucher|Hadiah referral)/', (string)$c['note']) ? 'Saldo ' . preg_replace('/\s*\(INV[^)]*\)\s*$/', '', (string)$c['note']) : 'Saldo trip sebelumnya' . ($asal ? ' (lebih bayar ' . $asal['number'] . ')' : ''),
                'created_by' => Auth::username() ?: 'sistem', 'created_at' => Util::now(),
            ]);
            $sisaTagihan -= $ambil;
            $total += $ambil;
        }
        if ($total > 0) {
            InvoiceRepo::recalc($invoiceId);
            Audit::log('saldo_trip_dipakai', 'invoice', $invoiceId, null, ['jumlah' => $total]);
        }
        return $total;
    }

    public static function saldoTrip(int $customerId): float
    {
        return (float)Db::val("SELECT COALESCE(SUM(amount - used_amount),0) FROM store_credits WHERE customer_id = ? AND status = 'aktif' AND kind IN ('saldo_trip', 'credit')", [$customerId], 0);
    }

    public static function creditBalance(int $customerId): float
    {
        return (float)Db::val("SELECT COALESCE(SUM(amount - used_amount),0) FROM store_credits WHERE customer_id = ? AND status = 'aktif'", [$customerId], 0);
    }

    public static function useCredit(int $customerId, int $invoiceId, float $amount, string $note = ''): float
    {
        return Db::transaction(function () use ($customerId, $invoiceId, $amount, $note) {
            Db::val('SELECT id FROM invoices WHERE id = ?' . Db::kunci(), [$invoiceId], 0);
            Db::all("SELECT id FROM store_credits WHERE customer_id = ? AND status = 'aktif' ORDER BY id" . Db::kunci(), [$customerId]);
            return self::useCreditInti($customerId, $invoiceId, $amount, $note);
        });
    }

    private static function useCreditInti(int $customerId, int $invoiceId, float $amount, string $note): float
    {
        $amount = Util::idr($amount);
        if ($amount <= 0) return 0;
        $sisaKredit = self::creditBalance($customerId);
        $inv = InvoiceRepo::find($invoiceId);
        $sisaTagihan = $inv ? max(0, (float)$inv['balance']) : 0;
        $pakai = min($amount, $sisaKredit, $sisaTagihan);
        if ($pakai <= 0) return 0;
        $sisa = $pakai;
        foreach (Db::all("SELECT * FROM store_credits WHERE customer_id = ? AND status = 'aktif' ORDER BY id ASC", [$customerId]) as $c) {
            if ($sisa <= 0.004) break;
            $tersedia = (float)$c['amount'] - (float)$c['used_amount'];
            $ambil = Util::idr(min($tersedia, $sisa));
            if ($ambil <= 0) continue;
            Db::update('store_credits', [
                'used_amount' => (float)$c['used_amount'] + $ambil,
                'status' => ((float)$c['used_amount'] + $ambil >= (float)$c['amount'] - 0.5) ? 'terpakai' : 'aktif',
                'target_invoice_id' => $invoiceId,
            ], 'id = :id', ['id' => (int)$c['id']]);
            Db::insert('payments', [
                'customer_id' => $customerId, 'invoice_id' => $invoiceId, 'bank_tx_id' => null, 'trip_id' => TripRepo::tripInvoice((int)$invoiceId),
                'amount' => $ambil, 'kind' => 'lainnya', 'method' => 'store credit', 'credit_id' => (int)$c['id'], 'sender_name' => '',
                'paid_at' => Util::today(), 'note' => 'Pemakaian store credit. ' . $note,
                'created_by' => Auth::username(), 'created_at' => Util::now(),
            ]);
            $sisa -= $ambil;
        }
        $pakai = Util::idr($pakai - max(0, $sisa));
        InvoiceRepo::recalc($invoiceId);
        Audit::log('store_credit_dipakai', 'invoice', $invoiceId, null, ['jumlah' => $pakai], $note);
        return $pakai;
    }
}
