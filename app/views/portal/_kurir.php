<?php
/**
 * Kartu "Pengiriman" di portal (v1.6.0): customer memilih kurir untuk trip invoice ini.
 * v37: Kecamatan wajib dipilih dari daftar 7.323 wilayah resmi J&T Express (tidak bisa diketik bebas / disingkat).
 */
if (!empty($inv['shipped_at'])) return;
$adaResiK = (int)Db::val("SELECT COUNT(*) FROM shipments WHERE invoice_id = ? AND status <> 'batal' AND awb IS NOT NULL AND awb <> ''", [(int)$inv['id']], 0)
          + (int)Db::val("SELECT COUNT(*) FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL AND resi IS NOT NULL AND resi <> ''", [(int)$inv['id']], 0);
if ($adaResiK > 0) return;
$kk = PilihKirim::untukTampil($inv, $inv['customer'] ?? []);
if (!$kk) return;
$cidK = (int)$inv['customer_id'];
?>
<div class="kartu kurir-box" id="kurir">
  <b class="jdl"><?= Jr::ikon('truk') ?><span>Pilih pengirimanmu<?= $kk['trip'] !== '' ? '<small>' . e($kk['trip']) . '</small>' : '' ?></span></b>
  <?php if ($kk['kunci'] === null): ?>
    <form method="post" action="<?= e(url('portal/kurir')) ?>" data-kurir-form data-alamat-kurang="<?= $kk['kurang'] ? '1' : '0' ?>" data-butuh-alamat="<?= e(implode(',', PilihKirim::BUTUH_ALAMAT)) ?>">
      <?= Util::csrfField() ?>
      <input type="hidden" name="cid" value="<?= $cidK ?>"><input type="hidden" name="trip_id" value="<?= (int)$kk['trip_id'] ?>"><input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
      <?php
      $opsiLain = array_merge($kk['grup']['manual'] ?? [], $kk['grup']['lainnya'] ?? []);
      $pilihShopee = $kk['terpilih'] === 'co_resi' || isset(PilihKirim::EKSPEDISI[$kk['terpilih'] ?? '']);
      ?>
      <div class="kurir-pilihan<?= empty($kk['shopee_aktif']) ? ' satu' : '' ?>">
        <?php if (!empty($kk['shopee_aktif'])): ?>
          <div class="kurir-opsi kurir-utama">
            <button type="submit" name="metode" value="co_resi" class="<?= $pilihShopee ? 'on' : '' ?>" aria-pressed="<?= $pilihShopee ? 'true' : 'false' ?>">
              <i><?= $pilihShopee ? '✓' : '' ?></i><span><b>Shopee</b><small><?= e(PilihKirim::OPSI['co_resi'][1]) ?></small></span>
            </button>
          </div>
        <?php endif; ?>
        <?php if ($opsiLain): ?>
          <details class="kurir-kategori">
            <summary><span>Pengiriman lain<small>Ketuk untuk melihat pilihan</small></span></summary>
            <div class="kurir-opsi">
              <?php foreach ($opsiLain as $k => [$nama, $ket]): $pilih = $kk['terpilih'] === $k; ?>
                <button type="submit" name="metode" value="<?= e($k) ?>" class="<?= $pilih ? 'on' : '' ?>" aria-pressed="<?= $pilih ? 'true' : 'false' ?>">
                  <i><?= $pilih ? '✓' : '' ?></i><span><b><?= e($nama) ?></b><small><?= e($ket) ?></small></span>
                </button>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endif; ?>
      </div>
    </form>
    <?php if ($kk['terpilih'] === null): ?><small class="muted">Belum dipilih. Ketuk salah satu — admin otomatis diberi tahu, kamu bisa mengganti selama paket belum diproses.</small>
    <?php else: ?><small class="muted">Pilihanmu sudah diterima admin. Boleh diganti selama paketnya belum diproses.</small><?php endif; ?>
  <?php else: ?>
    <p class="kurir-kunci"><?php if ($kk['terpilih'] !== null && isset(PilihKirim::OPSI[$kk['terpilih']])): ?>Kurirmu: <b><?= e(PilihKirim::labelOpsi($kk['terpilih'])) ?></b><br><?php elseif ($kk['admin'] !== ''): ?>Cara kirim: <b><?= e($kk['admin']) ?></b><br><?php endif; ?>
      <small class="muted"><?= e($kk['kunci']) ?></small></p>
  <?php endif; ?>
  <?php if (!$kk['alamat']): ?>
    <p class="kurir-alamat">📍 Alamat pengirimanmu belum lengkap / kecamatan belum sesuai daftar resmi. <a href="<?= e(url('portal/akun', ['cid' => $cidK]) . '#alamat') ?>">Lengkapi alamat →</a></p>
  <?php endif; ?>
</div>
<?php
if ($kk['kurang']):
    $cK = $inv['customer'] ?? CustomerRepo::find($cidK) ?? [];
    $draf = (array)($_SESSION['alamat_draf'] ?? []); unset($_SESSION['alamat_draf']);
    $nilai = fn(string $k) => (string)($draf[$k] ?? ($cK[$k] ?? ''));
    $lengkapi = (string)Util::get('lengkapi', '');
    $sudahTerpilih = in_array((string)$kk['terpilih'], PilihKirim::BUTUH_ALAMAT, true);
    $bukaOtomatis = in_array($lengkapi, PilihKirim::BUTUH_ALAMAT, true) ? $lengkapi : ($sudahTerpilih ? 'simpan' : '');
    $kecValidK = JntArea::isExactValid(trim($nilai('province')), trim($nilai('city')), trim($nilai('district')));
    $butuhKecK = isset($kk['kurang']['district']) || isset($kk['kurang']['city']) || isset($kk['kurang']['province']) || !$kecValidK;
?>
<div class="lk-latar" data-lengkapi hidden data-buka-otomatis="<?= e($bukaOtomatis) ?>" role="dialog" aria-modal="true" aria-labelledby="lk-judul">
  <div class="lk-kotak">
    <button type="button" class="lk-tutup" data-lk-tutup aria-label="Tutup">×</button>
    <div class="lk-ikon" aria-hidden="true">📍</div>
    <h3 id="lk-judul">Lengkapi alamat pengiriman dulu ya</h3>
    <p class="muted" data-lk-teks>Supaya paketmu bisa dikirim kurir tanpa salah alamat, isi data yang masih kosong di bawah ini.</p>
    <form method="post" action="<?= e(url('portal/kurir')) ?>" data-lk-form data-aksi-pilih="<?= e(url('portal/kurir')) ?>" data-aksi-simpan="<?= e(url('portal/akun')) ?>"
          data-jnt-picker data-jnt-url="<?= e(url('api/area_jnt')) ?>" data-jnt-valid="<?= $kecValidK ? '1' : '0' ?>">
      <?= Util::csrfField() ?>
      <input type="hidden" name="cid" value="<?= $cidK ?>"><input type="hidden" name="trip_id" value="<?= (int)$kk['trip_id'] ?>"><input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
      <input type="hidden" name="isi_alamat" value="1"><input type="hidden" name="metode" value="" data-lk-metode>
      <input type="hidden" name="aksi" value="alamat" disabled data-lk-akun><input type="hidden" name="balik" value="invoice" disabled data-lk-akun>
      <?php if (isset($kk['kurang']['real_name'])): ?>
        <div class="lk-f"><label for="lk-real_name">Nama penerima <span class="lk-wajib">*</span></label>
          <input id="lk-real_name" type="text" name="real_name" required maxlength="190" value="<?= e($nilai('real_name')) ?>" placeholder="Nama yang tertulis di paket" autocomplete="name"></div>
      <?php else: ?><input type="hidden" name="real_name" value="<?= e((string)($cK['real_name'] ?? '')) ?>"><?php endif; ?>

      <?php if (isset($kk['kurang']['address'])): ?>
        <div class="lk-f"><label for="lk-address">Alamat lengkap <span class="lk-wajib">*</span></label>
          <textarea id="lk-address" name="address" rows="2" required maxlength="500" placeholder="Nama jalan, nomor rumah, RT/RW, patokan" autocomplete="street-address"><?= e($nilai('address')) ?></textarea></div>
      <?php else: ?><input type="hidden" name="address" value="<?= e((string)($cK['address'] ?? '')) ?>"><?php endif; ?>

      <?php if ($butuhKecK): ?>
        <div class="lk-f jnt-picker-box">
          <label for="lk-cari-kec">Kecamatan Resmi (Wajib Pilih dari Daftar) <span class="lk-wajib">*</span></label>
          <div class="jnt-terpilih" data-jnt-badge<?= $kecValidK ? '' : ' hidden' ?>>
            <span>✅ <b data-jnt-label><?= $kecValidK ? e($nilai('district') . ' — ' . $nilai('city') . ', ' . $nilai('province')) : '' ?></b></span>
            <button type="button" class="jnt-ubah-btn" data-jnt-ubah>Ubah</button>
          </div>
          <div class="jnt-cari-wrap" data-jnt-cari-wrap<?= $kecValidK ? ' hidden' : '' ?>>
            <input id="lk-cari-kec" type="search" data-jnt-cari autocomplete="off" placeholder="🔍 Ketik nama kecamatanmu (min. 2 huruf)…">
            <div class="jnt-hasil" data-jnt-hasil hidden></div>
            <small class="muted">Klik salah satu pilihan kecamatan yang muncul di bawah kotak (tidak bisa diketik bebas/disingkat).</small>
          </div>
          <input type="hidden" name="district" data-jnt-district value="<?= $kecValidK ? e($nilai('district')) : '' ?>">
          <input type="hidden" name="city" data-jnt-city value="<?= $kecValidK ? e($nilai('city')) : '' ?>">
          <input type="hidden" name="province" data-jnt-province value="<?= $kecValidK ? e($nilai('province')) : '' ?>">
        </div>
      <?php else: ?>
        <input type="hidden" name="district" data-jnt-district value="<?= e((string)($cK['district'] ?? '')) ?>">
        <input type="hidden" name="city" data-jnt-city value="<?= e((string)($cK['city'] ?? '')) ?>">
        <input type="hidden" name="province" data-jnt-province value="<?= e((string)($cK['province'] ?? '')) ?>">
      <?php endif; ?>

      <input type="hidden" name="subdistrict" value="<?= e((string)($cK['subdistrict'] ?? '')) ?>"><input type="hidden" name="postal" value="<?= e((string)($cK['postal'] ?? '')) ?>">
      <?php if (isset($kk['kurang']['hp'])): ?>
        <div class="lk-f"><label for="lk-hp">Nomor HP penerima <span class="lk-wajib">*</span></label>
          <input id="lk-hp" type="tel" name="hp_lain" inputmode="tel" required maxlength="20" value="<?= e((string)($draf['hp_lain'] ?? '')) ?>" placeholder="0812 3456 7890" autocomplete="tel">
          <small class="muted">Dihubungi kurir saat mengantar — pastikan aktif.</small></div>
      <?php endif; ?>
      <div class="lk-aksi"><button class="btn u" type="submit">Simpan &amp; lanjut</button><button class="btn p" type="button" data-lk-tutup>Nanti saja</button></div>
    </form>
  </div>
</div>
<?php endif; ?>
