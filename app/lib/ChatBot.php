<?php
/**
 * ChatBot (v30 #3) — balasan otomatis MinJi berdasarkan kata kunci. Mode 3: SELALU langsung menjawab (walau admin online).
 *
 *  - Aturan bisa diubah & dinyalakan/dimatikan di Chat › Pengaturan › Balasan otomatis (sudah terisi contoh).
 *  - Jawaban dinamis membaca data asli: resi + tombol Lacak, tagihan (total/dibayar/sisa), status pesanan, stok Ready Stock, foto paket.
 *  - Tampil sebagai "MinJi 🤖" berlabel "🤖 Balasan otomatis" dan MENGUTIP pesan yang memicunya.
 *  - Satu aturan hanya menjawab sekali per customer dalam beberapa jam (bawaan 3 jam).
 *  - Tidak menjawab "Tanya soal pesanan" / komplain (kartu tanya). Tidak menghapus status "belum dibaca" admin
 *    dan email 10 menit tetap jalan — admin tetap melihat & bisa "Tandai beres".
 *  - Kalau dalam satu rentetan pesan ada yang tidak terjawab bot: "Pesanmu yang lain sudah diteruskan ke admin, mohon tunggu balasannya ya".
 */
class ChatBot
{
    public const JENIS = [
        'teks' => 'Teks biasa', 'rekening' => 'Rekening & QRIS (otomatis)', 'resi' => 'Nomor resi + Lacak (otomatis)', 'tagihan' => 'Tagihan: total/dibayar/sisa (otomatis)',
        'status' => 'Status pesanan (otomatis)', 'stok' => 'Stok Ready Stock (otomatis)', 'foto_paket' => 'Foto paket / packing (otomatis)',
    ];
    public const CATATAN = 'Pesanmu yang lain sudah diteruskan ke admin, mohon tunggu balasannya ya 🙏';
    public const RENTETAN_MENIT = 15;

    public static function aktif(): bool { return Chat::aktif() && Settings::bool('chat_bot_aktif', true); }
    public static function jedaJam(): int { return max(1, min(24, (int)Settings::get('chat_bot_jeda_jam', '3'))); }

    /** Contoh aturan yang langsung terisi (sekali saja; kalau semua dihapus admin, tidak diisi ulang). */
    public static function contoh(): array
    {
        return [
            ['Rekening & cara bayar', 'rekening, no rek, norek, nomor rekening, transfer kemana, transfer ke mana, bayar kemana, bayar ke mana, qris, cara bayar', 'rekening',
             "Pembayaran bisa ke:\n{rekening}\n\nSetelah transfer, kirim buktinya lewat tombol + → 💳 Kirim bukti bayar ya 🙏"],
            ['Nomor resi & lacak', 'resi, no resi, nomor resi, lacak, tracking, paketku dimana, paket dimana, paket di mana, sudah dikirim, udah dikirim, kapan dikirim, kapan sampai', 'resi',
             'Ini info pengiriman pesananmu 👇'],
            ['Tagihan', 'tagihan, sisa tagihan, total tagihan, kurang bayar, sisa bayar, berapa yang harus dibayar, total bayar, totalnya berapa, tagihanku', 'tagihan',
             'Ini rincian tagihanmu 👇'],
            ['Status pesanan', 'status pesanan, status order, pesananku, orderanku, barangku, sudah dibeli, udah dibeli, sudah dibelikan, udah dibelikan', 'status',
             'Ini status pesananmu sekarang 👇'],
            ['Stok Ready Stock', 'stok, stock, ready, masih ada, restock, ready stock, sisa stok, ada stok, masih ready', 'stok',
             'Cek stok terbaru 👇'],
            ['Foto paket', 'foto paket, isi paket, foto packing, foto barang, fotonya paket, packingnya', 'foto_paket',
             'Ini foto paketmu saat disiapkan 📸'],
            ['Ongkir & kurir', 'ongkir, ongkos kirim, kurir, ekspedisi, dikirim pakai, kirim pakai, jne, j&t, jnt, paxel, ojek, gojek, grab, ambil sendiri, cod', 'teks',
             "Pilihan pengiriman:\n• Shopee: JNE Reguler, POS Indonesia Reguler, J&T Cargo, JTR\n• J&T Express, Paxel, Ojek instan\n• Ambil sendiri\n\nKamu bisa pilih sendiri di halaman invoice (kotak Pengiriman). Ongkir dihitung saat paket siap dikirim ya."],
            ['Info trip & live', 'info trip, jadwal trip, open po, jadwal live, kapan live, live kapan, trip berikutnya, next trip, trip selanjutnya', 'teks',
             "Info trip & jadwal live selalu kami umumkan di TikTok & Instagram ya ✈️\nTrip yang sedang berjalan: {trip}"],
            ['Jam admin', 'jam operasional, jam buka, admin online jam, jam berapa admin, admin kapan online', 'teks',
             "Jam online admin:\n{jadwal}\nPesan di luar jam itu tetap masuk dan dibalas secepatnya 🙏"],
        ];
    }

    /** @return list<array> aturan aktif urut prioritas */
    public static function aturan(bool $semua = false): array
    {
        try {
            if (!Settings::get('chat_bot_isi', '') && !(int)Db::val('SELECT COUNT(*) FROM chat_bot', [], 0)) {
                Settings::set('chat_bot_isi', '1');
                foreach (self::contoh() as $i => [$judul, $kata, $jenis, $jawab]) {
                    Db::insert('chat_bot', ['judul' => $judul, 'kata' => $kata, 'jenis' => $jenis, 'jawaban' => $jawab, 'aktif' => 1, 'sort' => ($i + 1) * 10,
                        'dipakai' => 0, 'created_at' => Util::now(), 'updated_at' => Util::now()]);
                }
            }
            return Db::all('SELECT * FROM chat_bot' . ($semua ? '' : ' WHERE aktif = 1') . ' ORDER BY sort, id');
        } catch (Throwable $e) { return []; }
    }

    /** Teks dirapikan untuk dicocokkan: huruf kecil, tanda baca jadi spasi (kecuali & untuk "j&t"). */
    public static function norm(string $t): string
    {
        $t = mb_strtolower($t);
        $t = preg_replace('/[^\p{L}\p{N}&]+/u', ' ', $t);
        return ' ' . trim(preg_replace('/\s+/u', ' ', $t)) . ' ';
    }

    /** Daftar kata kunci satu aturan. */
    public static function kata(array $r): array
    {
        return array_values(array_filter(array_map(fn($k) => trim(self::norm($k)), preg_split('/[,\n]+/', (string)$r['kata']) ?: []), fn($k) => $k !== ''));
    }

    /** Aturan pertama yang cocok dengan teks (kata utuh / frasa utuh). */
    public static function cocok(string $teks, ?array $daftar = null): ?array
    {
        $n = self::norm($teks);
        if (trim($n) === '') return null;
        foreach ($daftar ?? self::aturan() as $r) {
            foreach (self::kata($r) as $k) if (str_contains($n, ' ' . $k . ' ')) return $r;
        }
        return null;
    }

    /** Dipanggil Chat::kirim setelah pesan customer (teks / foto berketerangan) tersimpan. */
    public static function proses(array $m): void
    {
        if (!self::aktif() || $m['dari'] !== 'cust' || !in_array((string)$m['jenis'], ['teks', 'foto'], true)) return;
        $cid = (int)$m['customer_id']; $tid = (int)$m['thread_id']; $mid = (int)$m['id'];
        $r = trim((string)$m['isi']) !== '' ? self::cocok((string)$m['isi']) : null;
        // aturan yang sama baru menjawab lagi setelah beberapa jam (per customer)
        if ($r && !Batas::boleh('bot:' . $cid . ':' . (int)$r['id'], 1, self::jedaJam() * 3600)) $r = null;
        $t = Chat::threadById($tid);
        $mulai = max((int)strtotime((string)($t['admin_balas_at'] ?? '')), time() - self::RENTETAN_MENIT * 60);
        $sudahCatatan = !empty($t['bot_catatan_at']) && strtotime((string)$t['bot_catatan_at']) >= $mulai;
        if ($r) {
            [$isi, $meta] = self::jawab($r, $m);
            // pesan lain di rentetan ini yang tidak terjawab bot → beri tahu sudah diteruskan ke admin (sekali per rentetan)
            $lain = (int)Db::val("SELECT COUNT(*) FROM chat_messages WHERE thread_id = ? AND dari = 'cust' AND id <> ? AND jenis IN ('teks','foto') AND COALESCE(bot_jawab_id,0) = 0 AND created_at >= ?",
                [$tid, $mid, date('Y-m-d H:i:s', $mulai)], 0);
            if ($lain > 0 && !$sudahCatatan) { $isi .= "\n\n" . self::CATATAN; $sudahCatatan = true; Db::update('chat_threads', ['bot_catatan_at' => Util::now()], 'id = :id', ['id' => $tid]); }
            $b = Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'bot' => true, 'isi' => $isi, 'meta' => $meta, 'balas_id' => $mid, 'klien_id' => 'bot' . $mid]);
            Db::update('chat_messages', ['bot_jawab_id' => (int)$b['id']], 'id = :id', ['id' => $mid]);
            Db::run('UPDATE chat_bot SET dipakai = COALESCE(dipakai,0) + 1, dipakai_at = ? WHERE id = ?', [Util::now(), (int)$r['id']]);
            return;
        }
        // tidak ada aturan cocok: kalau bot sudah menjawab sesuatu di rentetan ini, kabari bahwa pesan ini diteruskan ke admin
        if ($sudahCatatan) return;
        $botTadi = (int)Db::val("SELECT COUNT(*) FROM chat_messages WHERE thread_id = ? AND jenis = 'bot' AND created_at >= ?", [$tid, date('Y-m-d H:i:s', $mulai)], 0);
        if ($botTadi > 0) {
            Db::update('chat_threads', ['bot_catatan_at' => Util::now()], 'id = :id', ['id' => $tid]);
            Chat::kirim(['cid' => $cid, 'dari' => 'admin', 'bot' => true, 'isi' => self::CATATAN, 'balas_id' => $mid, 'klien_id' => 'botc' . $mid]);
        }
    }

    /** @return array{0:string,1:?array} [teks jawaban, meta kartu] */
    public static function jawab(array $r, array $m): array
    {
        $cid = (int)$m['customer_id'];
        $c = CustomerRepo::find($cid) ?: [];
        $isi = self::isiTemplat((string)$r['jawaban'], $c);
        switch ((string)$r['jenis']) {
            case 'rekening':
                return [$isi, null];
            case 'resi':
                $inv = self::invoiceUntukResi($cid);
                if (!$inv) return ['Belum ada pesanan yang tercatat untukmu. Kalau baru order, invoice muncul setelah dicatat admin ya.', null];
                return [$isi, ['kartu' => 'resi', 'invoice_ids' => array_column($inv, 'id')]];
            case 'tagihan':
                $inv = Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 ORDER BY id DESC LIMIT 3", [$cid]);
                if (!$inv) {
                    $akhir = Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1", [$cid]);
                    if (!$akhir) return ['Belum ada tagihan untukmu saat ini 👍', null];
                    return ['Semua tagihanmu sudah lunas ✓ Terima kasih! 💜', ['kartu' => 'tagihan', 'invoice_ids' => array_column($akhir, 'id')]];
                }
                return [$isi, ['kartu' => 'tagihan', 'invoice_ids' => array_column($inv, 'id')]];
            case 'status':
                $inv = Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 2", [$cid]);
                if (!$inv) return ['Belum ada pesanan yang tercatat untukmu. Kalau baru order, invoice muncul setelah dicatat admin ya.', null];
                return [$isi, ['kartu' => 'status', 'invoice_ids' => array_column($inv, 'id')]];
            case 'stok':
                return self::jawabStok($isi, $m);
            case 'foto_paket':
                $iid = (int)Db::val("SELECT p.invoice_id FROM invoice_packing_photos p JOIN invoices i ON i.id = p.invoice_id
                                     WHERE i.customer_id = ? AND i.deleted_at IS NULL ORDER BY p.id DESC LIMIT 1", [$cid], 0);
                if (!$iid) return ['Foto paketmu belum ada — biasanya diunggah admin saat paket disiapkan. Nanti otomatis muncul juga di halaman invoice ya 📸', null];
                return [$isi, ['kartu' => 'foto_packing', 'invoice_id' => $iid]];
        }
        return [$isi, null];
    }

    /** Invoice yang paling relevan untuk pertanyaan resi: yang sudah dikirim / punya resi / belum diterima, terbaru dulu. */
    private static function invoiceUntukResi(int $cid): array
    {
        $rows = Db::all("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 6", [$cid]);
        $pilih = array_values(array_filter($rows, fn($i) => empty($i['diterima_at']) && (!empty($i['shipped_at']) || Resi::untukInvoice((int)$i['id']))));
        return array_slice($pilih ?: array_slice($rows, 0, 1), 0, 3);
    }

    /** Stok Ready Stock: produk dari kartu produk terakhir di chat (24 jam), atau nama produk yang disebut di pesan. */
    private static function jawabStok(string $isi, array $m): array
    {
        if (!ReadyStock::aktif()) return ['Ready Stock sedang tutup sementara. Admin akan membalas pertanyaanmu ya 🙏', null];
        $sid = 0;
        foreach (Db::all("SELECT meta FROM chat_messages WHERE thread_id = ? AND jenis = 'kartu' AND created_at >= ? ORDER BY id DESC LIMIT 10",
                         [(int)$m['thread_id'], date('Y-m-d H:i:s', time() - 86400)]) as $r) {
            $mt = json_decode((string)$r['meta'], true);
            if (is_array($mt) && ($mt['kartu'] ?? '') === 'rs') { $sid = (int)$mt['stok_id']; break; }
        }
        if (!$sid) $sid = self::cariProduk((string)$m['isi']);
        if (!$sid) return ['Mau tanya stok barang yang mana? Semua barang Ready Stock & stoknya ada di sini 👇', ['kartu' => 'link', 'url' => Util::url('rs'), 'label' => '🛍️ Lihat Ready Stock']];
        $s = Db::first('SELECT * FROM stok_fisik WHERE id = ?', [$sid]);
        if (!$s) return ['Barang itu sudah tidak dijual. Admin akan membalas ya 🙏', null];
        $dijual = (int)$s['posting'] === 1 && (int)$s['active'] === 1 && (float)$s['harga'] > 0;
        if (!$dijual || (int)$s['qty'] <= 0) {
            return ['Yah, ' . $s['item_name'] . ' lagi habis 😢 Ketuk 🔔 Kabari kalau ready — nanti ' . Chat::nama() . ' kabari di sini. Admin juga akan membalas soal restock ya.',
                    ['kartu' => 'rs', 'stok_id' => $sid]];
        }
        return [$s['item_name'] . ' masih ready ✓ Stok tinggal ' . (int)$s['qty'] . '. Ketuk 🛒 Beli untuk langsung pesan.', ['kartu' => 'rs', 'stok_id' => $sid]];
    }

    /** Produk Ready Stock yang namanya paling cocok dengan pesan (minimal satu kata ≥ 4 huruf sama). */
    private static function cariProduk(string $teks): int
    {
        $kata = array_values(array_filter(explode(' ', trim(self::norm($teks))), fn($k) => mb_strlen($k) >= 4 && !in_array($k, ['stok', 'stock', 'ready', 'masih', 'restock', 'yang', 'kapan', 'berapa', 'barang', 'tolong', 'kakak'], true)));
        if (!$kata) return 0;
        $terbaik = 0; $skor = 0;
        foreach (Db::all('SELECT id, item_name FROM stok_fisik WHERE posting = 1 AND active = 1 AND harga > 0 LIMIT 500') as $s) {
            $nm = self::norm((string)$s['item_name']);
            $n = 0; foreach ($kata as $k) if (str_contains($nm, ' ' . $k . ' ') || str_contains($nm, $k)) $n++;
            if ($n > $skor) { $skor = $n; $terbaik = (int)$s['id']; }
        }
        return $terbaik;
    }

    /** {nama} {rekening} {trip} {jadwal} {bisnis} {minji} */
    public static function isiTemplat(string $t, array $c): string
    {
        $rekening = '';
        $rek = preg_replace('/\D/', '', Settings::get('bank_account'));
        if ($rek !== '') $rekening = Settings::get('bank_name') . ' ' . Jr::rek($rek) . "\na.n. " . Settings::get('bank_holder');
        if (Settings::get('qris_path') !== '') $rekening .= ($rekening !== '' ? "\n" : '') . 'atau scan QRIS di halaman invoice.';
        if ($rekening === '') $rekening = '(info rekening ada di halaman invoice)';
        $jadwal = [];
        foreach (Chat::HARI as $h => $nm) { $j = Chat::jadwal()[$h] ?? null; $jadwal[] = $nm . ': ' . (is_array($j) ? str_replace(':', '.', $j[0]) . '–' . str_replace(':', '.', $j[1]) : 'libur'); }
        $trip = (int)TripRepo::bawaan();
        return strtr($t, [
            '{nama}' => explode(' ', trim((string)($c['invoice_name'] ?? 'kak')))[0], '{rekening}' => $rekening,
            '{trip}' => $trip ? (string)Db::val('SELECT name FROM trips WHERE id = ?', [$trip], '-') : 'belum ada trip yang berjalan',
            '{jadwal}' => implode("\n", $jadwal), '{bisnis}' => Settings::get('business_name'), '{minji}' => Chat::nama(),
        ]);
    }
}
