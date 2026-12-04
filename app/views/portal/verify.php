<?php $mode = Settings::get('portal_verify_mode', 'wa4'); $punyaPin = !empty($c['pin_hash']); ?>
<section class="phero masuk">
  <div class="w"><div><span class="badge"><i style="background:var(--ok);box-shadow:0 0 0 4px var(--okl)"></i>Verifikasi cepat</span>
    <h1>Halo, <?= e($c['invoice_name']) ?> 👋</h1>
    <p class="muted">Satu langkah lagi supaya data belanjamu aman dari orang lain.</p></div></div>
</section>
<div class="masuk">
  <div class="kartu masuk-kartu">
    <div class="masuk-kj" aria-hidden="true"><?= Kenji::gambar('tunjuk', 120, '', true) ?></div>
    <p>
      <?php if ($punyaPin): ?>Masukkan <b>PIN 6 angka</b> yang kamu buat sendiri.
      <?php elseif ($mode === 'pin'): ?>Masukkan <b>PIN invoice</b> yang diberikan admin.
      <?php elseif ($mode === 'both'): ?>Masukkan <b>4 digit terakhir nomor WhatsApp</b> kamu, atau <b>PIN invoice</b> dari admin.
      <?php else: ?>Masukkan <b>4 digit terakhir nomor WhatsApp</b> kamu.<?php endif; ?>
    </p>
    <?php /* 4 digit terakhir (kodenya sendiri) selalu tertutup; digit terbuka di tengah dipilih acak. */ ?>
    <p class="kecil muted">Nomor tersimpan: <b class="mono"><?= e(Util::maskPhoneAcak($c['wa'], (string)$c['id'])) ?></b></p>
    <form method="post" action="<?= e(url('portal/verify')) ?>" autocomplete="off" data-pinform>
      <?= Util::csrfField() ?>
      <input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
      <?php if ($punyaPin || $mode === 'wa4'): ?>
        <?php View::partial('portal/_pinpad', ['len' => $punyaPin ? 6 : 4, 'nama' => 'kode', 'label' => $punyaPin ? 'Masukkan PIN 6 angka' : 'Masukkan 4 digit terakhir nomor WA']); ?>
      <?php else: ?>
        <label for="kode">Kode verifikasi</label>
        <input id="kode" class="pin" type="text" name="kode" inputmode="numeric" autocomplete="one-time-code"
               maxlength="12" required autofocus placeholder="••••">
        <button class="btn u penuh" type="submit"><?= Jr::ikon('tameng') ?>Buka invoice saya</button>
      <?php endif; ?>
    </form>
    <p class="kecil tengah">Lupa PIN? <a target="_blank" rel="noopener" href="<?= e(Util::waLink(Settings::get('wa_admin'), 'Halo admin, saya ' . $c['invoice_name'] . ' lupa PIN invoice. Mohon direset ya.')) ?>">Chat admin</a>
      · <a href="<?= e(url('portal')) ?>#cek" data-lupa-ingat>Bukan kamu? Cari nama lain</a></p>
  </div>
</div>
