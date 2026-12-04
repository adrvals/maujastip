# Pasang ke Hosting yang Sudah Anda Punya — maujastipih.com

Panduan ini untuk kondisi Anda sekarang: **domain dan hosting sudah ada**, tinggal memasang sistemnya.

> Saat panduan ini ditulis, `maujastipih.com` membalas **HTTP 500**. Artinya server sudah aktif dan
> menjalankan sesuatu, tetapi ada yang error. Penyebab paling umum: **versi PHP masih 7.x**.
> Langkah 1 dan 2 di bawah menyelesaikan hal itu.

---

## Ringkasan 6 langkah

1. Cek versi PHP di cPanel → set ke **8.1 atau lebih baru**
2. Buka `maujastipih.com/cek.php` → pastikan semua hijau
3. Buat database MySQL
4. Unggah & ekstrak `sistem-jastip.zip`
5. Buka `maujastipih.com/install.php`
6. Aktifkan HTTPS lalu isi Pengaturan

Waktu yang dibutuhkan: sekitar 20–30 menit.

---

## Langkah 1 — Setel versi PHP

1. Login ke cPanel hosting Anda.
2. Cari menu **Select PHP Version** (di sebagian hosting namanya **MultiPHP Manager**).
3. Pilih **PHP 8.1**, **8.2**, atau **8.3** untuk domain `maujastipih.com`.
4. Masuk ke tab **Extensions**, pastikan tercentang:
   `gd` · `zip` · `mbstring` · `pdo_mysql` · `fileinfo` · `curl` · `openssl`
5. Klik **Save / Apply**.

> Kalau tidak menemukan menunya, kirim pesan ke support hosting:
> *"Tolong set PHP versi 8.2 untuk domain maujastipih.com, dan aktifkan ekstensi gd, zip, mbstring, pdo_mysql, fileinfo."*
> Ini permintaan standar dan biasanya selesai dalam hitungan menit.

## Langkah 2 — Unggah berkas

1. cPanel → **File Manager** → masuk ke folder domain Anda
   (`public_html`, atau `domains/maujastipih.com/public_html` bila domain add-on).
2. **Kosongkan dulu** isi lama yang menyebabkan error 500 — pindahkan ke folder `backup-lama/`
   supaya tidak hilang, jangan langsung dihapus.
3. Unggah `sistem-jastip.zip`, lalu klik kanan → **Extract**.
4. Hasil ekstrak berupa folder `sistem-jastip`. **Pindahkan isinya** (bukan foldernya) ke folder domain,
   sehingga susunannya menjadi:

```
public_html/
├── app/          ← kode sistem
├── config/       ← nanti berisi config.php
├── docs/
├── public/       ← index.php, install.php, cek.php, assets/, uploads/
├── storage/
├── bin/
├── .htaccess     ← pengalih ke folder public
└── README.md
```

5. Buka `https://maujastipih.com/cek.php`.
   Halaman ini memeriksa versi PHP, ekstensi, dan izin folder, lalu menyebutkan persis apa yang perlu diubah.
   **Lanjut hanya jika semuanya hijau.**

> Kalau ada baris izin folder yang merah: File Manager → klik kanan folder `config`, `storage`,
> dan `public/uploads` → **Change Permissions** → isi `755` → centang *Recurse into subdirectories*.

### Lebih aman (opsional tapi disarankan)

Arahkan *Document Root* domain langsung ke folder `public/`
(cPanel → **Domains** → pilih domain → ubah Document Root menjadi `.../public`).
Dengan begitu folder `app/`, `config/`, dan `storage/` sama sekali tidak bisa diakses dari internet.
Kalau tidak diubah pun tetap aman — sudah ada `.htaccess` yang menutup akses ke folder-folder itu.

## Langkah 3 — Buat database

1. cPanel → **MySQL Databases**.
2. **Create New Database**: misal `maujasti_jastip`.
3. **Add New User**: misal `maujasti_admin`, buat password acak yang panjang lalu **catat**.
4. **Add User To Database** → pilih user & database tadi → centang **ALL PRIVILEGES** → Make Changes.

Simpan tiga hal ini: nama database, nama user, dan passwordnya. Jangan kirim lewat chat ke siapa pun.

## Langkah 4 — Jalankan installer

1. Buka `https://maujastipih.com/install.php`.
2. Pilih **MySQL / MariaDB**, isi:
   - Host: `localhost`
   - Nama database, user, dan password dari Langkah 3
   - Alamat website: `https://maujastipih.com`
3. Buat akun **Owner**: username (huruf kecil) dan password minimal 8 karakter.
4. Klik **Pasang Sistem**.

Installer membuat seluruh tabel dan mengunci dirinya sendiri. Setelah ini:

- `maujastipih.com` → **portal customer**
- `maujastipih.com/admin` → **login admin**

## Langkah 5 — Aktifkan HTTPS

cPanel → **SSL/TLS Status** → **Run AutoSSL**. Setelah sertifikat terbit, aktifkan
**Force HTTPS Redirect** (biasanya di menu Domains). Ini penting agar sesi login admin aman.

## Langkah 6 — Isi Pengaturan

Masuk ke `maujastipih.com/admin`, lalu buka **Pengaturan**:

| Tab | Yang perlu diisi |
|---|---|
| Umum | logo, favicon, nomor WhatsApp admin, link TikTok / Instagram / grup / community |
| Rekening & Ketentuan | bank, nomor rekening, nama pemilik, **gambar QRIS**, ketentuan pembayaran/pengiriman/refund |
| Invoice & Periode | siklus 2 hari, tanggal acuan, jam cut-off, format nomor invoice |
| Pengiriman & J&T | data pengirim (nama, telepon, provinsi, kota, kecamatan, alamat) |
| Portal Customer | judul sambutan dan metode verifikasi |
| Akun Admin | buat akun untuk tim, centang modul yang boleh diakses |

Semua yang tampil di portal customer diambil dari sini — tidak ada yang ditulis permanen di dalam kode.

---

## Kalau masih muncul error 500

Periksa berurutan:

| Urutan | Yang dicek | Cara |
|---|---|---|
| 1 | Versi PHP | buka `cek.php`. Kalau PHP masih 7.x, halaman utama akan menampilkan pesan penjelas, bukan layar kosong |
| 2 | Ekstensi hilang | `cek.php` menyebutkan ekstensi mana yang belum aktif |
| 3 | Izin folder | `cek.php` bagian 3; set `755` |
| 4 | Log error | File Manager → `storage/logs/php-error.log` — baris paling bawah menyebut penyebabnya |
| 5 | `.htaccess` bentrok | kalau hosting tidak mendukung `mod_rewrite`, hapus `.htaccess` di folder utama lalu arahkan Document Root ke `public/` |
| 6 | Sisa berkas lama | pastikan tidak ada `index.php` atau `index.html` lama yang tercampur di folder domain |

Kalau `cek.php` sendiri tidak bisa dibuka, berarti berkasnya belum terunggah atau document root belum benar.

## Memperbarui sistem yang sudah jalan (tanpa kehilangan data)

Kalau sistem sudah dipakai dan Anda menerima paket ZIP versi baru:

1. **Backup dulu.** Masuk sebagai admin → **Pengaturan → Backup** untuk mengunduh salinan database.
   (Boleh juga lewat cPanel → phpMyAdmin → Export.)
2. Unggah isi ZIP ke `public_html` dan **timpa** berkas lama.
   **Jangan hapus** folder `storage/`, `public/uploads/`, dan berkas `config/config.php` —
   di situlah database, foto, dan pengaturan Anda tersimpan.
3. Buka websitenya sekali. Kolom-kolom baru pada database **ditambahkan otomatis** saat halaman
   pertama dibuka (migrasi bersifat aditif — hanya menambah, tidak pernah menghapus data lama).
4. Selesai. Tidak perlu menjalankan installer ulang.

Kalau setelah ditimpa muncul error, buka `maujastipih.com/public/cek.php` untuk melihat penyebabnya
(versi PHP, ekstensi, izin folder).

### Yang otomatis ditambahkan pada pembaruan ini

Paket ini menaikkan versi skema database ke **10**. Saat website dibuka pertama kali setelah ditimpa,
sistem menambahkan sendiri:

- tabel baru **`shopee_checkouts`** (pencatatan Checkout Shopee),
- indeks-indeks pendukungnya.

Semua bersifat **menambah saja** — tidak ada tabel, kolom, atau baris lama yang dihapus atau diubah.
Order, invoice, customer, pembayaran, dan mutasi bank yang sudah ada tetap utuh apa adanya.

Dua hal yang ada di halaman **Pengaturan** dan mungkin ingin Anda cek setelah memperbarui:

- **Rekening & Ketentuan → Pilihan Metode Pembayaran** — daftar isi dropdown di halaman Catat
  Pembayaran. Sudah terisi bawaan (BCA, QRIS, Checkout Resi Shopee, ShopeePay, Gopay, Dana, OVO,
  LinkAja, FLIP, SeaBank, BSI, Mandiri, BRI, Tunai); tambah atau kurangi sesuai kanal yang benar-benar
  Anda pakai.
- **Nomor WhatsApp customer.** Portal kini menampilkan invoice selama nama customer ada **dan nomor
  HP-nya terisi**. Customer yang nomornya masih kosong belum bisa membuka invoicenya sendiri, jadi
  ada baiknya dilengkapi di menu Customer.

Perlu diketahui: **ekstensi `zip` (ZipArchive) dibutuhkan untuk membaca laporan QRIS `.xlsx`.**
Ekstensi ini sudah dipakai sejak awal untuk membuat file ekspor J&T, jadi kalau ekspor J&T selama ini
berjalan, pembaca QRIS juga akan berjalan. Kalau ternyata tidak aktif, sistem memberi tahu dengan
jelas dan menyarankan mengunggah laporannya dalam bentuk `.csv`.

## Setelah semuanya jalan

- Hapus `public/cek.php` (opsional, halaman ini tidak menampilkan data rahasia).
- Buat backup pertama: **Pengaturan → Backup → Buat Backup Sekarang**, lalu unduh.
- Aktifkan backup otomatis hosting kalau tersedia.
- Simpan `sistem-jastip.zip` di komputer sebagai cadangan.

## Yang tidak boleh dibagikan

Password hosting/cPanel, password database, isi `config/config.php`, password KlikBCA, PIN, OTP,
dan access token WhatsApp. Sistem ini tidak pernah meminta password KlikBCA — yang dibaca hanya
**berkas mutasi** yang Anda unduh sendiri.
