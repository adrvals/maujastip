<div class="page-head">
  <h1>📚 Database Harga Barang (Seluruh Trip &amp; Negara)</h1>
  <div class="btn-group">
    <button type="button" class="btn sm primary" data-kalk-buka>🧮 Buka Kalkulator Cepat</button>
    <a class="btn ghost sm" href="<?= e(url('kalkulator')) ?>">Halaman Kalkulator</a>
    <a class="btn ghost sm" href="<?= e(url('orders/bulk')) ?>">✎ Tulis Cepat</a>
  </div>
</div>

<!-- Pintasan Cepat Pilih Negara (Jepang, Vietnam, dll.) -->
<div class="filter-chips" style="margin-bottom:12px">
  <a href="<?= e(url('kalkulator/database', ['q' => $q, 'sumber_db' => $fSumber])) ?>" class="<?= $fNegara === '' && $fTrip < 0 ? 'on' : '' ?>">
    <b>🌏 Semua Negara</b>
    <small>Seluruh riwayat MJI</small>
  </a>
  <?php foreach ($negaraMap as $kodeNeg => $lblNeg): ?>
    <a href="<?= e(url('kalkulator/database', ['negara' => $kodeNeg, 'q' => $q, 'sumber_db' => $fSumber])) ?>" class="<?= $fNegara === $kodeNeg ? 'on' : '' ?>">
      <b><?= e($lblNeg) ?></b>
      <small>Filter negara</small>
    </a>
  <?php endforeach; ?>
</div>

<form method="get" class="card" data-noguard>
  <input type="hidden" name="r" value="kalkulator/database">
  <div class="bd">
    <div class="grid g4">
      <div class="field">
        <label>Cari Nama Barang / Toko</label>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="mis. KitKat, Uniqlo, Donki…">
      </div>
      <div class="field">
        <label>Negara Tujuan</label>
        <select name="negara">
          <option value="">🌏 Semua Negara</option>
          <?php foreach ($negaraMap as $kodeNeg => $lblNeg): ?>
            <option value="<?= e($kodeNeg) ?>" <?= $fNegara === $kodeNeg ? 'selected' : '' ?>><?= e($lblNeg) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Buku Trip / Batch</label>
        <select name="trip">
          <option value="-1" <?= $fTrip < 0 ? 'selected' : '' ?>>📚 Semua Buku Trip</option>
          <?php foreach ($tripsAll as $tr): ?>
            <option value="<?= (int)$tr['id'] ?>" <?= $fTrip === (int)$tr['id'] ? 'selected' : '' ?>>
              <?= e($tr['name'] . (empty($tr['closed_at']) ? ' (Aktif)' : '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Sumber Referensi</label>
        <select name="sumber_db">
          <option value="" <?= $fSumber === '' ? 'selected' : '' ?>>Semua (Kalkulator + Pernah Terjual)</option>
          <option value="kalk" <?= $fSumber === 'kalk' ? 'selected' : '' ?>>Ada Catatan HPP Kalkulator</option>
          <option value="terjual" <?= $fSumber === 'terjual' ? 'selected' : '' ?>>Pernah Terjual di Invoice</option>
        </select>
      </div>
    </div>
    <div class="btn-group" style="align-items:center">
      <button class="btn" type="submit">Tampilkan</button>
      <a class="btn ghost" href="<?= e(url('kalkulator/database')) ?>">Reset</a>
      <span class="muted kecil" style="margin-left:auto">
        Menampilkan <b><?= number_format(count($itemsDb), 0, ',', '.') ?></b> barang unik ·
        <i>Saran otomatis di Tulis Cepat &amp; Order tetap hanya memakai harga terbaru dari Buku Trip yang sedang berjalan.</i>
      </span>
    </div>
  </div>
</form>

<div class="card">
  <div class="bd" style="padding:0">
    <?php if (!$itemsDb): ?>
      <div class="empty">
        <div class="big">📚</div>
        <p>Belum ada data barang yang cocok dengan filter ini.</p>
        <button type="button" class="btn" data-kalk-buka>🧮 Catat Barang di Kalkulator</button>
      </div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl kartu-hp" style="min-width:0">
          <thead>
            <tr>
              <th>Nama Barang &amp; Toko</th>
              <th>Negara / Trip Terakhir</th>
              <th>Modal Asli &amp; HPP</th>
              <th class="num">Harga Jual Terbaru</th>
              <th>Referensi ("Dulu vs Sekarang")</th>
              <th class="num">Total Terjual</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($itemsDb as $it):
              $selisih = $it['harga_lalu'] > 0 ? ($it['harga_terbaru'] - $it['harga_lalu']) : 0;
              $unitLbl = $it['mode_unit'] === 'ecer' ? ('ECER 1/' . max(1, (int)$it['isi_pack'])) : strtoupper((string)$it['mode_unit']);
            ?>
              <tr>
                <td class="kartu-judul" data-label="Barang">
                  <div class="kartu-isi">
                    <b><?= e($it['item_name']) ?></b>
                    <?php if ($it['ada_kalk']): ?><span class="badge b-biru" style="font-size:.65rem;padding:1px 6px;margin-left:4px"><?= e($unitLbl) ?></span><?php endif; ?>
                    <?php if ($it['detail_toko'] !== ''): ?>
                      <div class="kecil" style="color:var(--peri-700);font-weight:700;margin-top:2px">📍 Toko/Ket: <?= e($it['detail_toko']) ?></div>
                    <?php endif; ?>
                  </div>
                </td>
                <td data-label="Negara / Trip">
                  <div class="kartu-isi">
                    <span class="badge b-ungu"><?= e($it['negara_label']) ?></span>
                    <div class="muted kecil" style="margin-top:2px"><?= e($it['trip_nama']) ?><?= $it['last_date'] ? ' · ' . e(Util::fmtDate($it['last_date'])) : '' ?></div>
                  </div>
                </td>
                <td data-label="Modal & HPP">
                  <div class="kartu-isi">
                    <?php if ($it['valas_price'] > 0 || $it['hpp_unit'] > 0): ?>
                      <div><b>Asli: <?= number_format($it['valas_price'], $it['valas_price'] < 10 ? 2 : 0, ',', '.') ?> <?= e($it['ccy']) ?></b><?= $it['weight_gr'] > 0 ? ' · ' . (int)round($it['weight_gr']) . 'g' : '' ?></div>
                      <small class="muted">HPP <?= rp($it['hpp_unit']) ?> · Fee <?= rp($it['fee_unit']) ?></small>
                    <?php else: ?>
                      <span class="muted kecil">Dari riwayat order invoice</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="num" data-label="Harga Terbaru">
                  <div class="kartu-isi">
                    <b style="font-size:.98rem;color:var(--navy)"><?= rp($it['harga_terbaru']) ?></b>
                  </div>
                </td>
                <td data-label="Riwayat Harga">
                  <div class="kartu-isi">
                    <?php if ($it['harga_lalu'] > 0 && abs($selisih) >= 500): ?>
                      <?php if ($selisih > 0): ?>
                        <span class="badge b-kuning">📈 Naik +<?= rp($selisih) ?></span>
                        <div class="muted kecil" style="margin-top:2px">Dulu: <b><?= rp($it['harga_lalu']) ?></b></div>
                      <?php else: ?>
                        <span class="badge b-hijau">📉 Turun <?= rp(abs($selisih)) ?></span>
                        <div class="muted kecil" style="margin-top:2px">Dulu: <b><?= rp($it['harga_lalu']) ?></b></div>
                      <?php endif; ?>
                    <?php elseif ($it['harga_max'] > $it['harga_min'] + 500): ?>
                      <span class="badge b-biru">Rentang Harga</span>
                      <div class="muted kecil" style="margin-top:2px"><?= rp($it['harga_min']) ?> – <?= rp($it['harga_max']) ?></div>
                    <?php else: ?>
                      <span class="badge b-abu">Harga Stabil</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="num" data-label="Total Terjual">
                  <div class="kartu-isi">
                    <?php if ($it['total_pcs'] > 0): ?>
                      <b><?= number_format($it['total_pcs'], 0, ',', '.') ?> pcs</b>
                      <div class="muted kecil"><?= number_format($it['jml_order'], 0, ',', '.') ?>× order</div>
                    <?php else: ?>
                      <span class="muted kecil">Catatan Kalkulator</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="nowrap kartu-kontrol" data-label="Aksi">
                  <div class="kartu-isi">
                    <div class="btn-group">
                      <button type="button" class="btn sm ghost"
                              data-kalk-muat-item
                              data-nama="<?= e($it['item_name']) ?>"
                              data-detail="<?= e($it['detail_toko']) ?>"
                              data-valas="<?= e((string)$it['valas_price']) ?>"
                              data-berat="<?= e((string)$it['weight_gr']) ?>"
                              data-fee="<?= e((string)$it['fee_unit']) ?>"
                              data-mode="<?= e($it['mode_unit']) ?>"
                              data-isi="<?= (int)$it['isi_pack'] ?>"
                              data-harga-lalu="<?= (int)round($it['harga_terbaru']) ?>"
                              title="Masukkan barang ini ke Kalkulator untuk dihitung ulang dengan kurs trip sekarang">
                        🧮 Hitung Ulang
                      </button>
                      <button type="button" class="btn sm ghost" data-copy="<?= (int)round($it['harga_terbaru']) ?>">📋 Salin</button>
                    </div>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
