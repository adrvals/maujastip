<?php
/**
 * Maskot portal (v1.3.3) — ilustrasi 3D resmi (file gambar di public/assets/maskot/).
 *
 * Nama kelas tetap "Kenji" supaya semua pemanggilan lama (portal, admin, login) otomatis
 * memakai maskot baru tanpa mengubah logika apa pun. Tidak ada teks nama maskot yang tampil.
 * Setiap gambar: WebP (ringan, tajam) + PNG cadangan untuk browser lama, width/height tetap
 * (tidak ada loncatan tata letak), lazy-load kecuali yang di bagian atas halaman.
 */
class Kenji
{
    /** Pose => [lebar, tinggi] file WebP (PNG cadangan berasio sama). */
    public const FILE = [
        'lambai'  => [540, 690],  // melambai sambil menarik koper
        'tunjuk'  => [566, 720],  // menunjuk, dengan koper
        'heran'   => [290, 720],  // berpikir, terheran
        'mikir'   => [288, 720],  // berpikir tenang
        'jempol'  => [425, 720],  // dua jempol, dengan koper
        'kardus'  => [597, 720],  // mengangkat tumpukan kardus
        'hp'      => [662, 720],  // HP bercentang hijau
        'paspor'  => [363, 720],  // paspor & tiket
        'belanja' => [651, 720],  // tas belanja
        'wajah'   => [256, 256],  // wajah (ikon/avatar)
    ];

    /** Nama pose lama => pose baru. */
    public const POSE = ['lambai', 'nunjuk', 'penasaran', 'keren', 'paket', 'bayar'];
    private const PETA = ['lambai' => 'lambai', 'nunjuk' => 'tunjuk', 'penasaran' => 'heran', 'keren' => 'jempol',
        'paket' => 'kardus', 'bayar' => 'mikir'];

    /**
     * Gambar maskot.
     * @param string $pose   nama pose baru (FILE) atau lama (POSE)
     * @param int    $tinggi tinggi tampil (px) — lebar mengikuti rasio
     * @param bool   $segera true = dimuat langsung (bagian atas halaman)
     */
    public static function gambar(string $pose, int $tinggi = 200, string $kelas = '', bool $segera = false): string
    {
        $pose = self::PETA[$pose] ?? $pose;
        if (!isset(self::FILE[$pose])) $pose = 'lambai';
        [$w, $h] = self::FILE[$pose];
        $tinggi = max(16, min(900, $tinggi));
        $lebar = (int)round($w * $tinggi / $h);
        $base = 'assets/maskot/' . $pose;
        $v = defined('APP_VERSION') ? '?v=' . APP_VERSION : '';
        return '<picture class="mj mj-' . $pose . ($kelas !== '' ? ' ' . htmlspecialchars($kelas, ENT_QUOTES) : '') . '">'
             . '<source type="image/webp" srcset="' . htmlspecialchars(Util::asset($base . '.webp') . $v, ENT_QUOTES) . '">'
             . '<img src="' . htmlspecialchars(Util::asset($base . '.png') . $v, ENT_QUOTES) . '" width="' . $lebar . '" height="' . $tinggi . '" alt=""'
             . ($segera ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async" draggable="false"></picture>';
    }

    /** Kompatibel dengan pemanggilan lama: $size = lebar lama, dikonversi ke tinggi setara. */
    public static function pose(string $pose = 'lambai', int $size = 160, string $kelas = '', ?string $ekspresi = null, string $label = ''): string
    {
        return self::gambar($pose, (int)round($size * 250 / 210), trim('kenji ' . $kelas));
    }

    /** Wajah saja (logo kecil header/footer/sidebar). */
    public static function kepalaSaja(int $size = 64, string $ekspresi = 'senyum', string $kelas = ''): string
    {
        return self::gambar('wajah', $size, trim('kenji kenji-kepala ' . $kelas), true);
    }

    /** Maskot dengan balon kata. */
    public static function bicara(string $teks, string $pose = 'nunjuk', int $size = 120, string $kelas = ''): string
    {
        return '<div class="kenji-bicara ' . htmlspecialchars($kelas, ENT_QUOTES) . '">' . self::pose($pose, $size)
             . '<span class="balon">' . htmlspecialchars($teks, ENT_QUOTES) . '</span></div>';
    }
}
