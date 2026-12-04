<div class="page-head"><h1>Catat Pembayaran</h1>
  <a class="btn ghost" href="<?= e($inv ? url('invoices/view', ['id' => $inv['id']]) : url('payments')) ?>">← Kembali</a></div>
<form method="post" class="card"><?= Util::csrfField() ?>
  <div class="bd">
    <?php if ($inv): ?>
      <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
      <input type="hidden" name="customer_id" value="<?= (int)$inv['customer_id'] ?>">
      <div class="alert alert-info">Invoice <b><?= e($inv['number']) ?></b> · total <?= rp($inv['total']) ?> · sisa <?= rp($inv['balance']) ?></div>
    <?php else: ?>
      <div class="field"><label>Customer *</label>
        <input type="search" class="cust-filter" placeholder="ketik untuk menyaring…">
        <select name="customer_id" class="cust-select" required>
          <option value="">— pilih customer —</option>
          <?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['invoice_name']) ?> · <?= e($c['code']) ?></option><?php endforeach; ?>
        </select></div>
      <?php /* Uang masuk selalu untuk membayar sebuah invoice, jadi kolom ini wajib.
               Daftarnya terisi otomatis begitu customer dipilih. */ ?>
      <div class="field"><label>Invoice yang dibayar *</label>
        <select name="invoice_id" class="inv-select" required>
          <option value="">— pilih customer dulu —</option></select>
        <small class="muted">Belum ada invoicenya? Buat dulu di halaman <a href="<?= e(url('invoices')) ?>">Invoice</a>,
          supaya pembayaran ini tidak menggantung tanpa tagihan.</small></div>
    <?php endif; ?>
    <div class="grid g3">
      <div class="field"><label>Nominal *</label><input type="text" name="amount" class="rupiah" required></div>
      <div class="field"><label>Jenis</label><select name="kind">
        <?php foreach (PaymentRepo::jenisInput() as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Tanggal</label><input type="date" name="paid_at" value="<?= e(Util::today()) ?>"></div>
    </div>
    <div class="grid g2">
      <?php /* Metode dipilih dari daftar supaya penulisannya seragam — laporan per metode
               jadi bisa dijumlahkan dengan benar. Daftarnya diatur di Pengaturan. */ ?>
      <div class="field"><label>Metode pembayaran</label>
        <select name="method" class="metode-select">
          <?php foreach ($metode as $m): ?><option value="<?= e($m) ?>"><?= e($m) ?></option><?php endforeach; ?>
          <option value="__lain">Lainnya (tulis sendiri)…</option>
        </select>
        <input type="text" name="method_lain" class="metode-lain" placeholder="Tulis nama metode" hidden></div>
      <div class="field"><label>Nama pengirim</label><input type="text" name="sender_name"></div>
    </div>
    <label class="chk"><input type="checkbox" name="save_alias" value="1"> Simpan nama pengirim sebagai alias pembayaran customer</label>
    <div class="field" style="margin-top:10px"><label>Catatan</label><input type="text" name="note"></div>
  </div>
  <div class="ft"><button class="btn" type="submit" data-tahan title="Simpan pembayaran">Simpan Pembayaran <small>(tahan)</small></button></div>
</form>
<script>
document.addEventListener('input', function (e) {
  if (!e.target.classList.contains('cust-filter')) return;
  var sel = document.querySelector('.cust-select'), q = e.target.value.toLowerCase();
  Array.prototype.forEach.call(sel.options, function (o) { if (o.value) o.hidden = q && o.textContent.toLowerCase().indexOf(q) === -1; });
});
/* "Lainnya" membuka kotak isian bebas, lalu isinya dipakai sebagai nama metode. */
document.addEventListener('change', function (e) {
  if (!e.target.classList.contains('metode-select')) return;
  var lain = document.querySelector('.metode-lain');
  if (!lain) return;
  lain.hidden = e.target.value !== '__lain';
  if (!lain.hidden) lain.focus();
});
document.addEventListener('submit', function (e) {
  var sel = e.target.querySelector('.metode-select'), lain = e.target.querySelector('.metode-lain');
  if (sel && lain && sel.value === '__lain') {
    if (!lain.value.trim()) { e.preventDefault(); alert('Tulis dulu nama metode pembayarannya.'); lain.focus(); return; }
    sel.value = lain.value.trim();
    var opt = document.createElement('option'); opt.value = lain.value.trim(); opt.selected = true;
    sel.appendChild(opt);
  }
});
document.addEventListener('change', function (e) {
  if (!e.target.classList.contains('cust-select')) return;
  var inv = document.querySelector('.inv-select'); if (!inv) return;
  fetch('<?= e(url('bank/invoices')) ?>&customer_id=' + encodeURIComponent(e.target.value))
    .then(function (r) { return r.json(); }).then(function (j) {
      inv.innerHTML = '<option value="">— pilih invoice —</option>';
      (j.data || []).forEach(function (row) { var o = document.createElement('option'); o.value = row.id; o.textContent = row.label; inv.appendChild(o); });
    });
});
</script>
