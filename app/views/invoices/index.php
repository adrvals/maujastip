<?php
/** Daftar Invoice (v1.9.2): penyaringan berbasis uang — lihat InvoiceFilter. $rows,$f,$page,$per,$total,$tombol,$periods,$trips,$sum,$jmlTerhapus,$jmlGanda */
$u = fn(array $g = []) => url('invoices', InvoiceFilter::keUrl($f, $g + ['page' => 1]));
$urutOtomatis = ['belum' => 'sisa_desc', 'nol' => 'sisa_desc', 'sebagian' => 'sisa_desc'];
$lanjutanAktif = $f['status'] !== '' || $f['period_id'] || !empty($f['terhapus']) || $f['umur_min'] > 0;
?>
<div class="page-head"><h1>Invoice</h1>
  <span class="badge b-biru"><?= number_format($total, 0, ',', '.') ?> invoice</span>
  <span class="badge b-hijau">Nilai <?= rp($sum['total'] ?? 0) ?></span>
  <span class="badge b-merah">Sisa <?= rp($sum['balance'] ?? 0) ?></span>
  <a class="btn ghost" href="<?= e(url('payments/tagih')) ?>">Perlu ditagih (per trip)</a>
</div>
<?php if (!empty($jmlGanda)): ?>
<div class="alert alert-warn">⚠️ <b><?= (int)$jmlGanda ?> customer</b> punya lebih dari satu invoice di trip ini (biasanya karena pergantian tanggal/periode).
  <a class="btn sm" href="<?= e(url('invoices/gabung')) ?>">Periksa &amp; gabungkan</a></div>
<?php endif; ?>

<nav class="filter-chips" aria-label="Filter pembayaran">
  <?php foreach (InvoiceFilter::BAYAR as $k => $lbl): $t = $tombol[$k] ?? ['n' => 0, 'sisa' => 0]; ?>
    <a href="<?= e($u(['bayar' => $k, 'urut' => $urutOtomatis[$k] ?? 'baru', 'maks' => ''])) ?>" class="<?= $f['bayar'] === $k && $f['maks'] === '' ? 'on' : '' ?>">
      <b><?= e($lbl) ?></b>
      <small><?= number_format($t['n'], 0, ',', '.') ?> invoice<?= $t['sisa'] > 0 && $k !== 'lunas' && $k !== 'lebih' ? ' · ' . rp($t['sisa']) : '' ?></small></a>
  <?php endforeach; ?>
</nav>

<form method="get" class="card" data-noguard data-filter-auto><input type="hidden" name="r" value="invoices"><input type="hidden" name="bayar" value="<?= e($f['bayar'] === '' ? 'semua' : $f['bayar']) ?>">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="nama / nomor invoice / nomor WA"></div>
    <div class="field"><label>Trip</label><select name="trip">
      <option value="semua" <?= ($f['trip'] === '' || $f['trip'] === 'semua') ? 'selected' : '' ?>>Semua trip</option>
      <option value="buka" <?= $f['trip'] === 'buka' ? 'selected' : '' ?>>Trip yang sedang dibuka</option>
      <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $f['trip'] === (string)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Urutan</label><select name="urut">
      <?php foreach (InvoiceFilter::URUT as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $f['urut'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Terakhir ditagih</label><select name="ditagih">
      <?php foreach (InvoiceFilter::DITAGIH as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $f['ditagih'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="grid g4" style="margin-top:8px">
    <div class="field"><label>Terbayar kurang dari (%)</label><input type="number" name="maks" min="1" max="100" step="1" value="<?= e($f['maks']) ?>" placeholder="mis. 50" inputmode="numeric">
      <div class="hint">Hanya yang masih ada sisa.</div></div>
    <div class="field"><label>Sisa minimal (Rp)</label><input type="text" name="sisa_min" class="rupiah" value="<?= $f['sisa_min'] > 0 ? e(number_format($f['sisa_min'], 0, ',', '.')) : '' ?>" placeholder="mis. 100.000" inputmode="numeric"></div>
    <div class="field"><label>Umur tagihan minimal (hari)</label><input type="number" name="umur_min" min="0" step="1" value="<?= $f['umur_min'] > 0 ? (int)$f['umur_min'] : '' ?>" placeholder="mis. 14" inputmode="numeric"></div>
    <div class="field"><label>&nbsp;</label><div class="btn-group"><button class="btn" type="submit">Terapkan</button><a class="btn ghost" href="<?= e(url('invoices')) ?>">Reset</a></div></div>
  </div>
  <details style="margin-top:8px" <?= $lanjutanAktif ? 'open' : '' ?>><summary style="cursor:pointer" class="muted">Filter lanjutan (status &amp; invoice dihapus)</summary>
    <input type="hidden" name="period_id" value="">
    <div class="grid g2" style="margin-top:8px">
      <div class="field"><label>Status invoice</label><select name="status"><option value="">Semua</option>
        <?php foreach (['belum_bayar','dp','sebagian','lunas','lebih_bayar','batal'] as $s): ?>
          <option value="<?= e($s) ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(Util::statusLabel($s)) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Tampilkan</label><select name="terhapus">
        <option value="0">Invoice aktif</option>
        <option value="1" <?= !empty($f['terhapus']) ? 'selected' : '' ?>>Yang dihapus<?= $jmlTerhapus ? ' (' . (int)$jmlTerhapus . ')' : '' ?></option></select></div>
    </div>
  </details>
  </div>
</form>

<div class="card"><div class="bd" style="padding:0">
  <?php if (!$rows): ?><div class="empty"><div class="big">🧾</div><p>Tidak ada invoice yang cocok dengan filter ini.</p></div>
  <?php else: ?>
  <div class="tbl-wrap"><table class="tbl tbl-ringkas">
    <thead><tr><th>Nomor</th><th>Customer</th><th class="tr-trip">Trip</th><th class="num">Barang</th><th class="num">Total</th><th class="num">Dibayar</th><th class="num">Sisa</th><th>Umur · Ditagih</th><th>Status</th><th></th></tr></thead>
    <tbody><?php $kbList = KebiasaanBayar::untukBanyak(array_column($rows, 'customer_id')); foreach ($rows as $i):
      $punyaSisa = (float)$i['balance'] > 0.5 && (string)$i['status'] !== 'batal';
      $waOk = Util::phoneValid((string)$i['wa']); ?>
      <tr>
        <td class="mono"><a href="<?= e(url('invoices/view', ['id' => $i['id']])) ?>"><?= e($i['number']) ?></a>
          <?= (int)$i['version'] > 1 ? '<span class="badge b-oranye">R' . ((int)$i['version'] - 1) . '</span>' : '' ?></td>
        <td class="potong" title="<?= e($i['invoice_name']) ?>"><?= e($i['invoice_name']) ?>
          <?= Prioritas::lencana($i) ?> <?= KebiasaanBayar::lencana($kbList[(int)$i['customer_id']] ?? null) ?>
          <?php if ($waOk): ?><br><small class="muted"><?= e(Util::phonePretty((string)$i['wa'])) ?></small>
          <?php elseif (trim((string)$i['wa']) === ''): ?><br><?php View::partial('customers/_wa_cepat', ['cid' => (int)$i['customer_id'], 'nama' => (string)$i['invoice_name']]); ?>
          <?php else: ?><br><span class="badge b-merah" title="Nomor tersimpan tapi tidak valid — perbaiki di profil customer">WA tidak valid</span><?php endif; ?></td>
        <td class="potong tr-trip" title="<?= e((string)($i['trip_name'] ?? '')) ?>"><small><?= e((string)($i['trip_name'] ?? '—')) ?></small></td>
        <td class="num"><?= (int)$i['jml_barang'] ?></td>
        <td class="num"><?= rp($i['total']) ?></td>
        <td class="num"><?= rp($i['paid']) ?><?php if ($punyaSisa && (float)$i['total'] > 0.5): ?> <span class="badge b-<?= $i['persen'] < 50 ? 'merah' : 'kuning' ?>" title="Sudah terbayar <?= (int)$i['persen'] ?>%"><?= (int)$i['persen'] ?>%</span><?php endif; ?></td>
        <td class="num"><?= (float)$i['balance'] > 0 ? '<b style="color:var(--merah)">' . rp($i['balance']) . '</b>' : ((float)$i['balance'] < 0 ? '<b style="color:var(--toska)">' . rp($i['balance']) . '</b>' : rp(0)) ?></td>
        <td><?php if ($punyaSisa): ?><b><?= (int)$i['umur'] ?> hr</b> <small class="muted" data-ditagih-teks="<?= (int)$i['id'] ?>"><?= !empty($i['ditagih_at']) ? 'Ditagih ' . e(Util::fmtDate((string)$i['ditagih_at'])) . ((int)$i['ditagih_n'] > 1 ? ' · ' . (int)$i['ditagih_n'] . '×' : '') : '<span class="muted">belum</span>' ?></small><?php else: ?>—<?php endif; ?></td>
        <td><span class="badge b-<?= e(Util::statusBadge($i['status'])) ?>"><?= e(Util::statusLabel($i['status'])) ?></span>
          <?php if (!empty($i['sent_at'])): ?> <span class="badge b-ungu" title="Invoice sudah dikirim ke customer" aria-label="Terkirim">✉</span><?php endif; ?></td>
        <td class="nowrap">
          <?php if (!empty($f['terhapus'])): ?>
            <form method="post" action="<?= e(url('invoices/restore')) ?>" style="display:inline">
              <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
              <button class="btn sm" type="submit">Pulihkan</button>
            </form>
          <?php else: ?>
            <div class="tagih-aksi">
              <?php if ($punyaSisa && $waOk): ?>
                <a class="btn sm ghost" target="_blank" rel="noopener noreferrer" href="<?= e(Util::waLink((string)$i['wa'], $i['pesan'])) ?>"<?= Util::waAttr($i['pesan'], (string)$i['invoice_name']) ?>
                   data-tagih-id="<?= (int)$i['id'] ?>" data-tagih-url="<?= e(url('invoices/tagih_catat')) ?>" data-tagih-csrf="<?= e(Util::csrf()) ?>" title="Tagih lewat WhatsApp" aria-label="Tagih lewat WhatsApp">💬<span class="tg-teks"> Tagih</span></a>
              <?php endif; ?>
              <?php if ($punyaSisa): ?>
                <form method="post" action="<?= e(url('invoices/tagih_catat')) ?>" style="display:inline"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                  <button class="btn sm ghost" type="submit" title="Catat bahwa invoice ini sudah ditagih (misalnya lewat telepon / chat lain)" aria-label="Sudah ditagih">✓</button></form>
              <?php endif; ?>
              <a class="btn sm ghost btn-buka" href="<?= e(url('invoices/view', ['id' => $i['id']])) ?>">Buka</a>
              <form method="post" action="<?= e(url('invoices/delete')) ?>" style="display:inline"
                    data-konfirmasi="Hapus invoice <?= e($i['number']) ?> (<?= e($i['invoice_name']) ?>)? Semua barang di dalamnya ikut terhapus. Data masih bisa dipulihkan.">
                <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                <button class="btn sm hapus" type="submit">Hapus</button>
              </form>
            </div>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="ft"><div class="pager"><?= Util::pagerLinks('invoices', InvoiceFilter::keUrl($f), $page, $pages, '') ?></div></div><?php endif; ?>
</div>
<script>
/* filter langsung berlaku saat pilihan diganti (kolom ketik tetap memakai tombol Terapkan / Enter) */
(function () {
  var f = document.querySelector('form[data-filter-auto]'); if (!f) return;
  f.querySelectorAll('select').forEach(function (s) { s.addEventListener('change', function () { f.requestSubmit ? f.requestSubmit() : f.submit(); }); });
})();
</script>
