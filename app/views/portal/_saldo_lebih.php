<?php
/**
 * Komponen Saldo Lebih Bayar Customer (v44 — Clean UI/UX):
 *  - Tombol Utama (Besar & Hijau): "Jadikan Saldo Batch Selanjutnya (Nama Batch)"
 *  - Tombol Kedua (Standar & Tanpa Warna): "Minta refund ke rekening" -> buka kotak Bank, No. Rekening, Atas Nama
 *  - Otomatis kirim data rekening ke Chat MinJi + sediakan tombol 1-klik ke WhatsApp Admin dengan nomor rekening terisi otomatis.
 *
 * Variabel:
 *  - $c          : array data customer
 *  - $saldoTotal : float nominal saldo lebih bayar
 *  - $asalHalaman: 'invoices' | 'akun'
 */
$cid = (int)($c['id'] ?? 0);
$saldoTotal = (float)($saldoTotal ?? 0);
if ($saldoTotal <= 0.5 || $cid <= 0) return;

$asalHalaman = $asalHalaman ?? 'akun';
$namaBatch = PortalAkun::namaBatchSelanjutnya($cid);
$opsi = PortalAkun::infoPilihanSaldo($cid);
$waAdmin = Settings::get('wa_admin');
$pilihanAktif = (string)($opsi['pilihan'] ?? '');
$namaDefault = trim((string)(($opsi['atas_nama'] ?? '') ?: (($c['real_name'] ?? '') ?: ($c['invoice_name'] ?? ''))));
$bukaFormRefund = isset($_GET['buka_refund']) && $_GET['buka_refund'] === '1';

$waPesanRefund = '';
if ($waAdmin && !empty($opsi['norek'])) {
    $waPesanRefund = 'Halo Admin, saya ' . $c['invoice_name'] . ' mau konfirmasi refund Saldo Lebih Bayar sebesar ' . rp($saldoTotal)
        . " ke rekening:\n- Bank: " . $opsi['bank']
        . "\n- No. Rek: " . $opsi['norek']
        . "\n- Atas Nama: " . $opsi['atas_nama']
        . "\nTerima kasih 🙏";
}
?>
<?php $tanpaHeaderNominal = !empty($tanpaHeaderNominal); ?>
<div class="<?= $tanpaHeaderNominal ? 'slb-card slb-inline' : 'kartu slb-card' ?>" id="saldo-lebih" data-slb-wrap>
  <?php if (!$tanpaHeaderNominal): ?>
  <div class="slb-top">
    <div class="slb-title-group">
      <span class="slb-badge">💰 Saldo Lebih Bayar</span>
      <div class="slb-amount"><?= rp($saldoTotal) ?></div>
    </div>
    <?php if ($pilihanAktif === 'lanjut'): ?>
      <span class="slb-status-pill ok">✓ Disimpan ke <?= e($opsi['batch'] ?: $namaBatch) ?></span>
    <?php elseif ($pilihanAktif === 'refund' && !empty($opsi['norek'])): ?>
      <span class="slb-status-pill netral">⏳ Pengajuan Refund</span>
    <?php endif; ?>
  </div>
  <p class="slb-desc">Otomatis memotong tagihan berikutnya, atau pilih opsi:</p>
  <?php endif; ?>

  <!-- TOMBOL UTAMA: BESAR & HIJAU -->
  <form method="post" action="<?= e(url('portal/akun')) ?>" class="slb-form-lanjut">
    <?= Util::csrfField() ?>
    <input type="hidden" name="cid" value="<?= $cid ?>">
    <input type="hidden" name="aksi" value="saldo_lanjut">
    <input type="hidden" name="balik" value="<?= e($asalHalaman) ?>">
    <button type="submit" class="slb-btn-hijau <?= $pilihanAktif === 'lanjut' ? 'is-selected' : '' ?>">
      <span class="slb-btn-main"><?= $pilihanAktif === 'lanjut' ? '✓ TERSIMPAN UNTUK BATCH SELANJUTNYA' : '🛍️ JADIKAN SALDO BATCH SELANJUTNYA' ?></span>
      <span class="slb-btn-sub">(<?= e($namaBatch) ?>)</span>
    </button>
  </form>

  <!-- INFO REKENING BILA SUDAH AJUKAN REFUND -->
  <?php if ($pilihanAktif === 'refund' && !empty($opsi['norek'])): ?>
    <div class="slb-rek-saved">
      <div class="slb-rek-info">
        <b>Rekening Refund Terkirim ke <?= e(Chat::nama()) ?>:</b>
        <span><?= e($opsi['bank']) ?> · <b class="mono"><?= e($opsi['norek']) ?></b> a.n. <?= e($opsi['atas_nama']) ?></span>
      </div>
      <?php if ($waAdmin && $waPesanRefund !== ''): ?>
        <a class="slb-wa-btn" target="_blank" rel="noopener" href="<?= e(Util::waLink($waAdmin, $waPesanRefund)) ?>">
          📲 Konfirmasi ke WA Admin (Norek Otomatis) →
        </a>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- TOMBOL KEDUA: STANDAR & TANPA WARNA -->
  <div class="slb-refund-trigger-wrap">
    <button type="button" class="slb-btn-refund-polos" data-slb-toggle>
      <?= ($pilihanAktif === 'refund' && !empty($opsi['norek'])) ? 'Ubah nomor rekening refund' : 'Minta refund ke rekening' ?>
    </button>
  </div>

  <!-- KOTAK INPUT REKENING & PENERIMA (MUNCUL SAAT DIKLIK) -->
  <form method="post" action="<?= e(url('portal/akun')) ?>" class="slb-refund-box" data-slb-box <?= $bukaFormRefund ? '' : 'hidden' ?>>
    <?= Util::csrfField() ?>
    <input type="hidden" name="cid" value="<?= $cid ?>">
    <input type="hidden" name="aksi" value="saldo_refund">
    <input type="hidden" name="balik" value="<?= e($asalHalaman) ?>">
    <div class="slb-refund-head">
      <b>Data Rekening Penerima Refund</b>
      <small>Otomatis dikirim ke pesan <?= e(Chat::nama()) ?> &amp; siap diteruskan ke WA Admin.</small>
    </div>
    <div class="slb-refund-grid">
      <div>
        <label>Nama Bank / E-Wallet *</label>
        <input type="text" name="bank" required maxlength="60" placeholder="Contoh: BCA / Mandiri" value="<?= e($opsi['bank'] ?? '') ?>">
      </div>
      <div>
        <label>Nomor Rekening *</label>
        <input type="text" name="norek" required maxlength="50" inputmode="numeric" placeholder="Ketik nomor rekening" value="<?= e($opsi['norek'] ?? '') ?>">
      </div>
      <div class="slb-col-full">
        <label>Nama Penerima (Atas Nama) *</label>
        <input type="text" name="atas_nama" required maxlength="120" placeholder="Nama lengkap sesuai rekening" value="<?= e($namaDefault) ?>">
      </div>
    </div>
    <div class="slb-refund-actions">
      <button type="button" class="slb-btn-batal" data-slb-batal>Batal</button>
      <button type="submit" class="slb-btn-kirim-rek">Simpan &amp; Kirim Rekening</button>
    </div>
  </form>
</div>
<script>
(function(){
  if (window._mjiSlbInit) return;
  window._mjiSlbInit = true;
  document.addEventListener('click', function(ev) {
    var btn = ev.target.closest('[data-slb-toggle]');
    if (btn) {
      ev.preventDefault();
      var wrap = btn.closest('[data-slb-wrap]');
      var box = wrap ? wrap.querySelector('[data-slb-box]') : null;
      if (!box) return;
      box.hidden = !box.hidden;
      if (!box.hidden) {
        var inp = box.querySelector('input[name="bank"]');
        if (inp) inp.focus();
      }
      return;
    }
    var btl = ev.target.closest('[data-slb-batal]');
    if (btl) {
      ev.preventDefault();
      var wrap2 = btl.closest('[data-slb-wrap]');
      var box2 = wrap2 ? wrap2.querySelector('[data-slb-box]') : null;
      if (box2) box2.hidden = true;
    }
  });
})();
</script>
