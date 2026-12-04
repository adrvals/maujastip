<?php
function act_settings_index(): void
{
    $tab = (string)Util::get('tab', 'umum');
    if (Util::isPost()) {
        $tab = (string)Util::post('tab', 'umum');
        if ($tab === 'trip' && (string)Util::post('aksi', '') !== '') {
            settings_trip_aksi();
            Util::redirect(url('settings', ['tab' => 'trip']));
        }
        if ($tab === 'perawatan') {
            $hasil = Perawatan::bersihkan(array_map('strval', (array)($_POST['bagian'] ?? [])));
            Util::flash('ok', 'Pembersihan selesai — ' . implode(', ', $hasil['pesan']) .
                ($hasil['bytes'] ? '. Ruang disk yang dibebaskan: ' . Perawatan::ukuran((int)$hasil['bytes']) . '.' : '.'));
            Util::redirect(url('settings', ['tab' => 'perawatan']));
        }
        try {
            if ($tab === 'bayar') Persetujuan::hanyaOwner('Rekening, QRIS & ketentuan pembayaran');
            settings_save($tab);
            Util::flash('ok', 'Pengaturan disimpan.');
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        Util::redirect(url('settings', ['tab' => $tab]));
    }
    View::render('settings/index', [
        'tab' => $tab,
        'rawat' => $tab === 'perawatan' ? Perawatan::ringkas() : [],
        's' => Settings::all() + Settings::defaults(),
        'kategori' => ExpenseRepo::categories(false),
        'currencies' => Fx::currencies(false),
        'sources' => Db::all('SELECT * FROM sources ORDER BY sort, name'),
        'trips' => $tab === 'trip' ? TripRepo::semua() : [],
        'tripRingkas' => $tab === 'trip' ? TripRepo::ringkasan() : [],
        'tanpaBatch' => $tab === 'trip' ? TripRepo::tanpaBatch() : [],
        'periods' => Periods::listRecent(8),
        'backups' => Backup::listFiles(),
        'em' => $tab === 'email' ? settings_email_ringkas() : [],
    ], 'Pengaturan');
}

function settings_save(string $tab): void
{
    $before = Settings::all();
    $textFields = [
        'umum' => ['business_name','business_legal_name','business_tagline','business_address','business_email','domain',
                   'wa_admin','link_tiktok','link_instagram','link_group','link_community',
                   'seo_title','seo_description','seo_keywords','seo_google_verify'],
        'invoice' => ['invoice_cycle_days','invoice_anchor_date','invoice_cutoff_time','invoice_number_format',
                      'invoice_prefix','invoice_notes','invoice_show_photo'],
        'bayar' => ['bank_name','bank_account','bank_holder','payment_methods','shopee_ekspedisi','payment_terms','shipping_terms','refund_policy'],
        'wa' => ['wa_mode','wa_api_phone_id','wa_api_token','wa_api_template','wa_message_template'],
        'portal' => ['portal_verify_mode','portal_pin_wajib','portal_pilih_kurir','portal_kurir_aktif','statistik_aktif','daftar_aktif','portal_pin_wa_template','portal_badge','portal_headline','portal_live_judul','portal_live_teks',
                     'portal_cta_wa','portal_cari_judul','portal_cari_placeholder','portal_cari_tombol',
                     'portal_cari_catatan','portal_hasil_judul','portal_dp_badge','portal_dp_judul','portal_dp_teks',
                     'portal_dp_tombol_qris','portal_dp_tombol_bukti','portal_rek_label',
                     'portal_cara_judul','portal_cara_ket','portal_cara1_judul','portal_cara1_teks',
                     'portal_cara2_judul','portal_cara2_teks','portal_cara3_judul','portal_cara3_teks',
                     'portal_kanal_judul','portal_kanal_ket','portal_wa_label','portal_wa_ket',
                     'portal_grup_label','portal_grup_ket','portal_community_label','portal_community_ket',
                     'portal_ig_label','portal_ig_ket','portal_tiktok_label','portal_tiktok_ket',
                     'portal_faq_judul','portal_faq_ket','portal_faq1_t','portal_faq1_j','portal_faq2_t','portal_faq2_j',
                     'portal_faq3_t','portal_faq3_j','portal_faq4_t','portal_faq4_j',
                     'portal_minta_badge','portal_minta_judul','portal_minta_teks','portal_minta_tombol',
                     'portal_minta_modal_ket','portal_minta_placeholder','portal_minta_catatan',
                     'portal_footer_ket','portal_aman',
                     'portal_berdiri','portal_kami_judul','portal_kami_cerita','portal_jejak','portal_rating',
                     'portal_angka_paket','portal_angka_customer','portal_toko','portal_testimoni','portal_hero_judul2','portal_hero_sub'],
        'kirim' => ['shipper_name','shipper_phone','shipper_province','shipper_city','shipper_district','shipper_address',
                    'jnt_default_service','jnt_default_category','jnt_payment_method','jnt_default_weight'],
        'lain' => ['fx_warn_pct'],
    ];
    if ($tab === 'portal') {
        $_POST['portal_pin_wajib'] = empty($_POST['portal_pin_wajib']) ? '0' : '1';
        $_POST['portal_pilih_kurir'] = empty($_POST['portal_pilih_kurir']) ? '0' : '1';
        $_POST['statistik_aktif'] = empty($_POST['statistik_aktif']) ? '0' : '1';
        $_POST['daftar_aktif'] = empty($_POST['daftar_aktif']) ? '0' : '1';
        $_POST['portal_kurir_aktif'] = implode(',', array_values(array_intersect(PilihKirim::TAMPIL, array_map('strval', (array)($_POST['portal_kurir_aktif'] ?? [])))));
    }
    if ($tab === 'invoice') $_POST['invoice_show_photo'] = empty($_POST['invoice_show_photo']) ? '0' : '1';
    if (isset($textFields[$tab])) {
        $pairs = [];
        foreach ($textFields[$tab] as $f) if (array_key_exists($f, $_POST)) $pairs[$f] = trim((string)$_POST[$f]);
        if (isset($pairs['wa_admin'])) $pairs['wa_admin'] = Util::normPhone($pairs['wa_admin']);
        if (isset($pairs['invoice_cycle_days'])) $pairs['invoice_cycle_days'] = (string)max(1, min(31, (int)$pairs['invoice_cycle_days']));
        if (isset($pairs['seo_google_verify']) && preg_match('/content=["\']([^"\']+)["\']/i', $pairs['seo_google_verify'], $mGv)) {
            $pairs['seo_google_verify'] = trim($mGv[1]);
        }
        Settings::setMany($pairs);
        Audit::log('pengaturan_diubah', 'settings', $tab, array_intersect_key($before, $pairs), $pairs);
    }

    if ($tab === 'wa') {
        $jml = WaTpl::simpan($_POST);
        if ($jml > 0) Audit::log('templat_wa_diubah', 'settings', 'wa', null, ['jumlah' => $jml]);
    }

    if ($tab === 'umum') {
        foreach ([['logo', 'logo_path'], ['favicon', 'favicon_path']] as [$field, $key]) {
            if (!empty($_FILES[$field]['name'])) Settings::set($key, Uploader::image($field, 'logo', 600));
        }
    }
    if ($tab === 'bayar') {
        if (!empty($_FILES['qris']['name'])) Settings::set('qris_path', Uploader::image('qris', 'logo', 900));
        if (!empty($_FILES['icon_bank']['name'])) Settings::set('icon_bank', Uploader::image('icon_bank', 'logo', 300));
        if (!empty($_POST['hapus_qris'])) Settings::set('qris_path', '');
        if (!empty($_POST['hapus_icon_bank'])) Settings::set('icon_bank', '');
    }

    if ($tab === 'portal') {
        foreach (['icon_wa', 'icon_grup', 'icon_community', 'icon_ig', 'icon_tiktok'] as $k) {
            if (!empty($_FILES[$k]['name'])) Settings::set($k, Uploader::image($k, 'logo', 300));
            if (!empty($_POST['hapus_' . $k])) Settings::set($k, '');
        }
    }

    if ($tab === 'kategori') {
        if (($n = trim((string)Util::post('kategori_baru', ''))) !== '') {
            if (!Db::val('SELECT COUNT(*) FROM expense_categories WHERE name = ?', [$n], 0)) {
                $g = (string)Util::post('kategori_baru_grup', 'operasional');
                Db::insert('expense_categories', ['name' => $n, 'grup' => isset(ExpenseRepo::GRUP[$g]) ? $g : 'operasional', 'active' => 1, 'sort' => 99, 'created_at' => Util::now()]);
            }
        }
        $aktif = (array)($_POST['kat_aktif'] ?? []);
        $grup = (array)($_POST['kat_grup'] ?? []);
        foreach ((array)($_POST['kat_nama'] ?? []) as $id => $v) {
            $row = ['active' => !empty($aktif[$id]) ? 1 : 0];
            if (trim((string)$v) !== '') $row['name'] = trim((string)$v);
            if (isset($grup[$id]) && isset(ExpenseRepo::GRUP[$grup[$id]])) $row['grup'] = $grup[$id];
            Db::update('expense_categories', $row, 'id = :id', ['id' => (int)$id]);
        }
        Audit::log('kategori_pengeluaran_diubah', 'settings', 'kategori');
    }

    if ($tab === 'mata_uang') {
        if (($code = strtoupper(trim((string)Util::post('cur_baru', '')))) !== '') {
            if (!Fx::currency($code)) {
                Db::insert('currencies', ['code' => $code, 'name' => (string)Util::post('cur_nama', $code),
                    'symbol' => (string)Util::post('cur_simbol', ''), 'default_base' => (int)Util::post('cur_base', 1),
                    'active' => 1, 'sort' => 99]);
            }
        }
        foreach ((array)($_POST['cur_base'] ?? []) as $id => $v) {
            Db::update('currencies', ['default_base' => max(1, (int)$v)], 'id = :id', ['id' => (int)$id]);
        }
        $aktif = (array)($_POST['cur_aktif'] ?? []);
        foreach (Fx::currencies(false) as $c) {
            Db::update('currencies', ['active' => isset($aktif[$c['id']]) ? 1 : 0], 'id = :id', ['id' => (int)$c['id']]);
        }
        Audit::log('mata_uang_diubah', 'settings', 'mata_uang');
    }

    if ($tab === 'sumber') {
        if (($n = trim((string)Util::post('sumber_baru', ''))) !== '') {
            if (!Db::val('SELECT COUNT(*) FROM sources WHERE name = ?', [$n], 0)) {
                Db::insert('sources', ['name' => $n, 'active' => 1, 'sort' => 99, 'created_at' => Util::now()]);
            }
        }
        $aktif = (array)($_POST['src_aktif'] ?? []);
        foreach (Db::all('SELECT id FROM sources') as $s) {
            Db::update('sources', ['active' => isset($aktif[$s['id']]) ? 1 : 0], 'id = :id', ['id' => (int)$s['id']]);
        }
    }

    if ($tab === 'trip') {
        if (($n = trim((string)Util::post('trip_nama', ''))) !== '') {
            Db::insert('trips', ['name' => $n, 'code' => (string)Util::post('trip_kode', ''),
                'country' => (string)Util::post('trip_negara', ''), 'currency' => strtoupper((string)Util::post('trip_currency', '')),
                'start_date' => (string)Util::post('trip_mulai', '') ?: null, 'end_date' => (string)Util::post('trip_selesai', '') ?: null,
                'active' => 1, 'pub_status' => 'BUKA', 'pub_show' => 1, 'sort' => 0, 'created_at' => Util::now()]);
            Audit::log('trip_dibuat', 'trip', 0, null, ['nama' => $n]);
        }
    }
}

function settings_trip_aksi(): void
{
    $aksi = (string)Util::post('aksi', '');
    $id = (int)Util::post('trip_id', 0);
    try {
        if ($aksi === 'tutup') {
            $st = TripRepo::tutup($id, (string)Util::post('catatan', ''));
            TripKerja::lupakan();
            $t = TripRepo::find($id);
            $sisa = [];
            if ($st['belum_lunas']) $sisa[] = $st['belum_lunas'] . ' invoice belum lunas (' . Util::rp($st['sisa']) . ')';
            if ($st['belum_cek']) $sisa[] = $st['belum_cek'] . ' barang belum dicek';
            Util::flash('ok', 'Batch ' . e($t['name'] ?? '') . ' sudah ditutup. Semua data tetap tersimpan, dan halaman kerja (order, belanja, packing, pengiriman, pembayaran, dst.) sekarang kosong untuk trip berikutnya. Buku trip ini masih bisa dibuka lewat bilah “Buku trip”.' .
                ($sisa ? ' Yang masih perlu ditindaklanjuti: ' . e(implode(', ', $sisa)) . '.' : ' Semua invoice di batch ini sudah beres.'));
        } elseif ($aksi === 'buka') {
            TripRepo::bukaLagi($id);
            TripKerja::lupakan();
            Util::flash('ok', 'Batch dibuka kembali dan bisa menerima order lagi.');
        } elseif ($aksi === 'tetapkan') {
            $r = TripRepo::tetapkan((int)Util::post('period_id', 0), (int)Util::post('tujuan', 0));
            Util::flash($r['lewat'] ? 'warn' : 'ok', $r['pindah'] . ' invoice dipindahkan ke batch.' .
                ($r['lewat'] ? ' ' . $r['lewat'] . ' dilewati karena customer itu sudah punya invoice di batch tujuan pada periode yang sama: ' . e(implode(', ', array_slice($r['bentrok'], 0, 8))) . '.' : ''));
        }
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
}

function act_settings_backup_otomatis(): void
{
    if (!Util::isPost()) Util::redirect(url('settings', ['tab' => 'backup']));
    Persetujuan::hanyaOwner('Backup otomatis');
    $on = Util::post('aktif', '') === '1';
    Settings::set('backup_otomatis', $on ? '1' : '0');
    Audit::log('backup_otomatis', 'settings', 'backup_otomatis', null, ['aktif' => $on]);
    Util::flash('ok', $on ? 'Backup harian otomatis dinyalakan.' : 'Backup harian otomatis dimatikan.');
    Util::redirect(url('settings', ['tab' => 'backup']));
}

function act_settings_backup(): void
{
    if (!Util::isPost()) Util::redirect(url('settings', ['tab' => 'backup']));
    Persetujuan::hanyaOwner('Backup database');
    try {
        $f = Backup::create((string)Util::post('note', ''));
        Util::flash('ok', 'Backup dibuat: <a href="' . e(url('file/backup', ['f' => basename($f)])) . '">' . e(basename($f)) . '</a>');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('settings', ['tab' => 'backup']));
}

function act_audit_index(): void
{
    $f = ['q' => trim((string)Util::get('q', '')), 'entity' => (string)Util::get('entity', ''),
          'action' => (string)Util::get('action', '')];
    $page = max(1, (int)Util::get('page', 1)); $per = 60;
    $w = ['1=1']; $a = [];
    if ($f['q'] !== '') { $w[] = '(LOWER(note) LIKE ? OR LOWER(username) LIKE ? OR entity_id LIKE ?)';
        $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . mb_strtolower($f['q']) . '%'; $a[] = '%' . $f['q'] . '%'; }
    if ($f['entity'] !== '') { $w[] = 'entity = ?'; $a[] = $f['entity']; }
    if ($f['action'] !== '') { $w[] = 'action = ?'; $a[] = $f['action']; }
    $where = implode(' AND ', $w);
    $total = (int)Db::val('SELECT COUNT(*) FROM audit_log WHERE ' . $where, $a, 0);
    $page = min($page, max(1, (int)ceil($total / max(1, $per))));
    View::render('settings/audit', [
        'rows' => Db::all('SELECT * FROM audit_log WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $a),
        'f' => $f, 'page' => $page, 'per' => $per, 'total' => $total,
        'entities' => Db::all('SELECT DISTINCT entity FROM audit_log ORDER BY entity'),
        'actions' => Db::all('SELECT DISTINCT action FROM audit_log ORDER BY action'),
    ], 'Audit Log');
}

function act_settings_email(): void
{
    if (!Util::isPost()) Util::redirect(url('settings', ['tab' => 'email']));
    Persetujuan::hanyaOwner('Pengaturan email & kode login (OTP)');
    $aksi = (string)Util::post('aksi', 'simpan');
    try {
        if ($aksi === 'simpan') {
            $before = Settings::all();
            $mode = (string)Util::post('email_mode', 'mati');
            if (!isset(Mailer::MODE[$mode])) $mode = 'mati';
            $dari = strtolower(trim((string)Util::post('email_dari', '')));
            if ($dari !== '' && !Mailer::alamatValid($dari)) throw new InvalidArgumentException('Alamat email pengirim tidak valid.');
            if ($mode !== 'mati' && $dari === '') throw new InvalidArgumentException('Isi alamat email pengirim (mis. notif@' . (parse_url(Util::situsAsal(), PHP_URL_HOST) ?: 'domainmu.com') . ').');
            if ($mode === 'mati' && LoginOtp::aktif()) throw new InvalidArgumentException('Verifikasi kode email login sedang AKTIF. Matikan dulu di tab Backup & Keamanan sebelum mematikan email — kalau tidak, admin tidak bisa login dari perangkat baru.');
            $port = (int)Util::post('smtp_port', 465);
            $enk = (string)Util::post('smtp_enkripsi', 'ssl');
            $pairs = [
                'email_mode' => $mode, 'email_dari' => $dari,
                'email_dari_nama' => mb_substr(trim((string)Util::post('email_dari_nama', '')), 0, 80),
                'smtp_host' => preg_replace('/[^A-Za-z0-9.-]/', '', trim((string)Util::post('smtp_host', ''))),
                'smtp_port' => (string)($port > 0 && $port < 65536 ? $port : 465),
                'smtp_enkripsi' => in_array($enk, ['ssl', 'tls', 'none'], true) ? $enk : 'ssl',
                'smtp_user' => trim((string)Util::post('smtp_user', '')),
                'notif_pagi_jam' => (string)max(0, min(23, (int)Util::post('notif_pagi_jam', 8))),
                'notif_umur_hari' => (string)max(1, min(90, (int)Util::post('notif_umur_hari', 14))),
            ];
            $pass = (string)Util::post('smtp_pass', '');
            if ($pass !== '') $pairs['smtp_pass'] = $pass;
            if (Util::post('hapus_smtp_pass')) $pairs['smtp_pass'] = '';
            Settings::setMany($pairs);
            $log = $pairs; if (isset($log['smtp_pass'])) $log['smtp_pass'] = $log['smtp_pass'] === '' ? '(dihapus)' : '(diubah)';
            $lama = array_intersect_key($before, $pairs); if (isset($lama['smtp_pass'])) $lama['smtp_pass'] = '•••';
            Audit::log('pengaturan_diubah', 'settings', 'email', $lama, $log);
            Util::flash('ok', 'Pengaturan email disimpan.' . ($mode !== 'mati' ? ' Tekan <b>Kirim email uji</b> untuk memastikan email benar-benar sampai.' : ''));
        } elseif ($aksi === 'uji') {
            $ke = strtolower(trim((string)Util::post('uji_ke', '')));
            if (!Mailer::alamatValid($ke)) throw new InvalidArgumentException('Isi alamat email tujuan uji coba.');
            Mailer::kirim($ke, '✅ Email uji ' . Settings::get('business_name'), Mailer::bungkus('Email sistem sudah bekerja',
                '<p>Kalau email ini sampai, pengiriman email notifikasi sudah siap dipakai. 🎉</p><p>Kalau masuk ke folder <b>Spam</b>, tandai sebagai <b>Bukan spam</b> dan cek <b>Email Deliverability</b> di cPanel (SPF &amp; DKIM harus hijau).</p>'));
            Audit::log('email_uji', 'settings', 'email', null, ['ke' => $ke]);
            Util::flash('ok', 'Email uji terkirim ke <b>' . e($ke) . '</b>. Cek kotak masuk (dan folder Spam).');
        } elseif ($aksi === 'proses') {
            $n = Mailer::prosesAntrean(30);
            Util::flash('ok', $n . ' email antrean terkirim.');
        } elseif ($aksi === 'ulang') {
            $n = Db::run('UPDATE email_antrean SET gagal = 0, error = NULL, kirim_setelah = ? WHERE terkirim_at IS NULL AND gagal >= 1 AND created_at > ?',
                         [Util::now(), date('Y-m-d H:i:s', time() - 7 * 86400)])->rowCount();
            $terkirim = Mailer::prosesAntrean(20);
            Util::flash('ok', $n . ' email direset dan ' . $terkirim . ' langsung berhasil dikirim.');
        } elseif ($aksi === 'diagnosa') {
            $hasil = Mailer::diagnosa();
            $_SESSION['_hasil_diagnosa_smtp'] = $hasil;
            $adaOk = array_filter($hasil, fn($x) => !empty($x['ok']) && str_contains($x['status'], '235'));
            if ($adaOk) {
                $pertama = reset($adaOk);
                Util::flash('ok', '✓ Ditemukan jalur SMTP yang aktif & berhasil login: <b>' . e($pertama['jalur']) . '</b>. Pengaturan sudah otomatis disesuaikan! Silakan klik <b>Kirim email uji</b>.');
            } else {
                Util::flash('warn', 'Hasil diagnosa jalur SMTP ditampilkan di bawah. Periksa baris yang bertanda Login Ditolak (535) bila password belum cocok.');
            }
        }
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('settings', ['tab' => 'email']));
}

function settings_email_ringkas(): array
{
    try {
        return [
            'antre' => (int)Db::val('SELECT COUNT(*) FROM email_antrean WHERE terkirim_at IS NULL AND gagal < 5', [], 0),
            'gagal' => (int)Db::val('SELECT COUNT(*) FROM email_antrean WHERE terkirim_at IS NULL AND gagal >= 5', [], 0),
            'kirim24' => (int)Db::val('SELECT COUNT(*) FROM email_antrean WHERE terkirim_at >= ?', [date('Y-m-d H:i:s', time() - 86400)], 0),
            'akhir' => Db::all('SELECT id, jenis, kepada, subjek, terkirim_at, gagal, error, created_at FROM email_antrean ORDER BY id DESC LIMIT 12'),
            'tanpaEmail' => Db::all("SELECT id, username, name FROM users WHERE active = 1 AND (email IS NULL OR email = '') ORDER BY id"),
        ];
    } catch (Throwable $e) { return ['antre' => 0, 'gagal' => 0, 'kirim24' => 0, 'akhir' => [], 'tanpaEmail' => []]; }
}

function act_settings_keamanan(): void
{
    if (!Util::isPost()) Util::redirect(url('settings', ['tab' => 'backup']));
    if (!Auth::isOwner()) { Util::flash('error', 'Pengaturan keamanan hanya bisa diubah Owner.'); Util::redirect(url('settings', ['tab' => 'backup'])); }
    $aksi = (string)Util::post('aksi', '');
    try {
        if ($aksi === 'https') {
            $on = Util::post('nyala', '') === '1';
            if ($on && !Util::isHttps()) throw new RuntimeException('Buka panel admin lewat <b>https://</b> dulu (pastikan ikon gembok muncul) sebelum menyalakan Paksa HTTPS. Kalau https belum bisa dibuka, aktifkan SSL di cPanel › SSL/TLS Status → Run AutoSSL.');
            Settings::set('paksa_https', $on ? '1' : '0');
            Audit::log('keamanan_https', 'settings', 'paksa_https', null, ['aktif' => $on]);
            Util::flash('ok', $on ? 'Paksa HTTPS dinyalakan — semua kunjungan http:// otomatis dialihkan ke https://.' : 'Paksa HTTPS dimatikan.');
        } elseif ($aksi === 'otp') {
            $on = Util::post('nyala', '') === '1';
            if ($on) {
                if (!Mailer::aktif()) throw new RuntimeException('Nyalakan & uji pengiriman email dulu di tab <b>Email &amp; Notifikasi</b>.');
                $me = Auth::user();
                if (!Mailer::alamatValid((string)($me['email'] ?? ''))) throw new RuntimeException('Isi email akunmu sendiri dulu di <a href="' . e(url('auth/profil')) . '">Profil saya</a>.');
                if (LoginOtp::sisaCadangan((int)$me['id']) === 0) throw new RuntimeException('Buat & simpan <b>kode cadangan</b> dulu (tombol di bawah) — untuk berjaga-jaga kalau email sedang bermasalah.');
            }
            Settings::set('login_otp', $on ? '1' : '0');
            Audit::log('keamanan_otp', 'settings', 'login_otp', null, ['aktif' => $on]);
            $tanpa = Db::all("SELECT username FROM users WHERE active = 1 AND (email IS NULL OR email = '')");
            Util::flash($on && $tanpa ? 'warn' : 'ok', $on ? 'Verifikasi kode email saat login dari perangkat baru sudah AKTIF.'
                . ($tanpa ? ' Admin berikut belum punya email dan tidak bisa login sampai emailnya diisi di Akun Admin: <b>' . e(implode(', ', array_column($tanpa, 'username'))) . '</b>.' : '')
                : 'Verifikasi kode email dimatikan.');
        } elseif ($aksi === 'cadangan') {
            $kode = LoginOtp::buatCadangan((int)Auth::id());
            $_SESSION['kode_cadangan_baru'] = $kode;
            Util::flash('ok', '10 kode cadangan baru dibuat. Simpan sekarang — kode lama sudah tidak berlaku.');
        }
    } catch (Throwable $ex) { Util::flash('error', $ex->getMessage()); }
    Util::redirect(url('settings', ['tab' => 'backup']) . '#keamanan');
}

function act_settings_backup_email(): void
{
    if (!Util::isPost()) Util::redirect(url('settings', ['tab' => 'backup']));
    if (!Auth::isOwner()) { Util::flash('error', 'Backup ke email hanya bisa diatur Owner.'); Util::redirect(url('settings', ['tab' => 'backup'])); }
    try {
        $ke = strtolower(trim((string)Util::post('backup_email_ke', '')));
        if ($ke !== '' && !Mailer::alamatValid($ke)) throw new InvalidArgumentException('Alamat email tujuan backup tidak valid.');
        $on = Util::post('backup_email_aktif', '') === '1';
        Settings::setMany(['backup_email_aktif' => $on ? '1' : '0', 'backup_email_ke' => $ke]);
        Audit::log('backup_email', 'settings', 'backup_email', null, ['aktif' => $on, 'ke' => $ke]);
        if (Util::post('kirim_sekarang')) {
            if (!Mailer::aktif()) throw new RuntimeException('Pengiriman email belum aktif (tab Email & Notifikasi).');
            $n = Jadwal::backupMingguan(true);
            if ($n < 1) throw new RuntimeException('Backup tidak terkirim — pastikan alamat tujuan terisi (atau email Owner di Profil saya) dan ukuran backup ≤ 10 MB.');
            Mailer::prosesAntrean(5);
            Util::flash('ok', 'Backup dibuat dan dikirim ke email. Cek kotak masuk (lampiran .sql.gz).');
        } else {
            Util::flash('ok', $on ? 'Backup mingguan ke email dinyalakan.' : 'Backup mingguan ke email dimatikan.');
        }
    } catch (Throwable $ex) { Util::flash('error', $ex->getMessage()); }
    Util::redirect(url('settings', ['tab' => 'backup']));
}
