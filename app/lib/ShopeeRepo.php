<?php
/**
 * ShopeeRepo — pencatatan Checkout Shopee.
 *
 * Di lapangan, Shopee dipakai untuk dua hal yang sangat berbeda dan sering tertukar:
 *
 *  1. MEMOTONG TAGIHAN ("potong")
 *     Customer membayar lewat checkout Shopee, jadi saldo checkout itu adalah uang masuk
 *     dan harus mengurangi sisa tagihan invoice. Di sini dicatat sebagai pembayaran biasa
 *     dengan metode "Checkout Shopee" — otomatis muncul di rekap pembayaran invoice.
 *
 *  2. HANYA UNTUK GRATIS ONGKIR ("ongkir")
 *     Customer sudah lunas lewat transfer/QRIS, tetapi tetap ingin barangnya dikirim
 *     lewat Shopee supaya dapat gratis ongkir. Ini BUKAN uang masuk — kalau dicatat
 *     sebagai pembayaran, invoice jadi kelebihan bayar. Karena itu di sini hanya
 *     dicatat sebagai penanda pengiriman, tanpa menyentuh angka tagihan.
 *
 * Keduanya disimpan di tabel yang sama supaya saat packing tinggal dilihat satu daftar:
 * mana yang dikirim lewat Shopee, dan berapa saldo checkout yang sudah dipakai.
 */
class ShopeeRepo
{
    public const MODE = [
        'potong' => 'Memotong tagihan (saldo checkout jadi pembayaran)',
        'ongkir' => 'Sudah lunas — Shopee hanya untuk gratis ongkir',
        'nanti'  => 'Saldo diisi nanti',
    ];

    /** Label pendek untuk tabel. */
    public const MODE_PENDEK = ['potong' => 'Memotong tagihan', 'ongkir' => 'Tanpa saldo', 'nanti' => 'Saldo isi nanti'];

    public static function find(int $id): ?array
    {
        return Db::first('SELECT * FROM shopee_checkouts WHERE id = ?', [$id]);
    }

    /**
     * Catat satu baris checkout.
     * @param array $d customer_id|nama, invoice_id, resi, amount, mode, note
     */
    public static function catat(array $d): int
    {
        $mode = (string)($d['mode'] ?? 'potong');
        if (!isset(self::MODE[$mode])) $mode = 'potong';

        // customer boleh diberikan lewat id, atau lewat nama (dipakai saat tulis massal dari resi)
        $customerId = (int)($d['customer_id'] ?? 0);
        $namaDitulis = trim((string)($d['nama'] ?? ''));
        // id dari preview tidak berlaku lagi bila nama sempat diperbaiki admin di preview
        if ($customerId && $namaDitulis !== '') {
            $c0 = CustomerRepo::resolve($customerId);
            $cocok = CustomerRepo::byNorm($namaDitulis);
            if (!$c0 || !$cocok || (int)$cocok['id'] !== (int)$c0['id']) { $customerId = 0; $d['invoice_id'] = 0; }
        }
        if (!$customerId && $namaDitulis !== '') {
            [$c] = CustomerRepo::matchOrCreate(trim((string)$d['nama']));
            $customerId = (int)$c['id'];
        }
        $customer = CustomerRepo::resolve($customerId);
        if (!$customer) throw new RuntimeException('Customer tidak dikenali.');
        $customerId = (int)$customer['id'];

        // invoice: pakai yang dipilih, atau ambil invoice aktif terakhir milik customer
        $invoiceId = (int)($d['invoice_id'] ?? 0);
        if (!$invoiceId) $invoiceId = (int)Db::val("SELECT id FROM invoices
            WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL
            ORDER BY id DESC LIMIT 1", [$customerId], 0);

        $amount = $mode === 'nanti' ? 0 : Util::idr(Util::parseHarga($d['amount'] ?? 0));
        if ($mode === 'potong' && $amount <= 0) {
            throw new InvalidArgumentException('Saldo checkout wajib diisi kalau dipakai untuk memotong tagihan.');
        }

        $resi = trim((string)($d['resi'] ?? ''));
        if ($resi !== '') {
            $ada = Db::first('SELECT id FROM shopee_checkouts WHERE resi = ? AND cancelled_at IS NULL', [$resi]);
            if ($ada) throw new RuntimeException('Nomor resi ' . $resi . ' sudah pernah dicatat.');
        }

        // v32: Cegah duplikasi baris CO Shopee!
        // Bila tidak sedang meminta Split Pengiriman (empty($d['split'])) dan invoice sudah punya baris CO Shopee aktif:
        // 1) Jika baris lama masih 'nanti' (dibuat saat customer pilih kurir Shopee di portal / centang CO) dan sekarang admin
        //    mengisi saldo ('potong' / 'ongkir'), perbarui baris yang sudah ada itu (jangan buat baris ke-2!).
        // 2) Jika baris lama sudah terisi saldonya ('potong' / 'ongkir') dan ada pemanggilan 'nanti' tanpa split,
        //    cukup gunakan baris yang sudah ada (perbarui ekspedisi bila dikirim).
        if ($invoiceId > 0 && empty($d['split'])) {
            $adaCo = Db::all('SELECT * FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id ASC', [$invoiceId]);
            if ($adaCo) {
                if ($mode === 'nanti') {
                    $utama = $adaCo[0];
                    $eksBaru = trim(mb_substr((string)($d['expedition'] ?? ''), 0, 80));
                    if ($eksBaru !== '' && trim((string)$utama['expedition']) === '') {
                        Db::update('shopee_checkouts', ['expedition' => $eksBaru, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$utama['id']]);
                    }
                    KirimRepo::tandaiCo($invoiceId);
                    return (int)$utama['id'];
                }
                foreach ($adaCo as $barisLama) {
                    if ($barisLama['mode'] === 'nanti' && (trim((string)$barisLama['resi']) === '' || $resi === '' || $resi === trim((string)$barisLama['resi']))) {
                        $ubahData = [
                            'saldo' => $mode === 'potong' ? $amount : 0,
                        ];
                        if ($resi !== '') $ubahData['resi'] = $resi;
                        $eksInput = trim(mb_substr((string)($d['expedition'] ?? ''), 0, 80));
                        if ($eksInput !== '') $ubahData['expedition'] = $eksInput;
                        $noteInput = trim((string)($d['note'] ?? ''));
                        if ($noteInput !== '') $ubahData['note'] = $noteInput;
                        self::ubah((int)$barisLama['id'], $ubahData);
                        KirimRepo::tandaiCo($invoiceId);
                        return (int)$barisLama['id'];
                    }
                }
            }
        }

        return Db::transaction(function () use ($mode, $invoiceId, $customerId, $customer, $amount, $resi, $d) {
        $paymentId = null;
        if ($mode === 'potong') {
            if (!$invoiceId) throw new RuntimeException('Belum ada invoice aktif untuk ' . $customer['invoice_name']
                . ', jadi saldo checkout belum bisa dipotongkan. Buat invoicenya dulu.');
            $inv = InvoiceRepo::find($invoiceId);
            $sisa = (float)$inv['balance'];
            $paymentId = PaymentRepo::record([
                'customer_id' => $customerId,
                'invoice_id'  => $invoiceId,
                'amount'      => $amount,
                // pelunasan bila menutup seluruh sisa, selain itu pembayaran sebagian
                'kind'        => ($sisa > 0 && $amount + 0.5 >= $sisa) ? 'pelunasan' : 'sebagian',
                'method'      => 'Checkout Shopee',
                'sender_name' => (string)$customer['invoice_name'],
                'paid_at'     => (string)($d['paid_at'] ?? Util::today()),
                'note'        => 'Checkout Shopee' . ($resi !== '' ? ' · resi ' . $resi : ''),
            ]);
        }

        $id = Db::insert('shopee_checkouts', [
            'customer_id' => $customerId,
            'invoice_id'  => $invoiceId ?: null,
            'payment_id'  => $paymentId,
            'resi'        => $resi,
            'amount'      => $mode === 'potong' ? $amount : 0,
            'mode'        => $mode,
            'expedition'  => trim(mb_substr((string)($d['expedition'] ?? ''), 0, 80)),
            'status'      => 'aktif',
            'note'        => (string)($d['note'] ?? ''),
            'batch_uid'   => (string)($d['batch_uid'] ?? ''),
            'created_by'  => Auth::username(),
            'created_at'  => Util::now(),
            'updated_at'  => Util::now(),
            'trip_id'     => $invoiceId ? TripRepo::tripInvoice((int)$invoiceId) : TripRepo::bawaan(),   // v1.7.9: buku trip
        ]);

        Audit::log('shopee_dicatat', 'shopee', $id, null,
            ['customer_id' => $customerId, 'invoice_id' => $invoiceId, 'mode' => $mode, 'amount' => $amount, 'resi' => $resi]);
        // dua arah: invoice otomatis tercentang "CO Shopee" di Packing & Report kirim
        if ($invoiceId && empty($d['dari_kirim'])) KirimRepo::tandaiCo($invoiceId);
        return $id;
        });
    }

    /**
     * Batalkan satu catatan; pembayaran yang terlanjur dibuat ikut dibatalkan.
     * $sinkron = true → bila ini CO terakhir invoice, centang "CO Shopee" di invoice ikut dilepas.
     */
    public static function batal(int $id, string $alasan = '', bool $sinkron = true): void
    {
        $r = self::find($id);
        if (!$r || $r['cancelled_at']) return;
        Db::transaction(function () use ($r, $id, $alasan, $sinkron) {
            if (!empty($r['payment_id'])) PaymentRepo::void((int)$r['payment_id'], $alasan ?: 'Checkout Shopee dibatalkan', true);
            Db::update('shopee_checkouts', ['cancelled_at' => Util::now(), 'status' => 'batal',
                                            'note' => trim(((string)$r['note']) . ' | dibatalkan: ' . $alasan, ' |'),
                                            'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
            Audit::log('shopee_dibatalkan', 'shopee', $id, $r, null, $alasan);
            if ($sinkron && !empty($r['invoice_id'])) KirimRepo::lepasCo((int)$r['invoice_id']);
        });
    }

    /**
     * Buat baris CO Shopee dari Packing / Invoice (cara kirim "CO Shopee" dicentang).
     * @param string|int|float $saldo 'nanti' (default), 0 (tanpa saldo), atau nominal
     */
    public static function buatUntukInvoice(int $invoiceId, $saldo = 'nanti', string $resi = '', bool $split = false): int
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) throw new RuntimeException('Invoice tidak ditemukan.');
        [$mode, $amount] = self::bacaSaldo($saldo);
        return self::catat(['customer_id' => (int)$inv['customer_id'], 'invoice_id' => $invoiceId, 'mode' => $mode,
                            'amount' => $amount, 'resi' => $resi, 'dari_kirim' => true, 'split' => $split,
                            'note' => $split ? 'Split pengiriman CO Shopee' : '']);
    }

    /** Ubah pilihan saldo jadi [mode, nominal]. */
    public static function bacaSaldo($saldo): array
    {
        if ($saldo === null || $saldo === '' || $saldo === 'nanti') return ['nanti', 0];
        $n = Util::idr(Util::parseHarga($saldo));
        return $n > 0 ? ['potong', $n] : ['ongkir', 0];
    }

    /**
     * Ubah satu baris CO (saldo, resi, ekspedisi). Saldo HANYA diisi di sini, lalu invoice ikut menyesuaikan:
     * pembayaran lama dibatalkan dan dibuat ulang dengan nominal baru.
     */
    public static function ubah(int $id, array $d): array
    {
        $r = self::find($id);
        if (!$r || $r['cancelled_at']) throw new RuntimeException('Baris CO Shopee tidak ditemukan / sudah dibatalkan.');
        return Db::transaction(function () use ($r, $id, $d) {
            $row = ['updated_at' => Util::now()];
            if (array_key_exists('resi', $d)) {
                $resi = strtoupper(trim((string)$d['resi']));
                if ($resi !== '' && $resi !== (string)$r['resi']
                    && Db::val('SELECT COUNT(*) FROM shopee_checkouts WHERE resi = ? AND cancelled_at IS NULL AND id <> ?', [$resi, $id], 0)) {
                    throw new RuntimeException('Nomor resi ' . $resi . ' sudah dipakai baris lain.');
                }
                $row['resi'] = $resi;
            }
            if (array_key_exists('expedition', $d)) $row['expedition'] = trim(mb_substr((string)$d['expedition'], 0, 80));
            if (array_key_exists('note', $d)) $row['note'] = trim(mb_substr((string)$d['note'], 0, 250));

            if (array_key_exists('saldo', $d)) {
                [$mode, $amount] = self::bacaSaldo($d['saldo']);
                $berubah = $mode !== $r['mode'] || abs($amount - (float)$r['amount']) > 0.5;
                if ($berubah) {
                    if (!empty($r['payment_id'])) PaymentRepo::void((int)$r['payment_id'], 'Saldo CO Shopee diubah', true);
                    $paymentId = null;
                    if ($mode === 'potong') {
                        if (empty($r['invoice_id'])) throw new RuntimeException('Baris ini belum tersambung ke invoice, jadi saldo belum bisa dipotongkan.');
                        $inv = InvoiceRepo::find((int)$r['invoice_id']);
                        $sisa = (float)$inv['balance'];
                        $cust = CustomerRepo::find((int)$r['customer_id']);
                        $paymentId = PaymentRepo::record([
                            'customer_id' => (int)$r['customer_id'], 'invoice_id' => (int)$r['invoice_id'], 'amount' => $amount,
                            'kind' => ($sisa > 0 && $amount + 0.5 >= $sisa) ? 'pelunasan' : 'sebagian',
                            'method' => 'Checkout Shopee', 'sender_name' => (string)($cust['invoice_name'] ?? ''),
                            'paid_at' => Util::today(),
                            'note' => 'Checkout Shopee' . (($row['resi'] ?? $r['resi']) !== '' ? ' · resi ' . ($row['resi'] ?? $r['resi']) : ''),
                        ]);
                    }
                    $row += ['mode' => $mode, 'amount' => $amount, 'payment_id' => $paymentId];
                }
            }
            Db::update('shopee_checkouts', $row, 'id = :id', ['id' => $id]);
            Audit::log('shopee_diubah', 'shopee', $id, $r, $row);
            return self::find($id);
        });
    }

    /**
     * Pemilih saldo (Isi nanti / Tanpa saldo / 10rb … / Jumlah lain) untuk satu baris CO yang sudah ada.
     * Dipakai di Packing, Invoice, dan tab CO Shopee — datanya satu, jadi tidak bisa dobel.
     */
    public static function htmlPilihSaldo(array $r): string
    {
        $pil = $r['mode'] === 'nanti' ? 'nanti' : ($r['mode'] === 'ongkir' ? '0' : (string)(int)$r['amount']);
        $lain = $r['mode'] === 'potong' && !in_array((int)$r['amount'], self::SALDO_PILIHAN, true);
        $h = '<span class="saldo-pilih co-saldo" data-co-id="' . (int)$r['id'] . '"><select data-co-saldo aria-label="Saldo checkout">';
        $h .= '<option value="nanti"' . ($pil === 'nanti' ? ' selected' : '') . '>ISI NANTI</option>';
        foreach (self::SALDO_PILIHAN as $v) {
            $h .= '<option value="' . $v . '"' . (!$lain && $pil === (string)$v ? ' selected' : '') . '>' . ($v ? Util::rp($v) : 'TANPA SALDO') . '</option>';
        }
        $h .= '<option value="lain"' . ($lain ? ' selected' : '') . '>JUMLAH LAIN…</option></select>';
        $h .= '<input type="text" class="rupiah" inputmode="numeric" data-co-lain placeholder="jumlah" value="' . ($lain ? number_format((float)$r['amount'], 0, ',', '.') : '') . '"' . ($lain ? '' : ' hidden') . '>';
        $h .= '</span>';
        return $h;
    }

    /** Daftar baris CO satu invoice (saldo + resi, bisa diubah langsung) — untuk Packing & Invoice. */
    public static function htmlDaftarCo(int $invoiceId, ?array $rows = null, ?bool $tampil = null): string
    {
        $rows ??= self::untukInvoice($invoiceId);
        if ($tampil === null) {
            $inv = InvoiceRepo::find($invoiceId);
            $tampil = $rows || ($inv && KirimRepo::punya($inv['ship_method'], 'co_resi'));
        }
        $h = '<div class="co-daftar" data-co-daftar' . ($tampil ? '' : ' hidden') . '>';
        foreach ($rows as $n => $co) {
            $eks = trim((string)($co['expedition'] ?? ''));
            $h .= '<div class="co-baris" data-co-baris="' . (int)$co['id'] . '"><span class="badge b-oranye">CO ' . ($n + 1) . '</span>'
                . ($eks !== '' ? '<span class="badge b-biru kecil" title="Ekspedisi Shopee pilihan penerima">🚚 ' . htmlspecialchars($eks, ENT_QUOTES) . '</span>' : '')
                . '<span class="kecil muted">Saldo</span> ' . self::htmlPilihSaldo($co)
                . '<input type="text" class="mono co-resi" data-co-resi placeholder="resi (opsional)" value="' . htmlspecialchars((string)$co['resi'], ENT_QUOTES) . '">'
                . ($co['mode'] === 'nanti' ? '<span class="badge b-kuning kecil">saldo belum diisi</span>' : '')
                . '</div>';
        }
        $h .= '<button type="button" class="btn sm ghost" data-co-tambah data-jml-co="' . count($rows) . '" title="Gunakan hanya jika 1 invoice ini di-split menjadi lebih dari 1 paket CO Shopee">🔀 + Split Resi CO ke-' . (count($rows) + 1) . '</button></div>';
        return $h;
    }

    /** Semua baris CO aktif milik satu invoice (otomatis merapikan baris duplikat kosong bila ada). */
    public static function untukInvoice(int $invoiceId): array
    {
        if ($invoiceId > 0) {
            try { KirimRepo::rapikanDobelCo($invoiceId); } catch (Throwable $e) {}
        }
        return Db::all('SELECT * FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL ORDER BY id', [$invoiceId]);
    }

    /**
     * Baca tulisan cepat dari lembar resi.
     *
     * Satu baris = satu customer. Bentuk yang dikenali (pemisah TAB, "|", ";", koma,
     * atau spasi):
     *      NAMA                       -> mode ongkir, tanpa saldo
     *      NAMA  150000               -> mode potong sebesar 150.000
     *      NAMA  150000  SPXID123     -> ditambah nomor resi
     *      NAMA  SPXID123             -> resi saja, mode ongkir
     *      NAMA  ongkir               -> ditegaskan mode ongkir
     *      NAMA  150000  potong       -> ditegaskan mode potong
     *
     * Angka dikenali sebagai saldo, dan token berisi huruf+angka panjang dikenali
     * sebagai nomor resi — jadi urutannya tidak perlu dihafal.
     */
    public static function parseBulk(string $teks, string $modeBawaan = 'potong'): array
    {
        $out = [];
        foreach (preg_split("/\r\n|\n|\r/", $teks) as $garis) {
            $garis = trim($garis);
            if ($garis === '' || str_starts_with($garis, '#')) continue;

            // pemisah tegas dulu; kalau tidak ada, pakai spasi
            $bagian = preg_match('/[\t|;]/', $garis)
                ? preg_split('/\s*[\t|;]\s*/', $garis)
                : preg_split('/\s+/', $garis);
            $bagian = array_values(array_filter(array_map('trim', $bagian), fn($x) => $x !== ''));
            if (!$bagian) continue;

            $nama = array_shift($bagian);
            $mode = $modeBawaan; $saldo = 0.0; $resi = ''; $catatan = [];
            $modeDitulis = false;

            foreach ($bagian as $b) {
                $kecil = mb_strtolower($b);
                if (in_array($kecil, ['ongkir', 'gratisongkir', 'gratis', 'lunas', 'kirim'], true)) {
                    $mode = 'ongkir'; $modeDitulis = true; continue;
                }
                if (in_array($kecil, ['potong', 'bayar', 'saldo', 'checkout'], true)) {
                    $mode = 'potong'; $modeDitulis = true; continue;
                }
                // "150k" / "150rb" / "1,5jt" = saldo (dulu tidak dikenali, baris jadi "numpang ongkir")
                if (preg_match('/^\d+(?:[.,]\d+)?(k|rb|ribu|jt|juta)$/iu', $b) && $saldo <= 0) { $saldo = Util::parseHarga($b); continue; }
                if (preg_match('/^[\d][\d.,]*$/', $b) && mb_strlen(preg_replace('/\D/', '', $b)) <= 12) {
                    $nilai = Util::parseNum($b);
                    // angka panjang tanpa pemisah ribuan lebih mungkin nomor resi daripada saldo
                    if ($saldo <= 0 && $nilai > 0 && mb_strlen(preg_replace('/\D/', '', $b)) <= 9) { $saldo = $nilai; continue; }
                    if ($resi === '') { $resi = $b; continue; }
                }
                if (preg_match('/^[A-Za-z]{2,}[0-9]{4,}$/', $b) || preg_match('/^[0-9]{10,}$/', $b)) {
                    if ($resi === '') { $resi = strtoupper($b); continue; }
                }
                // sisanya dianggap bagian dari nama (nama customer sering dua kata)
                if ($saldo <= 0 && $resi === '' && !$modeDitulis && !preg_match('/\d/', $b)) { $nama .= ' ' . $b; continue; }
                $catatan[] = $b;
            }

            if ($saldo <= 0 && !$modeDitulis) $mode = 'ongkir';   // tanpa nominal = hanya numpang ongkir

            $out[] = [
                'nama'    => trim($nama),
                'amount'  => $saldo,
                'resi'    => $resi,
                'mode'    => $mode,
                'note'    => implode(' ', $catatan),
            ];
        }
        return $out;
    }

    /** Cocokkan tiap baris tulisan cepat dengan customer & invoice yang ada. */
    public static function previewBulk(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $c = CustomerRepo::byNorm((string)$r['nama']);
            $inv = null;
            if ($c) $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL
                                      ORDER BY id DESC LIMIT 1", [(int)$c['id']]);
            $r['customer'] = $c ? ['id' => (int)$c['id'], 'nama' => $c['invoice_name']] : null;
            $r['mirip']    = $c ? [] : CustomerRepo::similar((string)$r['nama'], 0, 3);
            $r['invoice']  = $inv ? ['id' => (int)$inv['id'], 'number' => $inv['number'],
                                     'total' => (float)$inv['total'], 'sisa' => (float)$inv['balance']] : null;
            $r['resi_dobel'] = $r['resi'] !== '' && Db::val('SELECT COUNT(*) FROM shopee_checkouts WHERE resi = ? AND cancelled_at IS NULL', [$r['resi']], 0) > 0;
            // peringatan yang penting dilihat sebelum menyimpan
            $r['catatan'] = [];
            if ($r['mode'] === 'potong' && !$inv) $r['catatan'][] = 'belum ada invoice aktif';
            if ($r['mode'] === 'potong' && $inv && $r['amount'] > (float)$inv['balance'] + 0.5) {
                $r['catatan'][] = 'saldo lebih besar dari sisa tagihan (' . Util::rp($inv['balance']) . ')';
            }
            if ($r['resi_dobel']) $r['catatan'][] = 'resi sudah pernah dicatat';
            $out[] = $r;
        }
        return $out;
    }

    /** Baca baris preview dari form (JSON satu field; cara lama tetap diterima tapi dicek terpotong). */
    public static function rowsFromPost(array $post): array
    {
        $n = (int)($post['jumlah'] ?? 0);
        if (isset($post['rows_json']) && $post['rows_json'] !== '') {
            $data = json_decode((string)$post['rows_json'], true);
            if (!is_array($data)) throw new RuntimeException('Data tidak terbaca. Silakan ulangi dari preview.');
            if ($n && count($data) !== $n) throw new RuntimeException('Hanya ' . count($data) . ' dari ' . $n . ' baris yang terkirim. Tidak ada yang disimpan.');
            $src = array_values($data);
        } else {
            $terkirim = count((array)($post['nama'] ?? []));
            if ($n > 0 && $terkirim < $n) throw new RuntimeException('Hanya ' . $terkirim . ' dari ' . $n . ' baris yang sampai ke server (batas kiriman hosting). Tidak ada yang disimpan.');
            $src = [];
            for ($i = 0; $i < $n; $i++) {
                $src[] = ['nama' => $post['nama'][$i] ?? '', 'amount' => $post['amount'][$i] ?? 0, 'resi' => $post['resi'][$i] ?? '',
                          'mode' => $post['mode'][$i] ?? 'potong', 'note' => $post['note'][$i] ?? '',
                          'customer_id' => $post['customer_id'][$i] ?? 0, 'invoice_id' => $post['invoice_id'][$i] ?? 0,
                          'skip' => !empty($post['skip'][$i])];
            }
        }
        $rows = [];
        foreach ($src as $r) {
            $r = (array)$r;
            $rows[] = ['nama' => (string)($r['nama'] ?? ''), 'amount' => $r['amount'] ?? 0, 'resi' => (string)($r['resi'] ?? ''),
                       'mode' => (string)($r['mode'] ?? 'potong'), 'note' => (string)($r['note'] ?? ''),
                       'customer_id' => (int)($r['customer_id'] ?? 0), 'invoice_id' => (int)($r['invoice_id'] ?? 0),
                       'skip' => !empty($r['skip'])];
        }
        return $rows;
    }

    /** Pilihan saldo checkout di tabel tulis cepat (0 = tanpa saldo / hanya numpang ongkir). */
    public const SALDO_PILIHAN = [0, 10000, 30000, 60000, 90000, 120000];

    public static function ekspedisi(): array
    {
        $teks = Settings::get('shopee_ekspedisi', 'JNE Reguler, POS Indonesia Reguler, J&T Cargo, JTR');
        return array_values(array_filter(array_map('trim', preg_split('/[,\n]/', $teks))));
    }

    /**
     * Baca tabel tulis cepat Checkout Shopee.
     * Setiap baris: nama customer (harus customer yang sudah ada), ekspedisi, saldo (pilihan atau jumlah lain), resi (opsional).
     * @return array{rows:array,errors:string[]}
     */
    public static function bacaTabel(array $data): array
    {
        $rows = []; $err = [];
        foreach (array_values($data) as $i => $r) {
            $r = (array)$r;
            $nama = trim((string)($r['nama'] ?? ''));
            $saldoPilih = (string)($r['saldo'] ?? '0');
            $lain = trim((string)($r['saldo_lain'] ?? ''));
            if ($nama === '' && $lain === '' && trim((string)($r['resi'] ?? '')) === '') continue;   // baris kosong
            $no = $i + 1;
            if ($nama === '') { $err[] = "Baris $no: nama customer belum diisi."; continue; }
            $c = CustomerRepo::byNorm($nama);
            if (!$c) { $err[] = "Baris $no: \"$nama\" belum terdaftar sebagai customer. Pilih nama dari daftar."; continue; }
            $amount = $saldoPilih === 'lain' ? Util::idr(Util::parseHarga($lain)) : ($saldoPilih === 'nanti' ? 0 : Util::idr((float)$saldoPilih));
            if ($saldoPilih === 'lain' && $amount <= 0) { $err[] = "Baris $no: isi jumlah saldonya (pilihan \"Jumlah lain\")."; continue; }
            $rows[] = [
                'nama' => (string)$c['invoice_name'], 'customer_id' => (int)$c['id'], 'invoice_id' => 0,
                'amount' => $amount, 'mode' => $saldoPilih === 'nanti' ? 'nanti' : ($amount > 0 ? 'potong' : 'ongkir'),
                'resi' => strtoupper(trim((string)($r['resi'] ?? ''))), 'expedition' => trim((string)($r['ekspedisi'] ?? '')),
                'note' => trim((string)($r['catatan'] ?? '')), 'skip' => false,
            ];
        }
        if (!$rows && !$err) $err[] = 'Tabel masih kosong.';
        return ['rows' => $rows, 'errors' => $err];
    }

    /** Info singkat customer untuk tabel (invoice aktif terakhir & sisa tagihannya). */
    public static function infoCustomer(string $nama): ?array
    {
        $c = CustomerRepo::byNorm($nama);
        if (!$c) return null;
        $inv = Db::first("SELECT id, number, balance FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1", [(int)$c['id']]);
        return ['id' => (int)$c['id'], 'nama' => $c['invoice_name'],
                'invoice' => $inv ? ['number' => $inv['number'], 'sisa' => (float)$inv['balance'],
                    'sisa_rp' => (float)$inv['balance'] < -0.5 ? 'sudah lebih bayar ' . Util::rp(-(float)$inv['balance'])
                               : ((float)$inv['balance'] <= 0.5 ? 'lunas' : Util::rp($inv['balance']))] : null];
    }

    /** Simpan hasil tulisan cepat. */
    public static function commitBulk(array $rows, array $opts = []): array
    {
        $batch = (string)($opts['batch'] ?? Util::uid('S'));
        $stat = ['simpan' => 0, 'lewat' => 0, 'potong' => 0, 'ongkir' => 0, 'nilai' => 0.0, 'gagal' => []];
        foreach (array_values($rows) as $idx => $r) {
            if (!empty($r['skip']) || trim((string)($r['nama'] ?? '')) === '') { $stat['lewat']++; continue; }
            // tiap baris punya penanda unik: Simpan yang tertekan dua kali tidak mencatat ulang
            $uidBaris = $batch . '-' . ($idx + 1);
            if (Db::val('SELECT COUNT(*) FROM shopee_checkouts WHERE batch_uid = ? AND cancelled_at IS NULL', [$uidBaris], 0)) {
                $stat['lewat']++; continue;
            }
            try {
                self::catat([
                    'customer_id' => (int)($r['customer_id'] ?? 0),
                    'nama'        => (string)$r['nama'],
                    'invoice_id'  => (int)($r['invoice_id'] ?? 0),
                    'amount'      => $r['amount'] ?? 0,
                    'resi'        => (string)($r['resi'] ?? ''),
                    'mode'        => (string)($r['mode'] ?? 'potong'),
                    'note'        => (string)($r['note'] ?? ''),
                    'expedition'  => (string)($r['expedition'] ?? ''),
                    'paid_at'     => (string)($opts['paid_at'] ?? Util::today()),
                    'batch_uid'   => $uidBaris,
                ]);
                $stat['simpan']++;
                $stat[$r['mode'] === 'potong' ? 'potong' : 'ongkir']++;
                if (($r['mode'] ?? '') === 'potong') $stat['nilai'] += Util::parseHarga($r['amount'] ?? 0);
            } catch (Throwable $ex) {
                $stat['gagal'][] = trim((string)$r['nama']) . ': ' . $ex->getMessage();
                $stat['lewat']++;
            }
        }
        Audit::log('shopee_bulk', 'shopee', $batch, null, $stat);
        return $stat;
    }
}
