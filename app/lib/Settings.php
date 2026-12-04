<?php
/** Settings - penyimpanan pengaturan key-value dengan cache proses. */
class Settings
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Db::all('SELECT skey, sval FROM settings') as $r) self::$cache[$r['skey']] = $r['sval'];
        }
        return self::$cache;
    }

    public static function get(string $key, $default = ''): string
    {
        $all = self::all();
        $v = $all[$key] ?? null;
        return ($v === null || $v === '') ? (string)$default : (string)$v;
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key, (string)$default);
        return (int)$v;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key, $default ? '1' : '0');
        return in_array(strtolower($v), ['1','true','ya','yes','on'], true);
    }

    public static function set(string $key, $value): void
    {
        self::all(); // pastikan cache terisi penuh dulu, agar tidak menimpa cache dengan satu kunci saja
        $exists = Db::val('SELECT COUNT(*) FROM settings WHERE skey = ?', [$key]);
        if ($exists) Db::update('settings', ['sval' => (string)$value, 'updated_at' => Util::now()], 'skey = :k', ['k' => $key]);
        else Db::insert('settings', ['skey' => $key, 'sval' => (string)$value, 'updated_at' => Util::now()]);
        self::$cache[$key] = (string)$value;
    }

    public static function setMany(array $pairs): void
    {
        foreach ($pairs as $k => $v) self::set($k, $v);
    }

    public static function flush(): void { self::$cache = null; }

    public static function defaults(): array
    {
        return [
            'business_name'        => '@maujastipih',
            'business_legal_name'  => 'MAU JASTIP ID',
            'business_tagline'     => 'Jasa Titip Luar Negeri',
            'business_address'     => '',
            'business_email'       => '',
            'domain'               => 'maujastipih.com',
            'seo_title'            => 'Mau Jastip Ih (@maujastipih) — Jasa Titip Luar Negeri Terpercaya (Jepang, Korea, Bangkok, Malaysia)',
            'seo_description'      => 'Titip belanja luar negeri resmi & transparan bersama Mau Jastip Ih (@maujastipih). Cek invoice, status barang, pilih ekspedisi J&T / Paxel / CO Shopee, dan lacak resi otomatis di maujastipih.com.',
            'seo_keywords'         => 'jastip, mau jastip ih, maujastipih, jasa titip luar negeri, jastip jepang, jastip korea, jastip bangkok, jastip malaysia, jastip singapore, jastip terpercaya',
            'seo_google_verify'    => '',
            'logo_path'            => '',
            'favicon_path'         => '',
            'wa_admin'             => '',
            'link_tiktok'          => '',
            'link_instagram'       => '',
            'link_group'           => '',
            'link_community'       => '',
            'bank_name'            => 'BCA',
            'bank_account'         => '8090900090',
            'bank_holder'          => 'ADRIAN VALENTINO',
            'qris_path'            => '',
            'invoice_cycle_days'   => '2',
            'invoice_anchor_date'  => '2026-01-01',
            'invoice_cutoff_time'  => '23:59',
            'invoice_number_format'=> 'INV-{TRIP}-{SEQ3}',
            'invoice_prefix'       => 'INV',
            'invoice_show_photo'   => '0',
            'portal_pin_wajib'     => '1',
            'portal_pilih_kurir'   => '1',
            'statistik_aktif'      => '1',
            'referral_aktif'       => '0',
            'referral_hadiah_pengajak' => '0',
            'referral_hadiah_teman'    => '0',
            'referral_min_belanja'     => '0',
            'referral_maks_teman'      => '0',
            'portal_kurir_aktif'   => 'shopee_jne,shopee_pos,shopee_jtc,shopee_jtr,jnt,paxel,ojek,ambil',
            'portal_pin_wa_template' => "Halo kak {nama} 👋 Biar data belanja kakak makin aman, sekarang masuk invoice pakai PIN 6 angka buatan kakak sendiri (tidak perlu lagi 4 digit nomor WA). Buka {link}, cari nama kakak, lalu ikuti langkah \"Buat PIN\" — cuma sekali, sekitar 1 menit. Kalau bingung, balas chat ini ya, nanti aku bantu 🙏",
            'invoice_notes'        => 'Mohon koreksi apabila terdapat kesalahan pada rincian barang atau pembayaran. Jika tidak ada koreksi kami akan anggap benar sesuai dengan Invoice yang dikirimkan.',
            'payment_terms'        => 'Pembayaran hanya melalui rekening resmi atau QRIS yang tercantum. Konfirmasi pembayaran dengan mengirim bukti transfer ke WhatsApp admin.',
            'shipping_terms'       => 'Pengiriman dilakukan setelah pelunasan. Metode: Checkout Shopee (JNE Reguler / POS Indonesia Reguler / J&T Cargo / JTR), J&T Express, Paxel, ojek instan, atau ambil sendiri sesuai pilihan customer.',
            'refund_policy'        => 'Barang kosong akan di-takeout dari invoice. Kelebihan pembayaran dapat direfund, disimpan sebagai store credit, atau dialihkan ke invoice berikutnya.',
            'wa_mode'              => 'semi',
            'wa_api_phone_id'      => '',
            'wa_api_token'         => '',
            'wa_api_template'      => '',
            'wa_message_template'  => "Halo {nama} 👋\n\nBerikut invoice {no_invoice} periode {periode} dari {bisnis}.\n\nTotal tagihan: {total}\nSudah dibayar: {dibayar}\nSisa tagihan: {sisa}\n\nDetail invoice: {link}\n\n{rekening}\n\nTerima kasih sudah titip bareng kami 🩵",
            'portal_verify_mode'   => 'wa4',
            'shopee_ekspedisi'     => 'JNE Reguler, POS Indonesia Reguler, J&T Cargo, JTR',
            'payment_methods'      => 'BCA, QRIS, Checkout Resi Shopee, ShopeePay, Gopay, Dana, OVO, LinkAja, FLIP, SeaBank, BSI, Mandiri, BRI, Tunai',

            // ---- teks portal customer ----
            'portal_badge'         => 'Your happy shopping partner',
            'portal_headline'      => 'Belanja dari mana pun, kami yang bawain pulang',
            'portal_live_judul'    => 'Admin sedang live?',
            'portal_live_teks'     => 'Kirim pesan atau bukti DP dulu ya. Kami balas setelah sesi live selesai.',
            'portal_cta_wa'        => 'Chat WhatsApp',
            'portal_cari_judul'    => 'Cek invoice kamu',
            'portal_cari_placeholder' => 'Ketik nama yang kamu pakai saat order…',
            'portal_cari_tombol'   => 'Cari invoice',
            'portal_cari_catatan'  => 'Demi keamanan, detail invoice tidak langsung terbuka hanya dengan nama.',
            'portal_hasil_judul'   => 'Ini kamu, kan?',
            'portal_dp_badge'      => 'Customer baru?',
            'portal_dp_judul'      => 'Amankan slot belanjamu dengan DP',
            'portal_dp_teks'       => 'Tidak perlu menunggu admin selesai live. Transfer DP, kirim buktinya ke WhatsApp, dan titipanmu langsung masuk antrean.',
            'portal_dp_tombol_qris'  => 'Lihat QRIS',
            'portal_dp_tombol_bukti' => 'Kirim bukti DP',
            'portal_rek_label'     => 'Rekening DP resmi',
            'portal_cara_judul'    => 'Cara order, gampang kok',
            'portal_cara_ket'      => 'Tiga langkah saja dari titip sampai barang sampai rumah.',
            'portal_cara1_judul'   => 'Titip barangmu',
            'portal_cara1_teks'    => 'Sebut nama dan barang lewat live TikTok, grup WhatsApp, Instagram, atau chat langsung ke admin.',
            'portal_cara2_judul'   => 'Bayar DP',
            'portal_cara2_teks'    => 'Transfer ke rekening resmi atau QRIS di halaman ini, lalu kirim buktinya ke WhatsApp admin.',
            'portal_cara3_judul'   => 'Terima invoice & barang',
            'portal_cara3_teks'    => 'Invoice dikirim rutin ke WhatsApp. Setelah lunas, barang dikirim lewat J&T, Paxel, atau checkout Shopee.',
            'portal_kanal_judul'   => 'Temukan kami di sini',
            'portal_kanal_ket'     => 'Pilih kanal yang paling nyaman buat kamu.',
            'portal_wa_label'      => 'WhatsApp admin',
            'portal_wa_ket'        => 'Tanya stok, titip PC, atau kirim bukti transfer',
            'portal_grup_label'    => 'Grup WhatsApp',
            'portal_grup_ket'      => 'Update live dan daftar barang terbaru',
            'portal_community_label' => 'Community WhatsApp',
            'portal_community_ket' => 'Info perjalanan dan pengumuman penting',
            'portal_ig_label'      => 'Instagram',
            'portal_ig_ket'        => 'Katalog, jadwal, dan inspirasi titipan',
            'portal_tiktok_label'  => 'TikTok',
            'portal_tiktok_ket'    => 'Tonton live shopping dan pilih barang',
            'portal_faq_judul'     => 'Pertanyaan yang sering muncul',
            'portal_faq_ket'       => 'Kalau masih bingung, langsung chat admin ya.',
            'portal_faq1_t'        => 'Kapan invoice saya dikirim?',
            'portal_faq1_j'        => 'Invoice dirapikan setiap 2 hari sekali, lalu dikirim ke WhatsApp kamu berupa gambar dan PDF. Kamu juga bisa membukanya sendiri di halaman ini kapan saja.',
            'portal_faq2_t'        => 'Kenapa harus verifikasi dulu?',
            'portal_faq2_j'        => 'Supaya rincian belanja dan tagihanmu tidak bisa dilihat orang lain yang kebetulan tahu namamu.',
            'portal_faq3_t'        => 'Bagaimana kalau barang kosong di toko?',
            'portal_faq3_j'        => 'Barang kosong akan dikeluarkan dari invoice. Kelebihan pembayaran bisa direfund, disimpan sebagai store credit, atau dialihkan ke invoice berikutnya.',
            'portal_faq4_t'        => 'Pengirimannya pakai apa?',
            'portal_faq4_j'        => 'Checkout Shopee, J&T Express, atau Paxel sesuai pilihan kamu. Pengiriman dilakukan setelah pelunasan.',
            'portal_minta_badge'   => 'Butuh cepat?',
            'portal_minta_judul'   => 'Minta admin segera merespon',
            'portal_minta_teks'    => 'Kalau chat WhatsApp kamu belum dibalas, kirim permintaan lewat tombol ini. Pesannya masuk langsung ke sistem kami dan ditandai belum dibaca, jadi tidak tertimbun chat lain.',
            'portal_minta_tombol'  => 'Minta direspon sekarang',
            'portal_minta_modal_ket' => 'Tulis singkat saja keperluannya, admin akan menghubungi kamu.',
            'portal_minta_placeholder' => 'Contoh: mau tanya kapan barang saya dikirim ya kak',
            'portal_minta_catatan' => 'Satu pesan cukup ya — pesan berikutnya baru bisa dikirim beberapa menit lagi.',
            'portal_footer_ket'    => 'Invoice dikirim rutin setiap 2 hari sekali ke WhatsApp kamu.',
            'portal_aman'          => 'Pembayaran hanya melalui rekening resmi atau QRIS yang tercantum di halaman ini.',

            // ---- logo kanal ----
            'icon_wa'          => '',
            'icon_grup'        => '',
            'icon_community'   => '',
            'icon_ig'          => '',
            'icon_tiktok'      => '',
            'icon_bank'        => '',
            'base_currency'        => 'IDR',
            'shipper_name'         => 'MAU JASTIP ID',
            'shipper_phone'        => '',
            'shipper_province'     => '',
            'shipper_city'         => '',
            'shipper_district'     => '',
            'shipper_address'      => '',
            'jnt_default_service'  => 'EZ',
            'jnt_default_category' => 'MAKANAN LAINNYA',
            'jnt_payment_method'   => 'TUNAI',
            'jnt_default_weight'   => '1',
            'fx_warn_pct'          => '30',
            'timezone'             => 'Asia/Jakarta',
            // ---- v1.9.0 : Ready Stock, Poin, referral bertingkat ----
            'rs_aktif'             => '1',
            'rs_bayar_menit'       => '120',
            'rs_admin_jam'         => '24',
            'rs_maks_qty'          => '20',
            'rs_maks_tahan'        => '5000000',
            'poin_aktif'           => '1',
            'poin_rp_per_poin'     => '1000',
            'poin_masa_hari'       => '365',
            'poin_pengingat_hari'  => '30',
            'poin_bonus_daftar'    => '0',
            'poin_bonus_ulasan'    => '0',
            'referral_tier_aktif'  => '0',
        ];
    }

    public static function seedDefaults(): void
    {
        $existing = self::all();
        foreach (self::defaults() as $k => $v) {
            if (!array_key_exists($k, $existing)) self::set($k, $v);
        }
    }
}
