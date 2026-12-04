<?php
/**
 * Notif (v29) — notifikasi email "pintar" untuk admin & customer. Hanya hal yang butuh tindakan, dengan aturan anti-spam:
 *
 *  ADMIN (pilihan per admin di Akun Admin, ke email masing-masing):
 *   - chat   : chat customer yang belum dibaca admin setelah 10 menit — satu email per percakapan sampai admin membalas
 *   - bukti  : bukti bayar baru — digabung, maks. 1 email per jam
 *   - urgent : tombol "Minta admin segera merespon" — langsung (dibatasi per customer)
 *   - pagi   : ringkasan kerjaan setiap pagi
 *   - sistem : backup gagal, banyak percobaan login gagal (bawaan hanya Owner)
 *
 *  CUSTOMER (opsional, hanya bila email sudah diverifikasi & pilihannya dinyalakan di Akun Saya):
 *   - chat (balasan admin), invoice, bayar, kirim (resi)
 */
class Notif
{
    public const ADMIN = [
        'chat'   => ['Chat customer belum dibaca 10 menit', 'chat'],
        'bukti'  => ['Bukti bayar baru (maks. 1 email per jam)', 'payments'],
        'urgent' => ['⚡ Urgent dari customer (tombol Urgent di chat / "minta segera direspon")', 'invoices'],
        'pagi'   => ['Ringkasan kerjaan setiap pagi', ''],
        'sistem' => ['Peringatan sistem (backup gagal, login mencurigakan)', 'settings'],
        'setuju' => ['Pengajuan persetujuan dari admin (khusus Owner)', 'owner'],
    ];

    /** Pilihan notifikasi seorang admin (bawaan: semua yang sesuai hak aksesnya; "sistem" hanya Owner). */
    public static function prefAdmin(array $u): array
    {
        $j = json_decode((string)($u['notif'] ?? ''), true);
        $out = [];
        foreach (self::ADMIN as $k => [, $perm]) {
            $boleh = ($u['role'] ?? '') === 'owner' || $perm === '' || self::bisa($u, $perm);
            if ($k === 'sistem' && ($u['role'] ?? '') !== 'owner') $bawaan = false; else $bawaan = true;
            $out[$k] = $boleh && (is_array($j) && array_key_exists($k, $j) ? (bool)$j[$k] : $bawaan);
        }
        return $out;
    }

    private static function bisa(array $u, string $perm): bool
    {
        if (($u['role'] ?? '') === 'owner') return true;
        $p = json_decode((string)($u['permissions'] ?? '[]'), true) ?: [];
        return in_array($perm, $p, true);
    }

    /** Admin aktif yang punya email & menyalakan jenis notifikasi ini. @return list<array> */
    public static function penerimaAdmin(string $jenis): array
    {
        $out = [];
        try {
            foreach (Db::all('SELECT * FROM users WHERE active = 1') as $u) {
                if (!Mailer::alamatValid((string)($u['email'] ?? ''))) continue;
                if (!empty(self::prefAdmin($u)[$jenis])) $out[] = $u;
            }
        } catch (Throwable $e) { /* kolom belum ada sebelum migrasi */ }
        return $out;
    }

    private static function keAdmin(string $jenis, string $subjek, string $judul, string $isi, ?array $tombol, string $kunci, ?string $setelah = null): int
    {
        if (!Mailer::aktif()) return 0;
        $n = 0;
        foreach (self::penerimaAdmin($jenis) as $u) {
            if (Mailer::antre('admin_' . $jenis, (string)$u['email'], $subjek, Mailer::bungkus($judul, $isi, $tombol), $kunci !== '' ? $kunci . ':u' . $u['id'] : '', $setelah)) $n++;
        }
        return $n;
    }

    // ------------------------------------------------------------------ ADMIN

    /** Dipanggil dari Jadwal: chat dari customer yang belum dibaca admin selama ≥ 10 menit. */
    public static function chatBelumDibaca(): int
    {
        if (!Mailer::aktif()) return 0;
        $n = 0;
        $batas = date('Y-m-d H:i:s', time() - 600);
        // v30: berdasarkan pesan customer terakhir (bukan pesan terakhir di percakapan) — balasan otomatis bot tidak menghentikan email ini
        $rows = Db::all("SELECT t.*, c.invoice_name FROM chat_threads t JOIN customers c ON c.id = t.customer_id
                         WHERE t.unread_admin > 0 AND t.last_cust_at IS NOT NULL AND t.last_cust_at <= ? AND (t.email_admin_at IS NULL OR t.email_admin_at < t.last_cust_at)
                         ORDER BY t.last_cust_at LIMIT 20", [$batas]);
        foreach ($rows as $t) {
            $akhir = Db::first("SELECT isi, foto, jenis, meta FROM chat_messages WHERE thread_id = ? AND dari = 'cust' ORDER BY id DESC LIMIT 1", [(int)$t['id']]);
            $teks = $akhir ? Chat::ringkas($akhir) : (string)$t['last_teks'];
            $isi = '<p><b>' . e((string)$t['invoice_name']) . '</b> mengirim ' . (int)$t['unread_admin'] . ' pesan yang belum dibaca admin:</p>'
                 . '<blockquote style="margin:10px 0;padding:10px 12px;background:#F4F3FB;border-radius:10px">' . nl2br(e($teks)) . '</blockquote>'
                 . ($t['last_dari'] === 'admin' && $t['last_nama'] === Chat::namaBot() ? '<p style="color:#5B5BD6;font-size:13px">🤖 Sudah dijawab otomatis — cek apakah perlu balasan admin.</p>' : '')
                 . '<p style="color:#8A8DAA;font-size:12px">Email ini hanya dikirim sekali per percakapan sampai ada balasan dari admin.</p>';
            $n += self::keAdmin('chat', '💬 Chat belum dibalas: ' . (string)$t['invoice_name'], 'Ada chat customer yang menunggu', $isi,
                ['Buka chat', Mailer::tautan('chat', ['t' => (int)$t['id']])], 'chat:' . $t['id'] . ':' . $t['last_cust_at']);
            Db::update('chat_threads', ['email_admin_at' => Util::now()], 'id = :id', ['id' => (int)$t['id']]);
        }
        return $n;
    }

    /** Dipanggil dari Jadwal: bukti bayar baru, digabung maks. 1 email per jam. */
    public static function buktiPerJam(): int
    {
        if (!Mailer::aktif()) return 0;
        $akhir = Settings::get('notif_bukti_at', '');
        if ($akhir !== '' && strtotime($akhir) > time() - 3600) return 0;
        $dari = (int)Settings::get('notif_bukti_id', '0');
        if ($dari === 0) { Settings::set('notif_bukti_id', (string)(int)Db::val('SELECT COALESCE(MAX(id),0) FROM payment_proofs', [], 0)); return 0; }   // mulai dari sekarang
        $rows = Db::all("SELECT p.*, c.invoice_name FROM payment_proofs p LEFT JOIN customers c ON c.id = p.customer_id
                         WHERE p.id > ? AND p.status = 'menunggu' ORDER BY p.id LIMIT 50", [$dari]);
        $maks = (int)Db::val('SELECT COALESCE(MAX(id),0) FROM payment_proofs', [], 0);
        Settings::set('notif_bukti_id', (string)max($dari, $maks));
        if (!$rows) return 0;
        Settings::set('notif_bukti_at', Util::now());
        $li = '';
        foreach ($rows as $r) $li .= '<li><b>' . e((string)$r['invoice_name']) . '</b> — ' . e(Util::rp($r['amount'])) . ' <span style="color:#8A8DAA">(' . e(Util::fmtDateTime((string)$r['created_at'])) . ')</span></li>';
        $isi = '<p>' . count($rows) . ' bukti bayar baru menunggu dicek:</p><ul>' . $li . '</ul>';
        return self::keAdmin('bukti', '🧾 ' . count($rows) . ' bukti bayar baru', 'Bukti bayar baru menunggu dicek', $isi, ['Cek bukti bayar', Mailer::tautan('bukti')], '');
    }

    /** Dipanggil saat customer menekan "Minta admin segera merespon". */
    public static function urgent(int $cid, string $jenis, string $pesan, int $invoiceId = 0): int
    {
        if (!Mailer::aktif()) return 0;
        if (!Batas::boleh('notif-urgent:' . $cid, 3, 3600)) return 0;   // maks. 3 email per customer per jam
        $c = CustomerRepo::find($cid);
        $no = $invoiceId ? (string)Db::val('SELECT number FROM invoices WHERE id = ?', [$invoiceId], '') : '';
        $isi = '<p><b>' . e((string)($c['invoice_name'] ?? 'Customer')) . '</b> menekan <b>' . e($jenis) . '</b>' . ($no !== '' ? ' untuk invoice <b>' . e($no) . '</b>' : '') . '.</p>'
             . ($pesan !== '' ? '<blockquote style="margin:10px 0;padding:10px 12px;background:#FFF4E5;border-radius:10px">' . nl2br(e($pesan)) . '</blockquote>' : '');
        return self::keAdmin('urgent', '⚡ Urgent: ' . (string)($c['invoice_name'] ?? 'Customer') . ' minta segera direspon', 'Permintaan urgent dari customer', $isi,
            ['Buka Inbox', Mailer::tautan('inbox')], '');
    }

    /** v30 #1: ⚡ Urgent dari jendela chat — langsung ke admin chat (pembatas 1x per 3 jam ada di Chat::urgent). */
    public static function urgentChat(int $cid, int $threadId): int
    {
        if (!Mailer::aktif()) return 0;
        $c = CustomerRepo::find($cid);
        $pesan = array_reverse(Db::all("SELECT isi, foto, jenis, meta, created_at FROM chat_messages WHERE thread_id = ? AND dari = 'cust' AND jenis <> 'sistem' ORDER BY id DESC LIMIT 3", [$threadId]));
        $li = '';
        foreach ($pesan as $p) $li .= '<li style="margin:4px 0">' . nl2br(e(Chat::ringkas($p))) . ' <span style="color:#8A8DAA;font-size:12px">' . e(date('H.i', strtotime((string)$p['created_at']))) . '</span></li>';
        $isi = '<p><b>' . e((string)($c['invoice_name'] ?? 'Customer')) . '</b> menandai chatnya <b style="color:#D92D45">⚡ URGENT</b> dan minta admin segera membalas.</p>'
             . ($li !== '' ? '<p>Pesan terakhirnya:</p><ul style="margin:6px 0 10px;padding-left:18px">' . $li . '</ul>' : '')
             . '<p style="color:#8A8DAA;font-size:12px">Maks. 1 email per 3 jam per customer. Percakapan ini tetap di paling atas daftar chat sampai dibalas.</p>';
        $n = 0;
        if (!Mailer::aktif()) return 0;
        $penerima = [];
        try { $penerima = Db::all('SELECT * FROM users WHERE active = 1'); } catch (Throwable $e) {}
        foreach ($penerima as $u) {
            // admin chat (Owner / punya hak "Chat customer") yang tidak mematikan notifikasi urgent
            if (!Mailer::alamatValid((string)($u['email'] ?? ''))) continue;
            if (($u['role'] ?? '') !== 'owner' && !self::bisa($u, 'chat')) continue;
            $j = json_decode((string)($u['notif'] ?? ''), true);
            if (is_array($j) && array_key_exists('urgent', $j) && !$j['urgent']) continue;
            if (Mailer::antre('admin_urgent', (string)$u['email'], '⚡ URGENT chat: ' . (string)($c['invoice_name'] ?? 'Customer'),
                Mailer::bungkus('Customer minta segera dibalas', $isi, ['Buka chat', Mailer::tautan('chat', ['t' => $threadId])]), 'urgentchat:' . $threadId . ':' . date('YmdH') . ':u' . $u['id'])) $n++;
        }
        return $n;
    }

    /** v30 #17: pengajuan persetujuan baru → email ke Owner (langsung, satu email per pengajuan). */
    public static function persetujuanBaru(array $p): int
    {
        if (!Mailer::aktif()) return 0;
        $isi = '<p><b>' . e((string)$p['diajukan_nama']) . '</b> mengajukan: <b>' . e((string)$p['judul']) . '</b></p>'
             . ((float)$p['nominal'] > 0 ? '<p>Nominal: <b>' . e(Util::rp($p['nominal'])) . '</b></p>' : '')
             . ($p['ringkasan'] !== '' ? '<p>' . nl2br(e((string)$p['ringkasan'])) . '</p>' : '')
             . ($p['alasan'] !== '' ? '<blockquote style="margin:10px 0;padding:10px 12px;background:#F4F3FB;border-radius:10px">Alasan: ' . nl2br(e((string)$p['alasan'])) . '</blockquote>' : '')
             . '<p style="color:#8A8DAA;font-size:12px">Data belum berubah sampai kamu menyetujui. Otomatis kedaluwarsa dalam ' . Persetujuan::HARI_KEDALUWARSA . ' hari.</p>';
        $n = self::keAdmin('setuju', '⏳ Perlu persetujuan: ' . (string)$p['judul'], 'Ada pengajuan yang menunggu persetujuanmu', $isi,
            ['Buka Persetujuan', Mailer::tautan('persetujuan', ['id' => (int)$p['id']])], 'setuju:' . $p['id']);
        if ($n) register_shutdown_function(static function (): void { try { Mailer::prosesAntrean(4); } catch (Throwable $e) {} });
        return $n;
    }

    /** Dipanggil dari Jadwal: ringkasan kerjaan setiap pagi (sekali sehari, mulai jam di Pengaturan, bawaan 08:00). */
    public static function ringkasanPagi(): int
    {
        if (!Mailer::aktif()) return 0;
        $jam = (int)Settings::get('notif_pagi_jam', '8');
        if ((int)date('G') < $jam || Settings::get('notif_pagi_tgl', '') === Util::today()) return 0;
        Settings::set('notif_pagi_tgl', Util::today());
        $q = function (string $sql, array $a = []) { try { return (int)Db::val($sql, $a, 0); } catch (Throwable $e) { return 0; } };
        $baris = [
            ['💬 Chat belum dibalas', $q("SELECT COUNT(*) FROM chat_threads WHERE unread_admin > 0"), 'chat'],
            ['📦 Pertanyaan / komplain pesanan belum selesai', $q("SELECT COUNT(*) FROM chat_tanya WHERE status = 'buka'"), 'chat'],
            ['🧾 Bukti bayar belum dicek', $q("SELECT COUNT(*) FROM payment_proofs WHERE status = 'menunggu'"), 'bukti'],
            ['🛍️ Request barang baru', $q("SELECT COUNT(*) FROM customer_requests WHERE status = 'baru'"), 'requests'],
            ['📍 Pilih J&T/Paxel tapi alamat belum lengkap', self::kurirAlamatKurang(), 'kirim'],
            ['⏳ Invoice belum lunas lebih dari ' . (int)Settings::get('notif_umur_hari', '14') . ' hari', $q("SELECT COUNT(*) FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 AND created_at < ?", [date('Y-m-d H:i:s', time() - 86400 * (int)Settings::get('notif_umur_hari', '14'))]), 'invoices'],
            ['💰 Invoice lebih bayar belum diputuskan', $q("SELECT COUNT(*) FROM invoices WHERE status <> 'batal' AND deleted_at IS NULL AND paid > total + 0.5"), 'refund'],
            ['🧍 Customer baru kemungkinan dobel', $q("SELECT COUNT(*) FROM customers WHERE dobel_id > 0 AND dobel_cek_at IS NULL AND (merged_into IS NULL OR merged_into = 0)"), 'customers'],
        ];
        $ada = array_filter($baris, fn($b) => $b[1] > 0);
        if (!$ada) return 0;
        $li = '';
        foreach ($ada as [$label, $jml, $rute]) $li .= '<tr><td style="padding:7px 0">' . e($label) . '</td><td style="padding:7px 0;text-align:right"><a href="' . e(Mailer::tautan($rute)) . '" style="font-weight:800;color:#5B5BD6;text-decoration:none">' . $jml . '</a></td></tr>';
        $isi = '<p>Daftar kerjaan hari ini (' . e(Util::fmtDate(Util::today())) . '):</p><table style="width:100%;border-collapse:collapse;font-size:14px">' . $li . '</table>';
        return self::keAdmin('pagi', '☀️ Ringkasan kerjaan ' . Util::fmtDate(Util::today()), 'Selamat pagi! Ini daftar kerjaan hari ini', $isi, ['Buka dashboard', Mailer::tautan('dashboard')], 'pagi:' . Util::today());
    }

    public static function kurirAlamatKurang(): int
    {
        $n = 0;
        try {
            foreach (Db::all("SELECT DISTINCT c.* FROM customer_ship_pref p JOIN customers c ON c.id = p.customer_id
                              JOIN invoices i ON i.customer_id = c.id AND i.trip_id = p.trip_id AND i.status <> 'batal' AND i.deleted_at IS NULL AND (i.shipped_at IS NULL OR i.shipped_at = '')
                              WHERE p.method IN ('jnt','paxel','ojek')") as $c) if (PortalAkun::kurangUntukKirim($c)) $n++;
        } catch (Throwable $e) {}
        return $n;
    }

    /** Peringatan sistem ke admin yang menyalakan "sistem" (bawaan: Owner). Satu kunci hanya sekali per jam. */
    public static function sistem(string $subjek, string $isi, string $kunci): int
    {
        if (!Mailer::aktif()) return 0;
        if (!Batas::boleh('notif-sistem:' . $kunci, 1, 3600)) return 0;
        return self::keAdmin('sistem', '⚠️ ' . $subjek, $subjek, $isi, ['Buka panel admin', Mailer::tautan('dashboard')], '');
    }

    // ------------------------------------------------------------------ CUSTOMER

    public const CUSTOMER = [
        'chat'    => 'Balasan chat dari MinJi',
        'invoice' => 'Invoice terbit / berubah',
        'bayar'   => 'Pembayaran diterima',
        'kirim'   => 'Nomor resi sudah ada',
    ];

    /** Pilihan email customer (bawaan: semua nyala, tapi hanya terkirim bila email sudah diverifikasi). */
    public static function prefCustomer(array $c): array
    {
        $j = json_decode((string)($c['notif_prefs'] ?? ''), true);
        $em = is_array($j) && is_array($j['email'] ?? null) ? $j['email'] : [];
        $out = [];
        foreach (self::CUSTOMER as $k => $_) $out[$k] = array_key_exists($k, $em) ? (bool)$em[$k] : true;
        return $out;
    }

    public static function emailCustomerSiap(array $c): bool
    {
        return !empty($c['email_ok_at']) && Mailer::alamatValid((string)($c['email'] ?? ''));
    }

    /** Kirim (antre) email ke customer bila emailnya terverifikasi dan jenis ini dinyalakan. */
    public static function keCustomer(int $cid, string $jenis, string $subjek, string $judul, string $isi, ?array $tombol = null, string $kunci = '', ?string $setelah = null): int
    {
        if (!Mailer::aktif()) return 0;
        $c = CustomerRepo::find($cid);
        if (!$c || !self::emailCustomerSiap($c) || empty(self::prefCustomer($c)[$jenis])) return 0;
        return Mailer::antre('cust_' . $jenis, (string)$c['email'], $subjek, Mailer::bungkus($judul, '<p>Halo <b>' . e((string)$c['invoice_name']) . '</b>,</p>' . $isi, $tombol), $kunci, $setelah) > 0 ? 1 : 0;
    }

    /**
     * Dipanggil dari Jadwal: email ke customer untuk pembayaran diterima, invoice terkirim, dan nomor resi baru.
     * Sengaja MEMINDAI data (bukan menempel di kode pembayaran/invoice), jadi tidak menyentuh perhitungan uang sama sekali.
     */
    public static function customerBaru(): int
    {
        if (!Mailer::aktif()) return 0;
        $mulai = Util::now();
        $dari = Settings::get('notif_cust_at', '');
        if ($dari === '' || strtotime($dari) < time() - 3 * 86400) { Settings::set('notif_cust_at', $mulai); return 0; }   // mulai dari sekarang, tidak menyusulkan data lama
        // hanya customer yang emailnya sudah terverifikasi — lainnya langsung dilewati tanpa query tambahan
        $siap = Db::all("SELECT id FROM customers WHERE email_ok_at IS NOT NULL AND email IS NOT NULL AND email <> ''");
        if (!$siap) { Settings::set('notif_cust_at', $mulai); return 0; }
        $ids = implode(',', array_map(fn($r) => (int)$r['id'], $siap));
        $n = 0;
        $pernah = fn(string $k) => (int)Db::val('SELECT COUNT(*) FROM email_antrean WHERE kunci = ?', [$k], 0) > 0;
        $bisnis = Settings::get('business_name');

        // 1) pembayaran diterima
        foreach (Db::all("SELECT p.*, i.number, i.balance FROM payments p LEFT JOIN invoices i ON i.id = p.invoice_id
                          WHERE p.created_at > ? AND p.created_at <= ? AND p.voided_at IS NULL AND p.amount > 0 AND p.kind IN ('dp','pelunasan','sebagian')
                          AND p.customer_id IN ($ids) ORDER BY p.id LIMIT 100", [$dari, $mulai]) as $p) {
            $k = 'cbayar:' . $p['id'];
            if ($pernah($k)) continue;
            $isi = '<p>Pembayaran <b>' . e(Util::rp($p['amount'])) . '</b>' . ($p['number'] ? ' untuk invoice <b>' . e((string)$p['number']) . '</b>' : '') . ' sudah kami terima. Terima kasih! 🙏</p>'
                 . ($p['number'] ? '<p>' . ((float)$p['balance'] > 0.5 ? 'Sisa tagihan: <b>' . e(Util::rp($p['balance'])) . '</b>.' : '<b style="color:#1E8E5A">Invoice ini sudah LUNAS.</b>') . '</p>' : '');
            $n += self::keCustomer((int)$p['customer_id'], 'bayar', '✅ Pembayaran diterima — ' . $bisnis, 'Pembayaran diterima', $isi,
                ['Lihat invoice', Mailer::tautan('portal/invoices', ['cid' => (int)$p['customer_id']])], $k);
        }
        // 2) invoice terkirim / terbit
        foreach (Db::all("SELECT id, number, customer_id, total, balance, sent_at FROM invoices
                          WHERE sent_at > ? AND sent_at <= ? AND status <> 'batal' AND deleted_at IS NULL AND customer_id IN ($ids) ORDER BY id LIMIT 100", [$dari, $mulai]) as $i) {
            $k = 'cinv:' . $i['id'] . ':' . $i['sent_at'];
            if ($pernah($k)) continue;
            $isi = '<p>Invoice <b>' . e((string)$i['number']) . '</b> sudah terbit.</p><p>Total: <b>' . e(Util::rp($i['total'])) . '</b>'
                 . ((float)$i['balance'] > 0.5 ? ' · Sisa tagihan: <b>' . e(Util::rp($i['balance'])) . '</b>' : ' · <b style="color:#1E8E5A">Lunas</b>') . '</p>';
            $n += self::keCustomer((int)$i['customer_id'], 'invoice', '🧾 Invoice ' . $i['number'] . ' — ' . $bisnis, 'Invoice kamu sudah terbit', $isi,
                ['Lihat invoice', Mailer::tautan('portal/invoices', ['cid' => (int)$i['customer_id']])], $k);
        }
        // 3) nomor resi baru (J&T / Paxel / CO Shopee) — v31: hanya dikirim setelah paket benar-benar didrop ke ekspedisi (shipped_at IS NOT NULL)
        $resi = [];
        foreach (Db::all("SELECT sp.invoice_id, sp.customer_id, sp.method, sp.awb FROM shipments sp JOIN invoices i ON i.id = sp.invoice_id WHERE i.shipped_at > ? AND sp.awb IS NOT NULL AND sp.awb <> '' AND sp.status <> 'batal' AND sp.customer_id IN ($ids) LIMIT 200", [$dari]) as $r) {
            $resi[] = [(int)$r['customer_id'], (int)$r['invoice_id'], ShipmentRepo::METHODS[$r['method']] ?? (string)$r['method'], (string)$r['awb']];
        }
        foreach (Db::all("SELECT sc.invoice_id, sc.customer_id, sc.expedition, sc.resi FROM shopee_checkouts sc JOIN invoices i ON i.id = sc.invoice_id WHERE i.shipped_at > ? AND sc.resi IS NOT NULL AND sc.resi <> '' AND sc.cancelled_at IS NULL AND sc.customer_id IN ($ids) LIMIT 200", [$dari]) as $r) {
            $resi[] = [(int)$r['customer_id'], (int)$r['invoice_id'], 'Shopee' . ($r['expedition'] ? ' · ' . $r['expedition'] : ''), (string)$r['resi']];
        }
        foreach ($resi as [$cid, $invId, $kurir, $awb]) {
            $k = 'cresi:' . $cid . ':' . substr(sha1($awb), 0, 16);
            if ($pernah($k)) continue;
            $no = $invId ? (string)Db::val('SELECT number FROM invoices WHERE id = ?', [$invId], '') : '';
            $isi = '<p>Paketmu' . ($no !== '' ? ' (invoice <b>' . e($no) . '</b>)' : '') . ' sudah dikirim. 📦</p>'
                 . '<p>Kurir: <b>' . e($kurir) . '</b><br>No. resi: <b style="font-size:16px;letter-spacing:1px">' . e($awb) . '</b></p>'
                 . '<p style="color:#8A8DAA;font-size:12px">Buka invoice lalu ketuk <b>Lacak Paket</b> — nomor resi otomatis tersalin.</p>';
            $n += self::keCustomer($cid, 'kirim', '📦 Nomor resi paketmu — ' . $bisnis, 'Paketmu sudah dikirim', $isi,
                ['Lacak paket', Mailer::tautan('portal/invoices', ['cid' => $cid])], $k);
        }
        Settings::set('notif_cust_at', $mulai);
        return $n;
    }

    /** Balasan admin di chat: email ke customer hanya bila belum dibaca 10 menit (sekali per balasan beruntun). */
    public static function chatKeCustomer(): int
    {
        if (!Mailer::aktif()) return 0;
        $n = 0;
        $rows = Db::all("SELECT * FROM chat_threads WHERE unread_cust > 0 AND last_dari = 'admin' AND last_at <= ? AND (email_at IS NULL OR email_at < last_at) LIMIT 20",
                        [date('Y-m-d H:i:s', time() - 600)]);
        foreach ($rows as $t) {
            $isi = '<p>' . e(Chat::nama()) . ' membalas chatmu:</p><blockquote style="margin:10px 0;padding:10px 12px;background:#F4F3FB;border-radius:10px">' . nl2br(e((string)$t['last_teks'])) . '</blockquote>';
            $n += self::keCustomer((int)$t['customer_id'], 'chat', '💬 Ada balasan dari ' . Chat::nama() . ' — ' . Settings::get('business_name'), 'Ada balasan dari ' . Chat::nama(), $isi,
                ['Buka chat', Mailer::tautan('portal/invoices', ['cid' => (int)$t['customer_id'], 'chat' => 1])], 'cchat:' . $t['id'] . ':' . $t['last_at']);
            Db::update('chat_threads', ['email_at' => Util::now()], 'id = :id', ['id' => (int)$t['id']]);
        }
        return $n;
    }
}
