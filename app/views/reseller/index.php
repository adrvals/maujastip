<?php /** $rows, $f, $tot */ ?>
<div class="page-head"><h1>Reseller · daftar tunggu</h1>
  <span class="badge b-kuning"><?= (int)$tot['baru'] ?> baru</span><span class="badge b-abu"><?= (int)$tot['semua'] ?> total</span>
  <a class="btn ghost" href="<?= e(url('reseller/csv')) ?>">Unduh CSV</a></div>
<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem;line-height:1.55">
  Orang yang menekan menu <b>Reseller</b> di website lalu mengisi nomor WhatsApp. Hubungi mereka lewat WhatsApp saat program Reseller siap, lalu tandai <b>Sudah dihubungi</b>.</p></div></div>
<form method="get" class="card" data-noguard><input type="hidden" name="r" value="reseller"><div class="bd"><div class="grid g3">
  <div class="field"><label>Status</label><select name="status"><option value="">Semua</option>
    <?php foreach (Reseller::STATUS as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label>Cari</label><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="nama / nomor"></div>
  <div class="field"><label>&nbsp;</label><button class="btn" type="submit">Terapkan</button></div>
</div></div></form>
<div class="card"><div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl" style="min-width:720px">
  <thead><tr><th>Nama</th><th>WhatsApp</th><th>Daftar</th><th>Status</th><th>Catatan</th><th></th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="6" class="empty">Belum ada yang mendaftar.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): $baru = $r['status'] === 'baru'; ?>
  <tr>
    <td><b><?= e($r['name'] ?: '—') ?></b></td>
    <td><a target="_blank" rel="noopener" href="<?= e(Util::waLink($r['wa'], 'Halo, ini admin ' . Settings::get('business_name') . '. Terima kasih sudah daftar tunggu Reseller 🙌')) ?>">+<?= e($r['wa']) ?></a></td>
    <td class="muted"><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
    <td><span class="badge <?= $baru ? 'b-kuning' : 'b-hijau' ?>"><?= e(Reseller::STATUS[$r['status']] ?? $r['status']) ?></span>
      <?php if ($r['contacted_at']): ?><div class="muted" style="font-size:.74rem"><?= e(substr((string)$r['contacted_at'], 0, 16)) ?></div><?php endif; ?></td>
    <td>
      <form method="post" action="<?= e(url('reseller/status')) ?>" style="display:flex;gap:6px"><?= Util::csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="status" value="<?= $baru ? 'dihubungi' : 'baru' ?>">
        <input type="text" name="note" value="<?= e($r['note'] ?? '') ?>" maxlength="500" placeholder="catatan" style="min-width:140px">
        <button class="btn sm <?= $baru ? '' : 'ghost' ?>" type="submit"><?= $baru ? 'Tandai dihubungi' : 'Kembalikan ke baru' ?></button>
      </form></td>
    <td><form method="post" action="<?= e(url('reseller/hapus')) ?>" onsubmit="return confirm('Hapus nomor ini dari daftar tunggu?')"><?= Util::csrfField() ?>
      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm ghost" type="submit">Hapus</button></form></td>
  </tr>
  <?php endforeach; ?>
</tbody></table></div></div></div>
