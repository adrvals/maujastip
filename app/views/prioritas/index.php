<?php /** $rows,$q,$tier,$tiers,$hitung,$aktif,$dasar,$periode,$minTrip,$sim,$riwayat */
$barisTier = $tiers ?: [['nama' => 'Prioritas', 'ambang' => 0]];
?>
<div class="page-head"><h1>Customer prioritas</h1>
  <span class="badge <?= $aktif ? 'b-hijau' : 'b-abu' ?>"><?= $aktif ? 'Fitur menyala' : 'Fitur mati' ?></span>
  <?php foreach ($tiers as $i => $t): ?><span class="badge b-oranye">⭐ <?= e($t['nama']) ?>: <?= (int)($hitung[$i + 1] ?? 0) ?></span><?php endforeach; ?>
</div>
<p class="muted" style="margin-top:-6px">Tag ini <b>hanya terlihat admin</b> — tidak muncul di portal customer, gambar / PDF invoice, maupun pesan WhatsApp, dan tidak ditampilkan di menu Customer.
  Dipakai untuk memprioritaskan customer yang benar-benar loyal (daftar Invoice, Daftar Belanja, Packing, Order, Dashboard).</p>

<form method="post" class="card" data-noguard id="f-prio" data-sim-url="<?= e(url('prioritas/simulasi')) ?>"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="simpan">
  <div class="hd"><h3>Aturan prioritas</h3></div>
  <div class="bd">
    <label class="chk" style="margin-bottom:10px"><input type="checkbox" name="aktif" value="1" <?= $aktif ? 'checked' : '' ?>> Nyalakan tag Prioritas</label>
    <div class="field"><label>Tingkat <span class="muted">— customer masuk tingkat tertinggi yang ambangnya terlewati. Ambang kamu tentukan sendiri.</span></label>
      <div id="tier-baris">
        <?php foreach ($barisTier as $t): ?>
        <div class="row tier-baris" style="gap:8px;margin-bottom:6px;align-items:center">
          <input type="text" name="tier_nama[]" value="<?= e($t['nama']) ?>" maxlength="30" placeholder="Nama tingkat, mis. Prioritas" style="max-width:220px">
          <span class="muted">mulai total belanja</span>
          <input type="text" name="tier_ambang[]" class="rupiah" inputmode="numeric" value="<?= $t['ambang'] > 0 ? e(number_format($t['ambang'], 0, ',', '.')) : '' ?>" placeholder="mis. 2.000.000" style="max-width:170px" data-ambang>
          <button type="button" class="btn sm ghost" data-hapus-tier title="Hapus tingkat ini">✕</button>
        </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn sm ghost" id="tambah-tier">+ Tambah tingkat (mis. VIP)</button>
      <div class="hint" id="sim-hasil" style="margin-top:8px"><?php
        $per = $sim['per']; $bagian = [];
        foreach ($tiers as $t) $bagian[] = '<b>' . (int)($per[$t['ambang']] ?? 0) . '</b> customer ≥ ' . rp($t['ambang']);
        echo $tiers ? 'Dengan ambang tersimpan: ' . implode(' · ', $bagian) . ' (dari ' . (int)$sim['total'] . ' customer yang pernah belanja). ' : '';
        echo 'Total belanja tertinggi ' . rp($sim['tertinggi']) . ', tengah (median) ' . rp($sim['median']) . '.'; ?></div>
    </div>
    <div class="grid g3" style="margin-top:10px">
      <div class="field"><label>Dihitung dari</label><select name="dasar" data-sim>
        <?php foreach (Prioritas::DASAR as $k => $l): ?><option value="<?= e($k) ?>" <?= $dasar === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <div class="hint">“Nilai barang” memakai nilai barang yang ditagih (tanpa biaya tambahan / tagihan sebelumnya).</div></div>
      <div class="field"><label>Periode</label><select name="periode" data-sim>
        <?php foreach (Prioritas::PERIODE as $k => $l): ?><option value="<?= e($k) ?>" <?= $periode === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Minimal ikut trip <span class="muted">(opsional)</span></label><input type="number" name="min_trip" min="0" max="50" value="<?= (int)$minTrip ?>" data-sim>
        <div class="hint">0 = tanpa syarat. Isi 2 supaya pembeli satu kali yang besar belum dianggap loyal.</div></div>
    </div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan &amp; hitung ulang</button></div>
</form>

<form method="get" class="cari-satu" data-noguard><input type="hidden" name="r" value="prioritas">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari customer untuk mengatur manual…">
  <?php if ($tiers): ?><select name="tier" onchange="this.form.submit()" aria-label="Tingkat"><option value="0">Semua yang prioritas</option>
    <?php foreach ($tiers as $i => $t): ?><option value="<?= $i + 1 ?>" <?= $tier === $i + 1 ? 'selected' : '' ?>>Minimal <?= e($t['nama']) ?></option><?php endforeach; ?></select><?php endif; ?>
  <button class="btn ghost" type="submit">Cari</button>
</form>

<div class="card"><div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">⭐</div><p><?= $q !== '' ? 'Tidak ada customer dengan nama itu.' : ($aktif ? 'Belum ada customer yang mencapai ambang.' : 'Nyalakan fitur dan atur ambang di atas.') ?></p></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th>Tingkat</th><th class="num">Total belanja</th><th class="num">Invoice</th><th class="num">Sisa tagihan</th><th style="min-width:330px">Atur manual</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><b><?= e($r['invoice_name']) ?></b><?php if ($r['wa']): ?><br><small class="muted"><?= e(Util::phonePretty((string)$r['wa'])) ?></small><?php endif; ?></td>
      <td><?php if ((int)$r['prio_rank'] > 0): echo trim(Prioritas::lencana($r)); else: ?><span class="muted">—</span><?php endif; ?>
        <?php if ($r['prio_manual'] === 'ya'): ?><br><small class="muted">dipaksa admin</small><?php elseif ($r['prio_manual'] === 'tidak'): ?><br><small class="muted">dikeluarkan admin</small><?php endif; ?></td>
      <td class="num"><b><?= rp($r['prio_total']) ?></b><?= (float)$r['belanja_awal'] > 0 ? '<br><small class="muted">termasuk ' . rp($r['belanja_awal']) . ' sebelum pakai website</small>' : '' ?></td>
      <td class="num"><?= (int)$r['jml_invoice'] ?></td>
      <td class="num"><?= (float)$r['sisa'] > 0 ? '<b style="color:var(--merah)">' . rp($r['sisa']) . '</b>' : '—' ?></td>
      <td><form method="post" action="<?= e(url('prioritas/atur')) ?>" class="row" style="gap:6px;flex-wrap:wrap;align-items:center" data-noguard>
        <?= Util::csrfField() ?><input type="hidden" name="customer_id" value="<?= (int)$r['id'] ?>">
        <select name="mode" style="width:auto"><option value="" <?= $r['prio_manual'] === '' ? 'selected' : '' ?>>Otomatis</option><option value="ya" <?= $r['prio_manual'] === 'ya' ? 'selected' : '' ?>>Paksa prioritas</option><option value="tidak" <?= $r['prio_manual'] === 'tidak' ? 'selected' : '' ?>>Keluarkan</option></select>
        <input type="text" name="belanja_awal" class="rupiah" inputmode="numeric" value="<?= (float)$r['belanja_awal'] > 0 ? e(number_format((float)$r['belanja_awal'], 0, ',', '.')) : '' ?>" placeholder="Belanja sebelum website" style="width:150px" title="Belanja customer ini sebelum memakai website (ikut dihitung)">
        <button class="btn sm" type="submit">Simpan</button></form></td>
    </tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div></div>

<div class="row" style="gap:8px;margin:10px 0 18px">
  <form method="post" action="<?= e(url('prioritas/hitung')) ?>" data-noguard><?= Util::csrfField() ?><button class="btn sm ghost" type="submit">↻ Hitung ulang semua customer</button></form>
</div>

<?php if ($riwayat): ?>
<div class="card"><div class="hd"><h3>Perubahan tingkat terbaru</h3></div><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl"><tbody>
  <?php foreach ($riwayat as $l): ?><tr><td class="nowrap"><?= e(Util::fmtDateTime((string)$l['created_at'])) ?></td><td><?= e((string)$l['invoice_name']) ?></td>
    <td><?= $l['dari'] !== '' ? e($l['dari']) : '<span class="muted">bukan prioritas</span>' ?> → <b><?= $l['ke'] !== '' ? e($l['ke']) : 'bukan prioritas' ?></b></td>
    <td class="num"><?= rp($l['total']) ?></td><td><small class="muted"><?= e((string)$l['alasan']) ?></small></td></tr><?php endforeach; ?>
</tbody></table></div></div></div>
<?php endif; ?>

<script>
(function () {
  var f = document.getElementById('f-prio'); if (!f) return;
  var wadah = document.getElementById('tier-baris'), hasil = document.getElementById('sim-hasil'), t = null;
  function ambangList() { return Array.prototype.map.call(f.querySelectorAll('[data-ambang]'), function (i) { return i.value; }).filter(function (v) { return String(v).replace(/\D/g, '') !== ''; }); }
  function hitung() {
    var q = new URLSearchParams(); ambangList().forEach(function (a) { q.append('ambang[]', a); });
    q.set('dasar', f.dasar.value); q.set('periode', f.periode.value); q.set('min_trip', f.min_trip.value || 0);
    var u = f.getAttribute('data-sim-url'); u += (u.indexOf('?') >= 0 ? '&' : '?') + q.toString();
    fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok) return;
      var bag = Object.keys(j.per).map(function (a) { return '<b>' + j.per[a] + '</b> customer ≥ Rp ' + Number(a).toLocaleString('id-ID'); });
      hasil.innerHTML = (bag.length ? 'Dengan ambang ini: ' + bag.join(' · ') + ' (dari ' + j.total + ' customer yang pernah belanja). ' : '') + 'Total belanja tertinggi ' + j.tertinggi + ', tengah (median) ' + j.median + '.';
    }).catch(function () {});
  }
  function tunda() { clearTimeout(t); t = setTimeout(hitung, 350); }
  f.addEventListener('input', function (e) { if (e.target.matches('[data-ambang]') || e.target.matches('[data-sim]')) tunda(); });
  f.addEventListener('change', function (e) { if (e.target.matches('[data-sim]')) tunda(); });
  document.getElementById('tambah-tier').addEventListener('click', function () {
    var b = wadah.querySelector('.tier-baris').cloneNode(true);
    b.querySelectorAll('input').forEach(function (i) { i.value = ''; }); wadah.appendChild(b); b.querySelector('input').focus();
  });
  wadah.addEventListener('click', function (e) {
    var h = e.target.closest('[data-hapus-tier]'); if (!h) return;
    if (wadah.querySelectorAll('.tier-baris').length > 1) h.closest('.tier-baris').remove(); else h.closest('.tier-baris').querySelectorAll('input').forEach(function (i) { i.value = ''; });
    tunda();
  });
})();
</script>
