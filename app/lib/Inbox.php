<?php
/**
 * Inbox - pesan yang dikirim customer dari portal ke admin.
 *
 * Dibuat agar permintaan customer tidak tenggelam di antara chat WhatsApp:
 * customer menekan tombol di portal, pesannya masuk ke Inbox admin dan
 * dihitung sebagai "belum dibaca" sampai admin menanganinya.
 */
class Inbox
{
    public const JENIS = [
        'minta_respon' => 'Minta segera direspon',
        'tanya'        => 'Pertanyaan',
        'revisi'       => 'Koreksi invoice',
        'bayar'        => 'Konfirmasi pembayaran',
        'kirim'        => 'Minta segera dikirim',
        'kurir'        => 'Pilihan pengiriman',
    ];

    /** Jenis yang boleh dipilih customer sendiri di portal (jenis otomatis seperti "kurir" tidak ikut). */
    public static function jenisPortal(): array { return array_diff_key(self::JENIS, ['kurir' => 1]); }

    public const STATUS = ['baru' => 'Baru', 'dibaca' => 'Dibaca', 'selesai' => 'Selesai'];

    /** Jeda minimum antar pesan dari satu customer (detik), agar tombol tidak dispam. */
    private const JEDA = 120;

    /**
     * Simpan pesan dari portal customer.
     * @throws RuntimeException bila customer mengirim terlalu sering.
     */
    public static function kirim(int $customerId, array $d): int
    {
        $c = CustomerRepo::find($customerId);
        if (!$c) throw new RuntimeException('Customer tidak ditemukan.');

        $kind = (string)($d['kind'] ?? 'minta_respon');
        if (!isset(self::jenisPortal()[$kind])) $kind = 'minta_respon';

        // Batas per JENIS pesan (v1.5.0): bertanya lalu mengonfirmasi pembayaran tidak saling menghalangi,
        // tetapi mengulang jenis yang sama dalam beberapa menit tetap ditahan agar tidak dispam.
        $terakhir = Db::first('SELECT created_at FROM notifications WHERE customer_id = ? AND kind = ? ORDER BY id DESC LIMIT 1', [$customerId, $kind]);
        if ($terakhir && (time() - strtotime((string)$terakhir['created_at'])) < self::JEDA) {
            $sisa = self::JEDA - (time() - strtotime((string)$terakhir['created_at']));
            throw new RuntimeException('Pesan "' . self::JENIS[$kind] . '" kamu barusan sudah masuk ke admin. Tunggu ' . max(1, (int)ceil($sisa / 60)) .
                ' menit lagi kalau mau menambah pesan baru.');
        }
        // pengaman umum: maksimal 12 pesan per jam dari satu customer, apa pun jenisnya
        if ((int)Db::val('SELECT COUNT(*) FROM notifications WHERE customer_id = ? AND created_at >= ?', [$customerId, date('Y-m-d H:i:s', time() - 3600)], 0) >= 12) {
            throw new RuntimeException('Pesan kamu sudah banyak masuk dalam satu jam terakhir. Mohon tunggu sebentar ya, admin akan membalas.');
        }

        $pesan = trim((string)($d['message'] ?? ''));
        if (mb_strlen($pesan) > 1000) $pesan = mb_substr($pesan, 0, 1000);

        // invoice hanya boleh milik customer ini sendiri
        $invId = (int)($d['invoice_id'] ?? 0);
        if ($invId && !Db::val('SELECT COUNT(*) FROM invoices WHERE id = ? AND customer_id = ?', [$invId, $customerId], 0)) $invId = 0;

        $id = Db::insert('notifications', [
            'kind'        => $kind,
            'customer_id' => $customerId,
            'invoice_id'  => $invId,
            'subject'     => self::JENIS[$kind],
            'message'     => $pesan,
            'wa'          => (string)($c['wa'] ?? ''),
            'status'      => 'baru',
            'ip'          => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'created_at'  => Util::now(),
        ]);
        Audit::log('portal_pesan_masuk', 'notifikasi', $id, null,
            ['customer_id' => $customerId, 'kind' => $kind], mb_substr($pesan, 0, 120));
        return $id;
    }

    /**
     * Pemberitahuan otomatis "customer memilih kurir" (v1.6.0). Beda dari pesan biasa:
     * tidak kena jeda 2 menit (customer boleh berganti pikiran), tetapi selama pemberitahuan sebelumnya
     * belum dibaca admin, isinya DIPERBARUI — admin tidak dibanjiri pesan untuk satu invoice yang sama.
     */
    public static function kurir(int $customerId, int $invoiceId, string $pesan): int
    {
        $c = CustomerRepo::find($customerId);
        if (!$c) throw new RuntimeException('Customer tidak ditemukan.');
        $pesan = mb_substr(trim($pesan), 0, 1000);
        $ada = Db::first("SELECT id FROM notifications WHERE kind = 'kurir' AND customer_id = ? AND invoice_id = ? AND status = 'baru' ORDER BY id DESC LIMIT 1",
            [$customerId, $invoiceId]);
        if ($ada) {
            Db::update('notifications', ['message' => $pesan, 'created_at' => Util::now()], 'id = :id', ['id' => (int)$ada['id']]);
            return (int)$ada['id'];
        }
        return Db::insert('notifications', [
            'kind' => 'kurir', 'customer_id' => $customerId, 'invoice_id' => $invoiceId, 'subject' => self::JENIS['kurir'],
            'message' => $pesan, 'wa' => (string)($c['wa'] ?? ''), 'status' => 'baru',
            'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'created_at' => Util::now(),
        ]);
    }

    /** Jumlah pesan yang belum dibaca — dipakai untuk lencana di menu admin. */
    public static function belumDibaca(): int
    {
        return (int)Db::val("SELECT COUNT(*) FROM notifications WHERE status = 'baru'", [], 0);
    }

    public static function tandai(int $id, string $status, string $balasan = ''): void
    {
        if (!isset(self::STATUS[$status])) return;
        $n = Db::first('SELECT * FROM notifications WHERE id = ?', [$id]);
        if (!$n) return;
        $d = ['status' => $status];
        if ($status === 'dibaca' && empty($n['read_at'])) { $d['read_at'] = Util::now(); $d['read_by'] = Auth::username(); }
        if ($status === 'selesai') {
            $d['done_at'] = Util::now(); $d['done_by'] = Auth::username();
            if (empty($n['read_at'])) { $d['read_at'] = Util::now(); $d['read_by'] = Auth::username(); }
        }
        if ($status === 'baru') { $d['read_at'] = null; $d['read_by'] = null; $d['done_at'] = null; $d['done_by'] = null; }
        if ($balasan !== '') $d['reply'] = $balasan;
        Db::update('notifications', $d, 'id = :id', ['id' => $id]);
        Audit::log('inbox_' . $status, 'notifikasi', $id, $n, null, $balasan);
    }
}
