<?php
/**
 * Chat admin (v29) — halaman Chat (daftar percakapan + isi + data customer) dan jalur data untuk tombol chat di semua halaman admin.
 * Hak akses: "Chat customer" (membaca & membalas), "Atur jam operasional chat" (jadwal, saklar, libur, balasan cepat).
 */

function chat_t_admin(): array
{
    $tid = (int)Util::get('t', (int)Util::post('t', 0));
    $t = $tid ? Chat::threadById($tid) : null;
    if (!$t) Util::json(['ok' => false, 'pesan' => 'Percakapan tidak ditemukan.'], 404);
    return $t;
}

function act_chat_index(): void
{
    Chat::tandaiAdminAktif();
    View::render('chat/index', [
        't' => (int)Util::get('t', 0),
        'cid' => (int)Util::get('cid', 0),
        'templat' => chat_templat(),
        'bolehAtur' => Auth::can('chat_atur'),
    ], 'Chat customer');
}

/** Balasan cepat (templat) — diatur di Pengaturan Chat. */
function chat_templat(): array { return Chat::templat(); }

/** "Ada yang baru?" — ditahan maks. ±20 detik bila tidak ada perubahan (hemat proses hosting). */
function act_chat_poll(): void
{
    // v41: Lepaskan kunci sesi SEGERA & gunakan Non-Blocking Instant Poll (0ms tahan server)
    // agar worker PHP/LiteSpeed tidak pernah tertahan 20 detik saat admin mengeklik menu!
    $perluTandai = ((int)($_SESSION['_admin_aktif_poll_ts'] ?? 0)) < time() - 60;
    if ($perluTandai) $_SESSION['_admin_aktif_poll_ts'] = time();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($perluTandai) { try { Chat::tandaiAdminAktif(); } catch (Throwable $e) {} }
    $g = (int)Util::get('g', -1);
    $tid = (int)Util::get('t', 0);
    $v = (int)Util::get('v', -1);
    $akhir = (int)Util::get('akhir', 0);
    $hemat = false;
    $ringan = (string)Util::get('ringan', '') === '1';   // panel tertutup: cukup jumlah belum dibaca
    $out = ['ok' => true, 'g' => Chat::versiBerkas('g'), 'hemat' => $hemat, 'belum' => Chat::jumlahBelumDibaca()];
    if (!$ringan && $out['g'] !== $g) $out['daftar'] = Chat::daftar('', 40);
    if ($tid && !$ringan && ($t = Chat::threadById($tid))) {
        $out['thread'] = Chat::keadaan($t, 'admin') + ['id' => $tid];
        if ((int)$t['versi'] !== $v) {
            $out['pesan'] = Chat::formatBanyak(Chat::pesan($tid, $akhir), 'admin');
            $out['reaksi'] = Chat::reaksiTerkini($tid);
            $out['tanya'] = Db::all("SELECT message_id, status, selesai_by FROM chat_tanya WHERE thread_id = ?", [$tid]);
        }
    }
    Util::json($out);
}

function act_chat_daftar(): void
{
    Util::json(['ok' => true, 'g' => Chat::versiBerkas('g'), 'daftar' => Chat::daftar(trim((string)Util::get('q', '')), 80, (string)Util::get('belum', '') === '1'),
                'belum' => Chat::jumlahBelumDibaca()]);
}

function act_chat_buka(): void
{
    $t = chat_t_admin();
    $tid = (int)$t['id'];
    Util::json(['ok' => true, 'thread' => Chat::keadaan($t, 'admin') + ['id' => $tid], 'pesan' => Chat::formatBanyak(Chat::pesan($tid), 'admin'),
                'customer' => Chat::infoCustomer((int)$t['customer_id']), 'adaLama' => (int)Db::val('SELECT COUNT(*) FROM chat_messages WHERE thread_id = ?', [$tid], 0) > 40,
                'tanya' => Db::all("SELECT message_id, status, selesai_by FROM chat_tanya WHERE thread_id = ?", [$tid])]);
}

function act_chat_lama(): void
{
    $t = chat_t_admin();
    $sampai = (int)Util::get('sampai', 0);
    $rows = Chat::pesan((int)$t['id'], 0, (int)Util::get('sebelum', 0), 40, $sampai);
    $adaLama = $rows ? (int)Db::val('SELECT COUNT(*) FROM chat_messages WHERE thread_id = ? AND id < ?', [(int)$t['id'], (int)$rows[0]['id']], 0) > 0 : false;
    Util::json(['ok' => true, 'pesan' => Chat::formatBanyak($rows, 'admin'), 'adaLama' => $adaLama]);
}

/** #8 Tandai belum dibaca (admin). */
function act_chat_belum(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try { $t = chat_t_admin(); Chat::tandaiBelum((int)$t['id']); Util::json(['ok' => true, 'belum' => Chat::jumlahBelumDibaca()]); }
    catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** #3 Tandai beres — pesan yang sudah dijawab otomatis dianggap selesai. */
function act_chat_beres(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try { $t = chat_t_admin(); Chat::beres((int)$t['id']); Util::json(['ok' => true, 'belum' => Chat::jumlahBelumDibaca()]); }
    catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** #23 Cari di riwayat chat. */
function act_chat_cari(): void
{
    $q = trim(mb_substr((string)Util::get('q', ''), 0, 80));
    Util::json(['ok' => true, 'hasil' => Chat::cari($q)]);
}

/** #22 Catatan internal customer (disimpan otomatis dari kolom catatan di samping chat). */
function act_chat_catatan(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        if (!Auth::can('customers') && !Auth::can('chat')) throw new RuntimeException('Tidak punya akses.');
        Chat::simpanCatatan((int)Util::post('cid', 0), (string)Util::post('teks', ''));
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** Admin memulai / membuka chat dengan customer tertentu (mis. dari halaman customer). */

/** v38: Cari customer dari database untuk memulai chat baru atau pilih multi-customer berdasarkan barang yang diorder. */
function act_chat_customer_cari(): void
{
    $q = trim(mb_substr((string)Util::get('q', ''), 0, 100));
    $barang = trim(mb_substr((string)Util::get('barang', ''), 0, 150));
    $tripId = (int)Util::get('trip_id', TripKerja::id());

    // Daftar barang yang sedang diorder di trip aktif (untuk dropdown filter cepat pengumuman barang dadakan)
    $barangTrip = [];
    if ($tripId > 0) {
        $barangTrip = Db::all(
            "SELECT o.item_name, COUNT(DISTINCT o.customer_id) AS jml_cust, COALESCE(SUM(o.qty),0) AS total_qty
             FROM orders o
             WHERE o.deleted_at IS NULL AND o.takeout = 0 AND o.trip_id = ?
             GROUP BY o.item_name
             ORDER BY jml_cust DESC, o.item_name ASC
             LIMIT 150",
            [$tripId]
        );
    }

    $w = ["c.active = 1", "(c.merged_into IS NULL OR c.merged_into = 0)"];
    $a = [];
    if ($q !== '') {
        $lk = '%' . mb_strtolower($q) . '%';
        $w[] = "(LOWER(c.invoice_name) LIKE ? OR LOWER(COALESCE(c.real_name,'')) LIKE ? OR LOWER(COALESCE(c.code,'')) LIKE ? OR c.wa LIKE ?)";
        array_push($a, $lk, $lk, $lk, $lk);
    }
    if ($barang !== '') {
        $lkB = '%' . mb_strtolower($barang) . '%';
        if ($tripId > 0) {
            $w[] = "EXISTS (SELECT 1 FROM orders ox WHERE ox.customer_id = c.id AND ox.deleted_at IS NULL AND ox.takeout = 0 AND ox.trip_id = ? AND LOWER(ox.item_name) LIKE ?)";
            $a[] = $tripId;
            $a[] = $lkB;
        } else {
            $w[] = "EXISTS (SELECT 1 FROM orders ox WHERE ox.customer_id = c.id AND ox.deleted_at IS NULL AND ox.takeout = 0 AND LOWER(ox.item_name) LIKE ?)";
            $a[] = $lkB;
        }
    }

    $limit = ($q !== '' || $barang !== '') ? 150 : 80;
    $rows = Db::all(
        "SELECT c.id, c.code, c.invoice_name, c.real_name, c.wa, c.city,
                (SELECT t.id FROM chat_threads t WHERE t.customer_id = c.id LIMIT 1) AS thread_id
         FROM customers c
         WHERE " . implode(" AND ", $w) . "
         ORDER BY c.invoice_name ASC
         LIMIT " . $limit,
        $a
    );

    // Ambil ringkasan barang yang dipesan customer tersebut di trip aktif (bila ada)
    $cids = array_map(fn($r) => (int)$r['id'], $rows);
    $orderMap = [];
    if ($cids && $tripId > 0) {
        $inSql = implode(',', $cids);
        $ordRows = Db::all(
            "SELECT customer_id, item_name, SUM(qty) AS qty
             FROM orders
             WHERE deleted_at IS NULL AND takeout = 0 AND trip_id = ? AND customer_id IN ($inSql)
             GROUP BY customer_id, item_name
             ORDER BY id DESC",
            [$tripId]
        );
        foreach ($ordRows as $or) {
            $cidK = (int)$or['customer_id'];
            if (!isset($orderMap[$cidK])) $orderMap[$cidK] = [];
            if (count($orderMap[$cidK]) < 4) {
                $orderMap[$cidK][] = $or['item_name'] . (' ×' . (int)$or['qty']);
            }
        }
    }

    $out = array_map(fn($r) => [
        'id'        => (int)$r['id'],
        'nama'      => (string)$r['invoice_name'],
        'real_name' => (string)($r['real_name'] ?? ''),
        'kode'      => (string)($r['code'] ?? ''),
        'wa'        => Util::phonePretty((string)($r['wa'] ?? '')),
        'kota'      => (string)($r['city'] ?? ''),
        'tid'       => (int)($r['thread_id'] ?? 0),
        'barang'    => implode(' · ', $orderMap[(int)$r['id']] ?? []),
    ], $rows);

    Util::json([
        'ok'          => true,
        'customers'   => $out,
        'barang_trip' => $barangTrip,
        'trip_nama'   => TripKerja::nama(),
    ]);
}

/** v38: Mulai atau buka percakapan dengan 1 customer dari database (via AJAX JSON). */
function act_chat_mulai_json(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        $cid = (int)Util::post('cid', 0);
        $c = CustomerRepo::find($cid);
        if (!$c) throw new RuntimeException('Customer tidak ditemukan di database.');
        $t = Chat::thread($cid, true);
        if (!$t) throw new RuntimeException('Gagal membuat ruang percakapan.');
        $tid = (int)$t['id'];
        if (empty($t['last_at'])) {
            $u = Auth::user();
            Db::update('chat_threads', [
                'last_at'   => Util::now(),
                'last_dari' => 'admin',
                'last_nama' => mb_substr((string)($u['name'] ?? Chat::nama()), 0, 100),
                'last_teks' => 'Percakapan siap dimulai',
            ], 'id = :id', ['id' => $tid]);
            Chat::naik($tid);
        }
        Util::json([
            'ok'   => true,
            'tid'  => $tid,
            'cid'  => $cid,
            'nama' => (string)$c['invoice_name'],
        ]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
}

/** v38: Kirim pesan ke Banyak Customer Sekaligus (Multi-Customer Chat / Pengumuman Barang Dadakan: harga berubah, habis stok, dll). */
function act_chat_multi_kirim(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        $rawCids = $_POST['cids'] ?? [];
        if (is_string($rawCids)) $rawCids = explode(',', $rawCids);
        $cids = array_values(array_unique(array_filter(array_map('intval', (array)$rawCids), fn($x) => $x > 0)));
        if (!$cids) throw new InvalidArgumentException('Pilih minimal 1 customer tujuan terlebih dahulu.');
        if (count($cids) > 300) throw new InvalidArgumentException('Maksimal 300 customer sekali kirim.');

        $isiTpl = trim(str_replace("\r\n", "\n", (string)Util::post('isi', '')));
        if ($isiTpl === '') throw new InvalidArgumentException('Tulis isi pesan / pengumuman terlebih dahulu.');

        $foto = '';
        if (!empty($_FILES['foto']['name'])) {
            $foto = Chat::simpanFoto($_FILES['foto'], (int)$cids[0], 'admin');
        }

        $terkirim = 0;
        $tidPertama = 0;
        $namaPertama = '';
        $tripNama = TripKerja::nama();
        $bisnis = Settings::get('business_name', 'Admin');

        foreach ($cids as $cid) {
            $c = CustomerRepo::find($cid);
            if (!$c) continue;
            $isiPersonal = strtr($isiTpl, [
                '{nama}'      => (string)$c['invoice_name'],
                '{nama_asli}' => (string)($c['real_name'] ?: $c['invoice_name']),
                '{trip}'      => $tripNama,
                '{bisnis}'    => $bisnis,
            ]);
            $m = Chat::kirim([
                'cid'  => $cid,
                'dari' => 'admin',
                'isi'  => $isiPersonal,
                'foto' => $foto,
            ]);
            $terkirim++;
            if ($tidPertama === 0) {
                $tidPertama = (int)$m['thread_id'];
                $namaPertama = (string)$c['invoice_name'];
            }
        }

        Audit::log('chat_multi_kirim', 'chat', $terkirim, null, ['cids_count' => $terkirim, 'isi' => mb_substr($isiTpl, 0, 200)], 'Kirim pesan multi-customer via chat');
        Util::json([
            'ok'           => true,
            'terkirim'     => $terkirim,
            'tid_pertama'  => $tidPertama,
            'nama_pertama' => $namaPertama,
            'pesan'        => '✓ Pesan berhasil dikirim ke ' . $terkirim . ' ruang chat customer!',
        ]);
    } catch (Throwable $e) {
        Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
}

function act_chat_mulai(): void
{
    $cid = (int)Util::get('cid', (int)Util::post('cid', 0));
    if (!CustomerRepo::find($cid)) { Util::flash('error', 'Customer tidak ditemukan.'); Util::redirect(url('chat')); }
    $t = Chat::thread($cid);
    Util::redirect(url('chat', ['t' => (int)$t['id']]));
}

function act_chat_kirim(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        $t = chat_t_admin();
        $cid = (int)$t['customer_id'];
        if ((string)Util::post('jenis', '') === 'kartu') {
            $m = Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'jenis' => 'kartu', 'meta' => chat_kartu_admin($cid), 'isi' => (string)Util::post('isi', ''),
                              'klien_id' => (string)Util::post('klien_id', '')]);
            Util::json(['ok' => true, 'pesan' => Chat::format($m, 'admin')]);
        }
        $foto = '';
        if (!empty($_FILES['foto']['name'])) $foto = Chat::simpanFoto($_FILES['foto'], $cid, 'admin');
        $m = Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'isi' => (string)Util::post('isi', ''), 'foto' => $foto,
                          'balas_id' => (int)Util::post('balas_id', 0), 'klien_id' => (string)Util::post('klien_id', '')]);
        Util::json(['ok' => true, 'pesan' => Chat::format($m, 'admin')]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #12: kartu yang boleh dikirim admin dari menu "+" — hanya menunjuk data asli milik customer ini. */
function chat_kartu_admin(int $cid): array
{
    $k = (string)Util::post('kartu', '');
    switch ($k) {
        case 'invoice':
        case 'foto_packing':
            $iid = (int)Util::post('invoice_id', 0);
            if (!Db::val("SELECT COUNT(*) FROM invoices WHERE id = ? AND customer_id = ? AND deleted_at IS NULL", [$iid, $cid], 0)) throw new RuntimeException('Invoice bukan milik customer ini.');
            if ($k === 'foto_packing' && !PackingFoto::untukInvoice($iid)) throw new RuntimeException('Invoice ini belum punya foto packing.');
            return ['kartu' => $k, 'invoice_id' => $iid];
        case 'rs':
            $sid = (int)Util::post('stok_id', 0);
            if (!Db::val('SELECT COUNT(*) FROM stok_fisik WHERE id = ?', [$sid], 0)) throw new RuntimeException('Produk tidak ditemukan.');
            return ['kartu' => 'rs', 'stok_id' => $sid];
        case 'alamat':
            return ['kartu' => 'alamat', 'pesan' => mb_substr(trim((string)Util::post('pesan', '')), 0, 300)];
    }
    throw new InvalidArgumentException('Kartu tidak dikenal.');
}

/** v30 #12: data untuk pilihan menu "+" admin (invoice customer, produk Ready Stock, voucher, foto packing). */
function act_chat_kartu_data(): void
{
    $t = chat_t_admin();
    $cid = (int)$t['customer_id'];
    $jenis = (string)Util::get('jenis', '');
    $out = ['ok' => true];
    if ($jenis === 'invoice' || $jenis === 'foto_packing') {
        $inv = Db::all("SELECT id, number, status, total, balance FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 12", [$cid]);
        $foto = $jenis === 'foto_packing' ? PackingFoto::untukBanyakInvoice(array_column($inv, 'id')) : [];
        $out['invoice'] = array_map(fn($i) => ['id' => (int)$i['id'], 'number' => (string)$i['number'], 'status' => Util::statusLabel((string)$i['status']),
            'total' => Util::rp($i['total']), 'sisa' => (float)$i['balance'] > 0.5 ? Util::rp($i['balance']) : '', 'foto' => count($foto[(int)$i['id']] ?? [])], $inv);
    } elseif ($jenis === 'rs') {
        $rows = array_slice(ReadyStock::etalase(trim(mb_substr((string)Util::get('q', ''), 0, 60)), 'terbaru'), 0, 30);
        $out['produk'] = array_map(fn($r) => ['id' => (int)$r['id'], 'nama' => (string)$r['item_name'], 'harga' => Util::rp($r['h']['harga']), 'stok' => (int)$r['qty'],
            'foto' => (string)$r['photo'] !== '' ? Util::asset((string)$r['photo']) : ''], $rows);
    } elseif ($jenis === 'voucher') {
        $out['perluSetuju'] = Persetujuan::boleh('voucher_chat') === 'setuju';
        $rows = Db::all("SELECT * FROM vouchers WHERE aktif = 1 AND (selesai IS NULL OR selesai >= ?) AND tipe <> 'pertama' ORDER BY id DESC LIMIT 30", [Util::today()]);
        $out['voucher'] = array_values(array_map(fn($v) => ['id' => (int)$v['id'], 'nama' => (string)$v['name'], 'nilai' => Voucher::ringkas($v),
            'ket' => trim(((int)$v['khusus'] ? 'khusus' : 'umum') . ' · ' . Voucher::syarat($v), ' ·')], array_filter($rows, fn($v) => !Voucher::habis($v))));
    }
    Util::json($out);
}

/**
 * v30 #16: voucher dadakan / compliment dari chat. Owner: langsung terkirim. Admin dengan izin "Beri voucher via chat" =
 * "perlu persetujuan": diajukan dulu (customer belum melihat apa pun sampai disetujui). Voucher tercatat di menu Voucher
 * sebagai voucher KHUSUS untuk customer ini ("khusus · dari chat") — aturan voucher biasa tetap berlaku.
 */
function act_chat_voucher(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        $t = chat_t_admin();
        $cid = (int)$t['customer_id'];
        $c = CustomerRepo::find($cid);
        $pilih = (int)Util::post('voucher_id', 0);
        $v = $pilih ? Voucher::find($pilih) : null;
        if ($pilih && !$v) throw new RuntimeException('Voucher tidak ditemukan.');
        $jenis = (string)Util::post('jenis', '');
        $nilai = (float)Util::parseNum((string)Util::post('nilai', '0'));
        $hari = in_array((int)Util::post('hari', 7), [7, 14, 30], true) ? (int)Util::post('hari', 7) : 7;
        if (!$v) {
            if (!in_array($jenis, ['potongan_rp', 'potongan_persen', 'cashback', 'hadiah'], true)) throw new InvalidArgumentException('Pilih jenis voucher.');
            if ($jenis !== 'hadiah' && $nilai <= 0) throw new InvalidArgumentException('Isi nilai voucher.');
            if ($jenis === 'potongan_persen' && $nilai > 100) throw new InvalidArgumentException('Persen maksimal 100.');
            if ($jenis === 'hadiah' && trim((string)Util::post('hadiah', '')) === '') throw new InvalidArgumentException('Isi nama hadiahnya.');
        }
        $teksNilai = $v ? Voucher::ringkas($v) : ($jenis === 'hadiah' ? 'Hadiah: ' . trim((string)Util::post('hadiah', '')) : ($jenis === 'potongan_persen' ? (float)$nilai . '%' : Util::rp($nilai)) . ($jenis === 'cashback' ? ' cashback' : ''));
        Persetujuan::minta('voucher_chat', [
            'judul' => 'Voucher via chat untuk ' . ($c['invoice_name'] ?? 'customer') . ': ' . $teksNilai,
            'ringkasan' => ($v ? 'Voucher yang sudah ada: ' . $v['name'] : 'Voucher baru · berlaku ' . $hari . ' hari' . ((float)Util::parseNum((string)Util::post('min', '0')) > 0 ? ' · min. belanja ' . Util::rp(Util::parseNum((string)Util::post('min', '0'))) : ''))
                . "\nPesan: " . (string)Util::post('pesan', ''),
            'nominal' => $v ? ($v['nilai_tipe'] === 'rupiah' ? (float)$v['nilai'] : 0) : ($jenis === 'potongan_persen' || $jenis === 'hadiah' ? 0 : $nilai),
            'alasan' => (string)Util::post('alasan', ''), 'ref_type' => 'customer', 'ref_id' => $cid, 'customer_id' => $cid,
        ]);
        // --- disetujui / Owner: buat voucher khusus (atau daftarkan customer sebagai penerima voucher khusus yang dipilih)
        if ($v) {
            if (!Voucher::berlaku($v) || Voucher::habis($v)) throw new RuntimeException('Voucher itu sudah tidak berlaku / habis.');
            if ((int)$v['khusus'] === 1 && !Voucher::penerima($v, $cid)) Voucher::tambahPenerima((int)$v['id'], [$cid], 'Dari chat: ' . mb_substr((string)Util::post('alasan', ''), 0, 200));
            $vid = (int)$v['id'];
        } else {
            $d = ['name' => 'Hadiah dari ' . Chat::nama() . ' 💜', 'selesai' => Util::addDays(Util::today(), $hari), 'aktif' => 1, 'gabung' => 1,
                  'min_belanja' => (string)Util::parseNum((string)Util::post('min', '0')), 'catatan' => mb_substr('khusus · dari chat' . (trim((string)Util::post('alasan', '')) !== '' ? ' · ' . trim((string)Util::post('alasan', '')) : ''), 0, 255)];
            if ($jenis === 'hadiah') $d += ['tipe' => 'hadiah', 'hadiah_nama' => trim((string)Util::post('hadiah', ''))];
            elseif ($jenis === 'cashback') $d += ['tipe' => 'cashback', 'nilai_tipe' => 'rupiah', 'nilai' => (string)$nilai];
            else $d += ['tipe' => 'kuota', 'nilai_tipe' => $jenis === 'potongan_persen' ? 'persen' : 'rupiah', 'nilai' => (string)$nilai];
            $vid = Voucher::simpan($d, null, [$cid], 'Dari chat' . (trim((string)Util::post('alasan', '')) !== '' ? ': ' . trim((string)Util::post('alasan', '')) : ''));
        }
        $m = Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'jenis' => 'kartu', 'meta' => ['kartu' => 'voucher', 'voucher_id' => $vid, 'pesan' => mb_substr(trim((string)Util::post('pesan', '')), 0, 300)],
                          'klien_id' => (string)Util::post('klien_id', '')]);
        Audit::log('voucher_chat', 'voucher', $vid, null, ['customer_id' => $cid], 'Voucher dikirim lewat chat');
        Util::json(['ok' => true, 'pesan' => 'Voucher terkirim ke customer 🎁', 'chat' => Chat::format($m, 'admin')]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** v30 #21: "Jadikan order" dari pesan customer — masuk invoice trip berjalan customer ini (urutan input terjaga). */
function act_chat_jadikan_order(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        if (!Auth::can('orders')) throw new RuntimeException('Butuh hak akses Order.');
        $t = chat_t_admin();
        $cid = (int)$t['customer_id'];
        $mid = (int)Util::post('pesan_id', 0);
        $msg = Db::first("SELECT id, isi FROM chat_messages WHERE id = ? AND thread_id = ? AND dari = 'cust'", [$mid, (int)$t['id']]);
        if (!$msg) throw new RuntimeException('Pesan customer tidak ditemukan.');
        $nama = trim(mb_substr((string)Util::post('nama', ''), 0, 255));
        if ($nama === '') throw new InvalidArgumentException('Isi nama barangnya.');
        $qty = max(1, (int)Util::parseNum((string)Util::post('qty', '1')));
        $harga = Util::idr(Util::parseHarga(Util::post('harga', 0)));
        $tujuan = RequestRepo::invoiceTujuan($cid);
        $klien = preg_replace('/[^A-Za-z0-9_-]/', '', (string)Util::post('klien_id', '')) ?: Util::uid('C');
        $oid = OrderRepo::add($cid, ['period_id' => $tujuan['period_id'], 'trip_id' => $tujuan['trip_id'], 'item_name' => $nama, 'qty' => $qty, 'unit_price' => $harga,
                                     'source' => 'Chat', 'notes' => 'Dari chat: ' . mb_substr((string)$msg['isi'], 0, 200), 'batch_uid' => 'CHAT-' . $mid . '-' . substr($klien, 0, 30)]);
        $o = OrderRepo::find($oid);
        $no = (string)Db::val('SELECT number FROM invoices WHERE id = ?', [(int)$o['invoice_id']], '');
        $chat = null;
        if ((string)Util::post('kabari', '1') === '1') {
            $m = Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'jenis' => 'kartu', 'meta' => ['kartu' => 'order', 'order_id' => $oid], 'balas_id' => $mid, 'klien_id' => $klien]);
            $chat = Chat::format($m, 'admin');
        }
        Util::json(['ok' => true, 'pesan' => '✓ ' . $nama . ' × ' . $qty . ' dicatat ke ' . $no, 'chat' => $chat, 'invoice' => $no]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

function act_chat_baca(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $t = chat_t_admin();
    Chat::baca((int)$t['id'], 'admin', (int)Util::post('sampai', 0));
    Util::json(['ok' => true, 'belum' => Chat::jumlahBelumDibaca()]);
}

function act_chat_ketik(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    $t = chat_t_admin();
    $u = Auth::user();
    Chat::ketik((int)$t['id'], 'admin', (string)($u['name'] ?? 'Admin'));
    Util::json(['ok' => true]);
}

function act_chat_reaksi(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        $t = chat_t_admin();
        Chat::reaksi((int)$t['id'], (int)Util::post('id', 0), 'admin', (string)Util::post('emoji', ''));
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

function act_chat_tarik(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        $t = chat_t_admin();
        Chat::tarikPesan((int)$t['id'], (int)Util::post('id', 0));
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

function act_chat_tanya(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        Chat::selesaiTanya((int)Util::post('id', 0), (string)Util::post('selesai', '1') === '1');
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

function act_chat_foto(): void
{
    $m = Db::first('SELECT foto, dihapus_at FROM chat_messages WHERE id = ?', [(int)Util::get('id', 0)]);
    $p = $m && empty($m['dihapus_at']) ? Chat::berkas((string)$m['foto']) : null;
    if (!$p) { http_response_code(404); exit('Foto tidak ditemukan.'); }
    Chat::kirimFoto($p);
}

/** Simpan langganan notifikasi browser admin (HP/laptop). */
function act_chat_push(): void
{
    if (!Util::isPost()) Util::json(['ok' => false], 405);
    try {
        $sub = json_decode((string)Util::post('sub', ''), true);
        if ((string)Util::post('hapus', '') === '1') { Push::hapus((string)($sub['endpoint'] ?? '')); Util::json(['ok' => true]); }
        Push::simpan('admin', (int)Auth::id(), is_array($sub) ? $sub : []);
        Util::json(['ok' => true]);
    } catch (Throwable $e) { Util::json(['ok' => false, 'pesan' => $e->getMessage()], 422); }
}

/** Pengaturan Chat: saklar darurat, mode, jadwal per hari, libur, balasan cepat, jumlah slot. */
function act_chat_pengaturan(): void
{
    if (!Auth::can('chat_atur')) { http_response_code(403); View::render('errors/403', ['perm' => 'chat_atur'], 'Akses ditolak'); return; }
    if (Util::isPost()) {
        try {
            $sebelum = ['aktif' => Settings::get('chat_aktif', '1'), 'mode' => Settings::get('chat_mode', 'jadwal'), 'jadwal' => Settings::get('chat_jadwal', ''),
                        'libur' => Settings::get('chat_libur_sampai', ''), 'libur_teks' => Settings::get('chat_libur_teks', '')];
            $mode = (string)Util::post('mode', 'jadwal');
            if (!in_array($mode, ['jadwal', 'online', 'offline'], true)) $mode = 'jadwal';
            $jadwal = [];
            foreach (array_keys(Chat::HARI) as $h) {
                $buka = !empty($_POST['hari'][$h]['buka']);
                $dari = (string)($_POST['hari'][$h]['dari'] ?? ''); $sampai = (string)($_POST['hari'][$h]['sampai'] ?? '');
                if (!$buka) { $jadwal[$h] = null; continue; }
                if (!preg_match('/^\d{2}:\d{2}$/', $dari) || !preg_match('/^\d{2}:\d{2}$/', $sampai) || $dari >= $sampai) {
                    throw new InvalidArgumentException('Jam ' . Chat::HARI[$h] . ' belum benar (jam buka harus sebelum jam tutup).');
                }
                $jadwal[$h] = [$dari, $sampai];
            }
            $libur = trim((string)Util::post('libur_sampai', ''));
            if ($libur !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $libur)) throw new InvalidArgumentException('Format tanggal libur tidak valid.');
            $templat = [];
            foreach ((array)($_POST['tpl_judul'] ?? []) as $i => $jud) {
                $isi = trim((string)($_POST['tpl_isi'][$i] ?? ''));
                if ($isi === '') continue;
                $templat[] = [mb_substr(trim((string)$jud) !== '' ? trim((string)$jud) : mb_substr($isi, 0, 20), 0, 40), mb_substr($isi, 0, 1000)];
            }
            // v30: identitas "Hello MinJi" (nama & foto yang dilihat customer), balasan otomatis, templat kabar request, pengingat tagihan
            $nama = trim(mb_substr((string)Util::post('chat_nama', 'MinJi'), 0, 30));
            if ($nama === '' || preg_match('~[<>{}]~', $nama)) throw new InvalidArgumentException('Nama chat tidak valid.');
            if (!empty($_FILES['chat_foto']['name'])) Settings::set('chat_foto', Uploader::image('chat_foto', 'logo', 400));
            if (Util::post('hapus_foto')) Settings::set('chat_foto', '');
            $hariIngat = implode(',', array_values(array_unique(array_filter(array_map('intval', explode(',', (string)Util::post('ingat_hari', '3,7'))), fn($x) => $x >= 1 && $x <= 60))));
            $v30 = ['chat_nama' => $nama, 'chat_bot_aktif' => Util::post('bot_aktif') ? '1' : '0', 'chat_bot_jeda_jam' => (string)max(1, min(24, (int)Util::post('bot_jeda', 3))),
                    'ingat_aktif' => Util::post('ingat_aktif') ? '1' : '0', 'ingat_hari' => $hariIngat !== '' ? $hariIngat : '3,7', 'ingat_teks' => mb_substr(trim((string)Util::post('ingat_teks', '')), 0, 600)];
            foreach (array_keys(RequestRepo::TPL_CHAT) as $k) $v30['chat_tpl_req_' . $k] = mb_substr(trim(str_replace("\r\n", "\n", (string)($_POST['tpl_req'][$k] ?? ''))), 0, 1000);
            Settings::setMany($v30);
            Settings::setMany([
                'chat_aktif' => Util::post('aktif') ? '1' : '0',
                'chat_mode' => $mode,
                'chat_jadwal' => json_encode($jadwal),
                'chat_libur_sampai' => $libur,
                'chat_libur_teks' => mb_substr(trim((string)Util::post('libur_teks', '')), 0, 200),
                'chat_templat' => json_encode(array_slice($templat, 0, 20), JSON_UNESCAPED_UNICODE),
                'chat_slot' => (string)max(1, min(12, (int)Util::post('slot', 4))),
            ]);
            Audit::log('chat_pengaturan', 'settings', 'chat', $sebelum, ['aktif' => Settings::get('chat_aktif'), 'mode' => $mode, 'jadwal' => $jadwal, 'libur' => $libur]);
            Chat::naikGlobal();
            Util::flash('ok', 'Pengaturan chat disimpan.');
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        Util::redirect(url('chat/pengaturan'));
    }
    View::render('chat/pengaturan', ['jadwal' => Chat::jadwal(), 'templat' => chat_templat()], 'Pengaturan chat');
}

/** v30 #19: Pengumuman MinJi — daftar, buat/ubah draf, pratinjau jumlah penerima. */
function act_chat_pengumuman(): void
{
    $id = (int)Util::get('id', (int)Util::post('id', 0));
    if (Util::isPost()) {
        try {
            $d = $_POST;
            if (!empty($_FILES['foto']['name'])) $d['foto_simpan'] = Chat::simpanFoto($_FILES['foto'], 0, 'admin');
            $id = Pengumuman::simpan($d, $id ?: null);
            Util::flash('ok', 'Draf pengumuman disimpan. Cek pratinjau lalu tekan Kirim / Jadwalkan.');
            Util::redirect(url('chat/pengumuman', ['id' => $id]));
        } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    }
    $p = $id ? Pengumuman::find($id) : null;
    $rows = Db::all('SELECT * FROM chat_pengumuman ORDER BY id DESC LIMIT 60');
    View::render('chat/pengumuman', ['p' => $p, 'rows' => $rows, 'trips' => Db::all('SELECT id, name FROM trips ORDER BY id DESC LIMIT 40'),
        'tiers' => Prioritas::tiers(), 'menunggu' => Persetujuan::menungguUntuk('pengumuman', array_column($rows, 'id')),
        'produk' => array_slice(ReadyStock::etalase('', 'terbaru'), 0, 200),
        'voucher' => Db::all("SELECT id, name FROM vouchers WHERE aktif = 1 AND (selesai IS NULL OR selesai >= ?) ORDER BY id DESC LIMIT 60", [Util::today()])], 'Pengumuman');
}

function act_chat_pengumuman_pratinjau(): void
{
    $segmen = (string)Util::get('segmen', 'semua');
    if (!isset(Pengumuman::SEGMEN[$segmen])) $segmen = 'semua';
    Util::json(['ok' => true] + Pengumuman::pratinjau($segmen, (int)Util::get('segmen_ref', 0), (string)Util::get('segmen_nilai', ''), (string)Util::get('penting', '0') === '1'));
}

/** Kirim / jadwalkan. Owner langsung; admin lain lewat Persetujuan (customer belum melihat apa pun sampai disetujui). */
function act_chat_pengumuman_kirim(): void
{
    if (!Util::isPost()) Util::redirect(url('chat/pengumuman'));
    $id = (int)Util::post('id', 0);
    try {
        $p = Pengumuman::find($id);
        if (!$p || $p['status'] !== 'draf') throw new RuntimeException('Pengumuman ini tidak bisa dikirim (bukan draf).');
        $kapan = trim((string)Util::post('kapan', ''));
        $pv = Pengumuman::pratinjau((string)$p['segmen'], (int)$p['segmen_ref'], (string)$p['segmen_nilai'], (bool)$p['penting']);
        Pengumuman::cekBatasHarian($p, $kapan !== '' && strtotime($kapan) ? date('Y-m-d', strtotime($kapan)) : Util::today());
        Persetujuan::minta('broadcast', [
            'judul' => 'Pengumuman: ' . ($p['judul'] !== '' ? $p['judul'] : mb_substr((string)$p['isi'], 0, 60)),
            'ringkasan' => (Pengumuman::SEGMEN[$p['segmen']] ?? $p['segmen']) . ' · ±' . $pv['penerima'] . ' customer · ' . ($kapan !== '' ? 'dijadwalkan ' . $kapan : 'kirim sekarang')
                . "\n\n" . mb_substr((string)$p['isi'], 0, 500),
            'ref_type' => 'pengumuman', 'ref_id' => $id, 'kembali' => url('chat/pengumuman', ['id' => $id]),
        ]);
        $h = Pengumuman::kirim($id, $kapan);
        Util::flash('ok', $h['terjadwal'] ? '🕒 Pengumuman dijadwalkan ' . e(Util::fmtDateTime($h['kirim_at'])) . '.'
            : '📢 Pengumuman terkirim ke ' . $h['penerima'] . ' customer. Muncul di chat saat mereka membuka website; notifikasi push dikirim bertahap.');
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('chat/pengumuman', ['id' => $id]));
}

function act_chat_pengumuman_tarik(): void
{
    if (!Util::isPost()) Util::redirect(url('chat/pengumuman'));
    try {
        if (!Auth::isOwner() && !Auth::can('chat_atur')) throw new RuntimeException('Butuh izin "Atur jam operasional chat" atau Owner.');
        Pengumuman::tarik((int)Util::post('id', 0)); Util::flash('ok', 'Pengumuman ditarik.');
    } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); }
    Util::redirect(url('chat/pengumuman'));
}

/** v30 #3: kelola aturan balasan otomatis (kata kunci → jawaban). */
function act_chat_bot(): void
{
    if (!Auth::can('chat_atur')) { http_response_code(403); View::render('errors/403', ['perm' => 'chat_atur'], 'Akses ditolak'); return; }
    $uji = null;
    if (Util::isPost()) {
        $aksi = (string)Util::post('aksi', 'simpan');
        try {
            if ($aksi === 'uji') {
                $teks = (string)Util::post('teks', '');
                $r = ChatBot::cocok($teks, ChatBot::aturan(true));
                $uji = ['teks' => $teks, 'aturan' => $r];
            } elseif ($aksi === 'hapus') {
                $r = Db::first('SELECT * FROM chat_bot WHERE id = ?', [(int)Util::post('id', 0)]);
                if ($r) { Db::delete('chat_bot', 'id = :id', ['id' => (int)$r['id']]); Audit::log('chat_bot_hapus', 'chat_bot', (int)$r['id'], $r, null); }
                Util::flash('ok', 'Aturan dihapus.'); Util::redirect(url('chat/bot'));
            } elseif ($aksi === 'saklar') {
                $id = (int)Util::post('id', 0); $on = (string)Util::post('aktif', '0') === '1';
                Db::update('chat_bot', ['aktif' => $on ? 1 : 0, 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
                Audit::log('chat_bot_saklar', 'chat_bot', $id, null, ['aktif' => $on]);
                if (Util::post('ajax') === '1') Util::json(['ok' => true, 'aktif' => $on]);
                Util::redirect(url('chat/bot'));
            } else {
                $id = (int)Util::post('id', 0);
                $row = ['judul' => mb_substr(trim((string)Util::post('judul', '')), 0, 100), 'kata' => mb_substr(trim((string)Util::post('kata', '')), 0, 2000),
                        'jenis' => isset(ChatBot::JENIS[(string)Util::post('jenis', 'teks')]) ? (string)Util::post('jenis', 'teks') : 'teks',
                        'jawaban' => mb_substr(trim(str_replace("\r\n", "\n", (string)Util::post('jawaban', ''))), 0, 2000),
                        'aktif' => Util::post('aktif') ? 1 : 0, 'sort' => (int)Util::post('sort', 100), 'updated_at' => Util::now()];
                if ($row['judul'] === '' || $row['kata'] === '') throw new InvalidArgumentException('Isi judul dan kata kunci.');
                if ($row['jenis'] === 'teks' && $row['jawaban'] === '') throw new InvalidArgumentException('Isi jawabannya.');
                if ($id) { $lama = Db::first('SELECT * FROM chat_bot WHERE id = ?', [$id]); Db::update('chat_bot', $row, 'id = :id', ['id' => $id]); Audit::log('chat_bot_ubah', 'chat_bot', $id, $lama, $row); }
                else { $id = Db::insert('chat_bot', $row + ['dipakai' => 0, 'created_at' => Util::now()]); Audit::log('chat_bot_tambah', 'chat_bot', $id, null, $row); }
                Util::flash('ok', 'Aturan "' . e($row['judul']) . '" disimpan.'); Util::redirect(url('chat/bot') . '#b' . $id);
            }
        } catch (Throwable $e) { Util::flash('error', e($e->getMessage())); if ($aksi !== 'uji') Util::redirect(url('chat/bot')); }
    }
    View::render('chat/bot', ['aturan' => ChatBot::aturan(true), 'uji' => $uji], 'Balasan otomatis');
}

/** Status online/offline cepat (tombol di halaman Chat) — bagi yang boleh mengatur. */
function act_chat_status(): void
{
    if (!Util::isPost()) Util::redirect(url('chat'));
    if (!Auth::can('chat_atur')) { Util::flash('error', 'Hanya admin dengan izin "Atur jam operasional chat" yang bisa mengubah status.'); Util::back(url('chat')); }
    $mode = (string)Util::post('mode', 'jadwal');
    if (!in_array($mode, ['jadwal', 'online', 'offline'], true)) $mode = 'jadwal';
    Settings::set('chat_mode', $mode);
    Audit::log('chat_status', 'settings', 'chat', null, ['mode' => $mode]);
    Chat::naikGlobal();
    Util::flash('ok', ['jadwal' => 'Status chat mengikuti jadwal.', 'online' => 'Status chat: Sedang online.', 'offline' => 'Status chat: Sedang offline.'][$mode]);
    Util::back(url('chat'));
}
