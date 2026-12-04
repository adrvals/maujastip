<?php
/** ExpenseRepo - pengeluaran IDR & mata uang asing dengan snapshot kurs per transaksi. */
class ExpenseRepo
{
    public static function find(int $id): ?array { return Db::first('SELECT * FROM expenses WHERE id = ?', [$id]); }

    public static function categories(bool $activeOnly = true): array
    {
        return Db::all('SELECT * FROM expense_categories' . ($activeOnly ? ' WHERE active = 1' : '') . " ORDER BY CASE WHEN grup = 'modal' THEN 0 ELSE 1 END, sort ASC, name ASC");
    }

    /** Sumber dana: dipakai untuk menghitung nilai rupiah & mencocokkan dengan bank. */
    public const SUMBER = [
        'pocket'   => 'Pocket Valas BCA',
        'cc'       => 'Kartu Kredit BCA',
        'tunai'    => 'Tunai',
        'transfer' => 'Transfer BCA',
    ];
    public const GRUP = ['modal' => 'Modal barang', 'operasional' => 'Biaya operasional'];

    /** Jenis mutasi keluar yang BUKAN pengeluaran (supaya tidak terhitung dobel). */
    public const BUKAN = [
        'isi_pocket'       => 'Isi Pocket Valas',
        'bayar_cc'         => 'Bayar tagihan kartu kredit',
        'transfer_sendiri' => 'Transfer ke rekening sendiri / tarik tunai',
        'lainnya'          => 'Bukan pengeluaran (lainnya)',
    ];

    public static function labelSumber(array $e): string
    {
        $s = (string)($e['sumber'] ?? '');
        if ($s === 'pocket') return 'Pocket ' . $e['currency'];
        return self::SUMBER[$s] ?? ((string)($e['method'] ?? '') ?: '—');
    }

    /** Hitung nilai rupiah dari kurs khusus / kurs harian. @return array [rate, base, idr, status, source, note] */
    private static function kurs(string $currency, float $amount, string $date, array $d, string $note): array
    {
        if ($currency === 'IDR') return [1.0, 1, Util::idr($amount), 'terisi', 'idr', $note];
        if (isset($d['rate']) && Util::parseNum($d['rate']) > 0) {
            $rate = (float)Util::parseNum($d['rate']);
            $base = max(1, (int)($d['rate_base'] ?? Fx::base($currency)));
            return [$rate, $base, Fx::toIdr($amount, $rate, $base), 'terisi', 'override', trim($note) !== '' ? $note : 'Kurs khusus transaksi.'];
        }
        $r = Fx::rateFor($date, $currency);
        if ($r) return [(float)$r['rate'], (int)$r['base'], Fx::toIdr($amount, (float)$r['rate'], (int)$r['base']), 'terisi', 'kurs_harian', $note];
        return [0.0, (int)Fx::base($currency), 0.0, 'belum', '', $note];
    }

    /**
     * Buat pengeluaran. 1 pembelian = 1 pengeluaran; mutasi bank & tagihan kartu kredit
     * nanti hanya DICOCOKKAN ke baris ini, tidak membuat pengeluaran baru.
     *
     * Nilai rupiah menurut sumber dana:
     *   pocket   → kurs rata-rata tertimbang saldo pocket (dihitung PocketRepo)
     *   cc       → perkiraan dari kurs (khusus/harian), diganti nilai tagihan saat dicocokkan
     *   tunai    → kurs khusus / kurs harian
     *   transfer → rupiah (nilai mutasi bank dipakai saat dicocokkan)
     */
    public static function create(array $d): int
    {
        $currency = strtoupper(trim((string)($d['currency'] ?? 'IDR')));
        $amount   = Util::money(Util::parseNum($d['amount_original'] ?? 0));
        if ($amount <= 0) throw new InvalidArgumentException('Nominal pengeluaran harus lebih dari nol.');
        $date = (string)($d['tx_date'] ?? Util::today());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = Util::today();
        $sumber = (string)($d['sumber'] ?? '');
        if ($sumber === '' && !empty($d['bank_tx_id'])) $sumber = 'transfer';
        if ($sumber === '') $sumber = $currency === 'IDR' ? 'transfer' : 'tunai';
        if (!isset(self::SUMBER[$sumber])) throw new InvalidArgumentException('Pilih bayar pakai apa.');
        if ($sumber === 'pocket' && $currency === 'IDR') throw new InvalidArgumentException('Pocket Valas hanya untuk mata uang asing. Pilih mata uangnya.');
        if (trim((string)($d['description'] ?? '')) === '') throw new InvalidArgumentException('Nama pengeluaran wajib diisi.');

        if (!empty($d['bank_tx_id'])) {
            // satu mutasi debit hanya boleh jadi satu pengeluaran (mencegah dobel karena klik dua kali)
            $sudah = (int)Db::val('SELECT COUNT(*) FROM expenses WHERE bank_tx_id = ?', [(int)$d['bank_tx_id']], 0);
            if ($sudah) throw new RuntimeException('Mutasi ini sudah pernah dicatat sebagai pengeluaran.');
        }
        $bankActual = !empty($d['bank_actual']);
        $note = (string)($d['rate_note'] ?? '');

        if ($bankActual) {
            // nilai debit final dari bank sudah dalam rupiah: jangan dikonversi ulang
            $idr = Util::idr(Util::parseNum($d['amount_idr'] ?? $amount));
            $rate = $currency === 'IDR' ? 1.0 : (float)Util::parseNum($d['rate'] ?? 0);
            $base = $currency === 'IDR' ? 1 : (int)($d['rate_base'] ?? Fx::base($currency));
            $status = 'terisi'; $source = 'bank_final';
        } elseif ($sumber === 'pocket') {
            [$rate, $base, $idr, $status, $source] = [0.0, (int)Fx::base($currency), 0.0, 'terisi', 'pocket_avg'];
        } else {
            [$rate, $base, $idr, $status, $source, $note] = self::kurs($currency, $amount, $date, $d, $note);
        }

        return Db::transaction(function () use ($d, $date, $currency, $amount, $rate, $base, $idr, $status, $source, $note, $bankActual, $sumber) {
            $id = Db::insert('expenses', [
                'tx_date'         => $date,
                'category_id'     => (int)($d['category_id'] ?? 0),
                'description'     => trim((string)($d['description'] ?? '')),
                'vendor'          => (string)($d['vendor'] ?? ''),
                'currency'        => $currency,
                'amount_original' => $amount,
                'rate'            => $rate,
                'rate_base'       => max(1, $base),
                'amount_idr'      => $idr,
                'estimate_idr'    => $idr,
                'rate_status'     => $status,
                'rate_source'     => $source,
                'rate_note'       => $note,
                'bank_actual'     => $bankActual ? 1 : 0,
                'trip_id'         => (int)($d['trip_id'] ?? 0),
                'sumber'          => $sumber,
                'method'          => self::SUMBER[$sumber] . ($sumber === 'pocket' ? ' ' . $currency : ''),
                'receipt'         => (string)($d['receipt'] ?? ''),
                'bank_tx_id'      => !empty($d['bank_tx_id']) ? (int)$d['bank_tx_id'] : null,
                'match_status'    => !empty($d['bank_tx_id']) ? 'cocok' : '',
                'matched_at'      => !empty($d['bank_tx_id']) ? Util::now() : null,
                'matched_by'      => !empty($d['bank_tx_id']) ? Auth::username() : null,
                'note'            => (string)($d['note'] ?? ''),
                'created_by'      => Auth::username(),
                'created_at'      => Util::now(),
                'updated_at'      => Util::now(),
            ]);
            if (!empty($d['bank_tx_id'])) {
                Db::update('bank_transactions', ['status' => 'expense', 'expense_id' => $id] + ((int)($d['trip_id'] ?? 0) > 0 ? ['trip_id' => (int)$d['trip_id']] : []), 'id = :id', ['id' => (int)$d['bank_tx_id']]);
            }
            if ($sumber === 'pocket') PocketRepo::hitungUlang($currency);
            Audit::log('pengeluaran_dibuat', 'expense', $id, null, self::find($id));
            return $id;
        });
    }

    public static function update(int $id, array $d): void
    {
        $before = self::find($id);
        if (!$before) throw new RuntimeException('Pengeluaran tidak ditemukan.');
        $row = [];
        foreach (['description','vendor','receipt','note','rate_note'] as $f) if (array_key_exists($f, $d)) $row[$f] = (string)$d[$f];
        foreach (['category_id','trip_id'] as $f) if (array_key_exists($f, $d)) $row[$f] = (int)$d[$f];
        if (array_key_exists('tx_date', $d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['tx_date'])) $row['tx_date'] = $d['tx_date'];

        $sumber = (string)($d['sumber'] ?? $before['sumber']);
        if (!isset(self::SUMBER[$sumber])) $sumber = (string)$before['sumber'];
        $currency = strtoupper((string)($d['currency'] ?? $before['currency']));
        if ($sumber === 'pocket' && $currency === 'IDR') throw new InvalidArgumentException('Pocket Valas hanya untuk mata uang asing.');
        $amount   = array_key_exists('amount_original', $d) ? Util::money(Util::parseNum($d['amount_original'])) : (float)$before['amount_original'];
        if ($amount <= 0) throw new InvalidArgumentException('Nominal pengeluaran harus lebih dari nol.');
        $row['currency'] = $currency;
        $row['amount_original'] = $amount;
        if (isset(self::SUMBER[$sumber])) {
            $row['sumber'] = $sumber;
            $row['method'] = self::SUMBER[$sumber] . ($sumber === 'pocket' ? ' ' . $currency : '');
        }

        if ((int)$before['bank_actual'] === 1 && $sumber === $before['sumber']) {
            // sudah dicocokkan dengan nilai bank / tagihan: rupiahnya tetap nilai final
            if (array_key_exists('amount_idr', $d)) $row['amount_idr'] = Util::idr(Util::parseNum($d['amount_idr']));
        } elseif ($sumber === 'pocket') {
            $row += ['rate_source' => 'pocket_avg', 'bank_actual' => 0];
        } else {
            [$row['rate'], $row['rate_base'], $row['amount_idr'], $row['rate_status'], $row['rate_source'], $rn]
                = self::kurs($currency, $amount, $row['tx_date'] ?? $before['tx_date'], $d, (string)($d['rate_note'] ?? $before['rate_note']));
            $row['rate_note'] = $rn; $row['estimate_idr'] = $row['amount_idr']; $row['bank_actual'] = 0;
            if ($before['sumber'] === 'cc' && $before['match_status'] === 'cocok') $row += ['match_status' => '', 'posting_date' => null];
        }
        $row['updated_at'] = Util::now();
        Db::transaction(function () use ($id, $row, $before, $sumber, $currency) {
            Db::update('expenses', $row, 'id = :id', ['id' => $id]);
            if ($before['sumber'] === 'pocket' && ($sumber !== 'pocket' || $before['currency'] !== $currency)) PocketRepo::hitungUlang((string)$before['currency']);
            if ($sumber === 'pocket') PocketRepo::hitungUlang($currency);
        });
        Audit::log('pengeluaran_diubah', 'expense', $id, $before, self::find($id));
    }

    public static function delete(int $id, string $reason = ''): void
    {
        $e = self::find($id);
        if (!$e) return;
        Db::transaction(function () use ($e, $id, $reason) {
            if (!empty($e['bank_tx_id'])) {
                Db::update('bank_transactions', ['status' => 'unmatched', 'expense_id' => null], 'id = :id', ['id' => (int)$e['bank_tx_id']]);
            }
            Db::delete('expenses', 'id = :id', ['id' => $id]);
            if ($e['sumber'] === 'pocket') PocketRepo::hitungUlang((string)$e['currency']);
            Audit::log('pengeluaran_dihapus', 'expense', $id, $e, null, $reason);
        });
    }

    /* ------------------------- Pencocokan ------------------------- */

    /**
     * Cocokkan belanja kartu kredit dengan tagihan (dicek manual dari email CC).
     * Nilai rupiah diganti nilai tagihan. Posting biasanya H+0 s/d H+5 dari tanggal belanja;
     * tanggal pengeluaran tetap tanggal belanja.
     * @return string peringatan (kosong bila wajar)
     */
    public static function cocokCc(int $id, $tagihanIdr, string $tglPosting = ''): string
    {
        $e = self::find($id);
        if (!$e || $e['sumber'] !== 'cc') throw new RuntimeException('Pengeluaran kartu kredit tidak ditemukan.');
        $idr = Util::idr(Util::parseHarga($tagihanIdr));
        if ($idr <= 0) throw new InvalidArgumentException('Isi nilai rupiah sesuai tagihan kartu kredit.');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglPosting)) $tglPosting = '';
        $base = max(1, (int)$e['rate_base']);
        Db::update('expenses', [
            'estimate_idr' => (float)$e['estimate_idr'] > 0 ? $e['estimate_idr'] : $e['amount_idr'],
            'amount_idr' => $idr, 'bank_actual' => 1, 'rate_status' => 'terisi', 'rate_source' => 'tagihan_cc',
            'rate' => $e['currency'] === 'IDR' ? 1 : round($idr / max(0.000001, (float)$e['amount_original']) * $base, 6),
            'match_status' => 'cocok', 'matched_at' => Util::now(), 'matched_by' => Auth::username(),
            'posting_date' => $tglPosting ?: null, 'updated_at' => Util::now(),
        ], 'id = :id', ['id' => $id]);
        Audit::log('cc_dicocokkan', 'expense', $id, $e, ['tagihan' => $idr, 'posting' => $tglPosting]);
        if ($tglPosting !== '') {
            $selisih = (int)round((strtotime($tglPosting) - strtotime((string)$e['tx_date'])) / 86400);
            if ($selisih < 0 || $selisih > 5) return 'Tanggal posting ' . Util::fmtDate($tglPosting) . ' berjarak ' . $selisih . ' hari dari tanggal belanja — biasanya 0–5 hari. Pastikan transaksinya benar.';
        }
        return '';
    }

    public static function batalCocok(int $id): void
    {
        $e = self::find($id);
        if (!$e) return;
        $row = ['match_status' => '', 'matched_at' => null, 'matched_by' => null, 'updated_at' => Util::now()];
        if ($e['sumber'] === 'cc') {
            $row += ['amount_idr' => (float)$e['estimate_idr'], 'bank_actual' => 0, 'posting_date' => null,
                     'rate_source' => $e['currency'] === 'IDR' ? 'idr' : 'kurs_harian'];
        }
        if (!empty($e['bank_tx_id'])) {
            Db::update('bank_transactions', ['status' => 'unmatched', 'expense_id' => null], 'id = :id', ['id' => (int)$e['bank_tx_id']]);
            $row += ['bank_tx_id' => null, 'bank_actual' => 0];
            if ((float)$e['estimate_idr'] > 0) $row['amount_idr'] = (float)$e['estimate_idr'];
        }
        Db::update('expenses', $row, 'id = :id', ['id' => $id]);
        Audit::log('pencocokan_pengeluaran_dibatalkan', 'expense', $id, $e);
    }

    /** Pengeluaran yang mungkin sama dengan satu mutasi keluar (nominal sama, tanggal berdekatan). */
    public static function kandidatMutasi(array $tx, int $limit = 6): array
    {
        return Db::all("SELECT e.id, e.tx_date, e.description, e.amount_idr, e.sumber FROM expenses e
                        WHERE (e.bank_tx_id IS NULL OR e.bank_tx_id = 0) AND e.sumber IN ('transfer','lama','tunai')
                          AND ABS(e.amount_idr - ?) < 1 AND e.tx_date BETWEEN ? AND ?
                        ORDER BY ABS(e.amount_idr - ?), e.tx_date DESC LIMIT " . (int)$limit,
            [(float)$tx['amount'], Util::addDays((string)$tx['tx_date'], -10), Util::addDays((string)$tx['tx_date'], 3), (float)$tx['amount']]);
    }

    /** Cocokkan mutasi keluar ke pengeluaran yang SUDAH dicatat (tidak membuat pengeluaran baru). */
    public static function cocokMutasi(int $expenseId, int $bankTxId): void
    {
        $e = self::find($expenseId);
        $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$bankTxId]);
        if (!$e || !$tx) throw new RuntimeException('Data tidak ditemukan.');
        if ($tx['direction'] !== 'DB') throw new RuntimeException('Hanya mutasi keluar yang bisa dicocokkan ke pengeluaran.');
        if (!empty($e['bank_tx_id'])) throw new RuntimeException('Pengeluaran ini sudah tercocok dengan mutasi lain.');
        if (in_array($tx['status'], ['expense', 'bukan_expense'], true)) throw new RuntimeException('Mutasi ini sudah ditandai sebelumnya.');
        Db::transaction(function () use ($e, $tx, $expenseId, $bankTxId) {
            Db::update('expenses', ['bank_tx_id' => $bankTxId, 'match_status' => 'cocok', 'matched_at' => Util::now(),
                'matched_by' => Auth::username(), 'estimate_idr' => $e['amount_idr'], 'amount_idr' => (float)$tx['amount'],
                'bank_actual' => 1, 'rate_status' => 'terisi', 'updated_at' => Util::now()], 'id = :id', ['id' => $expenseId]);
            Db::update('bank_transactions', ['status' => 'expense', 'expense_id' => $expenseId, 'db_kind' => ''] + ((int)($e['trip_id'] ?? 0) > 0 ? ['trip_id' => (int)$e['trip_id']] : []), 'id = :id', ['id' => $bankTxId]);
            Audit::log('mutasi_dicocokkan_pengeluaran', 'expense', $expenseId, null, ['bank_tx_id' => $bankTxId]);
        });
    }

    /**
     * Tandai mutasi keluar sebagai BUKAN pengeluaran (isi pocket, bayar CC, transfer sendiri…).
     * Isi pocket sekaligus mencatat saldo pocket valas (atau menyambung ke isi pocket yang sudah dicatat).
     */
    public static function tandaiBukan(int $bankTxId, string $jenis, array $d = []): void
    {
        $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [$bankTxId]);
        if (!$tx || $tx['direction'] !== 'DB') throw new RuntimeException('Mutasi keluar tidak ditemukan.');
        if (!isset(self::BUKAN[$jenis])) throw new InvalidArgumentException('Pilih jenis mutasi.');
        if (in_array($tx['status'], ['expense', 'bukan_expense'], true)) throw new RuntimeException('Mutasi ini sudah ditandai sebelumnya.');
        Db::transaction(function () use ($tx, $bankTxId, $jenis, $d) {
            $topupId = null;
            if ($jenis === 'isi_pocket') {
                $sambung = (int)($d['topup_id'] ?? 0);
                if ($sambung) {
                    $t = Db::first('SELECT * FROM pocket_topups WHERE id = ? AND cancelled_at IS NULL', [$sambung]);
                    if (!$t) throw new RuntimeException('Catatan isi pocket tidak ditemukan.');
                    if (!empty($t['bank_tx_id'])) throw new RuntimeException('Isi pocket itu sudah tersambung ke mutasi lain.');
                    Db::update('pocket_topups', ['bank_tx_id' => $bankTxId], 'id = :id', ['id' => $sambung]);
                    if (abs((float)$t['amount_idr'] - (float)$tx['amount']) > 0.5) {
                        // nilai rupiah dari bank yang dipakai (final)
                        Db::update('pocket_topups', ['amount_idr' => (float)$tx['amount']], 'id = :id', ['id' => $sambung]);
                        PocketRepo::hitungUlang((string)$t['currency']);
                    }
                    $topupId = $sambung;
                } else {
                    $topupId = PocketRepo::isi(['currency' => $d['currency'] ?? '', 'amount_foreign' => $d['amount_foreign'] ?? 0,
                        'amount_idr' => (float)$tx['amount'], 'tx_date' => $tx['tx_date'], 'bank_tx_id' => $bankTxId,
                        'note' => 'Dari mutasi BCA']);
                }
            }
            Db::update('bank_transactions', ['status' => 'bukan_expense', 'db_kind' => $jenis, 'pocket_topup_id' => $topupId,
                'note' => trim((string)($d['note'] ?? '')) ?: (string)$tx['note']], 'id = :id', ['id' => $bankTxId]);
            Audit::log('mutasi_bukan_pengeluaran', 'bank', $bankTxId, null, ['jenis' => $jenis, 'topup' => $topupId]);
        });
    }

    /** Tebakan jenis mutasi keluar dari keterangan bank (hanya saran; admin tetap memilih). */
    public static function tebakMutasi(array $tx): string
    {
        $k = mb_strtoupper((string)$tx['description']);
        if (preg_match('/VALAS|POCKET|FOREX|\bFX\b|KURS/', $k)) return 'isi_pocket';
        if (preg_match('/KARTU KREDIT|KR\.? OTOMATIS|\bCC\b|CREDIT CARD|TAGIHAN KK|BAYAR KK/', $k)) return 'bayar_cc';
        if (preg_match('/TARIK(AN)? TUNAI|\bATM\b/', $k)) return 'transfer_sendiri';
        return '';
    }

    /** Total per grup kategori (modal barang / biaya operasional). */
    public static function perGrup(?string $from = null, ?string $to = null, array $filter = []): array
    {
        $w = ['1=1']; $a = [];
        if ($from) { $w[] = 'e.tx_date >= ?'; $a[] = $from; }
        if ($to)   { $w[] = 'e.tx_date <= ?'; $a[] = $to; }
        if (isset($filter['trip_buku'])) { $w[] = 'e.trip_id = ?'; $a[] = (int)$filter['trip_buku']; }   // v1.7.9: buku trip (0 = tanpa trip)
        elseif (!empty($filter['trip_id'])) { $w[] = 'e.trip_id = ?'; $a[] = (int)$filter['trip_id']; }
        if (!empty($filter['category_id'])) { $w[] = 'e.category_id = ?'; $a[] = (int)$filter['category_id']; }
        $rows = Db::all("SELECT COALESCE(NULLIF(k.grup, ''), 'operasional') AS g, COALESCE(SUM(e.amount_idr),0) AS total
                         FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id
                         WHERE " . implode(' AND ', $w) . " GROUP BY COALESCE(NULLIF(k.grup, ''), 'operasional')", $a);
        $out = ['modal' => 0.0, 'operasional' => 0.0];
        foreach ($rows as $r) $out[$r['g'] === 'modal' ? 'modal' : 'operasional'] += (float)$r['total'];
        return $out;
    }

    /** Rekap per mata uang untuk dashboard & laporan. */
    public static function byCurrency(?string $from = null, ?string $to = null, array $filter = []): array
    {
        $w = ['1=1']; $a = [];
        if ($from) { $w[] = 'tx_date >= ?'; $a[] = $from; }
        if ($to)   { $w[] = 'tx_date <= ?'; $a[] = $to; }
        if (isset($filter['trip_buku'])) { $w[] = 'trip_id = ?'; $a[] = (int)$filter['trip_buku']; }
        elseif (!empty($filter['trip_id'])) { $w[] = 'trip_id = ?'; $a[] = (int)$filter['trip_id']; }
        if (!empty($filter['category_id'])) { $w[] = 'category_id = ?'; $a[] = (int)$filter['category_id']; }
        $sql = 'SELECT currency, COUNT(*) AS jumlah, SUM(amount_original) AS total_asli,
                       SUM(amount_idr) AS total_idr,
                       SUM(CASE WHEN rate_status = \'belum\' THEN 1 ELSE 0 END) AS tanpa_kurs
                FROM expenses WHERE ' . implode(' AND ', $w) . ' GROUP BY currency ORDER BY total_idr DESC';
        return Db::all($sql, $a);
    }

    public static function total(?string $from = null, ?string $to = null, array $filter = []): float
    {
        $w = ['1=1']; $a = [];
        if ($from) { $w[] = 'tx_date >= ?'; $a[] = $from; }
        if ($to)   { $w[] = 'tx_date <= ?'; $a[] = $to; }
        if (isset($filter['trip_buku'])) { $w[] = 'trip_id = ?'; $a[] = (int)$filter['trip_buku']; }
        elseif (!empty($filter['trip_id'])) { $w[] = 'trip_id = ?'; $a[] = (int)$filter['trip_id']; }
        if (!empty($filter['category_id'])) { $w[] = 'category_id = ?'; $a[] = (int)$filter['category_id']; }
        return (float)Db::val('SELECT COALESCE(SUM(amount_idr),0) FROM expenses WHERE ' . implode(' AND ', $w), $a, 0);
    }
}
