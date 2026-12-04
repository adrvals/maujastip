<?php View::partial('konten/_tab', ['hal' => 'index', 'grup' => '']); $r = $ringkas; ?>
<div class="grid g4" style="margin-bottom:16px">
  <a class="stat" href="<?= e(url('konten/teks', ['g' => 'tentang'])) ?>"><div class="lbl">Total customer (tampil di website)</div><div class="val"><?= number_format($r['customer'], 0, ',', '.') ?><?= e(Konten::t('web_stat_akhiran')) ?></div>
    <div class="sub"><?= Konten::t('web_stat_angka') === '' ? 'otomatis dari data' : 'diisi manual · data asli ' . number_format($r['customer_nyata'], 0, ',', '.') ?></div></a>
  <a class="stat good" href="<?= e(url('konten/trip')) ?>"><div class="lbl">Trip aktif (BUKA)</div><div class="val"><?= (int)$r['trip_aktif'] ?></div><div class="sub">tampil di halaman depan</div></a>
  <a class="stat <?= $r['request_baru'] ? 'warn' : '' ?>" href="<?= e(url('requests')) ?>"><div class="lbl">Total request</div><div class="val"><?= (int)$r['request'] ?></div><div class="sub"><?= (int)$r['request_baru'] ?> belum ditindaklanjuti</div></a>
  <a class="stat" href="<?= e(url('konten/testi')) ?>"><div class="lbl">Testimoni tampil</div><div class="val"><?= (int)$r['testimoni'] ?></div><div class="sub"><?= (int)$r['faq'] ?> FAQ aktif</div></a>
</div>
<div class="grid g2">
  <div class="card"><div class="hd"><h3>Ubah isi website</h3></div><div class="bd konten-pintas">
    <?php foreach (Konten::skema() as $g => $s): ?><a href="<?= e(url('konten/teks', ['g' => $g])) ?>"><?= e($s['judul']) ?> <span>→</span></a><?php endforeach; ?>
    <a href="<?= e(url('konten/trip')) ?>">Daftar trip <span>→</span></a><a href="<?= e(url('konten/testi')) ?>">Testimoni <span>→</span></a><a href="<?= e(url('konten/faq')) ?>">FAQ <span>→</span></a>
  </div></div>
  <div class="card"><div class="hd"><h3>🔒 Kunci desain</h3></div><div class="bd">
    <p class="muted kecil" style="margin-top:0">Yang bisa diubah di sini hanya <b>isi</b>. Tampilan berikut terkunci supaya website tetap rapi:</p>
    <div class="kunci-grid"><?php foreach (['Maskot', 'Ilustrasi', 'Layout halaman', 'Palet warna', 'Desain ikon', 'Animasi', 'Jenis huruf', 'Bentuk kartu'] as $x): ?><span>🔒 <?= e($x) ?></span><?php endforeach; ?></div>
    <p class="muted kecil">Data konten juga tersedia sebagai JSON di <a href="<?= e(url('api/konten')) ?>" target="_blank"><code>?r=api/konten</code></a> — siap dipakai aplikasi lain (Next.js, Laravel, aplikasi HP) nanti.</p>
  </div></div>
</div>
