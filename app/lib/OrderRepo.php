<?php
/** OrderRepo - pencatatan order (tulis cepat/bulk saat live & input langsung di profil customer). */
class OrderRepo
{
    public const STATUSES = ['belum_dicek', 'ada', 'kurang', 'kosong'];

    /**
     * v30 #14: URUTAN = URUTAN INPUT (urutan baris tersimpan; Tulis cepat = urutan baris atas ke bawah). Dipakai di invoice
     * (portal/admin/gambar/PDF/WA), daftar belanja, alokasi beli sebagian, packing, stok lebih, dll. Tetap terjaga saat diedit,
     * dipindah, digabung, atau dioper (baris pecahan oper memakai kolom urut = urutan baris asalnya).
     * Dulu memakai live_seq yang mulai dari 1 lagi di tiap periode, sehingga invoice lintas periode urutannya bisa salah.
     */
    public const URUT_SQL = 'COALESCE(NULLIF(urut,0), id), id';
    public static function urutSql(string $alias = 'o'): string { return 'COALESCE(NULLIF(' . $alias . '.urut,0), ' . $alias . '.id), ' . $alias . '.id'; }

    public static function find(int $id): ?array { return Db::first('SELECT * FROM orders WHERE id = ?', [$id]); }

    public static function nextLiveSeq(int $periodId): int
    {
        return (int)Db::val('SELECT COALESCE(MAX(live_seq),0) FROM orders WHERE period_id = ?', [$periodId], 0) + 1;
    }

    /** Tambah satu order. Otomatis masuk ke invoice aktif customer pada periodenya. */
    public static function add(int $customerId, array $d): int
    {
        // Simpan massal (commitBulk) sudah mencari customer/periode/invoice sekali dan memakainya ulang
        // untuk ribuan baris: kunci "_..." membuat add() melewati pencarian yang sama.
        $customer = $d['_customer'] ?? CustomerRepo::resolve($customerId);
        if (!$customer) throw new RuntimeException('Customer tidak ditemukan.');
        $customerId = (int)$customer['id'];

        $date   = $d['order_date'] ?? Util::today();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) $date = Util::today();
        $period = $d['_period'] ?? (!empty($d['period_id']) ? Periods::find((int)$d['period_id']) : Periods::ensureFor($date));
        $periodId = (int)($period['id'] ?? 0);
        // trip tidak disebut sama sekali → ikut invoice draft customer di periode itu, atau batch yang sedang berjalan
        // (dulu jatuh ke "tanpa trip" sehingga muncul invoice kedua tanpa batch)
        if (array_key_exists('trip_id', $d) && $d['trip_id'] !== null && $d['trip_id'] !== '') $tripId = (int)$d['trip_id'];
        else $tripId = empty($d['_invoice_id']) ? TripRepo::untukCustomer($customerId, $periodId) : 0;
        $invoiceId = !empty($d['_invoice_id']) ? (int)$d['_invoice_id'] : InvoiceRepo::ensureForCustomer($customerId, $periodId, $tripId);
        // Order dan invoice harus selalu berada di buku trip yang sama.
        if (!empty($d['_invoice_id'])) {
            $invoice = InvoiceRepo::find($invoiceId);
            if (!$invoice) throw new RuntimeException('Invoice tujuan order tidak ditemukan.');
            $tripInvoice = (int)$invoice['trip_id'];
            if (array_key_exists('trip_id', $d) && $d['trip_id'] !== null && $d['trip_id'] !== '' && $tripId !== $tripInvoice) {
                throw new InvalidArgumentException('Buku trip order harus sama dengan buku trip invoice.');
            }
            $tripId = $tripInvoice;
        }

        $qty   = max(1, (int)Util::parseNum($d['qty'] ?? 1));
        $price = Util::idr(Util::parseHarga($d['unit_price'] ?? 0));
        self::cekAngkaWajar($qty, $price, (string)($d['item_name'] ?? ''));
        $uid   = trim((string)($d['batch_uid'] ?? '')) ?: Util::uid('ORD');

        if (empty($d['_uid_baru']) && Db::val('SELECT COUNT(*) FROM orders WHERE batch_uid = ?', [$uid], 0)) {
            $ada = Db::first('SELECT id FROM orders WHERE batch_uid = ?', [$uid]);
            return (int)$ada['id']; // idempoten: baris yang sama tidak masuk dua kali
        }

        $id = Db::insert('orders', [
            'customer_id' => $customerId,
            'period_id'   => $periodId,
            'invoice_id'  => $invoiceId,
            'trip_id'     => $tripId,
            'item_name'   => trim((string)($d['item_name'] ?? '')),
            'photo'       => (string)($d['photo'] ?? ''),
            'qty'         => $qty,
            'unit_price'  => $price,
            'subtotal'    => Util::idr($qty * $price),
            'source'      => (string)($d['source'] ?? ''),
            'order_date'  => $date,
            'notes'       => (string)($d['notes'] ?? ''),
            'status'      => in_array((string)($d['status'] ?? ''), self::STATUSES, true) ? (string)$d['status'] : 'belum_dicek',
            'qty_available' => 0,
            'billed_qty'  => $qty,
            'takeout'     => 0,
            'live_seq'    => (int)($d['live_seq'] ?? self::nextLiveSeq($periodId)),
            'batch_uid'   => $uid,
            'created_by'  => Auth::username(),
            'created_at'  => Util::now(),
            'updated_at'  => Util::now(),
        ]);
        InvoiceRepo::touchAfterChange($invoiceId, 'Penambahan barang: ' . ($d['item_name'] ?? ''));
        if (empty($d['_tanpa_audit'])) Audit::log('order_dibuat', 'order', $id, null, ['customer_id' => $customerId, 'item' => $d['item_name'] ?? '', 'qty' => $qty, 'harga' => $price]);
        return $id;
    }

    /** Tolak angka yang pasti salah ketik: harga minus, jumlah/harga yang tak masuk akal (dulu bisa membuat halaman error 500). */
    private static function cekAngkaWajar(int $qty, float $harga, string $nama): void
    {
        $label = $nama !== '' ? ' (' . $nama . ')' : '';
        if ($harga < 0) throw new InvalidArgumentException('Harga tidak boleh minus' . $label . '. Untuk potongan, pakai kolom Diskon di invoice.');
        if ($qty > 100000) throw new InvalidArgumentException('Jumlah terlalu besar' . $label . ' (maksimal 100.000). Periksa apakah titik/koma-nya salah ketik.');
        if ($harga > 1000000000) throw new InvalidArgumentException('Harga terlalu besar' . $label . ' (maksimal Rp1.000.000.000). Periksa salah ketik.');
        if ($qty * $harga > 9000000000) throw new InvalidArgumentException('Subtotal terlalu besar' . $label . '. Periksa jumlah dan harganya.');
    }

    public static function update(int $id, array $d): void
    {
        $before = self::find($id);
        if (!$before) throw new RuntimeException('Order tidak ditemukan.');
        $row = [];
        if (!empty($before['rs'])) {
            // v1.9.0: barang Ready Stock terikat ke stok & harga etalase — jumlah/harga tidak diubah di sini
            if ((array_key_exists('qty', $d) && (int)Util::parseNum($d['qty']) !== (int)$before['qty'])
                || (array_key_exists('unit_price', $d) && abs(Util::idr(Util::parseHarga($d['unit_price'])) - (float)$before['unit_price']) > 0.5)) {
                throw new RuntimeException('Barang Ready Stock tidak bisa diubah jumlah/harganya dari sini (stok & harga etalase ikut terikat). Hapus barisnya lalu buat pesanan baru, atau atur lewat menu Ready Stock.');
            }
            unset($d['qty'], $d['unit_price'], $d['item_name']);
        }
        foreach (['item_name','photo','source','notes'] as $f) if (array_key_exists($f, $d)) $row[$f] = (string)$d[$f];
        if (array_key_exists('qty', $d)) {
            // v1.7.13: jumlah 0 tidak lagi diam-diam jadi 1. Barang yang tidak ada ditandai lewat tidakTersedia().
            if ((int)Util::parseNum($d['qty']) < 1) throw new InvalidArgumentException('Jumlah minimal 1 pcs. Untuk barang yang tidak ada, pakai tombol "Tidak ada" di Daftar belanja (atau isi 0 di Edit cepat).');
            $row['qty'] = (int)Util::parseNum($d['qty']);
        }
        if (array_key_exists('unit_price', $d)) $row['unit_price'] = Util::idr(Util::parseHarga($d['unit_price']));
        if (isset($row['qty']) || isset($row['unit_price'])) self::cekAngkaWajar((int)($row['qty'] ?? $before['qty']), (float)($row['unit_price'] ?? $before['unit_price']), (string)($row['item_name'] ?? $before['item_name']));
        // Qty diturunkan setelah barang diperiksa: jumlah tersedia tidak boleh melebihi qty baru,
        // kalau tidak invoice tetap menagih jumlah lama (mis. "kurang" 4 dari 5, lalu qty diubah jadi 2).
        if (isset($row['qty'])) {
            if ((string)$before['status'] === 'ada') $row['qty_available'] = $row['qty'];
            elseif ((int)$before['qty_available'] > $row['qty']) $row['qty_available'] = $row['qty'];
        }
        if (array_key_exists('order_date', $d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['order_date'])) $row['order_date'] = $d['order_date'];
        if (!$row) return;
        $row['updated_at'] = Util::now();
        // v1.7.11: jumlah pcs yang sudah dibeli harus pasti tercatat SEBELUM qty berubah (data sangat lama bisa kosong)
        if (isset($row['qty']) && !empty($before['bought_at']) && $before['bought_qty'] === null) $row['bought_qty'] = (int)$before['qty'];
        Db::update('orders', $row, 'id = :id', ['id' => $id]);
        InvoiceRepo::touchAfterChange((int)$before['invoice_id'], 'Perubahan barang: ' . $before['item_name']);
        Audit::log('order_diubah', 'order', $id, $before, self::find($id));
        if (isset($row['qty'])) {
            StokLebih::sinkron($id, (string)($d['_alasan'] ?? ''));
            if ((int)$row['qty'] !== (int)$before['qty']) BelanjaLog::catat(self::find($id) ?: $before, 'qty', (int)$before['qty'], (int)$row['qty'], (string)($d['_alasan'] ?? ''));
        }
    }

    /**
     * v1.7.13: tandai barang TIDAK TERSEDIA (tidak ada di toko / kuota habis) — dari Daftar belanja saat masih di negara tujuan.
     * Tagihan turun otomatis (sama seperti barang "tidak ditagih"), jumlah pesanan asli customer tetap tersimpan sehingga bisa
     * dikembalikan. v1.9.2: kalau barangnya sempat dicentang "sudah dibeli", centangnya TIDAK dihapus — jumlah itu masuk Stok lebih
     * untuk dicek admin (simpan / jual, atau "Salah centang" bila memang keliru), sehingga tidak ada barang terbeli yang lenyap dari catatan.
     * Hanya untuk barang yang belum dicek di Packing; keputusan sesudah barang tiba di Indonesia tetap di halaman Packing.
     */
    public static function tidakTersedia(int $id, string $alasan): array
    {
        $cek = self::find($id);
        if ($cek && !empty($cek['rs'])) throw new RuntimeException('Barang Ready Stock diambil dari stok sendiri, bukan titipan. Untuk membatalkannya hapus barisnya (stok otomatis kembali).');
        $o = self::find($id);
        if (!$o || !empty($o['deleted_at'])) throw new RuntimeException('Barang tidak ditemukan.');
        $alasan = trim(preg_replace('/\s+/u', ' ', $alasan));
        if ($alasan === '') throw new InvalidArgumentException('Tulis alasannya (mis. habis di toko, kuota dibatasi).');
        if (!empty($o['tidak_ada'])) throw new RuntimeException('Barang ini sudah ditandai tidak tersedia.');
        if ((string)$o['status'] !== 'belum_dicek') throw new RuntimeException('Barang ini sudah dicek di Packing (' . Util::statusLabel((string)$o['status']) . '). Ubah statusnya di halaman Packing.');
        $dicentang = !empty($o['bought_at']);
        Db::transaction(function () use ($id, $o, $alasan, $dicentang) {
            $t = Util::now();
            Db::update('orders', [
                'tidak_ada' => 1, 'tidak_ada_at' => $t, 'tidak_ada_by' => Auth::username(),
                'status' => 'kosong', 'qty_available' => 0, 'billed_qty' => 0, 'subtotal' => 0, 'takeout' => 1,
                'takeout_reason' => 'Tidak tersedia: ' . mb_substr($alasan, 0, 180),
                // v1.9.2: centang dibeli TIDAK dihapus — jumlah terbelinya dicek di Stok lebih (simpan/jual, atau "Salah centang")
                'bought_qty' => $dicentang ? ($o['bought_qty'] !== null ? (int)$o['bought_qty'] : (int)$o['qty']) : null,
                'checked_at' => $t, 'checked_by' => Auth::username(), 'updated_at' => $t,
            ], 'id = :id', ['id' => $id]);
        });
        InvoiceRepo::touchAfterChange((int)$o['invoice_id'], 'Barang tidak tersedia: ' . $o['item_name'] . ' (' . $alasan . ')');
        Audit::log('order_tidak_tersedia', 'order', $id, $o, self::find($id), $alasan . ($dicentang ? ' · sempat dicentang dibeli (oleh ' . ($o['bought_by'] ?: '?') . ') — dicek di Stok lebih' : ''));
        BelanjaLog::catat($o, 'tidak_ada', (int)$o['qty'], 0, $alasan . ($dicentang ? ' · sempat dicentang dibeli oleh ' . ($o['bought_by'] ?: '?') . ' — dicek di Stok lebih' : ''));
        StokLebih::sinkron($id, $dicentang ? 'Sempat dicentang dibeli lalu ditandai tidak tersedia (' . $alasan . '). Pastikan fisiknya: kalau memang terbeli simpan / jual, kalau salah centang pilih Salah centang.' : '');
        $inv = InvoiceRepo::find((int)$o['invoice_id']);
        return ['order' => self::find($id), 'invoice' => $inv, 'overpay' => $inv ? max(0, (float)$inv['paid'] - (float)$inv['total']) : 0, 'centang_dihapus' => $dicentang];
    }

    /** Kebalikan tidakTersedia(): ternyata barangnya ada. Kembali ke jumlah pesanan asli dan ditagih lagi. */
    public static function pulihTidakTersedia(int $id): array
    {
        $o = self::find($id);
        if (!$o || !empty($o['deleted_at'])) throw new RuntimeException('Barang tidak ditemukan.');
        if (empty($o['tidak_ada'])) throw new RuntimeException('Barang ini tidak berstatus tidak tersedia.');
        $qty = max(1, (int)$o['qty']);
        Db::update('orders', [
            'tidak_ada' => 0, 'tidak_ada_at' => null, 'tidak_ada_by' => null,
            'status' => 'belum_dicek', 'qty_available' => 0, 'billed_qty' => $qty, 'takeout' => 0, 'takeout_reason' => '',
            'subtotal' => Util::idr($qty * (float)$o['unit_price']), 'checked_at' => null, 'checked_by' => null, 'updated_at' => Util::now(),
        ], 'id = :id', ['id' => $id]);
        InvoiceRepo::touchAfterChange((int)$o['invoice_id'], 'Barang tersedia lagi: ' . $o['item_name']);
        Audit::log('order_tersedia_lagi', 'order', $id, $o, self::find($id), 'Dikembalikan dari tidak tersedia');
        BelanjaLog::catat($o, 'ada_lagi', 0, $qty);
        StokLebih::sinkron($id);
        $inv = InvoiceRepo::find((int)$o['invoice_id']);
        return ['order' => self::find($id), 'invoice' => $inv];
    }

    /** Isian jumlah yang berarti NOL ("0", " 0 ", "00") — bukan kosong dan bukan angka lain. */
    public static function isiNol($v): bool
    {
        $t = trim((string)$v);
        $digit = preg_replace('/\D/', '', $t);
        return $t !== '' && $digit !== '' && (int)$digit === 0 && (int)Util::parseNum($t) === 0;
    }

    public static function softDelete(int $id, string $reason = ''): void
    {
        $o = self::find($id);
        if (!$o) return;
        if (!empty($o['bought_at']) && $o['bought_qty'] === null) Db::update('orders', ['bought_qty' => (int)$o['qty']], 'id = :id', ['id' => $id]);
        Db::update('orders', ['deleted_at' => Util::now(), 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        InvoiceRepo::touchAfterChange((int)$o['invoice_id'], 'Barang dihapus: ' . $o['item_name'] . ($reason ? ' (' . $reason . ')' : ''));
        if (!empty($o['rs']) && empty($o['deleted_at'])) ReadyStock::barisDihapus($o, $reason);   // v1.9.0: stok Ready Stock kembali
        Audit::log('order_dihapus', 'order', $id, $o, null, $reason);
        BelanjaLog::catat($o, 'hapus', (int)$o['qty'], 0, $reason);
        StokLebih::sinkron($id, $reason);
    }

    /**
     * Pindahkan satu order ke customer lain berdasarkan NAMA.
     *
     * Dipakai oleh "edit cepat" di daftar order: kadang nama customer salah ketik
     * atau tertukar saat live. Nama yang sudah ada akan dipakai ulang (tidak membuat
     * customer kembar); nama yang benar-benar baru otomatis dibuatkan customer baru.
     * Invoice lama dan invoice tujuan sama-sama dihitung ulang supaya totalnya benar.
     */
    public static function pindahCustomer(int $orderId, string $nama): array
    {
        $o = self::find($orderId);
        if (!$o) throw new RuntimeException('Order tidak ditemukan.');
        if (!empty($o['rs'])) throw new RuntimeException('Barang Ready Stock terikat ke pesanan customernya dan tidak bisa dipindah ke customer lain.');
        $nama = trim(preg_replace('/\s+/', ' ', $nama));
        if ($nama === '') throw new InvalidArgumentException('Nama customer tidak boleh kosong.');

        [$tujuan, $customerBaru] = CustomerRepo::matchOrCreate($nama);
        $cidBaru = (int)$tujuan['id'];
        $cidLama = (int)$o['customer_id'];
        if ($cidBaru === $cidLama) return ['pindah' => false, 'customer' => $tujuan, 'baru' => false];

        $invLama = (int)$o['invoice_id'];
        $invBaru = InvoiceRepo::ensureForCustomer($cidBaru, (int)$o['period_id'], (int)$o['trip_id']);
        Db::update('orders', [
            'customer_id' => $cidBaru, 'invoice_id' => $invBaru, 'updated_at' => Util::now(),
        ], 'id = :id', ['id' => $orderId]);

        StokLebih::pindahCustomer([$orderId], $cidBaru);   // v1.9.2: catatan stok lebih ikut ke customer tujuan
        if ($invLama && $invLama !== $invBaru) InvoiceRepo::touchAfterChange($invLama, 'Barang dipindah ke customer lain: ' . $o['item_name']);
        InvoiceRepo::touchAfterChange($invBaru, 'Barang dipindah dari customer lain: ' . $o['item_name']);
        Audit::log('order_pindah_customer', 'order', $orderId, $o, self::find($orderId),
            'Dipindah ke ' . $tujuan['invoice_name']);
        return ['pindah' => true, 'customer' => $tujuan, 'baru' => $customerBaru];
    }

    /**
     * Hapus beberapa order sekaligus (hapus massal di daftar order).
     * Tetap memakai softDelete supaya data bisa dipulihkan dan invoice ikut dihitung ulang.
     */
    public static function hapusBanyak(array $ids, string $reason = ''): int
    {
        // Invoice yang terkena dihitung ulang / direvisi SEKALI di akhir, bukan sekali per baris.
        return InvoiceRepo::tunda(function () use ($ids, $reason) {
            $n = 0;
            foreach ($ids as $id) {
                $id = (int)$id;
                if ($id <= 0) continue;
                try { self::softDelete($id, $reason); $n++; } catch (Throwable $e) { /* lewati baris bermasalah */ }
            }
            return $n;
        });
    }

    /**
     * Ubah status pemeriksaan banyak barang sekaligus (mis. "Tandai semua Ada" di Packing).
     * Invoice final yang terkena hanya direvisi satu kali, bukan satu kali per barang.
     */
    public static function tandaiBanyak(array $ids, string $status, ?int $qtyAvailable = null): int
    {
        return InvoiceRepo::tunda(function () use ($ids, $status, $qtyAvailable) {
            $n = 0;
            foreach ($ids as $id) {
                try { self::setCheckStatus((int)$id, $status, $qtyAvailable); $n++; } catch (Throwable $e) { /* lewati */ }
            }
            return $n;
        });
    }

    public static function restore(int $id): void
    {
        $o = self::find($id);
        if (!$o) return;
        if (!empty($o['rs']) && !empty($o['deleted_at'])) ReadyStock::pulihkanBaris($o);   // v1.9.0: gagal bila stok tidak cukup
        // v1.9.3: invoice asalnya sudah dibatalkan / dihapus → barang dipulihkan ke invoice AKTIF customer yang sama (trip & periode sama),
        // kalau tidak barangnya "hidup" tetapi tidak ditagih di invoice mana pun (nilai hilang tanpa sebab).
        $invId = (int)$o['invoice_id'];
        $asal = InvoiceRepo::find($invId);
        if (!$asal || (string)$asal['status'] === 'batal' || !empty($asal['deleted_at'])) {
            $invId = InvoiceRepo::ensureForCustomer((int)$o['customer_id'], (int)$o['period_id'], (int)$o['trip_id']);
        }
        Db::update('orders', ['deleted_at' => null, 'invoice_id' => $invId, 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        InvoiceRepo::touchAfterChange($invId, 'Barang dipulihkan: ' . $o['item_name']);
        Audit::log('order_dipulihkan', 'order', $id, null, $o);
        StokLebih::sinkron($id);
    }

    /* ================= TULIS CEPAT / BULK ================= */

    public static function parseBulk(string $text): array
    {
        return self::parseBulkMeta($text)['rows'];
    }

    /**
     * Sama seperti parseBulk(), plus keterangan cara teks dibaca (meta): apakah ada baris judul,
     * kolom apa yang dikenali, baris yang sengaja dilewati. Dipakai halaman preview.
     * @return array{rows:array,meta:array}
     */
    public static function parseBulkMeta(string $text): array
    {
        $text = BulkParser::bersihTeks($text);
        $baris = array_values(array_filter(explode("\n", $text), fn($l) => trim($l) !== ''));
        $adaTab = count(array_filter($baris, fn($l) => str_contains($l, "\t")));
        // salinan dari Sheets/Excel: mayoritas baris bertab → baca sebagai tabel (tanda kutip, sel kosong, judul kolom)
        if ($adaTab > 0 && $adaTab * 4 >= count($baris) * 3) return BulkParser::baca($text);

        $rows = [];
        $lineNo = 0;
        foreach (preg_split("/\n/", trim($text, "\n")) as $raw) {
            $lineNo++;
            if (trim($raw) === '') continue;
            $line = trim($raw);
            $lower = mb_strtolower($line);
            if ($lineNo === 1 && (str_starts_with($lower, 'nama') || str_starts_with($lower, 'customer')) && (str_contains($lower, 'barang') || str_contains($lower, 'item'))) continue;

            // 1. pemisah tegas
            $cols = null;
            $tegas = false;
            foreach (["\t", '|', ';'] as $sep) {
                if (str_contains($raw, $sep)) { $cols = array_map('trim', explode($sep, rtrim($raw, "\n"))); $tegas = true; break; }
            }
            if ($cols === null && substr_count($line, ',') >= 2) { $cols = array_map('trim', Util::csvLine($line)); $tegas = true; }
            // 2. rata kolom pakai spasi ganda (hasil ketik rapi di Notes)
            if ($cols === null && preg_match('/\s{2,}/', $line)) $cols = array_map('trim', preg_split('/\s{2,}/', $line));
            if ($cols !== null) {
                // pemisah tegas: sel kosong DIPERTAHANKAN supaya kolom tidak bergeser. Hanya sel kosong di ujung yang dibuang.
                if ($tegas) { while ($cols && end($cols) === '') array_pop($cols); }
                else $cols = array_values(array_filter($cols, fn($x) => $x !== ''));
            }

            if ($cols !== null && count($cols) >= 2) {
                $r = BulkParser::dariSel($cols, null, true, $lineNo, '', $line);
                if ($r !== null) $rows[] = self::normalizeRow($r, $line);
                continue;
            }

            // 3. bentuk bebas: NAMA - BARANG x2 @140.000
            if (preg_match('/^(.+?)\s*[-–:]\s*(.+)$/u', $line, $m)) {
                [$barang, $harga, $qty] = self::pisahAngka($m[2]);
                $rows[] = self::normalizeRow(['nama' => $m[1], 'barang' => $barang, 'harga' => $harga, 'qty' => $qty, 'baris_asal' => $lineNo], $line);
                continue;
            }

            // 4. hanya spasi biasa: kata pertama = nama customer, sisanya order
            $tok = preg_split('/\s+/', $line);
            if (count($tok) >= 2) {
                $nama = array_shift($tok);
                [$barang, $harga, $qty] = self::pisahAngka(implode(' ', $tok));
                $rows[] = self::normalizeRow(['nama' => $nama, 'barang' => $barang, 'harga' => $harga, 'qty' => $qty, 'baris_asal' => $lineNo], $line);
                continue;
            }

            $rows[] = self::normalizeRow(['nama' => $line, 'barang' => '', 'qty' => 1, 'harga' => 0, 'baris_asal' => $lineNo], $line);
        }
        return ['rows' => $rows, 'meta' => ['mode' => 'teks', 'judul' => false, 'kolom' => [], 'abaikan' => [], 'dilewati' => [], 'baris_baca' => count($rows)]];
    }

    /**
     * Pisahkan teks jadi [nama barang, harga satuan, qty].
     * Mengerti penanda "x2" dan "@140.000", serta angka polos di akhir kalimat.
     */
    public static function pisahAngka(string $teks): array
    {
        $teks = trim($teks);
        // "Rp1.250.000" / "Rp 1.250.000" → "1.250.000"; "2,5 jt" / "15 rb" → "2,5jt" / "15rb"
        $teks = preg_replace('/(?<![\p{L}])rp\.?\s*(?=\d)/iu', '', $teks);
        $teks = preg_replace('/(\d)\s+(k|rb|ribu|jt|juta)(?![\p{L}])/iu', '$1$2', $teks);
        $harga = 0.0; $qty = 0;

        if (preg_match('/@\s*(\d[\d.,]*\s*(?:k|rb|ribu|jt|juta)?)(?=\s|$)/iu', $teks, $m)) {
            $harga = Util::parseHarga($m[1]);
            $teks = trim(str_replace($m[0], '', $teks));
        }
        if (preg_match('/(?:^|\s)x\s*(\d{1,4})(?=\s|$)/iu', $teks, $m)) {
            $qty = (int)$m[1];
            $teks = trim(str_replace($m[0], ' ', $teks));
        }

        // kupas maksimal dua angka polos di ujung kanan
        $tok = $teks === '' ? [] : preg_split('/\s+/', $teks);
        $angka = [];
        while ($tok && count($angka) < 2) {
            $akhir = end($tok);
            if (!Util::isNominal((string)$akhir)) break;
            array_unshift($angka, Util::parseHarga((string)array_pop($tok)));
        }
        $teks = trim(implode(' ', $tok));

        if ($angka) {
            $angka = array_values(array_filter($angka, fn($x) => $x > 0));
        }
        if (count($angka) >= 2) {
            // yang besar = harga satuan, yang kecil = jumlah barang
            $besar = max($angka); $kecil = min($angka);
            if ($harga <= 0) $harga = $besar;
            if ($qty <= 0)   $qty = (int)$kecil;
        } elseif (count($angka) === 1) {
            if ($harga <= 0) $harga = $angka[0];
            elseif ($qty <= 0) $qty = (int)$angka[0];
        }

        if ($qty <= 0) $qty = 1;
        if ($qty > 9999) $qty = 1;
        return [$teks, $harga, $qty];
    }

    /**
     * Ambil baris order dari mode isian tabel (versi Excel / Excel + Foto).
     * Baris yang benar-benar kosong dilewati, jadi tabel boleh disiapkan lebih panjang dari isinya.
     */
    public static function rowsFromGrid(array $post): array
    {
        // isian tabel dikemas browser jadi satu field JSON (lihat app.js) supaya tidak terpotong batas hosting
        if (!empty($post['g_json'])) {
            $data = json_decode((string)$post['g_json'], true);
            if (is_array($data)) {
                $post = [];
                foreach (array_values($data) as $i => $r) {
                    foreach (['nama', 'barang', 'harga', 'qty', 'sumber', 'catatan', 'foto'] as $k) {
                        $post['g_' . $k][$i] = (string)(((array)$r)[$k] ?? '');
                    }
                }
            }
        }
        $nama = (array)($post['g_nama'] ?? []);
        $rows = []; $prev = ''; $pertama = true;
        foreach ($nama as $i => $n) {
            $sel = [(string)$n, (string)($post['g_barang'][$i] ?? ''), (string)($post['g_harga'][$i] ?? ''),
                    (string)($post['g_qty'][$i] ?? ''), (string)($post['g_sumber'][$i] ?? ''), (string)($post['g_catatan'][$i] ?? '')];
            $foto = trim((string)($post['g_foto'][$i] ?? ''));
            if ($foto !== '' && !preg_match('~^uploads/items/[A-Za-z0-9._-]+$~', $foto)) $foto = '';
            if (!array_filter($sel, fn($x) => trim($x) !== '')) continue;
            // baris judul ikut tertempel dari Sheets → dilewati
            if ($pertama && BulkParser::barisJudul($sel)) { $pertama = false; continue; }
            $pertama = false;
            $r = BulkParser::dariSel($sel, null, true, (int)$i + 1, $prev, implode(' | ', array_filter($sel, fn($x) => $x !== '')));
            if ($r === null) continue;
            if ($r['nama'] !== '') $prev = $r['nama'];
            $r['foto'] = $foto;
            $rows[] = self::normalizeRow($r, $r['raw']);
        }
        return $rows;
    }

    private static function normalizeRow(array $r, string $raw): array
    {
        $qty = (int)Util::parseNum($r['qty'] ?? 1);
        $foto = trim((string)($r['foto'] ?? ''));
        if ($foto !== '' && !preg_match('~^uploads/items/[A-Za-z0-9._-]+$~', $foto)) $foto = '';
        return [
            'nama'    => trim((string)($r['nama'] ?? '')),
            'barang'  => trim((string)($r['barang'] ?? '')),
            'qty'     => $qty > 0 ? $qty : 1,
            'harga'   => Util::idr(Util::parseHarga($r['harga'] ?? 0)),
            'sumber'  => trim((string)($r['sumber'] ?? '')),
            'catatan' => trim((string)($r['catatan'] ?? '')),
            'foto'    => $foto,
            'raw'     => $raw,
            // keterangan dari pembaca tempelan (lihat BulkParser)
            'baris_asal'  => (int)($r['baris_asal'] ?? 0),
            'total_sheet' => $r['total_sheet'] ?? null,
            'cek'         => (array)($r['cek'] ?? []),
            'info'        => (array)($r['info'] ?? []),
            'nama_saran'  => $r['nama_saran'] ?? null,
        ];
    }

    /** Preview pencocokan sebelum disimpan: customer lama / baru / mirip. */
    public static function previewBulk(array $rows): array
    {
        $out = []; $i = 0; $barisBaru = []; $cache = []; $terbaru = []; // nama baru yang muncul di batch ini
        @set_time_limit(120);
        foreach ($rows as $r) {
            $i++;
            $issues = [];
            $customer = null; $mirip = [];
            if ($r['nama'] === '')   $issues[] = 'Nama customer kosong.';
            if ($r['barang'] === '') $issues[] = 'Nama barang kosong.';
            if ($r['qty'] <= 0)      $issues[] = 'Jumlah harus lebih dari nol.';
            // Harga 0 bisa disengaja (hadiah/gratis) atau lupa diisi → bukan blokir, tetapi wajib dilihat admin (tanda "cek").
            $cekBaris = (array)($r['cek'] ?? []);
            if ($r['harga'] <= 0 && $r['barang'] !== '') $cekBaris[] = 'Harga 0 — gratis atau belum diisi? Order ini akan tersimpan dengan harga Rp 0.';
            // Bukan kesalahan, tapi sering salah baca: ukuran sepatu/nomor seri terbaca sebagai qty,
            // atau harga ditulis tanpa ribuan ("140" maksudnya 140 ribu).
            $warn = (array)($r['info'] ?? []); $dobel = false;
            if ($r['qty'] >= 10)                      $warn[] = 'Qty ' . $r['qty'] . ' cukup besar — pastikan bukan ukuran/nomor barang.';
            if ($r['harga'] > 0 && $r['harga'] < 1000) $warn[] = 'Harga di bawah Rp 1.000 — maksudnya ' . Util::rp($r['harga'] * 1000) . '?';
            $key = Util::nameKey($r['nama']);
            if ($r['nama'] !== '') {
                // hasil per nama disimpan: nama yang sama di ribuan baris cukup dicari sekali
                if (!array_key_exists($key, $cache)) {
                    $c = CustomerRepo::byNorm($r['nama']);
                    // pencarian nama mirip hanya perlu untuk nama yang BELUM terdaftar persis (lebih cepat untuk data besar)
                    $cache[$key] = [$c, $c ? [] : CustomerRepo::similar($r['nama'], 0, 3)];
                }
                [$customer, $mirip] = $cache[$key];
            }
            // cegah tempel ganda: barang yang sama persis sudah tercatat untuk customer ini dalam 7 hari terakhir
            if ($customer && $r['barang'] !== '') {
                $cid = (int)$customer['id'];
                if (!isset($terbaru[$cid])) {
                    $terbaru[$cid] = [];
                    foreach (Db::all('SELECT item_name, qty, unit_price, order_date FROM orders WHERE customer_id = ? AND deleted_at IS NULL AND order_date >= ?',
                                     [$cid, Util::addDays(Util::today(), -7)]) as $x) {
                        $terbaru[$cid][mb_strtolower(trim($x['item_name'])) . '|' . (int)$x['qty'] . '|' . (int)round((float)$x['unit_price'])] = $x['order_date'];
                    }
                    $tkAktif = TripKerja::id();
                    $sisaLama = (float)Db::val("SELECT COALESCE(SUM(balance),0) FROM invoices WHERE customer_id = ? AND trip_id <> ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5", [$cid, $tkAktif], 0);
                    $terbaru[$cid]['_sisa_lama'] = $sisaLama;
                }
                if (($terbaru[$cid]['_sisa_lama'] ?? 0) > 0.5) {
                    $warn[] = '⚠️ PERHATIAN: Customer ini masih memiliki tanggungan belum lunas ' . Util::rp($terbaru[$cid]['_sisa_lama']) . ' di trip sebelumnya (otomatis ditarik ke Tagihan Sebelumnya begitu order disimpan).';
                }
                $sidik = mb_strtolower(trim($r['barang'])) . '|' . (int)$r['qty'] . '|' . (int)round((float)$r['harga']);
                if (isset($terbaru[$cid][$sidik])) { $dobel = true; $warn[] = 'Kemungkinan DOBEL: barang, qty, dan harga yang sama sudah tercatat untuk customer ini tanggal ' . Util::fmtDate($terbaru[$cid][$sidik]) . '.'; }
            }
            if ($customer)                 $aksi = 'Masuk ke customer lama (' . $customer['code'] . ')';
            elseif (isset($barisBaru[$key])) $aksi = 'Digabung dengan baris #' . $barisBaru[$key] . ' (nama identik)';
            else { $aksi = 'Buat customer baru'; $barisBaru[$key] = $i; }
            $out[] = [
                'no' => $i, 'row' => $r,
                'customer' => $customer,
                'aksi' => $aksi,
                'gabung_baris' => $barisBaru[$key] ?? null,
                'mirip' => $mirip,
                'issues' => $issues,
                'warnings' => $warn,
                'ok' => empty($issues),
                // dari pembaca tempelan: hal serius (cek) wajib dilihat admin; info = keterangan ringan
                'cek' => $cekBaris,
                'dobel' => $dobel,
                'nama_saran' => $r['nama_saran'] ?? null,
            ];
        }
        return $out;
    }

    /** Baris order dari JSON yang dikemas browser (satu field untuk seluruh tabel / satu potongan). */
    public static function rowsFromJson(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) throw new RuntimeException('Data order tidak terbaca. Silakan ulangi dari langkah preview.');
        $rows = [];
        foreach (array_values($data) as $r) {
            $r = (array)$r;
            $foto = trim((string)($r['foto'] ?? ''));
            if ($foto !== '' && !preg_match('~^uploads/items/[A-Za-z0-9._-]+$~', $foto)) $foto = '';
            $rows[] = [
                'nama' => (string)($r['nama'] ?? ''), 'barang' => (string)($r['barang'] ?? ''),
                'qty' => $r['qty'] ?? 1, 'harga' => $r['harga'] ?? 0,
                'sumber' => (string)($r['sumber'] ?? ''), 'catatan' => (string)($r['catatan'] ?? ''),
                'foto' => $foto,
                'skip' => !empty($r['skip']), 'force_new' => !empty($r['force_new']),
                'customer_id' => (int)($r['customer_id'] ?? 0),
                'nama_asal' => trim((string)($r['nama_asal'] ?? '')),   // v1.7.10: nama yang diketik sebelum "Gabungkan" ke customer lama
            ];
        }
        return $rows;
    }

    public static function rowsFromPost(array $post): array
    {
        $n = (int)($post['jumlah'] ?? 0);
        if (isset($post['rows_json']) && $post['rows_json'] !== '') {
            $rows = self::rowsFromJson((string)$post['rows_json']);
            if ($n && count($rows) !== $n) {
                throw new RuntimeException('Hanya ' . count($rows) . ' dari ' . $n . ' baris yang terkirim. Tidak ada yang disimpan — silakan tekan Simpan lagi.');
            }
            return $rows;
        }
        $terkirim = count((array)($post['barang'] ?? []));
        if ($n > 0 && $terkirim < $n) {
            throw new RuntimeException('Hanya ' . $terkirim . ' dari ' . $n . ' baris yang sampai ke server (batas kiriman hosting). ' .
                'Tidak ada yang disimpan. Aktifkan JavaScript di browser, atau simpan dalam beberapa bagian.');
        }
        $rows = [];
        for ($i = 0; $i < $n; $i++) {
            $foto = trim((string)($post['foto'][$i] ?? ''));
            if ($foto !== '' && !preg_match('~^uploads/items/[A-Za-z0-9._-]+$~', $foto)) $foto = '';
            $rows[] = [
                'nama'   => (string)($post['nama'][$i] ?? ''),
                'barang' => (string)($post['barang'][$i] ?? ''),
                'qty'    => $post['qty'][$i] ?? 1,
                'harga'  => $post['harga'][$i] ?? 0,
                'sumber' => (string)($post['sumber'][$i] ?? ''),
                'catatan'=> (string)($post['catatan'][$i] ?? ''),
                'foto'   => $foto,
                'skip'   => !empty($post['skip'][$i]),
                'force_new' => !empty($post['force_new'][$i]),
                'customer_id' => (int)($post['customer_id'][$i] ?? 0),
            ];
        }
        return $rows;
    }

    /**
     * Simpan hasil bulk. Setiap baris punya batch_uid unik -> aman dari submit ganda.
     */
    public static function commitBulk(array $rows, array $opts = []): array
    {
        $batch = $opts['batch'] ?? Util::uid('B');
        $date  = $opts['order_date'] ?? Util::today();
        $tripId = (int)($opts['trip_id'] ?? 0);
        $sumberDefault = (string)($opts['source'] ?? '');
        $offset = max(0, (int)($opts['offset'] ?? 0));
        $tahan = !empty($opts['tahan_final']) ? [] : null;
        $hasil = ['order' => 0, 'sudah_ada' => 0, 'customer_baru' => 0, 'invoice' => [], 'lewat' => 0, 'nilai' => 0.0, 'tahan' => []];

        // baris yang sudah tersimpan oleh pengiriman sebelumnya (kirim ulang / lanjutan): dikenali dari batch_uid
        $sudah = [];
        $uids = [];
        foreach (array_keys($rows) as $i => $_k) $uids[] = $batch . '-' . ($offset + $i + 1);
        foreach (array_chunk($uids, 400) as $potong) {
            $ph = implode(',', array_fill(0, count($potong), '?'));
            foreach (Db::all('SELECT batch_uid, invoice_id, subtotal FROM orders WHERE batch_uid IN (' . $ph . ')', $potong) as $x) {
                $sudah[$x['batch_uid']] = [(int)$x['invoice_id'], (float)$x['subtotal']];
            }
        }

        InvoiceRepo::tunda(function () use ($rows, $batch, $date, $tripId, $sumberDefault, $offset, $sudah, &$hasil) {
          Db::transaction(function () use ($rows, $batch, $date, $tripId, $sumberDefault, $offset, $sudah, &$hasil) {
            $period = Periods::ensureFor($date);
            $periodId = (int)$period['id'];
            $seq = self::nextLiveSeq($periodId);
            $cacheCust = []; $cacheInv = []; $aliasSudah = [];
            $idx = $offset - 1;
            foreach ($rows as $r) {
                $idx++;
                $uid = $batch . '-' . ($idx + 1);
                $nama   = trim((string)($r['nama'] ?? ''));
                $barang = trim((string)($r['barang'] ?? ''));
                if ($nama === '' || $barang === '') { $hasil['lewat']++; continue; }
                if (!empty($r['skip'])) { $hasil['lewat']++; continue; }
                if (isset($sudah[$uid])) {
                    $hasil['sudah_ada']++; $hasil['invoice'][$sudah[$uid][0]] = true; $hasil['nilai'] += $sudah[$uid][1];
                    InvoiceRepo::touchAfterChange($sudah[$uid][0], 'Tulis cepat (dilanjutkan)');
                    continue;
                }

                $paksaBaru = !empty($r['force_new']);
                $customer = null;
                $kunci = Util::nameKey($nama);
                if (!$paksaBaru && isset($cacheCust[$kunci])) {
                    $customer = $cacheCust[$kunci];
                } else {
                    if (!$paksaBaru && !empty($r['customer_id'])) {
                        $c = CustomerRepo::resolve((int)$r['customer_id']);
                        $cocok = $c ? CustomerRepo::byNorm($nama) : null;
                        if ($c && $cocok && (int)$cocok['id'] === (int)$c['id']) $customer = $c;
                    }
                    if ($paksaBaru) {
                        $namaUnik = $nama;
                        $n = 2;
                        while (CustomerRepo::byNorm($namaUnik)) { $namaUnik = $nama . ' (' . $n . ')'; $n++; }
                        $cid = CustomerRepo::create(['invoice_name' => $namaUnik, 'source' => $r['sumber'] ?? $sumberDefault]);
                        $customer = CustomerRepo::find($cid);
                        $hasil['customer_baru']++;
                    } elseif (!$customer) {
                        [$customer, $baru] = CustomerRepo::matchOrCreate($nama, ['source' => $r['sumber'] ?? $sumberDefault]);
                        if ($baru) $hasil['customer_baru']++;
                    }
                    if (!$paksaBaru) $cacheCust[$kunci] = $customer;
                }

                $ck = (int)$customer['id'];
                $asal = trim((string)($r['nama_asal'] ?? ''));
                if ($asal !== '' && !$paksaBaru && Util::nameKey($asal) !== Util::nameKey((string)$customer['invoice_name']) && !isset($aliasSudah[$ck . '|' . Util::nameKey($asal)])) {
                    $aliasSudah[$ck . '|' . Util::nameKey($asal)] = true;
                    CustomerRepo::addAlias($ck, $asal, 'nama');
                }
                if (!isset($cacheInv[$ck])) $cacheInv[$ck] = InvoiceRepo::ensureForCustomer($ck, $periodId, $tripId);
                $oid = self::add($ck, [
                    'item_name'  => $barang,
                    'qty'        => $r['qty'] ?? 1,
                    'unit_price' => $r['harga'] ?? 0,
                    'source'     => ($r['sumber'] ?? '') !== '' ? $r['sumber'] : $sumberDefault,
                    'notes'      => $r['catatan'] ?? '',
                    'photo'      => $r['foto'] ?? '',
                    'order_date' => $date,
                    'trip_id'    => $tripId,
                    'live_seq'   => $seq++,
                    'batch_uid'  => $uid,
                    '_customer'  => $customer, '_period' => $period, '_invoice_id' => $cacheInv[$ck],
                    '_uid_baru'  => true, '_tanpa_audit' => true,
                ]);
                $hasil['order']++;
                $hasil['invoice'][$cacheInv[$ck]] = true;
                $hasil['nilai'] += (float)Util::idr(max(1, (int)Util::parseNum($r['qty'] ?? 1)) * Util::idr(Util::parseHarga($r['harga'] ?? 0)));
            }
          });
        }, 'Tulis cepat', $tahan);

        $hasil['tahan'] = $tahan ?? [];
        $hasil['invoice'] = array_keys($hasil['invoice']);
        Audit::log('bulk_order', 'order', $batch, null, ['jumlah' => $hasil['order'], 'customer_baru' => $hasil['customer_baru'], 'dari_baris' => $offset + 1]);
        return $hasil;
    }

    /* ---------- simpan bertahap (potongan ±200 baris) ---------- */

    public static function batchInfo(string $batch): ?array
    {
        return Db::first('SELECT * FROM bulk_batches WHERE batch_uid = ?', [$batch]);
    }

    private static function cekBatchUid(string $batch): void
    {
        if (!preg_match('/^[A-Za-z0-9-]{6,60}$/', $batch)) throw new InvalidArgumentException('Kode tempelan tidak sah. Ulangi dari langkah preview.');
    }

    public static function simpanPotongan(array $rows, array $opts): array
    {
        $batch = (string)($opts['batch'] ?? '');
        self::cekBatchUid($batch);
        $info = self::batchInfo($batch);
        if ($info && $info['status'] === 'selesai') throw new RuntimeException('Tempelan ini sudah selesai disimpan. Tidak ada yang diubah.');
        if (!$info) {
            Db::insert('bulk_batches', [
                'batch_uid' => $batch, 'status' => 'jalan', 'rows_total' => (int)($opts['total'] ?? 0), 'rows_saved' => 0, 'rows_skipped' => 0,
                'new_customers' => 0, 'pending' => '{}', 'order_date' => (string)($opts['order_date'] ?? Util::today()),
                'trip_id' => (int)($opts['trip_id'] ?? 0), 'created_by' => Auth::username(), 'created_at' => Util::now(), 'updated_at' => Util::now(),
            ]);
            $info = self::batchInfo($batch);
        }
        $res = self::commitBulk($rows, $opts + ['tahan_final' => true]);
        $pending = json_decode((string)($info['pending'] ?? '{}'), true) ?: [];
        foreach ($res['tahan'] as $invId => $alasan) $pending[(int)$invId] = array_slice(array_values(array_unique(array_merge($pending[(int)$invId] ?? [], $alasan))), 0, 8);
        Db::update('bulk_batches', [
            'rows_saved' => (int)$info['rows_saved'] + $res['order'], 'rows_skipped' => (int)$info['rows_skipped'] + $res['lewat'],
            'new_customers' => (int)$info['new_customers'] + $res['customer_baru'], 'pending' => json_encode($pending), 'updated_at' => Util::now(),
        ], 'id = :id', ['id' => (int)$info['id']]);
        return ['tersimpan' => $res['order'], 'sudah_ada' => $res['sudah_ada'], 'lewat' => $res['lewat'], 'customer_baru' => $res['customer_baru']];
    }

    public static function selesaiBatch(string $batch, array $lap = []): array
    {
        self::cekBatchUid($batch);
        $info = self::batchInfo($batch);
        if (!$info) throw new RuntimeException('Tempelan tidak ditemukan.');
        if ($info['status'] !== 'selesai') {
            $pending = json_decode((string)$info['pending'], true) ?: [];
            foreach ($pending as $invId => $alasan) {
                $n = count($alasan);
                InvoiceRepo::touchAfterChange((int)$invId, 'Tulis cepat: ' . ($n === 1 ? $alasan[0] : $n . ' perubahan'));
            }
        }
        $nyata = Db::first('SELECT COUNT(*) AS n, COALESCE(SUM(subtotal),0) AS nilai, COUNT(DISTINCT invoice_id) AS inv FROM orders WHERE batch_uid LIKE ? AND deleted_at IS NULL', [$batch . '-%']);
        $upd = [
            'status' => 'selesai', 'pending' => '{}', 'rows_saved' => (int)$nyata['n'],
            'saved_value' => (float)$nyata['nilai'], 'invoices' => (int)$nyata['inv'],
            'rows_read' => (int)($lap['dibaca'] ?? $info['rows_total']), 'sheet_value' => (float)($lap['nilai_sheet'] ?? 0),
            'expected_value' => (float)($lap['nilai_harapan'] ?? 0),
            'finished_at' => Util::now(), 'updated_at' => Util::now(),
        ];
        Db::update('bulk_batches', $upd, 'id = :id', ['id' => (int)$info['id']]);
        Audit::log('bulk_selesai', 'order', $batch, null, ['tersimpan' => $upd['rows_saved'], 'nilai' => $upd['saved_value']]);
        return self::batchInfo($batch);
    }

    /* ================= PACKING ================= */

    public static function setDisiapkan(array $ids, bool $siap): int
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids))));
        if (!$ids) return 0;
        $n = 0;
        $invIds = [];
        foreach (array_chunk($ids, 400) as $potong) {
            $ph = implode(',', array_fill(0, count($potong), '?'));
            foreach (Db::all('SELECT DISTINCT invoice_id FROM orders WHERE id IN (' . $ph . ') AND invoice_id > 0', $potong) as $r) {
                $invIds[(int)$r['invoice_id']] = (int)$r['invoice_id'];
            }
            $n += Db::run('UPDATE orders SET prepared_at = ?, prepared_by = ? WHERE deleted_at IS NULL AND id IN (' . $ph . ')',
                array_merge([$siap ? Util::now() : null, $siap ? Auth::username() : null], $potong))->rowCount();
        }
        // v41: Sinkronkan otomatis status preparing_at / ready_at pada invoice induk
        if ($invIds) {
            $now = Util::now();
            $by  = Auth::username();
            foreach ($invIds as $iid) {
                try {
                    if ($siap) {
                        Db::run('UPDATE invoices SET preparing_at = COALESCE(preparing_at, ?), preparing_by = COALESCE(preparing_by, ?) WHERE id = ?', [$now, $by, $iid]);
                    } else {
                        $masihSiap = (int)Db::val('SELECT COUNT(*) FROM orders WHERE invoice_id = ? AND deleted_at IS NULL AND prepared_at IS NOT NULL', [$iid], 0);
                        if ($masihSiap <= 0) {
                            Db::run('UPDATE invoices SET preparing_at = NULL, preparing_by = NULL, ready_at = NULL, ready_by = NULL WHERE id = ? AND shipped_at IS NULL', [$iid]);
                        } else {
                            Db::run('UPDATE invoices SET ready_at = NULL, ready_by = NULL WHERE id = ? AND shipped_at IS NULL', [$iid]);
                        }
                    }
                } catch (Throwable $e) {}
            }
        }
        Audit::log($siap ? 'packing_disiapkan' : 'packing_batal_disiapkan', 'order', mb_substr(implode(',', $ids), 0, 55), null, null, count($ids) . ' barang');
        return $n;
    }

    public static function setCheckStatus(int $id, string $status, ?int $qtyAvailable = null, ?bool $takeout = null, string $reason = ''): array
    {
        $o = self::find($id);
        if (!$o) throw new RuntimeException('Order tidak ditemukan.');
        if (!in_array($status, self::STATUSES, true)) throw new InvalidArgumentException('Status tidak dikenal.');

        if (!empty($o['rs']) && $status !== 'ada') {
            throw new RuntimeException('"' . $o['item_name'] . '" adalah barang Ready Stock (stok sudah di tangan), jadi tidak bisa ditandai kurang/kosong di Packing. Kalau barangnya ternyata tidak ada, hapus barisnya lewat menu Order — stok & total otomatis menyesuaikan.');
        }
        $before = $o;
        $row = ['status' => $status, 'checked_at' => Util::now(), 'checked_by' => Auth::username(), 'updated_at' => Util::now()];

        if ($status === 'ada') { $row['qty_available'] = (int)$o['qty']; $row['takeout'] = 0; $row['billed_qty'] = (int)$o['qty']; }
        elseif ($status === 'kurang') {
            $av = max(0, (int)($qtyAvailable ?? 0));
            if ($av > (int)$o['qty']) $av = (int)$o['qty'];
            $row['qty_available'] = $av;
            $row['takeout'] = $av === 0 ? 1 : 0;
            $row['billed_qty'] = $av;
        } elseif ($status === 'kosong') {
            $row['qty_available'] = 0;
            $row['takeout'] = $takeout === null ? (int)$o['takeout'] : ($takeout ? 1 : 0);
            $row['billed_qty'] = 0;
            $row['takeout_reason'] = $reason;
        } else { // belum_dicek
            $row['qty_available'] = 0; $row['takeout'] = 0; $row['billed_qty'] = (int)$o['qty'];
        }
        $row['subtotal'] = Util::idr(((int)$row['billed_qty']) * (float)$o['unit_price']);
        if (!empty($o['tidak_ada'])) { $row['tidak_ada'] = 0; $row['tidak_ada_at'] = null; $row['tidak_ada_by'] = null; }

        Db::update('orders', $row, 'id = :id', ['id' => $id]);
        $alasan = 'Packing: ' . $o['item_name'] . ' -> ' . Util::statusLabel($status)
                . ($status === 'kurang' ? ' (tersedia ' . $row['qty_available'] . ' dari ' . $o['qty'] . ')' : '')
                . ($status === 'kosong' ? ((int)$row['takeout'] === 1 ? ' (di-takeout)' : ' (belum diputuskan, tidak ditagih)') : '')
                . ($reason ? ' - ' . $reason : '');
        InvoiceRepo::touchAfterChange((int)$o['invoice_id'], $alasan);
        Audit::log('packing_status', 'order', $id, $before, self::find($id), $alasan);
        StokLebih::sinkron($id, $alasan);

        $inv = InvoiceRepo::find((int)$o['invoice_id']);
        return ['order' => self::find($id), 'invoice' => $inv, 'overpay' => max(0, (float)$inv['paid'] - (float)$inv['total'])];
    }
}
