<?php /** $rows bukti, $status filter, $hitung jumlah per status, $metode daftar metode pembayaran. */ ?>
<div class="page-head">
  <h1>BUKTI BAYAR</h1>
  <span class="badge <?= $hitung['menunggu'] ? 'b-kuning' : 'b-hijau' ?>"><?= (int)$hitung['menunggu'] ?> menunggu dicek</span>
  <?php if (!empty($hitung['diakui'])): ?><span class="badge b-biru" title="Sudah di-Approved tapi pembayarannya belum dicatat"><?= (int)$hitung['diakui'] ?> Approved, belum dicatat</span><?php endif; ?>
  <a class="badge b-abu" href="<?= e(url('bank', ['status' => 'unmatched', 'direction' => 'CR'])) ?>"><?= (int)$mutasiBelumCocok ?> mutasi belum cocok</a>
</div>
<p class="muted" style="margin-top:-6px">Satu tempat untuk memeriksa bukti customer dan status mutasi. Kalau mutasi sudah dicocokkan menjadi pembayaran, tautkan bukti ke catatan itu—bukti tidak akan membuat pembayaran kedua.
  Import dan pengelolaan mutasi tetap tersedia di <a href="<?= e(url('bank')) ?>">Mutasi bank</a>.</p>
<div class="row" style="gap:8px;margin-bottom:12px;flex-wrap:wrap">
  <?php foreach (['menunggu' => 'Menunggu', 'diakui' => 'Approved', 'disetujui' => 'Pembayaran dicatat', 'ditolak' => 'Ditolak', 'semua' => 'Semua'] as $k => $l): ?>
    <a class="btn sm <?= $status === $k ? '' : 'ghost' ?>" href="<?= e(url('bukti', ['status' => $k, 'urut' => $urut, 'q' => $q] + (!empty($semuaTrip) ? ['trip' => 'semua'] : []))) ?>"><?= e($l) ?><?= isset($hitung[$k]) ? ' (' . (int)$hitung[$k] . ')' : '' ?></a>
  <?php endforeach; ?>
</div>
<p class="muted" style="margin:-4px 0 12px;font-size:.84rem"><b>Approved</b> = bukti sudah kamu lihat dan terima, <b>tanpa mencatat pembayaran</b> (tagihan customer tidak berubah). Customer melihat “Bukti diterima ✓”.
  Catat pembayarannya nanti dari kartu bukti, saat uangnya sudah terlihat di mutasi bank.</p>

<form method="get" class="cari-satu" data-noguard><input type="hidden" name="r" value="bukti"><input type="hidden" name="status" value="<?= e($status) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama customer, pengirim, atau nomor invoice…">
  <select name="trip" aria-label="Trip" onchange="this.form.submit()" title="Trip"><option value="">Trip yang dibuka</option><option value="semua" <?= !empty($semuaTrip) ? 'selected' : '' ?>>Semua trip</option></select>
  <select name="urut" aria-label="Urutkan" onchange="this.form.submit()" title="Urutkan">
    <?php foreach (BuktiBayar::URUT as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $urut === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
  </select>
  <button class="btn ghost" type="submit">Cari</button>
</form>

<?php if ($rows && $status === 'menunggu'): ?>
<form method="post" action="<?= e(url('bukti/akui')) ?>" id="f-bulk" class="row" style="gap:8px;margin-bottom:10px;align-items:center" data-noguard>
  <?= Util::csrfField() ?>
  <label class="chk"><input type="checkbox" id="pilih-semua-bukti"> Pilih semua di halaman ini</label>
  <button class="btn sm" type="submit" data-confirm="Approved semua bukti yang dicentang? Pembayaran TIDAK dicatat dan tagihan tidak berubah; customer hanya melihat “Bukti diterima ✓”.">✓ Approved yang dicentang</button>
</form>
<?php endif; ?>
<?php if (!$rows): ?>
  <div class="card"><div class="bd"><div class="empty"><div class="big">🧾</div><p><?= $status === 'menunggu' ? 'Tidak ada bukti yang menunggu. Semua beres 🎉' : 'Belum ada data.' ?></p></div></div></div>
<?php endif; ?>

<?php foreach ($rows as $r): $bisa = in_array($r['status'], ['menunggu', 'diakui'], true); $tungguPenuh = $r['status'] === 'menunggu'; ?>
<div class="card bukti-kartu" style="margin-bottom:14px"><div class="bd">
  <div class="bukti-grid">
    <a class="bukti-foto" href="<?= e(url('bukti/berkas', ['id' => $r['id']])) ?>" target="_blank" rel="noopener" title="Buka gambar penuh">
      <img src="<?= e(url('bukti/berkas', ['id' => $r['id']])) ?>" alt="Bukti transfer" loading="lazy"></a>
    <div class="bukti-info">
      <div class="row" style="gap:8px;flex-wrap:wrap;align-items:center">
        <?php if ($tungguPenuh): ?><input type="checkbox" form="f-bulk" name="ids[]" value="<?= (int)$r['id'] ?>" class="pilih-bukti" aria-label="Pilih bukti #<?= (int)$r['id'] ?>"><?php endif; ?>
        <a href="<?= e(url('customers/view', ['id' => $r['customer_id']])) ?>"><b><?= e($r['invoice_name'] ?: 'Customer #' . $r['customer_id']) ?></b></a>
        <span class="badge <?= $r['status'] === 'menunggu' ? 'b-kuning' : ($r['status'] === 'disetujui' ? 'b-hijau' : ($r['status'] === 'diakui' ? 'b-biru' : 'b-merah')) ?>"><?= e(BuktiBayar::STATUS[$r['status']] ?? $r['status']) ?></span>
        <?php if ($r['kembar']): ?><span class="badge b-merah" title="Berkas yang sama persis sudah pernah dikirim">⚠ berkas kembar</span><?php endif; ?>
      </div>
      <div class="bukti-angka"><b><?= rp($r['amount']) ?></b> <span class="badge b-abu" title="Angka ini diketik sendiri oleh customer. Cocokkan dengan gambar bukti dan mutasi bank.">diketik customer</span>
        <?php if (($r['banding'] ?? '') === 'cocok'): ?><span class="badge b-hijau" title="Nominal yang terbaca dari gambar (di browser customer) sama dengan yang diketik">✓ cocok dengan gambar</span>
        <?php elseif (($r['banding'] ?? '') === 'beda'): ?><span class="badge b-merah" title="Terbaca dari gambar: <?= rp($r['ocr_amount']) ?> — cek gambarnya">⚠ gambar terbaca <?= rp($r['ocr_amount']) ?></span>
        <?php else: ?><span class="badge b-abu" title="Nominal tidak terbaca otomatis dari gambar — cek manual">gambar tidak terbaca otomatis</span><?php endif; ?>
        <span class="muted">· transfer <?= e(Util::fmtDate($r['paid_date'])) ?> · dikirim <?= e(Util::fmtDateTime($r['created_at'])) ?></span></div>
      <dl class="kv" style="margin:6px 0">
        <dt>Invoice</dt><dd><?php if ($r['invoice_id']): ?><a href="<?= e(url('invoices/view', ['id' => $r['invoice_id']])) ?>" class="mono"><?= e($r['invoice_number']) ?></a>
          · total <?= rp($r['invoice_total']) ?> · sisa <b><?= rp($r['invoice_balance']) ?></b><?php else: ?><span class="muted">tidak dipilih (jadi saldo / DP)</span><?php endif; ?></dd>
        <?php if ($r['sender_name']): ?><dt>Nama pengirim</dt><dd><?= e($r['sender_name']) ?></dd><?php endif; ?>
        <?php if ($r['note']): ?><dt>Catatan</dt><dd><?= nl2br(e($r['note'])) ?></dd><?php endif; ?>
        <?php if ($r['status'] === 'ditolak'): ?><dt>Alasan ditolak</dt><dd><?= e($r['reject_reason']) ?></dd><?php endif; ?>
        <?php if (!$bisa && $r['reviewed_by']): ?><dt>Diproses</dt><dd><?= e($r['reviewed_by']) ?> · <?= e(Util::fmtDateTime($r['reviewed_at'])) ?></dd><?php endif; ?>
      </dl>
      <?php if ($r['kembar']): ?><p class="kecil" style="color:var(--merah)">Berkas sama dengan bukti: <?php foreach ($r['kembar'] as $k): ?>#<?= (int)$k['id'] ?> (<?= e($k['invoice_name']) ?>, <?= e(BuktiBayar::STATUS[$k['status']] ?? $k['status']) ?>) <?php endforeach; ?>— periksa dulu sebelum menerima.</p><?php endif; ?>

      <?php if ($bisa && !empty($r['pembayaran_cocok'])): ?>
      <div class="alert alert-info" style="margin:10px 0">
        <b>Pembayaran sudah dicatat dari mutasi bank.</b> Periksa mutasi dan bukti, lalu tautkan jika ini transfer yang sama:
        <?php foreach ($r['pembayaran_cocok'] as $m): $mirip = (float)($m['mirip'] ?? 0); ?>
          <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px">
            <span><?= e(Util::fmtDate($m['tx_date'])) ?> · <?= rp($m['existing_payment_amount']) ?> · <b><?= e($m['sender_name'] ?: mb_substr((string)$m['description'], 0, 50)) ?></b>
              <?php if (!empty($m['existing_invoice_number'])): ?>· invoice <?= e($m['existing_invoice_number']) ?><?php endif; ?>
              <?php if ($mirip >= 60): ?><span class="badge b-hijau">nama mirip <?= (int)round($mirip) ?>%</span><?php else: ?><span class="badge b-kuning">pastikan pengirim</span><?php endif; ?>
            </span>
            <?php if (empty($m['existing_invoice_matches'])): ?>
              <span class="badge b-merah">alokasi invoice berbeda — periksa sebelum tindakan</span>
            <?php elseif (!empty($m['existing_proof_id'])): ?>
              <span class="badge b-abu">sudah ditautkan ke bukti #<?= (int)$m['existing_proof_id'] ?></span>
            <?php else: ?>
              <form method="post" action="<?= e(url('bukti/tautkan')) ?>" data-konfirmasi="Tautkan bukti ini ke pembayaran #<?= (int)$m['existing_payment_id'] ?>? Pembayaran tidak akan dicatat ulang.">
                <?= Util::csrfField() ?>
                <input type="hidden" name="proof_id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="payment_id" value="<?= (int)$m['existing_payment_id'] ?>">
                <button class="btn sm" type="submit">Tautkan ke pembayaran #<?= (int)$m['existing_payment_id'] ?></button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($r['status'] === 'disetujui' && !empty($r['pembayaran'])): ?>
      <p class="kecil"><b>Pembayaran terkait:</b> #<?= (int)$r['pembayaran']['id'] ?> · <?= rp($r['pembayaran']['amount']) ?>
        <?php if (!empty($r['pembayaran']['bank_tx_id'])): ?>· sudah ditautkan ke mutasi bank<?php else: ?>· belum ditautkan ke mutasi bank<?php endif; ?>
      </p>
      <?php endif; ?>

      <?php if ($bisa): ?>
      <div class="bukti-aksi">
        <form method="post" action="<?= e(url('bukti/setujui')) ?>" class="bukti-setuju"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <div class="grid g3" style="gap:8px">
            <div class="field"><label>Nominal diterima <span class="muted">(cek di gambar &amp; mutasi)</span></label><input type="number" name="amount" min="1" step="1" value="<?= (int)round((float)$r['amount']) ?>" required></div>
            <div class="field"><label>Tanggal bayar</label><input type="date" name="paid_at" value="<?= e($r['paid_date']) ?>" required></div>
            <div class="field"><label>Metode</label><select name="method"><?php foreach ($metode as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select></div>
          </div>
          <?php if ($r['mutasi_baru']): ?>
          <div class="field"><label>Cocokkan dengan mutasi yang belum dicatat <span class="muted">(konfirmasi pengirim sebelum memilih)</span></label>
            <?php foreach ($r['mutasi_baru'] as $m): $mirip = (float)($m['mirip'] ?? 0); ?>
              <label class="chk"><input type="radio" name="bank_tx_id" value="<?= (int)$m['id'] ?>" required>
                <span><?= e(Util::fmtDate($m['tx_date'])) ?> · <?= rp($m['amount']) ?> · <b><?= e($m['sender_name'] ?: mb_substr((string)$m['description'], 0, 50)) ?></b>
                <?= $mirip >= 60 ? '<span class="badge b-hijau">nama mirip ' . (int)round($mirip) . '%</span>' : '<span class="badge b-kuning">nama berbeda — pastikan ini uang customer ini</span>' ?></span></label>
            <?php endforeach; ?>
            <label class="chk"><input type="radio" name="bank_tx_id" value="0" required> Tidak ada yang cocok / mutasi belum diimpor</label>
          </div>
          <?php else: ?>
          <input type="hidden" name="bank_tx_id" value="0">
          <p class="kecil muted" style="margin:6px 0">Belum ada mutasi bank masuk yang belum dicatat dengan nominal ini.</p>
          <?php endif; ?>
          <?php if (!empty($r['pembayaran_cocok'])): ?>
          <label class="chk" style="margin:8px 0"><input type="checkbox" name="konfirmasi_pembayaran_baru" value="1" required>
            Saya sudah memastikan pembayaran di atas berasal dari transfer yang berbeda; catat pembayaran baru.</label>
          <?php endif; ?>
          <button class="btn" type="submit">✓ Terima &amp; catat pembayaran</button>
        </form>
        <?php if ($tungguPenuh): ?>
        <form method="post" action="<?= e(url('bukti/akui')) ?>" style="margin-top:8px" data-noguard><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button class="btn sm ghost" type="submit" title="Bukti diterima & dilihat customer, tanpa mencatat pembayaran">✓ Approved saja (belum catat pembayaran)</button></form>
        <?php endif; ?>
        <details style="margin-top:8px"><summary class="btn sm ghost" style="display:inline-block">✗ Tolak…</summary>
          <form method="post" action="<?= e(url('bukti/tolak')) ?>" style="margin-top:8px"><?= Util::csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <div class="field"><label>Alasan (dibaca customer)</label><input type="text" name="alasan" required maxlength="500" placeholder="mis. Gambar buram / nominal tidak sesuai / belum masuk ke rekening"></div>
            <button class="btn sm danger" type="submit">Tolak bukti</button></form></details>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div></div>
<?php endforeach; ?>

<script>
(function () {
  var all = document.getElementById('pilih-semua-bukti'); if (!all) return;
  all.addEventListener('change', function () { document.querySelectorAll('.pilih-bukti').forEach(function (c) { c.checked = all.checked; }); });
})();
</script>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="pager">
  <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
    <?php if ($i === $page): ?><span class="now"><?= $i ?></span><?php else: ?>
    <a href="<?= e(url('bukti', ['status' => $status, 'urut' => $urut, 'q' => $q, 'page' => $i] + (!empty($semuaTrip) ? ['trip' => 'semua'] : []))) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?><span class="muted">dari <?= $pages ?> halaman · <?= (int)$total ?> bukti</span>
</div><?php endif; ?>
