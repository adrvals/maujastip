<?php
/** Stok fisik & Ready Stock (admin). $rows, $pendingSaja, $totalQty, $q, $semua, $riwayat, $riwayatId, $nMenunggu */
$nPosting = count(array_filter($rows, fn($r) => (int)$r['posting'] === 1 && (int)$r['active'] === 1));
$nBarang = count(array_filter($rows, fn($r) => (int)$r['qty'] > 0));
$pendTotal = array_sum(array_column($pendingSaja, 'n')) + array_sum(array_map(fn($r) => (int)($r['pending'] ?? 0), $rows));
$rp = fn($v) => rp($v);
?>
<div class="page-head"><h1>Stok Lebih</h1>
  <a class="btn ghost" href="<?= e(url('packing/belanja')) ?>">← Daftar belanja</a></div>
<?php View::partial('stoklebih/_tab', ['aktif' => 'fisik', 'nMenunggu' => $nMenunggu]); ?>

<div class="grid g4 sf-stat">
  <div class="stat"><div class="lbl">Total stok fisik</div><div class="val"><?= number_format($totalQty, 0, ',', '.') ?></div><div class="sub">semua satuan, di tangan kita</div></div>
  <div class="stat"><div class="lbl">Jenis barang ada stok</div><div class="val"><?= (int)$nBarang ?></div><div class="sub">baris barang + satuan</div></div>
  <div class="stat good"><div class="lbl">Diposting ke Ready Stock</div><div class="val"><?= (int)$nPosting ?></div><div class="sub">tampil di etalase Ready Stock</div></div>
  <div class="stat warn"><div class="lbl">Menunggu keputusan</div><div class="val"><?= (int)$pendTotal ?></div><div class="sub">pcs dari tab "Perlu diputuskan"</div></div>
</div>

<div class="card"><div class="bd">
  <p class="muted" style="margin:0;font-size:.88rem;line-height:1.55">
    Di sini semua barang <b>lebihan yang benar-benar ada di tangan</b>. Sumbernya: tombol <b>"Beli lebih?"</b> di Daftar belanja,
    barang di tab "Perlu diputuskan" yang kamu pilih <b>disimpan sebagai stok</b>, dan <b>input manual</b> untuk barang yang terbeli tapi belum tercatat di mana pun.
    Satuan: <b>PCS</b> (baju, aksesoris, dll), <b>PACK</b> (pack utuh belum dibuka), <b>ECER</b> (snack dari pack yang kita pecah sendiri).
    Centang <b>Posting</b> bila barang siap tampil di halaman <b>Ready Stock</b> (etalase untuk customer).</p>
</div></div>

<details class="card sf-tambah" <?= !$rows ? 'open' : '' ?>>
  <summary><b>+ Tambah stok manual</b> <span class="muted">— barang terbeli tetapi tidak tercatat di mana pun</span></summary>
  <form method="post" action="<?= e(url('stoklebih/fisik_tambah')) ?>" enctype="multipart/form-data" class="bd" data-stok-form>
    <?= Util::csrfField() ?>
    <div class="grid g3">
      <div class="field"><label>Nama barang *</label><input type="text" name="item_name" required maxlength="255" placeholder="mis. Meiji Hello Panda 40 BDL"></div>
      <div class="field"><label>Satuan *</label>
        <select name="satuan" required data-sf-satuan>
          <?php foreach (StokFisik::SATUAN as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?> — <?= e(StokFisik::SATUAN_KET[$k]) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Jumlah *</label>
        <div class="sf-jumlah">
          <input type="number" name="jumlah" step="any" min="0.25" required value="1" data-sf-jumlah>
          <select name="mode" data-sf-mode hidden title="Cara menghitung ECER">
            <option value="unit">bungkus ecer</option><option value="pack">dalam PACK</option>
          </select>
        </div>
        <div class="sf-chip" data-sf-chip hidden>
          <?php foreach (StokFisik::PECAHAN as $t => $n): ?><button type="button" data-nilai="<?= $n ?>"><?= e($t) ?></button><?php endforeach; ?>
        </div></div>
    </div>
    <div class="grid g3">
      <div class="field" data-sf-isi hidden><label>Isi ecer per pack</label><input type="number" name="isi_per_pack" min="1" step="1" placeholder="mis. 12">
        <div class="hint" data-sf-hasil>Wajib bila jumlah dihitung dalam PACK (mis. 1/2 pack × 12 = 6 ecer).</div></div>
      <div class="field"><label>Harga jual (opsional)</label><input type="text" name="harga" inputmode="numeric" placeholder="mis. 35.000"></div>
      <div class="field"><label>Harga coret (opsional)</label><input type="text" name="harga_coret" inputmode="numeric" placeholder="harga sebelum diskon"></div>
    </div>
    <div class="grid g2">
      <div class="field"><label>Foto</label><input type="file" name="photo" accept="image/*"></div>
      <div class="field"><label>Catatan</label><input type="text" name="catatan" placeholder="mis. kelebihan beli di Don Quijote"></div>
    </div>
    <div class="field"><label>Deskripsi singkat (tampil di Ready Stock)</label><textarea name="deskripsi" rows="2" maxlength="500"></textarea></div>
    <label class="cek-inline"><input type="checkbox" name="posting" value="1"> Posting ke Ready Stock (butuh harga jual)</label>
    <div class="btn-group" style="margin-top:10px"><button class="btn" type="submit">Simpan stok</button></div>
  </form>
</details>

<?php if ($pendingSaja): ?>
<div class="card"><div class="hd"><h3>Menunggu keputusan — belum jadi stok fisik</h3></div><div class="bd" style="padding:0"><table class="tbl">
  <thead><tr><th>Barang</th><th class="num">Jumlah</th><th></th></tr></thead><tbody>
  <?php foreach ($pendingSaja as $p): ?>
    <tr><td><b><?= e($p['nama']) ?></b></td><td class="num"><b><?= (int)$p['n'] ?></b> pcs</td>
      <td><form method="post" action="<?= e(url('stoklebih/simpan_sisa')) ?>" class="row" style="gap:6px;flex-wrap:wrap" data-konfirmasi="Masukkan <?= (int)$p['n'] ?> pcs <?= e($p['nama']) ?> ke Stok fisik?">
          <?= Util::csrfField() ?><input type="hidden" name="item_name" value="<?= e($p['nama']) ?>">
          <select name="satuan" style="width:auto" title="Satuan stok"><?php foreach (StokFisik::SATUAN as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select>
          <button class="btn sm" type="submit">Masukkan ke stok fisik</button>
          <a class="muted kecil" href="<?= e(url('stoklebih')) ?>">atau pilih tindakan lain</a></form></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<form method="get" class="cari-satu" data-noguard><input type="hidden" name="r" value="stoklebih/fisik">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama barang…">
  <label class="cek-inline"><input type="checkbox" name="semua" value="1" <?= $semua ? 'checked' : '' ?>> termasuk yang disembunyikan</label>
  <button class="btn ghost" type="submit">Cari</button></form>

<?php if (!$rows): ?>
  <div class="card"><div class="empty"><div class="big">📦</div><p>Belum ada stok fisik. Tambahkan lewat "Beli lebih?" di Daftar belanja, atau input manual di atas.</p></div></div>
<?php else: ?>
<div class="sf-grid">
<?php foreach ($rows as $r):
  $id = (int)$r['id']; $qty = (int)$r['qty']; $sat = (string)$r['satuan']; $isi = (int)$r['isi_per_pack'];
  $hemat = (float)$r['harga_coret'] > (float)$r['harga'] && (float)$r['harga'] > 0 ? (int)round(((float)$r['harga_coret'] - (float)$r['harga']) / (float)$r['harga_coret'] * 100) : 0; ?>
  <article class="sf-kartu <?= (int)$r['active'] !== 1 ? 'sembunyi' : '' ?> <?= $qty <= 0 ? 'habis' : '' ?>" id="stok-<?= $id ?>">
    <div class="sf-foto">
      <?php if ($r['photo']): ?><img src="<?= e(Util::asset($r['photo'])) ?>" alt="<?= e($r['item_name']) ?>" loading="lazy"><?php else: ?><span aria-hidden="true">📦</span><?php endif; ?>
      <?php if ($hemat > 0): ?><i class="sf-diskon">-<?= $hemat ?>%</i><?php endif; ?>
      <span class="badge b-<?= (int)$r['posting'] === 1 ? 'hijau' : 'abu' ?> sf-post"><?= (int)$r['posting'] === 1 ? 'Diposting' : 'Tidak diposting' ?></span>
    </div>
    <div class="sf-isi">
      <div class="sf-nama"><b><?= e($r['item_name']) ?></b> <span class="badge b-biru"><?= e(strtoupper($sat)) ?></span></div>
      <div class="sf-qty"><b><?= number_format($qty, 0, ',', '.') ?></b><span><?= e(strtoupper($sat)) ?> tersisa</span></div>
      <?php if ($isi > 0 && $sat !== 'pcs'): ?><div class="muted kecil">1 pack = <?= $isi ?> ecer</div><?php endif; ?>
      <div class="sf-harga">
        <?php if ((float)$r['harga'] > 0): ?><b><?= $rp($r['harga']) ?></b><?php if ($hemat > 0): ?> <s><?= $rp($r['harga_coret']) ?></s><?php endif; ?>
        <?php else: ?><span class="muted">Harga belum diisi</span><?php endif; ?>
      </div>
      <?php if (!empty($r['pending'])): ?><div class="badge b-kuning" title="Masih di tab Perlu diputuskan, belum dihitung sebagai stok">+<?= (int)$r['pending'] ?> pcs menunggu keputusan</div>
        <form method="post" action="<?= e(url('stoklebih/simpan_sisa')) ?>" style="margin-top:4px" data-konfirmasi="Masukkan <?= (int)$r['pending'] ?> pcs sisa ke stok <?= e($r['item_name']) ?>?">
          <?= Util::csrfField() ?><input type="hidden" name="item_name" value="<?= e($r['item_name']) ?>"><input type="hidden" name="satuan" value="<?= e(in_array($sat, ['pcs', 'ecer'], true) ? $sat : 'pcs') ?>">
          <button class="btn sm" type="submit">Masukkan <?= (int)$r['pending'] ?> pcs ke stok</button></form><?php endif; ?>
      <?php if (trim((string)$r['catatan']) !== ''): ?><div class="muted kecil">“<?= e($r['catatan']) ?>”</div><?php endif; ?>
    </div>
    <div class="sf-aksi">
      <details><summary>Detail &amp; harga</summary>
        <form method="post" action="<?= e(url('stoklebih/fisik_ubah')) ?>" enctype="multipart/form-data" class="sf-mini"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= $id ?>">
          <label>Nama<input type="text" name="item_name" value="<?= e($r['item_name']) ?>" required></label>
          <div class="g2m"><label>Harga jual<input type="text" name="harga" inputmode="numeric" value="<?= (float)$r['harga'] > 0 ? e(number_format((float)$r['harga'], 0, ',', '.')) : '' ?>"></label>
            <label>Harga coret<input type="text" name="harga_coret" inputmode="numeric" value="<?= (float)$r['harga_coret'] > 0 ? e(number_format((float)$r['harga_coret'], 0, ',', '.')) : '' ?>"></label></div>
          <label>Sale berakhir <small class="muted">(opsional, butuh harga coret)</small><input type="datetime-local" name="sale_sampai" value="<?= !empty($r['sale_sampai']) ? e(date('Y-m-d\TH:i', strtotime((string)$r['sale_sampai']))) : '' ?>"></label>
          <?php if ($sat !== 'pcs'): ?><label>Isi ecer per pack<input type="number" name="isi_per_pack" min="1" value="<?= $isi ?: '' ?>"></label><?php endif; ?>
          <label>Deskripsi<textarea name="deskripsi" rows="2" maxlength="500"><?= e($r['deskripsi']) ?></textarea></label>
          <label>Catatan<input type="text" name="catatan" value="<?= e($r['catatan']) ?>"></label>
          <label>Foto<input type="file" name="photo" accept="image/*"></label>
          <?php if ($r['photo']): ?><label class="cek-inline"><input type="checkbox" name="hapus_foto" value="1"> hapus foto</label><?php endif; ?>
          <label class="cek-inline"><input type="checkbox" name="posting" value="1" <?= (int)$r['posting'] === 1 ? 'checked' : '' ?>> Posting ke Ready Stock</label>
          <button class="btn sm" type="submit">Simpan</button>
        </form></details>
      <details><summary>Keluar</summary>
        <form method="post" action="<?= e(url('stoklebih/fisik_keluar')) ?>" class="sf-mini"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= $id ?>">
          <label>Jumlah (<?= e(strtoupper($sat)) ?>)<input type="number" name="jumlah" min="1" max="<?= max(1, $qty) ?>" value="1" required></label>
          <label>Alasan<select name="alasan" required><?php foreach (StokFisik::KELUAR as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
          <label>Catatan<input type="text" name="catatan" placeholder="mis. dijual ke Budi"></label>
          <button class="btn sm" type="submit">Kurangi stok</button></form></details>
      <details><summary>Koreksi</summary>
        <form method="post" action="<?= e(url('stoklebih/fisik_koreksi')) ?>" class="sf-mini"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= $id ?>">
          <label>Saldo sebenarnya<input type="number" name="saldo" min="0" value="<?= $qty ?>" required></label>
          <label>Alasan<input type="text" name="catatan" placeholder="mis. hasil hitung fisik" required></label>
          <button class="btn sm" type="submit">Samakan stok</button></form></details>
      <?php if ($sat === 'pack'): ?>
      <details><summary>Pecah jadi ECER</summary>
        <form method="post" action="<?= e(url('stoklebih/fisik_pecah')) ?>" class="sf-mini"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= $id ?>">
          <label>Jumlah pack dibuka<input type="number" name="jumlah" min="1" max="<?= max(1, $qty) ?>" value="1" required></label>
          <label>Isi ecer per pack<input type="number" name="isi_per_pack" min="1" value="<?= $isi ?: '' ?>" required></label>
          <button class="btn sm" type="submit">Pecah</button></form></details>
      <?php endif; ?>
      <div class="sf-link">
        <a href="<?= e(url('stoklebih/fisik', ['riwayat' => $id, 'q' => $q]) . '#riwayat') ?>">Riwayat</a>
        <?php if ($qty === 0 && (int)$r['active'] === 1): ?>
          <form method="post" action="<?= e(url('stoklebih/fisik_arsip')) ?>" data-konfirmasi="Sembunyikan barang ini dari daftar? Riwayatnya tetap tersimpan."><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="tautan" type="submit">Sembunyikan</button></form>
        <?php endif; ?>
      </div>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($riwayatId): $rb = StokFisik::find($riwayatId); ?>
<div class="card" id="riwayat"><div class="hd"><h3>Riwayat stok — <?= e($rb['item_name'] ?? '') ?> <?= $rb ? '(' . e(strtoupper($rb['satuan'])) . ')' : '' ?></h3></div>
  <div class="bd" style="padding:0"><table class="tbl"><thead><tr><th>Waktu</th><th>Sumber</th><th class="num">Perubahan</th><th class="num">Saldo</th><th>Catatan</th><th>Oleh</th></tr></thead><tbody>
  <?php if (!$riwayat): ?><tr><td colspan="6" class="empty">Belum ada catatan.</td></tr><?php endif; ?>
  <?php foreach ($riwayat as $h): ?>
    <tr><td class="nowrap"><?= e(Util::fmtDateTime($h['created_at'])) ?></td><td><?= e(StokFisik::SUMBER[$h['sumber']] ?? $h['sumber']) ?></td>
      <td class="num"><b style="color:<?= (int)$h['delta'] > 0 ? '#16a34a' : '#dc2626' ?>"><?= (int)$h['delta'] > 0 ? '+' : '' ?><?= (int)$h['delta'] ?></b></td>
      <td class="num"><?= (int)$h['saldo'] ?></td><td><?= e($h['catatan']) ?></td><td><?= e((string)$h['created_by']) ?></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
