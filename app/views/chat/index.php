<?php
/** v39: halaman Chat penuh (admin) — Fokus penuh pada Chat Dua Arah, + Chat Customer Baru & Multi-Cust / Info Barang Dadakan. */
$st = Chat::statusAdmin();
$mode = Settings::get('chat_mode', 'jadwal');
?>
<div class="page-head">
  <h1>💬 Chat Customer</h1>
  <span class="badge <?= $st['online'] ? 'b-hijau' : 'b-abu' ?>"><?= $st['online'] ? '● Online' : '○ Offline' ?> — <?= e($st['teks']) ?></span>
  <?php if (!Chat::aktif()): ?><span class="badge b-merah">Chat dimatikan sementara (customer melihat tombol WhatsApp)</span><?php endif; ?>
  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-left:auto">
    <button type="button" class="btn sm primary" data-chat-pilih-cust="1">➕ Chat Customer Baru</button>
    <button type="button" class="btn sm karang" data-chat-multi-cust="1">📢 Multi-Cust / Info Barang Dadakan</button>
    <?php if ($bolehAtur): ?>
      <form method="post" action="<?= e(url('chat/status')) ?>" style="display:inline-flex;gap:6px;flex-wrap:wrap"><?= Util::csrfField() ?>
        <?php foreach (['online' => 'Sedang online', 'offline' => 'Sedang offline', 'jadwal' => 'Ikuti jadwal'] as $k => $l): ?>
          <button class="btn sm <?= $mode === $k ? '' : 'ghost' ?>" type="submit" name="mode" value="<?= e($k) ?>"><?= e($l) ?></button>
        <?php endforeach; ?>
      </form>
      <a class="btn sm ghost" href="<?= e(url('chat/pengaturan')) ?>">⚙ Jam &amp; Templat</a>
    <?php endif; ?>
  </div>
</div>
<p class="muted" style="margin:-6px 0 12px;font-size:.84rem">
  Klik <b>➕ Chat Customer Baru</b> untuk mulai mengobrol dengan customer mana pun di database, atau <b>📢 Multi-Cust / Info Barang Dadakan</b> untuk mengirim pengumuman dadakan (harga berubah, stok habis, varian pengganti) ke banyak customer yang memesan barang yang sama sekaligus.
</p>
<div class="cw-penuh" id="cw-penuh">
  <div class="cw-kolom cw-k-daftar"></div>
  <div class="cw-kolom cw-k-obrolan"><div class="cw-panel"><div class="cw-pilih-dulu">💬<br>Pilih percakapan di sebelah kiri, atau klik <b>➕ Chat Customer Baru</b>.</div></div></div>
  <div class="cw-kolom cw-k-info"><div class="cw-info"><p class="muted">Data customer &amp; invoicenya muncul di sini.</p></div></div>
</div>
<?php View::partial('chat/_akar', ['mode' => 'admin', 'layout' => 'penuh', 'mulaiT' => $t]); ?>
