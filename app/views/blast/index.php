<?php
/**
 * View Pusat Blast WA & Email Manual (v31).
 * Variabel: $jenis, $sasaran, $tripId, $maks, $status, $q, $rows, $ringkas, $tpl, $trips
 */
$antiSpam = Mailer::cekAntiSpam();
$emailAktif = Mailer::aktif();
?>
<div class="page-head">
  <h1>📣 Pusat Blast: Chat Inbox, WhatsApp &amp; Email</h1>
  <span class="badge b-biru">💬 <?= (int)$ringkas['jumlah'] ?> Chat Inbox siap</span>
  <span class="badge b-hijau">📱 <?= (int)$ringkas['siap_wa'] ?> nomor WA siap</span>
  <span class="badge b-kuning">📧 <?= (int)$ringkas['siap_email'] ?> alamat Email siap</span>
  <?php if ($ringkas['sisa'] > 0): ?><span class="badge b-merah">Total Sisa <?= rp($ringkas['sisa']) ?></span><?php endif; ?>
</div>

<div class="alert alert-info" style="margin-bottom:14px">
  <b>Kendali Penuh di Tanganmu (100% Manual, Bukan Otomatis):</b> Pilih jenis informasi (Tagihan, Barang Tiba, Nomor Resi, atau Pengumuman Umum), saring penerimanya, sesuaikan isi pesannya, lalu jalankan <b>💬 Blast Chat Inbox (Messenger Web Kita)</b>, <b>📱 WA Blast Beruntun</b>, atau <b>📧 Email Blast</b> kapan pun kamu mau.
  <?php if (!$emailAktif): ?>
    <br>⚠️ <b>Pengiriman Email belum aktif.</b> Aktifkan dulu di <a href="<?= e(url('settings', ['tab' => 'email'])) ?>"><b>Pengaturan › Email &amp; Notifikasi</b></a> (disarankan pilih mode <b>Email hosting (mail() bawaan cPanel)</b>).
  <?php else: ?>
    <br>🛡️ <b>Proteksi Anti-Spam Aktif:</b> Email dikirim bertahap dengan header resmi <code>SPF/DKIM/List-Unsubscribe</code> dari <b><?= e(Mailer::dari()) ?></b>
    (SPF: <b style="color:<?= $antiSpam['spf'] ? '#1E8E5A' : '#B7791F' ?>"><?= $antiSpam['spf'] ? '✓ Hijau' : 'Perlu cek cPanel' ?></b> ·
     DKIM: <b style="color:<?= $antiSpam['dkim'] ? '#1E8E5A' : '#B7791F' ?>"><?= $antiSpam['dkim'] ? '✓ Hijau' : 'Perlu cek cPanel' ?></b>).
  <?php endif; ?>
</div>

<!-- Pilihan cepat Jenis Blast -->
<div class="btn-group" style="margin-bottom:14px;flex-wrap:wrap">
  <?php foreach (Blast::JENIS as $kj => $lj): ?>
    <a class="btn <?= $jenis === $kj ? 'primary' : 'ghost' ?>" href="<?= e(url('blast', ['jenis' => $kj, 'sasaran' => Blast::sasaranDefault($kj), 'maks' => $maks, 'status' => $status])) ?>"><?= e($lj) ?></a>
  <?php endforeach; ?>
</div>

<!-- 1. Filter Sasaran Penerima -->
<form method="get" class="card" data-noguard style="margin-bottom:16px">
  <input type="hidden" name="r" value="blast">
  <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
  <div class="hd"><h3>1️⃣ Pilih Sasaran Penerima</h3><span class="muted kecil">Trip aktif mengikuti bilah Buku Trip di atas</span></div>
  <div class="bd">
    <div class="grid g4">
      <div class="field">
        <label>Filter Sasaran</label>
        <select name="sasaran" onchange="this.form.submit()">
          <?php foreach (Blast::SASARAN as $ks => $ls): ?>
            <option value="<?= e($ks) ?>" <?= $sasaran === $ks ? 'selected' : '' ?>><?= e($ls) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if ($sasaran === 'belum_lunas'): ?>
      <div class="field">
        <label>Terbayar kurang dari (%)</label>
        <input type="number" name="maks" min="0" max="100" step="1" value="<?= (int)$maks ?>">
        <div class="hint">0 = belum bayar sama sekali · 100 = semua yang belum lunas</div>
      </div>
      <?php else: ?>
      <input type="hidden" name="maks" value="<?= (int)$maks ?>">
      <?php endif; ?>
      <div class="field">
        <label>Status Invoice</label>
        <select name="status" onchange="this.form.submit()">
          <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua (termasuk draft)</option>
          <option value="kunci" <?= $status === 'kunci' ? 'selected' : '' ?>>Hanya yang sudah dikunci</option>
        </select>
      </div>
      <div class="field">
        <label>Cari nama / invoice / WA</label>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Ketik untuk menyaring…">
      </div>
    </div>
    <div class="btn-group" style="margin-top:6px;flex-wrap:wrap">
      <button class="btn sm" type="submit">🔍 Terapkan Filter</button>
      <?php if ($sasaran === 'belum_lunas'): ?>
        <?php foreach ([[0, 'Belum bayar (0%)'], [50, 'DP < 50%'], [100, 'Semua belum lunas']] as [$n, $lbl]): ?>
          <a class="btn sm <?= (int)$maks === $n ? '' : 'ghost' ?>" href="<?= e(url('blast', ['jenis' => $jenis, 'sasaran' => 'belum_lunas', 'maks' => $n, 'status' => $status, 'q' => $q])) ?>"><?= e($lbl) ?></a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</form>

<!-- 2. Susun Pesan & Eksekusi Blast -->
<form method="post" action="<?= e(url('blast/email')) ?>" id="form-blast" data-blast-root data-catat-wa="<?= e(url('blast/wa_catat')) ?>" data-chat-satuan-url="<?= e(url('blast/chat_satuan')) ?>" data-simpan-email="<?= e(url('blast/email_simpan')) ?>" data-csrf="<?= e(Util::csrf()) ?>">
  <?= Util::csrfField() ?>
  <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
  <input type="hidden" name="sasaran" value="<?= e($sasaran) ?>">
  <input type="hidden" name="trip_id" value="<?= (int)$tripId ?>">
  <input type="hidden" name="maks" value="<?= (int)$maks ?>">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <input type="hidden" name="q" value="<?= e($q) ?>">

  <div class="card" style="margin-bottom:16px">
    <div class="hd">
      <h3>2️⃣ Atur Isi Pesan Blast (<?= e(Blast::JENIS[$jenis]) ?>)</h3>
      <span class="muted kecil">Variabel di dalam <code>{...}</code> otomatis berubah mengikuti nama &amp; angka masing-masing customer</span>
    </div>
    <div class="bd">
      <div class="grid g3">
        <div class="field">
          <label>Subjek Email (tanpa emoji berlebih agar lolos Spam)</label>
          <input type="text" name="subjek" id="blast-subjek" maxlength="180" value="<?= e($tpl['subjek']) ?>" required>
        </div>
        <div class="field">
          <label>Judul di Dalam Kotak Email</label>
          <input type="text" name="judul" id="blast-judul" maxlength="180" value="<?= e($tpl['judul']) ?>" required>
        </div>
        <div class="field">
          <label>Tulisan Tombol di Email</label>
          <input type="text" name="tombol" id="blast-tombol" maxlength="60" value="<?= e($tpl['tombol']) ?>">
        </div>
      </div>

      <div class="field" style="margin-top:8px">
        <label>Isi Pesan (Dipakai untuk 💬 Chat Inbox Web, 📱 WhatsApp &amp; 📧 Badan Email)</label>
        <textarea name="isi" id="blast-isi" rows="7" maxlength="4000" required style="font-family:inherit;line-height:1.5"><?= e($tpl['isi']) ?></textarea>
        <div class="hint" style="margin-top:6px">
          <b>Klik untuk sisipkan variabel otomatis:</b>
          <?php foreach (Blast::ISIAN as $var): ?>
            <button type="button" class="btn sm ghost" data-sisip-var="<?= e($var) ?>" style="padding:2px 7px;font-size:.76rem;margin:2px"><?= e($var) ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px solid #EEE">
        <label class="chk" style="margin:0"><input type="checkbox" name="simpan_tpl" value="1" checked> Simpan susunan teks ini sebagai templat default <b><?= e(Blast::JENIS[$jenis]) ?></b></label>
        <button type="submit" class="btn sm ghost" formaction="<?= e(url('blast/simpan_tpl')) ?>">💾 Simpan Templat Saja</button>
        <?php if (Auth::isOwner()): ?>
          <button type="submit" class="btn sm ghost" formaction="<?= e(url('blast/csv')) ?>">⬇ Unduh CSV (Nomor + Pesan Personal)</button>
        <?php endif; ?>
        <div style="margin-left:auto;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
          <input type="email" name="uji_email" value="<?= e((string)(Auth::user()['email'] ?? '')) ?>" placeholder="Email tujuan uji…" style="width:210px;padding:6px 10px;font-size:.84rem">
          <button type="submit" class="btn sm ghost" formaction="<?= e(url('blast/uji')) ?>" <?= $emailAktif ? '' : 'disabled' ?>>🧪 Kirim Email Uji Dulu</button>
        </div>
      </div>
    </div>
    <div class="ft" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;background:#F8F7FC">
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <button type="submit" class="btn primary" formaction="<?= e(url('blast/chat')) ?>" <?= $ringkas['jumlah'] > 0 ? '' : 'disabled' ?> style="background:linear-gradient(135deg,#0084FF,#5B5BD6)">
          💬 Kirim Blast ke Chat Inbox (<span data-jml-chat><?= (int)$ringkas['jumlah'] ?></span> Cust)
        </button>
        <button type="button" class="btn karang" id="btn-mulai-wa" <?= $ringkas['siap_wa'] > 0 ? '' : 'disabled' ?>>
          📱 Mulai WA Blast ke Tercentang (<span data-jml-wa><?= (int)$ringkas['siap_wa'] ?></span> WA)
        </button>
        <button type="submit" class="btn ok" formaction="<?= e(url('blast/email')) ?>" data-tahan="1" title="Tahan 1 detik untuk mengirim Email Blast" <?= ($emailAktif && $ringkas['jumlah'] > 0) ? '' : 'disabled' ?>>
          📧 Kirim Email Blast ke Tercentang (<span data-jml-email><?= (int)$ringkas['siap_email'] ?></span> Email) <small>(tahan)</small>
        </button>
      </div>
      <span class="muted kecil">Tercentang: <b data-jml-pilih><?= count($rows) ?></b> dari <?= count($rows) ?> baris</span>
    </div>
  </div>

  <!-- Panel Eksekutor Antrean WA Blast Beruntun (muncul saat tombol Mulai WA Blast diklik) -->
  <div class="card" id="panel-wa-blast" hidden style="margin-bottom:16px;border:2px solid #25D366;background:#F4FBF7">
    <div class="hd" style="border-bottom-color:#D3F2DF">
      <h3 style="color:#128C7E">📱 Mode Antrean WA Blast (Klik Beruntun 1-Ketuk)</h3>
      <button type="button" class="btn sm ghost" id="btn-tutup-wa">✕ Tutup Panel WA</button>
    </div>
    <div class="bd">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px">
        <div>
          <span class="badge b-hijau" id="wa-progres-badge">Antrean 1 / 1</span>
          <b id="wa-target-nama" style="font-size:1.05rem;margin-left:6px">-</b>
          <span class="muted mono" id="wa-target-info" style="margin-left:6px"></span>
        </div>
        <div class="muted kecil">Tips: Setiap klik tombol hijau di bawah akan membuka WhatsApp customer tersebut, mencatat riwayat kirim/tagih, lalu otomatis pindah ke urutan berikutnya.</div>
      </div>
      <textarea id="wa-pratinjau-teks" rows="5" style="width:100%;font-size:.88rem;margin-bottom:10px;background:#fff" readonly></textarea>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a href="#" target="_blank" rel="noopener noreferrer" class="btn ok" id="btn-wa-kirim-lanjut" style="font-size:.98rem;padding:10px 18px">
          💬 Buka WhatsApp &amp; Lanjut ke Berikutnya →
        </a>
        <button type="button" class="btn ghost" id="btn-wa-sebelumnya">← Sebelumnya</button>
        <button type="button" class="btn ghost" id="btn-wa-lewati">Lewati Customer Ini →</button>
      </div>
    </div>
  </div>

  <!-- 3. Tabel Daftar Penerima & Checklist Individual -->
  <div class="card">
    <div class="hd">
      <h3>3️⃣ Daftar Penerima Blast (<?= count($rows) ?>)</h3>
      <div style="display:flex;gap:8px;align-items:center">
        <button type="button" class="btn sm ghost" id="btn-pilih-semua">✓ Centang Semua</button>
        <button type="button" class="btn sm ghost" id="btn-lepas-semua">◻︎ Lepas Semua</button>
      </div>
    </div>
    <div class="bd" style="padding:0">
      <?php if (!$rows): ?>
        <div class="empty"><p>Tidak ada customer/invoice yang cocok dengan filter ini.</p></div>
      <?php else: ?>
      <div class="tbl-wrap">
        <table class="tbl" style="min-width:920px">
          <thead>
            <tr>
              <th style="width:36px" class="mid"><input type="checkbox" id="cek-master" checked aria-label="Pilih semua"></th>
              <th>Customer</th>
              <th>Invoice &amp; Trip</th>
              <th class="r">Total &amp; Sisa</th>
              <th>WhatsApp</th>
              <th style="min-width:220px">Email (Bisa Diisi Cepat)</th>
              <th>Status Blast / Tagih</th>
              <th class="aksi">Aksi Satuan</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $idx => $r):
            $nilaiJson = htmlspecialchars(json_encode(Blast::nilaiBaris($r), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
          ?>
            <tr data-blast-row="<?= e($r['row_key']) ?>"
                data-cid="<?= (int)$r['cid'] ?>"
                data-inv-id="<?= (int)$r['invoice_id'] ?>"
                data-nama="<?= e($r['invoice_name']) ?>"
                data-nomor="<?= e($r['number']) ?>"
                data-wa="<?= e($r['wa_norm']) ?>"
                data-wa-valid="<?= $r['wa_valid'] ? '1' : '0' ?>"
                data-email-valid="<?= $r['email_valid'] ? '1' : '0' ?>"
                data-nilai="<?= $nilaiJson ?>">
              <td class="mid">
                <input type="checkbox" name="pilih[]" value="<?= e($r['row_key']) ?>" class="cek-baris" checked aria-label="Pilih <?= e($r['invoice_name']) ?>">
              </td>
              <td>
                <a href="<?= e(url('customers/view', ['id' => (int)$r['cid']])) ?>"><b><?= e($r['invoice_name']) ?></b></a>
                <?php if ($r['real_name'] !== '' && strcasecmp($r['real_name'], $r['invoice_name']) !== 0): ?>
                  <br><small class="muted"><?= e($r['real_name']) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <?php if ((int)$r['invoice_id'] > 0): ?>
                  <a class="mono" href="<?= e(url('invoices/view', ['id' => (int)$r['invoice_id']])) ?>"><?= e($r['number']) ?></a>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
                <?php if ($r['trip_name'] !== '' && $r['trip_name'] !== '-'): ?>
                  <br><small class="muted"><?= e($r['trip_name']) ?></small>
                <?php endif; ?>
                <?php if ($r['resi'] !== ''): ?>
                  <br><span class="badge b-biru mono" style="font-size:.72rem">Resi: <?= e($r['resi']) ?></span>
                <?php endif; ?>
              </td>
              <td class="r">
                <?php if ($r['total'] > 0): ?>
                  <div class="kecil muted">Total <?= rp($r['total']) ?></div>
                  <?php if ($r['sisa'] > 0.5): ?>
                    <b style="color:var(--merah-600)">Sisa <?= rp($r['sisa']) ?></b>
                    <span class="badge b-<?= $r['persen'] < 1 ? 'merah' : 'kuning' ?>"><?= (int)$r['persen'] ?>%</span>
                  <?php else: ?>
                    <span class="badge b-hijau">Lunas</span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($r['wa_valid']): ?>
                  <span class="badge b-hijau">📱 <?= e($r['wa_norm']) ?></span>
                <?php else: ?>
                  <span class="badge b-abu" title="Nomor WA belum diisi di profil customer">— Belum ada WA</span>
                <?php endif; ?>
              </td>
              <td>
                <div style="display:flex;gap:4px;align-items:center">
                  <input type="email" data-input-email="<?= (int)$r['cid'] ?>" value="<?= e($r['email']) ?>" placeholder="isi email customer…" style="width:165px;padding:4px 7px;font-size:.8rem">
                  <button type="button" class="btn sm ghost" data-btn-simpan-email="<?= (int)$r['cid'] ?>" style="padding:4px 7px;font-size:.75rem" title="Simpan alamat email customer ini">✓</button>
                </div>
                <small data-status-email="<?= (int)$r['cid'] ?>" class="kecil <?= $r['email_valid'] ? 'muted' : '' ?>" style="font-size:.72rem;color:<?= $r['email_valid'] ? '#1E8E5A' : '#8A8DAA' ?>">
                  <?= $r['email_valid'] ? '📧 Siap dikirim email' : 'Belum ada email' ?>
                </small>
              </td>
              <td data-kolom-status="<?= e($r['row_key']) ?>">
                <?php if (!empty($r['ditagih_at'])): ?>
                  <span class="badge b-biru">Ditagih <?= (int)$r['ditagih_n'] ?>×</span><br>
                  <small class="muted"><?= e(Util::fmtDateTime((string)$r['ditagih_at'])) ?></small>
                <?php else: ?>
                  <span class="muted kecil">Belum pernah di-blast</span>
                <?php endif; ?>
              </td>
              <td class="aksi" style="white-space:nowrap">
                <button type="button" class="btn sm ghost" data-chat-satuan="<?= e($r['row_key']) ?>" title="Kirim pesan ini langsung ke Chat Inbox Web customer">💬 Chat</button>
                <?php if ($r['wa_valid']): ?>
                  <button type="button" class="btn sm ghost" data-wa-satuan="<?= e($r['row_key']) ?>" title="Buka WhatsApp customer">📱 WA</button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</form>

<script>
(function () {
  'use strict';
  var form = document.getElementById('form-blast');
  if (!form) return;
  var CSRF = form.getAttribute('data-csrf');
  var URL_CATAT_WA = form.getAttribute('data-catat-wa');
  var URL_SIMPAN_EMAIL = form.getAttribute('data-simpan-email');
  var taIsi = document.getElementById('blast-isi');
  var cekMaster = document.getElementById('cek-master');

  // Sisipkan variabel ke posisi kursor di textarea
  form.querySelectorAll('[data-sisip-var]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var v = btn.getAttribute('data-sisip-var') || '';
      if (!taIsi) return;
      var s = taIsi.selectionStart || 0, e = taIsi.selectionEnd || 0;
      var val = taIsi.value;
      taIsi.value = val.slice(0, s) + v + val.slice(e);
      taIsi.focus();
      taIsi.setSelectionRange(s + v.length, s + v.length);
      perbaruiPratinjauWa();
    });
  });

  function hitungTercentang() {
    var semua = form.querySelectorAll('.cek-baris');
    var jmlPilih = 0, jmlWa = 0, jmlEmail = 0;
    semua.forEach(function (c) {
      if (!c.checked) return;
      jmlPilih++;
      var tr = c.closest('tr');
      if (tr && tr.getAttribute('data-wa-valid') === '1') jmlWa++;
      if (tr && tr.getAttribute('data-email-valid') === '1') jmlEmail++;
    });
    var elP = form.querySelector('[data-jml-pilih]'), elC = form.querySelector('[data-jml-chat]'), elW = form.querySelector('[data-jml-wa]'), elE = form.querySelector('[data-jml-email]');
    if (elP) elP.textContent = jmlPilih;
    if (elC) elC.textContent = jmlPilih;
    if (elW) elW.textContent = jmlWa;
    if (elE) elE.textContent = jmlEmail;
  }

  if (cekMaster) {
    cekMaster.addEventListener('change', function () {
      form.querySelectorAll('.cek-baris').forEach(function (c) { c.checked = cekMaster.checked; });
      hitungTercentang();
    });
  }
  var bSemua = document.getElementById('btn-pilih-semua'), bLepas = document.getElementById('btn-lepas-semua');
  if (bSemua) bSemua.addEventListener('click', function () { form.querySelectorAll('.cek-baris').forEach(function (c) { c.checked = true; }); if (cekMaster) cekMaster.checked = true; hitungTercentang(); });
  if (bLepas) bLepas.addEventListener('click', function () { form.querySelectorAll('.cek-baris').forEach(function (c) { c.checked = false; }); if (cekMaster) cekMaster.checked = false; hitungTercentang(); });
  form.addEventListener('change', function (e) { if (e.target.classList.contains('cek-baris')) hitungTercentang(); });

  // Simpan cepat alamat email customer di tabel
  form.querySelectorAll('[data-btn-simpan-email]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var cid = btn.getAttribute('data-btn-simpan-email');
      var inp = form.querySelector('[data-input-email="' + cid + '"]');
      var st  = form.querySelector('[data-status-email="' + cid + '"]');
      if (!inp) return;
      var fd = new FormData();
      fd.append('_csrf', CSRF);
      fd.append('cid', cid);
      fd.append('email', inp.value.trim());
      btn.disabled = true;
      fetch(URL_SIMPAN_EMAIL, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          btn.disabled = false;
          if (!d.ok) { alert(d.pesan || 'Gagal menyimpan email'); return; }
          form.querySelectorAll('tr[data-cid="' + cid + '"]').forEach(function (tr) {
            tr.setAttribute('data-email-valid', d.valid ? '1' : '0');
          });
          if (st) {
            st.textContent = d.valid ? '✓ Tersimpan · Siap dikirim email' : 'Belum ada email';
            st.style.color = d.valid ? '#1E8E5A' : '#8A8DAA';
          }
          hitungTercentang();
        })
        .catch(function () { btn.disabled = false; });
    });
  });

  // Render pesan personal untuk satu baris <tr>
  function susunPesanTr(tr) {
    var tpl = taIsi ? taIsi.value : '';
    var map = {};
    try { map = JSON.parse(tr.getAttribute('data-nilai') || '{}'); } catch (e) {}
    Object.keys(map).forEach(function (k) {
      tpl = tpl.split(k).join(map[k]);
    });
    return tpl;
  }

  function catatWaKeServer(tr, pesan) {
    var fd = new FormData();
    fd.append('_csrf', CSRF);
    fd.append('cid', tr.getAttribute('data-cid') || '0');
    fd.append('invoice_id', tr.getAttribute('data-inv-id') || '0');
    fd.append('jenis', form.querySelector('input[name="jenis"]').value);
    fd.append('wa', tr.getAttribute('data-wa') || '');
    fd.append('pesan', pesan);
    fetch(URL_CATAT_WA, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        var kol = tr.querySelector('[data-kolom-status]');
        if (kol) kol.innerHTML = '<span class="badge b-hijau">✓ Terkirim WA</span><br><small class="muted">Barusan</small>';
        tr.style.background = '#F0FDF4';
      })
      .catch(function () {});
  }

  // Tombol Chat Inbox satuan per baris
  var URL_CHAT_SATUAN = form.getAttribute('data-chat-satuan-url');
  form.querySelectorAll('[data-chat-satuan]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.getAttribute('data-chat-satuan');
      var tr = form.querySelector('tr[data-blast-row="' + key + '"]');
      if (!tr || !URL_CHAT_SATUAN) return;
      var pesan = susunPesanTr(tr);
      if (!pesan.trim()) { alert('Isi pesan blast masih kosong.'); return; }
      btn.disabled = true;
      var asli = btn.textContent;
      btn.textContent = '…';
      var fd = new FormData();
      fd.append('_csrf', CSRF);
      fd.append('cid', tr.getAttribute('data-cid') || '0');
      fd.append('invoice_id', tr.getAttribute('data-inv-id') || '0');
      fd.append('jenis', form.querySelector('input[name="jenis"]').value);
      fd.append('pesan', pesan);
      fetch(URL_CHAT_SATUAN, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          btn.disabled = false;
          if (!d.ok) { btn.textContent = asli; alert(d.pesan || 'Gagal mengirim chat.'); return; }
          btn.textContent = '✓ Chat';
          var kol = tr.querySelector('[data-kolom-status]');
          if (kol) kol.innerHTML = '<span class="badge b-biru">✓ Terkirim Chat Inbox</span><br><small class="muted">Barusan</small>';
          tr.style.background = '#EEF2FF';
        })
        .catch(function () { btn.disabled = false; btn.textContent = asli; });
    });
  });

  // Tombol WA satuan per baris
  form.querySelectorAll('[data-wa-satuan]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.getAttribute('data-wa-satuan');
      var tr = form.querySelector('tr[data-blast-row="' + key + '"]');
      if (!tr) return;
      var wa = tr.getAttribute('data-wa');
      var pesan = susunPesanTr(tr);
      window.open('https://wa.me/' + encodeURIComponent(wa) + '?text=' + encodeURIComponent(pesan), '_blank', 'noopener');
      catatWaKeServer(tr, pesan);
    });
  });

  // Mode Antrean WA Blast Beruntun
  var panelWa = document.getElementById('panel-wa-blast');
  var btnMulaiWa = document.getElementById('btn-mulai-wa');
  var btnTutupWa = document.getElementById('btn-tutup-wa');
  var btnKirimLanjut = document.getElementById('btn-wa-kirim-lanjut');
  var btnSeb = document.getElementById('btn-wa-sebelumnya');
  var btnLewat = document.getElementById('btn-wa-lewati');
  var antreanTr = [];
  var idxWa = 0;

  function kumpulkanAntreanWa() {
    antreanTr = [];
    form.querySelectorAll('.cek-baris:checked').forEach(function (c) {
      var tr = c.closest('tr');
      if (tr && tr.getAttribute('data-wa-valid') === '1') antreanTr.push(tr);
    });
  }

  function perbaruiPratinjauWa() {
    if (!panelWa || panelWa.hidden || !antreanTr.length) return;
    if (idxWa < 0) idxWa = 0;
    if (idxWa >= antreanTr.length) {
      document.getElementById('wa-progres-badge').textContent = '🎉 Selesai (' + antreanTr.length + '/' + antreanTr.length + ')';
      document.getElementById('wa-target-nama').textContent = 'Semua antrean WA Blast sudah dibuka!';
      document.getElementById('wa-target-info').textContent = '';
      document.getElementById('wa-pratinjau-teks').value = '';
      btnKirimLanjut.style.pointerEvents = 'none';
      btnKirimLanjut.style.opacity = '0.5';
      return;
    }
    btnKirimLanjut.style.pointerEvents = '';
    btnKirimLanjut.style.opacity = '1';
    var tr = antreanTr[idxWa];
    var pesan = susunPesanTr(tr);
    var wa = tr.getAttribute('data-wa');
    document.getElementById('wa-progres-badge').textContent = 'Antrean ' + (idxWa + 1) + ' / ' + antreanTr.length;
    document.getElementById('wa-target-nama').textContent = tr.getAttribute('data-nama') || '';
    document.getElementById('wa-target-info').textContent = '(' + (tr.getAttribute('data-nomor') || '') + ' · ' + wa + ')';
    document.getElementById('wa-pratinjau-teks').value = pesan;
    btnKirimLanjut.href = 'https://wa.me/' + encodeURIComponent(wa) + '?text=' + encodeURIComponent(pesan);
  }

  if (taIsi) taIsi.addEventListener('input', perbaruiPratinjauWa);

  if (btnMulaiWa) {
    btnMulaiWa.addEventListener('click', function () {
      kumpulkanAntreanWa();
      if (!antreanTr.length) { alert('Pilih minimal satu customer yang memiliki nomor WhatsApp valid.'); return; }
      idxWa = 0;
      panelWa.hidden = false;
      perbaruiPratinjauWa();
      panelWa.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }
  if (btnTutupWa) btnTutupWa.addEventListener('click', function () { panelWa.hidden = true; });
  if (btnKirimLanjut) {
    btnKirimLanjut.addEventListener('click', function () {
      if (idxWa >= antreanTr.length) return;
      var tr = antreanTr[idxWa];
      var pesan = susunPesanTr(tr);
      catatWaKeServer(tr, pesan);
      idxWa++;
      setTimeout(perbaruiPratinjauWa, 120);
    });
  }
  if (btnSeb) btnSeb.addEventListener('click', function () { if (idxWa > 0) { idxWa--; perbaruiPratinjauWa(); } });
  if (btnLewat) btnLewat.addEventListener('click', function () { if (idxWa < antreanTr.length) { idxWa++; perbaruiPratinjauWa(); } });
})();
</script>
