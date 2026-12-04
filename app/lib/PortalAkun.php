<?php
/**
 * PortalAkun - hal-hal "akun" customer di portal (v1.5.0):
 * PIN 6 angka (aturan & penyimpanan), token "ingat nama", catatan login, nomor WA tambahan,
 * alamat, dan pilihan notifikasi.
 */
class PortalAkun
{
    public const MAKS_KONTAK = 5;

    /** Jenis notifikasi yang bisa dipilih customer (default semua aktif). */
    public const NOTIF = [
        'invoice' => 'Invoice siap / berubah',
        'bayar'   => 'Pembayaran diterima',
        'kirim'   => 'Barang dikirim (nomor resi)',
        'promo'   => 'Voucher, info promo & pengumuman promo MinJi',
    ];

    // ------------------------------------------------------------------ sesi

    public static function sesiSah(int $cid): bool
    {
        if ($cid <= 0 || !in_array($cid, (array)($_SESSION['portal_ok'] ?? []), true)) return false;
        $c = CustomerRepo::find($cid);
        if (!$c || (int)($c['merged_into'] ?? 0) > 0 || self::pinWajib($c)) return false;
        return ($_SESSION['portal_sidik'][$cid] ?? '') === substr(sha1((string)($c['pin_hash'] ?? '') . '|' . (int)$c['id']), 0, 16);
    }

    // ------------------------------------------------------------------ PIN

    public static function pinWajib(array $c): bool
    {
        return empty($c['pin_hash']) && Settings::bool('portal_pin_wajib', true);
    }

    public static function cekPin(array $c, string $baru, string $ulang): ?string
    {
        if (!preg_match('/^\d{6}$/', $baru)) return 'PIN harus tepat 6 angka.';
        if ($baru !== $ulang) return 'Kedua PIN tidak sama. Ketik ulang dengan teliti ya.';
        $umum = ['123456','654321','012345','543210','112233','121212','123123','123321','111222','000111','696969','159753','147258','258369','112211','101010','010101','020202','789456','456789','234567','345678','456123','246810','135790','123654','654123','520131','520520','202020','200200','100000','999999','888888','777777','666666','555555','444444','333333','222222','111111','000000'];
        if (preg_match('/^(\d)\1{5}$/', $baru) || in_array($baru, $umum, true) || preg_match('/^(\d\d)\1\1$/', $baru) || preg_match('/^(\d\d\d)\1$/', $baru)
            || strpos('01234567890', $baru) !== false || strpos('09876543210', $baru) !== false) {
            return 'PIN terlalu mudah ditebak. Pakai kombinasi angka lain.';
        }
        if (substr(Util::normPhone((string)($c['wa'] ?? '')), -6) === $baru) {
            return 'Jangan pakai 6 digit terakhir nomor WhatsApp — itu mudah ditebak.';
        }
        return null;
    }

    public static function simpanPin(array $c, string $baru): void
    {
        $cid = (int)$c['id'];
        Db::update('customers', ['pin_hash' => password_hash($baru, PASSWORD_BCRYPT, ['cost' => 9]), 'pin' => '', 'pin_set_at' => Util::now(),
            'portal_fail' => 0, 'portal_lock_until' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => $cid]);
        Audit::log('portal_pin_diganti', 'customer', $cid, null, null, 'PIN dibuat/diganti sendiri oleh customer');
    }

    public static function catatLogin(int $cid): void
    {
        try {
            Db::run('UPDATE customers SET last_login_at = ?, login_count = COALESCE(login_count, 0) + 1 WHERE id = ?', [Util::now(), $cid]);
        } catch (Throwable $e) { /* jangan menggagalkan login hanya karena catatan */ }
    }

    // ----------------------------------------------------- "ingat nama" (token)

    public static function rahasia(): string
    {
        $k = Settings::get('app_secret', '');
        if (strlen($k) < 32) { $k = bin2hex(random_bytes(32)); Settings::set('app_secret', $k); }
        return $k;
    }

    public static function tokenIngat(int $cid): string
    {
        return $cid . '.' . substr(hash_hmac('sha256', 'ingat|' . $cid, self::rahasia()), 0, 32);
    }

    public static function cekTokenIngat(string $t): int
    {
        if (!preg_match('/^(\d{1,9})\.([a-f0-9]{32})$/', $t, $m)) return 0;
        $cid = (int)$m[1];
        return hash_equals(substr(hash_hmac('sha256', 'ingat|' . $cid, self::rahasia()), 0, 32), $m[2]) ? $cid : 0;
    }

    // ------------------------------------------------------- nomor WA tambahan

    public static function kontak(int $cid): array
    {
        return Db::all('SELECT * FROM customer_contacts WHERE customer_id = ? ORDER BY id', [$cid]);
    }

    public static function tambahKontak(array $c, string $wa, string $label): int
    {
        $cid = (int)$c['id'];
        $norm = Util::normPhone($wa);
        if (!Util::phoneValid($norm)) throw new InvalidArgumentException('Nomor WhatsApp tidak valid. Contoh: 0812 3456 7890.');
        if ($norm === Util::normPhone((string)$c['wa'])) throw new InvalidArgumentException('Itu sudah nomor utamamu.');
        foreach (self::kontak($cid) as $k) {
            if (Util::normPhone((string)$k['wa']) === $norm) throw new InvalidArgumentException('Nomor itu sudah ada di daftarmu.');
        }
        if (count(self::kontak($cid)) >= self::MAKS_KONTAK) throw new InvalidArgumentException('Maksimal ' . self::MAKS_KONTAK . ' nomor tambahan. Hapus salah satu dulu.');
        $id = Db::insert('customer_contacts', ['customer_id' => $cid, 'wa' => $norm, 'label' => mb_substr(trim($label), 0, 60), 'created_at' => Util::now()]);
        Audit::log('portal_kontak_tambah', 'customer', $cid, null, ['wa' => $norm, 'label' => $label], 'Customer menambah nomor WA tambahan');
        return $id;
    }

    public static function hapusKontak(int $cid, int $id): void
    {
        $k = Db::first('SELECT * FROM customer_contacts WHERE id = ? AND customer_id = ?', [$id, $cid]);
        if (!$k) return;
        Db::delete('customer_contacts', 'id = :id', ['id' => $id]);
        Audit::log('portal_kontak_hapus', 'customer', $cid, ['wa' => $k['wa']], null, 'Customer menghapus nomor WA tambahan');
    }

    // ------------------------------------------------------------------ alamat

    public const KOLOM_ALAMAT = ['address' => 'Alamat lengkap', 'province' => 'Provinsi', 'city' => 'Kota / Kabupaten',
        'district' => 'Kecamatan', 'subdistrict' => 'Kelurahan / Desa', 'postal' => 'Kode pos'];

    public static function nomorTerdaftar(array $c): array
    {
        $o = [['wa' => Util::normPhone((string)$c['wa']), 'label' => 'Nomor utama']];
        foreach (self::kontak((int)$c['id']) as $k) $o[] = ['wa' => Util::normPhone((string)$k['wa']), 'label' => $k['label'] ?: 'Nomor tambahan'];
        return array_values(array_filter($o, fn($x) => $x['wa'] !== ''));
    }

    public static function pilihanHp(array $c): array
    {
        $rw = Util::normPhone((string)($c['recipient_wa'] ?? ''));
        if ($rw === '' || $rw === Util::normPhone((string)$c['wa'])) return ['mode' => 'terdaftar', 'wa' => Util::normPhone((string)$c['wa'])];
        foreach (self::nomorTerdaftar($c) as $n) if ($n['wa'] === $rw) return ['mode' => 'terdaftar', 'wa' => $rw];
        return ['mode' => 'lain', 'wa' => $rw];
    }

    /**
     * Simpan alamat dari form portal.
     * v37: Kecamatan, Kota/Kabupaten, dan Provinsi WAJIB berasal dari pilihan daftar wilayah resmi J&T Express (7.323 kecamatan).
     * Jika tidak ada di daftar resmi (mis. diketik bebas / disingkat), penyimpanan ditolak.
     */
    public static function simpanAlamat(array $c, array $in): void
    {
        $cid = (int)$c['id'];
        $baru = [];
        foreach (array_keys(self::KOLOM_ALAMAT) as $k) {
            $v = trim(preg_replace('/\s+/u', ' ', is_scalar($in[$k] ?? null) ? (string)$in[$k] : ''));
            $baru[$k] = mb_substr($v, 0, $k === 'address' ? 500 : 100);
        }
        if ($baru['address'] === '') throw new InvalidArgumentException('Alamat lengkap wajib diisi.');
        if ($baru['postal'] !== '' && !preg_match('/^\d{5}$/', $baru['postal'])) throw new InvalidArgumentException('Kode pos harus 5 angka.');
        if ($baru['district'] === '') throw new InvalidArgumentException('Kecamatan wajib dipilih dari daftar wilayah resmi.');
        if ($baru['city'] === '') throw new InvalidArgumentException('Kota / Kabupaten wajib terisi dari pilihan Kecamatan resmi.');
        if ($baru['province'] === '') throw new InvalidArgumentException('Provinsi wajib terisi dari pilihan Kecamatan resmi.');

        // v37: Wajib cocok dengan daftar wilayah resmi J&T Express (tidak boleh diketik bebas / disingkat)
        if (!JntArea::isExactValid($baru['province'], $baru['city'], $baru['district'])) {
            throw new InvalidArgumentException('Kecamatan "' . $baru['district'] . '" belum dipilih dari daftar pilihan resmi. Ketik nama kecamatanmu lalu klik salah satu pilihan yang muncul di bawah kotak (jangan disingkat atau diketik bebas).');
        }

        // --- penerima paket
        $utama = Util::normPhone((string)$c['wa']);
        if (array_key_exists('real_name', $in)) {
            $nama = trim(preg_replace('/\s+/u', ' ', is_scalar($in['real_name']) ? (string)$in['real_name'] : ''));
            if ($nama === '') throw new InvalidArgumentException('Nama penerima wajib diisi (nama yang tertulis di paket).');
            $baru['real_name'] = mb_substr($nama, 0, 190);
        } else $baru['real_name'] = (string)($c['real_name'] ?? '');
        if (array_key_exists('hp_mode', $in)) {
            $mode = is_scalar($in['hp_mode']) ? (string)$in['hp_mode'] : 'terdaftar';
            if ($mode === 'lain') {
                $lain = Util::normPhone(is_scalar($in['hp_lain'] ?? null) ? (string)$in['hp_lain'] : '');
                if ($lain === '' || !Util::phoneValid($lain)) throw new InvalidArgumentException('Nomor HP penerima tidak valid. Contoh: 0812 3456 7890. Pastikan nomornya aktif supaya kurir bisa menghubungi.');
                $hp = $lain;
            } else {
                $pilih = Util::normPhone(is_scalar($in['hp_terdaftar'] ?? null) ? (string)$in['hp_terdaftar'] : $utama);
                $boleh = array_column(self::nomorTerdaftar($c), 'wa');
                if ($pilih === '') $pilih = $utama;
                if (!in_array($pilih, $boleh, true)) throw new InvalidArgumentException('Pilih salah satu nomor yang terdaftar, atau pilih "Nomor lain".');
                $hp = $pilih;
            }
            $baru['recipient_wa'] = ($hp === $utama) ? '' : $hp;
        } else $baru['recipient_wa'] = (string)($c['recipient_wa'] ?? '');

        $sebelum = [];
        foreach (array_keys($baru) as $k) $sebelum[$k] = (string)($c[$k] ?? '');
        if ($sebelum === $baru) return;
        Db::update('customers', $baru + ['updated_at' => Util::now()], 'id = :id', ['id' => $cid]);
        Audit::log('portal_alamat_diubah', 'customer', $cid, $sebelum, $baru, 'Customer memperbarui alamat & penerima dari portal');
        PilihKirim::sinkronAlamat($cid, $sebelum + ['invoice_name' => (string)$c['invoice_name'], 'wa' => (string)$c['wa']]);
    }

    /** v29: kolom yang WAJIB untuk dikirim lewat kurir (sama dengan kolom wajib file J&T). label => kolom */
    public const WAJIB_KIRIM = [
        'real_name' => 'Nama penerima', 'address' => 'Alamat lengkap', 'district' => 'Kecamatan',
        'city' => 'Kota / Kabupaten', 'province' => 'Provinsi',
    ];

    /**
     * v29/v37: kolom alamat yang masih kosong atau belum sesuai daftar Kecamatan resmi J&T. Kosong = lengkap & valid.
     * @return array<string,string> kolom => label
     */
    public static function kurangUntukKirim(array $c): array
    {
        $kurang = [];
        foreach (self::WAJIB_KIRIM as $k => $label) if (trim((string)($c[$k] ?? '')) === '') $kurang[$k] = $label;
        // v37: jika Kecamatan/Kota/Provinsi terisi tapi bukan dari daftar resmi J&T (mis. disingkat), wajib pilih ulang
        if (!isset($kurang['district']) && !isset($kurang['city']) && !isset($kurang['province'])) {
            if (!JntArea::isExactValid(trim((string)($c['province'] ?? '')), trim((string)($c['city'] ?? '')), trim((string)($c['district'] ?? '')))) {
                $kurang['district'] = 'Kecamatan (pilih dari daftar resmi)';
                $kurang['city']     = 'Kota / Kabupaten';
                $kurang['province'] = 'Provinsi';
            }
        }
        $hp = Util::normPhone((string)(($c['recipient_wa'] ?? '') !== '' ? $c['recipient_wa'] : ($c['wa'] ?? '')));
        if ($hp === '' || !Util::phoneValid($hp)) $kurang['hp'] = 'Nomor HP penerima';
        return $kurang;
    }

    public static function alamatLengkap(array $c): bool
    {
        return !self::kurangUntukKirim($c);
    }

    // ------------------------------------------------------------- notifikasi

    public static function prefs(array $c): array
    {
        $j = json_decode((string)($c['notif_prefs'] ?? ''), true);
        $out = [];
        foreach (self::NOTIF as $k => $_) $out[$k] = is_array($j) && array_key_exists($k, $j) ? (bool)$j[$k] : true;
        return $out;
    }

    public static function simpanPrefs(array $c, array $dicentang): void
    {
        $baru = [];
        foreach (self::NOTIF as $k => $_) $baru[$k] = in_array($k, $dicentang, true);
        $cid = (int)$c['id'];
        $lama = json_decode((string)($c['notif_prefs'] ?? ''), true);
        if (is_array($lama)) foreach (['email', 'email_banner'] as $k) if (array_key_exists($k, $lama)) $baru[$k] = $lama[$k];
        Db::update('customers', ['notif_prefs' => json_encode($baru), 'promo_mati' => $baru['promo'] ? 0 : 1, 'updated_at' => Util::now()], 'id = :id', ['id' => $cid]);
        Audit::log('portal_notif_diubah', 'customer', $cid, self::prefs($c), $baru, 'Customer mengubah pilihan notifikasi');
    }

    public static function dimatikan(array $c): array
    {
        $o = [];
        foreach (self::prefs($c) as $k => $on) if (!$on) $o[] = self::NOTIF[$k];
        return $o;
    }

    // ------------------------------------------------------------- v29: email customer (opsional, wajib verifikasi)

    private static function setPref(int $cid, string $kunci, $nilai): void
    {
        $j = json_decode((string)Db::val('SELECT notif_prefs FROM customers WHERE id = ?', [$cid], ''), true);
        if (!is_array($j)) $j = [];
        $j[$kunci] = $nilai;
        Db::update('customers', ['notif_prefs' => json_encode($j), 'updated_at' => Util::now()], 'id = :id', ['id' => $cid]);
    }

    public static function simpanEmail(array $c, string $email, array $dicentang): string
    {
        $cid = (int)$c['id'];
        $email = strtolower(trim($email));
        if ($email !== '' && !Mailer::alamatValid($email)) throw new InvalidArgumentException('Format email belum benar. Contoh: namakamu@gmail.com');
        $pilih = [];
        foreach (Notif::CUSTOMER as $k => $_) $pilih[$k] = in_array($k, $dicentang, true);
        self::setPref($cid, 'email', $pilih);
        $lama = strtolower(trim((string)($c['email'] ?? '')));
        if ($email === $lama) {
            if ($email !== '' && empty($c['email_ok_at'])) return 'Pilihan disimpan. Emailmu belum diverifikasi — tekan "Kirim ulang tautan verifikasi".';
            return 'Pilihan email tersimpan.';
        }
        Db::update('customers', ['email' => $email, 'email_ok_at' => null, 'email_token' => null, 'email_token_at' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => $cid]);
        Audit::log('portal_email_diubah', 'customer', $cid, ['email' => $lama], ['email' => $email], 'Customer mengubah email');
        if ($email === '') return 'Email dihapus. Kamu tidak akan menerima email dari kami.';
        self::kirimVerifikasi($cid);
        return 'Email tersimpan. Kami kirim <b>tautan verifikasi</b> ke ' . e($email) . ' — buka emailnya lalu ketuk tombol verifikasi (cek juga folder Spam/Promosi).';
    }

    public static function kirimVerifikasi(int $cid): void
    {
        $c = CustomerRepo::find($cid);
        if (!$c || !Mailer::alamatValid((string)($c['email'] ?? ''))) throw new InvalidArgumentException('Isi emailmu dulu.');
        if (!empty($c['email_ok_at'])) throw new InvalidArgumentException('Emailmu sudah terverifikasi.');
        if (!Mailer::aktif()) throw new RuntimeException('Fitur email sedang tidak aktif. Coba lagi nanti ya.');
        if (!Batas::boleh('emailverif:' . $cid, 5, 86400)) throw new RuntimeException('Tautan verifikasi sudah dikirim beberapa kali hari ini. Cek folder Spam/Promosi, atau coba lagi besok.');
        $tok = bin2hex(random_bytes(20));
        Db::update('customers', ['email_token' => hash('sha256', $tok), 'email_token_at' => Util::now()], 'id = :id', ['id' => $cid]);
        $link = Mailer::tautan('portal/email_ok', ['c' => $cid, 't' => $tok]);
        $isi = '<p>Halo <b>' . e((string)$c['invoice_name']) . '</b>,</p><p>Ketuk tombol di bawah untuk memastikan email ini milikmu. Setelah itu kabar invoice, pembayaran, resi, dan balasan chat admin bisa dikirim ke sini (sesuai pilihanmu).</p>'
             . '<p style="color:#8A8DAA;font-size:12px">Tautan berlaku 2 hari. Kalau kamu tidak merasa mendaftarkan email ini, abaikan saja.</p>';
        $html = Mailer::bungkus('Verifikasi email kamu', $isi, ['Verifikasi email', $link]);
        try { Mailer::kirim((string)$c['email'], 'Verifikasi email — ' . Settings::get('business_name'), $html); }
        catch (Throwable $e) { Mailer::antre('verifikasi', (string)$c['email'], 'Verifikasi email — ' . Settings::get('business_name'), $html); }
    }

    public static function verifikasiEmail(int $cid, string $tok): ?array
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $tok)) return null;
        $c = CustomerRepo::find($cid);
        if (!$c || empty($c['email_token']) || !hash_equals((string)$c['email_token'], hash('sha256', $tok))) return null;
        if (strtotime((string)$c['email_token_at']) < time() - 2 * 86400) return null;
        Db::update('customers', ['email_ok_at' => Util::now(), 'email_token' => null, 'email_token_at' => null], 'id = :id', ['id' => $cid]);
        Audit::log('portal_email_verifikasi', 'customer', $cid, null, ['email' => $c['email']], 'Email customer terverifikasi');
        return $c;
    }

    public static function bannerEmail(array $c): bool
    {
        if (!Mailer::aktif() || !empty($c['email_ok_at'])) return false;
        $j = json_decode((string)($c['notif_prefs'] ?? ''), true);
        return empty($j['email_banner']);
    }

    public static function tutupBannerEmail(int $cid): void { self::setPref($cid, 'email_banner', 1); }

    // ------------------------------------------------------------- v44: Pilihan Saldo Lebih Bayar & Rekening Refund

    /**
     * Ambil nama Batch Selanjutnya yang sedang aktif/dibuka di Admin (mis. "Vietnam" / "Batch Vietnam").
     */
    public static function namaBatchSelanjutnya(int $cid = 0): string
    {
        $berjalan = TripRepo::berjalan();
        $asalTripId = 0;
        if ($cid > 0) {
            $asalTripId = (int)Db::val(
                "SELECT i.trip_id FROM invoices i WHERE i.customer_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL AND i.paid > i.total + 0.5 ORDER BY i.id DESC LIMIT 1",
                [$cid],
                0
            );
            if ($asalTripId <= 0) {
                $asalTripId = (int)Db::val(
                    "SELECT i.trip_id FROM store_credits s JOIN invoices i ON i.id = s.source_invoice_id WHERE s.customer_id = ? AND s.status = 'aktif' ORDER BY s.id DESC LIMIT 1",
                    [$cid],
                    0
                );
            }
        }
        // Prioritaskan trip aktif terbaru yang berbeda / lebih baru dari trip asal saldo
        if ($berjalan) {
            foreach ($berjalan as $t) {
                if ($asalTripId > 0 && (int)$t['id'] !== $asalTripId) {
                    return trim((string)$t['name']);
                }
            }
            return trim((string)$berjalan[0]['name']);
        }
        // Cek juga daftar trip publik di beranda (BUKA / SEGERA)
        try {
            foreach (Konten::tripsPublik() as $tp) {
                $st = strtoupper(trim((string)($tp['status'] ?? '')));
                if (in_array($st, ['BUKA', 'SEGERA'], true) && trim((string)($tp['nama'] ?? '')) !== '') {
                    return trim((string)$tp['nama']);
                }
            }
        } catch (Throwable $e) {}
        $terbaru = Db::first('SELECT name FROM trips WHERE archived_at IS NULL ORDER BY id DESC LIMIT 1');
        if ($terbaru && trim((string)$terbaru['name']) !== '') {
            return trim((string)$terbaru['name']);
        }
        return 'Batch Selanjutnya';
    }

    /**
     * Baca pilihan saldo lebih bayar milik customer (lanjut ke batch berikutnya atau refund ke rekening).
     */
    public static function infoPilihanSaldo(int $cid): array
    {
        $def = [
            'pilihan'   => '',
            'batch'     => '',
            'bank'      => '',
            'norek'     => '',
            'atas_nama' => '',
            'nominal'   => 0.0,
            'waktu'     => '',
        ];
        if ($cid <= 0) return $def;
        $raw = Settings::get('saldo_opsi_' . $cid, '');
        $arr = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($arr) ? array_merge($def, $arr) : $def;
    }

    /**
     * Simpan pilihan customer atas Saldo Lebih Bayar:
     * - $pilihan = 'lanjut' : Jadikan Saldo Batch Selanjutnya
     * - $pilihan = 'refund' : Minta Refund Transfer (simpan bank, norek, atas_nama + kirim otomatis ke Chat MinJi)
     */
    public static function simpanPilihanSaldo(array $c, string $pilihan, array $in = []): array
    {
        $cid = (int)$c['id'];
        $saldoAktif = PaymentRepo::creditBalance($cid);
        $lebihInv = (float)Db::val(
            "SELECT COALESCE(SUM(paid - total),0) FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND paid > total + 0.5",
            [$cid],
            0
        );
        $saldoTotal = Util::idr($saldoAktif + $lebihInv);
        if ($saldoTotal <= 0.5) {
            throw new RuntimeException('Saat ini belum ada Saldo Lebih Bayar yang aktif.');
        }

        $lama = self::infoPilihanSaldo($cid);
        $namaBatch = self::namaBatchSelanjutnya($cid);

        if ($pilihan === 'lanjut') {
            $data = [
                'pilihan'   => 'lanjut',
                'batch'     => $namaBatch,
                'bank'      => (string)($lama['bank'] ?? ''),
                'norek'     => (string)($lama['norek'] ?? ''),
                'atas_nama' => (string)($lama['atas_nama'] ?? ''),
                'nominal'   => $saldoTotal,
                'waktu'     => Util::now(),
            ];
            Settings::set('saldo_opsi_' . $cid, json_encode($data, JSON_UNESCAPED_UNICODE));
            Audit::log('portal_saldo_lanjut', 'customer', $cid, null, $data, 'Customer memilih jadikan saldo untuk ' . $namaBatch);
            if (Chat::aktif()) {
                try {
                    Chat::kirim([
                        'cid'       => $cid,
                        'dari'      => 'cust',
                        'isi'       => '🛍️ Halo ' . Chat::nama() . ', Saldo Lebih Bayar saya sebesar ' . rp($saldoTotal) . ' saya pilih untuk dijadikan Saldo Batch Selanjutnya (' . $namaBatch . ') ya 🙏',
                        'tanpa_bot' => true,
                    ]);
                } catch (Throwable $e) {}
            }
            return $data;
        }

        // Pilihan = 'refund'
        $bank     = trim(preg_replace('/\s+/u', ' ', (string)($in['bank'] ?? '')));
        $norek    = trim(preg_replace('/[^0-9A-Za-z\- ]/u', '', (string)($in['norek'] ?? '')));
        $atasNama = trim(preg_replace('/\s+/u', ' ', (string)($in['atas_nama'] ?? '')));

        if ($bank === '' || mb_strlen($bank) < 2) {
            throw new InvalidArgumentException('Nama Bank / E-Wallet wajib diisi (contoh: BCA, Mandiri, BRI).');
        }
        if ($norek === '' || mb_strlen($norek) < 5) {
            throw new InvalidArgumentException('Nomor rekening wajib diisi dengan benar.');
        }
        if ($atasNama === '' || mb_strlen($atasNama) < 2) {
            throw new InvalidArgumentException('Nama penerima di rekening wajib diisi.');
        }

        $bank     = mb_substr($bank, 0, 60);
        $norek    = mb_substr($norek, 0, 50);
        $atasNama = mb_substr($atasNama, 0, 120);

        $data = [
            'pilihan'   => 'refund',
            'batch'     => $namaBatch,
            'bank'      => $bank,
            'norek'     => $norek,
            'atas_nama' => $atasNama,
            'nominal'   => $saldoTotal,
            'waktu'     => Util::now(),
        ];
        Settings::set('saldo_opsi_' . $cid, json_encode($data, JSON_UNESCAPED_UNICODE));

        // Catat info rekening di store_credits aktif agar admin langsung melihat di menu Saldo Refund
        try {
            $kredits = Db::all("SELECT id, note FROM store_credits WHERE customer_id = ? AND status = 'aktif'", [$cid]);
            foreach ($kredits as $kr) {
                $catLama = preg_replace('/\s*\|\s*Rek Refund:.*$/iu', '', (string)$kr['note']);
                $catBaru = trim($catLama . ' | Rek Refund: ' . $bank . ' ' . $norek . ' a.n. ' . $atasNama, ' |');
                Db::update('store_credits', ['note' => mb_substr($catBaru, 0, 250)], 'id = :id', ['id' => (int)$kr['id']]);
            }
        } catch (Throwable $e) {}

        Audit::log('portal_saldo_refund', 'customer', $cid, null, $data, 'Customer mengajukan refund ke ' . $bank . ' ' . $norek . ' a.n. ' . $atasNama);

        if (Chat::aktif()) {
            try {
                $pesanChat = "💸 Halo " . Chat::nama() . ", saya mengajukan refund Saldo Lebih Bayar sebesar " . rp($saldoTotal) . " ke rekening berikut:
"
                           . "• Bank: " . $bank . "
"
                           . "• No. Rekening: " . $norek . "
"
                           . "• Atas Nama: " . $atasNama . "
"
                           . "Mohon dibantu proses ya, terima kasih 🙏";
                Chat::kirim([
                    'cid'       => $cid,
                    'dari'      => 'cust',
                    'isi'       => $pesanChat,
                    'tanpa_bot' => true,
                ]);
            } catch (Throwable $e) {}
        }

        return $data;
    }

}
