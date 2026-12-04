<?php $final = !empty($inv['finalized_at']); $c = $inv['customer']; ?>
<div class="page-head">
  <h1>Invoice <span class="mono"><?= e($inv['number']) ?></span></h1>
  <span class="badge b-<?= e(Util::statusBadge($inv['status'])) ?>"><?= e(Util::statusLabel($inv['status'])) ?></span>
  <?php if (!empty($inv['sent_at'])): ?><span class="badge b-ungu">Terkirim <?= e(Util::fmtDate($inv['sent_at'])) ?></span><?php endif; ?>
  <?php if ((int)$inv['version'] > 1): ?><span class="badge b-oranye">Revisi ke-<?= (int)$inv['version'] - 1 ?></span><?php endif; ?>
  <a class="btn ghost sm" href="<?= e(url('customers/view', ['id' => $c['id']])) ?>">☺ <?= e($c['invoice_name']) ?></a>
  <a class="btn ghost sm" href="<?= e(url('invoices/preview', ['id' => $inv['id']])) ?>">👁 Preview Invoice</a>
</div>
<?php View::partial('persetujuan/_tanda', ['kolom' => 'invoice_id', 'id' => (int)$inv['id']]); ?>

<?php if ($v['errors']): ?>
<div class="alert alert-error"><b>Invoice belum bisa dikirim — <?= count($v['errors']) ?> kesalahan:</b>
  <ul><?php foreach ($v['errors'] as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($v['warnings']): ?>
<details class="box"><summary>⚠️ <?= count($v['warnings']) ?> peringatan (tidak menghalangi pengiriman)</summary>
  <ul style="font-size:.86rem"><?php foreach ($v['warnings'] as $wn): ?><li><?= e($wn) ?></li><?php endforeach; ?></ul></details>
<?php endif; ?>
<?php if ($overpay > 0): ?>
<div class="alert alert-warn"><b>Kelebihan pembayaran <?= rp($overpay) ?>.</b> Tentukan penyelesaiannya di bagian bawah halaman.</div>
<?php endif; ?>

<div class="grid g4" style="margin-bottom:16px">
  <div class="stat"><div class="lbl">Total Invoice</div><div class="val"><?= rp($inv['total']) ?></div>
    <div class="sub"><?= count(array_filter($inv['orders'], fn($o) => (int)$o['takeout'] !== 1)) ?> jenis · <?= (int)$checklist['total_qty'] ?> pcs</div></div>
  <div class="stat good"><div class="lbl">DP / Pembayaran</div><div class="val"><?= rp($inv['paid']) ?></div></div>
  <div class="stat <?= (float)$inv['balance'] > 0 ? 'warn' : 'good' ?>"><div class="lbl">Sisa Tagihan</div><div class="val"><?= rp($inv['balance']) ?></div></div>
  <div class="stat"><div class="lbl">Buku Trip / Batch</div><div class="val" style="font-size:1rem"><?= e($inv['trip']['name'] ?? 'Tanpa trip') ?></div>
    <div class="sub"><?= !empty($inv['shipped_at']) ? '🚚 Dikirim ' . e(Util::fmtDate($inv['shipped_at'])) : '📦 Belum dikirim' ?></div></div>
</div>

<div class="card"><div class="hd"><h3>Detail Barang</h3>
  <span class="badge b-hijau">Otomatis aktif — perubahan langsung menghitung ulang tagihan</span>
</div><div class="bd" style="padding:0">
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th class="mid">#</th><th title="Foto hanya untuk keperluan internal/packing">Foto</th><th>Barang</th><th class="num">Harga</th><th class="num">Qty</th><th class="num">Ditagih</th><th class="num">Subtotal</th><th>Status</th><th></th></tr></thead>
    <tbody><?php [, , $rsSub] = InvoiceRepo::pisahRs($inv['orders']); $rsMulai = false;
      $operLbl = Oper::label(array_column($inv['orders'], 'id')); $tungguO = Persetujuan::menungguUntuk('order', array_column($inv['orders'], 'id'));
      $kembaliInv = url('invoices/view', ['id' => (int)$inv['id']]);
      foreach ($inv['orders'] as $n => $o): ?>
      <?php if (!$rsMulai && (int)($o['rs'] ?? 0) === 1): $rsMulai = true; ?><tr class="rs-pisah-tr"><td colspan="6"><b>✦ READY STOCK</b> <small class="muted">— masuk invoice yang sama, satu total</small></td><td class="num"><b><?= rp($rsSub) ?></b></td><td colspan="2"></td></tr><?php endif; ?>
      <tr style="<?= (int)$o['takeout'] === 1 ? 'opacity:.55' : '' ?>">
        <td class="mid"><?= $n + 1 ?></td>
        <td><?php if ($o['photo']): ?><img class="thumb" src="<?= e(Util::asset($o['photo'])) ?>" alt="">
            <?php else: ?><span class="muted">—</span><?php endif; ?></td>
        <td class="potong" title="<?= e($o['item_name']) ?>"><?= e($o['item_name']) ?><?php if ($o['notes']): ?><br><small class="muted"><?= e($o['notes']) ?></small><?php endif; ?>
            <?php if (!empty($o['tidak_ada'])): ?><br><small style="color:var(--merah)"><b>Tidak tersedia</b> · <?= e((string)preg_replace('/^Tidak tersedia:\s*/u', '', (string)$o['takeout_reason'])) ?><?= $o['tidak_ada_by'] ? ' (' . e($o['tidak_ada_by']) . ')' : '' ?> · Rp0</small>
            <?php elseif ((int)$o['takeout'] === 1): ?><br><small style="color:var(--merah)">Di-takeout: <?= e($o['takeout_reason'] ?: 'barang kosong') ?></small><?php endif; ?>
            <?php foreach ($operLbl[(int)$o['id']] ?? [] as $l): ?><br><span class="tanda-oper" title="Hanya terlihat admin"><?= e($l) ?></span><?php endforeach; ?>
            <?php if (isset($tungguO[(int)$o['id']])): ?><br><span class="tanda-setuju"><?= e($tungguO[(int)$o['id']]) ?></span><?php endif; ?></td>
        <td class="num"><?= rp($o['unit_price']) ?></td>
        <td class="num"><?= (int)$o['qty'] ?></td>
        <td class="num"><?= (int)InvoiceRepo::billedQty($o) ?></td>
        <td class="num"><b><?= rp($o['subtotal']) ?></b></td>
        <td><span class="badge b-<?= e(Util::statusBadge($o['status'])) ?>"><?= e(Util::statusLabel($o['status'])) ?></span></td>
        <td class="nowrap"><?php if (!empty($o['rs'])): ?><span class="badge b-abu" title="Barang Ready Stock — jumlah/harga diubah lewat menu Ready Stock">RS</span><?php else: ?><a class="btn sm ghost" href="<?= e(url('orders/edit', ['id' => $o['id']])) ?>">Ubah</a>
          <?php if (empty($inv['shipped_at']) && Oper::maks($o) > 0): ?><a class="btn sm ghost" href="<?= e(url('oper', ['order_id' => (int)$o['id'], 'kembali' => $kembaliInv])) ?>" title="Oper barang ke customer lain">↪ Oper</a><?php endif; ?><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$inv['orders']): ?><tr><td colspan="9" class="empty">Belum ada barang pada invoice ini.</td></tr><?php endif; ?>
    </tbody>
    <tfoot><tr><td colspan="6">Subtotal Barang</td><td class="num"><?= rp($inv['item_total']) ?></td><td colspan="2"></td></tr></tfoot>
  </table></div>
</div></div>

<?php if ($riwOper = Oper::riwayatInvoice((int)$inv['id'])): ?>
<div class="card"><div class="hd"><h3>↪ Riwayat oper barang</h3><span class="muted kecil">Hanya terlihat admin — customer tidak melihat ini.</span></div>
  <div class="bd"><ul class="oper-riwayat">
    <?php foreach ($riwOper as $ro): $keluar = (int)$ro['dari_invoice_id'] === (int)$inv['id']; ?>
      <li><?= $keluar ? '↪' : '↩' ?> <b><?= (int)$ro['qty'] ?> pcs <?= e((string)($ro['item_name'] ?? '')) ?></b>
        <?= $keluar ? 'dioper ke <a href="' . e(url('invoices/view', ['id' => (int)$ro['ke_invoice_id']])) . '">' . e($ro['ke_nama']) . '</a>' : 'dari <a href="' . e(url('invoices/view', ['id' => (int)$ro['dari_invoice_id']])) . '">' . e($ro['dari_nama']) . '</a>' ?>
        <small class="muted">· <?= e(Oper::ALASAN[$ro['alasan']] ?? $ro['alasan']) ?><?= $ro['catatan'] !== '' && $ro['catatan'] !== null ? ': ' . e($ro['catatan']) : '' ?> · <?= e((string)$ro['oleh']) ?> · <?= e(Util::fmtDateTime($ro['created_at'])) ?></small></li>
    <?php endforeach; ?></ul></div></div>
<?php endif; ?>

<div class="grid g2">
  <form method="post" action="<?= e(url('invoices/extras')) ?>" class="card"><?= Util::csrfField() ?>
    <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
    <div class="hd"><h3>Komponen Tagihan</h3></div>
    <div class="bd">
      <p class="muted" style="font-size:.82rem">Subtotal, total, dan sisa tagihan dihitung otomatis dan tidak bisa diedit langsung. Koreksi lewat komponen di bawah ini.</p>
      <div class="grid g2">
        <div class="field"><label>Biaya Tambahan (ongkir, packing, dll)</label><input type="text" name="extra_fee" class="rupiah" value="<?= e(number_format((float)$inv['extra_fee'], 0, ',', '.')) ?>"></div>
        <div class="field"><label>Keterangan biaya tambahan</label><input type="text" name="extra_note" value="<?= e($inv['extra_note']) ?>"></div>
        <div class="field"><label>Diskon / Pengurangan</label><input type="text" name="discount" class="rupiah" value="<?= e(number_format((float)$inv['discount'], 0, ',', '.')) ?>"></div>
        <div class="field"><label>Keterangan diskon</label><input type="text" name="discount_note" value="<?= e($inv['discount_note']) ?>"></div>
        <div class="field"><label>Tagihan Sebelumnya</label><input type="text" name="prev_balance" class="rupiah" value="<?= e(number_format((float)$inv['prev_balance'], 0, ',', '.')) ?>"></div>
      </div>
      <div class="field"><label>Catatan invoice</label><textarea name="notes" rows="2"><?= e($inv['notes']) ?></textarea></div>
      <dl class="kv" style="font-size:.9rem">
        <dt>Subtotal</dt><dd><?= rp($inv['item_total']) ?></dd>
        <dt>+ Biaya tambahan</dt><dd><?= rp($inv['extra_fee']) ?></dd>
        <dt>+ Tagihan sebelumnya</dt><dd><?= rp($inv['prev_balance']) ?></dd>
        <dt>− Diskon</dt><dd><?= rp($inv['discount']) ?></dd>
        <?php if (abs((float)($inv['voucher_discount'] ?? 0)) > 0.5): ?><dt>− Voucher customer<?= !empty($inv['voucher_nama']) ? ' (' . e($inv['voucher_nama']) . ')' : '' ?></dt><dd><?= rp($inv['voucher_discount']) ?></dd><?php endif; ?>
        <?php foreach (($inv['cashback'] ?? []) as $cb): ?><dt>Cashback voucher (<?= e($cb['name']) ?>)</dt><dd><?= rp($cb['claim_amount']) ?> <small class="muted"><?= $cb['claim_status'] === 'selesai' ? 'sudah masuk saldo' : 'cair setelah lunas' ?></small></dd><?php endforeach; ?>
        <?php foreach (($inv['hadiah'] ?? []) as $hd): ?><dt>🎁 Hadiah (<?= e($hd['name']) ?>)</dt><dd><b><?= e((string)$hd['hadiah_nama']) ?></b> · gratis — <small class="muted">jangan lupa dikemas</small></dd><?php endforeach; ?>
        <dt><b>Total invoice</b></dt><dd><b><?= rp($inv['total']) ?></b></dd>
        <dt>− DP / pembayaran</dt><dd><?= rp($inv['paid']) ?></dd>
        <dt><b>Sisa tagihan</b></dt><dd><b><?= rp($inv['balance']) ?></b></dd>
      </dl>
    </div>
    <div class="ft"><button class="btn" type="submit">Simpan &amp; Hitung Ulang</button></div>
  </form>

  <div class="card alur-invoice"><div class="hd"><h3>Kirim &amp; Unduh Invoice</h3>
    <span class="muted kecil">Status invoice otomatis mengikuti pembayaran &amp; packing tanpa perlu klik Finalisasi.</span></div>
    <div class="bd">
      <ol class="stepper">
        <li class="<?= $v['errors'] ? 'aktif' : 'selesai' ?>">
          <div class="st-judul"><span class="st-no">1</span> Ringkasan &amp; Pemeriksaan Otomatis</div>
          <div class="st-isi">
            <?php if ($v['errors']): ?>
              <span class="badge b-merah"><?= count($v['errors']) ?> catatan perlu dicek</span> <span class="kecil">— lihat daftar merah di atas bila ingin dilengkapi.</span>
            <?php else: ?>
              <span class="badge b-hijau">Siap kirim</span>
              <span class="kecil muted"><?= (int)$checklist['jenis_barang'] ?> jenis · <?= (int)$checklist['total_qty'] ?> pcs · total <?= rp($checklist['total']) ?> ·
                packing <?= $checklist['packing_selesai'] ? 'selesai' : e($checklist['packing_status']) ?> · WA <?= e($checklist['wa'] ?: '—') ?></span>
            <?php endif; ?>
          </div>
        </li>
        <li class="<?= !empty($inv['sent_at']) ? 'selesai' : 'aktif' ?>">
          <div class="st-judul"><span class="st-no">2</span> Kirim ke Customer via WhatsApp / Unduh Berkas</div>
          <div class="st-isi">
            <?php if ($waMode !== 'api'): ?>
              <p class="kecil muted" style="margin:0 0 8px">Satu tombol: gambar &amp; PDF otomatis dibuat, invoice ditandai terkirim, lalu WhatsApp customer terbuka dengan pesan &amp; link portal terisi.</p>
            <?php endif; ?>
            <div class="btn-group">
              <?php if ($waMode === 'api'): ?>
              <form method="post" action="<?= e(url('invoices/send')) ?>"><?= Util::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
                <button class="btn ok sm" type="submit" <?= empty($c['wa']) ? 'disabled title="Nomor WA customer kosong"' : '' ?>>🚀 Kirim otomatis</button>
              </form>
              <?php elseif (empty($c['wa'])): ?>
                <button class="btn ok sm" type="button" disabled title="Nomor WA customer kosong">💬 Kirim via WhatsApp</button>
              <?php else: ?>
                <a class="btn ok sm" href="<?= e($waLink) ?>" target="_blank" rel="noopener noreferrer"<?= Util::waAttr($waMsg, (string)($c['invoice_name'] ?? '')) ?> data-kirim-inv="<?= (int)$inv['id'] ?>" data-url="<?= e(url('invoices/send')) ?>">
                  💬 <?= !empty($inv['sent_at']) ? 'Kirim ulang via WhatsApp' : 'Kirim via WhatsApp' ?></a>
              <?php endif; ?>
              <a class="btn ghost sm" href="<?= e(url('invoices/preview', ['id' => $inv['id']])) ?>">👁 Preview Gambar/PDF</a>
              <?php if ($inv['png_path']): ?>
                <?php $halInv = json_decode((string)($inv['halaman'] ?? ''), true); ?>
                <?php if (is_array($halInv) && count($halInv) > 1): ?>
                  <a class="btn ghost sm" href="<?= e(Util::asset($inv['png_path'])) ?>" target="_blank" download>⬇ Gambar hal. 1</a>
                  <?php foreach (array_slice($halInv, 1) as $hi => $hp): ?><a class="btn ghost sm" href="<?= e(Util::asset($hp)) ?>" target="_blank" download>hal. <?= $hi + 2 ?></a><?php endforeach; ?>
                <?php else: ?>
                <a class="btn ghost sm" href="<?= e(Util::asset($inv['png_path'])) ?>" target="_blank" download>⬇ Gambar</a>
                <?php endif; ?>
              <?php endif; ?>
              <?php if (!empty($inv['pdf_path'])): ?><a class="btn ghost sm" href="<?= e(Util::asset($inv['pdf_path'])) ?>" target="_blank" download>⬇ PDF</a><?php endif; ?>
              <?php if (empty($inv['png_path']) || empty($inv['pdf_path'])): ?>
                <form method="post" action="<?= e(url('invoices/generate')) ?>" style="display:inline"><?= Util::csrfField() ?>
                  <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
                  <button class="btn ghost sm" type="submit"><?= empty($inv['png_path']) && !empty($inv['pdf_path']) ? '🖼 Buat gambar' : '🖼 Buat Gambar &amp; PDF' ?></button>
                </form>
              <?php endif; ?>
            </div>
            <?php if (!empty($inv['sent_at'])): ?><div class="kecil" style="margin-top:6px"><span class="badge b-ungu">Terkirim <?= e(Util::fmtDateTime($inv['sent_at'])) ?></span></div><?php endif; ?>
          </div>
        </li>
      </ol>
      <details class="box" style="margin-top:12px"><summary>Lihat pesan WhatsApp &amp; tautan portal</summary>
        <textarea rows="7" readonly style="margin-top:8px"><?= e($waMsg) ?></textarea>
        <p class="muted kecil" style="margin-top:6px">Tautan portal: <a href="<?= e(Wa::portalLink((int)$inv['id'])) ?>" target="_blank"><?= e(Wa::portalLink((int)$inv['id'])) ?></a></p>
      </details>
    </div>
  </div>
</div>

<div class="grid g2">
  <div class="card"><div class="hd"><h3>Pembayaran Masuk</h3>
    <?php if (($inv['status'] ?? '') !== 'batal'): ?><a class="btn sm ghost right" href="<?= e(url('payments/create', ['invoice_id' => $inv['id']])) ?>">+ Catat Pembayaran</a><?php endif; ?></div>
    <div class="bd" style="padding:0">
      <?php if (!$inv['payments']): ?><div class="empty">Belum ada pembayaran.</div><?php else: ?>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Tanggal</th><th>Jenis</th><th>Metode / Pengirim</th><th class="num">Jumlah</th><th></th></tr></thead>
        <tbody><?php foreach ($inv['payments'] as $p): ?>
          <tr><td class="nowrap"><?= e(Util::fmtDate($p['paid_at'])) ?></td>
            <td><?= e(PaymentRepo::KINDS[$p['kind']] ?? $p['kind']) ?></td>
            <td><?= e($p['method']) ?><?= $p['sender_name'] ? ' · ' . e($p['sender_name']) : '' ?></td>
            <td class="num"><?= rp($p['amount']) ?></td>
            <td><form method="post" action="<?= e(url('payments/void')) ?>"><?= Util::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn sm danger-garis" data-tahan title="Batalkan pembayaran <?= e(rp($p['amount'])) ?> (transaksi bank aslinya tidak dihapus)">Batal <small>(tahan)</small></button></form></td></tr>
        <?php endforeach; ?></tbody></table></div><?php endif; ?>

      <?php if ($credit > 0): ?>
      <form method="post" action="<?= e(url('invoices/credit')) ?>" class="bd row"><?= Util::csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
        <span class="badge b-toska">Saldo lebih bayar tersedia <?= rp($credit) ?></span>
        <input type="text" name="amount" class="rupiah" placeholder="Nominal dipakai" style="width:150px">
        <button class="btn ghost" type="submit" data-tahan title="Pakai saldo lebih bayar untuk invoice ini">Pakai Saldo Lebih Bayar <small>(tahan)</small></button>
      </form>
      <?php endif; ?>

      <?php if ($overpay > 0): ?>
      <form method="post" action="<?= e(url('invoices/overpay')) ?>" class="bd"><?= Util::csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
        <div class="alert alert-warn">Kelebihan pembayaran <b><?= rp($overpay) ?></b>. Pilih salah satu (juga bisa dari menu <a href="<?= e(url('refund')) ?>">Saldo refund</a>):</div>
        <div class="btn-group">
          <button class="btn sm ghost" type="submit" name="choice" value="refund" data-tahan title="Catat <?= e(rp($overpay)) ?> sudah direfund transfer">Sudah direfund transfer <small>(tahan)</small></button>
          <button class="btn sm ok" type="submit" name="choice" value="saldo" data-tahan title="Jadikan <?= e(rp($overpay)) ?> saldo batch berikutnya">Otomatis pakai ke batch sekarang / berikutnya <small>(tahan)</small></button>
        </div>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <?php $mtInv = KirimRepo::daftar($inv['ship_method'] ?? ''); ?>
  <form method="post" action="<?= e(url('invoices/kirim')) ?>" class="card" data-kirim-form data-co-awal="<?= in_array('co_resi', $mtInv, true) ? '1' : '0' ?>"><?= Util::csrfField() ?>
    <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>"><input type="hidden" name="konfirmasi" value="0">
    <div class="hd"><h3>Cara Kirim</h3>
      <?php if (!empty($inv['shipped_at'])): ?><span class="badge b-hijau">Sudah dikirim <?= e(Util::fmtDate($inv['shipped_at'])) ?></span><?php endif; ?></div>
    <div class="bd">
      <?php $mtLainInv = array_values(array_diff($mtInv, ['co_resi'])); ?>
      <div class="seg kirim-pilihan">
        <label><input type="checkbox" name="metode[]" value="co_resi" <?= in_array('co_resi', $mtInv, true) ? 'checked' : '' ?>> Shopee</label>
        <details class="kirim-metode-lain" data-kirim-lain-menu>
          <summary data-kirim-lain-label>Pengiriman lain<?= $mtLainInv ? ' (' . count($mtLainInv) . ' dipilih)' : '' ?></summary>
          <div class="kirim-dropdown-options seg">
            <?php foreach (KirimRepo::METODE as $k => $lbl): if ($k === 'co_resi') continue; ?>
              <label><input type="checkbox" name="metode[]" value="<?= e($k) ?>" <?= in_array($k, $mtInv, true) ? 'checked' : '' ?>> <?= e($lbl) ?></label>
            <?php endforeach; ?>
          </div>
          <div class="field kirim-catatan-lain" data-kirim-catatan-lain <?= in_array('lainnya', $mtInv, true) ? '' : 'hidden' ?>>
            <label>Kalau "Lainnya", tulis caranya</label>
            <input type="text" name="catatan" maxlength="100" value="<?= e($inv['ship_note'] ?? '') ?>" placeholder="cara lain di luar daftar">
          </div>
        </details>
      </div>
      <div class="pack-kirim" data-kirim-invoice="<?= (int)$inv['id'] ?>" data-co-url="<?= e(url('shopee/ubah')) ?>" data-co-tambah-url="<?= e(url('shopee/tambah')) ?>" data-jnt-url="<?= e(url('shipping/jnt_ubah')) ?>" data-jnt-tambah-url="<?= e(url('shipping/jnt_tambah')) ?>" data-jnt-hapus-url="<?= e(url('shipping/jnt_hapus')) ?>" data-csrf="<?= e(Util::csrf()) ?>">
        <?php if (in_array('co_resi', $mtInv, true)): ?>
          <div class="kecil muted" style="margin-bottom:4px">Resi CO Shopee — saldo diisi di sini atau di tab CO Shopee (datanya sama):</div>
          <?= ShopeeRepo::htmlDaftarCo((int)$inv['id']) ?>
        <?php endif; ?>
        <?php if (in_array('jnt', $mtInv, true)): ?>
          <div class="kecil muted" style="margin:6px 0 4px">Resi &amp; Koli J&amp;T Express — bisa tambah lebih dari 1 resi/kotak (otomatis mendapat QR Koli sendiri):</div>
          <?= ShipmentRepo::htmlDaftarJnt((int)$inv['id']) ?>
        <?php endif; ?>
      </div>
      <?php
      $semuaShip = ShipmentRepo::semuaUntukInvoice((int)$inv['id']);
      $semuaSlot = KirimRepo::daftarSlot((int)$inv['id']);
      ?>
      <?php if ($semuaShip): ?>
        <div style="margin:8px 0;padding:8px 10px;background:#F8F7FC;border:1px solid #E6E3F5;border-radius:10px">
          <div class="kecil muted" style="font-weight:700;margin-bottom:4px">Daftar Paket Ekspedisi (<?= count($semuaShip) ?> paket):</div>
          <?php foreach ($semuaShip as $idxSp => $spItem): ?>
            <div class="kecil" style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;padding:4px 0;<?= $idxSp > 0 ? 'border-top:1px dashed #E2E8F0' : '' ?>">
              <span>
                <span class="badge b-biru"><?= e(ShipmentRepo::METHODS[$spItem['method']] ?? $spItem['method']) ?><?= count($semuaShip) > 1 ? ' #' . ($idxSp + 1) : '' ?></span>
                <b><?= e($spItem['recipient_name']) ?></b>
                <?php if ($spItem['city'] || $spItem['address']): ?><span class="muted">(<?= e(mb_substr(trim($spItem['address'] . ' ' . $spItem['city']), 0, 45)) ?>)</span><?php endif; ?>
                <?php if ($spItem['awb']): ?> · Resi <b class="mono"><?= e($spItem['awb']) ?></b><?php endif; ?>
              </span>
              <span>
                <a href="<?= e(url('shipping/edit', ['id' => (int)$spItem['id']])) ?>">✏️ Ubah alamat/penerima</a>
                <?php if (count($semuaSlot) > 1): ?> · <a target="_blank" href="<?= e(url('kirim/label_cetak', ['id' => (int)$inv['id'], 'slot' => 's' . (int)$spItem['id']])) ?>">🏷️ Label QR</a><?php endif; ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (count($semuaSlot) > 1): ?>
        <p class="kecil" style="margin:6px 0"><span class="badge b-oranye">📦 <?= count($semuaSlot) ?> Koli / Split Pengiriman</span>
          <a target="_blank" href="<?= e(url('kirim/label_cetak', ['id' => (int)$inv['id']])) ?>"><b>🖨️ Cetak Semua (<?= count($semuaSlot) ?>) Label QR Paket Ini →</b></a></p>
      <?php endif; ?>
      <?php $prefInv = PilihKirim::pref((int)$inv['customer_id'], (int)($inv['trip_id'] ?? 0)); ?>
      <?php if ($prefInv !== null && $mtInv === [PilihKirim::metode($prefInv)]): ?><p class="kecil"><span class="badge b-biru">Dipilih customer</span> lewat portal — <?= e(PilihKirim::labelOpsi($prefInv)) ?>.</p><?php endif; ?>
      <?php if (empty($inv['shipped_at'])): ?>
        <label class="chk" style="margin-top:6px"><input type="checkbox" name="kunci_kirim" value="1" <?= !empty($inv['kirim_kunci_at']) ? 'checked' : '' ?>>
          🔒 <b>Kunci cara kirim</b> — customer tidak bisa menggantinya sendiri di portal<?php if (!empty($inv['kirim_kunci_at'])): ?> <small class="muted">(dikunci <?= e((string)$inv['kirim_kunci_by']) ?> · <?= e(Util::fmtDateTime($inv['kirim_kunci_at'])) ?>)</small><?php endif; ?></label>
      <?php endif; ?>
      <div class="hint">Bisa pilih beberapa metode (mis. Shopee + J&amp;T). Sama dengan pilihan di Packing, dan tampil di menu Pengiriman.</div>
    </div>
    <div class="ft btn-group"><button class="btn" type="submit">Simpan cara kirim</button>
      <a class="btn ghost" href="<?= e(url('kirim')) ?>">Menu Pengiriman</a></div>
  </form>
  <details class="card" style="margin-top:10px">
    <summary class="hd" style="cursor:pointer"><h3>➕ Split Pengiriman / Kirim ke Beberapa Alamat (<?= count($semuaSlot) ?> Koli)</h3></summary>
    <div class="bd">
      <p class="muted kecil" style="margin-top:0">Jika 1 invoice ini dikirim menggunakan <b>lebih dari 1 metode</b> (mis. sebagian CO Shopee + sebagian J&amp;T) atau dikirim ke <b>beberapa alamat berbeda / beberapa koli</b>, tambahkan paketnya di sini. Sistem otomatis membuatkan <b>stiker QR Code terpisah</b> untuk masing-masing paket (Koli 1/2, Koli 2/2, dst.).</p>
      <form method="post" action="<?= e(url('invoices/paket_tambah')) ?>">
        <?= Util::csrfField() ?>
        <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
        <div class="grid g3">
          <div class="field"><label>Metode Paket Tambahan</label>
            <select name="method">
              <option value="jnt">J&amp;T Express (Alamat ke-2 / Koli baru)</option>
              <option value="co_resi">Checkout Shopee (Resi CO baru)</option>
              <option value="paxel">Paxel (Alamat ke-2 / Koli baru)</option>
              <option value="ojek">Ojek Instan (Tujuan ke-2)</option>
            </select>
          </div>
          <div class="field"><label>Nama Penerima (kosongkan = sama)</label><input type="text" name="recipient_name" placeholder="Mis. Budi (Alamat 2)"></div>
          <div class="field"><label>No. WA Penerima (kosongkan = sama)</label><input type="text" name="wa" placeholder="0812..."></div>
        </div>
        <div class="grid g3">
          <div class="field"><label>Alamat Lengkap Tujuan Ke-2</label><input type="text" name="address" placeholder="Jl. ..."></div>
          <div class="field"><label>Kota / Kabupaten</label><input type="text" name="city" placeholder="Mis. Jakarta Selatan"></div>
          <div class="field"><label>Kecamatan &amp; Catatan Isi Koli</label><input type="text" name="district" placeholder="Kecamatan"></div>
        </div>
        <button class="btn sm primary" type="submit" onclick="return confirm('🔀 KONFIRMASI SPLIT PENGIRIMAN:\n\nYakin ingin memecah (split) invoice ini dan menambah paket/koli pengiriman baru?\nSetiap paket akan mendapatkan kode QR Koli terpisah.')">🔀 + Konfirmasi Split &amp; Tambah Paket Pengiriman</button>
      </form>
    </div>
  </details>

  <?php $packingPhotos = $packingPhotos ?? (class_exists('PackingFoto') ? PackingFoto::untukInvoice((int)$inv['id']) : []); ?>
  <div class="card" id="foto-packing">
    <div class="hd"><h3>📸 Foto Bukti Packing (Sebelum Dikirim)</h3>
      <span class="badge b-<?= $packingPhotos ? 'hijau' : 'abu' ?>"><?= count($packingPhotos) ?> foto</span>
    </div>
    <div class="bd">
      <p class="muted kecil" style="margin:0 0 10px">Foto bukti barang yang sudah disiapkan sebelum diserahkan ke kurir. Otomatis tampil di halaman invoice portal customer (jika ada foto).</p>
      <?php if ($packingPhotos): ?>
        <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px">
          <?php foreach ($packingPhotos as $idxP => $pf): ?>
            <div style="position:relative;border:1px solid var(--garis,#e2e8f0);border-radius:10px;padding:4px;background:#fff;width:110px">
              <a href="<?= e(Util::asset($pf['photo'])) ?>" target="_blank" title="Lihat ukuran penuh">
                <img src="<?= e(Util::asset($pf['photo'])) ?>" alt="Foto packing" style="width:100px;height:100px;object-fit:cover;border-radius:6px;display:block">
              </a>
              <small class="muted" style="display:block;font-size:.7rem;margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($pf['caption'] ?: ('Foto #' . ($idxP + 1))) ?></small>
              <form method="post" action="<?= e(url('packing/foto_hapus')) ?>" style="position:absolute;top:6px;right:6px" data-konfirmasi="Hapus foto bukti packing ini?">
                <?= Util::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$pf['id'] ?>">
                <input type="hidden" name="back" value="<?= e(url('invoices/view', ['id' => $inv['id']]) . '#foto-packing') ?>">
                <button type="submit" class="btn sm danger" style="padding:2px 6px;font-size:.72rem;line-height:1" title="Hapus foto">×</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <form method="post" action="<?= e(url('packing/foto_upload')) ?>" enctype="multipart/form-data" class="row" style="gap:8px;flex-wrap:wrap;align-items:flex-end">
        <?= Util::csrfField() ?>
        <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
        <input type="hidden" name="back" value="<?= e(url('invoices/view', ['id' => $inv['id']]) . '#foto-packing') ?>">
        <div class="field" style="flex:1;min-width:200px;margin:0">
          <label>Tambah Foto Packing (bisa pilih banyak sekaligus)</label>
          <input type="file" name="photos[]" accept="image/*" multiple required>
        </div>
        <div class="field" style="flex:1;min-width:160px;margin:0">
          <label>Keterangan (opsional)</label>
          <input type="text" name="caption" maxlength="190" placeholder="mis. Paket utama / Barang susulan">
        </div>
        <button class="btn sm ok" type="submit">📷 Unggah Foto</button>
      </form>
    </div>
  </div>

  <div class="card"><div class="hd"><h3>Versi &amp; Revisi</h3></div><div class="bd">
    <?php if ($inv['versions']): ?>
    <div class="tbl-wrap"><table class="tbl" style="min-width:420px">
      <thead><tr><th>Versi</th><th>Nomor</th><th class="num">Total Sebelum</th><th class="num">Total Sesudah</th><th>Alasan</th><th>Waktu</th></tr></thead>
      <tbody><?php foreach ($inv['versions'] as $vr): ?>
        <tr><td>v<?= (int)$vr['version'] ?></td><td class="mono"><?= e($vr['number']) ?></td>
          <td class="num"><?= rp($vr['total_before']) ?></td><td class="num"><?= rp($vr['total_after']) ?></td>
          <td><?= e(mb_substr((string)$vr['reason'], 0, 90)) ?></td>
          <td class="nowrap"><?= e(Util::fmtDateTime($vr['created_at'])) ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php else: ?><p class="muted">Belum ada revisi.</p><?php endif; ?>

    <?php if ($final): ?>
    <form method="post" action="<?= e(url('invoices/revise')) ?>" style="margin-top:12px"><?= Util::csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
      <div class="field"><label>Alasan revisi</label><input type="text" name="reason" placeholder="Contoh: barang kosong, jumlah disesuaikan" required></div>
      <button class="btn warn" type="submit" data-confirm="Buat versi revisi baru untuk invoice ini?">Buat Versi Revisi</button>
    </form>
    <?php endif; ?>

    <form method="post" action="<?= e(url('invoices/cancel')) ?>" style="margin-top:12px" class="row"><?= Util::csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
      <input type="text" name="reason" placeholder="Alasan pembatalan" style="flex:1;min-width:160px">
      <button class="btn danger" type="submit" data-confirm="Batalkan invoice ini?">Batalkan Invoice</button>
    </form>
  </div></div>
</div>

<details class="box"><summary>Audit log invoice (<?= count($audit) ?>)</summary>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Waktu</th><th>Aksi</th><th>Oleh</th><th>Catatan</th></tr></thead>
    <tbody><?php foreach ($audit as $a): ?>
      <tr><td class="nowrap"><?= e(Util::fmtDateTime($a['created_at'])) ?></td><td><?= e($a['action']) ?></td>
        <td><?= e($a['username']) ?></td><td><?= e(mb_substr((string)$a['note'], 0, 200)) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</details>
