<?php
/**
 * BuktiBayar - bukti transfer yang diunggah customer dari portal (v1.5.0).
 *
 * Aturan penting:
 *  - Mengunggah bukti TIDAK mengubah tagihan. Pembayaran baru tercatat setelah admin menyetujui,
 *    jadi tidak ada cara bagi customer (atau orang yang menebak PIN) memalsukan "lunas".
 *  - Berkas disimpan di storage/proofs (di luar folder publik, ditutup .htaccess) dan hanya bisa dibuka
 *    admin yang berhak atau customer pemiliknya lewat halaman yang memeriksa hak akses.
 *  - Gambar dibuat ulang lewat GD (membuang EXIF/isi tersembunyi) dan diperkecil.
 *  - Saat disetujui, admin diarahkan mencocokkan dengan mutasi bank yang sama nominalnya supaya uang yang
 *    sama tidak tercatat dua kali (sekali dari bukti, sekali dari impor mutasi).
 */
class BuktiBayar
{
    /** Label untuk ADMIN. v1.9.2: 'diakui' = Approved (bukti diterima, TANPA mencatat pembayaran); 'disetujui' diganti nama agar tidak mirip. */
    public const STATUS = ['menunggu' => 'Menunggu dicek', 'diakui' => 'Approved', 'disetujui' => 'Pembayaran dicatat', 'ditolak' => 'Ditolak'];
    /** Label untuk CUSTOMER (kalimat sengaja tidak terbaca seperti "sudah lunas"). */
    public const STATUS_CUSTOMER = ['menunggu' => 'Menunggu dicek', 'diakui' => 'Bukti diterima ✓', 'disetujui' => 'Pembayaran dicatat ✓', 'ditolak' => 'Ditolak'];
    public const KET_CUSTOMER = ['diakui' => 'Admin sudah menerima buktimu. Tagihan akan berubah setelah uangnya terlihat di rekening dan dicatat.'];
    public const MAKS_MENUNGGU = 5;
    public const MAKS_PER_HARI = 8;
    public const MAKS_BYTES = 8388608; // 8 MB

    /** Pilihan urutan daftar bukti (v1.7.9): tanggal transaksi = tanggal transfer, tanggal input = saat bukti dikirim. */
    public const URUT = [
        'bawaan'     => 'Bawaan (menunggu dulu)',
        'nama_az'    => 'Nama customer A–Z',
        'tgl_baru'   => 'Tanggal transaksi: terbaru',
        'tgl_lama'   => 'Tanggal transaksi: terlama',
        'input_baru' => 'Tanggal input: terbaru',
        'input_lama' => 'Tanggal input: terlama',
    ];

    /** Potongan ORDER BY (alias: p = payment_proofs, c = customers). */
    public static function urutSql(string $urut): string
    {
        return match ($urut) {
            'nama_az'    => 'LOWER(COALESCE(c.invoice_name, p.sender_name, \'\')) ASC, p.id DESC',
            'tgl_baru'   => 'p.paid_date DESC, p.id DESC',
            'tgl_lama'   => 'p.paid_date ASC, p.id ASC',
            'input_baru' => 'p.created_at DESC, p.id DESC',
            'input_lama' => 'p.created_at ASC, p.id ASC',
            default      => "CASE p.status WHEN 'menunggu' THEN 0 ELSE 1 END, p.id DESC",
        };
    }

    public static function dir(): string { return STORAGE_PATH . '/proofs'; }

    public static function find(int $id): ?array { return Db::first('SELECT * FROM payment_proofs WHERE id = ?', [$id]); }

    public static function jumlahMenunggu(?int $tripId = null): int
    {
        try { return (int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE status = 'menunggu' AND trip_id = ?", [$tripId ?? TripKerja::id()], 0); }
        catch (Throwable $e) { return 0; }
    }

    public static function untukCustomer(int $cid, int $limit = 20): array
    {
        return Db::all('SELECT p.*, i.number AS invoice_number FROM payment_proofs p LEFT JOIN invoices i ON i.id = p.invoice_id
                        WHERE p.customer_id = ? ORDER BY p.id DESC LIMIT ' . (int)$limit, [$cid]);
    }

    public static function untukInvoice(int $cid, int $invoiceId, int $limit = 10): array
    {
        return Db::all('SELECT * FROM payment_proofs WHERE customer_id = ? AND invoice_id = ? ORDER BY id DESC LIMIT ' . (int)$limit, [$cid, $invoiceId]);
    }

    /**
     * Simpan bukti dari portal.
     * @param array  $in    amount, paid_date, sender_name, note, invoice_id
     * @param string $field nama field file di $_FILES
     * @throws InvalidArgumentException|RuntimeException pesan ramah untuk customer
     */
    public static function kirim(array $c, array $in, string $field = 'bukti'): int
    {
        $cid = (int)$c['id'];
        if (Batas::penuh('bukti:' . $cid, self::MAKS_PER_HARI, 86400)) {
            throw new RuntimeException('Hari ini sudah banyak bukti yang kamu kirim. Coba lagi besok, atau chat admin.');
        }
        if ((int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE customer_id = ? AND status = 'menunggu'", [$cid], 0) >= self::MAKS_MENUNGGU) {
            throw new RuntimeException('Masih ada ' . self::MAKS_MENUNGGU . ' bukti yang menunggu dicek admin. Tunggu dicek dulu ya, atau chat admin.');
        }

        $invId = (int)($in['invoice_id'] ?? 0);
        if ($invId) {
            $inv = InvoiceRepo::find($invId);
            if (!$inv || (int)$inv['customer_id'] !== $cid || !empty($inv['deleted_at']) || $inv['status'] === 'batal') $invId = 0;
        }

        $jumlah = Util::idr(Util::parseHarga($in['amount'] ?? 0));
        if ($jumlah < 1000) throw new InvalidArgumentException('Isi nominal yang kamu transfer (minimal Rp1.000).');
        if ($jumlah > 500000000) throw new InvalidArgumentException('Nominal terlalu besar. Cek lagi angkanya, atau chat admin.');

        $tgl = (string)($in['paid_date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) || !checkdate((int)substr($tgl, 5, 2), (int)substr($tgl, 8, 2), (int)substr($tgl, 0, 4))) {
            throw new InvalidArgumentException('Tanggal transfer tidak valid.');
        }
        if ($tgl > Util::today()) throw new InvalidArgumentException('Tanggal transfer tidak boleh di masa depan.');
        if ($tgl < Util::addDays(Util::today(), -60)) throw new InvalidArgumentException('Tanggal transfer terlalu lama (lebih dari 60 hari). Chat admin ya.');

        [$rel, $hash] = self::simpanBerkas($field);
        Batas::catat('bukti:' . $cid);   // dihitung hanya bila bukti benar-benar tersimpan (salah isi tidak menghabiskan jatah)

        $id = Db::insert('payment_proofs', [
            'customer_id' => $cid, 'invoice_id' => $invId ?: null, 'amount' => $jumlah, 'paid_date' => $tgl,
            'sender_name' => mb_substr(trim((string)($in['sender_name'] ?? '')), 0, 190),
            'note' => mb_substr(trim((string)($in['note'] ?? '')), 0, 500),
            'file_path' => $rel, 'file_hash' => $hash, 'status' => 'menunggu',
            // v1.9.2: nominal yang terbaca dari gambar di browser customer — hanya SARAN untuk admin (bisa saja diutak-atik), kepastian tetap dari mutasi bank
            'ocr_amount' => ($oa = Util::idr(Util::parseHarga($in['ocr_amount'] ?? 0))) >= 1000 && $oa <= 500000000 ? $oa : null,
            'ocr_conf' => in_array((string)($in['ocr_conf'] ?? ''), ['tinggi', 'sedang', 'rendah'], true) && $oa >= 1000 ? (string)$in['ocr_conf'] : '',
            'ip' => Util::ip(), 'created_at' => Util::now(), 'updated_at' => Util::now(),
            // v1.7.9: buku trip — ikut trip invoice yang dituju; kalau tanpa invoice, trip yang sedang berjalan
            'trip_id' => $invId ? TripRepo::tripInvoice($invId) : TripRepo::bawaan(),
        ]);
        Audit::log('bukti_bayar_masuk', 'payment_proof', $id, null, ['customer_id' => $cid, 'invoice_id' => $invId, 'amount' => $jumlah], 'Customer mengirim bukti transfer');
        return $id;
    }

    /** Validasi gambar, buat ulang dengan GD, simpan di storage/proofs/YYYYMM/. @return array [path relatif, sha256 berkas asli] */
    private static function simpanBerkas(string $field): array
    {
        if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Pilih foto / screenshot bukti transfernya dulu.');
        }
        $f = $_FILES[$field];
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new InvalidArgumentException('Ukuran foto terlalu besar (maksimal 8 MB).');
        if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Foto gagal diunggah (kode ' . $f['error'] . '). Coba lagi.');
        if ($f['size'] > self::MAKS_BYTES) throw new InvalidArgumentException('Ukuran foto terlalu besar (maksimal 8 MB).');
        $info = @getimagesize($f['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new InvalidArgumentException('Berkas harus berupa gambar JPG, PNG, atau WEBP (screenshot / foto bukti transfer).');
        }
        if ($info[0] * $info[1] > 16000000) throw new InvalidArgumentException('Resolusi gambar terlalu besar. Coba screenshot ulang atau perkecil fotonya.');
        @ini_set('memory_limit', '256M');
        $hash = hash_file('sha256', $f['tmp_name']);

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']),
            IMAGETYPE_PNG  => @imagecreatefrompng($f['tmp_name']),
            default        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false,
        };
        if (!$src) throw new InvalidArgumentException('Gambar tidak bisa dibaca. Coba screenshot ulang bukti transfernya.');
        // putar sesuai EXIF (foto dari HP) sebelum metadata dibuang
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $ex = @exif_read_data($f['tmp_name']);
            $o = (int)($ex['Orientation'] ?? 1);
            $sudut = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($sudut) { $r = @imagerotate($src, $sudut, 0); if ($r) { imagedestroy($src); $src = $r; } }
        }
        $w = imagesx($src); $h = imagesy($src); $maks = 1600;
        if (max($w, $h) > $maks) {
            $k = $maks / max($w, $h);
            $dst = imagecreatetruecolor((int)round($w * $k), (int)round($h * $k));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
            imagedestroy($src); $src = $dst;
        } else {
            // pastikan truecolor + latar putih (PNG transparan)
            $dst = imagecreatetruecolor($w, $h); imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopy($dst, $src, 0, 0, 0, 0, $w, $h); imagedestroy($src); $src = $dst;
        }

        $sub = date('Ym');
        $dir = self::dir() . '/' . $sub;
        Util::ensureDir($dir);
        self::lindungiFolder();
        $nama = date('d') . '_' . bin2hex(random_bytes(10)) . '.jpg';
        if (!imagejpeg($src, $dir . '/' . $nama, 82)) { imagedestroy($src); throw new RuntimeException('Tidak dapat menyimpan foto ke server.'); }
        imagedestroy($src);
        @chmod($dir . '/' . $nama, 0640);
        return [$sub . '/' . $nama, $hash];
    }

    /** storage/proofs wajib tidak bisa diakses langsung dari web, apa pun konfigurasi server. */
    private static function lindungiFolder(): void
    {
        $d = self::dir();
        Util::ensureDir($d);
        $f = $d . '/.htaccess';
        if (!is_file($f)) @file_put_contents($f, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n");
        $i = $d . '/index.html';
        if (!is_file($i)) @file_put_contents($i, '');
    }

    /** Lokasi berkas di disk (null bila tidak ada / mencoba keluar folder). */
    public static function berkas(array $p): ?string
    {
        $rel = (string)($p['file_path'] ?? '');
        if (!preg_match('~^\d{6}/[A-Za-z0-9_]+\.jpg$~', $rel)) return null;
        $path = self::dir() . '/' . $rel;
        return is_file($path) ? $path : null;
    }

    /** Bukti lain dengan berkas yang sama persis (kemungkinan dikirim ulang / dipakai dua kali). */
    public static function kembar(array $p): array
    {
        if (empty($p['file_hash'])) return [];
        return Db::all('SELECT p.id, p.status, p.created_at, c.invoice_name FROM payment_proofs p LEFT JOIN customers c ON c.id = p.customer_id
                        WHERE p.file_hash = ? AND p.id <> ? ORDER BY p.id', [$p['file_hash'], (int)$p['id']]);
    }

    /** Mutasi bank masuk yang belum dicocokkan, nominalnya sama dan tanggalnya berdekatan. */
    public static function kandidatMutasi(array $p): array
    {
        $tgl = (string)($p['paid_date'] ?? Util::today());
        $baris = Db::all("SELECT * FROM bank_transactions WHERE direction = 'CR' AND status = 'unmatched' AND trip_id = ?
                        AND ABS(amount - ?) < 0.5 AND tx_date BETWEEN ? AND ? ORDER BY tx_date DESC, id DESC LIMIT 8",
            [(int)($p['trip_id'] ?? 0), (float)$p['amount'], Util::addDays($tgl, -4), Util::addDays($tgl, 5)]);
        // Seberapa mirip nama di mutasi dengan nama customer / nama pengirim di bukti — supaya admin tidak
        // mencocokkan uang orang lain ke customer ini. Hanya petunjuk: keputusan tetap di admin.
        $nama = [];
        if (!empty($p['customer_id'])) {
            $c = CustomerRepo::find((int)$p['customer_id']);
            if ($c) { $nama[] = (string)$c['invoice_name']; if (!empty($c['real_name'])) $nama[] = (string)$c['real_name']; }
            foreach (CustomerRepo::aliases((int)$p['customer_id']) as $al) $nama[] = (string)($al['alias'] ?? '');
        }
        if (!empty($p['sender_name'])) $nama[] = (string)$p['sender_name'];
        foreach ($baris as &$b) {
            $b['existing_payment_id'] = 0;
            $b['mirip'] = 0.0;
            $pengirim = trim((string)($b['sender_name'] ?: $b['description']));
            foreach ($nama as $n) if (trim($n) !== '' && $pengirim !== '') $b['mirip'] = max($b['mirip'], Util::similarPct($n, $pengirim));
        }
        unset($b);

        $sudahDicatat = Db::all("SELECT bt.*, py.id AS existing_payment_id, py.invoice_id AS existing_invoice_id,
                                    i.number AS existing_invoice_number, py.amount AS existing_payment_amount,
                                    (SELECT p2.id FROM payment_proofs p2 WHERE p2.payment_id = py.id AND p2.status = 'disetujui'
                                     ORDER BY p2.id LIMIT 1) AS existing_proof_id
                                 FROM payments py
                                 JOIN bank_transactions bt ON bt.id = py.bank_tx_id
                                 LEFT JOIN invoices i ON i.id = py.invoice_id
                                 WHERE py.customer_id = ? AND ABS(py.amount - ?) < 0.5 AND py.voided_at IS NULL
                                   AND bt.direction = 'CR' AND bt.tx_date BETWEEN ? AND ?
                                   AND py.trip_id = ? AND bt.trip_id = ?
                                 ORDER BY bt.tx_date DESC, py.id DESC LIMIT 8",
            [(int)($p['customer_id'] ?? 0), (float)$p['amount'], Util::addDays($tgl, -4), Util::addDays($tgl, 5),
             (int)($p['trip_id'] ?? 0), (int)($p['trip_id'] ?? 0)]);
        $sudahDicatatIds = [];
        foreach ($sudahDicatat as &$b) {
            $b['existing_payment_id'] = (int)$b['existing_payment_id'];
            $b['existing_invoice_matches'] = empty($p['invoice_id'])
                || (int)($b['existing_invoice_id'] ?? 0) === (int)$p['invoice_id'];
            $b['mirip'] = 0.0;
            $pengirim = trim((string)($b['sender_name'] ?: $b['description']));
            foreach ($nama as $n) if (trim($n) !== '' && $pengirim !== '') $b['mirip'] = max($b['mirip'], Util::similarPct($n, $pengirim));
            $sudahDicatatIds[(int)$b['id']] = true;
        }
        unset($b);
        $baris = array_values(array_filter($baris, fn($b) => !isset($sudahDicatatIds[(int)$b['id']])));
        usort($baris, fn($x, $y) => $y['mirip'] <=> $x['mirip']);
        return array_merge($sudahDicatat, $baris);
    }

    /** Kaitkan bukti customer ke pembayaran yang sudah tercatat dari mutasi yang sama. */
    public static function hubungkanKePembayaran(int $proofId, int $paymentId): int
    {
        return (int)Db::transaction(function () use ($proofId, $paymentId) {
            Db::val('SELECT id FROM payment_proofs WHERE id = ?' . Db::kunci(), [$proofId], 0);
            $p = self::find($proofId);
            $payment = PaymentRepo::find($paymentId);
            if (!$p || !in_array((string)$p['status'], ['menunggu', 'diakui'], true) || !empty($p['payment_id'])) {
                throw new RuntimeException('Bukti ini sudah diproses atau sudah ditautkan.');
            }
            if (!$payment || !empty($payment['voided_at']) || (int)$payment['bank_tx_id'] <= 0) {
                throw new RuntimeException('Pembayaran aktif dari mutasi bank tidak ditemukan.');
            }
            if ((int)$payment['customer_id'] !== (int)$p['customer_id']
                || abs((float)$payment['amount'] - (float)$p['amount']) >= 0.5
                || (int)$payment['trip_id'] !== (int)$p['trip_id']
                || (!empty($p['invoice_id']) && (int)($payment['invoice_id'] ?? 0) !== (int)$p['invoice_id'])) {
                throw new RuntimeException('Bukti dan pembayaran tidak cocok pada customer, nominal, trip, atau invoice.');
            }
            $tx = Db::first('SELECT * FROM bank_transactions WHERE id = ?', [(int)$payment['bank_tx_id']]);
            $tgl = (string)($p['paid_date'] ?? '');
            if (!$tx || (string)$tx['direction'] !== 'CR'
                || (int)$tx['trip_id'] !== (int)$p['trip_id']
                || (float)$tx['amount'] + 0.5 < (float)$payment['amount']
                || (string)$tx['tx_date'] < Util::addDays($tgl, -4)
                || (string)$tx['tx_date'] > Util::addDays($tgl, 5)) {
                throw new RuntimeException('Mutasi bank pada pembayaran tidak cocok dengan tanggal/nominal bukti.');
            }
            if ((int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE payment_id = ? AND status = 'disetujui' AND id <> ?",
                [$paymentId, $proofId], 0) > 0) {
                throw new RuntimeException('Pembayaran ini sudah memiliki bukti customer lain yang tercatat.');
            }
            $now = Util::now();
            $n = Db::run("UPDATE payment_proofs SET status = 'disetujui', payment_id = ?, bank_tx_id = ?,
                          reviewed_by = ?, reviewed_at = ?, updated_at = ?
                          WHERE id = ? AND status IN ('menunggu','diakui') AND (payment_id IS NULL OR payment_id = 0)",
                [$paymentId, (int)$payment['bank_tx_id'], Auth::username(), $now, $now, $proofId])->rowCount();
            if ($n !== 1) throw new RuntimeException('Bukti sudah berubah; muat ulang halaman lalu cek statusnya.');
            Audit::log('bukti_bayar_dihubungkan', 'payment_proof', $proofId, null,
                ['payment_id' => $paymentId, 'bank_tx_id' => (int)$payment['bank_tx_id']],
                'Bukti customer ditautkan ke pembayaran yang sudah tercatat; tidak membuat pembayaran baru');
            return $paymentId;
        });
    }

    /**
     * Admin menyetujui: mencatat pembayaran sungguhan lewat PaymentRepo::record (aturan yang sama dengan input manual).
     * @param array $d amount, paid_at, method, bank_tx_id (opsional), sender_name
     */
    public static function setujui(int $id, array $d): int
    {
        $p = self::find($id);
        if (!$p) throw new RuntimeException('Bukti tidak ditemukan.');
        if (!in_array($p['status'], ['menunggu', 'diakui'], true)) throw new RuntimeException('Bukti ini sudah diproses (' . (self::STATUS[$p['status']] ?? $p['status']) . ').');
        return Db::transaction(function () use ($p, $d, $id) {
            // kunci atomik: hanya satu permintaan yang bisa "mengklaim" bukti ini (klik ganda / dua admin bersamaan)
            $klaim = Db::run("UPDATE payment_proofs SET status = 'diproses', updated_at = ? WHERE id = ? AND status IN ('menunggu', 'diakui')", [Util::now(), $id])->rowCount();
            if ($klaim !== 1) throw new RuntimeException('Bukti ini sedang / sudah diproses oleh admin lain.');
            $jumlah = Util::idr(Util::parseHarga($d['amount'] ?? $p['amount']));
            $invId = (int)($p['invoice_id'] ?? 0);
            $inv = $invId ? InvoiceRepo::find($invId) : null;
            $jenis = ($inv && $jumlah + 0.5 >= (float)$inv['balance'] && (float)$inv['balance'] > 0) ? 'pelunasan' : ($inv ? 'sebagian' : 'dp');
            $bankTx = (int)($d['bank_tx_id'] ?? 0);
            if (!$bankTx && empty($d['konfirmasi_pembayaran_baru'])
                && Db::val("SELECT COUNT(*) FROM payments py JOIN bank_transactions bt ON bt.id = py.bank_tx_id
                            WHERE py.customer_id = ? AND ABS(py.amount - ?) < 0.5 AND py.voided_at IS NULL
                              AND bt.direction = 'CR' AND bt.tx_date BETWEEN ? AND ?
                              AND py.trip_id = ? AND bt.trip_id = ?",
                    [(int)$p['customer_id'], (float)$p['amount'], Util::addDays((string)$p['paid_date'], -4), Util::addDays((string)$p['paid_date'], 5),
                     (int)$p['trip_id'], (int)$p['trip_id']], 0)) {
                throw new RuntimeException('Pembayaran dengan nominal dan tanggal serupa sudah tercatat dari mutasi bank. Tautkan bukti ke pembayaran tersebut, atau konfirmasi bahwa ini transfer yang berbeda.');
            }
            if ($bankTx) {
                $tx = Db::first("SELECT id, direction, trip_id FROM bank_transactions WHERE id = ?", [$bankTx]);
                if (!$tx || (string)$tx['direction'] !== 'CR') throw new RuntimeException('Mutasi yang dipilih bukan uang masuk.');
                if ((int)$tx['trip_id'] !== (int)$p['trip_id']) throw new RuntimeException('Mutasi berada di buku trip lain. Pilih mutasi dari trip yang sama.');
            }
            $payId = PaymentRepo::record([
                'customer_id' => (int)$p['customer_id'], 'invoice_id' => $invId ?: null, 'bank_tx_id' => $bankTx ?: null,
                'amount' => $jumlah, 'kind' => $jenis, 'method' => (string)($d['method'] ?? 'BCA'),
                'sender_name' => (string)($d['sender_name'] ?? $p['sender_name']), 'paid_at' => (string)($d['paid_at'] ?? $p['paid_date']),
                'note' => 'Bukti transfer dari portal #' . $id . ($bankTx ? '' : ' (belum dicocokkan dengan mutasi bank)'),
            ]);
            Db::update('payment_proofs', ['status' => 'disetujui', 'payment_id' => $payId, 'bank_tx_id' => $bankTx ?: null,
                'reviewed_by' => Auth::username(), 'reviewed_at' => Util::now(), 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
            Audit::log('bukti_bayar_disetujui', 'payment_proof', $id, null, ['payment_id' => $payId, 'amount' => $jumlah], 'Bukti transfer disetujui');
            return $payId;
        });
    }

    public static function tolak(int $id, string $alasan): void
    {
        $p = self::find($id);
        if (!$p) throw new RuntimeException('Bukti tidak ditemukan.');
        if (!in_array($p['status'], ['menunggu', 'diakui'], true)) throw new RuntimeException('Bukti ini sudah diproses.');
        $alasan = trim($alasan);
        if ($alasan === '') throw new InvalidArgumentException('Tulis alasan penolakan supaya customer tahu apa yang perlu diperbaiki.');
        $n = Db::run("UPDATE payment_proofs SET status = 'ditolak', reject_reason = ?, reviewed_by = ?, reviewed_at = ?, updated_at = ? WHERE id = ? AND status IN ('menunggu', 'diakui')",
            [mb_substr($alasan, 0, 500), Auth::username(), Util::now(), Util::now(), $id])->rowCount();
        if ($n !== 1) throw new RuntimeException('Bukti ini sudah diproses.');
        Audit::log('bukti_bayar_ditolak', 'payment_proof', $id, null, ['alasan' => $alasan], 'Bukti transfer ditolak');
    }

    /**
     * v1.9.2: "Approved" — admin menyatakan bukti sudah DITERIMA dan dilihat, tanpa mencatat pembayaran apa pun
     * (angka invoice tidak berubah). Customer melihat "Bukti diterima ✓". Pembayaran dicatat nanti lewat setujui()
     * saat uangnya terlihat di mutasi bank.
     */
    public static function akui(int $id): void
    {
        $p = self::find($id);
        if (!$p) throw new RuntimeException('Bukti tidak ditemukan.');
        $n = Db::run("UPDATE payment_proofs SET status = 'diakui', reviewed_by = ?, reviewed_at = ?, updated_at = ? WHERE id = ? AND status = 'menunggu'",
            [Auth::username(), Util::now(), Util::now(), $id])->rowCount();
        if ($n !== 1) throw new RuntimeException('Bukti ini sudah diproses (' . (self::STATUS[$p['status']] ?? $p['status']) . ').');
        Audit::log('bukti_bayar_diakui', 'payment_proof', $id, null, ['amount' => (float)$p['amount']], 'Bukti diterima (Approved) — pembayaran belum dicatat');
    }

    /** Approved banyak bukti sekaligus. @return int jumlah yang berhasil */
    public static function akuiBanyak(array $ids): int
    {
        $n = 0;
        foreach (array_values(array_unique(array_filter(array_map('intval', $ids)))) as $id) {
            try { self::akui($id); $n++; } catch (Throwable $e) { /* sudah diproses admin lain: lewati */ }
        }
        return $n;
    }

    public static function jumlahDiakui(?int $tripId = null): int
    {
        try {
            if ($tripId === null) return (int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE status = 'diakui'", [], 0);
            return (int)Db::val("SELECT COUNT(*) FROM payment_proofs WHERE status = 'diakui' AND trip_id = ?", [$tripId], 0);
        } catch (Throwable $e) { return 0; }
    }

    /** Perbandingan nominal diketik vs nominal terbaca dari gambar: 'cocok' | 'beda' | 'tidak_terbaca'. */
    public static function banding(array $p): string
    {
        $oa = (float)($p['ocr_amount'] ?? 0);
        if ($oa < 1000) return 'tidak_terbaca';
        return abs($oa - (float)$p['amount']) < 0.5 ? 'cocok' : 'beda';
    }
}
