<?php
/**
 * BulkParser — membaca tempelan Google Sheets / Excel (dipisah TAB) menjadi baris order.
 *
 * Kenapa dibuat khusus: salinan dari Sheets bukan sekadar "baris dipisah tab".
 *  - Sel yang berisi tanda kutip / enter dibungkus tanda kutip ("...""...") dan bisa memanjang beberapa baris.
 *  - Sel kosong di depan (kolom NAMA kosong) tidak boleh dibuang, kalau tidak seluruh kolom bergeser.
 *  - Sheets sering punya kolom TOTAL (harga x qty). Kolom itu dipakai sebagai PEMERIKSA, bukan disimpan
 *    sebagai catatan, dan bila tidak cocok dengan harga x qty barisnya ditandai untuk dicek admin.
 *  - Baris judul kolom dikenali dari namanya (Nama, Barang, Harga, Qty, ...), urutan kolom boleh berbeda.
 *
 * Setiap baris hasil berisi: nama, barang, qty, harga, sumber, catatan, raw, baris_asal, dan
 *   total_sheet (nilai kolom total di Sheets bila ada), cek[] (hal serius yang harus dilihat admin),
 *   info[] (catatan ringan), nama_saran (nama baris di atasnya bila nama kosong).
 */
class BulkParser
{
    private const KOLOM = [
        'nama'    => ['nama', 'nama customer', 'customer', 'cust', 'pembeli', 'nama pembeli', 'nama cust', 'username', 'akun', 'buyer'],
        'barang'  => ['barang', 'nama barang', 'item', 'produk', 'nama produk', 'pesanan', 'order', 'deskripsi', 'nama item', 'detail', 'list'],
        'harga'   => ['harga', 'harga satuan', 'price', 'hrg', 'harga pcs', 'harga per pcs', 'harga satuan rp', 'harga rp'],
        'qty'     => ['qty', 'jumlah', 'jml', 'quantity', 'pcs', 'banyak', 'jumlah barang', 'kuantitas'],
        'sumber'  => ['sumber', 'source', 'asal', 'platform', 'channel', 'dari'],
        'catatan' => ['catatan', 'keterangan', 'note', 'notes', 'ket', 'memo', 'size', 'varian'],
        'total'   => ['total', 'subtotal', 'sub total', 'total harga', 'jumlah harga', 'total rp', 'amount', 'nominal'],
    ];
    private const BARIS_JUMLAH = ['total', 'grand total', 'jumlah', 'subtotal', 'sub total', 'total keseluruhan'];

    /** Rapikan teks mentah: BOM, spasi tak terputus (NBSP), karakter lebar nol, akhir baris Windows/Mac. */
    public static function bersihTeks(string $t): string
    {
        $t = str_replace(["\xEF\xBB\xBF", "\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D", "\xEF\xBB\xBF"], ['', ' ', '', '', '', ''], $t);
        return str_replace(["\r\n", "\r"], "\n", $t);
    }

    /**
     * Pecah teks TAB jadi baris-baris sel, sesuai aturan salinan Google Sheets / Excel:
     * sel yang diawali tanda kutip berlaku sampai tanda kutip penutup (yang diikuti TAB / enter / akhir teks),
     * "" di dalamnya berarti satu tanda kutip. Tanda kutip yang bukan di awal sel dianggap huruf biasa.
     *
     * @return array<int,array<int,string>>
     */
    public static function sel(string $teks): array
    {
        $n = strlen($teks);
        $rows = []; $row = []; $cell = ''; $awal = true; $i = 0;
        while ($i < $n) {
            $ch = $teks[$i];
            if ($awal && $ch === '"') {
                $j = $i + 1; $buf = ''; $tutup = false;
                while ($j < $n) {
                    if ($teks[$j] === '"') {
                        if ($j + 1 < $n && $teks[$j + 1] === '"') { $buf .= '"'; $j += 2; continue; }
                        if ($j + 1 >= $n || $teks[$j + 1] === "\t" || $teks[$j + 1] === "\n") { $tutup = true; }
                        break;      // tanda kutip tunggal di tengah sel = bukan format Sheets → jangan nekat mencari penutup lain
                    }
                    $buf .= $teks[$j]; $j++;
                }
                if ($tutup) { $cell = $buf; $i = $j + 1; $awal = false; continue; }
            }
            if ($ch === "\t") { $row[] = $cell; $cell = ''; $awal = true; $i++; continue; }
            if ($ch === "\n") { $row[] = $cell; $rows[] = $row; $row = []; $cell = ''; $awal = true; $i++; continue; }
            $cell .= $ch; $awal = false; $i++;
        }
        $row[] = $cell;
        if (count($row) > 1 || trim($row[0]) !== '') $rows[] = $row;
        return $rows;
    }

    private static function bersih(string $c): string
    {
        $c = preg_replace('/\s*\n\s*/u', ' ', $c);
        return trim(preg_replace('/[ \t]{2,}/u', ' ', (string)$c));
    }

    private static function normHeader(string $c): string
    {
        $c = mb_strtolower(trim($c));
        $c = preg_replace('/[^a-z0-9 ]+/u', ' ', $c);
        return trim(preg_replace('/\s+/', ' ', (string)$c));
    }

    /** Nominal "polos": 259000, 259.000, 1,250,000, Rp 259.000 (bukan 5k / 2jt, bukan teks). */
    private static function angkaPolos(string $c): bool
    {
        $c = trim(preg_replace('/^rp\.?\s*/iu', '', trim($c)));
        return $c !== '' && (bool)preg_match('/^\d[\d.,]*$/', $c);
    }

    /**
     * Pemetaan nama kolom dari baris judul, atau null bila baris itu bukan judul.
     * @return array{peta:array<string,int>,abaikan:string[]}|null
     */
    public static function petaJudul(array $sel): ?array
    {
        $peta = []; $abaikan = [];
        foreach ($sel as $i => $c) {
            if ($c === '') continue;
            if (self::angkaPolos($c)) return null;             // ada angka → ini data, bukan judul
            $h = self::normHeader($c);
            $ketemu = null;
            foreach (self::KOLOM as $f => $daftar) if (in_array($h, $daftar, true)) { $ketemu = $f; break; }
            if ($ketemu !== null && !isset($peta[$ketemu])) $peta[$ketemu] = $i;
            else $abaikan[] = $c;
        }
        if (count($peta) < 2 || !isset($peta['nama']) || !(isset($peta['barang']) || isset($peta['harga']))) return null;
        return ['peta' => $peta, 'abaikan' => $abaikan];
    }

    /** Apakah daftar sel ini terlihat seperti baris judul (dipakai tabel isian Excel). */
    public static function barisJudul(array $sel): bool
    {
        return self::petaJudul(array_map(fn($x) => trim((string)$x), $sel)) !== null;
    }

    /** Baca qty dari sel: "2", "2 pcs", "x2", "2,0", "25.000" (=25000, nanti ketahuan tertukar dengan harga). null = kosong, false = bukan angka. */
    private static function bacaQty(string $t)
    {
        $t = mb_strtolower(trim($t));
        if ($t === '') return null;
        $t = trim(preg_replace('/\b(pcs|pc|buah|bh|biji|unit|ea|pack|set)\b|^x\s*|\s*x$/u', '', $t));
        if ($t === '') return false;
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $t)) return (int)str_replace(['.', ','], '', $t);   // 25.000
        if (preg_match('/^\d+([.,]0{1,2})?$/', $t)) return (int)$t;                                  // 2 / 2,0 / 2.00
        return false;
    }

    /**
     * Tempelan TAB (Sheets/Excel) → baris order.
     * @return array{rows:array,meta:array}
     */
    public static function baca(string $teks): array
    {
        $semua = self::sel($teks);
        $baris = []; $no = 0;
        foreach ($semua as $r) {
            $no++;
            $r = array_map(fn($c) => self::bersih((string)$c), $r);
            if (!array_filter($r, fn($c) => $c !== '')) continue;
            $baris[] = ['no' => $no, 'sel' => $r];
        }
        $meta = ['mode' => 'sheets', 'judul' => false, 'kolom' => [], 'abaikan' => [], 'dilewati' => [], 'baris_baca' => 0];
        $peta = null;
        if ($baris) {
            $j = self::petaJudul($baris[0]['sel']);
            if ($j) { $peta = $j['peta']; $meta['judul'] = true; $meta['abaikan'] = $j['abaikan']; array_shift($baris); }
        }
        $otomatis = $peta === null;
        if ($otomatis) $peta = ['nama' => 0, 'barang' => 1, 'harga' => 2, 'qty' => 3, 'sumber' => 4, 'catatan' => 5];
        $meta['kolom'] = array_keys($peta);

        $rows = []; $prev = '';
        foreach ($baris as $b) {
            $r = self::dariSel($b['sel'], $peta, $otomatis, (int)$b['no'], $prev);
            if ($r === null) { $meta['dilewati'][] = ['no' => $b['no'], 'teks' => implode(' | ', array_filter($b['sel'], fn($c) => $c !== ''))]; continue; }
            if ($r['nama'] !== '') $prev = $r['nama'];
            $rows[] = $r;
        }
        $meta['baris_baca'] = count($rows);
        return ['rows' => $rows, 'meta' => $meta];
    }

    /** Satu baris sel → baris order (null = baris jumlah/total di Sheets yang sengaja dilewati). */
    public static function dariSel(array $sel, ?array $peta = null, ?bool $otomatis = null, int $no = 0, string $namaAtas = '', ?string $raw = null): ?array
    {
        if ($peta === null) { $peta = ['nama' => 0, 'barang' => 1, 'harga' => 2, 'qty' => 3, 'sumber' => 4, 'catatan' => 5]; $otomatis = true; }
        $sel = array_map(fn($c) => self::bersih((string)$c), $sel);
        $cek = []; $info = [];

        // sheet bernomor: kolom pertama angka kecil, lalu nama, barang, harga → geser satu kolom
        if ($otomatis && isset($sel[3]) && self::angkaPolos($sel[0]) && $sel[1] !== '' && !self::angkaPolos($sel[1])
            && $sel[2] !== '' && !self::angkaPolos($sel[2]) && self::angkaPolos($sel[3])) {
            array_shift($sel);
            $info[] = 'Kolom nomor di depan dilewati.';
        }
        $ambil = fn(string $f) => isset($peta[$f]) ? (string)($sel[$peta[$f]] ?? '') : '';
        $nama = $ambil('nama'); $barang = $ambil('barang'); $hargaT = $ambil('harga');
        $qtyT = $ambil('qty'); $sumber = $ambil('sumber'); $catatan = $ambil('catatan'); $totalT = $ambil('total');

        // baris "TOTAL" / baris angka saja di dasar Sheets (ikut terblok saat disalin) bukan order
        if ($barang === '') {
            $adaTeks = false;
            foreach ($sel as $c) if ($c !== '' && !self::angkaPolos($c)) { $adaTeks = true; break; }
            if (in_array(self::normHeader($nama), self::BARIS_JUMLAH, true) || !$adaTeks) return null;
        }
        if ($otomatis && count(array_filter(array_slice($sel, 6), fn($c) => $c !== '')) > 0) {
            $info[] = 'Isi kolom ke-7 dan seterusnya tidak dipakai.';
        }

        $harga = $hargaT === '' ? 0.0 : Util::parseHarga($hargaT);
        if ($harga < 0) $harga = 0.0;
        $qty = self::bacaQty($qtyT);
        if ($qty === false) {
            $cek[] = 'Qty "' . $qtyT . '" bukan angka — dianggap 1, teksnya dipindah ke catatan.';
            $catatan = trim($catatan . ' ' . $qtyT);
            $qty = 1;
        } elseif ($qty === null) {
            $qty = 1;
        }
        // qty "0" padahal harga terisi kecil: kolom harga dan qty tertukar (mis. item gratis ditulis qty 1, harga 0)
        if ($otomatis && $qty === 0 && $harga > 0 && $harga <= 999) {
            [$harga, $qty] = [0.0, (int)$harga];
            $cek[] = 'Kolom harga dan qty tampak tertukar (qty tertulis 0) — sudah dibalik, harga jadi 0.';
        }
        if ($qty < 1) $qty = 1;

        // kolom TOTAL: dari judul kolom, atau (tanpa judul) angka di kolom sumber/catatan yang cocok dengan harga x qty
        $total = null;
        if (isset($peta['total'])) {
            if ($totalT !== '' && self::angkaPolos($totalT)) $total = Util::parseHarga($totalT);
        } elseif ($otomatis) {
            foreach (['catatan', 'sumber'] as $nm) {
                $v = $nm === 'catatan' ? $catatan : $sumber;
                if ($v === '' || !self::angkaPolos($v)) continue;
                $angka = Util::parseHarga($v);
                if (abs($angka - $harga * $qty) < 0.5 || $angka >= 1000) {
                    $total = $angka;
                    if ($nm === 'catatan') $catatan = ''; else $sumber = '';
                    break;
                }
            }
        }

        // harga/qty tertukar (urutan kolom bebas, tanpa judul): angka yang besar = harga satuan
        if ($otomatis && $harga > 0 && $qty >= 100 && $harga < $qty) {
            [$harga, $qty] = [(float)$qty, (int)$harga];
            $cek[] = 'Harga dan qty tampak tertukar (qty ' . $harga . ' lebih besar dari harga) — sudah dibalik. Pastikan benar.';
        }

        // harga kosong tapi menempel di nama barang ("KAOS 25000 x2")
        if ($harga <= 0 && $barang !== '') {
            [$b2, $h2, $q2] = OrderRepo::pisahAngka($barang);
            if ($h2 > 0) {
                $barang = $b2; $harga = $h2;
                if ($qtyT === '') $qty = max(1, $q2);
                $info[] = 'Harga dibaca dari nama barang.';
            }
        }

        if ($qty > 999) $cek[] = 'Qty ' . $qty . ' sangat besar — pastikan bukan ukuran/nomor barang atau harga yang salah kolom.';

        // total dari Sheets = pemeriksa harga x qty
        if ($total !== null && $total > 0) {
            $hitung = $harga * $qty;
            if ($harga <= 0 && fmod($total, (float)$qty) == 0.0) {
                $harga = $total / $qty;
                $info[] = 'Harga dihitung dari total Sheets (' . Util::rp($total) . ' ÷ ' . $qty . ').';
            } elseif (abs($hitung - $total) > 0.5) {
                $saran = '';
                if ($harga > 0 && fmod($total, $harga) == 0.0 && $total / $harga >= 1 && $total / $harga <= 999) {
                    $saran = ' Kemungkinan qty-nya ' . (int)($total / $harga) . '.';
                }
                $cek[] = 'Total di Sheets ' . Util::rp($total) . ' tidak sama dengan harga × qty (' . Util::rp($hitung) . ').' . $saran;
            }
        }

        return [
            'nama' => $nama, 'barang' => $barang, 'qty' => (int)$qty, 'harga' => Util::idr($harga),
            'sumber' => $sumber, 'catatan' => $catatan,
            'raw' => $raw ?? implode(' | ', array_filter($sel, fn($c) => $c !== '')),
            'baris_asal' => $no, 'total_sheet' => $total, 'cek' => $cek, 'info' => $info,
            'nama_saran' => ($nama === '' && $namaAtas !== '') ? $namaAtas : null,
        ];
    }
}
