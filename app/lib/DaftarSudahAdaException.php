<?php
/** v29: pendaftaran ditolak karena nomor WA / username TikTok sudah milik customer lain → arahkan masuk. */
class DaftarSudahAdaException extends RuntimeException
{
    public function __construct(public readonly int $customerId, public readonly string $sebab)
    {
        parent::__construct($sebab === 'tiktok' ? 'Username TikTok ini sudah terdaftar.' : 'Nomor WhatsApp ini sudah terdaftar.');
    }
}
