<?php /** Checkout Ready Stock. $isi, $cid, $c, $invTrip, $daftar, $adaReferral, $mode */ ?>
<section class="phero"><div class="w"><div><span class="eb">READY STOCK</span><h1>Checkout</h1></div></div></section>
<div class="w rs-wrap rs-co">
  <div>
    <div class="kartu"><h3>Pesananmu</h3>
      <?php foreach ($isi['baris'] as $b): ?><div class="rs-baris r"><span class="nm"><b><?= e($b['s']['item_name']) ?></b><small class="muted"><?= (int)$b['qty'] ?> × <?= e(Util::rp($b['harga'])) ?></small></span><b class="hrg"><?= e(Util::rp($b['subtotal'])) ?></b></div><?php endforeach; ?>
      <div class="rs-total in"><span>Total barang</span><b><?= e(Util::rp($isi['total'])) ?></b></div>
      <a class="muted" href="<?= e(url('rs/keranjang')) ?>">Ubah keranjang</a>
    </div>

    <?php if ($mode['mode'] === 'trip'): ?>
      <div class="kartu rs-info trip"><span class="rs-ic">✈️</span><div><b>Digabung ke invoice trip<?= !empty($mode['trip']['name']) ? ' ' . e($mode['trip']['name']) : '' ?></b>
        <span class="muted"> — tampil di bawah garis "Ready Stock" pada invoice yang sama<?= $invTrip ? ' (' . e($invTrip['number']) . ')' : '' ?>. Satu total, satu pembayaran, dikirim bareng. Barang langsung di-keep untukmu.</span></div></div>
    <?php else: ?>
      <div class="kartu rs-info"><span class="rs-ic">📦</span><div><b>Admin konfirmasi dulu</b><span class="muted">, setelah itu kamu punya <?= ReadyStock::bayarTeks() ?> untuk membayar; lewat dari itu stok kembali dijual. Stok langsung di-keep begitu kamu memesan.</span></div></div>
    <?php endif; ?>
  </div>

  <div>
  <?php if ($cid && $c): ?>
    <div class="kartu"><h3>Kirim pesanan</h3>
      <p class="muted" style="margin:0 0 10px">Atas nama <b><?= e($c['invoice_name']) ?></b></p>
      <form class="form" method="post" action="<?= e(url('rs/checkout')) ?>"><?= Util::csrfField() ?>
        <input type="hidden" name="aksi" value="pesan"><input type="hidden" name="total_lihat" value="<?= (int)$isi['total'] ?>">
        <div class="p2"><label for="co-cat">Catatan <em>(boleh kosong)</em></label><textarea id="co-cat" name="catatan" maxlength="500" rows="2" placeholder="Misal: warna / ukuran"></textarea></div>
        <button class="btn u" type="submit">Pesan sekarang</button>
      </form>
    </div>
  <?php else: ?>
    <div class="kartu"><h3>Sudah punya akun?</h3>
      <p class="muted" style="margin:0 0 10px">Cari namamu di kotak <b>Cek Invoice</b> lalu masukkan PIN. Setelah masuk kamu otomatis kembali ke halaman ini.</p>
      <a class="btn u" href="<?= e(url('portal') . '#cek') ?>">Masuk dengan akun lama</a></div>
    <div class="kartu" id="daftar"><h3>Belum punya akun? Daftar</h3>
      <form class="form" method="post" action="<?= e(url('rs/daftar')) ?>" autocomplete="on"><?= Util::csrfField() ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <div class="p2"><label for="dg-nama">Nama lengkap *</label><input id="dg-nama" name="nama" required maxlength="100" value="<?= e($daftar['nama']) ?>" autocomplete="name"></div>
        <div class="p2"><label for="dg-email">Email *</label><input id="dg-email" name="email" type="email" required maxlength="150" value="<?= e($daftar['email']) ?>" autocomplete="email"></div>
        <div class="p2"><label for="dg-wa">Nomor HP aktif (WhatsApp) *</label><input id="dg-wa" name="wa" type="tel" inputmode="tel" required maxlength="20" placeholder="0812xxxxxxxx" value="<?= e($daftar['wa']) ?>" autocomplete="tel"></div>
        <div class="p2"><label for="dg-pin">Buat PIN (untuk masuk nanti) *</label><input id="dg-pin" name="pin_baru" type="password" inputmode="numeric" required maxlength="12" autocomplete="new-password"></div>
        <div class="p2"><label for="dg-pin2">Ulangi PIN *</label><input id="dg-pin2" name="pin_ulang" type="password" inputmode="numeric" required maxlength="12" autocomplete="new-password"></div>
        <?php if ($adaReferral): ?><div class="p2"><label for="dg-ref">Kode referral <em>(boleh kosong)</em></label><input id="dg-ref" name="ref" maxlength="30" value="<?= e($daftar['ref']) ?>" style="text-transform:uppercase"></div><?php endif; ?>
        <label class="cek"><input type="checkbox" name="setuju" value="1" required> Saya setuju datanya dipakai untuk memproses pesanan &amp; pengiriman.</label>
        <button class="btn u" type="submit">Daftar &amp; lanjut</button>
      </form>
    </div>
  <?php endif; ?>
  </div>
</div>
