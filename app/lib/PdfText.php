<?php
/**
 * PdfText - ekstraksi teks dari PDF berbasis teks (tanpa pustaka eksternal).
 * PDF hasil scan (gambar) tidak menghasilkan teks; sistem akan memberi tahu admin
 * dan mencoba OCR bila binary tesseract tersedia di server.
 */
class PdfText
{
    public static function extract(string $file): string
    {
        if (!is_file($file)) return '';
        $raw = (string)file_get_contents($file);
        $out = [];

        // 1) stream terkompresi (FlateDecode)
        if (preg_match_all('/stream\r?\n(.*?)endstream/s', $raw, $m)) {
            foreach ($m[1] as $s) {
                $data = @gzuncompress($s);
                if ($data === false) $data = @gzinflate(substr($s, 2));
                if ($data === false) $data = @gzinflate($s);
                if ($data === false) $data = $s; // stream tak terkompresi
                if (is_string($data) && $data !== '' && preg_match('/(BT|Tj|TJ)/', $data)) {
                    $out[] = self::fromContent($data);
                }
            }
        }
        $text = trim(implode("\n", array_filter($out)));
        if ($text === '') $text = self::ocr($file);
        return $text;
    }

    private static function fromContent(string $c): string
    {
        $lines = [];
        // teks dalam kurung: (abc) Tj  dan array [(a) -100 (b)] TJ
        if (preg_match_all('/\[(.*?)\]\s*TJ|\((?:[^()\\\\]|\\\\.)*\)\s*Tj|T\*|\bTd\b|\bTD\b|\bET\b/s', $c, $m, PREG_SET_ORDER)) {
            $buf = '';
            foreach ($m as $tok) {
                $t = $tok[0];
                if ($t === 'T*' || $t === 'Td' || $t === 'TD' || $t === 'ET') {
                    if (trim($buf) !== '') { $lines[] = $buf; $buf = ''; }
                    continue;
                }
                if (str_ends_with($t, 'TJ')) {
                    $inner = $tok[1] ?? '';
                    if (preg_match_all('/\((?:[^()\\\\]|\\\\.)*\)/s', $inner, $mm)) {
                        foreach ($mm[0] as $p) $buf .= self::unescape(substr($p, 1, -1));
                    }
                } else {
                    $p = trim($t);
                    $p = preg_replace('/\s*Tj$/', '', $p);
                    $buf .= self::unescape(substr($p, 1, -1));
                }
            }
            if (trim($buf) !== '') $lines[] = $buf;
        }
        return implode("\n", $lines);
    }

    private static function unescape(string $s): string
    {
        $map = ['\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\b' => "\b", '\\f' => "\f",
                '\\(' => '(', '\\)' => ')', '\\\\' => '\\'];
        $s = strtr($s, $map);
        return preg_replace_callback('/\\\\([0-7]{1,3})/', fn($m) => chr(octdec($m[1])), $s);
    }

    /** OCR opsional: hanya jalan bila server menyediakan tesseract & pdftoppm. */
    public static function ocr(string $file): string
    {
        if (!function_exists('shell_exec') || in_array('shell_exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) return '';
        $which = static function (string $b): bool {
            $p = @shell_exec('command -v ' . escapeshellarg($b) . ' 2>/dev/null');
            return is_string($p) && trim($p) !== '';
        };
        if (!$which('tesseract')) return '';
        $tmp = STORAGE_PATH . '/tmp/ocr_' . bin2hex(random_bytes(4));
        Util::ensureDir(dirname($tmp));
        $txt = '';
        if ($which('pdftoppm')) {
            @shell_exec('pdftoppm -r 200 -png ' . escapeshellarg($file) . ' ' . escapeshellarg($tmp) . ' 2>/dev/null');
            foreach (glob($tmp . '*.png') ?: [] as $png) {
                $o = @shell_exec('tesseract ' . escapeshellarg($png) . ' stdout -l ind+eng 2>/dev/null');
                $txt .= "\n" . (string)$o;
                @unlink($png);
            }
        }
        return trim($txt);
    }
}
