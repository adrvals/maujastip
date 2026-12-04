<?php
/**
 * v45 Mode Scan QR & Kirim 3 Tahap Terkunci (Tata Letak Sejajar: 3 Tombol Mode di Kiri + Kamera Scan di Kanan, Fit di HP & Semua Device):
 *  1) 📦 Mode Siapkan Barang (Bongkar Koper / Sortir Plastik-Dus) — Tidak lompat ke Ready/Drop walau ke-scan berulang.
 *  2) 🏷️ Mode Paket Ready (Siap Kirim + Tempel Resi Opsional) — Tahan di tumpukan Ready walau jeda beberapa hari sebelum dikirim.
 *  3) 🚚 Mode Kirim / Drop Ekspedisi (Serah Terima Kurir) — 1x Scan langsung tercatat Sudah Dikirim.
 */
$siapDropN = (int)($siapDropN ?? count(KirimRepo::idsSiapDrop(TripKerja::id())));
$ringTahap = $ringTahap ?? KirimRepo::ringkasanTahap(TripKerja::id());
$kodeAwal = $awal ? Label::kode((int)$awal, (string)($awalSlot ?? '')) : '';
$modeGet = strtolower((string)Util::get('mode', 'siapkan'));
if ($modeGet === 'tempel') $modeGet = 'ready';
$modeAwal = in_array($modeGet, ['siapkan', 'ready', 'drop'], true) ? $modeGet : 'siapkan';
?>
<div class="mk-wrap" data-mode-kirim data-cari="<?= e(url('kirim/mode_cari')) ?>" data-aksi="<?= e(url('kirim/mode_aksi')) ?>"
     data-foto="<?= e(url('packing/foto_upload')) ?>" data-csrf="<?= e(Util::csrf()) ?>" data-awal="<?= (int)$awal ?>" data-awal-kode="<?= e($kodeAwal) ?>"
     data-mode-awal="<?= e($modeAwal) ?>" data-boleh-foto="<?= Auth::can('packing') ? '1' : '0' ?>">

  <div class="mk-kepala">
    <div>
      <h1>📷 Scan QR &amp; Mode Gudang</h1>
    </div>
    <div class="mk-kepala-aksi">
      <a class="btn sm ghost" href="<?= e(url('kirim/label')) ?>">🏷️ Label QR</a>
      <a class="btn sm ghost" href="<?= e(url('packing')) ?>">📦 Packing</a>
      <a class="btn sm ghost" href="<?= e(url('kirim')) ?>">🚚 Pengiriman</a>
      <a class="btn sm ok" href="<?= e(url('kirim/bukti_drop')) ?>">📋 Bukti Drop</a>
    </div>
  </div>

  <!-- Counter Ringkas 1 Baris -->
  <div class="mk-rekap-grid">
    <div class="mk-rekap-box mk-rekap-siap">
      <span class="mk-rekap-label">📦 Disiapkan</span>
      <b class="mk-rekap-angka" data-rekap-disiapkan><?= (int)($ringTahap['disiapkan'] ?? 0) ?></b>
    </div>
    <div class="mk-rekap-box mk-rekap-ready">
      <span class="mk-rekap-label">🏷️ Paket Ready</span>
      <b class="mk-rekap-angka" data-rekap-ready><?= (int)($ringTahap['ready'] ?? 0) ?></b>
    </div>
    <div class="mk-rekap-box mk-rekap-kirim">
      <span class="mk-rekap-label">🚚 Dikirim</span>
      <b class="mk-rekap-angka" data-rekap-dikirim><?= (int)($ringTahap['dikirim'] ?? 0) ?></b>
    </div>
  </div>

  <!-- COCKPIT SEJAJAR: Kiri = 3 Tombol Mode Scan, Kanan = Kamera Live Scan (Fit di HP & Semua Device) -->
  <div class="card mk-panel-mode">
    <div class="mk-cockpit-sejajar">
      <!-- Kolom Kiri: 3 Tombol Mode + Tombol Ketik Manual -->
      <div class="mk-kolom-mode">
        <div class="mk-pilihan-mode">
          <button type="button" class="mk-mode-btn <?= $modeAwal === 'siapkan' ? 'aktif' : '' ?>" data-pilih-mode="siapkan">
            <span class="mk-mode-nomor">TAHAP 1 · SORTIR</span>
            <span class="mk-mode-judul">📦 Siapkan</span>
            <small class="mk-mode-sub">Bongkar koper &amp; cek barang</small>
          </button>
          <button type="button" class="mk-mode-btn <?= $modeAwal === 'ready' ? 'aktif' : '' ?>" data-pilih-mode="ready">
            <span class="mk-mode-nomor">TAHAP 2 · SIAP KIRIM</span>
            <span class="mk-mode-judul">🏷️ Paket Ready</span>
            <small class="mk-mode-sub">Tumpukan dus + scan resi</small>
          </button>
          <button type="button" class="mk-mode-btn <?= $modeAwal === 'drop' ? 'aktif' : '' ?>" data-pilih-mode="drop">
            <span class="mk-mode-nomor">TAHAP 3 · KURIR</span>
            <span class="mk-mode-judul">🚚 Kirim (Drop)</span>
            <small class="mk-mode-sub">1× scan = Sudah Dikirim ✓</small>
          </button>
        </div>
        <button type="button" class="btn sm ghost mk-btn-ketik-mini" data-ketik>⌨️ Ketik / Scanner USB</button>
      </div>

      <!-- Kolom Kanan: Kamera Scan Sejajar -->
      <div class="mk-kolom-kamera">
        <div class="mk-scan" data-scan-kotak>
          <div id="mk-kamera"></div>
          <div class="mk-kamera-idle" data-kamera-idle>
            <span class="mk-idle-ikon">📷</span>
            <button type="button" class="btn primary sm mk-btn-nyala" data-kamera>Nyalakan Kamera</button>
            <small class="mk-idle-ket">Scan QR Label / Barcode Resi</small>
          </div>
          <button type="button" class="mk-btn-matikan" data-kamera-stop hidden title="Matikan kamera">⏹ Tutup</button>
          <div class="mk-info" data-info>Siap scan QR / Resi</div>
        </div>
      </div>
    </div>

    <form class="mk-ketik" data-form-ketik hidden autocomplete="off" style="margin-top:10px;margin-bottom:0">
      <input type="text" data-input inputmode="text" autocapitalize="characters" spellcheck="false" placeholder="Ketik / scan nomor invoice atau nomor resi lalu Enter" aria-label="Kode label, nomor invoice, atau nomor resi">
      <button class="btn primary sm" type="submit">Proses</button>
    </form>

    <div class="mk-filter-baris">
      <label class="mk-filter-label">
        <span>🛡️ Filter Kurir:</span>
        <select data-filter-eks class="mk-filter-select">
          <option value="">Semua Ekspedisi</option>
          <option value="co_resi">Khusus CO Shopee (JNE / POS / J&amp;T Cargo / JTR)</option>
          <option value="jnt">Khusus J&amp;T Express</option>
          <option value="paxel">Khusus Paxel</option>
          <option value="ojek">Khusus Ojek Instan</option>
        </select>
      </label>
      <div data-kotak-drop-semua class="mk-drop-semua" <?= $siapDropN > 0 ? '' : 'hidden' ?>>
        <button type="button" class="btn sm ok" data-btn-drop-semua>
          ✅ Kirim Semua Ready (<span data-angka-siap-drop><?= $siapDropN ?></span><span data-angka-siap-drop2 hidden><?= $siapDropN ?></span>)
        </button>
      </div>
    </div>
  </div>

  <!-- Banner Notifikasi Kilat Non-Blocking -->
  <div id="mk-notif-kilat" data-notif-kilat hidden class="mk-notif-kilat">
    <span data-notif-teks></span>
    <button type="button" class="btn sm ghost" data-notif-batal hidden style="background:#fff;padding:4px 10px;font-weight:800;flex-shrink:0">↶ Batal</button>
  </div>

  <div class="mk-langkah-info" data-petunjuk hidden></div>
  <div data-kartu aria-live="polite"></div>
  <div class="mk-riwayat-head" data-riwayat-judul hidden>
    <h3 class="mk-sub" style="margin:0">Barusan Diproses (<span data-jml-riwayat>0</span>)</h3>
    <a class="btn sm ghost" href="<?= e(url('kirim/bukti_drop')) ?>">📋 Bukti Drop →</a>
  </div>
  <ul class="mk-riwayat" data-riwayat></ul>
</div>
<script src="<?= e(Util::asset('assets/vendor/html5-qrcode.min.js')) ?>?v=2.3.8"></script>
<script src="<?= e(Util::asset('assets/v30-kirim.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/v30-kirim.js') ?>"></script>
