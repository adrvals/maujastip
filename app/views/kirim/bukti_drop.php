<?php
/**
 * v32 — Laporan Bukti Sudah Didrop ke Ekspedisi (Bentuk List + Unduh Excel .xls, CSV, & Cetak PDF Berita Acara).
 */
$qParams = [
    'dari'    => $f['dari'] ?? '',
    'sampai'  => $f['sampai'] ?? '',
    'metode'  => $f['metode'] ?? '',
    'q'       => $f['q'] ?? '',
    'trip_id' => (int)($f['trip_id'] ?? 0),
];
?>
<div class="page-head">
  <h1>📋 Bukti Sudah Didrop ke Ekspedisi</h1>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn primary" href="<?= e(url('kirim/mode', ['mode' => 'drop'])) ?>">🚚 Scan Drop Paket Baru</a>
    <a class="btn ok" href="<?= e(url('kirim/bukti_drop_xls', $qParams)) ?>">📊 Download Excel (.xls)</a>
    <a class="btn ghost" href="<?= e(url('kirim/bukti_drop_csv', $qParams)) ?>">⬇️ Download CSV</a>
    <a class="btn ghost" target="_blank" rel="noopener" href="<?= e(url('kirim/bukti_drop_cetak', $qParams)) ?>">🖨️ Cetak / Simpan PDF Berita Acara</a>
  </div>
</div>
<?php View::partial('kirim/_tab', ['tab' => 'bukti_drop']); ?>

<div class="grid g4" style="margin-bottom:14px">
  <div class="stat good">
    <div class="lbl">Total Paket Sudah Didrop</div>
    <div class="val"><?= (int)$total_paket ?> <small style="font-size:.9rem;font-weight:600">invoice</small></div>
    <div class="sub">Total <b><?= (int)$total_koli ?></b> koli diserahkan ke kurir</div>
  </div>
  <div class="stat">
    <div class="lbl">CO Shopee (JNE/POS/JTR/Cargo)</div>
    <div class="val"><?= (int)($ringkasan['co_resi'] ?? 0) ?></div>
    <div class="sub">Paket Checkout Shopee</div>
  </div>
  <div class="stat">
    <div class="lbl">J&amp;T Express &amp; Paxel</div>
    <div class="val"><?= (int)($ringkasan['jnt'] ?? 0) ?> <small class="muted">J&amp;T</small> · <?= (int)($ringkasan['paxel'] ?? 0) ?> <small class="muted">Paxel</small></div>
    <div class="sub">Pengiriman ekspedisi reguler</div>
  </div>
  <div class="stat">
    <div class="lbl">Ojek Instan &amp; Ambil Sendiri</div>
    <div class="val"><?= (int)($ringkasan['ojek'] ?? 0) ?> <small class="muted">Ojek</small> · <?= (int)($ringkasan['ambil'] ?? 0) ?> <small class="muted">Ambil</small></div>
    <div class="sub">Penyerahan langsung</div>
  </div>
</div>

<form method="get" class="card" style="margin-bottom:14px">
  <input type="hidden" name="r" value="kirim/bukti_drop">
  <div class="bd">
    <div class="grid g4" style="align-items:flex-end">
      <div class="field" style="margin:0">
        <label>Dari Tanggal Drop</label>
        <input type="date" name="dari" value="<?= e($f['dari']) ?>">
      </div>
      <div class="field" style="margin:0">
        <label>Sampai Tanggal Drop</label>
        <input type="date" name="sampai" value="<?= e($f['sampai']) ?>">
      </div>
      <div class="field" style="margin:0">
        <label>Filter Ekspedisi</label>
        <select name="metode">
          <option value="">Semua Ekspedisi (<?= (int)$total_paket ?>)</option>
          <?php foreach (KirimRepo::METODE as $mk => $ml): ?>
            <option value="<?= e($mk) ?>" <?= ($f['metode'] === $mk) ? 'selected' : '' ?>><?= e($ml) ?> (<?= (int)($ringkasan[$mk] ?? 0) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin:0">
        <label>Cari Nama / Invoice / Nomor Resi</label>
        <div style="display:flex;gap:6px">
          <input type="text" name="q" value="<?= e($f['q']) ?>" placeholder="Ketik nama, INV, atau resi...">
          <button class="btn primary" type="submit">Filter</button>
          <?php if ($f['dari'] !== '' || $f['sampai'] !== '' || $f['metode'] !== '' || $f['q'] !== ''): ?>
            <a class="btn ghost" href="<?= e(url('kirim/bukti_drop')) ?>">Reset</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap;align-items:center">
      <span class="kecil muted">Pintasan tanggal:</span>
      <a class="btn sm ghost" href="<?= e(url('kirim/bukti_drop', ['dari' => Util::today(), 'sampai' => Util::today(), 'metode' => $f['metode']])) ?>">📅 Hari Ini (<?= e(Util::fmtDate(Util::today())) ?>)</a>
      <a class="btn sm ghost" href="<?= e(url('kirim/bukti_drop', ['dari' => Util::addDays(Util::today(), -1), 'sampai' => Util::addDays(Util::today(), -1), 'metode' => $f['metode']])) ?>">Kemarin</a>
      <a class="btn sm ghost" href="<?= e(url('kirim/bukti_drop', ['dari' => Util::addDays(Util::today(), -7), 'sampai' => Util::today(), 'metode' => $f['metode']])) ?>">7 Hari Terakhir</a>
    </div>
  </div>
</form>

<div class="card">
  <div class="hd">
    <h3>Daftar Paket Sudah Didrop (<?= count($rows) ?> Paket · <?= (int)$total_koli ?> Koli)</h3>
    <span class="muted kecil">Otomatis tercatat saat paket di-scan di Mode Drop Ekspedisi</span>
  </div>
  <div class="bd" style="padding:0">
    <div class="tbl-wrap">
      <table class="tbl">
        <thead>
          <tr>
            <th class="mid">No</th>
            <th>Waktu Didrop</th>
            <th>Customer / Penerima</th>
            <th>No. Invoice</th>
            <th>Ekspedisi Pilihan Penerima</th>
            <th>Nomor Resi</th>
            <th class="mid">Koli / Pcs</th>
            <th>Petugas</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="8" class="empty">Belum ada paket yang tercatat didrop pada filter ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $idx => $r):
            $eks = $r['ekspedisi_info'];
          ?>
            <tr>
              <td class="mid"><?= $idx + 1 ?></td>
              <td class="nowrap">
                <b><?= e(Util::fmtDateTime($r['shipped_at'])) ?></b>
              </td>
              <td>
                <b><?= e($r['invoice_name']) ?></b>
                <?php if ($r['penerima'] !== $r['invoice_name']): ?>
                  <br><small class="muted">Penerima: <?= e($r['penerima']) ?></small>
                <?php endif; ?>
                <?php if ($r['alamat_ringkas'] !== ''): ?>
                  <br><small class="muted">📍 <?= e(mb_substr($r['alamat_ringkas'], 0, 65)) ?></small>
                <?php endif; ?>
              </td>
              <td class="mono">
                <a href="<?= e(url('invoices/view', ['id' => (int)$r['id']])) ?>"><?= e($r['number']) ?></a>
                <?php if (!empty($r['trip_name'])): ?><br><small class="muted"><?= e($r['trip_name']) ?></small><?php endif; ?>
              </td>
              <td>
                <span style="display:inline-block;padding:4px 10px;border-radius:8px;font-weight:800;font-size:.82rem;background:<?= e($eks['warna_bg']) ?>;color:<?= e($eks['warna_teks']) ?>;border:1px solid <?= e($eks['warna_border']) ?>">
                  🚚 <?= e($r['ekspedisi_teks']) ?>
                </span>
                <?php if (!empty($eks['dipilih_cust'])): ?>
                  <br><small class="muted">✓ Dipilih penerima di portal</small>
                <?php endif; ?>
              </td>
              <td class="mono">
                <?php if (count($r['slots']) > 1): ?>
                  <?php foreach ($r['slots'] as $iSl => $sl): ?>
                    <div><span class="badge b-abu">Koli <?= $iSl + 1 ?></span> <b><?= e($sl['resi'] ?: '—') ?></b></div>
                  <?php endforeach; ?>
                <?php else: ?>
                  <b><?= e($r['resi_teks']) ?></b>
                <?php endif; ?>
              </td>
              <td class="mid nowrap">
                <?php if ($r['jml_koli'] > 1): ?>
                  <span class="badge b-oranye"><?= (int)$r['jml_koli'] ?> Koli</span><br>
                <?php else: ?>
                  1 Koli<br>
                <?php endif; ?>
                <small class="muted"><?= (int)$r['total_pcs'] ?> pcs</small>
              </td>
              <td class="nowrap">
                <span class="badge b-hijau">✓ <?= e($r['shipped_by'] ?: 'admin') ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
