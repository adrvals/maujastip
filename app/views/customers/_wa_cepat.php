<?php
/**
 * v1.9.2: input cepat nomor WhatsApp untuk customer yang BELUM punya nomor (tanpa membuka profil).
 * $cid = id customer, $nama = nama untuk teks bantuan. Hilang sendiri setelah nomor tersimpan (mengubah nomor tetap lewat profil).
 */
?>
<form method="post" action="<?= e(url('customers/wa_cepat')) ?>" class="wa-cepat" data-wa-cepat data-noguard>
  <?= Util::csrfField() ?><input type="hidden" name="customer_id" value="<?= (int)$cid ?>">
  <input type="tel" name="wa" inputmode="tel" autocomplete="off" placeholder="WA, mis. 0812…" aria-label="Nomor WhatsApp <?= e($nama ?? '') ?>" required maxlength="20">
  <button class="btn sm wa-cepat-simpan" type="submit" title="Simpan nomor WhatsApp" aria-label="Simpan nomor WhatsApp">✓</button>
  <span class="wa-cepat-info" data-wa-info hidden></span>
</form>
