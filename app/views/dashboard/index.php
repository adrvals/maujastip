<?php
$maxKas = 1; foreach ($harian as $h) $maxKas = max($maxKas, $h['masuk'], $h['keluar']);
$cutoff = $periodeAktif['cutoff_at'] ?? null;
$rb = static function ($n) { // 987000 -> "Rp987 rb"  |  1595000 -> "Rp1,6 jt"
    $n = (float)$n;
    if (abs($n) >= 1000000) return 'Rp' . number_format($n / 1000000, 1, ',', '.') . ' jt';
    if (abs($n) >= 1000)    return 'Rp' . number_format($n / 1000, 0, ',', '.') . ' rb';
    return 'Rp' . number_format($n, 0, ',', '.');
};
$tugas = [
    ['orders/bulk', 'pen',   'karang', 'Input order tulis cepat',       'Masukkan order live ke batch aktif',  (int)$s['invoice_draft']],
    ['bank',        'bank',  '',       'Cocokkan mutasi bank',          'Tautkan nama pengirim ke invoice',    (int)$s['mutasi_belum']],
    ['packing',     'box',   'kuning', 'Periksa sebelum packing',       'Barang dicek sebelum dikemas',        (int)$s['order_belum_cek']],
    ['invoices',    'send',  'hijau',  'Kirim invoice ke WhatsApp',     'Gambar dan pesan sudah siap',         (int)$s['invoice_belum_bayar']],
    ['rates',       'exchange','',     'Isi kurs yang belum ada',       'Pengeluaran asing menunggu kurs',     (int)$s['tanpa_kurs']],
    ['shipping',    'truck', 'kuning', 'Siapkan pengiriman',            'Buat file J&T atau input resi',       (int)$s['kirim_belum']],
    ['stoklebih',   'bag',   'kuning', 'Tangani stok lebih',            'Sudah dibeli tetapi tidak jadi dibutuhkan', StokLebih::jumlahMenunggu(TripKerja::id())],
];
usort($tugas, fn($a, $b) => $b[5] <=> $a[5]);
?>

<?php
$wPopup = array_values(array_filter($peringatan ?? [], fn($w) => ($w['tingkat'] ?? '') === 'popup'));
$wInfo  = array_values(array_filter($peringatan ?? [], fn($w) => ($w['tingkat'] ?? '') === 'info'));
?>
<?php if ($wPopup): $peringatan = $wPopup; ?>
<div class="popup-peringatan" data-popup-peringatan data-kunci="<?= e(md5(json_encode(array_map(fn($w) => $w['jenis'] . $w['n'], $peringatan)))) ?>" hidden>
  <div class="kartu" role="dialog" aria-modal="true" aria-labelledby="pp-judul">
    <button type="button" class="x" data-popup-tutup aria-label="Tutup">×</button>
    <h3 id="pp-judul">⚠ Perlu perhatian</h3>
    <ul><?php foreach ($peringatan as $w): ?><li><?= e($w['teks']) ?></li><?php endforeach; ?></ul>
    <div class="aksi">
      <a class="btn" href="<?= e(url('settings', ['tab' => 'trip'])) ?>">Atur batch</a>
      <button type="button" class="btn ghost" data-popup-tutup>Nanti saja</button>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($wInfo): ?>
<div class="info-batch" role="note">
  <?php foreach ($wInfo as $w): ?>
    <div><span aria-hidden="true">ℹ️</span> <?= e($w['teks']) ?>
      <a href="<?= e(url('trip/pilih', ['id' => (int)$w['trip']['id'], 'ke' => 'invoices', 'bayar' => 'belum'])) ?>">Lihat</a></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- 1. Hero Batch Utama (JEPANG BATCH 60) — Bersih, Proporsional & Rapi -->
<section class="hero-trip" style="margin-bottom:16px">
  <div class="isi">
    <div>
      <span class="tag"><?= Icon::svg('plane', 14) ?> <?= !$f['trip_id'] ? 'Semua batch' : ($tripJalan ? 'Batch berjalan' : 'Batch ditutup') ?></span>
      <h2><?= e($f['trip_id'] ? ($trip['name'] ?? '—') : 'Semua batch digabung') ?></h2>
      <p>
        <?php if ($batchStat !== null): ?>
          <?= e(Util::fmtDate($trip['start_date'] ?? null)) ?> – <?= e(Util::fmtDate($trip['end_date'] ?? null)) ?>
          · <?= (int)$batchStat['customer'] ?> customer · <?= (int)$batchStat['qty'] ?> barang
          <?php if (!$tripJalan && !empty($trip['closed_at'])): ?><br>Ditutup <?= e(Util::fmtDate(substr((string)$trip['closed_at'], 0, 10))) ?><?php endif; ?>
        <?php else: ?>
        <?= e(Periods::label($periodeAktif)) ?>
        · <?= (int)($ringkasPeriode['customer'] ?? 0) ?> customer
        · <?= (int)($ringkasPeriode['barang'] ?? 0) ?> barang
        <?php if ($cutoff): ?><br>Invoice periode ini ditutup <?= e(Util::fmtDateTime($cutoff)) ?> WIB<?php endif; ?>
        <?php endif; ?>
      </p>
    </div>
    <div class="aksi">
      <form method="get" data-noguard class="pilih-batch"><input type="hidden" name="r" value="dashboard">
        <select id="pilih-batch" name="trip_id" aria-label="Pilih batch" onchange="this.form.submit()">
          <option value="0" <?= !$f['trip_id'] ? 'selected' : '' ?>>Semua batch</option>
          <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $f['trip_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?><?= TripRepo::berjalanKah($t) ? '' : ' (ditutup)' ?></option><?php endforeach; ?>
        </select></form>
      <a class="btn ghost" href="<?= e(url('orders/bulk')) ?>"><?= Icon::svg('pen', 16) ?> Tulis cepat</a>
      <a class="btn ghost" href="<?= e(url('invoices')) ?>"><?= Icon::svg('invoice', 16) ?> Lihat invoice</a>
    </div>
  </div>
</section>

<!-- 2. Daftar Kerja Hari Ini (Tepat di bawah Banner Batch berjalan, proporsional) -->
<?php $kerja = KerjaHariIni::daftar(); if ($kerja): ?>
<h2 class="kerja-judul">Kerja hari ini</h2>
<nav class="kerja-hari" aria-label="Kerja hari ini">
  <?php foreach ($kerja as $k): ?>
    <a href="<?= e($k['url']) ?>" class="<?= $k['n'] === 0 ? 'nol' : '' ?><?= $k['urgen'] ? ' urgen' : '' ?>"><b><?= (int)$k['n'] ?></b><span><?= $k['ikon'] ?> <?= e($k['label']) ?></span></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<!-- 3. Rekap Batch (Jika sedang memilih batch) ATAU Ringkasan Semua Batch (Tanpa Duplikat!) -->
<?php if ($batchStat !== null): $b = $batchStat; ?>
<section class="card batch-rekap" style="margin-bottom:18px">
  <div class="hd"><h3>Rekap batch: <?= e($trip['name'] ?? '') ?></h3>
    <?php if ($tripJalan): ?><a class="btn sm right" href="<?= e(url('settings', ['tab' => 'trip'])) ?>">Tutup batch…</a>
    <?php else: ?><span class="badge b-abu right">Ditutup<?= !empty($trip['closed_at']) ? ' ' . e(Util::fmtDate(substr((string)$trip['closed_at'], 0, 10))) : '' ?></span><?php endif; ?></div>
  <div class="bd">
    <?php if (!$tripJalan): ?><p class="muted" style="margin:0 0 10px;font-size:.88rem">Batch ini sudah ditutup — angka di bawah adalah hasil akhirnya.
      <?= !empty($trip['close_note']) ? 'Catatan: ' . e($trip['close_note']) : '' ?> <a href="<?= e(url('settings', ['tab' => 'trip'])) ?>">Buka kembali</a> bila ada yang terlewat.</p><?php endif; ?>
    <div class="batch-grid">
      <div><span class="k">Customer</span><b><?= (int)$b['customer'] ?></b><small><?= number_format($b['qty'], 0, ',', '.') ?> barang · <?= (int)$b['baris'] ?> order</small></div>
      <div><span class="k">Invoice</span><b><?= (int)$b['invoice'] ?></b><small><?= (int)$b['lunas'] ?> lunas<?= !empty($b['lebih']) ? ' (' . (int)$b['lebih'] . ' lebih bayar)' : '' ?> · <?= (int)$b['belum_lunas'] ?> belum lunas</small></div>
      <div><span class="k">Nilai invoice</span><b><?= rp($b['nilai']) ?></b><small>total tagihan semua customer</small></div>
      <div><span class="k">Uang masuk</span><b style="color:var(--mint-600)"><?= rp($b['bersih']) ?></b><small>sudah dikurangi refund <?= rp($b['refund']) ?></small></div>
      <div><span class="k">Sisa tagihan</span><b style="color:<?= $b['sisa'] > 0 ? 'var(--merah-600)' : 'inherit' ?>"><?= rp($b['sisa']) ?></b><small><?= (int)$b['belum_lunas'] ?> invoice belum lunas</small></div>
      <div><span class="k">Pengeluaran</span><b><?= rp($b['pengeluaran']) ?></b><small>belanja, ongkir, dll. di batch ini</small></div>
      <div><span class="k">Laba kas</span><b style="color:<?= $b['laba_kas'] >= 0 ? 'var(--mint-600)' : 'var(--merah-600)' ?>"><?= rp($b['laba_kas']) ?></b><small>uang masuk − pengeluaran</small></div>
      <div><span class="k">Laba bila semua lunas</span><b><?= rp($b['laba_potensi']) ?></b><small>nilai invoice − pengeluaran</small></div>
    </div>
    <?php if (!empty($b['rs']['omzet'])): $rsx = $b['rs']; $pct = $b['nilai'] > 0 ? round($rsx['omzet'] * 100 / $b['nilai']) : 0; ?>
    <div class="rs-sorot" style="margin-top:12px;padding:12px 14px;border-radius:12px;background:#FFF1E8;border:1px dashed #FF9A66;color:#8A4B12">
      <b>✦ Ready Stock trip ini: <?= rp($rsx['omzet']) ?></b> dari total <?= rp($b['nilai']) ?> <small>(<?= (int)$pct ?>%)</small><br>
      <small><?= (int)$rsx['pesanan'] ?> pesanan · <?= (int)$rsx['pcs'] ?> pcs · <?= (int)$rsx['customer'] ?> customer · sudah lunas <?= rp($rsx['lunas']) ?> · omzet kotor (harga jual sebelum diskon/voucher), bukan laba. <a href="<?= e(url('rsadmin')) ?>">Kelola Ready Stock →</a></small></div>
    <?php endif; ?>
    <?php if ($b['belum_cek'] || $b['kirim_belum']): ?><p class="muted" style="margin:12px 0 0;font-size:.84rem">Masih berjalan di batch ini:
      <?= $b['belum_cek'] ? (int)$b['belum_cek'] . ' barang belum diperiksa' : '' ?><?= ($b['belum_cek'] && $b['kirim_belum']) ? ' · ' : '' ?><?= $b['kirim_belum'] ? (int)$b['kirim_belum'] . ' pengiriman belum ada resi' : '' ?>.</p><?php endif; ?>
  </div>
</section>
<?php else: ?>
<div class="grid g4" style="margin-bottom:18px">
  <div class="stat">
    <div class="top"><span class="lbl">Order masuk</span><span class="chip"><?= Icon::svg('bag', 17) ?></span></div>
    <div class="val"><?= number_format($s['total_order'], 0, ',', '.') ?></div>
    <div class="sub"><?= number_format($s['total_qty'], 0, ',', '.') ?> barang tercatat</div>
  </div>
  <div class="stat">
    <div class="top"><span class="lbl">Invoice aktif</span><span class="chip ungu"><?= Icon::svg('invoice', 17) ?></span></div>
    <div class="val"><?= number_format($s['jumlah_invoice'], 0, ',', '.') ?></div>
    <div class="sub"><?= number_format($s['jumlah_customer'], 0, ',', '.') ?> customer</div>
  </div>
  <div class="stat good">
    <div class="top"><span class="lbl">Pembayaran masuk</span><span class="chip hijau"><?= Icon::svg('wallet', 17) ?></span></div>
    <div class="val"><?= $rb($s['total_pembayaran']) ?></div>
    <div class="sub"><?= rp($s['total_pembayaran']) ?> · DP <?= $rb($s['total_dp']) ?></div>
  </div>
  <div class="stat <?= $s['sisa_tagihan'] > 0 ? 'warn' : 'good' ?>">
    <div class="top"><span class="lbl">Sisa tagihan</span><span class="chip kuning"><?= Icon::svg('clock', 17) ?></span></div>
    <div class="val"><?= $rb($s['sisa_tagihan']) ?></div>
    <div class="sub"><?= rp($s['sisa_tagihan']) ?> · <?= (int)$s['invoice_sisa'] ?> invoice belum lunas</div>
  </div>
</div>
<?php endif; ?>

<?php if (!$f['trip_id']): $rsAll = ReadyStock::omzetTrip(-1, $f['from'] ?: null, $f['to'] ?: null); if ($rsAll['omzet'] > 0): $rsMan = ReadyStock::omzetTrip(0, $f['from'] ?: null, $f['to'] ?: null); ?>
<div class="rs-sorot" style="margin:-6px 0 18px;padding:12px 14px;border-radius:12px;background:#FFF1E8;border:1px dashed #FF9A66;color:#8A4B12">
  <b>✦ Ready Stock (semua batch<?= ($f['from'] || $f['to']) ? ', rentang yang dipilih' : '' ?>): <?= rp($rsAll['omzet']) ?></b> dari nilai invoice <?= rp($s['nilai_invoice']) ?>
  <small>(<?= $s['nilai_invoice'] > 0 ? (int)round($rsAll['omzet'] * 100 / $s['nilai_invoice']) : 0 ?>%)</small><br>
  <small><?= (int)$rsAll['pesanan'] ?> pesanan · <?= (int)$rsAll['pcs'] ?> pcs · <?= (int)$rsAll['customer'] ?> customer · sudah lunas <?= rp($rsAll['lunas']) ?><?= $rsMan['omzet'] > 0 ? ' · di antaranya tanpa trip (mandiri) ' . rp($rsMan['omzet']) : '' ?> · omzet kotor, bukan laba. <a href="<?= e(url('rsadmin')) ?>">Kelola Ready Stock →</a></small></div>
<?php endif; endif; ?>

<div class="grid g2">
  <div class="card">
    <div class="hd"><h3>Yang perlu dibereskan</h3><a class="right muted" style="font-size:.82rem" href="<?= e(url('reports')) ?>">Lihat laporan</a></div>
    <div class="bd" style="padding:6px 16px 12px">
      <?php foreach ($tugas as [$rute, $ikon, $warna, $judul, $ket, $n]): ?>
        <a class="tugas" href="<?= e(url($rute)) ?>">
          <span class="ic <?= e($warna) ?>"><?= Icon::svg($ikon, 18) ?></span>
          <span><span class="judul"><?= e($judul) ?></span><br><span class="ket"><?= e($ket) ?></span></span>
          <span class="n <?= $n === 0 ? 'nol' : '' ?>"><?= $n === 0 ? '✓' : $n ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="hd"><h3>Akses cepat</h3></div>
    <div class="bd">
      <a class="cepat karang" href="<?= e(url('kirim/mode')) ?>"><span class="ic"><?= Icon::svg('truck', 18) ?></span> Mode Kirim &amp; Scan QR Paket</a>
      <a class="cepat" href="<?= e(url('kalkulator')) ?>"><span class="ic"><?= Icon::svg('coins', 18) ?></span> Kalkulator Harga &amp; Catatan Spill</a>
      <a class="cepat" href="<?= e(url('bank/import')) ?>"><span class="ic"><?= Icon::svg('upload', 18) ?></span> Impor mutasi BCA</a>
      <a class="cepat" href="<?= e(url('expenses/create')) ?>"><span class="ic"><?= Icon::svg('coins', 18) ?></span> Catat pengeluaran</a>
      <a class="cepat hijau" href="<?= e(url('kirim/ongkir')) ?>"><span class="ic"><?= Icon::svg('truck', 18) ?></span> Laporan Biaya Ongkir (Selain Paxel)</a>
      <a class="cepat" href="<?= e(url('reports')) ?>"><span class="ic"><?= Icon::svg('download', 18) ?></span> Unduh laporan keuangan</a>
      <p class="muted" style="font-size:.79rem;display:flex;gap:7px;align-items:center;margin:12px 2px 0">
        <?= Icon::svg('shield', 15) ?> Link, rekening, SEO Google, dan QRIS bisa diubah kapan saja dari Pengaturan.</p>
    </div>
  </div>
</div>

<?php
  $labelRentang = ['30' => '30 hari terakhir', '90' => '90 hari terakhir', '365' => '1 tahun terakhir',
                   'semua' => 'Semua waktu', 'sendiri' => 'Rentang pilihan sendiri'];
  $rSekarang = (string)($f['rentang'] ?? '90');
?>
<form method="get" class="rentang-cepat" data-noguard>
  <input type="hidden" name="r" value="dashboard">
  <span class="ket">Tabel analisis di bawah dihitung untuk:</span>
  <select name="rentang" onchange="this.form.submit()">
    <?php foreach ($labelRentang as $k => $l): if ($k === 'sendiri' && $rSekarang !== 'sendiri') continue; ?>
      <option value="<?= e($k) ?>" <?= $rSekarang === $k ? 'selected' : '' ?>><?= e($l) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if ($rSekarang !== 'semua'): ?>
    <span class="ket"><?= e(Util::fmtDate($f['from'])) ?> – <?= e(Util::fmtDate($f['to'])) ?></span>
  <?php endif; ?>
</form>

<details class="box" <?= ($f['period_id'] || $rSekarang === 'sendiri') ? 'open' : '' ?>>
  <summary><?= Icon::svg('search', 15) ?> Filter tampilan angka</summary>
  <form method="get" style="margin-top:12px" data-noguard>
    <input type="hidden" name="r" value="dashboard">
    <input type="hidden" name="rentang" value="sendiri">
    <div class="grid g4">
      <div class="field"><label>Dari tanggal</label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
      <div class="field"><label>Sampai tanggal</label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
      <div class="field"><label>Periode invoice</label>
        <select name="period_id"><option value="">Semua periode</option>
          <?php foreach ($periods as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $f['period_id'] === (int)$p['id'] ? 'selected' : '' ?>><?= e(Periods::label($p)) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Trip / negara</label>
        <select name="trip_id"><option value="">Semua trip</option>
          <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $f['trip_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Sumber order</label>
        <select name="source"><option value="">Semua sumber</option>
          <?php foreach ($sources as $src): ?><option value="<?= e($src['name']) ?>" <?= $f['source'] === $src['name'] ? 'selected' : '' ?>><?= e($src['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Status invoice</label>
        <select name="status"><option value="">Semua status</option>
          <?php foreach (['draft','menunggu_validasi','siap_kirim','belum_bayar','dp','sebagian','lunas','lebih_bayar'] as $stx): ?>
            <option value="<?= e($stx) ?>" <?= $f['status'] === $stx ? 'selected' : '' ?>><?= e(Util::statusLabel($stx)) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Status packing</label>
        <select name="packing"><option value="">Semua</option>
          <?php foreach (OrderRepo::STATUSES as $stx): ?><option value="<?= e($stx) ?>" <?= $f['packing'] === $stx ? 'selected' : '' ?>><?= e(Util::statusLabel($stx)) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Kategori pengeluaran</label>
        <select name="category_id"><option value="">Semua kategori</option>
          <?php foreach ($kategoriList as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $f['category_id'] === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <div class="btn-group"><button class="btn" type="submit">Terapkan filter</button>
      <a class="btn ghost" href="<?= e(url('dashboard')) ?>">Reset</a></div>
  </form>
</details>

<div class="grid g2">
  <div class="card"><div class="hd"><h3>Arus kas 14 hari terakhir</h3></div><div class="bd" style="padding:0">
    <div class="tbl-wrap"><table class="tbl" style="min-width:420px">
      <thead><tr><th>Tanggal</th><th class="num">Masuk</th><th class="num">Keluar</th><th style="width:34%">Grafik</th></tr></thead>
      <tbody><?php foreach ($harian as $h): ?>
        <tr><td class="nowrap"><?= e(Util::fmtDate($h['tgl'])) ?></td>
          <td class="num"><?= $h['masuk'] ? rp($h['masuk']) : '<span class="muted">–</span>' ?></td>
          <td class="num"><?= $h['keluar'] ? rp($h['keluar']) : '<span class="muted">–</span>' ?></td>
          <td><div style="display:flex;flex-direction:column;gap:3px">
            <div style="height:7px;border-radius:99px;background:var(--mint-600);opacity:<?= $h['masuk'] ? 1 : .18 ?>;width:<?= max(2, (int)round($h['masuk'] / $maxKas * 100)) ?>%"></div>
            <div style="height:7px;border-radius:99px;background:var(--karang-500);opacity:<?= $h['keluar'] ? 1 : .18 ?>;width:<?= max(2, (int)round($h['keluar'] / $maxKas * 100)) ?>%"></div>
          </div></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div></div>

  <div class="card"><div class="hd"><h3>Pengeluaran per mata uang</h3>
    <?php if ($s['tanpa_kurs']): ?><span class="badge b-merah"><?= (int)$s['tanpa_kurs'] ?> belum berkurs</span><?php endif; ?></div>
    <div class="bd" style="padding:0">
      <?php if (!$perKurs): ?><div class="empty"><p>Belum ada pengeluaran tercatat.</p></div>
      <?php else: ?><div class="tbl-wrap"><table class="tbl" style="min-width:420px">
        <thead><tr><th>Mata uang</th><th class="num">Jumlah</th><th class="num">Nilai asli</th><th class="num">Nilai IDR</th><th class="num">Tanpa kurs</th></tr></thead>
        <tbody><?php foreach ($perKurs as $k): ?>
          <tr><td><b><?= e($k['currency']) ?></b></td><td class="num"><?= (int)$k['n'] ?></td>
            <td class="num"><?= Util::num($k['asli'], 2) ?></td><td class="num"><?= rp($k['idr']) ?></td>
            <td class="num"><?= $k['belum'] ? '<span class="badge b-merah">' . (int)$k['belum'] . '</span>' : '<span class="muted">0</span>' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div><?php endif; ?>
    </div>
  </div>
</div>

<div class="grid g2">
  <div class="card"><div class="hd"><h3>Order per sumber</h3></div><div class="bd" style="padding:0">
    <?php if (!$perSumber): ?><div class="empty"><p>Belum ada data.</p></div>
    <?php else: ?><div class="tbl-wrap"><table class="tbl" style="min-width:340px">
      <thead><tr><th>Sumber</th><th class="num">Baris</th><th class="num">Barang</th><th class="num">Nilai</th></tr></thead>
      <tbody><?php foreach ($perSumber as $ps): ?>
        <tr><td><?= e($ps['sumber']) ?></td><td class="num"><?= (int)$ps['n'] ?></td>
          <td class="num"><?= (int)$ps['qty'] ?></td><td class="num"><?= rp($ps['nilai']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
  </div></div>

  <div class="card"><div class="hd"><h3>Customer teratas</h3><a class="right muted" style="font-size:.82rem" href="<?= e(url('reports', ['tab' => 'customer'])) ?>">Semua</a></div>
    <div class="bd" style="padding:0">
      <?php if (!$topCust): ?><div class="empty"><p>Belum ada data.</p></div>
      <?php else: ?><div class="tbl-wrap"><table class="tbl" style="min-width:420px">
        <thead><tr><th>Customer</th><th class="num">Belanja</th><th class="num">Dibayar</th><th class="num">Sisa</th></tr></thead>
        <tbody><?php foreach ($topCust as $tc): ?>
          <tr><td class="potong"><a href="<?= e(url('customers/view', ['id' => $tc['id']])) ?>"><?= e($tc['invoice_name']) ?></a><?= Prioritas::lencana($tc) ?></td>
            <td class="num"><?= rp($tc['belanja']) ?></td><td class="num"><?= rp($tc['dibayar']) ?></td>
            <td class="num"><?= $tc['sisa'] > 0 ? '<b style="color:var(--merah-600)">' . rp($tc['sisa']) . '</b>' : '<span class="badge b-hijau">Lunas</span>' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div><?php endif; ?>
    </div>
  </div>
</div>

<div class="card"><div class="hd"><h3>Barang terlaris</h3></div><div class="bd" style="padding:0">
  <?php if (!$topBarang): ?><div class="empty"><p>Belum ada data.</p></div>
  <?php else: ?><div class="tbl-wrap"><table class="tbl" style="min-width:420px">
    <thead><tr><th>Nama barang</th><th class="num">Total qty</th><th class="num">Jumlah order</th><th class="num">Total nilai</th></tr></thead>
    <tbody><?php foreach ($topBarang as $tb): ?>
      <tr><td class="potong"><?= e($tb['item_name']) ?></td><td class="num"><b><?= (int)$tb['qty'] ?></b></td>
        <td class="num"><?= (int)$tb['baris'] ?></td><td class="num"><?= rp($tb['nilai']) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div></div>
