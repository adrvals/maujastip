<?php
/**
 * CustomerRepo - identitas customer.
 * Aturan: nama identik setelah normalisasi (kapital/spasi/tanda baca) = customer yang SAMA.
 * Nama yang hanya mirip TIDAK pernah digabung otomatis - hanya disarankan ke admin.
 */
class CustomerRepo
{
    public const SIMILAR_THRESHOLD = 82.0;

    public static function find(int $id): ?array
    {
        return Db::first('SELECT * FROM customers WHERE id = ?', [$id]);
    }

    /** Ikuti rantai merge sampai customer aktif. */
    public static function resolve(int $id, int $depth = 0): ?array
    {
        $c = self::find($id);
        if (!$c) return null;
        if (!empty($c['merged_into']) && $depth < 10) return self::resolve((int)$c['merged_into'], $depth + 1);
        return $c;
    }

    public static function byNorm(string $name): ?array
    {
        $key = Util::nameKey($name);
        if ($key === '') return null;
        $c = Db::first('SELECT * FROM customers WHERE name_norm = ? AND (merged_into IS NULL OR merged_into = 0) ORDER BY id ASC LIMIT 1', [$key]);
        if ($c) return $c;
        // cek alias nama (mis. nama lama sebelum ganti)
        $a = Db::first("SELECT customer_id FROM customer_aliases WHERE alias_norm = ? AND kind = 'nama' LIMIT 1", [$key]);
        return $a ? self::resolve((int)$a['customer_id']) : null;
    }

    public static function nextCode(): string
    {
        $max = (int)Db::val("SELECT COALESCE(MAX(CAST(SUBSTR(code, 5) AS INTEGER)), 0) FROM customers WHERE code LIKE 'CUST%'", [], 0);
        return 'CUST' . str_pad((string)($max + 1), 5, '0', STR_PAD_LEFT);
    }

    public static function create(array $data): int
    {
        $name = trim((string)($data['invoice_name'] ?? ''));
        if ($name === '') throw new InvalidArgumentException('Nama invoice wajib diisi.');
        $row = [
            'code'         => self::nextCode(),
            'invoice_name' => $name,
            'name_norm'    => Util::nameKey($name),
            'real_name'    => trim((string)($data['real_name'] ?? '')),
            'wa'           => Util::normPhone($data['wa'] ?? ''),
            'address'      => (string)($data['address'] ?? ''),
            'province'     => (string)($data['province'] ?? ''),
            'city'         => (string)($data['city'] ?? ''),
            'district'     => (string)($data['district'] ?? ''),
            'subdistrict'  => (string)($data['subdistrict'] ?? ''),
            'postal'       => (string)($data['postal'] ?? ''),
            'notes'        => (string)($data['notes'] ?? ''),
            'source'       => (string)($data['source'] ?? ''),
            'pin'          => (string)($data['pin'] ?? Util::pin(6)),
            'active'       => 1,
            'merged_into'  => 0,
            'created_at'   => Util::now(),
            'updated_at'   => Util::now(),
        ];
        $id = Db::insert('customers', $row);
        // kode berbasis id agar unik pasti
        $code = 'CUST' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
        Db::update('customers', ['code' => $code], 'id = :id', ['id' => $id]);
        self::$cacheMirip = null;
        Audit::log('customer_dibuat', 'customer', $id, null, $row + ['code' => $code]);
        return $id;
    }

    public static function update(int $id, array $data): void
    {
        $before = self::find($id);
        if (!$before) throw new RuntimeException('Customer tidak ditemukan.');
        $allowed = ['invoice_name','real_name','wa','recipient_wa','address','province','city','district','subdistrict','postal','notes','source','pin','active'];
        $row = [];
        foreach ($allowed as $f) if (array_key_exists($f, $data)) $row[$f] = $data[$f];
        if (isset($row['wa'])) $row['wa'] = Util::normPhone($row['wa']);
        if (isset($row['recipient_wa'])) $row['recipient_wa'] = trim((string)$row['recipient_wa']) === '' ? '' : Util::normPhone($row['recipient_wa']);
        if (isset($row['invoice_name'])) {
            $row['invoice_name'] = trim((string)$row['invoice_name']);
            if ($row['invoice_name'] === '') throw new InvalidArgumentException('Nama invoice tidak boleh kosong.');
            $newKey = Util::nameKey($row['invoice_name']);
            if ($newKey !== $before['name_norm']) {
                $bentrok = Db::first('SELECT id, invoice_name FROM customers WHERE name_norm = ? AND id <> ? AND (merged_into IS NULL OR merged_into = 0)', [$newKey, $id]);
                if ($bentrok) throw new RuntimeException('Nama "' . $row['invoice_name'] . '" sudah dipakai customer lain (' . $bentrok['invoice_name'] . '). Gunakan fitur Satukan Customer bila memang orang yang sama.');
                self::addAlias($id, $before['invoice_name'], 'nama');
            }
            $row['name_norm'] = $newKey;
        }
        $row['updated_at'] = Util::now();
        Db::update('customers', $row, 'id = :id', ['id' => $id]);
        try { PilihKirim::sinkronAlamat($id, $before); } catch (Throwable $e) {}
        Audit::log('customer_diubah', 'customer', $id, $before, self::find($id));
    }

    /**
     * Cari customer berdasarkan nama; buat baru bila belum ada.
     * @return array{0:array,1:bool} [customer, dibuat_baru]
     */
    public static function matchOrCreate(string $name, array $extra = []): array
    {
        $c = self::byNorm($name);
        if ($c) return [$c, false];
        $id = self::create(array_merge(['invoice_name' => trim($name)], $extra));
        return [self::find($id), true];
    }

    /** @var array|null daftar nama customer yang sudah dinormalisasi, dipakai ulang dalam satu permintaan */
    private static ?array $cacheMirip = null;

    public static function lupakanCache(): void { self::$cacheMirip = null; }

    /**
     * Saran kemungkinan duplikat (mirip, bukan identik). Tidak pernah menggabung otomatis.
     *
     * Dipanggil sekali per baris saat preview Tulis Cepat. Dulu setiap panggilan mengambil ulang
     * SELURUH tabel customer dari database dan menormalisasi semua nama lagi: 300 baris x 3.000
     * customer = 900 ribu perbandingan (bisa melewati batas waktu 30 detik di hosting).
     * Sekarang daftar diambil sekali, dan nama yang panjangnya jauh berbeda langsung dilewati
     * (mustahil mencapai kemiripan 82%).
     */
    public static function similar(string $name, int $excludeId = 0, int $limit = 8): array
    {
        $key = Util::nameKey($name);
        if ($key === '') return [];
        if (self::$cacheMirip === null) {
            self::$cacheMirip = [];
            foreach (Db::all('SELECT id, code, invoice_name, real_name, wa, name_norm FROM customers WHERE (merged_into IS NULL OR merged_into = 0)') as $r) {
                $r['_norm'] = Util::normName($r['invoice_name']);
                $r['_len']  = strlen($r['_norm']);
                self::$cacheMirip[] = $r;
            }
        }
        $norm = Util::normName($name);
        $len  = strlen($norm);
        $out = [];
        foreach (self::$cacheMirip as $r) {
            if ((int)$r['id'] === $excludeId) continue;
            if ($r['name_norm'] === $key) continue; // identik: sudah customer yang sama
            $maks = max($len, $r['_len']);
            if ($maks === 0 || min($len, $r['_len']) / $maks < 0.64) continue;
            $pct = Util::similarPctNorm($r['_norm'], $norm);
            if ($pct >= self::SIMILAR_THRESHOLD) {
                $r['similarity'] = $pct;
                $x = $r; unset($x['_norm'], $x['_len']);
                $out[] = $x;
            }
        }
        usort($out, fn($a, $b) => $b['similarity'] <=> $a['similarity']);
        return array_slice($out, 0, $limit);
    }

    public static function addAlias(int $customerId, string $alias, string $kind = 'bank'): void
    {
        $alias = trim($alias);
        if ($alias === '') return;
        $norm = Util::nameKey($alias);
        if ($norm === '') return;
        $ada = Db::first('SELECT id, hits FROM customer_aliases WHERE customer_id = ? AND alias_norm = ? AND kind = ?', [$customerId, $norm, $kind]);
        if ($ada) { Db::update('customer_aliases', ['hits' => (int)$ada['hits'] + 1], 'id = :id', ['id' => (int)$ada['id']]); return; }
        Db::insert('customer_aliases', [
            'customer_id' => $customerId, 'alias' => $alias, 'alias_norm' => $norm,
            'kind' => $kind, 'hits' => 1, 'created_at' => Util::now(),
        ]);
        Audit::log('alias_ditambah', 'customer', $customerId, null, ['alias' => $alias, 'kind' => $kind]);
    }

    public static function aliases(int $customerId, ?string $kind = null): array
    {
        $sql = 'SELECT * FROM customer_aliases WHERE customer_id = ?';
        $a = [$customerId];
        if ($kind) { $sql .= ' AND kind = ?'; $a[] = $kind; }
        return Db::all($sql . ' ORDER BY hits DESC, id DESC', $a);
    }

    /** Cari customer dari nama pengirim mutasi bank (alias). */
    public static function bySenderAlias(string $sender): ?array
    {
        $norm = Util::nameKey($sender);
        if ($norm === '') return null;
        $a = Db::first("SELECT customer_id FROM customer_aliases WHERE alias_norm = ? AND kind = 'bank' ORDER BY hits DESC LIMIT 1", [$norm]);
        if ($a) return self::resolve((int)$a['customer_id']);
        $c = Db::first('SELECT * FROM customers WHERE name_norm = ? AND (merged_into IS NULL OR merged_into = 0) LIMIT 1', [$norm]);
        return $c ?: null;
    }

    /**
     * Gabungkan customer $sourceId ke $targetId.
     * Seluruh order, invoice, pembayaran, alias, pengiriman, store credit ikut pindah.
     * $primary = pilihan data utama: ['invoice_name'=>'target|source', 'wa'=>..., 'address'=>...]
     */
    public static function merge(int $sourceId, int $targetId, array $primary = [], string $note = ''): array
    {
        if ($sourceId === $targetId) throw new InvalidArgumentException('Tidak bisa menggabungkan customer dengan dirinya sendiri.');
        $src = self::find($sourceId);
        $dst = self::find($targetId);
        if (!$src || !$dst) throw new RuntimeException('Customer tidak ditemukan.');
        if (!empty($dst['merged_into'])) throw new RuntimeException('Customer tujuan sudah pernah digabungkan ke customer lain.');

        // Invoice tujuan yang sudah final direvisi (bukan diubah diam-diam), sekali saja di akhir.
        return InvoiceRepo::tunda(fn() => Db::transaction(function () use ($src, $dst, $sourceId, $targetId, $primary, $note) {
            $ringkas = [
                'order'      => (int)Db::val('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [$sourceId], 0),
                'invoice'    => (int)Db::val('SELECT COUNT(*) FROM invoices WHERE customer_id = ?', [$sourceId], 0),
                'pembayaran' => (int)Db::val('SELECT COUNT(*) FROM payments WHERE customer_id = ?', [$sourceId], 0),
            ];

            // 1) Pindahkan order + invoice: invoice sumber pada periode yang sama digabung ke invoice tujuan
            $srcInvoices = Db::all('SELECT * FROM invoices WHERE customer_id = ?', [$sourceId]);
            $terpengaruh = [];
            foreach ($srcInvoices as $inv) {
                // Invoice sumber yang sudah dibatalkan/dihapus tidak perlu dipindah: kalau dipindah,
                // invoice tujuan yang kosong ikut "dihidupkan" hanya untuk menampung barang terhapus.
                if ($inv['status'] === 'batal') continue;
                // v1.7.10: pada trip yang sebenarnya, invoice tujuan = invoice customer tujuan di trip itu (apa pun periodenya)
                $tujuan = (int)$inv['trip_id'] > 0 ? InvoiceRepo::cariDiTrip($targetId, (int)$inv['trip_id']) : null;
                if (!$tujuan) $tujuan = Db::first('SELECT * FROM invoices WHERE customer_id = ? AND period_id = ? AND trip_id = ? AND status <> ?',
                    [$targetId, (int)$inv['period_id'], (int)$inv['trip_id'], 'batal']);
                if (!$tujuan) {
                    $tujuanId = InvoiceRepo::ensureForCustomer($targetId, (int)$inv['period_id'], (int)$inv['trip_id']);
                    $tujuan = Db::first('SELECT * FROM invoices WHERE id = ?', [$tujuanId]);
                }
                Db::run('UPDATE orders SET customer_id = ?, invoice_id = ? WHERE invoice_id = ?', [$targetId, (int)$tujuan['id'], (int)$inv['id']]);
                Db::run('UPDATE payments SET customer_id = ?, invoice_id = ? WHERE invoice_id = ?', [$targetId, (int)$tujuan['id'], (int)$inv['id']]);
                // v1.7.10: bukti bayar, CO Shopee, dan pengiriman draft milik invoice sumber ikut pindah (dulu tertinggal di invoice batal)
                Db::run('UPDATE payment_proofs SET invoice_id = ? WHERE invoice_id = ?', [(int)$tujuan['id'], (int)$inv['id']]);
                Db::run('UPDATE rs_orders SET customer_id = ?, invoice_id = ? WHERE invoice_id = ?', [$targetId, (int)$tujuan['id'], (int)$inv['id']]);   // v1.9.0: pesanan Ready Stock ikut pindah
                Db::run('UPDATE shopee_checkouts SET invoice_id = ? WHERE invoice_id = ?', [(int)$tujuan['id'], (int)$inv['id']]);
                InvoiceGabung::alihkanPengiriman((int)$inv['id'], (int)$tujuan['id']);
                // v1.7.8 (audit): biaya tambahan, diskon, dan saldo sebelumnya milik invoice sumber ikut dijumlahkan ke invoice
                // tujuan — dulu hilang diam-diam sehingga tagihan customer turun tanpa sepengetahuan admin.
                $tujuan = Db::first('SELECT * FROM invoices WHERE id = ?', [(int)$tujuan['id']]);
                $bawa = [];
                foreach (['extra_fee', 'discount', 'prev_balance'] as $kol) {
                    if (Util::idr($inv[$kol]) > 0) $bawa[$kol] = Util::idr($tujuan[$kol]) + Util::idr($inv[$kol]);
                }
                if (Util::idr($inv['extra_fee']) > 0 && trim((string)$inv['extra_note']) !== '' && strpos((string)$tujuan['extra_note'], (string)$inv['extra_note']) === false)
                    $bawa['extra_note'] = mb_substr(trim((string)$tujuan['extra_note'] . ' + ' . (string)$inv['extra_note'], ' +'), 0, 190);
                if (Util::idr($inv['discount']) > 0 && trim((string)$inv['discount_note']) !== '' && strpos((string)$tujuan['discount_note'], (string)$inv['discount_note']) === false)
                    $bawa['discount_note'] = mb_substr(trim((string)$tujuan['discount_note'] . ' + ' . (string)$inv['discount_note'], ' +'), 0, 190);
                if ($bawa) { $bawa['updated_at'] = Util::now(); Db::update('invoices', $bawa, 'id = :id', ['id' => (int)$tujuan['id']]); }
                Db::update('invoices', [
                    'status' => 'batal', 'cancelled_at' => Util::now(),
                    'item_total' => 0, 'total' => 0, 'paid' => 0, 'balance' => 0,
                    'notes' => trim((string)$inv['notes'] . ' [Digabung ke invoice ' . $tujuan['number'] . ' saat penggabungan customer]'),
                    'updated_at' => Util::now(),
                ], 'id = :id', ['id' => (int)$inv['id']]);
                $terpengaruh[(int)$tujuan['id']] = true;
                Voucher::tarik((int)$inv['id']); Referral::tarik((int)$inv['id']);
                Voucher::lepasDariInvoice((int)$inv['id']);   // v1.7.0: voucher yang menempel kembali jadi milik customer (ikut pindah di bawah)
                // v1.9.0: poin invoice sumber ditarik (invoice-nya kini batal); invoice tujuan membagikan poin lagi atas nilai gabungannya
                try { $lamaInv = Db::first('SELECT * FROM invoices WHERE id = ?', [(int)$inv['id']]); if ($lamaInv) Poin::selaraskan($lamaInv); } catch (Throwable $e) { @error_log('merge poin: ' . $e->getMessage()); }
            }

            // 2) Sisa data yang belum punya invoice
            Db::run('UPDATE orders SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE stok_lebih SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);   // v1.9.2: catatan stok lebih ikut pindah
            Db::run('UPDATE payments SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE bank_transactions SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE shipments SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE store_credits SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE customer_aliases SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE wa_log SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            // v1.7.0: voucher yang sudah diklaim ikut pindah (kecuali voucher yang sudah diklaim customer tujuan), referral ikut mengikuti
            Db::run('UPDATE voucher_claims SET customer_id = ? WHERE customer_id = ? AND voucher_id NOT IN (SELECT voucher_id FROM (SELECT voucher_id FROM voucher_claims WHERE customer_id = ?) t)', [$targetId, $sourceId, $targetId]);
            // v1.7.4: daftar penerima voucher khusus ikut pindah (kecuali yang sudah terdaftar di customer tujuan)
            Db::run('UPDATE voucher_penerima SET customer_id = ? WHERE customer_id = ? AND voucher_id NOT IN (SELECT voucher_id FROM (SELECT voucher_id FROM voucher_penerima WHERE customer_id = ?) t)', [$targetId, $sourceId, $targetId]);
            Db::run('DELETE FROM voucher_penerima WHERE customer_id = ?', [$sourceId]);
            // v1.7.7: ulasan & rekomendasi trip ikut pindah ke customer tujuan
            Db::run('UPDATE customer_reviews SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE trip_rekomendasi SET customer_id = ? WHERE customer_id = ?', [$targetId, $sourceId]);
            // v1.9.0: pesanan Ready Stock, peminat, poin (saldo + riwayat + penukaran), hadiah referral bertingkat
            foreach (['rs_orders', 'rs_peminat', 'poin_lot', 'poin_log', 'poin_tukar'] as $tbl) Db::run("UPDATE $tbl SET customer_id = ? WHERE customer_id = ?", [$targetId, $sourceId]);
            // per baris: kalau pasangan (tingkat, teman) sudah ada untuk tujuan, baris asal dibuang (hadiahnya sudah pernah cair) — bukan membatalkan seluruh pemindahan
            foreach (Db::all('SELECT id, tier_id, friend_id FROM referral_tier_cair WHERE friend_id = ?', [$sourceId]) as $x) {
                if ((int)Db::val('SELECT COUNT(*) FROM referral_tier_cair WHERE tier_id = ? AND friend_id = ?', [(int)$x['tier_id'], $targetId], 0) > 0) Db::run('DELETE FROM referral_tier_cair WHERE id = ?', [(int)$x['id']]);
                else Db::run('UPDATE referral_tier_cair SET friend_id = ? WHERE id = ?', [$targetId, (int)$x['id']]);
            }
            Db::run('UPDATE referral_tier_cair SET penerima_id = ? WHERE penerima_id = ?', [$targetId, $sourceId]);
            Db::run('UPDATE customers SET referred_by = ? WHERE referred_by = ? AND id <> ?', [$targetId, $sourceId, $targetId]);
            Db::run('UPDATE referral_rewards SET referrer_id = ? WHERE referrer_id = ?', [$targetId, $sourceId]);
            if ((int)Db::val('SELECT COUNT(*) FROM referral_rewards WHERE friend_id = ?', [$targetId], 0) === 0) Db::run('UPDATE referral_rewards SET friend_id = ? WHERE friend_id = ?', [$targetId, $sourceId]);
            if ((int)($dst['referred_by'] ?? 0) === 0 && (int)($src['referred_by'] ?? 0) > 0 && (int)$src['referred_by'] !== $targetId) {
                Db::update('customers', ['referred_by' => (int)$src['referred_by'], 'referred_at' => $src['referred_at'] ?? Util::now()], 'id = :id', ['id' => $targetId]);
            }

            // 3) Nama lama jadi alias supaya pencocokan berikutnya tetap mengenali
            self::addAlias($targetId, $src['invoice_name'], 'nama');

            // 4) Data utama sesuai pilihan admin
            $upd = ['updated_at' => Util::now()];
            foreach (['invoice_name','real_name','wa','recipient_wa','address','province','city','district','subdistrict','postal','notes','source'] as $f) {
                $pilih = $primary[$f] ?? 'target';
                $nilaiSrc = (string)($src[$f] ?? '');
                $nilaiDst = (string)($dst[$f] ?? '');
                if ($pilih === 'source' && $nilaiSrc !== '') $upd[$f] = $nilaiSrc;
                elseif ($nilaiDst === '' && $nilaiSrc !== '') $upd[$f] = $nilaiSrc; // isi yang kosong
            }
            if (isset($upd['invoice_name'])) $upd['name_norm'] = Util::nameKey($upd['invoice_name']);
            Db::update('customers', $upd, 'id = :id', ['id' => $targetId]);

            // 5) Tandai sumber sebagai tergabung (tidak dihapus, agar riwayat utuh)
            Db::update('customers', ['merged_into' => $targetId, 'active' => 0, 'name_norm' => 'MERGED' . $sourceId, 'updated_at' => Util::now()], 'id = :id', ['id' => $sourceId]);

            // 6) Hitung ulang invoice yang terpengaruh
            $alasanGabung = 'Penggabungan customer: ' . $src['invoice_name'] . ' digabung ke ' . $dst['invoice_name'];
            foreach (array_keys($terpengaruh) as $invId) InvoiceRepo::touchAfterChange((int)$invId, $alasanGabung);
            foreach (Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal'", [$targetId]) as $r) {
                if (!isset($terpengaruh[(int)$r['id']])) InvoiceRepo::recalc((int)$r['id']);
            }

            // v1.9.2: belanja sebelum memakai website ikut digabung; tingkat prioritas dihitung ulang untuk customer tujuan
            if ((float)($src['belanja_awal'] ?? 0) > 0) Db::run('UPDATE customers SET belanja_awal = COALESCE(belanja_awal, 0) + ? WHERE id = ?', [(float)$src['belanja_awal'], $targetId]);
            Db::run('UPDATE customers SET prio_rank = 0, prio_tier = ? WHERE id = ?', ['', $sourceId]);
            try { Prioritas::selaraskan($targetId); } catch (Throwable $e) { @error_log('Prioritas merge: ' . $e->getMessage()); }

            Audit::log('customer_digabung', 'customer', $targetId, $src, self::find($targetId),
                'Sumber ' . $src['code'] . ' (' . $src['invoice_name'] . ') digabung ke ' . $dst['code'] . '. ' .
                $ringkas['order'] . ' order, ' . $ringkas['invoice'] . ' invoice, ' . $ringkas['pembayaran'] . ' pembayaran dipindahkan. ' . $note);

            return $ringkas;
        }), 'Gabung customer');
    }

    /**
     * Daftar customer aktif untuk pilihan dropdown (pencocokan mutasi, catat pembayaran, filter laporan).
     * Dulu dropdown memakai search('', 300/500): hanya 300-500 nama pertama menurut abjad yang muncul,
     * sehingga customer di urutan belakang tidak bisa dipilih sama sekali begitu datanya banyak.
     */
    public static function pilihan(bool $onlyWithOrders = false, int $limit = 20000): array
    {
        return Db::all('SELECT c.id, c.code, c.invoice_name, c.wa, COALESCE(o.n, 0) AS order_count
                        FROM customers c
                        LEFT JOIN (SELECT customer_id, COUNT(*) AS n FROM orders WHERE deleted_at IS NULL GROUP BY customer_id) o
                               ON o.customer_id = c.id
                        WHERE (c.merged_into IS NULL OR c.merged_into = 0)' . ($onlyWithOrders ? ' AND o.n > 0' : '') . '
                        ORDER BY c.invoice_name ASC LIMIT ' . (int)$limit);
    }

    public static function search(string $q, int $limit = 25, bool $onlyWithOrders = false): array
    {
        $q = trim($q);
        $sql = 'SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.deleted_at IS NULL) AS order_count
                FROM customers c WHERE (c.merged_into IS NULL OR c.merged_into = 0)';
        $args = [];
        if ($q !== '') {
            $like  = '%' . mb_strtolower($q) . '%';
            $key   = '%' . Util::nameKey($q) . '%';
            $angka = preg_replace('/\D/', '', $q);
            $cond  = ['LOWER(c.invoice_name) LIKE ?', 'LOWER(c.real_name) LIKE ?', 'c.name_norm LIKE ?',
                      'LOWER(c.code) LIKE ?', 'c.id IN (SELECT customer_id FROM customer_aliases WHERE alias_norm LIKE ?)'];
            $args  = [$like, $like, $key, $like, $key];
            if (strlen($angka) >= 3) { $cond[] = 'c.wa LIKE ?'; $args[] = '%' . $angka . '%'; }
            $sql .= ' AND (' . implode(' OR ', $cond) . ')';
        }
        $sql .= ' ORDER BY c.invoice_name ASC LIMIT ' . (int)$limit;
        $rows = Db::all($sql, $args);
        if ($onlyWithOrders) $rows = array_values(array_filter($rows, fn($r) => (int)$r['order_count'] > 0));
        return $rows;
    }

    /** $tripId = null → semua trip (hanya untuk angka seumur hidup); angka ke-trip tidak bercampur dengan trip lain. */
    public static function stats(int $id, ?int $tripId = null): array
    {
        $to = $tripId === null ? '' : ' AND o.trip_id = ' . (int)$tripId; $ti = $tripId === null ? '' : ' AND trip_id = ' . (int)$tripId;
        $tp = $tripId === null ? '' : ' AND trip_id = ' . (int)$tripId;
        $aktif = "customer_id = ? AND status <> 'batal' AND deleted_at IS NULL" . $ti;
        return [
            'orders'    => (int)Db::val('SELECT COUNT(*) FROM orders o WHERE o.customer_id = ? AND o.deleted_at IS NULL' . $to, [$id], 0),
            'invoices'  => (int)Db::val("SELECT COUNT(*) FROM invoices WHERE $aktif", [$id], 0),
            // total, dibayar, dan sisa dihitung dari KUMPULAN INVOICE YANG SAMA (semua invoice aktif, termasuk yang masih berjalan)
            'total'     => (float)Db::val("SELECT COALESCE(SUM(total),0) FROM invoices WHERE $aktif", [$id], 0),
            'paid'      => (float)Db::val("SELECT COALESCE(SUM(paid),0) FROM invoices WHERE $aktif", [$id], 0),
            'balance'   => (float)Db::val("SELECT COALESCE(SUM(balance),0) FROM invoices WHERE $aktif AND balance > 0", [$id], 0),
            'belum_alokasi' => (float)Db::val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ? AND invoice_id IS NULL AND voided_at IS NULL' . $tp, [$id], 0),
            'credit'    => (float)Db::val("SELECT COALESCE(SUM(amount - used_amount),0) FROM store_credits WHERE customer_id = ? AND status = 'aktif'", [$id], 0),
        ];
    }
}
