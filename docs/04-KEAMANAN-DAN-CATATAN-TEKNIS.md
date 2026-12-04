# Keamanan & Catatan Teknis

## Yang TIDAK pernah disimpan sistem ini

- Password KlikBCA, PIN ATM, atau OTP — sistem hanya membaca **file mutasi** yang Anda unduh sendiri.
- Nomor kartu / CVV.
- Password admin dalam bentuk teks (disimpan sebagai hash `password_hash()` bcrypt).

## Tempat kredensial

| Kredensial | Lokasi | Catatan |
|---|---|---|
| Database (host, user, password) | `config/config.php` | di luar folder publik, ditolak `.htaccess`, permission 0640 |
| Access token WhatsApp Cloud API | database, via menu Pengaturan | tidak pernah ditulis di dalam kode |
| Password admin | tabel `users`, hash bcrypt | tidak dapat dibaca kembali |
| PIN portal customer | tabel `customers` | 6 digit, dapat diganti admin per customer |

Jangan pernah menuliskan password domain, password database, atau API key di dalam chat, dokumen,
atau berkas kode. Isi semuanya lewat installer dan menu Pengaturan.

## Lapisan keamanan yang aktif

1. **Autentikasi** — login username + password, pembatasan percobaan gagal (8 kali per sesi/IP).
2. **Hak akses per modul** — Owner memiliki semua akses; Admin hanya modul yang dicentang
   (Customer, Order, Invoice, Pembayaran, Mutasi, Pengeluaran, Kurs, Packing, Pengiriman, Laporan,
   Pengaturan, Akun). Modul yang tidak diizinkan menampilkan halaman "Akses ditolak".
3. **CSRF token** pada seluruh form POST; token tidak valid → HTTP 419.
4. **Session cookie** `HttpOnly`, `SameSite=Lax`, `Secure` otomatis saat HTTPS, dan ID sesi
   diperbarui setiap login/logout.
5. **Query berparameter** (PDO prepared statements) di seluruh sistem — tidak ada perangkaian
   string SQL dari input pengguna.
6. **Escaping keluaran** — seluruh nilai dinamis dicetak lewat `e()` (htmlspecialchars).
7. **Unggahan aman** — tipe file divalidasi lewat `getimagesize`/ekstensi, nama file diacak,
   `public/uploads/.htaccess` mematikan eksekusi PHP dan menolak berkas skrip.
8. **Folder tertutup** — `app/`, `config/`, `storage/` punya `.htaccess` penolak akses; idealnya
   document root diarahkan ke `public/` sehingga folder tersebut sama sekali tidak terjangkau.
9. **Header keamanan** — `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`.
10. **Portal customer** — pencarian nama tidak pernah membuka detail; wajib verifikasi 4 digit
    terakhir WhatsApp atau PIN, dengan pembatasan percobaan. Nomor WhatsApp ditampilkan tersamar
    (lihat catatan di bawah).
12. **Berkas terenkripsi tidak dibuka paksa** — laporan Excel yang terkunci kata sandi dikenali dari
    tanda wadah OLE-nya, lalu ditolak dengan penjelasan dan jalan keluar. Sistem **tidak** menyediakan
    tempat memasukkan kata sandi berkas, dan tidak menyimpannya di mana pun.

### Catatan khusus: masking nomor HP di halaman verifikasi

Ini pernah menjadi **lubang keamanan nyata** dan sudah diperbaiki.

Fungsi masking lama (`Util::maskPhone`) sengaja menampilkan 4 digit terakhir agar admin mudah
mengenali nomor — dan itu benar untuk halaman admin. Tetapi fungsi yang sama sempat dipakai juga di
**halaman verifikasi portal**, padahal **4 digit terakhir itulah kodenya**. Akibatnya siapa pun yang
tahu nama seorang customer bisa membaca kodenya di layar lalu langsung masuk.

Halaman verifikasi kini memakai `Util::maskPhoneAcak($nomor, $seed)` yang berbeda perilakunya:

- **ekor nomor (4 digit terakhir) selalu tertutup** — tanpa kecuali;
- dua digit pertama tetap terlihat, hanya sebagai penanda "ini nomor yang benar";
- digit yang terbuka di tengah **dipilih acak**, bukan selalu bagian yang sama;
- pengacakannya **deterministik terhadap `$seed`** (id customer): polanya tetap sama untuk customer
  yang sama, sehingga tidak bisa dikuliti sedikit demi sedikit dengan memuat ulang halaman
  berkali-kali, tetapi berbeda antar customer;
- paling banyak sepertiga bagian tengah yang dibuka.

`Util::maskPhone` yang lama tetap ada dan tetap dipakai di halaman admin, tempat 4 digit terakhir
memang berguna dan tidak berfungsi sebagai kode.

### Catatan khusus: aturan tampil invoice di portal

Syarat membuka invoice di portal adalah **nama customer ada + nomor HP terisi + verifikasi berhasil**.
Status pembayaran, status pembelian, dan status packing **tidak** lagi menjadi syarat — sebelumnya
invoice baru muncul setelah difinalisasi, yang keliru karena justru pada masa itulah customer paling
sering ingin mengecek.

Yang penting: **pelonggaran ini tidak menyentuh lapisan keamanannya.** Verifikasi tetap wajib, tetap
dibatasi jumlah percobaannya, dan sesi portal tetap hanya membuka customer yang berhasil diverifikasi.
Yang berubah hanya *invoice mana milik customer itu* yang ikut ditampilkan setelah pintunya terbuka.
11. **Audit log** — setiap tindakan penting mencatat waktu, admin, IP, serta nilai sebelum & sesudah.

## Perlindungan data

- **Tidak ada penghapusan permanen tanpa konfirmasi.**
  - Order dihapus secara *soft delete* (`deleted_at`) dan bisa dipulihkan.
  - Pembayaran dibatalkan lewat *void* — transaksi bank aslinya tetap ada dan bisa dicocokkan ulang.
  - Customer yang digabung tidak dihapus, hanya ditandai `merged_into`.
  - Invoice dibatalkan dengan status `batal` beserta alasannya, bukan dihapus.
- **Anti duplikasi**
  - Mutasi bank: sidik jari (fingerprint) dari rekening + tanggal + nominal + arah + keterangan + saldo.
  - **Laporan QRIS: sidik jari dari nomor referensi (RRN) saja.** Nama merchant sengaja tidak ikut
    dihitung — laporan yang sama kadang diunduh dengan dan kadang tanpa kolom merchant, dan kalau
    nama itu ikut, satu transaksi bisa masuk dua kali. Bila laporan tidak memuat RRN, sidik jarinya
    kembali memakai tanggal + nominal + keterangan.
  - **Checkout Shopee: satu nomor resi hanya boleh tercatat sekali** (yang belum dibatalkan).
  - Order bulk: setiap baris punya `batch_uid` unik (submit ganda tidak menambah data).
  - Invoice: indeks unik `(customer_id, period_id, trip_id)`.
  - Alokasi pembayaran: total alokasi tidak boleh melebihi nominal transaksi bank.
  - Ekspor J&T: pengiriman yang sudah diekspor ditandai dan tidak ikut ekspor berikutnya.
- **Snapshot** — invoice yang difinalisasi menyimpan salinan data saat itu (customer, barang, foto,
  harga, DP, kurs). Perubahan data customer atau kurs berikutnya tidak mengubah invoice lama.

## Catatan teknis

- **Tanpa dependensi eksternal.** Seluruh fitur (penulis XLSX, **pembaca XLSX**, penulis PDF, pembaca
  teks PDF, render gambar invoice, parser CSV KlikBCA, parser laporan QRIS) ditulis di dalam sistem,
  sehingga tidak ada risiko paket pihak ketiga usang dan tidak butuh Composer/Node di server.
- **Pembaca XLSX (`XlsxReader`).** Berkas .xlsx sebenarnya hanya ZIP berisi XML, jadi dibaca langsung
  lewat `ZipArchive`: `sharedStrings.xml` untuk teks bersama, dan lembar pertama untuk isinya
  (lembar mana yang pertama dibaca dari `workbook.xml`, bukan diasumsikan `sheet1.xml`). Angka bergaya
  tanggal Excel (hari sejak 1899-12-30) dikembalikan sebagai `YYYY-MM-DD`, dengan rentang wajar
  1990–2099 supaya nominal rupiah tidak salah dibaca sebagai tanggal. Berkas terkunci kata sandi
  dikenali lebih dulu dan ditolak dengan penjelasan.
- **Pembaca laporan QRIS (`QrisImport`) dipetakan dari judul kolom, bukan urutan.** Laporan merchant
  BCA berubah-ubah susunannya, jadi tiap sel judul dicocokkan ke perannya (tanggal, nominal, MDR,
  settlement, RRN, nama pelanggan, issuer, status). Yang dipakai sebagai nominal adalah **nominal
  transaksi**, bukan settlement, karena angka itu yang harus cocok dengan tagihan invoice; MDR dan
  nominal yang benar-benar masuk rekening disimpan di kolom catatan. Baris berstatus gagal/reversal
  dan baris ringkasan ("TOTAL") dilewati. Hasilnya masuk ke tabel `bank_transactions` yang sama
  dengan mutasi KlikBCA, sehingga pencocokan ke invoice hanya punya satu jalur.
- **Migrasi otomatis.** Skema database dibuat/ditambah otomatis saat versi berubah; kolom lama tidak
  pernah dihapus, sehingga pembaruan sistem tidak menghilangkan data.
- **Dua driver database.** MySQL/MariaDB untuk produksi, SQLite sebagai alternatif bila hosting tidak
  menyediakan MySQL. Kode aplikasi identik untuk keduanya.
- **Zona waktu** Asia/Jakarta, format rupiah Indonesia (`Rp 1.039.000`), tanggal gaya Indonesia.
- **OCR PDF** bersifat opsional: dipakai bila server menyediakan `tesseract` + `pdftoppm`.
  Bila tidak tersedia, sistem memberi tahu dengan jelas dan menyarankan memakai CSV.

## Di mana data tersimpan & kenapa tidak makin lemot

**Tempat data:**

| Isi | Lokasi | Catatan |
|---|---|---|
| Order, invoice, customer, pembayaran, mutasi bank (termasuk QRIS), checkout Shopee, pengeluaran, pesan portal, audit log | Database MySQL/MariaDB di hosting Anda (nama & sandi di `config/config.php`) | ± 68 MB per 3 tahun pemakaian |
| Gambar & PDF invoice, foto barang, bukti transfer, logo, QRIS | `public/uploads/` | tumbuh paling cepat bila tidak dirapikan |
| File ekspor J&T, backup database, log | `storage/` | dibersihkan lewat tab Perawatan |

Tidak ada data yang dikirim atau disimpan di luar hosting Anda.

**Indeks database yang menjaga kecepatan** (dibuat otomatis saat migrasi):

- `orders (deleted_at, order_date, live_seq, id)` — urutan daftar order
- `orders (invoice_id, deleted_at)`, `orders (period_id, deleted_at, status)`, `orders (bought_at)`,
  `orders (deleted_at, source, subtotal)`, `orders (status, deleted_at)`
- `invoices (deleted_at, id)`, `invoices (deleted_at, finalized_at)`, `invoices (period_id, deleted_at)`,
  `invoices (status, balance)`, `invoices (customer_id, status, balance)`
- `bank_transactions (status, direction, tx_date)`, `bank_transactions (direction, tx_date, amount)`,
  `bank_transactions (pending_key)`
- `payments (voided_at, paid_at, amount)`, `payments (voided_at, kind, paid_at)`
- `shopee_checkouts (customer_id)`, `(invoice_id)`, `(mode)`, `(status)`, `(created_at)`, `(resi)`

**Tabel baru pada revisi ini — `shopee_checkouts`.** Checkout Shopee punya tabelnya sendiri karena
separuh isinya **bukan pembayaran**: baris bermode `ongkir` hanya penanda pengiriman untuk customer
yang sudah lunas. Kalau keduanya dipaksa masuk tabel `payments`, invoice yang sudah lunas akan
terlihat kelebihan bayar. Baris bermode `potong` tetap membuat baris `payments` sungguhan (metode
"Checkout Shopee") dan menyimpan `payment_id`-nya, sehingga pembatalan bisa membatalkan keduanya
sekaligus dan invoice dihitung ulang.

**Pola yang sengaja dihindari** (semuanya diuji ulang di `bin/test.php` T15):

- Daftar tanpa `LIMIT`/`OFFSET`.
- Menghitung `COUNT`/`SUM` sambil menyambung tabel yang tidak dipakai menyaring.
- Mengulang daftar panjang (misalnya seluruh customer) di setiap baris tabel.
- Perbandingan semua-lawan-semua (O(n²)) pada data yang jumlahnya tumbuh.
- Angka ringkasan tanpa batas rentang waktu.

**Alat ukurnya ikut disertakan:** `php bin/stress.php <jumlah_bulan>` mengisi database uji dengan data
sebanyak N bulan pemakaian, sehingga kecepatan bisa diukur ulang kapan saja. Hasil pengukuran
terakhir ada di `docs/03-HASIL-PENGUJIAN.md` bagian F.

> Jangan menjalankan `bin/stress.php` pada database yang dipakai sungguhan — isinya data fiktif.

## Batas yang perlu diketahui

| Hal | Keterangan |
|---|---|
| Pengiriman gambar WhatsApp otomatis | Hanya mungkin dengan WhatsApp Business Cloud API resmi. Tanpa API, sistem menyiapkan file + pesan dan admin melampirkannya. |
| Integrasi API J&T langsung | Tahap ini memakai ekspor file sesuai template resmi. Integrasi API menyusul bila Anda sudah punya akses bisnis/API dari J&T. |
| PDF mutasi hasil scan | Perlu OCR di server. CSV KlikBCA selalu menjadi jalur paling akurat. |
| Desain invoice | Logo, nama bisnis, rekening, QRIS, catatan, dan nomor invoice dapat diatur. Tata letak invoice mengikuti desain yang Anda pakai sekarang; perubahan tata letak dilakukan lewat pembaruan kode. |
