<?php
/**
 * PilihKirim — customer memilih kurir per trip dari portal (v1.6.0; v30: Shopee JNE/POS/J&T Cargo/JTR, J&T, Paxel, ojek instan, ambil sendiri).
 *
 * Prinsip:
 *  - Pilihan disimpan per customer + trip (tabel customer_ship_pref) lalu DITERAPKAN ke invoice trip itu
 *    lewat KirimRepo yang sama dengan yang dipakai admin (jadi Packing, Pengiriman, Report kirim ikut terisi).
 *  - Admin tetap pemilik keputusan. Customer hanya boleh mengubah selama invoice belum dikirim, cara kirimnya
 *    memang hasil pilihannya sendiri, dan admin belum memproses (resi / ekspor / saldo checkout).
 *  - Admin diberi tahu lewat Inbox (jenis "Pilihan pengiriman"); pilihan berulang memperbarui pemberitahuan
 *    yang belum dibaca, bukan menambah pesan baru.
 *  - Setelah alamat customer disimpan, data pengiriman (J&T / Paxel) yang belum disentuh admin ikut terisi.
 */
class PilihKirim
{
    /**
     * kunci => [nama, keterangan singkat untuk customer, grup]
     * v30 #31: Pilihan ekspedisi Shopee lama tetap dikenali; portal kini menawarkan Shopee sebagai satu pilihan umum.
     */
    public const OPSI = [
        'shopee_jne' => ['JNE Reguler',           'Lewat checkout Shopee, dikirim JNE Reguler. Nomor resi muncul di sini.', 'shopee'],
        'shopee_pos' => ['POS Indonesia Reguler', 'Lewat checkout Shopee, dikirim POS Indonesia. Nomor resi muncul di sini.', 'shopee'],
        'shopee_jtc' => ['J&T Cargo',             'Lewat checkout Shopee, cocok untuk paket besar / berat. Resi muncul di sini.', 'shopee'],
        'shopee_jtr' => ['JTR',                   'Lewat checkout Shopee, J&T Trucking untuk paket sangat besar. Resi muncul di sini.', 'shopee'],
        'jnt'        => ['J&T Express',           'Diantar ke alamatmu lewat J&T Express.', 'manual'],
        'paxel'      => ['Paxel',                 'Diantar ke alamatmu lewat Paxel.', 'manual'],
        'ojek'       => ['Ojek instan',           'GoSend / GrabExpress, diantar di hari yang sama. Ongkir mengikuti aplikasi.', 'manual'],
        'ambil'      => ['Ambil sendiri',         'Ambil langsung paketmu. MinJi mengabari kalau paketnya sudah siap.', 'lainnya'],
        'co_resi'    => ['Checkout Shopee',       'Lewat checkout Shopee. Nomor resi muncul di sini.', 'shopee'],
    ];

    /** Pilihan yang bisa ditawarkan (urut tampil). */
    public const TAMPIL = ['shopee_jne', 'shopee_pos', 'shopee_jtc', 'shopee_jtr', 'jnt', 'paxel', 'ojek', 'ambil'];

    public const GRUP = ['shopee' => 'Checkout Shopee', 'manual' => 'Kirim langsung', 'lainnya' => 'Lainnya'];

    /** Pilihan Shopee → nama ekspedisi yang dicatat di baris CO Shopee. */
    public const EKSPEDISI = ['shopee_jne' => 'JNE Reguler', 'shopee_pos' => 'POS Indonesia Reguler', 'shopee_jtc' => 'J&T Cargo', 'shopee_jtr' => 'JTR'];

    private const KOLOM_ALAMAT = ['address', 'province', 'city', 'district', 'subdistrict', 'postal'];

    /** v29: kurir yang mengantar ke alamat customer (alamat wajib lengkap sebelum dipilih). v30: + ojek instan. */
    public const BUTUH_ALAMAT = ['jnt', 'paxel', 'ojek'];

    /** Pilihan customer → cara kirim di invoice (KirimRepo). */
    public static function metode(?string $opsi): ?string
    {
        if ($opsi === null || $opsi === '') return null;
        if ($opsi === 'co_resi' || isset(self::EKSPEDISI[$opsi])) return 'co_resi';
        return isset(KirimRepo::METODE[$opsi]) ? $opsi : null;
    }

    /** Nama lengkap pilihan untuk pesan: "Checkout Shopee · JNE Reguler". */
    public static function labelOpsi(string $opsi): string
    {
        if (isset(self::EKSPEDISI[$opsi])) return 'Checkout Shopee · ' . self::EKSPEDISI[$opsi];
        return self::OPSI[$opsi][0] ?? $opsi;
    }

    /**
     * v32: Catat ekspedisi pilihan customer di baris CO Shopee yang sudah ada (termasuk bila saldonya sudah diisi admin!),
     * selama resi belum ditempel, dan otomatis bersihkan baris CO kosong yang dobel.
     */
    private static function aturEkspedisi(int $invoiceId, string $opsi): void
    {
        if (!isset(self::EKSPEDISI[$opsi])) return;
        try { KirimRepo::rapikanDobelCo($invoiceId); } catch (Throwable $e) {}
        Db::run("UPDATE shopee_checkouts SET expedition = ?, updated_at = ? WHERE invoice_id = ? AND cancelled_at IS NULL
                 AND (resi IS NULL OR resi = '')", [self::EKSPEDISI[$opsi], Util::now(), $invoiceId]);
    }

    /** Pilihan Shopee yang cocok dengan ekspedisi baris CO aktif invoice (null bila tidak ada / belum diisi). */
    private static function opsiDariCo(int $invoiceId): ?string
    {
        $eks = (string)Db::val('SELECT expedition FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id LIMIT 1', [$invoiceId], '');
        $k = array_search(mb_strtolower(trim($eks)), array_map('mb_strtolower', self::EKSPEDISI), true);
        return $k === false ? null : (string)$k;
    }

    // ------------------------------------------------------------- pengaturan

    /** Kurir yang ditawarkan ke customer (Pengaturan › Portal). Urut sesuai TAMPIL. */
    public static function aktif(): array
    {
        if (!Settings::bool('portal_pilih_kurir', true)) return [];
        $ada = array_map('trim', explode(',', Settings::get('portal_kurir_aktif', implode(',', self::TAMPIL))));
        if (in_array('co_resi', $ada, true)) $ada = array_merge($ada, array_keys(self::EKSPEDISI));   // pengaturan lama
        return array_values(array_filter(self::TAMPIL, fn($k) => in_array($k, $ada, true)));
    }

    private static function tersedia(string $opsi, array $aktif): bool
    {
        return in_array($opsi, $aktif, true)
            || ($opsi === 'co_resi' && (bool)array_intersect(array_keys(self::EKSPEDISI), $aktif));
    }

    public static function pref(int $cid, int $tripId): ?string
    {
        $m = Db::val('SELECT method FROM customer_ship_pref WHERE customer_id = ? AND trip_id = ?', [$cid, $tripId], null);
        return $m && isset(self::OPSI[$m]) ? (string)$m : null;
    }

    /** Invoice aktif milik customer pada trip itu yang belum dikirim. */
    public static function invoiceTrip(int $cid, int $tripId): array
    {
        return Db::all("SELECT * FROM invoices WHERE customer_id = ? AND trip_id = ? AND status <> 'batal' AND deleted_at IS NULL
                        AND (shipped_at IS NULL OR shipped_at = '') ORDER BY id", [$cid, $tripId]);
    }

    // ------------------------------------------------------------------ kunci

    /**
     * Alasan customer TIDAK boleh mengubah cara kirim invoice ini; null bila boleh.
     * $pref = pilihan customer sebelumnya (untuk mengenali cara kirim yang memang hasil pilihannya).
     */
    public static function kunci(array $inv, ?string $pref, ?string $targetMetode = null): ?string
    {
        if (!empty($inv['shipped_at'])) return 'Pesananmu sudah dikirim.';
        $cur = KirimRepo::daftar((string)($inv['ship_method'] ?? ''));
        // v30: admin mengunci cara kirim invoice ini
        if (!empty($inv['kirim_kunci_at'])) {
            return 'Cara kirim sudah ditetapkan admin' . ($cur ? ' (' . KirimRepo::label((string)$inv['ship_method'], (string)($inv['ship_note'] ?? '')) . ')' : '') . '. Mau diganti? Chat MinJi ya.';
        }
        if (!$cur) return null;
        $id = (int)$inv['id'];
        if ($cur === ['co_resi']) {
            try { KirimRepo::rapikanDobelCo($id); } catch (Throwable $e) {}
            $coRows = Db::all('SELECT * FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL', [$id]);
            foreach ($coRows as $r) {
                if (trim((string)$r['resi']) !== '') {
                    return 'Nomor resi Checkout Shopee sudah terbit, jadi tidak bisa diganti sendiri. Mau diganti? Chat MinJi ya.';
                }
            }
            // v32: Bila saldo CO Shopee sudah diisi admin di awal, customer tetap boleh memilih kurir Shopee (JNE/POS/J&T Cargo/JTR)
            // untuk baris CO tersebut, tetapi tidak boleh mengganti ke non-Shopee sendiri supaya saldo potong tidak terhapus tanpa sengaja.
            $adaSaldoCo = false;
            foreach ($coRows as $r) {
                if (!empty($r['payment_id']) || $r['mode'] !== 'nanti' || (float)$r['amount'] > 0) { $adaSaldoCo = true; break; }
            }
            if ($adaSaldoCo) {
                if ($targetMetode !== null && self::metode($targetMetode) !== 'co_resi') {
                    return 'Saldo Checkout Shopee sudah dicatat admin pada invoice ini. Kamu tetap bisa memilih ekspedisi Shopee (JNE / POS / J&T Cargo / JTR), atau chat MinJi bila ingin pindah ke kurir non-Shopee.';
                }
                return null;
            }
        }
        if (count($cur) !== 1 || ($pref !== null && $cur[0] !== self::metode($pref))) {
            return 'Cara kirim sudah diatur admin (' . KirimRepo::label((string)$inv['ship_method'], (string)($inv['ship_note'] ?? '')) . '). Mau diganti? Chat MinJi ya.';
        }
        if ($cur[0] !== 'co_resi') {
            $sp = ShipmentRepo::forInvoiceMethod($id, $cur[0]);
            if ($sp && $sp['status'] !== 'batal' && ($sp['status'] !== 'draft' || !empty($sp['exported_at']) || trim((string)$sp['awb']) !== '')) {
                return 'Pengirimanmu sedang diproses admin, jadi tidak bisa diganti sendiri. Mau diganti? Chat MinJi ya.';
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ pilih

    /**
     * Customer memilih kurir untuk satu trip.
     * @return array{label:string,invoice:string[],dikunci:string[],alamat_kurang:bool}
     * @throws InvalidArgumentException|RuntimeException bila tidak boleh / tidak ada invoice yang bisa diatur
     */
    public static function pilih(array $c, int $tripId, string $method): array
    {
        $aktif = self::aktif();
        if (!self::tersedia($method, $aktif)) throw new InvalidArgumentException('Pilihan kurir itu belum tersedia.');
        // v29: J&T / Paxel mengantar ke alamat customer → alamat wajib lengkap dulu (diperiksa juga di server, bukan hanya pop-up)
        if (in_array($method, self::BUTUH_ALAMAT, true)) {
            $kurang = PortalAkun::kurangUntukKirim($c);
            if ($kurang) throw new AlamatKurangException('Lengkapi dulu alamat pengirimanmu: ' . implode(', ', $kurang) . '.');
        }
        $cid = (int)$c['id'];
        $invs = self::invoiceTrip($cid, $tripId);
        if (!$invs) throw new RuntimeException('Belum ada invoice yang bisa diatur pengirimannya untuk trip ini (mungkin sudah dikirim).');
        $lama = self::pref($cid, $tripId);
        $ok = []; $kunci = [];

        $mInv = (string)self::metode($method);
        Db::transaction(function () use ($invs, $lama, $method, $mInv, $cid, $tripId, &$ok, &$kunci) {
            foreach ($invs as $inv) {
                $alasan = self::kunci($inv, $lama, $method);
                if ($alasan !== null) { $kunci[] = $alasan; continue; }
                $id = (int)$inv['id'];
                $cur = KirimRepo::daftar((string)$inv['ship_method']);
                if ($cur !== [$mInv]) {
                    foreach ($cur as $k) KirimRepo::atur($id, $k, false, ['konfirmasi' => true]);
                    KirimRepo::atur($id, $mInv, true);
                } else {
                    // Pastikan tidak ada baris CO Shopee ganda bila tetap di co_resi
                    try { KirimRepo::rapikanDobelCo($id); } catch (Throwable $e) {}
                }
                self::aturEkspedisi($id, $method);
                $ok[] = InvoiceRepo::find($id);
            }
            if ($ok) {
                $now = Util::now();
                if ($lama !== null) Db::update('customer_ship_pref', ['method' => $method, 'updated_at' => $now], 'customer_id = :c AND trip_id = :t', ['c' => $cid, 't' => $tripId]);
                else Db::insert('customer_ship_pref', ['customer_id' => $cid, 'trip_id' => $tripId, 'method' => $method, 'created_at' => $now, 'updated_at' => $now]);
            }
        });
        if (!$ok) throw new RuntimeException($kunci[0] ?? 'Cara kirim tidak bisa diubah.');

        $label = self::labelOpsi($method);
        $nomor = array_map(fn($i) => (string)$i['number'], $ok);
        $kurang = !PortalAkun::alamatLengkap($c);
        $trip = $tripId ? (string)Db::val('SELECT name FROM trips WHERE id = ?', [$tripId], '') : '';
        Audit::log('portal_kurir_pilih', 'customer', $cid, ['method' => $lama], ['method' => $method, 'trip_id' => $tripId, 'invoice' => $nomor], 'Customer memilih ' . $label . ' dari portal');
// v39: Pilihan kurir customer langsung otomatis masuk ke Invoice & Pengiriman tanpa nyampah ke Inbox.
        return ['label' => $label, 'invoice' => $nomor, 'dikunci' => $kunci, 'alamat_kurang' => $kurang];
    }

    /** Invoice baru di trip yang customernya sudah memilih kurir langsung mengikuti pilihan itu. */
    public static function terapkanUntukInvoice(int $invoiceId): void
    {
        try {
            $inv = InvoiceRepo::find($invoiceId);
            if (!$inv || !empty($inv['shipped_at']) || KirimRepo::daftar((string)$inv['ship_method'])) return;
            $pref = self::pref((int)$inv['customer_id'], (int)$inv['trip_id']);
            if ($pref === null || !self::tersedia($pref, self::aktif())) return;
            KirimRepo::atur($invoiceId, (string)self::metode($pref), true);
            self::aturEkspedisi($invoiceId, $pref);
        } catch (Throwable $e) { @error_log('PilihKirim::terapkanUntukInvoice: ' . $e->getMessage()); /* opsional: tidak boleh menggagalkan pembuatan invoice */ }
    }

    // ------------------------------------------------------- tampilan portal

    /** Data untuk kartu "Pengiriman" di portal; null bila kartu tidak perlu tampil. */
    public static function untukTampil(array $inv, array $c): ?array
    {
        $opsi = self::aktif();
        if (!$opsi || (string)$inv['status'] === 'batal' || !empty($inv['deleted_at']) || !empty($inv['shipped_at'])) return null;
        $tripId = (int)($inv['trip_id'] ?? 0);
        $pref = self::pref((int)$inv['customer_id'], $tripId);
        $cur = KirimRepo::daftar((string)($inv['ship_method'] ?? ''));
        $terpilih = null;
        if (count($cur) === 1) {
            if ($cur[0] === 'co_resi') {
                $terpilih = self::opsiDariCo((int)$inv['id']) ?? ($pref !== null && self::metode($pref) === 'co_resi' ? $pref : 'co_resi');
            } elseif (isset(self::OPSI[$cur[0]])) $terpilih = $cur[0];
        }
        $opsiTampil = array_intersect_key(self::OPSI, array_flip($opsi));
        $grup = [];
        foreach ($opsi as $k) $grup[self::OPSI[$k][2]][$k] = self::OPSI[$k];
        return [
            'trip_id' => $tripId,
            'trip'    => $tripId ? (string)Db::val('SELECT name FROM trips WHERE id = ?', [$tripId], '') : '',
            'opsi'    => $opsiTampil,
            'grup'    => $grup,
            'shopee_aktif' => (bool)array_intersect(array_keys(self::EKSPEDISI), $opsi),
            'terpilih'=> $terpilih,
            'kunci'   => self::kunci($inv, $pref),
            'admin'   => $cur && ($pref === null || $cur !== [self::metode($pref)]) ? KirimRepo::label((string)$inv['ship_method'], (string)($inv['ship_note'] ?? '')) : '',
            'alamat'  => PortalAkun::alamatLengkap($c),
            'kurang'  => PortalAkun::kurangUntukKirim($c),
        ];
    }

    // ------------------------------------------------------- alamat → pengiriman

    /**
     * Dipanggil setelah customer menyimpan alamat dari portal. Data pengiriman yang masih draft, belum diekspor
     * dan belum punya resi diisi ulang — hanya kolom yang kosong atau yang masih sama dengan alamat lama customer
     * (kolom yang sudah dikoreksi admin tidak ditimpa). Invoice ber-cara-kirim J&T/Paxel yang belum punya data
     * pengiriman dibuatkan sekarang.
     * @param array $lama alamat customer sebelum diubah (kolom => nilai)
     */
    public static function sinkronAlamat(int $cid, array $lama): void
    {
        try {
            $c = CustomerRepo::find($cid);
            if (!$c) return;
            foreach (Db::all("SELECT id, ship_method FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL
                              AND (shipped_at IS NULL OR shipped_at = '')", [$cid]) as $inv) {
                foreach (KirimRepo::PUNYA_DATA as $m) {
                    if (KirimRepo::punya((string)$inv['ship_method'], $m) && !ShipmentRepo::forInvoiceMethod((int)$inv['id'], $m)) {
                        ShipmentRepo::ensureForInvoice((int)$inv['id'], $m);
                    }
                }
            }
            foreach (Db::all("SELECT * FROM shipments WHERE customer_id = ? AND status IN ('draft','siap_kirim') AND (awb IS NULL OR awb = '')", [$cid]) as $s) {
                $upd = [];
                foreach (self::KOLOM_ALAMAT as $f) {
                    $skrg = trim((string)($s[$f] ?? ''));
                    if (($skrg === '' || $skrg === trim((string)($lama[$f] ?? ''))) && $skrg !== trim((string)($c[$f] ?? ''))) $upd[$f] = (string)($c[$f] ?? '');
                }
                // v45: nama penerima ikut diperbarui bila kosong, sama dengan nama lama, atau masih berisi nama invoice padahal real_name sudah diisi
                $namaLama = trim((string)(($lama['real_name'] ?? '') !== '' ? $lama['real_name'] : ($lama['invoice_name'] ?? '')));
                $namaInv  = trim((string)($c['invoice_name'] ?? ''));
                $namaBaru = trim((string)(($c['real_name'] ?? '') !== '' ? $c['real_name'] : $namaInv));
                $nama     = trim((string)($s['recipient_name'] ?? ''));
                if (($nama === '' || strcasecmp($nama, $namaLama) === 0 || strcasecmp($nama, $namaInv) === 0) && $nama !== $namaBaru) {
                    $upd['recipient_name'] = $namaBaru;
                }
                $hpLama = (string)(($lama['recipient_wa'] ?? '') !== '' ? $lama['recipient_wa'] : ($lama['wa'] ?? ''));
                $hpBaru = (string)(($c['recipient_wa'] ?? '') !== '' ? $c['recipient_wa'] : ($c['wa'] ?? ''));
                $hp = trim((string)($s['wa'] ?? ''));
                if (($hp === '' || Util::normPhone($hp) === Util::normPhone($hpLama)) && Util::normPhone($hp) !== Util::normPhone($hpBaru)) $upd['wa'] = $hpBaru;
                if ($upd) ShipmentRepo::update((int)$s['id'], $upd);
            }
        } catch (Throwable $e) { @error_log('PilihKirim::sinkronAlamat: ' . $e->getMessage()); /* opsional: alamat customer tetap tersimpan */ }
    }
}
