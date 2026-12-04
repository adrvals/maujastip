<?php
/**
 * Widget Kalkulator Cepat Harga Jastip Super Ringkas (v39)
 * 100% Real Data per Buku Trip (tanpa angka asumsi/halusinasi).
 */
if (!function_exists('kalkulator_data_awal')) require_once APP_PATH . '/modules/kalkulator.php';
$kd = $kd ?? kalkulator_data_awal();
$idSuf = $idSuf ?? 'utama';
$targetKg = (float)($kd['target_kg'] ?? 0);
$costTrip = (float)($kd['cost_trip'] ?? 0);
$kursAwal = (float)($kd['kurs'] ?? 0);
$bebanPerKgAwal = ($targetKg > 0 && $costTrip > 0) ? round($costTrip / $targetKg) : 0;
$bebanPerGrAwal = $bebanPerKgAwal / 1000;
$itemsAwal = $kd['items'] ?? kalkulator_daftar_barang((int)$kd['trip_id']);
$pilihanTrip = $kd['pilihan_trip'] ?? TripKerja::pilihan();
$terpakaiKg = (float)($kd['terpakai_kg'] ?? 0);
$persenBagasi = $targetKg > 0 ? min(100, (int)round($terpakaiKg * 100 / $targetKg)) : 0;
$sudahDiatur = !empty($kd['sudah_diatur']);
?>
<div class="kalk-box" data-kalk-root
     data-simpan-url="<?= e(url('kalkulator/simpan')) ?>"
     data-ganti-trip-url="<?= e(url('kalkulator/ganti_trip')) ?>"
     data-catat-url="<?= e(url('kalkulator/catat_barang')) ?>"
     data-saklar-url="<?= e(url('kalkulator/saklar_order')) ?>"
     data-hapus-url="<?= e(url('kalkulator/hapus_barang')) ?>"
     data-trip-id="<?= (int)$kd['trip_id'] ?>"
     data-ccy="<?= e($kd['ccy']) ?>"
     data-terpakai-kg="<?= e((string)$terpakaiKg) ?>"
     data-csrf="<?= e(Util::csrf()) ?>"
     data-items-awal="<?= e(json_encode($itemsAwal, JSON_UNESCAPED_UNICODE)) ?>"
     data-histori-ref="<?= e(json_encode($kd['histori_ref'] ?? [], JSON_UNESCAPED_UNICODE)) ?>">

  <!-- Pita Tipis Pengaturan Awal (Diisi 1x Saja di Awal per Buku Trip) & Meteran Bagasi -->
  <div class="kalk-pita-patokan">
    <div class="kalk-pita-baris">
      <div class="kalk-pita-kiri">
        <span class="kalk-buku-label">📒</span>
        <select class="kalk-pilih-trip" data-kalk-pilih-trip aria-label="Pilih Buku Trip Kalkulator">
          <?php foreach ($pilihanTrip as $pt): ?>
            <option value="<?= (int)$pt['id'] ?>" <?= (int)$pt['id'] === (int)$kd['trip_id'] ? 'selected' : '' ?>>
              <?= e(($pt['jalan'] ? '● ' : '') . $pt['nama'] . ($pt['jalan'] ? '' : ' (lama)')) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <span class="kalk-pita-info" data-kalk-beban-badge>
          <?php if ($kursAwal > 0): ?>
            1 <b data-kalk-ccy-teks><?= e($kd['ccy']) ?></b> = Rp <?= number_format($kursAwal, $kursAwal < 10 ? 2 : 0, ',', '.') ?>
            · Berat <b>Rp <?= number_format($bebanPerGrAwal, 0, ',', '.') ?>/gr</b>
          <?php else: ?>
            <span style="color:#B45309;font-weight:700">⚠️ Isi Kurs &amp; Target Kg awal trip di bawah</span>
          <?php endif; ?>
        </span>
      </div>
      <button type="button" class="kalk-btn-atur" data-kalk-toggle-patokan title="Atur patokan Kurs, Biaya Operasional & Target Kiloan">
        ⚙️ Atur ▾
      </button>
    </div>

    <!-- Meteran Target Kiloan Bagasi -->
    <div class="kalk-bagasi-bar">
      <div class="kalk-bagasi-teks">
        <span>🎒 Realisasi Bagasi Trip (<span data-kalk-pcs-info><?= (int)($kd['total_pcs'] ?? 0) ?></span> pcs order):</span>
        <b data-kalk-bagasi-info>
          <?= number_format($terpakaiKg, 1, ',', '.') ?> / <?= $targetKg > 0 ? number_format($targetKg, 0, ',', '.') . ' kg (' . $persenBagasi . '%)' : 'Target Kg belum diisi' ?>
        </b>
      </div>
      <div class="kalk-bagasi-track">
        <div class="kalk-bagasi-fill <?= $persenBagasi >= 100 ? 'penuh' : ($persenBagasi >= 80 ? 'hampir' : '') ?>" data-kalk-bagasi-fill style="width:<?= $persenBagasi ?>%"></div>
      </div>
    </div>

    <!-- Kotak Input Kurs, Biaya Operasional & Target Kg (Cukup Diisi 1x di Awal Trip, Lalu Terlipat Otomatis) -->
    <div class="kalk-patokan-form" data-kalk-patokan-box <?= $sudahDiatur ? 'hidden' : '' ?>>
      <div class="kalk-baris-3">
        <div class="kalk-kol">
          <label>Kurs 1 <span data-kalk-ccy-lbl><?= e($kd['ccy']) ?></span> (Rp)</label>
          <input type="text" class="num" data-kalk-kurs value="<?= $kursAwal > 0 ? e(rtrim(rtrim(number_format($kursAwal, 2, ',', '.'), '0'), ',')) : '' ?>" inputmode="decimal" placeholder="Isi kurs">
        </div>
        <div class="kalk-kol">
          <label>Total Cost Trip (Rp)</label>
          <input type="text" class="rupiah num" data-kalk-cost value="<?= $costTrip > 0 ? e(number_format($costTrip, 0, ',', '.')) : '' ?>" inputmode="numeric" placeholder="0">
        </div>
        <div class="kalk-kol">
          <label>Target Bagasi (Kg)</label>
          <input type="number" step="0.5" min="0" class="num" data-kalk-target-kg value="<?= $targetKg > 0 ? e((string)$targetKg) : '' ?>" inputmode="decimal" placeholder="mis. 100">
        </div>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:6px">
        <small class="muted" style="font-size:.72rem">
          Tersimpan otomatis untuk buku <b data-kalk-nama-trip><?= e($kd['trip_nama']) ?></b>.
          <span data-kalk-nyata-wrap <?= $kd['pengeluaran_nyata'] > 0 ? '' : 'hidden' ?>>
            · Real pengeluaran operasional tercatat: <button type="button" class="kalk-link-kecil" data-kalk-pakai-nyata="<?= (int)round($kd['pengeluaran_nyata']) ?>">Pakai <?= e(rp($kd['pengeluaran_nyata'])) ?></button>
          </span>
        </small>
        <button type="button" class="kalk-btn-atur" data-kalk-tutup-patokan style="background:var(--peri-600);color:#fff;border-color:var(--peri-600)">✓ Simpan &amp; Lipat</button>
      </div>
    </div>
  </div>

  <!-- 1. HITUNG BARANG (Paling Atas — Sejajar 3 Kolom Menyamping di HP & Laptop) -->
  <div class="kalk-sec-utama">
    <div class="kalk-baris-3">
      <div class="kalk-kol">
        <label data-kalk-lbl-modal>Harga Asli (<span data-kalk-ccy-input><?= e($kd['ccy']) ?></span>)</label>
        <input type="text" class="rupiah num kalk-input-utama" data-kalk-valas value="" inputmode="decimal" placeholder="0">
        <small class="kalk-sub-kecil" data-kalk-rupiah-dasar>= Rp 0</small>
      </div>
      <div class="kalk-kol">
        <label data-kalk-lbl-berat>Berat (Gram)</label>
        <input type="number" step="any" min="0" class="num kalk-input-utama" data-kalk-berat value="" inputmode="decimal" placeholder="gr">
        <input type="hidden" data-kalk-satuan-berat value="gr">
        <small class="kalk-sub-kecil" data-kalk-beban-rp>Beban Rp 0</small>
      </div>
      <div class="kalk-kol">
        <label data-kalk-lbl-fee>Fee Bersih (Rp)</label>
        <input type="text" class="rupiah num kalk-input-utama" data-kalk-fee value="" inputmode="numeric" placeholder="0">
        <small class="kalk-sub-kecil">HPP: <b data-kalk-r-hpp-mini>Rp 0</b></small>
      </div>
    </div>

    <!-- Chip Cepat Berat & Fee + Reset -->
    <div class="kalk-pintas-baris">
      <?php foreach ([100 => '100g', 200 => '200g', 250 => '250g', 500 => '500g', 1000 => '1kg'] as $grVal => $grLbl): ?>
        <button type="button" class="kalk-mini-chip" data-kalk-set-gram="<?= $grVal ?>"><?= $grLbl ?></button>
      <?php endforeach; ?>
      <span class="kalk-pintas-pemisah">|</span>
      <?php foreach ([10000 => '+10rb', 15000 => '+15rb', 20000 => '+20rb', 30000 => '+30rb', 50000 => '+50rb'] as $fVal => $fLbl): ?>
        <button type="button" class="kalk-mini-chip fee" data-kalk-set-fee="<?= $fVal ?>"><?= $fLbl ?></button>
      <?php endforeach; ?>
      <button type="button" class="kalk-mini-chip reset" data-kalk-reset title="Kosongkan angka">↺ Reset</button>
    </div>
  </div>

  <!-- 2. KATEGORI BARANG (Sejajar 3 Tombol Pipih Menyamping) -->
  <div class="kalk-mode-baris" role="group" aria-label="Kategori satuan barang">
    <button type="button" class="kalk-mode-pil on" data-kalk-mode="pcs">📦 PCS / Satuan</button>
    <button type="button" class="kalk-mode-pil" data-kalk-mode="pack">🛍️ PACK Utuh</button>
    <button type="button" class="kalk-mode-pil" data-kalk-mode="ecer">🍬 ECER (Buka Pack)</button>
  </div>

  <!-- Muncul khusus saat pilih ECER (Buka Pack) -->
  <div class="kalk-ecer-strip" data-kalk-ecer-wrap hidden>
    <span>1 Pack dibuka isi berapa pcs?</span>
    <input type="number" min="2" step="1" class="num" data-kalk-isi-pack value="10" inputmode="numeric" style="width:68px;padding:4px 8px;min-height:32px;font-weight:800">
    <div class="kalk-chip-baris">
      <?php foreach ([4, 6, 8, 10, 12, 15, 20] as $isiP): ?>
        <button type="button" class="kalk-mini-chip" data-kalk-set-isi="<?= $isiP ?>"><?= $isiP ?></button>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- 3. KOTAK BIRU GELAP HASIL HARGA (Clean Look + Rincian Jadi Dropdown + Tombol Catat di Sebelah Salin) -->
  <div class="kalk-hasil-clean">
    <div class="kalk-hasil-utama">
      <div class="kalk-hasil-kiri">
        <small class="kalk-total-label" data-kalk-total-label>HARGA JUAL KE CUSTOMER (PER PCS)</small>
        <div class="kalk-total-angka" data-kalk-hasil-akhir>Rp 0</div>
        <div class="kalk-sub-aksi-kiri">
          <button type="button" class="kalk-rincian-btn" data-kalk-toggle-rincian>▾ Rincian HPP</button>
          <span class="kalk-bulat-inline" data-kalk-bulat-wrap hidden>
            · Bulat: <b data-kalk-hasil-bulat>Rp 0</b>
            <button type="button" class="kalk-salin-kecil" data-kalk-salin-bulat>Salin</button>
          </span>
        </div>
      </div>
      <div class="kalk-hasil-tombol">
        <button type="button" class="btn karang sm kalk-btn-aksi" data-kalk-salin>📋 Salin Harga</button>
        <button type="button" class="btn ghost sm kalk-btn-aksi kalk-btn-catat" data-kalk-salin-spill title="Salin format teks spill siap tempel ke WA/IG/Telegram">📢 Salin Spill</button>
        <button type="button" class="btn ghost sm kalk-btn-aksi kalk-btn-catat" data-kalk-toggle-catat>💾 Catat Harga ▾</button>
      </div>
    </div>

    <!-- Dropdown Rincian HPP (Harga Asli x Kurs, Beban Berat, Total HPP, Fee) -->
    <div class="kalk-rincian-dropdown" data-kalk-rincian-box hidden>
      <div class="kalk-baris"><span>Harga Asli × Kurs (<span data-kalk-r-unit>per pcs</span>)</span><b data-kalk-r-modal>Rp 0</b></div>
      <div class="kalk-baris"><span>+ Beban Berat (<span data-kalk-r-berat-info>0 gr</span>)</span><b data-kalk-r-berat>Rp 0</b></div>
      <div class="kalk-baris kalk-baris-hpp"><span>= Total Modal Bersih (HPP)</span><b data-kalk-r-hpp>Rp 0</b></div>
      <div class="kalk-baris"><span>+ Fee Bersih yang Diinginkan</span><b style="color:#34D399" data-kalk-r-fee>Rp 0</b></div>
      <div class="kalk-baris" data-kalk-r-pack-baris hidden><span>Info 1 Pack (<span data-kalk-r-pack-isi>10</span> ecer)</span><b data-kalk-r-pack-total>Rp 0</b></div>
    </div>

    <!-- Dropdown Form Catat Harga (Muncul saat tombol "💾 Catat Harga ▾" diklik) -->
    <div class="kalk-catat-dropdown" data-kalk-catat-box hidden>
      <div class="kalk-baris-2">
        <div class="kalk-kol">
          <label>Nama Barang *</label>
          <input type="text" data-kalk-nama-barang list="kalk-nama-unik-<?= e($idSuf) ?>" placeholder="mis. KITKAT MATCHA">
          <datalist id="kalk-nama-unik-<?= e($idSuf) ?>" data-kalk-datalist-nama></datalist>
        </div>
        <div class="kalk-kol">
          <label>Nama Toko / Varian (Perbandingan)</label>
          <input type="text" data-kalk-detail-barang placeholder="mis. Donki / Aeon / Matsumoto">
        </div>
      </div>
      <div data-kalk-info-lalu hidden style="margin-top:6px;padding:6px 10px;border-radius:8px;background:rgba(255,255,255,.14);font-size:.75rem;color:#FEF3C7;line-height:1.35"></div>
      <div class="kalk-catat-bawah">
        <label class="chk" style="margin:0;color:#fff;font-size:.8rem">
          <input type="checkbox" data-kalk-ada-order checked>
          <span>🔥 <b>Ada yang Order</b> <small style="opacity:.85">(aktifkan jadi saran di Tulis Cepat &amp; Order)</small></span>
        </label>
        <button type="button" class="btn ok sm" data-kalk-catat-db>💾 Simpan Catatan</button>
      </div>
    </div>
  </div>

  <!-- 4. DROPDOWN DATABASE CATATAN HARGA & PERBANDINGAN TOKO -->
  <div class="kalk-db-wrap">
    <button type="button" class="kalk-db-toggle" data-kalk-toggle-db>
      <span>📂 Database Catatan Harga &amp; Perbandingan Toko (<b data-kalk-db-count><?= count($itemsAwal) ?></b> barang)</span>
      <span data-kalk-db-panah>▾</span>
    </button>
    <div class="kalk-db-body" data-kalk-db-box hidden>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
        <small class="muted" style="font-size:.74rem">Beberapa toko otomatis ditandai <b>🏷️ Termurah</b>. <a href="<?= e(url('kalkulator/database')) ?>" style="font-weight:800;color:var(--peri-700)">📚 Buka Database Harga Semua Trip →</a></small>
        <input type="search" data-kalk-cari-db placeholder="Cari barang / toko…" style="max-width:200px;padding:5px 10px;font-size:.8rem;min-height:32px">
      </div>
      <div class="kalk-riwayat-list" data-kalk-db-list></div>
    </div>
  </div>
</div>
