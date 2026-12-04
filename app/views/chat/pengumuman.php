<?php
/** v30 #19: Pengumuman MinJi (broadcast). $p = draf yang dibuka (atau null = baru), $rows = riwayat. */
$nm = Chat::nama();
$ubah = $p === null || $p['status'] === 'draf';
$v = fn(string $k, $d = '') => $p[$k] ?? $d;
?>
<div class="page-head"><h1>📢 Pengumuman <?= e($nm) ?></h1>
  <a class="btn ghost" href="<?= e(url('chat/pengumuman')) ?>">+ Pengumuman baru</a><a class="btn primary" href="<?= e(url('blast', ['jenis' => 'info'])) ?>">📣 Blast WA &amp; Email</a><a class="btn ghost" href="<?= e(url('chat/pengaturan')) ?>">⚙ Pengaturan chat</a></div>
<div class="alert alert-info">Tampil di chat setiap customer sebagai "📢 Pengumuman dari <?= e($nm) ?>". Ringan untuk hosting: pesan dibuat saat customer membuka website,
  notifikasi push dikirim bertahap (±50/menit), <b>tanpa email</b>. Maks. 1 pengumuman per segmen per hari. Customer bisa mematikan pengumuman promo di Akun Saya (centang <b>Penting</b> supaya tetap masuk).
  <?= Auth::isOwner() ? '' : '<br>⏳ Pengumuman darimu dikirim setelah disetujui Owner.' ?></div>

<div class="grid" style="grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:18px;align-items:start" data-pg-grid>
  <form method="post" class="card" enctype="multipart/form-data" data-pg-form><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$v('id', 0) ?>">
    <div class="hd"><h3><?= $p ? 'Pengumuman #' . (int)$p['id'] : 'Pengumuman baru' ?></h3><?php if ($p): ?><span class="badge b-abu"><?= e(Pengumuman::STATUS[$p['status']] ?? $p['status']) ?></span><?php endif; ?></div>
    <fieldset class="bd" <?= $ubah ? '' : 'disabled' ?> style="border:0;margin:0">
      <div class="field"><label>Judul (opsional)</label><input name="judul" maxlength="150" value="<?= e($v('judul')) ?>" placeholder="mis. Open PO Jepang batch 2 ✈️"></div>
      <div class="field"><label>Pesan</label><textarea name="isi" rows="5" maxlength="3000" placeholder="Tulis pengumumannya…"><?= e($v('isi')) ?></textarea></div>
      <div class="field"><label>Foto (opsional)</label><input type="file" name="foto" accept="image/*">
        <?php if ($v('foto') !== ''): ?><div class="hint">Sudah ada foto. <label class="chk" style="display:inline-flex"><input type="checkbox" name="hapus_foto" value="1"> hapus foto</label></div><?php endif; ?></div>
      <div class="grid g2">
        <div class="field"><label>Kartu / tombol</label><select name="kartu_jenis" data-pg-kartu><?php foreach (Pengumuman::KARTU as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('kartu_jenis') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field" data-pg-k="rs"><label>Produk</label><select name="kartu_ref" data-pg-ref="rs"><?php foreach ($produk as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $v('kartu_jenis') === 'rs' && (int)$v('kartu_ref') === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['item_name']) ?> — <?= e(Util::rp($s['h']['harga'])) ?></option><?php endforeach; ?></select></div>
        <div class="field" data-pg-k="voucher"><label>Voucher</label><select name="kartu_ref" data-pg-ref="voucher"><?php foreach ($voucher as $x): ?><option value="<?= (int)$x['id'] ?>" <?= $v('kartu_jenis') === 'voucher' && (int)$v('kartu_ref') === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field" data-pg-k="link"><label>Tautan (https://…)</label><input name="kartu_url" value="<?= e($v('kartu_url')) ?>" placeholder="https://"></div>
        <div class="field" data-pg-k="link"><label>Tulisan tombol</label><input name="kartu_label" maxlength="60" value="<?= e($v('kartu_label', 'Buka')) ?>"></div>
      </div>
      <div class="grid g2">
        <div class="field"><label>Untuk siapa</label><select name="segmen" data-pg-segmen><?php foreach (Pengumuman::SEGMEN as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('segmen', 'semua') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field" data-pg-s="trip"><label>Trip</label><select name="segmen_ref"><?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$v('segmen_ref') === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field" data-pg-s="prioritas"><label>Tingkat prioritas</label><select name="segmen_nilai"><option value="">Semua tingkat</option><?php foreach ($tiers as $t): ?><option value="<?= e($t['nama']) ?>" <?= $v('segmen_nilai') === $t['nama'] ? 'selected' : '' ?>><?= e($t['nama']) ?></option><?php endforeach; ?></select></div>
      </div>
      <label class="chk"><input type="checkbox" name="penting" value="1" <?= (int)$v('penting', 0) ? 'checked' : '' ?> data-pg-penting> <b>Penting</b> (bukan promo — tetap masuk walau customer mematikan pengumuman promo)</label>
      <p class="pg-pratinjau" data-pg-pratinjau data-url="<?= e(url('chat/pengumuman_pratinjau')) ?>">Menghitung penerima…</p>
    </fieldset>
    <?php if ($ubah): ?><div class="ft"><button class="btn" type="submit">💾 Simpan draf</button></div><?php endif; ?>
  </form>

  <div>
    <?php if ($p && $p['status'] === 'draf'): ?>
      <form method="post" action="<?= e(url('chat/pengumuman_kirim')) ?>" class="card"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <div class="hd"><h3>Kirim</h3></div>
        <div class="bd">
          <?php if (!empty($menunggu[(int)$p['id']])): ?><p class="tanda-setuju"><?= e($menunggu[(int)$p['id']]) ?></p><?php endif; ?>
          <div class="field"><label>Jadwal (kosongkan = kirim sekarang)</label><input type="datetime-local" name="kapan" min="<?= e(date('Y-m-d\TH:i')) ?>"></div><label class="chk" style="margin-bottom:10px"><input type="checkbox" name="kirim_email" value="1"> 📧 <b>Kirim juga lewat Email Blast</b> ke penerima di segmen ini yang memiliki alamat email</label>
          <button class="btn ok" type="submit" data-tahan="1" title="Tahan 1 detik untuk mengirim pengumuman"><?= Auth::isOwner() ? '📢 Kirim / jadwalkan' : '⏳ Ajukan ke Owner' ?> <small>(tahan)</small></button>
        </div>
      </form>
    <?php endif; ?>
    <div class="card"><div class="hd"><h3>Riwayat</h3></div><div class="bd" style="padding:0">
      <?php if (!$rows): ?><div class="empty"><p>Belum ada pengumuman.</p></div><?php endif; ?>
      <?php foreach ($rows as $r): $st = Pengumuman::statistik((int)$r['id']); ?>
        <div class="pg-baris">
          <a href="<?= e(url('chat/pengumuman', ['id' => (int)$r['id']])) ?>"><b><?= e($r['judul'] !== '' ? $r['judul'] : mb_substr((string)$r['isi'], 0, 50)) ?></b></a>
          <small class="muted"><?= e(Pengumuman::STATUS[$r['status']] ?? $r['status']) ?> · <?= e(Pengumuman::SEGMEN[$r['segmen']] ?? $r['segmen']) ?>
            <?= $r['terkirim_at'] ? ' · ' . e(Util::fmtDateTime((string)$r['terkirim_at'])) : ($r['kirim_at'] ? ' · ' . e(Util::fmtDateTime((string)$r['kirim_at'])) : '') ?> · oleh <?= e($r['dibuat_nama']) ?></small>
          <?php if (in_array($r['status'], ['terkirim', 'ditarik'], true)): ?>
            <small>👥 <?= $st['penerima'] ?> penerima · 💬 <?= $st['muncul'] ?> sudah muncul · 👀 <?= $st['dilihat'] ?> dilihat · ↩ <?= $st['dibalas'] ?> membalas · 🔔 <?= (int)$r['push_n'] ?> push</small>
          <?php endif; ?>
          <?php if (!empty($menunggu[(int)$r['id']])): ?><span class="tanda-setuju"><?= e($menunggu[(int)$r['id']]) ?></span><?php endif; ?>
          <?php if (in_array($r['status'], ['terkirim', 'terjadwal'], true) && (Auth::isOwner() || Auth::can('chat_atur'))): ?>
            <form method="post" action="<?= e(url('chat/pengumuman_tarik')) ?>" style="margin-top:6px"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn sm ghost danger-garis" type="submit" data-confirm="<?= $r['status'] === 'terjadwal' ? 'Batalkan jadwal pengumuman ini?' : 'Tarik pengumuman ini? Yang sudah muncul di chat customer berubah jadi &quot;Pesan ditarik&quot;.' ?>"><?= $r['status'] === 'terjadwal' ? 'Batalkan jadwal' : '↩ Tarik' ?></button></form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div></div>
  </div>
</div>
<script>
(function () {
  var f = document.querySelector('[data-pg-form]'); if (!f) return;
  var kartu = f.querySelector('[data-pg-kartu]'), seg = f.querySelector('[data-pg-segmen]'), pv = f.querySelector('[data-pg-pratinjau]'), t;
  function tampil() {
    f.querySelectorAll('[data-pg-k]').forEach(function (x) { var on = x.getAttribute('data-pg-k') === kartu.value; x.hidden = !on; x.querySelectorAll('select,input').forEach(function (i) { i.disabled = !on; }); });
    f.querySelectorAll('[data-pg-s]').forEach(function (x) { var on = x.getAttribute('data-pg-s') === seg.value; x.hidden = !on; x.querySelectorAll('select,input').forEach(function (i) { i.disabled = !on; }); });
  }
  function hitung() {
    clearTimeout(t);
    t = setTimeout(function () {
      var q = new URLSearchParams({ segmen: seg.value, penting: f.querySelector('[data-pg-penting]').checked ? '1' : '0' });
      var r = f.querySelector('[data-pg-s="trip"] select'), n = f.querySelector('[data-pg-s="prioritas"] select');
      if (seg.value === 'trip' && r) q.set('segmen_ref', r.value);
      if (seg.value === 'prioritas' && n) q.set('segmen_nilai', n.value);
      fetch(pv.getAttribute('data-url') + '&' + q.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (x) { return x.json(); })
        .then(function (j) { pv.innerHTML = '👥 Akan diterima <b>' + j.penerima + '</b> customer, <b>' + j.push + '</b> dapat notifikasi push.'; })
        .catch(function () { pv.textContent = 'Jumlah penerima belum bisa dihitung.'; });
    }, 250);
  }
  kartu.addEventListener('change', tampil); seg.addEventListener('change', function () { tampil(); hitung(); });
  f.addEventListener('change', function (e) { if (e.target.closest('[data-pg-s]') || e.target.matches('[data-pg-penting]')) hitung(); });
  tampil(); hitung();
})();
</script>
