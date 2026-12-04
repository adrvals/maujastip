<?php
/**
 * PackingFoto - bukti foto barang saat proses packing (sebelum paket dikirim ke kurir).
 * Mendukung unggah banyak foto sekaligus maupun bertahap (menyusul) per invoice.
 */
class PackingFoto
{
    public const MAX_SIDE = 1400;

    /** Pastikan tabel invoice_packing_photos tersedia di database (otomatis dibuat bila belum ada). */
    public static function pastikanTabel(): bool
    {
        try {
            if (Db::tableExists('invoice_packing_photos')) return true;
            if (Db::isMysql()) {
                Db::pdo()->exec("CREATE TABLE IF NOT EXISTS `invoice_packing_photos` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                  `invoice_id` BIGINT DEFAULT 0,
                  `customer_id` BIGINT DEFAULT 0,
                  `trip_id` BIGINT NOT NULL DEFAULT 0,
                  `photo` VARCHAR(255) DEFAULT '',
                  `caption` VARCHAR(190) DEFAULT '',
                  `created_by` VARCHAR(100) DEFAULT '',
                  `created_at` DATETIME DEFAULT NULL,
                  INDEX `ix_invoice_packing_photos_invoice_id` (`invoice_id`),
                  INDEX `ix_invoice_packing_photos_customer_id` (`customer_id`),
                  INDEX `ix_invoice_packing_photos_trip_id` (`trip_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } else {
                Db::pdo()->exec('CREATE TABLE IF NOT EXISTS "invoice_packing_photos" (
                  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
                  "invoice_id" INTEGER DEFAULT 0,
                  "customer_id" INTEGER DEFAULT 0,
                  "trip_id" INTEGER NOT NULL DEFAULT 0,
                  "photo" TEXT,
                  "caption" TEXT,
                  "created_by" TEXT,
                  "created_at" DATETIME
                )');
            }
            return true;
        } catch (Throwable $e) {
            @error_log('PackingFoto::pastikanTabel: ' . $e->getMessage());
            return false;
        }
    }

    /** Daftar foto bukti packing untuk satu invoice (urut dari yang pertama diunggah). */
    public static function untukInvoice(int $invoiceId): array
    {
        if ($invoiceId <= 0) return [];
        try {
            if (!self::pastikanTabel()) return [];
            return Db::all('SELECT * FROM invoice_packing_photos WHERE invoice_id = ? ORDER BY id ASC', [$invoiceId]);
        } catch (Throwable $e) {
            @error_log('PackingFoto::untukInvoice: ' . $e->getMessage());
            return [];
        }
    }

    /** Daftar foto bukti packing untuk banyak invoice sekaligus, dikelompokkan per invoice_id. @return array<int,list<array>> */
    public static function untukBanyakInvoice(array $invoiceIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $invoiceIds), fn($x) => $x > 0)));
        if (!$ids) return [];
        try {
            if (!self::pastikanTabel()) return [];
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $out = [];
            foreach (Db::all("SELECT * FROM invoice_packing_photos WHERE invoice_id IN ($ph) ORDER BY id ASC", $ids) as $r) {
                $out[(int)$r['invoice_id']][] = $r;
            }
            return $out;
        } catch (Throwable $e) {
            @error_log('PackingFoto::untukBanyakInvoice: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Unggah satu atau banyak foto bukti packing untuk invoice tertentu.
     * @return list<array> baris foto yang berhasil disimpan
     */
    public static function unggah(int $invoiceId, string $field = 'photos', string $caption = ''): array
    {
        self::pastikanTabel();
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        if (empty($_FILES[$field])) throw new RuntimeException('Pilih minimal 1 foto bukti packing.');

        $f = $_FILES[$field];
        $files = [];
        if (is_array($f['name'])) {
            $n = count($f['name']);
            for ($i = 0; $i < $n; $i++) {
                if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $files[] = [
                    'name'     => (string)($f['name'][$i] ?? ''),
                    'tmp_name' => (string)($f['tmp_name'][$i] ?? ''),
                    'error'    => (int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                    'size'     => (int)($f['size'][$i] ?? 0),
                ];
            }
        } else {
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $files[] = [
                    'name'     => (string)($f['name'] ?? ''),
                    'tmp_name' => (string)($f['tmp_name'] ?? ''),
                    'error'    => (int)($f['error'] ?? UPLOAD_ERR_NO_FILE),
                    'size'     => (int)($f['size'] ?? 0),
                ];
            }
        }

        if (!$files) throw new RuntimeException('Belum ada foto yang dipilih.');

        $dir = PUBLIC_PATH . '/uploads/packing';
        Util::ensureDir($dir);
        $caption = mb_substr(trim($caption), 0, 190);
        $disimpan = [];

        foreach ($files as $idx => $item) {
            if ($item['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Gagal mengunggah foto (kode ' . $item['error'] . ').');
            }
            if ($item['size'] > Uploader::MAX_BYTES) {
                throw new RuntimeException('Ukuran foto melebihi batas 12 MB.');
            }
            $info = @getimagesize($item['tmp_name']);
            if (!$info) {
                throw new RuntimeException('File "' . $item['name'] . '" bukan gambar yang valid.');
            }
            $ext = match ($info[2]) {
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG  => 'png',
                IMAGETYPE_GIF  => 'gif',
                IMAGETYPE_WEBP => 'webp',
                default => throw new RuntimeException('Format gambar tidak didukung (gunakan JPG/PNG/WEBP).'),
            };
            $name = 'pack_' . $invoiceId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest = $dir . '/' . $name;
            if (!move_uploaded_file($item['tmp_name'], $dest) && !@rename($item['tmp_name'], $dest) && !@copy($item['tmp_name'], $dest)) {
                throw new RuntimeException('Tidak dapat menyimpan foto ke server.');
            }
            @chmod($dest, 0644);
            self::putarExif($dest, (int)$info[2]);   // foto HP: tegakkan dulu sebelum diperkecil (metadata EXIF hilang saat diperkecil)
            self::perkecil($dest, self::MAX_SIDE);
            $relPath = 'uploads/packing/' . $name;

            $id = Db::insert('invoice_packing_photos', [
                'invoice_id'  => $invoiceId,
                'customer_id' => (int)$inv['customer_id'],
                'trip_id'     => (int)($inv['trip_id'] ?? 0),
                'photo'       => $relPath,
                'caption'     => $caption,
                'created_by'  => Auth::username() ?: 'admin',
                'created_at'  => Util::now(),
            ]);
            $row = Db::first('SELECT * FROM invoice_packing_photos WHERE id = ?', [$id]);
            if ($row) $disimpan[] = $row;
        }

        if ($disimpan) {
            Audit::log('packing_foto_unggah', 'invoice', $invoiceId, null, [
                'jumlah' => count($disimpan),
                'caption' => $caption,
            ]);
        }
        return $disimpan;
    }

    /** Hapus satu foto bukti packing berdasarkan ID-nya. */
    public static function hapus(int $photoId): ?array
    {
        if ($photoId <= 0) return null;
        self::pastikanTabel();
        $row = Db::first('SELECT * FROM invoice_packing_photos WHERE id = ?', [$photoId]);
        if (!$row) return null;
        Db::delete('invoice_packing_photos', 'id = :id', ['id' => $photoId]);
        if (!empty($row['photo'])) {
            $full = PUBLIC_PATH . '/' . ltrim((string)$row['photo'], '/');
            if (is_file($full) && str_starts_with((string)$row['photo'], 'uploads/packing/')) {
                @unlink($full);
            }
        }
        Audit::log('packing_foto_hapus', 'invoice', (int)$row['invoice_id'], $row, null);
        return $row;
    }

    /** Putar foto JPEG sesuai tag Orientation dari kamera HP, supaya tidak tampil miring/terbalik. */
    private static function putarExif(string $file, int $type): void
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) return;
        $ex = @exif_read_data($file);
        $sudut = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
        if (!$sudut) return;
        @ini_set('memory_limit', '256M');
        $src = @imagecreatefromjpeg($file);
        if (!$src) return;
        $rot = @imagerotate($src, $sudut, 0);
        if ($rot) { imagejpeg($rot, $file, 88); imagedestroy($rot); }
        imagedestroy($src);
    }

    private static function perkecil(string $file, int $maxSide): void
    {
        $info = @getimagesize($file);
        if (!$info) return;
        [$w, $h, $type] = $info;
        if ($w <= $maxSide && $h <= $maxSide) return;
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG  => @imagecreatefrompng($file),
            IMAGETYPE_GIF  => @imagecreatefromgif($file),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
            default => false,
        };
        if (!$src) return;
        $ratio = min($maxSide / $w, $maxSide / $h);
        $nw = max(1, (int)($w * $ratio));
        $nh = max(1, (int)($h * $ratio));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        match ($type) {
            IMAGETYPE_PNG  => imagepng($dst, $file, 6),
            IMAGETYPE_GIF  => imagegif($dst, $file),
            IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($dst, $file, 85) : imagejpeg($dst, $file, 85),
            default        => imagejpeg($dst, $file, 85),
        };
        imagedestroy($src);
        imagedestroy($dst);
    }
}
