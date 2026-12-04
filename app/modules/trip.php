<?php
/** v1.7.9: memilih "buku trip" yang dibuka di halaman kerja admin. */
function act_trip_pilih(): void
{
    if (!Auth::check()) Util::redirect(Util::url('login'));
    $id = (int)Util::get('id', 0);
    if ($id === 0 || TripRepo::find($id)) TripKerja::pilih($id);
    // ke=modul (mis. invoices) + beberapa saringan: dipakai tautan dari Dashboard ("buka buku trip itu, lalu tampilkan ...")
    $ke = preg_replace('/[^a-z\/_]/', '', strtolower((string)Util::get('ke', '')));
    if ($ke !== '') {
        $p = [];
        foreach (['bayar', 'status', 'tab'] as $k) if (Util::get($k, '') !== '') $p[$k] = (string)Util::get($k, '');
        Util::redirect(Util::url($ke, $p));
    }
    // kembali hanya ke halaman di aplikasi ini (alamat relatif berawalan "?" atau "/")
    $kembali = (string)Util::get('kembali', '');
    $ok = $kembali !== '' && preg_match('#^(/[^/\\\\]|\?)#', $kembali) && !str_contains($kembali, '//') && !preg_match('/[\x00-\x1f\x7f\\\\]/', $kembali);
    Util::redirect($ok ? $kembali : Util::url('dashboard'));
}
