<?php
/** Daftar tunggu (waitlist) program Reseller (v1.7.12). Halaman publik hanya mengumpulkan nomor WhatsApp; admin menghubungi manual. */
class Reseller
{
    public const STATUS = ['baru' => 'Baru', 'dihubungi' => 'Sudah dihubungi'];

    /** @return string 'baru' | 'sudah' (nomor itu sudah terdaftar sebelumnya) */
    public static function gabung(string $wa, string $nama, string $sumber = 'web'): string
    {
        if (!Util::phoneValid($wa)) throw new InvalidArgumentException('Nomor WhatsApp belum benar. Contoh: 0812xxxxxxx');
        $p = Util::normPhone($wa);
        $nama = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($nama))), 0, 100);
        $ada = Db::first('SELECT id, name FROM reseller_waitlist WHERE wa = ? ORDER BY id LIMIT 1', [$p]);
        if ($ada) {
            if ($nama !== '' && trim((string)$ada['name']) === '') Db::update('reseller_waitlist', ['name' => $nama], 'id = :id', ['id' => (int)$ada['id']]);
            return 'sudah';
        }
        if (!Batas::boleh('reseller:' . Util::ip(), 6, 3600)) throw new RuntimeException('Terlalu sering mendaftar. Coba lagi nanti ya.');
        Db::insert('reseller_waitlist', ['wa' => $p, 'name' => $nama !== '' ? $nama : null, 'status' => 'baru', 'source' => $sumber,
            'ip' => Util::ip(), 'created_at' => Util::now()]);
        return 'baru';
    }

    public static function jumlahBaru(): int
    {
        try { return (int)Db::val("SELECT COUNT(*) FROM reseller_waitlist WHERE status = 'baru'"); } catch (Throwable $e) { return 0; }
    }

    public static function daftar(string $status = '', string $q = ''): array
    {
        $w = ['1=1']; $a = [];
        if (isset(self::STATUS[$status])) { $w[] = 'status = ?'; $a[] = $status; }
        if ($q !== '') {
            $w[] = '(LOWER(COALESCE(name, \'\')) LIKE ? OR wa LIKE ?)';
            $a[] = '%' . mb_strtolower($q) . '%'; $a[] = '%' . (preg_replace('/\D/', '', $q) ?: '#') . '%';
        }
        return Db::all('SELECT * FROM reseller_waitlist WHERE ' . implode(' AND ', $w) . ' ORDER BY id ASC LIMIT 2000', $a);   // v30: urutan daftar (yang duluan di atas)
    }

    public static function tandai(int $id, string $status, string $catatan = ''): void
    {
        if (!isset(self::STATUS[$status])) throw new InvalidArgumentException('Status tidak dikenal.');
        $r = Db::first('SELECT * FROM reseller_waitlist WHERE id = ?', [$id]);
        if (!$r) throw new InvalidArgumentException('Data tidak ditemukan.');
        Db::update('reseller_waitlist', ['status' => $status, 'contacted_at' => $status === 'dihubungi' ? Util::now() : null,
            'note' => mb_substr(trim($catatan), 0, 500) ?: ($r['note'] ?? null)], 'id = :id', ['id' => $id]);
        Audit::log('reseller_status', 'reseller_waitlist', $id, ['status' => $r['status']], ['status' => $status], (string)$r['wa']);
    }

    public static function hapus(int $id): void
    {
        $r = Db::first('SELECT * FROM reseller_waitlist WHERE id = ?', [$id]);
        if (!$r) return;
        Db::run('DELETE FROM reseller_waitlist WHERE id = ?', [$id]);
        Audit::log('reseller_hapus', 'reseller_waitlist', $id, $r, null, (string)$r['wa']);
    }
}
