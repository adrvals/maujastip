<?php
/** v29: Pengaturan chat — saklar darurat, status, jam operasional per hari, libur, balasan cepat, batas proses. */
$mode = Settings::get('chat_mode', 'jadwal');
$tpl = $templat; while (count($tpl) < 8) $tpl[] = ['', ''];
?>
<div class="page-head"><h1>Pengaturan chat</h1><a class="btn ghost" href="<?= e(url('chat')) ?>">← Kembali ke chat</a>
  <a class="btn ghost" href="<?= e(url('chat/bot')) ?>">🤖 Balasan otomatis</a><a class="btn ghost" href="<?= e(url('chat/pengumuman')) ?>">📢 Pengumuman</a><a class="btn primary" href="<?= e(url('blast')) ?>">📣 Blast WA &amp; Email</a></div>
<form method="post" class="card" enctype="multipart/form-data"><?= Util::csrfField() ?>
  <div class="bd">
    <h3>Identitas chat (dilihat customer)</h3>
    <div class="grid g3" style="align-items:end">
      <div class="field"><label>Nama</label><input name="chat_nama" maxlength="30" value="<?= e(Chat::nama()) ?>" required>
        <div class="hint">Customer melihat semua admin sebagai <b><?= e(Chat::nama()) ?></b> (nama admin asli tidak pernah tampil ke customer). Tombol chat: "<?= e(Chat::judulTombol()) ?>".</div></div>
      <div class="field"><label>Foto profil</label><input type="file" name="chat_foto" accept="image/*">
        <div class="hint">Kosong = memakai logo toko.</div></div>
      <div class="field"><?php if (Chat::foto()): ?><img src="<?= e(Chat::foto()) ?>" alt="" style="width:56px;height:56px;border-radius:50%;object-fit:cover;vertical-align:middle">
        <?php if (Settings::get('chat_foto') !== ''): ?><label class="chk" style="display:inline-flex;margin-left:8px"><input type="checkbox" name="hapus_foto" value="1"> pakai logo</label><?php endif; ?><?php endif; ?></div>
    </div>

    <h3 style="margin-top:18px">Balasan otomatis (kata kunci)</h3>
    <label class="chk"><input type="checkbox" name="bot_aktif" value="1" <?= Settings::bool('chat_bot_aktif', true) ? 'checked' : '' ?>> <b>Nyalakan balasan otomatis</b> — langsung menjawab walau admin online; pesan tetap tercatat belum dibaca &amp; email 10 menit tetap jalan</label>
    <div class="field" style="max-width:360px;margin-top:8px"><label>Satu aturan menjawab customer yang sama paling sering tiap … jam</label><input type="number" name="bot_jeda" min="1" max="24" value="<?= ChatBot::jedaJam() ?>"></div>
    <p class="muted kecil" style="margin:0">Atur kata kunci &amp; jawabannya di <a href="<?= e(url('chat/bot')) ?>">🤖 Balasan otomatis</a>.</p>

    <h3 style="margin-top:18px">Pengingat tagihan otomatis</h3>
    <label class="chk"><input type="checkbox" name="ingat_aktif" value="1" <?= Settings::bool('ingat_aktif', false) ? 'checked' : '' ?>> <b>Ingatkan lewat chat</b> invoice yang belum lunas (berhenti sendiri saat lunas, tercatat di "Ditagih", hanya jam 09.00–20.00)</label>
    <div class="grid g2" style="margin-top:8px">
      <div class="field"><label>Hari setelah invoice dikirim (pisahkan koma)</label><input name="ingat_hari" value="<?= e(implode(',', Pengingat::hari())) ?>" placeholder="3,7"></div>
      <div class="field"><label>Pesan ({nama} {no_invoice} {sisa} {total} {minji})</label><textarea name="ingat_teks" rows="2" maxlength="600"><?= e(Pengingat::templat()) ?></textarea></div>
    </div>

    <h3 style="margin-top:18px">Kabar request lewat chat</h3>
    <p class="muted kecil" style="margin:0 0 8px">Dipakai tombol "💬 Follow up via chat" dan kabar otomatis saat status request diubah. {nama} {barang} {qty} {harga} {no_invoice} {catatan} {minji}</p>
    <div class="grid g2">
      <?php foreach (RequestRepo::TPL_CHAT as $k => [$label, $bawaan]): ?>
        <div class="field"><label><?= e($label) ?></label><textarea name="tpl_req[<?= e($k) ?>]" rows="3" maxlength="1000"><?= e(RequestRepo::tplChat($k)) ?></textarea></div>
      <?php endforeach; ?>
    </div>

    <h3 style="margin-top:18px">Saklar &amp; status</h3>
    <label class="chk"><input type="checkbox" name="aktif" value="1" <?= Chat::aktif() ? 'checked' : '' ?>> <b>Chat aktif</b> — matikan sementara kalau sedang ada masalah (customer otomatis melihat tombol WhatsApp)</label>
    <div class="grid g3" style="margin-top:10px">
      <?php foreach (['jadwal' => ['Ikuti jadwal', 'Online/offline mengikuti jam operasional di bawah. Kalau ada admin yang sedang membuka panel, otomatis online.'],
                      'online' => ['Paksa online', 'Selalu tampil "Aktif sekarang".'],
                      'offline' => ['Paksa offline', 'Mis. sedang di bandara / belanja di luar negeri. Pesan tetap masuk. (Selama ada admin yang membuka panel / membalas, tetap tampil online.)']] as $k => [$l, $d]): ?>
        <label class="chk" style="align-items:flex-start"><input type="radio" name="mode" value="<?= e($k) ?>" <?= $mode === $k ? 'checked' : '' ?>> <span><b><?= e($l) ?></b><br><small class="muted"><?= e($d) ?></small></span></label>
      <?php endforeach; ?>
    </div>

    <h3 style="margin-top:18px">Jam operasional</h3>
    <div class="tbl-wrap"><table class="tbl" style="max-width:560px"><thead><tr><th>Hari</th><th class="mid">Buka</th><th>Dari</th><th>Sampai</th></tr></thead><tbody>
      <?php foreach (Chat::HARI as $h => $nama): $j = $jadwal[$h] ?? null; ?>
        <tr><td><b><?= e($nama) ?></b></td>
          <td class="mid"><input type="checkbox" name="hari[<?= $h ?>][buka]" value="1" <?= is_array($j) ? 'checked' : '' ?> aria-label="Buka hari <?= e($nama) ?>"></td>
          <td><input type="time" name="hari[<?= $h ?>][dari]" value="<?= e(is_array($j) ? $j[0] : '09:00') ?>"></td>
          <td><input type="time" name="hari[<?= $h ?>][sampai]" value="<?= e(is_array($j) ? $j[1] : '21:00') ?>"></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>

    <h3 style="margin-top:18px">Libur khusus</h3>
    <div class="grid g2">
      <div class="field"><label>Libur sampai tanggal (kosongkan bila tidak libur)</label><input type="date" name="libur_sampai" value="<?= e(Settings::get('chat_libur_sampai')) ?>"></div>
      <div class="field"><label>Pesan untuk customer</label><input type="text" name="libur_teks" maxlength="200" value="<?= e(Settings::get('chat_libur_teks')) ?>" placeholder="mis. Admin sedang trip Jepang, balasan mungkin lambat sampai 5 Nov"></div>
    </div>

    <h3 style="margin-top:18px">Balasan cepat (templat)</h3>
    <p class="muted" style="font-size:.84rem;margin:0 0 8px">Tampil sebagai tombol kecil di atas kolom tulis pesan. Klik = teksnya langsung masuk, tinggal kirim.</p>
    <?php foreach ($tpl as $i => [$jud, $isi]): ?>
      <div class="grid g3" style="grid-template-columns:200px 1fr;margin-bottom:6px">
        <input type="text" name="tpl_judul[<?= $i ?>]" maxlength="40" value="<?= e($jud) ?>" placeholder="Judul tombol (mis. Rekening)">
        <input type="text" name="tpl_isi[<?= $i ?>]" maxlength="1000" value="<?= e($isi) ?>" placeholder="Isi pesan">
      </div>
    <?php endforeach; ?>

    <h3 style="margin-top:18px">Pengaman hosting</h3>
    <div class="field" style="max-width:420px"><label>Jumlah proses chat "cepat" bersamaan (1–12)</label>
      <input type="number" name="slot" min="1" max="12" value="<?= (int)Settings::get('chat_slot', '4') ?>">
      <div class="hint">Bawaan 4 (aman untuk hosting bersama). Kalau lebih banyak orang chat bersamaan, sisanya otomatis memakai mode hemat (cek tiap beberapa detik) — website tetap aman.</div></div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan pengaturan chat</button></div>
</form>
