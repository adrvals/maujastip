<?php
/**
 * Pengumuman (v30 #19) — "📢 Pengumuman dari MinJi" ke banyak customer lewat chat, aman untuk hosting bersama:
 *  - Isi disimpan SEKALI. Saat dikirim, hanya daftar penerima (id customer) yang dicatat (satu query).
 *  - Pesan chat-nya baru dibuat saat customer membuka website / chat ("fan-out on read") → tidak ada lonjakan ribuan pesan.
 *  - Notifikasi push dikirim bertahap (±50 per menit) lewat jadwal. TIDAK ADA email.
 *  - Segmen: semua, satu trip, belum lunas, alamat belum lengkap, tingkat prioritas, customer baru 30 hari.
 *  - Customer bisa mematikan pengumuman promo di Akun Saya (pengumuman "penting" tetap masuk).
 *  - Hanya Owner yang langsung mengirim; admin lain lewat Persetujuan. Maks. 1 pengumuman per segmen per hari. Bisa ditarik.
 */
class Pengumuman
{
    public const SEGMEN = [
        'semua'         => 'Semua customer',
        'trip'          => 'Customer satu trip',
        'belum_lunas'   => 'Masih punya tagihan (belum lunas)',
        'alamat_kurang' => 'Alamat belum lengkap (punya pesanan aktif)',
        'prioritas'     => 'Customer prioritas (tingkat tertentu)',
        'baru30'        => 'Customer baru (30 hari terakhir)',
    ];
    public const STATUS = ['draf' => 'Draf', 'menunggu' => '⏳ Menunggu persetujuan', 'terjadwal' => '🕒 Terjadwal', 'terkirim' => '✅ Terkirim', 'ditarik' => '↩ Ditarik', 'batal' => 'Batal'];
    public const KARTU = ['' => 'Tanpa kartu', 'rs' => 'Produk Ready Stock', 'voucher' => 'Voucher (bisa diklaim)', 'link' => 'Tombol tautan'];
    public const PUSH_PER_PUTARAN = 50;

    public static function find(int $id): ?array { return Db::first('SELECT * FROM chat_pengumuman WHERE id = ?', [$id]); }

    /** SQL id customer penerima untuk satu segmen. @return array{0:string,1:array} */
    public static function sqlSegmen(string $segmen, int $ref, string $nilai, bool $penting): array
    {
        $dasar = "c.active = 1 AND (c.merged_into IS NULL OR c.merged_into = 0)" . ($penting ? '' : ' AND COALESCE(c.promo_mati,0) = 0');
        $aktif = "SELECT 1 FROM invoices i WHERE i.customer_id = c.id AND i.status <> 'batal' AND i.deleted_at IS NULL";
        switch ($segmen) {
            case 'trip': return ["SELECT c.id FROM customers c WHERE $dasar AND EXISTS ($aktif AND i.trip_id = ?)", [$ref]];
            case 'belum_lunas': return ["SELECT c.id FROM customers c WHERE $dasar AND EXISTS ($aktif AND i.balance > 0.5)", []];
            case 'alamat_kurang':
                // alamat dicek di PHP (aturannya sama dengan PortalAkun::kurangUntukKirim) — di sini hanya yang punya pesanan belum dikirim
                return ["SELECT c.id FROM customers c WHERE $dasar AND EXISTS ($aktif AND (i.shipped_at IS NULL OR i.shipped_at = ''))", []];
            case 'prioritas': return $nilai !== '' ? ["SELECT c.id FROM customers c WHERE $dasar AND c.prio_tier = ?", [$nilai]] : ["SELECT c.id FROM customers c WHERE $dasar AND c.prio_tier IS NOT NULL AND c.prio_tier <> ''", []];
            case 'baru30': return ["SELECT c.id FROM customers c WHERE $dasar AND c.created_at >= ?", [date('Y-m-d H:i:s', time() - 30 * 86400)]];
        }
        return ["SELECT c.id FROM customers c WHERE $dasar", []];
    }

    /** @return int[] id customer penerima */
    public static function penerima(string $segmen, int $ref, string $nilai, bool $penting): array
    {
        [$sql, $a] = self::sqlSegmen($segmen, $ref, $nilai, $penting);
        $ids = array_map(fn($r) => (int)$r['id'], Db::all($sql, $a));
        if ($segmen === 'alamat_kurang' && $ids) {
            $kurang = [];
            foreach (array_chunk($ids, 500) as $pot) {
                foreach (Db::all('SELECT * FROM customers WHERE id IN (' . implode(',', $pot) . ')') as $c) if (PortalAkun::kurangUntukKirim($c)) $kurang[] = (int)$c['id'];
            }
            $ids = $kurang;
        }
        return $ids;
    }

    /** Pratinjau: "Akan diterima 312 customer, 87 dapat notifikasi push". */
    public static function pratinjau(string $segmen, int $ref, string $nilai, bool $penting): array
    {
        $ids = self::penerima($segmen, $ref, $nilai, $penting);
        $push = 0;
        foreach (array_chunk($ids, 1000) as $pot) $push += (int)Db::val("SELECT COUNT(DISTINCT pemilik_id) FROM push_langganan WHERE pemilik = 'cust' AND pemilik_id IN (" . implode(',', $pot) . ')', [], 0);
        return ['penerima' => count($ids), 'push' => $push];
    }

    /** Simpan / ubah draf (belum terkirim ke siapa pun). @return int id */
    public static function simpan(array $d, ?int $id = null): int
    {
        $s = fn($k) => is_scalar($d[$k] ?? null) ? trim((string)$d[$k]) : '';
        $ada = $id ? self::find($id) : null;
        if ($id && (!$ada || !in_array($ada['status'], ['draf', 'menunggu'], true))) throw new RuntimeException('Pengumuman yang sudah dijadwalkan / terkirim tidak bisa diubah.');
        $segmen = isset(self::SEGMEN[$s('segmen')]) ? $s('segmen') : 'semua';
        $kartu = isset(self::KARTU[$s('kartu_jenis')]) ? $s('kartu_jenis') : '';
        $row = [
            'judul' => mb_substr($s('judul'), 0, 150), 'isi' => mb_substr(str_replace("\r\n", "\n", $s('isi')), 0, 3000),
            'kartu_jenis' => $kartu, 'kartu_ref' => in_array($kartu, ['rs', 'voucher'], true) ? (int)$s('kartu_ref') : 0,
            'kartu_url' => $kartu === 'link' ? ChatKartu::urlAman($s('kartu_url')) : '', 'kartu_label' => $kartu === 'link' ? mb_substr($s('kartu_label') ?: 'Buka', 0, 60) : '',
            'segmen' => $segmen, 'segmen_ref' => $segmen === 'trip' ? (int)$s('segmen_ref') : 0, 'segmen_nilai' => $segmen === 'prioritas' ? mb_substr($s('segmen_nilai'), 0, 60) : '',
            'penting' => !empty($d['penting']) ? 1 : 0, 'updated_at' => Util::now(),
        ];
        if ($row['judul'] === '' && $row['isi'] === '') throw new InvalidArgumentException('Isi judul atau pesan pengumumannya.');
        if ($kartu === 'link' && $row['kartu_url'] === '') throw new InvalidArgumentException('Tautan tombol harus diawali https://');
        if ($kartu === 'rs' && !Db::val('SELECT COUNT(*) FROM stok_fisik WHERE id = ?', [$row['kartu_ref']], 0)) throw new InvalidArgumentException('Pilih produk Ready Stock.');
        if ($kartu === 'voucher' && !Voucher::find($row['kartu_ref'])) throw new InvalidArgumentException('Pilih voucher.');
        if ($segmen === 'trip' && !$row['segmen_ref']) throw new InvalidArgumentException('Pilih trip-nya.');
        if (!empty($d['foto_simpan']) && Chat::berkas((string)$d['foto_simpan'])) $row['foto'] = (string)$d['foto_simpan'];
        if (!empty($d['hapus_foto'])) $row['foto'] = '';
        if ($ada) {
            Db::update('chat_pengumuman', $row, 'id = :id', ['id' => $id]);
            Audit::log('pengumuman_diubah', 'pengumuman', $id, $ada, $row);
            return $id;
        }
        $u = Auth::user() ?: [];
        $nid = Db::insert('chat_pengumuman', $row + ['foto' => $row['foto'] ?? '', 'status' => 'draf', 'penerima_n' => 0, 'push_n' => 0,
            'dibuat_uid' => (int)($u['id'] ?? 0), 'dibuat_nama' => (string)($u['name'] ?? ''), 'created_at' => Util::now()]);
        Audit::log('pengumuman_dibuat', 'pengumuman', $nid, null, $row);
        return $nid;
    }

    /** Batas: maks. 1 pengumuman per segmen (+trip/tingkat) per hari. */
    public static function cekBatasHarian(array $p, string $tanggal): void
    {
        $n = (int)Db::val("SELECT COUNT(*) FROM chat_pengumuman WHERE id <> ? AND segmen = ? AND COALESCE(segmen_ref,0) = ? AND COALESCE(segmen_nilai,'') = ?
                           AND status IN ('terjadwal','terkirim') AND SUBSTR(COALESCE(terkirim_at, kirim_at),1,10) = ?",
                          [(int)$p['id'], (string)$p['segmen'], (int)$p['segmen_ref'], (string)$p['segmen_nilai'], $tanggal], 0);
        if ($n > 0) throw new RuntimeException('Segmen ini sudah menerima pengumuman pada ' . Util::fmtDate($tanggal) . '. Maksimal 1 pengumuman per segmen per hari supaya customer tidak terganggu.');
    }

    /** Kirim sekarang atau jadwalkan ($kapan kosong = sekarang). Dipanggil setelah lolos Persetujuan. */
    public static function kirim(int $id, string $kapan = ''): array
    {
        $p = self::find($id);
        if (!$p || !in_array($p['status'], ['draf', 'menunggu'], true)) throw new RuntimeException('Pengumuman ini tidak bisa dikirim (status: ' . ($p['status'] ?? '-') . ').');
        $ts = $kapan !== '' ? strtotime($kapan) : time();
        if ($ts === false) throw new InvalidArgumentException('Waktu jadwal tidak valid.');
        if ($ts < time() - 60) $ts = time();
        self::cekBatasHarian($p, date('Y-m-d', $ts));
        if ($ts > time() + 60) {
            Db::update('chat_pengumuman', ['status' => 'terjadwal', 'kirim_at' => date('Y-m-d H:i:s', $ts), 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
            Audit::log('pengumuman_dijadwalkan', 'pengumuman', $id, null, ['kirim_at' => date('Y-m-d H:i:s', $ts)]);
            return ['terjadwal' => true, 'kirim_at' => date('Y-m-d H:i:s', $ts), 'penerima' => 0];
        }
        $n = self::lepas($id);
        return ['terjadwal' => false, 'penerima' => $n];
    }

    /** Catat daftar penerima (satu query) → status terkirim. Pesan chat dibuat saat customer membuka website. @return int jumlah penerima */
    public static function lepas(int $id): int
    {
        $kunci = Db::run("UPDATE chat_pengumuman SET status = 'terkirim', terkirim_at = ?, updated_at = ? WHERE id = ? AND status IN ('draf','menunggu','terjadwal')", [Util::now(), Util::now(), $id])->rowCount();
        if (!$kunci) return 0;
        $p = self::find($id);
        $ids = self::penerima((string)$p['segmen'], (int)$p['segmen_ref'], (string)$p['segmen_nilai'], (bool)$p['penting']);
        $now = Util::now();
        foreach (array_chunk($ids, 500) as $pot) {
            $nilai = implode(',', array_map(fn($c) => '(' . (int)$id . ',' . (int)$c . ",'" . $now . "')", $pot));
            Db::run((Db::isMysql() ? 'INSERT IGNORE' : 'INSERT OR IGNORE') . ' INTO chat_pengumuman_penerima (pengumuman_id, customer_id, created_at) VALUES ' . $nilai);
        }
        Db::update('chat_pengumuman', ['penerima_n' => count($ids)], 'id = :id', ['id' => $id]);
        if (!empty($_POST['kirim_email']) && Mailer::aktif() && $ids) {
            self::kirimEmailSegmen($p, $ids);
        }
        Audit::log('pengumuman_terkirim', 'pengumuman', $id, null, ['penerima' => count($ids)]);
        return count($ids);
    }

    /** v31: Bila admin mencentang "Kirim juga lewat Email Blast" saat mengirim Pengumuman. */
    public static function kirimEmailSegmen(array $p, array $cids): int
    {
        if (!Mailer::aktif() || !$cids) return 0;
        $judul = trim((string)($p['judul'] ?? '')) ?: ('Informasi ' . Settings::get('business_name', '@maujastipih'));
        $subjek = Mailer::rapikanSubjek($judul . ' — ' . Settings::get('business_name', '@maujastipih'));
        $isiTeks = trim((string)($p['isi'] ?? ''));
        $tombol = null;
        if (($p['kartu_jenis'] ?? '') === 'link' && !empty($p['kartu_url'])) {
            $tombol = [(string)($p['kartu_label'] ?: 'Buka'), (string)$p['kartu_url']];
        } else {
            $tombol = ['Buka Portal ' . Settings::get('business_name', '@maujastipih'), Mailer::tautan('portal')];
        }
        $n = 0;
        $now = time();
        foreach (array_chunk($cids, 500) as $pot) {
            foreach (Db::all('SELECT id, invoice_name, email FROM customers WHERE id IN (' . implode(',', array_map('intval', $pot)) . ')') as $c) {
                $em = strtolower(trim((string)($c['email'] ?? '')));
                if (!Mailer::alamatValid($em)) continue;
                $sapa = '<p>Halo kak <b>' . e((string)$c['invoice_name']) . '</b>,</p><p>' . nl2br(e($isiTeks)) . '</p>';
                $delay = (int)floor($n / 15) * 45;
                if (Mailer::antre('blast_pengumuman', $em, $subjek, Mailer::bungkus($judul, $sapa, $tombol), 'pgmail:' . (int)$p['id'] . ':' . (int)$c['id'], date('Y-m-d H:i:s', $now + $delay)) > 0) {
                    $n++;
                }
            }
        }
        if ($n > 0) {
            register_shutdown_function(static function (): void { try { Mailer::prosesAntrean(15); } catch (Throwable $e) {} });
        }
        return $n;
    }

    /** Tarik pengumuman: yang belum terbuka tidak akan muncul; yang sudah muncul menjadi "Pesan ditarik". */
    public static function tarik(int $id): void
    {
        $p = self::find($id);
        if (!$p) throw new RuntimeException('Pengumuman tidak ditemukan.');
        if ($p['status'] === 'terjadwal' || $p['status'] === 'menunggu' || $p['status'] === 'draf') {
            Db::update('chat_pengumuman', ['status' => 'batal', 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
            Audit::log('pengumuman_batal', 'pengumuman', $id);
            return;
        }
        Db::update('chat_pengumuman', ['status' => 'ditarik', 'ditarik_at' => Util::now(), 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        $tids = [];
        foreach (Db::all('SELECT id, thread_id FROM chat_messages WHERE pengumuman_id = ? AND dihapus_at IS NULL', [$id]) as $m) {
            Db::update('chat_messages', ['dihapus_at' => Util::now()], 'id = :id', ['id' => (int)$m['id']]);
            $tids[(int)$m['thread_id']] = true;
        }
        foreach (array_keys($tids) as $t) Chat::naik($t);
        Audit::log('pengumuman_ditarik', 'pengumuman', $id, null, ['pesan_ditarik' => count($tids)]);
    }

    /**
     * Saat customer membuka website / chat: pengumuman untuknya yang belum dibuat menjadi pesan chat → dibuat sekarang.
     * Murah: satu query berindeks bila tidak ada apa-apa.
     */
    public static function salurkan(int $cid): int
    {
        if ($cid <= 0) return 0;
        try {
            $rows = Db::all("SELECT r.id AS rid, p.* FROM chat_pengumuman_penerima r JOIN chat_pengumuman p ON p.id = r.pengumuman_id
                             WHERE r.customer_id = ? AND r.message_id IS NULL AND p.status = 'terkirim' ORDER BY p.terkirim_at, p.id LIMIT 5", [$cid]);
        } catch (Throwable $e) { return 0; }
        $n = 0;
        foreach ($rows as $p) {
            // kunci baris dulu (dua tab bersamaan → satu pesan)
            if (!Db::run('UPDATE chat_pengumuman_penerima SET message_id = 0 WHERE id = ? AND message_id IS NULL', [(int)$p['rid']])->rowCount()) continue;
            $meta = ['judul' => (string)$p['judul'], 'pengumuman_id' => (int)$p['id']];
            if ($p['kartu_jenis'] === 'rs') $meta += ['kartu' => 'rs', 'stok_id' => (int)$p['kartu_ref']];
            elseif ($p['kartu_jenis'] === 'voucher') {
                $meta += ['kartu' => 'voucher', 'voucher_id' => (int)$p['kartu_ref']];
                // voucher khusus: penerima pengumuman otomatis jadi penerima voucher (supaya bisa mengklaim)
                $v = Voucher::find((int)$p['kartu_ref']);
                if ($v && (int)$v['khusus'] === 1 && !Voucher::penerima($v, $cid)) { try { Voucher::tambahPenerima((int)$v['id'], [$cid], 'Dari pengumuman #' . (int)$p['id']); } catch (Throwable $e) {} }
            }
            elseif ($p['kartu_jenis'] === 'link' && $p['kartu_url'] !== '') $meta += ['kartu' => 'link', 'url' => (string)$p['kartu_url'], 'label' => (string)$p['kartu_label']];
            try {
                $m = Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'jenis' => 'pengumuman', 'otomatis' => true, 'tanpa_push' => true, 'isi' => (string)$p['isi'],
                                  'foto' => (string)$p['foto'], 'meta' => $meta, 'pengumuman_id' => (int)$p['id'], 'klien_id' => 'pg' . (int)$p['id']]);
                Db::update('chat_pengumuman_penerima', ['message_id' => (int)$m['id']], 'id = :id', ['id' => (int)$p['rid']]);
                $n++;
            } catch (Throwable $e) {
                Db::run('UPDATE chat_pengumuman_penerima SET message_id = NULL WHERE id = ?', [(int)$p['rid']]);
                @error_log('Pengumuman salurkan: ' . $e->getMessage());
            }
        }
        return $n;
    }

    /** Customer membaca chat sampai pesan $sampai → pengumuman ditandai "dilihat". */
    public static function tandaiDilihat(int $cid, int $sampai): void
    {
        try { Db::run('UPDATE chat_pengumuman_penerima SET dilihat_at = ? WHERE customer_id = ? AND message_id > 0 AND message_id <= ? AND dilihat_at IS NULL', [Util::now(), $cid, $sampai]); }
        catch (Throwable $e) {}
    }

    /** Pesan customer yang membalas pengumuman (pesan admin terakhir sebelum ini adalah pengumuman ≤ 24 jam). @return int id pengumuman / 0 */
    public static function dibalas(int $threadId, int $cid): int
    {
        try {
            $akhir = Db::first("SELECT id, jenis, pengumuman_id, created_at FROM chat_messages WHERE thread_id = ? AND dari = 'admin' AND dihapus_at IS NULL ORDER BY id DESC LIMIT 1", [$threadId]);
            if (!$akhir || $akhir['jenis'] !== 'pengumuman' || (int)$akhir['pengumuman_id'] <= 0 || strtotime((string)$akhir['created_at']) < time() - 86400) return 0;
            Db::run('UPDATE chat_pengumuman_penerima SET dibalas_at = ? WHERE pengumuman_id = ? AND customer_id = ? AND dibalas_at IS NULL', [Util::now(), (int)$akhir['pengumuman_id'], $cid]);
            return (int)$akhir['pengumuman_id'];
        } catch (Throwable $e) { return 0; }
    }

    /** Dipanggil dari Jadwal: kirim yang terjadwal + notifikasi push bertahap. */
    public static function jalankan(bool $dariCron): int
    {
        $n = 0;
        foreach (Db::all("SELECT id FROM chat_pengumuman WHERE status = 'terjadwal' AND kirim_at <= ? ORDER BY kirim_at LIMIT 5", [Util::now()]) as $p) {
            try { self::lepas((int)$p['id']); $n++; } catch (Throwable $e) { @error_log('Pengumuman terjadwal: ' . $e->getMessage()); }
        }
        $putaran = $dariCron ? 4 : 1;
        for ($i = 0; $i < $putaran; $i++) {
            $rows = Db::all("SELECT r.id, r.customer_id, r.pengumuman_id, p.judul, p.isi FROM chat_pengumuman_penerima r JOIN chat_pengumuman p ON p.id = r.pengumuman_id
                             WHERE r.push_at IS NULL AND p.status = 'terkirim' ORDER BY r.id LIMIT " . self::PUSH_PER_PUTARAN);
            if (!$rows) break;
            Db::run('UPDATE chat_pengumuman_penerima SET push_at = ? WHERE id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ')', [Util::now()]);
            $perP = [];
            foreach ($rows as $r) $perP[(int)$r['pengumuman_id']][] = $r;
            foreach ($perP as $pid => $rs) {
                $judul = '📢 ' . Chat::nama() . ': ' . ($rs[0]['judul'] !== '' ? $rs[0]['judul'] : 'Pengumuman');
                $isi = mb_substr(preg_replace('/\s+/u', ' ', (string)$rs[0]['isi']), 0, 120);
                $kirim = 0;
                foreach ($rs as $r) {
                    try { $kirim += Push::keCustomer((int)$r['customer_id'], $judul, $isi, Util::url('portal/invoices', ['cid' => (int)$r['customer_id'], 'chat' => 1]), 'pengumuman-' . $pid) > 0 ? 1 : 0; }
                    catch (Throwable $e) {}
                }
                if ($kirim) Db::run('UPDATE chat_pengumuman SET push_n = COALESCE(push_n,0) + ? WHERE id = ?', [$kirim, $pid]);
            }
        }
        return $n;
    }

    /** Statistik satu pengumuman. */
    public static function statistik(int $id): array
    {
        $r = Db::first('SELECT COUNT(*) n, SUM(CASE WHEN message_id > 0 THEN 1 ELSE 0 END) muncul, SUM(CASE WHEN dilihat_at IS NOT NULL THEN 1 ELSE 0 END) lihat,
                               SUM(CASE WHEN dibalas_at IS NOT NULL THEN 1 ELSE 0 END) balas FROM chat_pengumuman_penerima WHERE pengumuman_id = ?', [$id]) ?: [];
        return ['penerima' => (int)($r['n'] ?? 0), 'muncul' => (int)($r['muncul'] ?? 0), 'dilihat' => (int)($r['lihat'] ?? 0), 'dibalas' => (int)($r['balas'] ?? 0)];
    }
}
