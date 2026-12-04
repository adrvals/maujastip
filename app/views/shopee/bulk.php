<div class="page-head"><h1>CO Shopee — Tulis Cepat</h1>
  <a class="btn ghost" href="<?= e(url('shopee')) ?>">← Daftar CO Shopee</a></div>

<form method="post" class="card" data-shopee-tabel data-cari="<?= e(url('shopee/cari')) ?>">
  <?= Util::csrfField() ?>
  <input type="hidden" name="batch" value="<?= e($batch) ?>">
  <input type="hidden" name="tabel_json" value="">
  <div class="hd"><h3>Isi satu baris per customer</h3>
    <span class="muted kecil">Saldo yang dipilih otomatis jadi pembayaran & memotong invoice aktif customer. <b>Tanpa saldo</b> = hanya numpang gratis ongkir. <b>Isi nanti</b> = saldo belum tahu, diisi belakangan di tab CO Shopee.</span></div>
  <div class="bd" style="padding:0">
    <div class="tbl-wrap"><table class="tbl tbl-isi" style="min-width:900px">
      <thead><tr><th style="width:36px">#</th><th style="min-width:210px">Nama customer</th><th style="width:170px">Ekspedisi</th>
        <th style="min-width:170px">Saldo checkout</th><th style="width:170px">Resi <span class="muted">(opsional)</span></th><th>Invoice yang dipotong</th><th style="width:40px"></th></tr></thead>
      <tbody data-baris-induk>
      <?php $isi = $tabel ?: array_fill(0, 8, []); ?>
      <?php foreach ($isi as $i => $t): $t = (array)$t; $pil = (string)($t['saldo'] ?? '0'); ?>
        <tr data-sb>
          <td class="mid muted nomor"><?= $i + 1 ?></td>
          <td><input type="text" data-k="nama" list="dl-cust-shopee" autocomplete="off" placeholder="ketik lalu pilih nama" value="<?= e($t['nama'] ?? '') ?>"></td>
          <td><input type="text" data-k="ekspedisi" list="dl-ekspedisi" autocomplete="off" placeholder="pilih / ketik" value="<?= e($t['ekspedisi'] ?? '') ?>"></td>
          <td><div class="saldo-pilih">
            <select data-k="saldo">
              <option value="nanti" <?= $pil === 'nanti' ? 'selected' : '' ?>>ISI NANTI</option>
              <?php foreach (ShopeeRepo::SALDO_PILIHAN as $v): ?>
                <option value="<?= $v ?>" <?= $pil === (string)$v ? 'selected' : '' ?>><?= $v ? rp($v) : 'TANPA SALDO' ?></option>
              <?php endforeach; ?>
              <option value="lain" <?= $pil === 'lain' ? 'selected' : '' ?>>JUMLAH LAIN…</option>
            </select>
            <input type="text" data-k="saldo_lain" class="rupiah" inputmode="numeric" placeholder="jumlah" value="<?= e($t['saldo_lain'] ?? '') ?>" <?= $pil === 'lain' ? '' : 'hidden' ?>>
          </div></td>
          <td><input type="text" data-k="resi" class="mono" placeholder="SPXID…" value="<?= e($t['resi'] ?? '') ?>"></td>
          <td class="kecil" data-info><span class="muted">—</span></td>
          <td class="mid"><button class="baris-hapus" type="button" title="Hapus baris">&times;</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <datalist id="dl-cust-shopee"><?php foreach ($namaCustomer as $nc): ?><option value="<?= e($nc['invoice_name']) ?>"><?php endforeach; ?></datalist>
    <datalist id="dl-ekspedisi"><?php foreach ($ekspedisi as $ek): ?><option value="<?= e($ek) ?>"><?php endforeach; ?></datalist>
  </div>
  <div class="ft shopee-kaki">
    <button class="btn ghost sm" type="button" data-sb-tambah>+ Tambah 5 baris</button>
    <label class="field-inline">Tanggal pembayaran <input type="date" name="paid_at" value="<?= e($paid_at) ?>"></label>
    <span class="spacer"></span>
    <span class="muted kecil" data-sb-ringkas>0 baris · Rp 0</span>
    <button class="btn" type="submit">Simpan semua</button>
  </div>
</form>
