<div class="page-head">
  <h1>🧮 Kalkulator Harga Jastip &amp; Perbandingan Toko</h1>
  <div class="btn-group">
    <a class="btn sm primary" href="<?= e(url('kalkulator/database')) ?>">📚 Database Harga Barang</a>
    <a class="btn ghost sm" href="<?= e(url('orders/bulk')) ?>">✎ Tulis Cepat</a>
    <a class="btn ghost sm" href="<?= e(url('orders')) ?>">Daftar Order</a>
    <a class="btn ghost sm" href="<?= e(url('packing/belanja')) ?>">Daftar Belanja</a>
  </div>
</div>

<div class="card" style="max-width:680px;margin:0 auto">
  <div class="bd">
    <?php View::partial('kalkulator/_widget', ['kd' => [
        'trip_id' => $trip_id, 'trip_nama' => $trip_nama, 'ccy' => $ccy,
        'kurs' => $kurs, 'cost_trip' => $cost_trip, 'target_kg' => $target_kg,
        'sudah_diatur' => $sudah_diatur ?? false,
        'terpakai_kg' => $terpakai_kg ?? 0, 'total_pcs' => $total_pcs ?? 0,
        'pengeluaran_nyata' => $pengeluaran_nyata, 'items' => $items ?? [],
        'histori_ref' => $histori_ref ?? [],
        'pilihan_trip' => $pilihan_trip ?? TripKerja::pilihan(),
    ], 'idSuf' => 'halaman']); ?>
  </div>
</div>
