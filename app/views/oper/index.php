<?php
/** v30 #18 Oper barang. $o order, $dari customer asal, $inv invoice asal, $tidakBisa, $maks, $perluSetuju, $mode, $kembali, $label, $menunggu */
$ajukan = $perluSetuju && $mode === 'setuju';
$dilarang = $perluSetuju && $mode === 'dilarang';
?>
<div class="page-head"><h1>↪ Oper barang</h1>
  <a class="btn ghost sm" href="<?= e($kembali) ?>">← Kembali</a></div>

<div class="card oper-kartu">
  <div class="bd">
    <div class="oper-barang">
      <?php if ($o['photo']): ?><img class="thumb" src="<?= e(Util::asset($o['photo'])) ?>" alt=""><?php endif; ?>
      <div><b><?= e($o['item_name']) ?></b>
        <div class="muted kecil"><?= rp($o['unit_price']) ?> × <?= (int)$o['qty'] ?> pcs<?= $maks !== (int)$o['qty'] ? ' · ditagih ' . (int)$maks . ' pcs' : '' ?>
          · milik <b><?= e($dari['invoice_name'] ?? '') ?></b> · <span class="mono"><?= e($inv['number'] ?? '') ?></span></div>
        <div class="oper-status">
          <span class="badge b-<?= e(Util::statusBadge($o['status'])) ?>"><?= e(Util::statusLabel($o['status'])) ?></span>
          <?php if (!empty($o['bought_at'])): ?><span class="badge b-hijau">Sudah dibeli<?= $o['bought_qty'] !== null && (int)$o['bought_qty'] !== (int)$o['qty'] ? ' ' . (int)$o['bought_qty'] . ' pcs' : '' ?></span><?php endif; ?>
          <?php if (!empty($o['prepared_at'])): ?><span class="badge b-biru">Sudah disiapkan</span><?php endif; ?>
          <?php foreach ($label as $l): ?><span class="tanda-oper"><?= e($l) ?></span><?php endforeach; ?>
          <?php if ($menunggu !== ''): ?><span class="tanda-setuju"><?= e($menunggu) ?></span><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if ($tidakBisa !== null): ?>
  <div class="alert alert-error"><?= e($tidakBisa) ?></div>
<?php elseif ($dilarang): ?>
  <div class="alert alert-error">Kamu tidak diizinkan mengoper barang yang sudah dibeli / invoice yang sudah dibayar. Minta Owner melakukannya.</div>
<?php else: ?>
<form method="post" action="<?= e(url('oper/jalankan')) ?>" class="card" data-oper
      data-cari="<?= e(url('oper/cari', ['kecuali' => (int)$o['customer_id']])) ?>" data-pratinjau="<?= e(url('oper/pratinjau', ['order_id' => (int)$o['id']])) ?>">
  <?= Util::csrfField() ?>
  <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="dari" value="<?= (int)$o['customer_id'] ?>"><input type="hidden" name="kembali" value="<?= e($kembali) ?>">
  <input type="hidden" name="ke" value="" data-oper-ke>
  <div class="bd">
    <div class="field"><label for="oper-cari">Oper ke customer</label>
      <div class="oper-pilih" data-oper-terpilih hidden><b data-oper-nama></b> <button type="button" class="btn sm ghost" data-oper-ganti>Ganti</button></div>
      <div data-oper-cari-wrap>
        <input id="oper-cari" type="search" autocomplete="off" placeholder="Ketik nama / kode / nomor WA customer" data-oper-q>
        <div class="oper-hasil" data-oper-hasil role="listbox"></div>
        <div class="hint">Hanya customer yang sudah terdaftar. Barang masuk ke invoice customer itu di trip yang sama.</div>
      </div>
    </div>

    <div class="field"><label for="oper-qty">Jumlah pcs</label>
      <div class="oper-qty">
        <button type="button" class="btn ghost" data-oper-kurang aria-label="Kurangi">−</button>
        <input id="oper-qty" type="number" name="qty" min="1" max="<?= (int)$maks ?>" value="<?= (int)$maks ?>" inputmode="numeric" data-oper-jumlah>
        <button type="button" class="btn ghost" data-oper-tambah aria-label="Tambah">+</button>
        <span class="muted kecil">dari <?= (int)$maks ?> pcs</span>
      </div></div>

    <div class="field"><label>Alasan</label>
      <div class="oper-alasan">
        <?php foreach (Oper::ALASAN as $k => $l): ?>
          <label><input type="radio" name="alasan" value="<?= e($k) ?>" required> <span><?= $k === 'kesepakatan' ? '🤝' : '✏️' ?> <?= e($l) ?></span></label>
        <?php endforeach; ?>
      </div></div>
    <div class="field"><label for="oper-cat">Catatan <small class="muted">(opsional, hanya terlihat admin)</small></label>
      <input id="oper-cat" type="text" name="catatan" maxlength="250" placeholder="mis. B titip ke C, sudah dikonfirmasi lewat chat"></div>

    <div class="oper-preview" data-oper-preview hidden></div>
    <p class="hint">Customer tidak diberi tahu dan tidak melihat label oper. Tercatat di Audit Log; status sudah dibeli / dicek / disiapkan ikut pindah.</p>
  </div>
  <div class="ft">
    <?php if ($ajukan): ?>
      <button class="btn primary" type="submit" disabled data-oper-kirim>⏳ Ajukan ke Owner</button>
      <span class="muted kecil">Barang sudah dibeli / invoice sudah dibayar → perlu persetujuan Owner.</span>
    <?php else: ?>
      <button class="btn primary" type="submit" disabled data-oper-kirim data-tahan title="Oper barang ini">↪ Oper sekarang <small>(tahan)</small></button>
    <?php endif; ?>
  </div>
</form>
<script>
(function () {
  var f = document.querySelector('[data-oper]'); if (!f) return;
  var q = f.querySelector('[data-oper-q]'), hasil = f.querySelector('[data-oper-hasil]'), ke = f.querySelector('[data-oper-ke]');
  var jml = f.querySelector('[data-oper-jumlah]'), pv = f.querySelector('[data-oper-preview]'), kirim = f.querySelector('[data-oper-kirim]');
  var wrap = f.querySelector('[data-oper-cari-wrap]'), pilih = f.querySelector('[data-oper-terpilih]');
  var maks = +jml.max || 1, t = null, urut = 0;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function siap() { kirim.disabled = !(ke.value && +jml.value >= 1 && f.querySelector('[name=alasan]:checked') && pv.getAttribute('data-ok') === '1'); }
  function cari() {
    var v = q.value.trim(); if (v.length < 2) { hasil.innerHTML = ''; return; }
    var n = ++urut;
    fetch(f.getAttribute('data-cari') + '&q=' + encodeURIComponent(v), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (n !== urut) return;
      hasil.innerHTML = (d.data || []).map(function (c) {
        return '<button type="button" role="option" data-id="' + c.id + '" data-nama="' + esc(c.nama) + '"><b>' + esc(c.nama) + '</b><small>' + esc([c.asli, c.kode, c.order + ' order'].filter(Boolean).join(' · ')) + '</small></button>';
      }).join('') || '<div class="muted kecil" style="padding:8px">Tidak ada customer dengan nama itu.</div>';
    });
  }
  function pratinjau() {
    pv.setAttribute('data-ok', '0'); siap();
    if (!ke.value) { pv.hidden = true; return; }
    fetch(f.getAttribute('data-pratinjau') + '&qty=' + (+jml.value || 0) + '&ke=' + ke.value, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      pv.hidden = false;
      if (!d.ok) { pv.innerHTML = '<div class="alert alert-error" style="grid-column:1/-1;margin:0">' + esc(d.pesan) + '</div>'; return; }
      var p = d.p, rp = d.rp;
      pv.innerHTML = '<div><h4>' + esc(p.asal.nama) + ' <small class="muted mono">' + esc(p.asal.nomor) + '</small></h4>'
        + '<div class="baris"><span>Total sekarang</span><b>' + rp.asal_total + '</b></div>'
        + '<div class="baris turun"><span>− ' + p.qty + ' pcs</span><b>' + rp.nilai + '</b></div>'
        + '<div class="baris"><span>Total baru</span><b>' + rp.asal_baru + '</b></div>'
        + '<div class="baris"><span>Sisa tagihan</span><b>' + rp.asal_sisa + '</b></div>'
        + (p.asal.lebih ? '<div class="baris naik"><span>⚠️ Jadi lebih bayar — atur refund / saldo setelahnya</span></div>' : '') + '</div>'
        + '<div><h4>' + esc(p.tujuan.nama) + ' <small class="muted mono">' + esc(p.tujuan.nomor) + '</small></h4>'
        + '<div class="baris"><span>Total sekarang</span><b>' + rp.tuj_total + '</b></div>'
        + '<div class="baris naik"><span>+ ' + p.qty + ' pcs</span><b>' + rp.nilai + '</b></div>'
        + '<div class="baris"><span>Total baru</span><b>' + rp.tuj_baru + '</b></div>'
        + '<div class="baris"><span>Sisa tagihan</span><b>' + rp.tuj_sisa + '</b></div></div>'
        + '<div class="muted kecil" style="grid-column:1/-1">Perkiraan — voucher, diskon & saldo dihitung ulang otomatis.' + (p.dibeli > 0 ? ' ' + p.dibeli + ' pcs sudah dibeli ikut pindah.' : '') + '</div>';
      pv.setAttribute('data-ok', '1'); siap();
    });
  }
  q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(cari, 220); });
  hasil.addEventListener('click', function (e) {
    var b = e.target.closest('[data-id]'); if (!b) return;
    ke.value = b.getAttribute('data-id'); f.querySelector('[data-oper-nama]').textContent = b.getAttribute('data-nama');
    wrap.hidden = true; pilih.hidden = false; hasil.innerHTML = ''; pratinjau();
  });
  f.querySelector('[data-oper-ganti]').addEventListener('click', function () { ke.value = ''; wrap.hidden = false; pilih.hidden = true; pv.hidden = true; siap(); q.focus(); });
  function setJml(v) { jml.value = Math.max(1, Math.min(maks, v)); pratinjau(); }
  f.querySelector('[data-oper-kurang]').addEventListener('click', function () { setJml((+jml.value || 1) - 1); });
  f.querySelector('[data-oper-tambah]').addEventListener('click', function () { setJml((+jml.value || 0) + 1); });
  jml.addEventListener('change', function () { setJml(+jml.value || 1); });
  f.addEventListener('change', function (e) { if (e.target.name === 'alasan') siap(); });
  f.addEventListener('submit', function () { setTimeout(function () { kirim.disabled = true; }, 0); });
})();
</script>
<?php endif; ?>
