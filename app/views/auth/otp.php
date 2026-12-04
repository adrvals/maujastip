<?php $punyaEmail = Mailer::alamatValid((string)($u['email'] ?? '')); $owner = ($u['role'] ?? '') === 'owner'; ?>
<div class="login-box">
  <div style="text-align:center;margin-bottom:14px">
    <h1 style="margin:6px 0 0"><?= e(Settings::get('business_name')) ?></h1>
    <p class="muted" style="margin:0">Verifikasi login dari perangkat baru</p>
  </div>
  <div class="card"><div class="bd">
    <h2>Masukkan kode</h2>
    <?php if ($punyaEmail): ?>
      <p class="muted">Kode 6 angka dikirim ke <b><?= e(LoginOtp::samarkan((string)$u['email'])) ?></b>. Berlaku 10 menit. Cek juga folder <b>Spam</b>.</p>
    <?php else: ?>
      <p class="muted">Akun ini belum punya email. Masukkan salah satu <b>kode cadangan</b> Owner (format XXXX-XXXX).</p>
    <?php endif; ?>
    <form method="post" autocomplete="off">
      <?= Util::csrfField() ?>
      <input type="hidden" name="aksi" value="cek">
      <div class="field"><label><?= $owner ? 'Kode dari email / kode cadangan' : 'Kode dari email' ?></label>
        <input type="text" name="kode" inputmode="<?= $owner ? 'text' : 'numeric' ?>" autocomplete="one-time-code" maxlength="12" required autofocus
               style="font-size:22px;letter-spacing:6px;text-align:center" placeholder="<?= $punyaEmail ? '••••••' : 'XXXX-XXXX' ?>"></div>
      <label class="chk"><input type="checkbox" name="ingat" value="1" checked> Ingat perangkat ini 30 hari (jangan dicentang di HP/komputer orang lain)</label>
      <button class="btn" type="submit" style="width:100%;margin-top:10px">Verifikasi &amp; Masuk</button>
    </form>
    <div style="display:flex;gap:8px;justify-content:space-between;margin-top:14px;flex-wrap:wrap">
      <?php if ($punyaEmail): ?>
      <form method="post"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="kirim">
        <button class="btn ghost sm" type="submit"><?= $adaKode ? 'Kirim ulang kode' : 'Kirim kode' ?></button></form>
      <?php endif; ?>
      <form method="post"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="batal">
        <button class="btn ghost sm" type="submit">← Batal</button></form>
    </div>
    <?php if ($owner): ?><p class="hint" style="margin-top:12px">Email bermasalah? Owner bisa memakai <b>kode cadangan</b> yang dulu disimpan (masing-masing sekali pakai).</p><?php endif; ?>
  </div></div>
</div>
