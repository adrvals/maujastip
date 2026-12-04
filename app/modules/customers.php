<?php
function act_customers_index(): void
{
    $q = trim((string)Util::get('q', ''));
    $page = max(1, (int)Util::get('page', 1));
    $per = 30;
    $w = ['(c.merged_into IS NULL OR c.merged_into = 0)']; $a = [];
    if ($q !== '') {
        $like = '%' . Util::likeEsc(mb_strtolower($q)) . '%';
        // Cari nomor WA hanya kalau yang diketik memang berisi angka. Dulu pencarian nama
        // ("budi") ikut mencocokkan wa LIKE '%%' sehingga SEMUA customer ber-WA ikut tampil.
        $angka = preg_replace('/\D/', '', $q);
        $kond = ["LOWER(c.invoice_name) LIKE ? ESCAPE '|'", "LOWER(c.real_name) LIKE ? ESCAPE '|'", "LOWER(c.code) LIKE ? ESCAPE '|'"];
        $a = [$like, $like, $like];
        if (Util::nameKey($q) !== '') { $kond[] = "c.name_norm LIKE ? ESCAPE '|'"; $a[] = '%' . Util::likeEsc(Util::nameKey($q)) . '%'; }
        if (strlen($angka) >= 3)      { $kond[] = 'c.wa LIKE ?';        $a[] = '%' . $angka . '%'; }
        $w[] = '(' . implode(' OR ', $kond) . ')';
    }
    if (Util::get('belum_wa')) $w[] = "(c.wa IS NULL OR c.wa = '')";
    if (Util::get('belum_pin')) $w[] = "(c.pin_hash IS NULL OR c.pin_hash = '') AND c.wa IS NOT NULL AND c.wa <> ''";
    // v29: customer yang daftar sendiri dari website / bertanda kemungkinan dobel (belum dicek admin)
    if (Util::get('daftar_web')) $w[] = 'c.daftar_at IS NOT NULL';
    if (Util::get('dobel')) $w[] = 'c.dobel_id > 0 AND c.dobel_cek_at IS NULL';
    $where = implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*) FROM customers c WHERE ' . $where, $a, 0);
    $page = min($page, max(1, (int)ceil($total / max(1, $per))));   // halaman di luar rentang → halaman terakhir
    $rows = Db::all('SELECT c.*,
        (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.deleted_at IS NULL) AS order_count,
        (SELECT COUNT(*) FROM invoices i WHERE i.customer_id = c.id AND i.status <> \'batal\' AND i.deleted_at IS NULL) AS invoice_count,
        (SELECT COALESCE(SUM(i.balance),0) FROM invoices i WHERE i.customer_id = c.id AND i.status <> \'batal\' AND i.deleted_at IS NULL AND i.balance > 0) AS sisa
        FROM customers c WHERE ' . $where . ' ORDER BY c.invoice_name ASC, c.id ASC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a);

    View::render('customers/index', [
        'rows' => $rows, 'q' => $q, 'page' => $page, 'per' => $per, 'total' => $total,
        'duplikatMirip' => cust_duplicate_suggestions(),
        'nDobel' => Daftar::jumlahDobel(),
        'nBaruWeb' => Daftar::jumlahBaruWeb(),
        'daftarBaruWeb' => Daftar::daftarBaruWeb(25),
        'nDaftarWeb' => (int)Db::val('SELECT COUNT(*) FROM customers WHERE daftar_at IS NOT NULL AND (merged_into IS NULL OR merged_into = 0)', [], 0),
        'pinStat' => [
            'total'   => (int)Db::val("SELECT COUNT(*) FROM customers WHERE (merged_into IS NULL OR merged_into = 0) AND wa IS NOT NULL AND wa <> ''", [], 0),
            'punya'   => (int)Db::val("SELECT COUNT(*) FROM customers WHERE (merged_into IS NULL OR merged_into = 0) AND pin_hash IS NOT NULL AND pin_hash <> ''", [], 0),
            'aktif30' => (int)Db::val("SELECT COUNT(*) FROM customers WHERE (merged_into IS NULL OR merged_into = 0) AND last_login_at >= ?", [date('Y-m-d H:i:s', time() - 30 * 86400)], 0),
        ],
    ], 'Customer');
}

/** Saran pasangan customer yang mirip (tidak pernah digabung otomatis). */
function cust_duplicate_suggestions(int $limit = 12): array
{
    $rows = Db::all('SELECT id, code, invoice_name, wa, name_norm FROM customers WHERE merged_into IS NULL OR merged_into = 0 ORDER BY invoice_name');

    // Membandingkan semua nama dengan semua nama itu O(n²): pada 3.000 customer
    // jumlah perbandingannya jutaan dan halaman jadi berat. Karena dua nama hanya
    // mungkin "mirip" bila awal atau akhirnya sama, cukup bandingkan yang sekelompok.
    $kelompok = [];
    foreach ($rows as $i => $r) {
        $kunci = (string)$r['name_norm'];
        if ($kunci === '') continue;
        $depan    = mb_substr($kunci, 0, 3);
        $belakang = mb_substr($kunci, -3);
        $kelompok['d' . $depan][] = $i;
        $kelompok['b' . $belakang][] = $i;
    }

    $out = []; $sudah = [];
    foreach ($kelompok as $anggota) {
        $n = count($anggota);
        if ($n < 2 || $n > 400) continue;          // kelompok terlalu besar = kunci terlalu umum
        for ($x = 0; $x < $n; $x++) {
            for ($y = $x + 1; $y < $n; $y++) {
                $i = $anggota[$x]; $j = $anggota[$y];
                $pasangan = $i . '-' . $j;
                if (isset($sudah[$pasangan])) continue;
                $sudah[$pasangan] = true;
                if ($rows[$i]['name_norm'] === $rows[$j]['name_norm']) continue;
                $pct = Util::similarPct($rows[$i]['invoice_name'], $rows[$j]['invoice_name']);
                if ($pct >= CustomerRepo::SIMILAR_THRESHOLD) {
                    $out[] = ['a' => $rows[$i], 'b' => $rows[$j], 'pct' => $pct];
                    if (count($out) >= $limit) return $out;
                }
            }
        }
    }
    return $out;
}


function act_customers_view(): void
{
    $id = (int)Util::get('id', 0);
    $c = CustomerRepo::find($id);
    if (!$c) { Util::flash('error', 'Customer tidak ditemukan.'); Util::redirect(url('customers')); }
    if (!empty($c['merged_into'])) {
        Util::flash('info', 'Customer ini sudah digabungkan. Anda dialihkan ke customer gabungannya.');
        Util::redirect(url('customers/view', ['id' => (int)$c['merged_into']]));
    }
    // v1.9.3: tiap trip = satu "buku". Halaman customer hanya menampilkan isi SATU trip (bawaan: buku yang sedang dibuka),
    // supaya barang/invoice/pembayaran trip lain tidak bercampur. Pilih trip lain lewat tab.
    $tripPilih = array_key_exists('trip', $_GET) ? (int)Util::get('trip', 0) : TripKerja::id();
    $tripIds = array_map('intval', array_column(Db::all('SELECT DISTINCT trip_id FROM invoices WHERE customer_id = ? AND deleted_at IS NULL
                                                         UNION SELECT DISTINCT trip_id FROM orders WHERE customer_id = ? AND deleted_at IS NULL', [$id, $id]), 'trip_id'));
    if (!in_array($tripPilih, $tripIds, true)) $tripIds[] = $tripPilih;
    rsort($tripIds);
    $tripTab = [];
    foreach ($tripIds as $tid) { $t = TripRepo::find($tid); $tripTab[] = ['id' => $tid, 'nama' => $t ? (string)$t['name'] : 'Tanpa trip', 'jalan' => $t ? TripRepo::berjalanKah($t) : false]; }
    View::render('customers/view', [
        'c' => $c,
        'stats' => CustomerRepo::stats($id, $tripPilih),
        'tripPilih' => $tripPilih, 'tripTab' => $tripTab, 'tripBaru' => TripRepo::bawaan(),
        'orders' => Db::all('SELECT o.*, i.number AS invoice_number FROM orders o LEFT JOIN invoices i ON i.id = o.invoice_id
                             WHERE o.customer_id = ? AND o.trip_id = ? AND o.deleted_at IS NULL ORDER BY o.id DESC LIMIT 100', [$id, $tripPilih]),
        'invoices' => Db::all('SELECT i.*, p.start_date, p.end_date FROM invoices i LEFT JOIN periods p ON p.id = i.period_id
                               WHERE i.customer_id = ? AND i.trip_id = ? AND i.deleted_at IS NULL ORDER BY i.id DESC', [$id, $tripPilih]),
        'payments' => Db::all('SELECT py.*, i.number FROM payments py LEFT JOIN invoices i ON i.id = py.invoice_id
                               WHERE py.customer_id = ? AND py.trip_id = ? ORDER BY py.id DESC LIMIT 50', [$id, $tripPilih]),
        'shipments' => Db::all('SELECT s.*, i.number FROM shipments s JOIN invoices i ON i.id = s.invoice_id
                                WHERE s.customer_id = ? AND i.trip_id = ? ORDER BY s.id DESC LIMIT 30', [$id, $tripPilih]),
        'aliases' => CustomerRepo::aliases($id),
        'mirip'   => CustomerRepo::similar($c['invoice_name'], $id, 6),
        'merged'  => Db::all('SELECT id, code, invoice_name FROM customers WHERE merged_into = ?', [$id]),
        'sources' => Db::all('SELECT * FROM sources WHERE active = 1 ORDER BY sort'),
        'audit'   => Audit::forEntity('customer', $id, 25),
        'credit'  => PaymentRepo::creditBalance($id),
    ], $c['invoice_name']);
}

function act_customers_create(): void
{
    if (Util::isPost()) {
        try {
            $nama = trim((string)Util::post('invoice_name', ''));
            $ada = CustomerRepo::byNorm($nama);
            if ($ada && !Util::post('force_new')) {
                Util::flash('warn', 'Customer dengan nama identik sudah ada: <a href="' . e(url('customers/view', ['id' => $ada['id']])) . '">' . e($ada['invoice_name']) . '</a>. Order baru akan otomatis masuk ke customer tersebut. Centang "Buat sebagai customer berbeda" bila memang orang lain.');
                Util::redirect(url('customers/create'));
            }
            if ($ada && Util::post('force_new')) {
                $n = 2; $unik = $nama;
                while (CustomerRepo::byNorm($unik)) { $unik = $nama . ' (' . $n . ')'; $n++; }
                $nama = $unik;
                Util::flash('info', 'Karena nama identik sudah dipakai, customer baru disimpan sebagai <b>' . e($nama) . '</b> agar tidak tertukar.');
            }
            $id = CustomerRepo::create([
                'invoice_name' => $nama,
                'real_name' => Util::post('real_name', ''), 'wa' => Util::post('wa', ''),
                'address' => Util::post('address', ''), 'province' => Util::post('province', ''),
                'city' => Util::post('city', ''), 'district' => Util::post('district', ''),
                'subdistrict' => Util::post('subdistrict', ''), 'postal' => Util::post('postal', ''),
                'notes' => Util::post('notes', ''), 'source' => Util::post('source', ''),
            ]);
            Util::flash('ok', 'Customer berhasil dibuat.');
            Util::redirect(url('customers/view', ['id' => $id]));
        } catch (Throwable $ex) {
            Util::flash('error', e($ex->getMessage()));
        }
    }
    View::render('customers/form', [
        'c' => null, 'sources' => Db::all('SELECT * FROM sources WHERE active = 1 ORDER BY sort'),
    ], 'Customer Baru');
}

function act_customers_edit(): void
{
    $id = (int)Util::get('id', 0);
    $c = CustomerRepo::find($id);
    if (!$c) { Util::flash('error', 'Customer tidak ditemukan.'); Util::redirect(url('customers')); }
    if (Util::isPost()) {
        try {
            // v30 #17: mengganti nomor WA utama yang sudah ada → perlu persetujuan (nomor WA = kunci masuk portal)
            if (trim((string)$c['wa']) !== '' && Util::normPhone((string)Util::post('wa', '')) !== Util::normPhone((string)$c['wa'])) {
                Gerbang::waAtauPin($c, 'Ganti nomor WA ' . Util::phonePretty($c['wa']) . ' → ' . Util::phonePretty(Util::normPhone((string)Util::post('wa', ''))), url('customers/view', ['id' => $id]));
            }
            CustomerRepo::update($id, [
                'invoice_name' => Util::post('invoice_name', ''), 'real_name' => Util::post('real_name', ''),
                'wa' => Util::post('wa', ''), 'recipient_wa' => Util::post('recipient_wa', ''), 'address' => Util::post('address', ''),
                'province' => Util::post('province', ''), 'city' => Util::post('city', ''),
                'district' => Util::post('district', ''), 'subdistrict' => Util::post('subdistrict', ''),
                'postal' => Util::post('postal', ''), 'notes' => Util::post('notes', ''),
                'source' => Util::post('source', ''), 'pin' => Util::post('pin', $c['pin']),
            ]);
            Util::flash('ok', 'Data customer diperbarui.');
            Util::redirect(url('customers/view', ['id' => $id]));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        $c = CustomerRepo::find($id);
    }
    View::render('customers/form', [
        'c' => $c, 'sources' => Db::all('SELECT * FROM sources WHERE active = 1 ORDER BY sort'),
    ], 'Ubah ' . $c['invoice_name']);
}

function act_customers_merge(): void
{
    $id = (int)Util::get('id', 0);
    $src = CustomerRepo::find($id);
    if (!$src) { Util::flash('error', 'Customer tidak ditemukan.'); Util::redirect(url('customers')); }

    if (Util::isPost()) {
        $targetId = (int)Util::post('target_id', 0);
        try {
            if (!$targetId) throw new InvalidArgumentException('Pilih customer tujuan penggabungan.');
            Gerbang::gabung($id, $targetId, url('customers/view', ['id' => $id]));   // v30 #17
            $primary = [];
            foreach (['invoice_name','real_name','wa','recipient_wa','address','province','city','district','subdistrict','postal','notes','source'] as $f) {
                $primary[$f] = Util::post('pri_' . $f, 'target');
            }
            $r = CustomerRepo::merge($id, $targetId, $primary, (string)Util::post('note', ''));
            Util::flash('ok', 'Customer digabungkan. ' . $r['order'] . ' order, ' . $r['invoice'] . ' invoice, dan ' . $r['pembayaran'] . ' pembayaran dipindahkan tanpa kehilangan data.');
            Util::redirect(url('customers/view', ['id' => $targetId]));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    }

    $q = trim((string)Util::get('q', ''));
    $kandidat = CustomerRepo::search($q, 100);
    $kandidat = array_values(array_filter($kandidat, fn($k) => (int)$k['id'] !== $id));
    foreach ($kandidat as &$k) $k['similarity'] = Util::similarPct($k['invoice_name'], $src['invoice_name']);
    unset($k);
    usort($kandidat, fn($a, $b) => $b['similarity'] <=> $a['similarity']);

    $target = (int)Util::get('target', 0) ? CustomerRepo::find((int)Util::get('target', 0)) : null;
    View::render('customers/merge', [
        'src' => $src, 'kandidat' => $kandidat, 'q' => $q, 'target' => $target,
        'srcStats' => CustomerRepo::stats($id),
        'targetStats' => $target ? CustomerRepo::stats((int)$target['id']) : null,
    ], 'Satukan Customer: ' . $src['invoice_name']);
}

function act_customers_alias(): void
{
    $id = (int)Util::post('customer_id', 0);
    if (Util::isPost() && $id) {
        if (Util::post('hapus_alias')) {
            $aid = (int)Util::post('hapus_alias');
            Db::delete('customer_aliases', 'id = :id AND customer_id = :c', ['id' => $aid, 'c' => $id]);
            Audit::log('alias_dihapus', 'customer', $id, ['alias_id' => $aid], null);
            Util::flash('ok', 'Alias dihapus.');
        } else {
            CustomerRepo::addAlias($id, (string)Util::post('alias', ''), (string)Util::post('kind', 'bank'));
            Util::flash('ok', 'Alias ditambahkan. Nama ini akan dikenali otomatis saat pencocokan mutasi.');
        }
    }
    Util::redirect(url('customers/view', ['id' => $id]));
}

/** Pencarian customer untuk dropdown (dipakai pencocokan mutasi) - selalu dari database nyata. */
function act_customers_search(): void
{
    $q = (string)Util::get('q', '');
    $onlyOrders = (bool)Util::get('with_orders', 0);
    $rows = CustomerRepo::search($q, 20, $onlyOrders);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => (int)$r['id'], 'kode' => $r['code'], 'nama' => $r['invoice_name'],
            'nama_asli' => $r['real_name'], 'wa' => Util::phonePretty($r['wa']),
            'order' => (int)$r['order_count'],
        ];
    }
    Util::json(['data' => $out]);
}


/** Customer lupa PIN: kembalikan ke kode bawaan, lalu customer membuat PIN baru sendiri. */
function act_customers_pin_reset(): void
{
    if (!Util::isPost()) Util::redirect(url('customers'));
    $id = (int)Util::post('id', 0);
    $c = CustomerRepo::find($id);
    if (!$c) { Util::flash('error', 'Customer tidak ditemukan.'); Util::redirect(url('customers')); }
    Gerbang::waAtauPin($c, 'Reset PIN portal', url('customers/view', ['id' => $id]));   // v30 #17
    Db::update('customers', ['pin_hash' => null, 'pin_set_at' => null, 'portal_fail' => 0, 'portal_lock_until' => null,
        'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
    Audit::log('portal_pin_direset', 'customer', $id, null, null, 'PIN portal direset admin ke kode bawaan');
    $vm = Settings::get('portal_verify_mode', 'wa4');
    $kode = $vm === 'pin' ? 'PIN admin ' . $c['pin'] : ($vm === 'both' ? '4 digit terakhir WA atau PIN admin ' . $c['pin'] : '4 digit terakhir nomor WhatsApp-nya');
    Util::flash('ok', 'PIN direset. Customer sekarang masuk dengan <b>' . e($kode) . '</b>, lalu bisa membuat PIN baru lewat menu "Ganti PIN" di portal.');
    Util::redirect(url('customers/view', ['id' => $id]));
}

/**
 * v1.9.2: simpan nomor WhatsApp cepat dari daftar Invoice / Customer — HANYA untuk customer yang belum punya nomor.
 * Nomor diubah ke format 62…, ditolak bila tidak valid, dan bila sudah dipakai customer lain minta konfirmasi dulu
 * (bisa jadi customer yang sama dengan nama berbeda → pertimbangkan Satukan Customer).
 */
function act_customers_wa_cepat(): void
{
    $ajax = Util::post('ajax') === '1';
    $balas = function (array $d) use ($ajax): void {
        if ($ajax) Util::json($d);
        if (!empty($d['ok'])) Util::flash('ok', e((string)($d['pesan'] ?? 'Nomor WhatsApp disimpan.')));
        else Util::flash('error', e((string)($d['pesan'] ?? 'Nomor WhatsApp tidak bisa disimpan.')));
        Util::back(url('invoices'));
    };
    if (!Util::isPost()) Util::redirect(url('invoices'));
    $cid = (int)Util::post('customer_id', 0);
    $c = $cid ? CustomerRepo::find($cid) : null;
    if (!$c || (int)($c['merged_into'] ?? 0) > 0) $balas(['ok' => false, 'pesan' => 'Customer tidak ditemukan.']);
    if (trim((string)$c['wa']) !== '') $balas(['ok' => false, 'pesan' => $c['invoice_name'] . ' sudah punya nomor WhatsApp. Untuk mengubahnya, buka profil customer.']);
    $wa = Util::normPhone((string)Util::post('wa', ''));
    if (!Util::phoneValid($wa)) $balas(['ok' => false, 'pesan' => 'Nomor tidak valid. Tulis seperti 0812xxxxxxxx atau 62812xxxxxxxx.']);
    $dobel = Db::first('SELECT id, invoice_name FROM customers WHERE wa = ? AND id <> ? AND (merged_into IS NULL OR merged_into = 0) ORDER BY id LIMIT 1', [$wa, $cid]);
    if ($dobel && (string)Util::post('konfirmasi', '') !== '1') {
        $balas(['ok' => false, 'perlu_konfirmasi' => true, 'dobel' => $dobel['invoice_name'],
                'pesan' => 'Nomor ini sudah dipakai customer "' . $dobel['invoice_name'] . '". Mungkin orang yang sama? Tetap simpan untuk ' . $c['invoice_name'] . '?']);
    }
    CustomerRepo::update($cid, ['wa' => $wa]);
    Audit::log('customer_wa_cepat', 'customer', $cid, null, ['wa' => $wa], 'Nomor WhatsApp diisi cepat dari daftar' . ($dobel ? ' (dikonfirmasi: nomor sama dengan ' . $dobel['invoice_name'] . ')' : ''));
    // Customer yang belum membuat PIN masuk portal dengan 4 digit terakhir WhatsApp — beri tahu supaya admin bisa menyampaikannya
    $kode = (empty($c['pin_hash']) && in_array(Settings::get('portal_verify_mode', 'wa4'), ['wa4', 'both'], true)) ? substr($wa, -4) : '';
    $balas(['ok' => true, 'wa' => $wa, 'pretty' => Util::phonePretty($wa), 'link' => Util::waLink($wa), 'kode' => $kode,
            'pesan' => 'Nomor WhatsApp ' . $c['invoice_name'] . ' disimpan.' . ($kode !== '' ? ' Kode masuk portalnya: ' . $kode . ' (4 digit terakhir nomor).' : '')]);
}


/** v29: admin memastikan customer daftar-web BUKAN dobel (hadiah referral yang tertahan bisa cair). */
function act_customers_bukan_dobel(): void
{
    if (!Util::isPost()) Util::redirect(url('customers'));
    $id = (int)Util::post('id', 0);
    Daftar::bukanDobel($id);
    Util::flash('ok', 'Ditandai <b>bukan dobel</b>. Tanda peringatan hilang dan hadiah referral (bila ada) tidak lagi ditahan.');
    Util::redirect(url('customers/view', ['id' => $id]));
}

function act_customers_cek_web(): void
{
    if (!Util::isPost()) Util::redirect(url('customers'));
    $cid = (int)Util::post('id', 0);
    Daftar::tandaiSudahCek($cid);
    unset($_SESSION['_nav_badge_v40']);
    Util::flash('ok', $cid > 0 ? 'Pendaftar organik ditandai sudah dicek ✓' : 'Semua pendaftar organik baru ditandai sudah dicek ✓');
    Util::back(url('customers'));
}
