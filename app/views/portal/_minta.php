<?php
/**
 * Tombol + pop-up "minta admin segera merespon".
 *
 * Dipakai bersama oleh dua halaman portal: daftar invoice dan halaman invoice itu sendiri.
 * Disatukan di sini supaya tulisan, pilihan keperluan, dan aturan anti-spamnya persis sama
 * di kedua tempat — customer tidak perlu belajar dua cara yang berbeda.
 *
 * Variabel yang diharapkan:
 *   $c            array customer (wajib)
 *   $daftarInv    array invoice untuk pilihan "invoice yang dimaksud" (boleh kosong)
 *   $invAktif     int  id invoice yang sedang dibuka — dipilih otomatis (boleh 0)
 *   $ringkas      bool tampilan ringkas (dipakai di halaman invoice, tanpa kartu besar)
 */
$daftarInv = $daftarInv ?? [];
$invAktif  = (int)($invAktif ?? 0);
$ringkas   = !empty($ringkas);
?>
<?php if ($ringkas): ?>
  <div class="kartu minta"><div><b><?= e(Settings::get('portal_minta_judul')) ?></b><small><?= e(Settings::get('portal_minta_teks')) ?></small></div>
    <button class="btn u k" type="button" data-buka-minta><?= Jr::ikon('kirim') ?> <?= e(Settings::get('portal_minta_tombol')) ?></button></div>
<?php else: ?>
  <div class="kartu minta besar"><div class="kop"><span class="ik3d" style="background:radial-gradient(circle at 35% 30%,#fff,#FFEDE2 70%);color:#E0703F"><?= Jr::ikon('kirim') ?></span>
    <div><h3><?= e(Settings::get('portal_minta_judul')) ?></h3><p><?= e(Settings::get('portal_minta_teks')) ?></p></div></div>
    <button class="btn u" type="button" data-buka-minta><?= Jr::ikon('kirim') ?> <?= e(Settings::get('portal_minta_tombol')) ?></button></div>
<?php endif; ?>

<div class="p-modal" id="minta-respon" hidden>
  <div class="kotak" role="dialog" aria-modal="true" aria-labelledby="minta-judul">
    <button class="tutup" type="button" data-tutup-minta aria-label="Tutup">&times;</button>
    <h3 id="minta-judul"><?= e(Settings::get('portal_minta_judul')) ?></h3>
    <p class="ket"><?= e(Settings::get('portal_minta_modal_ket')) ?></p>
    <form method="post" action="<?= e(url('portal/notify')) ?>">
      <?= Util::csrfField() ?>
      <input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
      <div class="field"><label>Keperluan</label>
        <select name="kind" aria-label="Keperluan">
          <?php foreach (Inbox::jenisPortal() as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Invoice yang dimaksud <span class="muted">(boleh dikosongkan)</span></label>
        <select name="invoice_id" aria-label="Invoice yang dimaksud">
          <?php /* Kalau pop-up dibuka dari halaman sebuah invoice, invoice itu sudah terpilih —
                   customer tidak perlu mencarinya lagi di daftar. */ ?>
          <option value="0" <?= $invAktif ? '' : 'selected' ?>>— semua / belum tentu —</option>
          <?php foreach ($daftarInv as $i): ?>
            <option value="<?= (int)$i['id'] ?>" <?= $invAktif === (int)$i['id'] ? 'selected' : '' ?>>
              <?= e($i['number']) ?> · <?= rp($i['total']) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label>Pesan buat admin</label>
        <textarea name="message" rows="4" maxlength="1000" aria-label="Pesan buat admin"
                  placeholder="<?= e(Settings::get('portal_minta_placeholder')) ?>"></textarea></div>
      <div class="row" style="gap:10px;margin-top:4px">
        <button class="btn u" type="submit"><?= Jr::ikon('kirim') ?> Kirim ke admin</button>
        <button class="btn p" type="button" data-tutup-minta>Batal</button>
      </div>
      <p class="ket" style="font-size:.8rem;margin:12px 0 0"><?= e(Settings::get('portal_minta_catatan')) ?></p>
    </form>
  </div>
</div>
