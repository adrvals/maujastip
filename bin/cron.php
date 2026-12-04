<?php
/**
 * v29 — Cron Job cPanel (disarankan, supaya email & notifikasi tepat waktu walau website sedang sepi).
 *
 * cPanel › Cron Jobs › Common Settings: "Once Per Five Minutes" (setiap 5 menit)
 * Command:   /usr/local/bin/php /home/NAMAUSER/public_html/bin/cron.php >/dev/null 2>&1
 * (ganti NAMAUSER & folder sesuai lokasi sistem ini; jalur PHP bisa dilihat di cPanel › Select PHP Version)
 *
 * Tanpa cron pun sistem tetap jalan: pekerjaan latar menumpang kunjungan website (paling sering 1x per menit).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/boot.php';
$hasil = Jadwal::jalankan(true);
if (in_array('-v', $argv ?? [], true)) { foreach ($hasil as $k => $v) echo $k, ': ', is_scalar($v) ? $v : json_encode($v), "\n"; }
