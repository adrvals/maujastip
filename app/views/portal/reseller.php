<?php
/** Halaman publik Reseller: Coming Soon + daftar tunggu (v1.7.12). $isi = ['nama','wa'], $sukses = ''|'baru'|'sudah' */
$brand = Settings::get('business_name');
?>
<section class="phero"><div class="w"><div>
  <span class="rs-soon"><i></i> Coming Soon</span>
  <h1>Program Reseller</h1>
  <p class="muted" style="margin:0;max-width:560px">Sedang kami siapkan! Tunggu kabar barunya ya. Mau jadi yang pertama tahu? Gabung daftar tunggu dulu, <b>dijamin harga bersaing</b>.</p></div>
  <div class="kjwrap" aria-hidden="true"><?= Kenji::gambar('keren', 190, '', true) ?></div></div></section>

<div class="w"><div class="rs-grid">
  <div class="kartu rs-form">
    <?php if ($sukses): ?>
      <div class="rs-ok" role="status">
        <span class="rs-centang"><?= Jr::ikon('centang') ?></span>
        <h3><?= $sukses === 'baru' ? 'Kamu sudah masuk daftar tunggu! 🎉' : 'Nomor ini sudah terdaftar 👍' ?></h3>
        <p class="muted" style="margin:6px 0 0">Kami akan menghubungi lewat WhatsApp begitu program Reseller <?= e($brand) ?> siap dibuka. Tidak perlu daftar lagi.</p>
      </div>
    <?php else: ?>
      <h3>Gabung daftar tunggu</h3>
      <p class="muted" style="margin:6px 0 14px;font-size:.88rem">Cukup nomor WhatsApp. Gratis, tanpa kewajiban apa pun.</p>
      <form class="form" method="post" action="<?= e(url('portal/reseller')) ?>" autocomplete="on">
        <?= Util::csrfField() ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <div class="p2"><label for="rs-wa">Nomor WhatsApp *</label>
          <input id="rs-wa" type="tel" name="wa" inputmode="tel" required maxlength="20" placeholder="0812xxxxxxxx" value="<?= e($isi['wa']) ?>" autocomplete="tel"></div>
        <div class="p2"><label for="rs-nama">Nama <em>(boleh dikosongkan)</em></label>
          <input id="rs-nama" type="text" name="nama" maxlength="100" placeholder="Nama kamu" value="<?= e($isi['nama']) ?>" autocomplete="name"></div>
        <button class="btn u" type="submit">Gabung daftar tunggu <?= Jr::ikon('panah') ?></button>
      </form>
    <?php endif; ?>
  </div>
  <div class="rs-poin">
    <div class="kartu"><b>Harga bersaing</b><span class="muted">Harga khusus reseller, dijamin bersaing.</span></div>
    <div class="kartu"><b>Kabar pertama</b><span class="muted">Yang masuk daftar tunggu dikabari lebih dulu.</span></div>
    <div class="kartu"><b>Didampingi admin</b><span class="muted">Tanya apa saja lewat WhatsApp admin.</span></div>
  </div>
</div></div>
