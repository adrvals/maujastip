<div class="page-head"><h1>Satukan dengan Customer/Invoice Lain</h1>
  <a class="btn ghost" href="<?= e(url('customers/view', ['id' => $src['id']])) ?>">← Kembali</a></div>

<div class="alert alert-info">
  Seluruh order, invoice, pembayaran, pengiriman, dan riwayat dari <b><?= e($src['invoice_name']) ?></b> (<?= e($src['code']) ?>)
  akan dipindahkan ke customer tujuan. Tidak ada data yang dihapus — customer sumber tetap tersimpan sebagai catatan gabungan.
</div>

<div class="card"><div class="hd"><h3>1. Pilih customer tujuan</h3></div>
  <div class="bd">
    <form method="get" class="row" data-noguard>
      <input type="hidden" name="r" value="customers/merge"><input type="hidden" name="id" value="<?= (int)$src['id'] ?>">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, kode, atau no. HP…" style="flex:1;min-width:200px">
      <button class="btn" type="submit">Cari</button>
    </form>
    <p class="muted" style="font-size:.83rem">Daftar menampilkan seluruh customer lain, termasuk yang namanya identik. Pilih salah satu untuk melihat preview sebelum digabungkan.</p>
    <div class="tbl-wrap scroll-y"><table class="tbl">
      <thead><tr><th>Kode</th><th>Nama Invoice</th><th>Nama Penerima</th><th>WhatsApp</th><th class="num">Order</th><th class="mid">Kemiripan</th><th></th></tr></thead>
      <tbody><?php foreach ($kandidat as $k): ?>
        <tr class="<?= ($target && (int)$target['id'] === (int)$k['id']) ? 'sel' : '' ?>">
          <td class="mono"><?= e($k['code']) ?></td>
          <td><b><?= e($k['invoice_name']) ?></b></td>
          <td><?= e($k['real_name'] ?: '—') ?></td>
          <td class="nowrap"><?= e(Util::phonePretty($k['wa']) ?: '—') ?></td>
          <td class="num"><?= (int)($k['order_count'] ?? 0) ?></td>
          <td class="mid"><?= $k['similarity'] >= 100 ? '<span class="badge b-hijau">identik</span>' : ($k['similarity'] >= 82 ? '<span class="badge b-kuning">' . e($k['similarity']) . '%</span>' : '<span class="muted">' . e($k['similarity']) . '%</span>') ?></td>
          <td><a class="btn sm <?= ($target && (int)$target['id'] === (int)$k['id']) ? '' : 'ghost' ?>"
                 href="<?= e(url('customers/merge', ['id' => $src['id'], 'target' => $k['id'], 'q' => $q])) ?>">Pilih</a></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
</div>

<?php if ($target): ?>
<form method="post" class="card">
  <?= Util::csrfField() ?>
  <input type="hidden" name="target_id" value="<?= (int)$target['id'] ?>">
  <div class="hd"><h3>2. Preview &amp; pilih data utama</h3></div>
  <div class="bd">
    <div class="grid g2" style="margin-bottom:12px">
      <div class="stat"><div class="lbl">Sumber (akan digabung)</div><div class="val" style="font-size:1.05rem"><?= e($src['invoice_name']) ?></div>
        <div class="sub"><?= (int)$srcStats['orders'] ?> order · <?= (int)$srcStats['invoices'] ?> invoice · dibayar <?= rp($srcStats['paid']) ?></div></div>
      <div class="stat good"><div class="lbl">Tujuan (data akan bertambah)</div><div class="val" style="font-size:1.05rem"><?= e($target['invoice_name']) ?></div>
        <div class="sub"><?= (int)$targetStats['orders'] ?> order · <?= (int)$targetStats['invoices'] ?> invoice · dibayar <?= rp($targetStats['paid']) ?></div></div>
    </div>

    <p class="muted" style="font-size:.85rem">Bila ada data berbeda (mis. nomor WhatsApp atau alamat), tentukan mana yang menjadi data utama:</p>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Field</th><th>Nilai Sumber</th><th>Nilai Tujuan</th><th>Data utama</th></tr></thead>
      <tbody>
      <?php
      $fields = ['invoice_name' => 'Nama Invoice','real_name' => 'Nama Penerima','wa' => 'WhatsApp','recipient_wa' => 'HP penerima','address' => 'Alamat',
                 'province' => 'Provinsi','city' => 'Kota/Kab','district' => 'Kecamatan','subdistrict' => 'Kelurahan',
                 'postal' => 'Kode Pos','notes' => 'Catatan','source' => 'Sumber'];
      foreach ($fields as $f => $lbl):
        $vs = (string)($src[$f] ?? ''); $vt = (string)($target[$f] ?? '');
        $beda = Util::normName($vs) !== Util::normName($vt) && $vs !== '';
      ?>
        <tr>
          <td><?= e($lbl) ?> <?= $beda ? '<span class="badge b-kuning">beda</span>' : '' ?></td>
          <td><?= e($vs !== '' ? $vs : '—') ?></td>
          <td><?= e($vt !== '' ? $vt : '—') ?></td>
          <td class="nowrap">
            <label class="chk" style="display:inline-flex;margin-right:10px"><input type="radio" name="pri_<?= e($f) ?>" value="target" checked> Tujuan</label>
            <label class="chk" style="display:inline-flex"><input type="radio" name="pri_<?= e($f) ?>" value="source"> Sumber</label>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="field" style="margin-top:12px"><label>Catatan penggabungan (tersimpan di audit log)</label>
      <input type="text" name="note" placeholder="Contoh: konfirmasi via WA, orang yang sama"></div>
  </div>
  <div class="ft btn-group">
    <button class="btn" type="submit" data-confirm="Gabungkan <?= e($src['invoice_name']) ?> ke <?= e($target['invoice_name']) ?>? Semua order, invoice, dan pembayaran akan dipindahkan.">Gabungkan Sekarang</button>
    <a class="btn ghost" href="<?= e(url('customers/merge', ['id' => $src['id']])) ?>">Pilih customer lain</a>
    <a class="btn ghost" href="<?= e(url('customers/create')) ?>">Buat sebagai Customer Berbeda</a>
  </div>
</form>
<?php endif; ?>
