<?php
/**
 * v37: View Laporan Biaya Ongkir yang Keluar Khusus Selain PAXEL (J&T Express, Ojek Instan, CO Shopee, Lainnya).
 * Agar Admin/Owner tidak lupa membayar tagihan ongkir ke pihak ekspedisi bersangkutan.
 */
$qsExport = array_filter($f, fn($v) => $v !== '' && $v !== null);
?>
<div class="page-head">
  <h1>💰 Laporan Biaya Ongkir (Selain Paxel)</h1>
  <span class="badge b-biru"><?= (int)$total_paket ?> paket</span>
  <span class="badge b-hijau">Total Ongkir: <?= rp($total_ongkir) ?></span>
  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-left:auto">
    <a class="btn sm ok" href="<?= e(url('kirim/ongkir_xls', $qsExport)) ?>">⬇ Download Excel (.xls)</a>
    <a class="btn sm ghost" href="<?= e(url('kirim/ongkir_csv', $qsExport)) ?>">⬇ Download CSV</a>
    <a class="btn sm ghost" href="<?= e(url('reports', ['jenis' => 'ongkir_non_paxel', 'trip_id' => $f['trip_id']])) ?>">📊 Buka di Menu Laporan</a>
  </div>
</div>

<?php View::partial('kirim/_tab', ['tab' => 'ongkir']); ?>

<div class="alert alert-info" style="margin-bottom:14px">
  <b>📌 Rekap Tagihan Ongkir Ekspedisi (Khusus Selain Paxel):</b> Menampilkan seluruh biaya ongkir dari <b>J&amp;T Express</b>, <b>Ojek Instan</b>, dan ekspedisi non-Paxel lainnya agar kamu tidak lupa menyetorkan/membayar biaya pengiriman ke pihak ekspedisi bersangkutan.
</div>

<!-- Ringkasan Nominal Ongkir per Ekspedisi (Non-Paxel) -->
<div class="grid g4" style="margin-bottom:16px">
  <div class="stat good">
    <div class="top"><span class="lbl">Total Ongkir (Selain Paxel)</span><span class="chip hijau"><?= Icon::svg('truck', 17) ?></span></div>
    <div class="val"><?= rp($total_ongkir) ?></div>
    <div class="sub"><?= (int)$total_paket ?> paket tercatat</div>
  </div>
  <div class="stat">
    <div class="top"><span class="lbl">Khusus J&amp;T Express</span><span class="chip"><?= Icon::svg('box', 17) ?></span></div>
    <div class="val"><?= rp($per_kurir['jnt']['ongkir'] ?? 0) ?></div>
    <div class="sub"><?= (int)($per_kurir['jnt']['paket'] ?? 0) ?> paket J&amp;T</div>
  </div>
  <div class="stat">
    <div class="top"><span class="lbl">Sudah Dikirim / Didrop</span><span class="chip ungu"><?= Icon::svg('check', 17) ?></span></div>
    <div class="val"><?= rp($total_sudah_kirim) ?></div>
    <div class="sub">siap/wajib dibayar ke ekspedisi</div>
  </div>
  <div class="stat <?= $total_belum_kirim > 0 ? 'warn' : '' ?>">
    <div class="top"><span class="lbl">Belum Dikirim + Ojek/Lainnya</span><span class="chip kuning"><?= Icon::svg('clock', 17) ?></span></div>
    <div class="val"><?= rp($total_belum_kirim) ?></div>
    <div class="sub">Ojek: <?= rp($per_kurir['ojek']['ongkir'] ?? 0) ?> · Lain: <?= rp(($per_kurir['co_resi']['ongkir'] ?? 0) + ($per_kurir['lainnya']['ongkir'] ?? 0)) ?></div>
  </div>
</div>

<!-- Filter Laporan Ongkir -->
<form method="get" class="card filter-ringkas" data-noguard style="margin-bottom:16px">
  <input type="hidden" name="r" value="kirim/ongkir">
  <div class="bd">
    <div class="grid g4">
      <div class="field">
        <label>Ekspedisi (Selain Paxel)</label>
        <select name="metode" onchange="this.form.submit()">
          <option value="" <?= $f['metode'] === '' ? 'selected' : '' ?>>Semua Selain Paxel (J&amp;T, Ojek, CO, Lainnya)</option>
          <option value="jnt" <?= $f['metode'] === 'jnt' ? 'selected' : '' ?>>Khusus J&amp;T Express</option>
          <option value="ojek" <?= $f['metode'] === 'ojek' ? 'selected' : '' ?>>Khusus Ojek Instan</option>
          <option value="co_resi" <?= $f['metode'] === 'co_resi' ? 'selected' : '' ?>>Khusus CO Shopee (Ada Tambahan Ongkir)</option>
          <option value="lainnya" <?= $f['metode'] === 'lainnya' ? 'selected' : '' ?>>Khusus Lainnya</option>
        </select>
      </div>
      <div class="field">
        <label>Status Pengiriman</label>
        <select name="status_kirim" onchange="this.form.submit()">
          <option value="" <?= $f['status_kirim'] === '' ? 'selected' : '' ?>>Semua (Sudah &amp; Belum Dikirim)</option>
          <option value="sudah" <?= $f['status_kirim'] === 'sudah' ? 'selected' : '' ?>>Hanya yang Sudah Dikirim / Didrop</option>
          <option value="belum" <?= $f['status_kirim'] === 'belum' ? 'selected' : '' ?>>Hanya yang Belum Dikirim</option>
        </select>
      </div>
      <div class="field">
        <label>Tampilkan Baris</label>
        <select name="hanya_isi" onchange="this.form.submit()">
          <option value="1" <?= $f['hanya_isi'] === '1' ? 'selected' : '' ?>>Hanya yang sudah ada nominal ongkir (&gt; Rp 0)</option>
          <option value="0" <?= $f['hanya_isi'] === '0' ? 'selected' : '' ?>>Semua paket non-Paxel (termasuk ongkir Rp 0)</option>
        </select>
      </div>
      <div class="field">
        <label>Cari Customer / Invoice / Resi</label>
        <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Ketik nama / invoice / resi…">
      </div>
    </div>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:10px">
      <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
        <span class="kecil muted">Tanggal:</span>
        <input type="date" name="dari" value="<?= e($f['dari']) ?>" style="width:auto;min-height:36px;padding:4px 8px">
        <span class="kecil muted">s/d</span>
        <input type="date" name="sampai" value="<?= e($f['sampai']) ?>" style="width:auto;min-height:36px;padding:4px 8px">
      </div>
      <button class="btn sm" type="submit">🔍 Terapkan Filter</button>
      <a class="btn sm ghost" href="<?= e(url('kirim/ongkir')) ?>">Reset</a>
    </div>
  </div>
</form>

<!-- Tabel Rincian Biaya Ongkir (Non-Paxel) -->
<div class="card">
  <div class="hd">
    <h3>Daftar Rincian Biaya Ongkir (<?= (int)$total_paket ?> Paket)</h3>
    <span class="muted kecil">Klik nomor invoice bila ingin mengubah rincian, atau ubah cepat di tab <b>Semua · Report kirim</b></span>
  </div>
  <div class="bd" style="padding:0">
    <?php if (!$rows): ?>
      <div class="empty">
        <div class="big">🚚</div>
        <p>Belum ada data biaya ongkir (selain Paxel) pada filter ini.</p>
        <?php if ($f['hanya_isi'] === '1'): ?>
          <p><a class="btn sm ghost" href="<?= e(url('kirim/ongkir', ['hanya_isi' => '0'] + $f)) ?>">Lihat semua paket non-Paxel (termasuk yang ongkirnya belum diisi) →</a></p>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl" style="min-width:960px">
        <thead>
          <tr>
            <th>No</th>
            <th>Customer</th>
            <th>Invoice</th>
            <th>Ekspedisi (Non-Paxel)</th>
            <th>Tujuan</th>
            <th class="mid">Berat</th>
            <th>Nomor Resi</th>
            <th>Status Kirim</th>
            <th>Status Invoice</th>
            <th class="num">Biaya Ongkir</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $idx => $r): ?>
          <tr>
            <td class="muted"><?= $idx + 1 ?></td>
            <td>
              <a href="<?= e(url('customers/view', ['id' => (int)$r['customer_id']])) ?>"><b><?= e($r['invoice_name']) ?></b></a>
              <?php if (!empty($r['real_name']) && strcasecmp((string)$r['real_name'], (string)$r['invoice_name']) !== 0): ?>
                <div class="kecil muted"><?= e($r['real_name']) ?></div>
              <?php endif; ?>
            </td>
            <td class="mono nowrap"><a href="<?= e(url('invoices/view', ['id' => (int)$r['id']])) ?>"><?= e($r['number']) ?></a></td>
            <td><span class="badge b-biru"><?= e($r['ekspedisi_teks']) ?></span></td>
            <td><small><?= e($r['tujuan_teks']) ?></small></td>
            <td class="mid nowrap"><?= e((string)$r['berat_kg']) ?> kg</td>
            <td class="mono"><?= e($r['resi_teks']) ?></td>
            <td>
              <?php if (!empty($r['shipped_at'])): ?>
                <span class="badge b-hijau">✓ Sudah Dikirim</span>
                <div class="kecil muted"><?= e(Util::fmtDate($r['shipped_at'])) ?></div>
              <?php else: ?>
                <span class="badge b-kuning">Belum Dikirim</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($r['lunas']): ?>
                <span class="badge b-hijau">Lunas</span>
              <?php else: ?>
                <span class="badge b-merah">Sisa <?= rp($r['balance']) ?></span>
              <?php endif; ?>
            </td>
            <td class="num">
              <b style="font-size:.96rem;color:<?= $r['biaya_ongkir'] > 0 ? 'var(--navy)' : 'var(--teks-3)' ?>"><?= rp($r['biaya_ongkir']) ?></b>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="9" style="text-align:right"><b>TOTAL BIAYA ONGKIR KELUAR (SELAIN PAXEL):</b></td>
            <td class="num"><b style="font-size:1.05rem;color:var(--mint-600)"><?= rp($total_ongkir) ?></b></td>
          </tr>
        </tfoot>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
