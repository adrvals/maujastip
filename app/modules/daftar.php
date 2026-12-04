<?php
/**
 * v29 — Pendaftaran customer baru dari website: maujastipih.com/daftar (dan kotak "Customer baru?" di bawah Cek Invoice).
 * Fungsi portal_* (izinkan, mark, dst.) ada di modul portal.
 */
require_once APP_PATH . '/modules/portal.php';

const DAFTAR_DRAF_MENIT = 30;

function act_daftar_index(): void
{
    $cidAktif = function_exists('portal_cid_login') ? portal_cid_login() : 0;
    if ($cidAktif > 0) {
        $cAktif = CustomerRepo::find($cidAktif) ?: [];
        Util::redirect(PortalAkun::pinWajib($cAktif) ? url('portal/pin', ['cid' => $cidAktif]) : url('portal/invoices', ['cid' => $cidAktif]));
    }
    Visit::catat('daftar');
    Referral::tangkap();   // tautan ajak teman: maujastipih.com/daftar?ref=KODE
    if (!Daftar::aktif()) {
        Util::flash('info', 'Pendaftaran lewat website sedang ditutup. Untuk order pertama, hubungi admin ya.');
        Util::redirect(url('portal'));
    }
    if (Util::isPost()) daftar_proses();

    $draf = daftar_draf();
    $langkah = (string)($_SESSION['daftar_langkah'] ?? 'form');
    if ($langkah === 'mirip' && (!$draf || empty($draf['calon']))) $langkah = 'form';
    $_SESSION['daftar_t'] = time();   // jebakan bot: formulir yang dikirim < 3 detik setelah dibuka dianggap bot
    $kode = $draf['kode'] ?? Referral::kodeSesi();
    $pengajak = $kode !== '' ? Referral::cariKode($kode) : null;
    View::render('portal/daftar', [
        'draf' => $draf ?: ['nama' => '', 'wa' => '', 'tiktok' => '', 'kota' => '', 'kode' => $kode],
        'langkah' => $langkah,
        'pengajak' => $pengajak ? (string)$pengajak['invoice_name'] : '',
        'kodeDariTautan' => Referral::kodeSesi() !== '',
    ], 'Daftar Customer Baru', 'layout/portal');
}

/** Data isian yang sedang diproses (disimpan di sesi maks. 30 menit). */
function daftar_draf(): ?array
{
    $d = $_SESSION['daftar_draf'] ?? null;
    if (!is_array($d) || (int)($d['t'] ?? 0) < time() - DAFTAR_DRAF_MENIT * 60) { unset($_SESSION['daftar_draf'], $_SESSION['daftar_langkah']); return null; }
    return $d;
}

function daftar_selesai_sesi(): void { unset($_SESSION['daftar_draf'], $_SESSION['daftar_langkah'], $_SESSION['daftar_t']); }

function daftar_proses(): void
{
    $kembali = url('daftar');
    $aksi = (string)Util::post('aksi', 'cek');
    try {
        if ($aksi === 'ulang') { daftar_selesai_sesi(); Util::redirect($kembali); }

        if ($aksi === 'cek') {
            // jebakan bot: kolom tersembunyi yang selalu kosong bila diisi manusia, dan waktu isi minimal 3 detik
            if (trim((string)Util::post('website', '')) !== '' || (int)($_SESSION['daftar_t'] ?? 0) > time() - 3) {
                Util::flash('warn', 'Coba lagi ya — isi formulirnya pelan-pelan.');
                Util::redirect($kembali);
            }
            if (!Batas::boleh('daftarcek:' . Util::ip(), Daftar::MAKS_CEK_IP, 3600)) throw new RuntimeException('Terlalu banyak percobaan dari jaringan ini. Coba lagi 1 jam lagi, atau chat admin.');
            $d = Daftar::periksa($_POST);
            $_SESSION['daftar_draf'] = $d + ['t' => time(), 'calon' => []];
            // LAPIS 1: nomor WA / username TikTok sudah terdaftar → masuk, bukan daftar baru
            if ($ada = Daftar::pemilikWa($d['wa'])) daftar_ke_akun((int)$ada['id'], 'wa');
            if ($ada = Daftar::pemilikTiktok($d['tiktok'])) daftar_ke_akun((int)$ada['id'], 'tiktok');
            // LAPIS 2: nama mirip → tanya dulu "Apakah ini kamu?"
            $calon = Daftar::mirip($d['nama']);
            if ($calon) {
                $_SESSION['daftar_draf']['calon'] = $calon;
                $_SESSION['daftar_langkah'] = 'mirip';
                Util::redirect($kembali . '#mirip');
            }
            daftar_buat($d, 0);
        }

        $draf = daftar_draf();
        if (!$draf) { Util::flash('warn', 'Isian sudah kedaluwarsa. Isi ulang ya.'); Util::redirect($kembali); }
        $calonId = array_map(fn($c) => (int)$c['id'], (array)($draf['calon'] ?? []));

        if ($aksi === 'ini') {
            // "Ya, ini saya" → masuk ke akun lama (tetap wajib PIN / kode verifikasi)
            $cid = (int)Util::post('cid', 0);
            if (!in_array($cid, $calonId, true)) Util::redirect($kembali);
            daftar_ke_akun($cid, 'nama');
        }
        if ($aksi === 'bukan') {
            // "Bukan, saya customer baru" → dibuat, ditandai kemungkinan dobel dengan calon termirip (dicek admin)
            daftar_buat($draf, $calonId[0] ?? 0);
        }
    } catch (DaftarSudahAdaException $e) {
        daftar_ke_akun($e->customerId, $e->sebab);
    } catch (Throwable $e) {
        $_SESSION['daftar_langkah'] = 'form';
        Util::flash('error', e($e->getMessage()));
    }
    Util::redirect($kembali);
}

/** Sudah punya akun → buka layar verifikasi akun itu (PIN / 4 digit WA). */
function daftar_ke_akun(int $cid, string $sebab): void
{
    $c = CustomerRepo::resolve($cid);
    if (!$c) Util::redirect(url('daftar'));
    daftar_selesai_sesi();
    portal_izinkan((int)$c['id']);
    $pesan = match ($sebab) {
        'wa'     => 'Nomor WhatsApp itu <b>sudah terdaftar</b> — kamu sudah punya akun, jadi tidak perlu daftar lagi. Masuk dengan PIN / kode di bawah ya.',
        'tiktok' => 'Username TikTok itu <b>sudah terdaftar</b>. Kalau ini akunmu, masuk dengan PIN / kode di bawah. Bukan akunmu? Chat admin ya.',
        default  => 'Oke, kita pakai akunmu yang sudah ada. Masuk dengan PIN / kode di bawah ya.',
    };
    Util::flash('info', $pesan);
    Audit::log('daftar_web_diarahkan', 'customer', (int)$c['id'], null, ['sebab' => $sebab], 'Pendaftaran diarahkan ke akun yang sudah ada');
    Util::redirect(url('portal/verify', ['cid' => (int)$c['id']]));
}

function daftar_buat(array $d, int $dobelId): void
{
    if (!Batas::boleh('daftarbuat:' . Util::ip(), Daftar::MAKS_BUAT_IP, 86400)) {
        throw new RuntimeException('Sudah ada beberapa akun baru dari jaringan ini hari ini. Kalau mau daftar lagi, chat admin ya.');
    }
    $id = Daftar::buat($d, $dobelId);
    daftar_selesai_sesi();
    portal_mark($id);
    try { PortalAkun::catatLogin($id); } catch (Throwable $e) {}
    $_SESSION['daftar_baru'] = $id;   // sambutan + info voucher selamat datang di halaman invoice (sekali)
    Util::flash('ok', 'Akun kamu sudah jadi 🎉 Sekarang buat <b>PIN 6 angka</b> supaya data belanjamu aman.');
    Util::redirect(url('portal/pin', ['cid' => $id]));
}
