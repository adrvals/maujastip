<?php
$jmlChatBelum = Chat::jumlahBelumDibaca();
?>
<nav class="tab-kirim" aria-label="Menu Chat & Inbox" style="margin-bottom:12px">
  <a href="<?= e(url('chat')) ?>">💬 Chat Dua Arah Customer<?= $jmlChatBelum > 0 ? ' (' . $jmlChatBelum . ')' : '' ?></a>
  <a href="<?= e(url('inbox')) ?>" class="aktif">🚨 Inbox Darurat / Minta Respon<?= (int)$stat['baru'] > 0 ? ' (' . (int)$stat['baru'] . ' belum dibaca)' : '' ?></a>
</nav>
<div class="page-head"><h1>Inbox Pesan Customer</h1>
  <span class="badge b-merah">Baru <?= (int)$stat['baru'] ?></span>
  <span class="badge b-kuning">Dibaca <?= (int)$stat['dibaca'] ?></span>
  <span class="badge b-hijau">Selesai <?= (int)$stat['selesai'] ?></span>
</div>

<div class="card"><div class="bd">
  <p class="muted" style="margin:0;font-size:.88rem">
    Pesan di halaman ini dikirim customer langsung dari tombol <b>"Minta segera direspon"</b> di portal <b>maujastipih.com</b> — bukan lewat WhatsApp,
    jadi tidak ikut tertimbun chat. Tandai <b>Dibaca</b> saat mulai ditangani dan <b>Selesai</b> setelah dijawab.
  </p>
</div></div>

<form method="get" class="card" data-noguard><input type="hidden" name="r" value="inbox">
  <div class="bd"><div class="grid g3">
    <div class="field"><label>Status</label><select name="status"><option value="">Semua</option>
      <?php foreach (Inbox::STATUS as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Jenis</label><select name="kind"><option value="">Semua</option>
      <?php foreach (Inbox::JENIS as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['kind'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="isi pesan / nama customer"></div>
  </div><div class="btn-group"><button class="btn" type="submit">Filter</button>
    <a class="btn ghost" href="<?= e(url('inbox')) ?>">Reset</a></div></div>
</form>

<?php if (!$rows): ?>
  <div class="card"><div class="empty"><div class="big">📬</div><p>Belum ada pesan masuk pada filter ini.</p></div></div>
<?php else: ?>
<div class="inbox">
  <?php foreach ($rows as $n): ?>
    <article class="pesan <?= e($n['status']) ?>">
      <div class="kiri">
        <span class="tanda"><?= Icon::svg($n['status'] === 'selesai' ? 'check' : 'chat', 18) ?></span>
      </div>
      <div class="isi">
        <div class="atas">
          <b><?= e($n['invoice_name'] ?: 'Customer terhapus') ?></b>
          <span class="badge b-<?= $n['status'] === 'baru' ? 'merah' : ($n['status'] === 'dibaca' ? 'kuning' : 'hijau') ?>">
            <?= e(Inbox::STATUS[$n['status']] ?? $n['status']) ?></span>
          <span class="badge b-ungu"><?= e($n['subject']) ?></span>
          <?php if ($n['invoice_number']): ?>
            <a class="badge b-biru" href="<?= e(url('invoices/view', ['id' => (int)$n['invoice_id']])) ?>"><?= e($n['invoice_number']) ?></a>
          <?php endif; ?>
          <span class="muted waktu"><?= e(Util::fmtDateTime($n['created_at'])) ?></span>
        </div>
        <?php if (trim((string)$n['message']) !== ''): ?>
          <p class="teks"><?= nl2br(e($n['message'])) ?></p>
        <?php else: ?>
          <p class="teks muted"><i>Tanpa pesan tambahan — customer hanya menekan tombol minta respon.</i></p>
        <?php endif; ?>
        <div class="aksi">
          <?php if ($n['customer_id']): ?>
            <a class="btn sm" href="<?= e(url('chat/mulai', ['cid' => (int)$n['customer_id']])) ?>">💬 Balas di Chat Web</a>
            <a class="btn sm ghost" href="<?= e(url('customers/view', ['id' => (int)$n['customer_id']])) ?>">Profil customer</a>
          <?php endif; ?>
          <?php if ($n['customer_wa']): ?>
            <?php $pesanBalas = WaTpl::isi('inbox', ['{nama}' => (string)($n['invoice_name'] ?: '')]); ?><a class="btn sm ghost" target="_blank" rel="noopener"
               href="<?= e(Util::waLink($n['customer_wa'], $pesanBalas)) ?>"<?= Util::waAttr($pesanBalas, (string)($n['invoice_name'] ?: '')) ?>>Balas via WhatsApp</a>
          <?php endif; ?>
          <?php if ($n['status'] !== 'dibaca' && $n['status'] !== 'selesai'): ?>
            <form method="post" action="<?= e(url('inbox/status')) ?>" style="display:inline"><?= Util::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><input type="hidden" name="status" value="dibaca">
              <button class="btn sm" type="submit">Tandai dibaca</button></form>
          <?php endif; ?>
          <?php if ($n['status'] !== 'selesai'): ?>
            <form method="post" action="<?= e(url('inbox/status')) ?>" style="display:inline"><?= Util::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><input type="hidden" name="status" value="selesai">
              <button class="btn sm ok" type="submit">Selesai</button></form>
          <?php else: ?>
            <form method="post" action="<?= e(url('inbox/status')) ?>" style="display:inline"><?= Util::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><input type="hidden" name="status" value="baru">
              <button class="btn sm ghost" type="submit">Buka lagi</button></form>
          <?php endif; ?>
        </div>
        <?php if ($n['read_by'] || $n['done_by']): ?>
          <div class="muted jejak">
            <?= $n['read_by'] ? 'Dibaca ' . e($n['read_by']) . ' · ' . e(Util::fmtDateTime($n['read_at'])) : '' ?>
            <?= $n['done_by'] ? ' · Selesai ' . e($n['done_by']) . ' · ' . e(Util::fmtDateTime($n['done_at'])) : '' ?>
          </div>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="card"><div class="ft"><div class="pager"><?= Util::pagerLinks('inbox', $f, $page, $pages, '') ?></div></div></div><?php endif; ?>
