<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Bukti Serah Terima Drop Ekspedisi — <?= e(Settings::get('business_name', '@maujastipih')) ?></title>
<style>
  body { font-family: Arial, Helvetica, sans-serif; color: #1E2150; margin: 20px; font-size: 12px; }
  .kepala { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #1E2150; padding-bottom: 12px; margin-bottom: 14px; }
  .kepala h1 { margin: 0 0 4px; font-size: 18px; }
  .ringkasan { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
  .kotak { border: 1px solid #CBD5E1; border-radius: 8px; padding: 8px 12px; background: #F8FAFC; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
  th, td { border: 1px solid #94A3B8; padding: 6px 8px; text-align: left; vertical-align: top; }
  th { background: #1E2150; color: #fff; font-size: 11px; text-transform: uppercase; }
  .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; }
  .ttd { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 28px; page-break-inside: avoid; }
  .ttd-box { text-align: center; border: 1px dashed #94A3B8; border-radius: 10px; padding: 14px; }
  .ttd-ruang { height: 65px; }
  @media print { .no-print { display: none !important; } body { margin: 0; } }
</style>
</head>
<body>
<div class="no-print" style="margin-bottom:14px;display:flex;gap:8px">
  <button onclick="window.print()" style="padding:8px 16px;background:#5B5BD6;color:#fff;border:0;border-radius:8px;font-weight:700;cursor:pointer">🖨️ Cetak / Simpan PDF</button>
  <button onclick="window.close()" style="padding:8px 14px;background:#E2E8F0;color:#1E2150;border:0;border-radius:8px;font-weight:700;cursor:pointer">Tutup</button>
</div>

<div class="kepala">
  <div>
    <h1>BERITA ACARA &amp; BUKTI DROP PAKET KE EKSPEDISI</h1>
    <div><b><?= e(Settings::get('business_legal_name', 'MAU JASTIP IH')) ?> (<?= e(Settings::get('business_name', '@maujastipih')) ?>)</b></div>
    <?php if ($f['dari'] || $f['sampai']): ?>
      <div>Periode Drop: <b><?= e($f['dari'] ?: 'Awal') ?> s/d <?= e($f['sampai'] ?: 'Sekarang') ?></b></div>
    <?php endif; ?>
  </div>
  <div style="text-align:right">
    <div>Dicetak: <b><?= e(Util::fmtDateTime(Util::now())) ?></b></div>
    <div>Total Paket: <b><?= (int)$lap['total_paket'] ?> Invoice (<?= (int)$lap['total_koli'] ?> Koli)</b></div>
  </div>
</div>

<div class="ringkasan">
  <div class="kotak"><b>Total Paket:</b> <?= (int)$lap['total_paket'] ?> (<?= (int)$lap['total_koli'] ?> Koli)</div>
  <div class="kotak"><b>CO Shopee:</b> <?= (int)($lap['ringkasan']['co_resi'] ?? 0) ?></div>
  <div class="kotak"><b>J&amp;T Express:</b> <?= (int)($lap['ringkasan']['jnt'] ?? 0) ?></div>
  <div class="kotak"><b>Paxel:</b> <?= (int)($lap['ringkasan']['paxel'] ?? 0) ?></div>
  <div class="kotak"><b>Ojek Instan:</b> <?= (int)($lap['ringkasan']['ojek'] ?? 0) ?></div>
  <div class="kotak"><b>Ambil Sendiri:</b> <?= (int)($lap['ringkasan']['ambil'] ?? 0) ?></div>
</div>

<table>
  <thead>
    <tr>
      <th style="width:28px">No</th>
      <th>Waktu Drop</th>
      <th>No. Invoice</th>
      <th>Nama Customer / Penerima</th>
      <th>Ekspedisi Pilihan</th>
      <th>Nomor Resi</th>
      <th>Koli / Pcs</th>
      <th>Petugas</th>
    </tr>
  </thead>
  <tbody>
    <?php if (!$lap['rows']): ?>
      <tr><td colspan="8" style="text-align:center;padding:20px">Belum ada data paket yang didrop pada filter ini.</td></tr>
    <?php endif; ?>
    <?php foreach ($lap['rows'] as $idx => $r): ?>
      <tr>
        <td><?= $idx + 1 ?></td>
        <td><?= e(Util::fmtDateTime($r['shipped_at'])) ?></td>
        <td class="mono"><?= e($r['number']) ?></td>
        <td>
          <b><?= e($r['invoice_name']) ?></b>
          <?php if ($r['penerima'] !== $r['invoice_name']): ?><br><small>Penerima: <?= e($r['penerima']) ?></small><?php endif; ?>
        </td>
        <td><b><?= e($r['ekspedisi_teks']) ?></b></td>
        <td class="mono"><?= e($r['resi_teks']) ?></td>
        <td><?= (int)$r['jml_koli'] ?> koli (<?= (int)$r['total_pcs'] ?> pcs)</td>
        <td><?= e($r['shipped_by'] ?: 'admin') ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<div class="ttd">
  <div class="ttd-box">
    <b>Diserahkan Oleh (Tim <?= e(Settings::get('business_name', '@maujastipih')) ?>)</b>
    <div class="ttd-ruang"></div>
    <div>( ___________________________ )</div>
  </div>
  <div class="ttd-box">
    <b>Diterima Oleh (Petugas / Agen Ekspedisi)</b>
    <div class="ttd-ruang"></div>
    <div>( ___________________________ )</div>
  </div>
</div>
</body>
</html>
