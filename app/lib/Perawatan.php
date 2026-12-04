<?php
/**
 * Perawatan - menjaga sistem tetap ringan walau dipakai bertahun-tahun.
 *
 * Yang menumpuk seiring waktu ada dua: baris di database dan berkas di disk.
 * Kelas ini mengukur keduanya dan menyediakan pembersihan yang aman —
 * tidak ada data transaksi yang dihapus, hanya berkas turunan (gambar/PDF invoice
 * versi lama, file ekspor, backup lama) dan catatan audit yang sudah sangat tua.
 */
class Perawatan
{
    /** Berapa lama berkas & catatan disimpan sebelum boleh dibersihkan (hari). */
    public const UMUR = [
        'invoice_lama' => 60,    // gambar/PDF invoice versi lama (yang terbaru selalu disimpan)
        'ekspor'       => 90,    // file CSV J&T
        'backup'       => 180,   // hasil backup database
        'audit'        => 540,   // catatan audit (± 18 bulan)
        'pesan'        => 365,   // pesan portal yang sudah selesai
    ];

    /** Ringkasan ukuran database & berkas, untuk ditampilkan di halaman pengaturan. */
    public static function ringkas(): array
    {
        $tabel = [];
        foreach (['orders' => 'Order', 'invoices' => 'Invoice', 'customers' => 'Customer',
                  'payments' => 'Pembayaran', 'bank_transactions' => 'Mutasi bank',
                  'expenses' => 'Pengeluaran', 'shipments' => 'Pengiriman',
                  'notifications' => 'Pesan portal', 'audit_log' => 'Audit log'] as $t => $label) {
            if (!Db::tableExists($t)) continue;
            $tabel[$t] = ['label' => $label, 'baris' => (int)Db::val('SELECT COUNT(*) FROM ' . Db::q($t), [], 0)];
        }

        return [
            'tabel'      => $tabel,
            'db_bytes'   => self::ukuranDatabase(),
            'db_jenis'   => Db::isMysql() ? 'MySQL / MariaDB' : 'SQLite',
            'folder'     => [
                'Gambar & PDF invoice' => self::ukuranFolder(PUBLIC_PATH . '/uploads/invoices'),
                'Foto barang'          => self::ukuranFolder(PUBLIC_PATH . '/uploads/items'),
                'Bukti transfer'       => self::ukuranFolder(PUBLIC_PATH . '/uploads/receipts'),
                'File ekspor J&T'      => self::ukuranFolder(STORAGE_PATH . '/exports'),
                'Backup database'      => self::ukuranFolder(STORAGE_PATH . '/backups'),
            ],
            'bisa_dibersihkan' => self::hitungCalon(),
        ];
    }

    /** Perkiraan apa saja yang akan dibersihkan bila tombol ditekan (tanpa menghapus apa pun). */
    public static function hitungCalon(): array
    {
        return [
            'invoice_lama' => count(self::berkasInvoiceLama()),
            'ekspor'       => count(self::berkasTua(STORAGE_PATH . '/exports', self::UMUR['ekspor'])),
            'backup'       => count(self::berkasTua(STORAGE_PATH . '/backups', self::UMUR['backup'])),
            'audit'        => (int)Db::val('SELECT COUNT(*) FROM audit_log WHERE created_at < ?', [self::batas('audit')], 0),
            'pesan'        => Db::tableExists('notifications')
                ? (int)Db::val("SELECT COUNT(*) FROM notifications WHERE status = 'selesai' AND created_at < ?", [self::batas('pesan')], 0) : 0,
        ];
    }

    /** Jalankan pembersihan. $bagian = daftar kunci pada UMUR. */
    public static function bersihkan(array $bagian): array
    {
        $hasil = ['berkas' => 0, 'bytes' => 0, 'baris' => 0, 'pesan' => []];

        if (in_array('invoice_lama', $bagian, true)) {
            [$n, $b] = self::hapusBerkas(self::berkasInvoiceLama());
            $hasil['berkas'] += $n; $hasil['bytes'] += $b;
            $hasil['pesan'][] = $n . ' berkas invoice versi lama dihapus (versi terbaru tiap invoice tetap disimpan)';
        }
        if (in_array('ekspor', $bagian, true)) {
            [$n, $b] = self::hapusBerkas(self::berkasTua(STORAGE_PATH . '/exports', self::UMUR['ekspor']));
            $hasil['berkas'] += $n; $hasil['bytes'] += $b;
            $hasil['pesan'][] = $n . ' file ekspor J&T lebih dari ' . self::UMUR['ekspor'] . ' hari dihapus';
        }
        if (in_array('backup', $bagian, true)) {
            [$n, $b] = self::hapusBerkas(self::berkasTua(STORAGE_PATH . '/backups', self::UMUR['backup']));
            $hasil['berkas'] += $n; $hasil['bytes'] += $b;
            $hasil['pesan'][] = $n . ' berkas backup lebih dari ' . self::UMUR['backup'] . ' hari dihapus';
        }
        if (in_array('audit', $bagian, true)) {
            $n = (int)Db::val('SELECT COUNT(*) FROM audit_log WHERE created_at < ?', [self::batas('audit')], 0);
            Db::run('DELETE FROM audit_log WHERE created_at < ?', [self::batas('audit')]);
            $hasil['baris'] += $n;
            $hasil['pesan'][] = $n . ' catatan audit lebih dari ' . self::UMUR['audit'] . ' hari diringkas';
        }
        if (in_array('pesan', $bagian, true) && Db::tableExists('notifications')) {
            $n = (int)Db::val("SELECT COUNT(*) FROM notifications WHERE status = 'selesai' AND created_at < ?", [self::batas('pesan')], 0);
            Db::run("DELETE FROM notifications WHERE status = 'selesai' AND created_at < ?", [self::batas('pesan')]);
            $hasil['baris'] += $n;
            $hasil['pesan'][] = $n . ' pesan portal yang sudah selesai dan berumur lebih dari setahun dihapus';
        }
        if (in_array('optimalkan', $bagian, true)) {
            self::optimalkan();
            $hasil['pesan'][] = 'Database dipadatkan & statistik indeks diperbarui';
        }

        Audit::log('perawatan', 'sistem', 0, null, $hasil, implode('; ', $hasil['pesan']));
        return $hasil;
    }

    /**
     * Hapus berkas turunan milik versi invoice yang sudah tidak dipakai.
     * Berkas versi terakhir tiap invoice selalu dipertahankan, begitu pula
     * berkas yang masih baru (di bawah batas umur) supaya link yang baru dikirim
     * ke customer tidak mati.
     */
    private static function berkasInvoiceLama(): array
    {
        $dir = PUBLIC_PATH . '/uploads/invoices';
        if (!is_dir($dir)) return [];

        $dipakai = [];
        foreach (Db::all('SELECT png_path, pdf_path, halaman FROM invoices WHERE png_path <> :k OR pdf_path <> :k2', ['k' => '', 'k2' => '']) as $r) {
            // v1.9.2: halaman gambar invoice panjang ikut dilindungi
            $hal = json_decode((string)($r['halaman'] ?? ''), true);
            foreach ((array)$hal as $hp) {
                $nm = basename((string)$hp);
                $dipakai[$nm] = true;
                $dipakai[preg_replace('/\.png$/', '.jpg', $nm)] = true;
            }
            foreach (['png_path', 'pdf_path'] as $kol) {
                if (!empty($r[$kol])) {
                    $nama = basename((string)$r[$kol]);
                    $dipakai[$nama] = true;
                    // .jpg dipakai sebagai sumber PDF & unduhan
                    $dipakai[preg_replace('/\.(png|pdf)$/', '.jpg', $nama)] = true;
                }
            }
        }

        $batas = time() - self::UMUR['invoice_lama'] * 86400;
        $calon = [];
        foreach ((array)glob($dir . '/*.{png,jpg,pdf}', GLOB_BRACE) as $f) {
            if (isset($dipakai[basename($f)])) continue;   // masih ditunjuk invoice
            if (filemtime($f) > $batas) continue;           // masih baru
            $calon[] = $f;
        }
        return $calon;
    }

    private static function berkasTua(string $dir, int $hari): array
    {
        if (!is_dir($dir)) return [];
        $batas = time() - $hari * 86400;
        $out = [];
        foreach ((array)glob($dir . '/*') as $f) {
            if (!is_file($f) || basename($f) === '.gitkeep') continue;
            if (filemtime($f) <= $batas) $out[] = $f;
        }
        return $out;
    }

    private static function hapusBerkas(array $files): array
    {
        $n = 0; $bytes = 0;
        foreach ($files as $f) {
            $s = @filesize($f);
            if (@unlink($f)) { $n++; $bytes += (int)$s; }
        }
        return [$n, $bytes];
    }

    /** Padatkan database & segarkan statistik indeks. */
    public static function optimalkan(): void
    {
        if (Db::isMysql()) {
            foreach (array_keys(Schema::tables()) as $t) {
                if (!Db::tableExists($t)) continue;
                try { Db::pdo()->exec('OPTIMIZE TABLE ' . Db::q($t)); } catch (Throwable $e) {}
            }
        } else {
            try { Db::pdo()->exec('ANALYZE'); } catch (Throwable $e) {}
            try { Db::pdo()->exec('VACUUM'); } catch (Throwable $e) {}
        }
    }

    /** Hapus berkas milik versi invoice sebelumnya begitu versi baru dibuat. */
    public static function bersihkanVersiLama(string $nomorInvoice, int $versiBaru, array $simpan = []): int
    {
        $dir = PUBLIC_PATH . '/uploads/invoices';
        if (!is_dir($dir)) return 0;
        $slug = preg_replace('/[^A-Za-z0-9_-]/', '', $nomorInvoice);
        $n = 0;
        foreach ((array)glob($dir . '/' . $slug . '-v*.{png,jpg,pdf}', GLOB_BRACE) as $f) {
            if (in_array(basename($f), $simpan, true)) continue;
            // versi lama, atau berkas versi yang sama dari pembuatan sebelumnya (nama lama tanpa kode acak)
            if (preg_match('/-v(\d+)(?:-[a-f0-9]+)?\.[a-z]+$/', basename($f), $m)
                && ((int)$m[1] < $versiBaru || ($simpan && (int)$m[1] === $versiBaru))) {
                if (@unlink($f)) $n++;
            }
        }
        return $n;
    }

    private static function batas(string $kunci): string
    {
        return date('Y-m-d H:i:s', time() - self::UMUR[$kunci] * 86400);
    }

    private static function ukuranFolder(string $dir): array
    {
        if (!is_dir($dir)) return ['bytes' => 0, 'berkas' => 0];
        $bytes = 0; $n = 0;
        foreach ((array)glob($dir . '/*') as $f) {
            if (!is_file($f)) continue;
            $bytes += (int)@filesize($f); $n++;
        }
        return ['bytes' => $bytes, 'berkas' => $n];
    }

    private static function ukuranDatabase(): int
    {
        if (Db::isMysql()) {
            return (int)Db::val('SELECT COALESCE(SUM(data_length + index_length),0) FROM information_schema.tables
                                 WHERE table_schema = DATABASE()', [], 0);
        }
        $path = Db::sqlitePath() ?: (STORAGE_PATH . '/db.sqlite');
        return is_file($path) ? (int)filesize($path) : 0;
    }

    /** Ubah byte jadi tulisan yang enak dibaca. */
    public static function ukuran(int $bytes): string
    {
        if ($bytes <= 0) return '0 KB';
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = (int)floor(log($bytes, 1024));
        $i = max(0, min($i, count($u) - 1));
        return number_format($bytes / (1024 ** $i), $i >= 2 ? 1 : 0, ',', '.') . ' ' . $u[$i];
    }

    /**
     * v1.3: berkas invoice lama yang namanya bisa ditebak (tanpa kode acak) diberi kode acak,
     * lalu alamatnya di database ikut diperbarui. Berkas tanpa kode acak yang tidak dipakai lagi dihapus.
     */
    public static function amankanBerkasInvoice(array &$log): void
    {
        $dir = PUBLIC_PATH . '/uploads/invoices';
        if (!is_dir($dir)) return;
        $aman = '/-[0-9a-f]{16}\.(png|jpg|pdf)$/';
        $diganti = 0; $dihapus = 0;
        foreach (Db::all("SELECT id, png_path, pdf_path FROM invoices WHERE (png_path <> '' AND png_path IS NOT NULL) OR (pdf_path <> '' AND pdf_path IS NOT NULL)") as $r) {
            $ubah = [];
            $kode = bin2hex(random_bytes(8));
            foreach (['png_path', 'pdf_path'] as $kol) {
                $nama = basename((string)$r[$kol]);
                if ($nama === '' || preg_match($aman, $nama)) continue;
                $dasar = preg_replace('/\.(png|jpg|pdf)$/', '', $nama);
                foreach (['png', 'jpg', 'pdf'] as $x) {
                    $lama = $dir . '/' . $dasar . '.' . $x;
                    if (is_file($lama)) @rename($lama, $dir . '/' . $dasar . '-' . $kode . '.' . $x);
                }
                $ubah[$kol] = 'uploads/invoices/' . $dasar . '-' . $kode . '.' . pathinfo($nama, PATHINFO_EXTENSION);
            }
            if ($ubah) { Db::update('invoices', $ubah, 'id = :id', ['id' => (int)$r['id']]); $diganti++; }
        }
        foreach ((array)glob($dir . '/*.{png,jpg,pdf}', GLOB_BRACE) as $f) {
            if (!preg_match($aman, basename($f)) && @unlink($f)) $dihapus++;
        }
        if ($diganti || $dihapus) $log[] = "Berkas invoice diamankan: $diganti invoice diberi nama acak, $dihapus berkas lama dihapus";
    }
}
