<?php
/** Periods - siklus invoice (default 2 harian) berbasis rentang tanggal, bukan 48 jam terakhir. */
class Periods
{
    public static function cycleDays(): int
    {
        $n = Settings::int('invoice_cycle_days', 2);
        return max(1, min(31, $n));
    }

    public static function anchor(): string
    {
        $a = Settings::get('invoice_anchor_date', '2026-01-01');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $a) ? $a : '2026-01-01';
    }

    /** Hitung rentang periode yang memuat tanggal tertentu. */
    public static function rangeFor(string $date): array
    {
        $cycle  = self::cycleDays();
        $anchor = self::anchor();
        $diff   = Util::diffDays($anchor, $date);
        $n      = (int)floor($diff / $cycle);
        $start  = Util::addDays($anchor, $n * $cycle);
        $end    = Util::addDays($start, $cycle - 1);
        return [$start, $end];
    }

    public static function code(string $start, string $end): string { return $start . '_' . $end; }

    /** Ambil (atau buat) baris periode untuk tanggal tertentu. */
    public static function ensureFor(?string $date = null): array
    {
        $date = $date ?: Util::today();
        [$s, $e] = self::rangeFor($date);
        $code = self::code($s, $e);
        $p = Db::first('SELECT * FROM periods WHERE code = ?', [$code]);
        if ($p) return $p;
        $cut = Settings::get('invoice_cutoff_time', '23:59');
        if (!preg_match('/^\d{2}:\d{2}$/', $cut)) $cut = '23:59';
        try {
            Db::insert('periods', [
                'code' => $code, 'start_date' => $s, 'end_date' => $e,
                'cutoff_at' => $e . ' ' . $cut . ':00', 'status' => 'aktif', 'created_at' => Util::now(),
            ]);
        } catch (Throwable $ex) { /* balapan: sudah dibuat proses lain */ }
        return Db::first('SELECT * FROM periods WHERE code = ?', [$code]) ?? [];
    }

    public static function current(): array { return self::ensureFor(Util::today()); }

    public static function find(int $id): ?array { return Db::first('SELECT * FROM periods WHERE id = ?', [$id]); }

    public static function label(?array $p): string
    {
        if (!$p) return '-';
        $s = new DateTime($p['start_date']); $e = new DateTime($p['end_date']);
        if ($s->format('Y-m') === $e->format('Y-m')) {
            return $s->format('j') . '–' . Util::fmtDate($p['end_date']);
        }
        return Util::fmtDate($p['start_date']) . ' – ' . Util::fmtDate($p['end_date']);
    }

    public static function listRecent(int $limit = 40): array
    {
        self::current();
        return Db::all('SELECT * FROM periods ORDER BY start_date DESC LIMIT ' . (int)$limit);
    }

    /** Periode berikutnya setelah periode tertentu (untuk pengalihan kelebihan bayar). */
    public static function next(array $period): array
    {
        return self::ensureFor(Util::addDays($period['end_date'], 1));
    }
}
