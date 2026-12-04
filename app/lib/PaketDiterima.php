<?php
/**
 * PaketDiterima (v30 #24) — customer (atau admin) menandai paket sudah diterima, setelah ada resi / paket diserahkan.
 * Hanya mencatat tanggal; tidak menyentuh uang. Setelahnya customer diajak memberi ulasan (masuk menu Ulasan).
 */
class PaketDiterima
{
    /** Boleh ditandai diterima? (ada nomor resi, atau paket sudah dikirim / diambil) */
    public static function bisa(array $inv): bool
    {
        if (!empty($inv['diterima_at']) || (string)$inv['status'] === 'batal' || !empty($inv['deleted_at'])) return false;
        return !empty($inv['shipped_at']) || Resi::untukInvoice((int)$inv['id']) !== [];
    }

    /** @param string $oleh 'customer' atau nama admin */
    public static function tandai(int $invoiceId, int $cid, string $oleh): void
    {
        $inv = InvoiceRepo::find($invoiceId);
        if (!$inv || ($cid > 0 && (int)$inv['customer_id'] !== $cid) || (string)$inv['status'] === 'batal' || !empty($inv['deleted_at'])) {
            throw new RuntimeException('Invoice tidak ditemukan.');
        }
        if (!empty($inv['diterima_at'])) return;   // sudah (idempoten: ketuk dua kali aman)
        if (!self::bisa($inv)) throw new RuntimeException('Paket ini belum dikirim, jadi belum bisa ditandai diterima.');
        $n = Db::run('UPDATE invoices SET diterima_at = ?, diterima_oleh = ? WHERE id = ? AND diterima_at IS NULL', [Util::now(), mb_substr($oleh, 0, 100), $invoiceId])->rowCount();
        if ($n) Audit::log('paket_diterima', 'invoice', $invoiceId, null, ['oleh' => $oleh], $oleh === 'customer' ? 'Customer menandai paket sudah diterima' : 'Admin menandai paket sudah diterima');
    }

    /** Admin membatalkan tanda diterima (salah tekan). */
    public static function batal(int $invoiceId): void
    {
        Db::run('UPDATE invoices SET diterima_at = NULL, diterima_oleh = NULL WHERE id = ?', [$invoiceId]);
        Audit::log('paket_diterima_batal', 'invoice', $invoiceId);
    }
}
