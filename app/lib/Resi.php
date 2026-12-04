<?php
/**
 * Resi (v30) — nomor resi per invoice + alamat lacak resmi tiap kurir. Satu sumber untuk halaman invoice customer,
 * balasan otomatis MinJi ("resi"), Mode Kirim, dan scan QR.
 */
class Resi
{
    /** @return list<array{0:string,1:string}> [kurir, nomor resi] — hanya yang sudah punya nomor */
    public static function untukInvoice(int $invoiceId): array
    {
        $out = [];
        if ($invoiceId <= 0) return $out;
        $spRows = Db::all("SELECT method, recipient_name, awb FROM shipments WHERE invoice_id = ? AND status <> 'batal' AND awb IS NOT NULL AND awb <> '' ORDER BY id", [$invoiceId]);
        $jmlSp = count($spRows);
        foreach ($spRows as $idxSp => $sp) {
            $lblKurir = ShipmentRepo::METHODS[$sp['method']] ?? (string)$sp['method'];
            if ($jmlSp > 1) $lblKurir .= ' #' . ($idxSp + 1);
            $out[] = [$lblKurir, (string)$sp['awb']];
        }
        foreach (Db::all("SELECT resi, expedition FROM shopee_checkouts WHERE invoice_id = ? AND cancelled_at IS NULL AND resi IS NOT NULL AND resi <> '' ORDER BY id", [$invoiceId]) as $co) {
            $out[] = ['Shopee' . ($co['expedition'] ? ' · ' . $co['expedition'] : ''), (string)$co['resi']];
        }
        return $out;
    }

    /**
     * Halaman lacak resmi. Situs kurir tidak menerima nomor resi lewat tautan, jadi nomor disalin otomatis saat tombol diketuk.
     * @return array{0:string,1:string} [url, kode kurir]
     */
    public static function lacak(string $kurir, string $no): array
    {
        $k = strtoupper($kurir); $n = strtoupper($no);
        // v30 #31: ojek instan — admin menempel tautan lacak GoSend / Grab / Maxim / Lalamove di kolom resi
        if (preg_match('~^https?://[^\s<>"\']+$~i', trim($no))) return [trim($no), 'Ojek'];
        if (str_contains($k, 'OJEK')) return ['', 'Ojek'];
        if (str_contains($k, 'SHOPEE') || str_contains($k, 'SPX') || str_starts_with($n, 'SPX')) {
            if (str_contains($k, 'JNE')) return ['https://www.jne.co.id/tracking-package', 'JNE'];
            if (str_contains($k, 'POS')) return ['https://www.posindonesia.co.id/id/tracking', 'POS'];
            if (str_contains($k, 'CARGO')) return ['https://www.jtcargo.co.id/', 'J&T Cargo'];
            if (str_contains($k, 'JTR')) return ['https://cekresi.com/?noresi=' . rawurlencode($no), ''];
            return ['https://spx.co.id/', 'SPX'];
        }
        if (str_contains($k, 'JNE')) return ['https://www.jne.co.id/tracking-package', 'JNE'];
        if (str_contains($k, 'POS')) return ['https://www.posindonesia.co.id/id/tracking', 'POS'];
        if (str_contains($k, 'CARGO')) return ['https://www.jtcargo.co.id/', 'J&T Cargo'];
        if (str_contains($k, 'JTR')) return ['https://cekresi.com/?noresi=' . rawurlencode($no), ''];
        if (str_contains($k, 'PAXEL') || str_starts_with($n, 'PX')) return ['https://paxel.co/', 'Paxel'];
        if (str_contains($k, 'J&T') || str_contains($k, 'JNT') || preg_match('/^(JP|JT|JX|JD|JO)\d/i', $no)) return ['https://jet.co.id/track', 'J&T'];
        return ['https://cekresi.com/?noresi=' . rawurlencode($no), ''];
    }
}
