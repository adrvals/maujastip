<?php /** $s hasil Visit::ringkas(), $aktif apakah pencatatan menyala */
$rentang = [7 => '7 hari', 30 => '30 hari', 90 => '3 bulan', 183 => '6 bulan'];
$maks = max(1, (int)$s['puncak']);
$n = count($s['seri']);
$W = 760; $H = 170; $lebar = $W / max(1, $n);
$total = fn(array $rows, string $f) => max(1, array_sum(array_map(fn($r) => (int)$r[$f], $rows)));
?>
<div class="page-head"><h1>Statistik Pengunjung</h1>
  <span class="badge <?= $aktif ? 'b-hijau' : 'b-abu' ?>"><?= $aktif ? 'pencatatan menyala' : 'pencatatan dimatikan' ?></span></div>
<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem">
  Dihitung dari halaman depan dan portal customer. <b>Tanpa cookie, IP tidak disimpan</b> — hanya penanda acak yang berganti setiap hari, jadi satu orang yang datang dua hari dihitung dua kali.
  Bot, pratinjau tautan, dan kunjungan admin tidak dihitung. Data lebih dari 6 bulan dihapus otomatis.
  <?php if ($s['mulai_tercatat']): ?>Tercatat sejak <?= e(Util::fmtDate($s['mulai_tercatat'])) ?>.<?php endif; ?></p></div></div>

<div class="row" style="gap:8px;margin-bottom:12px;flex-wrap:wrap">
  <?php foreach ($rentang as $k => $l): ?><a class="btn sm <?= $s['hari'] === $k ? '' : 'ghost' ?>" href="<?= e(url('statistik', ['hari' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>

<div class="grid g4" style="margin-bottom:14px">
  <div class="card"><div class="bd"><small class="muted">Hari ini</small><div style="font-size:1.6rem;font-weight:800"><?= (int)$s['hari_ini']['orang'] ?></div><small class="muted"><?= (int)$s['hari_ini']['tayang'] ?> kali dibuka</small></div></div>
  <div class="card"><div class="bd"><small class="muted">Pengunjung (<?= e($rentang[$s['hari']]) ?>)</small><div style="font-size:1.6rem;font-weight:800"><?= number_format($s['orang'], 0, ',', '.') ?></div><small class="muted">rata-rata <?= number_format($s['orang'] / max(1, $s['hari']), 1, ',', '.') ?> per hari</small></div></div>
  <div class="card"><div class="bd"><small class="muted">Halaman dibuka</small><div style="font-size:1.6rem;font-weight:800"><?= number_format($s['tayang'], 0, ',', '.') ?></div></div></div>
  <div class="card"><div class="bd"><small class="muted">Customer yang masuk portal</small><div style="font-size:1.6rem;font-weight:800"><?= (int)$s['customer_aktif'] ?></div><small class="muted">orang berbeda</small></div></div>
</div>

<div class="card"><div class="hd"><h3>Pengunjung per hari</h3></div><div class="bd">
  <?php if ($s['orang'] === 0): ?><div class="empty"><div class="big">📈</div><p>Belum ada kunjungan tercatat pada rentang ini.</p></div><?php else: ?>
  <svg viewBox="0 0 <?= $W ?> <?= $H + 26 ?>" style="width:100%;height:auto" role="img" aria-label="Grafik pengunjung per hari">
    <?php foreach ($s['seri'] as $i => $d): $h = $d['orang'] / $maks * $H; $x = $i * $lebar; ?>
      <rect x="<?= round($x + 1, 1) ?>" y="<?= round($H - $h, 1) ?>" width="<?= max(1, round($lebar - 2, 1)) ?>" height="<?= round($h, 1) ?>" rx="2" fill="#6C63D9"><title><?= e(Util::fmtDate($d['hari'])) ?>: <?= (int)$d['orang'] ?> pengunjung</title></rect>
    <?php endforeach; ?>
    <line x1="0" y1="<?= $H ?>" x2="<?= $W ?>" y2="<?= $H ?>" stroke="#D9DCEB"/>
    <text x="0" y="<?= $H + 18 ?>" font-size="11" fill="#8A8FA8"><?= e(Util::fmtDate($s['seri'][0]['hari'])) ?></text>
    <text x="<?= $W ?>" y="<?= $H + 18 ?>" font-size="11" fill="#8A8FA8" text-anchor="end"><?= e(Util::fmtDate($s['seri'][$n - 1]['hari'])) ?></text>
    <text x="0" y="11" font-size="11" fill="#8A8FA8">tertinggi <?= (int)$s['puncak'] ?>/hari</text>
  </svg><?php endif; ?>
</div></div>

<div class="grid g3">
  <div class="card"><div class="hd"><h3>Datang dari mana</h3></div><div class="bd">
    <?php if (!$s['sumber']): ?><p class="muted">Belum ada data.</p><?php endif; $t = $total($s['sumber'], 'n'); foreach ($s['sumber'] as $r): $p = round($r['n'] / $t * 100); ?>
      <div style="margin-bottom:8px"><div class="row" style="justify-content:space-between"><span><?= e(Visit::SUMBER[$r['k']] ?? $r['k']) ?></span><b><?= (int)$r['n'] ?> <small class="muted">(<?= $p ?>%)</small></b></div>
        <div class="vc-bar"><i style="width:<?= $p ?>%"></i></div></div>
    <?php endforeach; ?>
    <div class="hint">Tips: pasang <b>?utm_source=instagram</b> (atau tiktok, whatsapp) di tautan bio / status supaya asal pengunjung terbaca jelas.</div>
  </div></div>
  <div class="card"><div class="hd"><h3>Perangkat</h3></div><div class="bd">
    <?php if (!$s['perangkat']): ?><p class="muted">Belum ada data.</p><?php endif; $t = $total($s['perangkat'], 'n'); foreach ($s['perangkat'] as $r): $p = round($r['n'] / $t * 100); ?>
      <div style="margin-bottom:8px"><div class="row" style="justify-content:space-between"><span><?= $r['k'] === 'hp' ? 'HP' : 'Komputer / tablet' ?></span><b><?= (int)$r['n'] ?> <small class="muted">(<?= $p ?>%)</small></b></div>
        <div class="vc-bar"><i style="width:<?= $p ?>%"></i></div></div>
    <?php endforeach; ?>
  </div></div>
  <div class="card"><div class="hd"><h3>Halaman</h3></div><div class="bd">
    <?php if (!$s['halaman']): ?><p class="muted">Belum ada data.</p><?php endif; foreach ($s['halaman'] as $r): ?>
      <div class="row" style="justify-content:space-between;margin-bottom:6px"><span><?= e(Visit::HALAMAN[$r['k']] ?? $r['k']) ?></span><b><?= (int)$r['tayang'] ?> <small class="muted">· <?= (int)$r['orang'] ?> orang</small></b></div>
    <?php endforeach; ?>
  </div></div>
</div>
