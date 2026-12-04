<?php
/**
 * KirimRepo — cara kirim per invoice (dipilih di Packing / Invoice) dan status "sudah dikirim".
 *
 * Satu invoice boleh dikirim dengan BEBERAPA cara sekaligus (mis. 2 resi CO Shopee + 1 J&T, atau beberapa alamat J&T),
 * jadi kolom invoices.ship_method berisi daftar dipisah koma: "co_resi,jnt".
 *
 * v31:
 *  - Mendukung multi-slot / multi-koli (daftarSlot): setiap baris CO Shopee dan setiap baris Shipments (J&T/Paxel/Ojek)
 *    menjadi slot tersendiri (c<id> atau s<id>) yang masing-masing punya QR code & nomor resi sendiri.
 *  - Mode 2 Tahap: simpanResi() hanya menempelkan nomor resi (belum menandai dikirim), dan konfirmasi drop di ekspedisi
 *    bisa dilakukan via scan cepat (0 klik) maupun 1-klik massal (dropSemuaBerResi).
 */
class KirimRepo
{
    public const METODE = ['co_resi' => 'CO Shopee', 'jnt' => 'J&T', 'paxel' => 'Paxel', 'ojek' => 'Ojek instan', 'ambil' => 'Ambil sendiri', 'lainnya' => 'Lainnya'];

    /** Cara kirim yang punya data pengiriman (tabel shipments: alamat penerima, resi, ekspor). */
    public const PUNYA_DATA = ['jnt', 'paxel', 'ojek'];

    /** v30: tebakan dari catatan "Lainnya" lama → cara kirim baru (untuk "Rapikan Lainnya"). */
    private const POLA_SARAN = [
        'ambil' => '/\b(ambil|diambil|ambl|pick ?up|pickup|cod ketemu|ketemuan|ke rumah admin)\b/iu',
        'ojek'  => '/\b(go-?send|gosend|gojek|go-?jek|grab|grab ?express|maxim|lalamove|ojek|ojol|kurir instan|instan|instant|same ?day|deliveree)\b/iu',
    ];

    public static function saranDariCatatan(?string $catatan): ?string
    {
        $t = trim((string)$catatan);
        if ($t === '') return null;
        foreach (self::POLA_SARAN as $k => $pola) if (preg_match($pola, $t)) return $k;
        return null;
    }

    public static function saranLainnya(int $batas = 200): array
    {
        $rows = Db::all("SELECT i.id, i.number, i.ship_method, i.ship_note, i.shipped_at, c.invoice_name FROM invoices i JOIN customers c ON c.id = i.customer_id
                         WHERE i.status <> 'batal' AND i.deleted_at IS NULL AND i.ship_method LIKE '%lainnya%' ORDER BY i.shipped_at IS NOT NULL, i.id DESC LIMIT " . max(1, $batas));
        $out = [];
        foreach ($rows as $r) {
            if (!self::punya((string)$r['ship_method'], 'lainnya')) continue;
            $r['saran'] = self::saranDariCatatan((string)$r['ship_note']);
            $out[] = $r;
        }
        return $out;
    }

    public static function rapikanLainnya(int $invoiceId, string $ke): array
    {
        if (!in_array($ke, ['ojek', 'ambil'], true)) throw new InvalidArgumentException('Pilih Ojek instan atau Ambil sendiri.');
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv || !self::punya((string)$inv['ship_method'], 'lainnya')) throw new RuntimeException('Invoice ini sudah tidak memakai "Lainnya".');
        $catatan = trim((string)($inv['ship_note'] ?? ''));
        Db::transaction(function () use ($invoiceId, $ke, $catatan) {
            self::atur($invoiceId, 'lainnya', false);
            self::atur($invoiceId, $ke, true);
            if ($ke === 'ojek' && $catatan !== '') {
                $sp = ShipmentRepo::forInvoiceMethod($invoiceId, 'ojek');
                if ($sp && trim((string)$sp['notes']) === '') Db::update('shipments', ['notes' => $catatan, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$sp['id']]);
            }
        });
        Audit::log('kirim_rapikan', 'invoice', $invoiceId, ['metode' => $inv['ship_method'], 'catatan' => $catatan], ['metode' => $ke]);
        return InvoiceRepo::find($invoiceId) ?: [];
    }

    /** Daftar metode dari kolom ship_method (urut sesuai METODE). */
    public static function daftar(?string $metode): array
    {
        $ada = array_filter(array_map('trim', explode(',', (string)$metode)));
        return array_values(array_filter(array_keys(self::METODE), fn($k) => in_array($k, $ada, true)));
    }

    public static function punya(?string $metode, string $k): bool
    {
        return in_array($k, self::daftar($metode), true);
    }

    public static function label(?string $metode, ?string $catatan = ''): string
    {
        $out = [];
        foreach (self::daftar($metode) as $k) {
            $out[] = $k === 'lainnya' ? (trim((string)$catatan) !== '' ? (string)$catatan : 'Lainnya') : self::METODE[$k];
        }
        return implode(' + ', $out);
    }

    /** Jumlah baris CO Shopee aktif milik invoice. */
    public static function jumlahCo(int $invoiceId): int
    {
        return (int)Db::val('SELECT COUNT(*) FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL', [$invoiceId], 0);
    }

    private static function simpanDaftar(int $invoiceId, array $daftar, ?string $catatan = null): void
    {
        $daftar = array_values(array_filter(array_keys(self::METODE), fn($k) => in_array($k, $daftar, true)));
        $row = ['ship_method' => implode(',', $daftar), 'updated_at' => Util::now()];
        if ($catatan !== null) $row['ship_note'] = in_array('lainnya', $daftar, true) ? $catatan : '';
        Db::update('invoices', $row, 'id = :id', ['id' => $invoiceId]);
        // v45: Sinkronkan juga customer_ship_pref bila metode diubah oleh admin agar pilihan tidak balik ke kurir lama
        try {
            $inv = Db::first('SELECT customer_id, trip_id FROM invoices WHERE id = ?', [$invoiceId]);
            if ($inv && (int)$inv['customer_id'] > 0 && (int)$inv['trip_id'] > 0 && count($daftar) === 1) {
                $mUtama = $daftar[0];
                $prefRow = Db::first('SELECT method FROM customer_ship_pref WHERE customer_id = ? AND trip_id = ?', [(int)$inv['customer_id'], (int)$inv['trip_id']]);
                if ($prefRow) {
                    $mPref = PilihKirim::metode((string)$prefRow['method']);
                    if ($mPref !== $mUtama) {
                        if (in_array($mUtama, ['jnt', 'paxel', 'ambil'], true)) {
                            Db::update('customer_ship_pref', ['method' => $mUtama, 'updated_at' => Util::now()], 'customer_id = :c AND trip_id = :t', ['c' => (int)$inv['customer_id'], 't' => (int)$inv['trip_id']]);
                        } elseif ($mUtama !== 'co_resi') {
                            Db::delete('customer_ship_pref', 'customer_id = :c AND trip_id = :t', ['c' => (int)$inv['customer_id'], 't' => (int)$inv['trip_id']]);
                        }
                    }
                }
            }
        } catch (Throwable $e) {}
    }

    public static function tandaiCo(int $invoiceId): void
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv || self::punya($inv['ship_method'], 'co_resi')) return;
        self::simpanDaftar($invoiceId, array_merge(self::daftar($inv['ship_method']), ['co_resi']));
        Audit::log('kirim_metode', 'invoice', $invoiceId, ['metode' => $inv['ship_method']], ['metode' => '+co_resi (dari CO Shopee)']);
    }

    public static function lepasCo(int $invoiceId): void
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv || !self::punya($inv['ship_method'], 'co_resi') || self::jumlahCo($invoiceId) > 0) return;
        self::simpanDaftar($invoiceId, array_diff(self::daftar($inv['ship_method']), ['co_resi']));
        Audit::log('kirim_metode', 'invoice', $invoiceId, ['metode' => $inv['ship_method']], ['metode' => '-co_resi (CO dibatalkan)']);
    }

    public static function atur(int $invoiceId, string $metode, bool $nyala, array $opsi = []): array
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        if (!isset(self::METODE[$metode])) throw new InvalidArgumentException('Cara kirim tidak dikenal.');
        $daftar = self::daftar($inv['ship_method']);
        $catatan = trim(mb_substr((string)($opsi['catatan'] ?? ''), 0, 100));
        $hasil = [];

        if ($metode === 'lainnya' && $nyala && $catatan === '') {
            throw new InvalidArgumentException('Tulis dulu cara kirimnya, mis. "Ambil sendiri" atau "Gojek".');
        }

        if ($metode === 'co_resi' && !$nyala) {
            $nBerisi = (int)Db::val(
                "SELECT COUNT(*) FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL AND (mode <> 'nanti' OR amount > 0 OR payment_id IS NOT NULL OR (resi IS NOT NULL AND resi <> ''))",
                [$invoiceId],
                0
            );
            if ($nBerisi > 0 && empty($opsi['konfirmasi'])) {
                return ['inv' => $inv, 'perlu_konfirmasi' => true, 'jumlah_co' => $nBerisi];
            }
        }

        Db::transaction(function () use ($invoiceId, $metode, $nyala, $opsi, $catatan, $daftar, $inv, &$hasil) {
            if ($nyala) {
                if (!in_array($metode, $daftar, true)) $daftar[] = $metode;
                self::simpanDaftar($invoiceId, $daftar, $metode === 'lainnya' ? $catatan : ($inv['ship_note'] ?? ''));
                if ($metode === 'co_resi' && self::jumlahCo($invoiceId) === 0) {
                    $hasil['co_baru'] = ShopeeRepo::buatUntukInvoice($invoiceId, $opsi['saldo'] ?? 'nanti');
                }
                if (in_array($metode, self::PUNYA_DATA, true)) {
                    try { ShipmentRepo::ensureForInvoice($invoiceId, $metode); } catch (Throwable $e) { /* data pengiriman opsional */ }
                }
            } else {
                $daftar = array_values(array_diff($daftar, [$metode]));
                self::simpanDaftar($invoiceId, $daftar, $metode === 'lainnya' ? '' : null);
                if ($metode === 'co_resi') {
                    $ids = Db::all('SELECT id FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL', [$invoiceId]);
                    foreach ($ids as $r) ShopeeRepo::batal((int)$r['id'], 'CO Shopee dilepas dari cara kirim', false);
                    $hasil['co_batal'] = count($ids);
                }
                if (in_array($metode, self::PUNYA_DATA, true)) {
                    Db::run("UPDATE shipments SET status = 'batal', updated_at = ? WHERE invoice_id = ? AND method = ? AND status = 'draft' AND exported_at IS NULL",
                        [Util::now(), $invoiceId, $metode]);
                }
            }
        });
        Audit::log('kirim_metode', 'invoice', $invoiceId, ['metode' => $inv['ship_method'], 'catatan' => $inv['ship_note']],
            ['metode' => ($nyala ? '+' : '-') . $metode, 'catatan' => $catatan]);
        $hasil['inv'] = InvoiceRepo::find($invoiceId);
        return $hasil;
    }

    public static function setDaftar(int $invoiceId, array $metode, string $catatan = '', bool $konfirmasi = false): array
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $lama = self::daftar($inv['ship_method']);
        $baru = array_values(array_filter($metode, fn($k) => isset(self::METODE[$k])));
        $hasil = ['inv' => $inv];
        foreach (array_diff($lama, $baru) as $k) {
            $r = self::atur($invoiceId, $k, false, ['konfirmasi' => $konfirmasi]);
            if (!empty($r['perlu_konfirmasi'])) return $r;
        }
        foreach ($baru as $k) {
            if (in_array($k, $lama, true) && $k !== 'lainnya') continue;
            $hasil = self::atur($invoiceId, $k, true, ['catatan' => $catatan]) + $hasil;
        }
        $hasil['inv'] = InvoiceRepo::find($invoiceId);
        return $hasil;
    }

    public static function setMetode(int $invoiceId, string $metode, string $catatan = ''): array
    {
        return self::atur($invoiceId, $metode, true, ['catatan' => $catatan])['inv'];
    }

    /**
     * v31: Daftar seluruh slot paket pengiriman untuk 1 invoice (mendukung Split CO Shopee + J&T, multi-CO, dan multi-alamat J&T/Paxel/Ojek).
     * @return list<array{slot:string,jenis:string,ref_id:int,metode:string,label:string,label_pendek:string,resi:string,penerima:string,alamat:string,kota:string,catatan:string,sudah:bool}>
     */
    public static function daftarSlot(int $invoiceId): array
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) return [];
        $c = CustomerRepo::find((int)$inv['customer_id']) ?: [];
        $namaDef = (string)(($c['real_name'] ?? '') ?: ($c['invoice_name'] ?? ''));
        $alamatDef = trim(implode(', ', array_filter([(string)($c['address'] ?? ''), (string)($c['district'] ?? ''), (string)($c['city'] ?? ''), (string)($c['province'] ?? '')])));
        $kotaDef = trim((string)(($c['city'] ?? '') ?: ($c['district'] ?? '')));
        $mt = self::daftar((string)($inv['ship_method'] ?? ''));

        // Pastikan baris pengiriman dasar tersedia bila metode punya data dipilih
        foreach (array_intersect($mt, self::PUNYA_DATA) as $mData) {
            if (!ShipmentRepo::forInvoiceMethod($invoiceId, $mData)) {
                try { ShipmentRepo::ensureForInvoice($invoiceId, $mData); } catch (Throwable $e) {}
            }
        }

        $coRows = ShopeeRepo::untukInvoice($invoiceId);
        $spRows = ShipmentRepo::semuaUntukInvoice($invoiceId);
        $slots = [];

        // 1. Slot CO Shopee
        $nCo = count($coRows);
        foreach ($coRows as $idx => $co) {
            $eks = trim((string)($co['expedition'] ?? ''));
            if ($eks === '' && trim((string)($co['resi'] ?? '')) !== '') {
                $detCo = self::deteksiKurirDariResi((string)$co['resi']);
                if ($detCo && $detCo['metode'] === 'co_resi') $eks = $detCo['ekspedisi'];
            }
            $eksPendek = $eks !== '' ? ' ' . strtoupper(str_replace(['Reguler', 'Indonesia '], ['', ''], $eks)) : '';
            $nomorUrut = $nCo > 1 ? ' #' . ($idx + 1) : '';
            $slots[] = [
                'slot'         => 'c' . (int)$co['id'],
                'jenis'        => 'co',
                'ref_id'       => (int)$co['id'],
                'metode'       => 'co_resi',
                'label'        => 'CO Shopee' . $nomorUrut . ($eks !== '' ? ' · ' . $eks : ''),
                'label_pendek' => 'SHOPEE' . $eksPendek . $nomorUrut,
                'resi'         => trim((string)($co['resi'] ?? '')),
                'penerima'     => $namaDef,
                'alamat'       => '',
                'kota'         => '',
                'catatan'      => '',
                'sudah'        => !empty($inv['shipped_at']),
            ];
        }

        // 2. Slot Shipments (J&T / Paxel / Ojek — termasuk multi-alamat / split paket)
        $jmlPerM = [];
        foreach ($spRows as $sp) {
            $m = (string)$sp['method'];
            $jmlPerM[$m] = ($jmlPerM[$m] ?? 0) + 1;
        }
        $urutPerM = [];
        foreach ($spRows as $sp) {
            $m = (string)$sp['method'];
            $urutPerM[$m] = ($urutPerM[$m] ?? 0) + 1;
            $namaM = self::METODE[$m] ?? strtoupper($m);
            $nomorUrut = ($jmlPerM[$m] ?? 1) > 1 ? ' #' . $urutPerM[$m] : '';
            $penerima = ShipmentRepo::namaPenerimaTerbaik($sp, $c) ?: $namaDef;
            $alamat = trim(implode(', ', array_filter([(string)($sp['address'] ?? ''), (string)($sp['district'] ?? ''), (string)($sp['city'] ?? ''), (string)($sp['province'] ?? '')]))) ?: $alamatDef;
            $kota = trim((string)(($sp['city'] ?? '') ?: ($sp['district'] ?? ''))) ?: $kotaDef;
            $slots[] = [
                'slot'         => 's' . (int)$sp['id'],
                'jenis'        => 'ship',
                'ref_id'       => (int)$sp['id'],
                'metode'       => $m,
                'label'        => $namaM . $nomorUrut . ($penerima !== $namaDef ? ' (' . $penerima . ')' : ''),
                'label_pendek' => strtoupper($namaM) . $nomorUrut,
                'resi'         => trim((string)($sp['awb'] ?? '')),
                'penerima'     => $penerima,
                'alamat'       => $alamat,
                'kota'         => $kota,
                'catatan'      => trim((string)($sp['notes'] ?? '')),
                'sudah'        => (($sp['status'] ?? '') === 'dikirim') || !empty($inv['shipped_at']),
            ];
        }

        return $slots;
    }

    /**
     * v44: Deteksi otomatis Metode Kirim & Ekspedisi berdasarkan format Nomor Resi yang di-scan / diketik.
     * Sesuai operasional @maujastipih:
     *  - CO Shopee buka 4 kurir:
     *      1) POS Indonesia Reguler : diawali "SHPE..." (mis. SHPE26102934C850037181) atau "POS..."
     *      2) JNE Reguler           : diawali "CM..." (mis. CM74735145313), "TJNE...", "JTLE...", "JNAP...", atau 13-16 digit diawali 01/02
     *      3) JTR (JNE Trucking)    : diawali "JT..." diikuti angka (mis. JT51001810173) atau "JTR..."
     *      4) J&T Cargo (Shopee)    : 12 digit angka diawali "20...", "30...", "31..." (mis. 201844430815) atau "JTC..."
     *  - Manual hanya J&T Express   : 10 digit angka diawali "1..." (mis. 1367446138 J&T EZ VIP) atau "JP...", "JX...", "JD...", "JO...", "88..."
     *  - Paxel                      : diawali "EM..." / "PXL..." (atau fleksibel tulis manual / cukup scan QR Ready/Drop tanpa resi)
     *
     * @return ?array{metode:string,ekspedisi:string,label:string}
     */
    public static function deteksiKurirDariResi(string $resi): ?array
    {
        $r = strtoupper(trim($resi));
        if ($r === '' || str_contains($r, ' ') || str_contains($r, '://')) return null;

        // 1. CO Shopee — POS Indonesia Reguler (SHPE26102934C850037181)
        if (preg_match('/^(SHPE[A-Z0-9]{6,30}|POS[A-Z0-9]{6,25})$/', $r)) {
            return [
                'metode'    => 'co_resi',
                'ekspedisi' => 'POS Indonesia Reguler',
                'label'     => 'CO Shopee · POS Indonesia Reguler',
            ];
        }

        // 2. CO Shopee — JNE Reguler (CM74735145313, TJNE..., JTLE..., JNAP..., 01/02...)
        if (preg_match('/^(CM\d{7,16}|TJNE[A-Z0-9]{6,25}|JTLE[A-Z0-9]{6,25}|JNAP[A-Z0-9]{6,25}|0[12]\d{11,16})$/', $r)) {
            return [
                'metode'    => 'co_resi',
                'ekspedisi' => 'JNE Reguler',
                'label'     => 'CO Shopee · JNE Reguler',
            ];
        }

        // 3. CO Shopee — JTR / JNE Trucking (JT51001810173, JTR...)
        if (preg_match('/^(JT\d{8,16}|JTR[A-Z0-9]{6,25})$/', $r)) {
            return [
                'metode'    => 'co_resi',
                'ekspedisi' => 'JTR',
                'label'     => 'CO Shopee · JTR',
            ];
        }

        // 4. CO Shopee — J&T Cargo (201844430815 — 12 digit diawali 20/30/31, atau JTC...)
        if (preg_match('/^(20\d{10}|3[01]\d{10}|JTC[A-Z0-9]{6,25})$/', $r)) {
            return [
                'metode'    => 'co_resi',
                'ekspedisi' => 'J&T Cargo',
                'label'     => 'CO Shopee · J&T Cargo',
            ];
        }

        // 5. Manual — J&T Express (1367446138 — 10 digit diawali 1, atau JP/JX/JD/JO/88...)
        if (preg_match('/^(1\d{9}|JP\d{8,14}|JX\d{8,14}|JD\d{8,14}|JO\d{8,14}|88\d{10})$/', $r)) {
            return [
                'metode'    => 'jnt',
                'ekspedisi' => 'J&T Express',
                'label'     => 'J&T Express (Manual)',
            ];
        }

        // 6. Paxel (EM... / PXL...)
        if (preg_match('/^(EM[A-Z0-9\-]{8,28}|PXL[A-Z0-9\-]{6,25})$/', $r)) {
            return [
                'metode'    => 'paxel',
                'ekspedisi' => 'Paxel',
                'label'     => 'Paxel',
            ];
        }

        // 7. Fallback SPX Shopee jika ada (SPXID...)
        if (preg_match('/^SPX[A-Z0-9]{7,25}$/', $r)) {
            return [
                'metode'    => 'co_resi',
                'ekspedisi' => 'SPX Express',
                'label'     => 'CO Shopee · SPX Express',
            ];
        }

        return null;
    }

    /** Nomor resi tidak boleh dipakai invoice lain. */
    public static function cekResiDobel(int $invoiceId, string $resi): void
    {
        $resi = trim($resi);
        if ($resi === '') return;
        $dobel = Db::first('SELECT id FROM shopee_checkouts WHERE resi = ? AND cancelled_at IS NULL AND (invoice_id IS NULL OR invoice_id <> ?)', [$resi, $invoiceId])
              ?: Db::first("SELECT id FROM shipments WHERE awb = ? AND status <> 'batal' AND invoice_id <> ?", [$resi, $invoiceId]);
        if ($dobel) throw new RuntimeException('Nomor resi ' . $resi . ' sudah dipakai di invoice lain.');
    }

    /** Resi yang tersimpan sekarang untuk invoice (gabungan semua resi bila ada split pengiriman). */
    public static function resiSekarang(int $invoiceId): string
    {
        $slots = self::daftarSlot($invoiceId);
        $resis = array_values(array_filter(array_map(fn($s) => $s['resi'], $slots), fn($r) => $r !== ''));
        if ($resis) return implode(', ', array_unique($resis));
        $inv = InvoiceRepo::find($invoiceId);
        $mt = self::daftar($inv['ship_method'] ?? '');
        $pakaiCo = in_array('co_resi', $mt, true) && !array_intersect($mt, self::PUNYA_DATA);
        if ($pakaiCo) return (string)Db::val('SELECT resi FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id DESC LIMIT 1', [$invoiceId], '');
        $sp = ShipmentRepo::forInvoice($invoiceId);
        return (string)($sp['awb'] ?? '');
    }

    /**
     * v31: Simpan nomor resi (mendukung multi-slot / split metode CO + J&T & multi-alamat).
     * Bila $tandaiKirim = false (bawaan Mode Tempel Resi), hanya menempelkan resi tanpa menandai Sudah Dikirim.
     * @return array{berubah:bool,baru_dikirim:bool,resi_lama:string,slot:string,slot_label:string}
     */
    public static function simpanResi(int $invoiceId, string $resi, bool $tandaiKirim = false, string $slot = ''): array
    {
        $resi = trim($resi);
        if ($resi !== '' && !str_contains($resi, '://') && preg_match('/^[A-Za-z0-9\-]+$/', $resi)) {
            $resi = strtoupper($resi);
        }
        $invNow = InvoiceRepo::find($invoiceId);
        if (!$invNow) throw new RuntimeException('Invoice tidak ditemukan.');
        self::cekResiDobel($invoiceId, $resi);
        if (mb_strlen($resi) > 80) throw new InvalidArgumentException('Nomor resi / tautan terlalu panjang (maksimal 80 karakter). Untuk tautan ojek yang panjang, tempel kode pesanannya saja.');
        $mtDaftar = self::daftar($invNow['ship_method'] ?? '');
        if ($mtDaftar === ['ambil'] && $resi !== '') throw new RuntimeException('Cara kirim "Ambil sendiri" tidak memakai nomor resi — cukup tandai Sudah diambil.');

        // v44: Deteksi otomatis kurir & ekspedisi dari nomor resi yang di-scan
        $deteksi = $resi !== '' ? self::deteksiKurirDariResi($resi) : null;
        if ($deteksi !== null) {
            $mDet = $deteksi['metode'];
            if (!in_array($mDet, $mtDaftar, true)) {
                // Cek apakah metode lama masih kosong resi (belum ditempel resi apa pun)
                $slotsAwal = self::daftarSlot($invoiceId);
                $adaResiLama = false;
                foreach ($slotsAwal as $slAwal) {
                    if ($slAwal['resi'] !== '') { $adaResiLama = true; break; }
                }
                self::atur($invoiceId, $mDet, true);
                // Bila sebelumnya hanya ada 1 metode bawaan tanpa resi & tanpa pembayaran CO, rapikan metode lama agar sesuai resi yang di-scan
                if (!$adaResiLama && count($mtDaftar) === 1 && $slot === '') {
                    $mLama = $mtDaftar[0];
                    if ($mLama !== $mDet) {
                        if ($mLama === 'co_resi') {
                            $coAktif = Db::all('SELECT * FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL', [$invoiceId]);
                            $adaSaldoCo = false;
                            foreach ($coAktif as $ca) {
                                if ($ca['mode'] !== 'nanti' || !empty($ca['payment_id']) || (float)$ca['amount'] > 0) { $adaSaldoCo = true; break; }
                            }
                            if (!$adaSaldoCo) self::atur($invoiceId, 'co_resi', false, ['konfirmasi' => true]);
                        } else {
                            self::atur($invoiceId, $mLama, false);
                        }
                    }
                }
                $invNow = InvoiceRepo::find($invoiceId) ?: $invNow;
                $mtDaftar = self::daftar($invNow['ship_method'] ?? '');
            }
        }

        $slots = self::daftarSlot($invoiceId);
        $target = null;
        $slot = strtolower(trim($slot));

        // 1. Bila slot spesifik diberikan (mis. dari QR Koli c14 atau s25)
        if ($slot !== '') {
            foreach ($slots as $sl) {
                if ($sl['slot'] === $slot) { $target = $sl; break; }
            }
            // Bila resi yang di-scan terdeteksi milik metode berbeda dan slot ini belum punya resi, utamakan slot yang cocok metodenya
            if ($target && $deteksi !== null && $target['metode'] !== $deteksi['metode'] && $target['resi'] === '') {
                foreach ($slots as $sl) {
                    if ($sl['metode'] === $deteksi['metode'] && $sl['resi'] === '') { $target = $sl; break; }
                }
            }
        }
        // 2. Bila belum ada target, cocokkan berdasarkan hasil deteksiKurirDariResi
        if (!$target && $deteksi !== null) {
            foreach ($slots as $sl) {
                if ($sl['metode'] === $deteksi['metode'] && $sl['resi'] === '') { $target = $sl; break; }
            }
            if (!$target) {
                foreach ($slots as $sl) {
                    if ($sl['metode'] === $deteksi['metode']) { $target = $sl; break; }
                }
            }
        }
        // 3. Fallback ke slot kosong pertama atau slot pertama
        if (!$target && $slots) {
            foreach ($slots as $sl) {
                if ($sl['resi'] === '') { $target = $sl; break; }
            }
            if (!$target) $target = $slots[0];
        }

        // 4. Simpan ke target slot (co atau ship)
        if ($target) {
            $resiLama = (string)$target['resi'];
            $labelSlot = (string)$target['label'];
            if ($target['jenis'] === 'co' && $deteksi !== null && $deteksi['metode'] === 'co_resi' && !empty($deteksi['ekspedisi'])) {
                $labelSlot = 'CO Shopee · ' . $deteksi['ekspedisi'];
            }
            $hasil = [
                'berubah'       => false,
                'baru_dikirim'  => false,
                'resi_lama'     => $resiLama,
                'slot'          => $target['slot'],
                'slot_label'    => $labelSlot,
                'deteksi_kurir' => $deteksi['label'] ?? '',
            ];
            if ($resi === $resiLama) {
                if ($target['jenis'] === 'co' && $deteksi !== null && $deteksi['metode'] === 'co_resi' && !empty($deteksi['ekspedisi'])) {
                    Db::update('shopee_checkouts', ['expedition' => $deteksi['ekspedisi'], 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$target['ref_id']]);
                }
                return $hasil;
            }
            if ($target['jenis'] === 'co') {
                $updCo = ['resi' => $resi, 'updated_at' => Util::now()];
                if ($deteksi !== null && $deteksi['metode'] === 'co_resi' && !empty($deteksi['ekspedisi'])) {
                    $updCo['expedition'] = $deteksi['ekspedisi'];
                }
                Db::update('shopee_checkouts', $updCo, 'id = :id', ['id' => (int)$target['ref_id']]);
                Audit::log('resi_co', 'invoice', $invoiceId, ['slot' => $target['slot'], 'resi' => $resiLama], ['resi' => $resi, 'ekspedisi' => $updCo['expedition'] ?? '']);
            } else {
                $stShip = ($resi !== '' && ($tandaiKirim || !empty($invNow['shipped_at']))) ? 'dikirim' : 'siap_kirim';
                ShipmentRepo::update((int)$target['ref_id'], ['awb' => $resi, 'status' => $stShip]);
            }
            $hasil['berubah'] = true;
            if ($resi !== '') {
                try {
                    Db::run('UPDATE invoices SET preparing_at = COALESCE(preparing_at, ?), preparing_by = COALESCE(preparing_by, ?), ready_at = COALESCE(ready_at, ?), ready_by = COALESCE(ready_by, ?) WHERE id = ?',
                        [Util::now(), Auth::username(), Util::now(), Auth::username(), $invoiceId]);
                } catch (Throwable $e) {}
            }
            if ($tandaiKirim && $resi !== '' && empty($invNow['shipped_at'])) {
                self::setDikirim([$invoiceId], true);
                $hasil['baru_dikirim'] = true;
            }
            return $hasil;
        }

        // 5. Fallback bila invoice belum punya cara kirim sama sekali
        if ($resi === '') return ['berubah' => false, 'baru_dikirim' => false, 'resi_lama' => '', 'slot' => '', 'slot_label' => '', 'deteksi_kurir' => ''];
        $mFallback = $deteksi['metode'] ?? 'jnt';
        if ($mFallback === 'co_resi') {
            self::atur($invoiceId, 'co_resi', true);
            $coRow = Db::first('SELECT id FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id DESC LIMIT 1', [$invoiceId]);
            $cidCo = $coRow ? (int)$coRow['id'] : ShopeeRepo::buatUntukInvoice($invoiceId, 'nanti', $resi);
            Db::update('shopee_checkouts', [
                'resi'       => $resi,
                'expedition' => (string)($deteksi['ekspedisi'] ?? ''),
                'updated_at' => Util::now(),
            ], 'id = :id', ['id' => $cidCo]);
            try {
                Db::run('UPDATE invoices SET preparing_at = COALESCE(preparing_at, ?), preparing_by = COALESCE(preparing_by, ?), ready_at = COALESCE(ready_at, ?), ready_by = COALESCE(ready_by, ?) WHERE id = ?',
                    [Util::now(), Auth::username(), Util::now(), Auth::username(), $invoiceId]);
            } catch (Throwable $e) {}
            $baruDikirim = false;
            if ($tandaiKirim && empty($invNow['shipped_at'])) {
                self::setDikirim([$invoiceId], true);
                $baruDikirim = true;
            }
            return [
                'berubah'       => true,
                'baru_dikirim'  => $baruDikirim,
                'resi_lama'     => '',
                'slot'          => 'c' . $cidCo,
                'slot_label'    => $deteksi['label'] ?? 'CO Shopee',
                'deteksi_kurir' => $deteksi['label'] ?? '',
            ];
        }
        if (!$mtDaftar) self::atur($invoiceId, $mFallback, true);
        $sid = ShipmentRepo::ensureForInvoice($invoiceId, $mFallback);
        $stShip = ($tandaiKirim || !empty($invNow['shipped_at'])) ? 'dikirim' : 'siap_kirim';
        ShipmentRepo::update($sid, ['awb' => $resi, 'status' => $stShip]);
        try {
            Db::run('UPDATE invoices SET preparing_at = COALESCE(preparing_at, ?), preparing_by = COALESCE(preparing_by, ?), ready_at = COALESCE(ready_at, ?), ready_by = COALESCE(ready_by, ?) WHERE id = ?',
                [Util::now(), Auth::username(), Util::now(), Auth::username(), $invoiceId]);
        } catch (Throwable $e) {}
        $baruDikirim = false;
        if ($tandaiKirim && empty($invNow['shipped_at'])) {
            self::setDikirim([$invoiceId], true);
            $baruDikirim = true;
        }
        return [
            'berubah'       => true,
            'baru_dikirim'  => $baruDikirim,
            'resi_lama'     => '',
            'slot'          => 's' . $sid,
            'slot_label'    => self::METODE[$mFallback] ?? 'J&T',
            'deteksi_kurir' => $deteksi['label'] ?? '',
        ];
    }

    /** v30 #31: kunci / buka cara kirim invoice (customer tidak bisa menggantinya dari portal). */
    public static function kunci(int $invoiceId, bool $kunci): void
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv || $kunci === !empty($inv['kirim_kunci_at'])) return;
        Db::update('invoices', ['kirim_kunci_at' => $kunci ? Util::now() : null, 'kirim_kunci_by' => $kunci ? Auth::username() : null], 'id = :id', ['id' => $invoiceId]);
        Audit::log($kunci ? 'kirim_kunci' : 'kirim_buka', 'invoice', $invoiceId, null, ['metode' => $inv['ship_method']]);
    }

    /** Tandai sudah / belum dikirim, untuk satu atau banyak invoice. */
    public static function setDikirim(array $ids, bool $sudah): int
    {
        $n = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id <= 0) continue;
            $inv = InvoiceRepo::find($id);
            if (!$inv) continue;
            if ($sudah && !empty($inv['shipped_at'])) continue;
            if (!$sudah && empty($inv['shipped_at'])) continue;
            Db::update('invoices', ['shipped_at' => $sudah ? Util::now() : null, 'shipped_by' => $sudah ? Auth::username() : null],
                'id = :id', ['id' => $id]);
            try {
                Db::run("UPDATE shipments SET status = ?, updated_at = ? WHERE invoice_id = ? AND status <> 'batal'",
                    [$sudah ? 'dikirim' : 'siap_kirim', Util::now(), $id]);
            } catch (Throwable $e) {}
            Audit::log($sudah ? 'kirim_sudah' : 'kirim_batal', 'invoice', $id);
            $n++;
        }
        return $n;
    }

    /**
     * v31: Daftar ID invoice di trip ini yang SUDAH ditempel nomor resi tetapi BELUM ditandai didrop ke ekspedisi (shipped_at IS NULL).
     * Dipakai untuk fitur 1-Klik "Drop Sekaligus Semua Paket Ber-Resi" di Mode Kirim.
     * @return int[]
     */
    public static function idsSiapDrop(int $tripId): array
    {
        $rows = Db::all("SELECT i.id FROM invoices i
                         WHERE i.trip_id = ? AND i.status <> 'batal' AND i.deleted_at IS NULL AND i.shipped_at IS NULL
                           AND (
                             i.ready_at IS NOT NULL
                             OR EXISTS (SELECT 1 FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.awb IS NOT NULL AND sp.awb <> '')
                             OR EXISTS (SELECT 1 FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND sc.resi IS NOT NULL AND sc.resi <> '')
                           )
                         ORDER BY i.id ASC LIMIT 5000", [$tripId]);
        return array_map(fn($r) => (int)$r['id'], $rows);
    }

    /**
     * v41: Status kemasan gudang di sisi Admin (4 state internal: 'belum', 'disiapkan', 'ready', 'dikirim').
     * Di sisi Customer, 'disiapkan' dan 'ready' sama-sama menyalakan tahap 'Dikemas'.
     */
    public static function statusKemasan(array $inv, int $siap = 0, int $jml = 0, string $resi = ''): string
    {
        if (!empty($inv['shipped_at'])) return 'dikirim';
        if (!empty($inv['ready_at']) || $resi !== '') return 'ready';
        if (!empty($inv['preparing_at']) || $siap > 0) return 'disiapkan';
        return 'belum';
    }

    /**
     * v41: Mode 1 — Tandai invoice sedang disiapkan (Bongkar Koper / Masuk Plastik atau Dus).
     * Tidak pernah melompat ke Ready atau Dikirim walau di-scan berulang kali.
     */
    public static function setSiapkan(int $invoiceId, bool $nyala = true, bool $centangSemuaBarang = true): array
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $now = Util::now();
        $by  = Auth::username();
        $jmlDicentang = 0;
        if ($nyala) {
            Db::run('UPDATE invoices SET preparing_at = COALESCE(preparing_at, ?), preparing_by = COALESCE(preparing_by, ?), updated_at = ? WHERE id = ?',
                [$now, $by, $now, $invoiceId]);
            if ($centangSemuaBarang) {
                $orders = InvoiceRepo::orders($invoiceId);
                $belumIds = array_map('intval', array_column(array_filter($orders, fn($o) => (int)$o['takeout'] !== 1 && (string)$o['status'] !== 'kosong' && empty($o['prepared_at'])), 'id'));
                if ($belumIds) $jmlDicentang = OrderRepo::setDisiapkan($belumIds, true);
            }
        } else {
            Db::run('UPDATE invoices SET preparing_at = NULL, preparing_by = NULL, ready_at = NULL, ready_by = NULL, updated_at = ? WHERE id = ? AND shipped_at IS NULL',
                [$now, $invoiceId]);
        }
        Audit::log($nyala ? 'kirim_siapkan' : 'kirim_batal_siapkan', 'invoice', $invoiceId);
        return ['inv' => InvoiceRepo::find($invoiceId), 'dicentang' => $jmlDicentang];
    }

    /**
     * v41: Mode 2 — Tandai Paket Ready (Siap Kirim / Masuk Tumpukan Ready).
     * Otomatis mencentang siap semua barang aktif, tetapi TIDAK menandai dikirim (tahan walau jeda beberapa hari sebelum drop).
     */
    public static function setPaketReady(int $invoiceId, bool $nyala = true): array
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        $now = Util::now();
        $by  = Auth::username();
        $jmlDicentang = 0;
        if ($nyala) {
            $orders = InvoiceRepo::orders($invoiceId);
            $belumIds = array_map('intval', array_column(array_filter($orders, fn($o) => (int)$o['takeout'] !== 1 && (string)$o['status'] !== 'kosong' && empty($o['prepared_at'])), 'id'));
            if ($belumIds) $jmlDicentang = OrderRepo::setDisiapkan($belumIds, true);
            Db::run('UPDATE invoices SET preparing_at = COALESCE(preparing_at, ?), preparing_by = COALESCE(preparing_by, ?), ready_at = ?, ready_by = ?, updated_at = ? WHERE id = ?',
                [$now, $by, $now, $by, $now, $invoiceId]);
        } else {
            Db::run('UPDATE invoices SET ready_at = NULL, ready_by = NULL, updated_at = ? WHERE id = ? AND shipped_at IS NULL',
                [$now, $invoiceId]);
        }
        Audit::log($nyala ? 'kirim_paket_ready' : 'kirim_batal_ready', 'invoice', $invoiceId);
        return ['inv' => InvoiceRepo::find($invoiceId), 'dicentang' => $jmlDicentang];
    }

    /**
     * v41: Ringkasan jumlah fisik tumpukan paket per Buku Trip untuk ditampilkan di atas layar Scan QR & Pengiriman.
     * @return array{belum:int,disiapkan:int,ready:int,dikirim:int,total:int}
     */
    public static function ringkasanTahap(int $tripId, int $periodId = 0): array
    {
        $wPeriod = $periodId > 0 ? ' AND i.period_id = ' . (int)$periodId : '';
        $row = Db::first("SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN i.shipped_at IS NOT NULL THEN 1 ELSE 0 END) AS dikirim,
            SUM(CASE WHEN i.shipped_at IS NULL AND (
                i.ready_at IS NOT NULL
                OR EXISTS (SELECT 1 FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.awb IS NOT NULL AND sp.awb <> '')
                OR EXISTS (SELECT 1 FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND sc.resi IS NOT NULL AND sc.resi <> '')
            ) THEN 1 ELSE 0 END) AS ready,
            SUM(CASE WHEN i.shipped_at IS NULL
                AND i.ready_at IS NULL
                AND NOT EXISTS (SELECT 1 FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.awb IS NOT NULL AND sp.awb <> '')
                AND NOT EXISTS (SELECT 1 FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND sc.resi IS NOT NULL AND sc.resi <> '')
                AND (i.preparing_at IS NOT NULL OR EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL AND o.prepared_at IS NOT NULL))
            THEN 1 ELSE 0 END) AS disiapkan
            FROM invoices i
            WHERE i.status <> 'batal' AND i.deleted_at IS NULL AND i.trip_id = ?$wPeriod
              AND EXISTS (SELECT 1 FROM orders ox WHERE ox.invoice_id = i.id AND ox.deleted_at IS NULL AND ox.takeout = 0)", [$tripId]) ?: [];
        $total = (int)($row['total'] ?? 0);
        $dikirim = (int)($row['dikirim'] ?? 0);
        $ready = (int)($row['ready'] ?? 0);
        $disiapkan = (int)($row['disiapkan'] ?? 0);
        $belum = max(0, $total - $dikirim - $ready - $disiapkan);
        return [
            'belum'     => $belum,
            'disiapkan' => $disiapkan,
            'ready'     => $ready,
            'dikirim'   => $dikirim,
            'total'     => $total,
        ];
    }

    /**
     * v32: Bersihkan & gabungkan baris CO Shopee yang dobel pada 1 invoice (ketika ada baris 'nanti' kosong tanpa resi
     * sementara saldo CO sudah diisi di baris lain, atau ada >1 baris 'nanti' kosong tanpa catatan split).
     * @param int $invoiceId 0 = periksa seluruh invoice aktif di database
     * @return int jumlah baris duplikat yang dibersihkan
     */
    public static function rapikanDobelCo(int $invoiceId = 0): int
    {
        $sql = 'SELECT invoice_id FROM shopee_checkouts WHERE cancelled_at IS NULL AND invoice_id > 0';
        $params = [];
        if ($invoiceId > 0) {
            $sql .= ' AND invoice_id = ?';
            $params[] = $invoiceId;
        }
        $sql .= ' GROUP BY invoice_id HAVING COUNT(*) > 1';
        $invIds = array_column(Db::all($sql, $params), 'invoice_id');
        if (!$invIds) return 0;

        $dibersihkan = 0;
        foreach ($invIds as $iid) {
            $iid = (int)$iid;
            $rows = Db::all('SELECT * FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id ASC', [$iid]);
            if (count($rows) <= 1) continue;

            // Cari baris utama (prioritaskan yang sudah punya payment_id / mode != 'nanti' / sudah ada resi)
            $utama = null;
            foreach ($rows as $r) {
                if ($r['mode'] !== 'nanti' || !empty($r['payment_id']) || (float)$r['amount'] > 0 || trim((string)$r['resi']) !== '') {
                    $utama = $r;
                    break;
                }
            }
            if (!$utama) $utama = $rows[0];

            foreach ($rows as $r) {
                if ((int)$r['id'] === (int)$utama['id']) continue;
                $kosong = $r['mode'] === 'nanti'
                    && empty($r['payment_id'])
                    && (float)$r['amount'] <= 0
                    && trim((string)$r['resi']) === ''
                    && stripos((string)($r['note'] ?? ''), 'split') === false;
                if ($kosong) {
                    $eksR = trim((string)($r['expedition'] ?? ''));
                    if ($eksR !== '' && trim((string)($utama['expedition'] ?? '')) === '') {
                        Db::update('shopee_checkouts', ['expedition' => $eksR, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$utama['id']]);
                        $utama['expedition'] = $eksR;
                    }
                    Db::update('shopee_checkouts', [
                        'cancelled_at' => Util::now(),
                        'status'       => 'batal',
                        'note'         => trim(((string)$r['note']) . ' | digabung otomatis v32 (duplikat CO tanpa saldo)', ' |'),
                        'updated_at'   => Util::now(),
                    ], 'id = :id', ['id' => (int)$r['id']]);
                    $dibersihkan++;
                }
            }
        }
        return $dibersihkan;
    }

    /**
     * v32: Batch query daftar slot untuk banyak invoice sekaligus (menghilangkan N+1 query di halaman Label QR & Bukti Drop).
     * @param int[] $invoiceIds
     * @return array<int, list<array>>
     */
    public static function daftarSlotBatch(array $invoiceIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $invoiceIds), fn($x) => $x > 0)));
        if (!$ids) return [];
        $out = [];
        foreach ($ids as $id) $out[$id] = [];

        $inSql = implode(',', $ids);
        $invCustRows = Db::all("SELECT i.id AS inv_id, i.shipped_at, c.invoice_name, c.real_name, c.city, c.district FROM invoices i LEFT JOIN customers c ON c.id = i.customer_id WHERE i.id IN ($inSql)");
        $custByInv = [];
        foreach ($invCustRows as $ic) $custByInv[(int)$ic['inv_id']] = $ic;
        $coAll = Db::all("SELECT * FROM shopee_checkouts WHERE invoice_id IN ($inSql) AND cancelled_at IS NULL ORDER BY id ASC");
        $spAll = Db::all("SELECT * FROM shipments WHERE invoice_id IN ($inSql) AND status <> 'batal' ORDER BY id ASC");

        $coByInv = [];
        foreach ($coAll as $co) $coByInv[(int)$co['invoice_id']][] = $co;
        $spByInv = [];
        foreach ($spAll as $sp) $spByInv[(int)$sp['invoice_id']][] = $sp;

        foreach ($ids as $id) {
            $coRows = $coByInv[$id] ?? [];
            $spRows = $spByInv[$id] ?? [];
            $slots = [];
            $nCo = count($coRows);
            foreach ($coRows as $idx => $co) {
                $eks = trim((string)($co['expedition'] ?? ''));
            if ($eks === '' && trim((string)($co['resi'] ?? '')) !== '') {
                $detCo = self::deteksiKurirDariResi((string)$co['resi']);
                if ($detCo && $detCo['metode'] === 'co_resi') $eks = $detCo['ekspedisi'];
            }
                $eksPendek = $eks !== '' ? ' ' . strtoupper(str_replace(['Reguler', 'Indonesia '], ['', ''], $eks)) : '';
                $nomorUrut = $nCo > 1 ? ' #' . ($idx + 1) : '';
                $slots[] = [
                    'slot'         => 'c' . (int)$co['id'],
                    'jenis'        => 'co',
                    'ref_id'       => (int)$co['id'],
                    'metode'       => 'co_resi',
                    'ekspedisi'    => $eks !== '' ? ('Shopee · ' . $eks) : 'CO Shopee',
                    'label'        => 'CO Shopee' . $nomorUrut . ($eks !== '' ? ' · ' . $eks : ''),
                    'label_pendek' => 'SHOPEE' . $eksPendek . $nomorUrut,
                    'resi'         => trim((string)($co['resi'] ?? '')),
                    'penerima'     => '',
                    'alamat'       => '',
                    'kota'         => '',
                    'catatan'      => '',
                    'sudah'        => false,
                ];
            }
            $jmlPerM = [];
            foreach ($spRows as $sp) {
                $m = (string)$sp['method'];
                $jmlPerM[$m] = ($jmlPerM[$m] ?? 0) + 1;
            }
            $urutPerM = [];
            foreach ($spRows as $sp) {
                $m = (string)$sp['method'];
                $urutPerM[$m] = ($urutPerM[$m] ?? 0) + 1;
                $namaM = self::METODE[$m] ?? strtoupper($m);
                $nomorUrut = ($jmlPerM[$m] ?? 1) > 1 ? ' #' . $urutPerM[$m] : '';
                $ic = $custByInv[$id] ?? [];
                $penerimaSp = ShipmentRepo::namaPenerimaTerbaik($sp, $ic);
                $kotaSp = trim((string)(($sp['district'] ?? '') ?: ($sp['city'] ?? '') ?: ($ic['district'] ?? '') ?: ($ic['city'] ?? '')));
                $slots[] = [
                    'slot'         => 's' . (int)$sp['id'],
                    'jenis'        => 'ship',
                    'ref_id'       => (int)$sp['id'],
                    'metode'       => $m,
                    'ekspedisi'    => $namaM,
                    'label'        => $namaM . $nomorUrut,
                    'label_pendek' => strtoupper($namaM) . $nomorUrut,
                    'resi'         => trim((string)($sp['awb'] ?? '')),
                    'penerima'     => $penerimaSp,
                    'alamat'       => trim((string)($sp['address'] ?? '')),
                    'kota'         => $kotaSp,
                    'catatan'      => trim((string)($sp['notes'] ?? '')),
                    'sudah'        => (($sp['status'] ?? '') === 'dikirim') || !empty($ic['shipped_at']),
                ];
            }
            $out[$id] = $slots;
        }
        return $out;
    }

    /**
     * v32: Informasi lengkap ekspedisi yang dipilih oleh penerima/customer untuk ditampilkan besar di Mode Kirim & Bukti Drop.
     * @return array{nama:string,kode_filter:string,dipilih_cust:bool,sumber_label:string,warna_bg:string,warna_teks:string,warna_border:string}
     */
    public static function infoEkspedisiLengkap(array $inv, ?array $slotData = null): array
    {
        $id = (int)($inv['id'] ?? 0);
        $cid = (int)($inv['customer_id'] ?? 0);
        $tid = (int)($inv['trip_id'] ?? 0);
        $pref = ($cid > 0 && $tid > 0) ? PilihKirim::pref($cid, $tid) : null;
        $mt = self::daftar((string)($inv['ship_method'] ?? ''));

        $nama = '';
        $kodeFilter = '';

        if ($slotData) {
            $kodeFilter = (string)($slotData['metode'] ?? '');
            $nama = (string)($slotData['label'] ?? '');
        }
        if ($nama === '') {
            $outLabel = [];
            foreach ($mt as $k) {
                if ($k === 'co_resi') {
                    $eks = $id > 0 ? (string)Db::val('SELECT expedition FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id ASC LIMIT 1', [$id], '') : '';
                    if ($eks === '' && $pref !== null && isset(PilihKirim::EKSPEDISI[$pref])) $eks = PilihKirim::EKSPEDISI[$pref];
                    $outLabel[] = 'CO SHOPEE' . ($eks !== '' ? ' · ' . mb_strtoupper($eks) : '');
                } elseif ($k === 'jnt') {
                    $outLabel[] = 'J&T EXPRESS';
                } elseif ($k === 'paxel') {
                    $outLabel[] = 'PAXEL';
                } elseif ($k === 'ojek') {
                    $outLabel[] = 'OJEK INSTAN (GOSEND / GRAB)';
                } elseif ($k === 'ambil') {
                    $outLabel[] = 'AMBIL SENDIRI';
                } else {
                    $outLabel[] = mb_strtoupper(trim((string)($inv['ship_note'] ?? '')) ?: 'LAINNYA');
                }
            }
            $nama = implode(' + ', $outLabel);
            $kodeFilter = $mt[0] ?? '';
        }
        if ($nama === '' && $pref !== null) {
            $nama = mb_strtoupper(PilihKirim::labelOpsi($pref));
            $kodeFilter = (string)PilihKirim::metode($pref);
        }
        if ($nama === '') {
            $nama = 'BELUM PILIH EKSPEDISI';
            $kodeFilter = 'kosong';
        }

        $dipilihCust = $pref !== null && (!$mt || in_array((string)PilihKirim::metode($pref), $mt, true));
        $sumberLabel = $dipilihCust ? '✓ Pilihan Penerima di Portal' : ($mt ? 'Diatur Admin' : 'Belum Dipilih');

        // Skema warna mencolok per ekspedisi agar admin tidak pernah salah drop di gerai
        [$bg, $fg, $bd] = match ($kodeFilter) {
            'co_resi' => ['#FFF4ED', '#C2410C', '#FB923C'], // Oranye Shopee
            'jnt'     => ['#FEF2F2', '#B91C1C', '#F87171'], // Merah J&T
            'paxel'   => ['#F3E8FF', '#6B21A8', '#C084FC'], // Ungu Paxel
            'ojek'    => ['#ECFDF5', '#047857', '#34D399'], // Hijau Ojek
            'ambil'   => ['#EFF6FF', '#1D4ED8', '#60A5FA'], // Biru Ambil Sendiri
            default   => ['#F8FAFC', '#334155', '#CBD5E1'],
        };

        return [
            'nama'         => mb_strtoupper($nama),
            'kode_filter'  => $kodeFilter,
            'dipilih_cust' => $dipilihCust,
            'sumber_label' => $sumberLabel,
            'warna_bg'     => $bg,
            'warna_teks'   => $fg,
            'warna_border' => $bd,
        ];
    }

    /**
     * v32: Data Laporan Bukti Sudah Didrop ke Ekspedisi (mendukung filter tanggal, ekspedisi, pencarian, dan rekap per kurir).
     * @param array{dari?:string,sampai?:string,metode?:string,q?:string,trip_id?:int} $f
     * @return array{rows:list<array>,ringkasan:array<string,int>,total_paket:int,total_koli:int}
     */
    public static function laporanBuktiDrop(array $f): array
    {
        $tripId = isset($f['trip_id']) ? (int)$f['trip_id'] : TripKerja::id();
        $w = ["i.status <> 'batal'", 'i.deleted_at IS NULL', 'i.shipped_at IS NOT NULL'];
        $a = [];
        if ($tripId > 0) {
            $w[] = 'i.trip_id = ?';
            $a[] = $tripId;
        }
        $dari = trim((string)($f['dari'] ?? ''));
        $sampai = trim((string)($f['sampai'] ?? ''));
        if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
            $w[] = 'i.shipped_at >= ?';
            $a[] = $dari . ' 00:00:00';
        }
        if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $w[] = 'i.shipped_at <= ?';
            $a[] = $sampai . ' 23:59:59';
        }
        $metode = trim((string)($f['metode'] ?? ''));
        if ($metode !== '' && isset(self::METODE[$metode])) {
            $w[] = 'i.ship_method LIKE ?';
            $a[] = '%' . $metode . '%';
        }
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . mb_strtolower($q) . '%';
            $w[] = "(LOWER(c.invoice_name) LIKE ? OR LOWER(COALESCE(c.real_name,'')) LIKE ? OR LOWER(i.number) LIKE ?
                     OR EXISTS (SELECT 1 FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND LOWER(sc.resi) LIKE ?)
                     OR EXISTS (SELECT 1 FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND LOWER(sp.awb) LIKE ?))";
            array_push($a, $like, $like, $like, $like, $like);
        }

        $sql = 'SELECT i.id, i.number, i.customer_id, i.trip_id, i.ship_method, i.ship_note, i.shipped_at, i.shipped_by, i.total, i.balance,
                       c.invoice_name, c.real_name, c.wa, c.address, c.city, c.district, c.province,
                       t.name AS trip_name,
                       (SELECT COALESCE(SUM(CASE WHEN o.takeout = 1 THEN 0 ELSE COALESCE(o.billed_qty, o.qty, 0) END), 0)
                        FROM orders o WHERE o.invoice_id = i.id AND o.deleted_at IS NULL) AS total_pcs
                FROM invoices i
                JOIN customers c ON c.id = i.customer_id
                LEFT JOIN trips t ON t.id = i.trip_id
                WHERE ' . implode(' AND ', $w) . '
                ORDER BY i.shipped_at DESC, i.id DESC
                LIMIT 5000';

        $rawRows = Db::all($sql, $a);
        $invIds = array_map(fn($r) => (int)$r['id'], $rawRows);
        $slotsMap = self::daftarSlotBatch($invIds);

        $rows = [];
        $ringkasan = ['co_resi' => 0, 'jnt' => 0, 'paxel' => 0, 'ojek' => 0, 'ambil' => 0, 'lainnya' => 0];
        $totalKoli = 0;

        foreach ($rawRows as $r) {
            $id = (int)$r['id'];
            $slots = $slotsMap[$id] ?? [];
            $jmlKoli = max(1, count($slots));
            $totalKoli += $jmlKoli;

            $resis = [];
            $ekspedisiList = [];
            foreach ($slots as $sl) {
                if ($sl['resi'] !== '') $resis[] = $sl['resi'];
                if (!empty($sl['label'])) $ekspedisiList[] = $sl['label'];
            }
            $eksInfo = self::infoEkspedisiLengkap($r);
            $ekspedisiTeks = $ekspedisiList ? implode(' + ', array_unique($ekspedisiList)) : $eksInfo['nama'];
            $resiTeks = $resis ? implode(', ', array_unique($resis)) : '—';

            foreach (self::daftar((string)$r['ship_method']) as $mk) {
                if (isset($ringkasan[$mk])) $ringkasan[$mk]++;
            }

            $penerima = trim((string)($r['real_name'] ?? '')) ?: (string)$r['invoice_name'];
            $alamatRingkas = trim(implode(', ', array_filter([(string)($r['address'] ?? ''), (string)($r['district'] ?? ''), (string)($r['city'] ?? '')])));

            $rows[] = $r + [
                'penerima'       => $penerima,
                'alamat_ringkas' => $alamatRingkas,
                'ekspedisi_teks' => $ekspedisiTeks,
                'ekspedisi_info' => $eksInfo,
                'resi_teks'      => $resiTeks,
                'jml_koli'       => $jmlKoli,
                'slots'          => $slots,
            ];
        }

        return [
            'rows'        => $rows,
            'ringkasan'   => $ringkasan,
            'total_paket' => count($rows),
            'total_koli'  => $totalKoli,
        ];
    }

    /**
     * v37: Laporan Biaya Ongkir yang Keluar Khusus Selain PAXEL (J&T Express, Ojek Instan, CO Shopee, Lainnya)
     * agar Admin/Owner tidak lupa membayar tagihan ongkir ke pihak ekspedisi bersangkutan.
     * @param array{dari?:string,sampai?:string,metode?:string,status_kirim?:string,hanya_isi?:string,q?:string,trip_id?:int} $f
     */
    public static function laporanOngkirNonPaxel(array $f): array
    {
        $tripId = isset($f["trip_id"]) ? (int)$f["trip_id"] : TripKerja::id();
        $w = [
            "i.status <> 'batal'",
            "i.deleted_at IS NULL",
            "(i.ship_method IS NULL OR i.ship_method <> 'paxel')",
            "(i.ship_method IS NULL OR i.ship_method <> 'ambil')"
        ];
        $a = [];
        if ($tripId > 0) {
            $w[] = "i.trip_id = ?";
            $a[] = $tripId;
        }
        $statusKirim = trim((string)($f["status_kirim"] ?? ""));
        if ($statusKirim === "sudah") {
            $w[] = "i.shipped_at IS NOT NULL";
        } elseif ($statusKirim === "belum") {
            $w[] = "i.shipped_at IS NULL";
        }
        $dari = trim((string)($f["dari"] ?? ""));
        $sampai = trim((string)($f["sampai"] ?? ""));
        if ($dari !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $dari)) {
            $w[] = "COALESCE(SUBSTR(i.shipped_at,1,10), SUBSTR(i.created_at,1,10)) >= ?";
            $a[] = $dari;
        }
        if ($sampai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $sampai)) {
            $w[] = "COALESCE(SUBSTR(i.shipped_at,1,10), SUBSTR(i.created_at,1,10)) <= ?";
            $a[] = $sampai;
        }
        $metode = trim((string)($f["metode"] ?? ""));
        if ($metode !== "" && isset(self::METODE[$metode]) && $metode !== "paxel") {
            $w[] = "i.ship_method LIKE ?";
            $a[] = "%" . $metode . "%";
        }
        $q = trim((string)($f["q"] ?? ""));
        if ($q !== "") {
            $like = "%" . mb_strtolower($q) . "%";
            $w[] = "(LOWER(c.invoice_name) LIKE ? OR LOWER(COALESCE(c.real_name,'')) LIKE ? OR LOWER(i.number) LIKE ?
                     OR EXISTS (SELECT 1 FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND LOWER(sp.awb) LIKE ?)
                     OR EXISTS (SELECT 1 FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND LOWER(sc.resi) LIKE ?))";
            array_push($a, $like, $like, $like, $like, $like);
        }

        $sql = "SELECT i.id, i.number, i.customer_id, i.trip_id, i.extra_fee, i.extra_note, i.total, i.paid, i.balance,
                       i.ship_method, i.ship_note, i.shipped_at, i.shipped_by, i.created_at,
                       c.invoice_name, c.real_name, c.wa, c.city, c.district, c.province,
                       t.name AS trip_name,
                       (SELECT COALESCE(SUM(COALESCE(sp.shipping_fee,0) + COALESCE(sp.other_fee,0)), 0)
                        FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.method <> 'paxel') AS ship_fee_tbl,
                       (SELECT COALESCE(SUM(CASE WHEN sp.weight > 0 THEN sp.weight ELSE 1 END), 0)
                        FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.method <> 'paxel') AS total_berat,
                       (SELECT sp.awb FROM shipments sp WHERE sp.invoice_id = i.id AND sp.status <> 'batal' AND sp.awb IS NOT NULL AND sp.awb <> '' ORDER BY sp.id DESC LIMIT 1) AS awb_jnt,
                       (SELECT sc.resi FROM shopee_checkouts sc WHERE sc.invoice_id = i.id AND sc.cancelled_at IS NULL AND sc.resi IS NOT NULL AND sc.resi <> '' ORDER BY sc.id DESC LIMIT 1) AS resi_co
                FROM invoices i
                JOIN customers c ON c.id = i.customer_id
                LEFT JOIN trips t ON t.id = i.trip_id
                WHERE " . implode(" AND ", $w) . "
                ORDER BY i.shipped_at IS NULL ASC, i.shipped_at DESC, i.id DESC
                LIMIT 5000";

        $rawRows = Db::all($sql, $a);
        $hanyaIsi = (string)($f["hanya_isi"] ?? "1") !== "0";

        $rows = [];
        $perKurir = [
            "jnt"     => ["label" => "J&T Express", "paket" => 0, "ongkir" => 0.0],
            "ojek"    => ["label" => "Ojek Instan", "paket" => 0, "ongkir" => 0.0],
            "co_resi" => ["label" => "CO Shopee (Tambahan Ongkir)", "paket" => 0, "ongkir" => 0.0],
            "lainnya" => ["label" => "Ekspedisi Lainnya (Non-Paxel)", "paket" => 0, "ongkir" => 0.0],
        ];
        $totalOngkir = 0.0;
        $totalSudahKirim = 0.0;
        $totalBelumKirim = 0.0;

        foreach ($rawRows as $r) {
            $mt = self::daftar((string)$r["ship_method"]);
            // Lewati bila murni paxel atau ambil sendiri
            $mtNonPaxel = array_values(array_diff($mt, ["paxel", "ambil"]));
            $ongkirInv = (float)($r["extra_fee"] ?? 0);
            $ongkirShip = (float)($r["ship_fee_tbl"] ?? 0);
            $ongkir = max($ongkirInv, $ongkirShip);

            if (!$mtNonPaxel && $ongkir <= 0) continue;
            if (in_array("paxel", $mt, true) && !$mtNonPaxel) continue;
            if ($hanyaIsi && $ongkir <= 0 && !in_array("jnt", $mtNonPaxel, true) && !in_array("ojek", $mtNonPaxel, true)) continue;
            if ((string)($f["hanya_isi"] ?? "1") === "1" && $ongkir <= 0) continue;

            $kurirUtama = $mtNonPaxel[0] ?? "lainnya";
            if (!isset($perKurir[$kurirUtama])) $kurirUtama = "lainnya";

            $eksInfo = self::infoEkspedisiLengkap($r);
            $resi = trim((string)($r["awb_jnt"] ?: ($r["resi_co"] ?? "")));
            $berat = (float)($r["total_berat"] ?? 0);
            if ($berat <= 0) $berat = 1.0;

            $perKurir[$kurirUtama]["paket"]++;
            $perKurir[$kurirUtama]["ongkir"] += $ongkir;
            $totalOngkir += $ongkir;
            if (!empty($r["shipped_at"])) $totalSudahKirim += $ongkir;
            else $totalBelumKirim += $ongkir;

            $tujuan = trim(implode(", ", array_filter([(string)($r["district"] ?? ""), (string)($r["city"] ?? ""), (string)($r["province"] ?? "")])));
            $rows[] = $r + [
                "kurir_kode"     => $kurirUtama,
                "ekspedisi_teks" => $eksInfo["nama"] ?: (self::METODE[$kurirUtama] ?? "Lainnya"),
                "resi_teks"      => $resi !== "" ? $resi : "—",
                "berat_kg"       => $berat,
                "tujuan_teks"    => $tujuan !== "" ? $tujuan : "—",
                "biaya_ongkir"   => $ongkir,
                "lunas"          => (float)$r["balance"] <= 0.5,
            ];
        }

        return [
            "rows"              => $rows,
            "per_kurir"         => $perKurir,
            "total_paket"       => count($rows),
            "total_ongkir"      => $totalOngkir,
            "total_sudah_kirim" => $totalSudahKirim,
            "total_belum_kirim" => $totalBelumKirim,
        ];
    }

    /**
     * v46: Render isi kolom "⚡ Input Cepat Nomor Resi" pada tabel Report Kirim (?r=kirim).
     * Mendukung multi-resi / multi-koli (J&T maupun CO Shopee), cetak QR per koli, edit alamat koli, dan tambah/hapus koli tanpa reload.
     */
    public static function htmlKolomResi(int $invoiceId, ?array $slots = null, ?array $inv = null): string
    {
        if ($inv === null) {
            $inv = Db::first('SELECT i.*, c.invoice_name, c.real_name FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.id = ?', [$invoiceId]) ?: [];
        }
        if (!$inv) return '';
        if ($slots === null) {
            $slots = self::daftarSlot($invoiceId);
        }
        $id = (int)$inv['id'];
        $mt = self::daftar((string)($inv['ship_method'] ?? ''));
        $metodeUtama = $mt[0] ?? '';
        $adalahAmbil = ($metodeUtama === 'ambil' && count($mt) === 1);
        $jmlSlotBaris = count($slots);

        $resiGabung = [];
        foreach ($slots as $sl) {
            if (trim((string)($sl['resi'] ?? '')) !== '') $resiGabung[] = trim((string)$sl['resi']);
        }
        if (!$resiGabung) {
            $rFallback = trim((string)(($inv['awb_jnt'] ?? '') ?: ($inv['resi_co'] ?? '')));
            if ($rFallback !== '') $resiGabung[] = $rFallback;
        }
        $resiSekarang = $resiGabung ? $resiGabung[0] : '';
        $adaResi = !empty($resiGabung);
        $noInv = (string)($inv['number'] ?? ('#' . $id));
        $namaInv = (string)(($inv['real_name'] ?? '') ?: ($inv['invoice_name'] ?? ''));

        $h = '';
        if ($jmlSlotBaris > 1) {
            $h .= '<div style="display:flex;flex-direction:column;gap:4px">';
            foreach ($slots as $idxSl => $slItem) {
                $slotKode = (string)($slItem['slot'] ?? '');
                $resiVal  = (string)($slItem['resi'] ?? '');
                $lblPdk   = (string)($slItem['label_pendek'] ?? ('#' . ($idxSl + 1)));
                $penerima = trim((string)($slItem['penerima'] ?? ''));
                $kota     = trim((string)($slItem['kota'] ?? ''));
                $infoTip  = trim($penerima . ($kota !== '' ? ' · ' . $kota : ''));
                $ph       = 'Resi #' . ($idxSl + 1) . ($penerima !== '' ? ' (' . mb_substr($penerima, 0, 10) . ')' : '') . '...';
                $warnaBdg = ($slItem['jenis'] ?? '') === 'co' ? 'oranye' : 'merah';

                $h .= '<div style="display:flex;gap:4px;align-items:center;flex-wrap:nowrap">'
                    . '<span class="badge b-' . $warnaBdg . '" style="font-size:.65rem;padding:2px 6px;min-width:54px;text-align:center" title="' . htmlspecialchars($infoTip ?: $lblPdk, ENT_QUOTES) . '">' . htmlspecialchars($lblPdk, ENT_QUOTES) . '</span>'
                    . '<input type="text" class="mono" data-cepat-resi="' . $id . '" data-cepat-slot="' . htmlspecialchars($slotKode, ENT_QUOTES) . '" value="' . htmlspecialchars($resiVal, ENT_QUOTES) . '"'
                    . ' placeholder="' . htmlspecialchars($ph, ENT_QUOTES) . '"'
                    . ' style="width:132px;min-width:115px;min-height:30px;padding:3px 7px;font-size:.79rem">'
                    . '<button type="button" class="btn sm ok" data-cepat-simpan="' . $id . '" data-simpan-slot="' . htmlspecialchars($slotKode, ENT_QUOTES) . '" style="padding:3px 8px;min-height:30px;font-size:.73rem">Simpan</button>';
                if (($slItem['jenis'] ?? '') === 'ship' && !empty($slItem['ref_id'])) {
                    $h .= '<a class="btn sm ghost" href="' . htmlspecialchars(url('shipping/edit', ['id' => (int)$slItem['ref_id']]), ENT_QUOTES) . '" title="Penerima: ' . htmlspecialchars($infoTip ?: 'Ubah Alamat / Berat Koli', ENT_QUOTES) . '" style="padding:3px 5px;min-height:30px;font-size:.72rem">📍</a>';
                }
                $h .= '<a class="btn sm ghost" target="_blank" href="' . htmlspecialchars(url('kirim/label_cetak', ['id' => $id, 'slot' => $slotKode]), ENT_QUOTES) . '" title="Cetak stiker QR Koli #' . ($idxSl + 1) . '" style="padding:3px 5px;min-height:30px;font-size:.72rem">🏷️</a>';
                if (empty($slItem['sudah'])) {
                    $h .= '<button type="button" class="btn sm danger" data-kirim-hapus-slot="' . htmlspecialchars($slotKode, ENT_QUOTES) . '" data-inv-id="' . $id . '" title="Hapus baris resi/koli tambahan ini" style="padding:2px 6px;min-height:30px;font-size:.74rem">&times;</button>';
                }
                $h .= '</div>';
            }
            $h .= '</div>';
        } else {
            $slotTunggal = (string)($slots[0]['slot'] ?? '');
            $valTunggal  = (string)(($slots[0]['resi'] ?? '') !== '' ? $slots[0]['resi'] : $resiSekarang);
            $h .= '<div style="display:flex;gap:5px;align-items:center;flex-wrap:nowrap">'
                . '<input type="text" class="mono" data-cepat-resi="' . $id . '" data-cepat-slot="' . htmlspecialchars($slotTunggal, ENT_QUOTES) . '" value="' . htmlspecialchars($valTunggal, ENT_QUOTES) . '"'
                . ' placeholder="' . ($adalahAmbil ? 'Tanpa resi (Ambil)' : 'Ketik / scan resi...') . '"'
                . ($adalahAmbil ? ' disabled' : '')
                . ' style="width:150px;min-width:130px;min-height:34px;padding:5px 8px;font-size:.82rem' . ($adalahAmbil ? ';background:#F1F5F9;color:#94A3B8' : '') . '">'
                . '<button type="button" class="btn sm ok" data-cepat-simpan="' . $id . '" data-simpan-slot="' . htmlspecialchars($slotTunggal, ENT_QUOTES) . '" style="padding:5px 11px;min-height:34px;font-size:.78rem;white-space:nowrap;flex-shrink:0"' . ($adalahAmbil ? ' disabled' : '') . '>Simpan</button>';
            if (!$adalahAmbil && $slotTunggal !== '') {
                $h .= '<a class="btn sm ghost" target="_blank" href="' . htmlspecialchars(url('kirim/label_cetak', ['id' => $id, 'slot' => $slotTunggal]), ENT_QUOTES) . '" title="Cetak stiker QR paket ini" style="padding:4px 6px;min-height:34px;font-size:.74rem">🏷️</a>';
            }
            $h .= '</div>';
        }

        $h .= '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-top:4px">'
            . '<small class="muted" data-kirim-status-teks="' . $id . '" style="font-size:.71rem">' . ($adaResi ? '✓ Muncul di portal' : '') . '</small>';
        if (!$adalahAmbil) {
            $lblBtn = $jmlSlotBaris > 1 ? ('➕ + Resi / Koli (' . $jmlSlotBaris . ')') : '➕ + Resi / Koli';
            $h .= '<button type="button" class="btn sm ghost" data-buka-tambah-resi="' . $id . '"'
                . ' data-inv-no="' . htmlspecialchars($noInv, ENT_QUOTES) . '"'
                . ' data-inv-nama="' . htmlspecialchars($namaInv, ENT_QUOTES) . '"'
                . ' data-inv-metode="' . htmlspecialchars($metodeUtama, ENT_QUOTES) . '"'
                . ' style="padding:1px 7px;min-height:22px;font-size:.69rem;color:var(--peri-600);font-weight:700"'
                . ' title="Tambah resi / koli ke-' . (max(1, $jmlSlotBaris) + 1) . ' (Kotak baru alamat sama, kirim ke alamat ke-2, atau CO Shopee)">'
                . $lblBtn . '</button>';
        }
        $h .= '</div>';
        return $h;
    }
}
