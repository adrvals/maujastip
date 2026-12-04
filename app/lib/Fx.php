<?php
/** Fx - kurs harian manual sebagai kurs utama. Nilai IDR = Nominal Asing x Kurs / Basis Kurs. */
class Fx
{
    public const BASES = [1, 100, 1000];

    public static function defaultCurrencies(): array
    {
        return [
            ['IDR', 'Rupiah Indonesia', 'Rp', 1, 1, 0],
            ['SGD', 'Dolar Singapura', 'S$', 1, 1, 1],
            ['MYR', 'Ringgit Malaysia', 'RM', 1, 1, 2],
            ['THB', 'Baht Thailand', '฿', 1, 1, 3],
            ['VND', 'Dong Vietnam', '₫', 1000, 1, 4],
            ['PHP', 'Peso Filipina', '₱', 1, 1, 5],
            ['JPY', 'Yen Jepang', '¥', 100, 1, 6],
            ['USD', 'Dolar Amerika', '$', 1, 1, 7],
            ['EUR', 'Euro', '€', 1, 1, 8],
            ['TWD', 'Dolar Taiwan (NTD)', 'NT$', 1, 1, 9],
            ['CNY', 'Yuan Tiongkok', '¥', 1, 1, 10],
            ['KRW', 'Won Korea', '₩', 1000, 1, 11],
            ['HKD', 'Dolar Hong Kong', 'HK$', 1, 1, 12],
            ['AUD', 'Dolar Australia', 'A$', 1, 1, 13],
        ];
    }

    public static function currencies(bool $activeOnly = true): array
    {
        $sql = 'SELECT * FROM currencies' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort ASC, code ASC';
        return Db::all($sql);
    }

    public static function currency(string $code): ?array
    {
        return Db::first('SELECT * FROM currencies WHERE code = ?', [strtoupper($code)]);
    }

    public static function base(string $code): int
    {
        $c = self::currency($code);
        return max(1, (int)($c['default_base'] ?? 1));
    }

    public static function rateFor(string $date, string $currency): ?array
    {
        $currency = strtoupper($currency);
        if ($currency === 'IDR') return ['rate' => 1, 'base' => 1, 'rate_date' => $date, 'currency' => 'IDR', 'note' => 'Mata uang dasar'];
        return Db::first('SELECT * FROM fx_rates WHERE rate_date = ? AND currency = ?', [$date, $currency]);
    }

    /** Kurs terdekat sebelum tanggal (dipakai sebagai saran, bukan otomatis dipakai). */
    public static function nearestRate(string $date, string $currency): ?array
    {
        return Db::first('SELECT * FROM fx_rates WHERE currency = ? AND rate_date <= ? ORDER BY rate_date DESC LIMIT 1', [strtoupper($currency), $date]);
    }

    public static function setRate(string $date, string $currency, float $rate, int $base, string $note = ''): array
    {
        $currency = strtoupper($currency);
        if ($currency === 'IDR') throw new InvalidArgumentException('IDR adalah mata uang dasar, tidak memerlukan kurs.');
        if ($rate <= 0) throw new InvalidArgumentException('Kurs harus lebih dari nol.');
        if (!in_array($base, self::BASES, true)) $base = 1;

        $warn = self::sanityWarning($currency, $rate, $base, $date);
        $ada = Db::first('SELECT * FROM fx_rates WHERE rate_date = ? AND currency = ?', [$date, $currency]);
        if ($ada) {
            Db::update('fx_rates', ['rate' => $rate, 'base' => $base, 'note' => $note, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$ada['id']]);
            Audit::log('kurs_diubah', 'fx_rate', (int)$ada['id'], $ada, ['rate' => $rate, 'base' => $base], $note);
            $id = (int)$ada['id'];
        } else {
            $id = Db::insert('fx_rates', [
                'rate_date' => $date, 'currency' => $currency, 'rate' => $rate, 'base' => $base,
                'note' => $note, 'created_by' => Auth::username(), 'created_at' => Util::now(), 'updated_at' => Util::now(),
            ]);
            Audit::log('kurs_dibuat', 'fx_rate', $id, null, ['tanggal' => $date, 'currency' => $currency, 'rate' => $rate, 'base' => $base], $note);
        }
        // Transaksi lama TIDAK diubah otomatis: hanya isi yang masih "belum" berkurs.
        $terisi = self::fillMissing($date, $currency);
        return ['id' => $id, 'warning' => $warn, 'transaksi_terisi' => $terisi];
    }

    /** Peringatan bila kurs terlihat tidak wajar dibanding kurs terakhir. */
    public static function sanityWarning(string $currency, float $rate, int $base, string $date): string
    {
        $prev = Db::first('SELECT * FROM fx_rates WHERE currency = ? AND rate_date <> ? ORDER BY rate_date DESC LIMIT 1', [$currency, $date]);
        if (!$prev) {
            $per1 = $rate / max(1, $base);
            if ($per1 <= 0.0001 || $per1 > 1000000) return 'Kurs terlihat tidak wajar. Periksa basis kurs (1 / 100 / 1.000 unit).';
            return '';
        }
        $a = (float)$prev['rate'] / max(1, (int)$prev['base']);
        $b = $rate / max(1, $base);
        if ($a <= 0) return '';
        $dev = abs($b - $a) / $a * 100;
        $limit = (float)Settings::int('fx_warn_pct', 30);
        if ($dev >= $limit) {
            return 'Kurs berbeda ' . round($dev, 1) . '% dari kurs terakhir (' . Util::rp($a) . ' per 1 ' . $currency . '). Pastikan basis kurs dan angkanya benar.';
        }
        return '';
    }

    /** Konversi ke IDR: Nominal Asing x Kurs / Basis Kurs. */
    public static function toIdr(float $amount, float $rate, int $base): float
    {
        $base = max(1, $base);
        return Util::idr($amount * $rate / $base);
    }

    /** Isi otomatis pengeluaran berstatus "belum" ketika kurs tanggal tsb diisi. */
    public static function fillMissing(string $date, string $currency): int
    {
        // pengeluaran dari Pocket valas memakai kurs rata-rata pocket, bukan kurs harian
        $rows = Db::all("SELECT * FROM expenses WHERE rate_status = 'belum' AND currency = ? AND tx_date = ? AND COALESCE(sumber, '') <> 'pocket'", [strtoupper($currency), $date]);
        $r = self::rateFor($date, $currency);
        if (!$r) return 0;
        $n = 0;
        foreach ($rows as $e) {
            $idr = self::toIdr((float)$e['amount_original'], (float)$r['rate'], (int)$r['base']);
            Db::update('expenses', [
                'rate' => (float)$r['rate'], 'rate_base' => (int)$r['base'], 'amount_idr' => $idr,
                'rate_status' => 'terisi', 'rate_source' => 'kurs_harian', 'updated_at' => Util::now(),
            ], 'id = :id', ['id' => (int)$e['id']]);
            $n++;
        }
        if ($n) Audit::log('kurs_isi_otomatis', 'fx_rate', $date . ' ' . $currency, null, ['jumlah_transaksi' => $n]);
        return $n;
    }

    public static function ratesUsedBetween(?string $start, ?string $end): array
    {
        if (!$start || !$end) return [];
        $rows = Db::all('SELECT currency, rate, base, rate_date FROM fx_rates WHERE rate_date BETWEEN ? AND ? ORDER BY rate_date, currency', [$start, $end]);
        return $rows;
    }

    public static function missingCount(): int
    {
        return (int)Db::val("SELECT COUNT(*) FROM expenses WHERE rate_status = 'belum'", [], 0);
    }

    public static function format(string $currency, float $rate, int $base): string
    {
        return ($base > 1 ? number_format($base, 0, ',', '.') . ' ' : '1 ') . strtoupper($currency) . ' = ' . Util::rp($rate);
    }
}
