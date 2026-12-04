<?php
/**
 * XlsxReader — pembaca berkas .xlsx sederhana, tanpa pustaka luar.
 *
 * Hosting bersama tidak mengizinkan Composer, jadi berkas xlsx dibaca langsung:
 * xlsx sebenarnya hanya berkas ZIP berisi XML. Yang dibutuhkan cuma dua bagian —
 * daftar teks bersama (sharedStrings.xml) dan isi lembar pertama (sheet1.xml).
 *
 * Yang ditangani: teks biasa, teks bersama, angka, dan tanggal bergaya Excel
 * (angka hari sejak 1899-12-30) yang dikembalikan sebagai YYYY-MM-DD.
 * Yang TIDAK ditangani: rumus rumit, gambar, dan berkas yang dikunci kata sandi —
 * berkas terkunci dikenali lebih awal dan dijelaskan ke pengguna, bukan dibiarkan gagal diam-diam.
 */
class XlsxReader
{
    /** Apakah berkas ini xlsx/xls yang dikunci kata sandi (wadah OLE terenkripsi)? */
    public static function terkunci(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) return false;
        $sig = (string)fread($fh, 8);
        fclose($fh);
        // D0 CF 11 E0 A1 B1 1A E1 = wadah OLE (Excel lama, atau xlsx yang dienkripsi Excel)
        return $sig === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
    }

    /**
     * Baca lembar pertama jadi larik baris berisi larik sel (semuanya string).
     * @param int $maksBaris pengaman supaya berkas raksasa tidak menghabiskan memori
     */
    public static function baris(string $path, int $maksBaris = 20000): array
    {
        if (self::terkunci($path)) {
            throw new RuntimeException(
                'Berkas ini terkunci kata sandi (terenkripsi), jadi isinya tidak bisa dibaca sistem. '
                . 'Buka dulu di Excel/Numbers/Google Sheets, lalu simpan ulang lewat "Save As" tanpa kata sandi '
                . '(format .xlsx atau .csv), baru diunggah ke sini. Kata sandinya tidak perlu — dan sebaiknya tidak — '
                . 'dimasukkan ke sistem ini.');
        }
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi ZipArchive tidak aktif di server ini, jadi berkas .xlsx belum bisa dibaca. '
                . 'Sementara ini simpan laporannya sebagai .csv lalu unggah ulang.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Berkas tidak dikenali sebagai .xlsx yang sah. Coba simpan ulang sebagai .xlsx atau .csv.');
        }

        $teks = self::sharedStrings($zip);
        $namaSheet = self::sheetPertama($zip);
        $xml = $zip->getFromName($namaSheet);
        $zip->close();
        if ($xml === false) throw new RuntimeException('Lembar pertama tidak ditemukan di dalam berkas.');

        return self::bacaSheet((string)$xml, $teks, $maksBaris);
    }

    private static function sheetPertama(ZipArchive $zip): string
    {
        // urutan lembar mengikuti workbook.xml; kalau tidak terbaca, pakai nama bawaan
        $wb = $zip->getFromName('xl/workbook.xml');
        $rel = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb !== false && $rel !== false
            && preg_match('/<sheet[^>]*r:id="([^"]+)"/', (string)$wb, $m)
            && preg_match('/Id="' . preg_quote($m[1], '/') . '"[^>]*Target="([^"]+)"/', (string)$rel, $t)) {
            $target = ltrim((string)$t[1], '/');
            if (!str_starts_with($target, 'xl/')) $target = 'xl/' . $target;
            if ($zip->locateName($target) !== false) return $target;
        }
        return 'xl/worksheets/sheet1.xml';
    }

    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) return [];
        $out = [];
        // tiap <si> bisa berisi beberapa <t> (teks berformat campur) — semuanya digabung
        if (preg_match_all('#<si\b[^>]*>(.*?)</si>#s', (string)$xml, $m)) {
            foreach ($m[1] as $si) {
                $isi = '';
                if (preg_match_all('#<t[^>]*>(.*?)</t>#s', $si, $t)) {
                    foreach ($t[1] as $p) $isi .= $p;
                }
                $out[] = self::bersih($isi);
            }
        }
        return $out;
    }

    private static function bacaSheet(string $xml, array $teks, int $maksBaris): array
    {
        $baris = [];
        if (!preg_match_all('#<row\b[^>]*>(.*?)</row>#s', $xml, $rows)) return [];
        foreach ($rows[1] as $isiBaris) {
            if (count($baris) >= $maksBaris) break;
            $sel = [];
            if (preg_match_all('#<c\b([^>]*)>(.*?)</c>#s', $isiBaris, $cs, PREG_SET_ORDER)) {
                foreach ($cs as $c) {
                    $atr = $c[1]; $dalam = $c[2];
                    $kolom = 0;
                    if (preg_match('/r="([A-Z]+)\d+"/', $atr, $r)) $kolom = self::kolomKeAngka($r[1]);
                    $tipe = preg_match('/t="([^"]+)"/', $atr, $tt) ? $tt[1] : 'n';
                    $gaya = preg_match('/s="(\d+)"/', $atr, $ss) ? (int)$ss[1] : -1;

                    $nilai = '';
                    if ($tipe === 'inlineStr') {
                        if (preg_match_all('#<t[^>]*>(.*?)</t>#s', $dalam, $t2)) $nilai = implode('', $t2[1]);
                    } elseif (preg_match('#<v>(.*?)</v>#s', $dalam, $v)) {
                        $nilai = $v[1];
                    }
                    $nilai = self::bersih($nilai);

                    if ($tipe === 's' && $nilai !== '') $nilai = $teks[(int)$nilai] ?? '';
                    elseif ($tipe === 'b') $nilai = $nilai === '1' ? 'TRUE' : 'FALSE';
                    elseif ($tipe === 'n' && $nilai !== '' && is_numeric($nilai) && $gaya >= 0) {
                        // Excel menyimpan tanggal sebagai angka hari. Rentang wajar 1990–2099
                        // dipakai supaya nominal rupiah tidak ikut disalahartikan jadi tanggal.
                        $angka = (float)$nilai;
                        if ($angka > 32800 && $angka < 73100 && floor($angka) == $angka) {
                            $nilai = self::tanggalExcel($angka);
                        }
                    }
                    $sel[$kolom] = $nilai;
                }
            }
            if ($sel) {
                ksort($sel);
                // rapatkan indeks tapi pertahankan kolom kosong di tengah
                $maks = max(array_keys($sel));
                $rapi = [];
                for ($i = 0; $i <= $maks; $i++) $rapi[] = (string)($sel[$i] ?? '');
                $baris[] = $rapi;
            } else {
                $baris[] = [];
            }
        }
        return $baris;
    }

    /** "AB" -> 27 (indeks kolom mulai dari 0) */
    public static function kolomKeAngka(string $huruf): int
    {
        $n = 0;
        foreach (str_split(strtoupper($huruf)) as $h) $n = $n * 26 + (ord($h) - 64);
        return max(0, $n - 1);
    }

    /** Angka hari Excel -> YYYY-MM-DD (Excel memakai patokan 1899-12-30). */
    public static function tanggalExcel(float $serial): string
    {
        $ts = ((int)$serial - 25569) * 86400;
        return gmdate('Y-m-d', $ts);
    }

    private static function bersih(string $s): string
    {
        $s = str_replace(['&lt;', '&gt;', '&quot;', '&apos;', '&amp;'], ['<', '>', '"', "'", '&'], $s);
        return trim($s);
    }
}
