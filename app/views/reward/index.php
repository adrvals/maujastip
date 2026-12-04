<?php
/** Reward (v1.7.4). $tab,$trips,$tripId,$gabung,$lunas,$limit,$dari,$sampai,$nominalTeks,$nominal,$hasil,$bisaBeri */
View::partial('voucher/_tab_promo', ['aktifPromo' => 'reward']);
$tabs = ['trip' => 'Invoice terbesar (per trip)', 'rentang' => 'Rentang tanggal', 'duluan' => 'Siapa duluan capai nominal'];
$q = fn(array $x = []) => url('reward', array_filter(array_merge(['tab' => $tab, 'trip_id' => $tripId, 'gabung' => $gabung ? 1 : 0, 'lunas' => $lunas ? 1 : 0, 'limit' => $limit,
    'dari' => $dari, 'sampai' => $sampai, 'nominal' => $nominalTeks], $x), fn($v) => $v !== '' && $v !== null));
$tripNama = '';
foreach ($trips as $t) if ((int)$t['id'] === (int)$tripId) $tripNama = $t['name'];
$balikUrl = $q();
?>
<div class="page-head"><h1>Reward</h1><a class="btn ghost" href="<?= e($q(['unduh' => 1])) ?>">⬇ Unduh CSV</a></div>
<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem">
  Peringkat customer untuk hadiah. Yang dihitung <b>nilai barang saja</b> (tanpa ongkir, biaya tambahan, diskon, voucher); barang kosong/takeout dan invoice batal tidak ikut.
  Halaman ini hanya membaca data — tidak ada yang berubah sampai Anda menekan <b>Buat voucher khusus</b>.
</p></div></div>

<div class="row" style="gap:8px;margin-bottom:12px;flex-wrap:wrap">
  <?php foreach ($tabs as $k => $l): ?><a class="btn sm <?= $tab === $k ? '' : 'ghost' ?>" href="<?= e($q(['tab' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>

<form method="get" action="<?= e(url('reward')) ?>" class="card" style="margin-bottom:14px"><div class="bd">
  <input type="hidden" name="r" value="reward"><input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="grid g4">
    <div class="field"><label>Trip<?= $tab === 'rentang' ? ' (opsional)' : '' ?></label><select name="trip_id">
      <?php if ($tab === 'rentang'): ?><option value="0">Semua trip</option><?php endif; ?>
      <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$t['id'] === (int)$tripId ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <?php if ($tab === 'rentang'): ?>
      <div class="field"><label>Dari tanggal input</label><input type="date" name="dari" value="<?= e($dari) ?>"></div>
      <div class="field"><label>Sampai tanggal input</label><input type="date" name="sampai" value="<?= e($sampai) ?>"></div>
    <?php endif; ?>
    <?php if ($tab === 'duluan'): ?>
      <div class="field"><label>Nominal (pisahkan koma)</label><input type="text" name="nominal" value="<?= e($nominalTeks) ?>" placeholder="500000, 1000000"><div class="hint">Boleh sampai 5 nominal.</div></div>
    <?php endif; ?>
    <div class="field"><label>Tampilkan</label><select name="limit"><?php foreach (Reward::LIMIT as $n): ?><option value="<?= $n ?>" <?= $n === $limit ? 'selected' : '' ?>>Top <?= $n ?></option><?php endforeach; ?></select></div>
  </div>
  <?php if ($tab !== 'duluan'): ?>
  <div class="row" style="gap:18px;flex-wrap:wrap;margin-top:6px">
    <label class="chk"><input type="checkbox" name="gabung" value="1" <?= $gabung ? 'checked' : '' ?>> Gabung per customer (jumlahkan semua invoice orang yang sama)</label>
    <label class="chk"><input type="checkbox" name="lunas" value="1" <?= $lunas ? 'checked' : '' ?>> Hanya invoice yang sudah lunas</label>
  </div>
  <?php endif; ?>
  <div style="margin-top:10px"><button class="btn" type="submit">Tampilkan</button></div>
</div></form>

<?php if ($tab === 'rentang'): ?><div class="hint" style="margin:-4px 0 12px">Rentang menurut <b>tanggal input admin</b> (saat barang dimasukkan ke sistem), bukan tanggal order di chat.</div><?php endif; ?>
<?php if ($tab === 'duluan'): ?><div class="hint" style="margin:-4px 0 12px">Belanja tiap customer dijumlahkan berurutan menurut <b>waktu input admin</b>; yang tampil adalah barang yang membuat jumlahnya menembus nominal. Waktu input yang sama persis (mis. hasil tempel massal) diurutkan menurut urutan baris.</div><?php endif; ?>

<?php $adaHasil = false; foreach ($hasil as $judul => $rows): $tampil = array_slice($rows, 0, $limit); if ($tampil) $adaHasil = true; ?>
<form method="post" action="<?= e(url('reward/beri')) ?>" class="card" style="margin-bottom:14px"><?= Util::csrfField() ?>
  <input type="hidden" name="balik" value="<?= e($balikUrl) ?>">
  <div class="hd"><h3><?= e($judul) ?><?= $tab !== 'rentang' && $tripNama !== '' ? ' — ' . e($tripNama) : '' ?></h3><small class="muted"><?= count($rows) ?> customer<?= count($rows) > $limit ? ' · tampil ' . $limit . ' teratas' : '' ?></small></div>
  <div class="bd" style="padding:0">
  <?php if (!$tampil): ?><div class="empty">Belum ada data untuk pilihan ini.</div><?php else: ?>
    <div class="tbl-wrap"><table class="tbl"><thead><tr>
      <?php if ($bisaBeri): ?><th style="width:34px"></th><?php endif; ?><th>#</th><th>Customer</th>
      <?php if ($tab === 'duluan'): ?><th>Tercapai pada</th><th>Barang yang menembus</th><th class="num">Total saat itu</th><th class="num">Total sekarang</th>
      <?php else: ?><th>Invoice</th><th class="num">Nilai barang</th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($tampil as $r): ?><tr>
      <?php if ($bisaBeri): ?><td><input type="checkbox" name="cid[]" value="<?= (int)$r['customer_id'] ?>" checked aria-label="Pilih <?= e($r['nama']) ?>"></td><?php endif; ?>
      <td><b><?= (int)$r['rank'] ?></b></td>
      <td><a href="<?= e(url('customers/view', ['id' => $r['customer_id']])) ?>"><?= e($r['nama']) ?></a></td>
      <?php if ($tab === 'duluan'): ?>
        <td><small><?= e(Util::fmtDateTime($r['tercapai'])) ?></small></td><td><?= e($r['barang']) ?></td>
        <td class="num"><?= rp($r['jumlah_saat_itu']) ?></td><td class="num"><?= rp($r['total_kini']) ?></td>
      <?php else: ?><td class="mono"><small><?= e($r['nomor']) ?></small></td><td class="num"><b><?= rp($r['nilai']) ?></b></td><?php endif; ?>
    </tr><?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
  </div>
  <?php if ($bisaBeri && $tampil):
    $nilaiDef = ''; ?>
  <details class="bd" style="border-top:1px solid var(--garis,#eee)"><summary style="cursor:pointer;font-weight:700">🎁 Buat voucher khusus untuk yang dicentang</summary>
    <p class="muted" style="font-size:.85rem;margin:8px 0">Voucher ini <b>hanya terlihat dan bisa diklaim</b> oleh nama-nama yang dicentang di atas (lewat portal, seperti voucher biasa). Setelah dibuat, Anda bisa mengabari mereka lewat tombol WA di halaman voucher.</p>
    <input type="hidden" name="alasan" value="<?= e(mb_substr($judul . ($tripNama !== '' && $tab !== 'rentang' ? ' — ' . $tripNama : ''), 0, 240)) ?>">
    <div class="grid g2">
      <div class="field"><label>Nama voucher</label><input type="text" name="name" maxlength="120" required value="<?= e('Hadiah ' . ($tripNama !== '' && $tab !== 'rentang' ? $tripNama . ' ' : '') . 'Top ' . $limit) ?>"></div>
      <div class="field"><label>Jenis</label><select name="tipe"><option value="kuota">Diskon (mengurangi tagihan)</option><option value="cashback">Cashback ke saldo</option></select></div>
      <div class="field"><label>Satuan nilai</label><select name="nilai_tipe"><option value="rupiah">Rupiah</option><option value="persen">Persen</option></select></div>
      <div class="field"><label>Nilai</label><input type="text" name="nilai" required inputmode="decimal" placeholder="mis. 50000 atau 10"></div>
      <div class="field"><label>Maksimal potongan (Rp, untuk persen)</label><input type="text" name="maks_potongan" inputmode="numeric" placeholder="kosong = tanpa batas"></div>
      <div class="field"><label>Minimal belanja (Rp)</label><input type="text" name="min_belanja" inputmode="numeric" placeholder="kosong = tanpa minimal"></div>
      <div class="field"><label>Berakhir (hangus setelah tanggal ini)</label><input type="date" name="selesai" required value="<?= e(date('Y-m-d', strtotime(Util::today() . ' +30 days'))) ?>"></div>
      <div class="field"><label>Berlaku untuk trip</label><select name="trip_id"><option value="0">Semua trip</option>
        <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="field"><label>Catatan untuk customer (opsional)</label><input type="text" name="catatan" maxlength="255" placeholder="mis. Terima kasih sudah jadi customer terbaik batch ini 🩵"></div>
    <button class="btn" type="submit" data-confirm="Buat voucher khusus untuk semua yang dicentang?">Buat voucher khusus</button>
  </details>
  <?php endif; ?>
</form>
<?php endforeach; ?>
<?php if (!$adaHasil): ?><div class="card"><div class="bd"><div class="empty"><div class="big">⭐</div><p>Belum ada data untuk pilihan ini. Coba trip atau rentang tanggal lain.</p></div></div></div><?php endif; ?>
