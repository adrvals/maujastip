# Hasil Pengujian

Semua pengujian di bawah ini dijalankan pada sistem ini, memakai **file CSV mutasi KlikBCA asli**
dan **template J&T "IMPORT LIST" asli** yang Anda kirimkan.

Cara menjalankan ulang kapan saja:

```bash
php bin/test.php        # 58 pengujian logika (25 kriteria penerimaan + 33 pemeriksaan tambahan)
./bin/smoke.sh          # 116 pengujian HTTP (semua halaman + aksi POST + alur portal customer)
./bin/capture_demo.sh   # menangkap ulang halaman untuk berkas demo (memakai data fiktif)
JASTIP_SQLITE=/tmp/berat.sqlite php bin/stress.php 120   # isi data setara 10 tahun untuk uji kecepatan
```

`bin/test.php` selalu membuat database uji baru dari nol (`storage/test.sqlite`), sehingga hasilnya
tidak dipengaruhi data lama.

---

## A. 25 Kriteria Penerimaan (brief bagian 18) — **LULUS SEMUA**

| # | Kriteria | Hasil | Yang diperiksa otomatis |
|---|---|---|---|
| 1 | Dua order `AMIGOSGIRL` masuk ke satu customer & satu invoice aktif | ✔ | jumlah customer = 1, invoice aktif = 1, 2 order dalam invoice, total = Rp196.000 |
| 2 | Perbedaan kapital & spasi tidak membuat customer baru | ✔ | `amigosgirl`, `AMIGOS GIRL`, `Amigos-Girl.` → customer yang sama, 5 order, 1 invoice |
| 3 | Nama yang hanya mirip tetap terpisah | ✔ | `AMIGOSGIRL` ≠ `AMIGOSGIRLS`, `RIRIN SAFITRI` ≠ `RIRIN SAFITRY` |
| 4 | Customer duplikat dapat ditemukan | ✔ | saran duplikat muncul dengan skor kemiripan ≥ 82% |
| 5 | Penggabungan tidak menghilangkan order/invoice/pembayaran | ✔ | jumlah order & nominal pembayaran sesudah = jumlah keduanya sebelum; nama lama jadi alias; penanda `merged_into` tersimpan |
| 6 | Nomor HP, alamat, nama penerima dapat diedit | ✔ | `0812-3456-7890` → `6281234567890`, kode pos tersimpan, tercatat di audit log |
| 7 | Dropdown mutasi berisi customer nyata yang punya order | ✔ | setiap baris berasal dari tabel `customers` dan memiliki ≥1 order |
| 8 | Pencarian customer pada pencocokan mutasi berfungsi | ✔ | cari nama, kode customer, nomor WA berhasil; kata acak tidak menghasilkan hasil palsu |
| 9 | Satu customer dapat punya beberapa alias nama pengirim | ✔ | 2 alias tersimpan (duplikat tidak digandakan), keduanya mengarah ke customer yang benar |
| 10 | CSV **dan** PDF KlikBCA dapat diproses | ✔ | CSV asli: 447 transaksi terbaca, rekening terdeteksi, ≥80% nama pengirim terbaca; PDF berbasis teks: tanggal/nominal/arah terbaca |
| 11 | Transaksi yang sama tidak masuk dua kali | ✔ | import ulang file yang sama: 0 transaksi baru, semua terdeteksi duplikat; alokasi melebihi nominal transaksi ditolak; pembatalan pencocokan tidak menghapus transaksi bank |
| 12 | Pengeluaran dapat dikategorikan & diberi keterangan | ✔ | kategori, keterangan, vendor, nilai IDR tersimpan |
| 13 | Pengeluaran asing menyimpan nominal asli, kurs, nilai IDR | ✔ | SGD 100 → Rp1.250.000; VND 500.000 (basis 1.000) → Rp310.000 |
| 14 | Kurs manual harian dikunci sebagai snapshot | ✔ | kurs diubah setelah transaksi → transaksi lama tidak berubah; transaksi baru memakai kurs terbaru |
| 15 | Transaksi tanpa kurs diberi peringatan | ✔ | status `Kurs Belum Diisi`, nilai IDR 0, nominal asli tetap; setelah kurs diisi otomatis terhitung (KRW 150.000 → Rp177.000) |
| 16 | Status "Kurang" menghitung ulang jumlah & invoice | ✔ | order 5 → tersedia 3 → ditagih 3, subtotal Rp90.000, total invoice berkurang Rp60.000 |
| 17 | Status "Kosong" menampilkan konfirmasi takeout | ✔ | tanpa keputusan → invoice tertahan (error validasi); setelah takeout → subtotal 0, total dihitung ulang, tercatat di audit log |
| 18 | Perubahan invoice menghasilkan versi revisi | ✔ | versi 1 → 2, nomor `…-R1`, riwayat versi menyimpan total sebelum & sesudah |
| 19 | Pembayaran berlebih terdeteksi | ✔ | status `Kelebihan Pembayaran`, kelebihan Rp75.000 terhitung tepat, pengalihan ke invoice periode berikutnya berhasil |
| 20 | File J&T sesuai template asli | ✔ | 32 kolom, header sama persis (termasuk spasi & baris baru pada judul kolom), nama penerima memakai **nama asli**, data tidak lengkap ditahan, ekspor ganda dicegah |
| 21 | Invoice dihasilkan sebagai gambar + PDF | ✔ | PNG, JPG, dan PDF terbentuk & valid (`%PDF-`), ukuran gambar wajar, isi benar-benar tergambar (uji warna piksel kop invoice); saat opsi foto barang dinyalakan, foto terverifikasi ikut tampil |
| 22 | Nomor WhatsApp & link portal dapat diubah admin | ✔ | perubahan tersimpan; pemindaian kode memastikan tidak ada nomor telepon yang ditulis permanen |
| 23 | Data tetap tersimpan setelah browser ditutup | ✔ | koneksi database baru yang terpisah membaca jumlah baris yang sama |
| 24 | Portal tidak membuka invoice hanya dari nama | ✔ | akses ditolak tanpa verifikasi; kode salah ditolak; verifikasi satu customer tidak membuka customer lain; PIN dibuat per customer |
| 25 | Seluruh tombol/filter/pencarian/dropdown pakai database nyata | ✔ | semua daftar berisi data database, angka dashboard sama dengan query langsung, pemindaian kode memastikan tidak ada data contoh yang ditanam |

## B. Pemeriksaan tambahan — **LULUS SEMUA**

| # | Pemeriksaan | Hasil |
|---|---|---|
| T1 | Total & sisa tagihan tidak bisa diedit langsung, selalu dihitung dari komponen | ✔ |
| T2 | Invoice yang masih bermasalah tidak dapat difinalisasi | ✔ |
| T3 | Satu order tidak masuk ke dua invoice; submit bulk ganda tidak menggandakan data | ✔ |
| T4 | Backup database dapat dibuat | ✔ |
| T5 | Ekspor laporan Excel, CSV, dan PDF terbentuk & valid | ✔ |
| T6 | Audit log mencatat waktu, admin, nilai sebelum & sesudah | ✔ |
| 10b | Parser PDF mutasi berbasis teks | ✔ |
| 11b | Batas alokasi & pembatalan pencocokan mutasi | ✔ |
| 15b | Nilai debit final dari bank tidak dikonversi ulang | ✔ |
| T7 | Mutasi berstatus **PENDING** ikut terimpor, lalu diperbarui jadi final tanpa dobel | ✔ |
| T8 | Invoice salah input dapat dihapus dari daftar dan dipulihkan kembali | ✔ |
| T9 | Tulis cepat membaca pemisah **spasi biasa** dan urutan **harga dulu, baru qty** | ✔ |
| T10 | Daftar belanja: barang tercentang tersimpan, bisa dibatalkan, dan tidak mengubah nilai invoice | ✔ |
| T11 | Order baru setelah invoice dihapus **tidak** lagi menabrak indeks unik database | ✔ |
| T12 | Tulis cepat versi tabel (Excel) menghasilkan baris yang sama dengan versi tempel teks | ✔ |
| T13 | Pesan customer dari portal masuk ke inbox admin, lengkap dengan anti-spam & jejak audit | ✔ |
| T14 | Perawatan: berkas invoice versi lama dibersihkan, data transaksi tidak ikut terhapus | ✔ |
| T15 | Semua daftar besar dibuka per halaman (memakai LIMIT & OFFSET) | ✔ |
| T16 | Halaman packing tetap terisi walau tanggal sudah berganti siklus | ✔ |
| T17 | Saran customer duplikat tidak lagi membandingkan semua nama dengan semua nama | ✔ |
| T18 | Portal menampilkan invoice selama nama ada dan nomor HP terisi (tidak menunggu difinalisasi) | ✔ |
| T19 | Masking nomor di halaman verifikasi **tidak** membocorkan 4 digit terakhir, dan polanya acak namun stabil | ✔ |
| T20 | Hapus massal order menghapus banyak baris sekaligus, menghitung ulang invoice, dan tetap bisa dipulihkan | ✔ |
| T21 | Edit cepat memindahkan order ke customer lain dan membetulkan **kedua** invoice | ✔ |
| T22 | Status belanja pada daftar order terisi otomatis dari Daftar Belanja, terpisah dari status packing | ✔ |
| T23 | Mengubah pcs di Daftar Belanja ikut menurunkan tagihan customer | ✔ |
| T24 | Laporan QRIS terbaca walau susunan kolomnya berbeda, dan memakai nominal transaksi (bukan settlement) | ✔ |
| T25 | Import QRIS tidak menggandakan data walau berkasnya diunggah dua kali | ✔ |
| T26 | Berkas Excel terkunci kata sandi ditolak dengan penjelasan & jalan keluar, bukan gagal diam-diam | ✔ |
| T27 | Checkout Shopee: "potong" mengurangi tagihan, "ongkir" tidak menyentuh invoice, pembatalan mengembalikan keadaan | ✔ |
| T28 | Tulis cepat checkout Shopee membaca baris dari lembar resi dan memberi peringatan bila saldo melebihi tagihan | ✔ |
| T29 | Metode pembayaran diambil dari pengaturan dan penulisannya dirapikan | ✔ |
| T30 | Daftar belanja menarik dari tabel order yang sama, menggabung per nama barang, menjumlah **pcs** (bukan baris), dan membawa dua status yang tidak saling mengubah | ✔ |

**Ringkasan `php bin/test.php`: 58 dari 58 pengujian lulus.**

### Tiga bug yang ditemukan pengujian ini dan sudah diperbaiki

Pengujian di atas ditulis lebih dulu, lalu dijalankan — dan tiga di antaranya memang gagal:

1. **Sidik jari transaksi QRIS ikut menghitung nama merchant.** Laporan yang sama, diunduh sekali
   dengan kolom merchant dan sekali tanpa, menghasilkan sidik jari berbeda — artinya satu transaksi
   bisa masuk **dua kali**. Sekarang sidik jarinya memakai **nomor referensi (RRN)** saja, yang
   memang unik per transaksi. (T24)
2. **Preview checkout Shopee membaca kolom yang salah** (`sisa`, padahal namanya `balance`), sehingga
   peringatan "saldo melebihi sisa tagihan" tidak pernah muncul. (T28)
3. **Atribut `hidden` kalah oleh `display:flex`.** Bilah "hapus terpilih" dan panel lanjutan di
   halaman packing ikut terlihat sejak halaman dibuka, padahal seharusnya tersembunyi. Diperbaiki
   dengan aturan `[hidden]{display:none!important}`. Ini ditemukan lewat tangkapan layar, bukan
   pengujian logika.

---

## C. Uji halaman & aksi lewat HTTP (`./bin/smoke.sh`)

Server dijalankan sungguhan, login memakai akun nyata, lalu setiap halaman dibuka dan setiap aksi
dikirim seperti dari browser. Kriteria lulus: HTTP 200/302, **tanpa fatal error, tanpa PHP warning,
dan tanpa pesan error pada halaman**.

**Rute utama (2):** halaman depan `/` menampilkan portal customer · `/admin` mengarah ke login admin.

**Halaman admin (46):** inbox pesan customer · dashboard · order · tulis cepat · daftar belanja · daftar invoice terhapus · customer (daftar, baru, profil, ubah,
satukan, pencarian) · invoice (daftar, detail, preview) · packing · pengiriman (daftar, lengkapi) ·
mutasi bank (daftar, import, dropdown invoice) · pembayaran (daftar, catat) · pengeluaran (daftar,
baru, ubah) · kurs harian · laporan (6 jenis) · akun admin · audit log · pengaturan (11 tab).

**Aksi POST alur kerja utama (25):** buat customer · preview tulis cepat · tambah order · ubah
komponen invoice · pemeriksaan packing · finalisasi invoice · buat pengeluaran · simpan kurs ·
catat pembayaran · simpan pengaturan (3 tab, termasuk seluruh teks portal) · lengkapi data pengiriman · reset penanda ekspor ·
ekspor file J&T · tandai invoice terkirim · tambah alias pembayaran · tandai & batal tandai barang sudah dibeli · tulis cepat dengan pemisah spasi · tulis cepat mode tabel (Excel) · hapus invoice · pulihkan invoice · hapus order · tandai pesan inbox dibaca & selesai.

**Halaman baru pada revisi ini (7):** checkout Shopee (daftar & tulis cepat) · import laporan QRIS ·
daftar order dengan filter status belanja (belum/sudah dibeli) · daftar belanja dengan total pcs.

**Aksi POST baru (12):** edit cepat satu baris order · hapus massal order · pemeriksaan packing satu
ketukan (ADA/KURANG/KOSONG lewat jalur ajax) · ubah pcs di daftar belanja · preview tulis cepat
checkout Shopee · catat checkout Shopee jenis "potong" · catat checkout Shopee jenis "ongkir" ·
batalkan catatan checkout · catat pembayaran dengan invoice wajib & metode dari daftar.

**Portal customer (6), halaman diagnosa & aset statis (5):** halaman portal, pencarian nama, verifikasi,
daftar invoice, **invoice versi web**, installer, `cek.php`, serta CSS/JS/ilustrasi.

**Alur portal customer diuji utuh (9):** admin membuat customer + order baru lalu **tidak menyentuh
apa pun lagi** (invoice tetap draft, belum difinalisasi, belum dikirim, belum dipacking, belum dibeli,
belum dibayar) — customer tetap dapat menemukan namanya, verifikasi, membuka invoicenya, dan membaca
rincian barangnya. Lalu admin menambah satu order lagi, dan customer cukup memuat ulang halaman:
barang baru dan total yang sudah berubah langsung terlihat. Tombol kirim pesan dan tombol WhatsApp
juga diperiksa keberadaannya di halaman invoice.

**Ringkasan `./bin/smoke.sh`: 116 dari 116 pengujian lulus.**

## D. Data uji yang dipakai (sesuai daftar di brief)

`php bin/seed.php` menyiapkan seluruh kondisi yang diminta:

- dua order dengan nama identik (`AMIGOSGIRL`) dan nama mirip yang harus terpisah (`AMIGOSGIRLS`,
  `RIRIN SAFITRI` vs `RIRIN SAFITRY`);
- customer yang membayar dari beberapa nama rekening (alias `AMANDA GIOVANI`, `BUDI SANTOSO`);
- nama invoice berbeda dari nama penerima (`AMIGOSGIRL` → *Amanda Giovani*);
- barang berstatus **ada**, **kurang**, dan **kosong** (dengan takeout);
- pembayaran **DP**, **sebagian**, **pelunasan**, dan **kelebihan bayar**;
- pengeluaran IDR + SGD, MYR, THB, VND, PHP, JPY, USD, EUR, TWD, CNY, dan KRW
  (KRW sengaja dibiarkan **tanpa kurs** untuk menguji status "Kurs Belum Diisi");
- metode pengiriman Checkout Shopee, J&T Express, dan Paxel;
- alamat lengkap beserta kode pos;
- invoice yang direvisi setelah packing;
- 447 transaksi mutasi BCA asli hasil import.


---

## E. Uji tampilan lintas perangkat

Diperiksa dengan browser sungguhan (Chromium) pada empat ukuran layar — **laptop 1440px, tablet 820px,
HP 390px, dan HP kecil 320px** — untuk 15 halaman terpadat (portal, verifikasi, login, dashboard, invoice,
daftar invoice, packing, mutasi bank, tulis cepat, kurs, pengiriman, laporan, daftar customer,
profil customer, pengaturan).

Ilustrasi utama portal berupa vektor datar (SVG) berlatar transparan — menyatu langsung dengan warna
dasar halaman, tanpa kotak — sehingga tetap tajam di semua ukuran layar dan ringan dimuat.

Ikon di sekelilingnya bertingkat dan dapat disentuh di **semua posisinya**:

- **12 ikon kecil** (taburan) ikut melayang dan membesar serta berubah warna saat disentuh;
- **6 ikon utama** berupa tombol nyata — WhatsApp, TikTok, Instagram, cek invoice, cara order, dan DP —
  yang hanya muncul bila tautannya sudah diisi admin, dan labelnya mengikuti teks yang admin tulis;
- satu ikon utama punya **beberapa raut wajah dan tahapan**: diam → disentuh (senyum/kedip) →
  diklik (wajah kaget, ikon berubah jadi titik berjalan, dan tiga ikon pendukung bermunculan seolah
  sedang mencari) → selesai (wajah senang, tanda centang hijau, label berganti jadi ajakan) →
  klik kedua baru mengantar ke bagian yang dituju, dan kembali tenang sendiri bila didiamkan;
- arah munculnya ikon pendukung dan posisi label menyesuaikan letak ikon supaya tidak pernah
  terpotong tepi layar.

Portal juga punya **maskot** sendiri (`app/lib/Maskot.php`): cowok muda berpotongan rambut *fade*,
digambar sebagai SVG inline sehingga tidak menambah berkas gambar. Tersedia **7 ekspresi**
(senyum, kedip, wow, mata hati, mikir, keren, senang) dan **5 pose** (mengetik, membayar, memeluk paket,
jempol, melambai). Maskot muncul di **6 titik**: ilustrasi hero, tiga kartu "Cara order", kartu DP,
judul kanal, judul FAQ, dan footer — masing-masing dengan pose/ekspresi berbeda dan **berganti ekspresi
saat kartunya disentuh**.

Diuji otomatis: setiap ikon di keempat ukuran layar disentuh lalu diklik satu per satu — tidak ada
error JavaScript dan tidak ada halaman yang meluber ke samping. Seluruh animasi berhenti sendiri bila
perangkat diatur mengurangi gerak (`prefers-reduced-motion`), dan ikon tetap bisa dijangkau dengan
keyboard (Tab).

Hasil: **tidak ada satu pun halaman yang meluber ke samping** (tidak ada scroll horizontal pada halaman).
Tabel lebar bergulir di dalam kartunya sendiri, menu samping berubah jadi tombol ☰ pada tablet dan HP,
serta filter dan kartu angka menyusun ulang jadi satu kolom.

### Halaman baru pada revisi ini

Empat halaman baru/berubah besar ikut diperiksa di keempat ukuran layar — **daftar order** (dengan
kolom centang, dua status, dan edit cepat), **packing** (tombol satu ketukan), **checkout Shopee**, dan
**invoice versi web di portal**.

Tiga catatan tampilan yang muncul dan sudah dibetulkan:

1. **Panel yang seharusnya tersembunyi ikut terlihat.** Bilah "hapus terpilih" di daftar order dan
   panel lanjutan KURANG/TIDAK ADA di halaman packing memakai atribut `hidden`, tetapi kelasnya
   memakai `display:flex` yang menang atas aturan bawaan browser. Ditambahkan
   `[hidden]{display:none!important}`.
2. **Nama kelas `.stat` bentrok.** Kolom "Status" pada invoice versi web memakai `class="stat"`, yang
   ternyata sudah dipakai kartu angka di dashboard — akibatnya muncul kotak berbingkai di tengah
   tabel invoice. Diganti jadi `.inv-status`.
3. **Nomor invoice pada daftar order terpotong-potong.** Kolomnya terlalu sempit sehingga
   `INV-PHILIPPINESBATCH58-006-R2` terbelah jadi tiga baris. Kolom diberi `nowrap` dan tabelnya diberi
   lebar minimum, sehingga bergulir di dalam kartunya sendiri seperti tabel lebar lainnya.

Invoice versi web di portal disusun dua kolom pada layar lebar (detail barang di kiri, rekap
pembayaran di kanan) dan **menumpuk jadi satu kolom di bawah 760px**, sehingga tetap terbaca di HP
tanpa perlu digeser ke samping.

---

## F. Uji kecepatan saat data menumpuk bertahun-tahun

Kekhawatiran "makin lama makin lemot" diuji dengan mengisi database memakai data sebanyak
pemakaian sungguhan, lalu mengukur waktu render tiap halaman (`JASTIP_SQLITE=… php bin/stress.php`).

**Isi database uji 10 tahun:** 45.000 invoice · 133.200 order · 216.000 mutasi bank ·
45.000 pembayaran · 270.000 baris audit log · 3.000 customer · berkas database 227 MB.

| Halaman | 3 tahun — sebelum | 3 tahun — sesudah | 10 tahun — sesudah |
|---|---|---|---|
| Dashboard | 130 ms | 71 ms | **20 ms** |
| Daftar order | 101 ms | 8 ms | **21 ms** |
| Daftar order halaman ke-100/200 | 158 ms | 11 ms | **26 ms** |
| Daftar invoice | 26 ms | 7 ms | **18 ms** |
| Daftar customer | 41 ms | 25 ms | **11 ms** |
| Packing | 21 ms | 49 ms | **6 ms** |
| Daftar belanja | 18 ms | 54 ms | **6 ms** |
| Mutasi bank | 136 ms | 23 ms | **42 ms** |
| Pembayaran | 33 ms | 13 ms | **45 ms** |
| Laporan | 80 ms | 16 ms | **28 ms** |
| Audit log | 30 ms | 14 ms | **39 ms** |
| Portal customer | 5 ms | 1 ms | **2 ms** |

**Ukuran halaman Mutasi Bank: 3,2 MB → 169 KB** (20.291 pilihan customer per halaman → 821).

### Yang diperbaiki

1. **Indeks gabungan yang cocok dengan urutan tampilan.** Daftar order dulu memaksa database
   mengurutkan ulang puluhan ribu baris tiap kali dibuka; sekarang dibaca berurutan lewat indeks
   `(deleted_at, order_date, live_seq, id)`. Indeks serupa ditambahkan untuk invoice, mutasi bank,
   pembayaran, dan penjumlahan pada dashboard.
2. **Angka ringkasan tidak lagi menyambung tabel yang tidak dipakai menyaring** (daftar order,
   invoice, pembayaran, pengeluaran, mutasi bank).
3. **Daftar customer di halaman Mutasi Bank dikirim sekali per halaman**, lalu disalin ke barisnya
   hanya saat baris pencocokan dibuka.
4. **Ringkasan packing & daftar belanja** membaca `orders.period_id` langsung, tidak menyambung
   tabel invoice — sebelumnya seluruh tabel order ikut disapu.
5. **Dashboard punya pemilih rentang** (bawaan 90 hari terakhir, "Semua waktu" tetap tersedia).
   Tanpa batas rentang, semua angka dihitung dari seluruh riwayat dan otomatis melambat tiap tahun.
6. **Saran customer duplikat** tidak lagi membandingkan semua nama dengan semua nama (O(n²));
   pembandingan dikelompokkan berdasarkan awal & akhir nama. Pada 3.600 customer: 74 ms → 5,5 ms.
7. **Gambar/PDF invoice versi lama dihapus otomatis** setiap kali invoice direvisi, plus tab
   **Pengaturan → Perawatan & Kecepatan** untuk merapikan sisanya dan memadatkan database.
