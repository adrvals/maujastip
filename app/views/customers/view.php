<div class="page-head">
  <h1><?= e($c['invoice_name']) ?></h1>
  <span class="badge b-biru mono"><?= e($c['code']) ?></span>
  <?= KebiasaanBayar::lencana(KebiasaanBayar::untuk((int)$c['id'])) ?>
  <?php if (!$c['wa']): ?><span class="badge b-merah">WhatsApp belum diisi</span><?php endif; ?>
  <a class="btn ghost sm" href="<?= e(url('customers/edit', ['id' => $c['id']])) ?>">✎ Ubah Data</a>
  <a class="btn ghost sm" href="<?= e(url('customers/merge', ['id' => $c['id']])) ?>">🔗 Satukan dengan Customer/Invoice Lain</a>
  <?php if (Auth::can('chat')): ?><a class="btn sm" href="<?= e(url('chat/mulai', ['cid' => $c['id']])) ?>">💭 Chat di website</a><?php endif; ?>
  <?php if ($c['wa']): ?><?php $pesanSapa = WaTpl::isi('sapa', ['{nama}' => (string)$c['invoice_name']]); ?><a class="btn sm" target="_blank" rel="noopener" href="<?= e(Util::waLink($c['wa'], $pesanSapa)) ?>"<?= Util::waAttr($pesanSapa, (string)$c['invoice_name']) ?>>💬 WhatsApp</a><?php endif; ?>
</div>
<?php View::partial('persetujuan/_tanda', ['kolom' => 'customer_id', 'id' => (int)$c['id']]); ?>

<?php if (!empty($c['daftar_at'])): ?>
<div class="alert alert-info">🌐 Daftar sendiri dari website pada <b><?= e(Util::fmtDateTime((string)$c['daftar_at'])) ?></b><?= !empty($c['tiktok']) ? ' · TikTok <b>@' . e((string)$c['tiktok']) . '</b>' : '' ?><?= !empty($c['city']) ? ' · ' . e((string)$c['city']) : '' ?>.</div>
<?php endif; ?>
<?php if ((int)($c['dobel_id'] ?? 0) > 0 && empty($c['dobel_cek_at']) && ($dob = CustomerRepo::find((int)$c['dobel_id']))): ?>
<div class="alert alert-warn" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
  <span style="flex:1 1 320px">⚠️ <b>Kemungkinan dobel</b> dengan <a href="<?= e(url('customers/view', ['id' => $dob['id']])) ?>"><b><?= e($dob['invoice_name']) ?></b></a> (<?= e(Util::phonePretty((string)$dob['wa'])) ?>).
    Saat daftar, customer ini memilih "bukan saya" untuk nama itu. Hadiah referral-nya <b>ditahan</b> sampai dicek.</span>
  <a class="btn sm" href="<?= e(url('customers/merge', ['id' => $c['id'], 'target' => $dob['id']])) ?>">Periksa &amp; satukan</a>
  <form method="post" action="<?= e(url('customers/bukan_dobel')) ?>" style="margin:0"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
    <button class="btn sm ghost" type="submit">Bukan dobel</button></form>
</div>
<?php elseif ((int)($c['dobel_id'] ?? 0) > 0 && !empty($c['dobel_cek_at'])): ?>
<p class="muted kecil">✓ Sudah dicek bukan dobel oleh <?= e((string)$c['dobel_cek_by']) ?> (<?= e(Util::fmtDateTime((string)$c['dobel_cek_at'])) ?>).</p>
<?php endif; ?>
<?php if ($merged): ?>
<div class="alert alert-info">Customer ini merupakan hasil penggabungan dari:
  <?php foreach ($merged as $m): ?><span class="pill"><?= e($m['code']) ?> · <?= e($m['invoice_name']) ?></span><?php endforeach; ?></div>
<?php endif; ?>

<?php if ($mirip): ?>
<div class="alert alert-warn">Ada customer lain dengan nama mirip. Sistem tidak menggabungkannya otomatis:
  <?php foreach ($mirip as $m): ?>
    <a class="pill" href="<?= e(url('customers/view', ['id' => $m['id']])) ?>"><?= e($m['invoice_name']) ?> (<?= e($m['similarity']) ?>%)</a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="trip-tab" style="display:flex;flex-wrap:wrap;gap:6px;margin:0 0 12px;align-items:center">
  <b style="font-size:.85rem">Buku trip:</b>
  <?php foreach ($tripTab as $tt): ?>
    <a class="pill<?= (int)$tt['id'] === (int)$tripPilih ? ' on' : '' ?>" style="<?= (int)$tt['id'] === (int)$tripPilih ? 'background:var(--p,#6C63D9);color:#fff' : '' ?>" href="<?= e(url('customers/view', ['id' => $c['id'], 'trip' => $tt['id']])) ?>"><?= e($tt['nama']) ?><?= $tt['jalan'] ? ' · berjalan' : '' ?></a>
  <?php endforeach; ?>
  <small class="muted">Order, invoice, pembayaran, dan pengiriman di bawah hanya milik trip yang dipilih.</small>
</div>
<div class="grid g4" style="margin-bottom:16px">
  <div class="stat"><div class="lbl">Order</div><div class="val"><?= (int)$stats['orders'] ?></div></div>
  <div class="stat"><div class="lbl">Invoice</div><div class="val"><?= (int)$stats['invoices'] ?></div><div class="sub">nilai <?= rp($stats['total']) ?></div></div>
  <div class="stat good"><div class="lbl">Sudah Dibayar</div><div class="val"><?= rp($stats['paid']) ?></div><?php if ($stats['belum_alokasi'] > 0.5): ?><div class="sub">+ <?= rp($stats['belum_alokasi']) ?> belum masuk invoice</div><?php endif; ?></div>
  <div class="stat <?= $stats['balance'] > 0 ? 'warn' : 'good' ?>"><div class="lbl">Sisa Tagihan</div><div class="val"><?= rp($stats['balance']) ?></div>
    <?php if ($credit > 0): ?><div class="sub">Saldo lebih bayar: <?= rp($credit) ?></div><?php endif; ?></div>
</div>

<div class="grid g2">
  <div class="card"><div class="hd"><h3>Data Customer</h3></div><div class="bd">
    <dl class="kv">
      <dt>Nama Invoice</dt><dd><?= e($c['invoice_name']) ?></dd>
      <dt>Nama Penerima</dt><dd><?= e($c['real_name'] ?: '—') ?></dd>
      <?php if (!empty($c['recipient_wa'])): ?><dt>HP Penerima</dt><dd><?= e(Util::phonePretty($c['recipient_wa'])) ?> <small class="muted">untuk kurir</small></dd><?php endif; ?>
      <dt>WhatsApp</dt><dd><?= $c['wa'] ? e(Util::phonePretty($c['wa'])) : '<span class="badge b-merah">belum ada</span>' ?></dd>
      <?php $kontakTambahan = PortalAkun::kontak((int)$c['id']); if ($kontakTambahan): ?>
      <dt>WA tambahan</dt><dd><?php foreach ($kontakTambahan as $kt): ?><div><?= e(Util::phonePretty($kt['wa'])) ?> <small class="muted"><?= e($kt['label'] ?: 'tambahan') ?></small></div><?php endforeach; ?><small class="muted">diisi customer sendiri dari portal</small></dd>
      <?php endif; ?>
      <?php $notifOff = PortalAkun::dimatikan($c); if ($notifOff): ?>
      <dt>Notifikasi</dt><dd><span class="badge b-kuning">tidak mau: <?= e(implode(', ', $notifOff)) ?></span></dd>
      <?php endif; ?>
      <dt>Alamat</dt><dd><?= e($c['address'] ?: '—') ?></dd>
      <dt>Kelurahan</dt><dd><?= e($c['subdistrict'] ?: '—') ?></dd>
      <dt>Kecamatan</dt><dd><?= e($c['district'] ?: '—') ?></dd>
      <dt>Kota/Kabupaten</dt><dd><?= e($c['city'] ?: '—') ?></dd>
      <dt>Provinsi</dt><dd><?= e($c['province'] ?: '—') ?></dd>
      <dt>Kode Pos</dt><dd><?= e($c['postal'] ?: '—') ?></dd>
      <dt>Sumber</dt><dd><?= e($c['source'] ?: '—') ?></dd>
      <dt>Masuk portal</dt><dd>
        <?php if (!empty($c['pin_hash'])): ?>
          <span class="badge b-hijau">PIN buatan customer</span> <span class="muted kecil">sejak <?= e(Util::fmtDate($c['pin_set_at'])) ?></span>
        <?php else: ?>
          <?php $vm = Settings::get('portal_verify_mode', 'wa4'); ?>
          <span class="badge b-abu">Kode bawaan</span>
          <span class="kecil"><?= $vm === 'pin' ? 'PIN admin <b class="mono">' . e($c['pin']) . '</b>'
            : ($vm === 'both' ? '4 digit terakhir WA atau PIN admin <b class="mono">' . e($c['pin']) . '</b>' : '4 digit terakhir WA') ?></span>
        <?php endif; ?>
        <?php if (!empty($c['last_login_at'])): ?><br><span class="muted kecil">Terakhir masuk portal: <?= e(Util::fmtDateTime($c['last_login_at'])) ?> · <?= (int)$c['login_count'] ?>× masuk</span><?php endif; ?>
        <?php if (!empty($c['portal_lock_until']) && $c['portal_lock_until'] > Util::now()): ?><br><span class="badge b-merah">terkunci sementara (salah kode)</span><?php endif; ?>
        <?php if (!empty($c['pin_hash']) || (!empty($c['portal_lock_until']) && $c['portal_lock_until'] > Util::now())): ?>
        <form method="post" action="<?= e(url('customers/pin_reset')) ?>" style="margin-top:6px"
              data-konfirmasi="Reset PIN <?= e($c['invoice_name']) ?> ke kode bawaan? Customer lalu bisa membuat PIN baru sendiri."><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn sm ghost" type="submit">Reset PIN ke kode bawaan</button></form>
        <?php endif; ?>
      </dd>
      <dt>Referral</dt><dd>
        <?php $rfBy = (int)($c['referred_by'] ?? 0); $rfPengajak = $rfBy ? CustomerRepo::find($rfBy) : null;
              $rfHadiah = Db::first('SELECT * FROM referral_rewards WHERE friend_id = ?', [(int)$c['id']]);
              $rfTeman = (int)Db::val("SELECT COUNT(*) FROM customers WHERE referred_by = ?", [(int)$c['id']], 0); ?>
        <?php if ($rfPengajak): ?>Diajak <a href="<?= e(url('customers/view', ['id' => $rfPengajak['id']])) ?>"><b><?= e($rfPengajak['invoice_name']) ?></b></a>
          <?= $rfHadiah ? '<span class="badge b-hijau">hadiah cair</span>' : '<span class="badge b-kuning">menunggu invoice lunas</span>' ?>
          <?php if (!$rfHadiah && Auth::can('settings')): ?><form method="post" action="<?= e(url('referral/tautkan')) ?>" style="display:inline" data-konfirmasi="Lepas tautan pengajak untuk <?= e($c['invoice_name']) ?>?"><?= Util::csrfField() ?>
            <input type="hidden" name="friend_id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="aksi" value="lepas"><button class="btn sm ghost" type="submit">Lepas</button></form><?php endif; ?>
        <?php else: ?>
          <?php if (!Auth::can('settings')): ?><span class="muted kecil">belum ada pengajak</span><?php else: ?>
          <form method="post" action="<?= e(url('referral/tautkan')) ?>" class="row" style="gap:6px;flex-wrap:wrap"><?= Util::csrfField() ?>
            <input type="hidden" name="friend_id" value="<?= (int)$c['id'] ?>">
            <input name="pengajak" placeholder="Diajak oleh? kode ajak / nama invoice" style="max-width:260px" autocomplete="off">
            <button class="btn sm ghost" type="submit">Tautkan</button></form><?php endif; ?>
        <?php endif; ?>
        <?php if ($rfTeman > 0): ?><br><span class="muted kecil">Sudah mengajak <?= $rfTeman ?> teman</span><?php endif; ?>
        <?php if (!empty($c['ref_code'])): ?><br><span class="muted kecil">Kode ajak: <b class="mono"><?= e($c['ref_code']) ?></b></span><?php endif; ?>
      </dd>
      <dt>Catatan</dt><dd><?= nl2br(e($c['notes'] ?: '—')) ?></dd>
    </dl>
  </div></div>

  <div class="card"><div class="hd"><h3>Tambah Order Langsung</h3></div>
    <form method="post" action="<?= e(url('orders/add')) ?>" enctype="multipart/form-data" data-autototal>
      <?= Util::csrfField() ?>
      <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
      <?php if ($tripBaru > 0): ?><input type="hidden" name="trip_id" value="<?= (int)$tripBaru ?>"><?php endif; ?>
      <div class="bd">
        <?php if ($tripBaru > 0): ?><p class="muted" style="margin:0 0 8px;font-size:.82rem">Masuk ke trip berjalan: <b><?= e((TripRepo::find($tripBaru)["name"] ?? "")) ?></b></p><?php endif; ?>
        <div class="field"><label>Nama Barang *</label><input type="text" name="item_name" list="saran-barang-kalk" required></div>
        <div class="grid g3">
          <div class="field"><label>Jumlah *</label><input type="number" name="qty" value="1" min="1" required></div>
          <div class="field"><label>Harga Satuan *</label><input type="text" name="unit_price" class="rupiah" inputmode="numeric" required></div>
          <div class="field"><label>Subtotal</label><input type="text" value="Rp 0" readonly data-total></div>
        </div>
        <div class="grid g2">
          <div class="field"><label>Sumber Order</label>
            <select name="source"><option value="">— pilih —</option>
              <?php foreach ($sources as $s): ?><option value="<?= e($s['name']) ?>" <?= $c['source'] === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="field"><label>Tanggal Order</label><input type="date" name="order_date" value="<?= e(Util::today()) ?>"></div>
        </div>
        <div class="field"><label>Foto Barang</label><input type="file" name="photo" accept="image/*"></div>
        <div class="field"><label>Catatan</label><input type="text" name="notes"></div>
        <p class="muted" style="font-size:.8rem">Order otomatis masuk ke invoice aktif customer pada batch trip berjalan ini.</p>
      </div>
      <div class="ft"><button class="btn" type="submit">Simpan Order</button></div>
    </form>
  </div>
</div>

<div class="card"><div class="hd"><h3>Invoice</h3></div><div class="bd" style="padding:0">
  <?php if (!$invoices): ?><div class="empty">Belum ada invoice.</div><?php else: ?>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Nomor</th><th>Tanggal</th><th>Status</th><th class="num">Total</th><th class="num">Dibayar</th><th class="num">Sisa</th><th></th></tr></thead>
    <tbody><?php foreach ($invoices as $i): ?>
      <tr>
        <td class="mono"><?= e($i['number']) ?><?= (int)$i['version'] > 1 ? ' <span class="badge b-oranye">R' . ((int)$i['version'] - 1) . '</span>' : '' ?></td>
        <td class="nowrap"><?= e(Util::fmtDate($i['start_date'])) ?> – <?= e(Util::fmtDate($i['end_date'])) ?></td>
        <td><span class="badge b-<?= e(Util::statusBadge($i['status'])) ?>"><?= e(Util::statusLabel($i['status'])) ?></span></td>
        <td class="num"><?= rp($i['total']) ?></td><td class="num"><?= rp($i['paid']) ?></td>
        <td class="num"><?= (float)$i['balance'] > 0 ? '<b style="color:var(--merah)">' . rp($i['balance']) . '</b>' : rp($i['balance']) ?></td>
        <td><a class="btn sm ghost" href="<?= e(url('invoices/view', ['id' => $i['id']])) ?>">Buka</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div></div>

<div class="grid g2">
  <div class="card"><div class="hd"><h3>Riwayat Order</h3></div><div class="bd" style="padding:0">
    <?php if (!$orders): ?><div class="empty">Belum ada order.</div><?php else: ?>
    <div class="tbl-wrap scroll-y"><table class="tbl">
      <thead><tr><th>Tgl</th><th>Barang</th><th class="num">Qty</th><th class="num">Subtotal</th><th>Status</th><th>Invoice</th></tr></thead>
      <tbody><?php foreach ($orders as $o): ?>
        <tr><td class="nowrap"><?= e(Util::fmtDate($o['order_date'])) ?></td>
          <td class="potong" title="<?= e($o['item_name']) ?>"><?php if ($o['photo']): ?><img class="thumb" src="<?= e(Util::asset($o['photo'])) ?>" alt=""><?php endif; ?> <?= e($o['item_name']) ?></td>
          <td class="num"><?= (int)$o['qty'] ?><?= (int)$o['billed_qty'] !== (int)$o['qty'] ? ' → ' . (int)$o['billed_qty'] : '' ?></td>
          <td class="num"><?= rp($o['subtotal']) ?></td>
          <td><span class="badge b-<?= e(Util::statusBadge($o['status'])) ?>"><?= e(Util::statusLabel($o['status'])) ?></span></td>
          <td class="mono"><?= e($o['invoice_number'] ?? '-') ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div></div>

  <div class="card"><div class="hd"><h3>Riwayat Pembayaran</h3></div><div class="bd" style="padding:0">
    <?php if (!$payments): ?><div class="empty">Belum ada pembayaran.</div><?php else: ?>
    <div class="tbl-wrap scroll-y"><table class="tbl">
      <thead><tr><th>Tgl</th><th>Jenis</th><th>Pengirim</th><th class="num">Jumlah</th><th>Invoice</th></tr></thead>
      <tbody><?php foreach ($payments as $p): ?>
        <tr<?= $p['voided_at'] ? ' class="baris-void"' : '' ?>>
          <td class="nowrap"><?= e(Util::fmtDate($p['paid_at'])) ?></td>
          <td><?= e(PaymentRepo::KINDS[$p['kind']] ?? $p['kind']) ?></td>
          <td><?= e($p['sender_name'] ?: $p['method']) ?></td>
          <td class="num"><?= rp($p['amount']) ?></td>
          <td class="mono"><?= e($p['number'] ?? '—') ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div></div>

  <div class="card"><div class="hd"><h3>Alias Nama Pengirim Transfer</h3></div><div class="bd">
    <p class="muted" style="font-size:.83rem">Satu customer bisa membayar dari beberapa nama rekening. Alias membuat pencocokan mutasi berikutnya memberi saran otomatis (tetap perlu konfirmasi admin).</p>
    <?php foreach ($aliases as $a): ?>
      <form method="post" action="<?= e(url('customers/alias')) ?>" style="display:inline">
        <?= Util::csrfField() ?><input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
        <button class="pill" name="hapus_alias" value="<?= (int)$a['id'] ?>" style="border:0;cursor:pointer"
          data-confirm="Hapus alias <?= e($a['alias']) ?>?"><?= e($a['alias']) ?> (<?= e($a['kind']) ?>) ✕</button>
      </form>
    <?php endforeach; ?>
    <?php if (!$aliases): ?><p class="muted">Belum ada alias.</p><?php endif; ?>
    <form method="post" action="<?= e(url('customers/alias')) ?>" class="row" style="margin-top:10px">
      <?= Util::csrfField() ?><input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
      <input type="text" name="alias" placeholder="Nama di rekening pengirim" style="flex:1;min-width:160px" required>
      <select name="kind" style="width:auto"><option value="bank">Nama rekening</option><option value="nama">Nama panggilan</option></select>
      <button class="btn" type="submit">Tambah</button>
    </form>
  </div></div>

  <?php $prefKurir = Db::all('SELECT p.*, t.name AS trip FROM customer_ship_pref p LEFT JOIN trips t ON t.id = p.trip_id WHERE p.customer_id = ? ORDER BY p.updated_at DESC', [(int)$c['id']]); ?>
  <?php if ($prefKurir): ?><div class="card"><div class="hd"><h3>Pilihan kurir dari customer</h3></div><div class="bd">
    <?php foreach ($prefKurir as $pk): ?><p style="margin:0 0 6px"><b><?= e(isset(PilihKirim::OPSI[$pk['method']]) ? PilihKirim::labelOpsi($pk['method']) : $pk['method']) ?></b> · <?= e($pk['trip'] ?: 'Tanpa trip') ?> <small class="muted">· dipilih <?= e(Util::fmtDateTime($pk['updated_at'])) ?></small></p><?php endforeach; ?>
    <div class="hint">Dipilih sendiri lewat portal. Invoice di trip itu otomatis mengikuti; ubah di invoice / Packing bila perlu.</div>
  </div></div><?php endif; ?>
  <div class="card"><div class="hd"><h3>Pengiriman</h3></div><div class="bd" style="padding:0">
    <?php if (!$shipments): ?><div class="empty">Belum ada data pengiriman.</div><?php else: ?>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Invoice</th><th>Metode</th><th>Penerima</th><th>Resi</th><th>Status</th></tr></thead>
      <tbody><?php foreach ($shipments as $s): ?>
        <tr><td class="mono"><?= e($s['number'] ?? '-') ?></td>
          <td><?= e(ShipmentRepo::METHODS[$s['method']] ?? $s['method']) ?></td>
          <td><?= e($s['recipient_name']) ?></td>
          <td class="mono"><?= e($s['awb'] ?: '—') ?></td>
          <td><span class="badge b-biru"><?= e(ShipmentRepo::STATUSES[$s['status']] ?? $s['status']) ?></span></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </div></div>
</div>

<details class="box"><summary>Audit log customer ini (<?= count($audit) ?>)</summary>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Waktu</th><th>Aksi</th><th>Oleh</th><th>Catatan</th></tr></thead>
    <tbody><?php foreach ($audit as $a): ?>
      <tr><td class="nowrap"><?= e(Util::fmtDateTime($a['created_at'])) ?></td><td><?= e($a['action']) ?></td>
        <td><?= e($a['username']) ?></td><td><?= e(mb_substr((string)$a['note'], 0, 180)) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</details>
