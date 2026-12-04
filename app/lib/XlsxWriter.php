<?php
/** XlsxWriter - penulis file .xlsx sederhana (inline string) tanpa pustaka eksternal. */
class XlsxWriter
{
    /** @param array $rows baris pertama = header */
    public static function write(string $file, array $rows, string $sheetName = 'Sheet1'): bool
    {
        if (!class_exists('ZipArchive')) return false;
        Util::ensureDir(dirname($file));
        @unlink($file);
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return false;

        $sheetName = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $sheetName) ?: 'Sheet1', 0, 31);

        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
          . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
          . '<Default Extension="xml" ContentType="application/xml"/>'
          . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
          . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
          . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
          . '</Types>');

        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
          . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
          . '</Relationships>');

        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
          . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
          . '<sheets><sheet name="' . htmlspecialchars($sheetName, ENT_QUOTES) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
          . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
          . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
          . '</Relationships>');

        $zip->addFromString('xl/styles.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
          . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
          . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
          . '<borders count="1"><border/></borders>'
          . '<cellStyleXfs count="1"><xf/></cellStyleXfs>'
          . '<cellXfs count="2"><xf xfId="0"/><xf fontId="1" xfId="0" applyFont="1"/></cellXfs>'
          . '</styleSheet>');

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $r => $row) {
            $xml .= '<row r="' . ($r + 1) . '">';
            $col = 0;
            foreach ($row as $v) {
                $ref = self::colName($col) . ($r + 1);
                $s = $r === 0 ? ' s="1"' : '';
                if ($r > 0 && ($v === '' || $v === null)) {
                    // Sel benar-benar kosong (CellType.BLANK) agar parser J&T VIP tidak menganggap kolom opsional (seperti COD) terisi
                    $xml .= '<c r="' . $ref . '"' . $s . '/>';
                } elseif (is_int($v) || (is_float($v) && is_finite($v))) {
                    $xml .= '<c r="' . $ref . '"' . $s . '><v>' . $v . '</v></c>';
                } else {
                    $t = self::clean((string)$v);
                    $xml .= '<c r="' . $ref . '" t="inlineStr"' . $s . '><is><t xml:space="preserve">' . $t . '</t></is></c>';
                }
                $col++;
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        return $zip->close();
    }

    private static function clean(string $s): string
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? $s;
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public static function colName(int $i): string
    {
        $s = '';
        $i++;
        while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = (int)(($i - $m) / 26); }
        return $s;
    }

    /**
     * Cegah rumus Excel/Sheets dari isi sel yang diketik orang lain (nama customer, catatan…): sel teks yang diawali = @ TAB CR,
     * atau + / - yang diikuti bukan angka, diberi awalan '. Angka (termasuk "+62812…" dan "-5000") dibiarkan.
     */
    public static function csvAman($v)
    {
        if (!is_string($v) || $v === '') return $v;
        $c = $v[0];
        if (in_array($c, ['=', '@', "\t", "\r"], true)) return "'" . $v;
        if (($c === '+' || $c === '-') && !preg_match('/^[+-][\d\s().,-]+$/', $v)) return "'" . $v;
        return $v;
    }

    public static function csv(string $file, array $rows, string $sep = ','): bool
    {
        Util::ensureDir(dirname($file));
        $fh = fopen($file, 'w');
        if (!$fh) return false;
        fwrite($fh, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
        foreach ($rows as $r) fputcsv($fh, array_map([self::class, 'csvAman'], $r), $sep, '"', '');
        fclose($fh);
        return true;
    }
}
