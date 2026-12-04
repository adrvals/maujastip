<?php
/** Ulasan & rekomendasi trip (v1.7.7). $c, $mode ('form'|'cek'), $isi, $riwayat, $rekomendasi, $rekom */
$cid = (int)$c['id'];
$ik3d = fn(string $ik, string $bg, string $fg) => '<span class="ik3d" style="background:radial-gradient(circle at 35% 30%,#fff,' . $bg . ' 70%);color:' . $fg . '">' . Jr::ikon($ik) . '</span>';
$aksiUrl = url('portal/ulasan');
$namaTampil = Ulasan::namaPendek((string)$c['invoice_name']);
?>
<section class="phero"><div class="w"><div>
  <a class="kembali" href="<?= e(url('portal/akun', ['cid' => $cid])) ?>"><?= Jr::ikon('kembali') ?> Akun saya</a>
  <h1>Ulasan &amp; rekomendasi</h1>
  <p class="muted" style="margin:0">Ceritakan pengalamanmu, atau beri tahu kami negara mana yang seru untuk trip berikutnya. Kritik dan saran kami terima semua 🩵</p></div>
  <div class="kjwrap" aria-hidden="true"><?= Kenji::gambar('jempol', 180, '', true) ?></div></div></section>

<div class="w"><div class="akun-grid ulasan-grid">

<?php if ($mode === 'cek'): ?>
  <div class="kartu akun ul-cek" style="grid-column:1/-1">
    <div class="kop"><?= $ik3d('tameng', '#EFEAFF', '#7A5BE0') ?><div><h3>Baca dulu sebelum dikirim</h3><p class="muted">Satu langkah lagi. Pastikan kamu nyaman dengan hal-hal berikut:</p></div></div>
    <ul class="ul-pemberitahuan">
      <li>Pesanmu <b>masuk ke admin lebih dulu</b>. Kami yang memilih mana yang tampil di halaman utama website, jadi tidak semua tulisan otomatis tampil.</li>
      <?php if ($isi['identitas'] === 'samar'): ?>
      <li>Kalau tampil, kamu ditulis sebagai <b>“Anonim”</b>, namamu tidak muncul di website.</li>
      <li><b>Admin tetap bisa melihat siapa pengirimnya</b>, hanya untuk evaluasi dan tidak dibagikan ke siapa pun. Kami tidak akan memperlakukanmu berbeda karena kritik atau sarannya.</li>
      <?php else: ?>
      <li>Kalau tampil, namamu muncul sebagai <b>“<?= e($namaTampil) ?>”</b>.</li>
      <?php endif; ?>
      <li>Kami tidak mengubah isi tulisanmu. Kalau tidak dipilih untuk tampil, tulisanmu tetap kami baca dan jadi bahan evaluasi.</li>
    </ul>
    <div class="ul-ringkas">
      <div><small><?= e(Ulasan::JENIS[$isi['jenis']]) ?><?= $isi['rating'] > 0 ? ' · ' . str_repeat('★', (int)$isi['rating']) . str_repeat('☆', 5 - (int)$isi['rating']) : '' ?> · <?= e(Ulasan::IDENTITAS[$isi['identitas']]) ?></small></div>
      <q><?= nl2br(e($isi['isi'])) ?></q>
    </div>
    <form method="post" action="<?= e($aksiUrl) ?>" class="ul-aksi">
      <?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="ulasan_kirim">
      <input type="hidden" name="jenis" value="<?= e($isi['jenis']) ?>"><input type="hidden" name="identitas" value="<?= e($isi['identitas']) ?>">
      <input type="hidden" name="rating" value="<?= (int)$isi['rating'] ?>"><input type="hidden" name="isi" value="<?= e($isi['isi']) ?>">
      <button class="btn u" type="submit">Ya, kirim sekarang <?= Jr::ikon('panah') ?></button>
      <button class="btn p" type="submit" name="aksi" value="ulasan_ubah" formaction="<?= e($aksiUrl) ?>">← Ubah lagi</button>
    </form>
  </div>

<?php else: ?>
  <div class="kartu akun" id="ulasan">
    <div class="kop"><?= $ik3d('centang', '#FFF1D6', '#E0A030') ?><div><h3>Tulis ulasan, kritik, atau saran</h3><p class="muted">Semua masukan masuk ke admin dan kami baca. Sebelum dikirim akan ada ringkasan untuk kamu cek.</p></div></div>
    <form class="form" method="post" action="<?= e($aksiUrl) ?>">
      <?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="ulasan">
      <div class="p2"><label>Jenis</label>
        <div class="ul-pilihan"><?php foreach (Ulasan::JENIS as $k => $l): ?>
          <label class="pil"><input type="radio" name="jenis" value="<?= e($k) ?>" <?= $isi['jenis'] === $k ? 'checked' : '' ?>><span><?= e($l) ?></span></label><?php endforeach; ?></div></div>
      <div class="p2"><label>Bintang <em>(untuk ulasan)</em></label>
        <div class="ul-bintang" role="radiogroup" aria-label="Bintang"><?php for ($b = 5; $b >= 1; $b--): ?>
          <input type="radio" id="bt<?= $b ?>" name="rating" value="<?= $b ?>" <?= (int)$isi['rating'] === $b ? 'checked' : '' ?>><label for="bt<?= $b ?>" title="<?= $b ?> bintang">★</label><?php endfor; ?></div></div>
      <div class="p2"><label for="ul-isi">Tulisanmu</label>
        <textarea id="ul-isi" name="isi" rows="5" required minlength="<?= Ulasan::MIN ?>" maxlength="<?= Ulasan::MAKS ?>" placeholder="Ceritakan pengalamanmu belanja bareng kami, atau apa yang bisa kami perbaiki…"><?= e($isi['isi']) ?></textarea></div>
      <div class="p2"><label>Tampil sebagai</label>
        <div class="ul-pilihan ul-kolom">
          <label class="pil"><input type="radio" name="identitas" value="nama" <?= $isi['identitas'] === 'nama' ? 'checked' : '' ?>><span><b><?= e($namaTampil) ?></b><small>Namamu muncul bila tulisanmu kami tampilkan.</small></span></label>
          <label class="pil"><input type="radio" name="identitas" value="samar" <?= $isi['identitas'] === 'samar' ? 'checked' : '' ?>><span><b>Anonim</b><small>Namamu tidak muncul di website. <u>Admin tetap bisa melihat pengirimnya</u>, hanya untuk evaluasi.</small></span></label>
        </div></div>
      <p class="muted kecil" style="margin:0">Kami yang memilih tulisan mana yang tampil di halaman utama. Kritik dan saran tetap kami baca walau tidak tampil.</p>
      <button class="btn u" type="submit">Lanjut <?= Jr::ikon('panah') ?></button>
    </form>
  </div>

  <div class="kartu akun" id="rekom">
    <div class="kop"><?= $ik3d('koper', '#E1F0FF', '#3B82D6') ?><div><h3>Rekomendasi trip berikutnya</h3><p class="muted">Mau kami belanja ke mana setelah trip yang berjalan sekarang? Cukup isi negara dan alasan singkatnya.</p></div></div>
    <form class="form" method="post" action="<?= e($aksiUrl) ?>">
      <?= Util::csrfField() ?><input type="hidden" name="cid" value="<?= $cid ?>"><input type="hidden" name="aksi" value="rekom">
      <div><label for="rk-negara">Negara</label><input id="rk-negara" type="text" name="negara" required maxlength="100" value="<?= e($rekom['negara']) ?>" placeholder="mis. Korea Selatan"></div>
      <div class="p2"><label for="rk-alasan">Alasan singkat</label><textarea id="rk-alasan" name="alasan" rows="3" required minlength="5" maxlength="300" placeholder="mis. lagi viral skincare-nya, atau barang yang aku cari murah di sana"><?= e($rekom['alasan']) ?></textarea></div>
      <p class="muted kecil" style="margin:0">Rekomendasi hanya dibaca admin untuk bahan merencanakan trip (tidak tampil di website). Admin dapat melihat siapa pengirimnya.</p>
      <button class="btn p" type="submit"><?= Jr::ikon('kirim') ?> Kirim rekomendasi</button>
    </form>
    <?php if ($rekomendasi): ?><ul class="daftar-req" style="margin-top:12px">
      <?php foreach ($rekomendasi as $r): ?><li><span><b><?= e($r['negara']) ?></b><small><?= e($r['alasan']) ?> · <?= e(Util::fmtDate(substr((string)$r['created_at'], 0, 10))) ?></small></span><span class="st BUKA">Terkirim</span></li><?php endforeach; ?>
    </ul><?php endif; ?>
  </div>

  <?php if ($riwayat): ?>
  <div class="kartu akun" style="grid-column:1/-1">
    <div class="kop"><?= $ik3d('tas', '#EDEBFF', '#6C63D9') ?><div><h3>Kiriman kamu</h3><p class="muted">Terima kasih sudah menulis!</p></div></div>
    <ul class="daftar-req">
      <?php foreach ($riwayat as $r): ?>
      <li><span><b><?= e(Ulasan::JENIS[$r['jenis']] ?? $r['jenis']) ?><?= (int)$r['rating'] > 0 ? ' · ' . str_repeat('★', (int)$r['rating']) : '' ?></b>
        <small><?= e(mb_strimwidth((string)$r['isi'], 0, 140, '…')) ?> · <?= e(Util::fmtDate(substr((string)$r['created_at'], 0, 10))) ?> · <?= $r['identitas'] === 'samar' ? 'Anonim' : 'pakai nama' ?></small></span>
        <span class="st <?= (int)$r['tampil'] === 1 ? 'BUKA' : 'PENUH' ?>"><?= (int)$r['tampil'] === 1 ? 'Tampil di website 🎉' : 'Sudah kami terima' ?></span></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
<?php endif; ?>

</div></div>
<div style="height:30px"></div>
