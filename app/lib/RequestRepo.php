<?php
/**
 * RequestRepo — request barang jastip dari customer.
 *
 * Alur:
 *   baru       → masuk dari portal (atau dicatat admin dari chat WA)
 *   followup   → admin sudah menghubungi customer lewat WhatsApp
 *   dicari     → barang MASIH DICARI (belum pasti ada / tidak ada); customer dikabari, lalu diputuskan nanti
 *   ada        → barang tersedia: dibuatkan order dan masuk invoice customer (baru / lama)
 *   tidak_ada  → barang tidak tersedia
 */
class RequestRepo
{
    public const STATUS = [
        'baru'      => 'Baru',
        'followup'  => 'Sudah di-followup',
        'dicari'    => 'Masih dicari',
        'ada'       => 'Ada · masuk invoice',
        'tidak_ada' => 'Tidak ada',
    ];

    /** batas request dari portal per alamat IP per jam (mencegah spam) */
    public const BATAS_PER_JAM = 25;

    /**
     * v44: Ambil daftar seluruh foto (1 s/d 5 foto) milik satu baris request barang.
     * @return list<string>
     */
    public static function daftarFoto(array $r): array
    {
        $out = [];
        if (!empty($r['photos_json'])) {
            $j = json_decode((string)$r['photos_json'], true);
            if (is_array($j)) {
                foreach ($j as $p) {
                    $p = trim((string)$p);
                    if ($p !== '' && !in_array($p, $out, true)) $out[] = $p;
                }
            }
        }
        if (!empty($r['photo'])) {
            foreach (explode('|', (string)$r['photo']) as $p) {
                $p = trim($p);
                if ($p !== '' && !in_array($p, $out, true)) $out[] = $p;
            }
        }
        return array_slice($out, 0, 5);
    }

    public static function fotoUtama(array $r): string
    {
        $d = self::daftarFoto($r);
        return $d[0] ?? '';
    }

    public static function find(int $id): ?array
    {
        return Db::first('SELECT * FROM customer_requests WHERE id = ?', [$id]);
    }

    /** Pilihan urutan daftar request (v1.7.9). */
    public const URUT = [
        'bawaan'     => 'Bawaan (prioritas dulu)',
        'nama_az'    => 'Nama customer A–Z',
        'barang_az'  => 'Nama barang A–Z',
        'tgl_baru'   => 'Tanggal request: terbaru',
        'tgl_lama'   => 'Tanggal request: terlama',
        'input_baru' => 'Tanggal input: terbaru',
        'input_lama' => 'Tanggal input: terlama',
    ];

    /** Potongan ORDER BY (alias tabel: r). */
    public static function urutSql(string $urut): string
    {
        $tgl = "COALESCE(r.req_date, SUBSTR(r.created_at,1,10))";
        return match ($urut) {
            'nama_az'    => 'LOWER(r.nama) ASC, r.id ASC',
            'barang_az'  => 'LOWER(r.item_name) ASC, r.id ASC',   // v30: barang sama → yang request duluan di atas
            'tgl_baru'   => $tgl . ' DESC, r.id DESC',
            'tgl_lama'   => $tgl . ' ASC, r.id ASC',
            'input_baru' => 'r.created_at DESC, r.id DESC',
            'input_lama' => 'r.created_at ASC, r.id ASC',
            default      => "CASE r.status WHEN 'baru' THEN 0 WHEN 'followup' THEN 1 WHEN 'dicari' THEN 2 ELSE 3 END, r.id ASC",   // v30: urutan masuk (yang duluan di atas)
        };
    }

    public static function jumlahBaru(?int $tripId = null): int
    {
        try { return (int)Db::val("SELECT COUNT(*) FROM customer_requests WHERE status = 'baru' AND trip_id = ?", [$tripId ?? TripKerja::id()], 0); }
        catch (Throwable $e) { return 0; }
    }

    /**
     * Simpan request baru.
     * @param array $d nama, wa, item_name, notes, photo, source (portal|admin)
     */
    /** Batas spam dari portal (dicek juga SEBELUM foto diunggah supaya tidak menumpuk file). */
    public static function cekBatas(): void
    {
        $sejam = date('Y-m-d H:i:s', time() - 3600);
        $n = (int)Db::val('SELECT COUNT(*) FROM customer_requests WHERE ip = ? AND created_at >= ?', [Util::ip(), $sejam], 0);
        if ($n >= self::BATAS_PER_JAM) {
            throw new RuntimeException('Request dari perangkat ini sudah banyak dalam satu jam terakhir. Coba lagi nanti atau chat admin lewat WhatsApp ya.');
        }
    }

    /**
     * v44: Buat banyak request barang sekaligus (maksimal 10 barang dalam 1 kali kirim).
     * Setiap barang memiliki nama, qty, foto opsional, dan catatan opsional sendiri.
     * Pengecekan rate-limit cekBatas() dilakukan cukup 1 kali per kiriman.
     *
     * @param array $umum [customer_id, customer_name, wa, oleh_admin, sumber, req_date, trip_id]
     * @param list<array{item_name:string,qty?:int,photo?:string,notes?:string,est_price?:mixed}> $items
     * @return int[] Daftar ID request yang berhasil disimpan
     */
    public static function buatBanyak(array $umum, array $items): array
    {
        $bersih = [];
        foreach ($items as $it) {
            $namaBrg = trim((string)($it['item_name'] ?? ''));
            if ($namaBrg === '') continue;
            $qtyRaw = trim((string)($it['qty'] ?? ''));
            $qtyNum = ($qtyRaw === '' || (int)$qtyRaw <= 0) ? 1 : max(1, min(999, (int)$qtyRaw));
            $fotos = [];
            if (!empty($it['photos']) && is_array($it['photos'])) {
                foreach ($it['photos'] as $fp) {
                    $fp = trim((string)$fp);
                    if ($fp !== '') $fotos[] = $fp;
                }
            }
            if (!$fotos && !empty($it['photo'])) {
                $fotos[] = trim((string)$it['photo']);
            }
            $fotos = array_slice(array_values(array_unique($fotos)), 0, 5);
            $bersih[] = [
                'item_name' => $namaBrg,
                'qty'       => $qtyNum,
                'photo'     => $fotos[0] ?? '',
                'photos'    => $fotos,
                'notes'     => trim((string)($it['notes'] ?? '')),
                'est_price' => $it['est_price'] ?? 0,
            ];
            if (count($bersih) >= 3) break;
        }
        if (!$bersih) {
            throw new InvalidArgumentException('Nama barang wajib diisi minimal 1 barang.');
        }

        $source = ($umum['source'] ?? 'portal') === 'admin' ? 'admin' : 'portal';
        if ($source === 'portal' && empty($umum['oleh_admin'])) {
            self::cekBatas();
        }

        $ids = [];
        $cid = (int)($umum['customer_id'] ?? 0);
        foreach ($bersih as $idx => $it) {
            $idBaru = self::buat(array_merge($umum, $it, [
                'tanpa_batas' => true,
            ]));
            $ids[] = $idBaru;
            // Pastikan customer_id hasil matchOrCreate di item ke-1 dipakai juga oleh item ke-2..10
            if ($idx === 0 && $cid <= 0) {
                $rPertama = self::find($idBaru);
                if ($rPertama && (int)($rPertama['customer_id'] ?? 0) > 0) {
                    $umum['customer_id'] = (int)$rPertama['customer_id'];
                }
            }
        }
        return $ids;
    }


    public static function buat(array $d): int
    {
        $nama   = trim(preg_replace('/\s+/', ' ', (string)($d['nama'] ?? ($d['customer_name'] ?? ''))));
        $barang = trim(preg_replace('/\s+/', ' ', (string)($d['item_name'] ?? '')));
        if ($nama === '')   throw new InvalidArgumentException('Nama wajib diisi.');
        if ($barang === '') throw new InvalidArgumentException('Nama barang wajib diisi.');
        if (mb_strlen($nama) > 120 || mb_strlen($barang) > 250) throw new InvalidArgumentException('Tulisan terlalu panjang.');

        $wa = Util::normPhone((string)($d['wa'] ?? ''));
        if ($wa !== '' && !Util::phoneValid($wa)) throw new InvalidArgumentException('Nomor WhatsApp tidak valid. Contoh: 0812xxxxxxx');

        $source = ($d['source'] ?? 'portal') === 'admin' ? 'admin' : 'portal';
        if ($source === 'portal' && empty($d['tanpa_batas'])) self::cekBatas();

        // v30: customer yang sedang masuk (chat) dipakai langsung; tamu dicocokkan lewat nomor WA (lebih pasti) lalu nama identik
        $c = !empty($d['customer_id']) ? CustomerRepo::resolve((int)$d['customer_id']) : null;
        if (!$c && $wa !== '') $c = Daftar::pemilikWa($wa);
        if (!$c) $c = CustomerRepo::byNorm($nama);   // cocokkan otomatis ke customer yang namanya identik (hanya saran, bisa diganti admin)
        $fotosArr = [];
        if (!empty($d['photos']) && is_array($d['photos'])) {
            foreach ($d['photos'] as $fp) {
                $fp = trim((string)$fp);
                if ($fp !== '') $fotosArr[] = $fp;
            }
        }
        if (!$fotosArr && !empty($d['photo'])) {
            $fotosArr[] = trim((string)$d['photo']);
        }
        $fotosArr = array_slice(array_values(array_unique($fotosArr)), 0, 5);
        $fotoUtama = $fotosArr[0] ?? '';
        $qtyRaw = trim((string)($d['qty'] ?? ''));
        $qtyFinal = ($qtyRaw === '' || (int)$qtyRaw <= 0) ? 1 : max(1, min(999, (int)$qtyRaw));
        $rowCr = [
            'customer_id' => $c ? (int)$c['id'] : 0,
            'nama'        => $nama,
            'wa'          => $wa !== '' ? $wa : (string)($c['wa'] ?? ''),
            'item_name'   => $barang,
            'photo'       => $fotoUtama,
            'notes'       => trim((string)($d['notes'] ?? '')),
            'source'      => $source,
            'status'      => 'baru',
            'qty'         => $qtyFinal,
            'price'       => 0,
            'ip'          => Util::ip(),
            'ref_code'    => $c ? '' : Referral::normKode((string)($d['ref_code'] ?? '')),
            'trip_id'     => TripRepo::bawaan(),
            'req_date'    => (isset($d['req_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['req_date']) && (string)$d['req_date'] <= Util::today()) ? (string)$d['req_date'] : Util::today(),
            'created_at'  => Util::now(),
            'updated_at'  => Util::now(),
        ];
        if ($fotosArr && in_array('photos_json', Db::columns('customer_requests'), true)) {
            $rowCr['photos_json'] = json_encode($fotosArr, JSON_UNESCAPED_SLASHES);
        } elseif (count($fotosArr) > 1) {
            $gabung = implode('|', $fotosArr);
            if (strlen($gabung) <= 255) $rowCr['photo'] = $gabung;
        }
        $id = Db::insert('customer_requests', $rowCr);
        Audit::log('request_dibuat', 'request', $id, null, ['nama' => $nama, 'barang' => $barang, 'sumber' => $source]);
        return $id;
    }

    // ------------------------------------------------------------------ v30 #11: request ↔ chat MinJi

    /** Templat pesan chat (bisa diubah di Chat › Pengaturan). {nama} {barang} {qty} {harga} {no_invoice} {catatan} {minji} */
    public const TPL_CHAT = [
        'fu'     => ['Follow up', "Halo kak {nama} 👋 Soal request kakak: {barang}. Kami sedang cek ketersediaannya ya. Ada detail tambahan (varian / ukuran / jumlah)? 🙏"],
        'ada'    => ['Barang ada', "Kabar baik kak {nama}! {barang} ADA ✅ Sudah kami masukkan ke invoice {no_invoice} ({qty} × {harga}). Cek di halaman invoice ya 🙏"],
        'tidak'  => ['Tidak ada', "Maaf kak {nama}, {barang} tidak tersedia 😢 {catatan}\nTerima kasih sudah request, nanti kami kabari kalau ada lagi ya 🙏"],
        'dicari' => ['Masih dicari', "Kak {nama}, {barang} masih kami cari ya 🔍 Nanti {minji} kabari lagi di sini."],
    ];

    public static function tplChat(string $k): string
    {
        $t = trim(Settings::get('chat_tpl_req_' . $k, ''));
        return $t !== '' ? $t : (self::TPL_CHAT[$k][1] ?? '');
    }

    public static function isiChat(string $k, array $r, ?string $teks = null): string
    {
        $no = (int)($r['invoice_id'] ?? 0) ? (string)Db::val('SELECT number FROM invoices WHERE id = ?', [(int)$r['invoice_id']], '') : '';
        $nama = (int)$r['customer_id'] ? (string)Db::val('SELECT invoice_name FROM customers WHERE id = ?', [(int)$r['customer_id']], $r['nama']) : (string)$r['nama'];
        return trim(strtr($teks ?? self::tplChat($k), [
            '{nama}' => explode(' ', trim($nama))[0], '{barang}' => (string)$r['item_name'], '{qty}' => (string)max(1, (int)$r['qty']),
            '{harga}' => Util::rp($r['price'] ?? 0), '{no_invoice}' => $no, '{catatan}' => trim((string)($r['admin_note'] ?? '')), '{minji}' => Chat::nama(),
        ]));
    }

    /** Bisa dikabari lewat chat? (request milik customer terdaftar & chat aktif) */
    public static function bisaChat(array $r): bool { return (int)$r['customer_id'] > 0 && Chat::aktif(); }

    /**
     * Kabar status otomatis ke chat customer (Ada / Tidak ada / Sedang dicari) dengan kartu request.
     * Tidak dobel: status yang sama tidak dikabari dua kali (mis. tombolnya diklik ulang).
     */
    public static function kabariChat(int $id, string $status): bool
    {
        $r = self::find($id);
        if (!$r || !self::bisaChat($r)) return false;
        $k = ['ada' => 'ada', 'tidak_ada' => 'tidak', 'dicari' => 'dicari'][$status] ?? '';
        if ($k === '' || (string)$r['status'] !== $status || (string)($r['chat_kabar'] ?? '') === $status) return false;
        $n = Db::run('UPDATE customer_requests SET chat_kabar = ? WHERE id = ? AND COALESCE(chat_kabar, \'\') <> ?', [$status, $id, $status])->rowCount();
        if (!$n) return false;
        Chat::kirim(['cid' => (int)$r['customer_id'], 'dari' => 'admin', 'otomatis' => true, 'jenis' => 'kartu', 'isi' => self::isiChat($k, $r),
                     'meta' => ['kartu' => 'request', 'request_id' => $id], 'klien_id' => 'req' . $id . $k]);
        Audit::log('request_kabar_chat', 'request', $id, null, ['status' => $status], 'Kabar otomatis ke chat customer');
        return true;
    }

    /** "💬 Follow up via chat" — pesan admin (bisa diubah sebelum dikirim) + kartu request; tercatat "di-follow up" (siapa & kapan). */
    public static function followupChat(int $id, string $teks): array
    {
        $r = self::find($id);
        if (!$r) throw new RuntimeException('Request tidak ditemukan.');
        if (!self::bisaChat($r)) throw new RuntimeException('Request ini belum terhubung ke customer terdaftar — follow up lewat WhatsApp ya.');
        $teks = trim($teks) !== '' ? mb_substr(trim($teks), 0, 2000) : self::isiChat('fu', $r);
        $m = Chat::kirim(['cid' => (int)$r['customer_id'], 'dari' => 'admin', 'jenis' => 'kartu', 'isi' => self::isiChat('fu', $r, $teks),
                          'meta' => ['kartu' => 'request', 'request_id' => $id], 'klien_id' => 'reqfu' . $id . '_' . substr(sha1($teks . date('YmdHi')), 0, 10)]);
        self::tandaiFollowup($id);
        Db::update('customer_requests', ['chat_fu_at' => Util::now(), 'chat_fu_by' => Auth::name()], 'id = :id', ['id' => $id]);
        return $m;
    }

    /** Pesan WhatsApp pembuka untuk follow-up. */
    private static function nilaiReq(array $r): array
    {
        return ['{nama}' => (string)$r['nama'], '{barang}' => (string)$r['item_name'], '{harga}' => Util::rp($r['price'] ?? 0), '{qty}' => (string)(int)($r['qty'] ?? 0)];
    }

    // v1.7.6: teks pesan berasal dari WaTpl (bisa diubah di Pengaturan › WhatsApp); bawaannya sama dengan sebelumnya
    public static function pesanFollowup(array $r): string
    {
        $t = WaTpl::isi('req_followup', self::nilaiReq($r));
        // v30: tamu (belum punya akun) diajak daftar supaya kabar berikutnya bisa lewat chat & pesanannya terpantau
        if (empty($r['customer_id']) && Daftar::aktif()) $t .= "\n\nBiar gampang pantau pesanan & chat langsung dengan " . Chat::nama() . ', daftar dulu yuk (1 menit): ' . Util::situsAsal() . '/daftar';
        return $t;
    }

    public static function pesanTidakAda(array $r): string { return WaTpl::isi('req_tidak_ada', self::nilaiReq($r)); }

    public static function pesanDicari(array $r): string { return WaTpl::isi('req_dicari', self::nilaiReq($r)); }

    public static function pesanAda(array $r, array $inv): string
    {
        return WaTpl::isi('req_ada', self::nilaiReq($r) + ['{no_invoice}' => (string)($inv['number'] ?? '')]);
    }

    public static function tandaiFollowup(int $id): void
    {
        $r = self::find($id);
        if (!$r) throw new RuntimeException('Request tidak ditemukan.');
        $row = ['followup_at' => $r['followup_at'] ?: Util::now(), 'followup_by' => $r['followup_by'] ?: Auth::username(), 'updated_at' => Util::now()];
        if ($r['status'] === 'baru') $row['status'] = 'followup';
        Db::update('customer_requests', $row, 'id = :id', ['id' => $id]);
        Audit::log('request_followup', 'request', $id, null, null);
    }

    /** Barang MASIH DICARI: belum diputuskan ada / tidak ada. Bisa dilanjutkan ke Ada atau Tidak ada kapan saja. */
    public static function dicari(int $id): void
    {
        $r = self::find($id);
        if (!$r) throw new RuntimeException('Request tidak ditemukan.');
        if ($r['status'] === 'ada') throw new RuntimeException('Request ini sudah masuk invoice.');
        if ($r['status'] === 'dicari') return;
        Db::update('customer_requests', ['status' => 'dicari', 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        Audit::log('request_dicari', 'request', $id, $r, null, 'Masih dicari');
    }

    public static function tidakAda(int $id, string $catatan = ''): void
    {
        $r = self::find($id);
        if (!$r) throw new RuntimeException('Request tidak ditemukan.');
        if ($r['status'] === 'ada') throw new RuntimeException('Request ini sudah masuk invoice. Hapus ordernya dulu dari invoice kalau memang batal.');
        Db::update('customer_requests', ['status' => 'tidak_ada', 'decided_at' => Util::now(), 'decided_by' => Auth::username(),
            'admin_note' => $catatan, 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        Audit::log('request_tidak_ada', 'request', $id, $r, null, $catatan);
    }

    /** Kembalikan request "tidak ada" / "masih dicari" ke daftar aktif (kalau salah tekan). */
    public static function bukaLagi(int $id): void
    {
        $r = self::find($id);
        if (!$r || !in_array($r['status'], ['tidak_ada', 'dicari'], true)) return;
        Db::update('customer_requests', ['status' => $r['followup_at'] ? 'followup' : 'baru', 'decided_at' => null,
            'decided_by' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        Audit::log('request_dibuka_lagi', 'request', $id);
    }

    /**
     * Invoice tujuan request ADA: invoice terakhir customer selama trip masih berjalan dan belum dikirim.
     * Bila invoice sudah difinalisasi, OrderRepo membuat revisi tercatat, bukan perubahan diam-diam.
     * Setelah invoice dikirim atau trip ditutup, gunakan invoice untuk periode dan trip yang berjalan.
     */
    public static function invoiceTujuan(int $customerId): array
    {
        $inv = Db::first("SELECT * FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1", [$customerId]);
        // invoice draft di batch yang masih berjalan → langsung ditambah ke situ
        if ($inv && empty($inv['shipped_at']) && (!(int)$inv['trip_id'] || TripRepo::berjalanKah(TripRepo::find((int)$inv['trip_id'])))) {
            return ['period_id' => (int)$inv['period_id'], 'trip_id' => (int)$inv['trip_id'], 'invoice' => $inv];
        }
        // selain itu (invoice sudah dikirim, atau batchnya sudah ditutup) → invoice baru di batch yang sedang berjalan
        return ['period_id' => (int)(Periods::current()['id'] ?? 0), 'trip_id' => TripRepo::bawaan(), 'invoice' => null];
    }

    /**
     * Barang ADA → buat order ke invoice aktif customer.
     * @param array $d mode (lama|baru), customer_id, nama_baru, wa, harga, qty, catatan, order_date
     * @return array{order_id:int,invoice_id:int,customer_id:int,baru:bool}
     */
    public static function jadikanOrder(int $id, array $d): array
    {
        $r = self::find($id);
        if (!$r) throw new RuntimeException('Request tidak ditemukan.');
        if ($r['status'] === 'ada' && $r['order_id']) throw new RuntimeException('Request ini sudah masuk invoice.');

        $harga = Util::idr(Util::parseHarga($d['harga'] ?? 0));
        $qty   = max(1, (int)Util::parseNum($d['qty'] ?? 1));
        if ($harga <= 0) throw new InvalidArgumentException('Harga wajib diisi.');

        return Db::transaction(function () use ($r, $d, $harga, $qty, $id) {
            $baru = false;
            if (($d['mode'] ?? 'lama') === 'baru') {
                $nama = trim((string)($d['nama_baru'] ?? '')) ?: $r['nama'];
                if (CustomerRepo::byNorm($nama)) {
                    throw new RuntimeException('Nama "' . $nama . '" sudah terdaftar sebagai customer. Pilih "Customer yang sudah ada".');
                }
                $cid = CustomerRepo::create(['invoice_name' => $nama, 'wa' => (string)($d['wa'] ?? $r['wa']), 'source' => 'Request']);
                $baru = true;
                if (!empty($r['ref_code'])) Referral::tautkanDariKode((int)$cid, (string)$r['ref_code']);   // v1.7.0
            } else {
                $cid = (int)($d['customer_id'] ?? 0);
                if (!$cid && trim((string)($d['nama_lama'] ?? '')) !== '') {
                    $c = CustomerRepo::byNorm((string)$d['nama_lama']);
                    $cid = $c ? (int)$c['id'] : 0;
                }
                $c = $cid ? CustomerRepo::resolve($cid) : null;
                if (!$c) throw new RuntimeException('Pilih customer yang sudah ada dari daftar (nama harus sama persis).');
                $cid = (int)$c['id'];
                // lengkapi nomor WA customer lama bila masih kosong
                $wa = Util::normPhone((string)($d['wa'] ?? $r['wa']));
                if ($wa !== '' && empty($c['wa']) && Util::phoneValid($wa)) CustomerRepo::update($cid, ['wa' => $wa]);
            }

            $catatan = trim((string)($d['catatan'] ?? ''));
            $tujuan = self::invoiceTujuan($cid);
            $oid = OrderRepo::add($cid, [
                'period_id'  => $tujuan['period_id'],
                'trip_id'    => $tujuan['trip_id'],
                'item_name'  => $r['item_name'],
                'qty'        => $qty,
                'unit_price' => $harga,
                'source'     => 'Request',
                'notes'      => $catatan !== '' ? $catatan : (string)$r['notes'],
                'photo'      => self::fotoUtama($r),
                'order_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($d['order_date'] ?? '')) ? $d['order_date'] : Util::today(),
                'batch_uid'  => 'REQ-' . $id,
            ]);
            $o = OrderRepo::find($oid);
            Db::update('customer_requests', [
                'status' => 'ada', 'customer_id' => $cid, 'order_id' => $oid, 'invoice_id' => (int)$o['invoice_id'],
                'price' => $harga, 'qty' => $qty, 'admin_note' => $catatan,
                'decided_at' => Util::now(), 'decided_by' => Auth::username(), 'updated_at' => Util::now(),
            ], 'id = :id', ['id' => $id]);
            Audit::log('request_jadi_order', 'request', $id, $r, ['order_id' => $oid, 'customer_id' => $cid]);
            return ['order_id' => $oid, 'invoice_id' => (int)$o['invoice_id'], 'customer_id' => $cid, 'baru' => $baru];
        });
    }
}
