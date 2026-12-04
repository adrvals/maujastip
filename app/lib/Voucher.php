<?php
/**
 * Voucher (v1.7.0) — kupon yang DIKLAIM customer dari portal lalu otomatis dipakai di invoice berikutnya.
 *
 * Jenis:
 *   kuota    diskon langsung dengan kuota terbatas (yang klaim duluan dapat)
 *   pertama  diskon khusus customer pertama (belum pernah punya invoice yang ditutup / dibayar)
 *   cashback nilainya DIKEMBALIKAN ke saldo customer setelah invoice lunas (tidak mengurangi tagihan)
 *   hadiah   (v29) HADIAH BARANG gratis — tampil di invoice & packing, tidak mengubah angka tagihan sama sekali
 *
 * Aturan:
 *  - Satu customer boleh mengklaim satu voucher sekali. Kuota dihitung SAAT KLAIM (bukan saat dipakai).
 *  - (v29) Satu invoice memakai maks. N voucher uang (diskon/cashback) + maks. M voucher hadiah (Pengaturan di menu Voucher,
 *    bawaan 1 + 1). Yang paling menguntungkan customer dipilih lebih dulu. Voucher bertanda "tidak bisa digabung" selalu dipakai sendirian.
 *    Total potongan tidak pernah melebihi total barang (tagihan tidak pernah minus).
 *  - Diskon voucher disimpan di kolom terpisah (invoices.voucher_discount), tidak bercampur dengan diskon admin.
 *  - Voucher hanya "menempel" pada invoice yang belum ditutup (finalized). Setelah ditutup nilainya terkunci.
 *    Selama belum ditutup, kalau invoice tidak lagi memenuhi syarat (mis. barang dikeluarkan sehingga di bawah
 *    minimal belanja) voucher dilepas dan dicarikan yang lain.
 *  - Voucher yang tidak terpakai sampai tanggal berakhir HANGUS.
 *  - Menonaktifkan voucher hanya menghentikan klaim baru; yang sudah diklaim tetap bisa dipakai sampai berakhir.
 *  - (v1.7.4) Voucher KHUSUS: hanya customer yang terdaftar di voucher_penerima yang melihat & bisa mengklaim
 *    (mis. hadiah 10 invoice terbesar). Tidak tampil di beranda publik, tanpa kuota (penerimanya sudah ditentukan).
 */
class Voucher
{
    public const TIPE = [
        'kuota'    => 'Diskon (kuota terbatas)',
        'pertama'  => 'Diskon customer pertama',
        'cashback' => 'Cashback ke saldo',
        'hadiah'   => 'Hadiah barang (gratis)',
    ];

    /** Voucher bernilai uang (diskon / cashback) — bukan hadiah barang. */
    public static function uang(array $v): bool { return ($v['tipe'] ?? '') !== 'hadiah'; }

    /** Maks. voucher uang (diskon/cashback) per invoice — bawaan 1 (sama seperti sebelum v29). */
    public static function maksUang(): int { return max(1, min(10, (int)Settings::get('voucher_maks_diskon', '1'))); }

    /** Maks. voucher hadiah barang per invoice — bawaan 1. */
    public static function maksHadiah(): int { return max(1, min(10, (int)Settings::get('voucher_maks_hadiah', '1'))); }
    public const STATUS = [
        'diklaim'  => 'Siap dipakai',
        'terpakai' => 'Dipakai di invoice',
        'selesai'  => 'Cashback sudah masuk saldo',
        'hangus'   => 'Hangus',
    ];

    public static function find(int $id): ?array { return Db::first('SELECT * FROM vouchers WHERE id = ?', [$id]); }

    // ------------------------------------------------------------------ admin

    /** @throws InvalidArgumentException bila isian tidak valid */
    public static function simpan(array $d, ?int $id = null, ?array $penerima = null, string $alasan = ''): int
    {
        $s = fn($k) => is_scalar($d[$k] ?? null) ? trim((string)$d[$k]) : '';
        $nama = mb_substr($s('name'), 0, 120);
        if ($nama === '') throw new InvalidArgumentException('Nama voucher wajib diisi.');
        $tipe = $s('tipe');
        if (!isset(self::TIPE[$tipe])) throw new InvalidArgumentException('Pilih jenis voucher.');
        $hadiahNama = mb_substr($s('hadiah_nama'), 0, 150);
        if ($tipe === 'hadiah') {
            // hadiah barang: tidak punya nilai rupiah (tidak mengubah tagihan)
            if ($hadiahNama === '') throw new InvalidArgumentException('Tulis nama barang hadiahnya (mis. "Totebag eksklusif").');
            $nt = 'rupiah'; $nilai = 0.0;
        } else {
            $nt = $s('nilai_tipe') === 'rupiah' ? 'rupiah' : 'persen';
            $nilai = (float)Util::parseNum($s('nilai'));
            if ($nilai <= 0) throw new InvalidArgumentException('Nilai voucher harus lebih dari 0.');
            if ($nt === 'persen' && $nilai > 100) throw new InvalidArgumentException('Persen tidak boleh lebih dari 100.');
            if ($nt === 'rupiah') $nilai = Util::idr($nilai);
            $hadiahNama = '';
        }
        $maks = Util::idr(max(0, (float)Util::parseNum($s('maks_potongan'))));
        $min  = Util::idr(max(0, (float)Util::parseNum($s('min_belanja'))));
        $kuota = max(0, (int)preg_replace('/\D/', '', $s('kuota')));
        $trip = max(0, (int)$s('trip_id'));
        if ($trip && !Db::val('SELECT COUNT(*) FROM trips WHERE id = ?', [$trip], 0)) throw new InvalidArgumentException('Trip tidak ditemukan.');
        $mulai = $s('mulai'); $selesai = $s('selesai');
        foreach ([$mulai, $selesai] as $t) if ($t !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) throw new InvalidArgumentException('Format tanggal tidak valid.');
        if ($selesai === '') throw new InvalidArgumentException('Tanggal berakhir wajib diisi (voucher yang tidak terpakai akan hangus pada tanggal itu).');
        if ($mulai !== '' && $mulai > $selesai) throw new InvalidArgumentException('Tanggal berakhir tidak boleh sebelum tanggal mulai.');
        $ada = $id ? self::find($id) : null;
        if ($id && !$ada) throw new InvalidArgumentException('Voucher tidak ditemukan.');
        // voucher khusus: ditentukan saat dibuat ($penerima), tidak bisa diubah jadi umum/sebaliknya; kuota tidak dipakai
        $khusus = $ada ? (int)($ada['khusus'] ?? 0) === 1 : $penerima !== null;
        if ($khusus && $tipe === 'pertama') throw new InvalidArgumentException('Voucher khusus tidak bisa berjenis "customer pertama".');
        if ($khusus) $kuota = 0;
        if ($penerima !== null && !$ada) {
            $penerima = array_values(array_unique(array_filter(array_map('intval', $penerima), fn($x) => $x > 0)));
            if (!$penerima) throw new InvalidArgumentException('Pilih minimal satu penerima voucher.');
            foreach ($penerima as $pid) if (!CustomerRepo::find($pid)) throw new InvalidArgumentException('Ada penerima yang tidak ditemukan (customer #' . $pid . ').');
        }
        if ($ada && $kuota > 0 && $kuota < (int)$ada['diklaim']) {
            throw new InvalidArgumentException('Kuota tidak boleh di bawah jumlah yang sudah diklaim (' . (int)$ada['diklaim'] . ').');
        }
        // jenis voucher yang sudah diklaim tidak boleh berubah antara uang ↔ hadiah (klaim lama bisa salah hitung)
        if ($ada && (int)$ada['diklaim'] > 0 && (($ada['tipe'] === 'hadiah') !== ($tipe === 'hadiah'))) {
            throw new InvalidArgumentException('Voucher ini sudah diklaim customer, jadi jenisnya tidak bisa diubah antara hadiah barang dan voucher uang. Buat voucher baru saja.');
        }
        $foto = $ada ? (string)($ada['hadiah_foto'] ?? '') : '';
        if ($tipe === 'hadiah' && !empty($_FILES['hadiah_foto']['name'])) $foto = Uploader::image('hadiah_foto', 'voucher', 900);
        // v30: foto hadiah yang sudah diunggah saat pengajuan (disetujui Owner belakangan)
        elseif ($tipe === 'hadiah' && preg_match('~^uploads/voucher/[A-Za-z0-9._-]+$~', (string)($d['_hadiah_foto'] ?? ''))) $foto = (string)$d['_hadiah_foto'];
        if (!empty($d['hapus_foto'])) $foto = '';
        $row = ['name' => $nama, 'tipe' => $tipe, 'nilai_tipe' => $nt, 'nilai' => $nilai, 'maks_potongan' => $nt === 'persen' ? $maks : 0,
                'min_belanja' => $min, 'kuota' => $kuota, 'trip_id' => $trip, 'mulai' => $mulai !== '' ? $mulai : null, 'selesai' => $selesai,
                'aktif' => !empty($d['aktif']) ? 1 : 0, 'catatan' => mb_substr($s('catatan'), 0, 255), 'updated_at' => Util::now(),
                // v29: bisa digabung (kotak dicentang = boleh; tidak dicentang = harus dipakai sendirian), hadiah barang, khusus customer pertama
                'sendiri' => empty($d['gabung']) ? 1 : 0, 'hadiah_nama' => $hadiahNama, 'hadiah_foto' => $tipe === 'hadiah' ? $foto : '',
                'hanya_baru' => $tipe !== 'pertama' && !$khusus && !empty($d['hanya_baru']) ? 1 : 0];
        if ($ada) {
            Db::update('vouchers', $row, 'id = :id', ['id' => $id]);
            Audit::log('voucher_diubah', 'voucher', $id, $ada, $row);
            return $id;
        }
        $row += ['diklaim' => 0, 'khusus' => $khusus ? 1 : 0, 'created_by' => Auth::username(), 'created_at' => Util::now()];
        if (!$khusus) {
            $nid = Db::insert('vouchers', $row);
            Audit::log('voucher_dibuat', 'voucher', $nid, null, $row);
            return $nid;
        }
        $nid = (int)Db::transaction(function () use ($row, $penerima, $alasan) {
            $nid = Db::insert('vouchers', $row);
            foreach ($penerima as $pid) self::tambahPenerimaRaw($nid, (int)$pid, $alasan);
            return $nid;
        });
        Audit::log('voucher_dibuat', 'voucher', $nid, null, $row + ['penerima' => $penerima], 'Voucher khusus untuk ' . count($penerima) . ' customer');
        return $nid;
    }

    public static function setAktif(int $id, bool $aktif): void
    {
        if (!self::find($id)) return;
        Db::update('vouchers', ['aktif' => $aktif ? 1 : 0, 'updated_at' => Util::now()], 'id = :id', ['id' => $id]);
        Audit::log($aktif ? 'voucher_diaktifkan' : 'voucher_dinonaktifkan', 'voucher', $id);
    }

    /** Hapus hanya bila belum ada yang mengklaim; kalau sudah, cukup dinonaktifkan. */
    public static function hapus(int $id): void
    {
        $v = self::find($id);
        if (!$v) return;
        if ((int)Db::val('SELECT COUNT(*) FROM voucher_claims WHERE voucher_id = ?', [$id], 0) > 0) {
            throw new RuntimeException('Voucher ini sudah diklaim customer, jadi tidak bisa dihapus. Nonaktifkan saja supaya tidak bisa diklaim lagi.');
        }
        Db::delete('voucher_penerima', 'voucher_id = :id', ['id' => $id]);
        Db::delete('vouchers', 'id = :id', ['id' => $id]);
        Audit::log('voucher_dihapus', 'voucher', $id, $v);
    }

    // ------------------------------------------------------------- aturan dasar

    public static function berlaku(array $v): bool
    {
        $h = Util::today();
        return !empty($v['aktif']) && (empty($v['mulai']) || (string)$v['mulai'] <= $h) && (empty($v['selesai']) || (string)$v['selesai'] >= $h);
    }

    public static function kedaluwarsa(array $v): bool { return !empty($v['selesai']) && (string)$v['selesai'] < Util::today(); }

    public static function habis(array $v): bool { return (int)$v['kuota'] > 0 && (int)$v['diklaim'] >= (int)$v['kuota']; }

    /** "Sudah diklaim X%" — null bila tanpa kuota. */
    public static function persenKlaim(array $v): ?int
    {
        if (!empty($v['khusus'])) return null;   // voucher khusus: tidak ada "kuota" yang diperebutkan
        $k = (int)$v['kuota'];
        return $k > 0 ? (int)min(100, floor(((int)$v['diklaim']) * 100 / $k)) : null;
    }

    /** Customer pertama = belum punya invoice lain yang sudah ditutup / ada pembayarannya. */
    public static function pertama(int $cid, int $kecualiInvoice = 0): bool
    {
        return (int)Db::val("SELECT COUNT(*) FROM invoices WHERE customer_id = ? AND id <> ? AND status <> 'batal' AND deleted_at IS NULL
                             AND (finalized_at IS NOT NULL OR paid > 0)", [$cid, $kecualiInvoice], 0) === 0;
    }

    /** Nilai voucher untuk total barang tertentu (potongan, atau jumlah cashback). */
    public static function hitung(array $v, float $itemTotal): float
    {
        if ($itemTotal <= 0 || !self::uang($v)) return 0.0;
        $n = $v['nilai_tipe'] === 'persen' ? $itemTotal * min(100.0, (float)$v['nilai']) / 100 : (float)$v['nilai'];
        $cap = (float)$v['maks_potongan'];
        if ($cap > 0) $n = min($n, $cap);
        return Util::idr(max(0, min($n, $itemTotal)));
    }

    // -------------------------------------------------------------------- klaim

    /** Alasan customer belum bisa mengklaim voucher ini; null bila boleh. */
    public static function alasanTidakBisaKlaim(array $v, int $cid): ?string
    {
        if (!self::berlaku($v)) return self::kedaluwarsa($v) ? 'Voucher ini sudah berakhir.' : 'Voucher ini belum/tidak bisa diklaim sekarang.';
        if (!empty($v['khusus']) && !self::penerima($v, $cid)) return 'Voucher ini khusus untuk customer tertentu.';
        if (self::habis($v)) return 'Yah, kuota voucher ini sudah habis.';
        if (Db::val('SELECT COUNT(*) FROM voucher_claims WHERE voucher_id = ? AND customer_id = ?', [(int)$v['id'], $cid], 0)) return 'Voucher ini sudah kamu klaim.';
        if (($v['tipe'] === 'pertama' || !empty($v['hanya_baru'])) && !self::pertama($cid)) return 'Voucher ini khusus customer pertama.';
        return null;
    }

    /** Klaim voucher. Kuota diambil atomik saat klaim. @return array{claim_id:int,terpasang:?string} */
    public static function klaim(int $voucherId, int $cid): array
    {
        $v = self::find($voucherId);
        if (!$v || !CustomerRepo::find($cid)) throw new RuntimeException('Voucher tidak ditemukan.');
        if ($a = self::alasanTidakBisaKlaim($v, $cid)) throw new RuntimeException($a);
        $claimId = 0;
        try {
            $claimId = (int)Db::transaction(function () use ($voucherId, $cid) {
                $n = Db::run('UPDATE vouchers SET diklaim = diklaim + 1, updated_at = ? WHERE id = ? AND aktif = 1 AND (kuota = 0 OR diklaim < kuota)',
                    [Util::now(), $voucherId])->rowCount();
                if ($n < 1) throw new RuntimeException('Yah, kuota voucher ini sudah habis.');
                return Db::insert('voucher_claims', ['voucher_id' => $voucherId, 'customer_id' => $cid, 'status' => 'diklaim', 'invoice_id' => 0,
                    'amount' => 0, 'claimed_at' => Util::now()]);
            });
        } catch (PDOException $e) {
            // indeks unik (voucher + customer) — klaim ganda dari dua tab / klik ganda
            throw new RuntimeException('Voucher ini sudah kamu klaim.');
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            // indeks unik (voucher + customer) — klaim ganda dari dua tab / klik ganda
            throw new RuntimeException('Voucher ini sudah kamu klaim.');
        }
        Audit::log('voucher_diklaim', 'voucher', $voucherId, null, ['customer_id' => $cid, 'claim_id' => $claimId], 'Customer mengklaim voucher dari portal');
        self::terapkanSemua($cid);
        $c = Db::first("SELECT c.status, i.number FROM voucher_claims c LEFT JOIN invoices i ON i.id = c.invoice_id WHERE c.id = ?", [$claimId]);
        return ['claim_id' => $claimId, 'terpasang' => ($c && $c['status'] === 'terpakai') ? (string)$c['number'] : null];
    }

    // ---------------------------------------------------- penempelan ke invoice

    /** Hitung ulang invoice customer yang belum ditutup (terbaru dulu) supaya voucher baru langsung menempel. */
    public static function terapkanSemua(int $cid): void
    {
        foreach (Db::all("SELECT id FROM invoices WHERE customer_id = ? AND status <> 'batal' AND deleted_at IS NULL AND (balance > 0.5 OR total <= 0.5) ORDER BY id DESC", [$cid]) as $i) {
            InvoiceRepo::recalc((int)$i['id']);
            if (!Db::val("SELECT COUNT(*) FROM voucher_claims WHERE customer_id = ? AND status = 'diklaim'", [$cid], 0)) break;
        }
    }

    /** Alasan voucher TIDAK cocok untuk invoice ini; null bila cocok. */
    private static function cocok(array $v, array $inv, float $itemTotal, bool $cekTanggal = true): ?string
    {
        if ($cekTanggal && self::kedaluwarsa($v)) return 'kedaluwarsa';
        if ((int)$v['trip_id'] > 0 && (int)$v['trip_id'] !== (int)$inv['trip_id']) return 'trip';
        if ($itemTotal <= 0) return 'kosong';
        if ((float)$v['min_belanja'] > 0 && $itemTotal + 0.5 < (float)$v['min_belanja']) return 'min_belanja';
        if (($v['tipe'] === 'pertama' || !empty($v['hanya_baru'])) && !self::pertama((int)$inv['customer_id'], (int)$inv['id'])) return 'bukan_pertama';
        return null;
    }

    private static function lepas(int $claimId, bool $hangus): void
    {
        Db::update('voucher_claims', ['status' => $hangus ? 'hangus' : 'diklaim', 'invoice_id' => 0, 'used_at' => null, 'amount' => 0],
            'id = :id AND status = :s', ['id' => $claimId, 's' => 'terpakai']);
    }

    /** Dipanggil saat invoice dibatalkan / dihapus: voucher dikembalikan ke customer (atau hangus bila sudah berakhir). */
    public static function lepasDariInvoice(int $invoiceId): void
    {
        foreach (Db::all("SELECT c.id, v.selesai FROM voucher_claims c JOIN vouchers v ON v.id = c.voucher_id WHERE c.invoice_id = ? AND c.status = 'terpakai'", [$invoiceId]) as $c) {
            self::lepas((int)$c['id'], !empty($c['selesai']) && (string)$c['selesai'] < Util::today());
        }
        Db::update('invoices', ['voucher_claim_id' => 0, 'voucher_discount' => 0], 'id = :id', ['id' => $invoiceId]);
    }

    /**
     * Dipanggil dari InvoiceRepo::recalc. Memasang / mempertahankan / melepas voucher sesuai kondisi invoice.
     *  - Voucher yang SUDAH menempel dipertahankan selama masih memenuhi syarat (tidak ditukar-tukar setiap hitung ulang).
     *  - Slot yang masih kosong diisi voucher terbaik untuk customer: voucher uang dengan nilai terbesar dulu, lalu hadiah barang
     *    (yang paling cepat berakhir dulu). Voucher "tidak bisa digabung" hanya dipakai sendirian.
     * @return array{0:float,1:int} [total potongan voucher untuk invoice ini, id klaim utama (0 = tidak ada voucher uang)]
     */
    public static function selaraskan(array $inv, float $itemTotal): array
    {
        $invId = (int)$inv['id']; $cid = (int)$inv['customer_id'];
        $batal = (string)$inv['status'] === 'batal' || !empty($inv['deleted_at']);
        $terkunci = !empty($inv['finalized_at']);
        $stored = [(float)($inv['voucher_discount'] ?? 0), (int)($inv['voucher_claim_id'] ?? 0)];
        if ($batal) { self::lepasDariInvoice($invId); return [0.0, 0]; }

        if ($terkunci) return $stored;   // invoice sudah ditutup: nilainya terkunci, tanpa query tambahan

        // satu query: klaim yang sedang menempel di invoice ini + klaim customer yang belum terpakai
        $terikat = []; $kandidat = [];
        foreach (Db::all("SELECT c.id AS claim_id, c.status AS claim_status, c.invoice_id AS claim_invoice, c.amount AS claim_amount, v.*
                          FROM voucher_claims c JOIN vouchers v ON v.id = c.voucher_id
                          WHERE c.customer_id = ? AND (c.status = 'diklaim' OR c.invoice_id = ?) ORDER BY c.id", [$cid, $invId]) as $k) {
            if ($k['claim_status'] === 'diklaim') $kandidat[] = $k;
            elseif ((int)$k['claim_invoice'] === $invId && in_array($k['claim_status'], ['terpakai', 'selesai'], true)) $terikat[] = $k;
        }
        if (!$terikat && !$kandidat) return [0.0, 0];

        // 1) kumpulkan semua voucher yang BISA dipakai di invoice ini.
        //    Yang sudah menempel tetap boleh walau tanggal berakhirnya lewat (customer sudah memakainya), selama syarat lain terpenuhi.
        $tetap = []; $pool = [];
        foreach ($terikat as $k) {
            if ($k['claim_status'] === 'selesai') { $k['_nilai'] = (float)$k['claim_amount']; $tetap[] = $k; continue; }   // cashback sudah cair: tidak diubah
            $alasan = self::cocok($k, $inv, $itemTotal, false);
            if ($alasan !== null) { self::lepas((int)$k['claim_id'], $alasan === 'kedaluwarsa'); continue; }
            $k['_nilai'] = self::hitung($k, $itemTotal); $k['_ikat'] = 1; $pool[] = $k;
        }
        foreach ($kandidat as $k) {
            if (self::cocok($k, $inv, $itemTotal) !== null) continue;
            $k['_nilai'] = self::hitung($k, $itemTotal); $k['_ikat'] = 0; $pool[] = $k;
        }

        // 2) pilih yang paling menguntungkan customer: voucher uang dulu (nilai terbesar; bila sama, yang sudah menempel dipertahankan),
        //    dengan batas jumlah per invoice dan aturan "tidak bisa digabung"; potongan yang sudah habis (melebihi total barang) tidak memakan voucher.
        $uang = array_values(array_filter($pool, fn($k) => self::uang($k) && (float)$k['_nilai'] > 0));
        usort($uang, fn($a, $b) => self::urutan($a, $b));
        $pilihGabung = function (array $awal) use ($uang, $itemTotal): array {
            $sel = $awal; $sisa = Util::idr($itemTotal);
            foreach ($sel as $t) if (self::uang($t) && $t['tipe'] !== 'cashback') $sisa -= (float)$t['_nilai'];
            foreach ($uang as $k) {
                if (!empty($k['sendiri']) || !self::bolehMasuk($k, $sel)) continue;
                if ($k['tipe'] !== 'cashback') { if ($sisa <= 0.5) continue; $sisa -= min((float)$k['_nilai'], $sisa); }
                $sel[] = $k;
            }
            return $sel;
        };
        $nilaiSet = function (array $sel) use ($itemTotal): float {
            $sisa = Util::idr($itemTotal); $n = 0.0;
            foreach ($sel as $t) {
                if (!self::uang($t)) continue;
                if ($t['tipe'] === 'cashback') { $n += (float)$t['_nilai']; continue; }
                $x = min((float)$t['_nilai'], max(0.0, $sisa)); $sisa -= $x; $n += $x;
            }
            return $n;
        };
        $terpilih = $pilihGabung($tetap);
        if (!$tetap) {
            // satu voucher "harus sendirian" hanya dipilih bila nilainya lebih besar dari gabungan terbaik
            foreach ($uang as $k) {
                if (empty($k['sendiri'])) continue;
                if ($nilaiSet([$k]) > $nilaiSet($terpilih) + 0.5 || (!$terpilih && (float)$k['_nilai'] > 0)) $terpilih = [$k];
                break;   // $uang sudah urut nilai terbesar: cukup yang pertama
            }
        }
        // 3) lalu hadiah barang: yang sudah menempel dulu, kemudian yang paling cepat berakhir
        $hadiah = array_values(array_filter($pool, fn($k) => !self::uang($k)));
        usort($hadiah, fn($a, $b) => [-(int)$a['_ikat'], (string)($a['selesai'] ?? '9999'), (int)$a['claim_id']] <=> [-(int)$b['_ikat'], (string)($b['selesai'] ?? '9999'), (int)$b['claim_id']]);
        foreach ($hadiah as $k) if (self::bolehMasuk($k, $terpilih)) $terpilih[] = $k;

        // terapkan: lepas yang tidak terpilih lagi, pasang yang baru terpilih
        $idPilih = array_flip(array_map(fn($k) => (int)$k['claim_id'], $terpilih));
        foreach ($pool as $k) {
            if (!empty($k['_ikat']) && !isset($idPilih[(int)$k['claim_id']])) self::lepas((int)$k['claim_id'], self::kedaluwarsa($k));
        }
        $akhir = [];
        foreach ($terpilih as $k) {
            if ($k['claim_status'] === 'selesai' || !empty($k['_ikat'])) { $akhir[] = $k; continue; }
            $ok = Db::update('voucher_claims', ['status' => 'terpakai', 'invoice_id' => $invId, 'used_at' => Util::now(), 'amount' => (float)$k['_nilai']],
                'id = :id AND status = :s', ['id' => (int)$k['claim_id'], 's' => 'diklaim']);
            if ($ok < 1) continue;   // keburu dipakai proses lain
            $k['claim_amount'] = (float)$k['_nilai'];
            $akhir[] = $k;
            Audit::log('voucher_dipasang', 'invoice', $invId, null, ['voucher' => $k['name'], 'nilai' => (float)$k['_nilai'], 'tipe' => $k['tipe']]);
        }
        $terpilih = $akhir;

        // 4) total potongan: jumlah voucher diskon (bukan cashback / hadiah), tidak pernah melebihi total barang
        usort($terpilih, fn($a, $b) => self::urutan($a, $b));
        $sisa = Util::idr($itemTotal); $potongan = 0.0; $utama = 0;
        foreach ($terpilih as $k) {
            $nilai = (float)$k['_nilai'];
            if (self::uang($k) && $k['tipe'] !== 'cashback') { $nilai = Util::idr(max(0.0, min($nilai, $sisa))); $sisa -= $nilai; $potongan += $nilai; }
            if ($k['claim_status'] !== 'selesai' && abs($nilai - (float)$k['claim_amount']) > 0.5) {
                Db::update('voucher_claims', ['amount' => $nilai], 'id = :id', ['id' => (int)$k['claim_id']]);
            }
            if ($utama === 0 && self::uang($k)) $utama = (int)$k['claim_id'];
        }
        return [Util::idr($potongan), $utama];
    }

    /** Urutan prioritas: nilai terbesar dulu; bila sama, diskon langsung sebelum cashback, lalu yang sudah menempel; hadiah paling akhir. */
    private static function urutan(array $a, array $b): int
    {
        $ka = [self::uang($a) ? 0 : 1, -(float)$a['_nilai'], $a['tipe'] === 'cashback' ? 1 : 0, -(int)($a['_ikat'] ?? 1), (int)$a['claim_id']];
        $kb = [self::uang($b) ? 0 : 1, -(float)$b['_nilai'], $b['tipe'] === 'cashback' ? 1 : 0, -(int)($b['_ikat'] ?? 1), (int)$b['claim_id']];
        return $ka <=> $kb;
    }

    /** Boleh ditambahkan ke daftar voucher terpilih? (batas jumlah per jenis & aturan "tidak bisa digabung") */
    private static function bolehMasuk(array $k, array $terpilih): bool
    {
        $nUang = 0; $nHadiah = 0;
        foreach ($terpilih as $t) {
            if (!empty($t['sendiri'])) return false;            // yang sudah ada harus sendirian
            self::uang($t) ? $nUang++ : $nHadiah++;
        }
        if (!empty($k['sendiri']) && $terpilih) return false;  // yang ini harus sendirian
        return self::uang($k) ? $nUang < self::maksUang() : $nHadiah < self::maksHadiah();
    }

    /** Cashback masuk ke saldo customer setelah invoice (yang sudah ditutup) lunas. Idempotent. (v29: semua voucher cashback di invoice ini) */
    public static function cairkan(array $inv): void
    {
        if (!in_array($inv['status'], ['lunas', 'lebih_bayar'], true)) return;
        foreach (Db::all("SELECT c.id AS claim_id, v.* FROM voucher_claims c JOIN vouchers v ON v.id = c.voucher_id
                          WHERE c.invoice_id = ? AND c.status = 'terpakai' AND v.tipe = 'cashback' ORDER BY c.id", [(int)$inv['id']]) as $cl) {
            // nilai cashback mengikuti belanja yang BENAR-BENAR tertagih sekarang (barang kosong / revisi tidak boleh membuat cashback lebih besar)
            if (self::cocok($cl, $inv, (float)$inv['item_total'], false) !== null) continue;
            $cl['amount'] = self::hitung($cl, (float)$inv['item_total']);
            if ((float)$cl['amount'] <= 0) continue;
            $n = Db::update('voucher_claims', ['status' => 'selesai', 'settled_at' => Util::now()], 'id = :id AND status = :s', ['id' => (int)$cl['claim_id'], 's' => 'terpakai']);
            if ($n < 1) continue;
            $creditId = Db::insert('store_credits', [
                'customer_id' => (int)$inv['customer_id'], 'amount' => (float)$cl['amount'], 'used_amount' => 0,
                'source_invoice_id' => (int)$inv['id'], 'target_invoice_id' => 0, 'kind' => 'saldo_trip', 'status' => 'aktif',
                'note' => 'Cashback voucher ' . $cl['name'] . ' (' . $inv['number'] . ')', 'created_by' => 'sistem', 'created_at' => Util::now(),
            ]);
            Db::update('voucher_claims', ['credit_id' => $creditId, 'amount' => (float)$cl['amount']], 'id = :id', ['id' => (int)$cl['claim_id']]);
            Audit::log('voucher_cashback_cair', 'invoice', (int)$inv['id'], null, ['jumlah' => (float)$cl['amount'], 'credit_id' => $creditId], $cl['name']);
            // kalau customer sudah punya invoice yang lebih baru, saldo langsung terpakai di sana
            foreach (Db::all("SELECT id FROM invoices WHERE customer_id = ? AND id > ? AND status <> 'batal' AND deleted_at IS NULL AND balance > 0.5 ORDER BY id", [(int)$inv['customer_id'], (int)$inv['id']]) as $b) {
                PaymentRepo::autoPakaiSaldo((int)$b['id']);
            }
        }
    }

    /**
     * Invoice tidak lagi lunas (pembayaran dibatalkan) atau dibatalkan: cashback yang BELUM terpakai ditarik kembali
     * dan klaimnya kembali "terpakai" (akan cair lagi bila invoice lunas lagi). Saldo yang sudah terpotong ke invoice lain
     * tidak ditarik — jumlahnya dibiarkan apa adanya.
     */
    public static function tarik(int $invoiceId): void
    {
        foreach (Db::all("SELECT c.id, c.credit_id FROM voucher_claims c WHERE c.invoice_id = ? AND c.status = 'selesai' AND c.credit_id > 0", [$invoiceId]) as $c) {
            $k = Db::first('SELECT * FROM store_credits WHERE id = ?', [(int)$c['credit_id']]);
            if (!$k) continue;
            if ($k['status'] === 'aktif' && (float)$k['used_amount'] <= 0) {
                Db::update('store_credits', ['status' => 'batal', 'note' => trim((string)$k['note'] . ' [ditarik: invoice tidak lagi lunas]')], 'id = :id', ['id' => (int)$k['id']]);
                Db::update('voucher_claims', ['status' => 'terpakai', 'credit_id' => 0, 'settled_at' => null], 'id = :id', ['id' => (int)$c['id']]);
                Audit::log('voucher_cashback_ditarik', 'invoice', $invoiceId, null, ['credit_id' => (int)$k['id'], 'jumlah' => (float)$k['amount']], 'Cashback ditarik kembali');
            } elseif ((float)$k['used_amount'] > 0 && $k['status'] === 'aktif') {
                Db::update('store_credits', ['amount' => (float)$k['used_amount'], 'status' => 'terpakai'], 'id = :id', ['id' => (int)$k['id']]);   // sisa yang belum terpakai ditarik
            }
        }
    }

    /** Klaim yang belum terpakai pada voucher yang sudah berakhir menjadi hangus. @return int jumlah klaim yang hangus */
    public static function hanguskan(bool $paksa = false): int
    {
        try {
            // tanggal berakhir berbasis HARI, jadi cukup dijalankan sekali sehari (bukan di tiap halaman portal)
            if (!$paksa && Settings::get('voucher_hangus', '') === Util::today()) return 0;
            Settings::set('voucher_hangus', Util::today());
            return Db::run("UPDATE voucher_claims SET status = 'hangus' WHERE status = 'diklaim'
                            AND voucher_id IN (SELECT id FROM vouchers WHERE selesai IS NOT NULL AND selesai < ?)", [Util::today()])->rowCount();
        } catch (Throwable $e) { return 0; }
    }


    // ------------------------------------------------------- voucher khusus (v1.7.4)

    /** Apakah customer ini penerima voucher khusus tersebut. */
    public static function penerima(array $v, int $cid): bool
    {
        return (bool)Db::val('SELECT COUNT(*) FROM voucher_penerima WHERE voucher_id = ? AND customer_id = ?', [(int)$v['id'], $cid], 0);
    }

    private static function tambahPenerimaRaw(int $voucherId, int $cid, string $alasan = ''): bool
    {
        try {
            Db::insert('voucher_penerima', ['voucher_id' => $voucherId, 'customer_id' => $cid, 'alasan' => mb_substr($alasan, 0, 255),
                'created_by' => Auth::username(), 'created_at' => Util::now()]);
            return true;
        } catch (Throwable $e) { return false; }   // sudah terdaftar (indeks unik)
    }

    /** Tambah penerima ke voucher khusus. @return int jumlah yang benar-benar ditambahkan */
    public static function tambahPenerima(int $voucherId, array $cids, string $alasan = ''): int
    {
        $v = self::find($voucherId);
        if (!$v || empty($v['khusus'])) throw new RuntimeException('Hanya voucher khusus yang punya daftar penerima.');
        $n = 0;
        foreach (array_unique(array_map('intval', $cids)) as $cid) {
            if ($cid > 0 && CustomerRepo::find($cid) && self::tambahPenerimaRaw($voucherId, $cid, $alasan)) $n++;
        }
        if ($n) Audit::log('voucher_penerima_ditambah', 'voucher', $voucherId, null, ['customer_ids' => array_values($cids)], $n . ' penerima ditambahkan');
        return $n;
    }

    /** Cabut penerima — hanya bila belum mengklaim. */
    public static function cabutPenerima(int $voucherId, int $cid): void
    {
        if (Db::val('SELECT COUNT(*) FROM voucher_claims WHERE voucher_id = ? AND customer_id = ?', [$voucherId, $cid], 0)) {
            throw new RuntimeException('Customer ini sudah mengklaim voucher tersebut, jadi tidak bisa dicabut.');
        }
        Db::delete('voucher_penerima', 'voucher_id = :v AND customer_id = :c', ['v' => $voucherId, 'c' => $cid]);
        Audit::log('voucher_penerima_dicabut', 'voucher', $voucherId, null, ['customer_id' => $cid]);
    }

    /** Daftar penerima + status klaimnya untuk admin. */
    public static function daftarPenerima(int $voucherId): array
    {
        return Db::all("SELECT p.customer_id, p.alasan, p.created_at, cu.invoice_name, cu.wa, cu.code,
                               c.status AS klaim_status, c.claimed_at, c.amount, i.number AS invoice_number
                        FROM voucher_penerima p
                        JOIN customers cu ON cu.id = p.customer_id
                        LEFT JOIN voucher_claims c ON c.voucher_id = p.voucher_id AND c.customer_id = p.customer_id
                        LEFT JOIN invoices i ON i.id = c.invoice_id
                        WHERE p.voucher_id = ? ORDER BY p.id ASC", [$voucherId]);
    }

    // ------------------------------------------------------------------ tampilan

    /** Data voucher untuk portal customer: yang bisa diklaim + milik customer. */
    public static function untukPortal(int $cid): array
    {
        self::hanguskan();
        $tersedia = [];
        foreach (Db::all('SELECT * FROM vouchers WHERE aktif = 1 ORDER BY selesai, id') as $v) {
            if (self::alasanTidakBisaKlaim($v, $cid) === null) $tersedia[] = $v;
        }
        // voucher khusus (hadiah pribadi) tampil paling depan; urutan lain tetap
        $urut = array_keys($tersedia);
        usort($urut, fn($x, $y) => [empty($tersedia[$x]['khusus']) ? 1 : 0, $x] <=> [empty($tersedia[$y]['khusus']) ? 1 : 0, $y]);
        $tersedia = array_map(fn($k) => $tersedia[$k], $urut);
        $milik = Db::all("SELECT c.*, v.name, v.tipe, v.nilai_tipe, v.nilai, v.maks_potongan, v.min_belanja, v.selesai, v.trip_id, v.hadiah_nama, v.hadiah_foto, i.number AS invoice_number
                          FROM voucher_claims c JOIN vouchers v ON v.id = c.voucher_id LEFT JOIN invoices i ON i.id = c.invoice_id
                          WHERE c.customer_id = ? ORDER BY c.id DESC LIMIT 30", [$cid]);
        return ['tersedia' => $tersedia, 'milik' => $milik];
    }

    /** Voucher yang tampil untuk pengunjung yang belum masuk (tanpa menandai apa pun). */
    public static function publik(): array
    {
        $out = [];
        foreach (Db::all('SELECT * FROM vouchers WHERE aktif = 1 AND COALESCE(khusus, 0) = 0 ORDER BY selesai, id LIMIT 10') as $v) {
            if (self::berlaku($v) && !self::habis($v)) $out[] = $v;
        }
        return $out;
    }

    /** Ringkasan satu voucher: "10% maks. Rp 20.000", "Rp 15.000", dst. */
    public static function ringkas(array $v): string
    {
        if (($v['tipe'] ?? '') === 'hadiah') return 'Hadiah: ' . (string)($v['hadiah_nama'] ?? '') . ' (gratis)';
        $s = $v['nilai_tipe'] === 'persen' ? rtrim(rtrim(number_format((float)$v['nilai'], 2, ',', ''), '0'), ',') . '%' : Util::rp($v['nilai']);
        if ($v['nilai_tipe'] === 'persen' && (float)$v['maks_potongan'] > 0) $s .= ' (maks. ' . Util::rp($v['maks_potongan']) . ')';
        return $s;
    }

    /** Nilai pendek untuk kupon: "10%" atau "Rp 15.000". */
    public static function nilaiSingkat(array $v): string
    {
        if (($v['tipe'] ?? '') === 'hadiah') return 'GRATIS';
        return $v['nilai_tipe'] === 'persen' ? rtrim(rtrim(number_format((float)$v['nilai'], 2, ',', ''), '0'), ',') . '%' : Util::rp($v['nilai']);
    }

    /** "maks. Rp 25.000" untuk voucher persen yang dibatasi; kosong untuk lainnya. */
    public static function batasTeks(array $v): string
    {
        return ($v['nilai_tipe'] === 'persen' && (float)$v['maks_potongan'] > 0) ? 'maks. ' . Util::rp($v['maks_potongan']) : '';
    }

    public static function syarat(array $v): string
    {
        $o = [];
        if ((float)$v['min_belanja'] > 0) $o[] = 'Min. belanja ' . Util::rp($v['min_belanja']);
        if ((int)$v['trip_id'] > 0) $o[] = 'Khusus ' . (string)Db::val('SELECT name FROM trips WHERE id = ?', [(int)$v['trip_id']], 'trip tertentu');
        if ($v['tipe'] === 'pertama' || !empty($v['hanya_baru'])) $o[] = 'Customer pertama';
        if (!empty($v['selesai'])) $o[] = 'Berlaku sampai ' . Util::fmtDate($v['selesai']);
        return implode(' · ', $o);
    }

    /** Sisa waktu untuk tiket: "Berakhir hari ini", "3 hari lagi", atau "Sampai 26 Okt 2026". */
    public static function sisaTeks(array $v): string
    {
        if (empty($v['selesai'])) return 'Tanpa batas waktu';
        $d = (int)floor((strtotime((string)$v['selesai'] . ' 00:00:00') - strtotime(Util::today() . ' 00:00:00')) / 86400);
        if ($d <= 0) return 'Berakhir hari ini';
        return $d <= 7 ? $d . ' hari lagi' : 'Sampai ' . Util::fmtDate($v['selesai']);
    }

    /** Baris "Syarat & ketentuan" untuk tiket. */
    public static function skDaftar(array $v): array
    {
        $o = [];
        $o[] = match ($v['tipe']) {
            'cashback' => 'Cashback ' . self::ringkas($v) . ' masuk ke saldomu setelah invoice yang memakainya ditutup dan lunas.',
            'hadiah'   => 'Hadiah barang gratis: ' . (string)($v['hadiah_nama'] ?? '') . ' — ikut dikemas bersama paket di invoice yang memakainya (tidak mengubah tagihan).',
            default    => 'Potongan ' . self::ringkas($v) . ' langsung mengurangi invoice.',
        };
        if ((float)$v['min_belanja'] > 0) $o[] = 'Minimal belanja ' . Util::rp($v['min_belanja']) . ' pada invoice.';
        $o[] = (int)$v['trip_id'] > 0 ? 'Khusus ' . (string)Db::val('SELECT name FROM trips WHERE id = ?', [(int)$v['trip_id']], 'trip tertentu') . '.' : 'Berlaku untuk semua trip.';
        if ($v['tipe'] === 'pertama' || !empty($v['hanya_baru'])) $o[] = 'Hanya untuk customer yang belum pernah belanja & melunasi invoice.';
        if ((int)$v['kuota'] > 0 && $v['tipe'] === 'hadiah' && empty($v['khusus'])) $o[] = 'Stok hadiah terbatas.';
        if (!empty($v['selesai'])) $o[] = 'Berlaku sampai ' . Util::fmtDate($v['selesai']) . '. Yang belum terpakai setelah itu hangus.';
        if (!empty($v['khusus'])) $o[] = 'Voucher khusus — hanya untuk akunmu, tidak bisa dipindahkan.';
        elseif ((int)$v['kuota'] > 0) $o[] = 'Kuota terbatas ' . (int)$v['kuota'] . ' voucher, siapa cepat dia dapat.';
        if (!empty($v['catatan'])) $o[] = (string)$v['catatan'];
        $mu = self::maksUang(); $mh = self::maksHadiah();
        $o[] = 'Setelah diklaim otomatis dipakai di invoice berikutnya. ' . (!empty($v['sendiri'])
            ? 'Voucher ini tidak bisa digabung dengan voucher lain.'
            : ($mu > 1 || $v['tipe'] === 'hadiah' ? 'Bisa digabung: maks. ' . $mu . ' voucher potongan/cashback + ' . $mh . ' hadiah per invoice.' : 'Satu invoice maks. 1 voucher potongan/cashback (+ ' . $mh . ' hadiah barang).'));
        return $o;
    }

    /** Statistik satu voucher untuk admin. */
    public static function statistik(int $id): array
    {
        $per = ['diklaim' => 0, 'terpakai' => 0, 'selesai' => 0, 'hangus' => 0];
        $nilai = ['terpakai' => 0.0, 'selesai' => 0.0];
        foreach (Db::all('SELECT status, COUNT(*) AS n, COALESCE(SUM(amount),0) AS jml FROM voucher_claims WHERE voucher_id = ? GROUP BY status', [$id]) as $r) {
            $per[$r['status']] = (int)$r['n']; $nilai[$r['status']] = (float)$r['jml'];
        }
        $total = array_sum($per);
        return ['per' => $per, 'total' => $total, 'nilai_terpakai' => $nilai['terpakai'] + $nilai['selesai'], 'nilai_cair' => $nilai['selesai'],
                'dipakai' => $per['terpakai'] + $per['selesai']];
    }
}
