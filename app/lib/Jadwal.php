<?php
/**
 * Jadwal (v29) — pekerjaan latar: kirim antrean email, notifikasi chat 10 menit, rekap bukti bayar per jam,
 * ringkasan pagi, backup mingguan ke email.
 *
 * Berjalan dengan dua cara (keduanya aman bersamaan, dikunci supaya tidak dobel):
 *  1. Cron Job cPanel (paling tepat waktu):   php /home/USER/public_html/bin/cron.php   setiap 5 menit
 *  2. Otomatis menumpang kunjungan website (admin / customer) — SETELAH halaman terkirim, paling sering 1x per menit.
 */
class Jadwal
{
    /** Dipanggil di akhir permintaan web (setelah halaman terkirim ke browser). */
    public static function latar(): void
    {
        $tanda = STORAGE_PATH . '/tmp/jadwal.terakhir';
        $t = @filemtime($tanda);
        if ($t !== false && $t > time() - 600) return;  // v32: paling sering sekali per 10 menit dari web agar navigasi menu tetap ringan
        self::jalankan(false);
    }

    /** @return array<string,int|string> ringkasan hasil tiap pekerjaan */
    public static function jalankan(bool $dariCron): array
    {
        $hasil = [];
        try {
            Util::ensureDir(STORAGE_PATH . '/tmp');
            @touch(STORAGE_PATH . '/tmp/jadwal.terakhir');
            $kunci = @fopen(STORAGE_PATH . '/tmp/jadwal.lock', 'c');
            if (!$kunci || !flock($kunci, LOCK_EX | LOCK_NB)) return ['lewati' => 'proses lain sedang berjalan'];
            try {
                @set_time_limit($dariCron ? 300 : 60);
                if ($dariCron) Settings::set('cron_terakhir', Util::now());
                foreach ([
                    'chat_admin'    => fn() => Notif::chatBelumDibaca(),
                    'chat_customer' => fn() => Notif::chatKeCustomer(),
                    'bukti'         => fn() => Notif::buktiPerJam(),
                    'customer'      => fn() => Notif::customerBaru(),
                    'pagi'          => fn() => Notif::ringkasanPagi(),
                    'backup_email'  => fn() => self::backupMingguan(),
                    'kirim_email'   => fn() => Mailer::prosesAntrean($dariCron ? 40 : 3),
                    'bersih_chat'   => fn() => Chat::bersihkan(),
                    // v30
                    'persetujuan'   => fn() => Persetujuan::kedaluwarsakan(),
                    'pengumuman'    => fn() => Pengumuman::jalankan($dariCron),
                    'pengingat'     => fn() => Pengingat::tagihan(),
                    'restock'       => fn() => Pengingat::restock(),
                ] as $nama => $fn) {
                    try { $hasil[$nama] = $fn(); }
                    catch (Throwable $e) { $hasil[$nama] = 'gagal: ' . $e->getMessage(); @error_log('Jadwal ' . $nama . ': ' . $e->getMessage()); }
                }
            } finally { flock($kunci, LOCK_UN); fclose($kunci); }
        } catch (Throwable $e) { @error_log('Jadwal: ' . $e->getMessage()); }
        return $hasil;
    }

    /** Cron cPanel aktif? (pernah jalan dalam 20 menit terakhir) */
    public static function cronAktif(): bool
    {
        $t = Settings::get('cron_terakhir', '');
        return $t !== '' && strtotime($t) > time() - 1200;
    }

    // ------------------------------------------------------------------ #15 backup mingguan ke email

    public static function backupEmailAktif(): bool { return Settings::bool('backup_email_aktif', false); }

    /** Kirim backup database ke email Owner sekali seminggu. @return int 1 bila diantre */
    public static function backupMingguan(bool $paksa = false): int
    {
        if (!$paksa && (!self::backupEmailAktif() || !Mailer::aktif())) return 0;
        $akhir = Settings::get('backup_email_at', '');
        if (!$paksa && $akhir !== '' && strtotime($akhir) > time() - 7 * 86400) return 0;
        $ke = trim(Settings::get('backup_email_ke', ''));
        if (!Mailer::alamatValid($ke)) {
            $ke = (string)Db::val("SELECT email FROM users WHERE role = 'owner' AND active = 1 AND email IS NOT NULL AND email <> '' ORDER BY id LIMIT 1", [], '');
        }
        if (!Mailer::alamatValid($ke)) return 0;
        Settings::set('backup_email_at', Util::now());   // dicatat dulu: gagal tidak diulang setiap menit
        @set_time_limit(240);
        try {
            // pakai backup otomatis harian yang masih baru (≤ 6 jam); kalau tidak ada, buat sekarang (ikut dirotasi, tidak menumpuk)
            $f = '';
            foreach (Backup::listFiles() as $b) {
                if (str_contains($b['file'], '-auto.') && strtotime($b['time']) > time() - 6 * 3600) { $f = STORAGE_PATH . '/backups/' . $b['file']; break; }
            }
            if ($f === '') { $f = Backup::create('otomatis'); Backup::putarOtomatis(7); }
        } catch (Throwable $e) {
            Notif::sistem('Backup mingguan gagal dibuat', '<p>Backup database untuk email mingguan gagal dibuat: ' . e($e->getMessage()) . '</p>', 'backup-gagal');
            return 0;
        }
        $ukuran = (int)@filesize($f);
        if ($ukuran > 10 * 1048576) {
            Notif::sistem('Backup terlalu besar untuk email', '<p>Backup mingguan berukuran ' . e(Perawatan::ukuran($ukuran)) . ', lebih dari batas lampiran email 10 MB, jadi tidak dikirim. '
                . 'Backup tetap tersimpan di hosting (menu Pengaturan › Backup &amp; Keamanan) — silakan unduh manual.</p>', 'backup-besar');
            return 0;
        }
        $isi = '<p>Terlampir backup database mingguan (' . e(Perawatan::ukuran($ukuran)) . ', dibuat ' . e(Util::fmtDateTime(Util::now())) . ').</p>'
             . '<p>Simpan email ini. Kalau suatu saat hosting bermasalah, file ini bisa di-<b>Import</b> lewat phpMyAdmin.</p>'
             . '<p style="color:#B02F22"><b>Penting:</b> file ini berisi seluruh data bisnis — jangan diteruskan ke orang lain.</p>';
        return Mailer::antre('backup', $ke, '🗄️ Backup mingguan ' . Settings::get('business_name') . ' — ' . Util::fmtDate(Util::today()),
            Mailer::bungkus('Backup database mingguan', $isi), 'backup:' . Util::today(), null, $f) ? 1 : 0;
    }
}
