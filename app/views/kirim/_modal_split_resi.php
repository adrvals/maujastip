<?php
/**
 * Partial Modal: Tambah Resi / Koli Pengiriman (v46)
 * Dipakai bersama di Menu Pengiriman -> Tab "Semua · Report kirim" (?r=kirim) dan Tab "J&T" (?r=shipping&method=jnt)
 * sehingga Admin tidak perlu bolak-balik ke Menu Packing untuk menambah resi / split kotak / split alamat.
 */
$modeHalaman = $modeHalaman ?? 'kirim'; // 'kirim' atau 'jnt'
?>
<div id="modal-split-resi" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,.55);backdrop-filter:blur(2px);align-items:center;justify-content:center;padding:14px">
  <div style="background:#fff;border-radius:14px;max-width:510px;width:100%;max-height:92vh;overflow-y:auto;box-shadow:0 20px 50px rgba(15,23,42,.25);border:1px solid #E2E8F0">
    <div style="padding:14px 18px;border-bottom:1px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between;gap:10px;background:#F8FAFC;border-radius:14px 14px 0 0">
      <div>
        <div style="font-weight:800;font-size:.98rem;color:#0F172A">➕ Tambah Resi / Koli Pengiriman</div>
        <div style="font-size:.78rem;color:#475569;margin-top:2px">
          Invoice <span class="badge b-biru mono" id="msr-inv-no" style="font-size:.72rem">—</span> · <b id="msr-inv-nama" style="color:#0F172A">—</b>
        </div>
      </div>
      <button type="button" id="msr-tutup" class="btn sm ghost" style="padding:4px 9px;font-size:.95rem;line-height:1" aria-label="Tutup">&times;</button>
    </div>

    <div style="padding:16px 18px;display:flex;flex-direction:column;gap:12px">
      <div>
        <label style="display:block;font-size:.76rem;font-weight:700;color:#475569;margin-bottom:4px">Nomor Resi Baru (Opsional — boleh dikosongkan dulu):</label>
        <input type="text" id="msr-resi-cepat" class="mono" placeholder="Ketik / scan resi jika sudah ada, atau kosongkan..." style="width:100%;padding:7px 10px;font-size:.84rem;border:1px solid #CBD5E1;border-radius:8px">
      </div>

      <div style="display:flex;flex-direction:column;gap:8px">
        <button type="button" id="msr-btn-jnt-sama" class="btn ok" style="width:100%;padding:10px 14px;display:flex;flex-direction:column;align-items:flex-start;gap:2px;text-align:left;border-radius:10px">
          <span style="font-weight:800;font-size:.88rem">📦 + Tambah Koli J&amp;T Baru (Alamat Sama)</span>
          <span style="font-size:.73rem;opacity:.92;font-weight:500">1 Klik langsung buat Koli J&amp;T berikutnya ke alamat yang sama (otomatis dapat QR Koli sendiri &amp; masuk daftar CSV J&amp;T).</span>
        </button>

        <?php if ($modeHalaman === 'kirim'): ?>
        <button type="button" id="msr-btn-co-sama" class="btn ghost" style="width:100%;padding:9px 14px;display:flex;flex-direction:column;align-items:flex-start;gap:2px;text-align:left;border-radius:10px;border:1px solid #CBD5E1">
          <span style="font-weight:800;font-size:.84rem;color:#C2410C">🛍️ + Tambah Resi CO Shopee Baru</span>
          <span style="font-size:.72rem;color:#64748B;font-weight:500">Tambah kolom resi kedua untuk invoice yang dibagi menjadi beberapa checkout Shopee.</span>
        </button>
        <?php endif; ?>
      </div>

      <div style="border-top:1px dashed #CBD5E1;padding-top:10px">
        <button type="button" id="msr-toggle-alamat2" class="btn sm ghost" style="width:100%;justify-content:space-between;padding:8px 12px;font-size:.8rem;font-weight:700;color:var(--peri-600);background:#EEF2FF;border:1px solid #C7D2FE;border-radius:8px">
          <span>📍 Kirim Koli J&amp;T ke Alamat ke-2 (Beda Penerima / Beda Alamat)</span>
          <span id="msr-toggle-panah">▾</span>
        </button>

        <div id="msr-box-alamat2" style="display:none;margin-top:10px;padding:12px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px">
            <div>
              <label style="display:block;font-size:.73rem;font-weight:700;color:#334155;margin-bottom:3px">Nama Penerima ke-2 *</label>
              <input type="text" id="msr-rec-nama" placeholder="Nama asli penerima..." style="width:100%;padding:6px 8px;font-size:.8rem">
            </div>
            <div>
              <label style="display:block;font-size:.73rem;font-weight:700;color:#334155;margin-bottom:3px">No. WhatsApp Penerima</label>
              <input type="text" id="msr-rec-wa" placeholder="08..." style="width:100%;padding:6px 8px;font-size:.8rem">
            </div>
          </div>

          <div style="margin-bottom:8px;position:relative">
            <label style="display:block;font-size:.73rem;font-weight:700;color:#334155;margin-bottom:3px">Cari Kecamatan / Kota J&amp;T (7.323 Kecamatan Resmi):</label>
            <input type="search" id="msr-cari-area" placeholder="🔍 Ketik kecamatan atau kota tujuan ke-2..." style="width:100%;padding:6px 8px;font-size:.8rem">
            <div id="msr-hasil-area" style="max-height:145px;overflow-y:auto;font-size:.76rem;border:1px solid #CBD5E1;border-radius:6px;background:#fff;margin-top:3px;display:none"></div>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;margin-bottom:8px">
            <div>
              <label style="display:block;font-size:.7rem;color:#64748B;margin-bottom:2px">Provinsi</label>
              <input type="text" id="msr-prov" placeholder="Provinsi" style="width:100%;padding:5px 7px;font-size:.76rem">
            </div>
            <div>
              <label style="display:block;font-size:.7rem;color:#64748B;margin-bottom:2px">Kota / Kab.</label>
              <input type="text" id="msr-kota" placeholder="Kota/Kab." style="width:100%;padding:5px 7px;font-size:.76rem">
            </div>
            <div>
              <label style="display:block;font-size:.7rem;color:#64748B;margin-bottom:2px">Kecamatan</label>
              <input type="text" id="msr-kec" placeholder="Kecamatan" style="width:100%;padding:5px 7px;font-size:.76rem">
            </div>
          </div>

          <div style="margin-bottom:8px">
            <label style="display:block;font-size:.73rem;font-weight:700;color:#334155;margin-bottom:3px">Alamat Lengkap Tujuan ke-2 *</label>
            <textarea id="msr-alamat" rows="2" placeholder="Jalan, nomor rumah, RT/RW, kelurahan, patokan..." style="width:100%;padding:6px 8px;font-size:.8rem"></textarea>
          </div>

          <div style="display:grid;grid-template-columns:80px 1fr 1fr;gap:6px;margin-bottom:10px">
            <div>
              <label style="display:block;font-size:.7rem;color:#64748B;margin-bottom:2px">Berat (kg)</label>
              <input type="number" id="msr-berat" step="0.5" min="0.5" value="1" style="width:100%;padding:5px 7px;font-size:.8rem;font-weight:700;text-align:center">
            </div>
            <div>
              <label style="display:block;font-size:.7rem;color:#64748B;margin-bottom:2px">Kategori J&amp;T</label>
              <select id="msr-kategori" style="width:100%;padding:5px 6px;font-size:.78rem">
                <?php foreach (JntArea::KATEGORI_PILIHAN as $kk => $kl): ?>
                  <option value="<?= e($kk) ?>"><?= e($kl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label style="display:block;font-size:.7rem;color:#64748B;margin-bottom:2px">Catatan Koli</label>
              <input type="text" id="msr-catatan" placeholder="Mis: Rumah Ibu" style="width:100%;padding:5px 7px;font-size:.78rem">
            </div>
          </div>

          <button type="button" id="msr-btn-simpan-alamat2" class="btn primary" style="width:100%;padding:8px 12px;font-weight:700;font-size:.82rem">
            ✓ Simpan &amp; Buat Koli J&amp;T ke Alamat ke-2
          </button>
        </div>
      </div>
    </div>
  </div>
</div>
