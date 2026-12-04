<?php
/**
 * Rincian satu invoice — tema SOFT CLARITY.
 * Isi: barang (termasuk kurang/kosong/takeout + catatan), pembayaran, ringkasan (subtotal, biaya tambahan,
 * diskon, tagihan sebelumnya, TOTAL, DIBAYAR, SISA), rekening, catatan admin, simpan gambar, PDF, kirim pesan.
 */
$bayar = $inv['payments'] ?? [];
$belumDibeli = 0;
foreach ($inv['orders'] as $o) if ((int)$o['takeout'] !== 1 && !Belanja::penuh($o) && !in_array((string)$o['status'], ['ada', 'kurang', 'kosong'], true)) $belumDibeli++;
$wa = Settings::get('wa_admin');
?>
<section class="phero"><div class="w"><div>
  <a class="kembali" href="<?= e(url('portal/invoices', ['cid' => $inv['customer_id']])) ?>"><?= Jr::ikon('kembali') ?> Invoice saya</a>
  <h1><?= e($inv['customer']['invoice_name'] ?? 'Invoice') ?></h1>
  <div class="chips tombol-atas">
    <details class="dl-menu"><summary><?= Jr::ikon('unduh') ?> Download Invoice</summary>
      <div class="dl-pil">
        <a href="<?= e(url('portal/gambar', ['id' => $inv['id']])) ?>"><?= Jr::ikon('gambar') ?> Sebagai gambar</a>
        <?php if ($inv['pdf_path'] && str_starts_with((string)$inv['pdf_path'], 'uploads/') && is_file(PUBLIC_PATH . '/' . $inv['pdf_path'])): ?>
          <a href="<?= e(Util::asset($inv['pdf_path'])) ?>" download><?= Jr::ikon('unduh') ?> Sebagai PDF</a><?php endif; ?>
      </div></details>
    <?php $chatOk = Chat::aktif() && PortalAkun::sesiSah((int)$inv['customer_id']); ?>
    <?php if ($chatOk): ?><button type="button" class="w1" data-chat-buka><?= Jr::ikon('chat') ?> Chat dengan <?= e(Chat::nama()) ?></button>
    <?php else: ?><button type="button" class="w1" data-buka-minta><?= Jr::ikon('kirim') ?> <?= e(Settings::get('portal_minta_tombol')) ?></button><?php endif; ?>
    <?php if ($wa): ?><a target="_blank" rel="noopener" href="<?= e(Util::waLink($wa, 'Halo admin, saya mau tanya invoice ' . $inv['number'])) ?>"><span style="color:#25A55F;display:flex;width:16px"><?= Jr::ikon('wa') ?></span> Tanya lewat WhatsApp</a><?php endif; ?>
  </div></div>
  <div class="kjwrap" aria-hidden="true"><?= Kenji::gambar((float)$inv['balance'] > 0.5 ? 'mikir' : 'hp', 200, '', true) ?></div></div></section>

<?php View::partial('portal/_voucher', ['c' => $inv['customer'], 'tersedia' => $voucher['tersedia'] ?? [], 'popup' => false, 'balik' => (int)$inv['id']]); ?>
<div class="w"><div class="pgrid">
  <div>
    <?php View::partial('portal/_inv', ['inv' => $inv, 'link' => false]); ?>
    <?php if ($inv['notes']): ?><p class="catatan"><b>Catatan admin:</b> <?= nl2br(e($inv['notes'])) ?></p><?php endif; ?>
    <?php View::partial('portal/_rincian_bayar', ['inv' => $inv, 'buktiDaftar' => $buktiDaftar, 'terbuka' => true]); ?>
    <?php View::partial('portal/_bukti', ['c' => $inv['customer'], 'invAktif' => (float)$inv['balance'] > 0.5 ? (int)$inv['id'] : 0,
        'daftarInv' => [$inv], 'nominal' => (float)$inv['balance'], 'daftar' => $buktiDaftar]); ?>
    <?php if (!$chatOk) View::partial('portal/_minta', ['c' => $inv['customer'], 'daftarInv' => $invLain, 'invAktif' => (int)$inv['id'], 'ringkas' => true]); ?>
  </div>
  <div class="samping"><?php View::partial('portal/_bayar', ['nominal' => (float)$inv['balance'], 'buktiCid' => (int)$inv['customer_id']]); ?>
    <?php View::partial('portal/_kurir', ['inv' => $inv]); ?></div>
</div></div>
<div style="height:30px"></div>
