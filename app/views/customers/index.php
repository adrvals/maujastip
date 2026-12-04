<div class="page-head">
  <h1>Customer</h1>
  <span class="badge b-biru"><?= number_format($total, 0, ',', '.') ?> customer</span>
  <a class="btn" href="<?= e(url('customers/create')) ?>">+ Customer Baru</a>
</div>

<?php if (!empty($daftarBaruWeb)): ?>
<div class="card" style="border:1.5px solid var(--peri-400);background:linear-gradient(180deg,#F5F4FE,#fff)">
  <div class="hd" style="justify-content:space-between">
    <div>
      <h3 style="margin:0;color:var(--navy)">🆕 <?= count($daftarBaruWeb) ?> Customer Baru Daftar Organik dari Website</h3>
      <small class="muted">Notifikasi gabungan customer yang mendaftar mandiri lewat <span class="mono">maujastipih.com/daftar</span> dan belum ditandai selesai dicek</small>
    </div>
    <form method="post" action="<?= e(url('customers/cek_web')) ?>" style="margin:0">
      <?= Util::csrfField() ?><input type="hidden" name="id" value="0">
      <button type="submit" class="btn sm ok">✓ Tandai Semua Sudah Dicek</button>
    </form>
  </div>
  <div class="bd" style="padding:0">
    <div class="tbl-wrap"><table class="tbl" style="min-width:0">
      <thead><tr><th>Waktu Daftar</th><th>Nama Customer</th><th>WhatsApp</th><th>TikTok</th><th>Kota</th><th>Status</th><th></th></tr></thead>
      <tbody><?php foreach ($daftarBaruWeb as $dbw): ?>
        <tr>
          <td class="nowrap kecil muted"><?= e(Util::fmtDateTime($dbw['daftar_at'])) ?></td>
          <td><a href="<?= e(url('customers/view', ['id' => (int)$dbw['id']])) ?>"><b><?= e($dbw['invoice_name']) ?></b></a> <small class="mono muted">(<?= e($dbw['code']) ?>)</small></td>
          <td class="nowrap"><?= $dbw['wa'] ? '<a target="_blank" rel="noopener" href="' . e(Util::waLink($dbw['wa'], 'Halo kak ' . $dbw['invoice_name'] . ' 👋 Selamat datang di ' . Settings::get('business_name') . '!')) . '">📱 ' . e(Util::phonePretty($dbw['wa'])) . '</a>' : '—' ?></td>
          <td><?= !empty($dbw['tiktok']) ? '<span class="badge b-ungu">@' . e($dbw['tiktok']) . '</span>' : '—' ?></td>
          <td><?= e($dbw['city'] ?: '—') ?></td>
          <td><?php if ((int)$dbw['dobel_id'] > 0 && empty($dbw['dobel_cek_at'])): ?><span class="badge b-kuning">⚠️ Mirip cust lama</span><?php else: ?><span class="badge b-hijau">Organik Baru</span><?php endif; ?></td>
          <td class="nowrap">
            <a class="btn sm ghost" href="<?= e(url('chat/mulai', ['cid' => (int)$dbw['id']])) ?>">💬 Sapa Chat</a>
            <form method="post" action="<?= e(url('customers/cek_web')) ?>" style="display:inline;margin:0">
              <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$dbw['id'] ?>">
              <button type="submit" class="btn sm ghost">✓ Sudah Dicek</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
</div>
<?php endif; ?>
<?php if ($nDobel > 0): ?>
<div class="alert alert-warn">🧍 <b><?= (int)$nDobel ?> customer baru</b> (daftar sendiri dari website) <b>kemungkinan dobel</b> dengan customer lama — perlu dicek: satukan, atau tandai "bukan dobel".
  <a href="<?= e(url('customers', ['dobel' => 1])) ?>">Lihat daftarnya →</a></div>
<?php endif; ?>
<?php if ($nDaftarWeb > 0): ?><p class="muted kecil" style="margin:-4px 0 10px">🌐 Total riwayat <?= (int)$nDaftarWeb ?> customer daftar sendiri dari website · <a href="<?= e(url('customers', ['daftar_web' => 1])) ?>">filter daftar web</a><?php if (Util::get('dobel') || Util::get('daftar_web')): ?> · <a href="<?= e(url('customers')) ?>">tampilkan semua</a><?php endif; ?></p><?php endif; ?>
<?php if ($duplikatMirip): ?>
<details class="box">
  <summary>⚠️ <?= count($duplikatMirip) ?> kemungkinan customer duplikat (nama mirip) — perlu keputusan admin</summary>
  <p class="muted" style="font-size:.85rem">Sistem tidak pernah menggabungkan nama yang hanya mirip secara otomatis. Periksa satu per satu.</p>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Customer A</th><th>Customer B</th><th class="mid">Kemiripan</th><th></th></tr></thead>
    <tbody><?php foreach ($duplikatMirip as $d): ?>
      <tr>
        <td><a href="<?= e(url('customers/view', ['id' => $d['a']['id']])) ?>"><?= e($d['a']['invoice_name']) ?></a><br><small class="muted"><?= e($d['a']['code']) ?> · <?= e(Util::phonePretty($d['a']['wa'])) ?></small></td>
        <td><a href="<?= e(url('customers/view', ['id' => $d['b']['id']])) ?>"><?= e($d['b']['invoice_name']) ?></a><br><small class="muted"><?= e($d['b']['code']) ?> · <?= e(Util::phonePretty($d['b']['wa'])) ?></small></td>
        <td class="mid"><span class="badge b-kuning"><?= e($d['pct']) ?>%</span></td>
        <td class="nowrap"><a class="btn sm ghost" href="<?= e(url('customers/merge', ['id' => $d['b']['id'], 'target' => $d['a']['id']])) ?>">Periksa &amp; Satukan</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</details>
<?php endif; ?>

<?php $belumPin = max(0, $pinStat['total'] - $pinStat['punya']); $linkPortal = rtrim((string)Settings::get('domain', ''), '/'); $linkPortal = $linkPortal !== '' ? (preg_match('~^https?://~', $linkPortal) ? $linkPortal : 'https://' . $linkPortal) : url('portal'); ?>
<div class="box" style="display:flex;gap:18px;flex-wrap:wrap;align-items:center;justify-content:space-between">
  <div><b>PIN portal customer:</b> <span class="badge b-hijau"><?= $pinStat['punya'] ?> sudah buat PIN</span>
    <span class="badge <?= $belumPin ? 'b-kuning' : 'b-hijau' ?>"><?= $belumPin ?> belum</span>
    <span class="muted kecil">· <?= $pinStat['aktif30'] ?> customer masuk portal dalam 30 hari terakhir</span></div>
  <?php if ($belumPin): ?><a class="btn sm ghost" href="<?= e(url('customers', ['belum_pin' => 1])) ?>">Lihat yang belum buat PIN</a><?php endif; ?>
</div>

<div class="card">
  <div class="hd">
    <form method="get" class="row" style="flex:1" data-noguard>
      <input type="hidden" name="r" value="customers">
      <?php if (Util::get('belum_pin')): ?><input type="hidden" name="belum_pin" value="1"><?php endif; ?>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama invoice, nama penerima, no. HP, kode customer…" style="flex:1;min-width:200px">
      <button class="btn" type="submit">Cari</button>
      <?php if ($q !== '' || Util::get('belum_pin')): ?><a class="btn ghost" href="<?= e(url('customers')) ?>">Reset</a><?php endif; ?>
    </form>
  </div>
  <div class="bd" style="padding:0">
    <?php if (!$rows): ?>
      <div class="empty"><div class="big">🔍</div><p>Belum ada customer yang cocok.</p></div>
    <?php else: ?>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Kode</th><th>Nama Invoice</th><th>Nama Penerima</th><th>WhatsApp</th><th>Portal</th><th class="num">Order</th><th class="num">Invoice</th><th class="num">Sisa Tagihan</th><th></th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['code']) ?></td>
          <td class="potong" title="<?= e($r['invoice_name']) ?>"><a href="<?= e(url('customers/view', ['id' => $r['id']])) ?>"><b><?= e($r['invoice_name']) ?></b></a></td>
          <td class="potong" title="<?= e($r['real_name']) ?>"><?= e($r['real_name'] ?: '—') ?></td>
          <td class="nowrap"><?php if ($r['wa']): ?><?= e(Util::phonePretty($r['wa'])) ?><?php else: ?><?php View::partial('customers/_wa_cepat', ['cid' => (int)$r['id'], 'nama' => (string)$r['invoice_name']]); ?><?php endif; ?></td>
          <td class="nowrap">
            <?php if (!empty($r['pin_hash'])): ?><span class="badge b-hijau">PIN ✓</span><?= !empty($r['last_login_at']) ? '<br><small class="muted">masuk ' . e(Util::fmtDate(substr((string)$r['last_login_at'], 0, 10))) . '</small>' : '' ?>
            <?php elseif (!empty($r['wa'])): ?><span class="badge b-kuning">belum buat PIN</span><br>
              <?php $pesanPin = WaTpl::isi('pin', ['{nama}' => (string)$r['invoice_name'], '{link}' => $linkPortal]); ?><a class="kecil" target="_blank" rel="noopener" href="<?= e(Util::waLink($r['wa'], $pesanPin)) ?>"<?= Util::waAttr($pesanPin, (string)$r['invoice_name']) ?>>Ajak buat PIN</a>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td class="num"><?= (int)$r['order_count'] ?></td>
          <td class="num"><?= (int)$r['invoice_count'] ?></td>
          <td class="num"><?= (float)$r['sisa'] > 0 ? '<b style="color:var(--merah)">' . rp($r['sisa']) . '</b>' : rp(0) ?></td>
          <td class="nowrap">
            <a class="btn sm ghost" href="<?= e(url('customers/edit', ['id' => $r['id']])) ?>">Ubah</a>
            <a class="btn sm ghost" href="<?= e(url('customers/merge', ['id' => $r['id']])) ?>">Satukan</a>
          </td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
  <div class="ft"><div class="pager">
    <?= Util::pagerLinks('customers', ['q' => $q], $page, $pages, number_format($total, 0, ',', '.') . ' customer') ?>
  </div></div>
  <?php endif; ?>
</div>
