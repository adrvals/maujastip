<?php
/** Backup - cadangan database ke storage/backups (SQLite: salin file, MySQL: dump SQL). */
class Backup
{
    public static function create(string $note = ''): string
    {
        $dir = STORAGE_PATH . '/backups';
        Util::ensureDir($dir);
        $stamp = date('Ymd-His') . '-' . bin2hex(random_bytes(4));   // v1.9.3: akhiran acak — nama berkas tidak bisa ditebak
        if (!Db::isMysql()) {
            $cfg = require CONFIG_FILE;
            $src = $cfg['db']['path'] ?? (STORAGE_PATH . '/db.sqlite');
            $dest = $dir . '/backup-' . $stamp . ($note === 'otomatis' ? '-auto' : '') . '.sqlite';
            Db::pdo()->exec("VACUUM INTO " . Db::pdo()->quote($dest));
            Audit::log('backup_dibuat', 'sistem', basename($dest), null, ['ukuran' => filesize($dest)], $note);
            return $dest;
        }
        // v1.9.3: dimampatkan (.sql.gz, bisa langsung diimpor phpMyAdmin) — ukuran ~10x lebih kecil, kuota hosting tidak cepat habis
        $gz = function_exists('gzopen');
        $dest = $dir . '/backup-' . $stamp . ($note === 'otomatis' ? '-auto' : '') . ($gz ? '.sql.gz' : '.sql');
        $fh = $gz ? gzopen($dest, 'wb6') : fopen($dest, 'w');
        $fwrite = fn($h, $str) => $gz ? gzwrite($h, $str) : fwrite($h, $str);
        // v1.9.2: SET NAMES wajib — tanpa ini huruf non-ASCII (é, emoji, aksara lain) menjadi rusak saat backup dipulihkan lewat mysql / phpMyAdmin
        $fwrite($fh, "-- Backup Sistem Jastip " . Util::now() . "\n/*!40101 SET NAMES utf8mb4 */;\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach (array_keys(Schema::tables()) as $t) {
            if (!Db::tableExists($t)) continue;
            $create = Db::first('SHOW CREATE TABLE ' . Db::q($t));
            $fwrite($fh, "\nDROP TABLE IF EXISTS " . Db::q($t) . ";\n" . ($create['Create Table'] ?? '') . ";\n");
            // v1.9.2: baca per 400 baris (urut id) supaya tabel besar (audit log, order) tidak menghabiskan memori
            $akhir = 0;
            while (true) {
                $rows = Db::all('SELECT * FROM ' . Db::q($t) . ' WHERE id > ? ORDER BY id ASC LIMIT 400', [$akhir]);
                if (!$rows) break;
                $cols = implode(',', array_map([Db::class, 'q'], array_keys($rows[0])));
                $baris = [];
                foreach ($rows as $r) {
                    $baris[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : Db::pdo()->quote((string)$v), array_values($r))) . ')';
                    $akhir = (int)$r['id'];
                }
                $fwrite($fh, "INSERT INTO " . Db::q($t) . " ($cols) VALUES\n" . implode(",\n", $baris) . ";\n");
                unset($rows, $baris);
            }
        }
        $fwrite($fh, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        $gz ? gzclose($fh) : fclose($fh);
        Audit::log('backup_dibuat', 'sistem', basename($dest), null, ['ukuran' => filesize($dest)], $note);
        return $dest;
    }

    /** v1.9.2: backup harian otomatis dinyalakan? (bawaan: ya) */
    public static function otomatisAktif(): bool { return Settings::bool('backup_otomatis', true); }

    /** Backup otomatis terakhir (Y-m-d H:i:s) atau ''. */
    public static function terakhirOtomatis(): string
    {
        foreach (self::listFiles() as $f) if (str_contains($f['file'], '-auto.')) return $f['time'];
        return '';
    }

    /**
     * v1.9.2: buat backup bila hari ini belum ada. Dipanggil dari permintaan admin (dijalankan SETELAH halaman terkirim, jadi tidak
     * memperlambat). Aman: dikunci supaya tidak ganda, gagal tidak mengganggu, dan hanya 14 backup otomatis terbaru yang disimpan.
     * @return string|null jalur berkas bila dibuat
     */
    public static function otomatisHarian(): ?string
    {
        try {
            if (!self::otomatisAktif()) return null;
            $dir = STORAGE_PATH . '/backups';
            Util::ensureDir($dir);
            if (glob($dir . '/backup-' . date('Ymd') . '-*-auto.*')) return null;
            $kunci = @fopen($dir . '/.lock', 'c');
            if (!$kunci || !flock($kunci, LOCK_EX | LOCK_NB)) return null;           // proses lain sedang membuat
            try {
                // percobaan gagal tidak diulang tiap klik: jeda 30 menit
                $coba = (int)Settings::get('backup_coba_terakhir', '0');
                if ($coba > time() - 1800) return null;
                Settings::set('backup_coba_terakhir', (string)time());
                @set_time_limit(180);
                $f = self::create('otomatis');
                self::putarOtomatis(7);
                return $f;
            } finally { flock($kunci, LOCK_UN); fclose($kunci); }
        } catch (Throwable $e) {
            @error_log('Backup otomatis gagal: ' . $e->getMessage());
            try { Notif::sistem('Backup otomatis harian gagal', '<p>Backup otomatis hari ini gagal dibuat: <b>' . e($e->getMessage()) . '</b></p><p>Coba buat backup manual di Pengaturan › Backup &amp; Keamanan. Kalau tetap gagal, cek sisa ruang disk hosting.</p>', 'backup-harian'); } catch (Throwable $e2) {}
            return null;
        }
    }

    /** Hapus backup otomatis lama; simpan $simpan terbaru. Backup manual tidak pernah dihapus di sini. */
    public static function putarOtomatis(int $simpan): int
    {
        $auto = array_values(array_filter(self::listFiles(), fn($f) => str_contains($f['file'], '-auto.')));
        $n = 0;
        foreach (array_slice($auto, $simpan) as $f) if (@unlink(STORAGE_PATH . '/backups/' . $f['file'])) $n++;
        return $n;
    }

    public static function listFiles(): array
    {
        $dir = STORAGE_PATH . '/backups';
        Util::ensureDir($dir);
        $out = [];
        foreach (glob($dir . '/backup-*') ?: [] as $f) {
            $out[] = ['file' => basename($f), 'size' => filesize($f), 'time' => date('Y-m-d H:i:s', filemtime($f))];
        }
        usort($out, fn($a, $b) => strcmp($b['time'], $a['time']));
        return $out;
    }
}
