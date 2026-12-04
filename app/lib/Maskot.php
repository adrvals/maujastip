<?php
/**
 * Maskot - karakter portal customer: cowok muda, rambut fade, gaya animasi datar.
 *
 * Dipakai di beberapa titik portal (langkah order, DP, judul bagian, footer) dengan
 * ekspresi dan pose berbeda, supaya halaman terasa hidup tanpa memuat gambar tambahan.
 * Semua bentuk digambar inline sebagai SVG sehingga tetap tajam di layar apa pun.
 *
 * Sistem koordinat kepala memakai kotak 100x100: wajah berpusat di (50, 42).
 * pose() memakai kotak 160x148 dan menggeser kepala ke (80, 44).
 */
class Maskot
{
    public const KULIT  = '#F7CBA4';
    public const KULIT2 = '#E7B189';
    public const PIPI   = '#F79B7C';
    public const RAMBUT = '#232A52';   // bagian atas, paling tebal
    public const FADE   = '#3C4577';   // sisi yang dicukur tipis (sideburn)
    public const GARIS  = '#2C3157';
    public const BAJU   = '#5560CE';   // kaos periwinkle supaya terbaca di kartu putih
    public const LENGAN = '#8C95F2';   // lengan lebih terang supaya terpisah dari badan
    public const KARANG = '#F26A45';
    public const UNGU   = '#5560CE';

    /** Ekspresi yang tersedia. */
    public const EKSPRESI = ['senyum', 'kedip', 'wow', 'cinta', 'mikir', 'keren', 'senang'];

    /** Pose setengah badan yang tersedia. */
    public const POSE = ['ketik', 'bayar', 'paket', 'jempol', 'lambai'];

    /**
     * Rambut fade: batok tebal di atas dengan garis rambut rendah,
     * lalu menipis jadi sideburn pendek yang berhenti tepat di atas telinga.
     */
    private static function rambut(): string
    {
        return
            // volume belakang: sedikit menyembul di sisi kepala biar tidak terlihat kaku
            '<path d="M29 40c-1.6-6-1.4-11 .6-15l5 2c-1.6 3.4-1.8 7.6-1 13z" fill="' . self::FADE . '"/>'
          . '<path d="M71 40c1.6-6 1.4-11-.6-15l-5 2c1.6 3.4 1.8 7.6 1 13z" fill="' . self::FADE . '"/>'
            // batok rambut, garis rambut rendah
          . '<path d="M29.2 34.5c0-12.4 9.3-20.9 20.8-20.9s20.8 8.5 20.8 20.9c-1.6-6-6-9-12-9.8-2.6-1.8-5.6-2.7-8.8-2.7s-6.2.9-8.8 2.7c-6 .8-10.4 3.8-12 9.8z" fill="' . self::RAMBUT . '"/>'
            // poni depan menyamping, khas potongan anak muda sekarang
          . '<path d="M31.5 33.4c1.4-6.4 6-10.2 13.6-11.4-4 2.6-6.4 6-7.2 10.2-2.4-.4-4.6 0-6.4 1.2z" fill="#2E3768"/>'
          . '<path d="M68.5 33.4c-1.2-5.6-4.8-9.2-10.8-11 6 .4 10.4 2.4 13 6 .6 1.6.8 3.3.8 5-1-.4-2-.4-3 0z" fill="#2E3768"/>'
            // helai rambut di atas dahi (tekstur poni)
          . '<path d="M40 24.4c3.4-2.6 7.4-3.6 12-3" stroke="#3B447C" stroke-width="2.4" stroke-linecap="round" fill="none"/>'
          . '<path d="M46.6 20.6c4.6-.4 8.4.8 11.4 3.4" stroke="#3B447C" stroke-width="2.2" stroke-linecap="round" fill="none" opacity=".75"/>'
            // jambul kecil supaya siluetnya hidup
          . '<path d="M52.4 13.8c6.6-.6 11.6 2.2 15 8.2-4-4.6-9-7.3-15-8.2z" fill="' . self::RAMBUT . '"/>';
    }

    /** Mata, alis, dan mulut sesuai ekspresi. */
    private static function wajah(string $e): string
    {
        $g = self::GARIS;
        $pipi = '<ellipse cx="35.5" cy="49" rx="4.6" ry="3" fill="' . self::PIPI . '" opacity=".55"/>'
              . '<ellipse cx="64.5" cy="49" rx="4.6" ry="3" fill="' . self::PIPI . '" opacity=".55"/>';
        $alis = '<path d="M35.8 34.4c2.4-1.8 5.4-2 7.8-.6" stroke="' . $g . '" stroke-width="1.8" stroke-linecap="round" fill="none" opacity=".9"/>'
              . '<path d="M56.4 33.8c2.4-1.4 5.4-1.2 7.8.6" stroke="' . $g . '" stroke-width="1.8" stroke-linecap="round" fill="none" opacity=".9"/>';

        switch ($e) {
            case 'kedip':
                return $alis . $pipi
                  . '<path d="M37.6 42a3.4 3.4 0 0 1 5.4 0" stroke="' . $g . '" stroke-width="2.4" stroke-linecap="round" fill="none"/>'
                  . '<circle cx="60" cy="42.4" r="3.5" fill="' . $g . '"/><circle cx="61.3" cy="41.2" r="1.15" fill="#FFFFFF"/>'
                  . '<path d="M43 51.6c4 4.4 10 4.4 14 0" stroke="' . $g . '" stroke-width="2.6" stroke-linecap="round" fill="none"/>';
            case 'wow':
                return $pipi
                  . '<path d="M35 33.6c2.4-2.4 5.6-2.8 8-1.4" stroke="' . $g . '" stroke-width="2" stroke-linecap="round" fill="none"/>'
                  . '<path d="M65 33.6c-2.4-2.4-5.6-2.8-8-1.4" stroke="' . $g . '" stroke-width="2" stroke-linecap="round" fill="none"/>'
                  . '<circle cx="40.6" cy="42" r="3.3" fill="' . $g . '"/><circle cx="59.4" cy="42" r="3.3" fill="' . $g . '"/>'
                  . '<ellipse cx="50" cy="53.4" rx="3.2" ry="3.9" fill="' . $g . '"/>';
            case 'cinta':
                return $alis . $pipi
                  . '<path d="M37.4 39.8a2.1 2.1 0 0 1 3.2 0 2.1 2.1 0 0 1 3.2 0c.7.9.6 2.1-.2 2.9L40.6 45.6l-3-2.9a2.1 2.1 0 0 1-.2-2.9z" fill="' . self::KARANG . '"/>'
                  . '<path d="M56.2 39.8a2.1 2.1 0 0 1 3.2 0 2.1 2.1 0 0 1 3.2 0c.7.9.6 2.1-.2 2.9L59.4 45.6l-3-2.9a2.1 2.1 0 0 1-.2-2.9z" fill="' . self::KARANG . '"/>'
                  . '<path d="M43 51.4c4 4.8 10 4.8 14 0" stroke="' . $g . '" stroke-width="2.6" stroke-linecap="round" fill="none"/>';
            case 'mikir':
                return $pipi
                  . '<path d="M35.4 33c2.4-2.6 5.8-2.8 8.2-1" stroke="' . $g . '" stroke-width="2" stroke-linecap="round" fill="none"/>'
                  . '<path d="M56.6 35c2.4-1.4 5.6-1 7.8 1.2" stroke="' . $g . '" stroke-width="2" stroke-linecap="round" fill="none"/>'
                  . '<circle cx="41" cy="41.6" r="3.4" fill="' . $g . '"/><circle cx="59.6" cy="41.6" r="3.4" fill="' . $g . '"/>'
                  . '<circle cx="42.2" cy="40.4" r="1.1" fill="#FFFFFF"/><circle cx="60.8" cy="40.4" r="1.1" fill="#FFFFFF"/>'
                  . '<path d="M44.6 52.8c3.4.8 6.6.2 9.4-1.6" stroke="' . $g . '" stroke-width="2.4" stroke-linecap="round" fill="none"/>';
            case 'keren':
                return $pipi
                  . '<path d="M32.5 37.5h35v2.8a6.4 6.4 0 0 1-6.4 6.4h-3.8a6.4 6.4 0 0 1-6-4.2 1.9 1.9 0 0 0-3.6 0 6.4 6.4 0 0 1-6 4.2h-3.8a6.4 6.4 0 0 1-6.4-6.4z" fill="' . $g . '"/>'
                  . '<path d="M36 40.5c.6 2.2 2 3.6 4 4.2" stroke="#5A62A8" stroke-width="1.6" stroke-linecap="round" fill="none"/>'
                  . '<path d="M43 52.6c4 4 10 4 14 0" stroke="' . $g . '" stroke-width="2.6" stroke-linecap="round" fill="none"/>';
            case 'senang':
                return $alis . $pipi
                  . '<path d="M37 43c1.5-2.8 4.9-2.8 6.4 0" stroke="' . $g . '" stroke-width="2.4" stroke-linecap="round" fill="none"/>'
                  . '<path d="M56.6 43c1.5-2.8 4.9-2.8 6.4 0" stroke="' . $g . '" stroke-width="2.4" stroke-linecap="round" fill="none"/>'
                  . '<path d="M42.4 50.4c3.2 5.6 12 5.6 15.2 0z" fill="' . $g . '"/>';
            case 'senyum':
            default:
                return $alis . $pipi
                  . '<circle cx="41" cy="42.4" r="3.5" fill="' . $g . '"/><circle cx="59" cy="42.4" r="3.5" fill="' . $g . '"/>'
                  . '<circle cx="42.3" cy="41.2" r="1.15" fill="#FFFFFF"/><circle cx="60.3" cy="41.2" r="1.15" fill="#FFFFFF"/>'
                  . '<path d="M43 51.6c4 4.4 10 4.4 14 0" stroke="' . $g . '" stroke-width="2.6" stroke-linecap="round" fill="none"/>';
        }
    }

    /** Kepala + bahu (avatar). $ekspresi lihat Maskot::EKSPRESI. */
    public static function kepala(string $ekspresi = 'senyum', int $size = 64, string $kelas = ''): string
    {
        // v1.2: maskot resmi sekarang Kenji si Backpacker
        $peta = ['kedip' => 'kedip', 'wow' => 'kaget', 'cinta' => 'senang', 'mikir' => 'penasaran', 'keren' => 'kedip', 'senang' => 'senang', 'senyum' => 'senyum'];
        return Kenji::kepalaSaja($size, $peta[$ekspresi] ?? 'senyum', 'maskot ' . $kelas);
        $isi =
            // bahu berwarna supaya tetap terbaca di atas kartu putih
            '<path d="M19 100v-11c0-9.5 7-16.5 16.5-18.5L50 67l14.5 3.5C74 72.5 81 79.5 81 89v11z" fill="' . self::BAJU . '"/>'
          . '<path d="M43.4 68.6L50 77l6.6-8.4 4.4 1.6L50 85.4 39 70.2z" fill="#FFFFFF"/>'
          . '<rect x="43.5" y="55" width="13" height="15" rx="6" fill="' . self::KULIT2 . '"/>'
          . '<circle cx="30.8" cy="47" r="4" fill="' . self::KULIT2 . '"/>'
          . '<circle cx="69.2" cy="47" r="4" fill="' . self::KULIT2 . '"/>'
          . '<ellipse cx="50" cy="42.5" rx="19.4" ry="20" fill="' . self::KULIT . '"/>'
          . self::rambut()
          . self::wajah($ekspresi);

        return '<svg class="maskot ' . htmlspecialchars($kelas, ENT_QUOTES) . '" width="' . $size . '" height="' . $size . '" '
             . 'viewBox="0 0 100 100" fill="none" aria-hidden="true">' . $isi . '</svg>';
    }

    /**
     * Badan setengah + tangan sesuai pose.
     * $ekspresi boleh diisi untuk menimpa ekspresi bawaan pose (dipakai saat disentuh).
     */
    public static function pose(string $nama, int $size = 130, string $kelas = '', ?string $ekspresi = null): string
    {
        $pose = ['ketik' => 'bayar', 'bayar' => 'bayar', 'paket' => 'paket', 'jempol' => 'keren', 'lambai' => 'lambai'][$nama] ?? 'lambai';
        $peta = ['kedip' => 'kedip', 'wow' => 'kaget', 'cinta' => 'senang', 'mikir' => 'penasaran', 'keren' => 'kedip', 'senang' => 'senang', 'senyum' => 'senyum'];
        return Kenji::pose($pose, (int)round($size * .8), 'maskot maskot-pose ' . $kelas, $ekspresi ? ($peta[$ekspresi] ?? null) : null);
        // badan berpusat di x=80, sama dengan kepala
        $badan = '<path d="M45 148v-42c0-13.5 9-23.5 21.5-26.5L80 76l13.5 3.5C106 82.5 115 92.5 115 106v42z" fill="' . self::BAJU . '"/>'
               . '<path d="M73 77.6L80 86l7-8.4 4.6 1.7L80 94.4 68.4 79.3z" fill="#FFFFFF"/>';

        $kepala = '<g transform="translate(30 2)">'
               . '<rect x="43.5" y="54" width="13" height="18" rx="6" fill="' . self::KULIT2 . '"/>'
               . '<circle cx="30.8" cy="47" r="4" fill="' . self::KULIT2 . '"/>'
               . '<circle cx="69.2" cy="47" r="4" fill="' . self::KULIT2 . '"/>'
               . '<ellipse cx="50" cy="42.5" rx="19.4" ry="20" fill="' . self::KULIT . '"/>'
               . self::rambut()
               . self::wajah($ekspresi ?: self::poseEkspresi($nama))
               . '</g>';

        $L = self::LENGAN;
        $K = self::KULIT;
        $tangan = '';
        switch ($nama) {
            case 'ketik':   // dua tangan memegang ponsel
                $tangan =
                    '<path d="M50 102c-4 12-1 21 9 25" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<path d="M110 102c4 12 1 21-9 25" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<rect x="64" y="100" width="32" height="48" rx="7" fill="' . self::GARIS . '"/>'
                  . '<rect x="68" y="105" width="24" height="34" rx="4" fill="#FFFFFF"/>'
                  . '<rect x="72" y="111" width="16" height="4" rx="2" fill="' . self::UNGU . '"/>'
                  . '<rect x="72" y="119" width="11" height="4" rx="2" fill="#C9D0F2"/>'
                  . '<rect x="72" y="127" width="16" height="7" rx="3.5" fill="' . self::KARANG . '"/>'
                  . '<circle cx="59" cy="128" r="8.5" fill="' . $K . '"/>'
                  . '<circle cx="101" cy="128" r="8.5" fill="' . $K . '"/>';
                break;
            case 'bayar':   // menyodorkan kartu ke depan
                $tangan =
                    '<path d="M110 102c5 12 3 22-6 27" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<circle cx="102" cy="131" r="8.5" fill="' . $K . '"/>'
                  . '<path d="M50 102c-8 10-10 21-6 30" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<g transform="rotate(-14 34 124)">'
                  . '<rect x="10" y="110" width="46" height="29" rx="6" fill="#3E48B4"/>'
                  . '<rect x="10" y="117" width="46" height="6" fill="#2B3396"/>'
                  . '<rect x="15" y="129" width="16" height="4" rx="2" fill="#FFFFFF" opacity=".9"/>'
                  . '<circle cx="47" cy="131" r="3.6" fill="' . self::KARANG . '"/>'
                  . '</g>'
                  . '<circle cx="45" cy="133" r="8.5" fill="' . $K . '"/>';
                break;
            case 'paket':   // memeluk kardus
                $tangan =
                    '<path d="M49 104c-5 11-3 20 5 24" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<path d="M111 104c5 11 3 20-5 24" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<path d="M52 112h56v36H52z" fill="#B9C0F6"/>'
                  . '<path d="M52 112h56l-7-10H59z" fill="#D3D8FB"/>'
                  . '<path d="M74 112h12v36H74z" fill="' . self::KARANG . '"/>'
                  . '<path d="M74 102h12l1 10H73z" fill="#F79070"/>'
                  . '<circle cx="50" cy="126" r="8.5" fill="' . $K . '"/>'
                  . '<circle cx="110" cy="126" r="8.5" fill="' . $K . '"/>';
                break;
            case 'jempol':  // acungkan jempol
                $tangan =
                    '<path d="M50 102c-7 11-8 22-3 31" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<circle cx="48" cy="136" r="8.5" fill="' . $K . '"/>'
                  . '<path d="M110 102c11 2 17-6 16-17" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<g transform="translate(114 62)">'
                  . '<path d="M3 26V13.6a6.6 6.6 0 0 1 6.6-6.6c3.2 0 5.4 3 4.5 6l-1.3 4.4h8.3a4.4 4.4 0 0 1 4.3 5.4l-2.5 10a4.4 4.4 0 0 1-4.3 3.4H7.8A4.8 4.8 0 0 1 3 31.4z" fill="' . $K . '"/>'
                  . '<path d="M12.8 17.4h8.3" stroke="' . self::KULIT2 . '" stroke-width="1.6" stroke-linecap="round"/>'
                  . '</g>';
                break;
            case 'lambai':  // melambai
            default:
                $tangan =
                    '<path d="M50 102c-7 11-8 22-3 31" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<circle cx="48" cy="136" r="8.5" fill="' . $K . '"/>'
                  . '<path d="M110 102c12 0 19-10 18-22" stroke="' . $L . '" stroke-width="13" stroke-linecap="round" fill="none"/>'
                  . '<circle cx="129" cy="72" r="10" fill="' . $K . '"/>'
                  . '<path d="M122 64c2-3 5.6-3.8 8.6-2" stroke="' . self::KULIT2 . '" stroke-width="2.6" stroke-linecap="round" fill="none"/>';
                break;
        }

        return '<svg class="maskot maskot-pose ' . htmlspecialchars($kelas, ENT_QUOTES) . '" width="' . $size . '" '
             . 'height="' . (int)round($size * 0.92) . '" viewBox="0 0 160 148" fill="none" aria-hidden="true">'
             . $badan . $tangan . $kepala . '</svg>';
    }

    private static function poseEkspresi(string $nama): string
    {
        $peta = ['ketik' => 'senyum', 'bayar' => 'kedip', 'paket' => 'senang', 'jempol' => 'senang', 'lambai' => 'senyum'];
        return $peta[$nama] ?? 'senyum';
    }
}
