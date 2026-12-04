<?php
/**
 * QrisImport — membaca Laporan Merchant QRIS BCA lalu memasukkannya
 * sebagai mutasi masuk, sejajar dengan mutasi KlikBCA.
 *
 * Kenapa tidak dipatok ke satu susunan kolom: laporan merchant BCA berubah-ubah
 * susunannya (kadang ada kolom MDR/settlement, kadang tidak; nama kolom kadang
 * Indonesia kadang Inggris). Karena itu kolom dikenali dari JUDULNYA, bukan dari
 * urutannya — laporan yang susunannya bergeser tetap terbaca.
 *
 * Nominal yang dipakai adalah nominal TRANSAKSI (yang dibayar customer), bukan
 * nominal settlement, karena angka itulah yang harus cocok dengan tagihan invoice.
 * Potongan MDR dicatat di keterangan supaya selisih ke rekening tetap bisa ditelusuri.
 */
class QrisImport
{
    /** Kata kunci judul kolom -> peran kolom. Dicocokkan longgar (mengandung). */
    private const JUDUL = [
        'tanggal'   => ['tanggal transaksi', 'transaction date', 'tgl transaksi', 'tanggal', 'date'],
        'waktu'     => ['waktu transaksi', 'transaction time', 'waktu', 'time', 'jam'],
        'nominal'   => ['nominal transaksi', 'transaction amount', 'jumlah transaksi', 'gross amount',
                        'amount', 'nominal', 'jumlah', 'nilai transaksi'],
        'mdr'       => ['mdr', 'fee', 'biaya', 'merchant discount'],
        'settle'    => ['settlement', 'nominal settlement', 'net amount', 'netto', 'diterima'],
        'ref'       => ['no. referensi', 'no referensi', 'nomor referensi', 'reference', 'rrn', 'trx id',
                        'transaction id', 'no. transaksi', 'invoice number'],
        'pelanggan' => ['nama pelanggan', 'customer name', 'nama customer', 'nama pembeli', 'payer', 'nama konsumen'],
        'issuer'    => ['issuer', 'penerbit', 'sumber dana', 'nama issuer', 'bank issuer', 'acquirer', 'payment type'],
        'terminal'  => ['terminal id', 'terminal', 'tid', 'nmid', 'merchant pan'],
        'status'    => ['status', 'keterangan status'],
        'reversal'  => ['reversal'],
        'merchant'  => ['nama merchant', 'merchant name', 'merchant'],
    ];

    /** Status yang berarti uang benar-benar masuk. */
    private const STATUS_SUKSES = ['success', 'successful', 'successfully', 'sukses', 'berhasil', 'settled', 'settlement', 'approved', 'paid', 'done', 'ok', 'selesai', 'completed', 'complete', 'lunas'];

    /**
     * Baca berkas laporan QRIS (.xlsx / .csv / .txt).
     * @return array{account:string,rows:array,warnings:array,judul:array}
     */
    public static function parseFile(string $path, string $namaAsli = ''): array
    {
        $ext = strtolower(pathinfo($namaAsli ?: $path, PATHINFO_EXTENSION));
        $baris = ($ext === 'csv' || $ext === 'txt') ? self::barisCsv($path) : XlsxReader::baris($path);
        return self::dariBaris($baris, $namaAsli);
    }

    private static function barisCsv(string $path): array
    {
        $isi = (string)file_get_contents($path);
        if (!mb_check_encoding($isi, 'UTF-8')) $isi = mb_convert_encoding($isi, 'UTF-8', 'ISO-8859-1');
        // laporan Indonesia kadang memakai titik koma sebagai pemisah
        $pemisah = substr_count($isi, ';') > substr_count($isi, ',') ? ';' : ',';
        $out = [];
        foreach (preg_split("/\r\n|\n|\r/", $isi) as $garis) {
            if (trim($garis) === '') { $out[] = []; continue; }
            $out[] = array_map(fn($x) => trim((string)$x), Util::csvLine($garis, $pemisah));
        }
        return $out;
    }

    /** Inti: cari baris judul, petakan kolom, lalu ubah tiap baris jadi transaksi. */
    public static function dariBaris(array $baris, string $namaAsli = ''): array
    {
        $warn = [];
        [$idxJudul, $peta] = self::cariJudul($baris);
        if ($idxJudul < 0) {
            return ['account' => 'QRIS', 'rows' => [], 'judul' => [], 'warnings' => [
                'Baris judul kolom tidak ditemukan. Pastikan berkas yang diunggah adalah Laporan Merchant QRIS '
                . 'dari BCA (judul kolom seperti "Tanggal Transaksi" dan "Nominal Transaksi" masih utuh, '
                . 'tidak dihapus atau diubah).',
            ]];
        }
        if (!isset($peta['tanggal']) || !isset($peta['nominal'])) {
            $adaJudul = array_values(array_filter(array_map('strval', $baris[$idxJudul] ?? [])));
            return ['account' => 'QRIS', 'rows' => [], 'judul' => $adaJudul, 'warnings' => [
                'Kolom tanggal dan/atau nominal transaksi tidak dikenali. Judul kolom yang terbaca: '
                . implode(' · ', $adaJudul) . '. Kirimkan contoh berkasnya supaya nama kolom ini bisa ditambahkan.',
            ]];
        }

        $merchant = self::nilaiMerchant($baris, $peta, $idxJudul);
        $akun = 'QRIS' . ($merchant !== '' ? ' ' . mb_substr($merchant, 0, 40) : '');

        $rows = []; $dilewati = 0; $gagalTanggal = 0;
        for ($i = $idxJudul + 1; $i < count($baris); $i++) {
            $r = $baris[$i];
            if (!is_array($r) || !array_filter($r, fn($x) => trim((string)$x) !== '')) continue;

            $ambil = fn(string $k) => isset($peta[$k]) ? trim((string)($r[$peta[$k]] ?? '')) : '';

            // baris ringkasan di kaki laporan ("TOTAL", "Grand Total", "Subtotal Amount", "Total Amount", "Subtotal Frequency") bukan transaksi.
            // Laporan BCA menaruh label ini di kolom tengah (bukan kolom pertama), jadi seluruh sel baris diperiksa.
            $ringkasan = false;
            foreach ($r as $sel) {
                if (preg_match('/^(sub ?total|total|grand total|jumlah total)\b/u', mb_strtolower(trim((string)$sel)))) { $ringkasan = true; break; }
            }
            if ($ringkasan) continue;

            $nominal = Util::parseNum($ambil('nominal'));
            if ($nominal <= 0) continue;

            $tanggal = self::tanggal($ambil('tanggal'));
            if ($tanggal === '') { $gagalTanggal++; continue; }

            $status = mb_strtolower($ambil('status'));
            if ($status !== '' && !self::sukses($status)) { $dilewati++; continue; }
            // kolom "Reversal" terisi (Y / 1 / Reversal / Reversed) = transaksi dibalik, uangnya tidak jadi masuk
            $rev = mb_strtolower($ambil('reversal'));
            if ($rev !== '' && !in_array($rev, ['0', 'n', 'no', 'false', 'tidak', '-', 'none', 'null', '0.00'], true)) { $dilewati++; continue; }

            $rows[] = self::bangunBaris($akun, $tanggal, [
                'waktu'     => $ambil('waktu'),
                'ref'       => $ambil('ref'),
                'pelanggan' => $ambil('pelanggan'),
                'issuer'    => $ambil('issuer'),
                'terminal'  => $ambil('terminal'),
                'mdr'       => Util::parseNum($ambil('mdr')),
                'settle'    => Util::parseNum($ambil('settle')),
                'status'    => $ambil('status'),
            ], $nominal, implode(',', array_map('strval', $r)));
        }

        if ($dilewati) $warn[] = $dilewati . ' baris dilewati karena statusnya bukan transaksi berhasil '
            . '(mis. gagal, dibatalkan, atau reversal) — uangnya memang tidak masuk.';
        if ($gagalTanggal) $warn[] = $gagalTanggal . ' baris dilewati karena tanggalnya tidak terbaca.';
        if (!$rows) $warn[] = 'Tidak ada transaksi berhasil yang terbaca dari berkas ini.';
        if (!isset($peta['pelanggan'])) $warn[] = 'Laporan ini tidak memuat kolom nama pelanggan, '
            . 'jadi pencocokan ke customer harus dipilih manual (nomor referensi tetap tersimpan sebagai penanda).';

        return ['account' => $akun, 'rows' => $rows, 'judul' => array_keys($peta), 'warnings' => $warn];
    }

    /** Cari baris yang paling mirip baris judul kolom (dalam 30 baris pertama). */
    private static function cariJudul(array $baris): array
    {
        $terbaik = -1; $petaTerbaik = []; $skorTerbaik = 0;
        $batas = min(count($baris), 30);
        for ($i = 0; $i < $batas; $i++) {
            $peta = self::petakan((array)$baris[$i]);
            $skor = count($peta);
            // baris judul harus setidaknya memuat tanggal + nominal
            if ($skor > $skorTerbaik && isset($peta['tanggal']) && isset($peta['nominal'])) {
                $skorTerbaik = $skor; $terbaik = $i; $petaTerbaik = $peta;
            }
        }
        return [$terbaik, $petaTerbaik];
    }

    /** Cocokkan tiap sel judul ke peran kolom. Yang paling spesifik menang. */
    private static function petakan(array $baris): array
    {
        $peta = [];
        foreach ($baris as $kolom => $sel) {
            $t = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$sel)));
            if ($t === '') continue;
            $cocok = [];   // peran => panjang kata kunci terpanjang yang cocok pada sel ini
            foreach (self::JUDUL as $peran => $kunci) {
                foreach ($kunci as $k) {
                    if (str_contains($t, $k) && mb_strlen($k) > ($cocok[$peran] ?? 0)) $cocok[$peran] = mb_strlen($k);
                }
            }
            // "MDR Amount" / "Fee Amount" adalah kolom potongan, bukan nominal transaksi: peran potongan/settlement menang atas "nominal"
            if (isset($cocok['nominal']) && (isset($cocok['mdr']) || isset($cocok['settle']))) unset($cocok['nominal']);
            $peranTerpilih = ''; $panjangTerpilih = 0;
            foreach ($cocok as $peran => $len) if ($len > $panjangTerpilih) { $peranTerpilih = $peran; $panjangTerpilih = $len; }
            if ($peranTerpilih !== '' && !isset($peta[$peranTerpilih])) $peta[$peranTerpilih] = (int)$kolom;
        }
        return $peta;
    }

    private static function nilaiMerchant(array $baris, array $peta, int $idxJudul): string
    {
        // dari kolom merchant pada baris pertama data
        if (isset($peta['merchant'])) {
            for ($i = $idxJudul + 1; $i < min(count($baris), $idxJudul + 6); $i++) {
                $v = trim((string)($baris[$i][$peta['merchant']] ?? ''));
                if ($v !== '') return $v;
            }
        }
        // atau dari kepala laporan ("Merchant : NAMA")
        for ($i = 0; $i < min(count($baris), $idxJudul); $i++) {
            foreach ((array)$baris[$i] as $k => $sel) {
                if (preg_match('/^\s*(nama\s+)?merchant\s*:?\s*$/i', (string)$sel)) {
                    $v = trim((string)($baris[$i][$k + 1] ?? ''));
                    if ($v !== '') return $v;
                }
            }
        }
        return '';
    }

    /** Kata yang menandakan transaksi TIDAK berhasil (dicek lebih dulu: "Tidak Berhasil", "Not Approved", "Gagal"…). */
    private const STATUS_GAGAL = ['tidak', 'bukan', 'belum', 'not', 'no', 'gagal', 'batal', 'cancel', 'canceled', 'cancelled', 'fail', 'failed', 'failure',
        'expired', 'kedaluwarsa', 'ditolak', 'reject', 'rejected', 'declined', 'decline', 'pending', 'void', 'refund', 'refunded', 'reversed', 'reversal', 'error', 'unpaid'];

    /** Berhasil hanya bila ada kata sukses yang PERSIS (bukan potongan kata) dan tidak ada kata gagal. */
    private static function sukses(string $status): bool
    {
        $kata = preg_split('/[^a-z]+/', mb_strtolower(trim($status)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($kata as $k) if (in_array($k, self::STATUS_GAGAL, true)) return false;
        foreach ($kata as $k) if (in_array($k, self::STATUS_SUKSES, true)) return true;
        return false;
    }

    /** Terima 29/08/2026, 2026-08-29, 29-08-2026, dan 29 Aug 2026. */
    public static function tanggal(string $t): string
    {
        $t = trim($t);
        if ($t === '') return '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $t, $m)) return $m[1] . '-' . $m[2] . '-' . $m[3];
        if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{2,4})#', $t, $m)) {
            $th = strlen($m[3]) === 2 ? '20' . $m[3] : $m[3];
            return sprintf('%04d-%02d-%02d', (int)$th, (int)$m[2], (int)$m[1]);
        }
        $ts = strtotime($t);
        return $ts ? date('Y-m-d', $ts) : '';
    }

    private static function bangunBaris(string $akun, string $tanggal, array $d, float $nominal, string $mentah): array
    {
        $bagian = ['QRIS'];
        if ($d['issuer'] !== '')    $bagian[] = strtoupper($d['issuer']);
        if ($d['ref'] !== '')       $bagian[] = 'REF ' . $d['ref'];
        if ($d['waktu'] !== '')     $bagian[] = $d['waktu'];
        if ($d['pelanggan'] !== '') $bagian[] = $d['pelanggan'];
        $desc = implode(' · ', $bagian);

        $catatan = [];
        if ($d['mdr'] > 0)    $catatan[] = 'MDR ' . Util::rp($d['mdr']);
        if ($d['settle'] > 0) $catatan[] = 'masuk rekening ' . Util::rp($d['settle']);
        if ($d['terminal'] !== '') $catatan[] = 'terminal ' . $d['terminal'];

        // Sidik jari memakai nomor referensi bila ada: satu transaksi QRIS punya satu RRN,
        // jadi laporan yang diunggah dua kali tidak akan menggandakan data.
        // Nama merchant sengaja TIDAK ikut: laporan yang sama kadang diunduh dengan/tanpa
        // kolom merchant, dan kalau ikut dihitung, transaksi yang sama bisa masuk dua kali.
        $kunci = $d['ref'] !== ''
            ? strtolower('qris|ref|' . $d['ref'])
            : strtolower('qris|' . $tanggal . '|' . number_format($nominal, 2, '.', '') . '|' . $desc);

        return [
            'account'       => $akun,
            'tx_date'       => $tanggal,
            'description'   => $desc,
            'sender_name'   => $d['pelanggan'] !== '' ? $d['pelanggan'] : '',
            'berita'        => implode(' · ', $catatan),
            'amount'        => Util::idr($nominal),
            'direction'     => 'CR',
            'balance_after' => 0,
            'branch'        => 'QRIS',
            'ref'           => $d['ref'],
            'fingerprint'   => md5($kunci),
            'pending'       => false,
            'pending_key'   => '',
            'raw'           => $mentah,
        ];
    }

    /** Preview memakai logika yang sama dengan mutasi bank (tanda duplikat + saran customer). */
    public static function preview(array $parsed): array
    {
        return BcaImport::preview($parsed);
    }

    /** Simpan; memakai penyimpan yang sama supaya semua uang masuk berkumpul di satu tempat. */
    public static function commit(array $rows, string $filename, string $fileHash = ''): array
    {
        return BcaImport::commit($rows, $filename, $fileHash, 'qris_bca');
    }
}
