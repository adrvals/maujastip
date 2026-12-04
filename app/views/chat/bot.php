<?php
/** v30 #3: Balasan otomatis MinJi — daftar aturan kata kunci, ubah, nyalakan/matikan, uji kalimat. */
$nm = Chat::nama();
?>
<div class="page-head"><h1>🤖 Balasan otomatis</h1><a class="btn ghost" href="<?= e(url('chat/pengaturan')) ?>">← Pengaturan chat</a></div>
<div class="alert alert-info">Customer mengetik kata kunci → <b><?= e($nm) ?> 🤖</b> langsung menjawab (walau admin online), berlabel "🤖 Balasan otomatis" dan mengutip pesannya.
  Pesan tetap <b>belum dibaca</b> di admin (email 10 menit tetap jalan) — admin bisa membalas atau ketuk <b>✓ Beres</b>.
  Tidak menjawab "Tanya soal pesanan" / komplain. Satu aturan menjawab customer yang sama paling sering tiap <?= ChatBot::jedaJam() ?> jam.
  <?= Settings::bool('chat_bot_aktif', true) ? '' : '<br><b>⚠️ Balasan otomatis sedang DIMATIKAN</b> di Pengaturan chat.' ?></div>

<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="uji">
  <div class="bd" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div class="field" style="flex:1 1 280px;margin:0"><label>Coba kalimat customer</label><input name="teks" value="<?= e($uji['teks'] ?? '') ?>" placeholder="mis. kak resi paketku berapa ya?"></div>
    <button class="btn ghost" type="submit">Uji</button>
  </div>
  <?php if ($uji): ?><div class="bd" style="padding-top:0"><?= $uji['aturan'] ? '✅ Cocok dengan aturan <b>' . e($uji['aturan']['judul']) . '</b> (' . e(ChatBot::JENIS[$uji['aturan']['jenis']] ?? '') . ')' . ((int)$uji['aturan']['aktif'] ? '' : ' — tetapi aturan ini sedang mati') : '— Tidak ada aturan yang cocok. Pesan ini menunggu balasan admin.' ?></div><?php endif; ?>
</form>

<?php foreach (array_merge($aturan, [null]) as $r): $baru = $r === null; $id = $baru ? 0 : (int)$r['id']; ?>
  <form method="post" class="card" id="b<?= $id ?>"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="simpan">
    <div class="hd"><b><?= $baru ? '+ Aturan baru' : e($r['judul']) ?></b>
      <?php if (!$baru): ?><span class="badge <?= (int)$r['aktif'] ? 'b-hijau' : 'b-abu' ?>"><?= (int)$r['aktif'] ? 'Nyala' : 'Mati' ?></span>
        <span class="muted kecil">dipakai <?= (int)$r['dipakai'] ?>×<?= $r['dipakai_at'] ? ' · terakhir ' . e(Util::fmtDateTime((string)$r['dipakai_at'])) : '' ?></span><?php endif; ?></div>
    <div class="bd">
      <div class="grid g3">
        <div class="field"><label>Judul</label><input name="judul" maxlength="100" value="<?= e($r['judul'] ?? '') ?>" <?= $baru ? '' : 'required' ?>></div>
        <div class="field"><label>Jenis jawaban</label><select name="jenis"><?php foreach (ChatBot::JENIS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($r['jenis'] ?? 'teks') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>Urutan (kecil = dicek dulu)</label><input type="number" name="sort" value="<?= (int)($r['sort'] ?? 100) ?>"></div>
      </div>
      <div class="field"><label>Kata kunci (pisahkan koma) — cocok bila kata/frasa utuh ada di pesan</label><textarea name="kata" rows="2" maxlength="2000"><?= e($r['kata'] ?? '') ?></textarea></div>
      <div class="field"><label>Jawaban <?= ($r['jenis'] ?? 'teks') === 'teks' ? '' : '(kalimat pembuka — data terbaru ditambahkan otomatis)' ?></label><textarea name="jawaban" rows="3" maxlength="2000"><?= e($r['jawaban'] ?? '') ?></textarea>
        <div class="hint">Bisa memakai {nama} {rekening} {trip} {jadwal} {bisnis} {minji}.</div></div>
      <label class="chk"><input type="checkbox" name="aktif" value="1" <?= $baru || (int)$r['aktif'] ? 'checked' : '' ?>> Nyala</label>
    </div>
    <div class="ft" style="display:flex;gap:12px;flex-wrap:wrap"><button class="btn" type="submit"><?= $baru ? 'Tambah aturan' : 'Simpan' ?></button>
      <?php if (!$baru): ?><button class="btn ghost danger-garis" type="submit" name="aksi" value="hapus" formnovalidate data-confirm="Hapus aturan &quot;<?= e($r['judul']) ?>&quot;?" style="margin-left:auto">Hapus</button><?php endif; ?></div>
  </form>
<?php endforeach; ?>
