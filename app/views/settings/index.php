<?php
$tabs = ['umum' => 'Umum, SEO & Media Sosial', 'invoice' => 'Invoice & Periode', 'bayar' => 'Rekening & Ketentuan',
         'wa' => 'WhatsApp', 'portal' => 'Portal Customer', 'kirim' => 'Pengiriman & J&T',
         'kategori' => 'Kategori Pengeluaran', 'mata_uang' => 'Mata Uang', 'sumber' => 'Sumber Order',
         'trip' => 'Trip / Batch', 'email' => 'Email & Notifikasi', 'backup' => 'Backup & Keamanan', 'perawatan' => 'Perawatan & Kecepatan'];
?>
<div class="page-head"><h1>Pengaturan</h1></div>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?>
  <a href="<?= e(url('settings', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= e($l) ?></a>
<?php endforeach; ?></div>

<?php if ($tab === 'umum'): ?>
<form method="post" class="card" enctype="multipart/form-data"><?= Util::csrfField() ?><input type="hidden" name="tab" value="umum">
  <div class="hd"><h3>Identitas Bisnis &amp; Media Sosial</h3></div>
  <div class="bd">
    <div class="grid g2">
      <div class="field"><label>Nama Bisnis</label><input type="text" name="business_name" value="<?= e($s['business_name']) ?>"></div>
      <div class="field"><label>Nama Legal / Pengirim</label><input type="text" name="business_legal_name" value="<?= e($s['business_legal_name']) ?>"></div>
      <div class="field"><label>Tagline</label><input type="text" name="business_tagline" value="<?= e($s['business_tagline']) ?>"></div>
      <div class="field"><label>Domain</label><input type="text" name="domain" value="<?= e($s['domain']) ?>" placeholder="maujastipih.com"></div>
      <div class="field"><label>Nomor WhatsApp Admin</label><input type="tel" name="wa_admin" value="<?= e($s['wa_admin']) ?>" placeholder="08xxxxxxxxxx"></div>
      <div class="field"><label>Email Bisnis</label><input type="email" name="business_email" value="<?= e($s['business_email']) ?>"></div>
    </div>
    <div class="field"><label>Alamat Bisnis</label><textarea name="business_address" rows="2"><?= e($s['business_address']) ?></textarea></div>
    <div class="grid g2">
      <div class="field"><label>Link TikTok</label><input type="text" name="link_tiktok" value="<?= e($s['link_tiktok']) ?>"></div>
      <div class="field"><label>Link Instagram</label><input type="text" name="link_instagram" value="<?= e($s['link_instagram']) ?>"></div>
      <div class="field"><label>Link Grup WhatsApp</label><input type="text" name="link_group" value="<?= e($s['link_group']) ?>"></div>
      <div class="field"><label>Link Community</label><input type="text" name="link_community" value="<?= e($s['link_community']) ?>"></div>
    </div>
    <div class="grid g2">
      <div class="field"><label>Logo</label><?php if ($s['logo_path']): ?><p><img src="<?= e(Util::asset($s['logo_path'])) ?>" style="max-height:60px"></p><?php endif; ?><input type="file" name="logo" accept="image/*"></div>
      <div class="field"><label>Favicon</label><?php if ($s['favicon_path']): ?><p><img src="<?= e(Util::asset($s['favicon_path'])) ?>" style="max-height:32px"></p><?php endif; ?><input type="file" name="favicon" accept="image/*"></div>
    </div>
  </div>
  <div class="hd" id="seo-google" style="border-top:1px solid var(--garis)">
    <h3>🔍 Pengaturan SEO Google Search (Judul &amp; Kata Kunci yang Bisa Diubah-ubah)</h3>
    <a class="btn sm ghost right" href="<?= e(url('api/sitemap')) ?>" target="_blank">🗺️ Sitemap XML</a>
  </div>
  <div class="bd">
    <div class="alert alert-info" style="font-size:.85rem;margin-bottom:14px">
      Atur bagaimana website <b><?= e($s['domain'] ?: 'maujastipih.com') ?></b> tampil saat orang mencari tentang <b>Jastip</b> di Google.
      Judul, deskripsi, dan kata kunci di bawah ini <b>bisa Anda ubah kapan saja</b> (misal menyesuaikan negara trip yang sedang berjalan).
      Juga bisa diakses dari menu <a href="<?= e(url('konten/teks', ['g' => 'seo'])) ?>"><b>Konten Website › SEO Google</b></a>.
    </div>
    <div class="seo-preview-card" style="background:#fff;border:1px solid #DADCE0;border-radius:12px;padding:14px 16px;margin-bottom:14px;max-width:640px">
      <div style="font-size:.75rem;color:#202124;display:flex;align-items:center;gap:6px;margin-bottom:4px">
        <span style="display:inline-block;width:18px;height:18px;border-radius:50%;background:#EEF2FF;color:#4F46E5;text-align:center;line-height:18px;font-weight:700;font-size:.7rem">M</span>
        <span>https://<?= e($s['domain'] ?: 'maujastipih.com') ?></span>
      </div>
      <div data-seo-prev-title style="color:#1a0dab;font-size:1.08rem;font-weight:600;line-height:1.35;margin-bottom:3px"><?= e($s['seo_title'] ?? '') ?></div>
      <div data-seo-prev-desc style="color:#4d5156;font-size:.84rem;line-height:1.45"><?= e($s['seo_description'] ?? '') ?></div>
    </div>
    <div class="field">
      <label>Judul Website di Pencarian Google (SEO Title)</label>
      <input type="text" name="seo_title" data-seo-in-title maxlength="200" value="<?= e($s['seo_title'] ?? '') ?>" placeholder="Mau Jastip Ih (@maujastipih) — Jasa Titip Luar Negeri Terpercaya (Jepang, Korea, Bangkok, Malaysia)">
      <div class="hint">Judul biru yang diklik orang di Google Search &amp; judul saat tautan dibagikan di WhatsApp.</div>
    </div>
    <div class="field">
      <label>Deskripsi di Bawah Judul Google (Meta Description)</label>
      <textarea name="seo_description" data-seo-in-desc rows="2" maxlength="400" placeholder="Titip belanja luar negeri resmi & transparan bersama Mau Jastip Ih..."><?= e($s['seo_description'] ?? '') ?></textarea>
      <div class="hint">Disarankan 120–160 karakter agar kalimat tampil utuh di hasil pencarian Google.</div>
    </div>
    <div class="grid g2">
      <div class="field">
        <label>Kata Kunci Pencarian Google (Keywords)</label>
        <input type="text" name="seo_keywords" maxlength="300" value="<?= e($s['seo_keywords'] ?? '') ?>" placeholder="jastip, mau jastip ih, jastip jepang, jastip korea, jasa titip luar negeri">
        <div class="hint">Pisahkan dengan koma.</div>
      </div>
      <div class="field">
        <label>Kode Verifikasi Google Search Console (Opsional)</label>
        <input type="text" name="seo_google_verify" maxlength="200" value="<?= e($s['seo_google_verify'] ?? '') ?>" placeholder="Tempel kode content verifikasi HTML Tag bila ada">
        <div class="hint">Untuk menghubungkan domain ke Google Search Console. Sitemap otomatis: <code>https://<?= e($s['domain'] ?: 'maujastipih.com') ?>/?r=api/sitemap</code></div>
      </div>
    </div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan Pengaturan &amp; SEO</button></div>
</form>

<?php elseif ($tab === 'invoice'): ?>
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="tab" value="invoice">
  <div class="bd">
    <div class="grid g3">
      <div class="field"><label>Siklus invoice (hari)</label><input type="number" name="invoice_cycle_days" value="<?= e($s['invoice_cycle_days']) ?>" min="1" max="31">
        <div class="hint">Default 2 hari. Periode memakai rentang tanggal, bukan 48 jam terakhir.</div></div>
      <div class="field"><label>Tanggal acuan periode</label><input type="date" name="invoice_anchor_date" value="<?= e($s['invoice_anchor_date']) ?>">
        <div class="hint">Titik awal perhitungan periode.</div></div>
      <div class="field"><label>Jam cut-off</label><input type="text" name="invoice_cutoff_time" value="<?= e($s['invoice_cutoff_time']) ?>" placeholder="23:59"></div>
    </div>
    <div class="grid g2">
      <div class="field"><label>Format nomor invoice</label><input type="text" name="invoice_number_format" value="<?= e($s['invoice_number_format']) ?>">
        <div class="hint">Token: {PREFIX} {TRIP} {YEAR} {YY} {MONTH} {DAY} {PERIOD} {CUST} {SEQ} {SEQ3} {SEQ4} {SEQ5}</div></div>
      <div class="field"><label>Prefix</label><input type="text" name="invoice_prefix" value="<?= e($s['invoice_prefix']) ?>"></div>
    </div>
    <div class="field"><label>Catatan pada invoice</label><textarea name="invoice_notes" rows="3"><?= e($s['invoice_notes']) ?></textarea></div>
    <label class="chk"><input type="checkbox" name="invoice_show_photo" value="1" <?= Settings::bool('invoice_show_photo') ? 'checked' : '' ?>>
      Tampilkan kolom foto barang di dalam invoice</label>
    <p class="hint" style="margin:4px 0 0">Secara default <b>mati</b> — invoice tampil rapi seperti tabel Excel.
      Invoice tetap dihasilkan sebagai <b>gambar (PNG/JPG) dan PDF</b> yang tinggal dilampirkan ke WhatsApp.
      Foto barang tetap bisa diunggah untuk keperluan internal &amp; packing.</p>
    <h3 style="margin-top:16px">Periode terbaru</h3>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kode</th><th>Mulai</th><th>Sampai</th><th>Cut-off</th></tr></thead>
      <tbody><?php foreach ($periods as $p): ?><tr><td class="mono"><?= e($p['code']) ?></td><td><?= e(Util::fmtDate($p['start_date'])) ?></td>
        <td><?= e(Util::fmtDate($p['end_date'])) ?></td><td><?= e(Util::fmtDateTime($p['cutoff_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>

<?php elseif ($tab === 'bayar'): ?>
<form method="post" class="card" enctype="multipart/form-data"><?= Util::csrfField() ?><input type="hidden" name="tab" value="bayar">
  <div class="bd">
    <div class="grid g3">
      <div class="field"><label>Nama Bank</label><input type="text" name="bank_name" value="<?= e($s['bank_name']) ?>"></div>
      <div class="field"><label>Nomor Rekening</label><input type="text" name="bank_account" value="<?= e($s['bank_account']) ?>"></div>
      <div class="field"><label>Nama Pemilik Rekening</label><input type="text" name="bank_holder" value="<?= e($s['bank_holder']) ?>"></div>
    </div>
    <div class="grid g2">
      <div class="field"><label>Gambar QRIS</label>
        <?php if ($s['qris_path']): ?><p><img src="<?= e(Util::asset($s['qris_path'])) ?>" style="max-height:160px;border-radius:12px;border:1px solid var(--garis)"></p>
          <label class="chk" style="font-size:.8rem"><input type="checkbox" name="hapus_qris" value="1"> Hapus QRIS</label><?php endif; ?>
        <input type="file" name="qris" accept="image/*">
        <div class="hint">Tampil di portal customer sebagai cara bayar DP.</div></div>
      <div class="field"><label>Logo bank</label>
        <p><span style="width:44px;height:44px;border-radius:12px;display:inline-grid;place-items:center;background:var(--peri-100);color:var(--peri-600)">
          <?php if ($s['icon_bank']): ?><img src="<?= e(Util::asset($s['icon_bank'])) ?>" alt="" style="width:26px;height:26px;object-fit:contain">
          <?php else: ?><?= Icon::merek('bank', 22) ?><?php endif; ?></span></p>
        <?php if ($s['icon_bank']): ?><label class="chk" style="font-size:.8rem"><input type="checkbox" name="hapus_icon_bank" value="1"> Hapus, pakai logo bawaan</label><?php endif; ?>
        <input type="file" name="icon_bank" accept="image/*">
        <div class="hint">Contoh: logo BCA. Tampil di kartu rekening pada portal.</div></div>
    </div>
    <div class="field"><label>Pilihan Metode Pembayaran</label>
      <textarea name="payment_methods" rows="2"><?= e($s['payment_methods']) ?></textarea>
      <div class="hint">Dipisah koma. Inilah isi dropdown di halaman <b>Catat Pembayaran</b> — tambah atau kurangi sesuai
        kanal yang benar-benar kamu pakai (mis. BCA, QRIS, Checkout Resi Shopee, ShopeePay, Gopay, Dana, OVO, FLIP).
        Penulisan yang seragam membuat laporan per metode bisa dijumlahkan dengan benar.</div></div>
    <div class="field"><label>Daftar ekspedisi (Checkout Shopee)</label>
      <textarea name="shopee_ekspedisi" rows="2"><?= e($s['shopee_ekspedisi'] ?? '') ?></textarea>
      <div class="hint">Pisahkan dengan koma. Muncul sebagai pilihan di tabel tulis cepat Checkout Shopee.</div></div>
    <div class="field"><label>Ketentuan Pembayaran</label><textarea name="payment_terms" rows="3"><?= e($s['payment_terms']) ?></textarea></div>
    <div class="field"><label>Ketentuan Pengiriman</label><textarea name="shipping_terms" rows="3"><?= e($s['shipping_terms']) ?></textarea></div>
    <div class="field"><label>Kebijakan Refund &amp; Store Credit</label><textarea name="refund_policy" rows="3"><?= e($s['refund_policy']) ?></textarea></div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>

<?php elseif ($tab === 'wa'): ?>
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="tab" value="wa">
  <div class="bd">
    <div class="field"><label>Mode pengiriman</label><select name="wa_mode">
      <option value="semi" <?= $s['wa_mode'] === 'semi' ? 'selected' : '' ?>>Semi-otomatis (buka WhatsApp, admin melampirkan file)</option>
      <option value="api" <?= $s['wa_mode'] === 'api' ? 'selected' : '' ?>>Otomatis penuh (WhatsApp Business Cloud API)</option>
    </select>
    <div class="hint">Pengiriman gambar/PDF secara otomatis hanya mungkin dengan WhatsApp Business Cloud API resmi. Tanpa API, sistem menyiapkan file &amp; pesan lalu admin melampirkannya.</div></div>
    <div class="grid g2">
      <div class="field"><label>Phone Number ID (Cloud API)</label><input type="text" name="wa_api_phone_id" value="<?= e($s['wa_api_phone_id']) ?>"></div>
      <div class="field"><label>Access Token</label><input type="password" name="wa_api_token" value="<?= e($s['wa_api_token']) ?>" autocomplete="new-password">
        <div class="hint">Token disimpan di database, bukan di dalam kode. Jangan bagikan ke siapa pun.</div></div>
    </div>
    <div class="field"><label>Nama template pesan (opsional)</label><input type="text" name="wa_api_template" value="<?= e($s['wa_api_template']) ?>"></div>
    <div class="field"><label>Template pesan WhatsApp</label><textarea name="wa_message_template" rows="10"><?= e($s['wa_message_template']) ?></textarea>
      <div class="hint">Token: {nama} {nama_asli} {no_invoice} {periode} {trip} {bisnis} {total} {dibayar} {sisa} {jumlah_barang} {link} {rekening}</div></div>
  </div>
  <div class="bd" style="border-top:1px solid var(--garis,#e5e7eb)">
    <h3 style="margin:0 0 4px">Templat pesan lainnya</h3>
    <p class="muted" style="margin:0 0 14px;font-size:.88rem">Isian dalam kurung kurawal, mis. <b>{nama}</b>, otomatis diganti sesuai customer/invoice masing-masing saat pesan dibuat.
      Sebelum dikirim, isi pesan masih bisa diubah lagi di jendela <b>Susun pesan</b>. Kosongkan kolom lalu simpan untuk kembali ke teks bawaan.</p>
    <?php foreach (WaTpl::daftar() as $kunci => $t): if ($kunci === 'invoice') continue; ?>
      <div class="field"><label><?= e($t[0]) ?></label>
        <textarea name="<?= e($t[2]) ?>" rows="<?= $kunci === 'tagih' ? 9 : 4 ?>" placeholder="<?= e(WaTpl::bawaan($kunci)) ?>"><?= e(WaTpl::teks($kunci)) ?></textarea>
        <div class="hint"><?= e($t[1]) ?> Isian: <?= e(implode(' ', $t[4])) ?></div></div>
    <?php endforeach; ?>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>

<?php elseif ($tab === 'portal'): ?>
<?php
  $teks = function (string $key, string $label, string $hint = '', bool $area = false) use ($s) {
      echo '<div class="field"><label>' . e($label) . '</label>';
      if ($area) echo '<textarea name="' . e($key) . '" rows="2">' . e($s[$key] ?? '') . '</textarea>';
      else echo '<input type="text" name="' . e($key) . '" value="' . e($s[$key] ?? '') . '">';
      if ($hint !== '') echo '<div class="hint">' . e($hint) . '</div>';
      echo '</div>';
  };
  $ikon = function (string $key, string $label, string $bawaan) use ($s) {
      $ada = ($s[$key] ?? '') !== '';
      echo '<div class="field"><label>' . e($label) . '</label>';
      echo '<div class="row" style="margin-bottom:6px"><span style="width:38px;height:38px;border-radius:12px;display:grid;place-items:center;background:var(--peri-100);color:var(--peri-600)">';
      echo $ada ? '<img src="' . e(Util::asset($s[$key])) . '" alt="" style="width:22px;height:22px;object-fit:contain">' : Icon::merek($bawaan, 20);
      echo '</span><span class="muted" style="font-size:.8rem">' . ($ada ? 'Logo unggahan sendiri' : 'Logo bawaan sistem') . '</span></div>';
      echo '<input type="file" name="' . e($key) . '" accept="image/*">';
      if ($ada) echo '<label class="chk" style="margin-top:6px;font-size:.8rem"><input type="checkbox" name="hapus_' . e($key) . '" value="1"> Hapus, kembali ke logo bawaan</label>';
      echo '</div>';
  };
?>
<div class="alert alert-info"><b>Seluruh teks &amp; tampilan konten halaman depan website diatur di menu <a href="<?= e(url('konten')) ?>">Konten Website</a></b>
  (SEO Google, hero, trip, testimoni, FAQ, pembayaran, kanal, footer). Di halaman ini khusus untuk mengatur <b>keamanan PIN &amp; verifikasi customer</b>, <b>pilihan kurir aktif</b>, <b>label/ikon kanal</b>, dan <b>fitur tombol darurat "Minta segera direspon"</b>.</div>
<form method="post" class="card" enctype="multipart/form-data"><?= Util::csrfField() ?><input type="hidden" name="tab" value="portal">
  <div class="hd"><h3>Keamanan Masuk (PIN), Kurir &amp; Fitur Portal Customer</h3>
    <a class="btn sm ghost right" href="<?= e(url('portal')) ?>" target="_blank"><?= Icon::svg('globe', 15) ?> Lihat portal</a></div>
  <div class="bd">
    <div class="field"><label>Metode verifikasi customer</label><select name="portal_verify_mode">
      <option value="wa4" <?= $s['portal_verify_mode'] === 'wa4' ? 'selected' : '' ?>>4 digit terakhir nomor WhatsApp</option>
      <option value="pin" <?= $s['portal_verify_mode'] === 'pin' ? 'selected' : '' ?>>PIN invoice</option>
      <option value="both" <?= $s['portal_verify_mode'] === 'both' ? 'selected' : '' ?>>Salah satu (4 digit WA atau PIN)</option>
    </select><div class="hint">Detail invoice tidak pernah terbuka hanya dengan mengetik nama.</div></div>
    <label class="chk"><input type="checkbox" name="portal_pin_wajib" value="1" <?= ($s['portal_pin_wajib'] ?? '1') === '1' ? 'checked' : '' ?>>
      <b>Wajib buat PIN 6 angka</b> — customer yang masih memakai kode bawaan (4 digit WA) diminta membuat PIN sendiri saat masuk, dan setelah itu 4 digit WA tidak berlaku lagi.</label>
    <div class="field" style="margin-top:10px"><label>Pesan ajakan buat PIN (untuk WhatsApp)</label>
      <textarea name="portal_pin_wa_template" rows="4"><?= e($s['portal_pin_wa_template'] ?? '') ?></textarea>
      <div class="hint">Dipakai tombol "Ajak buat PIN" di daftar Customer. <b>{nama}</b> = nama customer, <b>{link}</b> = alamat portal.</div></div>
    <label class="chk" style="margin-top:10px"><input type="checkbox" name="portal_pilih_kurir" value="1" <?= ($s['portal_pilih_kurir'] ?? '1') === '1' ? 'checked' : '' ?>>
      <b>Customer boleh memilih kurir di portal</b> — pilihan per trip, otomatis masuk ke invoice dan Inbox admin.</label>
    <label class="chk" style="margin-top:10px"><input type="checkbox" name="statistik_aktif" value="1" <?= ($s['statistik_aktif'] ?? '1') === '1' ? 'checked' : '' ?>>
      <b>Catat statistik pengunjung</b> — tanpa cookie, IP tidak disimpan, bot tidak dihitung, dihapus otomatis setelah 6 bulan. Lihat di menu Statistik.</label>
    <label class="chk" style="margin-top:10px"><input type="checkbox" name="daftar_aktif" value="1" <?= ($s['daftar_aktif'] ?? '1') === '1' ? 'checked' : '' ?>>
      <b>Customer baru boleh daftar sendiri</b> di <span class="mono"><?= e(rtrim((string)($s['domain'] ?? ''), '/')) ?>/daftar</span> (dan kotak "Customer baru?" di bawah Cek Invoice) — nomor WA &amp; nama dicek otomatis supaya tidak dobel.</label>
    <?php $kurAktif = array_map('trim', explode(',', (string)($s['portal_kurir_aktif'] ?? implode(',', PilihKirim::TAMPIL)))); if (in_array('co_resi', $kurAktif, true)) $kurAktif = array_merge($kurAktif, array_keys(PilihKirim::EKSPEDISI)); ?>
    <div class="field" style="margin-top:10px"><label>Kurir yang ditawarkan ke customer</label><div class="seg">
      <?php foreach (array_intersect_key(PilihKirim::OPSI, array_flip(PilihKirim::TAMPIL)) as $k => [$nm, , $g]): ?><label><input type="checkbox" name="portal_kurir_aktif[]" value="<?= e($k) ?>" <?= in_array($k, $kurAktif, true) ? 'checked' : '' ?>> <?= e(($g === 'shopee' ? 'Shopee · ' : '') . $nm) ?></label><?php endforeach; ?>
    </div><div class="hint">Matikan kurir yang sedang tidak kamu layani. Pilihan customer yang sudah masuk tidak berubah.</div></div>
  </div>

  <div class="hd"><h3>Label &amp; Ikon Kanal Kontak</h3>
    <span class="muted" style="font-size:.82rem">Kartu hanya tampil bila linknya sudah diisi di tab Umum.</span></div>
  <div class="bd">
    <div class="grid g3">
      <div><?php $teks('portal_wa_label', 'WhatsApp — nama'); $teks('portal_wa_ket', 'WhatsApp — keterangan'); $ikon('icon_wa', 'Logo WhatsApp', 'whatsapp'); ?></div>
      <div><?php $teks('portal_grup_label', 'Grup — nama'); $teks('portal_grup_ket', 'Grup — keterangan'); $ikon('icon_grup', 'Logo grup', 'chat'); ?></div>
      <div><?php $teks('portal_community_label', 'Community — nama'); $teks('portal_community_ket', 'Community — keterangan'); $ikon('icon_community', 'Logo community', 'users'); ?></div>
      <div><?php $teks('portal_ig_label', 'Instagram — nama'); $teks('portal_ig_ket', 'Instagram — keterangan'); $ikon('icon_ig', 'Logo Instagram', 'instagram'); ?></div>
      <div><?php $teks('portal_tiktok_label', 'TikTok — nama'); $teks('portal_tiktok_ket', 'TikTok — keterangan'); $ikon('icon_tiktok', 'Logo TikTok', 'tiktok'); ?></div>
    </div>
  </div>

  <div class="hd"><h3>Tombol Darurat "Minta Segera Direspon" (Masuk ke Chat &amp; Inbox)</h3></div>
  <div class="bd">
    <p class="muted" style="margin:0 0 12px;font-size:.85rem">
      Tombol ini muncul di halaman invoice customer saat genting. Pesannya masuk ke menu <b>Chat &amp; Inbox</b> di sistem ini dan langsung mengirim notifikasi email ke admin.
    </p>
    <div class="grid g2">
      <?php $teks('portal_minta_badge', 'Label kecil di atas judul'); ?>
      <?php $teks('portal_minta_judul', 'Judul bagian'); ?>
    </div>
    <?php $teks('portal_minta_teks', 'Penjelasan singkat', '', true); ?>
    <div class="grid g2">
      <?php $teks('portal_minta_tombol', 'Tulisan pada tombol'); ?>
      <?php $teks('portal_minta_modal_ket', 'Kalimat pembuka pada pop-up'); ?>
    </div>
    <div class="grid g2">
      <?php $teks('portal_minta_placeholder', 'Contoh isi kotak pesan'); ?>
      <?php $teks('portal_minta_catatan', 'Catatan di bawah tombol kirim'); ?>
    </div>
    <?php $teks('portal_aman', 'Kalimat peringatan pembayaran resmi di invoice', '', true); ?>
  </div>

  <div class="ft btn-group"><button class="btn" type="submit">Simpan Pengaturan Portal</button>
    <a class="btn ghost" href="<?= e(url('konten')) ?>">Buka Menu Konten Website →</a></div>
</form>

<?php elseif ($tab === 'kirim'): ?>
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="tab" value="kirim">
  <div class="bd">
    <h3>Data Pengirim (dipakai pada file J&amp;T)</h3>
    <div class="grid g2">
      <div class="field"><label>Nama Pengirim</label><input type="text" name="shipper_name" value="<?= e($s['shipper_name']) ?>"></div>
      <div class="field"><label>Telepon Pengirim</label><input type="tel" name="shipper_phone" value="<?= e($s['shipper_phone']) ?>"></div>
      <div class="field"><label>Provinsi Pengirim</label><input type="text" name="shipper_province" value="<?= e($s['shipper_province']) ?>"></div>
      <div class="field"><label>Kota Pengirim</label><input type="text" name="shipper_city" value="<?= e($s['shipper_city']) ?>"></div>
      <div class="field"><label>Daerah/Kecamatan Pengirim</label><input type="text" name="shipper_district" value="<?= e($s['shipper_district']) ?>"></div>
      <div class="field"><label>Alamat Pengirim</label><input type="text" name="shipper_address" value="<?= e($s['shipper_address']) ?>"></div>
    </div>
    <div class="grid g4">
      <div class="field"><label>Jenis Layanan J&amp;T default</label>
        <select name="jnt_default_service"><?php foreach (Jnt::LAYANAN as $lk => $ll): ?><option value="<?= e($lk) ?>" <?= Jnt::normalkanLayanan($s['jnt_default_service']) === $lk ? 'selected' : '' ?>><?= e($ll) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Kategori Barang J&amp;T default</label>
        <select name="jnt_default_category"><?php $kd = JntArea::normalkanKategori($s['jnt_default_category']); foreach (JntArea::KATEGORI_PILIHAN as $kk => $kl): ?><option value="<?= e($kk) ?>" <?= $kd === $kk ? 'selected' : '' ?>><?= e($kl) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Cara Pembayaran J&amp;T default</label>
        <select name="jnt_payment_method"><?php $cb = Jnt::normalkanCaraBayar($s['jnt_payment_method']); foreach (Jnt::CARA_BAYAR as $ck => $cl): ?><option value="<?= e($ck) ?>" <?= $cb === $ck ? 'selected' : '' ?>><?= e($cl) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Berat Bawaan (kg)</label>
        <input type="number" step="0.5" min="0.5" name="jnt_default_weight" value="<?= e($s['jnt_default_weight'] ?? '1') ?>"></div>
    </div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>

<?php elseif ($tab === 'kategori'): ?>
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="tab" value="kategori">
  <div class="bd">
    <div class="row" style="margin-bottom:12px">
      <input type="text" name="kategori_baru" placeholder="Nama kategori baru" style="flex:1;min-width:200px">
      <select name="kategori_baru_grup" style="width:auto"><?php foreach (ExpenseRepo::GRUP as $gk => $gl): ?><option value="<?= e($gk) ?>" <?= $gk === 'operasional' ? 'selected' : '' ?>><?= e($gl) ?></option><?php endforeach; ?></select>
      <button class="btn" type="submit">Tambah</button>
    </div>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Nama Kategori</th><th>Kelompok</th><th class="mid">Aktif</th></tr></thead>
      <tbody><?php foreach ($kategori as $k): ?>
        <tr><td><input type="text" name="kat_nama[<?= (int)$k['id'] ?>]" value="<?= e($k['name']) ?>"></td>
          <td><select name="kat_grup[<?= (int)$k['id'] ?>]">
            <?php foreach (ExpenseRepo::GRUP as $gk => $gl): ?><option value="<?= e($gk) ?>" <?= ($k['grup'] ?: 'operasional') === $gk ? 'selected' : '' ?>><?= e($gl) ?></option><?php endforeach; ?></select></td>
          <td class="mid"><input type="checkbox" name="kat_aktif[<?= (int)$k['id'] ?>]" value="1" <?= (int)$k['active'] ? 'checked' : '' ?>></td></tr>
      <?php endforeach; ?></tbody></table></div>
  </div>
  <div class="bd" style="padding-top:0"><div class="hint"><b>Modal barang</b> (mis. belanja barang customer) mengurangi <b>laba kotor</b>. <b>Biaya operasional</b> (transport, hotel, packing…) mengurangi <b>laba bersih</b>.
    Isi pocket valas, bayar tagihan kartu kredit, dan transfer ke rekening sendiri <b>bukan</b> pengeluaran — tidak perlu kategori.</div></div>
  <div class="ft"><button class="btn" type="submit">Simpan Perubahan</button></div>
</form>

<?php elseif ($tab === 'mata_uang'): ?>
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="tab" value="mata_uang">
  <div class="bd">
    <div class="row" style="margin-bottom:12px">
      <input type="text" name="cur_baru" placeholder="Kode (mis. AED)" style="width:120px">
      <input type="text" name="cur_nama" placeholder="Nama mata uang" style="flex:1;min-width:160px">
      <input type="text" name="cur_simbol" placeholder="Simbol" style="width:90px">
      <select name="cur_base" style="width:auto"><?php foreach (Fx::BASES as $b): ?><option value="<?= $b ?>">basis <?= number_format($b, 0, ',', '.') ?></option><?php endforeach; ?></select>
      <button class="btn" type="submit">Tambah</button>
    </div>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Kode</th><th>Nama</th><th>Basis Kurs Default</th><th class="mid">Aktif</th></tr></thead>
      <tbody><?php foreach ($currencies as $c): ?>
        <tr><td><b><?= e($c['code']) ?></b></td><td><?= e($c['name']) ?></td>
          <td><select name="cur_base[<?= (int)$c['id'] ?>]" style="width:120px" <?= $c['code'] === 'IDR' ? 'disabled' : '' ?>>
            <?php foreach (Fx::BASES as $b): ?><option value="<?= $b ?>" <?= (int)$c['default_base'] === $b ? 'selected' : '' ?>><?= number_format($b, 0, ',', '.') ?></option><?php endforeach; ?></select></td>
          <td class="mid"><input type="checkbox" name="cur_aktif[<?= (int)$c['id'] ?>]" value="1" <?= (int)$c['active'] ? 'checked' : '' ?> <?= $c['code'] === 'IDR' ? 'checked disabled' : '' ?>></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <p class="muted" style="font-size:.83rem">IDR adalah mata uang dasar dan selalu aktif.</p>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan Perubahan</button></div>
</form>

<?php elseif ($tab === 'sumber'): ?>
<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="tab" value="sumber">
  <div class="bd">
    <div class="row" style="margin-bottom:12px">
      <input type="text" name="sumber_baru" placeholder="Sumber order baru (mis. Shopee Live)" style="flex:1;min-width:200px">
      <button class="btn" type="submit">Tambah</button></div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Sumber</th><th class="mid">Aktif</th></tr></thead>
      <tbody><?php foreach ($sources as $x): ?><tr><td><?= e($x['name']) ?></td>
        <td class="mid"><input type="checkbox" name="src_aktif[<?= (int)$x['id'] ?>]" value="1" <?= (int)$x['active'] ? 'checked' : '' ?>></td></tr><?php endforeach; ?></tbody></table></div>
  </div>
  <div class="ft"><button class="btn" type="submit">Simpan</button></div>
</form>

<?php elseif ($tab === 'trip'): ?>
<p class="muted" style="margin:-4px 0 14px">Satu <b>batch</b> = satu rangkaian titipan (mis. "Jepang Batch 60"). Kalau titipannya sudah selesai, <b>tutup batch</b>:
  batch itu hilang dari pilihan saat input order dan dari website, tapi semua order, invoice, dan pembayarannya tetap utuh.
  Salah tutup? Tinggal <b>buka kembali</b>.</p>

<div class="card"><div class="hd"><h3>Daftar batch</h3></div>
  <div class="bd" style="padding:0">
    <div class="tbl-wrap"><table class="tbl tbl-batch" style="min-width:760px">
      <thead><tr><th>Batch</th><th>Periode</th><th class="num">Invoice</th><th class="num">Nilai</th><th class="num">Sisa tagihan</th><th>Status</th><th style="width:230px">Aksi</th></tr></thead>
      <tbody><?php foreach ($trips as $t): $rg = $tripRingkas[(int)$t['id']] ?? ['invoice' => 0, 'nilai' => 0, 'sisa' => 0];
        $jalan = TripRepo::berjalanKah($t); ?>
        <tr>
          <td data-label="Batch"><b><?= e($t['name']) ?></b><?php if ($t['country']): ?><br><small class="muted"><?= e($t['country']) ?><?= $t['currency'] ? ' · ' . e($t['currency']) : '' ?></small><?php endif; ?></td>
          <td data-label="Periode" class="nowrap"><?= e(Util::fmtDate($t['start_date'])) ?> – <?= e(Util::fmtDate($t['end_date'])) ?></td>
          <td data-label="Invoice" class="num"><?= (int)$rg['invoice'] ?></td>
          <td data-label="Nilai" class="num"><?= rp($rg['nilai']) ?></td>
          <td data-label="Sisa" class="num"><?= $rg['sisa'] > 0 ? '<b style="color:var(--merah-600)">' . rp($rg['sisa']) . '</b>' : rp(0) ?></td>
          <td data-label="Status"><?php if ($jalan): ?><span class="badge b-hijau">Berjalan</span>
            <?php else: ?><span class="badge b-abu">Ditutup</span><?php if (!empty($t['closed_at'])): ?><br><small class="muted"><?= e(Util::fmtDate(substr((string)$t['closed_at'], 0, 10))) ?></small><?php endif; ?><?php endif; ?></td>
          <td data-label="Aksi">
            <a class="btn sm ghost" href="<?= e(url('dashboard', ['trip_id' => (int)$t['id'], 'rentang' => 'semua'])) ?>">Lihat angka</a>
            <?php if ($jalan): ?>
              <details class="tutup-batch"><summary class="btn sm">Tutup Batch</summary>
                <form method="post" style="margin-top:8px"><?= Util::csrfField() ?>
                  <input type="hidden" name="tab" value="trip"><input type="hidden" name="aksi" value="tutup"><input type="hidden" name="trip_id" value="<?= (int)$t['id'] ?>">
                  <p class="muted" style="font-size:.82rem;margin:0 0 6px">Batch tidak akan muncul lagi di pilihan input order. Data tidak dihapus.</p>
                  <input type="text" name="catatan" maxlength="500" placeholder="Catatan (boleh kosong)">
                  <button class="btn sm" type="submit" style="margin-top:6px">Ya, tutup batch</button>
                </form></details>
            <?php else: ?>
              <form method="post" style="display:inline"><?= Util::csrfField() ?>
                <input type="hidden" name="tab" value="trip"><input type="hidden" name="aksi" value="buka"><input type="hidden" name="trip_id" value="<?= (int)$t['id'] ?>">
                <button class="btn sm ghost" type="submit" data-confirm="Buka kembali batch ini? Batch akan muncul lagi di pilihan input order.">Buka kembali</button></form>
            <?php endif; ?>
            <?php if (!empty($t['close_note'])): ?><br><small class="muted">Catatan: <?= e($t['close_note']) ?></small><?php endif; ?>
          </td></tr>
      <?php endforeach; ?>
      <?php if (!$trips): ?><tr><td colspan="7" class="empty">Belum ada batch.</td></tr><?php endif; ?></tbody></table></div>
  </div>
</div>

<?php if ($tanpaBatch): ?>
<div class="card"><div class="hd"><h3>Invoice lama yang belum punya batch</h3></div>
  <div class="bd">
    <p class="muted" style="margin:0 0 10px;font-size:.88rem">Invoice di bawah dibuat sebelum ada pilihan batch, jadi angkanya tidak ikut masuk hitungan batch mana pun.
      Pilih batch tujuannya per periode lalu klik <b>Pindahkan</b>. Nominal dan nomor invoice tidak berubah.</p>
    <div class="tbl-wrap"><table class="tbl" style="min-width:560px">
      <thead><tr><th>Periode invoice</th><th class="num">Invoice</th><th class="num">Nilai</th><th style="width:300px">Masukkan ke batch</th></tr></thead>
      <tbody><?php foreach ($tanpaBatch as $nb): ?>
        <tr><td data-label="Periode"><?= e(Util::fmtDate($nb['start_date'])) ?> – <?= e(Util::fmtDate($nb['end_date'])) ?></td>
          <td data-label="Invoice" class="num"><?= (int)$nb['jml'] ?></td><td data-label="Nilai" class="num"><?= rp($nb['nilai']) ?></td>
          <td data-label="Batch"><form method="post" class="pindah-batch" style="display:flex;gap:6px;flex-wrap:wrap"><?= Util::csrfField() ?>
            <input type="hidden" name="tab" value="trip"><input type="hidden" name="aksi" value="tetapkan"><input type="hidden" name="period_id" value="<?= (int)$nb['period_id'] ?>">
            <select name="tujuan" required><option value="">Pilih batch…</option>
              <?php foreach ($trips as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select>
            <button class="btn sm" type="submit" data-confirm="Pindahkan <?= (int)$nb['jml'] ?> invoice periode ini ke batch yang dipilih?">Pindahkan</button></form></td></tr>
      <?php endforeach; ?></tbody></table></div>
  </div>
</div>
<?php endif; ?>

<form method="post" class="card"><?= Util::csrfField() ?><input type="hidden" name="tab" value="trip">
  <div class="hd"><h3>Tambah batch baru</h3></div>
  <div class="bd">
    <div class="grid g6">
      <div class="field"><label>Nama Trip</label><input type="text" name="trip_nama" placeholder="PHILIPPINES - BATCH 58"></div>
      <div class="field"><label>Kode</label><input type="text" name="trip_kode" placeholder="PHILIPPINES-BATCH58"></div>
      <div class="field"><label>Negara</label><input type="text" name="trip_negara" placeholder="Filipina"></div>
      <div class="field"><label>Mata Uang</label><input type="text" name="trip_currency" placeholder="PHP"></div>
      <div class="field"><label>Mulai</label><input type="date" name="trip_mulai"></div>
      <div class="field"><label>Selesai</label><input type="date" name="trip_selesai"></div>
    </div>
  </div>
  <div class="ft"><button class="btn" type="submit">Tambah Batch</button></div>
</form>

<?php elseif ($tab === 'email'): ?>
<?php $host = parse_url(Util::situsAsal(), PHP_URL_HOST) ?: 'domainmu.com'; $mode = $s['email_mode'] ?? 'mati'; ?>
<div class="grid g2">
  <form method="post" action="<?= e(url('settings/email')) ?>" class="card"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="simpan">
    <div class="hd"><h3>Pengiriman email sistem</h3></div>
    <div class="bd">
      <p class="muted" style="font-size:.85rem;margin-top:0">Memakai <b>akun email gratis di cPanel</b> (Email Accounts). Buat dulu akun mis. <span class="mono">notif@<?= e($host) ?></span>, lalu isi di sini.</p>
      <div class="field"><label>Mode</label><select name="email_mode" data-email-mode>
        <?php foreach (Mailer::MODE as $k => $l): ?><option value="<?= e($k) ?>" <?= $mode === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <div class="hint">Saran untuk cPanel Rumahweb: pilih <b>SMTP Akun Email cPanel (Otomatis SSL 465 / TLS 587)</b>. Sistem v32 otomatis melewati pembatasan <code>mail()</code> dan memverifikasi jalur Exim lokal. Sistem otomatis melengkapi header Anti-Spam (SPF/DKIM/List-Unsubscribe).</div></div>
      <div class="grid g2">
        <div class="field"><label>Email pengirim</label><input type="email" name="email_dari" value="<?= e($s['email_dari'] ?? '') ?>" placeholder="notif@<?= e($host) ?>"></div>
        <div class="field"><label>Nama pengirim</label><input type="text" name="email_dari_nama" value="<?= e($s['email_dari_nama'] ?? '') ?>" placeholder="<?= e($s['business_name'] ?? '') ?>" maxlength="80"></div>
      </div>
      <fieldset style="border:1px dashed #D9D6EE;border-radius:12px;padding:10px 12px;margin:6px 0 0">
        <legend style="font-size:.8rem;padding:0 6px" class="muted">Khusus mode SMTP (lihat cPanel › Email Accounts › Connect Devices)</legend>
        <div class="grid g2">
          <div class="field"><label>Server SMTP</label><input type="text" name="smtp_host" value="<?= e($s['smtp_host'] ?? '') ?>" placeholder="mail.<?= e($host) ?>"></div>
          <div class="field"><label>Port &amp; keamanan</label>
            <div style="display:flex;gap:6px"><input type="number" name="smtp_port" value="<?= e($s['smtp_port'] ?? '465') ?>" style="flex:1 1 90px;min-width:0">
            <select name="smtp_enkripsi" style="flex:1 1 90px;min-width:0" title="465 = SSL, 587 = TLS"><?php foreach (['ssl' => 'SSL', 'tls' => 'TLS', 'none' => 'Tanpa'] as $k => $l): ?>
              <option value="<?= $k ?>" <?= ($s['smtp_enkripsi'] ?? 'ssl') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div></div>
          <div class="field"><label>Username (alamat email lengkap)</label><input type="text" name="smtp_user" value="<?= e($s['smtp_user'] ?? '') ?>" placeholder="notif@<?= e($host) ?>" autocomplete="off"></div>
          <div class="field"><label>Password email</label><input type="password" name="smtp_pass" value="" placeholder="<?= ($s['smtp_pass'] ?? '') !== '' ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'password akun email' ?>" autocomplete="new-password">
            <?php if (($s['smtp_pass'] ?? '') !== ''): ?><label class="chk" style="font-size:.8rem"><input type="checkbox" name="hapus_smtp_pass" value="1"> Hapus password tersimpan</label><?php endif; ?></div>
        </div>
      </fieldset>
      <div class="grid g2" style="margin-top:10px">
        <div class="field"><label>Jam ringkasan pagi</label><input type="number" name="notif_pagi_jam" min="0" max="23" value="<?= e($s['notif_pagi_jam'] ?? '8') ?>"><div class="hint">Dikirim sekali sehari mulai jam ini (WIB server).</div></div>
        <div class="field"><label>Invoice dianggap "lama belum lunas" setelah (hari)</label><input type="number" name="notif_umur_hari" min="1" max="90" value="<?= e($s['notif_umur_hari'] ?? '14') ?>"></div>
      </div>
    </div>
    <div class="ft"><button class="btn" type="submit">Simpan</button></div>
  </form>
  <div>
    <form method="post" action="<?= e(url('settings/email')) ?>" class="card"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="uji">
      <div class="hd"><h3>Kirim email uji</h3></div>
      <div class="bd">
        <div class="field"><label>Kirim ke</label><input type="email" name="uji_ke" value="<?= e((string)(Auth::user()['email'] ?? '')) ?>" placeholder="emailmu@gmail.com" required></div>
        <p class="hint">Status: <?= Mailer::aktif() ? '<b style="color:#1E8E5A">aktif</b>' : '<b style="color:#C0392B">belum aktif</b> (simpan mode &amp; email pengirim dulu)' ?>.</p>
      </div>
      <div class="ft" style="display:flex;gap:8px;flex-wrap:wrap">
        <button class="btn" type="submit" <?= Mailer::aktif() ? '' : 'disabled' ?>>Kirim email uji</button>
        <button class="btn ghost" type="submit" name="aksi" value="diagnosa" formnovalidate>🔍 Diagnosa &amp; Pilih Jalur Otomatis</button>
      </div>
    </form>
    <?php $diag = $_SESSION['_hasil_diagnosa_smtp'] ?? null; unset($_SESSION['_hasil_diagnosa_smtp']); if (is_array($diag)): ?>
    <div class="card" style="margin-top:14px;border:2px solid var(--peri-400)">
      <div class="hd"><h3>🔍 Hasil Diagnosa Jalur SMTP Server</h3></div>
      <div class="bd" style="font-size:.82rem;padding:12px">
        <?php foreach ($diag as $dg): ?>
          <div style="padding:6px 0;border-bottom:1px dashed var(--garis-2);display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap">
            <b class="mono"><?= e($dg['jalur']) ?></b>
            <span class="badge <?= $dg['ok'] ? 'b-hijau' : 'b-merah' ?>"><?= e($dg['status']) ?></span>
            <div style="width:100%;font-size:.76rem" class="muted"><?= e($dg['detail']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php $as = Mailer::cekAntiSpam($host); ?>
    <div class="card" style="margin-top:14px"><div class="hd"><h3>🛡️ Status Anti-Spam Email (<?= e($as['domain']) ?>)</h3></div><div class="bd" style="font-size:.86rem">
      <p style="margin-top:0">Agar email tagihan &amp; blast masuk ke <b>Kotak Masuk Utama (bukan Spam)</b>, pastikan 3 kunci autentikasi domain ini aktif:</p>
      <ul style="padding-left:1.1rem;margin:6px 0">
        <li><b>SPF Record:</b> <?= $as['spf'] ? '<b style="color:#1E8E5A">✓ Aktif (Hijau)</b>' : '<b style="color:#B7791F">⚠️ Belum terdeteksi</b>' ?></li>
        <li><b>DKIM Signature:</b> <?= $as['dkim'] ? '<b style="color:#1E8E5A">✓ Aktif (Hijau)</b>' : '<b style="color:#B7791F">⚠️ Belum terdeteksi</b>' ?></li>
        <li><b>DMARC Policy:</b> <?= $as['dmarc'] ? '<b style="color:#1E8E5A">✓ Aktif (Hijau)</b>' : '<span class="muted">Opsional (bisa ditambah di Zone Editor)</span>' ?></li>
        <li><b>Header RFC 8058 &amp; List-Unsubscribe:</b> <b style="color:#1E8E5A">✓ Otomatis dipasang oleh sistem v31</b></li>
      </ul>
      <p class="muted" style="margin-bottom:0;font-size:.8rem">Tips cPanel: Buka <b>cPanel › Email Deliverability</b>, pastikan status <b><?= e($as['domain']) ?></b> bertulisan <b>Valid (Hijau)</b>. Jika belum, klik tombol <b>Repair</b>.</p>
    </div></div>
    <div class="card" style="margin-top:14px"><div class="hd"><h3>Jadwal otomatis</h3></div><div class="bd" style="font-size:.88rem">
      <?php $ct = Settings::get('cron_terakhir', ''); ?>
      <p style="margin-top:0">Cron Job cPanel: <?= Jadwal::cronAktif() ? '<b style="color:#1E8E5A">aktif</b> (terakhir ' . e(Util::fmtDateTime($ct)) . ')' : '<b style="color:#B7791F">belum terpasang</b>' . ($ct !== '' ? ' (terakhir ' . e(Util::fmtDateTime($ct)) . ')' : '') ?>.</p>
      <p>Tanpa cron pun email tetap terkirim saat ada yang membuka website. Supaya tepat waktu walau website sepi, pasang di <b>cPanel › Cron Jobs</b> (setiap 5 menit):</p>
      <p class="mono" style="background:#F4F3FB;padding:8px 10px;border-radius:10px;word-break:break-all;font-size:.8rem">/usr/local/bin/php <?= e(realpath(APP_PATH . '/..') ?: '/home/USER/public_html') ?>/bin/cron.php &gt;/dev/null 2&gt;&amp;1</p>
    </div></div>
    <div class="card" style="margin-top:14px"><div class="hd"><h3>Antrean email</h3></div><div class="bd" style="font-size:.86rem">
      <p style="margin-top:0">Menunggu: <b><?= (int)$em['antre'] ?></b> · Terkirim 24 jam: <b><?= (int)$em['kirim24'] ?></b> · Gagal: <b style="color:<?= $em['gagal'] ? '#C0392B' : 'inherit' ?>"><?= (int)$em['gagal'] ?></b></p>
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px">
        <form method="post" action="<?= e(url('settings/email')) ?>"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="proses"><button class="btn ghost sm" type="submit">Kirim antrean sekarang</button></form>
        <?php if ($em['gagal']): ?><form method="post" action="<?= e(url('settings/email')) ?>"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="ulang"><button class="btn ghost sm" type="submit">Coba lagi yang gagal</button></form><?php endif; ?>
      </div>
      <?php foreach ($em['akhir'] as $m): ?>
        <div style="border-top:1px solid #EEE;padding:6px 0"><b><?= e($m['subjek']) ?></b><br>
          <span class="muted"><?= e($m['kepada']) ?> · <?= e(Util::fmtDateTime((string)$m['created_at'])) ?> ·
          <?= $m['terkirim_at'] ? '<span style="color:#1E8E5A">terkirim</span>' : ((int)$m['gagal'] ? '<span style="color:#C0392B">gagal ' . (int)$m['gagal'] . 'x</span>' : 'menunggu') ?></span>
          <?php if (!$m['terkirim_at'] && $m['error']): ?><div style="color:#C0392B;font-size:.78rem"><?= e(mb_substr((string)$m['error'], 0, 200)) ?></div><?php endif; ?></div>
      <?php endforeach; ?>
    </div></div>
  </div>
  <div class="card"><div class="hd"><h3>Siapa menerima apa?</h3></div><div class="bd" style="font-size:.88rem">
    <ul style="padding-left:1.1rem;margin:0">
      <li>Setiap admin mengatur sendiri email &amp; jenis notifikasinya di <a href="<?= e(url('auth/profil')) ?>">Profil saya</a> (klik nama di kiri bawah).</li>
      <li>Chat customer: hanya bila <b>belum dibaca 10 menit</b>, sekali per percakapan sampai dibalas.</li>
      <li>Bukti bayar baru: digabung, <b>maks. 1 email per jam</b>.</li>
      <li>"Minta admin segera merespon": langsung (maks. 3/jam per customer).</li>
      <li>Ringkasan pagi: sekali sehari, hanya bila ada kerjaan.</li>
      <li>Peringatan sistem (backup gagal, banyak login gagal): bawaan hanya Owner.</li>
      <li>Customer: hanya bila sudah mengisi &amp; <b>memverifikasi</b> emailnya di Akun Saya, dan sesuai pilihannya.</li>
    </ul>
    <?php if ($em['tanpaEmail']): ?><p style="margin-bottom:0" class="muted">Admin tanpa email (tidak menerima notifikasi): <?= e(implode(', ', array_map(fn($x) => $x['username'], $em['tanpaEmail']))) ?>.</p><?php endif; ?>
  </div></div>
</div>

<?php elseif ($tab === 'backup'): ?>
<div class="grid g2">
  <form method="post" action="<?= e(url('settings/backup_otomatis')) ?>" class="card"><?= Util::csrfField() ?>
    <div class="hd"><h3>Backup harian otomatis</h3></div>
    <div class="bd">
      <p class="muted" style="font-size:.85rem;margin:0 0 8px">Setiap hari, saat admin pertama membuka sistem, salinan database dibuat otomatis (di belakang layar, tanpa memperlambat halaman). Disimpan 7 backup otomatis terakhir (1 minggu); backup manual tidak pernah dihapus otomatis.
        <b>Terakhir: <?= ($t = Backup::terakhirOtomatis()) !== '' ? e(Util::fmtDateTime($t)) : 'belum ada' ?></b>.</p>
      <label class="chk"><input type="checkbox" name="aktif" value="1" <?= Backup::otomatisAktif() ? 'checked' : '' ?>> Nyalakan backup harian otomatis</label>
    </div>
    <div class="ft"><button class="btn" type="submit">Simpan</button></div>
  </form>
  <form method="post" action="<?= e(url('settings/backup')) ?>" class="card"><?= Util::csrfField() ?>
    <div class="hd"><h3>Backup Database</h3></div>
    <div class="bd">
      <p class="muted" style="font-size:.85rem">Buat salinan database secara manual sebelum melakukan perubahan besar. File tersimpan di folder <span class="mono">storage/backups</span> yang tidak dapat diakses publik.</p>
      <div class="field"><label>Catatan</label><input type="text" name="note" placeholder="Contoh: sebelum tutup periode"></div>
    </div>
    <div class="ft"><button class="btn" type="submit">Buat Backup Sekarang</button></div>
  </form>
  <div class="card"><div class="hd"><h3>File Backup</h3></div><div class="bd">
    <?php if (!$backups): ?><p class="muted">Belum ada backup.</p><?php else: ?>
      <?php foreach ($backups as $b): ?>
        <p><a href="<?= e(url('file/backup', ['f' => $b['file']])) ?>">⬇ <?= e($b['file']) ?></a>
          <small class="muted">· <?= e(number_format($b['size'] / 1024, 0, ',', '.')) ?> KB · <?= e($b['time']) ?></small></p>
      <?php endforeach; ?>
    <?php endif; ?>
  </div></div>
  <?php if (Auth::isOwner()): ?>
  <div class="card" id="keamanan"><div class="hd"><h3>🔒 Keamanan login &amp; HTTPS <small class="muted">(khusus Owner)</small></h3></div><div class="bd" style="font-size:.88rem">
    <?php $kodeBaru = $_SESSION['kode_cadangan_baru'] ?? null; unset($_SESSION['kode_cadangan_baru']); ?>
    <form method="post" action="<?= e(url('settings/keamanan')) ?>" style="margin-bottom:14px"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="https">
      <b>Paksa HTTPS</b> — <?= Settings::bool('paksa_https') ? '<span style="color:#1E8E5A">AKTIF</span>' : '<span class="muted">mati</span>' ?><br>
      <span class="muted">Semua kunjungan http:// dialihkan ke https:// (gembok). Nyalakan hanya setelah SSL aktif. Halaman ini sekarang dibuka lewat <?= Util::isHttps() ? '<b style="color:#1E8E5A">https ✓</b>' : '<b style="color:#C0392B">http (belum aman)</b>' ?>.</span>
      <input type="hidden" name="nyala" value="<?= Settings::bool('paksa_https') ? '0' : '1' ?>">
      <div style="margin-top:6px"><button class="btn sm <?= Settings::bool('paksa_https') ? 'ghost' : '' ?>" type="submit"><?= Settings::bool('paksa_https') ? 'Matikan Paksa HTTPS' : 'Nyalakan Paksa HTTPS' ?></button></div>
    </form>
    <form method="post" action="<?= e(url('settings/keamanan')) ?>" style="margin-bottom:14px"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="otp">
      <b>Verifikasi kode email saat login dari perangkat baru</b> — <?= LoginOtp::aktif() ? '<span style="color:#1E8E5A">AKTIF</span>' : '<span class="muted">mati</span>' ?><br>
      <span class="muted">Setelah password benar, admin harus memasukkan kode 6 angka yang dikirim ke emailnya (berlaku 10 menit). Bisa centang "Ingat perangkat ini 30 hari". 5x salah → dikunci 15 menit &amp; Owner diberi tahu. Ganti password = semua perangkat harus verifikasi ulang.</span>
      <input type="hidden" name="nyala" value="<?= LoginOtp::aktif() ? '0' : '1' ?>">
      <div style="margin-top:6px"><button class="btn sm <?= LoginOtp::aktif() ? 'ghost' : '' ?>" type="submit"><?= LoginOtp::aktif() ? 'Matikan verifikasi email' : 'Nyalakan verifikasi email' ?></button></div>
    </form>
    <form method="post" action="<?= e(url('settings/keamanan')) ?>"><?= Util::csrfField() ?><input type="hidden" name="aksi" value="cadangan">
      <b>Kode cadangan Owner</b> — sisa <b><?= LoginOtp::sisaCadangan((int)Auth::id()) ?></b> kode<br>
      <span class="muted">Dipakai di halaman kode login bila email sedang bermasalah. Tiap kode sekali pakai. Simpan di tempat aman (catatan HP / kertas).</span>
      <?php if (is_array($kodeBaru)): ?>
        <div style="background:#FFF8E1;border:1px solid #F2D27A;border-radius:12px;padding:10px 12px;margin:8px 0">
          <b>Simpan sekarang — kode ini hanya ditampilkan sekali:</b>
          <div class="mono" style="display:grid;grid-template-columns:repeat(2,1fr);gap:4px 16px;font-size:1rem;margin-top:6px"><?php foreach ($kodeBaru as $k): ?><span><?= e($k) ?></span><?php endforeach; ?></div>
        </div>
      <?php endif; ?>
      <div style="margin-top:6px"><button class="btn ghost sm" type="submit" data-confirm="Buat 10 kode cadangan baru? Kode lama tidak berlaku lagi."><?= LoginOtp::sisaCadangan((int)Auth::id()) ? 'Buat ulang kode cadangan' : 'Buat kode cadangan' ?></button></div>
    </form>
  </div></div>
  <form method="post" action="<?= e(url('settings/backup_email')) ?>" class="card"><?= Util::csrfField() ?>
    <div class="hd"><h3>📧 Backup mingguan ke email <small class="muted">(khusus Owner)</small></h3></div>
    <div class="bd" style="font-size:.88rem">
      <p class="muted" style="margin-top:0">Seminggu sekali salinan database dikirim sebagai lampiran ke email, jadi kalau hosting bermasalah data tetap aman di tempat lain. Batas lampiran email <b>10 MB</b> — kalau backup lebih besar, Owner diberi tahu &amp; backup tetap tersimpan di hosting.
        <?php if (($be = Settings::get('backup_email_at', '')) !== ''): ?><br><b>Terakhir dikirim: <?= e(Util::fmtDateTime($be)) ?></b><?php endif; ?></p>
      <label class="chk"><input type="checkbox" name="backup_email_aktif" value="1" <?= Jadwal::backupEmailAktif() ? 'checked' : '' ?>> Kirim backup ke email setiap minggu</label>
      <div class="field" style="margin-top:8px"><label>Kirim ke</label><input type="email" name="backup_email_ke" value="<?= e(Settings::get('backup_email_ke', '')) ?>" placeholder="kosong = email Owner (<?= e((string)(Auth::user()['email'] ?? 'belum diisi')) ?>)">
        <div class="hint">Sebaiknya email pribadi (Gmail) — bukan email di hosting yang sama.</div></div>
      <?php if (!Mailer::aktif()): ?><p style="color:#B7791F">Pengiriman email belum aktif — atur dulu di tab <a href="<?= e(url('settings', ['tab' => 'email'])) ?>">Email &amp; Notifikasi</a>.</p><?php endif; ?>
    </div>
    <div class="ft" style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn" type="submit">Simpan</button>
      <button class="btn ghost" type="submit" name="kirim_sekarang" value="1" <?= Mailer::aktif() ? '' : 'disabled' ?>>Simpan &amp; kirim backup sekarang</button></div>
  </form>
  <?php endif; ?>
  <div class="card"><div class="hd"><h3>Catatan Keamanan</h3></div><div class="bd">
    <ul style="font-size:.88rem;padding-left:1.1rem">
      <li>Password KlikBCA, PIN, dan OTP <b>tidak pernah</b> disimpan di sistem ini.</li>
      <li>Access token WhatsApp disimpan di database melalui menu Pengaturan, bukan ditulis di dalam kode.</li>
      <li>Kredensial database berada di <span class="mono">config/config.php</span> di luar folder publik.</li>
      <li>Folder <span class="mono">storage/</span> dan <span class="mono">config/</span> tidak boleh bisa diakses dari browser.</li>
      <li>Aktifkan SSL (cPanel › SSL/TLS Status › Run AutoSSL), lalu nyalakan <b>Paksa HTTPS</b> di atas agar sesi admin &amp; customer aman.</li>
      <li>Izin berkas yang aman: folder <span class="mono">755</span>, berkas <span class="mono">644</span>, <span class="mono">config/config.php</span> <span class="mono">600</span> atau <span class="mono">640</span> (cPanel › File Manager › Permissions). Jangan pernah 777.</li>
      <li>Semua perubahan penting tercatat di Audit Log lengkap dengan nilai sebelum dan sesudah.</li>
    </ul>
  </div></div>
</div>

<?php elseif ($tab === 'perawatan'): ?>
<?php $p = $rawat; $c = $p['bisa_dibersihkan']; $adaCalon = array_sum($c) > 0; ?>
<div class="card">
  <div class="hd"><h3>Ukuran data saat ini</h3></div>
  <div class="bd">
    <p class="muted" style="margin:0 0 14px;font-size:.88rem">
      Semua data tersimpan di database <b><?= e($p['db_jenis']) ?></b> milik hosting Anda, sedangkan gambar/PDF invoice
      dan foto barang tersimpan sebagai berkas di folder <span class="mono">public/uploads</span>.
      Halaman ini memperlihatkan besarnya, dan membersihkan yang sudah tidak dipakai supaya web tetap ringan.
    </p>
    <p class="kecil muted" style="margin:0 0 12px">Versi aplikasi <b><?= e(APP_VERSION) ?></b> · versi struktur database <b><?= (int)Schema::VERSION ?></b>
      <?= (int)Db::val('SELECT version FROM schema_meta ORDER BY id DESC LIMIT 1', [], 0) === Schema::VERSION ? '(sudah terbarui ✓)' : '(belum terbarui — buka halaman mana saja sekali)' ?></p>
    <div class="grid g2">
      <div>
        <h4 style="margin:0 0 8px;font-size:.92rem">Database — <?= e(Perawatan::ukuran((int)$p['db_bytes'])) ?></h4>
        <table class="tbl"><tbody>
          <?php foreach ($p['tabel'] as $t): ?>
            <tr><td><?= e($t['label']) ?></td><td class="num"><?= number_format((int)$t['baris'], 0, ',', '.') ?> baris</td></tr>
          <?php endforeach; ?>
        </tbody></table>
      </div>
      <div>
        <h4 style="margin:0 0 8px;font-size:.92rem">Berkas di disk</h4>
        <table class="tbl"><tbody>
          <?php foreach ($p['folder'] as $nama => $f): ?>
            <tr><td><?= e($nama) ?></td>
                <td class="num"><?= e(Perawatan::ukuran((int)$f['bytes'])) ?></td>
                <td class="num muted"><?= number_format((int)$f['berkas'], 0, ',', '.') ?> berkas</td></tr>
          <?php endforeach; ?>
        </tbody></table>
      </div>
    </div>
  </div>
</div>

<form method="post" class="card" data-konfirmasi="Jalankan pembersihan yang dicentang? Data order, invoice, pembayaran, dan mutasi bank TIDAK ikut terhapus.">
  <?= Util::csrfField() ?><input type="hidden" name="tab" value="perawatan">
  <div class="hd"><h3>Pembersihan aman</h3>
    <span class="badge <?= $adaCalon ? 'b-kuning' : 'b-hijau' ?>"><?= $adaCalon ? 'ada yang bisa dirapikan' : 'sudah rapi' ?></span></div>
  <div class="bd">
    <p class="muted" style="margin:0 0 14px;font-size:.86rem">
      Yang dihapus hanya <b>berkas turunan</b> dan catatan yang sudah sangat lama. Order, invoice, customer,
      pembayaran, dan mutasi bank <b>tidak pernah</b> ikut terhapus.
    </p>
    <label class="chk"><input type="checkbox" name="bagian[]" value="invoice_lama" checked>
      Gambar &amp; PDF invoice <b>versi lama</b> yang sudah digantikan revisi
      <span class="muted">— <?= (int)$c['invoice_lama'] ?> berkas (versi terbaru tiap invoice selalu disimpan, minimal <?= (int)Perawatan::UMUR['invoice_lama'] ?> hari)</span></label>
    <label class="chk"><input type="checkbox" name="bagian[]" value="ekspor" checked>
      File ekspor J&amp;T lebih dari <?= (int)Perawatan::UMUR['ekspor'] ?> hari
      <span class="muted">— <?= (int)$c['ekspor'] ?> berkas</span></label>
    <label class="chk"><input type="checkbox" name="bagian[]" value="backup">
      Berkas backup lebih dari <?= (int)Perawatan::UMUR['backup'] ?> hari
      <span class="muted">— <?= (int)$c['backup'] ?> berkas (pastikan sudah Anda unduh)</span></label>
    <label class="chk"><input type="checkbox" name="bagian[]" value="audit">
      Catatan audit lebih dari <?= (int)Perawatan::UMUR['audit'] ?> hari
      <span class="muted">— <?= number_format((int)$c['audit'], 0, ',', '.') ?> baris</span></label>
    <label class="chk"><input type="checkbox" name="bagian[]" value="pesan">
      Pesan portal berstatus selesai lebih dari setahun
      <span class="muted">— <?= number_format((int)$c['pesan'], 0, ',', '.') ?> baris</span></label>
    <label class="chk"><input type="checkbox" name="bagian[]" value="optimalkan" checked>
      Padatkan database &amp; segarkan statistik indeks <span class="muted">— dijalankan paling akhir</span></label>
  </div>
  <div class="ft btn-group"><button class="btn" type="submit">Jalankan pembersihan</button></div>
</form>

<div class="card">
  <div class="hd"><h3>Kenapa web ini tetap cepat walau datanya menumpuk</h3></div>
  <div class="bd">
    <ul style="margin:0;padding-left:18px;font-size:.9rem;line-height:1.75;color:var(--teks-2)">
      <li>Semua daftar dibuka <b>per halaman</b> (40–50 baris), bukan sekaligus, dan urutannya sudah ditopang indeks
          khusus — jadi membuka halaman ke-1 maupun ke-100 sama cepatnya.</li>
      <li>Angka ringkasan di atas daftar dihitung <b>tanpa menyambung tabel yang tidak perlu</b>.</li>
      <li>Daftar customer pada halaman Mutasi Bank dikirim <b>sekali per halaman</b>, bukan diulang tiap baris.</li>
      <li>Gambar invoice versi lama <b>dihapus otomatis</b> setiap kali sebuah invoice direvisi.</li>
      <li>Tombol di atas untuk merapikan sisanya — cukup dijalankan sesekali, misalnya tiap ganti trip.</li>
    </ul>
  </div>
</div>

<?php endif; ?>
