<?php
$custList = CustomerRepo::pilihan(true);
$namaTripAktif = TripKerja::nama() ?: 'Trip Berjalan';
$idTripAktif   = (int)(TripKerja::id() ?: TripRepo::bawaan());
?>
<div class="page-head"><h1>Mutasi Bank</h1>
  <span class="badge b-biru">📒 Buku Trip: <?= e($namaTripAktif) ?></span>
  <span class="badge b-kuning"><?= (int)$stat['unmatched'] ?> belum dicocokkan</span>
  <span class="badge b-hijau">Masuk <?= rp($stat['cr']) ?></span>
  <span class="badge b-merah">Keluar <?= rp($stat['db']) ?></span>
  <a class="btn" href="<?= e(url('bank/import')) ?>">⬆ Import Mutasi KlikBCA</a>
  <a class="btn ghost" href="<?= e(url('bank/import', ['jenis' => 'qris'])) ?>">⬆ Import Laporan QRIS</a>
  <a class="btn ghost" href="<?= e(url('bukti')) ?>">🧾 BUKTI BAYAR (<?= (int)$stat['unmatched'] ?> belum cocok)</a>
</div>

<div class="alert alert-info" style="font-size:.85rem;margin-bottom:14px">
  <b>🔒 Terkunci Sesuai Buku Trip Aktif (<?= e($namaTripAktif) ?>):</b> Pemilihan saldo masuk &amp; invoice pada halaman ini <b>HANYA</b> dialokasikan untuk <b><?= e($namaTripAktif) ?></b>. Jika ada customer yang baru membayar untuk trip yang sudah berlalu, silakan pilih dulu trip tersebut pada bilah <b>📒 Buku trip</b> di atas lalu import/cocokkan di buku trip tersebut.
</div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="bank">
  <div class="bd"><div class="grid g6">
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="keterangan / pengirim"></div>
    <div class="field"><label>Status</label><select name="status">
      <option value="">Semua</option>
      <?php foreach (['unmatched','matched','ignored','expense','bukan_expense'] as $s): ?>
        <option value="<?= e($s) ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(Util::statusLabel($s)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Arah</label><select name="direction">
      <option value="">Semua</option>
      <option value="CR" <?= $f['direction'] === 'CR' ? 'selected' : '' ?>>Masuk (CR)</option>
      <option value="DB" <?= $f['direction'] === 'DB' ? 'selected' : '' ?>>Keluar (DB)</option></select></div>
    <div class="field"><label>Dari</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label>Sampai</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit" style="width:100%">Filter</button></div>
  </div></div>
</form>

<div class="card"><div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">🏦</div><p>Tidak ada transaksi pada filter di buku trip <b><?= e($namaTripAktif) ?></b> ini.</p>
    <a class="btn" href="<?= e(url('bank/import')) ?>">Import Mutasi ke <?= e($namaTripAktif) ?></a>
    <a class="btn ghost" href="<?= e(url('bank/import', ['jenis' => 'qris'])) ?>">Import QRIS ke <?= e($namaTripAktif) ?></a></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl" style="min-width:940px">
    <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Pengirim / Berita</th><th class="num">Nominal</th><th class="mid">Arah</th><th>Status</th><th style="min-width:320px">Pencocokan (Khusus <?= e($namaTripAktif) ?>)</th></tr></thead>
    <tbody><?php foreach ($rows as $t): $txTripId = (int)($t['trip_id'] ?: $idTripAktif); ?>
      <tr>
        <td class="nowrap"><?= e(Util::fmtDate($t['tx_date'])) ?>
          <?php if (!empty($t['pending'])): ?><br><span class="badge b-kuning" title="Masih PENDING di BCA — tanggal sementara, akan diperbarui otomatis saat file mutasi berikutnya diimpor">Pending</span><?php endif; ?></td>
        <td style="max-width:260px"><small class="mono"><?= e(mb_substr((string)$t['description'], 0, 110)) ?></small></td>
        <td><b><?= e($t['sender_name'] ?: '—') ?></b><?php if ($t['note']): ?><br><small class="muted"><?= e($t['note']) ?></small><?php endif; ?></td>
        <td class="num"><?= rp($t['amount']) ?><?php if ($t['sisa'] > 0 && $t['sisa'] < (float)$t['amount']): ?><br><small class="muted">sisa <?= rp($t['sisa']) ?></small><?php endif; ?></td>
        <td class="mid"><span class="badge <?= $t['direction'] === 'CR' ? 'b-hijau' : 'b-merah' ?>"><?= e($t['direction']) ?></span></td>
        <td><span class="badge b-<?= e(Util::statusBadge($t['status'])) ?>"><?= e(Util::statusLabel($t['status'])) ?></span>
          <?php if ($t['invoice_name'] ?? null): ?><br><small><?= e($t['invoice_name']) ?></small><?php endif; ?></td>
        <td>
          <?php foreach ($t['alokasi'] as $al): ?>
            <div style="font-size:.78rem;margin-bottom:3px">→ <?= e($al['number'] ?? ('Saldo customer (' . $namaTripAktif . ')')) ?> <b><?= rp($al['amount']) ?></b>
              <form method="post" action="<?= e(url('payments/void')) ?>" style="display:inline"><?= Util::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$al['id'] ?>">
                <button class="btn sm danger-garis" data-tahan title="Batalkan pencocokan <?= e(rp($al['amount'])) ?> (transaksi bank tetap tersimpan)">batal <small>(tahan)</small></button></form></div>
          <?php endforeach; ?>

          <?php if ($t['direction'] === 'CR' && $t['status'] !== 'ignored' && $t['sisa'] > 0): ?>
          <details><summary style="cursor:pointer;font-size:.8rem;color:var(--biru-600)">Cocokkan ke customer (<?= e($namaTripAktif) ?>)…</summary>
            <form method="post" action="<?= e(url('bank/match')) ?>" class="cocok" data-tx-trip="<?= $txTripId ?>" style="margin-top:6px"><?= Util::csrfField() ?>
              <input type="hidden" name="tx_id" value="<?= (int)$t['id'] ?>">
              <input type="search" class="cust-filter" placeholder="ketik untuk menyaring customer…" style="margin-bottom:4px">
              <select name="customer_id" class="cust-select" required style="margin-bottom:4px">
                <option value="">— pilih customer —</option>
                <?php if ($t['saran']): ?>
                  <option value="<?= (int)$t['saran']['id'] ?>" selected><?= e($t['saran']['invoice_name']) ?> (saran sistem)</option>
                <?php endif; ?>
              </select>
              <?php if ($t['saran']): ?><div style="font-size:.75rem;color:var(--hijau)">Saran: <?= e($t['saran']['invoice_name']) ?> (alias pengirim cocok) — tetap perlu konfirmasi Anda.</div><?php endif; ?>
              <select name="invoice_id" class="inv-select" style="margin:4px 0"><option value="">— Saldo Customer di <?= e($namaTripAktif) ?> (belum ada invoice) —</option></select>
              <div class="row" style="gap:4px">
                <input type="text" name="amount" class="rupiah" value="<?= e(number_format($t['sisa'], 0, ',', '.')) ?>" style="width:120px">
                <select name="kind" style="width:auto">
                  <?php foreach (PaymentRepo::KINDS as $k => $lbl): ?><option value="<?= e($k) ?>"><?= e($lbl) ?></option><?php endforeach; ?>
                </select>
              </div>
              <label class="chk" style="font-size:.76rem;margin:4px 0"><input type="checkbox" name="save_alias" value="1" checked> Simpan "<?= e($t['sender_name']) ?>" sebagai alias pembayaran customer</label>
              <input type="text" name="note" placeholder="Catatan" style="margin-bottom:4px">
              <button class="btn sm" type="submit">Cocokkan ke <?= e($namaTripAktif) ?></button>
            </form>
          </details>
          <?php endif; ?>

          <?php if ($t['direction'] === 'DB'): ?>
            <?php if ($t['status'] === 'expense' && !empty($t['exp'])): ?>
              <div class="kecil">→ <a href="<?= e(url('expenses/edit', ['id' => $t['exp']['id']])) ?>"><?= e($t['exp']['description']) ?></a></div>
            <?php elseif ($t['status'] === 'bukan_expense'): ?>
              <div class="kecil"><?= e(ExpenseRepo::BUKAN[$t['db_kind']] ?? 'Bukan pengeluaran') ?></div>
            <?php endif; ?>
            <?php if (in_array($t['status'], ['expense', 'bukan_expense'], true)): ?>
              <form method="post" action="<?= e(url('bank/keluar')) ?>" style="display:inline" data-konfirmasi="Kembalikan mutasi ini ke daftar belum ditandai?"><?= Util::csrfField() ?>
                <input type="hidden" name="tx_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="mode" value="buka">
                <button class="btn sm ghost" type="submit">Buka lagi</button></form>
            <?php elseif ($t['status'] === 'unmatched'): ?>
            <div class="keluar-aksi">
              <?php if ($t['kandidat']): ?>
                <form method="post" action="<?= e(url('bank/keluar')) ?>" class="keluar-cocok"><?= Util::csrfField() ?>
                  <input type="hidden" name="tx_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="mode" value="cocok">
                  <div class="kecil"><b>Cocok dengan pengeluaran yang sudah dicatat:</b></div>
                  <select name="expense_id"><?php foreach ($t['kandidat'] as $k): ?><option value="<?= (int)$k['id'] ?>"><?= e(Util::fmtDate($k['tx_date'])) ?> · <?= e(mb_substr((string)$k['description'], 0, 40)) ?> · <?= rp($k['amount_idr']) ?></option><?php endforeach; ?></select>
                  <button class="btn sm" type="submit">Cocokkan</button>
                </form>
              <?php endif; ?>
              <details <?= $t['tebak'] ? 'open' : '' ?>><summary class="kecil" style="cursor:pointer;color:var(--peri-600);font-weight:700">Bukan pengeluaran? (isi pocket, bayar CC, transfer sendiri)</summary>
              <form method="post" action="<?= e(url('bank/keluar')) ?>" class="keluar-bukan" data-keluar-bukan style="margin-top:6px"><?= Util::csrfField() ?>
                <input type="hidden" name="tx_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="mode" value="bukan">
                <div class="kecil"><b>Bukan pengeluaran?</b> <?php if ($t['tebak']): ?><span class="badge b-toska">saran: <?= e(ExpenseRepo::BUKAN[$t['tebak']]) ?></span><?php endif; ?></div>
                <select name="jenis" data-jenis-bukan>
                  <?php foreach (ExpenseRepo::BUKAN as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $t['tebak'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select>
                <div class="row isi-pocket" data-isi-pocket style="gap:4px;margin-top:4px" <?= $t['tebak'] === 'isi_pocket' ? '' : 'hidden' ?>>
                  <?php if ($t['topup_cocok']): ?>
                    <select name="topup_id"><option value="0">— catat isi pocket baru —</option>
                      <?php foreach ($t['topup_cocok'] as $tp): ?><option value="<?= (int)$tp['id'] ?>" selected><?= e($tp['currency']) ?> <?= e(Util::num($tp['amount_foreign'], 0)) ?> (<?= e(Util::fmtDate($tp['tx_date'])) ?>, sudah dicatat)</option><?php endforeach; ?></select>
                  <?php endif; ?>
                  <select name="currency" style="width:auto"><?php foreach ($currencies as $cu): if ($cu['code'] === 'IDR') continue; ?><option value="<?= e($cu['code']) ?>"><?= e($cu['code']) ?></option><?php endforeach; ?></select>
                  <input type="text" name="amount_foreign" inputmode="decimal" placeholder="valas diterima" style="width:120px">
                </div>
                <button class="btn sm ghost" type="submit">Tandai</button>
              </form></details>
              <details><summary class="kecil" style="cursor:pointer;color:var(--teks-2)">Belum pernah dicatat? Catat dari mutasi ini…</summary>
                <form method="post" action="<?= e(url('bank/expense')) ?>" style="margin-top:6px"><?= Util::csrfField() ?>
                  <input type="hidden" name="tx_id" value="<?= (int)$t['id'] ?>">
                  <input type="hidden" name="trip_id" value="<?= $txTripId ?>">
                  <select name="category_id" required style="margin-bottom:4px"><option value="">— kategori —</option>
                    <?php foreach ($kategori as $k): ?><option value="<?= (int)$k['id'] ?>"><?= e($k['name']) ?></option><?php endforeach; ?></select>
                  <input type="text" name="description" value="<?= e(mb_substr((string)$t['description'], 0, 80)) ?>" style="margin-bottom:4px">
                  <?php if ($t['kandidat']): ?><label class="chk kecil"><input type="checkbox" name="yakin" value="1"> yakin belum pernah dicatat (bukan yang di atas)</label><?php endif; ?>
                  <div class="kecil muted" style="margin:4px 0">Masuk ke pengeluaran buku trip <b><?= e($namaTripAktif) ?></b>.</div>
                  <button class="btn sm" type="submit">Catat pengeluaran</button>
                </form>
              </details>
            </div>
            <?php endif; ?>
          <?php endif; ?>

          <?php if ($t['status'] === 'unmatched'): ?>
            <form method="post" action="<?= e(url('bank/ignore')) ?>" style="display:inline"><?= Util::csrfField() ?>
              <input type="hidden" name="tx_id" value="<?= (int)$t['id'] ?>">
              <button class="btn sm ghost" type="submit">Abaikan</button></form>
          <?php elseif ($t['status'] === 'ignored'): ?>
            <form method="post" action="<?= e(url('bank/reopen')) ?>" style="display:inline"><?= Util::csrfField() ?>
              <input type="hidden" name="tx_id" value="<?= (int)$t['id'] ?>">
              <button class="btn sm ghost" type="submit">Buka kembali</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="ft"><div class="pager"><?= Util::pagerLinks('bank', Util::filterUrl($f, ['status', 'direction']), $page, $pages, number_format($total, 0, ',', '.') . ' transaksi') ?></div></div><?php endif; ?>
</div>

<?php if ($batches): ?>
<details class="box"><summary>Riwayat import (<?= count($batches) ?>)</summary>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Waktu</th><th>File</th><th class="num">Baris</th><th class="num">Baru</th><th class="num">Duplikat</th><th>Oleh</th></tr></thead>
    <tbody><?php foreach ($batches as $b): ?>
      <tr><td class="nowrap"><?= e(Util::fmtDateTime($b['created_at'])) ?></td><td><?= e($b['filename']) ?></td>
        <td class="num"><?= (int)$b['rows_total'] ?></td><td class="num"><?= (int)$b['rows_new'] ?></td>
        <td class="num"><?= (int)$b['rows_dup'] ?></td><td><?= e($b['created_by']) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</details>
<?php endif; ?>

<script>
var NAMA_TRIP_AKTIF = <?= json_encode($namaTripAktif, JSON_UNESCAPED_UNICODE) ?>;
var ID_TRIP_AKTIF = <?= (int)$idTripAktif ?>;

function isiDaftarCustomer(sel) {
  if (!sel || sel.dataset.terisi) return;
  var tpl = document.getElementById('tpl-customer');
  if (!tpl) return;
  var terpilih = sel.value;
  sel.appendChild(tpl.content.cloneNode(true));
  if (terpilih) {
    var lihat = {};
    Array.prototype.slice.call(sel.options).forEach(function (o) {
      if (!o.value) return;
      if (lihat[o.value]) { o.remove(); return; }
      lihat[o.value] = 1;
    });
    sel.value = terpilih;
  }
  sel.dataset.terisi = '1';
}
document.addEventListener('toggle', function (e) {
  if (e.target.tagName !== 'DETAILS' || !e.target.open) return;
  e.target.querySelectorAll('.cust-select').forEach(isiDaftarCustomer);
}, true);
document.addEventListener('focusin', function (e) {
  if (e.target.classList && e.target.classList.contains('cust-select')) isiDaftarCustomer(e.target);
});

document.addEventListener('input', function (e) {
  if (e.target.classList.contains('cust-filter')) {
    var kotak = e.target.closest('.cocok');
    if (kotak) isiDaftarCustomer(kotak.querySelector('.cust-select'));
    var box = e.target.closest('.cocok'), sel = box.querySelector('.cust-select'), q = e.target.value.toLowerCase();
    Array.prototype.forEach.call(sel.options, function (o) {
      if (!o.value) return;
      o.hidden = q !== '' && o.textContent.toLowerCase().indexOf(q) === -1;
    });
  }
});
document.addEventListener('change', function (e) {
  if (!e.target.classList.contains('cust-select')) return;
  var box = e.target.closest('.cocok'), inv = box.querySelector('.inv-select');
  var tripId = (box && box.getAttribute('data-tx-trip')) || ID_TRIP_AKTIF;
  inv.innerHTML = '<option value="">memuat invoice ' + NAMA_TRIP_AKTIF + '…</option>';
  fetch('<?= e(url('bank/invoices')) ?>&customer_id=' + encodeURIComponent(e.target.value) + '&trip_id=' + encodeURIComponent(tripId))
    .then(function (r) { return r.json(); })
    .then(function (j) {
      inv.innerHTML = '<option value="">— Saldo Customer di ' + NAMA_TRIP_AKTIF + ' (belum ada invoice) —</option>';
      (j.data || []).forEach(function (row) {
        var o = document.createElement('option'); o.value = row.id; o.textContent = row.label; inv.appendChild(o);
      });
      if ((j.data || []).length) inv.selectedIndex = 1;
    })
    .catch(function () { inv.innerHTML = '<option value="">— Saldo Customer di ' + NAMA_TRIP_AKTIF + ' —</option>'; });
});
document.querySelectorAll('.cust-select').forEach(function (s) { if (s.value) s.dispatchEvent(new Event('change', {bubbles:true})); });
</script>

<template id="tpl-customer"><?php foreach ($custList as $cu): ?><option value="<?= (int)$cu['id'] ?>"><?= e($cu['invoice_name']) ?> · <?= e($cu['code']) ?><?= $cu['wa'] ? ' · ' . e(Util::phonePretty($cu['wa'])) : '' ?> (<?= (int)$cu['order_count'] ?> order)</option><?php endforeach; ?></template>
