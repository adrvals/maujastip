<?php $otp = LoginOtp::aktif(); $emailOk = Mailer::alamatValid((string)($u['email'] ?? '')); ?>
<div class="page-head"><h1>Profil Saya</h1></div>
<?php if ($otp && !$emailOk): ?><div class="alert alert-error"><b>Email wajib diisi.</b> Login admin memakai kode verifikasi ke email — tanpa email kamu tidak bisa masuk dari perangkat baru.</div><?php endif; ?>
<?php if (!Mailer::aktif()): ?><div class="alert alert-info">Pengiriman email sistem belum dinyalakan<?= Auth::can('settings') ? ' (Pengaturan › Email &amp; Notifikasi)' : '' ?>. Email & pilihan di bawah tetap disimpan dan mulai dipakai saat email sudah aktif.</div><?php endif; ?>
<div class="grid g2">
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="profil">
  <div class="hd"><h3>Data &amp; notifikasi email</h3></div>
  <div class="bd">
    <div class="field"><label>Username</label><input type="text" value="<?= e($u['username']) ?>" disabled></div>
    <div class="field"><label>Nama</label><input type="text" name="name" value="<?= e($u['name']) ?>" maxlength="150" required></div>
    <div class="field"><label>Email <?= $otp ? '<span style="color:var(--danger,#C0392B)">*</span>' : '' ?></label>
      <input type="email" name="email" value="<?= e($u['email'] ?? '') ?>" maxlength="150" placeholder="nama@gmail.com">
      <div class="hint">Untuk kode login & notifikasi. Mengubah email wajib mengisi password saat ini.</div></div>
    <div class="field"><label>Password saat ini (hanya bila mengubah email)</label><input type="password" name="password_kini" autocomplete="current-password"></div>
    <h4 style="margin:14px 0 6px">Kirimi saya email saat…</h4>
    <?php foreach (Notif::ADMIN as $k => [$label, $perm]):
      $boleh = ($u['role'] ?? '') === 'owner' || $perm === '' || Auth::can($perm); if (!$boleh) continue; ?>
      <label class="chk"><input type="checkbox" name="notif_<?= e($k) ?>" value="1" <?= !empty($pref[$k]) ? 'checked' : '' ?>> <?= e($label) ?></label>
    <?php endforeach; ?>
    <p class="hint">Email dikirim seperlunya saja (anti-spam): chat hanya bila belum dibaca 10 menit, bukti bayar digabung maks. 1 email per jam.</p>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>
<div>
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="password">
  <div class="hd"><h3>Ganti password</h3></div>
  <div class="bd">
    <div class="field"><label>Password saat ini</label><input type="password" name="password_kini" required autocomplete="current-password"></div>
    <div class="field"><label>Password baru (min. 8 karakter)</label><input type="password" name="password_baru" minlength="8" required autocomplete="new-password"></div>
    <div class="field"><label>Ulangi password baru</label><input type="password" name="password_ulang" minlength="8" required autocomplete="new-password"></div>
    <p class="hint">Setelah ganti password, sesi di perangkat lain otomatis keluar dan semua "perangkat tepercaya" harus verifikasi ulang.</p>
  </div>
  <div class="ft"><button class="btn" type="submit">Ganti password</button></div>
</form>
<div class="card" style="margin-top:14px">
  <div class="hd"><h3>Perangkat tepercaya</h3></div>
  <div class="bd">
    <?php if (!$otp): ?><p class="muted">Verifikasi kode email sedang <b>mati</b>, jadi daftar ini belum dipakai.</p><?php endif; ?>
    <?php if (!$perangkat): ?><p class="muted">Belum ada perangkat yang diingat.</p>
    <?php else: ?>
      <table class="tbl"><thead><tr><th>Perangkat</th><th>Terakhir dipakai</th><th>Berlaku s.d.</th><th></th></tr></thead><tbody>
      <?php foreach ($perangkat as $p): ?>
        <tr><td><?= e($p['label']) ?><div class="muted" style="font-size:12px">IP <?= e($p['ip']) ?></div></td>
          <td><?= e(Util::fmtDateTime((string)$p['dipakai_at'])) ?></td><td><?= e(Util::fmtDate(substr((string)$p['berlaku_sampai'], 0, 10))) ?></td>
          <td><form method="post"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="cabut"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button class="btn ghost sm" type="submit">Cabut</button></form></td></tr>
      <?php endforeach; ?>
      </tbody></table>
      <form method="post" style="margin-top:10px"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="cabut">
        <button class="btn ghost sm" type="submit" data-confirm="Cabut semua perangkat tepercaya? Login berikutnya di perangkat itu perlu kode email lagi.">Cabut semua</button></form>
    <?php endif; ?>
  </div>
</div>
</div>
</div>
