<div class="page-head"><h1>Tulis Cepat / Bulk Order</h1>
  <a class="btn ghost" href="<?= e(url('orders')) ?>">Daftar Order</a></div>

<?php if ($preview === null): ?>
<?php if (!empty($tanpaBatch)): ?>
<div class="alert alert-warn">
  <b>Belum ada batch yang berjalan.</b> Order yang disimpan sekarang akan masuk "tanpa batch" dan angkanya tidak ikut hitungan batch mana pun.
  Buka batch baru (atau buka kembali yang sudah ditutup) di <a href="<?= e(url('settings', ['tab' => 'trip'])) ?>">Pengaturan › Trip / Batch</a>.
</div>
<?php endif; ?>
<?php foreach (($tertunda ?? []) as $t): ?>
<div class="alert alert-warn">
  <b>Ada tempelan yang belum ditutup</b> (<?= (int)$t['rows_saved'] ?> dari <?= (int)$t['rows_total'] ?> baris tersimpan, <?= e(Util::fmtDate($t['updated_at'])) ?>).
  Kalau tempelan itu terputus, baris yang sudah tersimpan aman. Tekan tombol ini untuk merapikan invoice dan melihat rekonsiliasinya.
  <form method="post" action="<?= e(url('orders/bulk_tutup')) ?>" style="display:inline"><?= Util::csrfField() ?>
    <input type="hidden" name="batch" value="<?= e($t['batch_uid']) ?>"><button class="btn sm" type="submit">Rapikan &amp; tutup</button></form>
</div>
<?php endforeach; ?>
<div class="tulis-tab" role="tablist">
  <button class="tab on" type="button" data-tab="teks" role="tab" aria-selected="true">
    <?= Icon::svg('pen', 16) ?> Tempel teks</button>
  <button class="tab" type="button" data-tab="grid" role="tab" aria-selected="false">
    <?= Icon::svg('dashboard', 16) ?> Isi seperti Excel</button>
  <button class="tab" type="button" data-tab="grid_foto" role="tab" aria-selected="false">
    📸 Isi seperti Excel + Foto</button>
</div>

<form method="post" class="card" data-panel="teks">
  <?= Util::csrfField() ?>
  <input type="hidden" name="step" value="preview">
  <div class="hd"><h3>1. Tempel atau ketik order sesuai urutan live</h3></div>
  <div class="bd">
    <div class="alert alert-info" style="font-size:.85rem">
      Satu baris = satu order. Urutan pencatatan saat live tetap disimpan. <b>Salin langsung dari Google Sheets / Excel</b> (sampai 2.000 baris) lalu tempel di sini —
      baris judul (Nama, Barang, Harga, Qty, …) dikenali otomatis, dan kolom <b>Total</b> dipakai untuk memeriksa harga × qty, bukan disimpan sebagai catatan.<br>
      Format kolom: <b>NAMA | BARANG | HARGA | QTY | SUMBER | CATATAN</b> — pemisah boleh <b>|</b>, titik koma, TAB, atau <b>spasi</b>.<br>
      <b>Pakai spasi biasa juga bisa</b> (cocok untuk catatan dari Notes/HP): <span class="mono">KEE DAISO MEITO MILK TEA 25000 1</span>
      — <b>kata pertama dibaca sebagai nama customer</b>, sisanya nama barang. Kalau nama customer lebih dari satu kata,
      pisahkan nama dan barang dengan <b>dua spasi</b>, TAB, atau <b>|</b>: <span class="mono">LIA VINA&nbsp;&nbsp;&nbsp;DAISO MEITO MILK COCOA&nbsp;&nbsp;&nbsp;30000&nbsp;&nbsp;&nbsp;1</span><br>
      Urutan angka bebas: yang besar dibaca sebagai <b>harga satuan</b>, yang kecil sebagai <b>qty</b>. Bentuk
      <span class="mono">AMIGOSGIRL - TOTEBAG TENUN x2 @140.000</span> tetap berlaku.<br>
      Nama identik (beda huruf besar/kecil, spasi, atau tanda baca) otomatis masuk ke customer yang sama. Nama yang hanya mirip tetap dipisah.
    </div>
    <div class="field"><label>Daftar order</label>
      <textarea name="teks" rows="12" style="font-family:ui-monospace,monospace;font-size:.86rem" placeholder="KEE DAISO MEITO MILK TEA 25000 1
AMIGOSGIRL | TOTEBAG TENUN KNIT | 140.000 | 1 | TikTok Live |
RIRIN | UNIQLO AIRISM UV | 299.000 | 1 | Instagram | size L" required><?= e($teks) ?></textarea></div>
    <div class="grid g3">
      <div class="field"><label>Tanggal order</label><input type="date" name="order_date" value="<?= e($order_date) ?>"></div>
      <div class="field"><label>Sumber default</label>
        <select name="source"><option value="">— pilih —</option>
          <?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>" <?= $source === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Batch / trip</label>
        <select name="trip_id"><option value="0"><?= $tanpaBatch ? '— belum ada batch berjalan —' : '— tanpa batch (tidak disarankan) —' ?></option>
          <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $trip_id === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    </div>
  </div>
  <div class="ft"><button class="btn" type="submit">Lanjut ke Preview →</button></div>
</form>

<form method="post" class="card" data-panel="grid" hidden data-kirim-json="g_json">
  <?= Util::csrfField() ?>
  <input type="hidden" name="g_json" value="">
  <input type="hidden" name="step" value="preview">
  <input type="hidden" name="mode" value="grid">
  <div class="hd"><h3>1. Isi tabel seperti Excel</h3></div>
  <div class="bd">
    <div class="alert alert-info" style="font-size:.85rem">
      Ketik langsung di kotaknya. <b>Tab</b> pindah ke kolom sebelah, <b>Enter</b> turun ke baris bawah
      (baris baru muncul sendiri kalau sudah di baris terakhir), <b>↑ ↓</b> pindah baris.<br>
      Bisa juga <b>salin-tempel langsung dari Excel / Google Sheets</b>: blok beberapa kolom &amp; baris,
      lalu tempel di kotak pertama — tabel terisi otomatis.
    </div>
    <div class="tbl-wrap"><table class="tbl grid-input" data-grid>
      <thead><tr><th style="width:38px">#</th><th>Nama customer</th><th>Barang</th>
        <th class="num" style="width:120px">Harga satuan</th><th class="num" style="width:78px">Qty</th>
        <th style="width:130px">Sumber</th><th style="width:150px">Catatan</th><th style="width:40px"></th></tr></thead>
      <tbody>
        <?php for ($i = 0; $i < 12; $i++): ?>
        <tr data-baris>
          <td class="mid muted nomor"><?= $i + 1 ?></td>
          <td><input type="text" name="g_nama[]" data-kol="0" autocomplete="off"></td>
          <td><input type="text" name="g_barang[]" data-kol="1" list="saran-barang-kalk" autocomplete="off"></td>
          <td><input type="text" name="g_harga[]" data-kol="2" class="rupiah num" inputmode="numeric" autocomplete="off"></td>
          <td><input type="text" name="g_qty[]" data-kol="3" class="num" inputmode="numeric" autocomplete="off"></td>
          <td><input type="text" name="g_sumber[]" data-kol="4" list="sumberlist2" autocomplete="off"></td>
          <td><input type="text" name="g_catatan[]" data-kol="5" autocomplete="off"></td>
          <td class="mid"><button class="baris-hapus" type="button" title="Kosongkan baris ini">&times;</button></td>
        </tr>
        <?php endfor; ?>
      </tbody>
    </table></div>
    <datalist id="sumberlist2"><?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>"><?php endforeach; ?></datalist>
    <div class="btn-group" style="margin-top:12px">
      <button class="btn ghost sm" type="button" data-tambah-baris>+ Tambah 5 baris</button>
      <span class="muted" style="align-self:center;font-size:.82rem"><span data-hitung-baris>0</span> baris terisi</span>
    </div>
    <div class="grid g3" style="margin-top:14px">
      <div class="field"><label>Tanggal order</label><input type="date" name="order_date" value="<?= e($order_date) ?>"></div>
      <div class="field"><label>Sumber default</label>
        <select name="source"><option value="">— pilih —</option>
          <?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>" <?= $source === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Batch / trip</label>
        <select name="trip_id"><option value="0"><?= $tanpaBatch ? '— belum ada batch berjalan —' : '— tanpa batch (tidak disarankan) —' ?></option>
          <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $trip_id === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    </div>
  </div>
  <div class="ft"><button class="btn" type="submit">Lanjut ke Preview →</button></div>
</form>

<form method="post" class="card" data-panel="grid_foto" hidden data-kirim-json="g_json" data-foto-upload-url="<?= e(url('orders/bulk_foto')) ?>">
  <?= Util::csrfField() ?>
  <input type="hidden" name="g_json" value="">
  <input type="hidden" name="step" value="preview">
  <input type="hidden" name="mode" value="grid_foto">
  <div class="hd"><h3>1. Isi tabel seperti Excel + Foto Barang</h3></div>
  <div class="bd">
    <div class="alert alert-info" style="font-size:.85rem">
      Cocok untuk <b>aksesoris, skincare, baju, atau barang titipan dengan varian warna/model</b> agar foto tidak pernah tertukar saat belanja &amp; packing.<br>
      Ketik atau <b>salin-tempel langsung dari Excel / Google Sheets</b> di kolom teks, lalu klik <b>📷 Pilih Foto</b> (atau langsung <b>Ctrl+V / Paste gambar</b> di baris tersebut) untuk melampirkan foto per baris.
    </div>
    <div class="tbl-wrap"><table class="tbl grid-input" data-grid>
      <thead><tr><th style="width:38px">#</th><th>Nama customer</th><th>Barang</th>
        <th class="num" style="width:115px">Harga satuan</th><th class="num" style="width:72px">Qty</th>
        <th style="width:120px">Sumber</th><th style="width:135px">Catatan</th><th style="width:170px">📸 Foto (Kamera / Galeri)</th><th style="width:38px"></th></tr></thead>
      <tbody>
        <?php for ($i = 0; $i < 12; $i++): ?>
        <tr data-baris>
          <td class="mid muted nomor"><?= $i + 1 ?></td>
          <td><input type="text" name="g_nama[]" data-kol="0" autocomplete="off"></td>
          <td><input type="text" name="g_barang[]" data-kol="1" list="saran-barang-kalk" autocomplete="off"></td>
          <td><input type="text" name="g_harga[]" data-kol="2" class="rupiah num" inputmode="numeric" autocomplete="off"></td>
          <td><input type="text" name="g_qty[]" data-kol="3" class="num" inputmode="numeric" autocomplete="off"></td>
          <td><input type="text" name="g_sumber[]" data-kol="4" list="sumberlist2" autocomplete="off"></td>
          <td><input type="text" name="g_catatan[]" data-kol="5" autocomplete="off"></td>
          <td class="kol-foto" data-foto-sel>
            <input type="hidden" name="g_foto[]" data-kol-foto value="">
            <div class="gf-wrap">
              <img class="gf-thumb" data-foto-img src="" alt="" hidden>
              <label class="btn ghost sm gf-pilih" title="Ambil foto langsung dengan kamera">
                <span>📸 Kamera</span>
                <input type="file" accept="image/*" capture="environment" data-foto-input hidden>
              </label>
              <label class="btn ghost sm gf-pilih" title="Pilih foto dari galeri/album">
                <span data-foto-label>🖼️ Galeri</span>
                <input type="file" accept="image/*" data-foto-input hidden>
              </label>
              <button type="button" class="baris-hapus gf-hapus" data-foto-hapus title="Hapus foto" hidden>&times;</button>
            </div>
          </td>
          <td class="mid"><button class="baris-hapus" type="button" title="Kosongkan baris ini">&times;</button></td>
        </tr>
        <?php endfor; ?>
      </tbody>
    </table></div>
    <div class="btn-group" style="margin-top:12px">
      <button class="btn ghost sm" type="button" data-tambah-baris>+ Tambah 5 baris</button>
      <span class="muted" style="align-self:center;font-size:.82rem"><span data-hitung-baris>0</span> baris terisi</span>
    </div>
    <div class="grid g3" style="margin-top:14px">
      <div class="field"><label>Tanggal order</label><input type="date" name="order_date" value="<?= e($order_date) ?>"></div>
      <div class="field"><label>Sumber default</label>
        <select name="source"><option value="">— pilih —</option>
          <?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>" <?= $source === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Batch / trip</label>
        <select name="trip_id"><option value="0"><?= $tanpaBatch ? '— belum ada batch berjalan —' : '— tanpa batch (tidak disarankan) —' ?></option>
          <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $trip_id === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    </div>
  </div>
  <div class="ft"><button class="btn" type="submit">Lanjut ke Preview →</button></div>
</form>

<?php else: ?>
<?php
  $nMerah = 0; $nCek = 0; $nDobel = 0; $nBaru = 0; $nWarn = 0; $nilaiHitung = 0.0; $nilaiSheet = 0.0; $adaSheet = 0;
  foreach ($preview as $p) {
      if ($p['issues']) $nMerah++;
      elseif ($p['cek']) $nCek++;
      if (!empty($p['dobel'])) $nDobel++;
      if (!$p['issues'] && !$p['customer'] && (empty($p['gabung_baris']) || $p['gabung_baris'] === $p['no'])) $nBaru++;
      if ($p['warnings']) $nWarn++;
      $nilaiHitung += (float)$p['row']['harga'] * (int)$p['row']['qty'];
      if (($p['row']['total_sheet'] ?? null) !== null) { $nilaiSheet += (float)$p['row']['total_sheet']; $adaSheet++; }
  }
  $meta = $meta ?? [];
  $namaKolom = ['nama' => 'Nama', 'barang' => 'Barang', 'harga' => 'Harga', 'qty' => 'Qty', 'sumber' => 'Sumber', 'catatan' => 'Catatan', 'total' => 'Total'];
?>
<div class="card bulk-ringkas">
  <div class="hd"><h3>Ringkasan bacaan</h3>
    <span class="muted" style="font-size:.82rem"><?= count($preview) ?> baris dibaca<?= !empty($meta['dilewati']) ? ' · ' . count($meta['dilewati']) . ' baris dilewati' : '' ?></span></div>
  <div class="bd">
    <div class="bulk-pil">
      <span class="pil <?= $nMerah ? 'merah' : 'hijau' ?>"><b><?= $nMerah ?></b> perlu diperbaiki</span>
      <span class="pil <?= $nCek ? 'oranye' : 'hijau' ?>"><b><?= $nCek ?></b> perlu dicek</span>
      <span class="pil <?= $nDobel ? 'kuning' : 'hijau' ?>"><b><?= $nDobel ?></b> kemungkinan dobel</span>
      <span class="pil biru"><b><?= $nBaru ?></b> customer baru</span>
    </div>
    <p class="muted" style="font-size:.84rem;margin:10px 0 0">
      <?php if (($meta['mode'] ?? '') === 'sheets'): ?>
        Dibaca sebagai <b>tabel dari Sheets/Excel</b>.
        <?php if (!empty($meta['judul'])): ?>Baris judul dikenali — kolom: <b><?= e(implode(' · ', array_map(fn($k) => $namaKolom[$k] ?? $k, $meta['kolom']))) ?></b>.
        <?php else: ?>Tanpa baris judul, urutan kolom dianggap <b>Nama · Barang · Harga · Qty · Sumber · Catatan</b>. Angka besar di kolom ke-5/6 yang cocok dengan harga × qty dibaca sebagai <b>Total</b> (pemeriksa), bukan catatan.<?php endif; ?>
        <?php if (!empty($meta['abaikan'])): ?> Kolom tidak dipakai: <?= e(implode(', ', $meta['abaikan'])) ?>.<?php endif; ?>
      <?php elseif (($meta['mode'] ?? '') === 'grid_foto'): ?>Dari tabel isian <b>Isi seperti Excel + Foto</b>.
      <?php elseif (($meta['mode'] ?? '') === 'grid'): ?>Dari tabel isian.
      <?php else: ?>Dibaca sebagai teks biasa (satu baris = satu order).<?php endif; ?>
    </p>
    <?php if (!empty($meta['dilewati'])): ?>
      <details style="margin-top:8px;font-size:.82rem"><summary>Baris yang sengaja dilewati (<?= count($meta['dilewati']) ?>) — baris total/angka saja di Sheets</summary>
        <ul style="margin:.4rem 0 0;padding-left:1.1rem"><?php foreach (array_slice($meta['dilewati'], 0, 20) as $d): ?><li>baris <?= (int)$d['no'] ?>: <span class="mono"><?= e(mb_substr($d['teks'], 0, 90)) ?></span></li><?php endforeach; ?></ul></details>
    <?php endif; ?>
    <div class="bulk-nilai">
      <div><span class="muted">Nilai seluruh baris (harga × qty)</span><b><?= e(Util::rp($nilaiHitung)) ?></b></div>
      <?php if ($adaSheet): ?>
        <div><span class="muted">Total di Sheets (<?= $adaSheet ?> baris)</span><b><?= e(Util::rp($nilaiSheet)) ?></b></div>
        <div><span class="muted">Selisih</span><?php $sel = $nilaiHitung - $nilaiSheet; ?>
          <b class="<?= abs($sel) < 1 ? 'ok' : 'salah' ?>"><?= abs($sel) < 1 ? '✔ cocok' : e(Util::rp($sel)) ?></b></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<noscript><div class="alert alert-error">Halaman ini membutuhkan JavaScript aktif untuk menyimpan order dalam jumlah besar.</div></noscript>
<form method="post" class="card" data-kirim-json="rows_json" data-bulk-simpan
      data-simpan-url="<?= e(url('orders/bulk_chunk')) ?>" data-selesai-url="<?= e(url('orders/bulk_finish')) ?>"
      data-foto-upload-url="<?= e(url('orders/bulk_foto')) ?>"
      data-nilai-sheet="<?= e((string)$nilaiSheet) ?>">
  <?= Util::csrfField() ?>
  <input type="hidden" name="step" value="commit">
  <input type="hidden" name="rows_json" value="">
  <input type="hidden" name="batch" value="<?= e($batch) ?>">
  <input type="hidden" name="jumlah" value="<?= count($preview) ?>">
  <input type="hidden" name="order_date" value="<?= e($order_date) ?>">
  <input type="hidden" name="source" value="<?= e($source) ?>">
  <input type="hidden" name="trip_id" value="<?= (int)$trip_id ?>">
  <div class="hd"><h3>2. Preview pencocokan — perbaiki sebelum disimpan</h3>
    <span class="badge <?= $nMerah ? 'b-merah' : ($nCek ? 'b-kuning' : 'b-hijau') ?>" data-status-badge><?= $nMerah ? $nMerah . ' baris perlu diperbaiki' : ($nCek ? $nCek . ' baris perlu dicek' : 'semua baris siap') ?></span></div>
  <div class="bulk-alat">
    <button class="btn ghost sm" type="button" data-hanya-cek aria-pressed="false">Tampilkan hanya yang perlu dilihat (<span data-n-lihat><?= $nMerah + $nCek + $nDobel ?></span>)</button>
    <button class="btn ghost sm" type="button" data-loncat>Loncat ke masalah berikutnya ↓</button>
    <?php if ($nDobel): ?><button class="btn ghost sm" type="button" data-lewati-dobel>Lewati semua yang kemungkinan dobel (<?= $nDobel ?>)</button><?php endif; ?>
  </div>
  <div class="bd" style="padding:0">
    <div class="tbl-wrap"><table class="tbl bulk-tbl" data-bulk-tbl>
      <thead><tr><th>#</th><th>Nama Customer</th><th>Barang</th><th class="num">Harga satuan</th><th class="num">Qty</th><th>Sumber</th><th>Catatan</th><th style="width:155px">📸 Foto</th><th>Hasil Pencocokan</th><th class="mid">Lewati</th></tr></thead>
      <tbody><?php foreach ($preview as $i => $p): $r = $p['row'];
          $masalah = $p['issues'] ? 'merah' : ($p['cek'] ? 'cek' : (!empty($p['dobel']) ? 'dobel' : ''));
          $ringan = ($masalah === '' && !$p['mirip'] && !$p['warnings']);
          $cid = (int)($p['customer']['id'] ?? 0);
          $fotoR = trim((string)($r['foto'] ?? ''));
          $json = ['nama' => $r['nama'], 'barang' => $r['barang'], 'harga' => number_format($r['harga'], 0, ',', '.'), 'qty' => (int)$r['qty'],
                   'sumber' => $r['sumber'], 'catatan' => $r['catatan'], 'foto' => $fotoR, 'customer_id' => $cid];
      ?>
        <tr data-baris data-namakey="<?= e(Util::nameKey($r['nama'])) ?>" <?= $masalah ? 'data-masalah="' . $masalah . '"' : '' ?> <?= !empty($p['dobel']) ? 'data-dobel' : '' ?> <?= $ringan ? 'data-ringan data-json="' . e(json_encode($json, JSON_UNESCAPED_UNICODE)) . '"' : '' ?>
            class="<?= $p['issues'] ? 'b-baris-merah' : ($p['cek'] ? 'b-baris-cek' : '') ?>">
          <td<?php if (!empty($r['baris_asal']) && (int)$r['baris_asal'] !== (int)$p['no']): ?> title="Baris ke-<?= (int)$r['baris_asal'] ?> di tempelan"<?php endif; ?>><?= $p['no'] ?></td>
          <?php if ($ringan): ?>
          <td><?= e($r['nama']) ?></td>
          <td><?= e($r['barang']) ?></td>
          <td class="num"><?= e(number_format($r['harga'], 0, ',', '.')) ?></td>
          <td class="num"><?= (int)$r['qty'] ?></td>
          <td><?= e($r['sumber']) ?></td>
          <td><?= e($r['catatan']) ?></td>
          <?php else: ?>
          <td><input type="text" name="nama[]" value="<?= e($r['nama']) ?>" style="min-width:100px;width:100%">
              <input type="hidden" name="customer_id[]" value="<?= $cid ?>">
              <?php if ($p['nama_saran'] && $r['nama'] === ''): ?><button class="btn ghost sm" type="button" data-pakai-nama="<?= e($p['nama_saran']) ?>" style="margin-top:4px">Pakai: <?= e($p['nama_saran']) ?></button><?php endif; ?></td>
          <td><input type="text" name="barang[]" value="<?= e($r['barang']) ?>" style="min-width:120px;width:100%"></td>
          <td class="num"><input type="text" name="harga[]" value="<?= e(number_format($r['harga'], 0, ',', '.')) ?>" class="rupiah" style="width:92px"></td>
          <td class="num"><input type="number" name="qty[]" value="<?= (int)$r['qty'] ?>" min="1" style="width:56px"></td>
          <td><input type="text" name="sumber[]" value="<?= e($r['sumber']) ?>" list="sumberlist" style="width:92px"></td>
          <td><input type="text" name="catatan[]" value="<?= e($r['catatan']) ?>" style="width:100px"></td>
          <?php endif; ?>
          <td class="kol-foto" data-foto-sel>
            <input type="hidden" name="foto[]" data-kol-foto value="<?= e($fotoR) ?>">
            <div class="gf-wrap">
              <img class="gf-thumb" data-foto-img src="<?= $fotoR !== '' ? e(Util::asset($fotoR)) : '' ?>" alt=""<?= $fotoR !== '' ? '' : ' hidden' ?>>
              <label class="btn ghost sm gf-pilih" title="Ambil foto langsung dengan kamera">
                <span>📸</span>
                <input type="file" accept="image/*" capture="environment" data-foto-input hidden>
              </label>
              <label class="btn ghost sm gf-pilih" title="Pilih dari galeri/album">
                <span data-foto-label><?= $fotoR !== '' ? 'Ganti' : '🖼️ Galeri' ?></span>
                <input type="file" accept="image/*" data-foto-input hidden>
              </label>
              <button type="button" class="baris-hapus gf-hapus" data-foto-hapus title="Hapus foto"<?= $fotoR !== '' ? '' : ' hidden' ?>>&times;</button>
            </div>
          </td>
          <td style="min-width:150px">
            <span data-hasil-cocok>
            <?php if ($p['customer']): ?>
              <span class="badge b-hijau">Customer lama</span>
              <a href="<?= e(url('customers/view', ['id' => $p['customer']['id']])) ?>" target="_blank"><?= e($p['customer']['invoice_name']) ?></a>
            <?php elseif (!empty($p['gabung_baris']) && $p['gabung_baris'] !== $p['no']): ?>
              <span class="badge b-biru">Gabung ke baris #<?= (int)$p['gabung_baris'] ?></span>
            <?php else: ?>
              <span class="badge b-kuning">Customer baru</span>
            <?php endif; ?>
            </span>
            <?php if ($p['mirip']): ?>
              <div style="font-size:.75rem;margin-top:3px" class="muted" data-mirip-blok>Mirip:
                <?php foreach ($p['mirip'] as $m): ?>
                  <span class="mirip-satu"><a href="<?= e(url('customers/view', ['id' => $m['id']])) ?>" target="_blank"><?= e($m['invoice_name']) ?></a> (<?= e($m['similarity']) ?>%)
                    <button class="btn sm" type="button" data-gabung-ke="<?= (int)$m['id'] ?>" data-gabung-nama="<?= e($m['invoice_name']) ?>">Gabungkan</button></span>
                <?php endforeach; ?>
                <label class="chk" style="font-size:.75rem"><input type="checkbox" name="force_new[<?= $i ?>]" value="1"> paksa customer terpisah</label>
              </div>
            <?php endif; ?>
            <?php if (!$p['customer']): ?>
              <div class="pilih-lama" data-pilih-blok><input type="search" list="custlist" data-pilih-lama autocomplete="off" placeholder="🔍 Customer lama…" title="Ternyata customer lama? Pilih dari daftar" aria-label="Pilih customer lama"></div>
            <?php endif; ?>
            <?php foreach ($p['issues'] as $is): ?><div style="font-size:.75rem;color:var(--merah)">⚠ <?= e($is) ?></div><?php endforeach; ?>
            <?php foreach ($p['cek'] as $is): ?><div style="font-size:.75rem;color:var(--oranye);font-weight:600">▲ <?= e($is) ?></div><?php endforeach; ?>
            <?php foreach (($p['warnings'] ?? []) as $is): ?><div style="font-size:.75rem;color:#9a6700">● <?= e($is) ?></div><?php endforeach; ?>
            <?php if ($ringan): ?><button class="btn ghost sm" type="button" data-ubah-baris style="margin-top:4px">Ubah</button><?php endif; ?>
          </td>
          <td class="mid"><input type="checkbox" name="skip[<?= $i ?>]" value="1"></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <datalist id="sumberlist"><?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>"><?php endforeach; ?></datalist>
    <datalist id="custlist"><?php foreach (($custlist ?? []) as $cl): ?><option value="<?= e($cl['invoice_name']) ?>" label="<?= e($cl['code']) ?>"><?php endforeach; ?></datalist>
    <script type="application/json" id="custmap"><?= json_encode(array_column($custlist ?? [], 'id', 'invoice_name'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  </div>
  <div class="sticky-actions">
    <?php if ($nCek || $nMerah): ?>
      <label class="chk" style="margin-right:6px" data-ack-wrap>
        <input type="checkbox" data-ack<?= $nCek ? '' : ' checked' ?>>
        <span><?php if ($nCek): ?>Saya sudah melihat <b><?= $nCek ?></b> baris bertanda ▲ oranye<?php endif; ?></span></label>
    <?php endif; ?>
    <button class="btn" type="submit" data-simpan-tombol>Simpan <?= count($preview) ?> Order ke Invoice Aktif</button>
    <a class="btn ghost" href="<?= e(url('orders/bulk')) ?>">← Ulangi input</a>
    <span class="muted" data-pesan-blok style="align-self:center;font-size:.82rem;color:var(--merah)"></span>
    <span class="muted" style="align-self:center;font-size:.82rem">Tanggal: <?= e(Util::fmtDate($order_date)) ?> · Periode: <?= e(Periods::label(Periods::ensureFor($order_date))) ?></span>
  </div>
</form>

<div class="simpan-lapis" data-simpan-lapis hidden role="dialog" aria-modal="true" aria-labelledby="simpanJudul">
  <div class="simpan-kartu">
    <h3 id="simpanJudul" data-simpan-judul>Menyimpan order…</h3>
    <div class="simpan-bar" aria-hidden="true"><div class="isi" data-simpan-isi style="width:0%"></div></div>
    <p class="simpan-teks" data-simpan-teks>Menyiapkan…</p>
    <p class="muted" style="font-size:.8rem;margin:0 0 12px">Jangan tutup halaman ini sampai selesai. Kalau koneksi sempat putus, tekan <b>Coba lagi</b> — baris yang sudah tersimpan tidak akan ganda.</p>
    <div class="btn-group"><button class="btn" type="button" data-simpan-ulang hidden>Coba lagi</button>
      <button class="btn ghost" type="button" data-simpan-tutup hidden>Kembali ke preview</button></div>
  </div>
</div>
<?php endif; ?>
