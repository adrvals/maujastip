<?php
/**
 * Ulasan (v1.7.7) — ulasan/kritik/saran dari customer + rekomendasi trip berikutnya.
 *
 * Alur: customer mengirim dari portal → masuk ke admin (tidak langsung tayang). Hanya ulasan yang DICENTANG admin
 * ("tampil") yang muncul di beranda. Customer memilih identitas:
 *   - 'nama'  : di website tampil nama pendek ("Rina P.")
 *   - 'samar' : di website tampil "Anonim". Admin TETAP bisa melihat pengirimnya (customer_id selalu disimpan) untuk
 *               evaluasi — dan itu diberitahukan terang-terangan di formulir.
 */
class Ulasan
{
    public const JENIS = ['ulasan' => 'Ulasan', 'kritik' => 'Kritik', 'saran' => 'Saran'];
    public const IDENTITAS = ['nama' => 'Pakai namaku', 'samar' => 'Nama disamarkan (Anonim di website)'];
    public const MIN = 10;
    public const MAKS = 600;
    public const BATAS_HARIAN = 5;

    /** "RINA PUTRI SARI" → "Rina P." ; satu kata → "Rina". */
    public static function namaPendek(string $nama): string
    {
        $nama = trim(preg_replace('/\s+/u', ' ', $nama));
        if ($nama === '') return 'Pelanggan';
        $kata = explode(' ', $nama);
        $cantik = fn(string $k) => mb_strtoupper(mb_substr($k, 0, 1)) . mb_strtolower(mb_substr($k, 1));
        $out = $cantik($kata[0]);
        if (count($kata) > 1) $out .= ' ' . mb_strtoupper(mb_substr($kata[1], 0, 1)) . '.';
        return mb_substr($out, 0, 40);
    }

    private static function bersih(string $t, int $maks): string
    {
        $t = str_replace(["\r\n", "\r"], "\n", $t);
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
        $t = preg_replace("/\n{3,}/", "\n\n", trim($t)) ?? '';
        return mb_substr($t, 0, $maks);
    }

    /** Periksa isian formulir ulasan. Mengembalikan data bersih atau melempar InvalidArgumentException (pesan ramah). */
    public static function periksa(array $d): array
    {
        $jenis = (string)($d['jenis'] ?? 'ulasan'); if (!isset(self::JENIS[$jenis])) $jenis = 'ulasan';
        $identitas = (string)($d['identitas'] ?? 'nama'); if (!isset(self::IDENTITAS[$identitas])) $identitas = 'nama';
        $rating = (int)($d['rating'] ?? 0); $rating = max(0, min(5, $rating));
        $isi = self::bersih((string)($d['isi'] ?? ''), self::MAKS);
        if ($jenis === 'ulasan' && $rating < 1) throw new InvalidArgumentException('Pilih jumlah bintangnya dulu ya ⭐');
        if (mb_strlen($isi) < self::MIN) throw new InvalidArgumentException('Tulisannya masih terlalu singkat. Ceritakan sedikit lagi ya (minimal ' . self::MIN . ' huruf).');
        return ['jenis' => $jenis, 'identitas' => $identitas, 'rating' => $rating, 'isi' => $isi];
    }

    /** Simpan. Satu customer maksimal BATAS_HARIAN kiriman per 24 jam; isi yang sama persis dalam 24 jam ditolak. */
    public static function kirim(array $c, array $d): int
    {
        $v = self::periksa($d);
        $cid = (int)$c['id'];
        // kembar diperiksa SEBELUM batas harian, supaya kiriman kembar tidak menghabiskan jatah
        $kembar = (int)Db::val('SELECT COUNT(*) FROM customer_reviews WHERE customer_id = ? AND isi = ? AND created_at >= ?', [$cid, $v['isi'], date('Y-m-d H:i:s', time() - 86400)], 0);
        if ($kembar) throw new RuntimeException('Pesan yang sama sudah kami terima. Terima kasih! 🩵');
        if (!Batas::boleh('ulasan:' . $cid, self::BATAS_HARIAN, 86400)) throw new RuntimeException('Kamu sudah mengirim beberapa pesan hari ini. Terima kasih! Coba lagi besok ya.');
        $tripId = (int)Db::val('SELECT trip_id FROM invoices WHERE customer_id = ? AND deleted_at IS NULL AND trip_id > 0 ORDER BY id DESC LIMIT 1', [$cid], 0);
        $id = (int)Db::insert('customer_reviews', [
            'customer_id' => $cid, 'trip_id' => $tripId, 'jenis' => $v['jenis'], 'rating' => $v['rating'], 'isi' => $v['isi'],
            'identitas' => $v['identitas'], 'nama_tampil' => $v['identitas'] === 'samar' ? 'Anonim' : self::namaPendek((string)$c['invoice_name']),
            'tampil' => 0, 'created_at' => Util::now(),
        ]);
        Audit::log('ulasan_masuk', 'customer_review', $id, null, ['jenis' => $v['jenis'], 'identitas' => $v['identitas']]);
        return $id;
    }

    /** Kunci pengelompokan negara: huruf kecil, spasi rapi, tanpa tanda baca ("Korea  Selatan!" = "korea selatan"). */
    public static function kunciNegara(string $n): string
    {
        $n = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $n)));
        $n = preg_replace('/[^\p{L}\p{N} ]/u', '', $n) ?? '';
        return trim(mb_substr($n, 0, 100));
    }

    public static function kirimRekomendasi(array $c, string $negara, string $alasan): int
    {
        $negara = trim(preg_replace('/\s+/u', ' ', self::bersih($negara, 100)));
        $alasan = self::bersih($alasan, 300);
        $kunci = self::kunciNegara($negara);
        if (mb_strlen($kunci) < 2) throw new InvalidArgumentException('Tulis nama negara tujuannya ya, mis. Korea Selatan.');
        if (mb_strlen($alasan) < 5) throw new InvalidArgumentException('Tulis alasan singkatnya ya, mis. lagi viral atau barangnya murah di sana.');
        $cid = (int)$c['id'];
        if (!Batas::boleh('ulasan:' . $cid, self::BATAS_HARIAN, 86400)) throw new RuntimeException('Kamu sudah mengirim beberapa pesan hari ini. Terima kasih! Coba lagi besok ya.');
        // nama rapi: tanpa tanda aneh; "korea selatan" → "Korea Selatan"; singkatan pendek huruf besar ("UK", "UAE") dibiarkan
        $bersih = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N} \-]/u', '', $negara) ?? ''));
        $nama = implode(' ', array_map(fn($k) => (mb_strlen($k) <= 3 && $k === mb_strtoupper($k)) ? $k : mb_convert_case($k, MB_CASE_TITLE, 'UTF-8'), explode(' ', $bersih)));
        $id = (int)Db::insert('trip_rekomendasi', ['customer_id' => $cid, 'negara' => $nama, 'negara_kunci' => $kunci, 'alasan' => $alasan, 'created_at' => Util::now()]);
        Audit::log('rekomendasi_trip_masuk', 'trip_rekomendasi', $id, null, ['negara' => $nama]);
        return $id;
    }

    /** Riwayat kiriman satu customer (untuk halaman portalnya sendiri). */
    public static function milik(int $cid): array
    {
        return Db::all('SELECT * FROM customer_reviews WHERE customer_id = ? ORDER BY id DESC LIMIT 20', [$cid]);
    }

    public static function rekomendasiMilik(int $cid): array
    {
        return Db::all('SELECT * FROM trip_rekomendasi WHERE customer_id = ? ORDER BY id DESC LIMIT 10', [$cid]);
    }

    // ------------------------------------------------------------------ admin
    public static function jumlahBelumDibaca(): int
    {
        try {
            return (int)Db::val('SELECT COUNT(*) FROM customer_reviews WHERE dibaca_at IS NULL', [], 0)
                 + (int)Db::val('SELECT COUNT(*) FROM trip_rekomendasi WHERE dibaca_at IS NULL', [], 0);
        } catch (Throwable $e) { return 0; }   // sebelum migrasi
    }

    public static function daftar(string $tab = 'semua', string $jenis = ''): array
    {
        $w = ['1=1']; $a = [];
        if ($tab === 'tampil') $w[] = 'r.tampil = 1';
        elseif ($tab === 'baru') $w[] = 'r.dibaca_at IS NULL';
        elseif ($tab === 'belum') $w[] = 'r.tampil = 0';
        if (isset(self::JENIS[$jenis])) { $w[] = 'r.jenis = ?'; $a[] = $jenis; }
        return Db::all('SELECT r.*, c.invoice_name, c.wa, c.code, t.name AS trip_name
            FROM customer_reviews r LEFT JOIN customers c ON c.id = r.customer_id LEFT JOIN trips t ON t.id = r.trip_id
            WHERE ' . implode(' AND ', $w) . ' ORDER BY r.id DESC LIMIT 300', $a);
    }

    public static function atur(int $id, bool $tampil, ?string $catatan = null): void
    {
        $r = Db::first('SELECT * FROM customer_reviews WHERE id = ?', [$id]);
        if (!$r) throw new RuntimeException('Ulasan tidak ditemukan.');
        $row = ['tampil' => $tampil ? 1 : 0, 'dibaca_at' => $r['dibaca_at'] ?: Util::now()];
        if ($tampil && (int)$r['tampil'] === 0) $row['tampil_at'] = Util::now();
        if ($catatan !== null) $row['catatan_admin'] = mb_substr(trim($catatan), 0, 255);
        Db::update('customer_reviews', $row, 'id = :id', ['id' => $id]);
        if ($tampil && (int)$r['tampil'] === 0 && (int)($r['customer_id'] ?? 0) > 0) {
            try { Poin::bonus((int)$r['customer_id'], Settings::int('poin_bonus_ulasan', 0), 'ulasan', $id, 'Bonus ulasan ditampilkan'); } catch (Throwable $e) { @error_log('bonus ulasan: ' . $e->getMessage()); }
        }
        Audit::log($tampil ? 'ulasan_ditampilkan' : 'ulasan_disembunyikan', 'customer_review', $id, ['tampil' => (int)$r['tampil']], ['tampil' => $tampil ? 1 : 0]);
    }

    public static function tandaiDibaca(int $id, string $tabel = 'ulasan'): void
    {
        $t = $tabel === 'rekomendasi' ? 'trip_rekomendasi' : 'customer_reviews';
        Db::run("UPDATE $t SET dibaca_at = ? WHERE id = ? AND dibaca_at IS NULL", [Util::now(), $id]);
    }

    public static function tandaiSemuaDibaca(): void
    {
        Db::run('UPDATE customer_reviews SET dibaca_at = ? WHERE dibaca_at IS NULL', [Util::now()]);
        Db::run('UPDATE trip_rekomendasi SET dibaca_at = ? WHERE dibaca_at IS NULL', [Util::now()]);
    }

    /** Rekomendasi trip dikelompokkan per negara: jumlah penyaran terbanyak di atas. */
    public static function rekomendasiPerNegara(): array
    {
        $rows = Db::all('SELECT r.*, c.invoice_name, c.wa FROM trip_rekomendasi r LEFT JOIN customers c ON c.id = r.customer_id ORDER BY r.id DESC LIMIT 500');
        $g = [];
        foreach ($rows as $r) {
            $k = $r['negara_kunci'];
            $g[$k] ??= ['negara' => $r['negara'], 'jumlah' => 0, 'orang' => [], 'baru' => 0, 'terakhir' => $r['created_at'], 'daftar' => []];
            $g[$k]['orang'][(int)$r['customer_id']] = 1;
            $g[$k]['jumlah']++;
            if (empty($r['dibaca_at'])) $g[$k]['baru']++;
            $g[$k]['daftar'][] = $r;
        }
        foreach ($g as &$x) $x['orang'] = count($x['orang']);
        unset($x);
        uasort($g, fn($a, $b) => [$b['orang'], $b['jumlah'], $b['terakhir']] <=> [$a['orang'], $a['jumlah'], $a['terakhir']]);
        return array_values($g);
    }

    // ------------------------------------------------------------------ beranda
    /** Ulasan yang dicentang admin, bentuknya disamakan dengan baris testimoni (dipakai carousel beranda). */
    public static function untukBeranda(int $batas = 30): array
    {
        try {
            $rows = Db::all('SELECT * FROM customer_reviews WHERE tampil = 1 ORDER BY tampil_at DESC, id DESC LIMIT ' . (int)$batas);
        } catch (Throwable $e) { return []; }
        return array_map(fn($r) => ['name' => (string)$r['nama_tampil'], 'location' => '', 'rating' => (int)$r['rating'], 'body' => (string)$r['isi'], 'photo' => '', 'ulasan' => true], $rows);
    }
}
