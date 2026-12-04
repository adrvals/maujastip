<?php
function act_auth_login(): void
{
    if (Auth::check()) Util::redirect(url('dashboard'));
    if (Util::isPost()) {
        $u = trim((string)Util::post('username', ''));
        $p = (string)Util::post('password', '');
        if (Auth::attempt($u, $p)) auth_ke_tujuan();
        if (Auth::$alasan === 'otp') Util::redirect(url('auth/otp'));
        if (Auth::$alasan === 'email_kosong') {
            Util::flash('error', 'Login admin sekarang memakai <b>kode verifikasi ke email</b>, tetapi akun ini belum punya email. Minta Owner mengisi email akunmu di menu <b>Akun Admin</b>.');
        } elseif (empty($_SESSION['flash'])) {
            Util::flash('error', 'Username atau password salah.');
        }
    }
    View::render('auth/login', [], 'Masuk', 'layout/blank');
}

function auth_ke_tujuan(): void
{
    $to = (string)($_SESSION['after_login'] ?? '');
    unset($_SESSION['after_login']);
    if (!str_starts_with($to, url()) || str_starts_with($to, '//') || preg_match('~(poll|baca|ketik|reaksi|cepat|mode_cari|mode_aksi|jnt_|ubah|tambah|hapus|check|siap|tandai|cari_area|ajax=1)~i', $to)) {
        $to = url('dashboard');
    }
    Util::redirect($to);
}

/** v29: halaman kode verifikasi email (login dari perangkat baru). */
function act_auth_otp(): void
{
    if (Auth::check()) Util::redirect(url('dashboard'));
    $u = LoginOtp::menunggu();
    if (!$u) { Util::flash('error', 'Sesi verifikasi sudah habis. Silakan masuk ulang.'); Util::redirect(url('login')); }
    if (Util::isPost()) {
        $aksi = (string)Util::post('aksi', 'cek');
        if ($aksi === 'batal') { LoginOtp::batal(); Util::redirect(url('login')); }
        if ($aksi === 'kirim') {
            [$ok, $pesan] = LoginOtp::kirimKode();
            Util::flash($ok ? 'ok' : 'error', e($pesan));
            Util::redirect(url('auth/otp'));
        }
        [$hasil, $pesan] = LoginOtp::verifikasi((string)Util::post('kode', ''), (bool)Util::post('ingat', false));
        if ($hasil === 'ok') auth_ke_tujuan();
        Util::flash('error', e($pesan));
        Util::redirect(url($hasil === 'salah' ? 'auth/otp' : 'login'));
    }
    View::render('auth/otp', ['u' => $u, 'adaKode' => (int)Db::val('SELECT COUNT(*) FROM login_otp WHERE user_id = ? AND dipakai_at IS NULL AND berlaku_sampai > ?', [(int)$u['id'], Util::now()], 0) > 0],
        'Verifikasi Login', 'layout/blank');
}

/** v29: profil admin sendiri — email, notifikasi email, password, perangkat tepercaya. */
function act_auth_profil(): void
{
    if (!Auth::check()) Util::redirect(url('login'));
    $u = Auth::user();
    $uid = (int)$u['id'];
    if (Util::isPost()) {
        $aksi = (string)Util::post('aksi', '');
        try {
            if ($aksi === 'profil') {
                $row = ['name' => mb_substr(trim((string)Util::post('name', $u['name'])), 0, 150) ?: $u['name']];
                $notif = [];
                foreach (Notif::ADMIN as $k => $_) $notif[$k] = (bool)Util::post('notif_' . $k, false);
                $row['notif'] = json_encode($notif);
                $email = strtolower(trim((string)Util::post('email', '')));
                if ($email !== (string)($u['email'] ?? '')) {
                    if ($email !== '' && !Mailer::alamatValid($email)) throw new InvalidArgumentException('Format email tidak valid.');
                    // email dipakai untuk kode login → mengubahnya wajib dengan password saat ini
                    if (!password_verify((string)Util::post('password_kini', ''), (string)$u['password_hash'])) throw new InvalidArgumentException('Untuk mengubah email, isi password saat ini dengan benar.');
                    if ($email === '' && LoginOtp::aktif()) throw new InvalidArgumentException('Verifikasi kode email sedang aktif — email admin tidak boleh dikosongkan.');
                    $row['email'] = $email;
                }
                Db::update('users', $row, 'id = :id', ['id' => $uid]);
                Audit::log('profil_diubah', 'user', $uid, ['name' => $u['name'], 'email' => $u['email'] ?? '', 'notif' => $u['notif'] ?? ''], $row);
                Util::flash('ok', 'Profil disimpan.');
            } elseif ($aksi === 'password') {
                if (!password_verify((string)Util::post('password_kini', ''), (string)$u['password_hash'])) throw new InvalidArgumentException('Password saat ini salah.');
                $p = (string)Util::post('password_baru', '');
                if (strlen($p) < 8) throw new InvalidArgumentException('Password baru minimal 8 karakter.');
                if ($p !== (string)Util::post('password_ulang', '')) throw new InvalidArgumentException('Ulangi password baru dengan sama persis.');
                $hash = password_hash($p, PASSWORD_DEFAULT);
                Db::update('users', ['password_hash' => $hash], 'id = :id', ['id' => $uid]);
                $_SESSION['pwsig'] = Auth::sig(['password_hash' => $hash]);   // sesi ini tetap masuk; perangkat lain otomatis keluar
                LoginOtp::cabut($uid, 0, 'password diganti');
                Audit::log('password_diganti', 'user', $uid, null, null, 'Ganti password sendiri — semua perangkat tepercaya dicabut');
                Util::flash('ok', 'Password diganti. Sesi di perangkat lain otomatis keluar dan perangkat tepercaya harus verifikasi ulang.');
            } elseif ($aksi === 'cabut') {
                $n = LoginOtp::cabut($uid, (int)Util::post('id', 0), 'dicabut dari profil');
                Util::flash('ok', $n . ' perangkat dicabut.');
            }
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        Util::redirect(url('auth/profil'));
    }
    View::render('auth/profil', ['u' => $u, 'pref' => Notif::prefAdmin($u), 'perangkat' => LoginOtp::daftarPerangkat($uid)], 'Profil Saya');
}

function act_auth_logout(): void
{
    Auth::logout();
    Util::flash('ok', 'Anda sudah keluar dari sistem.');
    Util::redirect(url('login'));
}
