<?php
/** PdfWriter - penulis PDF minimal (tanpa pustaka eksternal) untuk membungkus gambar invoice. */
class PdfWriter
{
    public static function fromJpeg(string $jpegFile, string $outFile, string $title = 'Invoice'): bool
    {
        return self::fromJpegs([$jpegFile], $outFile, $title);
    }

    /**
     * v1.9.2: PDF dengan SATU halaman A4 per gambar. Tiap gambar diskalakan ke lebar halaman (margin 20 pt) dan, bila masih
     * kelewat tinggi, dikecilkan sampai muat. Dulu seluruh invoice dipaksa ke satu halaman sehingga invoice panjang jadi
     * sekecil titik (tak terbaca).
     * @param string[] $jpegFiles
     */
    public static function fromJpegs(array $jpegFiles, string $outFile, string $title = 'Invoice'): bool
    {
        $jpegFiles = array_values(array_filter($jpegFiles, 'is_file'));
        if (!$jpegFiles) return false;

        $pw = 595.28; $ph = 841.89; $m = 20.0;
        $maxW = $pw - 2 * $m; $maxH = $ph - 2 * $m;
        $n = count($jpegFiles);

        // nomor objek: 1 katalog, 2 daftar halaman, lalu per halaman (3 objek: halaman, isi, gambar), terakhir info
        $obj = [];
        $kids = [];
        for ($p = 0; $p < $n; $p++) $kids[] = (3 + $p * 3) . ' 0 R';
        $obj[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $obj[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count $n >>";
        foreach ($jpegFiles as $p => $file) {
            $img = (string)file_get_contents($file);
            $size = @getimagesize($file);
            if (!$size) return false;
            [$iw, $ih] = $size;
            $scale = min($maxW / $iw, $maxH / $ih);
            $w = $iw * $scale; $h = $ih * $scale;
            $x = ($pw - $w) / 2; $y = $ph - $m - $h;
            $idPage = 3 + $p * 3; $idContent = $idPage + 1; $idImage = $idPage + 2;
            $obj[$idPage] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 " . round($pw, 2) . " " . round($ph, 2) . "] "
                . "/Resources << /XObject << /Im1 $idImage 0 R >> /ProcSet [/PDF /ImageC] >> /Contents $idContent 0 R >>";
            $content = sprintf("q\n%.2f 0 0 %.2f %.2f %.2f cm\n/Im1 Do\nQ\n", $w, $h, $x, $y);
            $obj[$idContent] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "endstream";
            $obj[$idImage] = "<< /Type /XObject /Subtype /Image /Width $iw /Height $ih /ColorSpace /DeviceRGB "
                . "/BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($img) . " >>\nstream\n" . $img . "\nendstream";
            unset($img);
        }
        $idInfo = 3 + $n * 3;
        $obj[$idInfo] = "<< /Title (" . self::esc($title) . ") /Producer (Sistem Jastip) /CreationDate (D:" . date('YmdHis') . "+07'00') >>";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($obj as $no => $body) {
            $offsets[$no] = strlen($pdf);
            $pdf .= $no . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $count = count($obj) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($obj); $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R /Info $idInfo 0 R >>\nstartxref\n$xrefPos\n%%EOF";

        Util::ensureDir(dirname($outFile));
        return (bool)file_put_contents($outFile, $pdf);
    }

    /**
     * PDF tabel sederhana memakai font bawaan Helvetica (tanpa pustaka eksternal).
     * Dipakai untuk ekspor laporan.
     */
    public static function table(string $outFile, string $title, array $headers, array $rows, array $opt = []): bool
    {
        $pw = 841.89; $ph = 595.28; // A4 lanskap
        $m = 28.0;
        $fs = (float)($opt['font_size'] ?? 8);
        $lh = $fs + 5;
        $cols = count($headers);
        $avail = $pw - 2 * $m;
        $widths = $opt['widths'] ?? array_fill(0, $cols, $avail / max(1, $cols));
        $sum = array_sum($widths);
        foreach ($widths as $i => $w) $widths[$i] = $w / $sum * $avail;
        $align = $opt['align'] ?? array_fill(0, $cols, 'L');

        $pages = []; $cur = ''; $y = $ph - $m;
        $startPage = static function () use (&$cur, &$y, $ph, $m, $title, $fs, $lh, $headers, $widths, $align, $pw, $opt) {
            $cur = "BT /F2 13 Tf 1 0 0 1 " . round($m, 2) . " " . round($ph - $m, 2) . " Tm (" . self::esc($title) . ") Tj ET\n";
            $sub = (string)($opt['subtitle'] ?? '');
            $cur .= "BT /F1 8 Tf 1 0 0 1 " . round($m, 2) . " " . round($ph - $m - 14, 2) . " Tm (" . self::esc($sub) . ") Tj ET\n";
            $y = $ph - $m - 34;
            // header
            $x = $m;
            $cur .= "0.87 0.92 0.97 rg " . round($m, 2) . " " . round($y - 3, 2) . " " . round($pw - 2 * $m, 2) . " " . round($lh, 2) . " re f\n0 0 0 rg\n";
            foreach ($headers as $i => $h) {
                $cur .= self::cellText((string)$h, $x, $y + 5, $widths[$i], $align[$i] ?? 'L', 'F2', $fs);
                $x += $widths[$i];
            }
            $y -= $lh;
        };
        $startPage();
        foreach ($rows as $r) {
            if ($y < $m + $lh) { $pages[] = $cur; $startPage(); }
            $x = $m;
            foreach (array_values($r) as $i => $v) {
                if ($i >= $cols) break;
                $cur .= self::cellText((string)$v, $x, $y + 4, $widths[$i], $align[$i] ?? 'L', 'F1', $fs);
                $x += $widths[$i];
            }
            $cur .= "0.85 0.85 0.85 RG " . round($m, 2) . " " . round($y - 1, 2) . " m " . round($pw - $m, 2) . " " . round($y - 1, 2) . " l S\n";
            $y -= $lh;
        }
        $pages[] = $cur;

        $obj = [];
        $n = 3 + count($pages) * 2;
        $kids = [];
        $id = 4;
        foreach ($pages as $i => $c) { $kids[] = ($id + $i * 2) . ' 0 R'; }
        $obj[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $obj[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count " . count($pages) . " >>";
        $obj[3] = "<< /Font << /F1 " . ($n + 1) . " 0 R /F2 " . ($n + 2) . " 0 R >> >>";
        foreach ($pages as $i => $c) {
            $pid = $id + $i * 2; $cid = $pid + 1;
            $obj[$pid] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 " . round($pw, 2) . " " . round($ph, 2) . "] /Resources 3 0 R /Contents $cid 0 R >>";
            $obj[$cid] = "<< /Length " . strlen($c) . " >>\nstream\n" . $c . "endstream";
        }
        $obj[$n + 1] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $obj[$n + 2] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        ksort($obj);

        $pdf = "%PDF-1.4\n";
        $off = [];
        foreach ($obj as $num => $body) { $off[$num] = strlen($pdf); $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n"; }
        $xref = strlen($pdf);
        $max = max(array_keys($obj));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $pdf .= sprintf("%010d 00000 n \n", $off[$i] ?? 0);
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        Util::ensureDir(dirname($outFile));
        return (bool)file_put_contents($outFile, $pdf);
    }

    private static function cellText(string $v, float $x, float $y, float $w, string $align, string $font, float $fs): string
    {
        $v = str_replace(["\n", "\r"], ' ', $v);
        $v = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $v) ?: $v;
        $maxChars = (int)max(3, floor(($w - 6) / ($fs * 0.5)));
        if (strlen($v) > $maxChars) $v = substr($v, 0, $maxChars - 1) . '.';
        $tw = strlen($v) * $fs * 0.5;
        $tx = $align === 'R' ? $x + $w - 4 - $tw : ($align === 'C' ? $x + ($w - $tw) / 2 : $x + 3);
        return "BT /$font $fs Tf 1 0 0 1 " . round($tx, 2) . " " . round($y, 2) . " Tm (" . self::esc($v) . ") Tj ET\n";
    }

    private static function esc(string $s): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }
}
