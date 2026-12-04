<?php
// v29: halaman pemeriksaan / pemasangan lama dinonaktifkan demi keamanan. Berkas ini boleh dihapus dari hosting.
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Not found';
