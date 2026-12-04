<?php
/** Unduh file ekspor dari storage (tidak berada di folder publik). */
function act_file_download(): void
{
    if (!Auth::check()) Util::redirect(url('login'));
    $f = basename((string)Util::get('f', ''));
    if (!preg_match('/^[A-Za-z0-9_.-]+$/', $f) || str_starts_with($f, '.')) { http_response_code(400); exit('Nama file tidak valid.'); }
    // izin mengikuti jenis berkas: laporan keuangan hanya untuk yang punya izin Laporan
    Auth::require(str_starts_with($f, 'laporan-') ? 'reports' : 'shipping');
    $path = STORAGE_PATH . '/exports/' . $f;
    if (!is_file($path)) { http_response_code(404); exit('File tidak ditemukan atau sudah dihapus.'); }
    $mime = match (strtolower(pathinfo($f, PATHINFO_EXTENSION))) {
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv'  => 'text/csv; charset=utf-8',
        'pdf'  => 'application/pdf',
        default => 'application/octet-stream',
    };
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $f . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

function act_file_backup(): void
{
    Auth::require('settings');
    if (!Auth::isOwner()) { http_response_code(403); exit('Unduh cadangan hanya untuk pemilik.'); }   // v1.9.3: berisi seluruh data pribadi customer
    $f = basename((string)Util::get('f', ''));
    $path = STORAGE_PATH . '/backups/' . $f;
    if (!preg_match('/^backup-[A-Za-z0-9_.-]+$/', $f) || !is_file($path)) { http_response_code(404); exit('File tidak ditemukan.'); }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $f . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}
