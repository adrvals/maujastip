<?php
/**
 * Blast (v31) — Pusat WA Blast & Email Blast Manual yang dikendalikan penuh oleh Admin/Owner (bukan otomatis).
 *
 * Mendukung:
 *  - Tagihan / pengingat pembayaran (belum lunas, DP kurang dari X%, dll.)
 *  - Informasi barang tiba / pilih kurir pengiriman
 *  - Informasi nomor resi / paket sudah dikirim
 *  - Pengumuman / informasi umum (open PO, jadwal trip, promo, dll.)
 *
 * Fitur:
 *  - Filter per buku trip, sasaran, batas % pembayaran, dan checklist pilih manual per customer.
 *  - Variabel personal otomatis: {nama}, {nama_asli}, {no_invoice}, {trip}, {total}, {dibayar}, {sisa}, {persen}, {kurir}, {resi}, {link}, {rekening}, {bisnis}.
 *  - Email Blast: masuk ke email_antrean dengan penjadwalan bertahap (anti-spam burst) & header RFC/List-Unsubscribe lengkap.
 *  - WA Blast: Mode Antrean Klik Beruntun 1-ketuk (membuka WhatsApp per customer + otomatis mencatat riwayat Tagih/WA) & Ekspor CSV.
 */
class Blast
{
    public const JENIS = [
        'tagih' => '🧾 Pengingat Tagihan / Pelunasan',
        'tiba'  => '📦 Info Barang Tiba & Pilih Kurir',
        'resi'  => '🚚 Info Nomor Resi Pengiriman',
        'info'  => '📢 Informasi Umum / Jadwal Open PO',
    ];

    public const SASARAN = [
        'belum_lunas'   => 'Masih ada sisa tagihan (Belum Lunas)',
        'belum_kirim'   => 'Pesanan belum dikirim (di trip ini)',
        'sudah_resi'    => 'Sudah ada nomor resi / dikirim (di trip ini)',
        'alamat_kurang' => 'Alamat pengiriman belum lengkap (di trip ini)',
        'semua_trip'    => 'Semua customer di trip ini',
        'semua_cust'    => 'Semua customer aktif (seluruh trip)',
    ];

    public const ISIAN = ['{nama}', '{nama_asli}', '{no_invoice}', '{trip}', '{total}', '{dibayar}', '{sisa}', '{persen}', '{kurir}', '{resi}', '{link}', '{rekening}', '{bisnis}'];

    /** Templat bawaan per jenis blast: [subjek_email, judul_email, label_tombol, isi_pesan] */
    public static function bawaan(string $jenis): array
    {
        return match ($jenis) {
            'tagih' => [
                'Pengingat Tagihan Invoice {no_invoice} ({trip}) — {bisnis}',
                'Rincian Tagihan Invoice {no_invoice}',
                'Lihat & Bayar Invoice',
                "Halo kak {nama} 👋\n\nAdmin {bisnis} izin menginfokan rincian tagihan untuk pesanan kakak di {trip}:\n\nNo. Invoice: {no_invoice}\nTotal Tagihan: {total}\nSudah Dibayar: {dibayar} ({persen}%)\nSisa Tagihan: {sisa}\n\nRincian lengkap & unggah bukti transfer bisa langsung diakses melalui portal resmi kami:\n{link}\n\nPembayaran dapat ditransfer ke rekening resmi:\n{rekening}\n\nJika sudah melakukan pembayaran, mohon abaikan pesan ini atau unggah bukti bayar di link di atas ya kak. Terima kasih banyak 🙏",
            ],
            'tiba' => [
                'Update Pesanan {no_invoice} ({trip}) Siap Diproses — {bisnis}',
                'Pesanan {no_invoice} Siap Diproses Pengiriman',
                'Cek Invoice & Pilih Kurir',
                "Halo kak {nama} 👋\n\nKabar gembira dari {bisnis}! Barang pesanan kakak untuk {trip} (Invoice {no_invoice}) sudah siap diproses pengirimannya.\n\nTotal: {total} · Sisa tagihan: {sisa}\nKurir saat ini: {kurir}\n\nMohon cek kelengkapan alamat pengiriman, pilihan ekspedisi/kurir, serta pelunasan tagihan melalui portal berikut ya kak:\n{link}\n\nTerima kasih banyak kak 🙏",
            ],
            'resi' => [
                'Nomor Resi Pengiriman Invoice {no_invoice} — {bisnis}',
                'Paket Pesanan {no_invoice} Telah Diproses',
                'Lacak Paket di Portal',
                "Halo kak {nama} 👋\n\nPaket pesanan kakak dari {bisnis} ({trip} · Invoice {no_invoice}) sudah memiliki nomor resi pengiriman:\n\nEkspedisi: {kurir}\nNomor Resi: {resi}\n\nKakak bisa menyalin nomor resi dan melacak posisi paket langsung lewat link berikut:\n{link}\n\nSemoga paketnya cepat sampai dengan selamat ya kak! 🙏",
            ],
            default => [
                'Informasi Terbaru dari {bisnis}',
                'Informasi Terbaru {bisnis}',
                'Buka Portal {bisnis}',
                "Halo kak {nama} 👋\n\nAda informasi terbaru dari {bisnis} untuk kakak:\n\n[Tulis informasi / pengumuman di sini]\n\nCek katalog, jadwal trip, dan invoice kakak di:\n{link}\n\nTerima kasih sudah belanja bareng {bisnis}! 🙏",
            ],
        };
    }

    /** Ambil templat yang aktif (sudah disimpan admin di Settings, atau bawaan). */
    public static function templat(string $jenis): array
    {
        if (!isset(self::JENIS[$jenis])) $jenis = 'tagih';
        [$defSub, $defJud, $defBtn, $defIsi] = self::bawaan($jenis);
        $raw = Settings::get('blast_tpl_' . $jenis, '');
        if ($raw !== '') {
            $j = json_decode($raw, true);
            if (is_array($j)) {
                return [
                    'subjek' => trim((string)($j['subjek'] ?? '')) ?: $defSub,
                    'judul'  => trim((string)($j['judul'] ?? '')) ?: $defJud,
                    'tombol' => trim((string)($j['tombol'] ?? '')) ?: $defBtn,
                    'isi'    => trim((string)($j['isi'] ?? '')) ?: $defIsi,
                ];
            }
        }
        return ['subjek' => $defSub, 'judul' => $defJud, 'tombol' => $defBtn, 'isi' => $defIsi];
    }

    /** Simpan templat kustom untuk jenis tertentu. */
    public static function simpanTemplat(string $jenis, array $d): void
    {
        if (!isset(self::JENIS[$jenis])) $jenis = 'tagih';
        $val = [
            'subjek' => mb_substr(trim((string)($d['subjek'] ?? '')), 0, 180),
            'judul'  => mb_substr(trim((string)($d['judul'] ?? '')), 0, 180),
            'tombol' => mb_substr(trim((string)($d['tombol'] ?? '')), 0, 60),
            'isi'    => mb_substr(trim(str_replace("\r\n", "\n", (string)($d['isi'] ?? ''))), 0, 4000),
        ];
        Settings::set('blast_tpl_' . $jenis, json_encode($val, JSON_UNESCAPED_UNICODE));
    }

    /** Sasaran default saat admin berganti jenis blast. */
    public static function sasaranDefault(string $jenis): string
    {
        return match ($jenis) {
            'tagih' => 'belum_lunas',
            'tiba'  => 'belum_kirim',
            'resi'  => 'sudah_resi',
            default => 'semua_trip',
        };
    }

    /**
     * Ambil daftar penerima sesuai filter.
     * @return array{rows:list<array>,ringkas:array}
     */
    public static function daftarPenerima(int $tripId, string $sasaran, int $maksPersen = 100, string $statusInv = 'semua', string $q = ''): array
    {
        if (!isset(self::SASARAN[$sasaran])) $sasaran = 'belum_lunas';
        $q = trim($q);
        $out = [];

        if ($sasaran === 'semua_cust') {
            $w = ['c.active = 1', '(c.merged_into IS NULL OR c.merged_into = 0)'];
            $a = [];
            if ($q !== '') {
                $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(COALESCE(c.real_name,\'\')) LIKE ? OR LOWER(COALESCE(c.email,\'\')) LIKE ? OR c.wa LIKE ?)';
                $lk = '%' . mb_strtolower($q) . '%';
                array_push($a, $lk, $lk, $lk, $lk);
            }
            $custs = Db::all('SELECT c.* FROM customers c WHERE ' . implode(' AND ', $w) . ' ORDER BY c.invoice_name ASC LIMIT 2000', $a);
            foreach ($custs as $c) {
                $out[] = self::lengkapiBaris([
                    'row_key' => 'c_' . (int)$c['id'],
                    'cid' => (int)$c['id'],
                    'invoice_id' => 0,
                    'invoice_name' => (string)$c['invoice_name'],
                    'real_name' => (string)($c['real_name'] ?? ''),
                    'wa' => (string)($c['wa'] ?? ''),
                    'email' => (string)($c['email'] ?? ''),
                    'email_ok_at' => $c['email_ok_at'] ?? null,
                    'address' => (string)($c['address'] ?? ''),
                    'district' => (string)($c['district'] ?? ''),
                    'city' => (string)($c['city'] ?? ''),
                    'province' => (string)($c['province'] ?? ''),
                    'number' => '-',
                    'trip_name' => '-',
                    'total' => 0.0,
                    'paid' => 0.0,
                    'balance' => 0.0,
                    'ship_method' => '',
                    'ship_note' => '',
                    'shipped_at' => null,
                    'ditagih_at' => null,
                    'ditagih_n' => 0,
                    'resi' => '',
                ]);
            }
        } else {
            $w = ["i.deleted_at IS NULL", "i.status <> 'batal'", "c.active = 1", "(c.merged_into IS NULL OR c.merged_into = 0)"];
            $a = [];
            if ($tripId >= 0) {
                $w[] = 'i.trip_id = ?';
                $a[] = $tripId;
            }
            if ($statusInv === 'kunci') {
                $w[] = 'i.finalized_at IS NOT NULL';
            }
            if ($sasaran === 'belum_lunas') {
                $w[] = 'i.total > 0 AND i.balance > 0.5';
            } elseif ($sasaran === 'belum_kirim') {
                $w[] = 'i.shipped_at IS NULL';
            }
            if ($q !== '') {
                $w[] = '(LOWER(c.invoice_name) LIKE ? OR LOWER(i.number) LIKE ? OR LOWER(COALESCE(c.email,\'\')) LIKE ? OR c.wa LIKE ?)';
                $lk = '%' . mb_strtolower($q) . '%';
                array_push($a, $lk, $lk, $lk, $lk);
            }
            $rows = Db::all("SELECT i.id AS invoice_id, i.number, i.total, i.paid, i.balance, i.status, i.finalized_at,
                                    i.ship_method, i.ship_note, i.shipped_at, i.ditagih_at, i.ditagih_n,
                                    c.id AS cid, c.invoice_name, c.real_name, c.wa, c.email, c.email_ok_at,
                                    c.address, c.district, c.city, c.province,
                                    t.name AS trip_name,
                                    (SELECT sp.awb FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.awb IS NOT NULL AND sp.awb <> '' ORDER BY sp.id DESC LIMIT 1) AS awb_jnt,
                                    (SELECT sc.resi FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND sc.resi IS NOT NULL AND sc.resi <> '' ORDER BY sc.id DESC LIMIT 1) AS resi_co
                             FROM invoices i
                             JOIN customers c ON c.id = i.customer_id
                             LEFT JOIN trips t ON t.id = i.trip_id
                             WHERE " . implode(' AND ', $w) . "
                             ORDER BY i.balance DESC, c.invoice_name ASC LIMIT 2000", $a);

            foreach ($rows as $r) {
                $total = (float)$r['total'];
                $paid  = max(0.0, (float)$r['paid']);
                $sisa  = max(0.0, (float)$r['balance']);
                $persen = $total > 0 ? (int)floor($paid * 100 / $total + 1e-9) : 0;
                $resi = trim((string)($r['awb_jnt'] ?: ($r['resi_co'] ?? '')));

                if ($sasaran === 'belum_lunas') {
                    if ($sisa <= 0.5) continue;
                    if ($maksPersen <= 0 ? ($paid > 0.5) : ($persen >= $maksPersen && $maksPersen < 100)) continue;
                } elseif ($sasaran === 'sudah_resi') {
                    if ($resi === '' && empty($r['shipped_at'])) continue;
                } elseif ($sasaran === 'alamat_kurang') {
                    if (!empty($r['shipped_at'])) continue;
                    if (!PortalAkun::kurangUntukKirim($r)) continue;
                }

                $r['row_key'] = 'i_' . (int)$r['invoice_id'];
                $r['resi'] = $resi;
                $out[] = self::lengkapiBaris($r);
            }
        }

        $siapWa = 0; $siapEmail = 0; $totalSisa = 0.0;
        foreach ($out as $x) {
            if ($x['wa_valid']) $siapWa++;
            if ($x['email_valid']) $siapEmail++;
            $totalSisa += (float)$x['sisa'];
        }

        return [
            'rows' => $out,
            'ringkas' => [
                'jumlah' => count($out),
                'siap_wa' => $siapWa,
                'siap_email' => $siapEmail,
                'sisa' => $totalSisa,
            ],
        ];
    }

    private static function lengkapiBaris(array $r): array
    {
        $total = (float)($r['total'] ?? 0);
        $paid  = max(0.0, (float)($r['paid'] ?? 0));
        $sisa  = max(0.0, (float)($r['balance'] ?? max(0.0, $total - $paid)));
        $persen = $total > 0 ? (int)floor($paid * 100 / $total + 1e-9) : 0;
        $wa = Util::normPhone((string)($r['wa'] ?? ''));
        $waValid = Util::phoneValid($wa);
        $email = strtolower(trim((string)($r['email'] ?? '')));
        $emailValid = Mailer::alamatValid($email);
        $kurir = KirimRepo::label((string)($r['ship_method'] ?? ''), (string)($r['ship_note'] ?? '')) ?: 'Belum dipilih';
        $link = !empty($r['number']) && $r['number'] !== '-'
            ? Wa::portalLinkNo((string)$r['number'])
            : Mailer::tautan('portal');

        $r['total'] = $total;
        $r['paid'] = $paid;
        $r['sisa'] = $sisa;
        $r['persen'] = $persen;
        $r['wa_norm'] = $wa;
        $r['wa_valid'] = $waValid;
        $r['email'] = $email;
        $r['email_valid'] = $emailValid;
        $r['kurir'] = $kurir;
        $r['link'] = $link;
        return $r;
    }

    /** Nilai pengganti variabel {nama}, {no_invoice}, dll. untuk 1 baris penerima. */
    public static function nilaiBaris(array $r): array
    {
        $namaInvoice = trim((string)($r['invoice_name'] ?? 'Kak'));
        $namaAsli = trim((string)($r['real_name'] ?? '')) ?: $namaInvoice;
        return [
            '{nama}'       => $namaInvoice,
            '{nama_asli}'  => $namaAsli,
            '{no_invoice}' => (string)($r['number'] ?? '-'),
            '{trip}'       => (string)($r['trip_name'] ?? '') !== '' ? (string)$r['trip_name'] : TripKerja::nama(),
            '{total}'      => Util::rp((float)($r['total'] ?? 0)),
            '{dibayar}'    => Util::rp((float)($r['paid'] ?? 0)),
            '{sisa}'       => Util::rp((float)($r['sisa'] ?? 0)),
            '{persen}'     => (string)(int)($r['persen'] ?? 0),
            '{kurir}'      => (string)($r['kurir'] ?? '-'),
            '{resi}'       => (string)($r['resi'] ?? '') !== '' ? (string)$r['resi'] : '-',
            '{link}'       => (string)($r['link'] ?? Mailer::tautan('portal')),
            '{rekening}'   => Wa::rekening(),
            '{bisnis}'     => Settings::get('business_name', '@maujastipih'),
        ];
    }

    /** Terapkan templat teks ke 1 baris penerima. */
    public static function renderTeks(string $tpl, array $r): string
    {
        return strtr($tpl, self::nilaiBaris($r));
    }

    /** Ubah teks biasa menjadi paragraf & kotak info HTML yang bersih dan rapi untuk Email Anti-Spam. */
    public static function teksKeHtmlEmail(string $teksPersonal, array $r, string $jenis): string
    {
        $blok = preg_split("/\n{2,}/", trim(str_replace("\r\n", "\n", $teksPersonal))) ?: [];
        $html = '';
        foreach ($blok as $p) {
            $pEsc = nl2br(e(trim($p)));
            // Ubah URL mentah menjadi link yang rapi
            $pEsc = (string)preg_replace('~(https?://[^\s<]+)~i', '<a href="$1" style="color:#5B5BD6;font-weight:600;text-decoration:underline">$1</a>', $pEsc);
            $html .= '<p style="margin:0 0 12px">' . $pEsc . '</p>';
        }
        // Tambahkan kartu ringkasan rapi untuk tagihan atau resi
        if ($jenis === 'tagih' && (float)($r['total'] ?? 0) > 0) {
            $html .= '<table role="presentation" style="width:100%;border-collapse:collapse;background:#F8F7FC;border:1px solid #E6E3F5;border-radius:12px;margin:14px 0;font-size:13px">'
                   . '<tr><td style="padding:8px 12px;color:#6E7191">No. Invoice</td><td style="padding:8px 12px;text-align:right;font-weight:700">' . e((string)$r['number']) . '</td></tr>'
                   . '<tr><td style="padding:8px 12px;color:#6E7191">Total Tagihan</td><td style="padding:8px 12px;text-align:right">' . e(Util::rp($r['total'])) . '</td></tr>'
                   . '<tr><td style="padding:8px 12px;color:#6E7191">Sudah Dibayar</td><td style="padding:8px 12px;text-align:right">' . e(Util::rp($r['paid'])) . ' (' . (int)$r['persen'] . '%)</td></tr>'
                   . '<tr style="border-top:1px solid #E6E3F5"><td style="padding:10px 12px;font-weight:700;color:#1E2150">Sisa Tagihan</td><td style="padding:10px 12px;text-align:right;font-weight:800;color:#D92D45;font-size:15px">' . e(Util::rp($r['sisa'])) . '</td></tr>'
                   . '</table>';
        } elseif ($jenis === 'resi' && (string)($r['resi'] ?? '') !== '') {
            $html .= '<div style="background:#F8F7FC;border:1px solid #E6E3F5;border-radius:12px;padding:12px 14px;margin:14px 0;font-size:13px">'
                   . '<div>Kurir: <b>' . e((string)$r['kurir']) . '</b></div>'
                   . '<div style="margin-top:4px">No. Resi: <b style="font-family:monospace;font-size:15px;letter-spacing:0.5px;color:#5B5BD6">' . e((string)$r['resi']) . '</b></div>'
                   . '</div>';
        }
        return $html;
    }

    /**
     * Eksekusi Email Blast ke daftar row_key yang dipilih admin.
     * Menggunakan penjadwalan bertahap (15 email per menit) di email_antrean agar aman dari limit & filter spam.
     * @return array{antre:int,dilewati:int,langsung:int}
     */
    public static function kirimEmailBlast(array $rowsTerpilih, string $jenis, string $subjekTpl, string $judulTpl, string $tombolTpl, string $isiTpl): array
    {
        if (!Mailer::aktif()) throw new RuntimeException('Pengiriman email belum aktif. Aktifkan terlebih dahulu di Pengaturan › Email & Notifikasi.');
        $antre = 0;
        $dilewati = 0;
        $now = time();
        $batchSize = 15; // 15 email per gelombang agar tidak terkena rate-limit cPanel / Gmail burst filter

        foreach (array_values($rowsTerpilih) as $idx => $r) {
            if (empty($r['email_valid']) || empty($r['email'])) {
                $dilewati++;
                continue;
            }
            $subjek = Mailer::rapikanSubjek(self::renderTeks($subjekTpl, $r));
            $judul  = self::renderTeks($judulTpl, $r);
            $tombol = self::renderTeks($tombolTpl, $r);
            $teks   = self::renderTeks($isiTpl, $r);
            $isiHtml = self::teksKeHtmlEmail($teks, $r, $jenis);
            $link   = (string)($r['link'] ?? Mailer::tautan('portal'));
            $htmlLengkap = Mailer::bungkus($judul, $isiHtml, $tombol !== '' ? [$tombol, $link] : null);

            $delayDetik = (int)floor($idx / $batchSize) * 45;
            $kirimSetelah = date('Y-m-d H:i:s', $now + $delayDetik);
            $idAntre = Mailer::antre('blast_' . $jenis, (string)$r['email'], $subjek, $htmlLengkap, '', $kirimSetelah);
            if ($idAntre > 0) {
                $antre++;
                if ($jenis === 'tagih' && (int)($r['invoice_id'] ?? 0) > 0) {
                    try { Tagih::catat((int)$r['invoice_id'], 'Email Blast manual'); } catch (Throwable $e) {}
                }
            } else {
                $dilewati++;
            }
        }

        // Langsung kirim gelombang pertama setelah respons selesai agar cepat tanpa menahan loading halaman
        if ($antre > 0) {
            register_shutdown_function(static function (): void {
                try { Mailer::prosesAntrean(15); } catch (Throwable $e) {}
            });
        }

        Audit::log('blast_email', 'blast', $jenis, null, ['jumlah' => $antre, 'dilewati' => $dilewati]);
        return ['antre' => $antre, 'dilewati' => $dilewati];
    }

    /**
     * v38: Eksekusi Blast langsung ke Ekosistem Chat Messenger Web (Chat Inbox Customer).
     * Pesan masuk ke ruang obrolan masing-masing customer terpilih + memicu notifikasi push browser.
     * @return array{terkirim:int}
     */
    public static function kirimChatBlast(array $rowsTerpilih, string $jenis, string $isiTpl): array
    {
        $terkirim = 0;
        $sudahCid = [];
        foreach (array_values($rowsTerpilih) as $r) {
            $cid = (int)($r['cid'] ?? 0);
            $invId = (int)($r['invoice_id'] ?? 0);
            if ($cid <= 0) continue;
            // Hindari kirim dobel ke customer yang sama bila sasaran semua_cust
            $kunciUnik = $invId > 0 ? ('i_' . $invId) : ('c_' . $cid);
            if (isset($sudahCid[$kunciUnik])) continue;
            $sudahCid[$kunciUnik] = true;

            $teks = trim(self::renderTeks($isiTpl, $r));
            if ($teks === '') continue;

            try {
                Chat::kirim([
                    'cid'  => $cid,
                    'dari' => 'admin',
                    'isi'  => $teks,
                ]);
                $terkirim++;
                if ($jenis === 'tagih' && $invId > 0) {
                    try { Tagih::catat($invId, 'Chat Inbox Blast'); } catch (Throwable $e) {}
                }
            } catch (Throwable $e) {
                @error_log('kirimChatBlast cid=' . $cid . ': ' . $e->getMessage());
            }
        }
        Audit::log('blast_chat', 'blast', $jenis, null, ['jumlah' => $terkirim]);
        return ['terkirim' => $terkirim];
    }
}
