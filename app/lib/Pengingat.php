<?php
/**
 * Pengingat (v30 #20 & #27) — pesan otomatis MinJi lewat chat:
 *  - Pengingat tagihan H+3 & H+7 (bisa diubah) setelah invoice mulai ditagihkan (dikirim / ditagih manual / batch ditutup),
 *    dengan kartu invoice + tombol Bayar. Berhenti sendiri begitu lunas. Tercatat di "Ditagih". Hanya yang mulai ditagih SETELAH fitur ini dinyalakan
 *    (invoice lama tidak tiba-tiba diberondong pengingat). Hanya dikirim jam 09.00–20.00.
 *  - "🔔 Kabari kalau ready": begitu stok Ready Stock ada lagi, MinJi mengabari customer (yang terdaftar) sesuai urutan mengetuk.
 */
class Pengingat
{
    /** Hanya untuk pengujian otomatis (jam pura-pura). */
    public static ?int $jamUji = null;

    public static function aktif(): bool { return Settings::bool('ingat_aktif', false) && Chat::aktif(); }

    /** Hari setelah invoice dikirim, mis. [3, 7]. */
    public static function hari(): array
    {
        $h = array_values(array_unique(array_filter(array_map('intval', explode(',', Settings::get('ingat_hari', '3,7'))), fn($x) => $x >= 1 && $x <= 60)));
        sort($h);
        return array_slice($h ?: [3, 7], 0, 5);
    }

    public static function templat(): string
    {
        $t = trim(Settings::get('ingat_teks', ''));
        return $t !== '' ? $t : "Halo kak {nama} 👋 {minji} mau mengingatkan: invoice {no_invoice} masih ada sisa tagihan {sisa}. Bayar lewat tombol di bawah ya 🙏 Kalau sudah transfer, abaikan pesan ini.";
    }

    /** Dipanggil dari Jadwal. @return int jumlah pengingat terkirim */
    public static function tagihan(): int
    {
        if (!self::aktif()) return 0;
        $mulai = Settings::get('ingat_mulai', '');
        if ($mulai === '') { Settings::set('ingat_mulai', Util::now()); return 0; }   // mulai dari sekarang
        $jam = self::$jamUji ?? (int)date('G');
        if ($jam < 9 || $jam >= 20) return 0;
        $hari = self::hari();
        $n = 0;
        // v30: di toko ini invoice jarang "dikirim" lewat tombol (cukup dibuka customer di portal), jadi patokan mulai ditagih =
        // yang paling awal dari: invoice dikirim, pertama kali ditagih manual, atau batch/trip ditutup (lihat mulaiTagih()).
        $rows = Db::all("SELECT i.*, c.invoice_name, t.closed_at AS trip_tutup FROM invoices i JOIN customers c ON c.id = i.customer_id LEFT JOIN trips t ON t.id = i.trip_id
                         WHERE i.status <> 'batal' AND i.deleted_at IS NULL AND i.balance > 0.5 AND COALESCE(i.ingat_n, 0) < ?
                           AND (i.sent_at >= ? OR i.ditagih_at >= ? OR t.closed_at >= ?) AND (c.merged_into IS NULL OR c.merged_into = 0)
                         ORDER BY i.id LIMIT 3000", [count($hari), $mulai, $mulai, $mulai]);
        foreach ($rows as $i) {
            if ($n >= 40) break;   // paling banyak 40 pengingat per putaran jadwal (sisanya putaran berikutnya)
            $patokan = self::mulaiTagih($i);
            if ($patokan === null || $patokan < $mulai) continue;
            $ke = (int)($i['ingat_n'] ?? 0);
            $umurHari = (time() - (int)strtotime($patokan)) / 86400;
            if ($umurHari < $hari[$ke]) continue;
            // baru saja ditagih manual (≤ 24 jam) → tunggu dulu supaya customer tidak ditagih dua kali dalam sehari
            if (!empty($i['ditagih_at']) && strtotime((string)$i['ditagih_at']) > time() - 86400) continue;
            // kunci atomik (dua proses jadwal bersamaan → satu pesan)
            $kunci = Db::run('UPDATE invoices SET ingat_n = ?, ingat_at = ? WHERE id = ? AND COALESCE(ingat_n,0) = ?', [$ke + 1, Util::now(), (int)$i['id'], $ke])->rowCount();
            if (!$kunci) continue;
            // lewati pengingat yang sudah terlewat jauh (mis. H+3 & H+7 sekaligus): langsung tandai sampai hari yang sesuai
            while ($ke + 1 < count($hari) && $umurHari >= $hari[$ke + 1]) { $ke++; Db::update('invoices', ['ingat_n' => $ke + 1], 'id = :id', ['id' => (int)$i['id']]); }
            $isi = strtr(self::templat(), ['{nama}' => explode(' ', trim((string)$i['invoice_name']))[0], '{minji}' => Chat::nama(), '{no_invoice}' => (string)$i['number'],
                                           '{sisa}' => Util::rp($i['balance']), '{total}' => Util::rp($i['total'])]);
            try {
                Chat::kirim(['cid' => (int)$i['customer_id'], 'dari' => 'admin', 'otomatis' => true, 'jenis' => 'kartu', 'isi' => $isi,
                             'meta' => ['kartu' => 'invoice', 'invoice_id' => (int)$i['id']], 'klien_id' => 'ingat' . (int)$i['id'] . '_' . ($ke + 1)]);
                Tagih::catat((int)$i['id'], 'Pengingat otomatis ' . Chat::nama() . ' via chat (H+' . $hari[$ke] . ')');
                $n++;
            } catch (Throwable $e) { @error_log('Pengingat tagihan #' . $i['id'] . ': ' . $e->getMessage()); }
        }
        return $n;
    }

    /**
     * Sejak kapan invoice ini "ditagihkan" ke customer: paling awal dari dikirim (sent_at), ditagih manual pertama
     * (bukan pengingat otomatis), atau batch ditutup. null = belum pernah ditagihkan.
     */
    public static function mulaiTagih(array $inv): ?string
    {
        $c = [];
        if (!empty($inv['sent_at'])) $c[] = (string)$inv['sent_at'];
        try {
            $m = Db::val("SELECT MIN(created_at) FROM tagih_log WHERE invoice_id = ? AND catatan NOT LIKE 'Pengingat otomatis%'", [(int)$inv['id']], null);
            if ($m) $c[] = (string)$m;
        } catch (Throwable $e) { /* tabel lama */ }
        $tutup = array_key_exists('trip_tutup', $inv) ? $inv['trip_tutup'] : ((int)($inv['trip_id'] ?? 0) ? Db::val('SELECT closed_at FROM trips WHERE id = ?', [(int)$inv['trip_id']], null) : null);
        if ($tutup) $c[] = (string)$tutup;
        if (!$c) return null;
        sort($c);
        return $c[0];
    }

    /** #27 Stok Ready Stock ada lagi → kabari customer terdaftar di chat, urut sesuai yang duluan mengetuk "Kabari saya". */
    public static function restock(): int
    {
        if (!Chat::aktif() || !ReadyStock::aktif()) return 0;
        $n = 0;
        foreach (Db::all("SELECT p.*, s.item_name FROM rs_peminat p JOIN stok_fisik s ON s.id = p.stok_id
                          WHERE p.diberi_tahu_at IS NULL AND p.customer_id > 0 AND s.qty > 0 AND s.posting = 1 AND s.active = 1 AND s.harga > 0
                          ORDER BY p.id LIMIT 60") as $p) {
            if (!Db::run('UPDATE rs_peminat SET diberi_tahu_at = ? WHERE id = ? AND diberi_tahu_at IS NULL', [Util::now(), (int)$p['id']])->rowCount()) continue;
            try {
                Chat::kirim(['cid' => (int)$p['customer_id'], 'dari' => 'admin', 'otomatis' => true, 'jenis' => 'kartu',
                             'isi' => '🔔 ' . $p['item_name'] . ' sudah ready lagi! Stok terbatas — ketuk 🛒 Beli sebelum kehabisan ya.',
                             'meta' => ['kartu' => 'rs', 'stok_id' => (int)$p['stok_id']], 'klien_id' => 'restock' . (int)$p['id']]);
                $n++;
            } catch (Throwable $e) {
                Db::run('UPDATE rs_peminat SET diberi_tahu_at = NULL WHERE id = ?', [(int)$p['id']]);
                @error_log('Restock kabar #' . $p['id'] . ': ' . $e->getMessage());
            }
        }
        return $n;
    }
}
