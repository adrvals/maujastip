<?php
$sisa = max(0, $ring['total'] - $ring['sudah']);
// Persen dihitung dari jumlah KEPING (pcs) di seluruh invoice periode ini, bukan jumlah baris:
// 100 dari 1.000 pcs sudah dibeli = 10%. Tidak menampilkan 100% sebelum benar-benar semua selesai.
$persen = Util::persenBelanja((int)$ring['pcs_sudah'], (int)$ring['pcs']);
?>
<?php /* Angka paling dibutuhkan sambil jalan di toko adalah: berapa keping lagi yang harus
         diambil. Karena itu angka itu dipajang besar tepat di sebelah judul, bukan
         disamarkan di antara lencana-lencana kecil. */ ?>
<div class="page-head belanja-head">
  <h1>Daftar Belanja</h1>
  <span class="pcs-besar" title="Jumlah keping yang masih harus dibeli">
    <b data-pcs-besar><?= (int)$ring['pcs_belum'] ?></b><span>pcs<br>harus dibeli</span></span>
  <span class="badge b-merah" title="Nilai invoice (harga jual ke customer) dari barang yang masih harus dibeli">Belum terbeli <b data-nilai-belum><?= rp($ring['nilai_belum']) ?></b></span>
  <span class="badge b-biru"><?= (int)$ring['total'] ?> baris</span>
  <span class="badge b-hijau"><?= (int)$ring['sudah'] ?> sudah dibeli</span>
  <span class="badge b-kuning"><?= $sisa ?> belum</span>
  <?php if (!empty($nTa)): ?><a class="badge b-merah" href="<?= e(url('packing/belanja', ['period_id' => $periodId, 'tampil' => 'tidak_ada'])) ?>" title="Barang yang tidak ada di toko"><?= (int)$nTa ?> tidak tersedia</a><?php endif; ?>
  <a class="btn ghost" href="<?= e(url('packing/riwayat')) ?>" title="Siapa mencentang apa, jam berapa">Riwayat centang</a>
  <a class="btn ghost" href="<?= e(url('packing', ['period_id' => $periodId])) ?>">← Persiapan Packing</a>
</div>

<div class="card"><div class="bd">
  <p class="muted" style="margin:0 0 12px;font-size:.88rem">
    Daftar ini menggabungkan pesanan dengan nama barang yang sama, jadi sekali ambil di toko langsung untuk beberapa customer.
    <b>Cukup satu ketukan</b> pada barisnya — langsung tersimpan, tanpa tombol konfirmasi.
    Kalau kuota toko dibatasi dan hanya bisa membeli sebagian, ketuk angka <b>pcs</b> pada baris customer
    untuk menurunkan jumlahnya — tagihan customer itu ikut turun otomatis.
    Kalau barangnya <b>tidak ada sama sekali</b>, tekan <b>Tidak ada</b> (atau isi jumlah 0): barisnya ditulis <i>Tidak tersedia</i>, tagihan turun,
    dan bisa dikembalikan lewat <b>Ada lagi</b>. Siapa yang mencentang & jam berapa tertulis di tiap baris; pakai filter <b>Dicentang oleh</b> untuk mengecek.
  </p>
  <div class="belanja-persen">
    <span class="angka"><b data-persen><?= (int)$persen ?></b><small>%</small></span>
    <div class="isi-persen">
      <div class="belanja-bar" data-progres role="progressbar" aria-label="Progres belanja" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$persen ?>"><div class="isi" style="width:<?= (int)$persen ?>%"></div></div>
      <div class="muted" style="font-size:.84rem;margin-top:6px"><span data-progres-teks><b><?= number_format($ring['pcs_sudah'], 0, ',', '.') ?></b> dari <b><?= number_format($ring['pcs'], 0, ',', '.') ?></b> pcs sudah dibeli</span>
        · <span data-progres-baris><?= (int)$ring['sudah'] ?> dari <?= (int)$ring['total'] ?> baris</span></div>
      <div style="font-size:.9rem;margin-top:8px"><b>Nilai invoice yang belum terbeli: <span data-nilai-belum style="color:var(--merah)"><?= rp($ring['nilai_belum']) ?></span></b>
        <span class="muted">· sudah terbeli <span data-nilai-sudah><?= rp($ring['nilai_sudah']) ?></span> dari <span data-nilai-total><?= rp($ring['nilai']) ?></span>
        (<span data-nilai-persen><?= (int)Util::persenBelanja((int)round($ring['nilai_sudah']), (int)round($ring['nilai'])) ?></span>% dari nilai)</span></div>
      <?php if (!empty($estModal['jml_cocok']) && $estModal['valas_belum'] > 0): ?>
      <div style="margin-top:8px;padding:8px 12px;border-radius:10px;background:#EEF2FF;border:1px solid #C7D2FE;font-size:.84rem;color:var(--navy)">
        💴 <b>Estimasi Modal Belanja Tersisa (dari <?= (int)$estModal['jml_cocok'] ?> jenis barang tercatat di Kalkulator):</b>
        Butuh <b><?= number_format($estModal['valas_belum'], 0, ',', '.') ?> <?= e($estModal['ccy']) ?></b>
        (HPP ≈ <b><?= rp($estModal['hpp_belum']) ?></b>)
        <?php if ($estModal['saldo_pocket'] > 0): ?>
          · Saldo Pocket <?= e($estModal['ccy']) ?> saat ini: <b><?= number_format($estModal['saldo_pocket'], 0, ',', '.') ?> <?= e($estModal['ccy']) ?></b>
          <?php if ($estModal['saldo_pocket'] < $estModal['valas_belum']): ?>
            <span class="badge b-kuning" style="margin-left:4px">Kurang ≈ <?= number_format($estModal['valas_belum'] - $estModal['saldo_pocket'], 0, ',', '.') ?> <?= e($estModal['ccy']) ?></span>
          <?php else: ?>
            <span class="badge b-hijau" style="margin-left:4px">Saldo Pocket Cukup ✓</span>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!empty($rinciCust) || !empty($rinciBarang)): ?>
  <details style="margin-top:12px"><summary style="cursor:pointer;font-weight:600">Rincian nilai yang belum terbeli</summary>
    <div class="grid g2" style="margin-top:10px;gap:16px">
      <div><div class="muted" style="font-size:.82rem;margin-bottom:4px">Per customer (terbesar dulu)</div>
        <table class="tbl"><tbody><?php foreach ($rinciCust as $rc): ?>
          <tr><td><a href="<?= e(url('customers/view', ['id' => (int)$rc['cid']])) ?>"><?= e($rc['invoice_name']) ?></a></td><td class="num"><?= (int)$rc['pcs'] ?> pcs</td><td class="num"><b><?= rp($rc['nilai']) ?></b></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <div><div class="muted" style="font-size:.82rem;margin-bottom:4px">Per barang (terbesar dulu)</div>
        <table class="tbl"><tbody><?php foreach ($rinciBarang as $rb): ?>
          <tr><td><?= e($rb['nama']) ?><?= (int)$rb['jml_cust'] > 1 ? ' <small class="muted">· ' . (int)$rb['jml_cust'] . ' customer</small>' : '' ?></td><td class="num"><?= (int)$rb['pcs'] ?> pcs</td><td class="num"><b><?= rp($rb['nilai']) ?></b></td></tr>
        <?php endforeach; ?></tbody></table></div>
    </div>
  </details>
  <?php endif; ?>
</div></div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="packing/belanja">
  <div class="bd"><div class="grid g4">
    <div class="field"><label>Periode (opsional)</label><select name="period_id">
      <option value="0" <?= $periodId === 0 ? 'selected' : '' ?>>Semua periode (seluruh trip ini)</option>
      <?php foreach ($periods as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $periodId === (int)$p['id'] ? 'selected' : '' ?>><?= e(Periods::label($p)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Tampilkan</label><select name="tampil">
      <option value="belum" <?= $tampil === 'belum' ? 'selected' : '' ?>>Belum dibeli</option>
      <option value="semua" <?= $tampil === 'semua' ? 'selected' : '' ?>>Semua</option>
      <option value="sudah" <?= $tampil === 'sudah' ? 'selected' : '' ?>>Sudah dibeli</option>
      <option value="tidak_ada" <?= $tampil === 'tidak_ada' ? 'selected' : '' ?>>Tidak tersedia<?= !empty($nTa) ? ' (' . (int)$nTa . ')' : '' ?></option></select></div>
    <div class="field"><label>Urutan</label><select name="urut" title="Pilihan ini diingat">
      <option value="input" <?= $urut === 'input' ? 'selected' : '' ?>>Urutan input</option>
      <option value="az" <?= $urut === 'az' ? 'selected' : '' ?>>A–Z</option></select></div>
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="nama barang / customer"></div>
  </div>
  <div class="grid g3" style="margin-top:8px">
    <div class="field"><label>Dicentang oleh</label><select name="oleh"><option value="">Siapa saja</option>
      <?php foreach ($pelaku as $pl): ?><option value="<?= e($pl) ?>" <?= $fOleh === $pl ? 'selected' : '' ?>><?= e($pl) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Dicentang dari (tanggal/jam)</label><input type="datetime-local" name="dari" value="<?= e($fDari) ?>"></div>
    <div class="field"><label>sampai</label><input type="datetime-local" name="sampai" value="<?= e($fSampai) ?>"></div>
  </div>
  <?php if ($fOleh !== '' || $fDari !== '' || $fSampai !== ''): ?><p class="muted" style="margin:6px 0 0;font-size:.82rem">Menampilkan hanya barang yang <b>sedang tercentang</b> sesuai filter di atas.
    Untuk riwayat lengkap (termasuk centang yang sudah dicabut) buka <a href="<?= e(url('packing/riwayat', ['oleh' => $fOleh, 'dari' => $fDari, 'sampai' => $fSampai])) ?>">Riwayat centang</a>.</p><?php endif; ?>
  <div class="btn-group"><button class="btn" type="submit">Terapkan</button>
    <a class="btn ghost" href="<?= e(url('packing/belanja', ['period_id' => $periodId, 'urut' => $urut])) ?>">Reset</a></div></div>
</form>

<?php if (!empty($lebihMenunggu)): ?>
  <div class="card" style="border-left:4px solid #f59e0b"><div class="bd" style="padding:10px 14px">
    <b><?= (int)$lebihMenunggu ?> barang terlanjur dibeli tetapi tidak jadi dibutuhkan.</b>
    <a href="<?= e(url('stoklebih')) ?>">Lihat laporan Stok lebih →</a></div></div>
<?php endif; ?>

<?php if (!$grup): ?>
  <div class="card"><div class="empty"><div class="big">🛍️</div>
    <p><?= $tampil === 'belum' ? 'Semua barang di periode ini sudah dibeli. Mantap!' : 'Belum ada barang pada filter ini.' ?></p></div></div>
<?php else: ?>

<?php if ($urut === 'input'): ?><p class="muted" style="margin:0 0 8px;font-size:.84rem">Urutan sesuai barang dimasukkan ke sistem. Barang yang sama di hari berikutnya digabung di posisi kemunculan pertamanya, jadi cukup diambil sekali.</p><?php endif; ?>
<template id="bl-tpl">
    <h4>Beli lebih untuk <span data-bl-nama></span>?</h4>
        <p class="muted kecil" style="margin:0 0 8px">Barang yang kamu beli <b>melebihi</b> pesanan customer. Otomatis masuk <b>Stok lebih › Stok fisik</b>.</p>
        <div class="bl-yn"><button type="button" data-yn="ya">YA</button><button type="button" data-yn="tidak">TIDAK</button></div>
        <div class="bl-isi" hidden>
          <div class="bl-sat">
            <button type="button" data-sat="pcs">PCS<small>baju, aksesoris, dll</small></button>
            <button type="button" data-sat="pack">PACK<small>belum dibuka</small></button>
            <button type="button" data-sat="ecer">ECER<small>snack dipecah</small></button>
          </div>
          <div class="bl-baris"><input type="number" step="any" min="0" data-bl-jumlah value="1" aria-label="Jumlah">
            <select data-bl-mode hidden aria-label="Cara hitung ECER"><option value="pack">dalam PACK (boleh pecahan)</option><option value="unit">bungkus ecer</option></select>
            <span class="muted kecil" data-bl-unit>pcs</span></div>
          <div class="sf-chip" data-bl-chip hidden><?php foreach (StokFisik::PECAHAN as $t => $n): ?><button type="button" data-nilai="<?= $n ?>"><?= e($t) ?></button><?php endforeach; ?></div>
          <div class="bl-baris" data-bl-isi-wrap hidden><label class="kecil">Isi ecer per pack</label><input type="number" min="1" step="1" data-bl-isi placeholder="mis. 12" aria-label="Isi ecer per pack"></div>
          <div class="bl-hasil" data-bl-hasil></div>
        </div>
        <div class="bl-aksi"><button type="button" class="btn ghost sm" data-bl-tutup>Batal</button><button type="button" class="btn sm" data-bl-simpan>Simpan</button></div>
</template>
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><symbol id="ik-tik" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></symbol></svg>
<?php ob_start(); /* v1.9.0: daftar sangat panjang → buang spasi/indentasi antar tag supaya HTML jauh lebih ringan di HP */ ?>
<div class="belanja" data-belanja data-period="<?= (int)$periodId ?>" data-csrf="<?= e(Util::csrf()) ?>"
     data-url="<?= e(url('packing/beli')) ?>" data-url-qty="<?= e(url('packing/qty')) ?>" data-url-bl="<?= e(url('stoklebih/beli_lebih')) ?>" data-trip="<?= (int)($tripBL ?? 0) ?>"
     data-tampil="<?= e($tampil) ?>" data-user="<?= e($user ?? '') ?>" data-url-ta-pulih="<?= e(url('packing/tidak_ada_pulih')) ?>">
  <?php $hariTerakhir = ''; $banyakHari = count(array_unique(array_column($grup, 'hari'))) > 1;
  foreach ($grup as $gi => $g): $semua = count($g['baris']);
    if ($urut === 'input' && $banyakHari && $g['hari'] !== $hariTerakhir): $hariTerakhir = $g['hari']; ?>
    <div class="b-hari" style="margin:14px 2px 6px;font-weight:700;font-size:.8rem;letter-spacing:.04em;text-transform:uppercase;color:var(--teks-2,#5B6283);border-bottom:2px dashed var(--garis,#e5e7eb);padding-bottom:4px">Diinput <?= e(Util::fmtDate($g['hari'], true)) ?></div>
    <?php endif; ?>
    <section class="b-grup <?= $semua > 0 && $g['sudah'] >= $semua ? 'tuntas' : '' ?>" data-grup-kotak="<?= $gi ?>">
      <?php /* Judul grup = nama barang + jumlah keping yang harus diambil, dicetak besar.
               Inilah dua hal yang dibaca sambil berdiri di depan rak; sisanya keterangan kecil. */ ?>
      <header>
        <div class="b-judul">
          <b><?= e($g['nama']) ?></b>
          <span class="b-total">TOTAL <b data-grup-pcs="<?= $gi ?>"><?= (int)($tampil === 'semua' ? $g['qty'] : ($tampil === 'sudah' ? $g['qty_sudah'] : $g['qty_belum'])) ?></b> PCS</span>
          <span class="muted b-ket"><?= $semua ?> customer<?= !empty($g['baris_ta']) ? ' · ' . count($g['baris_ta']) . ' tidak tersedia' : '' ?><?= $g['harga'] > 0 ? ' · ' . rp($g['harga']) . '/pcs' : '' ?><?php
            if ($tampil === 'semua'): ?><span data-grup-sudah="<?= $gi ?>"><?= $g['qty_sudah'] > 0 ? ' · ' . (int)$g['qty_sudah'] . ' pcs sudah dibeli' : '' ?></span><?php endif; ?></span>
        </div>
        <div class="b-kanan">
          <?php $bl = $g['bl'] ?? null; $blKelas = $bl ? ($bl['pilihan'] === 'ya' ? 'ya' : 'tidak') : '';
                $blTeks = !$bl ? 'Beli lebih?' : ($bl['pilihan'] === 'ya' ? 'Beli lebih: ' . StokFisik::teks((int)$bl['jumlah_dasar'], (string)$bl['satuan']) : 'Tidak beli lebih'); ?>
          <button type="button" class="bl-btn <?= $blKelas ?>" data-bl-buka="<?= $gi ?>" title="Catat barang yang dibeli melebihi pesanan customer — otomatis masuk Stok fisik"><?= e($blTeks) ?></button>
          <button type="button" class="btn sm ghost" data-grup-semua="<?= $gi ?>">Tandai semua</button>
        </div>
      </header>
      <div class="bl-panel" data-bl-panel="<?= $gi ?>" hidden data-nama="<?= e($g['nama']) ?>"
           data-bl="<?= e(json_encode(['pilihan' => $bl['pilihan'] ?? '', 'satuan' => $bl['satuan'] ?? '', 'mode' => $bl['mode'] ?? 'unit', 'jumlah' => (float)($bl['jumlah_input'] ?? 0), 'isi' => (int)($g['isi_dikenal'] ?? 0)], JSON_UNESCAPED_UNICODE)) ?>">
      </div>
      <?php foreach ($g['baris'] as $b):
        $sebagian = !$b['penuh'] && !empty($b['bought_at']);           // sudah dibeli sebagian: qty dinaikkan setelah dibeli
        $dibeliEf = !empty($b['bought_at']) ? (int)($b['bought_qty'] ?? $b['qty']) : 0; ?>
        <label class="b-item <?= $b['penuh'] ? 'sudah' : '' ?>" data-grup="<?= $gi ?>"
               data-order-baris="<?= (int)$b['id'] ?>" data-pcs="<?= (int)$b['qty'] ?>" data-nama="<?= e($b['invoice_name']) ?>"
               data-beli="<?= $b['penuh'] ? 0 : (int)$b['pcs_sudah'] ?>" data-dibeli="<?= $dibeliEf ?>"
               data-oleh="<?= e((string)$b['bought_by']) ?>" data-tgl="<?= !empty($b['bought_at']) ? e(Util::fmtDateTime($b['bought_at'])) : '' ?>"
               data-grup-milik="<?= $gi ?>">
          <input type="checkbox" data-order="<?= (int)$b['id'] ?>" <?= $b['penuh'] ? 'checked' : '' ?>>
          <span class="tik" aria-hidden="true"><svg class="ikon" width="18" height="18"><use href="#ik-tik"/></svg></span>
          <span class="isi">
            <b><?= e($b['invoice_name']) ?></b><?= Prioritas::lencana($b) ?>
            <span class="muted"><?= e($b['invoice_number']) ?><?= $b['notes'] ? ' · ' . e($b['notes']) : '' ?></span>
            <?php /* Dua keterangan yang berjalan sendiri-sendiri:
                     1) BELANJA  — sudah/belum dibeli di negara tujuan (dari ketukan di halaman ini)
                     2) PACKING  — belum dicek / ada / kurang / kosong (dari halaman Packing,
                        setelah barangnya benar-benar diterima dan dihitung) */ ?>
            <span class="b-oleh" data-oleh-teks><?= !empty($b['bought_at']) ? '✓ ' . e((string)($b['bought_by'] ?: '?')) . ' · ' . e(Util::fmtDateTime($b['bought_at'])) : '' ?></span>
            <span class="b-status">
              <span class="badge <?= $b['penuh'] ? 'b-hijau' : ($sebagian ? 'b-kuning' : 'b-abu') ?>" data-lencana-beli
                    >
                <?= $b['penuh'] ? 'Sudah dibeli' : ($sebagian ? 'Kurang ' . (int)$b['pcs_belum'] . ' pcs (sudah beli ' . (int)$b['pcs_sudah'] . ')' : 'Belum dibeli') ?></span>
              <span class="badge b-kuning" data-lencana-lebih <?= $b['lebih'] > 0 ? '' : 'hidden' ?>>Lebih <b data-lebih-n><?= (int)$b['lebih'] ?></b> pcs</span>
              <span class="badge b-<?= e(Util::statusBadge((string)$b['status'])) ?>">
                <?= (string)$b['status'] === 'belum_dicek' ? 'Belum packing' : e(Util::statusLabel((string)$b['status'])) ?></span>
            </span>
          </span>
          <?php /* Ketuk angka pcs untuk menurunkan jumlah bila kuota toko terbatas.
                   Sengaja dipisah dari area centang supaya tidak salah tekan. */ ?>
          <span class="b-aksi-baris">
            <button type="button" class="pcs-ubah" data-pcs-ubah title="Ubah jumlah pcs untuk customer ini (isi 0 = tidak tersedia)">
              <span data-pcs-teks><?= (int)$b['qty'] ?> pcs</span> ✎</button>
            <button type="button" class="ta-btn" data-ta title="Barang ini tidak ada di toko / tidak bisa dibeli">Tidak ada</button>
          </span>
        </label>
      <?php endforeach; ?>
      <?php if (!empty($g['baris_ta'])): ?>
      <details class="b-ta-det"<?= $tampil === 'tidak_ada' ? ' open' : '' ?>><summary>Tidak tersedia <span>(<?= count($g['baris_ta']) ?>)</span> <small class="muted">tidak ditagih</small></summary>
      <?php foreach (($g['baris_ta'] ?? []) as $b): ?>
        <div class="b-ta" data-order-baris="<?= (int)$b['id'] ?>" data-nama="<?= e($b['invoice_name']) ?>">
          <span class="isi">
            <b><?= e($b['invoice_name']) ?></b><?= Prioritas::lencana($b) ?>
            <span class="muted"><?= e($b['invoice_number']) ?> · pesanan asli <?= (int)$b['qty'] ?> pcs</span>
            <span class="b-status"><span class="badge b-merah">Tidak tersedia · Rp0</span></span>
            <span class="b-oleh"><?= e((string)preg_replace('/^Tidak tersedia:\s*/u', '', (string)$b['takeout_reason'])) ?>
              · <?= e((string)($b['tidak_ada_by'] ?: '?')) ?><?= !empty($b['tidak_ada_at']) ? ', ' . e(Util::fmtDateTime($b['tidak_ada_at'])) : '' ?></span>
          </span>
          <button type="button" class="ta-btn ada" data-ta-pulih title="Ternyata barangnya ada: kembali ditagih sesuai pesanan asli">Ada lagi</button>
        </div>
      <?php endforeach; ?>
      </details>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php echo preg_replace('/\s*\n\s*/', ' ', ob_get_clean()); ?>
<?php if (($halGrupMaks ?? 1) > 1): ?><div class="pager" style="margin:14px 0"><?= Util::pagerLinks('packing/belanja', array_filter(['period_id' => $periodId ?: null, 'tampil' => $tampil, 'q' => $q, 'urut' => $urut, 'oleh' => $fOleh, 'dari' => $fDari, 'sampai' => $fSampai], fn($v) => $v !== null && $v !== ''), (int)$halGrup, (int)$halGrupMaks, number_format((int)$totalGrup, 0, ',', '.') . ' jenis barang') ?></div><?php endif; ?>

<noscript><p class="muted" style="font-size:.85rem;margin-top:10px">JavaScript sedang mati — gunakan halaman Persiapan Packing untuk menandai barang.</p></noscript>
<?php endif; ?>
