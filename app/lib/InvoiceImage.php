<?php
/** InvoiceImage - render invoice jadi gambar PNG (berisi foto barang) memakai GD. */
class InvoiceImage
{
    /** Naikkan angka ini bila tampilan gambar invoice diubah, supaya berkas lama dibuat ulang. */
    private const RENDER = 'r192';

    private const W = 1200;
    private const PAD = 14;
    /** v1.9.2: tinggi satu halaman A4 pada lebar 1200 px (sudah memperhitungkan margin PDF 20 pt). Invoice yang lebih tinggi dibagi per halaman. */
    private const HALAMAN_H = 1734;

    private static string $font = '';
    private static string $fontB = '';

    private static function fonts(): void
    {
        if (self::$font !== '') return;
        $cand = [APP_PATH . '/lib/DejaVuSans.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'];
        $candB = [APP_PATH . '/lib/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'];
        foreach ($cand as $f) if (is_file($f)) { self::$font = $f; break; }
        foreach ($candB as $f) if (is_file($f)) { self::$fontB = $f; break; }
        if (self::$fontB === '') self::$fontB = self::$font;
    }

    private static function c($im, string $hex)
    {
        $hex = ltrim($hex, '#');
        return imagecolorallocate($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private static function box($im, int $x, int $y, int $w, int $h, string $fill = '', string $border = ''): void
    {
        if ($fill !== '') imagefilledrectangle($im, $x, $y, $x + $w, $y + $h, self::c($im, $fill));
        if ($border !== '') imagerectangle($im, $x, $y, $x + $w, $y + $h, self::c($im, $border));
    }

    private static function text($im, string $s, int $x, int $y, int $size, string $color = '000000', bool $bold = false, string $align = 'left', int $maxW = 0): void
    {
        self::fonts();
        $font = $bold ? self::$fontB : self::$font;
        $s = (string)$s;
        if ($maxW > 0) $s = self::ellipsis($s, $size, $font, $maxW);
        if ($align !== 'left') {
            $bb = imagettfbbox($size, 0, $font, $s);
            $w = abs($bb[2] - $bb[0]);
            if ($align === 'right') $x -= $w;
            elseif ($align === 'center') $x -= (int)($w / 2);
        }
        imagettftext($im, $size, 0, $x, $y, self::c($im, $color), $font, $s);
    }

    private static function ellipsis(string $s, int $size, string $font, int $maxW): string
    {
        $bb = imagettfbbox($size, 0, $font, $s);
        if (abs($bb[2] - $bb[0]) <= $maxW) return $s;
        while (mb_strlen($s) > 3) {
            $s = mb_substr($s, 0, mb_strlen($s) - 1);
            $bb = imagettfbbox($size, 0, $font, $s . '…');
            if (abs($bb[2] - $bb[0]) <= $maxW) return $s . '…';
        }
        return $s;
    }

    private static function thumb($im, string $file, int $x, int $y, int $size): void
    {
        $ok = false;
        if ($file !== '' && is_file($file)) {
            $info = @getimagesize($file);
            if ($info) {
                $src = match ($info[2]) {
                    IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
                    IMAGETYPE_PNG  => @imagecreatefrompng($file),
                    IMAGETYPE_GIF  => @imagecreatefromgif($file),
                    IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
                    default        => false,
                };
                if ($src) {
                    $sw = imagesx($src); $sh = imagesy($src);
                    $side = min($sw, $sh);
                    imagecopyresampled($im, $src, $x, $y, (int)(($sw - $side) / 2), (int)(($sh - $side) / 2), $size, $size, $side, $side);
                    imagedestroy($src);
                    $ok = true;
                }
            }
        }
        if (!$ok) {
            self::box($im, $x, $y, $size, $size, 'EEF3FA', 'C7D6EA');
            self::text($im, 'no', $x + (int)($size / 2), $y + (int)($size / 2) + 4, 8, '9AAEC6', false, 'center');
        }
        imagerectangle($im, $x, $y, $x + $size, $y + $size, self::c($im, 'C7D6EA'));
    }

    /** @return array{png:string,pdf:string} path relatif dari public/ */
    public static function generate(int $invoiceId, bool $withPng = true): array
    {
        @set_time_limit(180);   // invoice berisi ratusan barang butuh waktu lebih lama dari batas bawaan hosting
        self::fonts();
        $inv = InvoiceRepo::full($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $snap = $inv['snapshot'] ? json_decode($inv['snapshot'], true) : null;

        $items = [];
        foreach ($inv['orders'] as $o) {
            if ((int)$o['takeout'] === 1 && empty($o['tidak_ada'])) continue;   // v1.7.13: "tidak tersedia" tetap tertulis (Rp0)
            $items[] = [
                'nama' => $o['item_name'],
                'qty'  => InvoiceRepo::billedQty($o),
                'harga'=> (float)$o['unit_price'],
                'sub'  => (float)$o['subtotal'],
                'foto' => $o['photo'] ? PUBLIC_PATH . '/uploads/items/' . basename($o['photo']) : '',
                'stat' => !empty($o['tidak_ada']) ? 'tidak_ada' : $o['status'],
                'rs'   => (int)($o['rs'] ?? 0),
            ];
        }
        // v1.9.0: barang Ready Stock tampil di bawah garis pemisah "READY STOCK" (satu invoice, satu total)
        $rsSub = 0.0; $rsAda = false;
        foreach ($items as $it) if ($it['rs'] === 1) { $rsAda = true; $rsSub += $it['sub']; }
        if ($rsAda) {
            $pisah = []; $sudah = false;
            foreach ($items as $it) {
                if ($it['rs'] === 1 && !$sudah) { $pisah[] = ['pemisah' => true, 'nama' => 'READY STOCK', 'sub' => $rsSub, 'rs' => 1]; $sudah = true; }
                $pisah[] = $it;
            }
            $items = $pisah;
        }
        $pays = $inv['payments'];

        // ---- pakai ulang bila isinya tidak berubah ----
        // Dulu SETIAP buka preview / tombol "Simpan gambar" membuat berkas baru, menghapus yang lama (pengunjung lain bisa kena 404) dan menulis
        // satu baris audit. Sekarang nama berkas = sidik isi invoice (HMAC rahasia aplikasi → tetap tak bisa ditebak): isi sama → berkas sama.
        $sidikBahan = [self::RENDER, $items,
            array_map(fn($p) => [$p['paid_at'] ?? '', $p['method'] ?? '', (float)($p['amount'] ?? 0), $p['kind'] ?? '', $p['sender_name'] ?? ''], $pays),
            [$inv['number'], (int)$inv['version'], $inv['status'], (float)$inv['item_total'], (float)$inv['extra_fee'], (float)$inv['discount'], (float)($inv['voucher_discount'] ?? 0),
             (float)$inv['prev_balance'], (float)$inv['total'], (float)$inv['paid'], (float)$inv['balance']],
            $inv['customer']['invoice_name'] ?? '', $inv['customer']['wa'] ?? '', Periods::label($inv['period'] ?? null), $inv['trip']['name'] ?? '',
            array_map(fn($h) => (string)$h['hadiah_nama'], $inv['hadiah'] ?? []),   // v29: hadiah barang dari voucher
            array_map(fn($k) => Settings::get($k, ''), ['business_name', 'bank_name', 'bank_account', 'bank_holder', 'qris_path', 'invoice_notes', 'invoice_show_photo'])];
        $sidik = substr(hash_hmac('sha256', json_encode($sidikBahan, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), PortalAkun::rahasia()), 0, 16);
        $dirOut = PUBLIC_PATH . '/uploads/invoices';
        $slug = preg_replace('/[^A-Za-z0-9_-]/', '', $inv['number']) . '-v' . $inv['version'] . '-' . $sidik;
        $halLama = json_decode((string)($inv['halaman'] ?? ''), true);
        $halLama = is_array($halLama) ? $halLama : [];
        // Daftar halaman belum tercatat di database tetapi berkasnya sudah ada di disk → pulihkan daftarnya dari nama berkas (sidik sama = isi sama)
        $halDipulihkan = false;
        if (!$halLama && is_file($dirOut . '/' . $slug . '.png')) {
            $lst = []; $kk = 2;
            while (is_file($dirOut . '/' . self::dasarHalaman($inv, $sidik, $kk) . '.png') && $kk < 200) { $lst[] = 'uploads/invoices/' . self::dasarHalaman($inv, $sidik, $kk) . '.png'; $kk++; }
            if ($lst) { $halLama = array_merge(['uploads/invoices/' . $slug . '.png'], $lst); $halDipulihkan = true; }
        }
        $halOk = true;
        foreach ($halLama as $pn) {
            if (($withPng && !is_file(PUBLIC_PATH . '/' . $pn)) || !is_file(PUBLIC_PATH . '/' . preg_replace('/\.png$/', '.jpg', (string)$pn))) { $halOk = false; break; }
        }
        if ($halOk && (!$withPng || is_file($dirOut . '/' . $slug . '.png')) && is_file($dirOut . '/' . $slug . '.jpg') && is_file($dirOut . '/' . $slug . '.pdf')
            && (!$halLama || (string)$halLama[0] === 'uploads/invoices/' . $slug . '.png')) {
            $rel = 'uploads/invoices/' . $slug;
            $pngPath = is_file($dirOut . '/' . $slug . '.png') ? $rel . '.png' : '';
            if ((string)$inv['png_path'] !== $pngPath || (string)$inv['pdf_path'] !== $rel . '.pdf' || $halDipulihkan) {
                Db::update('invoices', ['png_path' => $pngPath, 'pdf_path' => $rel . '.pdf', 'halaman' => $halLama ? json_encode($halLama) : ''], 'id = :id', ['id' => $invoiceId]);
            }
            return ['png' => $rel . '.png', 'jpg' => $rel . '.jpg', 'pdf' => $rel . '.pdf', 'halaman' => self::daftarHalaman($halLama)];
        }

        // ---- ukuran & geometri ----
        $K = self::konteks($inv, $items, $pays);
        $n = count($items);
        $dirOut2 = $dirOut;
        Util::ensureDir($dirOut2);
        if (!is_writable($dirOut2)) throw new RuntimeException('Folder penyimpanan invoice tidak bisa ditulis oleh web server.');
        $tulisHalaman = function ($im, string $dasar) use ($dirOut2, $withPng): array {
            $png = $dirOut2 . '/' . $dasar . '.png'; $jpg = $dirOut2 . '/' . $dasar . '.jpg';
            if ($withPng && !imagepng($im, $png, 6)) throw new RuntimeException('Gambar invoice gagal disimpan.');
            if (!imagejpeg($im, $jpg, 88)) throw new RuntimeException('File sementara PDF invoice gagal disimpan.');
            return [$png, $jpg];
        };
        $kanvas = function (int $h) {
            $im = imagecreatetruecolor(self::W, $h);
            imagefill($im, 0, 0, self::c($im, 'FFFFFF'));
            imagesetthickness($im, 1);
            return $im;
        };

        $halaman = [];   // daftar [png, jpg] per halaman
        if ($K['H'] <= self::HALAMAN_H) {
            // ---- satu halaman (invoice pendek): tampilan sama seperti sebelumnya ----
            $im = $kanvas((int)$K['H']);
            $y = self::PAD;
            self::gKop($im, $K, $y);
            self::gSection($im, $K, $y);
            self::gHead($im, $K, $y, true);
            $ty = $y;
            self::gBaris($im, $K, $ty, 0, $n);
            self::gBayar($im, $K, $ty);
            $y = $ty + $K['bodyH'] + 12;
            self::gBawah($im, $K, $y);
            $halaman[] = $tulisHalaman($im, $slug);
            imagedestroy($im);
        } else {
            // ---- beberapa halaman A4 (invoice panjang): tiap halaman digambar sendiri supaya huruf tetap terbaca & memori kecil ----
            $rowH = $K['rowH']; $ph = self::HALAMAN_H; $foot = 34;
            $top1 = self::PAD + $K['headerH'] + 2 + $K['infoH'] + 4 + $K['secH'] + $K['thH'];
            $kop2 = self::PAD + 40 + 4 + $K['thH'];
            $bawah = 12 + $K['secH'] + $K['bottomH'] + $K['footH'];
            $c1 = max(1, intdiv($ph - $top1 - $foot, $rowH));
            $c1 = max($c1, (int)ceil(($K['payH'] + 10) / $rowH));   // rekap pembayaran ada di halaman 1 dan harus muat
            $c2 = max(1, intdiv($ph - $kop2 - $foot, $rowH));
            $capAkhir = intdiv($ph - $kop2 - $bawah - $foot, $rowH);
            $cap1Bawah = intdiv($ph - $top1 - $bawah - $foot, $rowH);
            $potong = []; $i = 0;
            while ($i < $n) { $k = min($i === 0 ? $c1 : $c2, $n - $i); $potong[] = [$i, $i + $k]; $i += $k; }
            if (!$potong) $potong[] = [0, 0];
            $akhir = count($potong) - 1;
            $kAkhir = $potong[$akhir][1] - $potong[$akhir][0];
            $cap = $akhir === 0 ? $cap1Bawah : $capAkhir;
            $bawahSendiri = false;
            if ($kAkhir > $cap) {
                if ($akhir > 0 && $cap >= 1) {
                    [$a, $b] = $potong[$akhir];
                    $potong[$akhir] = [$a, $b - $cap];
                    $potong[] = [$b - $cap, $b];
                } else $bawahSendiri = true;   // blok ringkasan tidak muat di halaman terakhir yang berisi baris → halaman sendiri
            }
            $jmlHal = count($potong) + ($bawahSendiri ? 1 : 0);
            $nomorHal = 0;
            foreach ($potong as $pi => [$dari, $sampai]) {
                $nomorHal++;
                $im = $kanvas($ph);
                $y = self::PAD;
                if ($pi === 0) {
                    self::gKop($im, $K, $y);
                    self::gSection($im, $K, $y);
                    self::gHead($im, $K, $y, true);
                } else {
                    self::gKopLanjutan($im, $K, $y);
                    self::gHead($im, $K, $y, false);
                }
                $ty = $y;
                self::gBaris($im, $K, $ty, $dari, $sampai);
                if ($pi === 0) self::gBayar($im, $K, $ty);
                $adalahAkhir = ($pi === count($potong) - 1) && !$bawahSendiri;
                if ($adalahAkhir) {
                    $y = $ty + max(0, ($sampai - $dari)) * $rowH + 12;
                    if ($pi === 0) $y = max($y, $ty + $K['bodyH'] + 12);
                    self::gBawah($im, $K, $y);
                }
                self::gNomorHalaman($im, $nomorHal, $jmlHal);
                $dasar = $nomorHal === 1 ? $slug : self::dasarHalaman($inv, $sidik, $nomorHal);
                $halaman[] = $tulisHalaman($im, $dasar);
                imagedestroy($im);
            }
            if ($bawahSendiri) {
                $nomorHal++;
                $im = $kanvas($ph);
                $y = self::PAD;
                self::gKopLanjutan($im, $K, $y);
                $y += 8;
                self::gBawah($im, $K, $y);
                self::gNomorHalaman($im, $nomorHal, $jmlHal);
                $halaman[] = $tulisHalaman($im, self::dasarHalaman($inv, $sidik, $nomorHal));
                imagedestroy($im);
            }
        }

        // ---- simpan ----
        $png = $halaman[0][0]; $jpg = $halaman[0][1];
        $pdf = $dirOut . '/' . $slug . '.pdf';
        if (!PdfWriter::fromJpegs(array_column($halaman, 1), $pdf, 'Invoice ' . $inv['number'])) {
            throw new RuntimeException('PDF invoice gagal dibuat.');
        }

        $relHal = [];
        if (count($halaman) > 1) foreach ($halaman as [$pp, $jj]) $relHal[] = 'uploads/invoices/' . basename($pp);
        Db::update('invoices', [
            'png_path' => is_file($png) ? 'uploads/invoices/' . basename($png) : '',
            'pdf_path' => 'uploads/invoices/' . basename($pdf),
            'halaman'  => $relHal ? json_encode($relHal) : '',
            'updated_at' => Util::now(),
        ], 'id = :id', ['id' => $invoiceId]);
        // Versi lama tidak dipakai lagi — langsung dihapus supaya folder tidak membengkak
        // seiring makin banyaknya revisi invoice.
        $simpan = [basename($pdf)];
        foreach ($halaman as [$pp, $jj]) { $simpan[] = basename($pp); $simpan[] = basename($jj); }
        $dibersihkan = Perawatan::bersihkanVersiLama((string)$inv['number'], (int)$inv['version'], $simpan);
        Audit::log('invoice_digenerate', 'invoice', $invoiceId, null,
            ['png' => basename($png), 'pdf' => basename($pdf), 'halaman' => count($halaman), 'versi_lama_dihapus' => $dibersihkan]);

        return ['png' => 'uploads/invoices/' . basename($png), 'jpg' => 'uploads/invoices/' . basename($jpg), 'pdf' => 'uploads/invoices/' . basename($pdf),
                'halaman' => self::daftarHalaman($relHal)];
    }

    /**
     * v1.9.2: gambar / PDF tersimpan invoice ini perlu dibuat ulang? Ya bila invoicenya panjang (akan jadi > 1 halaman A4) tetapi berkas
     * tersimpannya masih buatan versi lama — satu halaman raksasa dengan huruf sekecil titik. Perkiraan tinggi memakai rumus yang sama dengan konteks().
     */
    public static function perluDibuatUlang(array $inv): bool
    {
        if (trim((string)($inv['pdf_path'] ?? '')) === '' || !empty($inv['halaman'])) return false;
        if ((string)($inv['status'] ?? '') === 'batal' || !empty($inv['deleted_at'])) return false;
        $id = (int)$inv['id'];
        $baris = (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL AND (takeout = 0 OR tidak_ada = 1)', [$id], 0);
        if ($baris > 0 && (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL AND rs = 1 AND (takeout = 0 OR tidak_ada = 1)', [$id], 0) > 0) $baris++;   // baris pemisah Ready Stock
        $bayar = (int)Db::val('SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND voided_at IS NULL', [$id], 0);
        $rowH = Settings::bool('invoice_show_photo', false) ? 58 : 36;
        $bodyH = max(max($baris, 1) * $rowH, max($bayar, 1) * 30 + 10);
        $sumH = (abs((float)($inv['voucher_discount'] ?? 0)) > 0.5 ? 8 : 7) * 32 + 12;
        $H = self::PAD * 2 + 56 + 114 + 30 + 30 + $bodyH + 14 + 30 + max($sumH, 190) + 60;
        return $H > self::HALAMAN_H;
    }

    /** Buat ulang bila perlu (dipakai saat invoice dibuka). @return bool true bila dibuat ulang */
    public static function pastikanTerbaru(int $invoiceId): bool
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv || !self::perluDibuatUlang($inv)) return false;
        try { self::generate($invoiceId); return true; }
        catch (Throwable $e) { @error_log('InvoiceImage::pastikanTerbaru #' . $invoiceId . ': ' . $e->getMessage()); return false; }
    }

    /** Invoice panjang yang berkasnya masih buatan versi lama. @return int[] id */
    public static function daftarPerluDibuatUlang(): array
    {
        $out = [];
        foreach (Db::all("SELECT * FROM invoices WHERE deleted_at IS NULL AND status <> 'batal' AND pdf_path IS NOT NULL AND pdf_path <> '' AND (halaman IS NULL OR halaman = '') ORDER BY id DESC") as $inv) {
            if (self::perluDibuatUlang($inv)) $out[] = (int)$inv['id'];
        }
        return $out;
    }

    /** Buat ulang paling banyak $maks invoice panjang sekaligus. @return array{dibuat:int,sisa:int} */
    public static function buatUlangPanjang(int $maks = 25): array
    {
        @set_time_limit(240);
        $ids = self::daftarPerluDibuatUlang(); $n = 0;
        foreach (array_slice($ids, 0, $maks) as $id) { if (self::pastikanTerbaru($id)) $n++; }
        return ['dibuat' => $n, 'sisa' => max(0, count($ids) - $n)];
    }

    /** Nama dasar berkas halaman ke-$no (≥2). Berakhir 16 heksadesimal supaya cocok dengan aturan pembersih berkas invoice. */
    private static function dasarHalaman(array $inv, string $sidik, int $no): string
    {
        $kode = substr(hash_hmac('sha256', $sidik . '|hal|' . $no, PortalAkun::rahasia()), 0, 16);
        return preg_replace('/[^A-Za-z0-9_-]/', '', (string)$inv['number']) . '-v' . $inv['version'] . '-' . $kode;
    }

    /** @param string[] $relPng jalur png relatif; @return array<int,array{png:string,jpg:string}> */
    public static function daftarHalaman(array $relPng): array
    {
        $o = [];
        foreach ($relPng as $p) $o[] = ['png' => (string)$p, 'jpg' => (string)preg_replace('/\.png$/', '.jpg', (string)$p)];
        return $o;
    }

    /** Geometri & data yang dipakai bersama oleh semua bagian gambar. */
    private static function konteks(array $inv, array $items, array $pays): array
    {
        $K = ['inv' => $inv, 'items' => $items, 'pays' => $pays];
        $pakaiFoto = Settings::bool('invoice_show_photo', false);
        $rowH = $pakaiFoto ? 58 : 36;
        $payRowH = 30;
        $headerH = 56; $infoH = 3 * 38; $secH = 30; $thH = 30;
        $tableH = max(count($items), 1) * $rowH;
        $payH   = max(count($pays), 1) * $payRowH;
        $bodyH  = max($tableH, $payH + 10);
        $adaVoucher = abs((float)($inv['voucher_discount'] ?? 0)) > 0.5;   // v17: baris voucher hanya muncul bila ada
        $sumRows = $adaVoucher ? 8 : 7;
        $sumH = $sumRows * 32 + 12;
        $payBoxH = 190;
        $bottomH = max($sumH, $payBoxH);
        $footH = 60;
        $H = self::PAD * 2 + $headerH + $infoH + $secH + $thH + $bodyH + 14 + $secH + $bottomH + $footH;

        $navy = '1F3864'; $blue = '2E5B9E'; $lightBlue = 'DEEAF6'; $line = 'AFC4E0';
        $x0 = self::PAD; $x1 = self::W - self::PAD;
        $split = (int)(self::W * 0.63);
        $cNo = $x0; $wNo = 40;
        $cFoto = $cNo + $wNo; $wFoto = $pakaiFoto ? 58 : 0;
        $cItem = $cFoto + $wFoto; $wItem = $split - $cItem - 300;
        $cHarga = $cItem + $wItem; $wHarga = 130;
        $cQty = $cHarga + $wHarga; $wQty = 60;
        $cTot = $cQty + $wQty; $wTot = $split - $cTot;
        $pX = $split + 4; $pW = $x1 - $pX;
        $pc1 = $pX; $pw1 = (int)($pW * 0.30);
        $pc2 = $pc1 + $pw1; $pw2 = (int)($pW * 0.34);
        $pc3 = $pc2 + $pw2; $pw3 = $pW - $pw1 - $pw2;

        // nomor urut per baris (baris pemisah Ready Stock tidak bernomor) — dipakai juga untuk warna selang-seling
        $nomor = []; $no = 0;
        foreach ($items as $i => $it) $nomor[$i] = !empty($it['pemisah']) ? 0 : ++$no;

        return $K + compact('pakaiFoto', 'rowH', 'payRowH', 'headerH', 'infoH', 'secH', 'thH', 'tableH', 'payH', 'bodyH', 'adaVoucher', 'sumRows', 'sumH',
            'payBoxH', 'bottomH', 'footH', 'H', 'navy', 'blue', 'lightBlue', 'line', 'x0', 'x1', 'split', 'cNo', 'wNo', 'cFoto', 'wFoto', 'cItem', 'wItem',
            'cHarga', 'wHarga', 'cQty', 'wQty', 'cTot', 'wTot', 'pX', 'pW', 'pc1', 'pw1', 'pc2', 'pw2', 'pc3', 'pw3', 'nomor');
    }

    /** Kop halaman pertama: judul + info trip / customer / nomor / status. */
    private static function gKop($im, array $K, int &$y): void
    {
        extract($K);
        // ---- header ----
        self::box($im, $x0, $y, $x1 - $x0, $headerH, $navy);
        $judul = 'INVOICE ' . Settings::get('business_name', '@maujastipih');
        self::text($im, mb_strtoupper($judul), (int)(self::W / 2), $y + 38, 24, 'FFFFFF', true, 'center');
        $y += $headerH + 2;

        // ---- info ----
        $c = $inv['customer'];
        // status untuk CUSTOMER: tahap internal admin (draft / siap kirim / menunggu validasi / terkirim) tidak ditampilkan; yang dibaca customer = keadaan pembayarannya
        $stKunci = (string)$inv['status'];
        if (in_array($stKunci, ['draft', 'menunggu_validasi', 'siap_kirim', 'terkirim'], true)) {
            $paidX = (float)$inv['paid']; $totX = (float)$inv['total'];
            $stKunci = ($totX > 0.5 && $paidX >= $totX - 0.5) ? ($paidX > $totX + 0.5 ? 'lebih_bayar' : 'lunas') : ($paidX > 0.5 ? 'sebagian' : 'belum_bayar');
        }
        $status = Util::statusLabel($stKunci);
        $info = [
            ['TRIP',     $inv['trip']['name'] ?? '-',                'NO. INVOICE', $inv['number']],
            ['CUSTOMER', $c['invoice_name'] ?? '-',                  'STATUS',      mb_strtoupper($status)],
            ['NO. HP',   Util::phonePretty($c['wa'] ?? ''),          'PERIODE',     Periods::label($inv['period'])],
        ];
        // kolom label dibuat lebih ramping agar nomor invoice panjang tetap muat utuh
        $colL = (int)(($x1 - $x0) * 0.22); $colV = (int)(($x1 - $x0) * 0.30);
        foreach ($info as $i => $r) {
            $ry = $y + $i * 38;
            self::box($im, $x0, $ry, $colL, 36, $lightBlue, $line);
            self::text($im, $r[0], $x0 + 10, $ry + 24, 11, $navy, true);
            self::box($im, $x0 + $colL, $ry, $colV, 36, 'FFFFFF', $line);
            self::text($im, $r[1], $x0 + $colL + 10, $ry + 24, ($i === 1 ? 14 : 11), '111111', $i === 1, 'left', $colV - 20);
            $rx = $x0 + $colL + $colV;
            self::box($im, $rx, $ry, $colL, 36, $lightBlue, $line);
            self::text($im, $r[2], $rx + 10, $ry + 24, 11, $navy, true);
            $wRest = $x1 - ($rx + $colL);
            $fillStat = ($i === 1 && $stKunci === 'lunas') ? 'E8F5E9' : 'FFFFFF';
            self::box($im, $rx + $colL, $ry, $wRest, 36, $fillStat, $line);
            $colStat = ($i === 1) ? ($stKunci === 'lunas' ? '1B7A3D' : ($stKunci === 'belum_bayar' ? 'B3261E' : '8A5A00')) : '111111';
            $fsRight = ($i === 1) ? 13 : (mb_strlen((string)$r[3]) > 26 ? 9 : 11);
            self::text($im, $r[3], $rx + $colL + 10, $ry + 24, $fsRight, $colStat, $i === 1, 'left', $wRest - 20);
        }
        $y += $infoH + 4;

    }

    /** Kop halaman lanjutan: batang judul kecil + nomor invoice & nama customer. */
    private static function gKopLanjutan($im, array $K, int &$y): void
    {
        extract($K);
        self::box($im, $x0, $y, $x1 - $x0, 40, $navy);
        $judul = 'INVOICE ' . $inv['number'] . ' · ' . ($inv['customer']['invoice_name'] ?? '') . ' — lanjutan';
        self::text($im, mb_strtoupper($judul), $x0 + 14, $y + 26, 13, 'FFFFFF', true, 'left', $x1 - $x0 - 28);
        $y += 40 + 4;
    }

    /** Judul bagian: DETAIL BARANG | REKAP PEMBAYARAN. */
    private static function gSection($im, array $K, int &$y): void
    {
        extract($K);
        // ---- section header ----
        self::box($im, $x0, $y, $split - $x0, $secH, $navy);
        self::text($im, 'DETAIL BARANG', (int)(($x0 + $split) / 2), $y + 21, 12, 'FFFFFF', true, 'center');
        self::box($im, $split + 4, $y, $x1 - $split - 4, $secH, $navy);
        self::text($im, 'REKAP PEMBAYARAN', (int)(($split + 4 + $x1) / 2), $y + 21, 12, 'FFFFFF', true, 'center');
        $y += $secH;

    }

    /** Kepala tabel barang (+ kepala rekap pembayaran bila $kanan). */
    private static function gHead($im, array $K, int &$y, bool $kanan): void
    {
        extract($K);
        // ---- head tabel barang ----

        $th = [[$cNo,$wNo,'NO.','center']];
        if ($pakaiFoto) $th[] = [$cFoto,$wFoto,'FOTO','center'];
        $th[] = [$cItem,$wItem,'ITEM','left'];
        $th[] = [$cHarga,$wHarga,'HARGA SATUAN','right'];
        $th[] = [$cQty,$wQty,'QTY','center'];
        $th[] = [$cTot,$wTot,'TOTAL','right'];
        foreach ($th as [$cx,$cw,$lbl,$al]) {
            self::box($im, $cx, $y, $cw, $thH, $lightBlue, $line);
            $tx = $al === 'right' ? $cx + $cw - 8 : ($al === 'center' ? $cx + (int)($cw / 2) : $cx + 8);
            self::text($im, $lbl, $tx, $y + 20, 9, $navy, true, $al);
        }
        if ($kanan) {
            // head rekap
            foreach ([[$pc1,$pw1,'METODE','left'],[$pc2,$pw2,'JUMLAH','right'],[$pc3,$pw3,'KETERANGAN','left']] as [$cx,$cw,$lbl,$al]) {
                self::box($im, $cx, $y, $cw, $thH, $lightBlue, $line);
                $tx = $al === 'right' ? $cx + $cw - 8 : $cx + 8;
                self::text($im, $lbl, $tx, $y + 20, 9, $navy, true, $al);
            }
        }
        $y += $thH;

    }

    /** Baris barang nomor $dari .. $sampai-1, mulai dari y = $ty. */
    private static function gBaris($im, array $K, int $ty, int $dari, int $sampai): void
    {
        extract($K);
        // ---- baris barang ----
        if (!$items) {
            self::box($im, $x0, $ty, $split - $x0, $rowH, 'FFFFFF', $line);
            self::text($im, 'Belum ada barang pada invoice ini.', $x0 + 12, $ty + (int)($rowH / 2) + 5, 11, '888888');
        }
        $garisTeks = (int)($rowH / 2) + 5;   // posisi dasar teks agar selalu di tengah baris
        for ($i = $dari; $i < $sampai; $i++) {
            $it = $items[$i];
            $rz = $ty + ($i - $dari) * $rowH;
            $noUrut = (int)$nomor[$i];
            if (!empty($it['pemisah'])) {
                self::box($im, $cNo, $rz, $split - $cNo, $rowH, 'FFF1E8', $line);
                self::text($im, '— READY STOCK —', $cNo + 12, $rz + (int)($rowH / 2) + 5, 11, 'B25A12', true);
                self::text($im, 'Subtotal ' . Util::rp($it['sub']), $cTot + $wTot - 8, $rz + (int)($rowH / 2) + 5, 10, 'B25A12', true, 'right');
                continue;
            }
            $sel = [[$cNo,$wNo],[$cItem,$wItem],[$cHarga,$wHarga],[$cQty,$wQty],[$cTot,$wTot]];
            if ($pakaiFoto) $sel[] = [$cFoto,$wFoto];
            foreach ($sel as [$cx,$cw]) {
                self::box($im, $cx, $rz, $cw, $rowH, ($noUrut % 2 ? 'FFFFFF' : 'F7FAFE'), $line);
            }
            self::text($im, (string)$noUrut, $cNo + (int)($wNo / 2), $rz + $garisTeks, 10, '333333', false, 'center');
            if ($pakaiFoto) self::thumb($im, $it['foto'], $cFoto + 5, $rz + 5, $rowH - 10);
            $namaY = ($pakaiFoto || in_array($it['stat'], ['kurang', 'tidak_ada'], true)) ? $rz + $garisTeks - 4 : $rz + $garisTeks;
            self::text($im, mb_strtoupper($it['nama']), $cItem + 8, $namaY, 11, '111111', false, 'left', $wItem - 16);
            if ($it['stat'] === 'kurang') {
                self::text($im, 'jumlah disesuaikan saat packing', $cItem + 8, $namaY + 13, 8, 'B26A00');
            }
            if ($it['stat'] === 'tidak_ada') {
                self::text($im, 'TIDAK TERSEDIA', $cItem + 8, $namaY + 13, 8, 'B3261E', true);
            }
            self::text($im, Util::rp($it['harga']), $cHarga + $wHarga - 8, $rz + $garisTeks, 10, '333333', false, 'right');
            self::text($im, (string)$it['qty'], $cQty + (int)($wQty / 2), $rz + $garisTeks, 10, '333333', false, 'center');
            self::text($im, Util::rp($it['sub']), $cTot + $wTot - 8, $rz + $garisTeks, 10, '111111', true, 'right');
        }

    }

    /** Rekap pembayaran (di sisi kanan tabel barang, halaman pertama). */
    private static function gBayar($im, array $K, int $ty): void
    {
        extract($K);
        // ---- baris rekap pembayaran ----
        if (!$pays) {
            self::box($im, $pc1, $ty, $pW, $payRowH, 'FFFFFF', $line);
            self::text($im, 'Belum ada pembayaran masuk', $pc1 + 8, $ty + 20, 9, '888888');
        }
        foreach ($pays as $i => $p) {
            $rz = $ty + $i * $payRowH;
            foreach ([[$pc1,$pw1],[$pc2,$pw2],[$pc3,$pw3]] as [$cx,$cw]) self::box($im, $cx, $rz, $cw, $payRowH, 'FFFFFF', $line);
            self::text($im, mb_strtoupper($p['method'] ?: 'BCA'), $pc1 + 8, $rz + 20, 9, '333333', false, 'left', $pw1 - 12);
            self::text($im, Util::rp($p['amount']), $pc2 + $pw2 - 8, $rz + 20, 9, '111111', false, 'right');
            $ket = trim(($p['kind'] === 'dp' ? 'DP' : Util::statusLabel($p['kind'])) . ' ' . Util::fmtDate($p['paid_at']));
            self::text($im, $ket, $pc3 + 8, $rz + 20, 8, '555555', false, 'left', $pw3 - 12);
        }

    }

    /** Ringkasan tagihan + metode pembayaran + catatan, mulai dari y = $y. */
    private static function gBawah($im, array $K, int $y): void
    {
        extract($K);
        // ---- ringkasan & metode pembayaran ----
        self::box($im, $x0, $y, $split - $x0, $secH, $navy);
        self::text($im, 'RINGKASAN TAGIHAN', (int)(($x0 + $split) / 2), $y + 21, 12, 'FFFFFF', true, 'center');
        self::box($im, $split + 4, $y, $x1 - $split - 4, $secH, $navy);
        self::text($im, 'METODE PEMBAYARAN', (int)(($split + 4 + $x1) / 2), $y + 21, 12, 'FFFFFF', true, 'center');
        $y += $secH;

        $rows = [
            ['SUBTOTAL',            (float)$inv['item_total'], false],
            ['BIAYA TAMBAHAN',      (float)$inv['extra_fee'], false],
            ['DISKON / PENGURANGAN',-(float)$inv['discount'], false],
            ...($adaVoucher ? [['DISKON VOUCHER', -(float)$inv['voucher_discount'], false]] : []),
            ['TAGIHAN SEBELUMNYA',  (float)$inv['prev_balance'], false],
            ['TOTAL INVOICE',       (float)$inv['total'], true],
            ['DP / PEMBAYARAN',     (float)$inv['paid'], false],
            ((float)$inv['balance'] < -0.5 ? ['KELEBIHAN BAYAR', -(float)$inv['balance'], true] : ['SISA TAGIHAN', (float)$inv['balance'], true]),
        ];
        $labW = (int)(($split - $x0) * 0.62);
        foreach ($rows as $i => [$lbl, $val, $strong]) {
            $rz = $y + $i * 32;
            self::box($im, $x0, $rz, $labW, 30, $strong ? $navy : $lightBlue, $line);
            self::text($im, $lbl, $x0 + 10, $rz + 20, 10, $strong ? 'FFFFFF' : $navy, true);
            self::box($im, $x0 + $labW, $rz, $split - $x0 - $labW, 30, 'FFFFFF', $line);
            $col = $strong ? (($lbl === 'SISA TAGIHAN' && $val <= 0) || $lbl === 'KELEBIHAN BAYAR' ? '1B7A3D' : '11244A') : '333333';
            self::text($im, Util::rp($val), $split - 10, $rz + 20, ($strong ? 12 : 10), $col, $strong, 'right');
        }

        // kotak bank + QRIS
        $bx = $split + 4; $bw = $x1 - $bx;
        self::box($im, $bx, $y, $bw, $payBoxH, 'FFFFFF', $navy);
        $half = (int)($bw * 0.56);
        self::text($im, mb_strtoupper(Settings::get('bank_name', 'BCA')), $bx + (int)($half / 2), $y + 44, 20, '11408E', true, 'center');
        self::text($im, mb_strtoupper(Settings::get('bank_holder', '')), $bx + (int)($half / 2), $y + 78, 12, '111111', true, 'center');
        self::text($im, Settings::get('bank_account', ''), $bx + (int)($half / 2), $y + 108, 15, '111111', true, 'center');
        self::text($im, 'Pembayaran hanya ke rekening resmi', $bx + (int)($half / 2), $y + 134, 8, '777777', false, 'center');
        imageline($im, $bx + $half, $y + 10, $bx + $half, $y + $payBoxH - 10, self::c($im, $line));
        $qris = Settings::get('qris_path');
        $qrisFile = $qris ? PUBLIC_PATH . '/' . ltrim($qris, '/') : '';
        $qs = $payBoxH - 40;
        self::thumb($im, $qrisFile, $bx + $half + (int)(($bw - $half - $qs) / 2), $y + 20, $qs);
        self::text($im, 'QRIS', $bx + $half + (int)(($bw - $half) / 2), $y + $payBoxH - 8, 9, '555555', false, 'center');

        $y += $bottomH + 8;

        // ---- catatan ----
        $li = 0; $maksBaris = 3;
        // v29: hadiah barang dari voucher (gratis, tidak mengubah angka di atas)
        $hadiah = array_values(array_filter(array_map(fn($h) => trim((string)$h['hadiah_nama']), $inv['hadiah'] ?? [])));
        if ($hadiah) {
            self::text($im, mb_strimwidth('HADIAH GRATIS: ' . implode(', ', $hadiah), 0, 120, '…'), $x0, $y + 14, 9, '1B7A3D', true);
            $li = 1;
        }
        $note = Settings::get('invoice_notes');
        $wrap = wordwrap($note, 150, "\n", false);
        foreach (explode("\n", $wrap) as $ln) {
            if ($li >= $maksBaris) break;
            self::text($im, $ln, $x0, $y + 14 + $li * 15, 8, '666666');
            $li++;
        }
        if ((int)$inv['version'] > 1) {
            self::text($im, 'Invoice revisi ke-' . ((int)$inv['version'] - 1) . ' (versi ' . $inv['version'] . ')', $x1, $y + 14, 9, 'B26A00', true, 'right');
        }

    }

    /** "Halaman 2 dari 5" di dasar halaman. */
    private static function gNomorHalaman($im, int $hal, int $dari): void
    {
        self::text($im, 'Halaman ' . $hal . ' dari ' . $dari, (int)(self::W / 2), self::HALAMAN_H - 12, 9, '777777', false, 'center');
    }
}
