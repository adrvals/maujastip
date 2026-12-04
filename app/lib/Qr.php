<?php
/**
 * Qr (v30 #26) — pembuat kode QR mandiri (tanpa pustaka luar), mode byte, koreksi galat L/M/Q/H, versi 1–40.
 * Algoritme mengikuti standar ISO/IEC 18004 (diadaptasi dari "QR Code generator library" karya Project Nayuki, lisensi MIT).
 * Hasil: matriks bool [baris][kolom] (true = hitam), plus keluaran SVG / PNG (GD) / perintah gambar PDF.
 */
final class Qr
{
    private const ECC_PER_BLOCK = [
        'L' => [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];
    private const NUM_BLOCKS = [
        'L' => [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];
    private const FORMAT_BITS = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

    private int $size;
    /** @var array<int,array<int,bool>> */
    private array $m = [];
    /** @var array<int,array<int,bool>> */
    private array $fungsi = [];

    /** @return array<int,array<int,bool>> matriks [y][x], true = modul hitam */
    public static function matriks(string $data, string $ecl = 'M'): array
    {
        $q = new self($data, strtoupper($ecl));
        return $q->m;
    }

    private function __construct(string $data, string $ecl)
    {
        if (!isset(self::FORMAT_BITS[$ecl])) $ecl = 'M';
        $bytes = array_values(unpack('C*', $data) ?: []);
        $len = count($bytes);
        $ver = 0;
        for ($v = 1; $v <= 40; $v++) {
            $cap = self::dataCodewords($v, $ecl) * 8;
            $perlu = 4 + ($v <= 9 ? 8 : 16) + 8 * $len;
            if ($perlu <= $cap) { $ver = $v; break; }
        }
        if ($ver === 0) throw new InvalidArgumentException('Data terlalu panjang untuk kode QR.');
        // naikkan tingkat koreksi galat selama masih muat di versi yang sama (lebih tahan rusak/kusut)
        foreach (['M', 'Q', 'H'] as $naik) {
            if (array_search($naik, ['L', 'M', 'Q', 'H'], true) <= array_search($ecl, ['L', 'M', 'Q', 'H'], true)) continue;
            if (4 + ($ver <= 9 ? 8 : 16) + 8 * $len <= self::dataCodewords($ver, $naik) * 8) $ecl = $naik;
        }

        // ---- susun bit data
        $bits = [];
        $tambah = function (int $val, int $n) use (&$bits): void { for ($i = $n - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
        $tambah(0b0100, 4);
        $tambah($len, $ver <= 9 ? 8 : 16);
        foreach ($bytes as $b) $tambah($b, 8);
        $cap = self::dataCodewords($ver, $ecl) * 8;
        $tambah(0, min(4, $cap - count($bits)));
        $tambah(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $cap; $pad ^= 0xEC ^ 0x11) $tambah($pad, 8);
        $kode = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $b = 0; for ($j = 0; $j < 8; $j++) $b = ($b << 1) | $bits[$i + $j];
            $kode[] = $b;
        }

        // ---- koreksi galat & selang-seling blok
        $semua = self::tambahEcc($kode, $ver, $ecl);

        // ---- gambar
        $this->size = $ver * 4 + 17;
        $this->m = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fungsi = $this->m;
        $this->polaFungsi($ver, $ecl);
        $this->gambarKode($semua);
        $terbaik = 0; $nilaiTerbaik = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->terapkanMask($mask);
            $this->bitFormat($ecl, $mask);
            $p = $this->penalti();
            if ($p < $nilaiTerbaik) { $nilaiTerbaik = $p; $terbaik = $mask; }
            $this->terapkanMask($mask);   // XOR lagi = kembali
        }
        $this->terapkanMask($terbaik);
        $this->bitFormat($ecl, $terbaik);
    }

    private static function rawModules(int $ver): int
    {
        $r = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $na = intdiv($ver, 7) + 2;
            $r -= (25 * $na - 10) * $na - 55;
            if ($ver >= 7) $r -= 36;
        }
        return $r;
    }

    private static function dataCodewords(int $ver, string $ecl): int
    {
        return intdiv(self::rawModules($ver), 8) - self::ECC_PER_BLOCK[$ecl][$ver] * self::NUM_BLOCKS[$ecl][$ver];
    }

    private static function kali(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    private static function pembagi(int $derajat): array
    {
        $r = array_fill(0, $derajat - 1, 0); $r[] = 1;
        $akar = 1;
        for ($i = 0; $i < $derajat; $i++) {
            for ($j = 0; $j < $derajat; $j++) {
                $r[$j] = self::kali($r[$j], $akar);
                if ($j + 1 < $derajat) $r[$j] ^= $r[$j + 1];
            }
            $akar = self::kali($akar, 0x02);
        }
        return $r;
    }

    private static function sisa(array $data, array $pembagi): array
    {
        $n = count($pembagi);
        $r = array_fill(0, $n, 0);
        foreach ($data as $b) {
            $f = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($pembagi as $i => $c) $r[$i] ^= self::kali($c, $f);
        }
        return $r;
    }

    private static function tambahEcc(array $data, int $ver, string $ecl): array
    {
        $nb = self::NUM_BLOCKS[$ecl][$ver];
        $eccLen = self::ECC_PER_BLOCK[$ecl][$ver];
        $raw = intdiv(self::rawModules($ver), 8);
        $nPendek = $nb - $raw % $nb;
        $panjangPendek = intdiv($raw, $nb);
        $blok = [];
        $div = self::pembagi($eccLen);
        for ($i = 0, $k = 0; $i < $nb; $i++) {
            $n = $panjangPendek - $eccLen + ($i < $nPendek ? 0 : 1);
            $dat = array_slice($data, $k, $n);
            $k += $n;
            $ecc = self::sisa($dat, $div);
            if ($i < $nPendek) $dat[] = 0;
            $blok[] = array_merge($dat, $ecc);
        }
        $hasil = [];
        $pj = count($blok[0]);
        for ($i = 0; $i < $pj; $i++) {
            foreach ($blok as $j => $b) {
                if ($i !== $panjangPendek - $eccLen || $j >= $nPendek) $hasil[] = $b[$i];
            }
        }
        return $hasil;
    }

    private function set(int $x, int $y, bool $hitam): void
    {
        $this->m[$y][$x] = $hitam;
        $this->fungsi[$y][$x] = true;
    }

    private function polaFungsi(int $ver, string $ecl): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) { $this->set(6, $i, $i % 2 === 0); $this->set($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $d = max(abs($dx), abs($dy));
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x >= 0 && $x < $s && $y >= 0 && $y < $s) $this->set($x, $y, $d !== 2 && $d !== 4);
            }
        }
        $pos = $this->posisiAlign($ver);
        $na = count($pos);
        for ($i = 0; $i < $na; $i++) for ($j = 0; $j < $na; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $na - 1) || ($i === $na - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
        }
        $this->bitFormat($ecl, 0);   // cadangan area format
        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $b = (($bits >> $i) & 1) === 1;
                $a = $s - 11 + $i % 3; $c = intdiv($i, 3);
                $this->set($a, $c, $b); $this->set($c, $a, $b);
            }
        }
    }

    private function posisiAlign(int $ver): array
    {
        if ($ver === 1) return [];
        $na = intdiv($ver, 7) + 2;
        $step = $ver === 32 ? 26 : (int)ceil(($ver * 4 + 4) / ($na * 2 - 2)) * 2;
        $r = [6];
        for ($pos = $this->size - 7; count($r) < $na; $pos -= $step) array_splice($r, 1, 0, [$pos]);
        return $r;
    }

    private function bitFormat(string $ecl, int $mask): void
    {
        $data = (self::FORMAT_BITS[$ecl] << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $b = fn(int $i): bool => (($bits >> $i) & 1) === 1;
        $s = $this->size;
        for ($i = 0; $i <= 5; $i++) $this->set(8, $i, $b($i));
        $this->set(8, 7, $b(6)); $this->set(8, 8, $b(7)); $this->set(7, 8, $b(8));
        for ($i = 9; $i < 15; $i++) $this->set(14 - $i, 8, $b($i));
        for ($i = 0; $i < 8; $i++) $this->set($s - 1 - $i, 8, $b($i));
        for ($i = 8; $i < 15; $i++) $this->set(8, $s - 15 + $i, $b($i));
        $this->set(8, $s - 8, true);
    }

    private function gambarKode(array $data): void
    {
        $s = $this->size; $i = 0; $total = count($data) * 8;
        for ($kanan = $s - 1; $kanan >= 1; $kanan -= 2) {
            if ($kanan === 6) $kanan = 5;
            for ($v = 0; $v < $s; $v++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $kanan - $j;
                    $naik = (($kanan + 1) & 2) === 0;
                    $y = $naik ? $s - 1 - $v : $v;
                    if (!$this->fungsi[$y][$x] && $i < $total) {
                        $this->m[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function terapkanMask(int $mask): void
    {
        $s = $this->size;
        for ($y = 0; $y < $s; $y++) for ($x = 0; $x < $s; $x++) {
            if ($this->fungsi[$y][$x]) continue;
            $balik = match ($mask) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
            };
            if ($balik) $this->m[$y][$x] = !$this->m[$y][$x];
        }
    }

    private function penalti(): int
    {
        $s = $this->size; $p = 0; $m = $this->m;
        $baris = []; $kolom = array_fill(0, $s, ''); $hitam = 0;
        foreach ($m as $y => $row) {
            $t = '';
            foreach ($row as $x => $b) { $c = $b ? '1' : '0'; $t .= $c; $kolom[$x] .= $c; }
            $baris[] = $t; $hitam += substr_count($t, '1');
        }
        foreach ([$baris, $kolom] as $garis) foreach ($garis as $t) {
            if (preg_match_all('/0{5,}|1{5,}/', $t, $mm)) foreach ($mm[0] as $run) $p += 3 + (strlen($run) - 5);
            $p += 40 * (substr_count($t, '10111010000') + substr_count($t, '00001011101'));
        }
        for ($y = 0; $y < $s - 1; $y++) {
            $a = $baris[$y]; $b = $baris[$y + 1];
            for ($x = 0; $x < $s - 1; $x++) {
                $c = $a[$x];
                if ($a[$x + 1] === $c && $b[$x] === $c && $b[$x + 1] === $c) $p += 3;
            }
        }
        $total = $s * $s;
        $k = (int)ceil(abs($hitam * 20 - $total * 10) / $total) - 1;
        return $p + max(0, $k) * 10;
    }

    // ================================================================== keluaran

    /** SVG (ukuran mengikuti wadah). $tepi = modul putih di sekeliling. */
    public static function svg(string $data, int $tepi = 2, string $ecl = 'M'): string
    {
        $m = self::matriks($data, $ecl);
        $n = count($m); $w = $n + 2 * $tepi;
        $d = '';
        foreach ($m as $y => $row) foreach ($row as $x => $b) if ($b) $d .= 'M' . ($x + $tepi) . ' ' . ($y + $tepi) . 'h1v1h-1z';
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $w . '" shape-rendering="crispEdges" role="img" aria-label="Kode QR">'
             . '<rect width="' . $w . '" height="' . $w . '" fill="#fff"/><path d="' . $d . '" fill="#000"/></svg>';
    }

    /** Gambar QR ke kanvas GD pada (x, y) dengan ukuran modul $px piksel (tanpa tepi). */
    public static function gd($img, array $m, int $x0, int $y0, int $px): void
    {
        $hitam = imagecolorallocate($img, 0, 0, 0);
        foreach ($m as $y => $row) foreach ($row as $x => $b) {
            if ($b) imagefilledrectangle($img, $x0 + $x * $px, $y0 + $y * $px, $x0 + ($x + 1) * $px - 1, $y0 + ($y + 1) * $px - 1, $hitam);
        }
    }

    /** Perintah gambar PDF (persegi hitam) untuk QR di (x, y) kiri-bawah dengan sisi $sisi pt (tanpa tepi). */
    public static function pdf(array $m, float $x, float $y, float $sisi): string
    {
        $n = count($m); $u = $sisi / $n; $out = "0 0 0 rg\n";
        foreach ($m as $r => $row) {
            $c = 0;
            while ($c < $n) {
                if (!$row[$c]) { $c++; continue; }
                $mulai = $c; while ($c < $n && $row[$c]) $c++;   // gabungkan modul hitam berurutan dalam satu baris
                $out .= sprintf("%.3F %.3F %.3F %.3F re\n", $x + $mulai * $u, $y + ($n - 1 - $r) * $u, ($c - $mulai) * $u, $u);
            }
        }
        return $out . "f\n";
    }
}
