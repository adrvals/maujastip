<div class="login-box">
  <div style="text-align:center;margin-bottom:18px">
    <div class="login-kj"><?= Kenji::gambar('lambai', 150, '', true) ?></div>
    <h1 style="margin:6px 0 0"><?= e(Settings::get('business_name')) ?></h1>
    <p class="muted" style="margin:0"><?= e(Settings::get('business_tagline')) ?></p>
  </div>
  <div class="card"><div class="bd">
    <h2>Masuk Admin</h2>
    <form method="post">
      <?= Util::csrfField() ?>
      <div class="field"><label>Username</label>
        <input type="text" name="username" autocomplete="username" autofocus required></div>
      <div class="field"><label>Password</label>
        <input type="password" name="password" autocomplete="current-password" required></div>
      <button class="btn" type="submit" style="width:100%">Masuk</button>
    </form>
  </div></div>
  <p style="text-align:center"><a href="<?= e(url('portal')) ?>">Buka Portal Customer →</a></p>
</div>
