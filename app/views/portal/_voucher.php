<?php
/**
 * Voucher di portal (v1.7.0).
 *   $c         customer
 *   $tersedia  voucher yang bisa diklaim (Voucher::untukPortal()['tersedia'])
 *   $popup     true = tampilkan popup kupon untuk voucher pertama (hanya bila tidak ada popup tagihan)
 *   $balik     id invoice untuk kembali setelah klaim (0 = daftar invoice)
 */
$tersedia = $tersedia ?? [];
if (!$tersedia) return;
$popup = !empty($popup);
$balik = (int)($balik ?? 0);
$cidV = (int)$c['id'];
$tombolKlaim = function (array $v, string $label = 'Klaim', string $kelas = 'kb') use ($cidV, $balik): string {
    ob_start(); ?>
    <form method="post" action="<?= e(url('portal/voucher_klaim')) ?>" class="<?= e($kelas) ?>" data-voucher-form><?= Util::csrfField() ?>
      <input type="hidden" name="cid" value="<?= $cidV ?>"><input type="hidden" name="voucher_id" value="<?= (int)$v['id'] ?>"><input type="hidden" name="balik" value="<?= $balik ?>">
      <button type="submit" class="btn u"><?= e($label) ?> <?= Jr::ikon('panah') ?></button>
    </form>
    <?php return (string)ob_get_clean();
};
?>
<div class="w"><section class="vc-strip" id="voucher" aria-label="Voucher untukmu">
  <h3 class="vc-judul"><?= Jr::ikon('kupon') ?> Voucher untukmu<?php if (count($tersedia) > 1): ?><span class="vc-geser<?= count($tersedia) <= 3 ? ' kes' : '' ?>">Geser ›</span><?php endif; ?></h3>
  <div class="tk-grid">
  <?php foreach ($tersedia as $v) View::partial('portal/_tiket', ['v' => $v, 'tombol' => $tombolKlaim($v), 'pop' => false, 'mini' => true]); ?>
  </div>
  <?php View::partial('portal/_tiket_sk', ['daftar' => $tersedia]); ?>
  <small class="muted">Setelah diklaim, voucher otomatis dipakai di invoice berikutnya. Yang tidak terpakai sampai tanggal berakhir akan hangus.</small>
</section></div>

<?php if ($popup): $v = $tersedia[0]; $kh = !empty($v['khusus']); ?>
<div class="p-modal kupon-pop" data-popup-portal="voucher<?= (int)$v['id'] ?>" hidden>
  <div class="kotak" role="dialog" aria-modal="true" aria-label="Ada voucher buat kamu">
    <button class="tutup" type="button" data-tutup-popup aria-label="Tutup">&times;</button>
    <div class="kp-kepala">
      <div class="kp-teks"><span class="kp-hore"><?= $kh ? 'Selamat! 🎉' : 'Hore! 🎉' ?></span><h3><?= $kh ? 'Hadiah khusus buat kamu' : 'Ada voucher buat kamu' ?></h3><p><?= $kh ? 'Terima kasih sudah jadi customer terbaik. Klaim, lalu otomatis terpakai di invoice berikutnya.' : 'Klaim sekarang, otomatis terpakai di invoice berikutnya.' ?></p></div>
      <div class="kp-mj" aria-hidden="true"><?= Kenji::gambar('belanja', 150) ?></div>
    </div>
    <div class="kp-isi">
      <?php View::partial('portal/_tiket', ['v' => $v, 'tombol' => '', 'pop' => true]); ?>
      <?= $tombolKlaim($v, 'Klaim voucher', 'kb-besar') ?>
      <button class="nanti" type="button" data-tutup-popup>Nanti saja</button>
    </div>
  </div>
</div>
<?php endif; ?>
