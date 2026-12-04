<?php
/**
 * PocketRepo — Pocket Valas BCA diperlakukan seperti dompet per mata uang.
 *
 *  - "Isi Pocket": bayar Rp X, terima valas Y  → saldo valas bertambah Y, nilai rupiahnya bertambah X.
 *  - Belanja pakai pocket: valas berkurang; nilai rupiahnya memakai KURS RATA-RATA TERTIMBANG
 *    dari saldo yang ada saat itu (isi 50.000 JPY kurs 105 lalu isi 20.000 JPY kurs 108 →
 *    belanja 70.000 JPY dihitung dengan rata-rata keduanya, bukan kurs harian).
 *  - Semua dihitung ulang berurutan tanggal setiap ada perubahan, jadi isi pocket yang dicatat
 *    terlambat (tanggal mundur) tetap membuat angka pengeluaran sebelumnya benar.
 *  - Saldo minus = belanja lebih besar dari isi yang tercatat → diberi peringatan
 *    (biasanya ada "Isi Pocket" yang lupa dicatat).
 */
class PocketRepo
{
    /** Mata uang yang pernah dipakai pocket + mata uang aktif selain IDR. */
    public static function mataUang(): array
    {
        $aktif = array_values(array_filter(array_column(Fx::currencies(), 'code'), fn($c) => $c !== 'IDR'));
        $pakai = array_column(Db::all("SELECT DISTINCT currency FROM pocket_topups WHERE cancelled_at IS NULL
                                       UNION SELECT DISTINCT currency FROM expenses WHERE sumber = 'pocket'"), 'currency');
        return array_values(array_unique(array_merge($pakai, $aktif)));
    }

    public static function isi(array $d): int
    {
        $ccy = strtoupper(trim((string)($d['currency'] ?? '')));
        if ($ccy === '' || $ccy === 'IDR') throw new InvalidArgumentException('Pilih mata uang pocket (bukan IDR).');
        $valas = Util::money(Util::parseNum($d['amount_foreign'] ?? 0));
        $rp = Util::idr(Util::parseHarga($d['amount_idr'] ?? 0));
        if ($valas <= 0) throw new InvalidArgumentException('Isi jumlah valas yang diterima.');
        if ($rp <= 0) throw new InvalidArgumentException('Isi jumlah rupiah yang dibayar.');
        $tgl = (string)($d['tx_date'] ?? Util::today());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = Util::today();
        return Db::transaction(function () use ($ccy, $valas, $rp, $tgl, $d) {
            $id = Db::insert('pocket_topups', [
                'currency' => $ccy, 'tx_date' => $tgl, 'amount_foreign' => $valas, 'amount_idr' => $rp,
                'bank_tx_id' => !empty($d['bank_tx_id']) ? (int)$d['bank_tx_id'] : null,
                'note' => trim((string)($d['note'] ?? '')), 'created_by' => Auth::username(), 'created_at' => Util::now(),
            ]);
            Audit::log('pocket_isi', 'pocket', $id, null, ['currency' => $ccy, 'valas' => $valas, 'rp' => $rp, 'tanggal' => $tgl]);
            self::hitungUlang($ccy);
            return $id;
        });
    }

    public static function batalIsi(int $id): void
    {
        $t = Db::first('SELECT * FROM pocket_topups WHERE id = ?', [$id]);
        if (!$t || $t['cancelled_at']) return;
        Db::transaction(function () use ($t, $id) {
            Db::update('pocket_topups', ['cancelled_at' => Util::now()], 'id = :id', ['id' => $id]);
            if (!empty($t['bank_tx_id'])) {
                Db::update('bank_transactions', ['status' => 'unmatched', 'db_kind' => '', 'pocket_topup_id' => null], 'id = :id', ['id' => (int)$t['bank_tx_id']]);
            }
            Audit::log('pocket_isi_batal', 'pocket', $id, $t);
            self::hitungUlang((string)$t['currency']);
        });
    }

    /**
     * Hitung ulang nilai rupiah semua belanja pocket satu mata uang (rata-rata tertimbang bergerak).
     * @return array{saldo:float,nilai:float,kurs:float,minus:int}
     */
    public static function hitungUlang(string $ccy): array
    {
        $ccy = strtoupper($ccy);
        $base = max(1, Fx::base($ccy));
        $ev = [];
        foreach (Db::all('SELECT id, tx_date, amount_foreign, amount_idr FROM pocket_topups WHERE currency = ? AND cancelled_at IS NULL', [$ccy]) as $t) {
            $ev[] = ['t' => $t['tx_date'], 'u' => 0, 'id' => (int)$t['id'], 'jenis' => 'isi', 'valas' => (float)$t['amount_foreign'], 'rp' => (float)$t['amount_idr']];
        }
        foreach (Db::all("SELECT id, tx_date, amount_original, amount_idr, rate, rate_status, rate_note FROM expenses WHERE sumber = 'pocket' AND currency = ?", [$ccy]) as $e) {
            $ev[] = ['t' => $e['tx_date'], 'u' => 1, 'id' => (int)$e['id'], 'jenis' => 'pakai', 'valas' => (float)$e['amount_original'], 'row' => $e];
        }
        // urut tanggal; di hari yang sama isi pocket dianggap lebih dulu
        usort($ev, fn($a, $b) => [$a['t'], $a['u'], $a['id']] <=> [$b['t'], $b['u'], $b['id']]);

        $saldo = 0.0; $nilai = 0.0; $kursAkhir = 0.0; $minus = 0;
        foreach ($ev as $x) {
            if ($x['jenis'] === 'isi') {
                $saldo += $x['valas']; $nilai += $x['rp'];
                if ($saldo > 0.000001) $kursAkhir = $nilai / $saldo;
                continue;
            }
            // kurs per 1 unit valas: rata-rata saldo saat ini; kalau belum ada isi sama sekali pakai kurs harian
            $kurs = $saldo > 0.000001 ? $nilai / $saldo : $kursAkhir;
            $status = 'terisi'; $catatan = 'Kurs rata-rata pocket';
            if ($kurs <= 0) {
                $r = Fx::rateFor((string)$x['t'], $ccy);
                if ($r) { $kurs = (float)$r['rate'] / max(1, (int)$r['base']); $catatan = 'Belum ada isi pocket — sementara pakai kurs harian'; }
                else { $status = 'belum'; $catatan = 'Belum ada isi pocket & kurs harian'; }
            }
            $idr = $status === 'terisi' ? Util::idr($x['valas'] * $kurs) : 0;
            $saldo -= $x['valas'];
            $nilai -= $idr;
            if ($saldo < -0.000001) { $minus++; $catatan .= ' · saldo pocket minus (ada isi pocket yang belum dicatat?)'; }
            if (abs($saldo) < 0.000001) { $saldo = 0.0; $nilai = 0.0; }
            $e = $x['row'];
            $rateSimpan = round($kurs * $base, 6);
            if (abs((float)$e['amount_idr'] - $idr) > 0.4 || abs((float)$e['rate'] - $rateSimpan) > 0.0001
                || $e['rate_status'] !== $status || (string)$e['rate_note'] !== $catatan) {
                Db::update('expenses', ['amount_idr' => $idr, 'rate' => $rateSimpan, 'rate_base' => $base, 'rate_status' => $status,
                    'rate_source' => 'pocket_avg', 'rate_note' => $catatan, 'updated_at' => Util::now()], 'id = :id', ['id' => $x['id']]);
            }
        }
        return ['saldo' => $saldo, 'nilai' => $nilai, 'kurs' => $saldo > 0.000001 ? $nilai / $saldo : $kursAkhir, 'minus' => $minus];
    }

    /** Ringkasan saldo semua pocket (tanpa menulis ke database). */
    public static function ringkas(): array
    {
        $out = [];
        foreach (self::mataUang() as $ccy) {
            $isi = Db::first('SELECT COUNT(*) AS n, COALESCE(SUM(amount_foreign),0) AS valas, COALESCE(SUM(amount_idr),0) AS rp
                              FROM pocket_topups WHERE currency = ? AND cancelled_at IS NULL', [$ccy]);
            $pakai = Db::first("SELECT COUNT(*) AS n, COALESCE(SUM(amount_original),0) AS valas, COALESCE(SUM(amount_idr),0) AS rp
                                FROM expenses WHERE sumber = 'pocket' AND currency = ?", [$ccy]);
            if (!(int)$isi['n'] && !(int)$pakai['n']) continue;
            $saldo = (float)$isi['valas'] - (float)$pakai['valas'];
            $nilai = (float)$isi['rp'] - (float)$pakai['rp'];
            $out[$ccy] = ['currency' => $ccy, 'base' => Fx::base($ccy), 'isi_n' => (int)$isi['n'], 'pakai_n' => (int)$pakai['n'],
                'isi_valas' => (float)$isi['valas'], 'pakai_valas' => (float)$pakai['valas'],
                'saldo' => abs($saldo) < 0.000001 ? 0.0 : $saldo, 'nilai' => $nilai,
                'kurs' => $saldo > 0.000001 ? $nilai / $saldo : 0.0];
        }
        return $out;
    }

    /** Saldo valas & kurs rata-rata pada suatu tanggal (untuk preview form). */
    public static function saldoPada(string $ccy, ?string $tanggal = null): array
    {
        $tanggal = $tanggal ?: Util::today();
        $isi = Db::first('SELECT COALESCE(SUM(amount_foreign),0) AS v, COALESCE(SUM(amount_idr),0) AS r FROM pocket_topups
                          WHERE currency = ? AND cancelled_at IS NULL AND tx_date <= ?', [strtoupper($ccy), $tanggal]);
        $pakai = Db::first("SELECT COALESCE(SUM(amount_original),0) AS v, COALESCE(SUM(amount_idr),0) AS r FROM expenses
                            WHERE sumber = 'pocket' AND currency = ? AND tx_date <= ?", [strtoupper($ccy), $tanggal]);
        $saldo = (float)$isi['v'] - (float)$pakai['v'];
        $nilai = (float)$isi['r'] - (float)$pakai['r'];
        return ['saldo' => $saldo, 'kurs' => $saldo > 0.000001 ? $nilai / $saldo : 0.0];
    }

    /** Riwayat satu pocket (isi & pakai) dengan saldo berjalan — untuk halaman pocket & cocok akhir bulan. */
    public static function riwayat(string $ccy, ?string $bulan = null): array
    {
        $ccy = strtoupper($ccy);
        $rows = [];
        foreach (Db::all('SELECT * FROM pocket_topups WHERE currency = ? AND cancelled_at IS NULL', [$ccy]) as $t) {
            $rows[] = ['tgl' => $t['tx_date'], 'u' => 0, 'id' => (int)$t['id'], 'jenis' => 'isi', 'ket' => $t['note'] ?: 'Isi pocket',
                       'masuk' => (float)$t['amount_foreign'], 'keluar' => 0.0, 'rp' => (float)$t['amount_idr'],
                       'bank_tx_id' => $t['bank_tx_id'], 'cocok' => null];
        }
        foreach (Db::all("SELECT e.*, k.name AS kategori FROM expenses e LEFT JOIN expense_categories k ON k.id = e.category_id
                          WHERE e.sumber = 'pocket' AND e.currency = ?", [$ccy]) as $e) {
            $rows[] = ['tgl' => $e['tx_date'], 'u' => 1, 'id' => (int)$e['id'], 'jenis' => 'pakai', 'ket' => $e['description'],
                       'kategori' => $e['kategori'], 'masuk' => 0.0, 'keluar' => (float)$e['amount_original'], 'rp' => (float)$e['amount_idr'],
                       'cocok' => $e['match_status'] === 'cocok', 'recon_month' => $e['recon_month']];
        }
        usort($rows, fn($a, $b) => [$a['tgl'], $a['u'], $a['id']] <=> [$b['tgl'], $b['u'], $b['id']]);
        $saldo = 0.0;
        foreach ($rows as &$r) { $saldo += $r['masuk'] - $r['keluar']; $r['saldo'] = abs($saldo) < 0.000001 ? 0.0 : $saldo; }
        unset($r);
        if ($bulan) $rows = array_values(array_filter($rows, fn($r) => substr((string)$r['tgl'], 0, 7) === $bulan));
        return $rows;
    }

    /** Saldo valas akhir bulan menurut sistem. */
    public static function saldoAkhirBulan(string $ccy, string $bulan): float
    {
        $akhir = date('Y-m-t', strtotime($bulan . '-01'));
        return self::saldoPada($ccy, $akhir)['saldo'];
    }

    /** Simpan hasil cocok akhir bulan dengan file pocket BCA. */
    public static function simpanRekon(string $ccy, string $bulan, $saldoBank, string $catatan = '', array $cocokIds = []): array
    {
        $ccy = strtoupper($ccy);
        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) throw new InvalidArgumentException('Bulan tidak valid.');
        $sistem = self::saldoAkhirBulan($ccy, $bulan);
        $bank = Util::money(Util::parseNum($saldoBank));
        Db::transaction(function () use ($ccy, $bulan, $bank, $sistem, $catatan, $cocokIds) {
            $ada = Db::first('SELECT id FROM pocket_recons WHERE currency = ? AND month = ?', [$ccy, $bulan]);
            $row = ['saldo_bank' => $bank, 'saldo_sistem' => $sistem, 'note' => $catatan, 'updated_at' => Util::now()];
            if ($ada) Db::update('pocket_recons', $row, 'id = :id', ['id' => (int)$ada['id']]);
            else Db::insert('pocket_recons', $row + ['currency' => $ccy, 'month' => $bulan, 'created_by' => Auth::username(), 'created_at' => Util::now()]);
            // centang transaksi yang ada di file pocket BCA
            $awal = $bulan . '-01'; $akhir = date('Y-m-t', strtotime($awal));
            $semua = Db::all("SELECT id FROM expenses WHERE sumber = 'pocket' AND currency = ? AND tx_date BETWEEN ? AND ?", [$ccy, $awal, $akhir]);
            $pilih = array_map('intval', $cocokIds);
            foreach ($semua as $e) {
                $on = in_array((int)$e['id'], $pilih, true);
                Db::update('expenses', ['match_status' => $on ? 'cocok' : '', 'recon_month' => $on ? $bulan : '',
                    'matched_at' => $on ? Util::now() : null, 'matched_by' => $on ? Auth::username() : null], 'id = :id', ['id' => (int)$e['id']]);
            }
            Audit::log('pocket_rekon', 'pocket', $ccy . ' ' . $bulan, null, ['saldo_bank' => $bank, 'saldo_sistem' => $sistem, 'cocok' => count($pilih)]);
        });
        return ['sistem' => $sistem, 'bank' => $bank, 'selisih' => $bank - $sistem];
    }
}
