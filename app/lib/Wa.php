<?php
/**
 * Wa - pengiriman invoice via WhatsApp.
 * Mode "semi": sistem menyiapkan gambar + PDF, lalu membuka WhatsApp dengan pesan siap kirim
 *              (admin melampirkan file). Mode ini tidak butuh API.
 * Mode "api" : WhatsApp Business Cloud API resmi - pesan & file dikirim langsung dari sistem.
 * Sistem tidak pernah mengklaim bisa mengirim gambar otomatis tanpa WhatsApp Business API.
 */
class Wa
{
    public static function mode(): string
    {
        $m = Settings::get('wa_mode', 'semi');
        if ($m === 'api' && (Settings::get('wa_api_token') === '' || Settings::get('wa_api_phone_id') === '')) return 'semi';
        return $m === 'api' ? 'api' : 'semi';
    }

    public static function message(int $invoiceId): string
    {
        $inv = InvoiceRepo::full($invoiceId);
        if (!$inv) return '';
        $c = $inv['customer'];
        $rek = self::rekening();
        $link = self::portalLink($invoiceId);
        $tpl = WaTpl::teks('invoice');
        return strtr($tpl, [
            '{nama}'       => $c['invoice_name'] ?? '',
            '{nama_asli}'  => $c['real_name'] ?? ($c['invoice_name'] ?? ''),
            '{no_invoice}' => $inv['number'],
            '{periode}'    => Periods::label($inv['period']),
            '{trip}'       => $inv['trip']['name'] ?? '-',
            '{bisnis}'     => Settings::get('business_name'),
            '{total}'      => Util::rp($inv['total']),
            '{dibayar}'    => Util::rp($inv['paid']),
            '{sisa}'       => Util::rp(max(0, (float)$inv['balance'])),   // v1.7.8: kelebihan bayar tidak tampil sebagai sisa negatif
            '{jumlah_barang}' => (string)count(array_filter((array)$inv['orders'], fn($o) => (int)($o['takeout'] ?? 0) !== 1)),   // yang Tidak tersedia tidak dihitung
            '{link}'       => $link,
            '{rekening}'   => $rek,
            '{qris}'       => Settings::get('qris_path') ? 'QRIS tersedia di portal.' : '',
        ]);
    }

    public static function rekening(): string
    {
        return Settings::get('bank_name') . ' ' . Settings::get('bank_account') . ' a.n. ' . Settings::get('bank_holder');
    }

    public static function portalLink(int $invoiceId): string
    {
        $inv = InvoiceRepo::find($invoiceId);
        return $inv ? self::portalLinkNo((string)$inv['number']) : '';
    }

    /** Tautan portal untuk nomor invoice (tanpa membaca invoice dari database lagi). */
    public static function portalLinkNo(string $number): string
    {
        $base = rtrim(Settings::get('domain') ? 'https://' . preg_replace('#^https?://#', '', Settings::get('domain')) : '', '/');
        if ($base === '') $base = rtrim((defined('BASE_URL') ? BASE_URL : ''), '/');
        return $base . '/index.php?r=portal&inv=' . rawurlencode($number);
    }

    public static function link(int $invoiceId): string
    {
        $inv = InvoiceRepo::full($invoiceId);
        if (!$inv) return '';
        return Util::waLink($inv['customer']['wa'] ?? '', self::message($invoiceId));
    }

    /** Kirim otomatis via Cloud API. Mengembalikan status & respons mentah. */
    public static function sendApi(int $invoiceId): array
    {
        $inv = InvoiceRepo::full($invoiceId);
        if (!$inv) return ['ok' => false, 'error' => 'Invoice tidak ditemukan.'];
        $token = Settings::get('wa_api_token');
        $phoneId = Settings::get('wa_api_phone_id');
        if ($token === '' || $phoneId === '') return ['ok' => false, 'error' => 'Kredensial WhatsApp Cloud API belum diisi di Pengaturan.'];
        if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'Ekstensi cURL tidak tersedia di server.'];

        $to = Util::normPhone($inv['customer']['wa'] ?? '');
        if (!Util::phoneValid($to)) return ['ok' => false, 'error' => 'Nomor WhatsApp customer tidak valid.'];

        $files = InvoiceImage::generate($invoiceId);
        $pdfUrl = rtrim(Settings::get('domain') ? 'https://' . preg_replace('#^https?://#', '', Settings::get('domain')) : rtrim(BASE_URL, '/'), '/') . '/' . $files['pdf'];

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'document',
            'document' => ['link' => $pdfUrl, 'filename' => $inv['number'] . '.pdf', 'caption' => self::message($invoiceId)],
        ];
        $ch = curl_init('https://graph.facebook.com/v20.0/' . rawurlencode($phoneId) . '/messages');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $ok = $code >= 200 && $code < 300;
        Db::insert('wa_log', [
            'invoice_id' => $invoiceId, 'customer_id' => (int)$inv['customer_id'], 'mode' => 'api',
            'phone' => $to, 'message' => self::message($invoiceId),
            'status' => $ok ? 'terkirim' : 'gagal', 'response' => substr((string)$res . $err, 0, 4000),
            'created_by' => Auth::username(), 'created_at' => Util::now(),
        ]);
        if ($ok) {
            Db::update('invoices', ['sent_at' => Util::now(), 'updated_at' => Util::now()], 'id = :id', ['id' => $invoiceId]);
            InvoiceRepo::recalc($invoiceId);
        }
        return ['ok' => $ok, 'http' => $code, 'response' => $res, 'error' => $err];
    }
}
