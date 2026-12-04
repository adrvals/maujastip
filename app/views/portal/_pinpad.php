<?php
/**
 * Papan angka PIN (v1.5.0): titik-titik terisi, tombol angka besar, otomatis terkirim begitu angka terakhir diketik.
 * Tanpa JavaScript tetap bisa dipakai: kolom isian biasa yang tampil.
 *
 * Variabel:
 *   $len     jumlah angka (4 atau 6)
 *   $nama    nama kolom yang dikirim (mode biasa), mis. "kode"
 *   $ulang   true = mode BUAT PIN: ketik dua kali lalu kirim pin_baru + pin_ulang
 *   $tolak   6 digit terakhir nomor WA (dilarang jadi PIN) — hanya mode buat PIN
 *   $label   tulisan di atas titik-titik
 */
$len   = (int)($len ?? 6);
$nama  = (string)($nama ?? 'kode');
$ulang = !empty($ulang);
$label = (string)($label ?? ($ulang ? 'Buat PIN 6 angka' : 'Masukkan PIN'));
?>
<div class="pinpad" data-pinpad data-len="<?= $len ?>"<?= $ulang ? ' data-ulang="1" data-tolak="' . e((string)($tolak ?? '')) . '"' : '' ?>>
  <div class="pp-label" data-pp-label aria-live="polite"><?= e($label) ?></div>
  <div class="pp-titik" data-pp-titik aria-hidden="true"><?php for ($i = 0; $i < $len; $i++): ?><i></i><?php endfor; ?></div>
  <div class="pp-pesan" data-pp-pesan role="status" aria-live="polite"></div>
  <?php if ($ulang): ?>
    <input class="pin pp-input" type="password" name="pin_baru" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required autocomplete="new-password" placeholder="PIN baru" data-pp-isi="1">
    <input class="pin pp-input" type="password" name="pin_ulang" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required autocomplete="new-password" placeholder="Ketik ulang PIN" data-pp-isi="2">
  <?php else: ?>
    <input class="pin pp-input" type="password" name="<?= e($nama) ?>" inputmode="numeric" pattern="\d{<?= $len ?>}" maxlength="<?= $len ?>" minlength="<?= $len ?>" required autocomplete="<?= $len === 6 ? 'current-password' : 'one-time-code' ?>" placeholder="<?= str_repeat('•', $len) ?>" data-pp-isi="1">
  <?php endif; ?>
  <div class="pp-tombol" data-pp-tombol hidden>
    <?php foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $n): ?><button type="button" data-d="<?= $n ?>"><?= $n ?></button><?php endforeach; ?>
    <span></span><button type="button" data-d="0">0</button><button type="button" data-hapus aria-label="Hapus satu angka">⌫</button>
  </div>
  <noscript><button class="btn u penuh" type="submit"><?= Jr::ikon('tameng') ?><?= $ulang ? 'Simpan PIN' : 'Masuk' ?></button></noscript>
</div>
