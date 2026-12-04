<?php
/**
 * Konten Website (CMS) — semua isi halaman customer diubah dari sini, tanpa menyentuh kode.
 * Desain (maskot, layout, warna, ikon, huruf) terkunci dan tidak ada di menu ini.
 */
function konten_render(string $hal, array $data, string $judul): void
{
    View::render('konten/' . $hal, $data + ['hal' => $hal], 'Konten Website · ' . $judul);
}

function act_konten_index(): void
{
    konten_render('index', [
        'ringkas' => [
            'customer' => Konten::angkaCustomer(),
            'customer_nyata' => (int)Db::val("SELECT COUNT(*) FROM customers WHERE merged_into IS NULL OR merged_into = 0", [], 0),
            'trip_aktif' => (int)Db::val("SELECT COUNT(*) FROM trips WHERE archived_at IS NULL AND pub_show = 1 AND pub_status = 'BUKA'", [], 0),
            'request' => (int)Db::val('SELECT COUNT(*) FROM customer_requests', [], 0),
            'request_baru' => RequestRepo::jumlahBaru(),
            'testimoni' => (int)Db::val('SELECT COUNT(*) FROM web_testimonials WHERE active = 1', [], 0),
            'faq' => (int)Db::val('SELECT COUNT(*) FROM web_faqs WHERE active = 1', [], 0),
        ],
    ], 'Ringkasan');
}

/** Isian teks per kelompok (hero, tentang, keunggulan, cara, form, bayar, kanal, footer). */
function act_konten_teks(): void
{
    $grup = (string)Util::get('g', (string)Util::post('g', 'hero'));
    $skema = Konten::skema();
    if (!isset($skema[$grup])) $grup = 'hero';
    if (Util::isPost()) {
        try {
            $n = Konten::simpanKelompok($grup, $_POST);
            if ($grup === 'bayar' && !empty($_FILES['qris']['name'])) {
                $lama = Settings::get('qris_path');
                Settings::set('qris_path', Uploader::image('qris', 'branding', 1400));
                if ($lama && str_starts_with($lama, 'uploads/')) @unlink(PUBLIC_PATH . '/' . $lama);
                $n++;
            }
            if ($grup === 'bayar' && Util::post('hapus_qris') === '1') { Settings::set('qris_path', ''); $n++; }
            Util::flash('ok', $n ? 'Tersimpan — langsung tampil di website.' : 'Tidak ada perubahan.');
            Util::redirect(url('konten/teks', ['g' => $grup]));
        } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    }
    konten_render('teks', ['grup' => $grup, 'skema' => $skema], $skema[$grup]['judul']);
}

/* ------------------------------ trip ------------------------------ */
function act_konten_trip(): void
{
    konten_render('trip', [
        'trips' => Db::all('SELECT t.*, (SELECT COUNT(*) FROM invoices i WHERE i.trip_id = t.id) AS jml_inv FROM trips t
                            WHERE t.archived_at IS NULL ORDER BY t.sort ASC, t.id DESC'),
        'arsip' => (int)Db::val('SELECT COUNT(*) FROM trips WHERE archived_at IS NOT NULL', [], 0),
    ], 'Trip');
}

function act_konten_trip_simpan(): void
{
    if (!Util::isPost()) Util::redirect(url('konten/trip'));
    try {
        $d = $_POST;
        $d['cover'] = !empty($_FILES['cover']['name']) ? Uploader::image('cover', 'trips', 1400) : '';
        $id = Konten::simpanTrip((int)Util::post('id', 0), $d);
        Util::flash('ok', 'Trip tersimpan.');
        Util::redirect(url('konten/trip') . '#trip-' . $id);
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('konten/trip'));
}

function act_konten_trip_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('konten/trip'));
    $h = Konten::hapusTrip((int)Util::post('id', 0));
    Util::flash('ok', $h === 'arsip' ? 'Trip sudah dipakai invoice/order, jadi diarsipkan (disembunyikan) — data lama tetap utuh.' : 'Trip dihapus.');
    Util::redirect(url('konten/trip'));
}

/* ------------------------------ testimoni ------------------------------ */
function act_konten_testi(): void
{
    konten_render('testi', ['rows' => Konten::testimoni(true)], 'Customer & Testimoni');
}

function act_konten_testi_simpan(): void
{
    if (!Util::isPost()) Util::redirect(url('konten/testi'));
    try {
        $d = $_POST;
        $d['photo'] = !empty($_FILES['photo']['name']) ? Uploader::image('photo', 'testimoni', 400) : '';
        Konten::simpanTestimoni((int)Util::post('id', 0), $d);
        Util::flash('ok', 'Testimoni tersimpan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('konten/testi'));
}

function act_konten_testi_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('konten/testi'));
    Konten::hapusTestimoni((int)Util::post('id', 0));
    Util::flash('ok', 'Testimoni dihapus.');
    Util::redirect(url('konten/testi'));
}

/* ------------------------------ FAQ ------------------------------ */
function act_konten_faq(): void
{
    konten_render('faq', ['rows' => Konten::faq(true)], 'FAQ');
}

function act_konten_faq_simpan(): void
{
    if (!Util::isPost()) Util::redirect(url('konten/faq'));
    try {
        Konten::simpanFaq((int)Util::post('id', 0), $_POST);
        Util::flash('ok', 'FAQ tersimpan.');
    } catch (Throwable $ex) { Util::flash('error', e($ex->getMessage())); }
    Util::redirect(url('konten/faq'));
}

function act_konten_faq_hapus(): void
{
    if (!Util::isPost()) Util::redirect(url('konten/faq'));
    Konten::hapusFaq((int)Util::post('id', 0));
    Util::flash('ok', 'FAQ dihapus.');
    Util::redirect(url('konten/faq'));
}
