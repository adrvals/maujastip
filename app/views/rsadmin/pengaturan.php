<div class="page-head"><h1>Pengaturan Ready Stock</h1><a class="btn ghost" href="<?= e(url('rsadmin')) ?>">← Kembali</a></div>
<form method="post" action="<?= e(url('rsadmin/pengaturan')) ?>" class="card"><?= Util::csrfField() ?><div class="bd">
  <label class="chk"><input type="checkbox" name="rs_aktif" value="1" <?= ReadyStock::aktif() ? 'checked' : '' ?>> <b>Etalase Ready Stock dibuka</b> (menu muncul di website)</label>
  <div class="grid g2" style="margin-top:10px">
    <div class="field"><label>Batas bayar setelah dikonfirmasi (menit)</label><input name="rs_bayar_menit" inputmode="numeric" value="<?= (int)ReadyStock::bayarMenit() ?>"><div class="hint">Hanya untuk pesanan saat tidak ada trip. 120 = 2 jam. Saat trip berjalan pesanan langsung di-keep tanpa batas ini.</div></div>
    <div class="field"><label>Batas tunggu konfirmasi admin (jam)</label><input name="rs_admin_jam" inputmode="numeric" value="<?= (int)ReadyStock::adminJam() ?>"><div class="hint">Pesanan yang tidak dikonfirmasi selama ini otomatis batal, stok kembali dijual.</div></div>
    <div class="field"><label>Maksimal beli per barang per pesanan</label><input name="rs_maks_qty" inputmode="numeric" value="<?= (int)ReadyStock::maksQty() ?>"></div>
    <div class="field"><label>Batas nilai pesanan belum lunas per customer (Rp)</label><input name="rs_maks_tahan" inputmode="numeric" value="<?= (int)ReadyStock::maksTahan() ?>"><div class="hint">Mencegah satu akun menahan semua stok tanpa membayar. Total pesanan Ready Stock yang belum lunas satu customer tidak boleh melewati ini. 0 = tanpa batas.</div></div>
  </div>
</div><div class="ft"><button class="btn" type="submit">Simpan</button></div></form>
<div class="card"><div class="bd"><p class="muted" style="margin:0;font-size:.88rem">Mengatur barang yang dijual (foto, harga, harga coret, akhir sale, posting) lewat menu <a href="<?= e(url('stoklebih/fisik')) ?>">Stok lebih → Stok fisik</a>.</p></div></div>
