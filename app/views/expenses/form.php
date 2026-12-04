<?php
/** Form cepat pengeluaran — dirancang untuk diisi di HP. */
$sumberNow = $e['sumber'] ?? ($terakhir['sumber'] ?? 'pocket');
if (!isset(ExpenseRepo::SUMBER[$sumberNow])) $sumberNow = 'transfer';
$ccyNow = $e['currency'] ?? ($terakhir['currency'] ?? ($sumberNow === 'pocket' ? (array_key_first($pocket) ?: 'JPY') : 'IDR'));
$katNow = (int)($e['category_id'] ?? ($terakhir['category_id'] ?? 0));
$grupKat = ['modal' => [], 'operasional' => []];
foreach ($kategori as $k) $grupKat[($k['grup'] ?? '') === 'modal' ? 'modal' : 'operasional'][] = $k;
$infoPocket = [];
foreach ($pocket as $c => $p) $infoPocket[$c] = ['saldo' => $p['saldo'], 'kurs' => $p['kurs']];
$ikon = ['pocket' => '💴', 'cc' => '💳', 'tunai' => '💵', 'transfer' => '🏦'];
?>
<div class="page-head"><h1><?= $e ? 'Ubah Pengeluaran' : 'Catat Pengeluaran' ?></h1>
  <a class="btn ghost" href="<?= e(url('expenses')) ?>">← Daftar</a></div>

<form method="post" class="card form-hp" enctype="multipart/form-data" data-form-pengeluaran data-pocket-url="<?= e(url('expenses/pocket')) ?>"
      data-pocket='<?= e(json_encode($infoPocket)) ?>' data-kurs='<?= e(json_encode($kursHarian)) ?>'><?= Util::csrfField() ?>
  <?php if ($e): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
  <div class="bd">
    <div class="field"><label for="f-nama">Nama pengeluaran *</label>
      <input type="text" id="f-nama" name="description" value="<?= e($e['description'] ?? '') ?>" required placeholder="mis. Belanja Uniqlo, Taksi ke hotel" autocomplete="off" <?= $e ? '' : 'autofocus' ?>></div>

    <div class="hp-jumlah">
      <div class="field"><label for="f-jml">Jumlah *</label>
        <input type="text" id="f-jml" name="amount_original" inputmode="decimal" required placeholder="0" class="besar"
               value="<?= e($e ? rtrim(rtrim(number_format((float)$e['amount_original'], 2, ',', '.'), '0'), ',') : '') ?>"></div>
      <div class="field"><label for="f-ccy">Mata uang</label>
        <select id="f-ccy" name="currency">
          <?php foreach ($currencies as $c): ?><option value="<?= e($c['code']) ?>" data-base="<?= (int)$c['default_base'] ?>" <?= $ccyNow === $c['code'] ? 'selected' : '' ?>><?= e($c['code']) ?></option><?php endforeach; ?>
        </select></div>
    </div>

    <div class="field"><label>Bayar pakai *</label>
      <div class="pilih-sumber">
        <?php foreach (ExpenseRepo::SUMBER as $k => $lbl): ?>
          <label><input type="radio" name="sumber" value="<?= e($k) ?>" <?= $sumberNow === $k ? 'checked' : '' ?> required>
            <span><i><?= $ikon[$k] ?></i><?= e($lbl) ?></span></label>
        <?php endforeach; ?>
      </div>
      <div class="hint" data-info-sumber></div>
    </div>

    <div class="field" data-kotak-kurs>
      <label for="f-kurs">Kurs <span class="muted">(opsional)</span></label>
      <div class="row" style="gap:6px;flex-wrap:nowrap">
        <select name="rate_base" id="f-base" style="width:auto">
          <?php foreach (Fx::BASES as $b): ?><option value="<?= $b ?>" <?= (int)($e['rate_base'] ?? Fx::base($ccyNow)) === $b ? 'selected' : '' ?>><?= number_format($b, 0, ',', '.') ?></option><?php endforeach; ?></select>
        <span class="muted" data-kurs-ccy><?= e($ccyNow) ?> = Rp</span>
        <input type="text" id="f-kurs" name="rate" inputmode="decimal" placeholder="kosong = kurs harian"
               value="<?= e($e && $e['rate_source'] === 'override' ? Util::num($e['rate'], 2) : '') ?>">
      </div>
    </div>

    <div class="hp-preview" data-preview>—</div>

    <div class="grid g2">
      <div class="field"><label for="f-kat">Kategori *</label>
        <select id="f-kat" name="category_id" required><option value="">— pilih —</option>
          <?php foreach (['modal' => 'Modal barang (laba kotor)', 'operasional' => 'Biaya operasional (laba bersih)'] as $g => $gl): if (!$grupKat[$g]) continue; ?>
            <optgroup label="<?= e($gl) ?>">
            <?php foreach ($grupKat[$g] as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $katNow === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label for="f-tgl">Tanggal belanja *</label>
        <input type="date" id="f-tgl" name="tx_date" value="<?= e($e['tx_date'] ?? Util::today()) ?>" required></div>
    </div>

    <div class="field"><label>Foto struk <span class="muted">(opsional)</span></label>
      <?php if (!empty($e['receipt'])): ?><p class="kecil"><a href="<?= e(Util::asset($e['receipt'])) ?>" target="_blank">Lihat struk saat ini</a></p><?php endif; ?>
      <label class="unggah-struk"><input type="file" name="receipt" accept="image/*,.pdf" capture="environment"><span>📷 Foto / pilih struk</span></label></div>

    <details class="lainnya" <?= $e && ($e['vendor'] || $e['trip_id'] || $e['note']) ? 'open' : '' ?>><summary>Detail lain (toko, trip, catatan)</summary>
      <div class="grid g2" style="margin-top:10px">
        <div class="field"><label>Nama toko / vendor</label><input type="text" name="vendor" value="<?= e($e['vendor'] ?? '') ?>"></div>
        <div class="field"><label>Trip</label><select name="trip_id"><option value="0">— tanpa trip —</option>
          <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)($e ? ($e['trip_id'] ?? 0) : TripKerja::id()) === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="field"><label>Catatan</label><input type="text" name="note" value="<?= e($e['note'] ?? '') ?>"></div>
      <div class="field"><label>Alasan kurs khusus</label><input type="text" name="rate_note" value="<?= e($e['rate_source'] ?? '') === 'override' ? e($e['rate_note']) : '' ?>"></div>
    </details>

    <?php if ($e && (int)$e['bank_actual'] === 1): ?>
      <div class="field"><label>Nilai final dari bank / tagihan (Rp)</label><input type="text" name="amount_idr" class="rupiah" value="<?= e(number_format((float)$e['amount_idr'], 0, ',', '.')) ?>">
        <div class="hint">Sudah dicocokkan dengan mutasi / tagihan kartu kredit, jadi nilai rupiah ini yang dipakai.</div></div>
    <?php endif; ?>
  </div>
  <div class="ft btn-group form-hp-kaki">
    <button class="btn" type="submit">Simpan</button>
    <?php if (!$e): ?><button class="btn ghost" type="submit" name="lagi" value="1">Simpan & catat lagi</button><?php endif; ?>
  </div>
</form>

<?php if ($e): ?>
<form method="post" action="<?= e(url('expenses/delete')) ?>" class="card"><?= Util::csrfField() ?>
  <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
  <div class="bd row"><input type="text" name="reason" placeholder="Alasan penghapusan" style="flex:1;min-width:200px">
    <button class="btn danger" data-confirm="Hapus pengeluaran ini?">Hapus</button></div>
</form>
<?php endif; ?>
