<?php
/**
 * Ready Stock — etalase publik, keranjang, checkout, dan halaman pesanan customer (v1.9.0).
 * Semua halaman ini bisa dibuka tanpa login; login/daftar hanya diminta saat checkout.
 */
require_once APP_PATH . '/modules/portal.php';

/** Customer yang sedang masuk di sesi ini (PIN sudah dimasukkan & PIN wajib sudah dibuat); 0 bila belum. Tidak pernah mengalihkan halaman. */
function rs_cid(): int
{
    $ok = array_values(array_filter(array_map('intval', (array)($_SESSION['portal_ok'] ?? []))));
    while ($ok) {
        $cid = array_pop($ok);
        $c = CustomerRepo::find($cid);
        if (!$c || (int)($c['merged_into'] ?? 0) > 0 || empty($c['active'])) continue;
        if (($_SESSION['portal_sidik'][$cid] ?? '') !== portal_sidik($c)) continue;
        if (PortalAkun::pinWajib($c)) continue;
        return $cid;
    }
    return 0;
}

/** Berapa jenis barang di keranjang (untuk lencana menu). */
function rs_jumlah_keranjang(): int { return count(ReadyStock::keranjang()); }

function rs_data_umum(): array
{
    return ['mode' => ReadyStock::mode(), 'jmlKeranjang' => rs_jumlah_keranjang()];
}

function act_rs_index(): void
{
    Visit::catat('readystock');
    Referral::tangkap();
    ReadyStock::proses();
    $q = trim(mb_substr((string)Util::get('q', ''), 0, 80));
    $urut = in_array((string)Util::get('urut', ''), ['terbaru', 'murah', 'mahal'], true) ? (string)Util::get('urut', '') : 'terbaru';
    View::render('portal/rs_index', rs_data_umum() + [
        'aktif' => ReadyStock::aktif(), 'q' => $q, 'urut' => $urut, 'rows' => ReadyStock::aktif() ? ReadyStock::etalase($q, $urut) : [],
        'voucher' => array_values(array_filter(Voucher::publik(), fn($v) => $v['tipe'] === 'pertama')),
        'cid' => rs_cid(),
    ], 'Ready Stock', 'layout/portal');
}

function act_rs_produk(): void
{
    Visit::catat('readystock');
    ReadyStock::proses();
    $id = (int)Util::get('id', 0);
    $s = ReadyStock::aktif() ? ReadyStock::produk($id) : null;
    if (!$s) { Util::flash('warn', 'Barang ini sudah tidak dijual atau tidak ditemukan.'); Util::redirect(url('rs')); }
    $cid = rs_cid();
    $lain = array_values(array_filter(ReadyStock::etalase('', 'terbaru'), fn($x) => (int)$x['id'] !== $id && (int)$x['qty'] > 0));
    $judul = $s['item_name'];
    $harga = $s['h']['harga'];
    $link = rs_link_publik('rs/produk', ['id' => $id]);
    $foto = $s['photo'] ? rs_base_publik() . '/' . ltrim((string)$s['photo'], '/') : '';
    $desk = trim((string)$s['deskripsi']) !== '' ? mb_substr(trim((string)$s['deskripsi']), 0, 200) : $judul . ' — ' . Util::rp($harga) . '. Ready stock, siap kirim dari ' . Settings::get('business_name') . '.';
    $head = '<meta name="description" content="' . e($desk) . '"><link rel="canonical" href="' . e($link) . '">'
        . '<meta property="og:type" content="product"><meta property="og:title" content="' . e($judul . ' — Ready Stock') . '"><meta property="og:description" content="' . e($desk) . '"><meta property="og:url" content="' . e($link) . '">'
        . ($foto !== '' ? '<meta property="og:image" content="' . e($foto) . '">' : '')
        . '<meta name="twitter:card" content="summary_large_image">'
        . '<script type="application/ld+json">' . json_encode([
            '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $judul, 'description' => $desk, 'image' => $foto ? [$foto] : [],
            'offers' => ['@type' => 'Offer', 'priceCurrency' => 'IDR', 'price' => (string)(int)round($harga), 'url' => $link,
                         'availability' => (int)$s['qty'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', 'itemCondition' => 'https://schema.org/NewCondition'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
    View::render('portal/rs_produk', rs_data_umum() + [
        's' => $s, 'cid' => $cid, 'lain' => array_slice($lain, 0, 4), 'link' => $link, 'head' => $head,
        'peminat' => ReadyStock::jumlahPeminat($id), 'diKeranjang' => ReadyStock::keranjang()[$id] ?? 0,
    ], $judul . ' · Ready Stock', 'layout/portal');
}

/** URL dasar situs untuk tautan yang dibagikan / SEO (memakai domain di Pengaturan bila ada). */
function rs_base_publik(): string
{
    $dom = trim(Settings::get('domain'));
    return $dom !== '' ? 'https://' . preg_replace('#^https?://#', '', rtrim($dom, '/')) : rtrim((defined('BASE_URL') ? BASE_URL : ''), '/');
}
function rs_link_publik(string $route, array $p = []): string
{
    return rs_base_publik() . '/index.php?' . http_build_query(['r' => $route] + $p);
}

function act_rs_tambah(): void
{
    if (!Util::isPost()) Util::redirect(url('rs'));
    $id = (int)Util::post('stok_id', 0); $qty = max(1, (int)Util::post('qty', 1));
    $beli = (string)Util::post('aksi', '') === 'beli';
    try {
        if (!Batas::boleh('rskeranjang:' . Util::ip(), 120, 600)) throw new RuntimeException('Terlalu sering. Tunggu sebentar ya.');
        ReadyStock::tambahKeranjang($id, $qty);
        $s = ReadyStock::produk($id);
        Util::flash('ok', e($s['item_name'] ?? 'Barang') . ' masuk keranjang 🛒');
        Util::redirect($beli ? url('rs/checkout') : (string)(Util::post('balik', '') === 'produk' ? url('rs/produk', ['id' => $id]) : url('rs/keranjang')));
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
        Util::redirect(url('rs/produk', ['id' => $id]));
    }
}

function act_rs_keranjang(): void
{
    if (Util::isPost()) {
        $aksi = (string)Util::post('aksi', '');
        if ($aksi === 'kosong') ReadyStock::simpanKeranjang([]);
        elseif ($aksi === 'simpan') {
            foreach ((array)($_POST['qty'] ?? []) as $id => $n) ReadyStock::ubahKeranjang((int)$id, (int)$n);
        } elseif ($aksi === 'hapus') ReadyStock::ubahKeranjang((int)Util::post('stok_id', 0), 0);
        if ((string)Util::post('lanjut', '') === '1') Util::redirect(url('rs/checkout'));
        Util::redirect(url('rs/keranjang'));
    }
    $isi = ReadyStock::isiKeranjang();
    // rapikan keranjang: buang yang sudah tidak ada, sesuaikan jumlah
    $k = []; foreach ($isi['baris'] as $b) $k[(int)$b['s']['id']] = (int)$b['qty'];
    ReadyStock::simpanKeranjang($k);
    View::render('portal/rs_keranjang', rs_data_umum() + ['isi' => $isi], 'Keranjang · Ready Stock', 'layout/portal');
}

function act_rs_checkout(): void
{
    ReadyStock::proses();
    $cid = rs_cid();
    $isi = ReadyStock::isiKeranjang();
    if (!ReadyStock::aktif()) { Util::flash('warn', 'Ready Stock sedang ditutup sementara.'); Util::redirect(url('rs')); }
    if (!$isi['baris']) { Util::flash('warn', 'Keranjangmu masih kosong. Pilih barang dulu ya.'); Util::redirect(url('rs')); }
    portal_ingat_tujuan('rs/checkout');   // setelah masuk / membuat PIN, kembali ke sini
    if (Util::isPost() && (string)Util::post('aksi', '') === 'pesan') {
        if (!$cid) { Util::flash('warn', 'Masuk dulu ya, baru pesanan bisa dikirim.'); Util::redirect(url('rs/checkout')); }
        try {
            if (!Batas::boleh('rspesan:' . $cid, 10, 3600)) throw new RuntimeException('Terlalu sering memesan. Coba lagi sebentar lagi atau chat admin.');
            if (abs((float)Util::parseNum(Util::post('total_lihat', 0)) - (float)$isi['total']) > 0.5) throw new RuntimeException('Harga atau stok barang di keranjangmu baru saja berubah (total sekarang ' . Util::rp($isi['total']) . '). Cek keranjangmu lagi ya.');
            $k = []; foreach ($isi['baris'] as $b) $k[(int)$b['s']['id']] = (int)$b['qty'];
            $rs = ReadyStock::pesan($cid, $k, (string)Util::post('catatan', ''));
            ReadyStock::simpanKeranjang([]);
            unset($_SESSION['portal_balik']);
            Util::flash('ok', $rs['mode'] === 'trip'
                ? 'Pesanan masuk & barangmu sudah di-keep ✅ Barang Ready Stock ini ikut di invoice trip-mu (satu total, satu pembayaran).'
                : 'Pesanan masuk 🎉 Admin akan mengonfirmasi, lalu kamu punya ' . ReadyStock::bayarMenit() . ' menit untuk membayar.');
            Util::redirect(url('rs/pesanan', ['kode' => $rs['kode']]));
        } catch (Throwable $e) {
            Util::flash('error', e($e->getMessage()));
            Util::redirect(url('rs/keranjang'));
        }
    }
    $c = $cid ? CustomerRepo::find($cid) : null;
    $m = ReadyStock::mode();
    $inv = ($cid && $m['mode'] === 'trip') ? InvoiceRepo::cariDiTrip($cid, (int)$m['trip_id']) : null;
    View::render('portal/rs_checkout', rs_data_umum() + [
        'isi' => $isi, 'cid' => $cid, 'c' => $c, 'invTrip' => $inv,
        'daftar' => ['nama' => (string)($_SESSION['rs_form']['nama'] ?? ''), 'email' => (string)($_SESSION['rs_form']['email'] ?? ''), 'wa' => (string)($_SESSION['rs_form']['wa'] ?? ''),
                     'ref' => (string)($_SESSION['rs_form']['ref'] ?? Referral::kodeSesi())],
        'adaReferral' => Referral::berjalan(),
    ], 'Checkout · Ready Stock', 'layout/portal');
}

/** Daftar akun baru dari halaman checkout (nama lengkap, email, HP aktif, PIN, kode referral opsional). */
function act_rs_daftar(): void
{
    if (!Util::isPost()) Util::redirect(url('rs/checkout'));
    if (trim((string)Util::post('website', '')) !== '') Util::redirect(url('rs'));   // jebakan bot
    $in = ['nama' => trim((string)Util::post('nama', '')), 'email' => trim((string)Util::post('email', '')), 'wa' => trim((string)Util::post('wa', '')),
           'ref' => strtoupper(trim((string)Util::post('ref', '')))];
    $_SESSION['rs_form'] = $in;
    try {
        if (!Batas::boleh('rsdaftar:' . Util::ip(), 6, 3600)) throw new RuntimeException('Terlalu banyak pendaftaran dari jaringan ini. Coba lagi nanti atau chat admin.');
        $nama = preg_replace('/\s+/u', ' ', $in['nama']);
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) throw new InvalidArgumentException('Isi nama lengkap (minimal 3 huruf).');
        if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($in['email']) > 150) throw new InvalidArgumentException('Alamat email belum benar.');
        $wa = Util::normPhone($in['wa']);
        if (!Util::phoneValid($wa)) throw new InvalidArgumentException('Nomor HP belum benar. Pakai nomor yang aktif di WhatsApp, contoh 0812xxxxxxxx.');
        // nomor / nama yang sudah terdaftar → arahkan masuk, jangan membuat akun kembar
        $adaWa = Db::first("SELECT id, invoice_name FROM customers WHERE wa = ? AND (merged_into IS NULL OR merged_into = 0) LIMIT 1", [$wa])
              ?: Db::first("SELECT c.id, c.invoice_name FROM customer_contacts k JOIN customers c ON c.id = k.customer_id WHERE k.wa = ? AND (c.merged_into IS NULL OR c.merged_into = 0) LIMIT 1", [$wa]);
        if ($adaWa) throw new RuntimeException('Nomor ini sudah terdaftar. Silakan masuk dengan akun lamamu (cari namamu di kotak "Cek Invoice" di beranda), lalu lanjut checkout.');
        if (CustomerRepo::byNorm($nama)) throw new RuntimeException('Nama "' . $nama . '" sudah terdaftar atas nomor lain. Kalau itu kamu, masuk dengan akun lama; kalau bukan, tambahkan nama belakang/inisial supaya berbeda.');
        $pin = preg_replace('/\s+/', '', (string)Util::post('pin_baru', '')); $ulang = preg_replace('/\s+/', '', (string)Util::post('pin_ulang', ''));
        $salah = PortalAkun::cekPin(['wa' => $wa], $pin, $ulang);
        if ($salah !== null) throw new InvalidArgumentException($salah);
        if (!Util::post('setuju', '')) throw new InvalidArgumentException('Centang persetujuan data dulu ya.');

        $cid = (int)Db::transaction(function () use ($nama, $wa, $in, $pin) {
            $cid = CustomerRepo::create(['invoice_name' => $nama, 'real_name' => $nama, 'wa' => $wa, 'source' => 'Ready Stock (daftar sendiri)']);
            Db::update('customers', ['email' => $in['email']], 'id = :id', ['id' => $cid]);
            PortalAkun::simpanPin(CustomerRepo::find($cid), $pin);
            return $cid;
        });
        portal_mark($cid);
        PortalAkun::catatLogin($cid);
        $info = '';
        $kode = Referral::normKode($in['ref']);
        if ($in['ref'] !== '') {
            if ($kode !== '' && Referral::tautkanDariKode($cid, $kode)) $info = ' Kode referral diterima 🤝';
            else $info = ' (Kode referral tidak dikenali atau belum berlaku, akunmu tetap dibuat.)';
        }
        $bonus = Settings::int('poin_bonus_daftar', 0);
        if ($bonus > 0 && Poin::bonus($cid, $bonus, 'daftar', $cid, 'Bonus akun baru')) $info .= ' Bonus ' . $bonus . ' poin masuk 🎁';
        unset($_SESSION['rs_form']);
        Util::flash('ok', 'Akun dibuat! Selamat datang, ' . e($nama) . '.' . e($info));
        Util::redirect(url('rs/checkout'));
    } catch (Throwable $e) {
        Util::flash('error', e($e->getMessage()));
        Util::redirect(url('rs/checkout') . '#daftar');
    }
}

function act_rs_pesanan(): void
{
    ReadyStock::proses();
    $cid = rs_cid();
    if (!$cid) { portal_ingat_tujuan('rs/pesanan'); Util::flash('warn', 'Masuk dulu ya untuk melihat pesananmu (cari namamu di kotak Cek Invoice).'); Util::redirect(url('portal') . '#cek'); }
    $kode = trim((string)Util::get('kode', ''));
    if ($kode === '') {
        $rows = Db::all('SELECT * FROM rs_orders WHERE customer_id = ? ORDER BY id DESC LIMIT 30', [$cid]);
        foreach ($rows as &$r) $r['items'] = ReadyStock::items((int)$r['id']);
        unset($r);
        View::render('portal/rs_pesanan', rs_data_umum() + ['daftar' => $rows, 'rs' => null, 'cid' => $cid], 'Pesanan Ready Stock', 'layout/portal');
        return;
    }
    $rs = Db::first('SELECT * FROM rs_orders WHERE kode = ? AND customer_id = ?', [$kode, $cid]);
    if (!$rs) { Util::flash('warn', 'Pesanan tidak ditemukan.'); Util::redirect(url('rs/pesanan')); }
    $rs['items'] = ReadyStock::items((int)$rs['id']);
    $rs['invoice'] = (int)$rs['invoice_id'] > 0 ? InvoiceRepo::find((int)$rs['invoice_id']) : null;
    View::render('portal/rs_pesanan', rs_data_umum() + ['daftar' => [], 'rs' => $rs, 'cid' => $cid], 'Pesanan ' . $rs['kode'], 'layout/portal');
}

function act_rs_batal(): void
{
    $cid = rs_cid();
    if (!Util::isPost() || !$cid) Util::redirect(url('rs/pesanan'));
    $rs = Db::first('SELECT * FROM rs_orders WHERE kode = ? AND customer_id = ?', [(string)Util::post('kode', ''), $cid]);
    try {
        if (!$rs) throw new RuntimeException('Pesanan tidak ditemukan.');
        ReadyStock::batalkan((int)$rs['id'], 'Dibatalkan customer', true);
        Util::flash('ok', 'Pesanan dibatalkan. Stok kembali dijual.');
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('rs/pesanan'));
}

/**
 * v30 #10: "💬 Tanya MinJi" soal satu produk. Sudah masuk → halaman produk dengan chat terbuka + kartu produk.
 * Belum masuk → diminta Masuk / Daftar dulu, lalu otomatis kembali ke produk ini dengan chat & kartunya terbuka.
 */
function act_rs_tanya(): void
{
    $id = (int)Util::get('id', 0);
    if (!ReadyStock::produk($id)) { Util::flash('warn', 'Barang ini sudah tidak dijual.'); Util::redirect(url('rs')); }
    $tujuan = ['id' => $id, 'chat_rs' => $id];
    if (rs_cid()) Util::redirect(url('rs/produk', $tujuan));
    portal_ingat_tujuan('rs/produk', $tujuan);
    Util::flash('info', 'Masuk dulu ya (cari namamu lalu masukkan PIN) supaya bisa chat dengan ' . e(Chat::nama()) . '. Belum punya akun? <a href="' . e(url('daftar')) . '">Daftar di sini</a> — setelah itu kamu kembali ke barang ini.');
    Util::redirect(url('portal') . '#cek');
}

/** "Kabari saya kalau ready lagi". */
function act_rs_kabari(): void
{
    if (!Util::isPost()) Util::redirect(url('rs'));
    $id = (int)Util::post('stok_id', 0);
    if (trim((string)Util::post('website', '')) !== '') Util::redirect(url('rs'));
    try {
        if (!Batas::boleh('rskabari:' . Util::ip(), 12, 3600)) throw new RuntimeException('Terlalu sering. Coba lagi nanti.');
        $cid = rs_cid();
        $baru = ReadyStock::kabari($id, $cid ?: null, (string)Util::post('wa', ''), (string)Util::post('nama', ''));
        Util::flash('ok', $baru ? 'Siap! Kami kabari lewat WhatsApp begitu ready lagi 🔔' : 'Nomor ini sudah terdaftar untuk dikabari 👍');
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('rs/produk', ['id' => $id]));
}
