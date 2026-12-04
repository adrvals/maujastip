<?php
/**
 * Icon - ikon garis (stroke) inline SVG, mengikuti warna teks induknya.
 * Dipakai di menu, kartu, dan tombol agar tampilan konsisten tanpa memuat pustaka ikon.
 */
class Icon
{
    private const P = [
        // ikon kecil untuk taburan & satelit di portal
        'bel'       => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'video'     => '<rect x="2" y="5" width="14" height="14" rx="3"/><path d="m22 8-6 4 6 4Z"/>',
        'jaringan'  => '<circle cx="12" cy="5" r="2.6"/><circle cx="5" cy="18" r="2.6"/><circle cx="19" cy="18" r="2.6"/><path d="M10.6 7.2 6.5 15.6"/><path d="m13.4 7.2 4.1 8.4"/><path d="M7.6 18h8.8"/>',
        'bintang'   => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9Z"/>',
        'label'     => '<path d="M20.6 12.6 12.4 20.8a2 2 0 0 1-2.8 0l-6.4-6.4a2 2 0 0 1-.6-1.4V4.8A1.8 1.8 0 0 1 4.4 3h8.2a2 2 0 0 1 1.4.6l6.6 6.6a2 2 0 0 1 0 2.4Z"/><circle cx="7.5" cy="7.5" r="1.4"/>',
        'pin'       => '<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11Z"/><circle cx="12" cy="10" r="2.6"/>',
        'catatan'   => '<rect x="4" y="3" width="16" height="18" rx="3"/><path d="M8 8h8"/><path d="M8 12h8"/><path d="M8 16h5"/>',
        'suka'      => '<path d="M7 22V11l4.5-9A2.5 2.5 0 0 1 14 4.6L13 9h5.6a2.4 2.4 0 0 1 2.3 3l-1.8 7a2.4 2.4 0 0 1-2.3 1.8H7Z"/><rect x="2" y="11" width="5" height="11" rx="1.6"/>',
        'kamera'    => '<path d="M4 8h3l1.5-2h7L17 8h3a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2Z"/><circle cx="12" cy="14" r="3.4"/>',
        // satu ikon, banyak raut wajah — dipakai untuk reaksi saat ikon disentuh/diklik
        'wajah-senyum' => '<circle cx="12" cy="12" r="9"/><path d="M9 10.2h.01"/><path d="M15 10.2h.01"/><path d="M8.6 14.4a4.6 4.6 0 0 0 6.8 0"/>',
        'wajah-wow'    => '<circle cx="12" cy="12" r="9"/><path d="M9 9.6h.01"/><path d="M15 9.6h.01"/><ellipse cx="12" cy="15.2" rx="2.2" ry="2.6"/>',
        'wajah-kedip'  => '<circle cx="12" cy="12" r="9"/><path d="M7.6 10.4a2 2 0 0 1 2.8 0"/><path d="M15 10.2h.01"/><path d="M8.6 14.4a4.6 4.6 0 0 0 6.8 0"/>',
        'wajah-cinta'  => '<circle cx="12" cy="12" r="9"/><path d="M9 9.4a1.4 1.4 0 0 1 2 0 1.4 1.4 0 0 1 0 1.9L10 12.4 9 11.3a1.4 1.4 0 0 1 0-1.9Z"/><path d="M14 9.4a1.4 1.4 0 0 1 2 0 1.4 1.4 0 0 1 0 1.9l-1 1.1-1-1.1a1.4 1.4 0 0 1 0-1.9Z"/><path d="M8.8 15a4.4 4.4 0 0 0 6.4 0"/>',
        'titik3'    => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
        'dashboard' => '<rect x="3" y="3" width="7" height="8" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="11" width="7" height="10" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/>',
        'pen'       => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'bag'       => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'users'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'invoice'   => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v5h6"/><path d="M8 13h8"/><path d="M8 17h5"/>',
        'box'       => '<path d="M21 8v8a2 2 0 0 1-1 1.73l-7 4a2 2 0 0 1-2 0l-7-4A2 2 0 0 1 3 16V8a2 2 0 0 1 1-1.73l7-4a2 2 0 0 1 2 0l7 4A2 2 0 0 1 21 8Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
        'truck'     => '<path d="M14 18V6a1 1 0 0 0-1-1H2a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h2"/><path d="M14 9h4l4 4v4a1 1 0 0 1-1 1h-1"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'bank'      => '<path d="M3 21h18"/><path d="M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/>',
        'wallet'    => '<path d="M20 12V8a2 2 0 0 0-2-2H5a2 2 0 0 1 0-4h13"/><path d="M3 6v12a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-4"/><circle cx="17" cy="14" r="1.4"/>',
        'coins'     => '<circle cx="8" cy="8" r="5"/><path d="M18.1 6.2a5 5 0 0 1 0 11.6"/><path d="M7 15.9A5 5 0 0 0 16 19"/>',
        'chart'     => '<path d="M3 3v18h18"/><path d="m7 15 3-4 3 3 5-7"/>',
        'exchange'  => '<path d="M3 8h14l-3-3"/><path d="M21 16H7l3 3"/>',
        'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-2.7 1.1V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 7 19.4a1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0-1.1-2.7H1a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 2.6 7a1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.6 1.6 0 0 0 7 2.6h.1A1.6 1.6 0 0 0 8.6 1V1a2 2 0 1 1 4 0v.1A1.6 1.6 0 0 0 15 2.6"/>',
        'gear'      => '<circle cx="12" cy="12" r="3.2"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
        'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'globe'     => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a15 15 0 0 1 0 18a15 15 0 0 1 0-18Z"/>',
        'power'     => '<path d="M12 3v9"/><path d="M6.3 6.3a8 8 0 1 0 11.4 0"/>',
        'upload'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 9 5-5 5 5"/><path d="M12 4v12"/>',
        'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 11 5 5 5-5"/><path d="M12 16V4"/>',
        'send'      => '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4Z"/>',
        'search'    => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'plus'      => '<path d="M12 5v14M5 12h14"/>',
        'check'     => '<path d="M20 6 9 17l-5-5"/>',
        'link'      => '<path d="M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1"/><path d="M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/>',
        'palette'   => '<path d="M12 21a9 9 0 1 1 9-9c0 2-1.6 3-3 3h-2a2 2 0 0 0-1.5 3.3A1.8 1.8 0 0 1 12 21Z"/><circle cx="7.5" cy="10.5" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16.5" cy="10.5" r="1"/>',
        'plane'     => '<path d="M17.8 19.2 16 11l3.5-3.5a2.1 2.1 0 0 0-3-3L13 8 4.8 6.2a1 1 0 0 0-1 1.6l5.4 4-2.4 2.4-2.6-.6-1 1 3.4 2 2 3.4 1-1-.6-2.6 2.4-2.4 4 5.4a1 1 0 0 0 1.6-1Z"/>',
        'shield'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'sparkle'   => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4"/><path d="m6.3 6.3 2.8 2.8M14.9 14.9l2.8 2.8M17.7 6.3l-2.8 2.8M9.1 14.9l-2.8 2.8"/>',
        'chat'      => '<path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.9-.9L3 21l1.9-4.6A8.4 8.4 0 0 1 21 11.5Z"/>',
        'copy'      => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'qr'        => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM19 19h2v2h-2zM14 19h2v2h-2zM19 14h2v2h-2z"/>',
        'file'      => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/>',
        'heart'     => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1L12 21l7.7-7.6 1.1-1a5.5 5.5 0 0 0 0-7.8Z"/>',
        'menu'      => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'arrow'     => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'image'     => '<rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.6"/><path d="m21 15-5-5L5 21"/>',
        'edit'      => '<path d="M11 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5"/><path d="M18.5 2.5a2.1 2.1 0 0 1 3 3L12 15l-4 1 1-4Z"/>',
    ];

    /** Logo merek (bentuk isi/fill) supaya customer langsung mengenali kanalnya. */
    private const MEREK = [
        'whatsapp'  => '<path d="M12.04 2A9.9 9.9 0 0 0 2.1 11.9c0 1.75.46 3.46 1.34 4.97L2 22l5.28-1.38a9.9 9.9 0 0 0 4.76 1.21h.01a9.9 9.9 0 0 0 9.93-9.9A9.9 9.9 0 0 0 12.04 2Zm0 18.05h-.01a8.2 8.2 0 0 1-4.19-1.15l-.3-.18-3.13.82.84-3.05-.2-.31a8.2 8.2 0 0 1-1.26-4.38 8.24 8.24 0 0 1 14.07-5.83 8.2 8.2 0 0 1 2.42 5.84 8.24 8.24 0 0 1-8.24 8.24Zm4.52-6.17c-.25-.13-1.47-.72-1.69-.8-.23-.09-.39-.13-.56.12-.16.25-.64.8-.78.97-.15.16-.29.18-.53.06-.25-.13-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.71-.14-.25-.01-.38.11-.5.11-.11.25-.29.37-.43.13-.15.17-.25.25-.41.09-.17.04-.31-.02-.44-.06-.12-.56-1.35-.77-1.84-.2-.49-.4-.42-.56-.43h-.47c-.16 0-.43.06-.65.31-.23.25-.86.84-.86 2.05s.88 2.38 1 2.54c.13.17 1.74 2.66 4.21 3.73.59.25 1.05.4 1.4.52.59.19 1.13.16 1.55.1.47-.07 1.47-.6 1.67-1.18.21-.58.21-1.07.15-1.18-.06-.11-.23-.17-.47-.29Z"/>',
        'instagram' => '<path d="M12 2.2c3.2 0 3.58.01 4.85.07 1.17.05 1.8.25 2.23.41.56.22.96.48 1.38.9.42.42.68.82.9 1.38.16.42.36 1.06.41 2.23.06 1.27.07 1.65.07 4.85s-.01 3.58-.07 4.85c-.05 1.17-.25 1.8-.41 2.23-.22.56-.48.96-.9 1.38-.42.42-.82.68-1.38.9-.42.16-1.06.36-2.23.41-1.27.06-1.65.07-4.85.07s-3.58-.01-4.85-.07c-1.17-.05-1.8-.25-2.23-.41-.56-.22-.96-.48-1.38-.9-.42-.42-.68-.82-.9-1.38-.16-.42-.36-1.06-.41-2.23C2.21 15.58 2.2 15.2 2.2 12s.01-3.58.07-4.85c.05-1.17.25-1.8.41-2.23.22-.56.48-.96.9-1.38.42-.42.82-.68 1.38-.9.42-.16 1.06-.36 2.23-.41C8.42 2.21 8.8 2.2 12 2.2Zm0 1.8c-3.15 0-3.5.01-4.74.07-1.14.05-1.76.24-2.17.4-.55.21-.94.47-1.35.88-.41.41-.67.8-.88 1.35-.16.41-.35 1.03-.4 2.17C2.41 10.1 2.4 10.45 2.4 12s.01 1.9.07 3.13c.05 1.14.24 1.76.4 2.17.21.55.47.94.88 1.35.41.41.8.67 1.35.88.41.16 1.03.35 2.17.4 1.24.06 1.59.07 4.73.07s3.5-.01 4.74-.07c1.14-.05 1.76-.24 2.17-.4.55-.21.94-.47 1.35-.88.41-.41.67-.8.88-1.35.16-.41.35-1.03.4-2.17.06-1.24.07-1.59.07-3.13s-.01-1.9-.07-3.13c-.05-1.14-.24-1.76-.4-2.17a3.6 3.6 0 0 0-.88-1.35 3.6 3.6 0 0 0-1.35-.88c-.41-.16-1.03-.35-2.17-.4C15.5 4.01 15.15 4 12 4Zm0 3.05a4.95 4.95 0 1 1 0 9.9 4.95 4.95 0 0 1 0-9.9Zm0 1.8a3.15 3.15 0 1 0 0 6.3 3.15 3.15 0 0 0 0-6.3Zm5.15-3.2a1.16 1.16 0 1 1 0 2.32 1.16 1.16 0 0 1 0-2.32Z"/>',
        'tiktok'    => '<path d="M16.6 5.82A4.28 4.28 0 0 1 15.54 3h-3.09v12.4a2.59 2.59 0 0 1-2.59 2.5 2.59 2.59 0 1 1 .77-5.06v-3.1a5.66 5.66 0 0 0-.77-.05A5.68 5.68 0 1 0 15.54 15V9.01a7.35 7.35 0 0 0 4.3 1.38V7.3a4.29 4.29 0 0 1-3.24-1.48Z"/>',
        'shopee'    => '<path d="M12 2c2.2 0 4 1.79 4 4h3.2c.55 0 1 .45 1 1l-.7 12.1a2.9 2.9 0 0 1-2.9 2.9H7.4a2.9 2.9 0 0 1-2.9-2.9L3.8 7c0-.55.45-1 1-1H8c0-2.21 1.8-4 4-4Zm0 1.9A2.1 2.1 0 0 0 9.9 6h4.2A2.1 2.1 0 0 0 12 3.9Zm.2 6.1c-1.8 0-3.05 1.02-3.05 2.5 0 1.36 1.01 2.02 2.53 2.5 1.28.4 1.6.7 1.6 1.2 0 .53-.5.87-1.28.87-.9 0-1.72-.32-2.35-.75l-.6 1.5c.72.5 1.83.83 2.9.83 1.94 0 3.2-1 3.2-2.55 0-1.3-.83-2-2.5-2.55-1.32-.44-1.63-.7-1.63-1.14 0-.45.42-.79 1.2-.79.8 0 1.5.26 2.02.55l.6-1.48A5.1 5.1 0 0 0 12.2 10Z"/>',
        'bank'      => '<path d="M12 2 2 7v2h20V7L12 2Zm-7 9v7H3v2h18v-2h-2v-7h-2v7h-3v-7h-2v7H9v-7H7v7H5v-7Z"/>',
        'kirim'     => '<path d="M3 6a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v9h2.6l3.4 3.4V18a1 1 0 0 1-1 1h-1.2a2.4 2.4 0 0 1-4.6 0H9.8a2.4 2.4 0 0 1-4.6 0H4a1 1 0 0 1-1-1V6Zm4.5 12.6a1 1 0 1 0 0-2 1 1 0 0 0 0 2Zm9 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z"/>',
    ];

    /** Logo merek/kanal. Kembalikan SVG isi penuh, bukan garis. */
    public static function merek(string $name, int $size = 20): string
    {
        $d = self::MEREK[$name] ?? null;
        if ($d === null) return self::svg($name, $size);
        return '<svg class="ikon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" '
             . 'fill="currentColor" aria-hidden="true">' . $d . '</svg>';
    }

    /**
     * Ikon kanal: pakai gambar yang diunggah admin bila ada, kalau tidak pakai logo bawaan.
     * @param string $settingKey kunci pengaturan berisi path gambar (mis. icon_wa)
     */
    public static function kanal(string $settingKey, string $bawaan, int $size = 20): string
    {
        $path = $settingKey !== '' ? Settings::get($settingKey) : '';
        if ($path !== '') {
            return '<img class="ikon-unggah" src="' . Util::e(Util::asset($path)) . '" alt="" '
                 . 'width="' . $size . '" height="' . $size . '" style="width:' . $size . 'px;height:' . $size . 'px;object-fit:contain">';
        }
        return self::merek($bawaan, $size);
    }

    public static function svg(string $name, int $size = 20, string $extraClass = ''): string
    {
        $d = self::P[$name] ?? self::P['dashboard'];
        return '<svg class="ikon ' . htmlspecialchars($extraClass, ENT_QUOTES) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" '
             . 'fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
             . $d . '</svg>';
    }

    public static function has(string $name): bool { return isset(self::P[$name]); }
}
