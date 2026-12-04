<?php
/**
 * Bantuan tampilan portal customer desain JOURNEY (v1.3 · diperbarui v41).
 * Ikon & ilustrasi di sini TERKUNCI (bagian dari desain), tidak bisa diubah dari admin.
 */
final class Jr
{
    private const I = [
        'cari'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>',
        'tas'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 5h2l2.2 10.2a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 2-1.6L21 8H6"/><circle cx="10" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/></svg>',
        'panah'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>',
        'kembali'=> '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>',
        'tameng' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"><path d="M12 3 5 6v6c0 4.4 3 7.6 7 9 4-1.4 7-4.6 7-9V6z"/><path d="m9 12 2 2 4-4"/></svg>',
        'salin'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/></svg>',
        'chat'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-12.2 7.5L3 21l2-5.6A8.4 8.4 0 1 1 21 11.5z"/></svg>',
        'kirim'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/></svg>',
        'invoice'=> '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M6 2h9l5 5v15H6z"/><path d="M14 2v6h6M9 13h6M9 17h6"/></svg>',
        'koin'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6"/></svg>',
        'kotak'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 7l9-4 9 4-9 4z"/><path d="M3 7v10l9 4 9-4V7M12 11v10"/></svg>',
        'truk'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M2 6h12v10H2zM14 10h4l4 4v2h-8z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/></svg>',
        'wa'     => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .1-3.3-.8-2.8-1.1-4.5-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.8s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.2 1.4 2.5 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.6-.1 1.2z"/></svg>',
        'grup'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 10h8"/></svg>',
        'kom'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.4 3.3-5.5 6.5-5.5s5.9 2.1 6.5 5.5"/><circle cx="17" cy="9" r="2.5"/><path d="M17 14c2.4 0 4.2 1.5 4.6 4"/></svg>',
        'ig'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/></svg>',
        'tt'     => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M16 3c.3 2.2 1.6 3.6 3.8 3.8v3.1c-1.4 0-2.7-.4-3.8-1.1v6.1a5.8 5.8 0 1 1-5.8-5.8c.3 0 .6 0 .9.1v3.2a2.7 2.7 0 1 0 1.8 2.5V3z"/></svg>',
        'gambar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg>',
        'gembok' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>',
        'unduh'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M4 20h16"/></svg>',
        'keluar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/></svg>',
        'gear'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0-1.2-2.9H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 2.9-1.2V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>',
        'rumah'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/></svg>',
        'kupon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9a2 2 0 0 0 0 6v3a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-3a2 2 0 0 1 0-6V6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1Z"/><path d="M13 5v2M13 11v2M13 17v2"/></svg>',
        'orang'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/></svg>',
        'centang' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
        'unggah' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/></svg>',
        'jam'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
        'pesawat'=> '<svg viewBox="0 0 120 70" aria-hidden="true"><defs><linearGradient id="jrpg" x1="0" x2="1"><stop offset="0" stop-color="#E9ECFF"/><stop offset="1" stop-color="#A7B3F2"/></linearGradient></defs><path d="M6 44c20-6 60-18 96-30 8-3 14 2 10 6-3 3-10 6-18 9L26 52c-8 3-18 2-20-8z" fill="url(#jrpg)"/><path d="M50 32 36 8h10l26 18zM46 46l-6 20h9l14-24zM18 44 8 32h7l12 8z" fill="#8E9BE6"/><circle cx="92" cy="22" r="2" fill="#5B67C9"/><circle cx="84" cy="25" r="2" fill="#5B67C9"/><circle cx="76" cy="28" r="2" fill="#5B67C9"/></svg>',
        'pesawatGaris' => '<svg viewBox="0 0 120 60" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"><path d="M10 40c24-6 60-16 88-26 7-2 12 2 8 5-3 2-8 5-14 7L28 48c-7 2-16 1-18-8z"/><path d="M52 29 40 8h8l22 16M46 42l-5 16h7l12-20"/><path d="M4 56h30M60 56h14" stroke-dasharray="4 6" stroke-linecap="round"/></svg>',
        'qr' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM18 18h3v3M14 21h1"/></svg>',
        'pesawatKertas' => '<svg viewBox="0 0 100 60" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M96 4 58 22l8 8zM96 4 70 40l-4-10M58 22l14 3"/><path d="M52 34c-14 6-22 16-14 22s18-10 4-10S12 58 4 44" stroke-dasharray="3 5"/></svg>',
        'koper' => '<svg viewBox="0 0 110 150"><defs><linearGradient id="jrkg" x1="0" x2="1"><stop offset="0" stop-color="#5E73C9"/><stop offset=".5" stop-color="#3F54A8"/><stop offset="1" stop-color="#2E3F86"/></linearGradient></defs><rect x="40" y="2" width="6" height="40" rx="3" fill="#8F9BC7"/><rect x="64" y="2" width="6" height="40" rx="3" fill="#8F9BC7"/><rect x="36" y="0" width="38" height="8" rx="4" fill="#6B77A8"/><rect x="8" y="38" width="94" height="100" rx="16" fill="url(#jrkg)"/><path d="M30 44v88M55 44v88M80 44v88" stroke="#fff" stroke-opacity=".18" stroke-width="3"/><rect x="8" y="38" width="94" height="100" rx="16" fill="none" stroke="#fff" stroke-opacity=".25" stroke-width="2"/><circle cx="24" cy="142" r="7" fill="#1F2A5C"/><circle cx="86" cy="142" r="7" fill="#1F2A5C"/></svg>',
        'kota' => '<svg viewBox="0 0 520 300" preserveAspectRatio="xMidYMax meet"><defs><linearGradient id="jrkt" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#C8C6F4"/><stop offset="1" stop-color="#E9E7FB" stop-opacity="0"/></linearGradient></defs><g fill="url(#jrkt)"><path d="M150 300V120l8-40 8 40v180zM186 300V120l8-40 8 40v180z"/><rect x="146" y="150" width="60" height="6"/><path d="M60 300V190h40v110zM110 300V160h26v140zM220 300V170h34v130zM262 300V140h22v160zM292 300V200h50v100zM350 300V110l14-30 14 30v190zM390 300V180h40v120zM440 300V150h30v150zM20 300V230h36v70z"/><path d="M357 80h14l-7-30z"/></g></svg>',
    ];

    public static function ikon(string $n): string { return self::I[$n] ?? ''; }

    /** Tautan luar yang aman saja (http/https); selain itu jadi '#'. */
    public static function aman(string $u): string
    {
        $u = trim($u);
        return preg_match('~^https?://[^\s"\'<>]+$~i', $u) ? $u : '#';
    }

    /** Kantong belanja bertuliskan nama brand (teks di-escape). */
    public static function kantong(string $brand): string
    {
        $b = htmlspecialchars(mb_substr(ltrim($brand, '@'), 0, 14), ENT_QUOTES, 'UTF-8');
        return '<svg viewBox="0 0 80 96" aria-hidden="true"><defs><linearGradient id="jrbg" x1="0" x2="1"><stop offset="0" stop-color="#FFFFFF"/><stop offset="1" stop-color="#E9E4F4"/></linearGradient></defs>'
             . '<path d="M24 30c0-14 6-24 16-24s16 10 16 24" stroke="#C9A67A" stroke-width="4" fill="none"/><path d="M6 28h68l-4 64H10z" fill="url(#jrbg)" stroke="#D7D0E6"/>'
             . '<text x="40" y="66" text-anchor="middle" font-family="Plus Jakarta Sans,sans-serif" font-size="10" font-weight="800" fill="#3E6BE0">' . $b . '</text><circle cx="40" cy="45" r="6" fill="#FF9A66"/></svg>';
    }

    /** Tanggal pendek: 5 Sep 2026. */
    public static function tgl(?string $d): string
    {
        if (!$d) return '—';
        $t = strtotime($d);
        if (!$t) return '—';
        $b = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return (int)date('j', $t) . ' ' . $b[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
    }

    /** Nomor rekening dikelompokkan 4 angka. */
    public static function rek(string $no): string
    {
        return trim(chunk_split(preg_replace('/\D/', '', $no), 4, ' '));
    }

    /**
     * Status satu barang untuk tampilan customer (v41: tanpa status 'Dibelanjakan' agar customer tidak bingung).
     * Kembali: [kelas, label, keterangan]
     */
    public static function statusBarang(array $o): array
    {
        if (!empty($o['tidak_ada'])) {
            $alasan = trim((string)preg_replace('/^Tidak tersedia:\s*/iu', '', (string)($o['takeout_reason'] ?? '')));
            return ['takeout', 'TIDAK TERSEDIA', $alasan !== '' ? 'Alasan: ' . $alasan : 'Stok habis di toko'];
        }
        if ((int)($o['takeout'] ?? 0) === 1) {
            $alasanT = trim((string)preg_replace('/^Tidak tersedia:\s*/iu', '', (string)($o['takeout_reason'] ?? '')));
            return ['takeout', 'TIDAK DITAGIH', $alasanT !== '' ? 'Alasan: ' . $alasanT : 'Dikeluarkan dari invoice'];
        }
        $st = (string)($o['status'] ?? 'belum_dicek');
        if ($st === 'kosong') return ['kosong', 'KOSONG', 'barang kosong'];
        if ($st === 'kurang') return ['kurang', 'DIKURANGI', 'tersedia ' . (int)$o['qty_available'] . ' dari ' . (int)$o['qty']];
        if (!empty($o['prepared_at'])) return ['siap', 'DIKEMAS', 'sudah disiapkan'];
        return ['ada', 'TERCATAT', 'pesanan tercatat'];
    }

    /**
     * v41: Langkah perjalanan invoice di Portal Customer disederhanakan menjadi 3 tahap bersih:
     *   1. Order dicatat
     *   2. Dikemas (menyala begitu masuk Mode Siapkan Barang maupun Mode Paket Ready di Admin)
     *   3. Dikirim (menyala begitu masuk Mode Kirim / Drop Ekspedisi di Admin)
     * Kembali: list of [label, keterangan, 'ok'|'now'|'']
     */
    public static function langkah(array $inv, array $orders): array
    {
        $jml = 0; $siap = 0;
        foreach ($orders as $o) {
            if ((int)($o['takeout'] ?? 0) === 1 || (string)($o['status'] ?? '') === 'kosong') continue;
            $jml++;
            if (!empty($o['prepared_at'])) $siap++;
        }
        $kirim = !empty($inv['shipped_at']);
        $sudahReady = !empty($inv['ready_at']) || ($jml > 0 && $siap >= $jml);
        $sedangSiap = !empty($inv['preparing_at']) || $siap > 0 || $sudahReady;
        $cara = KirimRepo::label($inv['ship_method'] ?? '', $inv['ship_note'] ?? '');

        $dikemasOk = $kirim || $sedangSiap;
        $ketDikemas = $kirim
            ? 'Selesai dikemas'
            : ($sudahReady ? 'Siap dikirim' : ($sedangSiap ? ($siap > 0 && $siap < $jml ? $siap . '/' . $jml . ' disiapkan' : 'Sedang dikemas') : 'Menunggu'));

        $done = [true, $dikemasOk, $kirim];
        if ($kirim) $done = [true, true, true];
        $ket = [
            $jml . ' barang',
            $ketDikemas,
            $kirim ? ($cara ?: 'Sudah dikirim') : ($cara ? 'via ' . $cara : 'menunggu'),
        ];
        $label = ['Order dicatat', 'Dikemas', 'Dikirim'];
        $out = []; $nowSet = false;
        foreach ($label as $i => $l) {
            $s = $done[$i] ? 'ok' : '';
            if (!$done[$i] && !$nowSet && $jml > 0) { $s = 'now'; $nowSet = true; }
            $out[] = [$l, $ket[$i], $s];
        }
        return $out;
    }

    /** Posisi pesawat di jalur (0–92%) untuk 3 langkah. */
    public static function posisi(array $langkah): int
    {
        $ok = 0; foreach ($langkah as $l) if ($l[2] === 'ok') $ok++;
        $total = max(2, count($langkah));
        $step = (int)round(88 / ($total - 1));
        return (int)min(92, max(4, ($ok - 1) * $step + 4));
    }

    /**
     * Keadaan tagihan untuk ditampilkan besar-besar.
     * Kembali: ['lunas' => bool, 'label' => 'SISA TAGIHAN'|..., 'nilai' => 'Rp …', 'ket' => '…']
     */
    public static function tagihan(array $inv): array
    {
        $total = (float)$inv['total']; $paid = (float)$inv['paid']; $sisa = (float)$inv['balance'];
        if ($sisa > 0.5) return ['lunas' => false, 'label' => 'Sisa tagihan', 'nilai' => rp($sisa), 'ket' => 'belum dibayar'];
        if ($sisa < -0.5) return ['lunas' => true, 'label' => 'Lebih bayar', 'nilai' => rp(-$sisa), 'ket' => 'jadi saldo / dikembalikan admin'];
        if ($total <= 0.5 && $paid <= 0.5) return ['lunas' => false, 'label' => 'Sisa tagihan', 'nilai' => rp(0), 'ket' => 'belum ada tagihan'];
        return ['lunas' => true, 'label' => 'Status', 'nilai' => 'LUNAS', 'ket' => 'terima kasih!'];
    }
}
