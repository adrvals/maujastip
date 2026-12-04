<?php
/**
 * Kirim bukti transfer (v1.5.0): tombol-pemicu ada di kartu "Bayar sisa tagihan" (data-buka-bukti),
 * di sini modal formulirnya + daftar bukti yang sudah dikirim beserta statusnya.
 *   $c            customer
 *   $invAktif     id invoice yang dipilih awal (0 = tidak ada)
 *   $daftarInv    invoice milik customer (untuk pilihan)
 *   $nominal      sisa tagihan (isian awal)
 *   $daftar       bukti yang sudah dikirim (BuktiBayar::untukCustomer / untukInvoice)
 */
$invAktif = (int)($invAktif ?? 0);
$daftarInv = $daftarInv ?? [];
$daftar = $daftar ?? [];
$nominal = max(0, (float)($nominal ?? 0));
$belumLunas = array_values(array_filter($daftarInv, fn($i) => (float)($i['balance'] ?? 0) > 0.5));
?>
<?php /* v1.9.3: daftar bukti yang dikirim kini digabung ke "Rincian pembayaran masuk" (_rincian_bayar.php) */ ?>

<div class="p-modal" id="bukti-modal" hidden>
  <div class="kotak" role="dialog" aria-modal="true" aria-labelledby="bukti-judul">
    <button class="tutup" type="button" data-tutup-bukti aria-label="Tutup">&times;</button>
    <h3 id="bukti-judul">Kirim bukti transfer</h3>
    <p class="ket">Unggah screenshot / foto bukti transfermu. Admin akan mengecek, lalu tagihanmu diperbarui. Bukti hanya bisa dilihat admin.</p>
    <form method="post" action="<?= e(url('portal/bukti')) ?>" enctype="multipart/form-data" data-bukti-form>
      <?= Util::csrfField() ?>
      <input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
      <?php if (count($belumLunas) > 1 || (!$invAktif && $belumLunas)): ?>
      <div class="field"><label>Untuk invoice</label>
        <select name="invoice_id" aria-label="Untuk invoice"><?php foreach ($belumLunas as $i): ?>
          <option value="<?= (int)$i['id'] ?>" <?= $invAktif === (int)$i['id'] ? 'selected' : '' ?>><?= e($i['number']) ?> · sisa <?= rp($i['balance']) ?></option><?php endforeach; ?>
          <option value="0">— tidak tahu / DP awal —</option></select></div>
      <?php else: ?><input type="hidden" name="invoice_id" value="<?= $invAktif ?: (int)($belumLunas[0]['id'] ?? 0) ?>"><?php endif; ?>
      <div class="field"><label for="bk-nominal">Nominal yang ditransfer (Rp)</label>
        <input id="bk-nominal" type="text" name="amount" inputmode="numeric" required value="" placeholder="ketik sesuai bukti, mis. 250000" autocomplete="off">
        <?php if ($nominal > 0): ?><small class="muted">Sisa tagihan <?= rp($nominal) ?> — <a href="#" data-isi-nominal="<?= (int)round($nominal) ?>">pakai angka ini</a> kalau kamu melunasinya. Kalau transfermu beda, ketik angka yang tertulis di bukti.</small><?php endif; ?></div>
      <div class="field"><label for="bk-tgl">Tanggal transfer</label>
        <input id="bk-tgl" type="date" name="paid_date" required value="<?= e(Util::today()) ?>" max="<?= e(Util::today()) ?>"></div>
      <div class="field"><label for="bk-file">Foto / screenshot bukti</label>
        <input id="bk-file" type="file" name="bukti" accept="image/jpeg,image/png,image/webp" required data-kecilkan data-ocr-base="<?= e(Util::asset('assets/ocr/')) ?>">
        <small class="muted" data-bukti-info></small>
        <small class="muted" data-ocr-info hidden style="display:block;margin-top:4px"></small>
        <input type="hidden" name="ocr_amount" value=""><input type="hidden" name="ocr_conf" value=""></div>
      <div class="field"><label for="bk-nama">Nama pemilik rekening pengirim <span class="muted">(boleh dikosongkan)</span></label>
        <input id="bk-nama" type="text" name="sender_name" maxlength="190" placeholder="kalau beda dari namamu"></div>
      <div class="field"><label for="bk-cat">Catatan <span class="muted">(boleh dikosongkan)</span></label>
        <input id="bk-cat" type="text" name="note" maxlength="500"></div>
      <div class="row" style="gap:10px;margin-top:4px">
        <button class="btn u" type="submit" data-bukti-kirim><?= Jr::ikon('unggah') ?> Kirim bukti</button>
        <button class="btn p" type="button" data-tutup-bukti>Batal</button>
      </div>
    </form>
  </div>
</div>
