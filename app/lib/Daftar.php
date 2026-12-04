<?php
/**
 * Daftar (v29) — customer baru mendaftar sendiri dari website (maujastipih.com/daftar), tanpa harus menyebut nomor WA saat live.
 *
 * Anti-dobel 3 lapis:
 *  1. Nomor WA persis sama (nomor utama, nomor penerima, atau nomor tambahan) / username TikTok sama → diarahkan MASUK, tidak dibuat baru.
 *  2. Nama mirip → "Apakah ini kamu?" (nama & nomor disamarkan). Pilih "Bukan" → akun dibuat dengan tanda "kemungkinan dobel".
 *  3. Admin memeriksa tanda itu di menu Customer → Satukan, atau "Bukan dobel".
 * Anti-spam: jebakan bot (kolom tersembunyi + waktu isi minimum) dan batas per IP.
 */
class Daftar
{
    public const MAKS_CEK_IP = 15;      // pengecekan per jam per IP
    public const MAKS_BUAT_IP = 4;      // akun baru per hari per IP

    public static function aktif(): bool { return Settings::bool('daftar_aktif', true); }

    public static function normTiktok(?string $u): string
    {
        $u = strtolower(trim((string)$u));
        $u = preg_replace('~^(https?://)?(www\.)?tiktok\.com/@?~', '', $u);
        $u = ltrim($u, '@');
        $u = preg_replace('~[/?#].*$~', '', $u);
        return preg_match('/^[a-z0-9._]{2,30}$/', $u) ? $u : '';
    }

    /** Customer aktif (bukan hasil gabungan) pemilik nomor WA ini — nomor utama, nomor penerima, atau nomor tambahan. */
    public static function pemilikWa(string $wa): ?array
    {
        $n = Util::normPhone($wa);
        if (!Util::phoneValid($n)) return null;
        $id = (int)Db::val("SELECT id FROM customers WHERE (wa = ? OR recipient_wa = ?) ORDER BY (merged_into IS NULL OR merged_into = 0) DESC, id LIMIT 1", [$n, $n], 0);
        if (!$id) $id = (int)Db::val('SELECT customer_id FROM customer_contacts WHERE wa = ? ORDER BY id LIMIT 1', [$n], 0);
        return $id ? CustomerRepo::resolve($id) : null;
    }

    public static function pemilikTiktok(string $u): ?array
    {
        $u = self::normTiktok($u);
        if ($u === '') return null;
        $id = (int)Db::val('SELECT id FROM customers WHERE tiktok = ? ORDER BY id LIMIT 1', [$u], 0);
        return $id ? CustomerRepo::resolve($id) : null;
    }

    /** Nama yang sama / mirip (maks. 4), disamarkan untuk ditampilkan. */
    public static function mirip(string $nama): array
    {
        $out = [];
        $key = Util::nameKey($nama);
        if ($key === '') return [];
        $persis = Db::all("SELECT id, invoice_name, wa FROM customers WHERE name_norm = ? AND (merged_into IS NULL OR merged_into = 0) LIMIT 3", [$key]);
        foreach ($persis as $r) $out[(int)$r['id']] = $r + ['pct' => 100];
        foreach (CustomerRepo::similar($nama, 0, 6) as $r) if (!isset($out[(int)$r['id']])) $out[(int)$r['id']] = $r + ['pct' => (float)$r['similarity']];
        // nama yang memuat nama ini utuh (mis. "Sari" ↔ "Sari Dewi"), hanya bila cukup panjang
        $norm = Util::normName($nama);
        if (strlen($norm) >= 4 && count($out) < 4) {
            $like = '%' . strtr($norm, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            foreach (Db::all("SELECT id, invoice_name, wa FROM customers WHERE (merged_into IS NULL OR merged_into = 0) AND LOWER(invoice_name) LIKE ? ESCAPE '!' LIMIT 4", [$like]) as $r) {
                if (!isset($out[(int)$r['id']])) $out[(int)$r['id']] = $r + ['pct' => 80];
            }
        }
        uasort($out, fn($a, $b) => $b['pct'] <=> $a['pct']);
        $hasil = [];
        foreach (array_slice($out, 0, 4, true) as $id => $r) {
            $hasil[] = ['id' => (int)$id, 'nama' => self::samarNama((string)$r['invoice_name']), 'wa' => Util::phoneValid((string)$r['wa']) ? Util::maskPhoneAcak((string)$r['wa'], (string)$id) : 'nomor belum tersimpan',
                        'persis' => (float)$r['pct'] >= 100];
        }
        return $hasil;
    }

    /** "Sari Dewi" → "Sa** De**" */
    public static function samarNama(string $n): string
    {
        $kata = preg_split('/\s+/u', trim($n)) ?: [];
        $o = [];
        foreach ($kata as $k) {
            $p = mb_strlen($k);
            $o[] = $p <= 2 ? mb_substr($k, 0, 1) . '•' : mb_substr($k, 0, 2) . str_repeat('•', min(5, $p - 2));
        }
        return implode(' ', $o);
    }

    /**
     * Periksa isian formulir. @return array{nama:string,wa:string,tiktok:string,kota:string,kode:string}
     * @throws InvalidArgumentException
     */
    public static function periksa(array $in): array
    {
        $s = fn(string $k) => is_scalar($in[$k] ?? null) ? trim((string)$in[$k]) : '';
        $nama = preg_replace('/\s+/u', ' ', $s('nama'));
        if (mb_strlen($nama) < 2) throw new InvalidArgumentException('Isi nama kamu (minimal 2 huruf) — nama ini yang dipakai di invoice.');
        if (mb_strlen($nama) > 60) throw new InvalidArgumentException('Nama terlalu panjang (maks. 60 huruf).');
        if (preg_match('~https?://|www\.|[<>{}]~i', $nama)) throw new InvalidArgumentException('Nama tidak boleh berisi tautan atau simbol aneh.');
        if (Util::nameKey($nama) === '') throw new InvalidArgumentException('Nama harus berisi huruf.');
        $wa = Util::normPhone($s('wa'));
        if (!Util::phoneValid($wa)) throw new InvalidArgumentException('Nomor WhatsApp belum benar. Contoh: 0812 3456 7890.');
        $tt = self::normTiktok($s('tiktok'));
        if ($tt === '') throw new InvalidArgumentException('Isi username TikTok kamu (yang dipakai saat nonton live), contoh: @namakamu.');
        $kota = mb_substr(preg_replace('/\s+/u', ' ', $s('kota')), 0, 60);
        $kode = Referral::berjalan() ? Referral::normKode($s('kode')) : '';   // program ajak teman sedang tidak berjalan → kode diabaikan
        if ($kode === '' && Referral::berjalan() && $s('kode') !== '') throw new InvalidArgumentException('Kode ajak teman tidak dikenali. Kosongkan saja kalau tidak punya.');
        if ($kode !== '' && !Referral::cariKode($kode)) throw new InvalidArgumentException('Kode ajak teman "' . $kode . '" tidak ditemukan. Cek lagi, atau kosongkan.');
        return ['nama' => $nama, 'wa' => $wa, 'tiktok' => $tt, 'kota' => $kota, 'kode' => $kode];
    }

    /**
     * Buat akun customer baru. $dobelId = calon yang mirip (customer menjawab "Bukan, ini bukan saya") → ditandai untuk dicek admin.
     * @return int id customer baru
     */
    public static function buat(array $d, int $dobelId = 0): int
    {
        // lapis 1 dicek ulang tepat sebelum membuat (dua tab / dua klik bersamaan)
        if ($ada = self::pemilikWa($d['wa'])) throw new DaftarSudahAdaException((int)$ada['id'], 'wa');
        if ($ada = self::pemilikTiktok($d['tiktok'])) throw new DaftarSudahAdaException((int)$ada['id'], 'tiktok');
        $bentrok = Db::first("SELECT id FROM customers WHERE name_norm = ? AND (merged_into IS NULL OR merged_into = 0)", [Util::nameKey($d['nama'])]);
        if ($bentrok) throw new InvalidArgumentException('Nama "' . $d['nama'] . '" sudah dipakai customer lain. Tambahkan pembeda supaya invoice tidak tertukar, misalnya "' . $d['nama'] . ' ' . ($d['kota'] !== '' ? $d['kota'] : 'Bdg') . '" atau nama belakangmu.');
        return (int)Db::transaction(function () use ($d, $dobelId) {
            $id = CustomerRepo::create(['invoice_name' => $d['nama'], 'wa' => $d['wa'], 'city' => $d['kota'], 'source' => 'Daftar web',
                                        'notes' => 'Daftar sendiri dari website' . ($d['tiktok'] !== '' ? ' · TikTok @' . $d['tiktok'] : '')]);
            Db::update('customers', ['tiktok' => $d['tiktok'], 'daftar_at' => Util::now(), 'dobel_id' => $dobelId > 0 ? $dobelId : 0], 'id = :id', ['id' => $id]);
            if ($d['kode'] !== '') {
                $ref = Referral::cariKode($d['kode']);
                // pengajak = calon dobel dirinya sendiri → jangan ditautkan (kemungkinan mengajak diri sendiri)
                if ($ref && (int)$ref['id'] !== $dobelId) Referral::tautkanDariKode($id, $d['kode'], 'Dari pendaftaran website');
            }
            Audit::log('customer_daftar_web', 'customer', $id, null, ['nama' => $d['nama'], 'tiktok' => $d['tiktok'], 'kota' => $d['kota'], 'kode_ajak' => $d['kode'], 'dobel_id' => $dobelId],
                $dobelId ? 'Daftar web — ditandai kemungkinan dobel' : 'Daftar web');
            return $id;
        });
    }

    /** Admin: tandai "bukan dobel" → hadiah referral yang tertahan bisa cair. */
    public static function bukanDobel(int $cid): void
    {
        $c = CustomerRepo::find($cid);
        if (!$c || (int)$c['dobel_id'] <= 0) return;
        Db::update('customers', ['dobel_cek_at' => Util::now(), 'dobel_cek_by' => Auth::username()], 'id = :id', ['id' => $cid]);
        Audit::log('customer_bukan_dobel', 'customer', $cid, ['dobel_id' => $c['dobel_id']], null, 'Admin memastikan bukan customer dobel');
        // hadiah referral yang tertahan: proses ulang invoice lunas customer ini
        foreach (Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status IN ('lunas','lebih_bayar') AND deleted_at IS NULL ORDER BY id", [$cid]) as $i) {
            try { InvoiceRepo::recalc((int)$i['id']); } catch (Throwable $e) {}
        }
    }

    /** Hadiah referral ditahan selama customer ditandai kemungkinan dobel & belum dicek admin. */
    public static function tertahan(int $cid): bool
    {
        try {
            return (int)Db::val('SELECT COUNT(*) FROM customers WHERE id = ? AND dobel_id > 0 AND dobel_cek_at IS NULL', [$cid], 0) > 0;
        } catch (Throwable $e) { return false; }
    }

    /** Jumlah customer bertanda kemungkinan dobel yang belum dicek (badge admin). */
    public static function jumlahDobel(): int
    {
        try {
            return (int)Db::val('SELECT COUNT(*) FROM customers WHERE dobel_id > 0 AND dobel_cek_at IS NULL AND (merged_into IS NULL OR merged_into = 0)', [], 0);
        } catch (Throwable $e) { return 0; }
    }

    /** v40: Jumlah customer baru daftar organik dari website yang belum dicek admin. */
    public static function jumlahBaruWeb(): int
    {
        try {
            return (int)Db::val('SELECT COUNT(*) FROM customers WHERE daftar_at IS NOT NULL AND daftar_cek_at IS NULL AND (merged_into IS NULL OR merged_into = 0)', [], 0);
        } catch (Throwable $e) { return 0; }
    }

    /** v40: Daftar customer baru yang mendaftar organik dari website dan belum ditandai sudah dicek admin. */
    public static function daftarBaruWeb(int $limit = 30): array
    {
        try {
            return Db::all('SELECT id, code, invoice_name, wa, tiktok, city, daftar_at, dobel_id, dobel_cek_at
                            FROM customers
                            WHERE daftar_at IS NOT NULL AND daftar_cek_at IS NULL AND (merged_into IS NULL OR merged_into = 0)
                            ORDER BY daftar_at DESC, id DESC LIMIT ' . max(1, $limit));
        } catch (Throwable $e) { return []; }
    }

    /** v40: Tandai 1 atau semua customer pendaftar organik web sebagai sudah dilihat/dicek admin. */
    public static function tandaiSudahCek(int $cid = 0): void
    {
        try {
            $now = Util::now();
            $by  = Auth::username();
            if ($cid > 0) {
                Db::update('customers', ['daftar_cek_at' => $now, 'daftar_cek_by' => $by], 'id = :id', ['id' => $cid]);
            } else {
                Db::run('UPDATE customers SET daftar_cek_at = ?, daftar_cek_by = ? WHERE daftar_at IS NOT NULL AND daftar_cek_at IS NULL', [$now, $by]);
            }
        } catch (Throwable $e) {}
    }
}
