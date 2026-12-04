<?php
$tab = [
    'aktif'     => ['Perlu ditangani', ($hitung['baru'] ?? 0) + ($hitung['followup'] ?? 0)],
    'dicari'    => ['Masih dicari', $hitung['dicari'] ?? 0],
    'ada'       => ['Ada · masuk invoice', $hitung['ada'] ?? 0],
    'tidak_ada' => ['Tidak ada', $hitung['tidak_ada'] ?? 0],
    'semua'     => ['Semua', array_sum($hitung)],
];
?>
<div class="page-head"><h1>Request Customer</h1>
  <button class="btn" type="button" data-buka="#form-request-baru"><?= Icon::svg('plus', 16) ?> Catat request dari WA</button>
</div>

<div class="alur">
  <span class="langkah"><b>1</b> Request masuk dari portal / dicatat admin</span>
  <span class="langkah"><b>2</b> Follow-up via WhatsApp</span>
  <span class="langkah"><b>3</b> Putuskan: <em>Ada</em> → masuk invoice, <em>Masih dicari</em>, atau <em>Tidak ada</em></span>
</div>

<form method="post" action="<?= e(url('requests/add')) ?>" enctype="multipart/form-data" class="card" id="form-request-baru" data-admin-req-form hidden>
  <?= Util::csrfField() ?>
  <div class="hd"><h3>Catat request dari chat WhatsApp <span class="muted" style="font-weight:500;font-size:.82rem">(bisa tambah maks. 3 barang, tiap barang s/d 5 foto, jumlah opsional)</span></h3></div>
  <div class="bd">
    <div class="grid g3" style="margin-bottom:12px">
      <div class="field"><label>Nama customer *</label><input type="text" name="nama" list="dl-customer" required autocomplete="off"
        placeholder="nama yang dipakai di invoice"><div class="hint">Nama yang sudah terdaftar otomatis dikenali.</div></div>
      <div class="field"><label>No. WhatsApp <span class="muted">(opsional)</span></label><input type="tel" name="wa" inputmode="tel" placeholder="0812xxxxxxx"></div>
      <div class="field"><label>Tanggal request</label><input type="date" name="req_date" value="<?= e(Util::today()) ?>" max="<?= e(Util::today()) ?>"></div>
    </div>
    <div data-admin-req-list style="display:flex;flex-direction:column;gap:10px">
      <div class="adm-req-box" data-admin-req-item style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;padding:12px">
        <div data-admin-req-bar hidden style="display:none;justify-content:space-between;align-items:center;margin-bottom:8px">
          <b style="font-size:.82rem;color:#334155" data-admin-req-num>Barang 1</b>
          <button type="button" class="btn sm ghost" data-admin-req-hapus style="color:#DC2626">&times; Hapus</button>
        </div>
        <div class="grid g2">
          <div class="field"><label data-admin-req-lbl>Nama barang *</label><input type="text" name="item_names[]" required placeholder="contoh: Uniqlo Airism UV hitam L"></div>
          <div class="field"><label>Jumlah <span class="muted">(opsional)</span></label><input type="number" name="qtys[]" min="1" max="999" placeholder="1"></div>
          <div class="field"><label>Foto barang <span class="muted">(opsional · maks. 5 foto)</span></label><input type="file" name="photos_0[]" accept="image/*" multiple data-adm-file></div>
          <div class="field"><label>Catatan <span class="muted">(opsional)</span></label><input type="text" name="notes[]" placeholder="ukuran, warna, varian"></div>
        </div>
      </div>
    </div>
    <div style="margin-top:10px">
      <button type="button" class="btn sm ghost" data-admin-req-tambah>+ Tambah barang</button>
    </div>
  </div>
  <div class="ft btn-group"><button class="btn" type="submit" data-admin-req-submit>Simpan request</button>
    <button class="btn ghost" type="button" data-buka="#form-request-baru">Tutup</button></div>
</form>
<script>
(function(){
  var form = document.querySelector('[data-admin-req-form]');
  if (!form) return;
  var MAKS = 3;
  function segarkan() {
    var list = form.querySelector('[data-admin-req-list]');
    var items = list.querySelectorAll('[data-admin-req-item]');
    var jml = items.length;
    items.forEach(function(el, i) {
      var bar = el.querySelector('[data-admin-req-bar]');
      var num = el.querySelector('[data-admin-req-num]');
      var lbl = el.querySelector('[data-admin-req-lbl]');
      var inp = el.querySelector('input[name="item_names[]"]');
      if (bar) { bar.hidden = (jml <= 1); bar.style.display = (jml <= 1) ? 'none' : 'flex'; }
      if (num) num.textContent = 'Barang ' + (i + 1);
      if (lbl) lbl.textContent = jml > 1 ? ('Nama barang ' + (i + 1) + ' *') : 'Nama barang *';
      if (inp) inp.required = (i === 0);
      var fInp = el.querySelector('[data-adm-file]');
      if (fInp) fInp.name = 'photos_' + i + '[]';
    });
    var btnT = form.querySelector('[data-admin-req-tambah]');
    if (btnT) {
      btnT.hidden = (jml >= MAKS);
      btnT.textContent = '+ Tambah barang' + (jml > 1 ? ' (' + jml + '/' + MAKS + ')' : '');
    }
    var btnS = form.querySelector('[data-admin-req-submit]');
    if (btnS) btnS.textContent = jml > 1 ? ('Simpan ' + jml + ' barang') : 'Simpan request';
  }
  form.addEventListener('click', function(e) {
    var t = e.target.closest('[data-admin-req-tambah]');
    if (t) {
      e.preventDefault();
      var list = form.querySelector('[data-admin-req-list]');
      var items = list.querySelectorAll('[data-admin-req-item]');
      if (items.length >= MAKS) return;
      var klon = items[0].cloneNode(true);
      klon.querySelectorAll('input').forEach(function(inp) {
        inp.value = '';
      });
      list.appendChild(klon);
      segarkan();
      var fInp = klon.querySelector('input[name="item_names[]"]');
      if (fInp) fInp.focus();
      return;
    }
    var h = e.target.closest('[data-admin-req-hapus]');
    if (h) {
      e.preventDefault();
      var list = form.querySelector('[data-admin-req-list]');
      if (list.querySelectorAll('[data-admin-req-item]').length <= 1) return;
      h.closest('[data-admin-req-item]').remove();
      segarkan();
    }
  });
})();
</script>

<nav class="tabs">
  <?php foreach ($tab as $k => [$lbl, $n]): ?>
    <a href="<?= e(url('requests', ['status' => $k])) ?>" class="<?= $f['status'] === $k ? 'active' : '' ?>"><?= e($lbl) ?> <span class="hitung"><?= (int)$n ?></span></a>
  <?php endforeach; ?>
</nav>

<form method="get" class="cari-satu" data-noguard><input type="hidden" name="r" value="requests"><input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Cari nama, barang, atau nomor WA…">
  <select name="urut" aria-label="Urutkan" onchange="this.form.submit()" title="Urutkan">
    <?php foreach (RequestRepo::URUT as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $f['urut'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
  </select>
  <button class="btn ghost" type="submit">Cari</button>
</form>

<datalist id="dl-customer"><?php foreach ($namaCustomer as $nc): ?><option value="<?= e($nc['invoice_name']) ?>"><?php endforeach; ?></datalist>

<?php if (!$rows): ?>
  <div class="card"><div class="empty"><div class="big">🛍️</div><p>Belum ada request pada tab ini.</p></div></div>
<?php endif; ?>

<?php
/**
 * Tombol WhatsApp = tautan langsung ke wa.me (dibuka di tab baru). Dulu berupa form POST yang dialihkan (302) ke wa.me,
 * dan itu DIBLOKIR kebijakan keamanan browser (form-action 'self'), jadi WhatsApp tidak pernah terbuka.
 * Penandaan "sudah di-follow-up" dikirim di latar belakang oleh app.js saat tautan diklik.
 */
$waTombol = function (array $r, string $jenis, string $label, string $kelas): string {
    if (!Util::phoneValid($r['wa'])) return '<button class="' . e($kelas) . '" type="button" disabled title="Nomor WA kosong atau tidak valid">' . Icon::svg('chat', 15) . ' ' . e($label) . '</button>';
    $teks = match ($jenis) {
        'tidak_ada' => RequestRepo::pesanTidakAda($r),
        'dicari'    => RequestRepo::pesanDicari($r),
        'ada'       => !empty($r['invoice_id']) ? RequestRepo::pesanAda($r, ['number' => (string)($r['invoice_number'] ?? '')]) : RequestRepo::pesanFollowup($r),
        default     => RequestRepo::pesanFollowup($r),
    };
    return '<a class="' . e($kelas) . '" href="' . e(Util::waLink($r['wa'], $teks)) . '" target="_blank" rel="noopener noreferrer"' . Util::waAttr($teks, (string)$r['nama']) . ' data-fu="' . (int)$r['id'] . '"'
         . ' data-fu-url="' . e(url('requests/tandai')) . '">' . Icon::svg('chat', 15) . ' ' . e($label) . '</a>';
};
?>
<div class="req-list">
<?php foreach ($rows as $r): $adaWa = Util::phoneValid($r['wa']); $bisaChat = RequestRepo::bisaChat($r); ?>
  <article class="card req <?= e($r['status']) ?>">
    <div class="bd req-isi">
      <?php $daftarFotoReq = RequestRepo::daftarFoto($r); ?>
      <div class="req-foto"><?php if ($daftarFotoReq): ?><a href="<?= e(Util::asset($daftarFotoReq[0])) ?>" target="_blank"><img src="<?= e(Util::asset($daftarFotoReq[0])) ?>" alt=""></a>
        <?php else: ?><span><?= Icon::svg('bag', 22) ?></span><?php endif; ?></div>
      <div class="req-teks">
        <div class="req-atas">
          <b class="req-barang"><?= e($r['item_name']) ?></b>
          <span class="badge b-<?= ['baru' => 'merah', 'followup' => 'kuning', 'dicari' => 'biru', 'ada' => 'hijau', 'tidak_ada' => 'abu'][$r['status']] ?? 'abu' ?>"><?= e(RequestRepo::STATUS[$r['status']] ?? $r['status']) ?></span>
          <span class="badge b-<?= $r['source'] === 'portal' ? 'ungu' : 'biru' ?>"><?= $r['source'] === 'portal' ? 'dari portal' : 'dicatat admin' ?></span>
        </div>
        <div class="req-siapa">
          <?= e($r['nama']) ?><?= (int)$r['qty'] > 1 ? ' · ' . (int)$r['qty'] . ' pcs' : '' ?>
          · <?= $adaWa ? e(Util::phonePretty($r['wa'])) : '<span class="muted">tanpa nomor WA</span>' ?>
          <?php if (!empty($r['ref_code'])): $rp = Referral::cariKode((string)$r['ref_code']); ?> · <span class="badge b-ungu" title="Datang lewat tautan ajak teman">diajak <?= e($rp['invoice_name'] ?? $r['ref_code']) ?></span><?php endif; ?>
          <?php if ($r['cust_nama']): ?> · <a href="<?= e(url('customers/view', ['id' => (int)$r['customer_id']])) ?>"><?= e($r['cust_code']) ?></a><?php endif; ?>
        </div>
        <?php if (trim((string)$r['notes']) !== ''): ?><div class="req-catatan">“<?= e($r['notes']) ?>”</div><?php endif; ?>
        <?php if (count($daftarFotoReq) > 1): ?>
          <div style="display:flex;gap:6px;flex-wrap:wrap;margin:6px 0 4px">
            <?php foreach ($daftarFotoReq as $idxF => $pathF): ?>
              <a href="<?= e(Util::asset($pathF)) ?>" target="_blank" title="Foto <?= $idxF + 1 ?>" style="display:block;width:44px;height:44px;border-radius:8px;overflow:hidden;border:1px solid #CBD5E1">
                <img src="<?= e(Util::asset($pathF)) ?>" alt="Foto <?= $idxF + 1 ?>" style="width:100%;height:100%;object-fit:cover;display:block">
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="muted req-waktu">Request <?= e(Util::fmtDate($r['req_date'] ?: substr((string)$r['created_at'], 0, 10))) ?> · diinput <?= e(Util::fmtDateTime($r['created_at'])) ?>
          <?= $r['followup_at'] ? ' · follow-up ' . e(Util::fmtDateTime($r['followup_at'])) . ' oleh ' . e($r['followup_by']) : '' ?>
          <?= !empty($r['chat_fu_at']) ? ' · <b>💬 di-follow up via chat</b> ' . e(Util::fmtDateTime($r['chat_fu_at'])) . ' oleh ' . e($r['chat_fu_by']) : '' ?>
          <?= !empty($r['chat_kabar']) ? ' · 💬 kabar "' . e(RequestRepo::STATUS[$r['chat_kabar']] ?? $r['chat_kabar']) . '" terkirim ke chat' : '' ?>
          <?php if ($r['status'] === 'ada' && $r['invoice_number']): ?> · masuk <a href="<?= e(url('invoices/view', ['id' => (int)$r['invoice_id']])) ?>"><?= e($r['invoice_number']) ?></a>
            (<?= rp($r['price']) ?> × <?= (int)$r['qty'] ?>)<?php endif; ?>
        </div>
      </div>
    </div>

    <div class="ft req-aksi">
      <?php if (in_array($r['status'], ['baru', 'followup', 'dicari'], true)): ?>
        <?php if ($bisaChat): ?><button class="btn sm ok" type="button" data-buka="#fu-<?= (int)$r['id'] ?>">💬 Follow up via chat</button><?php endif; ?>
        <?php if ($r['status'] === 'dicari'): ?><?= $waTombol($r, 'dicari', 'WA: masih dicari', 'btn sm ' . ($bisaChat ? 'ghost' : 'ok')) ?>
        <?php else: ?><?= $waTombol($r, 'followup', ($r['followup_at'] ? 'Follow-up lagi' : 'Follow-up WA'), 'btn sm ' . ($bisaChat ? 'ghost' : 'ok')) ?><?php endif; ?>
        <button class="btn sm" type="button" data-buka="#ada-<?= (int)$r['id'] ?>"><?= Icon::svg('check', 15) ?> Ada</button>
        <?php if ($r['status'] !== 'dicari'): ?><form method="post" action="<?= e(url('requests/dicari')) ?>"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <?php if ($bisaChat): ?><label class="req-kabar" title="Kirim kabar otomatis ke chat customer"><input type="checkbox" name="kabari_chat" value="1" checked> 💬</label><?php endif; ?>
          <button class="btn sm ghost" type="submit">Masih dicari</button>
        </form><?php endif; ?>
        <form method="post" action="<?= e(url('requests/tidak')) ?>" data-konfirmasi="Tandai &quot;<?= e($r['item_name']) ?>&quot; TIDAK ADA?" class="req-tidak"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <?php if ($bisaChat): ?><label class="req-kabar" title="Kirim kabar otomatis ke chat customer"><input type="checkbox" name="kabari_chat" value="1" checked> 💬</label><?php endif; ?>
          <button class="btn sm ghost danger-garis" type="submit">Tidak ada</button>
        </form>
        <?php if ($r['status'] === 'dicari'): ?><form method="post" action="<?= e(url('requests/buka')) ?>"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm ghost" type="submit">↺ Kembalikan</button></form><?php endif; ?>
      <?php elseif ($r['status'] === 'tidak_ada'): ?>
        <?= $waTombol($r, 'tidak_ada', 'WA: tidak ada', 'btn sm ghost') ?>
        <form method="post" action="<?= e(url('requests/buka')) ?>"><?= Util::csrfField() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm ghost" type="submit">↺ Buka lagi</button></form>
      <?php else: ?>
        <?= $waTombol($r, 'ada', 'WA: barang ada', 'btn sm ok') ?>
        <?php if ($r['invoice_id']): ?><a class="btn sm ghost" href="<?= e(url('invoices/view', ['id' => (int)$r['invoice_id']])) ?>">Buka invoice</a><?php endif; ?>
      <?php endif; ?>
    </div>

    <?php if ($bisaChat && in_array($r['status'], ['baru', 'followup', 'dicari'], true)): ?>
    <form method="post" action="<?= e(url('requests/chat_fu')) ?>" class="bd req-ada" id="fu-<?= (int)$r['id'] ?>" hidden>
      <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="kembali" value="<?= e($f['status']) ?>">
      <div class="field"><label>Pesan ke chat <?= e(Chat::nama()) ?> (bisa diubah — kartu request ikut terkirim)</label>
        <textarea name="pesan" rows="3" maxlength="2000"><?= e(RequestRepo::isiChat('fu', $r)) ?></textarea></div>
      <div class="btn-group"><button class="btn ok" type="submit">💬 Kirim ke chat</button>
        <button class="btn ghost" type="button" data-buka="#fu-<?= (int)$r['id'] ?>">Batal</button></div>
    </form>
    <?php endif; ?>
    <?php if (in_array($r['status'], ['baru', 'followup', 'dicari'], true)): ?>
    <form method="post" action="<?= e(url('requests/ada')) ?>" class="bd req-ada" id="ada-<?= (int)$r['id'] ?>" hidden data-pilih-cust>
      <?= Util::csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <input type="hidden" name="kembali" value="<?= e($f['status']) ?>">
      <div class="seg" role="radiogroup">
        <label><input type="radio" name="mode" value="lama" <?= $r['cust_nama'] ? 'checked' : '' ?>> Customer yang sudah ada</label>
        <label><input type="radio" name="mode" value="baru" <?= $r['cust_nama'] ? '' : 'checked' ?>> Customer baru</label>
      </div>
      <div class="grid g4">
        <div class="field" data-mode="lama"><label>Pilih customer</label>
          <input type="text" name="nama_lama" list="dl-customer" autocomplete="off" value="<?= e($r['cust_nama'] ?? '') ?>" placeholder="ketik lalu pilih nama"></div>
        <div class="field" data-mode="baru"><label>Nama customer baru</label>
          <input type="text" name="nama_baru" value="<?= e($r['nama']) ?>"></div>
        <div class="field"><label>Harga satuan *</label><input type="text" name="harga" class="rupiah" inputmode="numeric" required placeholder="contoh: 150.000"></div>
        <div class="field"><label>Qty</label><input type="number" name="qty" min="1" value="<?= max(1, (int)$r['qty']) ?>"></div>
        <div class="field"><label>Catatan</label><input type="text" name="catatan" value="<?= e($r['notes']) ?>"></div>
      </div>
      <input type="hidden" name="wa" value="<?= e($r['wa']) ?>">
      <?php if ($r['customer_id']): $tj = RequestRepo::invoiceTujuan((int)$r['customer_id']); ?>
        <p class="kecil muted" style="margin:0 0 10px">Untuk <?= e($r['cust_nama']) ?>: masuk ke
          <?= $tj['invoice'] ? '<b>' . e($tj['invoice']['number']) . '</b> (draft yang sedang berjalan)' : '<b>invoice baru</b> periode ini (invoice terakhirnya sudah dikunci)' ?>.</p>
      <?php endif; ?>
      <?php if (Chat::aktif()): ?><label class="chk" style="margin:0 0 10px"><input type="checkbox" name="kabari_chat" value="1" checked> 💬 Kabari customer di chat (bila customernya terdaftar)</label><?php endif; ?>
      <div class="btn-group"><button class="btn ok" type="submit">Masukkan ke invoice</button>
        <button class="btn ghost" type="button" data-buka="#ada-<?= (int)$r['id'] ?>">Batal</button></div>
    </form>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>

<?php $pages = (int)ceil($total / $per); if ($pages > 1): ?>
<div class="pager">
  <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
    <?php if ($i === $page): ?><span class="now"><?= $i ?></span><?php else: ?>
    <a href="<?= e(url('requests', $f + ['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?><span class="muted">dari <?= $pages ?> halaman</span>
</div><?php endif; ?>
