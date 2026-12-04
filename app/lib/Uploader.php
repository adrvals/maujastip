<?php
/** Uploader - unggah gambar/bukti dengan validasi tipe & ukuran, disimpan dengan nama acak. */
class Uploader
{
    public const MAX_BYTES = 12582912; // 12 MB
    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    public static function image(string $field, string $subdir = 'items', int $maxSide = 1200): string
    {
        if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Gagal mengunggah file (kode ' . $f['error'] . ').');
        if ($f['size'] > self::MAX_BYTES) throw new RuntimeException('Ukuran file melebihi 12 MB.');
        $info = @getimagesize($f['tmp_name']);
        if (!$info) throw new RuntimeException('File bukan gambar yang valid.');
        $ext = match ($info[2]) {
            IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp',
            default => throw new RuntimeException('Format gambar tidak didukung (gunakan JPG/PNG/WEBP).'),
        };
        $dir = PUBLIC_PATH . '/uploads/' . $subdir;
        Util::ensureDir($dir);
        $name = date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file($f['tmp_name'], $dest) && !rename($f['tmp_name'], $dest)) {
            throw new RuntimeException('Tidak dapat menyimpan file ke server.');
        }
        @chmod($dest, 0644);
        self::shrink($dest, $maxSide);
        return 'uploads/' . $subdir . '/' . $name;
    }

    public static function any(string $field, string $subdir = 'receipts', array $allowExt = ['pdf','jpg','jpeg','png','webp','csv','xls','xlsx']): string
    {
        if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Gagal mengunggah file (kode ' . $f['error'] . ').');
        if ($f['size'] > self::MAX_BYTES) throw new RuntimeException('Ukuran file melebihi 12 MB.');
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowExt, true)) throw new RuntimeException('Tipe file tidak diizinkan: .' . $ext);
        $dir = PUBLIC_PATH . '/uploads/' . $subdir;
        Util::ensureDir($dir);
        $name = date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file($f['tmp_name'], $dest) && !rename($f['tmp_name'], $dest)) {
            throw new RuntimeException('Tidak dapat menyimpan file ke server.');
        }
        @chmod($dest, 0644);
        return 'uploads/' . $subdir . '/' . $name;
    }

    /** File sementara untuk diproses (mis. mutasi bank) - tidak disimpan di folder publik. */
    public static function toTemp(string $field, array $allowExt = ['csv','pdf','txt','xls','xlsx']): array
    {
        if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Belum ada file yang dipilih.');
        }
        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Gagal mengunggah file (kode ' . $f['error'] . ').');
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowExt, true)) throw new RuntimeException('Tipe file tidak didukung: .' . $ext);
        $dir = STORAGE_PATH . '/tmp';
        Util::ensureDir($dir);
        $dest = $dir . '/' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dest) && !rename($f['tmp_name'], $dest)) {
            throw new RuntimeException('Tidak dapat menyimpan file sementara.');
        }
        return ['path' => $dest, 'name' => $f['name'], 'hash' => md5_file($dest) ?: ''];
    }

    /** Alias kompatibilitas untuk penyimpanan berkas sementara (mis. impor resi AWB). */
    public static function save(string $field, string $subdir = 'tmp', array $allowExt = ['csv','txt','xls','xlsx'], int $maxBytes = 12582912): array
    {
        return self::toTemp($field, $allowExt);
    }

    private static function shrink(string $file, int $maxSide): void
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
        $nw = (int)($w * $ratio); $nh = (int)($h * $ratio);
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        match ($type) {
            IMAGETYPE_PNG  => imagepng($dst, $file, 6),
            IMAGETYPE_GIF  => imagegif($dst, $file),
            IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($dst, $file, 85) : imagejpeg($dst, $file, 85),
            default        => imagejpeg($dst, $file, 85),
        };
        imagedestroy($src); imagedestroy($dst);
    }

    private static function putarExif(GdImage $image, string $file, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) return $image;
        $exif = @exif_read_data($file);
        $angle = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($angle === 0) return $image;
        $rotated = @imagerotate($image, $angle, 0);
        if (!$rotated) return $image;
        imagedestroy($image);
        return $rotated;
    }

    private static function kecilkan(GdImage $image, int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        if ($width <= $maxSide && $height <= $maxSide) return $image;
        $ratio = min($maxSide / $width, $maxSide / $height);
        $newWidth = max(1, (int)($width * $ratio));
        $newHeight = max(1, (int)($height * $ratio));
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        if (!$resized) return $image;
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($image);
        return $resized;
    }

    /**
     * Unggah satu gambar dari input array multi-file (mis. name="photos[]") pada indeks ke-$index.
     * Mengembalikan path relatif dari public/ atau '' bila kosong/tidak dipilih.
     */
    public static function imageFromArray(array $filesArr, int $index, string $subdir = 'requests'): string
    {
        if (empty($filesArr['tmp_name']) || !is_array($filesArr['tmp_name'])) return '';
        $tmp  = $filesArr['tmp_name'][$index] ?? '';
        $err  = (int)($filesArr['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        $size = (int)($filesArr['size'][$index] ?? 0);
        if ($err === UPLOAD_ERR_NO_FILE || $tmp === '' || !is_string($tmp)) return '';
        if ($err !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Gagal mengunggah foto barang #' . ($index + 1) . ' (kode ' . $err . ').');
        }
        if ($size > self::MAX_BYTES) {
            throw new RuntimeException('Ukuran foto barang #' . ($index + 1) . ' melebihi 12 MB.');
        }
        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('Berkas unggahan barang #' . ($index + 1) . ' tidak valid.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($tmp) ?: '';
        if (!isset(self::ALLOWED_MIME[$mime])) {
            throw new RuntimeException('Format foto barang #' . ($index + 1) . ' harus JPG, PNG, WEBP, atau GIF.');
        }
        $ext = self::ALLOWED_MIME[$mime];
        $dir = PUBLIC_PATH . '/uploads/' . trim($subdir, '/');
        Util::ensureDir($dir);

        if (function_exists('imagecreatefromstring')) {
            $data = @file_get_contents($tmp);
            $im   = $data !== false ? @imagecreatefromstring($data) : false;
            if ($im !== false) {
                $im = self::putarExif($im, $tmp, $mime);
                $im = self::kecilkan($im, 1600);
                $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
                if ($mime === 'image/png') {
                    imagesavealpha($im, true);
                    $name_ext = $name . '.png';
                    $ok = @imagepng($im, $dir . '/' . $name_ext, 7);
                } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
                    $name_ext = $name . '.webp';
                    $ok = @imagewebp($im, $dir . '/' . $name_ext, 82);
                } else {
                    $name_ext = $name . '.jpg';
                    $ok = @imagejpeg($im, $dir . '/' . $name_ext, 84);
                }
                imagedestroy($im);
                if ($ok) return 'uploads/' . trim($subdir, '/') . '/' . $name_ext;
            }
        }
        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('Gagal menyimpan foto barang #' . ($index + 1) . '.');
        }
        return 'uploads/' . trim($subdir, '/') . '/' . $name;
    }


    /**
     * v44: Unggah banyak gambar sekaligus (maksimal $maxFiles, default 5 foto) untuk 1 kotak barang request.
     * Mendukung input <input type="file" name="photos_0[]" multiple> maupun nested $_FILES['photos'] pada indeks $itemIndex.
     *
     * @return list<string> Daftar path relatif foto yang berhasil disimpan
     */
    public static function imagesForRequestItem(int $itemIndex, string $subdir = 'requests', int $maxFiles = 5): array
    {
        $out = [];
        $slotKey = 'photos_' . $itemIndex;
        if (!empty($_FILES[$slotKey]) && is_array($_FILES[$slotKey]['tmp_name'] ?? null)) {
            $arr = $_FILES[$slotKey];
            $count = count($arr['tmp_name']);
            for ($i = 0; $i < $count && count($out) < $maxFiles; $i++) {
                $p = self::imageFromArray($arr, $i, $subdir);
                if ($p !== '') $out[] = $p;
            }
            return $out;
        }
        if (!empty($_FILES[$slotKey]['tmp_name']) && is_string($_FILES[$slotKey]['tmp_name'])) {
            $p = self::image($slotKey, $subdir);
            if ($p !== '') $out[] = $p;
            return $out;
        }
        // Fallback ke $_FILES['photos'] pada indeks $itemIndex
        if (!empty($_FILES['photos']['tmp_name'])) {
            $tmpNode = $_FILES['photos']['tmp_name'][$itemIndex] ?? null;
            if (is_array($tmpNode)) {
                $subArr = [
                    'name'     => $_FILES['photos']['name'][$itemIndex] ?? [],
                    'type'     => $_FILES['photos']['type'][$itemIndex] ?? [],
                    'tmp_name' => $tmpNode,
                    'error'    => $_FILES['photos']['error'][$itemIndex] ?? [],
                    'size'     => $_FILES['photos']['size'][$itemIndex] ?? [],
                ];
                $count = count($tmpNode);
                for ($i = 0; $i < $count && count($out) < $maxFiles; $i++) {
                    $p = self::imageFromArray($subArr, $i, $subdir);
                    if ($p !== '') $out[] = $p;
                }
            } elseif (is_string($tmpNode) && $tmpNode !== '') {
                $p = self::imageFromArray($_FILES['photos'], $itemIndex, $subdir);
                if ($p !== '') $out[] = $p;
            }
        }
        return $out;
    }

}
