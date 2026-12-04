<?php
function act_users_index(): void
{
    View::render('users/index', [
        'rows' => Db::all('SELECT * FROM users ORDER BY id ASC'),
    ], 'Akun Admin');
}

/** Izin yang boleh diberikan: Owner bebas, admin hanya sebatas izin yang ia punya sendiri. */
function users_izin_boleh(array $minta): array
{
    $ok = array_intersect(array_keys(Auth::PERMISSIONS), array_map('strval', $minta));
    if (!Auth::isOwner()) $ok = array_filter($ok, fn($p) => Auth::can($p));
    return array_values($ok);
}

/** v29: email admin dari form (boleh kosong, kecuali verifikasi kode email sedang aktif). */
function users_email_masuk(): string
{
    $email = strtolower(trim((string)Util::post('email', '')));
    if ($email !== '' && !Mailer::alamatValid($email)) throw new InvalidArgumentException('Format email tidak valid.');
    if ($email === '' && LoginOtp::aktif()) throw new InvalidArgumentException('Verifikasi kode email sedang aktif — setiap admin wajib punya email supaya bisa login.');
    return $email;
}

/** v30 #17: aturan persetujuan per admin dari form (hanya Owner). */
function users_aturan_masuk(): ?string
{
    if (!Auth::isOwner() || !isset($_POST['aturan']) || !is_array($_POST['aturan'])) return null;
    $out = [];
    foreach (array_keys(Persetujuan::AKSI) as $k) {
        $m = (string)($_POST['aturan'][$k] ?? 'setuju');
        $out[$k] = isset(Persetujuan::MODE[$m]) ? $m : 'setuju';
    }
    return json_encode($out);
}

function act_users_create(): void
{
    Persetujuan::hanyaOwner('Akun admin & hak akses');   // v30 #17 (A: hanya Owner)
    if (Util::isPost()) {
        try {
            $u = strtolower(trim((string)Util::post('username', '')));
            if (!preg_match('/^[a-z0-9._-]{3,40}$/', $u)) throw new InvalidArgumentException('Username hanya boleh huruf kecil, angka, titik, garis bawah, dan minimal 3 karakter.');
            if (Db::val('SELECT COUNT(*) FROM users WHERE username = ?', [$u], 0)) throw new RuntimeException('Username sudah dipakai.');
            $p = (string)Util::post('password', '');
            if (strlen($p) < 8) throw new InvalidArgumentException('Password minimal 8 karakter.');
            $role = Util::post('role') === 'owner' && Auth::isOwner() ? 'owner' : 'admin';
            $perms = users_izin_boleh((array)($_POST['perms'] ?? []));
            $email = users_email_masuk();
            $id = Auth::createUser($u, $p, (string)Util::post('name', $u), $role, $perms);
            if ($email !== '') Db::update('users', ['email' => $email], 'id = :id', ['id' => $id]);
            if (($at = users_aturan_masuk()) !== null) Db::update('users', ['aturan_setuju' => $at], 'id = :id', ['id' => $id]);
            Audit::log('user_dibuat', 'user', $id, null, ['username' => $u, 'role' => $role, 'perms' => $perms]);
            Util::flash('ok', 'Akun admin dibuat.');
            Util::redirect(url('users'));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    }
    View::render('users/form', ['u' => null], 'Akun Admin Baru');
}

function act_users_edit(): void
{
    $id = (int)Util::get('id', (int)Util::post('id', 0));
    $u = Db::first('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$u) { Util::flash('error', 'Akun tidak ditemukan.'); Util::redirect(url('users')); }
    // hanya Owner yang boleh mengubah akun Owner (termasuk password-nya)
    if ($u['role'] === 'owner' && !Auth::isOwner()) { Util::flash('error', 'Akun Owner hanya bisa diubah oleh Owner.'); Util::redirect(url('users')); }
    // v30 #17: akun admin lain & hak akses hanya diubah Owner; admin tetap boleh mengubah nama/email/password akunnya sendiri
    $diriSendiri = (int)$u['id'] === (int)Auth::id();
    if (!$diriSendiri) Persetujuan::hanyaOwner('Akun admin & hak akses');
    if (Util::isPost()) {
        try {
            $row = ['name' => mb_substr(trim((string)Util::post('name', $u['name'])), 0, 150),
                    'role' => Util::post('role') === 'owner' && Auth::isOwner() ? 'owner' : 'admin',
                    'active' => Util::post('active') ? 1 : 0,
                    'permissions' => json_encode(users_izin_boleh((array)($_POST['perms'] ?? []))),
                    'email' => users_email_masuk()];
            if (!Auth::isOwner()) { $row['permissions'] = (string)$u['permissions']; $row['role'] = (string)$u['role']; $row['active'] = (int)$u['active']; }
            if (($at = users_aturan_masuk()) !== null) $row['aturan_setuju'] = $at;
            $p = (string)Util::post('password', '');
            if ($p !== '') {
                if (strlen($p) < 8) throw new InvalidArgumentException('Password minimal 8 karakter.');
                $row['password_hash'] = password_hash($p, PASSWORD_DEFAULT);
            }
            if ((int)$u['id'] === Auth::id() && !$row['active']) throw new RuntimeException('Anda tidak bisa menonaktifkan akun sendiri.');
            $ownerAktif = (int)Db::val("SELECT COUNT(*) FROM users WHERE role='owner' AND active=1 AND id <> ?", [$id], 0);
            if ($row['role'] !== 'owner' && $ownerAktif === 0) throw new RuntimeException('Minimal harus ada satu Owner aktif.');
            Db::update('users', $row, 'id = :id', ['id' => $id]);
            // v29: password diganti → semua perangkat tepercaya (lewati kode email) akun itu dicabut
            if (isset($row['password_hash'])) LoginOtp::cabut($id, 0, 'password diganti oleh ' . Auth::username());
            if (Util::post('cabut_perangkat')) LoginOtp::cabut($id, 0, 'dicabut oleh ' . Auth::username());
            // ganti password sendiri: sesi ini tetap berlaku, sesi di perangkat lain otomatis keluar
            if ($id === (int)Auth::id() && isset($row['password_hash'])) $_SESSION['pwsig'] = Auth::sig(['password_hash' => $row['password_hash']]);
            Audit::log('user_diubah', 'user', $id, $u, $row);
            Util::flash('ok', 'Akun diperbarui.');
            Util::redirect(url('users'));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
        $u = Db::first('SELECT * FROM users WHERE id = ?', [$id]);
    }
    View::render('users/form', ['u' => $u], 'Ubah Akun');
}
