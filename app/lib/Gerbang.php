<?php
/**
 * Gerbang (v30 #17) — pemeriksaan "maker–checker" yang dipasang di aksi berisiko. Semua memakai Persetujuan::minta():
 *   boleh → lanjut, perlu persetujuan → diajukan ke Owner (data belum berubah), dilarang → berhenti dengan pesan.
 * Dipanggil SEBELUM data diubah. Saat Owner menyetujui, aksi aslinya dijalankan ulang dan gerbang ini otomatis lolos.
 */
class Gerbang
{
    private static function namaCust(int $cid): string { return (string)Db::val('SELECT invoice_name FROM customers WHERE id = ?', [$cid], ''); }

    /** pcs yang sudah dicentang dibeli. */
    public static function pcsDibeli(array $o): int
    {
        if (empty($o['bought_at'])) return 0;
        return $o['bought_qty'] !== null ? max(0, (int)$o['bought_qty']) : (int)$o['qty'];
    }

    /**
     * Perubahan barang: hapus / kurangi di bawah yang sudah dibeli / tandai tidak ada / pindah customer (barang sudah dibeli),
     * dan ubah harga setelah invoice dikirim.
     * @param array $ubah hapus(bool) qty(?int) tidak_ada(bool) pindah(?string) harga(?float)
     */
    public static function barang(array $o, array $ubah, string $kembali = ''): void
    {
        $dibeli = self::pcsDibeli($o);
        $inv = InvoiceRepo::find((int)$o['invoice_id']) ?: [];
        $nama = self::namaCust((int)$o['customer_id']);
        $info = ['ref_type' => 'order', 'ref_id' => (int)$o['id'], 'customer_id' => (int)$o['customer_id'], 'invoice_id' => (int)$o['invoice_id'],
                 'kembali' => $kembali, 'alasan' => (string)($ubah['alasan'] ?? '')];
        if ($dibeli > 0 && empty($o['rs'])) {
            $apa = null;
            if (!empty($ubah['hapus'])) $apa = 'Hapus';
            elseif (!empty($ubah['tidak_ada'])) $apa = 'Tandai tidak ada';
            elseif (isset($ubah['pindah']) && $ubah['pindah'] !== null) $apa = 'Pindah ke ' . $ubah['pindah'];
            elseif (isset($ubah['qty']) && $ubah['qty'] !== null && (int)$ubah['qty'] < $dibeli) $apa = 'Kurangi jadi ' . (int)$ubah['qty'] . ' pcs';
            if ($apa !== null) {
                Persetujuan::minta('barang_dibeli', $info + [
                    'judul' => $apa . ': ' . $o['item_name'] . ' (' . $nama . ')',
                    'ringkasan' => $dibeli . ' pcs sudah dibeli' . ($o['bought_by'] ? ' oleh ' . $o['bought_by'] : '') . ' · pesanan ' . (int)$o['qty'] . ' pcs × ' . Util::rp($o['unit_price'])
                        . ' · invoice ' . ($inv['number'] ?? '-'),
                    'nominal' => (float)$o['unit_price'] * max(0, (int)$o['qty'] - (int)($ubah['qty'] ?? 0)),
                    'sebelum' => ['Jumlah' => (int)$o['qty'] . ' pcs', 'Sudah dibeli' => $dibeli . ' pcs'],
                    'sesudah' => ['Perubahan' => $apa],
                ]);
            }
        }
        $sejak = $inv ? Pengingat::mulaiTagih($inv) : null;   // dikirim / ditagih / batch ditutup
        if (isset($ubah['harga']) && $ubah['harga'] !== null && $sejak !== null && abs((float)$ubah['harga'] - (float)$o['unit_price']) > 0.5) {
            Persetujuan::minta('harga_ubah', $info + [
                'judul' => 'Ubah harga ' . $o['item_name'] . ' (' . $nama . ')',
                'ringkasan' => 'Invoice ' . ($inv['number'] ?? '') . ' sudah ditagihkan ke customer sejak ' . Util::fmtDateTime($sejak) . '.',
                'nominal' => abs((float)$ubah['harga'] - (float)$o['unit_price']) * (int)$o['qty'],
                'sebelum' => ['Harga satuan' => Util::rp($o['unit_price'])], 'sesudah' => ['Harga satuan' => Util::rp($ubah['harga'])],
            ]);
        }
    }

    /** Hapus massal: satu pengajuan untuk semua baris yang sudah dibeli. */
    public static function hapusBanyak(array $ids, string $kembali = ''): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) return;
        $dibeli = Db::all('SELECT o.*, c.invoice_name FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.id IN (' . implode(',', $ids) . ') AND o.bought_at IS NOT NULL AND o.deleted_at IS NULL AND COALESCE(o.rs,0) = 0');
        if (!$dibeli) return;
        $teks = array_map(fn($o) => '• ' . $o['item_name'] . ' — ' . $o['invoice_name'] . ' (' . self::pcsDibeli($o) . ' pcs dibeli)', array_slice($dibeli, 0, 15));
        Persetujuan::minta('barang_dibeli', [
            'judul' => 'Hapus ' . count($ids) . ' barang (' . count($dibeli) . ' sudah dibeli)', 'ringkasan' => implode("\n", $teks) . (count($dibeli) > 15 ? "\n…" : ''),
            'ref_type' => 'order', 'ref_id' => (int)$dibeli[0]['id'], 'customer_id' => (int)$dibeli[0]['customer_id'], 'kembali' => $kembali,
        ]);
    }

    /** Pembayaran manual (bukan dari mutasi bank). */
    public static function bayarManual(int $invoiceId, float $nominal, string $metode, string $kembali = ''): void
    {
        $inv = InvoiceRepo::find($invoiceId) ?: [];
        $nama = self::namaCust((int)($inv['customer_id'] ?? 0));
        Persetujuan::minta('bayar_manual', [
            'judul' => 'Catat pembayaran ' . Util::rp($nominal) . ' — ' . $nama, 'ringkasan' => 'Invoice ' . ($inv['number'] ?? '-') . ' · metode ' . $metode . ' · tanpa mutasi bank',
            'nominal' => $nominal, 'ref_type' => 'invoice', 'ref_id' => $invoiceId, 'customer_id' => (int)($inv['customer_id'] ?? 0), 'invoice_id' => $invoiceId,
            'sebelum' => ['Sisa tagihan' => Util::rp($inv['balance'] ?? 0)], 'sesudah' => ['Sisa tagihan' => Util::rp((float)($inv['balance'] ?? 0) - $nominal)],
            'kembali' => $kembali,
        ]);
    }

    public static function batalBayar(int $paymentId, string $alasan, string $kembali = ''): void
    {
        $p = PaymentRepo::find($paymentId);
        if (!$p || !empty($p['voided_at'])) return;
        $inv = $p['invoice_id'] ? InvoiceRepo::find((int)$p['invoice_id']) : null;
        Persetujuan::minta('bayar_batal', [
            'judul' => 'Batalkan pembayaran ' . Util::rp($p['amount']) . ' — ' . self::namaCust((int)$p['customer_id']),
            'ringkasan' => ($inv ? 'Invoice ' . $inv['number'] . ' · ' : '') . 'metode ' . $p['method'] . ' · tanggal ' . Util::fmtDate($p['paid_at'] ?? $p['created_at'] ?? ''),
            'nominal' => (float)$p['amount'], 'alasan' => $alasan, 'ref_type' => 'payment', 'ref_id' => $paymentId,
            'customer_id' => (int)$p['customer_id'], 'invoice_id' => (int)($p['invoice_id'] ?? 0), 'kembali' => $kembali,
        ]);
    }

    /** Refund / saldo dari kelebihan bayar. $jenis 'refund' | 'saldo_manual'. */
    public static function uangLebih(string $jenis, int $invoiceId, string $judul, string $kembali = ''): void
    {
        $inv = InvoiceRepo::find($invoiceId) ?: [];
        $lebih = PaymentRepo::overpayAmount($invoiceId);
        if ($lebih <= 0) return;   // tidak ada uang yang bergerak
        Persetujuan::minta($jenis, [
            'judul' => $judul . ' ' . Util::rp($lebih) . ' — ' . self::namaCust((int)($inv['customer_id'] ?? 0)), 'ringkasan' => 'Invoice ' . ($inv['number'] ?? '-'),
            'nominal' => $lebih, 'ref_type' => 'invoice', 'ref_id' => $invoiceId, 'customer_id' => (int)($inv['customer_id'] ?? 0), 'invoice_id' => $invoiceId,
            'kembali' => $kembali,
        ]);
    }

    public static function refundSaldo(int $creditId, string $kembali = ''): void
    {
        $c = Db::first('SELECT * FROM store_credits WHERE id = ?', [$creditId]);
        if (!$c) return;
        Persetujuan::minta('refund', [
            'judul' => 'Refund saldo ' . Util::rp((float)$c['amount'] - (float)$c['used_amount']) . ' — ' . self::namaCust((int)$c['customer_id']), 'nominal' => (float)$c['amount'] - (float)$c['used_amount'],
            'ref_type' => 'customer', 'ref_id' => (int)$c['customer_id'], 'customer_id' => (int)$c['customer_id'], 'kembali' => $kembali,
        ]);
    }

    public static function pakaiSaldo(int $invoiceId, float $nominal, string $kembali = ''): void
    {
        $inv = InvoiceRepo::find($invoiceId) ?: [];
        if ($nominal <= 0) return;
        Persetujuan::minta('saldo_manual', [
            'judul' => 'Pakai store credit ' . Util::rp($nominal) . ' — ' . self::namaCust((int)($inv['customer_id'] ?? 0)), 'ringkasan' => 'Untuk invoice ' . ($inv['number'] ?? '-'),
            'nominal' => $nominal, 'ref_type' => 'invoice', 'ref_id' => $invoiceId, 'customer_id' => (int)($inv['customer_id'] ?? 0), 'invoice_id' => $invoiceId, 'kembali' => $kembali,
        ]);
    }

    /** Diskon admin melebihi batas (hanya bila dinaikkan). */
    public static function diskon(int $invoiceId, float $baru, string $kembali = ''): void
    {
        $inv = InvoiceRepo::find($invoiceId) ?: [];
        $lama = (float)($inv['discount'] ?? 0);
        if ($baru <= Persetujuan::batasDiskon() + 0.5 || $baru <= $lama + 0.5) return;
        Persetujuan::minta('diskon', [
            'judul' => 'Diskon ' . Util::rp($baru) . ' — ' . self::namaCust((int)($inv['customer_id'] ?? 0)), 'ringkasan' => 'Invoice ' . ($inv['number'] ?? '-') . ' · batas tanpa persetujuan ' . Util::rp(Persetujuan::batasDiskon()),
            'nominal' => $baru, 'sebelum' => ['Diskon' => Util::rp($lama), 'Total' => Util::rp($inv['total'] ?? 0)], 'sesudah' => ['Diskon' => Util::rp($baru)],
            'ref_type' => 'invoice', 'ref_id' => $invoiceId, 'customer_id' => (int)($inv['customer_id'] ?? 0), 'invoice_id' => $invoiceId, 'kembali' => $kembali,
        ]);
    }

    /** Batal / hapus invoice yang punya (riwayat) pembayaran. */
    public static function invoiceBatal(int $invoiceId, string $apa, string $kembali = ''): void
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv) return;
        $n = (int)Db::val('SELECT COUNT(*) FROM payments WHERE invoice_id = ?', [$invoiceId], 0);
        if ($n === 0) return;
        Persetujuan::minta('invoice_batal', [
            'judul' => $apa . ' invoice ' . $inv['number'] . ' — ' . self::namaCust((int)$inv['customer_id']), 'ringkasan' => $n . ' catatan pembayaran (termasuk yang sudah dibatalkan).',
            'nominal' => (float)$inv['total'], 'ref_type' => 'invoice', 'ref_id' => $invoiceId, 'customer_id' => (int)$inv['customer_id'], 'invoice_id' => $invoiceId, 'kembali' => $kembali,
        ]);
    }

    public static function gabung(int $dari, int $ke, string $kembali = ''): void
    {
        Persetujuan::minta('customer_gabung', [
            'judul' => 'Gabungkan ' . self::namaCust($dari) . ' → ' . self::namaCust($ke), 'ref_type' => 'customer', 'ref_id' => $dari, 'customer_id' => $ke, 'kembali' => $kembali,
        ]);
    }

    /** Ganti nomor WA utama customer yang sudah punya nomor / reset PIN portal. */
    public static function waAtauPin(array $c, string $apa, string $kembali = ''): void
    {
        Persetujuan::minta('customer_wa', [
            'judul' => $apa . ' — ' . $c['invoice_name'], 'ref_type' => 'customer', 'ref_id' => (int)$c['id'], 'customer_id' => (int)$c['id'], 'kembali' => $kembali,
        ]);
    }

    public static function voucher(string $apa, int $vid = 0, float $nilai = 0, string $kembali = '', ?callable $coba = null): void
    {
        Persetujuan::minta('voucher', [
            'judul' => $apa, 'nominal' => $nilai, 'ref_type' => 'voucher', 'ref_id' => $vid, 'kembali' => $kembali, 'coba' => $coba,
        ]);
    }

    public static function poin(int $cid, int $n, string $alasan, string $kembali = ''): void
    {
        if ($n === 0) return;
        Persetujuan::minta('poin_manual', [
            'judul' => 'Poin ' . ($n > 0 ? '+' : '') . number_format($n, 0, ',', '.') . ' — ' . self::namaCust($cid), 'alasan' => $alasan,
            'ref_type' => 'customer', 'ref_id' => $cid, 'customer_id' => $cid, 'kembali' => $kembali,
        ]);
    }

    /** Perkiraan rupiah pengeluaran dari isian form (valas memakai kurs isian / kurs terakhir). */
    public static function rupiahPengeluaran(array $d): float
    {
        $amt = (float)Util::parseNum($d['amount_original'] ?? 0);
        $cur = strtoupper((string)($d['currency'] ?? 'IDR'));
        if ($cur === 'IDR') return $amt;
        $rate = (float)Util::parseNum($d['rate'] ?? 0); $base = max(1, (int)($d['rate_base'] ?? 1));
        if ($rate <= 0) { $r = Fx::nearestRate((string)($d['tx_date'] ?? Util::today()), $cur); if ($r) { $rate = (float)$r['rate']; $base = max(1, (int)$r['base']); } }
        return $rate > 0 ? $amt * $rate / $base : 0.0;
    }

    public static function pengeluaran(array $d, ?array $lama, string $kembali = '', ?callable $coba = null): void
    {
        $rp = self::rupiahPengeluaran($d);
        if ($rp <= Persetujuan::batasPengeluaran() + 0.5) return;
        if ($lama && abs((float)$lama['amount_idr'] - $rp) < 1 && (string)$lama['description'] === (string)($d['description'] ?? '')) return;   // tidak berubah
        Persetujuan::minta('pengeluaran', [
            'judul' => ($lama ? 'Ubah' : 'Catat') . ' pengeluaran ' . Util::rp($rp) . ' — ' . mb_substr((string)($d['description'] ?? ''), 0, 80),
            'ringkasan' => (string)($d['currency'] ?? 'IDR') . ' ' . Util::num(Util::parseNum($d['amount_original'] ?? 0), 2) . ' · ' . (string)($d['tx_date'] ?? ''),
            'nominal' => $rp, 'ref_type' => 'expense', 'ref_id' => (int)($lama['id'] ?? 0), 'kembali' => $kembali,
            'sebelum' => $lama ? ['Nominal' => Util::rp($lama['amount_idr'])] : null, 'sesudah' => ['Nominal' => Util::rp($rp)], 'coba' => $coba,
        ]);
    }
}
