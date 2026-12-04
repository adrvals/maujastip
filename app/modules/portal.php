<?php
function portal_verified(int $customerId): bool
{
    return in_array($customerId, (array)($_SESSION['portal_ok'] ?? []), true);
}
/** v40: Ambil ID customer yang sedang login aktif di sesi browser saat ini (0 bila belum login). */
function portal_cid_login(): int
{
    $ok = array_values(array_filter(array_map('intval', (array)($_SESSION['portal_ok'] ?? []))));
    if (!$ok) return 0;
    $cid = (int)end($ok);
    if ($cid <= 0) return 0;
    $c = CustomerRepo::find($cid);
    if (!$c || (int)($c['merged_into'] ?? 0) > 0) return 0;
    if (($_SESSION['portal_sidik'][$cid] ?? '') !== portal_sidik($c)) return 0;
    return $cid;
}
/** Customer yang boleh membuka halaman verifikasi: hasil pencarian nama / nomor invoice di sesi ini. */
function portal_izinkan(int $customerId): void
{
    $b = array_filter((array)($_SESSION['portal_boleh'] ?? []), fn($t) => $t > time() - 3600);
    $b[$customerId] = time();
    $_SESSION['portal_boleh'] = array_slice($b, -30, null, true);
}
function portal_boleh(int $customerId): bool
{
    $t = (int)(($_SESSION['portal_boleh'] ?? [])[$customerId] ?? 0);
    return $t > time() - 3600 || portal_verified($customerId) || Auth::check();
}
/** Sidik jari PIN saat ini: berubah bila PIN dibuat/diganti/direset admin, sehingga sesi lama otomatis tidak berlaku lagi. */
function portal_sidik(?array $c): string
{
    return substr(sha1((string)($c['pin_hash'] ?? '') . '|' . (int)($c['id'] ?? 0)), 0, 16);
}
function portal_mark(int $customerId): void
{
    // ganti ID sesi setelah verifikasi berhasil (cegah session fixation)
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);
    $_SESSION['portal_ok'] = array_values(array_unique(array_merge((array)($_SESSION['portal_ok'] ?? []), [$customerId])));
    $_SESSION['portal_sidik'][$customerId] = portal_sidik(CustomerRepo::find($customerId));
}

/**
 * Pintu masuk halaman portal yang butuh login: harus sudah verifikasi, dan (v1.5.0) customer yang
 * belum punya PIN 6 angka sendiri diarahkan dulu membuatnya — tidak bisa dilewati.
 * @return array baris customer
 */
function portal_gerbang(int $cid): array
{
    if (!portal_verified($cid)) Util::redirect(url('portal/verify', ['cid' => $cid]));
    $c = CustomerRepo::find($cid);
    if (!$c || (int)($c['merged_into'] ?? 0) > 0) Util::redirect(url('portal'));
    // PIN direset/diganti sejak sesi ini masuk (mis. admin mereset) → sesi lama tidak berlaku, harus masuk lagi
    if (($_SESSION['portal_sidik'][$cid] ?? '') !== portal_sidik($c)) {
        $_SESSION['portal_ok'] = array_values(array_diff((array)($_SESSION['portal_ok'] ?? []), [$cid]));
        unset($_SESSION['portal_sidik'][$cid]);
        Util::redirect(url('portal/verify', ['cid' => $cid]));
    }
    if (PortalAkun::pinWajib($c)) Util::redirect(url('portal/pin', ['cid' => $cid]));
    return $c;
}

/**
 * Setelah masuk / membuat PIN: kembali ke halaman yang tadi dituju (checkout Ready Stock, Tukar Poin, dst.) bila ada, kalau tidak ke $default.
 * Hanya rute dari daftar putih yang diterima (bukan alamat bebas).
 */
function portal_tujuan(string $default): string
{
    $b = $_SESSION['portal_balik'] ?? null;
    unset($_SESSION['portal_balik']);
    $r = is_array($b) && (int)($b['t'] ?? 0) > time() - 1800 ? (string)($b['r'] ?? '') : '';   // hanya berlaku 30 menit
    // v30: parameter hanya angka (id produk) — tidak ada alamat bebas
    $p = array_map('intval', array_intersect_key((array)($b['p'] ?? []), ['id' => 1, 'chat_rs' => 1]));
    return in_array($r, ['rs/checkout', 'rs/pesanan', 'poin/tukar', 'poin/saya', 'rs/produk'], true) ? url($r, $p) : $default;
}
/** Ingat halaman yang dituju sebelum diminta masuk. */
function portal_ingat_tujuan(string $rute, array $p = []): void { $_SESSION['portal_balik'] = ['r' => $rute, 'p' => $p, 't' => time()]; }

/** Pembatas pencarian per sesi (nama / nomor invoice): maks. 30 per 10 menit. true = boleh. */
function portal_catat_cari(): bool
{
    $jejak = array_values(array_filter((array)($_SESSION['portal_cari'] ?? []), fn($t) => $t > time() - 600));
    if (count($jejak) >= 30 || !Batas::boleh('cari:' . Util::ip(), 80, 600)) { $_SESSION['portal_cari'] = $jejak; return false; }
    $jejak[] = time();
    $_SESSION['portal_cari'] = $jejak;
    return true;
}

/** Halaman depan customer. ?inv=NOMOR langsung diarahkan ke verifikasi pemilik invoice. */
function act_portal_index(): void
{
    $cidAktif = portal_cid_login();
    $invNo = trim(mb_substr((string)Util::get('inv', ''), 0, 60));
    if ($invNo !== '') {
        $inv = InvoiceRepo::findByNumber($invNo);
        if ($inv && $inv['status'] !== 'batal' && empty($inv['deleted_at'])) {
            $cidInv = (int)$inv['customer_id'];
            if ($cidAktif === $cidInv) {
                Util::redirect(url('portal/invoice', ['id' => (int)$inv['id']]));
            }
            if (portal_catat_cari()) {
                portal_izinkan($cidInv);
                Util::redirect(url('portal/verify', ['cid' => $cidInv]));
            }
        }
        Util::flash('error', 'Nomor invoice tidak ditemukan.');
    }
    // v40: Bila customer sudah login, langsung arahkan ke Ruang Akun/Invoice Customer (tidak memunculkan Cari Invoice & Masukkan PIN lagi sampai Logout)
    if ($cidAktif > 0) {
        $cAktif = CustomerRepo::find($cidAktif) ?: [];
        Util::redirect(PortalAkun::pinWajib($cAktif) ? url('portal/pin', ['cid' => $cidAktif]) : url('portal/invoices', ['cid' => $cidAktif]));
    }
    act_portal_baru();
}

/**
 * Cek kode masuk portal.
 * - Customer yang sudah membuat PIN sendiri: WAJIB PIN 6 digit itu.
 * - Belum membuat PIN (atau PIN-nya direset admin): kode bawaan sesuai Pengaturan
 *   (4 digit terakhir WhatsApp dan/atau PIN dari admin).
 */
function portal_cek_kode(array $c, string $kode): bool
{
    if ($kode === '') return false;
    if (!empty($c['pin_hash'])) {
        $ok = password_verify($kode, (string)$c['pin_hash']);
        // v1.9.3: hash lama (biaya 10) dibuat ulang dengan biaya 9 saat login berhasil
        if ($ok && password_needs_rehash((string)$c['pin_hash'], PASSWORD_BCRYPT, ['cost' => 9])) {
            try { Db::update('customers', ['pin_hash' => password_hash($kode, PASSWORD_BCRYPT, ['cost' => 9])], 'id = :id', ['id' => (int)$c['id']]); } catch (Throwable $e) { /* abaikan */ }
        }
        return $ok;
    }
    $mode = Settings::get('portal_verify_mode', 'wa4');
    $wa4 = substr(Util::normPhone($c['wa']), -4);
    if (($mode === 'wa4' || $mode === 'both') && $wa4 !== '' && hash_equals($wa4, $kode)) return true;
    if (($mode === 'pin' || $mode === 'both') && (string)$c['pin'] !== '' && hash_equals((string)$c['pin'], $kode)) return true;
    return false;
}

/**
 * Customer membuat / mengganti PIN 6 angka.
 * Kalau customer belum punya PIN sendiri, halaman ini WAJIB (tanpa tombol tutup) dan menjadi
 * satu-satunya halaman portal yang bisa dibuka sampai PIN dibuat.
 */
function act_portal_pin(): void
{
    $cid = (int)Util::get('cid', (int)Util::post('cid', 0));
    if (!portal_verified($cid)) Util::redirect(url('portal/verify', ['cid' => $cid]));
    $c = CustomerRepo::find($cid);
    if (!$c) Util::redirect(url('portal'));
    if (($_SESSION['portal_sidik'][$cid] ?? '') !== portal_sidik($c)) {   // sesi lama setelah PIN direset
        $_SESSION['portal_ok'] = array_values(array_diff((array)($_SESSION['portal_ok'] ?? []), [$cid]));
        Util::redirect(url('portal/verify', ['cid' => $cid]));
    }
    $wajib = PortalAkun::pinWajib($c);
    if (Util::isPost()) {
        $baru  = preg_replace('/\s+/', '', (string)Util::post('pin_baru', ''));
        $ulang = preg_replace('/\s+/', '', (string)Util::post('pin_ulang', ''));
        $salah = PortalAkun::cekPin($c, $baru, $ulang);
        // v1.9.3: mengganti PIN yang sudah ada wajib menyebut PIN lama (sesi yang terbuka di HP orang lain tidak bisa merebut akun)
        if ($salah === null && !$wajib && !empty($c['pin_hash'])) {
            $lama = preg_replace('/\s+/', '', (string)Util::post('pin_lama', ''));
            if (!Batas::boleh('pinlama:' . $cid, 6, 900)) $salah = 'Terlalu sering mencoba. Tunggu 15 menit atau chat admin.';
            elseif ($lama === '' || !password_verify($lama, (string)$c['pin_hash'])) $salah = 'PIN lama belum benar.';
        }
        if ($salah === null) {
            PortalAkun::simpanPin($c, $baru);
            $_SESSION['portal_sidik'][$cid] = portal_sidik(CustomerRepo::find($cid));
            Util::flash('ok', $wajib ? 'PIN tersimpan 🔒 Mulai sekarang masuk memakai PIN 6 angka ini. Selamat datang!'
                                      : 'PIN baru tersimpan 🔒 Mulai sekarang, masuk ke invoice memakai PIN 6 angka ini.');
            Util::redirect(portal_tujuan(url('portal/invoices', ['cid' => $cid])));
        }
        Util::flash('error', e($salah));
        Util::redirect(url('portal/pin', ['cid' => $cid]));
    }
    View::render('portal/pin', ['c' => $c, 'wajib' => $wajib], $wajib ? 'Buat PIN' : 'Ganti PIN', 'layout/portal');
}

/** Dari kartu "Halo lagi, …" di halaman depan: buka layar PIN customer yang diingat browser (token bertanda tangan). */
function act_portal_lanjut(): void
{
    if (!portal_catat_cari()) { Util::flash('warn', 'Terlalu banyak percobaan. Tunggu beberapa menit lalu coba lagi.'); Util::redirect(url('portal')); }
    $cid = PortalAkun::cekTokenIngat((string)Util::get('t', ''));
    $c = $cid ? CustomerRepo::find($cid) : null;
    if (!$c || (int)($c['merged_into'] ?? 0) > 0) { Util::redirect(url('portal') . '#cek'); }
    portal_izinkan($cid);
    Util::redirect(url('portal/verify', ['cid' => $cid]));
}

/** Beranda customer (desain Journey v1.3) — isi dari menu Konten Website. */
function act_portal_baru(): void
{
    $cidAktif = portal_cid_login();
    if ($cidAktif > 0) {
        $cAktif = CustomerRepo::find($cidAktif) ?: [];
        Util::redirect(PortalAkun::pinWajib($cAktif) ? url('portal/pin', ['cid' => $cidAktif]) : url('portal/invoices', ['cid' => $cidAktif]));
    }
    Visit::catat('beranda');
    Referral::tangkap();
    $q = trim(mb_substr((string)Util::get('q', ''), 0, 80));
    $hasil = []; $tanpaHp = 0;
    if ($q !== '') {
        // pembatas pencarian per sesi: cegah orang menyisir daftar nama customer
        if (mb_strlen($q) >= 2 && !portal_catat_cari()) {
            Util::flash('warn', 'Terlalu banyak pencarian. Tunggu beberapa menit lalu coba lagi, atau chat admin.');
            $q = '';
        } elseif (mb_strlen($q) < 2) {
            Util::flash('warn', 'Ketik minimal 2 huruf nama kamu.');
            $q = '';
        } else {
            $like = '%' . strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $rows = Db::all("SELECT id, invoice_name, wa FROM customers WHERE (merged_into IS NULL OR merged_into = 0)
                             AND (name_norm = ? OR LOWER(invoice_name) LIKE ? ESCAPE '!') ORDER BY invoice_name LIMIT 10",
                            [Util::nameKey($q), $like]);
            foreach ($rows as $r) {
                if (!Util::phoneValid($r['wa'])) { $tanpaHp++; continue; }
                portal_izinkan((int)$r['id']);
                $hasil[] = ['id' => (int)$r['id'], 'nama' => $r['invoice_name'], 'wa' => Util::maskPhoneAcak($r['wa'], (string)$r['id']),
                            'invoice' => (int)Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL", [(int)$r['id']], 0)];
            }
            if (!$hasil) Util::flash('warn', $tanpaHp ? 'Nama kamu ketemu, tapi nomor WhatsApp-nya belum tersimpan. Hubungi admin sebentar ya.'
                                                     : 'Nama belum ketemu. Pastikan penulisannya sama seperti saat order, atau chat admin.'
                                                       . (Daftar::aktif() ? ' Belum pernah order? <a href="' . e(url('daftar')) . '"><b>Belum terdaftar? Daftar →</b></a>' : ''));
        }
    }
    View::render('portal/beranda', [
        'q' => $q, 'hasil' => $hasil,
        'trips' => Konten::tripsPublik(), 'testi' => array_merge(Ulasan::untukBeranda(30), Konten::testimoni()), 'faq' => Konten::faq(),
    ], Settings::get('business_name'), 'layout/portal');
}

function act_portal_verify(): void
{
    Visit::catat('masuk');
    $cid = (int)Util::get('cid', (int)Util::post('cid', 0));
    // v40: Kalau sudah login di akun ini, jangan minta PIN 2x — langsung buka ruang invoice/akun
    $cidAktif = portal_cid_login();
    if ($cidAktif > 0 && ($cid <= 0 || $cid === $cidAktif)) {
        $cAktif = CustomerRepo::find($cidAktif) ?: [];
        Util::redirect(PortalAkun::pinWajib($cAktif) ? url('portal/pin', ['cid' => $cidAktif]) : portal_tujuan(url('portal/invoices', ['cid' => $cidAktif])));
    }
    $c = CustomerRepo::find($cid);
    // halaman ini hanya bisa dibuka dari hasil pencarian nama (cegah menyisir ?cid=1,2,3… untuk melihat nama customer)
    if (!$c || !portal_boleh($cid) || (int)($c['merged_into'] ?? 0) > 0) {
        Util::flash('warn', 'Cari nama kamu dulu di kolom cek invoice ya.');
        Util::redirect(url('portal') . '#cek');
    }

    if (Util::isPost()) {
        $kode = preg_replace('/\s+/', '', (string)Util::post('kode', ''));
        // Pembatas percobaan disimpan di DATABASE (per customer + per IP), bukan hanya di sesi browser —
        // kalau hanya di sesi, cukup hapus cookie untuk mencoba lagi tanpa batas.
        if (!empty($c['portal_lock_until']) && $c['portal_lock_until'] > Util::now()) {
            $menit = max(1, (int)ceil((strtotime($c['portal_lock_until']) - time()) / 60));
            Util::flash('error', 'Terlalu banyak percobaan salah. Coba lagi ' . $menit . ' menit lagi, atau chat admin untuk bantuan.');
            Util::redirect(url('portal/verify', ['cid' => $cid]));
        }
        // v29: batas harian per customer (tidak bisa diakali dengan ganti IP/jaringan): maks. 15 kode salah per 24 jam
        if (Batas::penuh('verifgagal:' . $cid, 15, 86400)) {
            Util::flash('error', 'Terlalu banyak kode salah hari ini. Demi keamanan akunmu, coba lagi besok atau chat admin untuk bantuan.');
            Util::redirect(url('portal/verify', ['cid' => $cid]));
        }
        if (Batas::penuh('verif:' . Util::ip(), 20, 900)) {
            Util::flash('error', 'Terlalu banyak percobaan. Silakan hubungi admin melalui WhatsApp.');
            Util::redirect(url('portal'));
        }
        // Catat percobaan SEBELUM kode diperiksa, dengan penambahan atomik di database: permintaan yang datang
        // serentak tetap dihitung semuanya (tidak bisa menembus batas dengan banyak permintaan paralel).
        Batas::catat('verif:' . Util::ip());
        Db::run('UPDATE customers SET portal_fail = COALESCE(portal_fail, 0) + 1 WHERE id = ?', [$cid]);
        $gagal = (int)Db::val('SELECT portal_fail FROM customers WHERE id = ?', [$cid], 0);
        if ($gagal > 6) {
            Db::update('customers', ['portal_fail' => 0, 'portal_lock_until' => date('Y-m-d H:i:s', time() + 15 * 60)], 'id = :id', ['id' => $cid]);
            Util::flash('error', 'Kode salah 6 kali. Demi keamanan, coba lagi 15 menit lagi atau chat admin.');
            Util::redirect(url('portal/verify', ['cid' => $cid]));
        }

        if (portal_cek_kode($c, $kode)) {
            Db::update('customers', ['portal_fail' => 0, 'portal_lock_until' => null], 'id = :id', ['id' => $cid]);
            portal_mark($cid);
            PortalAkun::catatLogin($cid);
            Audit::log('portal_verifikasi', 'customer', $cid, null, null, 'Customer membuka portal');
            // PIN belum dibuat → ke halaman buat PIN dulu (tujuan semula tetap diingat); selain itu langsung ke tujuan semula
            Util::redirect(PortalAkun::pinWajib(CustomerRepo::find($cid) ?: []) ? url('portal/pin', ['cid' => $cid]) : portal_tujuan(url('portal/invoices', ['cid' => $cid])));
        }
        Batas::catat('verifgagal:' . $cid);
        if ($gagal >= 6) {
            Db::update('customers', ['portal_fail' => 0, 'portal_lock_until' => date('Y-m-d H:i:s', time() + 15 * 60)], 'id = :id', ['id' => $cid]);
            Util::flash('error', 'Kode salah 6 kali. Demi keamanan, coba lagi 15 menit lagi atau chat admin.');
        } else {
            Util::flash('error', 'Kode salah. Sisa ' . (6 - $gagal) . ' kali percobaan.');
        }
        Util::redirect(url('portal/verify', ['cid' => $cid]));
    }

    View::render('portal/verify', ['c' => $c], 'Verifikasi', 'layout/portal');
}

function act_portal_invoices(): void
{
    Visit::catat('invoice');
    @ini_set('memory_limit', '256M'); @set_time_limit(120);
    $cid = (int)Util::get('cid', 0);
    $c = portal_gerbang($cid);
    // Semua invoice yang bukan batal ikut tampil — tidak lagi menunggu invoice difinalkan admin.
    $rows = Db::all("SELECT i.*, p.start_date, p.end_date, t.name AS trip_nama FROM invoices i LEFT JOIN periods p ON p.id = i.period_id LEFT JOIN trips t ON t.id = i.trip_id
                     WHERE i.customer_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL
                     ORDER BY i.id DESC", [$cid]);
    // Yang ditampilkan cukup SATU: invoice paling baru DIBUAT (v1.7.8: dulu "paling baru diperbarui", sehingga
    // invoice lama yang baru dibayar/direvisi bisa menggeser invoice trip berjalan). Sisanya disimpan di
    // bagian riwayat yang bisa dibuka kalau memang dicari, supaya halaman tidak jadi daftar panjang.
    $terbaru = $rows[0] ?? null;
    $riwayat = array_slice($rows, 1);
    // rincian lengkap invoice terbaru (barang + pembayaran) untuk kartu utama di dashboard
    $full = $terbaru ? InvoiceRepo::full((int)$terbaru['id']) : null;
    View::render('portal/invoices', [
        'c' => $c, 'rows' => $rows, 'terbaru' => $terbaru, 'full' => $full, 'riwayat' => $riwayat,
        'sisaSemua' => array_sum(array_map(fn($r) => max(0, (float)$r['balance']), $rows)),
        'buktiDaftar' => BuktiBayar::untukCustomer($cid, 6),
        'voucher' => Voucher::untukPortal($cid),
        'promoOk' => PortalAkun::prefs($c)['promo'] ?? true,
        'beli' => mb_substr(trim((string)Util::get('beli', '')), 0, 250),
    ], 'Invoice Saya', 'layout/portal');
}

function act_portal_invoice(): void
{
    // v1.9.3: invoice berisi ratusan barang — beri ruang memori & waktu, dan JANGAN membuat gambar/PDF saat halaman dibuka
    // (dulu pembuatan ulang PDF ikut berjalan di sini; pada hosting dengan batas ketat hasilnya layar putih setelah PIN).
    // Gambar/PDF dibuat hanya saat customer menekan "Simpan sebagai gambar" / "Unduh PDF" atau lewat Cek konsistensi.
    @ini_set('memory_limit', '256M'); @set_time_limit(120);
    $id = (int)Util::get('id', 0);
    $inv = InvoiceRepo::full($id);
    $cid = $inv ? (int)$inv['customer_id'] : 0;
    // jawaban sama untuk "tidak ada" dan "bukan milikmu" (tidak membocorkan nomor invoice / customer lain)
    if (!$inv || !portal_verified($cid)) { Util::flash('warn', 'Cari nama kamu dulu di kolom cek invoice, lalu masuk dengan PIN-mu.'); Util::redirect(url('portal') . '#cek'); }
    portal_gerbang($cid);
    if ((string)$inv['status'] === 'batal' || !empty($inv['deleted_at'])) {
        Util::flash('warn', 'Invoice ini sudah dibatalkan.'); Util::redirect(url('portal/invoices', ['cid' => $cid]));
    }
    // daftar invoice lain milik customer ini, untuk pilihan di pop-up kirim pesan
    $invLain = Db::all("SELECT id, number, total FROM invoices
                        WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL
                        ORDER BY id DESC LIMIT 20", [$cid]);

    View::render('portal/invoice', [
        'inv' => $inv, 'invLain' => $invLain, 'buktiDaftar' => BuktiBayar::untukInvoice($cid, $id, 6),
        'voucher' => Voucher::untukPortal($cid),
    ], 'Invoice ' . $inv['number'], 'layout/portal');
}

/**
 * "Simpan sebagai gambar" di halaman invoice portal.
 *
 * Gambarnya dibuat saat diminta (bukan disimpan terus-menerus) supaya isinya selalu
 * mengikuti invoice terbaru, lalu langsung diunduh browser.
 */
function act_portal_gambar(): void
{
    $id  = (int)Util::get('id', 0);
    $inv = InvoiceRepo::find($id);
    if (!$inv) { Util::flash('error', 'Invoice tidak ditemukan.'); Util::redirect(url('portal')); }
    $cid = (int)$inv['customer_id'];
    portal_gerbang($cid);

    try {
        $pdfOnly = (string)Util::get('format', '') === 'pdf';
        $hasil = InvoiceImage::generate($id, !$pdfOnly);
        if ($pdfOnly) {
            $berkas = PUBLIC_PATH . '/' . ltrim((string)($hasil['pdf'] ?? ''), '/');
            if (!is_file($berkas)) throw new RuntimeException('PDF invoice gagal dibuat.');
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '', $inv['number']) . '.pdf"');
            header('Content-Length: ' . filesize($berkas));
            readfile($berkas);
            exit;
        }
        // v1.9.2: invoice panjang dibagi per halaman A4 — tampilkan daftar halaman (unduh satu per satu) + PDF
        if (count((array)($hasil['halaman'] ?? [])) > 1) {
            View::render('portal/gambar_halaman', ['inv' => InvoiceRepo::full($id), 'hasil' => $hasil], 'Gambar invoice', 'layout/portal');
            return;
        }
        $berkas = PUBLIC_PATH . '/' . ltrim((string)($hasil['png'] ?? ''), '/');
        if (!is_file($berkas)) throw new RuntimeException('Gambar invoice gagal dibuat.');
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '', $inv['number']) . '.png"');
        header('Content-Length: ' . filesize($berkas));
        readfile($berkas);
        exit;
    } catch (Throwable $ex) {
        Util::flash('error', 'Gambar invoice belum bisa dibuat: ' . e($ex->getMessage()));
        Util::redirect(url('portal/invoice', ['id' => $id]));
    }
}

/**
 * Customer menekan tombol "minta segera direspon" di portal.
 * Pesannya masuk ke Inbox admin (bukan WhatsApp) supaya tidak tertimbun chat.
 */
function act_portal_notify(): void
{
    $cid = (int)Util::post('cid', 0);
    if (!Util::isPost() || !portal_verified($cid)) Util::redirect(url('portal'));
    portal_gerbang($cid);
    try {
        $jenisPesan = (string)Util::post('kind', 'minta_respon');
        Inbox::kirim($cid, [
            'kind'       => $jenisPesan,
            'message'    => (string)Util::post('message', ''),
            'invoice_id' => (int)Util::post('invoice_id', 0),
        ]);
        // v29: "Minta segera direspon" langsung diemailkan ke admin (dibatasi 3x/jam per customer)
        if ($jenisPesan === 'minta_respon') {
            try { Notif::urgent($cid, Inbox::JENIS['minta_respon'], mb_substr(trim((string)Util::post('message', '')), 0, 1000), (int)Util::post('invoice_id', 0)); } catch (Throwable $e) {}
        }
        Util::flash('ok', 'Pesan kamu sudah masuk ke admin. Ditandai sebagai <b>belum dibaca</b> di sistem kami, '
            . 'jadi tidak akan tertimbun chat WhatsApp. Mohon tunggu ya.');
    } catch (Throwable $ex) {
        Util::flash('error', e($ex->getMessage()));
    }
    Util::back(url('portal/invoices', ['cid' => $cid]));
}

/** v30 #24: "✅ Paket sudah diterima" dari halaman invoice → lanjut ke ajakan ulasan (menu Ulasan). */
function act_portal_terima(): void
{
    $cid = (int)Util::post('cid', 0);
    if (!Util::isPost() || !portal_verified($cid)) Util::redirect(url('portal'));
    portal_gerbang($cid);
    try {
        PaketDiterima::tandai((int)Util::post('invoice_id', 0), $cid, 'customer');
        Util::flash('ok', 'Terima kasih sudah konfirmasi paketmu sampai! 🎉 Mau kasih ulasan singkat? Ulasanmu dibaca admin dulu sebelum tampil di website.');
        Util::redirect(url('portal/ulasan', ['cid' => $cid]));
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::back(url('portal/invoices', ['cid' => $cid]));
}

/** Customer mengirim request barang dari portal → masuk menu "Request Cust" admin. */
function act_portal_request(): void
{
    if (!Util::isPost()) Util::redirect(url('portal') . '#request');
    $cid = (int)Util::post('cid', 0);
    $kembali = $cid && portal_verified($cid) ? url('portal/invoices', ['cid' => $cid]) . '#request' : url('portal') . '#request';
    // jebakan bot: kolom tersembunyi ini selalu kosong kalau diisi manusia
    if (trim((string)Util::post('website', '')) !== '') Util::redirect($kembali);
    try {
        $nama = trim((string)Util::post('nama', (string)Util::post('customer_name', '')));
        $wa   = trim((string)Util::post('wa', ''));
        $cidSah = 0;
        if ($cid && portal_verified($cid)) {
            $c = CustomerRepo::find($cid);
            if ($c) {
                $cidSah = (int)$c['id'];
                $nama = (string)$c['invoice_name'];
                if ($wa === '') $wa = (string)$c['wa'];
            }
        }
        RequestRepo::cekBatas();
        $umum = [
            'customer_id' => $cidSah,
            'nama'        => $nama,
            'wa'          => $wa,
            'source'      => 'portal',
            'ref_code'    => Referral::kodeSesi(),
        ];

        $itemNames = $_POST['item_names'] ?? null;
        if (is_array($itemNames)) {
            $qtys  = is_array($_POST['qtys'] ?? null) ? $_POST['qtys'] : [];
            $notes = is_array($_POST['notes'] ?? null) ? $_POST['notes'] : [];
            $items = [];
            $uploadedPhotos = [];
            try {
                foreach ($itemNames as $idx => $nm) {
                    $nm = trim((string)$nm);
                    if ($nm === '') continue;
                    $fotos = Uploader::imagesForRequestItem((int)$idx, 'requests', 5);
                    foreach ($fotos as $fp) $uploadedPhotos[] = $fp;
                    $qtyVal = trim((string)($qtys[$idx] ?? ''));
                    $items[] = [
                        'item_name' => $nm,
                        'qty'       => ($qtyVal === '' || (int)$qtyVal <= 0) ? 1 : (int)$qtyVal,
                        'notes'     => (string)($notes[$idx] ?? ''),
                        'photo'     => $fotos[0] ?? '',
                        'photos'    => $fotos,
                    ];
                    if (count($items) >= 3) break;
                }
                $ids = RequestRepo::buatBanyak($umum, $items);
            } catch (Throwable $gagal) {
                foreach ($uploadedPhotos as $fp) { if ($fp !== '') @unlink(PUBLIC_PATH . '/' . $fp); }
                throw $gagal;
            }
            $jml = count($ids);
            $pesanSukses = $jml > 1
                ? ($jml . ' barang request berhasil dikirim sekaligus. ' . e(Konten::t('web_form_sukses')))
                : e(Konten::t('web_form_sukses'));
            Util::flash('ok', $pesanSukses . ($wa !== '' ? '' : ' Karena nomor WhatsApp tidak diisi, pantau info di grup atau chat admin ya.'));
        } else {
            if (trim((string)Util::post('item_name', '')) === '') throw new InvalidArgumentException('Nama barang wajib diisi.');
            $foto = !empty($_FILES['photo']['name']) ? Uploader::image('photo', 'requests') : '';
            try {
                RequestRepo::buat($umum + [
                    'item_name'   => Util::post('item_name', ''),
                    'qty'         => Util::post('qty', 1),
                    'notes'       => Util::post('notes', ''),
                    'photo'       => $foto,
                    'tanpa_batas' => true,
                ]);
            } catch (Throwable $gagal) {
                if ($foto !== '') @unlink(PUBLIC_PATH . '/' . $foto);
                throw $gagal;
            }
            Util::flash('ok', e(Konten::t('web_form_sukses'))
                . ($wa !== '' ? '' : ' Karena nomor WhatsApp tidak diisi, pantau info di grup atau chat admin ya.'));
        }
    } catch (Throwable $ex) {
        Util::flash('error', e($ex->getMessage()));
    }
    Util::redirect($kembali);
}

/**
 * "Akun saya": alamat pengiriman, nomor WA tambahan, pilihan notifikasi, keamanan.
 * Perubahan langsung terlihat admin (kolom yang sama dengan data customer di panel admin).
 */
function act_portal_akun(): void
{
    $cid = (int)Util::get('cid', (int)Util::post('cid', 0));
    $c = portal_gerbang($cid);
    $balik = url('portal/akun', ['cid' => $cid]);
    if (Util::isPost()) {
        $aksi = (string)Util::post('aksi', '');
        try {
            if ($aksi === 'alamat') {
                PortalAkun::simpanAlamat($c, $_POST);
                Util::flash('ok', 'Alamat tersimpan 📍 Admin akan memakai alamat ini saat mengirim pesananmu.');
                // v29: disimpan dari pop-up "Lengkapi alamat" di halaman invoice → kembali ke sana
                if (Util::post('balik') === 'invoice') $balik = url('portal/invoices', ['cid' => $cid]) . '#kurir';
            } elseif ($aksi === 'kontak_tambah') {
                if (!Batas::boleh('kontak:' . $cid, 10, 86400)) throw new RuntimeException('Terlalu sering menambah nomor hari ini. Coba lagi besok, atau chat admin.');
                PortalAkun::tambahKontak($c, is_scalar($_POST['wa'] ?? null) ? (string)$_POST['wa'] : '', is_scalar($_POST['label'] ?? null) ? (string)$_POST['label'] : '');
                Util::flash('ok', 'Nomor WhatsApp tambahan tersimpan.');
            } elseif ($aksi === 'kontak_hapus') {
                PortalAkun::hapusKontak($cid, (int)Util::post('id', 0));
                Util::flash('ok', 'Nomor dihapus dari daftarmu.');
            } elseif ($aksi === 'notif') {
                PortalAkun::simpanPrefs($c, array_map('strval', (array)($_POST['notif'] ?? [])));
                Util::flash('ok', 'Pilihan notifikasi tersimpan.');
            } elseif ($aksi === 'email') {   // v29: email opsional + verifikasi
                $balik .= '#email';
                Util::flash('ok', PortalAkun::simpanEmail($c, is_scalar($_POST['email'] ?? null) ? (string)$_POST['email'] : '', array_map('strval', (array)($_POST['email_notif'] ?? []))));
            } elseif ($aksi === 'email_ulang') {
                $balik .= '#email';
                PortalAkun::kirimVerifikasi($cid);
                Util::flash('ok', 'Tautan verifikasi dikirim ulang. Cek kotak masuk & folder Spam/Promosi.');
            } elseif ($aksi === 'email_banner') {
                PortalAkun::tutupBannerEmail($cid);
                if (Util::post('ke') === 'akun') { Util::redirect(url('portal/akun', ['cid' => $cid]) . '#email'); }
                Util::redirect(url('portal/invoices', ['cid' => $cid]));
            } elseif ($aksi === 'saldo_lanjut') {
                $d = PortalAkun::simpanPilihanSaldo($c, 'lanjut', $_POST);
                $balik = Util::post('balik') === 'invoices'
                    ? (url('portal/invoices', ['cid' => $cid]) . '#saldo-lebih')
                    : (url('portal/akun', ['cid' => $cid]) . '#saldo-lebih');
                Util::flash('ok', '🛍️ Tersimpan! Saldo lebih bayarmu otomatis disiapkan untuk ' . e($d['batch']) . '.');
            } elseif ($aksi === 'saldo_refund') {
                $d = PortalAkun::simpanPilihanSaldo($c, 'refund', $_POST);
                $balik = Util::post('balik') === 'invoices'
                    ? (url('portal/invoices', ['cid' => $cid]) . '#saldo-lebih')
                    : (url('portal/akun', ['cid' => $cid]) . '#saldo-lebih');
                Util::flash('ok', '✅ Nomor rekening (' . e($d['bank'] . ' ' . $d['norek'] . ' a.n. ' . $d['atas_nama']) . ') sudah dikirim ke pesan ' . e(Chat::nama()) . '. Klik tombol WA di bawah jika ingin konfirmasi langsung ke WhatsApp Admin.');
            }
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        Util::redirect($balik);
    }
    $saldoAktif = PaymentRepo::creditBalance($cid);
    $lebihInv = Db::all("SELECT id, number, total, paid, (paid - total) AS lebih FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND paid > total + 0.5 ORDER BY id DESC", [$cid]);
    $totalLebihInv = array_sum(array_map(fn($x) => (float)$x['lebih'], $lebihInv));
    $riwayatSaldo = Db::all("SELECT s.*, i.number AS asal_number, t.number AS target_number FROM store_credits s LEFT JOIN invoices i ON i.id = s.source_invoice_id LEFT JOIN invoices t ON t.id = s.target_invoice_id WHERE s.customer_id = ? AND s.status <> 'batal' ORDER BY s.id DESC LIMIT 15", [$cid]);
    View::render('portal/akun', [
        'c' => $c, 'kontak' => PortalAkun::kontak($cid), 'prefs' => PortalAkun::prefs($c), 'voucher' => Voucher::untukPortal($cid), 'referral' => Referral::untukPortal($cid),
        'requests' => Db::all('SELECT * FROM customer_requests WHERE customer_id = ? ORDER BY id DESC LIMIT 15', [$cid]),
        'saldoTotal' => Util::idr($saldoAktif + $totalLebihInv),
        'saldoAktif' => $saldoAktif,
        'lebihInv' => $lebihInv,
        'riwayatSaldo' => $riwayatSaldo,
    ], 'Akun Saya', 'layout/portal');
}

/** v29: tautan verifikasi email customer (dibuka dari email — tidak butuh PIN). */
function act_portal_email_ok(): void
{
    $cid = (int)Util::get('c', 0);
    if (!Batas::boleh('emailok:' . Util::ip(), 30, 3600)) { Util::flash('error', 'Terlalu banyak percobaan. Coba lagi nanti.'); Util::redirect(url('portal')); }
    $c = PortalAkun::verifikasiEmail($cid, (string)Util::get('t', ''));
    if (!$c) {
        Util::flash('error', 'Tautan verifikasi tidak berlaku (sudah dipakai, kedaluwarsa, atau salah). Minta tautan baru di Akun Saya.');
        Util::redirect(portal_verified($cid) ? url('portal/akun', ['cid' => $cid]) . '#email' : url('portal'));
    }
    Util::flash('ok', '✅ Email <b>' . e((string)$c['email']) . '</b> terverifikasi. Kabar dari kami akan dikirim ke email ini sesuai pilihanmu.');
    Util::redirect(portal_verified($cid) ? url('portal/akun', ['cid' => $cid]) . '#email' : url('portal'));
}

/**
 * Ulasan & rekomendasi trip (v1.7.7). Ulasan melalui dua langkah: formulir → layar "baca dulu" (pemberitahuan) → kirim.
 * Semua kiriman masuk ke admin; hanya yang dicentang admin yang tampil di beranda.
 */
function act_portal_ulasan(): void
{
    $cid = (int)Util::get('cid', (int)Util::post('cid', 0));
    $c = portal_gerbang($cid);
    $balik = url('portal/ulasan', ['cid' => $cid]);
    $mode = 'form'; $isi = ['jenis' => 'ulasan', 'identitas' => 'nama', 'rating' => 0, 'isi' => ''];
    if (Util::isPost()) {
        $aksi = (string)Util::post('aksi', '');
        $ambil = fn(string $k) => is_scalar($_POST[$k] ?? null) ? (string)$_POST[$k] : '';
        try {
            if ($aksi === 'ulasan' || $aksi === 'ulasan_kirim') {
                $isi = ['jenis' => $ambil('jenis'), 'identitas' => $ambil('identitas'), 'rating' => (int)$ambil('rating'), 'isi' => $ambil('isi')];
                $v = Ulasan::periksa($isi);          // gagal → kembali ke formulir dengan isian terjaga
                $isi = $v;
                if ($aksi === 'ulasan') $mode = 'cek';   // langkah 2: tampilkan pemberitahuan, belum disimpan
                else {
                    Ulasan::kirim($c, $v);
                    Util::flash('ok', 'Terima kasih sudah menulis! 🩵 Pesanmu sudah masuk ke admin.');
                    Util::redirect($balik);
                }
            } elseif ($aksi === 'ulasan_ubah') {   // "← Ubah lagi" dari layar baca-dulu: kembali ke formulir, isian terjaga
                $isi = ['jenis' => $ambil('jenis'), 'identitas' => $ambil('identitas'), 'rating' => (int)$ambil('rating'), 'isi' => $ambil('isi')];
            } elseif ($aksi === 'rekom') {
                Ulasan::kirimRekomendasi($c, $ambil('negara'), $ambil('alasan'));
                Util::flash('ok', 'Terima kasih! Rekomendasi trip-mu sudah masuk ke admin ✈️');
                Util::redirect($balik . '#rekom');
            }
        } catch (InvalidArgumentException | RuntimeException $ex) { Util::flash('error', e($ex->getMessage())); }
    }
    View::render('portal/ulasan', ['c' => $c, 'mode' => $mode, 'isi' => $isi, 'riwayat' => Ulasan::milik($cid), 'rekomendasi' => Ulasan::rekomendasiMilik($cid),
        'rekom' => ['negara' => is_scalar($_POST['negara'] ?? null) ? (string)$_POST['negara'] : '', 'alasan' => is_scalar($_POST['alasan'] ?? null) ? (string)$_POST['alasan'] : '']],
        'Ulasan & rekomendasi', 'layout/portal');
}

/** Halaman publik Reseller: "Coming Soon" + daftar tunggu (v1.7.12). */
function act_portal_reseller(): void
{
    $isi = ['nama' => '', 'wa' => ''];
    $sukses = '';
    if (Util::isPost()) {
        $isi = ['nama' => is_scalar($_POST['nama'] ?? null) ? (string)$_POST['nama'] : '', 'wa' => is_scalar($_POST['wa'] ?? null) ? (string)$_POST['wa'] : ''];
        if (trim((string)Util::post('website', '')) !== '') Util::redirect(url('portal/reseller'));   // jebakan bot
        try {
            $sukses = Reseller::gabung($isi['wa'], $isi['nama']) === 'baru' ? 'baru' : 'sudah';
            $isi = ['nama' => '', 'wa' => ''];
        } catch (InvalidArgumentException | RuntimeException $ex) { Util::flash('error', e($ex->getMessage())); }
    }
    View::render('portal/reseller', ['isi' => $isi, 'sukses' => $sukses], 'Reseller', 'layout/portal');
}

/** Customer mengunggah bukti transfer → menunggu dicek admin (belum mengubah tagihan). */
/** Customer mengklaim voucher dari portal (v1.7.0). */
function act_portal_voucher_klaim(): void
{
    $cid = (int)Util::post('cid', 0);
    if (!Util::isPost() || !portal_verified($cid)) Util::redirect(url('portal'));
    portal_gerbang($cid);
    $balik = (int)Util::post('balik', 0);
    $tujuan = $balik && Db::val('SELECT COUNT(*) FROM invoices WHERE id = ? AND customer_id = ?', [$balik, $cid], 0)
        ? url('portal/invoice', ['id' => $balik]) : url('portal/invoices', ['cid' => $cid]);
    try {
        if (!Batas::boleh('voucher:' . $cid, 30, 3600)) throw new RuntimeException('Terlalu sering mencoba. Tunggu sebentar ya.');
        $r = Voucher::klaim((int)Util::post('voucher_id', 0), $cid);
        Util::flash('ok', 'Voucher berhasil diklaim 🎉 ' . ($r['terpasang'] ? 'Langsung dipakai di invoice ' . $r['terpasang'] . '.' : 'Otomatis dipakai di invoice berikutnya.'));
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect($tujuan . '#voucher');
}

/** Customer memilih kurir (J&T / Checkout Shopee / Paxel) untuk satu trip (v1.6.0). */
function act_portal_kurir(): void
{
    $cid = (int)Util::post('cid', 0);
    if (!Util::isPost() || !portal_verified($cid)) Util::redirect(url('portal'));
    $c = portal_gerbang($cid);
    $invId = (int)Util::post('invoice_id', 0);
    $balik = $invId && Db::val('SELECT COUNT(*) FROM invoices WHERE id = ? AND customer_id = ?', [$invId, $cid], 0)
        ? url('portal/invoice', ['id' => $invId]) : url('portal/invoices', ['cid' => $cid]);
    $metode = (string)Util::post('metode', '');
    try {
        if (!Batas::boleh('kurir:' . $cid, 30, 3600)) throw new RuntimeException('Terlalu sering mengganti kurir. Coba lagi sebentar lagi, atau chat admin.');
        // v29: alamat dilengkapi dari pop-up "Lengkapi alamat" sekaligus dengan memilih kurir
        if (Util::post('isi_alamat') === '1' && in_array($metode, PilihKirim::BUTUH_ALAMAT, true)) {
            $in = [];
            foreach (['real_name', 'address', 'subdistrict', 'district', 'city', 'province', 'postal'] as $k) $in[$k] = is_scalar($_POST[$k] ?? null) ? (string)$_POST[$k] : (string)($c[$k] ?? '');
            if (trim((string)Util::post('hp_lain', '')) !== '') { $in['hp_mode'] = 'lain'; $in['hp_lain'] = (string)Util::post('hp_lain', ''); }
            PortalAkun::simpanAlamat($c, $in);
            $c = CustomerRepo::find($cid) ?: $c;
        }
        $r = PilihKirim::pilih($c, (int)Util::post('trip_id', 0), $metode);
        Util::flash('ok', 'Pengiriman: ' . $r['label'] . ' 🚚 Admin sudah diberi tahu.' . ($r['alamat_kurang'] ? ' Lengkapi alamatmu supaya paket bisa dikirim.' : ''));
    } catch (InvalidArgumentException $ex) {
        Util::flash('warn', e($ex->getMessage()));
        if ($ex instanceof AlamatKurangException || Util::post('isi_alamat') === '1') {
            // buka lagi pop-up alamat; isian yang sudah diketik tidak hilang
            if (Util::post('isi_alamat') === '1') {
                $draf = [];
                foreach (['real_name', 'address', 'subdistrict', 'district', 'city', 'province', 'postal', 'hp_lain'] as $k) $draf[$k] = mb_substr(is_scalar($_POST[$k] ?? null) ? (string)$_POST[$k] : '', 0, 500);
                $_SESSION['alamat_draf'] = $draf;
            }
            $balik .= (str_contains($balik, '?') ? '&' : '?') . 'lengkapi=' . rawurlencode($metode);
        }
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect($balik . '#kurir');
}

function act_portal_bukti(): void
{
    $cid = (int)Util::post('cid', 0);
    if (!Util::isPost() || !portal_verified($cid)) Util::redirect(url('portal'));
    $c = portal_gerbang($cid);
    $invId = (int)Util::post('invoice_id', 0);
    $balik = $invId ? url('portal/invoice', ['id' => $invId]) : url('portal/invoices', ['cid' => $cid]);
    try {
        BuktiBayar::kirim($c, $_POST, 'bukti');
        Util::flash('ok', 'Bukti transfer terkirim ✓ Admin akan mengeceknya. Tagihan di sini berubah setelah bukti diterima.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect($balik . '#rincian-bayar');
}

/** Gambar bukti milik customer sendiri (berkas ada di luar folder publik). */
function act_portal_bukti_berkas(): void
{
    $p = BuktiBayar::find((int)Util::get('id', 0));
    $cid = $p ? (int)$p['customer_id'] : 0;
    $path = null;
    if ($p) {
        $c = CustomerRepo::find($cid);
        $milikSendiri = $c && portal_verified($cid) && !PortalAkun::pinWajib($c) && ($_SESSION['portal_sidik'][$cid] ?? '') === portal_sidik($c);
        if ($milikSendiri || Auth::can('payments')) $path = BuktiBayar::berkas($p);
    }
    if (!$path) { http_response_code(404); exit('Berkas tidak ditemukan.'); }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

function act_portal_logout(): void
{
    unset($_SESSION['portal_ok'], $_SESSION['portal_sidik'], $_SESSION['portal_boleh'], $_SESSION['daftar_baru']);
    Util::flash('ok', 'Kamu sudah keluar dari akun. Sampai jumpa lagi! 👋');
    Util::redirect(url('portal'));
}

// ============================================================================
// v29: CHAT DUA ARAH (sisi customer) — semua jalur memeriksa customer sudah masuk dengan PIN-nya sendiri
// ============================================================================

/** Customer yang sedang masuk untuk jalur chat (JSON). Tidak mengalihkan halaman — menjawab JSON bila belum masuk. */
function portal_chat_c(): array
{
    $cid = (int)Util::get('cid', (int)Util::post('cid', 0));
    $c = $cid && portal_verified($cid) ? CustomerRepo::find($cid) : null;
    if (!$c || (int)($c['merged_into'] ?? 0) > 0 || ($_SESSION['portal_sidik'][$cid] ?? '') !== portal_sidik($c) || PortalAkun::pinWajib($c)) {
        Util::json(['ok' => false, 'masuk' => false, 'pesan' => 'Sesi berakhir. Masuk lagi dengan PIN-mu ya.'], 401);
    }
    return $c;
}

function portal_chat_status(): array
{
    $st = Chat::statusAdmin();
    $wa = Settings::get('wa_admin');
    return $st + ['aktif' => Chat::aktif(), 'wa' => $wa ? Util::waLink($wa, 'Halo admin, saya mau tanya (urgent).') : ''];
}

function act_portal_chat_buka(): void
{
    $c = portal_chat_c();
    Pengumuman::salurkan((int)$c['id']);   // v30: pengumuman untuk customer ini dibuat jadi pesan saat chat dibuka
    $t = Chat::thread((int)$c['id']);
    $tid = (int)$t['id'];
    Db::update('chat_threads', ['cust_aktif_at' => Util::now()], 'id = :id', ['id' => $tid]);
    Util::json(['ok' => true, 'thread' => Chat::keadaan($t, 'cust'), 'pesan' => Chat::formatBanyak(Chat::pesan($tid), 'cust'),
                'adaLama' => (int)Db::val('SELECT COUNT(*) FROM chat_messages WHERE thread_id = ?', [$tid], 0) > 40,
                'status' => portal_chat_status(), 'ditanya' => Chat::sedangDitanya((int)$c['id'])]);
}

function act_portal_chat_poll(): void
{
    $c = portal_chat_c();
    $cid = (int)$c['id'];
    $perluSalur = ((int)($_SESSION['_cust_poll_ts_' . $cid] ?? 0)) < time() - 60;
    if ($perluSalur) $_SESSION['_cust_poll_ts_' . $cid] = time();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($perluSalur && ((string)Util::get('v', '') === '-2' || (string)Util::get('ringan', '') === '1')) {
        try { Pengumuman::salurkan($cid); } catch (Throwable $e) {}
    }
    $t = Chat::thread($cid, false);
    $tid = $t ? (int)$t['id'] : 0;
    if ($tid && $perluSalur) {
        try { Db::update('chat_threads', ['cust_aktif_at' => Util::now()], 'id = :id', ['id' => $tid]); } catch (Throwable $e) {}
    }
    $v = (int)Util::get('v', -1);
    $akhir = (int)Util::get('akhir', 0);
    $hemat = false;
    $out = ['ok' => true, 'hemat' => $hemat, 'status' => portal_chat_status()];
    if ($tid && ($t = Chat::threadById($tid))) {
        $out['thread'] = Chat::keadaan($t, 'cust');
        if ((int)$t['versi'] !== $v && (string)Util::get('ringan', '') !== '1') {
            $out['pesan'] = Chat::formatBanyak(Chat::pesan($tid, $akhir), 'cust');
            $out['reaksi'] = Chat::reaksiTerkini($tid);
            $out['ditanya'] = Chat::sedangDitanya($cid);
            $out['tanya'] = Db::all('SELECT message_id, status FROM chat_tanya WHERE thread_id = ?', [$tid]);
        }
    } else $out['thread'] = ['versi' => 0, 'ketik' => null, 'baca_lawan' => 0, 'unread' => 0];
    Util::json($out);
}

function act_portal_chat_lama(): void
{
    $c = portal_chat_c();
    $t = Chat::thread((int)$c['id'], false);
    $rows = $t ? Chat::pesan((int)$t['id'], 0, (int)Util::get('sebelum', 0), 40, (int)Util::get('sampai', 0)) : [];
    $adaLama = $rows ? (int)Db::val('SELECT COUNT(*) FROM chat_messages WHERE thread_id = ? AND id < ?', [(int)$t['id'], (int)$rows[0]['id']], 0) > 0 : false;
    Util::json(['ok' => true, 'pesan' => Chat::formatBanyak($rows, 'cust'), 'adaLama' => $adaLama]);
}

/** v30 #12: data untuk "💳 Kirim bukti bayar" di chat (invoice + sisa tagihan). */
function act_portal_chat_bukti_data(): void
{
    $c = portal_chat_c();
    $inv = Db::all("SELECT id, number, balance FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY (balance > 0.5) DESC, id DESC LIMIT 10", [(int)$c['id']]);
    Util::json(['ok' => true, 'hariIni' => Util::today(), 'nama' => (string)($c['real_name'] ?: $c['invoice_name']),
                'invoice' => array_map(fn($i) => ['id' => (int)$i['id'], 'number' => (string)$i['number'], 'sisa_n' => (float)$i['balance'] > 0.5 ? (int)round((float)$i['balance']) : 0], $inv)]);
}

/** v30 #12: bukti bayar dari chat → sistem Bukti Bayar yang SAMA (batas, aturan & status sama), lalu kartu statusnya di chat. */
function act_portal_chat_bukti(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        $id = BuktiBayar::kirim($c, $_POST, 'bukti');
        $m = Chat::kirim(['cid' => (int)$c['id'], 'dari' => 'cust', 'jenis' => 'kartu', 'meta' => ['kartu' => 'bukti', 'bukti_id' => $id],
                          'klien_id' => (string)Util::post('klien_id', ''), 'tanpa_bot' => true]);
        Util::json(['ok' => true, 'pesan' => Chat::format($m, 'cust')]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #12: request barang dari chat → Request Cust (batas sama dengan formulir request), lalu kartu request di chat. */
function act_portal_chat_request(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        RequestRepo::cekBatas();
        $umum = [
            'nama'        => (string)$c['invoice_name'],
            'wa'          => (string)$c['wa'],
            'customer_id' => (int)$c['id'],
            'source'      => 'portal',
        ];
        $itemNames = $_POST['item_names'] ?? null;
        if (is_array($itemNames)) {
            $qtys  = is_array($_POST['qtys'] ?? null) ? $_POST['qtys'] : [];
            $notes = is_array($_POST['notes'] ?? null) ? $_POST['notes'] : [];
            $items = [];
            $uploadedPhotos = [];
            try {
                foreach ($itemNames as $idx => $nm) {
                    $nm = trim((string)$nm);
                    if ($nm === '') continue;
                    $fotos = Uploader::imagesForRequestItem((int)$idx, 'requests', 5);
                    foreach ($fotos as $fp) $uploadedPhotos[] = $fp;
                    $qtyVal = trim((string)($qtys[$idx] ?? ''));
                    $items[] = [
                        'item_name' => $nm,
                        'qty'       => ($qtyVal === '' || (int)$qtyVal <= 0) ? 1 : (int)$qtyVal,
                        'notes'     => (string)($notes[$idx] ?? ''),
                        'photo'     => $fotos[0] ?? '',
                        'photos'    => $fotos,
                    ];
                    if (count($items) >= 3) break;
                }
                $ids = RequestRepo::buatBanyak($umum, $items);
            } catch (Throwable $gagal) {
                foreach ($uploadedPhotos as $fp) { if ($fp !== '') @unlink(PUBLIC_PATH . '/' . $fp); }
                throw $gagal;
            }
            $pesanList = [];
            $mTerakhir = null;
            foreach ($ids as $i => $rid) {
                $klienId = $i === 0 ? (string)Util::post('klien_id', '') : '';
                $m = Chat::kirim([
                    'cid'       => (int)$c['id'],
                    'dari'      => 'cust',
                    'jenis'     => 'kartu',
                    'meta'      => ['kartu' => 'request', 'request_id' => $rid],
                    'klien_id'  => $klienId,
                    'tanpa_bot' => true,
                ]);
                $fmt = Chat::format($m, 'cust');
                $pesanList[] = $fmt;
                $mTerakhir = $fmt;
            }
            Util::json(['ok' => true, 'pesan' => $mTerakhir, 'pesan_banyak' => $pesanList, 'jumlah' => count($ids)]);
        } else {
            if (trim((string)Util::post('item_name', '')) === '') throw new InvalidArgumentException('Nama barang wajib diisi.');
            $foto = !empty($_FILES['photo']['name']) ? Uploader::image('photo', 'requests') : '';
            try {
                $rid = RequestRepo::buat($umum + [
                    'item_name'   => Util::post('item_name', ''),
                    'qty'         => max(1, (int)Util::post('qty', 1)),
                    'notes'       => Util::post('notes', ''),
                    'photo'       => $foto,
                    'tanpa_batas' => true,
                ]);
            } catch (Throwable $gagal) { if ($foto !== '') @unlink(PUBLIC_PATH . '/' . $foto); throw $gagal; }
            $m = Chat::kirim(['cid' => (int)$c['id'], 'dari' => 'cust', 'jenis' => 'kartu', 'meta' => ['kartu' => 'request', 'request_id' => $rid],
                              'klien_id' => (string)Util::post('klien_id', ''), 'tanpa_bot' => true]);
            Util::json(['ok' => true, 'pesan' => Chat::format($m, 'cust')]);
        }
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #12: formulir alamat di chat (kolom sama dengan Akun Saya). */
function act_portal_chat_alamat_data(): void
{
    $c = portal_chat_c();
    $hp = PortalAkun::pilihanHp($c);
    $kolom = [
        ['k' => 'real_name', 'label' => 'Nama penerima', 'v' => (string)($c['real_name'] ?: $c['invoice_name']), 'wajib' => true],
        ['k' => 'hp', 'label' => 'Nomor HP penerima', 'v' => Util::phonePretty((string)$hp['wa']), 'wajib' => true, 'tipe' => 'tel'],
        ['k' => 'address', 'label' => 'Alamat lengkap (jalan, nomor, RT/RW, patokan)', 'v' => (string)$c['address'], 'wajib' => true, 'tipe' => 'textarea'],
        ['k' => 'subdistrict', 'label' => 'Kelurahan / Desa', 'v' => (string)$c['subdistrict'], 'wajib' => false],
        ['k' => 'district', 'label' => 'Kecamatan', 'v' => (string)$c['district'], 'wajib' => true],
        ['k' => 'city', 'label' => 'Kota / Kabupaten', 'v' => (string)$c['city'], 'wajib' => true],
        ['k' => 'province', 'label' => 'Provinsi', 'v' => (string)$c['province'], 'wajib' => true],
        ['k' => 'postal', 'label' => 'Kode pos', 'v' => (string)$c['postal'], 'wajib' => false],
    ];
    Util::json(['ok' => true, 'kolom' => $kolom]);
}

function act_portal_chat_alamat(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        $in = $_POST;
        // nomor HP penerima: nomor terdaftar (utama / tambahan) atau nomor lain — aturan sama dengan Akun Saya
        $hp = Util::normPhone((string)Util::post('hp', ''));
        $terdaftar = array_column(PortalAkun::nomorTerdaftar($c), 'wa');
        if ($hp === '' || in_array($hp, $terdaftar, true)) { $in['hp_mode'] = 'terdaftar'; $in['hp_terdaftar'] = $hp ?: Util::normPhone((string)$c['wa']); }
        else { $in['hp_mode'] = 'lain'; $in['hp_lain'] = $hp; }
        PortalAkun::simpanAlamat($c, $in);
        Util::json(['ok' => true, 'pesan' => 'Alamat tersimpan 📍 Sama dengan alamat di Akun Saya.']);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #16: klaim voucher dari kartu voucher di chat (aturan klaim sama dengan menu voucher). */
function act_portal_chat_klaim(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        $cid = (int)$c['id'];
        if (!Batas::boleh('voucher:' . $cid, 30, 3600)) throw new RuntimeException('Terlalu sering mencoba. Tunggu sebentar ya.');
        $vid = (int)Util::post('voucher_id', 0);
        $r = Voucher::klaim($vid, $cid);
        Util::json(['ok' => true, 'pesan' => '🎉 Voucher diklaim' . ($r['terpasang'] ? ' dan sudah dipakai di invoice ' . $r['terpasang'] : ' — otomatis dipakai di invoice berikutnya'),
                    'kartu' => ChatKartu::segarkan(['kartu' => 'voucher', 'voucher_id' => $vid], 'cust', $cid)]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #27: "🔔 Kabari kalau ready" dari kartu produk habis di chat. */
function act_portal_chat_kabari(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        if (!Batas::boleh('rskabari:' . (int)$c['id'], 20, 3600)) throw new RuntimeException('Terlalu sering. Coba lagi nanti.');
        $baru = ReadyStock::kabari((int)Util::post('stok_id', 0), (int)$c['id'], '', '');
        Util::json(['ok' => true, 'pesan' => $baru ? 'Siap! ' . Chat::nama() . ' kabari di chat begitu ready lagi 🔔' : 'Kamu sudah terdaftar untuk dikabari 👍']);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #24: "✅ Paket sudah diterima". */
function act_portal_chat_terima(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        $iid = (int)Util::post('invoice_id', 0);
        PaketDiterima::tandai($iid, (int)$c['id'], 'customer');
        Util::json(['ok' => true, 'pesan' => 'Terima kasih sudah konfirmasi! 🎉', 'kartu' => ChatKartu::segarkan(['kartu' => 'paket', 'invoice_id' => $iid], 'cust', (int)$c['id'])]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #24: ulasan setelah paket diterima → menu Ulasan (dicek admin dulu sebelum tampil). */
function act_portal_chat_ulasan(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        Ulasan::kirim($c, ['jenis' => 'ulasan', 'rating' => (int)Util::post('bintang', 0), 'isi' => (string)Util::post('isi', ''),
                           'identitas' => (string)Util::post('samar', '0') === '1' ? 'samar' : 'nama']);
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** #1 ⚡ Urgent dari menu "+" chat. */
function act_portal_chat_urgent(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        if (!Chat::aktif()) throw new RuntimeException('Chat sedang tidak tersedia.');
        $r = Chat::urgent((int)$c['id'], (string)Util::post('klien_id', ''));
        Util::json(['ok' => true] + $r + ['pesan' => $r['sudah'] ? 'Admin sudah diberi tahu, mohon tunggu ya 🙏' : 'Admin sudah diberi tahu lewat email. Chatmu ada di paling atas daftar admin ⚡']);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

function act_portal_chat_kirim(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        $foto = '';
        if (!empty($_FILES['foto']['name'])) $foto = Chat::simpanFoto($_FILES['foto'], (int)$c['id'], 'cust');
        if ((string)Util::post('jenis', '') === 'tanya') {
            $m = Chat::kirimTanya((int)$c['id'], (int)Util::post('invoice_id', 0), array_map('intval', (array)($_POST['barang'] ?? [])),
                (string)Util::post('kategori', ''), (string)Util::post('isi', ''), $foto, (string)Util::post('klien_id', ''), (string)Util::post('sumber', 'invoice'));
        } elseif ((string)Util::post('jenis', '') === 'kartu') {
            // v30 #10: "💬 Tanya MinJi" dari halaman Ready Stock — customer hanya boleh mengirim kartu produk
            if ((string)Util::post('kartu', '') !== 'rs') throw new InvalidArgumentException('Kartu tidak dikenal.');
            $sid = (int)Util::post('stok_id', 0);
            if (!ReadyStock::produk($sid)) throw new RuntimeException('Barang ini sudah tidak dijual.');
            $m = Chat::kirim(['cid' => (int)$c['id'], 'dari' => 'cust', 'jenis' => 'kartu', 'meta' => ['kartu' => 'rs', 'stok_id' => $sid],
                              'isi' => (string)Util::post('isi', ''), 'klien_id' => (string)Util::post('klien_id', ''), 'tanpa_bot' => true]);
            Db::update('chat_threads', ['label_rs_at' => Util::now()], 'id = :id', ['id' => (int)$m['thread_id']]);
        } else {
            $m = Chat::kirim(['cid' => (int)$c['id'], 'dari' => 'cust', 'isi' => (string)Util::post('isi', ''), 'foto' => $foto,
                              'balas_id' => (int)Util::post('balas_id', 0), 'klien_id' => (string)Util::post('klien_id', '')]);
        }
        Util::json(['ok' => true, 'pesan' => Chat::format($m, 'cust'), 'ditanya' => Chat::sedangDitanya((int)$c['id'])]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

function act_portal_chat_baca(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    $t = Chat::thread((int)$c['id'], false);
    if ($t) Chat::baca((int)$t['id'], 'cust', (int)Util::post('sampai', 0));
    Util::json(['ok' => true]);
}

function act_portal_chat_ketik(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    $t = Chat::thread((int)$c['id'], false);
    if ($t) Chat::ketik((int)$t['id'], 'cust');
    Util::json(['ok' => true]);
}

function act_portal_chat_reaksi(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        $t = Chat::thread((int)$c['id'], false);
        if (!$t) throw new RuntimeException('Belum ada percakapan.');
        Chat::reaksi((int)$t['id'], (int)Util::post('id', 0), 'cust', (string)Util::post('emoji', ''));
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** Foto di chat — hanya milik percakapan customer ini sendiri. */
function act_portal_chat_foto(): void
{
    $cid = (int)Util::get('cid', 0);
    $c = $cid && portal_verified($cid) ? CustomerRepo::find($cid) : null;
    if (!$c || ($_SESSION['portal_sidik'][$cid] ?? '') !== portal_sidik($c)) { http_response_code(403); exit('Masuk dulu ya.'); }
    $m = Db::first('SELECT foto, dihapus_at FROM chat_messages WHERE id = ? AND customer_id = ?', [(int)Util::get('id', 0), $cid]);
    $p = $m && empty($m['dihapus_at']) ? Chat::berkas((string)$m['foto']) : null;
    if (!$p) { http_response_code(404); exit('Foto tidak ditemukan.'); }
    Chat::kirimFoto($p);
}

/** Daftar invoice & barang untuk "Tanya soal pesanan". */
function act_portal_chat_tanya_data(): void
{
    $c = portal_chat_c();
    Util::json(['ok' => true, 'invoice' => Chat::dataTanya((int)$c['id']), 'kategori' => Chat::KATEGORI, 'kategoriKirim' => Chat::KATEGORI_KIRIM,
                'kategoriSumber' => Chat::KATEGORI_SUMBER, 'ditanya' => Chat::sedangDitanya((int)$c['id'])]);
}

function act_portal_chat_push(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $c = portal_chat_c();
    try {
        $sub = json_decode((string)Util::post('sub', ''), true);
        if ((string)Util::post('hapus', '') === '1') { Push::hapus((string)($sub['endpoint'] ?? '')); Util::json(['ok' => true]); }
        Push::simpan('cust', (int)$c['id'], is_array($sub) ? $sub : []);
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

// ============================================================================
// v32: PILIHAN SAAT SCAN QR DARI LUAR WEB (KAMERA HP BIASA) — CUSTOMER VS ADMIN
// ============================================================================

/**
 * Ketika QR label paket (https://maujastipih.com/?k=...) di-scan menggunakan aplikasi kamera bawaan HP di luar web,
 * tampilkan halaman pilihan:
 *  1) Masuk sebagai CUSTOMER dengan nama pemilik paket tersebut
 *  2) Masuk sebagai ADMIN (langsung ke Mode Kirim & siap scan beruntun paket berikutnya)
 */
function act_portal_qr_pilih(): void
{
    $k = trim((string)Util::get('k', Util::get('q', '')));
    $b = Label::bacaLengkap($k);
    $invId = (int)($b['id'] ?? 0);
    $slot = (string)($b['slot'] ?? '');
    $inv = $invId > 0 ? InvoiceRepo::find($invId) : null;
    if (!$inv || !empty($inv['deleted_at']) || (string)$inv['status'] === 'batal') {
        Util::flash('warn', 'Kode QR paket tidak dikenali atau sudah tidak berlaku.');
        Util::redirect(url('portal'));
    }
    $c = CustomerRepo::find((int)$inv['customer_id']) ?: [];
    $eksInfo = KirimRepo::infoEkspedisiLengkap($inv);
    $slots = KirimRepo::daftarSlot($invId);
    $slotLabel = '';
    if ($slot !== '' && count($slots) > 1) {
        foreach ($slots as $idx => $sl) {
            if ($sl['slot'] === $slot) {
                $slotLabel = 'Koli ' . ($idx + 1) . '/' . count($slots) . ' · ' . $sl['label'];
                break;
            }
        }
    }
    $urlAdminMode = url('kirim/mode', ['k' => $k]);
    $urlAdminDrop = url('kirim/mode', ['k' => $k, 'mode' => 'drop']);
    $urlCustMasuk = url('portal/qr_masuk_cust', ['k' => $k]);

    View::render('portal/qr_pilih', [
        'k'            => $k,
        'inv'          => $inv,
        'c'            => $c,
        'eksInfo'      => $eksInfo,
        'slotLabel'    => $slotLabel,
        'jmlSlot'      => count($slots),
        'resi'         => KirimRepo::resiSekarang($invId),
        'sudahAdmin'   => Auth::check(),
        'namaAdmin'    => Auth::check() ? (string)(Auth::user()['name'] ?? 'Admin') : '',
        'sudahCust'    => portal_verified((int)$inv['customer_id']),
        'urlAdminMode' => $urlAdminMode,
        'urlAdminDrop' => $urlAdminDrop,
        'urlCustMasuk' => $urlCustMasuk,
    ], 'Scan QR Paket · ' . ($c['invoice_name'] ?? $inv['number']), 'layout/portal');
}

/** Aksi saat pengguna memilih "Masuk sebagai CUSTOMER [Nama]" dari layar hasil scan QR. */
function act_portal_qr_masuk_cust(): void
{
    $k = trim((string)Util::get('k', ''));
    $b = Label::bacaLengkap($k);
    $invId = (int)($b['id'] ?? 0);
    $inv = $invId > 0 ? InvoiceRepo::find($invId) : null;
    if (!$inv || !empty($inv['deleted_at']) || (string)$inv['status'] === 'batal') {
        Util::redirect(url('portal'));
    }
    $cid = (int)$inv['customer_id'];
    portal_izinkan($cid);
    if (portal_verified($cid)) {
        Util::redirect(url('portal/invoice', ['id' => $invId]));
    }
    Util::redirect(url('portal/verify', ['cid' => $cid]));
}
