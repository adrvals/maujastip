<?php
/**
 * Referral — customer mengajak teman (v1.7.0).
 *
 * Alur:
 *  1. Tiap customer punya kode ajak (dibuat otomatis saat pertama dibutuhkan) dan tautan ?r=portal&ref=KODE.
 *  2. Teman membuka tautan → kode diingat di sesi → saat ia mengirim "Request barang", kode ikut tercatat di request.
 *  3. Admin menjadikan request itu order untuk customer BARU → teman otomatis tertaut ke pengajaknya.
 *     (Admin juga bisa menautkan / melepas manual di halaman customer, mis. kalau teman bilang "dari kak Ani" lewat chat.)
 *  4. Saat invoice teman ditutup & LUNAS (belanja ≥ minimal) untuk pertama kalinya, pengajak dan teman sama-sama
 *     mendapat SALDO TRIP (otomatis memotong invoice berikutnya). Satu teman hanya sekali; tidak ditarik kembali.
 *
 * Hadiah, minimal belanja, dan batas teman per pengajak diatur pemilik di menu Referral. Bawaan: MATI & Rp 0.
 */
class Referral
{
    private const HURUF = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // tanpa I, O, 0, 1 agar mudah dibaca

    public static function aktif(): bool { return Settings::bool('referral_aktif', false); }

    /** @return array{pengajak:float,teman:float,min:float,maks:int} */
    public static function aturan(): array
    {
        return [
            'pengajak' => max(0.0, (float)Settings::get('referral_hadiah_pengajak', '0')),
            'teman'    => max(0.0, (float)Settings::get('referral_hadiah_teman', '0')),
            'min'      => max(0.0, (float)Settings::get('referral_min_belanja', '0')),
            'maks'     => max(0, (int)Settings::get('referral_maks_teman', '0')),
        ];
    }

    /** Referral dianggap berjalan hanya bila menyala dan ada hadiah > 0 untuk salah satu pihak. */
    public static function berjalan(): bool
    {
        $a = self::aturan();
        return self::aktif() && ($a['pengajak'] > 0 || $a['teman'] > 0 || self::tierJalan());
    }

    public static function simpanAturan(array $in): void
    {
        $uang = function (string $k, string $nama) use ($in): int {
            $v = (int)Util::idr(Util::parseHarga($in[$k] ?? 0));
            if ($v < 0 || $v > 10000000) throw new InvalidArgumentException($nama . ' harus antara Rp 0 dan Rp 10.000.000.');
            return $v;
        };
        $aktif = !empty($in['referral_aktif']);
        $p = $uang('referral_hadiah_pengajak', 'Hadiah untuk pengajak'); $t = $uang('referral_hadiah_teman', 'Hadiah untuk teman');
        $min = $uang('referral_min_belanja', 'Minimal belanja');
        $maks = (int)Util::parseNum($in['referral_maks_teman'] ?? 0);
        if ($maks < 0 || $maks > 1000) throw new InvalidArgumentException('Batas teman per pengajak harus antara 0 (tanpa batas) dan 1000.');
        $tierOn = !empty($in['referral_tier_aktif']);
        if ($aktif && $p <= 0 && $t <= 0 && !($tierOn && count(self::tiers()) > 0)) throw new InvalidArgumentException('Isi hadiah untuk pengajak dan/atau teman (lebih dari Rp 0), atau buat dan nyalakan hadiah bertingkat, sebelum referral dinyalakan.');
        $lama = self::aturan() + ['aktif' => self::aktif(), 'tier' => self::tierAktif()];
        Settings::setMany(['referral_aktif' => $aktif ? '1' : '0', 'referral_hadiah_pengajak' => (string)$p, 'referral_hadiah_teman' => (string)$t,
            'referral_min_belanja' => (string)$min, 'referral_maks_teman' => (string)$maks, 'referral_tier_aktif' => $tierOn ? '1' : '0']);
        Audit::log('referral_aturan', 'settings', 0, $lama, ['aktif' => $aktif, 'pengajak' => $p, 'teman' => $t, 'min' => $min, 'maks' => $maks], 'Aturan referral diubah');
    }

    // ----------------------------------------------------------------- kode & tautan

    public static function kode(int $cid): string
    {
        $k = (string)Db::val('SELECT ref_code FROM customers WHERE id = ?', [$cid], '');
        if ($k !== '') return $k;
        for ($i = 0; $i < 20; $i++) {
            $k = '';
            for ($j = 0; $j < 6; $j++) $k .= self::HURUF[random_int(0, strlen(self::HURUF) - 1)];
            if (Db::val('SELECT COUNT(*) FROM customers WHERE ref_code = ?', [$k], 0) > 0) continue;
            // hanya mengisi bila masih kosong (dua permintaan bersamaan tidak saling menimpa)
            Db::run("UPDATE customers SET ref_code = ? WHERE id = ? AND (ref_code IS NULL OR ref_code = '')", [$k, $cid]);
            $k = (string)Db::val('SELECT ref_code FROM customers WHERE id = ?', [$cid], '');
            if ($k !== '') return $k;
        }
        throw new RuntimeException('Gagal membuat kode ajak.');
    }

    public static function link(int $cid): string
    {
        $dom = trim(Settings::get('domain'));
        $base = $dom !== '' ? 'https://' . preg_replace('#^https?://#', '', rtrim($dom, '/')) : rtrim((defined('BASE_URL') ? BASE_URL : ''), '/');
        return $base . '/index.php?r=portal&ref=' . rawurlencode(self::kode($cid));
    }

    public static function normKode(?string $k): string
    {
        $k = strtoupper(trim((string)$k));
        return preg_match('/^[A-Z0-9]{4,12}$/', $k) ? $k : '';
    }

    /** Pemilik kode (customer aktif, bukan hasil gabungan); null bila tidak ada. */
    public static function cariKode(string $k): ?array
    {
        $k = self::normKode($k);
        if ($k === '') return null;
        $c = Db::first("SELECT * FROM customers WHERE ref_code = ? AND active = 1 AND (merged_into IS NULL OR merged_into = 0)", [$k]);
        return $c ?: null;
    }

    /** Dipanggil di halaman depan portal: ingat kode dari tautan ?ref= selama sesi. */
    public static function tangkap(): void
    {
        $k = self::normKode(is_string($_GET['ref'] ?? null) ? $_GET['ref'] : '');
        if ($k === '' || !self::berjalan() || !self::cariKode($k)) return;
        $_SESSION['ref_code'] = $k;
    }

    public static function kodeSesi(): string
    {
        $k = self::normKode((string)($_SESSION['ref_code'] ?? ''));
        return ($k !== '' && self::berjalan()) ? $k : '';
    }

    // ----------------------------------------------------------------- penautan

    /**
     * Tautkan teman ke pengajak. @throws InvalidArgumentException bila tidak diizinkan
     */
    public static function tautkan(int $friendId, int $referrerId, string $catatan = ''): void
    {
        $f = CustomerRepo::find($friendId); $r = CustomerRepo::resolve($referrerId);
        if (!$f || !$r || !empty($f['merged_into'])) throw new InvalidArgumentException('Customer tidak ditemukan.');
        $referrerId = (int)$r['id'];
        if ($referrerId === $friendId) throw new InvalidArgumentException('Customer tidak bisa mengajak dirinya sendiri.');
        if (empty($r['active'])) throw new InvalidArgumentException('Pengajak tidak aktif.');
        $wf = Util::normPhone((string)$f['wa']); $wr = Util::normPhone((string)$r['wa']);
        if ($wf !== '' && $wf === $wr) throw new InvalidArgumentException('Nomor WhatsApp pengajak dan teman sama — dianggap orang yang sama.');
        if (Db::val('SELECT COUNT(*) FROM referral_rewards WHERE friend_id = ?', [$friendId], 0) > 0) throw new InvalidArgumentException('Hadiah referral untuk customer ini sudah pernah dicairkan, jadi pengajaknya tidak bisa diubah.');
        // cegah lingkaran (A mengajak B, B mengajak A, dst.)
        $x = $referrerId; $n = 0;
        while ($x && $n++ < 20) {
            if ($x === $friendId) throw new InvalidArgumentException('Tidak boleh saling mengajak (membentuk lingkaran).');
            $x = (int)Db::val('SELECT referred_by FROM customers WHERE id = ?', [$x], 0);
        }
        // referral hanya untuk TEMAN BARU: customer yang sudah pernah melunasi invoice tidak boleh ditautkan
        if (Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND status IN ('lunas','lebih_bayar') AND total > 0.5 AND balance <= 0.5 AND deleted_at IS NULL", [$friendId], 0) > 0) {
            throw new InvalidArgumentException('Customer ini sudah pernah belanja & melunasi invoice, jadi bukan teman baru dan tidak bisa ditautkan.');
        }
        $lama = (int)$f['referred_by'];
        Db::update('customers', ['referred_by' => $referrerId, 'referred_at' => Util::now(), 'updated_at' => Util::now()], 'id = :id', ['id' => $friendId]);
        Audit::log('referral_tautkan', 'customer', $friendId, ['referred_by' => $lama], ['referred_by' => $referrerId], $catatan);
    }

    /** Jalur otomatis (request → customer baru): hanya untuk customer yang belum punya pengajak; tidak pernah melempar galat. */
    public static function tautkanDariKode(int $friendId, string $kode, string $catatan = 'Dari tautan ajak teman (request portal)'): bool
    {
        try {
            $k = self::normKode($kode);
            if ($k === '' || !self::berjalan()) return false;
            $r = self::cariKode($k);
            if (!$r || (int)Db::val('SELECT referred_by FROM customers WHERE id = ?', [$friendId], 0) > 0) return false;
            self::tautkan($friendId, (int)$r['id'], $catatan);
            return true;
        } catch (Throwable $e) { return false; }
    }

    public static function lepas(int $friendId): void
    {
        if (Db::val('SELECT COUNT(*) FROM referral_rewards WHERE friend_id = ?', [$friendId], 0) > 0) throw new InvalidArgumentException('Hadiah referral sudah dicairkan, tautan tidak bisa dilepas.');
        $lama = (int)Db::val('SELECT referred_by FROM customers WHERE id = ?', [$friendId], 0);
        Db::update('customers', ['referred_by' => 0, 'referred_at' => null, 'updated_at' => Util::now()], 'id = :id', ['id' => $friendId]);
        Audit::log('referral_lepas', 'customer', $friendId, ['referred_by' => $lama], null, '');
    }

    // ----------------------------------------------------------------- hadiah

    /** Dipanggil dari InvoiceRepo::recalc setelah invoice ditutup & lunas. Aman dipanggil berulang (satu teman = satu hadiah). */
    public static function cairkan(array $inv): void
    {
        if (!in_array($inv['status'], ['lunas', 'lebih_bayar'], true) || (float)($inv['total'] ?? 0) <= 0.5 || !empty($inv['deleted_at'])) return;
        $fid = (int)$inv['customer_id'];
        $by = (int)Db::val('SELECT referred_by FROM customers WHERE id = ?', [$fid], 0);
        if ($by <= 0 || !self::berjalan()) return;
        if (Daftar::tertahan($fid)) return;   // v29: daftar web bertanda "kemungkinan dobel" → hadiah ditahan sampai admin memastikan
        if (Db::val('SELECT COUNT(*) FROM referral_rewards WHERE friend_id = ?', [$fid], 0) > 0) return;
        $a = self::aturan();
        if ((float)$inv['item_total'] < $a['min']) return;            // belum cukup: invoice berikutnya bisa memenuhi
        $r = CustomerRepo::resolve($by); $f = CustomerRepo::find($fid);
        if (!$r || !$f || empty($r['active']) || (int)$r['id'] === $fid) return;
        $rid = (int)$r['id'];
        // cek ulang identitas saat hadiah cair (nomor WA / nama bisa saja dilengkapi admin setelah penautan)
        $wf = Util::normPhone((string)$f['wa']); $wr = Util::normPhone((string)$r['wa']);
        if (($wf !== '' && $wf === $wr) || Util::nameKey((string)$f['invoice_name']) === Util::nameKey((string)$r['invoice_name'])) return;

        // batas teman per pengajak hanya membatasi hadiah PENGAJAK; hadiah untuk teman tetap seperti yang dijanjikan di portal
        $batas = $a['maks'] > 0 && (int)Db::val('SELECT COUNT(*) FROM referral_rewards WHERE referrer_id = ? AND amount_referrer > 0', [$rid], 0) >= $a['maks'];
        $ap = $batas ? 0.0 : Util::idr($a['pengajak']); $at = Util::idr($a['teman']);
        if ($ap <= 0 && $at <= 0) return;   // tidak ada yang dicairkan: tidak mencatat baris (batas bisa dinaikkan kemudian)
        $buka = [];
        Db::transaction(function () use ($inv, $fid, $rid, $r, $f, $ap, $at, &$buka) {
            try {
                $rw = Db::insert('referral_rewards', ['referrer_id' => $rid, 'friend_id' => $fid, 'invoice_id' => (int)$inv['id'], 'amount_referrer' => $ap, 'amount_friend' => $at,
                    'credit_referrer_id' => 0, 'credit_friend_id' => 0, 'created_at' => Util::now()]);
            } catch (Throwable $e) { return; }   // balapan: proses lain sudah mencairkan (unik per teman)
            $cp = $ct = 0;
            if ($ap > 0) $cp = Db::insert('store_credits', ['customer_id' => $rid, 'amount' => $ap, 'used_amount' => 0, 'source_invoice_id' => 0, 'target_invoice_id' => 0,
                'kind' => 'saldo_trip', 'status' => 'aktif', 'note' => 'Hadiah referral: mengajak ' . $f['invoice_name'], 'created_by' => 'sistem', 'created_at' => Util::now()]);
            if ($at > 0) $ct = Db::insert('store_credits', ['customer_id' => $fid, 'amount' => $at, 'used_amount' => 0, 'source_invoice_id' => (int)$inv['id'], 'target_invoice_id' => 0,
                'kind' => 'saldo_trip', 'status' => 'aktif', 'note' => 'Hadiah referral: diajak ' . $r['invoice_name'], 'created_by' => 'sistem', 'created_at' => Util::now()]);
            Db::update('referral_rewards', ['credit_referrer_id' => $cp, 'credit_friend_id' => $ct], 'id = :id', ['id' => $rw]);
            Audit::log('referral_cair', 'customer', $fid, null, ['pengajak' => $rid, 'invoice' => $inv['number'], 'hadiah_pengajak' => $ap, 'hadiah_teman' => $at], 'Hadiah referral dicairkan');
            $buka = [$cp ? $rid : 0, $ct ? $fid : 0];
        });
        // saldo langsung memotong tagihan yang masih terbuka
        foreach ($buka as $i => $cid) {
            if (!$cid) continue;
            $sql = "SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 AND id <> ?" . ($i === 1 ? ' AND id > ' . (int)$inv['id'] : '') . ' ORDER BY id';
            foreach (Db::all($sql, [$cid, (int)$inv['id']]) as $b) PaymentRepo::autoPakaiSaldo((int)$b['id']);
        }
    }

    /**
     * Invoice pemicu tidak lagi lunas / dibatalkan: hadiah yang BELUM terpakai ditarik dan barisnya dihapus
     * (hadiah bisa cair lagi saat invoice lunas lagi). Bila sebagian saldo sudah terpakai, jumlah yang terpakai dibiarkan
     * dan hadiah dianggap sudah cair (tidak cair dua kali).
     */
    public static function tarik(int $invoiceId): void
    {
        foreach (Db::all('SELECT * FROM referral_rewards WHERE invoice_id = ?', [$invoiceId]) as $w) {
            $dipakai = false;
            foreach (['credit_referrer_id', 'credit_friend_id'] as $kol) {
                $k = (int)$w[$kol] > 0 ? Db::first('SELECT * FROM store_credits WHERE id = ?', [(int)$w[$kol]]) : null;
                if (!$k) continue;
                if ($k['status'] === 'aktif' && (float)$k['used_amount'] <= 0) {
                    Db::update('store_credits', ['status' => 'batal', 'note' => trim((string)$k['note'] . ' [ditarik: invoice tidak lagi lunas]')], 'id = :id', ['id' => (int)$k['id']]);
                } elseif ((float)$k['used_amount'] > 0) {
                    $dipakai = true;
                    if ($k['status'] === 'aktif') Db::update('store_credits', ['amount' => (float)$k['used_amount'], 'status' => 'terpakai'], 'id = :id', ['id' => (int)$k['id']]);
                }
            }
            if (!$dipakai) {
                Db::delete('referral_rewards', 'id = :id', ['id' => (int)$w['id']]);
                Audit::log('referral_ditarik', 'customer', (int)$w['friend_id'], null, ['invoice_id' => $invoiceId], 'Hadiah referral ditarik kembali');
            }
        }
    }

    // ----------------------------------------------------------------- hadiah bertingkat (v1.9.0)

    public const JENIS_TIER = ['saldo' => 'Saldo belanja (Rp)', 'poin' => 'Poin', 'voucher' => 'Voucher diskon'];
    public const PENERIMA_TIER = ['pengajak' => 'Pengajak', 'teman' => 'Teman yang diajak'];

    public static function tierAktif(): bool { return Settings::bool('referral_tier_aktif', false); }

    /** Hadiah bertingkat berjalan = dinyalakan DAN ada minimal satu tingkat aktif. */
    public static function tierJalan(): bool { return self::tierAktif() && count(self::tiers()) > 0; }

    /** @return list<array> tingkat aktif (atau semua) berurutan menurut minimal belanja */
    public static function tiers(bool $semua = false): array
    {
        return Db::all('SELECT * FROM referral_tier' . ($semua ? '' : ' WHERE aktif = 1') . ' ORDER BY min_belanja ASC, id ASC');
    }

    public static function simpanTier(array $d, ?int $id = null): int
    {
        $s = fn($k) => is_scalar($d[$k] ?? null) ? trim((string)$d[$k]) : '';
        $min = Util::idr(max(0, (float)Util::parseHarga($s('min_belanja'))));
        $pen = $s('penerima'); if (!isset(self::PENERIMA_TIER[$pen])) throw new InvalidArgumentException('Pilih penerima hadiah (pengajak atau teman).');
        $jenis = $s('jenis'); if (!isset(self::JENIS_TIER[$jenis])) throw new InvalidArgumentException('Pilih jenis hadiah.');
        $nt = $s('nilai_tipe') === 'persen' ? 'persen' : 'rupiah';
        $nilai = (float)Util::parseHarga($s('nilai'));
        if ($nilai <= 0) throw new InvalidArgumentException('Nilai hadiah harus lebih dari 0.');
        if ($jenis === 'poin') { $nilai = (float)(int)round($nilai); $nt = 'rupiah'; }
        elseif ($jenis === 'saldo') { $nilai = Util::idr($nilai); $nt = 'rupiah'; }
        else { if ($nt === 'persen' && $nilai > 100) throw new InvalidArgumentException('Persen tidak boleh lebih dari 100.'); if ($nt === 'rupiah') $nilai = Util::idr($nilai); }
        if ($nilai > 100000000) throw new InvalidArgumentException('Nilai hadiah terlalu besar.');
        $hari = $jenis === 'voucher' ? max(1, (int)Util::parseNum($s('berlaku_hari')) ?: 30) : 0;
        $row = ['min_belanja' => $min, 'penerima' => $pen, 'jenis' => $jenis, 'nilai' => $nilai, 'nilai_tipe' => $nt,
                'min_voucher' => $jenis === 'voucher' ? Util::idr(max(0, (float)Util::parseHarga($s('min_voucher')))) : 0,
                'maks_potongan' => ($jenis === 'voucher' && $nt === 'persen') ? Util::idr(max(0, (float)Util::parseHarga($s('maks_potongan')))) : 0,
                'berlaku_hari' => $hari, 'aktif' => !empty($d['aktif']) ? 1 : 0, 'sort' => (int)Util::parseNum($s('sort'))];
        if ($id) {
            $ada = Db::first('SELECT * FROM referral_tier WHERE id = ?', [$id]);
            if (!$ada) throw new InvalidArgumentException('Tingkat tidak ditemukan.');
            Db::update('referral_tier', $row, 'id = :id', ['id' => $id]);
            Audit::log('referral_tier_diubah', 'referral_tier', $id, $ada, $row);
            return $id;
        }
        $nid = Db::insert('referral_tier', $row + ['created_at' => Util::now()]);
        Audit::log('referral_tier_dibuat', 'referral_tier', $nid, null, $row);
        return $nid;
    }

    public static function hapusTier(int $id): void
    {
        if (Db::val('SELECT COUNT(*) FROM referral_tier_cair WHERE tier_id = ?', [$id], 0) > 0) throw new RuntimeException('Tingkat ini sudah pernah memberi hadiah, jadi tidak bisa dihapus. Nonaktifkan saja.');
        Db::delete('referral_tier', 'id = :id', ['id' => $id]);
        Audit::log('referral_tier_dihapus', 'referral_tier', $id);
    }

    /** Total nilai barang invoice teman yang SUDAH ditutup & lunas (dasar tingkat). */
    public static function kumulatif(int $friendId): float
    {
        return (float)Db::val("SELECT COALESCE(SUM(item_total),0) FROM invoices WHERE customer_id = ? AND status IN ('lunas','lebih_bayar') AND total > 0.5 AND balance <= 0.5 AND deleted_at IS NULL", [$friendId], 0);
    }

    /** Teks hadiah tingkat yang sudah cair: "saldo Rp25.000", "200 poin", "voucher 5%". */
    public static function cairTeks(array $x): string
    {
        return match ($x['jenis']) {
            'saldo' => 'saldo ' . Util::rp($x['nilai']),
            'poin' => number_format((float)$x['nilai'], 0, ',', '.') . ' poin',
            default => 'voucher ' . (($x['tipe'] ?? 'rupiah') === 'persen' ? rtrim(rtrim(number_format((float)$x['nilai'], 2, ',', ''), '0'), ',') . '%' : Util::rp($x['nilai'])),
        };
    }

    public static function tierTeks(array $t): string
    {
        $v = match ($t['jenis']) {
            'saldo' => 'saldo ' . Util::rp($t['nilai']),
            'poin' => number_format((float)$t['nilai'], 0, ',', '.') . ' poin',
            default => 'voucher ' . ($t['nilai_tipe'] === 'persen' ? rtrim(rtrim(number_format((float)$t['nilai'], 2, ',', ''), '0'), ',') . '%' : Util::rp($t['nilai'])),
        };
        return ($t['penerima'] === 'pengajak' ? 'Pengajak' : 'Teman') . ' dapat ' . $v . ' setelah total belanja lunas teman ≥ ' . Util::rp($t['min_belanja']);
    }

    /**
     * Dipanggil dari InvoiceRepo::recalc. Menyamakan hadiah bertingkat dengan total belanja lunas teman sekarang:
     * tingkat yang tercapai diberi (sekali per tingkat per teman), tingkat yang tidak lagi tercapai (pembayaran dibatalkan, dll)
     * ditarik bila hadiahnya belum terpakai. Aman dipanggil berulang.
     */
    public static function tierSelaraskan(array $inv): void
    {
        $fid = (int)($inv['customer_id'] ?? 0);
        if ($fid <= 0 || !self::tierAktif()) return;
        $by = (int)Db::val('SELECT referred_by FROM customers WHERE id = ?', [$fid], 0);
        if ($by <= 0 || !self::tierJalan()) return;
        $r = CustomerRepo::resolve($by); $f = CustomerRepo::find($fid);
        if (!$r || !$f || empty($r['active']) || (int)$r['id'] === $fid) return;
        $wf = Util::normPhone((string)$f['wa']); $wr = Util::normPhone((string)$r['wa']);
        if (($wf !== '' && $wf === $wr) || Util::nameKey((string)$f['invoice_name']) === Util::nameKey((string)$r['invoice_name'])) return;
        $rid = (int)$r['id'];
        $cum = self::kumulatif($fid);
        $buka = [];
        $tahan = Daftar::tertahan($fid);   // v29: kemungkinan dobel belum dicek admin → hadiah baru ditahan (yang sudah cair tidak diubah)
        foreach (self::tiers() as $t) {
            $cair = Db::first('SELECT * FROM referral_tier_cair WHERE tier_id = ? AND friend_id = ?', [(int)$t['id'], $fid]);
            if (!$cair && !$tahan && $cum + 0.5 >= (float)$t['min_belanja'] && $cum > 0) {
                $pid = $t['penerima'] === 'pengajak' ? $rid : $fid;
                $nama = $t['penerima'] === 'pengajak' ? 'mengajak ' . $f['invoice_name'] : 'diajak ' . $r['invoice_name'];
                if (self::tierBeri($t, $pid, $fid, (int)$inv['id'], $nama)) $buka[$pid] = true;
            } elseif ($cair && $cum + 0.5 < (float)$t['min_belanja']) {
                self::tierTarik($t, $cair);
            }
        }
        foreach (array_keys($buka) as $pid) {   // saldo langsung memotong tagihan yang masih terbuka
            foreach (Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 AND id <> ? ORDER BY id", [$pid, (int)$inv['id']]) as $b) PaymentRepo::autoPakaiSaldo((int)$b['id']);
        }
    }

    private static function tierBeri(array $t, int $pid, int $fid, int $invId, string $nama): bool
    {
        return (bool)Db::transaction(function () use ($t, $pid, $fid, $invId, $nama) {
            try {
                $cid = Db::insert('referral_tier_cair', ['tier_id' => (int)$t['id'], 'friend_id' => $fid, 'penerima_id' => $pid, 'jenis' => $t['jenis'], 'nilai' => (float)$t['nilai'],
                    'ref_id' => 0, 'invoice_id' => $invId, 'created_at' => Util::now()]);
            } catch (Throwable $e) { return false; }   // balapan: proses lain sudah memberi (unik per tingkat per teman)
            $ref = 0;
            if ($t['jenis'] === 'saldo') {
                $ref = Db::insert('store_credits', ['customer_id' => $pid, 'amount' => (float)$t['nilai'], 'used_amount' => 0, 'source_invoice_id' => $t['penerima'] === 'teman' ? $invId : 0, 'target_invoice_id' => 0,
                    'kind' => 'saldo_trip', 'status' => 'aktif', 'note' => 'Hadiah referral: ' . $nama, 'created_by' => 'sistem', 'created_at' => Util::now()]);
            } elseif ($t['jenis'] === 'poin') {
                $ref = Poin::beri($pid, (int)$t['nilai'], 'referral', 'tier', $cid, 'Hadiah referral: ' . $nama);
            } else {
                $vid = Voucher::simpan(['name' => 'Hadiah referral: ' . $nama, 'tipe' => 'kuota', 'nilai_tipe' => $t['nilai_tipe'], 'nilai' => (string)(float)$t['nilai'],
                    'maks_potongan' => (string)(float)$t['maks_potongan'], 'min_belanja' => (string)(float)$t['min_voucher'], 'kuota' => '0', 'trip_id' => '0', 'mulai' => '',
                    'selesai' => date('Y-m-d', strtotime(Util::today() . ' +' . max(1, (int)$t['berlaku_hari']) . ' days')), 'aktif' => '1', 'catatan' => 'Hadiah referral bertingkat (otomatis)'], null, [$pid], 'Referral');
                Voucher::klaim($vid, $pid);
                $ref = $vid;
            }
            Db::update('referral_tier_cair', ['ref_id' => $ref], 'id = :id', ['id' => $cid]);
            Audit::log('referral_tier_cair', 'customer', $fid, null, ['tier' => (int)$t['id'], 'penerima' => $pid, 'jenis' => $t['jenis'], 'nilai' => (float)$t['nilai']], 'Hadiah referral bertingkat dicairkan');
            return true;
        });
    }

    private static function tierTarik(array $t, array $cair): void
    {
        $pid = (int)$cair['penerima_id'];
        $hapus = false;
        if ($cair['jenis'] === 'saldo') {
            $k = Db::first('SELECT * FROM store_credits WHERE id = ?', [(int)$cair['ref_id']]);
            if (!$k) $hapus = true;
            elseif ($k['status'] === 'aktif' && (float)$k['used_amount'] <= 0) { Db::update('store_credits', ['status' => 'batal', 'note' => trim((string)$k['note'] . ' [ditarik: belanja teman tidak lagi lunas]')], 'id = :id', ['id' => (int)$k['id']]); $hapus = true; }
            elseif ((float)$k['used_amount'] > 0 && $k['status'] === 'aktif') { Db::update('store_credits', ['amount' => (float)$k['used_amount'], 'status' => 'terpakai'], 'id = :id', ['id' => (int)$k['id']]); }   // sisa yang belum terpakai ditarik; yang terpakai dibiarkan
        } elseif ($cair['jenis'] === 'poin') {
            Poin::tarik($pid, (int)$cair['nilai'], 'tier', (int)$cair['id'], 'Hadiah referral ditarik: belanja teman tidak lagi lunas');
            $hapus = true;
        } else {
            $cl = Db::first('SELECT * FROM voucher_claims WHERE voucher_id = ? AND customer_id = ?', [(int)$cair['ref_id'], $pid]);
            if (!$cl || $cl['status'] === 'diklaim') {
                if ($cl) Db::update('voucher_claims', ['status' => 'hangus'], 'id = :id', ['id' => (int)$cl['id']]);
                Db::update('vouchers', ['aktif' => 0, 'updated_at' => Util::now()], 'id = :id', ['id' => (int)$cair['ref_id']]);
                $hapus = true;
            }
        }
        if ($hapus) {
            Db::delete('referral_tier_cair', 'id = :id', ['id' => (int)$cair['id']]);
            Audit::log('referral_tier_ditarik', 'customer', (int)$cair['friend_id'], null, ['tier' => (int)$cair['tier_id'], 'jenis' => $cair['jenis']], 'Hadiah referral bertingkat ditarik kembali');
        }
    }

    public static function daftarTierCair(int $limit = 100): array
    {
        return Db::all("SELECT x.*, f.invoice_name AS friend_name, p.invoice_name AS penerima_name, t.min_belanja, t.penerima AS peran, t.nilai_tipe AS tipe
                        FROM referral_tier_cair x JOIN customers f ON f.id = x.friend_id JOIN customers p ON p.id = x.penerima_id LEFT JOIN referral_tier t ON t.id = x.tier_id
                        ORDER BY x.id DESC LIMIT " . (int)$limit);
    }

    // ----------------------------------------------------------------- tampilan

    /** Untuk kartu "Ajak teman" di portal. null bila referral tidak berjalan. */
    public static function untukPortal(int $cid): ?array
    {
        if (!self::berjalan()) return null;
        $a = self::aturan();
        $teman = (int)Db::val("SELECT COUNT(*) FROM customers WHERE referred_by = ? AND (merged_into IS NULL OR merged_into = 0)", [$cid], 0);
        $cair = Db::first('SELECT COUNT(*) AS n, COALESCE(SUM(amount_referrer),0) AS rp FROM referral_rewards WHERE referrer_id = ? AND amount_referrer > 0', [$cid]);
        return [
            'kode' => self::kode($cid), 'link' => self::link($cid), 'aturan' => $a,
            'teman' => $teman, 'cair' => (int)($cair['n'] ?? 0), 'total' => (float)($cair['rp'] ?? 0),
            'diajak' => (int)Db::val('SELECT referred_by FROM customers WHERE id = ?', [$cid], 0) > 0,
        ];
    }

    public static function syaratTeks(array $a): string
    {
        $t = [];
        if ($a['pengajak'] > 0) $t[] = 'kamu dapat saldo ' . Util::rp($a['pengajak']);
        if ($a['teman'] > 0) $t[] = 'temanmu dapat saldo ' . Util::rp($a['teman']);
        $s = '';
        if ($t) {
            $s = 'Setelah teman baru yang kamu ajak belanja dan invoice pertamanya lunas' . ($a['min'] > 0 ? ' (belanja minimal ' . Util::rp($a['min']) . ')' : '') . ', ' . implode(' dan ', $t) . '.';
            if ($a['maks'] > 0) $s .= ' Maksimal ' . $a['maks'] . ' teman per orang.';
            $s .= ' Saldo otomatis memotong invoice berikutnya.';
        }
        if (self::tierJalan()) {
            $b = [];
            foreach (self::tiers() as $x) $b[] = self::tierTeks($x);
            $s .= ($s !== '' ? ' ' : '') . 'Hadiah bertingkat: ' . implode('; ', $b) . '.';
        }
        return $s;
    }

    /** Daftar untuk halaman admin. */
    public static function daftar(): array
    {
        return Db::all("SELECT f.id AS friend_id, f.invoice_name AS friend_name, f.referred_at, r.id AS referrer_id, r.invoice_name AS referrer_name,
                               w.id AS reward_id, w.amount_referrer, w.amount_friend, w.created_at AS cair_at, i.number AS invoice_number
                        FROM customers f JOIN customers r ON r.id = f.referred_by
                        LEFT JOIN referral_rewards w ON w.friend_id = f.id LEFT JOIN invoices i ON i.id = w.invoice_id
                        WHERE f.referred_by > 0 AND (f.merged_into IS NULL OR f.merged_into = 0) ORDER BY f.referred_at DESC, f.id DESC LIMIT 300");
    }

    public static function statistik(): array
    {
        $r = Db::first('SELECT COUNT(*) AS n, COALESCE(SUM(amount_referrer),0) AS p, COALESCE(SUM(amount_friend),0) AS t FROM referral_rewards WHERE amount_referrer > 0 OR amount_friend > 0');
        return [
            'tertaut' => (int)Db::val("SELECT COUNT(*) FROM customers WHERE referred_by > 0 AND (merged_into IS NULL OR merged_into = 0)", [], 0),
            'cair' => (int)($r['n'] ?? 0), 'rp_pengajak' => (float)($r['p'] ?? 0), 'rp_teman' => (float)($r['t'] ?? 0),
            'pengajak' => (int)Db::val("SELECT COUNT(DISTINCT referred_by) FROM customers WHERE referred_by > 0", [], 0),
        ];
    }
}
