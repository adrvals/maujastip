<?php
/**
 * v32 — Layar Pilihan Saat Scan QR Paket dari Luar Web (Kamera HP Biasa):
 * Memilih masuk sebagai CUSTOMER (dengan nama pemilik paket) atau ADMIN (Mode Kirim & Scan Beruntun).
 */
$namaCust = (string)($c['invoice_name'] ?? 'Customer');
$sudahKirim = !empty($inv['shipped_at']);
?>
<div style="max-width:500px;margin:20px auto;padding:0 14px">
  <div class="kartu" style="padding:22px 20px;border-radius:18px;box-shadow:0 8px 24px rgba(22,36,74,.08);border:1px solid #E6E3F5">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px">
      <span class="badge b-biru" style="font-weight:800">📷 QR LABEL PAKET TERDETEKSI</span>
      <?php if ($sudahKirim): ?>
        <span class="badge b-hijau">✓ Sudah Didrop</span>
      <?php elseif ($resi !== ''): ?>
        <span class="badge b-kuning">🏷️ Siap Didrop</span>
      <?php else: ?>
        <span class="badge b-abu">📦 Sedang Diproses</span>
      <?php endif; ?>
    </div>

    <h2 style="margin:0 0 4px;font-size:1.35rem;color:#1E2150"><?= e($namaCust) ?></h2>
    <div class="mono muted" style="font-size:.88rem;margin-bottom:12px">
      Invoice: <b><?= e($inv['number']) ?></b>
      <?php if ($slotLabel !== ''): ?> · <span class="badge b-oranye"><?= e($slotLabel) ?></span><?php endif; ?>
    </div>

    <div style="padding:10px 14px;border-radius:12px;background:<?= e($eksInfo['warna_bg']) ?>;border:2px solid <?= e($eksInfo['warna_border']) ?>;color:<?= e($eksInfo['warna_teks']) ?>;margin-bottom:16px">
      <div style="font-size:.72rem;font-weight:800;opacity:.85">🚚 EKSPEDISI PILIHAN PENERIMA:</div>
      <div style="font-size:1.1rem;font-weight:900"><?= e($eksInfo['nama']) ?></div>
      <?php if ($resi !== ''): ?>
        <div class="mono" style="font-size:.84rem;margin-top:4px">Resi: <b><?= e($resi) ?></b></div>
      <?php endif; ?>
    </div>

    <p style="margin:0 0 12px;font-size:.9rem;font-weight:700;color:#232B4D;text-align:center">
      Silakan pilih ingin membuka paket ini sebagai:
    </p>

    <div style="display:flex;flex-direction:column;gap:10px">
      <!-- Pilihan 1: Masuk Sebagai Customer -->
      <a href="<?= e($urlCustMasuk) ?>" class="btn primary" style="min-height:54px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-decoration:none;border-radius:14px;padding:10px 16px;text-align:center">
        <span style="font-size:1rem;font-weight:800">👤 Masuk sebagai CUSTOMER: <?= e($namaCust) ?></span>
        <small style="font-weight:400;opacity:.92">
          <?= $sudahCust ? 'Sesi aktif — langsung buka rincian invoice &amp; lacak paket' : 'Verifikasi PIN / 4 digit WA untuk melihat invoice &amp; status pengiriman' ?>
        </small>
      </a>

      <!-- Pilihan 2: Masuk Sebagai Admin (Mode Tempel Resi / Mode Kirim) -->
      <a href="<?= e($urlAdminMode) ?>" class="btn ok" style="min-height:54px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-decoration:none;border-radius:14px;padding:10px 16px;text-align:center;background:#16244A;color:#fff;border-color:#16244A">
        <span style="font-size:1rem;font-weight:800">🛠️ Masuk sebagai ADMIN (Mode Kirim &amp; Scan Beruntun)</span>
        <small style="font-weight:400;opacity:.9">
          <?= $sudahAdmin ? ('Sudah login (' . e($namaAdmin) . ') — langsung buka paket &amp; scan barang berikutnya') : 'Login admin dulu, lalu otomatis lanjut scan beruntun di Mode Kirim' ?>
        </small>
      </a>

      <!-- Pilihan 3 Cepat: Langsung Mode Drop Ekspedisi Admin -->
      <a href="<?= e($urlAdminDrop) ?>" class="btn ghost" style="min-height:44px;display:flex;align-items:center;justify-content:center;text-decoration:none;border-radius:12px;font-weight:800;border:2px solid #16A34A;color:#15803D">
        🚚 Admin: Langsung Buka di Mode Drop Ekspedisi Cepat →
      </a>
    </div>
  </div>
</div>
