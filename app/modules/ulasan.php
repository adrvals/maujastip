<?php
/** Ulasan (v1.7.7): kurasi ulasan/kritik/saran customer & rekomendasi trip. Hanya yang dicentang yang tampil di beranda. */
function act_ulasan_index(): void
{
    $tab = (string)Util::get('tab', 'semua');
    if (!in_array($tab, ['semua', 'baru', 'belum', 'tampil', 'rekom'], true)) $tab = 'semua';
    $jenis = (string)Util::get('jenis', '');
    $d = ['tab' => $tab, 'jenis' => $jenis, 'rows' => [], 'rekom' => [],
          'hitung' => [
              'semua' => (int)Db::val('SELECT COUNT(*) FROM customer_reviews', [], 0),
              'baru' => (int)Db::val('SELECT COUNT(*) FROM customer_reviews WHERE dibaca_at IS NULL', [], 0),
              'tampil' => (int)Db::val('SELECT COUNT(*) FROM customer_reviews WHERE tampil = 1', [], 0),
              'rekom' => (int)Db::val('SELECT COUNT(*) FROM trip_rekomendasi', [], 0),
              'rekom_baru' => (int)Db::val('SELECT COUNT(*) FROM trip_rekomendasi WHERE dibaca_at IS NULL', [], 0),
          ]];
    if ($tab === 'rekom') $d['rekom'] = Ulasan::rekomendasiPerNegara();
    else $d['rows'] = Ulasan::daftar($tab, $jenis);
    View::render('ulasan/index', $d, 'Ulasan');
}

/** Centang / cabut centang "tampil di website". */
function act_ulasan_atur(): void
{
    if (!Util::isPost()) Util::redirect(url('ulasan'));
    try {
        $tampil = (string)Util::post('tampil', '0') === '1';
        Ulasan::atur((int)Util::post('id', 0), $tampil);
        Util::flash('ok', $tampil ? 'Tampil di halaman utama website ✓' : 'Disembunyikan dari website.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(ulasan_balik());
}

function act_ulasan_baca(): void
{
    if (!Util::isPost()) Util::redirect(url('ulasan'));
    if ((string)Util::post('semua', '') === '1') Ulasan::tandaiSemuaDibaca();
    else Ulasan::tandaiDibaca((int)Util::post('id', 0), (string)Util::post('tipe', '') === 'rekom' ? 'rekomendasi' : 'ulasan');
    Util::redirect(ulasan_balik());
}

/** Kembali ke tab yang sama; hanya alamat dalam menu ini yang diterima (bukan alamat luar). */
function ulasan_balik(): string
{
    $tab = (string)Util::post('tab', 'semua');
    if (!in_array($tab, ['semua', 'baru', 'belum', 'tampil', 'rekom'], true)) $tab = 'semua';
    $jenis = (string)Util::post('jenis', ''); if (!isset(Ulasan::JENIS[$jenis])) $jenis = '';
    return url('ulasan', array_filter(['tab' => $tab, 'jenis' => $jenis], fn($v) => $v !== ''));
}
