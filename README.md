# Sistem Jastip @maujastipih

Aplikasi web POS/operasional jasa titip: order → invoice 2 harian → WhatsApp → pencocokan mutasi BCA →
pengeluaran multi mata uang → packing → pengiriman (J&T/Shopee/Paxel) → dashboard & laporan,
lengkap dengan portal customer.

## Ringkasan teknis

| Hal | Keterangan |
|---|---|
| Bahasa | PHP 8.1+ (murni, **tanpa dependensi eksternal**, tanpa Composer/Node) |
| Database | MySQL/MariaDB (produksi) atau SQLite (alternatif) — PDO, migrasi otomatis |
| Antarmuka | HTML/CSS/JS vanila, responsif HP · tablet · laptop, Chrome & Safari |
| Tampilan | Design system sendiri: periwinkle + coral, Plus Jakarta Sans, ikon SVG inline |
| Satu domain | `maujastipih.com` → portal customer · `maujastipih.com/admin` → login admin |
| Invoice | Dibuat di server sebagai gambar PNG/JPG (GD) + PDF, siap dilampirkan ke WhatsApp |
| Ekspor | XLSX & CSV (penulis internal), PDF laporan (penulis internal) |
| Keamanan | Login + hak akses per modul, CSRF, audit log, unggahan tidak dieksekusi |
| Zona waktu | Asia/Jakarta · format rupiah Indonesia |

## Struktur folder

```
app/          kode aplikasi (tidak boleh diakses publik)
  lib/        kelas inti: Db, Schema, InvoiceRepo, BcaImport, Fx, Jnt, dll.
  modules/    satu berkas per modul (dashboard, orders, invoices, bank, …)
  views/      template tampilan
config/       config.php (kredensial database) — dibuat installer
public/       docroot: index.php, install.php, assets/, uploads/
storage/      database SQLite, backup, ekspor, log, berkas sementara
bin/          seed.php (data uji), test.php (25 kriteria), smoke.sh (uji halaman),
              build_demo.py (rakit halaman demo)
docs/         panduan hosting, pemasangan, pemakaian
```

## Pemasangan singkat

1. Unggah seluruh isi folder ke hosting. Arahkan domain ke folder `public/`.
2. Buka `https://maujastipih.com/install.php`, isi data database + akun owner.
3. Selesai. Installer mengunci dirinya sendiri.

Panduan lengkap: `docs/01-PANDUAN-HOSTING-DAN-PEMASANGAN.md`.

## Perintah pengujian

```bash
php bin/test.php     # 34 pengujian: 25 kriteria penerimaan + pemeriksaan tambahan
./bin/smoke.sh       # 72 pengujian HTTP: seluruh halaman & aksi POST
php bin/seed.php     # isi data uji  (--reset mengosongkan, --tanpa-csv-asli memakai mutasi fiktif)
```

Sebelum memasang, buka `cek.php` di server untuk memastikan versi PHP, ekstensi, dan izin folder sudah siap.
