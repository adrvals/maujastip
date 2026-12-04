<?php $perms = $u ? (json_decode($u['permissions'] ?? '[]', true) ?: []) : array_values(array_diff(array_keys(Auth::PERMISSIONS), ['chat_atur'])); ?>
<div class="page-head"><h1><?= $u ? 'Ubah Akun' : 'Akun Admin Baru' ?></h1>
  <a class="btn ghost" href="<?= e(url('users')) ?>">← Kembali</a></div>
<form method="post" class="card"><?= Util::csrfField() ?>
  <?php if ($u): ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><?php endif; ?>
  <div class="bd">
    <div class="grid g2">
      <div class="field"><label>Username</label>
        <?php if ($u): ?><input type="text" value="<?= e($u['username']) ?>" disabled>
        <?php else: ?><input type="text" name="username" required pattern="[a-z0-9._-]{3,40}"><?php endif; ?></div>
      <div class="field"><label>Nama Lengkap</label><input type="text" name="name" value="<?= e($u['name'] ?? '') ?>" required></div>
      <div class="field"><label>Password <?= $u ? '(kosongkan bila tidak diubah)' : '' ?></label>
        <input type="password" name="password" <?= $u ? '' : 'required' ?> minlength="8" autocomplete="new-password"></div>
      <div class="field"><label>Email <?= LoginOtp::aktif() ? '<span style="color:#C0392B">*</span>' : '' ?></label>
        <input type="email" name="email" value="<?= e($u['email'] ?? '') ?>" maxlength="150" placeholder="nama@gmail.com" <?= LoginOtp::aktif() ? 'required' : '' ?>>
        <div class="hint">Untuk kode verifikasi login &amp; notifikasi email. Pilihan notifikasi diatur sendiri oleh admin di <b>Profil saya</b>.</div></div>
      <div class="field"><label>Peran</label><select name="role">
        <option value="admin" <?= ($u['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option>
        <option value="owner" <?= ($u['role'] ?? '') === 'owner' ? 'selected' : '' ?>>Owner / Super Admin</option></select>
        <div class="hint">Owner otomatis punya akses ke seluruh modul.</div></div>
    </div>
    <?php if ($u): ?><label class="chk"><input type="checkbox" name="active" value="1" <?= (int)$u['active'] ? 'checked' : '' ?>> Akun aktif</label><?php endif; ?>
    <?php if ($u && ($nPer = count(LoginOtp::daftarPerangkat((int)$u['id']))) > 0): ?>
      <label class="chk"><input type="checkbox" name="cabut_perangkat" value="1"> Cabut <?= $nPer ?> perangkat tepercaya akun ini (login berikutnya wajib kode email)</label>
    <?php endif; ?>
    <h3 style="margin-top:14px">Hak Akses Modul (untuk peran Admin)</h3>
    <div class="grid g3">
      <?php foreach (Auth::PERMISSIONS as $k => $l): ?>
        <label class="chk"><input type="checkbox" name="perms[]" value="<?= e($k) ?>" <?= in_array($k, $perms, true) ? 'checked' : '' ?>> <?= e($l) ?></label>
      <?php endforeach; ?>
    </div>
    <?php if (Auth::isOwner()): $aturanU = Persetujuan::aturan($u ?? []); ?>
    <h3 style="margin-top:18px">Aturan persetujuan <small class="muted">(v30 — berlaku untuk peran Admin; Owner selalu langsung boleh)</small></h3>
    <p class="hint" style="margin-top:0">Untuk tiap aksi berisiko: <b>Dilarang</b>, <b>Perlu persetujuan Owner</b> (data baru berubah setelah Owner menyetujui), atau <b>Langsung boleh</b> (tetap tercatat di Audit Log).
      Batas diskon (<?= rp(Persetujuan::batasDiskon()) ?>) &amp; pengeluaran (<?= rp(Persetujuan::batasPengeluaran()) ?>) diatur di <a href="<?= e(url('persetujuan', ['tab' => 'aturan'])) ?>">Persetujuan › Aturan</a>.</p>
    <div class="aturan-setuju">
      <?php foreach (Persetujuan::AKSI as $k => [$judul, $ket]): ?>
        <div class="aturan-baris"><div><b><?= e($judul) ?></b><small class="muted"><?= e($ket) ?></small></div>
          <div class="seg-mini" role="radiogroup" aria-label="<?= e($judul) ?>">
            <?php foreach (Persetujuan::MODE as $mk => $ml): ?>
              <label class="<?= 'm-' . $mk ?>"><input type="radio" name="aturan[<?= e($k) ?>]" value="<?= e($mk) ?>" <?= ($aturanU[$k] ?? 'setuju') === $mk ? 'checked' : '' ?>> <?= e($mk === 'setuju' ? 'Perlu persetujuan' : $ml) ?></label>
            <?php endforeach; ?>
          </div></div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>
