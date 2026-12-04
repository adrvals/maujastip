<div class="page-head"><h1>Persiapan Packing</h1>
  <a class="btn ghost" href="<?= e(url('packing/belanja', ['period_id' => $periodId])) ?>">🛍️ Daftar Belanja</a>
  <span class="badge b-abu" data-ring="belum">Belum dicek: <?= (int)($ringkas['belum'] ?? 0) ?></span>
  <span class="badge b-hijau" data-ring="ada">Ada: <?= (int)($ringkas['ada'] ?? 0) ?></span>
  <span class="badge b-kuning" data-ring="kurang">Kurang: <?= (int)($ringkas['kurang'] ?? 0) ?></span>
  <span class="badge b-merah" data-ring="kosong">Kosong: <?= (int)($ringkas['kosong'] ?? 0) ?></span>
</div>

<form method="get" class="card filter-ringkas" data-noguard><input type="hidden" name="r" value="packing"><input type="hidden" name="period_id" value="0">
  <div class="bd"><div class="grid g3">
    <div class="field"><label>Status barang</label><select name="status" onchange="this.form.submit()"><option value="">Semua</option>
      <?php foreach (OrderRepo::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(Util::statusLabel($s)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="nama barang / customer / nomor invoice"></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit" style="width:100%">Terapkan</button></div>
  </div></div>
</form>

<?php if ($cariRingkas): $cr = $cariRingkas; ?>
  <p class="pk-ringkas">🔎 <b><?= e($q) ?></b>: <?= (int)$cr['baris'] ?> barang (<?= (int)$cr['pcs'] ?> pcs) di <?= (int)$cr['inv'] ?> invoice ·
    ✅ <?= (int)$cr['ada'] ?> ada · ⚠️ <?= (int)$cr['kurang'] ?> kurang<?= (int)$cr['kosong'] ? ' · ❌ ' . (int)$cr['kosong'] . ' tidak ada' : '' ?> · ⏳ <?= (int)$cr['belum'] ?> belum dicek
    <span class="muted kecil">— urut sesuai urutan input</span></p>
<?php endif; ?>
<?php if (!$invoices): ?>
  <div class="card"><div class="bd empty"><div class="big">📦</div><p>Tidak ada invoice pada periode ini.</p></div></div>
<?php else: ?>
  <div class="card"><div class="bd" style="padding:14px 18px">
    <p class="muted" style="margin:0;font-size:.88rem">
      <b>Semua langsung tersimpan tanpa tombol Simpan.</b>
      Centang <b>Siap</b> untuk barang yang sudah disiapkan (atau <b>Tandai semua</b> per customer),
      tekan <b>ADA / KURANG / TIDAK ADA</b> untuk hasil pemeriksaan, lalu pilih <b>cara kirim</b> customer di bagian bawah kartu.
    </p>
  </div></div>
<?php endif; ?>

<?php /* Alamat & token untuk penyimpanan satu ketukan. */ ?>
<div hidden data-packing data-url="<?= e(url('packing/check')) ?>" data-csrf="<?= e(Util::csrf()) ?>" data-period="<?= (int)$periodId ?>"></div>

<?php $semuaIdPk = []; foreach ($invoices as $iv) foreach ($iv['items'] as $it) $semuaIdPk[] = (int)$it['id'];
  $operLbl = Oper::label($semuaIdPk); $tungguO = Persetujuan::menungguUntuk('order', $semuaIdPk);
  $kembaliPk = url('packing', array_filter(array_diff_key($_GET, ['r' => 1]), 'is_scalar')); ?>
<?php foreach ($invoices as $inv): ?>
<div class="card" data-kartu-invoice="<?= (int)$inv['id'] ?>" id="inv-<?= (int)$inv['id'] ?>">
  <div class="hd">
    <h3 aria-level="2"><a href="<?= e(url('invoices/view', ['id' => $inv['id']])) ?>"><?= e($inv['invoice_name']) ?></a><?= Prioritas::lencana($inv) ?></h3>
    <span class="badge b-biru mono"><?= e($inv['number']) ?></span>
    <span class="badge b-<?= e(Util::statusBadge($inv['status'])) ?>"><?= e(Util::statusLabel($inv['status'])) ?></span>
    <span data-sisa-cek>
      <?php if ((int)$inv['belum'] === 0): ?><span class="badge b-hijau">Packing selesai</span>
      <?php else: ?><span class="badge b-kuning"><?= (int)$inv['belum'] ?> barang belum dicek</span><?php endif; ?>
    </span>
    <?php
      $stKemPk = !empty($inv['shipped_at']) ? 'dikirim' : (!empty($inv['ready_at']) ? 'ready' : ((!empty($inv['preparing_at']) || (int)$inv['siap'] > 0) ? 'disiapkan' : 'belum'));
    ?>
    <span data-status-kemas="<?= (int)$inv['id'] ?>">
      <?php if ($stKemPk === 'dikirim'): ?><span class="badge b-hijau">🚚 Sudah Dikirim</span>
      <?php elseif ($stKemPk === 'ready'): ?><span class="badge b-biru">🏷️ Paket Ready</span>
      <?php elseif ($stKemPk === 'disiapkan'): ?><span class="badge b-kuning">📦 Sedang Disiapkan</span>
      <?php else: ?><span class="badge b-abu">⏳ Belum Disiapkan</span><?php endif; ?>
    </span>
    <span class="right muted" data-angka-invoice>Total <?= rp($inv['total']) ?> · dibayar <?= rp($inv['paid']) ?> · sisa <?= rp($inv['balance']) ?></span>
  </div>
  <?php if ($inv['overpay'] > 0): ?>
    <div class="bd" style="padding-bottom:0"><div class="alert alert-warn">Customer sudah membayar lebih besar dari invoice: kelebihan <b><?= rp($inv['overpay']) ?></b>.
      <a href="<?= e(url('invoices/view', ['id' => $inv['id']])) ?>">Tentukan saldo lebih bayar / refund transfer →</a></div></div>
  <?php endif; ?>
  <?php if (!empty($inv['hadiah'])): ?>
    <div class="bd" style="padding-bottom:0"><div class="alert alert-info" style="margin:0">🎁 <b>Jangan lupa hadiah gratis:</b>
      <?= implode(', ', array_map(fn($h) => '<b>' . e((string)$h['hadiah_nama']) . '</b> <span class="muted">(voucher ' . e($h['name']) . ')</span>', $inv['hadiah'])) ?></div></div>
  <?php endif; ?>
  <div class="pack-bar">
    <label class="chk siap-semua-lbl"><input type="checkbox" data-siap-semua="<?= (int)$inv['id'] ?>" <?= $inv['jml'] > 0 && $inv['siap'] === $inv['jml'] ? 'checked' : '' ?>>
      <b>Tandai semua disiapkan</b> <span class="muted" data-siap-hitung>(<?= (int)$inv['siap'] ?>/<?= (int)$inv['jml'] ?>)</span></label>
    <?php if (empty($inv['shipped_at'])): ?>
      <button type="button" class="btn sm <?= $stKemPk === 'ready' ? 'primary' : 'ghost' ?>" data-ready-invoice="<?= (int)$inv['id'] ?>" data-ready-val="<?= $stKemPk === 'ready' ? '1' : '0' ?>" title="Tandai paket sudah selesai dikemas & masuk tumpukan Paket Ready (Siap Kirim)">
        🏷️ <?= $stKemPk === 'ready' ? 'Paket Ready ✓' : 'Tandai Paket Ready' ?>
      </button>
    <?php endif; ?>
    <span class="spacer"></span>
    <span class="muted kecil">Semua barang:</span>
    <form method="post" action="<?= e(url('packing/semua')) ?>" data-konfirmasi="Tandai SEMUA barang <?= e($inv['invoice_name']) ?> sebagai ADA?"><?= Util::csrfField() ?>
      <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>"><input type="hidden" name="period_id" value="<?= (int)$periodId ?>">
      <input type="hidden" name="status" value="ada"><button class="btn sm ok" type="submit"><?= Icon::svg('check', 14) ?> Semua ADA</button></form>
    <form method="post" action="<?= e(url('packing/semua')) ?>" data-konfirmasi="Tandai SEMUA barang <?= e($inv['invoice_name']) ?> TIDAK ADA? Barangnya dikeluarkan dari invoice dan tagihan ikut berkurang."><?= Util::csrfField() ?>
      <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>"><input type="hidden" name="period_id" value="<?= (int)$periodId ?>">
      <input type="hidden" name="status" value="kosong"><button class="btn sm ghost" type="submit">Semua TIDAK ADA</button></form>
  </div>
  <?php $nKos = count(array_filter($inv['items'], fn($o) => $o['status'] === 'kosong')); $sembunyi = $nKos > 0 && $status !== 'kosong';
        $modeCari = $q !== '' && !empty($inv['cocok']); $nLain = $modeCari ? count($inv['items']) - (int)$inv['cocok'] : 0;
        $sorot = fn(string $t) => $modeCari ? preg_replace('~(' . preg_quote(e($q), '~') . ')~iu', '<mark>$1</mark>', e($t)) : e($t); ?>
  <div class="bd" style="padding:0">
    <?php if ($sembunyi): ?><button type="button" class="pk-toggle" data-pk-toggle aria-expanded="false">▸ <b><?= $nKos ?> barang tidak ada</b> <small>(disembunyikan, tidak ditagih) — <span data-pk-aksi>tampilkan</span></small></button><?php endif; ?>
    <div class="tbl-wrap<?= $sembunyi ? ' pk-sembunyi' : '' ?>"><table class="tbl tbl-packing" style="min-width:860px">
      <thead><tr><th class="mid" title="Sudah disiapkan">Siap</th><th>Foto</th><th>Barang</th><th class="mid">Belanja</th><th class="num">Order</th><th class="num">Ditagih</th><th class="num">Subtotal</th><th style="min-width:330px">Hasil pemeriksaan</th></tr></thead>
      <tbody><?php foreach ($inv['items'] as $o): ?>
        <tr class="<?= $sembunyi && $o['status'] === 'kosong' ? 'pk-kosong' : '' ?><?= $modeCari ? (!empty($o['cocok']) ? ' pk-cocok' : ' pk-lain pk-tersembunyi') : '' ?>" data-cek="<?= (int)$o['id'] ?>" data-qty="<?= (int)$o['qty'] ?>" data-status="<?= e($o['status']) ?>">
          <td class="mid"><input type="checkbox" class="siap-cek" data-siap="<?= (int)$o['id'] ?>" <?= $o['prepared_at'] ? 'checked' : '' ?>
                 title="<?= $o['prepared_at'] ? 'Disiapkan ' . e(Util::fmtDateTime($o['prepared_at'])) . ' oleh ' . e((string)$o['prepared_by']) : 'Tandai sudah disiapkan' ?>" aria-label="Sudah disiapkan"></td>
          <td><?php if ($o['photo']): ?><img class="thumb" src="<?= e(Util::asset($o['photo'])) ?>" alt=""><?php else: ?><span class="muted">—</span><?php endif; ?></td>
          <td class="potong" title="<?= e($o['item_name']) ?>"><?= $sorot((string)$o['item_name']) ?><?php if ($o['notes']): ?><br><small class="muted"><?= e($o['notes']) ?></small><?php endif; ?>
            <div class="cek-jejak" data-jejak>
              <?php if ($o['checked_by']): ?><small class="muted"><?= e($o['checked_by']) ?> · <?= e(Util::fmtDateTime($o['checked_at'])) ?></small><?php endif; ?>
            </div>
            <?php foreach ($operLbl[(int)$o['id']] ?? [] as $l): ?><span class="tanda-oper"><?= e($l) ?></span><?php endforeach; ?>
            <?php if (isset($tungguO[(int)$o['id']])): ?><span class="tanda-setuju"><?= e($tungguO[(int)$o['id']]) ?></span><?php endif; ?>
            <?php if (empty($o['rs']) && Oper::maks($o) > 0): ?><a class="oper-link" href="<?= e(url('oper', ['order_id' => (int)$o['id'], 'kembali' => $kembaliPk])) ?>">↪ Oper ke customer lain</a><?php endif; ?></td>
          <td class="mid">
            <?php if (Belanja::penuh($o)): ?>
              <span class="badge b-hijau" title="Dibeli <?= e(Util::fmtDateTime($o['bought_at'])) ?> oleh <?= e((string)$o['bought_by']) ?>">Sudah dibeli</span>
            <?php elseif (!empty($o['bought_at'])): ?>
              <span class="badge b-kuning" title="Qty dinaikkan setelah sebagian dibeli">Kurang <?= (int)Belanja::pcsBelum($o) ?> pcs</span>
            <?php else: ?>
              <span class="badge b-abu">Belum dibeli</span>
            <?php endif; ?>
          </td>
          <td class="num"><?= (int)$o['qty'] ?></td>
          <td class="num" data-ditagih><b><?= (int)InvoiceRepo::billedQty($o) ?></b></td>
          <td class="num" data-subtotal><?= rp($o['subtotal']) ?></td>
          <td>
            <?php /* Tiga tombol besar: satu ketukan = tersimpan. Pilihan lanjutan
                     (jumlah tersedia / ditagih atau tidak) baru muncul saat memang dibutuhkan. */ ?>
            <div class="cek-grup" role="group" aria-label="Status barang <?= e($o['item_name']) ?>">
              <button type="button" class="cek ada <?= $o['status'] === 'ada' ? 'aktif' : '' ?>" data-set="ada">
                <?= Icon::svg('check', 16) ?> ADA</button>
              <button type="button" class="cek kurang <?= $o['status'] === 'kurang' ? 'aktif' : '' ?>" data-set="kurang">KURANG</button>
              <button type="button" class="cek kosong <?= $o['status'] === 'kosong' ? 'aktif' : '' ?>" data-set="kosong">TIDAK ADA</button>
              <button type="button" class="cek balik <?= $o['status'] === 'belum_dicek' ? 'aktif' : '' ?>" data-set="belum_dicek"
                      title="Kembalikan ke belum dicek">↺</button>
            </div>

            <div class="cek-lanjut" data-lanjut-kurang <?= $o['status'] === 'kurang' ? '' : 'hidden' ?>>
              <span class="ket">Yang tersedia</span>
              <button type="button" class="stepper" data-qty-turun>−</button>
              <input type="number" class="qty-ada" min="0" max="<?= (int)$o['qty'] ?>"
                     value="<?= (int)($o['qty_available'] ?: $o['qty']) ?>" aria-label="Jumlah tersedia">
              <span class="ket">dari <?= (int)$o['qty'] ?></span>
              <button type="button" class="stepper" data-qty-naik>+</button>
            </div>

            <div class="cek-lanjut" data-lanjut-kosong <?= $o['status'] === 'kosong' ? '' : 'hidden' ?>>
              <span class="ket">Barangnya</span>
              <button type="button" class="pil <?= (int)$o['takeout'] === 1 ? 'aktif' : '' ?>" data-takeout="1">Dikeluarkan dari invoice</button>
              <button type="button" class="pil <?= (int)$o['takeout'] === 0 ? 'aktif' : '' ?>" data-takeout="0">Belum diputuskan (Rp 0)</button>
            </div>

            <noscript>
              <form method="post" action="<?= e(url('packing/check')) ?>" class="row" style="gap:5px;margin-top:6px"><?= Util::csrfField() ?>
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <select name="status" style="width:auto">
                  <?php foreach (OrderRepo::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $o['status'] === $s ? 'selected' : '' ?>><?= e(Util::statusLabel($s)) ?></option><?php endforeach; ?>
                </select>
                <input type="number" name="qty_available" min="0" max="<?= (int)$o['qty'] ?>" value="<?= (int)($o['qty_available'] ?: $o['qty']) ?>" style="width:90px">
                <button class="btn sm" type="submit">Simpan</button>
              </form>
            </noscript>
          </td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($modeCari && $nLain > 0): ?><button type="button" class="pk-tampil-semua" data-pk-semua aria-expanded="false">▸ Tampilkan semua barang (<?= $nLain ?> lainnya)</button><?php endif; ?>
  </div>
  <?php $packingPhotos = $inv['packing_photos'] ?? []; ?>
  <div class="ft" style="background:#f8fafc;border-top:1px dashed var(--garis,#e2e8f0);padding:12px 18px">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:<?= $packingPhotos ? '10px' : '0' ?>">
      <div>
        <b style="font-size:.86rem">📸 Foto Bukti Barang (Sebelum Dikirim ke Kurir)</b>
        <span class="badge b-<?= $packingPhotos ? 'hijau' : 'abu' ?>" style="margin-left:6px"><?= count($packingPhotos) ?> foto</span>
        <div class="muted kecil">Bisa upload lebih dari 1 foto (atau tambah foto susulan). Otomatis muncul di invoice customer bila sudah diunggah.</div>
      </div>
      <form method="post" action="<?= e(url('packing/foto_upload')) ?>" enctype="multipart/form-data" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
        <?= Util::csrfField() ?>
        <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
        <input type="hidden" name="back" value="<?= e(url('packing', array_filter(['status' => $status, 'q' => $q, 'page' => $page > 1 ? $page : null])) . '#inv-' . (int)$inv['id']) ?>">
        <input type="text" name="caption" maxlength="190" placeholder="Ket. foto (opsional)" style="width:155px;padding:5px 8px;font-size:.8rem">
        <label class="btn sm ghost" style="cursor:pointer;margin:0">
          📷 + Pilih Foto (Bisa Banyak)
          <input type="file" name="photos[]" accept="image/*" multiple hidden onchange="if(this.files.length){this.form.submit();}">
        </label>
      </form>
    </div>
    <?php if ($packingPhotos): ?>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach ($packingPhotos as $idxPf => $pf): ?>
          <div style="position:relative;border:1px solid var(--garis,#cbd5e1);border-radius:8px;padding:3px;background:#fff;width:86px">
            <a href="<?= e(Util::asset($pf['photo'])) ?>" target="_blank" title="Klik untuk perbesar">
              <img src="<?= e(Util::asset($pf['photo'])) ?>" alt="Bukti packing" style="width:78px;height:78px;object-fit:cover;border-radius:5px;display:block">
            </a>
            <small class="muted" style="display:block;font-size:.68rem;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?= e($pf['caption'] ?: ('Foto #' . ($idxPf + 1))) ?>"><?= e($pf['caption'] ?: ('Foto #' . ($idxPf + 1))) ?></small>
            <form method="post" action="<?= e(url('packing/foto_hapus')) ?>" style="position:absolute;top:4px;right:4px" data-konfirmasi="Hapus foto bukti packing ini?">
              <?= Util::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$pf['id'] ?>">
              <input type="hidden" name="back" value="<?= e(url('packing', array_filter(['status' => $status, 'q' => $q, 'page' => $page > 1 ? $page : null])) . '#inv-' . (int)$inv['id']) ?>">
              <button type="submit" class="btn sm danger" style="padding:1px 5px;font-size:.7rem;line-height:1" title="Hapus">×</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php $mt = KirimRepo::daftar($inv['ship_method']); $mtLain = array_values(array_diff($mt, ['co_resi'])); $coRows = in_array('co_resi', $mt, true) ? ShopeeRepo::untukInvoice((int)$inv['id']) : []; ?>
  <div class="ft pack-kirim" data-kirim-invoice="<?= (int)$inv['id'] ?>">
    <div class="kirim-baris">
      <span class="muted kecil"><?= Icon::svg('truck', 15) ?> Pilih pengiriman:</span>
      <button type="button" class="pil cek <?= in_array('co_resi', $mt, true) ? 'aktif' : '' ?>" data-kirim="co_resi" aria-pressed="<?= in_array('co_resi', $mt, true) ? 'true' : 'false' ?>">Shopee</button>
      <details class="kirim-metode-lain" data-kirim-lain-menu>
        <summary data-kirim-lain-label>Pengiriman lain<?= $mtLain ? ' (' . count($mtLain) . ' dipilih)' : '' ?></summary>
        <div class="kirim-dropdown-options">
      <?php foreach (KirimRepo::METODE as $k => $lbl): ?>
        <?php if ($k === 'co_resi') { continue; } ?>
        <?php if ($k === 'lainnya'): ?>
          <span class="kirim-lain">
            <button type="button" class="pil cek <?= in_array('lainnya', $mt, true) ? 'aktif' : '' ?>" data-kirim="lainnya" aria-pressed="<?= in_array('lainnya', $mt, true) ? 'true' : 'false' ?>">Lainnya</button>
            <input type="text" maxlength="100" placeholder="ambil sendiri, Gojek…" value="<?= e(in_array('lainnya', $mt, true) ? $inv['ship_note'] : '') ?>" data-kirim-teks>
          </span>
        <?php else: ?>
          <button type="button" class="pil cek <?= in_array($k, $mt, true) ? 'aktif' : '' ?>" data-kirim="<?= e($k) ?>" aria-pressed="<?= in_array($k, $mt, true) ? 'true' : 'false' ?>"><?= e($lbl) ?></button>
        <?php endif; ?>
      <?php endforeach; ?>
        </div>
      </details>
      <span class="kirim-status" data-kirim-label><?= $mt ? '✓ ' . e(KirimRepo::label($inv['ship_method'], $inv['ship_note'])) : '<span class="muted">belum dipilih</span>' ?></span>
      <?php if (!empty($inv['shipped_at'])): ?><span class="badge b-hijau">Sudah dikirim</span><?php endif; ?>
    </div>
    <?= ShopeeRepo::htmlDaftarCo((int)$inv['id'], $coRows, in_array('co_resi', $mt, true)) ?>
    <?= ShipmentRepo::htmlDaftarJnt((int)$inv['id'], null, in_array('jnt', $mt, true)) ?>
  </div>
</div>
<?php endforeach; ?>
<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="card"><div class="ft"><div class="pager">
  <span class="muted kecil" style="margin-right:8px"><?= (int)$total ?> invoice · halaman <?= (int)$page ?>/<?= $pages ?></span>
  <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
    <?php if ($i === $page): ?><span class="now"><?= $i ?></span><?php else: ?><a href="<?= e(url('packing', ['period_id' => $periodId, 'status' => $status, 'q' => $q, 'page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?></div></div></div>
<?php endif; ?>
<div hidden data-packing-extra data-siap-url="<?= e(url('packing/siap')) ?>" data-kirim-url="<?= e(url('packing/kirim')) ?>" data-co-url="<?= e(url('shopee/ubah')) ?>" data-co-tambah-url="<?= e(url('shopee/tambah')) ?>" data-jnt-url="<?= e(url('shipping/jnt_ubah')) ?>" data-jnt-tambah-url="<?= e(url('shipping/jnt_tambah')) ?>" data-jnt-hapus-url="<?= e(url('shipping/jnt_hapus')) ?>" data-csrf="<?= e(Util::csrf()) ?>"></div>
