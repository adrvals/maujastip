# Panduan Pemakaian Harian

## Alur kerja utama (sesuai brief bagian 17)

```
Live TikTok / WA / IG
        │
        ▼
1. Tulis Cepat ──► preview pencocokan ──► simpan
        │                 (nama identik → customer sama, nama mirip → dipisah)
        ▼
2. Order otomatis masuk ke invoice aktif periode 2 harian
        │
        ▼
3. Packing: cek barang satu per satu (Ada / Kurang / Kosong)
        │            ├─ Kurang → jumlah ditagih menyesuaikan
        │            └─ Kosong → konfirmasi takeout
        ▼
4. Validasi → Preview → Finalisasi → Generate PNG + PDF
        │
        ▼
5. Kirim ke WhatsApp customer
        │
        ▼
6. Import mutasi KlikBCA → cocokkan DP/pembayaran → invoice & dashboard terbarui
        │
        ▼
7. Pilih metode kirim → ekspor file J&T → input resi
```

## 1. Mencatat order saat live (Tulis Cepat)

Menu **Order & Tulis Cepat → Tulis Cepat**.

Tempel atau ketik satu baris per order:

```
KEE DAISO MEITO MILK TEA 25000 1
AMIGOSGIRL | TOTEBAG TENUN KNIT | 140.000 | 1 | TikTok Live | warna natural
LIA VINA<TAB>DAISO MEITO MILK COCOA<TAB>30.000<TAB>1
RIRIN | UNIQLO AIRISM UV | 299.000 | 1 | Instagram | size L
```

**Urutan kolom: NAMA | BARANG | HARGA SATUAN | QTY | SUMBER | CATATAN.**

- Pemisah boleh `|`, `;`, TAB, **atau spasi biasa** — cocok untuk admin yang mencatat di Notes HP.
- Dengan **spasi biasa**, kata pertama dibaca sebagai **nama customer**, sisanya nama barang.
  Kalau nama customer lebih dari satu kata (misalnya `LIA VINA`), pisahkan nama dan barang dengan
  **dua spasi**, TAB, atau `|`.
- **Urutan angka bebas**: nilai yang lebih besar dibaca sebagai harga satuan, yang kecil sebagai qty —
  jadi `… 25000 1` maupun `… 1 25000` sama-sama benar.
- Format bebas juga bisa: `AMIGOSGIRL - TOTEBAG TENUN x2 @140.000`.
- **Sumber default** yang dipilih di langkah 1 otomatis terisi di semua baris preview, dan tetap bisa
  diubah per baris.
- Urutan pencatatan saat live tetap tersimpan (kolom nomor pada daftar order).

### Merapikan daftar order sesudah live

Halaman **Order** dibuat untuk membetulkan banyak baris sekaligus, karena kesalahan catat saat live
memang jarang datang satu-satu.

**Hapus massal.** Centang kotak di kiri tiap baris (atau kotak di kepala tabel untuk memilih seluruh
halaman). Begitu ada yang tercentang, muncul bilah gelap di bawah layar berisi jumlah yang dipilih
dan tombol **Hapus terpilih**. Semua invoice yang terkait langsung dihitung ulang, dan datanya tetap
tersimpan di audit log sehingga masih bisa dipulihkan.

**Edit cepat di tempat.** Tekan **Edit cepat** pada barisnya (atau dobel-klik salah satu selnya),
lalu ubah langsung di daftar:

| Kolom | Yang bisa dilakukan |
|---|---|
| **Customer** | ketik nama baru, **atau** pilih dari daftar nama yang sudah ada (muncul saat mengetik) |
| **Barang** | betulkan nama barang |
| **Harga satuan** | ketik angka baru; titik/koma boleh ditulis apa adanya |
| **Qty** | ubah jumlah; subtotal ikut berubah |

Tekan **Enter** untuk menyimpan, **Esc** untuk membatalkan. Barisnya berkedip hijau sebentar sebagai
tanda tersimpan — halaman tidak perlu dimuat ulang.

Kalau **nama customer diganti**, ordernya benar-benar dipindah: invoice customer lama dikurangi,
invoice customer tujuan bertambah, keduanya langsung dihitung ulang. Nama yang sudah ada akan dipakai
ulang (beda huruf besar/kecil tidak membuat customer kembar); nama yang benar-benar baru otomatis
dibuatkan customer baru, dan sistem memberi tahu di layar bahwa itu terjadi.

### Dua status pada satu baris

Kolom **Status** menampilkan dua hal sekaligus, karena keduanya memang berjalan sendiri-sendiri:

1. **Status packing** — Belum Dicek / Ada / Kurang / Kosong, diisi di halaman **Packing** setelah
   barang diterima.
2. **Status belanja** — Belum dibeli / Sudah dibeli di negara tujuan, terisi **otomatis** dari
   **Daftar Belanja**. Tidak perlu diisi dua kali.

Keduanya juga bisa dipakai sebagai filter terpisah di bagian atas halaman, misalnya untuk melihat
"barang yang sudah dibeli tapi belum dicek saat packing".

### Dua cara mengisi

Di atas kotak isian ada dua pilihan:

| Cara | Kapan dipakai |
|---|---|
| **Tempel teks** | menyalin catatan dari WhatsApp/Notes, atau mengetik cepat satu baris per order |
| **Isi seperti Excel** | mengetik langsung di tabel berkolom — nama, barang, harga, qty, sumber, catatan terpisah rapi |

Pada mode **Isi seperti Excel**:

- **Tab** pindah ke kolom sebelah, **Enter** turun ke baris bawah (baris baru muncul sendiri di baris terakhir),
  **↑ ↓** pindah baris — persis seperti spreadsheet.
- Bisa **salin-tempel langsung dari Excel / Google Sheets**: blok beberapa kolom dan baris, lalu tempel di
  kotak pertama; tabel terisi otomatis, baris ditambah sendiri kalau kurang.
- Tanda **×** di ujung baris mengosongkan baris itu. Baris kosong otomatis dilewati saat disimpan.
- Pilihan cara isi diingat browser, jadi tidak perlu diklik ulang tiap kali membuka halaman.

Kedua cara masuk ke preview yang sama.

Setelah **Lanjut ke Preview**, sistem menampilkan hasil pencocokan tiap baris:

| Tanda | Arti |
|---|---|
| **Customer lama (CUST00012)** | nama identik dengan customer yang sudah ada → order masuk ke sana |
| **Gabung ke baris #1** | nama identik dengan baris lain di batch yang sama |
| **Customer baru** | nama belum pernah ada |
| **Mirip: …** | ada nama serupa — sistem **tidak** menggabungkan otomatis; centang "paksa customer terpisah" bila memang orang berbeda |

Baris yang datanya kurang ditandai merah dan bisa diperbaiki langsung di tabel preview.

> Menekan tombol simpan dua kali tidak membuat order dobel — tiap baris punya ID unik.

## 2. Menambah order dari profil customer

Menu **Customer → buka profil → Tambah Order Langsung**. Cocok untuk order via chat/PC, termasuk
unggah foto barang.

## 3. Customer ganda

- **Nama identik** (beda huruf besar/kecil, spasi, tanda baca) otomatis dianggap satu customer.
- **Nama mirip** tetap terpisah. Sistem hanya memberi saran di halaman **Customer** ("kemungkinan
  duplikat") dan di preview Tulis Cepat.
- Untuk menggabungkan: profil customer → **Satukan dengan Customer/Invoice Lain** → cari customer
  tujuan → periksa preview → pilih data utama bila nomor WA/alamat berbeda → **Gabungkan**.
  Seluruh order, invoice, pembayaran, pengiriman, dan riwayat ikut pindah; tidak ada yang hilang.
- Bila dua orang berbeda memang memakai nama yang sama: tombol **Buat sebagai Customer Berbeda**.

## 3b. Menghapus invoice yang salah

Di daftar **Invoice**, setiap baris punya tombol **Hapus** di sebelah **Buka** — untuk invoice yang
salah dibuat atau customer yang "hit and run".

- Menghapus invoice ikut menghapus semua barang di dalamnya.
- Invoice yang **sudah punya pembayaran tercatat** tidak bisa langsung dihapus; batalkan dulu
  pencocokan pembayarannya di halaman invoice.
- Data tidak dimusnahkan. Pilih **Tampilkan → Yang dihapus** pada filter untuk melihatnya kembali,
  lalu tekan **Pulihkan**. Semua penghapusan tercatat di Audit Log.

## 4. Invoice 2 harian

Periode memakai rentang tanggal (mis. 27–28 Agustus), bukan "48 jam terakhir". Satu customer hanya
punya **satu invoice aktif** per periode; order baru menempel ke invoice itu.

Tahapan wajib: **Draft → Validasi → Preview → Finalisasi → Kirim**.

- Subtotal, total, dan sisa tagihan **tidak bisa diketik manual**. Koreksi lewat komponen:
  biaya tambahan, diskon, tagihan sebelumnya.
- Tombol **Finalisasi** nonaktif selama masih ada kesalahan (mis. nomor WA kosong, barang tanpa
  harga, barang kosong yang belum diputuskan).
- Sebelum finalisasi wajib mencentang: *"Saya sudah memeriksa dan menyetujui invoice ini."*
- Setelah difinalisasi, data & nomor terkunci. Perubahan berikutnya otomatis membuat **versi revisi**
  (`INV-…-R1`, `-R2`, …) dan versi lama tetap tersimpan.

## 4b. Bentuk invoice yang dikirim

Setiap invoice yang difinalisasi otomatis dibuat dalam tiga bentuk sekaligus:

| Berkas | Kegunaan |
|---|---|
| **PNG / JPG** | gambar invoice utuh — tinggal dilampirkan atau di-paste ke chat WhatsApp, persis seperti kebiasaan menyalin tabel dari Excel |
| **PDF** | untuk customer yang minta file resmi / arsip |
| **Tautan portal** | customer membuka sendiri di `maujastipih.com` |

Tampilan invoice mengikuti bentuk tabel yang biasa Anda pakai: kop invoice, data trip/customer/no. HP/periode,
tabel barang (NO · ITEM · HARGA SATUAN · QTY · TOTAL), rekap pembayaran, ringkasan tagihan, serta kotak
rekening + QRIS.

**Kolom foto barang tidak ditampilkan** di invoice (bawaan). Foto barang tetap bisa diunggah untuk keperluan
internal dan pengecekan saat packing. Bila suatu saat ingin foto ikut tampil di invoice, aktifkan lewat
**Pengaturan → Invoice & Periode → "Tampilkan kolom foto barang di dalam invoice"**.

## 5. Kirim invoice ke WhatsApp

Dua mode, diatur di **Pengaturan → WhatsApp**:

| Mode | Cara kerja |
|---|---|
| **Semi-otomatis** (default) | Sistem membuat gambar + PDF, membuka WhatsApp dengan nomor & pesan terisi. **Admin melampirkan file** lalu kirim, kemudian tekan "Tandai Sudah Dikirim". |
| **Otomatis penuh** | Memakai WhatsApp Business Cloud API resmi. Isi Phone Number ID + Access Token di Pengaturan, lalu pesan dan PDF terkirim langsung dari sistem. |

Pengiriman gambar otomatis **hanya** mungkin dengan WhatsApp Business API — sistem tidak pernah
mengklaim sebaliknya.

## 6. Import mutasi KlikBCA & pencocokan

Menu **Mutasi Bank → Import Mutasi KlikBCA**.

1. Unggah CSV KlikBCA apa adanya (header jangan diubah) atau PDF mutasi berbasis teks.
2. Sistem menampilkan **preview**: tanggal, keterangan, nama pengirim, berita transfer, nominal, arah.
   Baris yang sudah pernah diimpor ditandai "sudah ada" dan tidak bisa dipilih (anti dobel).
3. Centang baris yang ingin disimpan → **Simpan Transaksi Terpilih**.

**Transaksi berstatus PENDING.** Pada file KlikBCA, transaksi yang belum dibukukan muncul dengan
tanggal `PEND`. Transaksi seperti ini **tetap ikut terimpor** (baik DB maupun CR, tanpa terkecuali) dan
diberi lencana kuning **Pending**; tanggalnya sementara mengikuti transaksi terakhir di file yang sama.
Ketika file mutasi berikutnya sudah memuat versi finalnya, sistem **memperbarui baris pending itu**
menjadi final — bukan membuat baris baru — sehingga tidak pernah dobel dan pencocokan pembayaran yang
sudah dibuat tetap menempel pada transaksi yang sama.

Mencocokkan pemasukan:

- Buka baris transaksi (CR) → **Cocokkan ke customer…**
- Dropdown berisi **customer nyata yang punya order**, lengkap dengan kode dan nomor WA; ada kotak
  penyaring untuk mengetik sebagian nama.
- Pilih invoice tujuan (atau biarkan sebagai saldo customer), tentukan jenis (DP / sebagian /
  pelunasan / refund), lalu simpan.
- Centang **"Simpan sebagai alias pembayaran customer"** bila nama rekening pengirim berbeda dari
  nama invoice. Transaksi berikutnya dari nama itu akan langsung diberi saran (tetap perlu konfirmasi).
- Satu invoice boleh dibayar beberapa transfer; satu transfer boleh dibagi ke beberapa invoice.
  Sistem menjaga agar total alokasi tidak melebihi nominal transaksi.
- **Batal** pada alokasi membatalkan pencocokan **tanpa menghapus** transaksi bank aslinya.

Transaksi keluar (DB) bisa langsung dijadikan pengeluaran lewat **Jadikan pengeluaran…**.
Nilai rupiah dari bank dipakai apa adanya (tidak dikonversi ulang).

### 6b. Mencatat pembayaran secara manual

Menu **Pembayaran & DP → Catat Pembayaran**, dipakai bila uangnya tidak datang lewat file mutasi
(misalnya tunai, atau bukti transfer yang dikirim customer duluan).

- **Invoice wajib dipilih.** Uang masuk selalu untuk membayar sebuah tagihan, jadi tidak ada lagi
  pembayaran menggantung yang sulit dilacak. Daftar invoicenya terisi otomatis begitu customer
  dipilih. Kalau invoicenya memang belum ada, buat dulu di halaman Invoice.
- **Metode pembayaran dipilih dari daftar**, bukan diketik bebas: BCA, QRIS, Checkout Resi Shopee,
  ShopeePay, Gopay, Dana, OVO, LinkAja, FLIP, SeaBank, BSI, Mandiri, BRI, Tunai. Penulisan yang
  seragam membuat laporan per metode bisa dijumlahkan dengan benar — kalau diketik bebas, "Gopay",
  "gopay", dan "GO-PAY" akan terhitung sebagai tiga metode berbeda.
- Butuh metode yang belum ada? Pilih **Lainnya (tulis sendiri)…**, atau tambahkan permanen ke daftar
  lewat **Pengaturan → Rekening & Ketentuan → Pilihan Metode Pembayaran** (dipisah koma).

### 6c. Import Laporan QRIS Merchant BCA

Uang yang masuk lewat QRIS tidak muncul di mutasi KlikBCA satu per satu, jadi laporannya diimpor
terpisah — tetapi **hasilnya masuk ke daftar mutasi yang sama**, sehingga pencocokan ke invoice tetap
dikerjakan di satu tempat.

**Mutasi bank → Import Laporan QRIS** (atau tab **Laporan QRIS Merchant** di halaman import).

- Unggah berkas **ReportMerchantBCA_…** apa adanya. Didukung **.xlsx** dan **.csv**.
- Kolom dikenali dari **judulnya**, bukan dari urutannya. Laporan BCA berubah-ubah susunannya
  (kadang ada kolom MDR/settlement, kadang tidak; judul kadang Indonesia kadang Inggris) — selama
  judul seperti "Tanggal Transaksi" dan "Nominal Transaksi" tidak dihapus, berkasnya tetap terbaca.
- Yang dicatat sebagai nominal adalah **nominal transaksi** (yang dibayar customer), **bukan** nominal
  settlement. Angka itulah yang harus cocok dengan tagihan invoice. Potongan **MDR** dan nominal yang
  benar-benar masuk rekening disimpan di kolom catatan supaya selisihnya tetap bisa ditelusuri.
- Transaksi **gagal / reversal / dibatalkan** otomatis dilewati, karena uangnya memang tidak masuk.
- Penanda anti-dobelnya adalah **nomor referensi (RRN)** transaksi. Laporan yang diunggah dua kali —
  atau rentang tanggal yang tumpang tindih — tidak akan menggandakan data.
- Kalau laporannya memuat **nama pelanggan**, nama itu langsung dipakai untuk menyarankan customer,
  persis seperti nama pengirim pada transfer bank.

**Kalau berkasnya terkunci kata sandi.** Laporan BCA kadang diunduh dalam keadaan terenkripsi. Sistem
mengenali ini dan menjelaskannya, bukan gagal diam-diam. Jalan keluarnya: buka berkasnya di Excel,
lalu simpan ulang lewat **Save As** tanpa kata sandi (format .xlsx atau .csv), baru diunggah.
**Kata sandi tidak perlu — dan sebaiknya tidak — dimasukkan ke sistem ini.**

## 7. Pengeluaran & kurs

- Menu **Pengeluaran** untuk input manual, atau dari mutasi bank.
- Untuk mata uang asing, isi **nominal asli** dan pilih mata uangnya. Sistem memakai **kurs harian**
  sesuai tanggal transaksi.
- Menu **Kurs Harian**: isi kurs per tanggal, pilih basis kurs 1 / 100 / 1.000 unit. Preview
  ditampilkan sebelum disimpan, dan sistem memperingatkan bila kurs terlihat tidak wajar.
- Rumus: `Nilai IDR = Nominal Asing × Kurs ÷ Basis Kurs`.
  Contoh: SGD 100 dengan `1 SGD = Rp12.500` → Rp1.250.000.
  Contoh: VND 500.000 dengan `1.000 VND = Rp620` → Rp310.000.
- Transaksi yang kursnya belum ada berstatus **"Kurs Belum Diisi"**: nominal asli tetap tampil,
  tetapi belum masuk total IDR. Begitu kurs tanggal tersebut diisi, nilainya terisi otomatis.
- **Kurs tersimpan sebagai snapshot per transaksi.** Mengubah kurs harian di kemudian hari tidak
  mengubah transaksi lama.
- Butuh kurs khusus untuk satu transaksi? Isi kolom kurs di form pengeluaran beserta alasannya.

## 7b. Daftar Belanja (belanja di negara tujuan)

Menu **Daftar belanja** — dibuat untuk dipakai sambil jalan di toko lewat HP.

### Datanya dari mana?

**Langsung dari order customer, bukan daftar terpisah.** Halaman ini membaca tabel order yang sama
dengan halaman **Order**, **Invoice**, dan **Packing** — tidak ada penyalinan, tidak ada yang perlu
diisi ulang. Begitu sebuah order dicatat (lewat Tulis Cepat atau form order), barangnya **otomatis
muncul** di daftar belanja periode itu. Begitu pula sebaliknya: mengubah jumlah pcs di sini langsung
mengubah tagihan customer di invoicenya.

Yang ikut tampil hanya order yang: belum dihapus, invoicenya belum dibatalkan, barangnya belum
di-*takeout*, dan berada pada periode yang dipilih.

- Semua pesanan pada periode berjalan digabung **per nama barang**, lengkap dengan total pcs dan
  daftar customer yang memesannya — jadi sekali ambil langsung untuk beberapa orang.
  Penulisan berbeda huruf besar/kecil tetap tergabung jadi satu barang.

### Judul tiap barang: nama + TOTAL PCS

Tiap kelompok barang diberi judul besar berisi **nama barang** dan **jumlah keping yang harus
diambil**, misalnya:

> **MUJI CURLER** &nbsp;&nbsp;`TOTAL 30 PCS`

Yang dijumlahkan adalah **keping (pcs)**, bukan jumlah customer — karena yang dicari saat berdiri di
depan rak adalah "berapa buah yang harus saya ambil". Angkanya **berkurang sendiri** setiap kali ada
baris yang ditandai sudah dibeli, jadi selalu menunjukkan sisa yang masih harus diambil.
Di samping judul halaman ada angka yang lebih besar lagi: total pcs seluruh periode.

### Dua keterangan pada tiap customer

Tiap baris customer membawa **dua lencana** yang berjalan sendiri-sendiri dan tidak saling mengubah:

| Lencana | Isinya | Diisi di mana |
|---|---|---|
| **Belum dibeli / Sudah dibeli** | apakah barangnya sudah diambil di negara tujuan | ketukan di halaman ini |
| **Belum packing / Ada / Kurang / Kosong** | hasil pemeriksaan setelah barang benar-benar diterima dan dihitung | halaman **Packing** |

Keduanya sengaja dipisah karena memang dua kejadian berbeda: "sudah dibeli" berarti sudah masuk
keranjang di toko; "Ada" berarti barangnya sudah dicek dan benar jumlahnya saat packing. Menandai
salah satu **tidak** mengubah yang lain. Kedua status ini juga tampil berdampingan di halaman
**Order**, dan masing-masing bisa dipakai sebagai filter di sana.
- **Satu ketukan pada barisnya = langsung tersimpan.** Tidak ada tombol simpan atau konfirmasi.
- Tombol **Tandai semua** menandai seluruh customer pada satu barang sekaligus; menekannya lagi
  saat semua sudah tercentang akan membatalkannya.
- Bilah kemajuan di atas menunjukkan berapa barang yang sudah dibeli dari total.
- Filter **Belum dibeli / Semua / Sudah dibeli** dan pencarian nama barang/customer tersedia.
- Angka merah di menu samping = jumlah barang yang belum dibelanjakan pada periode berjalan.

**Total pcs yang harus dibeli** dipajang besar tepat di samping judul halaman. Itu angka yang paling
dicari sambil berdiri di toko: berapa keping lagi yang harus diambil. Angkanya berkurang sendiri
setiap kali ada barang yang ditandai sudah dibeli.

**Mengubah jumlah pcs saat kuota toko dibatasi.** Kalau ternyata hanya boleh membeli sebagian
(stok tinggal sedikit, atau ada batas per orang), ketuk angka **pcs** pada baris customer,
lalu isi jumlah yang benar-benar dibeli. Tagihan customer itu **otomatis ikut turun** — tidak perlu
membuka halaman invoice. Kalau barangnya batal sama sekali, gunakan status **Tidak Ada** di halaman
Packing supaya alasan takeoutnya ikut tercatat.

Penandaan "sudah dibeli" **tidak** mengubah nilai invoice maupun status packing — keduanya terpisah.
Status "Ada / Kurang / Kosong" tetap ditentukan di halaman Packing setelah barang diterima.

## 8. Packing

Menu **Packing**, dipilih per periode.

| Status | Akibat |
|---|---|
| **Ada** | jumlah ditagih = jumlah order |
| **Kurang** | isi "jumlah yang ada" → jumlah ditagih & subtotal menyesuaikan, invoice dihitung ulang |
| **Kosong/Tidak Ada** | muncul pilihan takeout: **Ya** → barang dikeluarkan dari invoice; **Tidak** → tetap tercatat, menunggu keputusan (invoice belum bisa difinalisasi) |

**Satu ketukan langsung tersimpan.** Tiap baris punya tiga tombol besar — **ADA**, **KURANG**,
**TIDAK ADA** — yang menyimpan seketika. Tidak ada lagi dropdown yang harus dipilih lalu ditutup
dengan tombol Simpan; saat packing sedang menumpuk, dua ketukan tambahan per barang terasa sekali.

- Menekan **KURANG** membuka penghitung "yang tersedia" tepat di sebelahnya, dengan tombol **−** dan
  **+**. Nilai awalnya satu kurang dari jumlah order, karena "kurang" hampir selalu berarti tidak
  semuanya dapat. Setiap perubahan angka langsung tersimpan.
- Menekan **TIDAK ADA** memunculkan dua pilihan: **Dikeluarkan dari invoice** atau
  **Tetap ditagih / menunggu**.
- Tombol **↺** mengembalikan baris ke "belum dicek" bila salah tekan.
- Total invoice di kepala kartu dan lencana ringkasan di atas halaman ikut berubah seketika,
  jadi hasilnya langsung terlihat tanpa memuat ulang halaman.

Kalau JavaScript sedang mati, tiap baris tetap menyediakan form biasa (dropdown + tombol Simpan),
jadi halaman ini tidak pernah benar-benar buntu.

Kolom **Belanja** menunjukkan barang mana yang sudah dibelanjakan (lihat bagian 7b).

Setiap perubahan mencatat admin, tanggal, waktu, serta nilai sebelum dan sesudah di Audit Log.
Bila invoice sudah difinalisasi, perubahan packing otomatis membuat versi revisi.

Jika setelah pengurangan customer jadi kelebihan bayar, muncul peringatan dan pilihan penyelesaian:
**refund**, **store credit**, atau **dialihkan ke invoice periode berikutnya**.

## 8b. Checkout Shopee (memotong tagihan atau khusus gratis ongkir)

Menu **Keuangan → Checkout Shopee**.

Shopee dipakai untuk **dua hal yang sangat berbeda**, dan kalau tertukar angkanya jadi kacau.
Karena itu keduanya punya jenisnya sendiri:

| Jenis | Kapan dipakai | Akibat ke invoice |
|---|---|---|
| **Memotong tagihan** | customer membayar lewat checkout Shopee | saldo checkout dicatat sebagai pembayaran (metode **Checkout Shopee**) dan **mengurangi sisa tagihan** |
| **Khusus gratis ongkir** | customer sudah lunas lewat transfer/QRIS, tapi tetap ingin dikirim lewat Shopee | **tidak menyentuh angka invoice** sama sekali — hanya penanda pengiriman |

Kalau jenis kedua ikut dicatat sebagai pembayaran, invoice yang sudah lunas akan terlihat
**kelebihan bayar** padahal tidak ada uang tambahan yang masuk. Itulah alasan keduanya dipisah.

### Tulis cepat dari lembar resi

Saat packing, resi biasanya sudah dicetak dan dibaca cepat satu per satu. Menu
**Tulis cepat dari resi** dibuat untuk itu: **satu baris = satu customer**, dan urutannya tidak perlu
dihafal — sistem mengenali sendiri mana nama, mana nominal, mana nomor resi.

| Yang ditulis | Yang dipahami sistem |
|---|---|
| `BUNTIN 150000` | saldo checkout Rp 150.000 **memotong tagihan** |
| `BUNTIN 150000 SPXID0012345` | sama, ditambah nomor resinya |
| `MARSMELLOW` | sudah lunas — Shopee **hanya untuk gratis ongkir** |
| `MARSMELLOW SPXID0012346` | khusus ongkir, dengan nomor resi |
| `ALMAHYRA 72500 potong` | ditegaskan memotong tagihan |
| `HENNY ongkir` | ditegaskan hanya untuk gratis ongkir |

- **Baris tanpa nominal otomatis dianggap "khusus ongkir"** — pengaman supaya invoice yang sudah
  lunas tidak berubah jadi kelebihan bayar hanya karena barisnya ditulis singkat.
- Pemisahnya boleh spasi, TAB, `|`, atau `;`. Nama customer dua kata tetap terbaca utuh.
- Setelah **Lihat Preview**, tiap baris menunjukkan customer mana yang cocok, invoice mana yang akan
  terpotong, dan **peringatan** bila: belum ada invoice aktif, saldo lebih besar dari sisa tagihan,
  atau nomor resinya sudah pernah dicatat. Semua kolom masih bisa dibetulkan di layar preview.
- Nomor resi yang sama **tidak bisa** tercatat dua kali.

**Membatalkan.** Tombol **Batalkan** pada daftar mengembalikan keadaan seperti semula: kalau barisnya
tadi memotong tagihan, pembayarannya ikut dibatalkan dan invoice dihitung ulang.

## 9. Pengiriman & file J&T

1. Di halaman invoice → **Metode Pengiriman** → pilih Checkout Shopee / J&T Express / Paxel.
2. Menu **Pengiriman → Lengkapi**: isi **nama asli penerima** (bukan nama invoice), alamat lengkap,
   kecamatan, kota, provinsi, kode pos, berat, jumlah koli, layanan.
3. Centang baris J&T yang siap → **Buat File J&T Express (Excel + CSV)**.
   - File mengikuti template resmi **IMPORT LIST** (32 kolom, urutan dan penulisan header sama persis).
   - Baris dengan kolom wajib kosong **tidak** ikut diekspor dan alasannya ditampilkan.
   - Baris yang sudah pernah diekspor ditandai agar tidak masuk dua kali (bisa direset bila perlu).
4. Nomor resi bisa diketik manual atau diimpor lewat CSV dua kolom: `nomor invoice, nomor resi`.

## 10. Portal customer

**Alamat portal = alamat utama website Anda: `https://maujastipih.com`.**
Customer yang membuka domain langsung mendarat di portal ini — tidak ada halaman lain yang perlu dihafal.
Link ini juga otomatis disertakan pada pesan WhatsApp.

Admin masuk lewat **`https://maujastipih.com/admin`** (atau tautan kecil "Masuk sebagai admin" di bagian
bawah portal). Jadi satu domain dipakai bersama: customer di halaman depan, admin di belakang login.

Customer mencari namanya → **wajib verifikasi** (4 digit terakhir nomor WhatsApp atau PIN invoice)
→ baru bisa melihat dan mengunduh invoice. Nama saja tidak pernah cukup untuk membuka data.

Halaman ini juga memuat rekening resmi (dengan tombol salin), QRIS, serta tombol WhatsApp admin,
TikTok, Instagram, Join Grup, dan Join Community.

### Syaratnya: nama ada + nomor HP terisi

Invoice muncul di portal **selama dua hal ini terpenuhi**: nama customernya ada, dan **nomor
WhatsApp-nya sudah diisi** (nomor itulah yang jadi kodenya).

Tidak ada syarat lain, dan **tidak ada yang perlu dicentang admin lebih dulu**. Invoice tetap bisa
dibuka walaupun:

- **belum dibayar** atau baru DP,
- barangnya **belum dibeli** di negara tujuan,
- **belum selesai packing** (belum dicek satu pun),
- invoicenya masih berstatus **draft** dan belum difinalisasi, dan
- invoicenya **belum pernah dikirim** ke WhatsApp customer.

Justru di masa-masa itulah customer paling sering ingin mengecek. Invoice yang masih berjalan diberi
keterangan jelas di atasnya: *"Invoice ini masih berjalan — barangmu masih bisa bertambah atau
berubah"*, supaya tidak dikira tagihan final.

Kalau nama customer ketemu tetapi **nomor HP-nya belum diisi**, portal menjelaskan hal itu apa adanya
dan meminta customer menghubungi admin untuk melengkapinya. Jadi nomor HP customer sebaiknya selalu
diisi di menu Customer.

### Tampilan invoice: halaman web, bukan foto

Invoice di portal dirakit sebagai **halaman web sungguhan** — bukan sekadar menempelkan gambar.
Isinya lengkap seperti invoice yang biasa dikirim: trip, nomor invoice, nama customer, nomor HP
(disamarkan), periode, **detail barang** (harga satuan, qty, total), **rekap pembayaran** (termasuk
DP dan metodenya), **ringkasan tagihan**, dan **rekening resmi** dengan tombol salin.

Keuntungannya: teksnya bisa dipilih dan disalin, angkanya bisa di-*zoom* tanpa pecah, tabelnya bisa
digeser di layar HP, dan isinya selalu mengikuti kondisi terbaru.

Tombol **Simpan sebagai gambar** tetap ada di atas untuk yang butuh versi fotonya — misalnya untuk
diteruskan lewat WhatsApp. Gambarnya dibuat saat diminta, jadi isinya selalu yang terbaru.

**Isinya selalu kondisi terbaru saat itu juga.** Halaman ini dirakit ulang setiap kali dibuka,
langsung dari data yang sama dengan yang admin lihat — bukan salinan atau gambar yang disimpan.
Begitu admin menambah order, mengubah harga, menandai barang kosong, atau mencatat pembayaran,
customer cukup memuat ulang halamannya dan angkanya sudah ikut berubah. Tidak ada yang perlu
dikirim ulang atau dibuat ulang oleh admin.

### Dua cara menghubungi admin dari halaman invoice

Di deretan tombol atas ada dua jalur yang sengaja dipisah:

| Tombol | Ke mana perginya |
|---|---|
| **Minta direspon sekarang** | masuk ke menu **Inbox** di sistem ini, ditandai **belum dibaca** |
| **Tanya lewat WhatsApp** | membuka chat WhatsApp seperti biasa |

Tombolnya sama persis dengan yang ada di halaman "Invoice saya" — customer tidak perlu belajar dua
cara berbeda. Bedanya: kalau dibuka dari halaman sebuah invoice, **invoice itu sudah terpilih
otomatis** di pop-upnya, jadi customer tinggal menulis pesannya.

Ajakan yang sama juga diulang di **bawah rincian invoice**, karena customer biasanya baru sadar ada
yang keliru setelah membaca rinciannya sampai bawah — tidak perlu naik lagi ke atas halaman.

Pesan yang masuk lewat jalur Inbox tidak bisa tertimbun chat lain, dan tetap dibatasi anti-spam
(satu pesan per dua menit per customer).

### Daftar invoice: cukup satu yang paling update

Halaman "Invoice kamu" **hanya menampilkan satu invoice**, yaitu yang paling terakhir diperbarui,
ditandai lencana **paling baru**. Invoice lama tidak hilang — tersimpan di bagian
**"Lihat N invoice sebelumnya"** yang bisa dibuka bila memang dicari. Dengan begitu customer tidak
bingung mana yang berlaku.

### Nomor HP di halaman verifikasi disamarkan acak

4 digit terakhir nomor WhatsApp **adalah kode masuk portal**, jadi digit itu **tidak pernah**
ditampilkan. Nomor yang muncul di halaman verifikasi hanya sebagai pengingat "ini nomor yang benar":
dua digit pertama terlihat, ekornya selalu tertutup, dan digit yang terbuka di tengah **dipilih acak**
— bukan selalu bagian yang sama. Polanya tetap sama untuk customer yang sama, sehingga tidak bisa
dikuliti sedikit demi sedikit dengan memuat ulang halaman berkali-kali.

### Semua tulisan portal bisa diubah sendiri

**Pengaturan → Portal Customer** berisi seluruh teks yang tampil di halaman depan, dikelompokkan
per bagian: judul besar, label kecil, kotak "Admin sedang live?", judul & tombol pencarian, catatan
keamanan, kartu DP, tiga langkah "Cara order", nama dan keterangan tiap kanal, empat pertanyaan FAQ,
serta tulisan footer. Ubah, simpan, dan halaman depan langsung berubah — tidak perlu menyentuh kode.

**Logo kanal.** WhatsApp, Instagram, dan TikTok sudah memakai logo resminya. Bila ingin memakai logo
sendiri (mis. logo grup atau logo bank), unggah gambarnya di bagian **Kanal & logo** (ukuran ideal
128×128 piksel, PNG transparan). Kosongkan atau centang "Hapus" untuk kembali ke logo bawaan.
Logo bank diunggah di tab **Rekening & Ketentuan**.

## 10b. Inbox: pesan customer dari portal

Customer yang sudah membuka invoicenya di portal melihat tombol **"Minta direspon sekarang"**.
Tombol itu **bukan** ke WhatsApp: muncul pop-up berisi pilihan keperluan (minta direspon, pertanyaan,
koreksi invoice, konfirmasi pembayaran, minta segera dikirim), pilihan invoice yang dimaksud, dan kotak pesan.

Pesannya masuk ke menu **Inbox** di sistem ini:

- Angka merah di menu samping = pesan yang **belum dibaca**, jadi permintaan mendesak tidak tenggelam
  di antara chat WhatsApp.
- Tiap pesan menampilkan nama customer, jenis keperluan, nomor invoice terkait, isi pesan, dan waktunya.
- Tombol **Tandai dibaca** dipakai saat mulai ditangani, **Selesai** setelah dijawab; **Buka lagi**
  mengembalikan pesan yang sudah selesai. Semua langkah tercatat siapa dan kapan.
- Tombol **Balas via WhatsApp** membuka chat ke nomor customer dengan pesan pembuka yang sudah terisi.
- Satu customer hanya bisa mengirim satu pesan tiap 2 menit, supaya tombolnya tidak dispam.

Seluruh tulisan pada bagian ini (label, judul, isi pop-up) bisa diubah di
**Pengaturan → Portal Customer → Tombol "minta segera direspon"**.

## 10c. Perawatan: menjaga web tetap ringan

Menu **Pengaturan → Perawatan & Kecepatan**.

Halaman ini memperlihatkan di mana data Anda tersimpan dan seberapa besar:

- **Database** (MySQL di hosting Anda) — berisi order, invoice, customer, pembayaran, mutasi bank,
  pengeluaran, pesan portal, dan audit log, lengkap dengan jumlah baris tiap tabel.
- **Berkas di disk** — gambar & PDF invoice, foto barang, bukti transfer, file ekspor J&T, dan backup.

Di bawahnya ada **pembersihan aman** sekali klik. Yang dihapus hanya berkas turunan dan catatan yang
sudah sangat lama; **order, invoice, customer, pembayaran, dan mutasi bank tidak pernah ikut terhapus**:

| Yang dibersihkan | Batas umur |
|---|---|
| Gambar & PDF invoice versi lama yang sudah digantikan revisi | 60 hari (versi terbaru selalu disimpan) |
| File ekspor J&T | 90 hari |
| Berkas backup database | 180 hari (pastikan sudah diunduh) |
| Catatan audit log | 540 hari (± 18 bulan) |
| Pesan portal berstatus selesai | 365 hari |

Ditambah **Padatkan database** yang menyusutkan ruang kosong dan menyegarkan statistik indeks.

Cukup dijalankan sesekali — misalnya tiap ganti trip. Gambar invoice versi lama sendiri sudah dihapus
otomatis setiap kali sebuah invoice direvisi, jadi biasanya tidak banyak yang tersisa.

## 11. Dashboard & laporan

**Rentang angka.** Di atas kartu angka ada pemilih rentang: bawaannya **90 hari terakhir**, dan bisa
diubah ke 30 hari, 1 tahun, atau **Semua waktu**. Rentang ini sengaja dibatasi supaya dashboard tetap
ringan walau riwayatnya sudah bertahun-tahun — untuk total sepanjang masa, pilih "Semua waktu" atau
gunakan menu Laporan dengan rentang tanggal sendiri.
Dashboard menampilkan angka nyata dari database: order, customer, invoice, nilai invoice, DP,
pembayaran, sisa tagihan, pengeluaran, arus kas, rekap per mata uang, serta daftar pekerjaan yang
tertunda (mutasi belum dicocokkan, transaksi tanpa kurs, barang belum diperiksa, pengiriman belum diproses).

Menu **Laporan** menyediakan enam jenis laporan dengan filter lengkap dan ekspor **Excel, CSV, dan PDF**.
