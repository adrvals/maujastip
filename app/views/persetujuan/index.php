<?php
/** v30 #17: Persetujuan — tab Menunggu / Riwayat (Owner), Pengajuanku (semua admin), Aturan (Owner). */
$fmtNilai = function ($v): string {
    if (is_bool($v)) return $v ? 'ya' : 'tidak';
    if (is_array($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
    return (string)$v;
};
$n = Persetujuan::jumlahMenunggu();
?>
<div class="page-head"><h1>Persetujuan</h1>
  <span class="muted kecil">Aksi bernilai / berisiko dari admin menunggu keputusan Owner. Data asli <b>tidak berubah</b> sampai disetujui. Otomatis kedaluwarsa setelah <?= Persetujuan::HARI_KEDALUWARSA ?> hari.</span></div>
<div class="tabs">
  <?php if ($owner): ?>
    <a href="<?= e(url('persetujuan', ['tab' => 'menunggu'])) ?>" class="<?= $tab === 'menunggu' ? 'active' : '' ?>">⏳ Menunggu<?= $n ? ' (' . $n . ')' : '' ?></a>
    <a href="<?= e(url('persetujuan', ['tab' => 'riwayat'])) ?>" class="<?= $tab === 'riwayat' ? 'active' : '' ?>">Riwayat</a>
  <?php endif; ?>
  <a href="<?= e(url('persetujuan', ['tab' => 'saya'])) ?>" class="<?= $tab === 'saya' ? 'active' : '' ?>">Pengajuanku</a>
  <?php if ($owner): ?><a href="<?= e(url('persetujuan', ['tab' => 'aturan'])) ?>" class="<?= $tab === 'aturan' ? 'active' : '' ?>">⚙ Aturan</a><?php endif; ?>
</div>

<?php if ($tab === 'aturan'): ?>
  <div class="card"><div class="hd"><h3>Batas nominal</h3></div>
    <form method="post" action="<?= e(url('persetujuan/aturan')) ?>" class="bd"><?= Util::csrfField() ?>
      <div class="grid g2" style="max-width:640px">
        <div class="field"><label>Diskon admin per invoice perlu persetujuan bila lebih dari (Rp)</label><input name="diskon" inputmode="numeric" value="<?= (int)Persetujuan::batasDiskon() ?>" data-angka></div>
        <div class="field"><label>Pengeluaran perlu persetujuan bila lebih dari (Rp)</label><input name="pengeluaran" inputmode="numeric" value="<?= (int)Persetujuan::batasPengeluaran() ?>" data-angka></div>
      </div>
      <button class="btn" type="submit">Simpan batas</button>
    </form></div>
  <div class="card"><div class="hd"><h3>Siapa boleh apa</h3></div><div class="bd">
    <p class="muted" style="margin-top:0">Atur per admin di <a href="<?= e(url('users')) ?>">Akun Admin</a> › ubah admin › bagian <b>Aturan persetujuan</b> — tiap aksi bisa <b>Dilarang</b>, <b>Perlu persetujuan</b> (bawaan), atau <b>Langsung boleh</b>. Owner selalu langsung boleh.</p>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Aksi yang perlu persetujuan</th><th>Keterangan</th></tr></thead><tbody>
      <?php foreach (Persetujuan::AKSI as $k => [$l, $ket]): ?><tr><td><b><?= e($l) ?></b></td><td class="muted"><?= e($ket) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <h4 style="margin:18px 0 6px">Khusus Owner (admin lain tidak bisa sama sekali)</h4>
    <p class="muted" style="margin:0">Rekening &amp; QRIS · akun admin &amp; hak akses · backup, keamanan, HTTPS &amp; kode login · ekspor data customer.</p>
    <h4 style="margin:18px 0 6px">Bebas tetapi tetap tercatat di Audit Log</h4>
    <p class="muted" style="margin:0">Kerja harian: Tulis cepat, packing, centang belanja, cocokkan mutasi otomatis, menyetujui bukti bayar yang nominalnya persis, chat, kirim invoice, resi, follow up.</p>
  </div></div>
<?php else: ?>
  <?php if (!$rows): ?>
    <div class="card"><div class="bd"><div class="empty"><div class="big">✅</div><p><?= $tab === 'menunggu' ? 'Tidak ada pengajuan yang menunggu. Semua beres 🎉' : 'Belum ada pengajuan.' ?></p></div></div></div>
  <?php endif; ?>
  <?php foreach ($rows as $p):
      $seb = json_decode((string)$p['sebelum'], true); $ses = json_decode((string)$p['sesudah'], true);
      $kunci = array_values(array_unique(array_merge(is_array($seb) ? array_keys($seb) : [], is_array($ses) ? array_keys($ses) : [])));
      $ubahBoleh = Persetujuan::AKSI[$p['aksi']][2] ?? [];
      $post = json_decode((string)$p['post'], true) ?: [];
      $sisa = max(0, (int)strtotime((string)$p['expires_at']) - time());
      $menunggu = $p['status'] === 'menunggu'; ?>
    <div class="card setuju-kartu<?= (int)$p['id'] === $fokus ? ' fokus' : '' ?>" id="p<?= (int)$p['id'] ?>">
      <div class="hd"><b>#<?= (int)$p['id'] ?> · <?= e($p['judul']) ?></b>
        <span class="badge <?= $menunggu ? 'b-kuning' : ($p['status'] === 'disetujui' ? 'b-hijau' : ($p['status'] === 'ditolak' || $p['status'] === 'gagal' ? 'b-merah' : 'b-abu')) ?>"><?= e(Persetujuan::STATUS[$p['status']] ?? $p['status']) ?></span>
        <?php if ((float)$p['nominal'] > 0): ?><span class="setuju-nominal"><?= rp($p['nominal']) ?></span><?php endif; ?></div>
      <div class="bd">
        <div class="setuju-meta">Diajukan <b><?= e($p['diajukan_nama']) ?></b> · <?= e(Util::fmtDateTime((string)$p['created_at'])) ?>
          <?php if ($menunggu): ?> · kedaluwarsa dalam <?= $sisa >= 86400 ? floor($sisa / 86400) . ' hari ' : '' ?><?= floor(($sisa % 86400) / 3600) ?> jam<?php endif; ?>
          <?php if ((int)$p['customer_id']): ?> · <a href="<?= e(url('customers/view', ['id' => (int)$p['customer_id']])) ?>">customer</a><?php endif; ?>
          <?php if ((int)$p['invoice_id']): ?> · <a href="<?= e(url('invoices/view', ['id' => (int)$p['invoice_id']])) ?>">invoice</a><?php endif; ?></div>
        <?php if (trim((string)$p['ringkasan']) !== ''): ?><p class="setuju-ringkas"><?= nl2br(e($p['ringkasan'])) ?></p><?php endif; ?>
        <?php if (trim((string)$p['alasan']) !== ''): ?><p class="setuju-alasan">💬 Alasan: <?= nl2br(e($p['alasan'])) ?></p><?php endif; ?>
        <?php if ($kunci): ?>
          <div class="tbl-wrap"><table class="tbl setuju-banding"><thead><tr><th></th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody>
            <?php foreach ($kunci as $k): $a = $seb[$k] ?? ''; $b = $ses[$k] ?? ''; ?>
              <tr class="<?= $fmtNilai($a) !== $fmtNilai($b) ? 'beda' : '' ?>"><td><?= e(str_replace('_', ' ', (string)$k)) ?></td><td><?= e($fmtNilai($a)) ?></td><td><b><?= e($fmtNilai($b)) ?></b></td></tr>
            <?php endforeach; ?>
          </tbody></table></div>
        <?php endif; ?>
        <?php if (!$menunggu): ?>
          <p class="muted kecil" style="margin:8px 0 0"><?= $p['diputus_nama'] ? 'Diputus ' . e($p['diputus_nama']) . ' · ' . e(Util::fmtDateTime((string)$p['diputus_at'])) : '' ?>
            <?= trim((string)$p['catatan']) !== '' ? '<br>Catatan: ' . e($p['catatan']) : '' ?><?= trim((string)$p['hasil']) !== '' ? '<br>Hasil: ' . e($p['hasil']) : '' ?></p>
        <?php endif; ?>
      </div>
      <?php if ($menunggu && $owner): ?>
        <div class="ft setuju-aksi">
          <form method="post" action="<?= e(url('persetujuan/setujui')) ?>" class="setuju-ya"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button class="btn ok" type="submit" <?= (float)$p['nominal'] > 0 ? 'data-tahan="1" title="Tahan 1 detik untuk menyetujui"' : '' ?>>✓ Setujui<?= (float)$p['nominal'] > 0 ? ' <small>(tahan)</small>' : '' ?></button></form>
          <?php if ($ubahBoleh): ?>
            <details class="setuju-ubah"><summary class="btn ghost">✎ Ubah &amp; setujui</summary>
              <form method="post" action="<?= e(url('persetujuan/setujui')) ?>"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <?php foreach ($ubahBoleh as $k => $label): ?>
                  <div class="field"><label><?= e($label) ?></label><input name="ubah[<?= e($k) ?>]" value="<?= e(is_scalar($post[$k] ?? null) ? (string)$post[$k] : '') ?>"></div>
                <?php endforeach; ?>
                <div class="field"><label>Catatan (opsional)</label><input name="catatan" maxlength="300"></div>
                <button class="btn ok" type="submit" data-tahan="1">✓ Simpan perubahan &amp; setujui <small>(tahan)</small></button>
              </form></details>
          <?php endif; ?>
          <details class="setuju-tolak"><summary class="btn ghost danger-garis">✕ Tolak…</summary>
            <form method="post" action="<?= e(url('persetujuan/tolak')) ?>"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <div class="field"><label>Alasan penolakan (dibaca admin yang mengajukan)</label><input name="catatan" required maxlength="300"></div>
              <button class="btn danger" type="submit">Tolak pengajuan</button></form></details>
        </div>
      <?php elseif ($menunggu && (int)$p['diajukan_uid'] === (int)Auth::id()): ?>
        <div class="ft"><form method="post" action="<?= e(url('persetujuan/batal')) ?>"><?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
          <button class="btn ghost sm" type="submit">Batalkan pengajuan</button></form></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
