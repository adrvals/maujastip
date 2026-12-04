<?php
/**
 * Konten — isi website customer yang bisa diubah dari admin (CMS).
 */
class Konten
{
    public const TRIP_STATUS = ['BUKA' => 'BUKA', 'PENUH' => 'PENUH', 'SELESAI' => 'SELESAI'];

    /** Skema isian teks per kelompok: kunci => [label, jenis, bawaan, petunjuk] */
    public static function skema(): array
    {
        return [
            'seo' => ['judul' => '🔍 SEO Google Search (Judul & Kata Kunci Pencarian)', 'isian' => [
                'seo_title'         => ['Judul Website di Google Search (Title)', 'text', 'Mau Jastip Ih (@maujastipih) — Jasa Titip Luar Negeri Terpercaya (Jepang, Korea, Bangkok, Malaysia)', 'Judul biru yang muncul saat orang mencari "Jastip" atau "Mau Jastip Ih" di Google. Bisa diubah kapan saja sesuai trip yang sedang ramai.'],
                'seo_description'   => ['Deskripsi di Bawah Judul Google (Meta Description)', 'area', 'Titip belanja luar negeri resmi & transparan bersama Mau Jastip Ih (@maujastipih). Cek invoice, status barang, pilih ekspedisi J&T / Paxel / CO Shopee, dan lacak resi otomatis di maujastipih.com.', 'Kalimat ringkas (120–160 karakter) yang tampil di bawah judul pada hasil pencarian Google & pratinjau link WhatsApp.'],
                'seo_keywords'      => ['Kata Kunci Pencarian Google (Keywords)', 'area', 'jastip, mau jastip ih, maujastipih, jasa titip luar negeri, jastip jepang, jastip korea, jastip bangkok, jastip malaysia, jastip singapore, jastip terpercaya', 'Pisahkan dengan koma. Contoh: jastip jepang, jastip korea, mau jastip ih, jasa titip terpercaya.'],
                'seo_google_verify' => ['Kode Verifikasi Google Search Console (Opsional)', 'text', '', 'Jika mendaftarkan maujastipih.com di Google Search Console (pilih metode HTML Tag), tempel kode content="..." di sini. Sitemap XML otomatis tersedia di ?r=api/sitemap.'],
            ]],
            'hero' => ['judul' => 'Bagian atas (hero)', 'isian' => [
                'web_hero_badge'   => ['Badge pengumuman trip', 'text', '', 'Kosongkan = otomatis "Trip … sedang buka" dari trip berstatus BUKA'],
                'web_hero_judul'   => ['Judul utama', 'text', 'Belanja dari mana pun, kami yang', ''],
                'web_hero_sorot'   => ['Teks yang di-highlight', 'text', 'bawain pulang.', 'Tampil dengan garis sorot di bawah judul'],
                'web_hero_desk'    => ['Deskripsi', 'area', 'Titip barang favoritmu dari luar negeri dengan mudah, aman, dan transparan.', ''],
                'web_hero_tombol1' => ['Tombol utama', 'text', 'Mulai request barang', ''],
                'web_hero_tombol2' => ['Tombol kedua (WhatsApp)', 'text', 'Chat WhatsApp', ''],
                'web_cek_label'    => ['Judul kolom cek invoice', 'text', 'Cek invoice kamu', ''],
                'web_cek_ph'       => ['Placeholder cek invoice', 'text', 'Ketik nama kamu…', ''],
                'web_cek_tombol'   => ['Tombol cek invoice', 'text', 'Cari invoice', ''],
                'web_cek_ket'      => ['Keterangan di bawah kolom cek', 'text', '', 'Kosongkan = otomatis sesuai mode verifikasi'],
                'web_hero_balon' => ['Balon ucapan maskot', 'text', 'Halo! Mau titip apa? 👋', 'Kosongkan untuk menyembunyikan'],
                'web_hero_coretan' => ['Tulisan tangan di ilustrasi', 'text', 'Titip sekarang, lebih tenang nanti ♡', 'Kosongkan untuk menyembunyikan'],
                'web_status_admin' => ['Pesan status admin', 'text', '', 'mis. "Admin sedang live — kirim bukti DP dulu ya". Kosongkan untuk menyembunyikan'],
            ]],
            'tentang' => ['judul' => 'Tentang kami & statistik', 'isian' => [
                'web_tentang_judul' => ['Judul tentang kami', 'text', 'Teman titip belanja dari luar negeri.', ''],
                'web_tentang_teks'  => ['Cerita singkat', 'area', 'Kami membantu mendapatkan barang favoritmu dengan proses mudah dan terpercaya.', ''],
                'web_tentang_tombol' => ['Tombol tentang kami', 'text', 'Kenalan lebih lanjut', ''],
                'web_stat_angka'    => ['Angka customer', 'text', '', 'Kosongkan = dihitung otomatis dari data customer'],
                'web_stat_akhiran'  => ['Akhiran angka', 'text', '+', ''],
                'web_stat_ket'      => ['Keterangan angka', 'text', 'customer terlayani', ''],
            ]],
            'unggul' => ['judul' => 'Keunggulan (ikon terkunci)', 'isian' => [
                'web_unggul_eb'     => ['Label kecil bagian keunggulan', 'text', 'Kenapa titip di sini?', ''],
                'web_unggul_judul'  => ['Judul bagian keunggulan', 'text', 'Belanja tenang, tanpa drama.', ''],
                'web_unggul1_judul' => ['Judul 1 · ikon invoice', 'text', 'Invoice transparan', ''],
                'web_unggul1_teks'  => ['Deskripsi 1', 'text', 'Cek tagihan, DP, dan status barang dengan mudah.', ''],
                'web_unggul2_judul' => ['Judul 2 · ikon koin', 'text', 'Uang kembali otomatis', ''],
                'web_unggul2_teks'  => ['Deskripsi 2', 'text', 'Barang kosong? Kelebihan bayar jadi saldo atau direfund.', ''],
                'web_unggul3_judul' => ['Judul 3 · ikon kotak', 'text', 'Dicek satu per satu', ''],
                'web_unggul3_teks'  => ['Deskripsi 3', 'text', 'Setiap barang diperiksa sebelum dikemas.', ''],
                'web_unggul4_judul' => ['Judul 4 · ikon truk', 'text', 'Kirim fleksibel', ''],
                'web_unggul4_teks'  => ['Deskripsi 4', 'text', 'CO Shopee, J&T, atau cara lain sesuai kebutuhanmu.', ''],
            ]],
            'cara' => ['judul' => 'Cara order (3 langkah)', 'isian' => [
                'web_cara_judul'  => ['Judul bagian', 'text', 'Cara order, gampang kok', ''],
                'web_cara1_judul' => ['Langkah 1', 'text', 'Titip barangmu', ''],
                'web_cara1_teks'  => ['Keterangan 1', 'text', 'Kirim list barang lewat WA, IG, TikTok, atau form.', ''],
                'web_cara2_judul' => ['Langkah 2', 'text', 'Bayar DP', ''],
                'web_cara2_teks'  => ['Keterangan 2', 'text', 'Transfer ke rekening/QRIS dan kirim bukti ke admin.', ''],
                'web_cara3_judul' => ['Langkah 3', 'text', 'Terima invoice & barang', ''],
                'web_cara3_teks'  => ['Keterangan 3', 'text', 'Invoice dikirim lewat WA. Barang siap dikirim.', ''],
                'web_cara4_judul' => ['Langkah akhir', 'text', 'Sampai rumah', ''],
                'web_cara4_teks'  => ['Keterangan akhir', 'text', 'Barang titipanmu tiba dengan aman.', ''],
            ]],
            'trip' => ['judul' => 'Teks bagian trip', 'isian' => [
                'web_trip_judul' => ['Judul bagian trip', 'text', 'Mau titip dari mana?', ''],
                'web_trip_next'  => ['Kartu trip berikutnya', 'text', 'Next trip? Stay tuned!', 'Kosongkan untuk menyembunyikan kartu ini'],
                'web_kota_asal'  => ['Kode kota asal di tiket', 'text', 'JKT', 'mis. JKT, SUB, BDG'],
            ]],
            'testi' => ['judul' => 'Teks bagian testimoni', 'isian' => [
                'web_testi_judul' => ['Judul bagian testimoni', 'text', 'Apa kata mereka?', ''],
            ]],
            'form' => ['judul' => 'Form request barang', 'isian' => [
                'web_form_judul'    => ['Judul form', 'text', 'Request barang titipan', ''],
                'web_form_desk'     => ['Deskripsi form', 'area', 'Tulis barang incaranmu, admin akan mengecek ketersediaannya dan menghubungimu lewat WhatsApp.', ''],
                'web_form_l_nama'   => ['Label nama', 'text', 'Nama kamu', ''],
                'web_form_ph_nama'  => ['Placeholder nama', 'text', 'nama yang biasa dipakai saat order', ''],
                'web_form_l_wa'     => ['Label WhatsApp', 'text', 'No. WhatsApp', ''],
                'web_form_ph_wa'    => ['Placeholder WhatsApp', 'text', '08xxxxxxxxxx', ''],
                'web_form_l_barang' => ['Label barang', 'text', 'Nama barang', ''],
                'web_form_ph_barang'=> ['Placeholder barang', 'text', 'contoh: Uniqlo Airism UV, hitam, size L', ''],
                'web_form_l_jumlah' => ['Label jumlah', 'text', 'Jumlah', ''],
                'web_form_l_foto'   => ['Label foto', 'text', 'Foto barang', ''],
                'web_form_l_catatan'=> ['Label catatan', 'text', 'Catatan', ''],
                'web_form_ph_catatan'=> ['Placeholder catatan', 'text', 'link, warna, ukuran, atau info lain', ''],
                'web_form_tombol'   => ['Teks tombol kirim', 'text', 'Kirim request', ''],
                'web_form_sukses'   => ['Pesan sukses', 'area', 'Request kamu sudah masuk ke admin 🙌 Kami cek ketersediaannya lalu menghubungi kamu lewat WhatsApp.', ''],
            ]],
            'bayar' => ['judul' => 'Pembayaran', 'isian' => [
                'bank_name'         => ['Nama bank', 'text', 'BCA', ''],
                'bank_account'      => ['Nomor rekening', 'text', '', 'Angka saja'],
                'bank_holder'       => ['Atas nama', 'text', '', ''],
                'web_bayar_judul'   => ['Judul bagian', 'text', 'Amankan slot belanjamu dengan DP', ''],
                'web_bayar_desk'    => ['Deskripsi', 'area', 'Transfer DP, lalu kirim bukti pembayaran melalui WhatsApp admin.', ''],
                'web_bayar_instruksi' => ['Instruksi pembayaran', 'area', "Transfer DP sesuai nominal dari admin\nKirim bukti transfer lewat WhatsApp\nTitipan langsung masuk antrean belanja", 'Satu baris = satu langkah'],
            ]],
            'kanal' => ['judul' => 'Kanal kontak (ikon terkunci)', 'isian' => [
                'wa_admin'        => ['Nomor WhatsApp admin', 'text', '', 'mis. 0812xxxx'],
                'link_instagram'  => ['Link Instagram', 'url', '', 'Kosongkan untuk menyembunyikan'],
                'link_tiktok'     => ['Link TikTok', 'url', '', ''],
                'link_group'      => ['Link grup WhatsApp', 'url', '', ''],
                'link_community'  => ['Link community WhatsApp', 'url', '', ''],
                'web_kanal_judul' => ['Judul kotak kanal', 'text', 'Temukan kami di sini', ''],
                'web_kanal_desk'  => ['Deskripsi kontak', 'text', 'Pilih kanal yang paling nyaman buat kamu.', ''],
            ]],
            'faq' => ['judul' => 'Teks bagian FAQ', 'isian' => [
                'web_faq_judul' => ['Judul bagian FAQ', 'text', 'Pertanyaan yang sering muncul', ''],
            ]],
            'footer' => ['judul' => 'Footer', 'isian' => [
                'web_footer_desk'   => ['Deskripsi brand', 'text', 'Titip mudah, sampai rumahmu.', ''],
                'web_footer_kontak' => ['Info kontak', 'text', '', 'mis. jam operasional admin'],
                'web_footer_tahun'  => ['Tahun copyright', 'text', '', 'Kosongkan = tahun berjalan'],
                'web_footer_links'  => ['Tautan footer', 'area', "Home | #top\nCek Invoice | #cek\nRequest Barang | #request\nCara Order | #cara\nBantuan | #bantuan", 'Satu baris: Label | alamat'],
            ]],
        ];
    }

    /** Isian yang boleh dikosongkan untuk MENYEMBUNYIKAN bagiannya (kosong ≠ pakai bawaan). */
    public const BOLEH_KOSONG = ['web_hero_balon', 'web_hero_coretan', 'web_trip_next', 'web_kanal_desk', 'web_footer_links', 'web_bayar_instruksi', 'seo_google_verify'];

    /** Nilai teks (dengan bawaan dari skema). */
    public static function t(string $key): string
    {
        static $bawaan = null;
        if ($bawaan === null) {
            $bawaan = [];
            foreach (self::skema() as $g) foreach ($g['isian'] as $k => $f) $bawaan[$k] = $f[2];
        }
        $semua = Settings::all();
        if (in_array($key, self::BOLEH_KOSONG, true) && array_key_exists($key, $semua) && $semua[$key] !== null) return (string)$semua[$key];
        $v = Settings::get($key, '');
        return $v !== '' ? $v : (string)($bawaan[$key] ?? '');
    }

    public static function simpanKelompok(string $grup, array $post): int
    {
        $s = self::skema()[$grup] ?? null;
        if (!$s) throw new InvalidArgumentException('Kelompok konten tidak dikenal.');
        $baru = [];
        foreach ($s['isian'] as $k => [$label, $jenis]) {
            if (!array_key_exists($k, $post) || is_array($post[$k])) continue;
            $v = trim(str_replace(["\r\n", "\r"], "\n", (string)$post[$k]));
            $v = mb_substr($v, 0, $jenis === 'area' ? 2000 : 300);
            if ($jenis !== 'area') $v = str_replace("\n", ' ', $v);
            if ($jenis === 'url' && $v !== '') {
                if (!preg_match('~^https?://~i', $v)) $v = 'https://' . ltrim($v, '/');
                if (!filter_var($v, FILTER_VALIDATE_URL) || Jr::aman($v) === '#') throw new InvalidArgumentException($label . ': alamat tidak valid.');
            }
            if ($k === 'wa_admin' && $v !== '' && !Util::phoneValid($v)) throw new InvalidArgumentException('Nomor WhatsApp admin tidak valid.');
            if ($k === 'bank_account') $v = preg_replace('/\D/', '', $v);
            if ($k === 'web_stat_angka') {
                $v = preg_replace('/[.,\s]/', '', $v);
                if ($v !== '' && !preg_match('/^\d{1,9}$/', $v)) throw new InvalidArgumentException('Angka customer harus berupa angka.');
            }
            if ($k === 'web_footer_tahun' && $v !== '' && !preg_match('/^\d{4}$/', $v)) throw new InvalidArgumentException('Tahun copyright harus 4 angka.');
            if ($k === 'seo_google_verify' && $v !== '' && preg_match('/content=["\']([^"\']+)["\']/i', $v, $mVer)) {
                $v = trim($mVer[1]);
            }
            $baru[$k] = $v;
        }
        $n = 0; $lama = [];
        Db::transaction(function () use ($baru, &$n, &$lama) {
            $semua = Settings::all();
            foreach ($baru as $k => $v) {
                $ada = array_key_exists($k, $semua);
                if ($ada && (string)$semua[$k] === $v) continue;
                if (!$ada && $v === '' && !in_array($k, self::BOLEH_KOSONG, true)) continue;
                $lama[$k] = $semua[$k] ?? null;
                Settings::set($k, $v); $n++;
            }
        });
        if ($n) Audit::log('konten_diubah', 'konten', $grup, $lama, $baru);
        return $n;
    }

    /* ----------------------------- turunan ----------------------------- */

    public static function tripsPublik(): array
    {
        return Db::all("SELECT * FROM trips WHERE archived_at IS NULL AND pub_show = 1 AND pub_status IN ('BUKA','PENUH')
                        ORDER BY CASE pub_status WHEN 'BUKA' THEN 0 ELSE 1 END, sort ASC, start_date ASC, id DESC LIMIT 12");
    }

    public static function badgeHero(): string
    {
        $b = self::t('web_hero_badge');
        if ($b !== '') return $b;
        $t = Db::first("SELECT name FROM trips WHERE archived_at IS NULL AND pub_show = 1 AND pub_status = 'BUKA' ORDER BY sort ASC, start_date ASC, id DESC LIMIT 1");
        return $t ? 'Trip ' . $t['name'] . ' sedang buka' : Settings::get('business_tagline');
    }

    public static function angkaCustomer(): int
    {
        $v = self::t('web_stat_angka');
        if ($v !== '') return (int)$v;
        return (int)Db::val("SELECT COUNT(DISTINCT customer_id) FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL", [], 0);
    }

    public static function ketCek(): string
    {
        $v = self::t('web_cek_ket');
        if ($v !== '') return $v;
        $m = Settings::get('portal_verify_mode', 'wa4');
        return 'Setelah nama ketemu, masukkan ' . ($m === 'pin' ? 'PIN dari admin' : ($m === 'both' ? '4 digit terakhir WhatsApp atau PIN' : '4 digit terakhir nomor WhatsApp')) . ' untuk verifikasi.';
    }

    public static function testimoni(bool $semua = false): array
    {
        return Db::all('SELECT * FROM web_testimonials' . ($semua ? '' : ' WHERE active = 1') . ' ORDER BY sort ASC, id DESC LIMIT 60');
    }

    public static function faq(bool $semua = false): array
    {
        return Db::all('SELECT * FROM web_faqs' . ($semua ? '' : ' WHERE active = 1') . ' ORDER BY sort ASC, id ASC LIMIT 60');
    }

    public static function footerLinks(): array
    {
        $out = [];
        foreach (preg_split('/\R/', self::t('web_footer_links')) as $b) {
            $p = array_map('trim', explode('|', $b, 2));
            if (($p[0] ?? '') === '') continue;
            $u = $p[1] ?? '#';
            if (!preg_match('~^(#|/(?![/\\\\])|\?|https?://)~i', $u) || preg_match('~[\s"\'<>]~', $u)) $u = '#';
            $out[] = [$p[0], $u];
        }
        return $out;
    }

    public static function tahun(): string { return self::t('web_footer_tahun') ?: date('Y'); }

    public static function kodeKota(string $tujuan): string
    {
        $peta = ['malaysia' => 'KUL', 'kuala lumpur' => 'KUL', 'singapore' => 'SIN', 'singapura' => 'SIN', 'thailand' => 'BKK', 'bangkok' => 'BKK',
                 'japan' => 'NRT', 'jepang' => 'NRT', 'tokyo' => 'NRT', 'osaka' => 'KIX', 'korea' => 'ICN', 'seoul' => 'ICN', 'philippines' => 'MNL',
                 'filipina' => 'MNL', 'manila' => 'MNL', 'vietnam' => 'SGN', 'hanoi' => 'HAN', 'hong kong' => 'HKG', 'china' => 'PVG', 'taiwan' => 'TPE',
                 'australia' => 'SYD', 'turki' => 'IST', 'turkey' => 'IST', 'dubai' => 'DXB', 'uae' => 'DXB', 'arab' => 'JED', 'saudi' => 'JED'];
        $k = mb_strtolower(trim($tujuan));
        foreach ($peta as $n => $kode) if ($k !== '' && str_contains($k, $n)) return $kode;
        $h = strtoupper(preg_replace('/[^A-Za-z]/', '', $tujuan));
        return $h !== '' ? substr($h, 0, 3) : '···';
    }

    /* ----------------------------- trip ----------------------------- */

    public static function simpanTrip(int $id, array $d): int
    {
        $nama = trim(mb_substr((string)($d['name'] ?? ''), 0, 150));
        if ($nama === '') throw new InvalidArgumentException('Nama trip wajib diisi.');
        $status = (string)($d['pub_status'] ?? 'BUKA');
        if (!isset(self::TRIP_STATUS[$status])) $status = 'BUKA';
        $mulai = (string)($d['start_date'] ?? ''); $akhir = (string)($d['end_date'] ?? '');
        foreach ([$mulai, $akhir] as $t) if ($t !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) throw new InvalidArgumentException('Format tanggal tidak valid.');
        if ($mulai !== '' && $akhir !== '' && $akhir < $mulai) throw new InvalidArgumentException('Tanggal tutup tidak boleh sebelum tanggal buka.');
        $row = ['name' => $nama, 'country' => trim(mb_substr((string)($d['country'] ?? ''), 0, 100)),
                'start_date' => $mulai ?: null, 'end_date' => $akhir ?: null, 'pub_status' => $status,
                'pub_show' => !empty($d['pub_show']) ? 1 : 0, 'sort' => (int)($d['sort'] ?? 0)];
        if (!empty($d['cover'])) $row['cover_path'] = (string)$d['cover'];
        if (array_key_exists('active', $d)) $row['active'] = !empty($d['active']) ? 1 : 0;
        if ($id) {
            $lama = Db::first('SELECT * FROM trips WHERE id = ?', [$id]);
            if (!$lama) throw new RuntimeException('Trip tidak ditemukan.');
            if (array_key_exists('active', $row)) {
                if (!$row['active'] && empty($lama['closed_at'])) {
                    $row['closed_at'] = Util::now(); $row['closed_by'] = Auth::username(); $row['pub_status'] = 'SELESAI';
                } elseif ($row['active'] && !empty($lama['closed_at'])) {
                    $row['closed_at'] = null; $row['closed_by'] = null; $row['close_note'] = null;
                }
            }
            Db::update('trips', $row, 'id = :id', ['id' => $id]);
            Audit::log('trip_diubah', 'trip', $id, $lama, $row);
            return $id;
        }
        $row += ['code' => '', 'currency' => '', 'active' => $row['active'] ?? 1, 'created_at' => Util::now()];
        if (!(int)$row['active']) { $row['closed_at'] = Util::now(); $row['closed_by'] = Auth::username(); $row['pub_status'] = 'SELESAI'; }
        $id = Db::insert('trips', $row);
        Audit::log('trip_dibuat', 'trip', $id, null, $row);
        return $id;
    }

    public static function hapusTrip(int $id): string
    {
        $t = Db::first('SELECT * FROM trips WHERE id = ?', [$id]);
        if (!$t) return 'tidak ada';
        $dipakai = (int)Db::val('SELECT COUNT(*) FROM invoices WHERE trip_id = ?', [$id], 0)
                 + (int)Db::val('SELECT COUNT(*) FROM orders WHERE trip_id = ?', [$id], 0)
                 + (int)Db::val('SELECT COUNT(*) FROM expenses WHERE trip_id = ?', [$id], 0);
        if ($dipakai) {
            Db::update('trips', ['archived_at' => Util::now(), 'pub_show' => 0, 'active' => 0, 'pub_status' => 'SELESAI'], 'id = :id', ['id' => $id]);
            Audit::log('trip_diarsipkan', 'trip', $id, $t);
            return 'arsip';
        }
        Db::delete('trips', 'id = :id', ['id' => $id]);
        if (!empty($t['cover_path']) && str_starts_with((string)$t['cover_path'], 'uploads/') && !str_contains((string)$t['cover_path'], '..')) @unlink(PUBLIC_PATH . '/' . ltrim((string)$t['cover_path'], '/'));
        Audit::log('trip_dihapus', 'trip', $id, $t);
        return 'hapus';
    }

    /* ----------------------------- testimoni & FAQ ----------------------------- */

    public static function simpanTestimoni(int $id, array $d): int
    {
        $row = ['name' => trim(mb_substr((string)($d['name'] ?? ''), 0, 80)), 'location' => trim(mb_substr((string)($d['location'] ?? ''), 0, 80)),
                'rating' => max(1, min(5, (int)($d['rating'] ?? 5))), 'body' => trim(mb_substr((string)($d['body'] ?? ''), 0, 600)),
                'active' => !empty($d['active']) ? 1 : 0, 'sort' => (int)($d['sort'] ?? 0), 'updated_at' => Util::now()];
        if ($row['name'] === '' || $row['body'] === '') throw new InvalidArgumentException('Nama dan isi ulasan wajib diisi.');
        if (!empty($d['photo'])) $row['photo'] = (string)$d['photo'];
        if ($id) {
            if (!Db::first('SELECT id FROM web_testimonials WHERE id = ?', [$id])) throw new RuntimeException('Testimoni tidak ditemukan.');
            Db::update('web_testimonials', $row, 'id = :id', ['id' => $id]);
        } else {
            $id = Db::insert('web_testimonials', $row + ['created_at' => Util::now()]);
        }
        Audit::log('testimoni_disimpan', 'konten', $id, null, $row);
        return $id;
    }

    public static function hapusTestimoni(int $id): void
    {
        $t = Db::first('SELECT * FROM web_testimonials WHERE id = ?', [$id]);
        if (!$t) return;
        Db::delete('web_testimonials', 'id = :id', ['id' => $id]);
        if (!empty($t['photo'])) @unlink(PUBLIC_PATH . '/' . ltrim((string)$t['photo'], '/'));
        Audit::log('testimoni_dihapus', 'konten', $id, $t);
    }

    public static function simpanFaq(int $id, array $d): int
    {
        $row = ['question' => trim(mb_substr((string)($d['question'] ?? ''), 0, 250)), 'answer' => trim(mb_substr((string)($d['answer'] ?? ''), 0, 2000)),
                'active' => !empty($d['active']) ? 1 : 0, 'sort' => (int)($d['sort'] ?? 0), 'updated_at' => Util::now()];
        if ($row['question'] === '' || $row['answer'] === '') throw new InvalidArgumentException('Pertanyaan dan jawaban wajib diisi.');
        if ($id) {
            if (!Db::first('SELECT id FROM web_faqs WHERE id = ?', [$id])) throw new RuntimeException('FAQ tidak ditemukan.');
            Db::update('web_faqs', $row, 'id = :id', ['id' => $id]);
        } else {
            $id = Db::insert('web_faqs', $row + ['created_at' => Util::now()]);
        }
        Audit::log('faq_disimpan', 'konten', $id, null, $row);
        return $id;
    }

    public static function hapusFaq(int $id): void
    {
        $f = Db::first('SELECT * FROM web_faqs WHERE id = ?', [$id]);
        if (!$f) return;
        Db::delete('web_faqs', 'id = :id', ['id' => $id]);
        Audit::log('faq_dihapus', 'konten', $id, $f);
    }

    /* ----------------------------- API ----------------------------- */

    public static function api(): array
    {
        $teks = [];
        foreach (self::skema() as $g => $s) foreach ($s['isian'] as $k => $f) {
            if (in_array($k, ['web_stat_angka'], true)) continue;
            $teks[$g][preg_replace('/^web_/', '', $k)] = self::t($k);
        }
        $teks['hero']['hero_badge'] = self::badgeHero();
        $teks['hero']['cek_ket'] = self::ketCek();
        $asset = fn($p) => $p ? Util::asset((string)$p) : null;
        return [
            'versi' => 1,
            'brand' => ['nama' => Settings::get('business_name'), 'tagline' => Settings::get('business_tagline'), 'logo' => $asset(Settings::get('logo_path'))],
            'teks' => $teks,
            'statistik' => ['angka' => self::angkaCustomer(), 'akhiran' => self::t('web_stat_akhiran'), 'keterangan' => self::t('web_stat_ket')],
            'trips' => array_map(fn($t) => ['id' => (int)$t['id'], 'nama' => $t['name'], 'tujuan' => $t['country'], 'kode' => self::kodeKota((string)$t['country'] ?: (string)$t['name']),
                'buka' => $t['start_date'], 'tutup' => $t['end_date'], 'status' => $t['pub_status'], 'cover' => $asset($t['cover_path'] ?? '')], self::tripsPublik()),
            'testimoni' => array_map(fn($t) => ['id' => (int)$t['id'], 'nama' => $t['name'], 'lokasi' => $t['location'], 'rating' => (int)$t['rating'],
                'isi' => $t['body'], 'foto' => $asset($t['photo'] ?? '')], self::testimoni()),
            'faq' => array_map(fn($f) => ['id' => (int)$f['id'], 'tanya' => $f['question'], 'jawab' => $f['answer']], self::faq()),
            'bayar' => ['bank' => Settings::get('bank_name'), 'rekening' => Settings::get('bank_account'), 'atas_nama' => Settings::get('bank_holder'), 'qris' => $asset(Settings::get('qris_path'))],
            'kanal' => ['whatsapp' => Settings::get('wa_admin') ? Util::waLink(Settings::get('wa_admin')) : null,
                'instagram' => Settings::get('link_instagram') ? Jr::aman(Settings::get('link_instagram')) : null,
                'tiktok' => Settings::get('link_tiktok') ? Jr::aman(Settings::get('link_tiktok')) : null,
                'grup' => Settings::get('link_group') ? Jr::aman(Settings::get('link_group')) : null,
                'community' => Settings::get('link_community') ? Jr::aman(Settings::get('link_community')) : null],
            'footer' => ['tautan' => array_map(fn($l) => ['label' => $l[0], 'url' => $l[1]], self::footerLinks()), 'tahun' => self::tahun()],
        ];
    }

    public static function migrasiAwal(array &$log): void
    {
        if ((int)Db::val('SELECT COUNT(*) FROM web_faqs', [], 0) === 0 && !Settings::get('web_migrasi_faq')) {
            for ($i = 1; $i <= 4; $i++) {
                $q = Settings::get('portal_faq' . $i . '_t'); $a = Settings::get('portal_faq' . $i . '_j');
                if ($q !== '' && $a !== '') Db::insert('web_faqs', ['question' => $q, 'answer' => $a, 'active' => 1, 'sort' => $i, 'created_at' => Util::now(), 'updated_at' => Util::now()]);
            }
            if ((int)Db::val('SELECT COUNT(*) FROM web_faqs', [], 0) === 0) {
                $awal = [
                    ['Kapan invoice saya dikirim?', 'Invoice dikirim lewat WhatsApp dan selalu bisa dicek sendiri di halaman ini dengan mencari nama kamu.'],
                    ['Kenapa harus verifikasi dulu?', 'Supaya data belanjamu tidak bisa dibuka orang lain.'],
                    ['Bagaimana kalau barang kosong di toko?', 'Barang kosong tidak ditagih. Kelebihan bayar jadi saldo trip berikutnya atau dikembalikan.'],
                    ['Pengirimannya pakai apa?', 'CO Shopee, J&T, atau cara lain sesuai pilihanmu.'],
                ];
                foreach ($awal as $n => [$q, $a]) Db::insert('web_faqs', ['question' => $q, 'answer' => $a, 'active' => 1, 'sort' => $n + 1, 'created_at' => Util::now(), 'updated_at' => Util::now()]);
            }
            Settings::set('web_migrasi_faq', '1');
            $log[] = 'FAQ dipindah ke tabel web_faqs';
        }
        if ((int)Db::val('SELECT COUNT(*) FROM web_testimonials', [], 0) === 0 && !Settings::get('web_migrasi_testi')) {
            $i = 0;
            foreach (preg_split('/\R/', Settings::get('portal_testimoni')) as $b) {
                $p = array_map('trim', explode('|', $b, 3));
                if (count($p) === 3 && $p[0] !== '' && $p[2] !== '') {
                    Db::insert('web_testimonials', ['name' => mb_substr($p[0], 0, 80), 'location' => mb_substr($p[1], 0, 80), 'rating' => 5, 'body' => mb_substr($p[2], 0, 600),
                        'active' => 1, 'sort' => ++$i, 'created_at' => Util::now(), 'updated_at' => Util::now()]);
                }
            }
            Settings::set('web_migrasi_testi', '1');
            if ($i) $log[] = "$i testimoni dipindah ke tabel web_testimonials";
        }
        if (!Settings::get('web_migrasi_teks')) {
            $pindah = ['portal_cara1_judul' => 'web_cara1_judul', 'portal_cara1_teks' => 'web_cara1_teks', 'portal_cara2_judul' => 'web_cara2_judul',
                'portal_cara2_teks' => 'web_cara2_teks', 'portal_cara3_judul' => 'web_cara3_judul', 'portal_cara3_teks' => 'web_cara3_teks',
                'portal_cara_judul' => 'web_cara_judul', 'portal_kami_judul' => 'web_tentang_judul', 'portal_kami_cerita' => 'web_tentang_teks',
                'portal_angka_customer' => 'web_stat_angka', 'portal_dp_judul' => 'web_bayar_judul', 'portal_kanal_ket' => 'web_kanal_desk',
                'portal_faq_judul' => 'web_faq_judul', 'portal_cta_wa' => 'web_hero_tombol2', 'portal_cari_tombol' => 'web_cek_tombol'];
            foreach ($pindah as $lama => $baru) {
                $v = trim(Settings::get($lama));
                if ($v !== '' && Settings::get($baru) === '') Settings::set($baru, $lama === 'portal_angka_customer' ? preg_replace('/\D/', '', $v) : $v);
            }
            Settings::set('web_migrasi_teks', '1');
        }
        Db::run("UPDATE trips SET pub_status = CASE WHEN active = 1 THEN 'BUKA' ELSE 'SELESAI' END, pub_show = CASE WHEN active = 1 THEN 1 ELSE 0 END
                 WHERE pub_status IS NULL OR pub_status = ''");
    }
}
