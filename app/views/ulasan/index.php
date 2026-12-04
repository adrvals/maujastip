<?php
/** Ulasan (v1.7.7). $tab,$jenis,$rows,$rekom,$hitung */
$tabs = ['semua' => ['Semua masukan', $hitung['semua']], 'baru' => ['Belum dibaca', $hitung['baru']], 'belum' => ['Belum tampil', null], 'tampil' => ['Tampil di website', $hitung['tampil']], 'rekom' => ['Rekomendasi trip', $hitung['rekom']]];
$q = fn(array $x = []) => url('ulasan', array_filter(array_merge(['tab' => $tab, 'jenis' => $jenis], $x), fn($v) => $v !== ''));
$stars = fn(int $n) => str_repeat('★', $n) . str_repeat('☆', 5 - $n);
?>
<div class="page-head"><h1>Ulasan</h1>
  <span class="badge b-biru"><?= (int)$hitung['semua'] ?> masukan</span>
  <span class="badge b-hijau"><?= (int)$hitung['tampil'] ?> tampil di website</span>
  <?php if ($hitung['baru'] + $hitung['rekom_baru'] > 0): ?>
  <form method="post" action="<?= e(url('ulasan/baca')) ?>" style="display:inline"><?= Util::csrfField() ?><input type="hidden" name="semua" value="1"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <button class="btn ghost sm" type="submit">✓ Tandai semua sudah dibaca</button></form><?php endif; ?></div>

<div class="btn-group" style="margin:0 0 12px;flex-wrap:wrap">
  <?php foreach ($tabs as $k => [$l, $n]): ?><a class="btn sm <?= $tab === $k ? '' : 'ghost' ?>" href="<?= e(url('ulasan', ['tab' => $k])) ?>"><?= e($l) ?><?= $n !== null ? ' (' . (int)$n . ')' : '' ?><?= $k === 'rekom' && $hitung['rekom_baru'] ? ' · ' . (int)$hitung['rekom_baru'] . ' baru' : '' ?></a><?php endforeach; ?>
</div>

<p class="muted" style="margin:0 0 12px;font-size:.88rem">Semua kiriman customer masuk ke sini dulu. <b>Hanya yang kamu centang “Tampilkan”</b> yang muncul di halaman utama website (bergerak otomatis di bagian “Apa kata mereka?”).
  Yang dikirim <b>Anonim</b> hanya disamarkan di website — di sini kamu tetap melihat pengirimnya (customer sudah diberi tahu hal ini sebelum mengirim).</p>

<?php if ($tab === 'rekom'): ?>
  <?php if (!$rekom): ?><div class="card"><div class="empty"><div class="big">✈️</div><p>Belum ada rekomendasi trip dari customer.</p></div></div>
  <?php else: foreach ($rekom as $g): ?>
  <div class="card" style="margin-bottom:12px"><div class="hd"><h3>✈️ <?= e($g['negara']) ?>
      <span class="badge b-ungu"><?= (int)$g['orang'] ?> orang</span><?php if ($g['jumlah'] > $g['orang']): ?> <span class="badge b-abu"><?= (int)$g['jumlah'] ?> kiriman</span><?php endif; ?>
      <?php if ($g['baru']): ?><span class="badge b-merah"><?= (int)$g['baru'] ?> baru</span><?php endif; ?></h3></div>
    <div class="bd" style="padding:0"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Customer</th><th>Alasan</th><th>Tanggal</th><th></th></tr></thead><tbody>
      <?php foreach ($g['daftar'] as $r): ?><tr>
        <td><?php if ($r['customer_id']): ?><a href="<?= e(url('customers/view', ['id' => (int)$r['customer_id']])) ?>"><?= e($r['invoice_name'] ?: '—') ?></a><?php else: ?>—<?php endif; ?></td>
        <td><?= nl2br(e($r['alasan'])) ?></td>
        <td class="nowrap"><?= e(Util::fmtDate(substr((string)$r['created_at'], 0, 10))) ?><?= empty($r['dibaca_at']) ? ' <span class="badge b-merah">baru</span>' : '' ?></td>
        <td class="aksi"><?php if (empty($r['dibaca_at'])): ?><form method="post" action="<?= e(url('ulasan/baca')) ?>" style="display:inline"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tipe" value="rekom"><input type="hidden" name="tab" value="rekom"><button class="btn sm ghost" type="submit">✓ Dibaca</button></form><?php endif; ?></td>
      </tr><?php endforeach; ?></tbody></table></div></div></div>
  <?php endforeach; endif; ?>
<?php else: ?>
  <div class="btn-group" style="margin:0 0 12px"><span class="muted" style="align-self:center;font-size:.85rem">Jenis:</span>
    <a class="btn sm <?= $jenis === '' ? '' : 'ghost' ?>" href="<?= e($q(['jenis' => ''])) ?>">Semua</a>
    <?php foreach (Ulasan::JENIS as $k => $l): ?><a class="btn sm <?= $jenis === $k ? '' : 'ghost' ?>" href="<?= e($q(['jenis' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?></div>
  <?php if (!$rows): ?><div class="card"><div class="empty"><div class="big">💬</div><p>Belum ada masukan pada filter ini.</p></div></div>
  <?php else: foreach ($rows as $r): $samar = $r['identitas'] === 'samar'; $baru = empty($r['dibaca_at']); ?>
  <article class="card" style="margin-bottom:12px;<?= (int)$r['tampil'] === 1 ? 'border:1.5px solid #86D3A6' : '' ?>"><div class="bd">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:6px">
      <span class="badge b-<?= ['ulasan' => 'ungu', 'kritik' => 'merah', 'saran' => 'biru'][$r['jenis']] ?? 'abu' ?>"><?= e(Ulasan::JENIS[$r['jenis']] ?? $r['jenis']) ?></span>
      <?php if ((int)$r['rating'] > 0): ?><span style="color:#F5A623;letter-spacing:1px"><?= $stars((int)$r['rating']) ?></span><?php endif; ?>
      <?php if ($baru): ?><span class="badge b-merah">baru</span><?php endif; ?>
      <?php if ((int)$r['tampil'] === 1): ?><span class="badge b-hijau">tampil di website</span><?php endif; ?>
      <span class="muted" style="font-size:.82rem;margin-left:auto"><?= e(Util::fmtDateTime($r['created_at'])) ?></span></div>
    <p style="margin:6px 0 10px;line-height:1.55;white-space:pre-line"><?= e($r['isi']) ?></p>
    <div class="muted" style="font-size:.86rem;margin-bottom:10px">
      Pengirim: <b><?= $r['customer_id'] ? '<a href="' . e(url('customers/view', ['id' => (int)$r['customer_id']])) . '">' . e($r['invoice_name'] ?: '—') . '</a>' : '—' ?></b>
      <?= $r['trip_name'] ? ' · ' . e($r['trip_name']) : '' ?>
      · Di website: <b>“<?= e($r['nama_tampil']) ?>”</b><?= $samar ? ' <span class="badge b-kuning" title="Customer memilih nama disamarkan di website. Admin tetap bisa melihat pengirimnya.">🔒 anonim di website</span>' : '' ?></div>
    <div class="btn-group">
      <form method="post" action="<?= e(url('ulasan/atur')) ?>" style="display:inline"><?= Util::csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="jenis" value="<?= e($jenis) ?>">
        <?php if ((int)$r['tampil'] === 1): ?><input type="hidden" name="tampil" value="0"><button class="btn sm ghost" type="submit">Sembunyikan dari website</button>
        <?php else: ?><input type="hidden" name="tampil" value="1"><button class="btn sm ok" type="submit">✓ Tampilkan di website</button><?php endif; ?></form>
      <?php if ($baru): ?><form method="post" action="<?= e(url('ulasan/baca')) ?>" style="display:inline"><?= Util::csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="jenis" value="<?= e($jenis) ?>"><button class="btn sm ghost" type="submit">✓ Sudah dibaca</button></form><?php endif; ?>
      <?php if (Util::phoneValid($r['wa'] ?? '')): $pesan = WaTpl::isi('ulasan', ['{nama}' => (string)$r['invoice_name']]); ?>
        <a class="btn sm ghost" target="_blank" rel="noopener noreferrer" href="<?= e(Util::waLink($r['wa'], $pesan)) ?>"<?= Util::waAttr($pesan, (string)$r['invoice_name']) ?>>💬 Terima kasih via WA</a><?php endif; ?>
    </div>
  </div></article>
  <?php endforeach; endif; ?>
<?php endif; ?>
