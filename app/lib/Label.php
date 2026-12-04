<?php
/**
 * Label paket 40 × 30 mm dengan kode QR (v30 #26 · diperbarui v31) — untuk printer thermal XPrinter XP-420B (203 dpi).
 *
 * Isi QR:
 *  - Paket tunggal: https://domain/?k=<id invoice>.<tanda 6 huruf>
 *  - Multi-paket / Split pengiriman (v31): https://domain/?k=<id invoice>.<slot>.<tanda 6 huruf>
 *    (mis. slot "c12" untuk CO Shopee #12, atau "s45" untuk pengiriman J&T/Paxel #45 ke alamat ke-2).
 *
 * Keluaran: PDF vektor (ukuran halaman PERSIS 40 × 30 mm, satu label per halaman), PNG 320 × 240 piksel (8 titik/mm),
 * dan HTML untuk cetak langsung dari browser.
 */
final class Label
{
    public const LEBAR_MM = 40;
    public const TINGGI_MM = 30;
    private const PT = 72 / 25.4;

    // ---------------------------------------------------------------- kode

    public static function tanda(int $invoiceId, string $slot = ''): string
    {
        $payload = $slot !== '' ? ('label|' . $invoiceId . '|' . strtolower($slot)) : ('label|' . $invoiceId);
        return substr(hash_hmac('sha256', $payload, PortalAkun::rahasia()), 0, 6);
    }

    public static function kode(int $invoiceId, string $slot = ''): string
    {
        $slot = strtolower(trim($slot));
        if ($slot !== '' && preg_match('/^[cs]\d+$/', $slot)) {
            return $invoiceId . '.' . $slot . '.' . self::tanda($invoiceId, $slot);
        }
        return $invoiceId . '.' . self::tanda($invoiceId);
    }

    /** Alamat lengkap yang ditanam di QR. */
    public static function url(int $invoiceId, string $slot = ''): string
    {
        $dom = rtrim(trim((string)Settings::get('domain', '')), '/');
        if ($dom === '' || !preg_match('~^https?://~i', $dom)) {
            $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
            $dom = (Util::isHttps() ? 'https://' : 'http://') . $host;
        }
        $path = rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/\\');
        if ($path === '.' ) $path = '';
        $pakaiPath = trim((string)Settings::get('domain', '')) === '' ? $path : '';
        return $dom . $pakaiPath . '/?k=' . self::kode($invoiceId, $slot);
    }

    /**
     * v31: Baca hasil pindaian lengkap (mengembalikan id invoice + kode slot bila yang dipindai adalah label multi-paket/split).
     * @return array{id:int,slot:string}
     */
    public static function bacaLengkap(string $teks): array
    {
        $t = trim($teks);
        if ($t === '') return ['id' => 0, 'slot' => ''];
        // Format multi-paket / split: ?k=123.c45.abcdef atau 123.s67.abcdef
        if (preg_match('~[?&](?:k|q)=(\d{1,10})\.([cs]\d{1,10})\.([0-9a-f]{6})\b~i', $t, $m)
            || preg_match('~^(\d{1,10})\.([cs]\d{1,10})\.([0-9a-f]{6})$~i', $t, $m)) {
            $id = (int)$m[1];
            $slot = strtolower($m[2]);
            return hash_equals(self::tanda($id, $slot), strtolower($m[3])) ? ['id' => $id, 'slot' => $slot] : ['id' => 0, 'slot' => ''];
        }
        // Format standar: ?k=123.abcdef atau 123.abcdef
        if (preg_match('~[?&](?:k|q)=(\d{1,10})\.([0-9a-f]{6})\b~i', $t, $m)
            || preg_match('~^(\d{1,10})\.([0-9a-f]{6})$~i', $t, $m)) {
            $id = (int)$m[1];
            return hash_equals(self::tanda($id), strtolower($m[2])) ? ['id' => $id, 'slot' => ''] : ['id' => 0, 'slot' => ''];
        }
        if (preg_match('~^INV-[A-Z0-9-]+$~i', $t)) {
            $inv = InvoiceRepo::findByNumber(strtoupper($t));
            return ['id' => $inv ? (int)$inv['id'] : 0, 'slot' => ''];
        }
        return ['id' => 0, 'slot' => ''];
    }

    /**
     * Baca hasil pindaian: alamat label, kode "id.tanda", atau nomor invoice. @return int id invoice (0 bila bukan label)
     */
    public static function baca(string $teks): int
    {
        return self::bacaLengkap($teks)['id'];
    }

    /** Invoice (& slot) yang memakai nomor resi / tautan ini (pindai resi → ketemu paketnya). */
    public static function dariResi(string $resi): int
    {
        return self::dariResiLengkap($resi)['id'];
    }

    /** @return array{id:int,slot:string} */
    public static function dariResiLengkap(string $resi): array
    {
        $resi = trim($resi);
        if ($resi === '' || mb_strlen($resi) > 80) return ['id' => 0, 'slot' => ''];
        $co = Db::first('SELECT id, invoice_id FROM shopee_checkouts WHERE resi = ? AND cancelled_at IS NULL AND invoice_id > 0 ORDER BY id DESC LIMIT 1', [$resi]);
        if ($co) return ['id' => (int)$co['invoice_id'], 'slot' => 'c' . (int)$co['id']];
        $sp = Db::first("SELECT id, invoice_id FROM shipments WHERE awb = ? AND status <> 'batal' AND invoice_id > 0 ORDER BY id DESC LIMIT 1", [$resi]);
        if ($sp) return ['id' => (int)$sp['invoice_id'], 'slot' => 's' . (int)$sp['id']];
        return ['id' => 0, 'slot' => ''];
    }

    // ---------------------------------------------------------------- isi label

    /** Data yang dicetak di label (untuk 1 paket / default). */
    public static function data(array $inv): array
    {
        $daftar = self::daftarUntukInvoice($inv);
        return $daftar[0];
    }

    /**
     * v31: Hasilkan daftar label untuk 1 invoice.
     * - Bila invoice hanya punya 1 paket pengiriman, menghasilkan 1 label standar.
     * - Bila invoice punya > 1 paket (misal: Split CO Shopee + J&T, atau 2 CO Shopee, atau dikirim ke 2 alamat J&T berbeda),
     *   otomatis menghasilkan 1 label QR per paket/koli (Koli 1/N, Koli 2/N, dst.) dengan nama penerima & kurir masing-masing!
     * @return list<array>
     */
    public static function daftarUntukInvoice(array $inv): array
    {
        $id = (int)$inv['id'];
        $c = CustomerRepo::find((int)$inv['customer_id']) ?: [];
        $namaCust = mb_strtoupper(trim((string)($c['invoice_name'] ?? '')));
        $trip = (int)$inv['trip_id'] ? (string)Db::val('SELECT name FROM trips WHERE id = ?', [(int)$inv['trip_id']], '') : '';
        $pcs = 0;
        foreach (InvoiceRepo::orders($id) as $o) if ((int)$o['takeout'] !== 1) $pcs += InvoiceRepo::billedQty($o);
        $nomor = preg_replace('/-R\d+$/', '', (string)$inv['number']);
        $ujung = preg_match('/(\d+)$/', $nomor, $m) ? '#' . ltrim($m[1], '0') : $nomor;
        if ($ujung === '#') $ujung = '#0';

        $slots = KirimRepo::daftarSlot($id);
        if (count($slots) <= 1) {
            return [[
                'id' => $id, 'slot' => '', 'nama' => $namaCust, 'nomor' => (string)$inv['number'], 'ujung' => $ujung,
                'trip' => $trip, 'pcs' => $pcs, 'kirim' => self::kirimPendek($inv), 'url' => self::url($id),
            ]];
        }

        $totalSlot = count($slots);
        $out = [];
        foreach ($slots as $idx => $sl) {
            $ke = ($idx + 1) . '/' . $totalSlot;
            $penerima = mb_strtoupper(trim((string)($sl['penerima'] ?? '')));
            $namaLabel = ($penerima !== '' && $penerima !== $namaCust && $penerima !== mb_strtoupper(trim((string)($c['real_name'] ?? ''))))
                ? ($namaCust . ' -> ' . $penerima)
                : $namaCust;
            $kota = mb_strtoupper(trim((string)($sl['kota'] ?? '')));
            $kirimSlot = 'KOLI ' . $ke . ' · ' . mb_strtoupper((string)$sl['label_pendek']) . ($kota !== '' ? ' (' . $kota . ')' : '');
            $out[] = [
                'id' => $id,
                'slot' => (string)$sl['slot'],
                'nama' => $namaLabel,
                'nomor' => (string)$inv['number'] . ' [' . $ke . ']',
                'ujung' => $ujung . ' · ' . $ke,
                'trip' => $trip,
                'pcs' => $pcs,
                'kirim' => $kirimSlot,
                'url' => self::url($id, (string)$sl['slot']),
            ];
        }
        return $out;
    }

    public static function kirimPendek(array $inv): string
    {
        $out = [];
        foreach (KirimRepo::daftar((string)($inv['ship_method'] ?? '')) as $k) {
            if ($k === 'co_resi') {
                $eks = (string)Db::val('SELECT expedition FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id LIMIT 1', [(int)$inv['id']], '');
                $out[] = 'SHOPEE' . ($eks !== '' ? ' ' . strtoupper(str_replace(['Reguler', 'Indonesia '], ['', ''], $eks)) : '');
            } elseif ($k === 'lainnya') $out[] = strtoupper(trim((string)($inv['ship_note'] ?? '')) ?: 'LAINNYA');
            else $out[] = strtoupper(KirimRepo::METODE[$k]);
        }
        return preg_replace('/\s+/', ' ', trim(implode(' + ', $out))) ?: '-';
    }

    /** Tandai label sudah dicetak (filter "belum dicetak"). */
    public static function tandaiDicetak(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        foreach (array_chunk($ids, 500) as $p) Db::run('UPDATE invoices SET label_at = ? WHERE id IN (' . implode(',', $p) . ')', [Util::now()]);
    }

    // ---------------------------------------------------------------- PDF

    private const W_HELV = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const W_BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    private static function lebarTeks(string $t, float $ukuran, bool $tebal): float
    {
        $w = 0; $tab = $tebal ? self::W_BOLD : self::W_HELV;
        $len = strlen($t);
        for ($i = 0; $i < $len; $i++) { $c = ord($t[$i]); $w += ($c >= 32 && $c <= 126) ? $tab[$c - 32] : 556; }
        return $w * $ukuran / 1000;
    }

    private static function win(string $t): string
    {
        $t = str_replace(["\r", "\n", "\t"], ' ', $t);
        $w = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $t);
        return $w === false ? preg_replace('/[^\x20-\x7E]/', '?', $t) : $w;
    }

    /** Teks muat di lebar: kecilkan sampai $min, lalu potong dengan "…" (titik). @return array{0:string,1:float} */
    private static function muat(string $t, float $lebar, float $maks, float $min, bool $tebal): array
    {
        $t = self::win($t);
        $u = $maks;
        while ($u > $min && self::lebarTeks($t, $u, $tebal) > $lebar) $u -= 0.25;
        if (self::lebarTeks($t, $u, $tebal) > $lebar) {
            while ($t !== '' && self::lebarTeks($t . '.', $u, $tebal) > $lebar) $t = substr($t, 0, -1);
            $t = rtrim($t) . '.';
        }
        return [$t, $u];
    }

    private static function esc(string $s): string { return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s); }

    private static function teksPdf(string $t, float $x, float $y, float $u, bool $tebal): string
    {
        return 'BT /' . ($tebal ? 'F2' : 'F1') . ' ' . round($u, 2) . ' Tf 1 0 0 1 ' . round($x, 3) . ' ' . round($y, 3) . ' Tm (' . self::esc($t) . ") Tj ET\n";
    }

    /** Isi gambar satu label (satuan pt, titik nol kiri-bawah). $uji = garis tepi untuk kalibrasi. */
    private static function isiPdf(array $d, bool $uji = false): string
    {
        $mm = self::PT;
        $W = self::LEBAR_MM * $mm; $H = self::TINGGI_MM * $mm;
        $tepi = 1.5 * $mm;
        $c = "q\n";
        if ($uji) $c .= "0 0 0 RG 0.6 w " . round(0.5 * $mm, 3) . ' ' . round(0.5 * $mm, 3) . ' ' . round($W - $mm, 3) . ' ' . round($H - $mm, 3) . " re S\n";
        [$nama, $u] = self::muat($d['nama'] !== '' ? $d['nama'] : '-', $W - 2 * $tepi, 11, 6, true);
        $c .= self::teksPdf($nama, $tepi, $H - $tepi - $u * 0.78, $u, true);
        $sisi = 21 * $mm;
        $m = Qr::matriks($d['url'], 'M');
        $c .= Qr::pdf($m, $tepi, $tepi, $sisi);
        $x = $tepi + $sisi + 1.4 * $mm; $lebar = $W - $x - $tepi;
        $y = $tepi + $sisi;
        [$uj, $uu] = self::muat($d['ujung'], $lebar, 13, 7, true);
        $y -= $uu * 0.8; $c .= self::teksPdf($uj, $x, $y, $uu, true);
        foreach ([[$d['pcs'] . ' pcs', 8, true], [$d['kirim'], 6.5, true], [$d['trip'], 5.5, false], [$d['nomor'], 4.6, false]] as [$t, $maks, $tb]) {
            if (trim((string)$t) === '') continue;
            [$tt, $ut] = self::muat((string)$t, $lebar, $maks, 4.2, $tb);
            $y -= $ut + 1.6; if ($y < $tepi) break;
            $c .= self::teksPdf($tt, $x, $y, $ut, $tb);
        }
        return $c . "Q\n";
    }

    /** PDF banyak label (satu label per halaman, halaman 40 × 30 mm). */
    public static function pdf(array $daftar, bool $uji = false): string
    {
        $W = round(self::LEBAR_MM * self::PT, 3); $H = round(self::TINGGI_MM * self::PT, 3);
        $obj = []; $kids = [];
        $n = count($daftar);
        $fontA = 4 + 2 * $n; $fontB = $fontA + 1;
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $obj[3] = "<< /Font << /F1 $fontA 0 R /F2 $fontB 0 R >> >>";
        foreach (array_values($daftar) as $i => $d) {
            $pid = 4 + 2 * $i; $cid = $pid + 1;
            $isi = self::isiPdf($d, $uji);
            $kids[] = "$pid 0 R";
            $obj[$pid] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Resources 3 0 R /Contents $cid 0 R >>";
            $obj[$cid] = '<< /Length ' . strlen($isi) . " >>\nstream\n" . $isi . 'endstream';
        }
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $obj[$fontA] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $obj[$fontB] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($obj);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        foreach ($obj as $num => $body) { $off[$num] = strlen($pdf); $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n"; }
        $xref = strlen($pdf); $max = max(array_keys($obj));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $pdf .= sprintf("%010d 00000 n \n", $off[$i] ?? 0);
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }

    // ---------------------------------------------------------------- PNG (8 titik/mm = 203 dpi)

    public static function png(array $d, int $titikPerMm = 8, bool $uji = false): string
    {
        $k = $titikPerMm;
        $W = self::LEBAR_MM * $k; $H = self::TINGGI_MM * $k;
        $img = imagecreatetruecolor($W, $H);
        $putih = imagecolorallocate($img, 255, 255, 255); $hitam = imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $putih);
        if ($uji) imagerectangle($img, (int)(0.5 * $k), (int)(0.5 * $k), $W - (int)(0.5 * $k) - 1, $H - (int)(0.5 * $k) - 1, $hitam);
        $fb = APP_PATH . '/lib/DejaVuSans-Bold.ttf'; $fr = APP_PATH . '/lib/DejaVuSans.ttf';
        $tepi = (int)round(1.5 * $k);
        $tulis = function (string $t, int $x, int $yAtas, float $lebar, float $maksPt, float $minPt, bool $tebal) use ($img, $hitam, $fb, $fr, $k): int {
            $font = $tebal ? $fb : $fr;
            $t = trim($t); if ($t === '') return 0;
            $pt = $maksPt;
            $ukur = function (string $s, float $pt) use ($font, $k): array { $b = imagettfbbox($pt * $k * 25.4 / 72 * 0.75, 0, $font, $s); return [abs($b[2] - $b[0]), abs($b[7] - $b[1])]; };
            while ($pt > $minPt && $ukur($t, $pt)[0] > $lebar) $pt -= 0.25;
            if ($ukur($t, $pt)[0] > $lebar) { while (mb_strlen($t) > 1 && $ukur($t . '.', $pt)[0] > $lebar) $t = mb_substr($t, 0, -1); $t = rtrim($t) . '.'; }
            $px = $pt * $k * 25.4 / 72;
            imagettftext($img, $px * 0.75, 0, $x, (int)round($yAtas + $px * 0.76), $hitam, $font, $t);
            return (int)ceil($px * 1.02);
        };
        $tinggiNama = $tulis($d['nama'] !== '' ? $d['nama'] : '-', $tepi, $tepi - 1, $W - 2 * $tepi, 11, 6, true);
        $m = Qr::matriks($d['url'], 'M');
        $n = count($m);
        $sisi = 21 * $k; $px = max(1, intdiv($sisi, $n));
        $qy = $H - $tepi - $px * $n;
        Qr::gd($img, $m, $tepi, $qy, $px);
        $x = $tepi + $px * $n + (int)round(1.4 * $k); $lebar = $W - $x - $tepi;
        $y = $qy;
        $y += $tulis($d['ujung'], $x, $y, $lebar, 13, 7, true);
        foreach ([[$d['pcs'] . ' pcs', 8, true], [$d['kirim'], 6.5, true], [$d['trip'], 5.5, false], [$d['nomor'], 4.6, false]] as [$t, $maks, $tb]) {
            if ($y > $H - $tepi - 4) break;
            $y += $tulis((string)$t, $x, $y, $lebar, $maks, 4.2, $tb);
        }
        ob_start(); imagepng($img); $out = (string)ob_get_clean(); imagedestroy($img);
        return $out;
    }
}
