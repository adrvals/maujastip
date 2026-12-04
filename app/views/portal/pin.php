<?php /** $c customer, $wajib = true bila customer belum punya PIN sendiri (halaman tanpa tombol keluar selain "Chat admin"). */ ?>
<section class="phero masuk">
  <div class="w"><div><span class="badge"><i style="background:var(--ok);box-shadow:0 0 0 4px var(--okl)"></i><?= $wajib ? 'Langkah keamanan' : 'Keamanan akun' ?></span>
    <h1><?= $wajib ? 'Buat PIN 6 angka' : 'Ganti PIN' ?></h1>
    <p class="muted"><?= $wajib ? 'Satu kali saja, supaya data belanjamu aman dan lain kali masuknya cepat.' : 'Buat PIN 6 angka milikmu sendiri untuk membuka invoice.' ?></p></div></div>
</section>
<div class="masuk">
  <div class="kartu masuk-kartu<?= $wajib ? ' wajib' : '' ?>">
    <div class="masuk-kj" aria-hidden="true"><?= Kenji::gambar('tunjuk', 120, '', true) ?></div>
    <?php if ($wajib): ?>
      <p>Halo <b><?= e($c['invoice_name']) ?></b>! Mulai sekarang, masuk memakai <b>PIN 6 angka buatanmu sendiri</b> — tidak perlu lagi 4 digit nomor WhatsApp.</p>
    <?php endif; ?>
    <form method="post" action="<?= e(url('portal/pin')) ?>" autocomplete="off" data-pinform>
      <?= Util::csrfField() ?>
      <input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
      <?php if (!$wajib && !empty($c['pin_hash'])): ?><div class="field"><label for="pin_lama">PIN lama</label><input id="pin_lama" type="password" name="pin_lama" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="current-password" required style="letter-spacing:.4em;text-align:center"></div><?php endif; ?>
      <?php View::partial('portal/_pinpad', ['len' => 6, 'ulang' => true, 'tolak' => substr(Util::normPhone((string)$c['wa']), -6), 'label' => 'Buat PIN 6 angka']); ?>
      <ul class="aturan">
        <li>Tepat 6 angka, bukan berurutan (123456) atau kembar (111111).</li>
        <li>Jangan pakai digit nomor WhatsApp atau tanggal lahir.</li>
        <li>Lupa PIN nanti? Chat admin — admin bisa mengembalikan ke awal, lalu kamu buat PIN baru.</li>
      </ul>
    </form>
    <?php $waAdmin = Settings::get('wa_admin'); ?>
    <p class="kecil tengah">
      <?php if ($wajib): ?>Butuh bantuan? <?php if ($waAdmin): ?><a target="_blank" rel="noopener" href="<?= e(Util::waLink($waAdmin, 'Halo admin, saya ' . $c['invoice_name'] . ' kesulitan membuat PIN. Mohon dibantu ya.')) ?>">Chat admin</a><?php endif; ?>
      <?php else: ?><a href="<?= e(url('portal/invoices', ['cid' => $c['id']])) ?>">← Kembali ke invoice</a><?php endif; ?>
    </p>
  </div>
</div>
