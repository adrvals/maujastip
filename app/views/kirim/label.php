<?php /** v30 #26 · diperbarui v31 Label QR 40×30 mm (mendukung Multi-Koli / Split Metode & Multi-Alamat). $rows, $filter */ ?>
<div class="page-head"><h1>🏷️ Label QR paket</h1>
  <a class="btn primary" href="<?= e(url('kirim/mode')) ?>">📷 Buka Mode Kirim</a></div>
<?php View::partial('kirim/_tab', ['tab' => 'label']); ?>

<div class="card">
  <div class="hd"><h3>Cetak label 40 × 30 mm</h3><span class="muted kecil">XPrinter XP-420B · otomatis mencetak multi-label bila 1 invoice dipecah ke beberapa pengiriman/alamat</span></div>
  <div class="bd">
    <nav class="seg-filter" aria-label="Filter">
      <?php foreach (['belum_kirim' => 'Belum dikirim', 'belum_cetak' => 'Belum pernah dicetak', 'semua' => 'Semua (trip ini)'] as $k => $l): ?>
        <a class="<?= $filter === $k ? 'aktif' : '' ?>" href="<?= e(url('kirim/label', ['filter' => $k])) ?>"><?= e($l) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="label-uji">
      <a class="btn ghost" target="_blank" rel="noopener" href="<?= e(url('kirim/label_cetak', ['tes' => '1'])) ?>">🧪 Tes cetak (1 label + garis tepi)</a>
      <a class="btn ghost" target="_blank" rel="noopener" href="<?= e(url('kirim/label_pdf', ['tes' => '1', 'id' => (string)($rows[0]['id'] ?? '')])) ?>">🧪 Tes PDF</a>
      <span class="muted kecil">Garis tepi harus pas di pinggir stiker. Kalau 1 invoice punya > 1 pengiriman (mis. CO Shopee + J&amp;T atau 2 alamat), otomatis tercetak 1 stiker QR per paket (Koli 1/2, Koli 2/2).</span>
    </div>
  </div>
</div>

<form method="post" class="card" data-label-form target="_blank">
  <?= Util::csrfField() ?>
  <div class="hd"><h3><?= count($rows) ?> invoice</h3>
    <label class="chk"><input type="checkbox" data-pilih-semua checked> Pilih semua</label></div>
  <div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl">
    <thead><tr><th class="mid"></th><th>Customer</th><th>Invoice</th><th>Cara kirim &amp; Koli</th><th class="mid">Label</th><th></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="6" class="empty">Tidak ada invoice pada filter ini.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
      $slots = $slotsMap[(int)$r['id']] ?? KirimRepo::daftarSlot((int)$r['id']);
      $jmlKoli = max(1, count($slots));
    ?>
      <tr><td class="mid"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" checked aria-label="Pilih <?= e($r['invoice_name']) ?>"></td>
        <td><b><?= e($r['invoice_name']) ?></b></td>
        <td class="mono"><a href="<?= e(url('invoices/view', ['id' => (int)$r['id']])) ?>"><?= e($r['number']) ?></a><?= !empty($r['shipped_at']) ? ' <span class="badge b-hijau">dikirim</span>' : '' ?></td>
        <td>
          <?= e(KirimRepo::label((string)$r['ship_method'], (string)($r['ship_note'] ?? '')) ?: '—') ?>
          <?php if ($jmlKoli > 1): ?>
            <span class="badge b-oranye" title="Otomatis mencetak <?= $jmlKoli ?> stiker QR terpisah per paket">📦 <?= $jmlKoli ?> Koli / Split</span>
          <?php endif; ?>
        </td>
        <td class="mid"><?= !empty($r['label_at']) ? '<span class="badge b-biru" title="' . e(Util::fmtDateTime($r['label_at'])) . '">✓ dicetak</span>' : '<span class="muted kecil">belum</span>' ?></td>
        <td class="nowrap">
          <?php if ($jmlKoli <= 1): ?>
            <a class="btn sm ghost" target="_blank" rel="noopener" href="<?= e(url('kirim/label_png', ['id' => (int)$r['id']])) ?>" title="Gambar PNG 320×240">PNG</a>
          <?php else: ?>
            <?php foreach ($slots as $idxS => $sl): ?>
              <a class="btn sm ghost" target="_blank" rel="noopener" href="<?= e(url('kirim/label_png', ['id' => (int)$r['id'], 'slot' => $sl['slot']])) ?>" title="PNG Koli <?= $idxS + 1 ?> (<?= e($sl['label']) ?>)">PNG <?= $idxS + 1 ?>/<?= $jmlKoli ?></a>
            <?php endforeach; ?>
          <?php endif; ?>
        </td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
  <div class="ft label-aksi">
    <button class="btn primary" type="submit" formaction="<?= e(url('kirim/label_cetak', ['tandai' => '1', 'otomatis' => '1'])) ?>">🖨️ Cetak dari browser</button>
    <button class="btn" type="submit" formaction="<?= e(url('kirim/label_pdf')) ?>">📄 PDF 40×30 mm</button>
    <button class="btn ghost" type="submit" formaction="<?= e(url('kirim/label_pdf', ['unduh' => '1'])) ?>">⬇️ Unduh PDF</button>
    <span class="muted kecil" data-jumlah-pilih></span>
  </div>
</form>

<details class="card panduan-mac">
  <summary class="hd"><h3>📘 Panduan printer XP-420B di MacBook (USB)</h3></summary>
  <div class="bd">
    <ol>
      <li><b>Pasang driver.</b> Unduh driver macOS untuk <b>XP-420B</b> dari situs resmi XPrinter (menu Download → Driver → Mac), buka file .pkg lalu ikuti langkahnya. Colokkan kabel USB printer &amp; nyalakan.</li>
      <li><b>Tambahkan printer.</b> System Settings → <b>Printers &amp; Scanners</b> → <b>Add Printer…</b> → pilih <b>XP-420B</b> (USB) → di "Use", pilih driver <b>XP-420B</b> (bukan "Generic") → Add.</li>
      <li><b>Pasang stiker 40 × 30 mm</b> (sisi mengkilap menghadap atas). Kalibrasi sensor celah: printer menyala, <b>tekan &amp; tahan tombol FEED</b> sampai lampu berkedip lalu lepas — printer mengeluarkan beberapa stiker dan berhenti tepat di awal stiker.</li>
      <li><b>Buat ukuran kertas.</b> Saat mencetak pertama kali: Paper Size → <b>Manage Custom Sizes…</b> → tombol <b>+</b> → nama "Label 40x30", Width <b>40 mm</b>, Height <b>30 mm</b>, Non-Printable Area: <b>User defined</b> semua <b>0</b> → OK.</li>
      <li><b>Tes cetak.</b> Klik <b>🧪 Tes cetak</b> di atas → Cetak sekarang → pilih XP-420B, ukuran "Label 40x30", <b>Margins: None</b>, <b>Scale 100%</b>, matikan <b>Headers and footers</b>. Garis tepi harus mengikuti pinggir stiker.</li>
      <li><b>Kalau bergeser / terpotong:</b> ulangi kalibrasi FEED (langkah 3), pastikan ukuran kertas 40×30 (bukan A4), dan skala 100%. Kalau dari browser tetap bergeser, pakai <b>📄 PDF 40×30 mm</b> lalu cetak dari aplikasi <b>Preview</b>.</li>
      <li><b>Tes baca QR:</b> buka Mode Kirim di HP lalu pindai label hasil cetak — kartu paketnya harus langsung muncul.</li>
    </ol>
  </div>
</details>
<script>
(function () {
  var f = document.querySelector('[data-label-form]'); if (!f) return;
  var semua = f.querySelector('[data-pilih-semua]'), info = f.querySelector('[data-jumlah-pilih]');
  function hitung() { var n = f.querySelectorAll('input[name="ids[]"]:checked').length; info.textContent = n + ' invoice dipilih'; f.querySelectorAll('.label-aksi button').forEach(function (b) { b.disabled = n === 0; }); }
  semua.addEventListener('change', function () { f.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = semua.checked; }); hitung(); });
  f.addEventListener('change', function (e) { if (e.target.name === 'ids[]') hitung(); });
  var gabung = document.createElement('input'); gabung.type = 'hidden'; gabung.name = 'id'; f.appendChild(gabung);
  f.addEventListener('submit', function () {
    var cek = f.querySelectorAll('input[name="ids[]"]');
    gabung.value = Array.prototype.filter.call(cek, function (c) { return c.checked; }).map(function (c) { return c.value; }).join(',');
    cek.forEach(function (c) { c.removeAttribute('name'); c.setAttribute('data-nama', 'ids[]'); });
    setTimeout(function () { f.querySelectorAll('[data-nama]').forEach(function (c) { c.name = c.getAttribute('data-nama'); c.removeAttribute('data-nama'); }); delete f.dataset.sent; }, 0);
  });
  hitung();
})();
</script>
