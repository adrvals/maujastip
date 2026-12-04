<?php
/**
 * InvoiceFilter (v1.9.2) — pencarian & penyaringan daftar Invoice yang HANYA memakai angka uang (total, dibayar, sisa), tidak pernah
 * bergantung pada status draft / final. Supaya tagihan yang jauh dari lunas tidak terlewat, pencarian bawaannya mencakup SEMUA trip.
 *
 * Definisi (semua mengabaikan invoice batal kecuali pilihan "Batal"):
 *   belum     = total > 0 dan sisa > Rp0,5 (masih ada yang harus dibayar)
 *   nol       = total > 0 dan belum dibayar sama sekali
 *   sebagian  = sudah ada pembayaran, tapi masih ada sisa
 *   lunas     = sisa antara −Rp0,5 dan +Rp0,5 dan total > 0
 *   lebih     = sisa negatif (kelebihan bayar)
 */
class InvoiceFilter
{
    public const BAYAR = [
        ''         => 'Semua',
        'belum'    => 'Belum lunas',
        'nol'      => 'Belum bayar sama sekali',
        'sebagian' => 'Baru dibayar sebagian',
        'lunas'    => 'Lunas',
        'lebih'    => 'Kelebihan bayar',
        'batal'    => 'Batal',
    ];

    public const URUT = [
        'baru'        => 'Terbaru',
        'sisa_desc'   => 'Sisa terbesar → lunas',
        'sisa_asc'    => 'Lunas → sisa terbesar',
        'persen_asc'  => 'Terbayar paling sedikit (%)',
        'lama'        => 'Paling lama belum lunas',
        'ditagih_lama'=> 'Paling lama tidak ditagih',
        'nama'        => 'Nama A–Z',
    ];

    public const DITAGIH = [
        ''      => 'Semua',
        'belum' => 'Belum pernah ditagih',
        'lama'  => 'Terakhir ditagih > 7 hari lalu / belum pernah',
        'baru'  => 'Ditagih ≤ 7 hari terakhir',
    ];

    /** Ambil & bersihkan parameter dari URL. */
    public static function param(): array
    {
        $bayar = (string)Util::get('bayar', '');
        if ($bayar === 'semua') $bayar = '';
        if (!isset(self::BAYAR[$bayar])) $bayar = '';
        $urut = (string)Util::get('urut', '');
        if (!isset(self::URUT[$urut])) $urut = ($bayar === 'belum' || $bayar === 'nol' || $bayar === 'sebagian') ? 'sisa_desc' : 'baru';
        $ditagih = (string)Util::get('ditagih', '');
        if (!isset(self::DITAGIH[$ditagih])) $ditagih = '';
        $maks = trim((string)Util::get('maks', ''));
        $maks = ($maks === '' || !is_numeric($maks)) ? '' : (string)max(1, min(100, (int)$maks));
        $rawTrip = Util::get('trip', null);
        if ($rawTrip === null) {
            // v28: saat membuka menu Invoice tanpa parameter trip, otomatis tampilkan murni 100% sesuai buku trip yang sedang dibuka
            $tk = TripKerja::id();
            $trip = $tk > 0 ? (string)$tk : 'buka';
        } else {
            $trip = (string)$rawTrip;
            if ($trip !== '' && $trip !== 'semua' && $trip !== 'buka' && !ctype_digit($trip)) $trip = '';
        }
        $status = (string)Util::get('status', '');
        if ($status === 'semua') $status = '';
        return [
            'q'        => trim((string)Util::get('q', '')),
            'bayar'    => $bayar,
            'urut'     => $urut,
            'maks'     => $maks,
            'sisa_min' => (int)Util::parseNum(Util::get('sisa_min', 0)),
            'umur_min' => max(0, (int)Util::get('umur_min', 0)),
            'ditagih'  => $ditagih,
            'trip'     => $trip,
            'period_id'=> (int)Util::get('period_id', 0),
            'status'   => $status,
            'terhapus' => (int)Util::get('terhapus', 0),
        ];
    }

    /** Kondisi dasar (tanpa kondisi pembayaran): dipakai juga untuk menghitung jumlah di tiap tombol cepat. */
    public static function dasar(array $f): array
    {
        $w = [$f['terhapus'] ? 'i.deleted_at IS NOT NULL' : 'i.deleted_at IS NULL']; $a = [];
        if ($f['trip'] === 'buka') { [$wt, $at] = TripKerja::sql('i.trip_id'); $w[] = $wt; $a = array_merge($a, $at); }
        elseif ($f['trip'] !== '' && $f['trip'] !== 'semua') { $w[] = 'i.trip_id = ?'; $a[] = (int)$f['trip']; }
        if ($f['q'] !== '') {
            $k = '%' . mb_strtolower($f['q']) . '%';
            $w[] = '(LOWER(i.number) LIKE ? OR LOWER(c.invoice_name) LIKE ? OR LOWER(COALESCE(c.real_name, \'\')) LIKE ?' . (self::angka($f['q']) !== '' ? ' OR c.wa LIKE ?' : '') . ')';
            array_push($a, $k, $k, $k);
            if (self::angka($f['q']) !== '') $a[] = '%' . substr(self::angka($f['q']), -9) . '%';
        }
        if ($f['period_id']) { $w[] = 'i.period_id = ?'; $a[] = $f['period_id']; }
        if ($f['status'] !== '') { $w[] = 'i.status = ?'; $a[] = $f['status']; }
        return [$w, $a];
    }

    /** Hanya angka dari isian pencarian, bila terlihat seperti potongan nomor HP (≥ 5 digit). */
    private static function angka(string $q): string
    {
        $d = preg_replace('/\D/', '', $q);
        return strlen($d) >= 5 ? $d : '';
    }

    /** Kondisi pembayaran untuk satu pilihan (sendiri-sendiri, supaya bisa dihitung per tombol). */
    public static function kondisiBayar(string $bayar): string
    {
        return match ($bayar) {
            'belum'    => "i.status <> 'batal' AND i.total > 0.5 AND i.balance > 0.5",
            'nol'      => "i.status <> 'batal' AND i.total > 0.5 AND i.paid <= 0.5",
            'sebagian' => "i.status <> 'batal' AND i.paid > 0.5 AND i.balance > 0.5",
            'lunas'    => "i.status <> 'batal' AND i.total > 0.5 AND i.balance BETWEEN -0.5 AND 0.5",
            'lebih'    => "i.status <> 'batal' AND i.balance < -0.5",
            'batal'    => "i.status = 'batal'",
            default    => '',
        };
    }

    /** Kondisi lengkap (dasar + pembayaran + persen + sisa minimal + umur + ditagih). */
    public static function kondisi(array $f): array
    {
        [$w, $a] = self::dasar($f);
        $kb = self::kondisiBayar($f['bayar']);
        if ($kb !== '') $w[] = $kb;
        if ($f['maks'] !== '') { $w[] = 'i.total > 0.5 AND i.balance > 0.5 AND (i.paid * 100.0 / i.total) < ?'; $a[] = (int)$f['maks']; }
        if ($f['sisa_min'] > 0) { $w[] = "i.status <> 'batal' AND i.balance >= ?"; $a[] = $f['sisa_min']; }
        if ($f['umur_min'] > 0) { $w[] = 'i.balance > 0.5 AND i.created_at <= ?'; $a[] = date('Y-m-d H:i:s', time() - $f['umur_min'] * 86400); }
        if ($f['ditagih'] === 'belum') { $w[] = "i.balance > 0.5 AND i.status <> 'batal' AND i.ditagih_at IS NULL"; }
        elseif ($f['ditagih'] === 'lama') { $w[] = "i.balance > 0.5 AND i.status <> 'batal' AND (i.ditagih_at IS NULL OR i.ditagih_at <= ?)"; $a[] = date('Y-m-d H:i:s', time() - 7 * 86400); }
        elseif ($f['ditagih'] === 'baru') { $w[] = 'i.ditagih_at IS NOT NULL AND i.ditagih_at > ?'; $a[] = date('Y-m-d H:i:s', time() - 7 * 86400); }
        return [$w, $a];
    }

    public static function orderBy(string $urut): string
    {
        return match ($urut) {
            'sisa_desc'    => "CASE WHEN i.status = 'batal' THEN 1 ELSE 0 END, i.balance DESC, i.id DESC",
            'sisa_asc'     => "CASE WHEN i.status = 'batal' THEN 1 ELSE 0 END, i.balance ASC, i.id DESC",
            'persen_asc'   => "CASE WHEN i.status = 'batal' OR i.total <= 0.5 THEN 1 ELSE 0 END, (i.paid / (CASE WHEN i.total > 0.5 THEN i.total ELSE 1 END)) ASC, i.balance DESC, i.id DESC",
            'lama'         => "CASE WHEN i.status = 'batal' OR i.balance <= 0.5 THEN 1 ELSE 0 END, i.created_at ASC, i.id ASC",
            'ditagih_lama' => "CASE WHEN i.status = 'batal' OR i.balance <= 0.5 THEN 1 ELSE 0 END, (i.ditagih_at IS NOT NULL), i.ditagih_at ASC, i.balance DESC, i.id DESC",
            'nama'         => 'LOWER(c.invoice_name) ASC, i.id DESC',
            default        => 'i.id DESC',
        };
    }

    /** Jumlah invoice + total sisa untuk tiap tombol cepat (dalam cakupan dasar: trip, cari, periode, status). */
    public static function hitungTombol(array $f): array
    {
        [$w, $a] = self::dasar($f);
        $kol = [];
        foreach (['belum', 'nol', 'sebagian', 'lunas', 'lebih', 'batal'] as $b) {
            $k = self::kondisiBayar($b);
            $kol[] = "COALESCE(SUM(CASE WHEN $k THEN 1 ELSE 0 END), 0) AS n_$b";
            $kol[] = "COALESCE(SUM(CASE WHEN $k AND i.balance > 0 THEN i.balance ELSE 0 END), 0) AS s_$b";
        }
        $r = Db::first('SELECT COUNT(*) AS n_semua, ' . implode(', ', $kol) . ' FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE ' . implode(' AND ', $w), $a) ?: [];
        $out = ['' => ['n' => (int)($r['n_semua'] ?? 0), 'sisa' => 0.0]];
        foreach (['belum', 'nol', 'sebagian', 'lunas', 'lebih', 'batal'] as $b) $out[$b] = ['n' => (int)($r["n_$b"] ?? 0), 'sisa' => (float)($r["s_$b"] ?? 0)];
        return $out;
    }

    /** Parameter URL dari filter (hanya yang terisi, kecuali pilihan yang harus tetap eksplisit). */
    public static function keUrl(array $f, array $ganti = []): array
    {
        $f = array_merge($f, $ganti);
        $o = [];
        foreach (['q', 'bayar', 'urut', 'maks', 'ditagih', 'trip', 'status'] as $k) if (($f[$k] ?? '') !== '') $o[$k] = $f[$k];
        if (($f['bayar'] ?? '') === '') $o['bayar'] = 'semua';      // "Semua" harus tetap terbaca sebagai pilihan sengaja
        foreach (['sisa_min', 'umur_min', 'period_id', 'terhapus'] as $k) if ((int)($f[$k] ?? 0) > 0) $o[$k] = (int)$f[$k];
        if (($f['trip'] ?? '') === '') $o['trip'] = 'semua';
        return $o;
    }
}
