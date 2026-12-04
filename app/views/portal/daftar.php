<?php
/** v29 — Daftar customer baru. $draf isian, $langkah 'form' | 'mirip', $pengajak (nama disamarkan), $kodeDariTautan. */
$wa = Settings::get('wa_admin');
?>
<section class="phero masuk">
  <div class="w"><div><span class="badge"><i style="background:var(--ok);box-shadow:0 0 0 4px var(--okl)"></i>Gratis · 1 menit</span>
    <h1><?= $langkah === 'mirip' ? 'Apakah ini kamu?' : 'Daftar customer baru' ?></h1>
    <p class="muted"><?= $langkah === 'mirip' ? 'Ada nama yang mirip di data kami. Pastikan dulu supaya datamu tidak dobel.' : 'Isi data singkat ini, buat PIN, lalu kamu bisa langsung chat admin dari website — tanpa perlu sebut nomor WhatsApp di live.' ?></p></div></div>
</section>
<div class="masuk">
  <div class="kartu masuk-kartu daftar-kartu">
    <?php if ($langkah === 'mirip'): ?>
      <div id="mirip">
        <p>Kamu mengisi nama <b><?= e($draf['nama']) ?></b>. Di data kami sudah ada:</p>
        <div class="dft-calon">
          <?php foreach ($draf['calon'] as $c): ?>
            <form method="post" action="<?= e(url('daftar')) ?>" class="dft-calon-baris"><?= Util::csrfField() ?>
              <input type="hidden" name="aksi" value="ini"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
              <i aria-hidden="true"><?= e(mb_strtoupper(mb_substr($c['nama'], 0, 1))) ?></i>
              <span><b><?= e($c['nama']) ?></b><small>WA <?= e($c['wa']) ?></small></span>
              <button class="btn u k" type="submit">Ini saya</button>
            </form>
          <?php endforeach; ?>
        </div>
        <p class="kecil muted">Pilih <b>"Ini saya"</b> kalau kamu pernah order sebelumnya — kamu akan diminta PIN / 4 digit terakhir nomor WA yang terdaftar.</p>
        <form method="post" action="<?= e(url('daftar')) ?>"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="bukan">
          <button class="btn p penuh" type="submit">Bukan, saya customer baru →</button></form>
        <form method="post" action="<?= e(url('daftar')) ?>" style="margin-top:8px"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="ulang">
          <button class="dft-link" type="submit">← Ubah isian</button></form>
      </div>
    <?php else: ?>
      <form method="post" action="<?= e(url('daftar')) ?>" class="form dft-form" autocomplete="on">
        <?= Util::csrfField() ?><input type="hidden" name="aksi" value="cek">
        <div class="dft-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="p2"><label for="d-nama">Nama untuk invoice <span class="wajib">*</span></label>
          <input id="d-nama" name="nama" required minlength="2" maxlength="60" value="<?= e($draf['nama']) ?>" placeholder="mis. Sari Dewi" autocomplete="name">
          <small>Nama yang kamu sebut saat order di live, supaya pesananmu masuk ke invoice yang benar.</small></div>
        <div class="p2"><label for="d-wa">Nomor WhatsApp <span class="wajib">*</span></label>
          <input id="d-wa" name="wa" required inputmode="tel" maxlength="20" value="<?= e($draf['wa'] !== '' ? Util::phonePretty($draf['wa']) : '') ?>" placeholder="0812 3456 7890" autocomplete="tel">
          <small>Tidak ditampilkan ke siapa pun. Dipakai untuk masuk & kabar penting.</small></div>
        <div><label for="d-tt">Username TikTok <span class="wajib">*</span></label>
          <input id="d-tt" name="tiktok" required maxlength="40" value="<?= e($draf['tiktok'] !== '' ? '@' . $draf['tiktok'] : '') ?>" placeholder="@namakamu" autocapitalize="off" autocorrect="off" spellcheck="false"></div>
        <div><label for="d-kota">Kota <em>(opsional)</em></label>
          <input id="d-kota" name="kota" maxlength="60" value="<?= e($draf['kota']) ?>" placeholder="mis. Bandung" autocomplete="address-level2"></div>
        <?php if (Referral::berjalan()): ?>
        <div class="p2"><label for="d-kode">Kode ajak teman <em>(opsional)</em></label>
          <input id="d-kode" name="kode" maxlength="12" value="<?= e($draf['kode']) ?>" placeholder="mis. AB12CD" autocapitalize="characters" spellcheck="false" style="text-transform:uppercase">
          <?php if ($pengajak !== ''): ?><small class="dft-ajak">Diajak oleh: <b><?= e($pengajak) ?></b> ✓</small>
          <?php else: ?><small>Punya kode dari teman yang sudah belanja di sini? Masukkan di sini.</small><?php endif; ?></div>
        <?php endif; ?>
        <div class="p2"><button class="btn u penuh" type="submit">Daftar sekarang <?= Jr::ikon('panah') ?></button></div>
        <p class="p2 kecil muted" style="margin:0">Sudah pernah order? <a href="<?= e(url('portal') . '#cek') ?>">Cek invoice pakai namamu</a> — tidak perlu daftar lagi.</p>
      </form>
    <?php endif; ?>
    <?php if ($wa): ?><p class="kecil tengah" style="margin-top:14px">Kesulitan? <a target="_blank" rel="noopener" href="<?= e(Util::waLink($wa, 'Halo admin, saya customer baru mau daftar.')) ?>">Chat admin via WhatsApp</a></p><?php endif; ?>
  </div>
</div>
