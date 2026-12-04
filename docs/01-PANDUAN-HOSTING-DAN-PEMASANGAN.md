# Panduan Hosting & Pemasangan — maujastipih.com

## 1. Hosting yang disarankan

Sistem ini sengaja dibuat **tanpa dependensi eksternal** (tidak butuh Composer, Node.js, Docker,
atau akses SSH). Konsekuensinya: **Anda tidak perlu VPS.** VPS menambah biaya dan pekerjaan
pemeliharaan (update sistem operasi, keamanan, konfigurasi server) tanpa manfaat untuk sistem ini.

**Pilihan yang direkomendasikan: Cloud Hosting / Shared Hosting cPanel di data center Indonesia.**

### Spesifikasi minimum yang harus dipenuhi

| Kebutuhan | Minimum | Catatan |
|---|---|---|
| PHP | **8.1+** (ideal 8.2/8.3) | dengan ekstensi `pdo_mysql`, `gd`, `mbstring`, `zip`, `curl`, `fileinfo` |
| Database | MySQL/MariaDB, minimal 1 database | untuk seluruh data operasional |
| Disk | **10 GB SSD** | foto barang + gambar/PDF invoice; lihat perhitungan di bawah |
| SSL | Gratis (Let's Encrypt) | wajib, agar sesi admin aman |
| Backup | Otomatis, sebaiknya **harian** | selain backup internal sistem |
| Panel | cPanel / DirectAdmin | agar mudah kelola database & file |
| Lokasi server | Indonesia (Jakarta) | akses dari HP lebih cepat |

### Perkiraan kebutuhan penyimpanan

Per invoice sistem menyimpan sekitar 300 KB (PNG + JPG + PDF). Foto barang rata-rata 150 KB.
Dengan asumsi 100 customer aktif dan 15 invoice per customer per tahun serta 1.500 foto barang:

```
1.500 invoice × 0,3 MB  = ±450 MB
1.500 foto   × 0,15 MB  = ±225 MB
database + mutasi bank  = ±100 MB
                        --------------
total per tahun         ≈ 0,8 GB
```

Paket 10 GB nyaman untuk beberapa tahun. Pilih penyedia yang mudah menaikkan paket.

### Gambaran biaya (per Agustus 2026, dapat berubah)

- Shared hosting kelas bawah: mulai ±Rp180.000–Rp600.000/tahun — cukup untuk memulai, tetapi
  perhatikan batas disk dan versi PHP.
- **Cloud hosting kelas menengah (rekomendasi): ±Rp700.000–Rp1.500.000/tahun** — sumber daya lebih
  stabil saat live TikTok ramai, backup otomatis, SSL gratis.
- Cloud hosting dengan CPU/RAM khusus: ±Rp120.000–Rp470.000/bulan — hanya bila trafik portal customer
  sudah sangat besar.
- VPS: ±Rp900.000–Rp4.700.000/tahun — **tidak disarankan** untuk sistem ini.

Contoh penyedia yang memenuhi syarat di atas: Rumahweb, Niagahoster, Qwords, Hostinger, IDCloudhost,
DomaiNesia. Bandingkan pada saat membeli: versi PHP, besar disk, backup harian, dan lokasi server.

**Saat membeli, tanyakan ke penyedia:** "Apakah paket ini PHP 8.1 atau lebih baru, dengan ekstensi
GD dan ZIP aktif, MySQL, SSL gratis, dan backup harian?" Jika ya, sistem ini berjalan.

> Domain `maujastipih.com` yang sudah Anda beli tinggal diarahkan (nameserver atau A record) ke
> hosting yang dipilih. Jika domain dan hosting beda penyedia, minta bantuan penyedia hosting untuk
> pointing — biasanya gratis.

## 2. Langkah pemasangan

### A. Unggah berkas

1. Ekstrak `sistem-jastip.zip` di komputer Anda.
2. Login cPanel → **File Manager** → masuk ke folder domain (`public_html` atau `domains/maujastipih.com`).
3. Unggah **seluruh isi** hasil ekstrak, lalu ekstrak di server.

### B. Arahkan domain ke folder `public/`

Ada dua cara — pilih salah satu:

- **Cara terbaik:** ubah *Document Root* domain menjadi `.../public` (cPanel → Domains → atur
  Document Root). Dengan cara ini folder `app/`, `config/`, dan `storage/` sama sekali tidak
  terjangkau dari internet.
- **Cara alternatif:** biarkan document root apa adanya. Sudah disediakan `.htaccess` di folder
  utama yang otomatis mengalihkan semua permintaan ke `public/`, dan `.htaccess` penolak akses di
  `app/`, `config/`, serta `storage/`.

### C. Buat database

cPanel → **MySQL Databases**: buat database, buat user, lalu berikan **All Privileges** pada user
tersebut untuk database itu. Catat nama database, user, dan password.

### D. Jalankan installer

1. Buka `https://maujastipih.com/install.php`.
2. Periksa daftar pemeriksaan server — semua harus **OK**.
   Bila ada folder yang belum bisa ditulis: set permission `755` untuk folder `config`, `storage`,
   dan `public/uploads`.
3. Isi data database, alamat website, lalu buat akun **Owner** (username + password minimal 8 karakter).
4. Klik **Pasang Sistem**. Installer membuat seluruh tabel dan mengunci dirinya sendiri
   (berkas `config/installed.lock`).

### E. Aktifkan HTTPS

cPanel → **SSL/TLS Status** → jalankan AutoSSL/Let's Encrypt, lalu aktifkan *Force HTTPS Redirect*.

### F. Isi Pengaturan

Masuk sebagai owner, lalu buka **Pengaturan** dan lengkapi:

- Umum: nama bisnis, logo, favicon, nomor WhatsApp admin, link TikTok/Instagram/Grup/Community.
- Rekening & Ketentuan: bank, nomor rekening, nama pemilik, **gambar QRIS**, **pilihan metode pembayaran**
  (isi dropdown di halaman Catat Pembayaran), ketentuan pembayaran/pengiriman/refund.
- Invoice & Periode: siklus 2 hari, tanggal acuan, jam cut-off, format nomor invoice.
- Pengiriman & J&T: data pengirim (nama, telepon, provinsi, kota, kecamatan, alamat) — dipakai pada file ekspor J&T.
- Akun Admin: buat akun untuk tim, centang modul yang boleh diakses.

## 3. Data uji (opsional)

Bila ingin mencoba sistem dengan data contoh sebelum dipakai sungguhan dan hosting Anda menyediakan
akses SSH/Terminal:

```bash
php bin/seed.php            # isi data contoh sesuai brief
php bin/seed.php --reset    # kosongkan kembali sebelum dipakai produksi
```

Tanpa SSH, cukup pakai sistem seperti biasa — data contoh tidak wajib.

## 4. Pemeliharaan rutin

| Kegiatan | Frekuensi | Cara |
|---|---|---|
| Backup database | Mingguan (atau sebelum tutup periode) | Pengaturan → Backup → **Buat Backup Sekarang**, lalu unduh |
| Backup penuh (file + database) | Bulanan | cPanel → Backup Wizard → Download Full Backup |
| Periksa mutasi belum dicocokkan | Setiap import | Dashboard → kartu "Mutasi Belum Dicocokkan" |
| Periksa transaksi tanpa kurs | Setiap trip | Dashboard → kartu "Transaksi Tanpa Kurs" |
| Ganti password admin | 3–6 bulan | Akun Admin → Ubah |

## 5. Bila terjadi masalah

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| Halaman putih / "Kesalahan Sistem" | error PHP | buka `storage/logs/php-error.log` |
| Gambar invoice tidak muncul | ekstensi GD nonaktif | minta hosting mengaktifkan `gd` |
| File Excel J&T gagal dibuat | ekstensi ZIP nonaktif | minta hosting mengaktifkan `zip` |
| Tidak bisa unggah foto | permission `public/uploads` | set ke `755` |
| PDF mutasi tidak terbaca | PDF hasil scan (gambar) | gunakan CSV KlikBCA, atau minta hosting memasang `tesseract` |
| Lupa password owner | — | buat user baru lewat database, atau hubungi pengembang |
