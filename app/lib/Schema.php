<?php
/**
 * Schema - definisi tabel abstrak + generator DDL untuk MySQL & SQLite.
 * Migrasi bersifat aditif: tabel/kolom baru ditambahkan, data lama tidak dihapus.
 */
class Schema
{
    public const VERSION = 36;

    public static function tables(): array
    {
        return [
            'settings' => [
                'cols' => ['id'=>'id','skey'=>'str:190','sval'=>'text','updated_at'=>'dt'],
                'uniq' => [['skey']],
            ],
            'schema_meta' => [
                'cols' => ['id'=>'id','version'=>'int','applied_at'=>'dt'],
            ],
            'users' => [
                'cols' => ['id'=>'id','username'=>'str:100','password_hash'=>'str:255','name'=>'str:150',
                           'role'=>'str:30','permissions'=>'text','active'=>'bool','last_login'=>'dt','created_at'=>'dt',
                           // v29: email admin (OTP & notifikasi), pilihan notifikasi email (JSON), terakhir aktif (status online chat)
                           'email'=>'str:150','notif'=>'text','aktif_at'=>'dt',
                           // v30: aturan persetujuan per admin (JSON aksi => dilarang | setuju | boleh)
                           'aturan_setuju'=>'text'],
                'uniq' => [['username']],
            ],
            'audit_log' => [
                'cols' => ['id'=>'id','user_id'=>'int','username'=>'str:100','action'=>'str:80','entity'=>'str:60',
                           'entity_id'=>'str:60','before_json'=>'text','after_json'=>'text','note'=>'text',
                           'ip'=>'str:60','created_at'=>'dt'],
                'idx'  => [['entity','entity_id'],['created_at'],['action']],
            ],
            'sources' => [
                'cols' => ['id'=>'id','name'=>'str:100','active'=>'bool','sort'=>'int','created_at'=>'dt'],
                'uniq' => [['name']],
            ],
            'trips' => [
                'cols' => ['id'=>'id','name'=>'str:150','code'=>'str:60','country'=>'str:100','currency'=>'str:10',
                           'start_date'=>'date','end_date'=>'date','active'=>'bool','created_at'=>'dt',
                           // v13: tampil di website (CMS)
                           'pub_status'=>'str:20','pub_show'=>'bool','cover_path'=>'str:255','sort'=>'int','archived_at'=>'dt',
                           // v14: tutup batch (closed_at terisi = batch selesai, tidak lagi menerima order baru)
                           'closed_at'=>'dt','closed_by'=>'str:100','close_note'=>'text'],
                'idx'  => [['active'],['pub_show','pub_status'],['closed_at']],
            ],
            'web_testimonials' => [
                'cols' => ['id'=>'id','name'=>'str:80','location'=>'str:80','rating'=>'int','body'=>'text','photo'=>'str:255',
                           'active'=>'bool','sort'=>'int','created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['active','sort']],
            ],
            'web_faqs' => [
                'cols' => ['id'=>'id','question'=>'str:250','answer'=>'text','active'=>'bool','sort'=>'int','created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['active','sort']],
            ],
            // v13: pembatas percobaan (login, verifikasi portal, pencarian) — tersimpan di DB, tidak bisa diakali dengan hapus cookie
            'rate_hits' => [
                'cols' => ['id'=>'id','k'=>'str:120','created_at'=>'dt'],
                'idx'  => [['k','created_at'],['created_at']],
            ],
            'periods' => [
                'cols' => ['id'=>'id','code'=>'str:60','start_date'=>'date','end_date'=>'date','cutoff_at'=>'dt',
                           'status'=>'str:30','created_at'=>'dt'],
                'uniq' => [['code']],
                'idx'  => [['start_date','end_date']],
            ],
            'customers' => [
                'cols' => ['id'=>'id','code'=>'str:40','invoice_name'=>'str:190','name_norm'=>'str:190',
                           'real_name'=>'str:190','wa'=>'str:40','address'=>'text','province'=>'str:100',
                           'city'=>'str:100','district'=>'str:100','subdistrict'=>'str:100','postal'=>'str:20',
                           'notes'=>'text','source'=>'str:100','pin'=>'str:20','active'=>'bool',
                           'merged_into'=>'int','created_at'=>'dt','updated_at'=>'dt',
                           // PIN portal yang dibuat sendiri oleh customer (disimpan ter-hash) + pembatas percobaan
                           'pin_hash'=>'str:255','pin_set_at'=>'dt','portal_fail'=>'int','portal_lock_until'=>'dt',
                           // v30: customer mematikan pengumuman promo dari MinJi (pengumuman penting tetap masuk)
                           'promo_mati'=>'bool',
                           // v15: catatan login portal terakhir + pilihan notifikasi (JSON) dari halaman "Akun saya"
                           'last_login_at'=>'dt','login_count'=>'int','notif_prefs'=>'text',
                           // v18: referral (kode ajak teman milik customer, dan siapa yang mengajaknya)
                           'ref_code'=>'str:12','referred_by'=>'int','referred_at'=>'dt',
                           // v1.7.11: nomor HP penerima paket (kosong = pakai nomor WhatsApp utama)
                           'recipient_wa'=>'str:40',
                           // v1.9.0: email (diisi saat daftar lewat checkout Ready Stock)
                           'email'=>'str:150',
                           // v1.9.2: tag PRIORITAS (hanya terlihat admin): tingkat dihitung dari total belanja; manual 'ya' / 'tidak' = dipaksa admin;
                           // belanja_awal = belanja sebelum memakai website (diisi manual, ikut dihitung)
                           'prio_tier'=>'str:40','prio_rank'=>'int','prio_total'=>'money','prio_manual'=>'str:10','belanja_awal'=>'money',
                           // v29: daftar sendiri dari website (username TikTok, waktu daftar, kemungkinan dobel) & verifikasi email
                           'tiktok'=>'str:100','daftar_at'=>'dt','daftar_cek_at'=>'dt','daftar_cek_by'=>'str:100','dobel_id'=>'int','dobel_cek_at'=>'dt','dobel_cek_by'=>'str:100',
                           'email_ok_at'=>'dt','email_token'=>'str:64','email_token_at'=>'dt'],
                'uniq' => [['code']],
                'idx'  => [['name_norm'],['wa'],['merged_into'],['ref_code'],['referred_by'],['prio_rank'],['tiktok'],['recipient_wa'],['dobel_id']],
            ],
            // v15: nomor WhatsApp tambahan milik customer (customers.wa tetap nomor utama untuk chat admin)
            'customer_contacts' => [
                'cols' => ['id'=>'id','customer_id'=>'int','wa'=>'str:40','label'=>'str:60','created_at'=>'dt'],
                'idx'  => [['customer_id'],['wa']],
            ],
            // v17: voucher (diklaim customer dari portal, otomatis dipakai di invoice berikutnya)
            'vouchers' => [
                'cols' => ['id'=>'id','name'=>'str:120','tipe'=>'str:20','nilai_tipe'=>'str:10','nilai'=>'money','maks_potongan'=>'money',
                           'min_belanja'=>'money','kuota'=>'int','diklaim'=>'int','trip_id'=>'int','mulai'=>'date','selesai'=>'date',
                           'aktif'=>'bool','catatan'=>'str:255','created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt',
                           // v19: voucher khusus — hanya customer yang terdaftar sebagai penerima yang melihat & bisa mengklaim
                           'khusus'=>'bool',
                           // v29: sendiri = TIDAK bisa digabung dengan voucher lain di satu invoice (bawaan 0 = bisa digabung);
                           // voucher HADIAH BARANG (nama & foto barang); hanya_baru = khusus customer pertama
                           'sendiri'=>'bool','hadiah_nama'=>'str:150','hadiah_foto'=>'str:255','hanya_baru'=>'bool'],
                'idx'  => [['aktif','selesai'],['trip_id']],
            ],
            'voucher_penerima' => [
                'cols' => ['id'=>'id','voucher_id'=>'int','customer_id'=>'int','alasan'=>'str:255','created_by'=>'str:100','created_at'=>'dt'],
                'uniq' => [['voucher_id','customer_id']],
                'idx'  => [['customer_id']],
            ],
            // v20: ulasan customer (masuk ke admin dulu; hanya yang dicentang admin tampil di website) & rekomendasi trip berikutnya
            'customer_reviews' => [
                'cols' => ['id'=>'id','customer_id'=>'int','trip_id'=>'int','jenis'=>'str:20','rating'=>'int','isi'=>'text',
                           'identitas'=>'str:10','nama_tampil'=>'str:80','tampil'=>'bool','tampil_at'=>'dt','dibaca_at'=>'dt',
                           'catatan_admin'=>'str:255','created_at'=>'dt'],
                'idx'  => [['customer_id'],['tampil','tampil_at'],['dibaca_at'],['created_at']],
            ],
            'trip_rekomendasi' => [
                'cols' => ['id'=>'id','customer_id'=>'int','negara'=>'str:100','negara_kunci'=>'str:100','alasan'=>'text','dibaca_at'=>'dt','created_at'=>'dt'],
                'idx'  => [['customer_id'],['negara_kunci'],['dibaca_at']],
            ],
            'voucher_claims' => [
                'cols' => ['id'=>'id','voucher_id'=>'int','customer_id'=>'int','status'=>'str:20','invoice_id'=>'int','amount'=>'money',
                           'credit_id'=>'int','claimed_at'=>'dt','used_at'=>'dt','settled_at'=>'dt'],
                'uniq' => [['voucher_id','customer_id']],
                'idx'  => [['customer_id','status'],['invoice_id'],['status']],
            ],
            // v18: hadiah referral — satu baris per teman (unik): pengajak & teman sama-sama dapat saldo trip
            'referral_rewards' => [
                'cols' => ['id'=>'id','referrer_id'=>'int','friend_id'=>'int','invoice_id'=>'int','amount_referrer'=>'money','amount_friend'=>'money',
                           'credit_referrer_id'=>'int','credit_friend_id'=>'int','created_at'=>'dt'],
                'uniq' => [['friend_id']],
                'idx'  => [['referrer_id']],
            ],
            // v18: statistik pengunjung tanpa cookie & tanpa IP (penanda harian ter-hash; dibersihkan setelah 6 bulan)
            'visit_hits' => [
                'cols' => ['id'=>'id','day'=>'date','vkey'=>'str:40','page'=>'str:20','ref'=>'str:24','device'=>'str:10','hits'=>'int','first_at'=>'dt'],
                'uniq' => [['day','vkey','page']],
                'idx'  => [['day'],['page','day']],
            ],
            // v16: pilihan kurir customer per trip (diisi dari portal; invoice mengikuti pilihan ini)
            // v30 #18: riwayat "oper barang" antar customer (label admin saja: "↪ dioper ke C" / "↩ dari B")
            'order_oper' => [
                'cols' => ['id'=>'id','dari_order_id'=>'int','ke_order_id'=>'int','dari_invoice_id'=>'int','ke_invoice_id'=>'int',
                           'dari_customer_id'=>'int','ke_customer_id'=>'int','dari_nama'=>'str:190','ke_nama'=>'str:190','qty'=>'int',
                           'alasan'=>'str:30','catatan'=>'str:255','oleh'=>'str:100','created_at'=>'dt'],
                'idx'  => [['dari_order_id'],['ke_order_id'],['dari_invoice_id'],['ke_invoice_id']],
            ],
            'customer_ship_pref' => [
                'cols' => ['id'=>'id','customer_id'=>'int','trip_id'=>'int','method'=>'str:20','created_at'=>'dt','updated_at'=>'dt'],
                'uniq' => [['customer_id','trip_id']],
            ],
            // v15: bukti transfer yang diunggah customer dari portal; berkas disimpan di storage/proofs (bukan folder publik)
            'payment_proofs' => [
                'cols' => ['id'=>'id','customer_id'=>'int','invoice_id'=>'int','amount'=>'money','paid_date'=>'date',
                           'sender_name'=>'str:190','note'=>'text','file_path'=>'str:255','file_hash'=>'str:64',
                           'status'=>'str:20','reviewed_by'=>'str:100','reviewed_at'=>'dt','reject_reason'=>'text',
                           'payment_id'=>'int','bank_tx_id'=>'int','ip'=>'str:60','created_at'=>'dt','updated_at'=>'dt',
                           'trip_id'=>'int',   // v21: buku trip
                           // v1.9.2: nominal yang TERBACA dari gambar (OCR di browser) — hanya saran; 'tinggi' / 'sedang' / 'rendah'
                           'ocr_amount'=>'money','ocr_conf'=>'str:10'],
                'idx'  => [['status','created_at'],['customer_id','created_at'],['invoice_id'],['file_hash'],['trip_id']],
            ],
            'customer_aliases' => [
                'cols' => ['id'=>'id','customer_id'=>'int','alias'=>'str:190','alias_norm'=>'str:190',
                           'kind'=>'str:20','hits'=>'int','created_at'=>'dt'],
                'idx'  => [['alias_norm','kind'],['customer_id']],
            ],
            'orders' => [
                'cols' => ['id'=>'id','customer_id'=>'int','period_id'=>'int','invoice_id'=>'int','trip_id'=>'int',
                           'item_name'=>'str:255','photo'=>'str:255','qty'=>'int','unit_price'=>'money',
                           'subtotal'=>'money','source'=>'str:100','order_date'=>'date','notes'=>'text',
                           'status'=>'str:30','qty_available'=>'int','billed_qty'=>'int','takeout'=>'bool',
                           'takeout_reason'=>'text','live_seq'=>'int','batch_uid'=>'str:80','bought_at'=>'dt','bought_by'=>'str:100','bought_qty'=>'int','checked_at'=>'dt',
                           'prepared_at'=>'dt','prepared_by'=>'str:100',
                           'tidak_ada'=>'bool','tidak_ada_at'=>'dt','tidak_ada_by'=>'str:100',
                           // v1.9.0: baris Ready Stock (barang dari stok fisik, bukan titipan) + pesanan Ready Stock asalnya
                           'rs'=>'bool','rs_order_id'=>'int',
                           'checked_by'=>'str:100','created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt',
                           'deleted_at'=>'dt',
                           // v30: urutan input asli (diisi hanya untuk baris pecahan "Oper barang" supaya tetap di posisi aslinya; kosong = id)
                           'urut'=>'int'],
                'uniq' => [['batch_uid']],
                'idx'  => [['customer_id'],['period_id'],['invoice_id'],['status'],['order_date'],
                           ['deleted_at','order_date','live_seq','id'],['invoice_id','deleted_at'],['bought_at'],
                           ['deleted_at','source','subtotal'],['status','deleted_at'],['period_id','deleted_at','status'],['period_id','deleted_at','qty']],
            ],
            'invoices' => [
                'cols' => ['id'=>'id','number'=>'str:80','customer_id'=>'int','period_id'=>'int','trip_id'=>'int',
                           'version'=>'int','status'=>'str:40','item_total'=>'money','extra_fee'=>'money',
                           'extra_note'=>'str:190','discount'=>'money','discount_note'=>'str:190',
                           'prev_balance'=>'money','total'=>'money','paid'=>'money','balance'=>'money',
                           'snapshot'=>'text','notes'=>'text','png_path'=>'str:255','pdf_path'=>'str:255','halaman'=>'text',   // v1.9.2: daftar halaman gambar invoice panjang (JSON)
                           'ditagih_at'=>'dt','ditagih_n'=>'int',   // v1.9.2: terakhir ditagih (dari tabel tagih_log)
                           'ship_method'=>'str:40','ship_note'=>'str:120','shipped_at'=>'dt','shipped_by'=>'str:100',
                           // v17: diskon dari voucher customer (kolom terpisah dari "discount" buatan admin)
                           'voucher_claim_id'=>'int','voucher_discount'=>'money',
                           'finalized_at'=>'dt','sent_at'=>'dt','cancelled_at'=>'dt','deleted_at'=>'dt','created_by'=>'str:100',
                           'created_at'=>'dt','updated_at'=>'dt',
                           // v30: paket sudah diterima (tombol customer / admin) & pengingat tagihan otomatis lewat chat (H+3, H+7)
                           'diterima_at'=>'dt','diterima_oleh'=>'str:100','ingat_n'=>'int','ingat_at'=>'dt',
                           // v30 #31: admin mengunci cara kirim (customer tidak bisa mengganti dari portal)
                           'kirim_kunci_at'=>'dt','kirim_kunci_by'=>'str:100',
                           // v30 #26: label QR terakhir dicetak (filter "belum dicetak")
                           'label_at'=>'dt',
                           // v41: 2 sub-status Dikemas di sisi Admin (Sedang Disiapkan vs Paket Ready Siap Kirim)
                           'preparing_at'=>'dt','preparing_by'=>'str:100','ready_at'=>'dt','ready_by'=>'str:100'],
                'uniq' => [['number'],['customer_id','period_id','trip_id']],
                'idx'  => [['status'],['period_id'],['customer_id'],['deleted_at','finalized_at'],['deleted_at','id'],['period_id','deleted_at'],
                           ['status','balance'],['status','period_id','total'],['customer_id','status','balance'],['shipped_at'],['ship_method']],
            ],
            // v1.9.2: catatan penagihan — kapan & oleh siapa sebuah invoice ditagih (supaya tidak ada yang terlewat / tertagih dobel)
            'tagih_log' => [
                'cols' => ['id'=>'id','invoice_id'=>'int','customer_id'=>'int','trip_id'=>'int','sisa'=>'money','catatan'=>'str:190',
                           'created_by'=>'str:100','created_at'=>'dt'],
                'idx'  => [['invoice_id'],['created_at']],
            ],
            // v1.9.2: riwayat perubahan tingkat prioritas customer
            'prioritas_log' => [
                'cols' => ['id'=>'id','customer_id'=>'int','dari'=>'str:40','ke'=>'str:40','total'=>'money','alasan'=>'str:190','created_at'=>'dt'],
                'idx'  => [['customer_id'],['created_at']],
            ],
            'invoice_versions' => [
                'cols' => ['id'=>'id','invoice_id'=>'int','version'=>'int','number'=>'str:80','snapshot'=>'text',
                           'reason'=>'text','total_before'=>'money','total_after'=>'money','created_by'=>'str:100','created_at'=>'dt'],
                'idx'  => [['invoice_id']],
            ],
            'payments' => [
                'cols' => ['id'=>'id','customer_id'=>'int','invoice_id'=>'int','bank_tx_id'=>'int','amount'=>'money',
                           'kind'=>'str:30','method'=>'str:40','sender_name'=>'str:190','paid_at'=>'date',
                           'note'=>'text','created_by'=>'str:100','created_at'=>'dt','voided_at'=>'dt','void_reason'=>'text',
                           // v13: store credit yang terkait (pemakaian saldo / pengalihan lebih bayar) supaya pembatalan bisa dibalik dengan benar
                           'credit_id'=>'int',
                           'trip_id'=>'int'],   // v21: buku trip (dipakai bila pembayaran belum menempel ke invoice)
                'idx'  => [['customer_id'],['invoice_id'],['bank_tx_id'],['voided_at'],['voided_at','paid_at','amount'],['voided_at','kind','paid_at'],['trip_id']],
            ],
            'bank_transactions' => [
                'cols' => ['id'=>'id','fingerprint'=>'str:190','source_file'=>'str:255','account'=>'str:60',
                           'tx_date'=>'date','description'=>'text','sender_name'=>'str:190','amount'=>'money',
                           'direction'=>'str:4','balance_after'=>'money','branch'=>'str:40','ref'=>'str:120',
                           'status'=>'str:30','customer_id'=>'int','expense_id'=>'int','note'=>'text',
                           'db_kind'=>'str:30','pocket_topup_id'=>'int',
                           'pending'=>'bool','pending_key'=>'str:190',
                           'raw'=>'text','imported_by'=>'str:100','imported_at'=>'dt',
                           'trip_id'=>'int'],   // v21: buku trip
                'uniq' => [['fingerprint']],
                'idx'  => [['tx_date'],['direction'],['status'],['customer_id'],['pending_key'],['status','direction','tx_date'],['direction','tx_date','amount'],['trip_id']],
            ],
            // Tempelan besar (Tulis Cepat) yang disimpan bertahap: kemajuan + rekonsiliasi hasil
            'bulk_batches' => [
                'cols' => ['id'=>'id','batch_uid'=>'str:80','status'=>'str:20','rows_total'=>'int','rows_read'=>'int','rows_saved'=>'int',
                           'rows_skipped'=>'int','new_customers'=>'int','invoices'=>'int','sheet_value'=>'money','expected_value'=>'money','saved_value'=>'money',
                           'pending'=>'text','order_date'=>'date','trip_id'=>'int','created_by'=>'str:100',
                           'created_at'=>'dt','updated_at'=>'dt','finished_at'=>'dt'],
                'uniq' => [['batch_uid']],
                'idx'  => [['status'],['created_at']],
            ],
            // Pesan dari portal customer -> inbox admin (mis. minta invoice segera direspon)
            'notifications' => [
                'cols' => ['id'=>'id','kind'=>'str:40','customer_id'=>'int','invoice_id'=>'int',
                           'subject'=>'str:190','message'=>'text','wa'=>'str:40','status'=>'str:20',
                           'ip'=>'str:60','created_at'=>'dt','read_at'=>'dt','read_by'=>'str:100',
                           'done_at'=>'dt','done_by'=>'str:100','reply'=>'text'],
                'idx'  => [['status'],['customer_id'],['created_at']],
            ],
            /**
             * Checkout Shopee.
             *
             * Dua kegunaan yang berbeda, karena itu ada kolom "mode":
             *  - potong : saldo checkout dipakai melunasi tagihan (jadi pembayaran, memotong invoice)
             *  - ongkir : customer sudah lunas, Shopee hanya dipakai supaya dapat gratis ongkir
             * Nomor resi disimpan supaya cocok dengan lembar resi yang dicetak saat packing.
             */
            'shopee_checkouts' => [
                'cols' => ['id'=>'id','customer_id'=>'int','invoice_id'=>'int','payment_id'=>'int',
                           'resi'=>'str:80','amount'=>'money','mode'=>'str:20','status'=>'str:20','expedition'=>'str:80',
                           'note'=>'text','batch_uid'=>'str:80','created_by'=>'str:100',
                           'created_at'=>'dt','updated_at'=>'dt','cancelled_at'=>'dt',
                           'trip_id'=>'int'],   // v21: buku trip
                'idx'  => [['customer_id'],['invoice_id'],['mode'],['status'],['created_at'],['batch_uid'],['resi'],['trip_id']],
            ],
            // Request barang dari customer (portal) atau dicatat admin dari chat WA
            'customer_requests' => [
                'cols' => ['id'=>'id','customer_id'=>'int','nama'=>'str:190','wa'=>'str:40','item_name'=>'str:255',
                           'photo'=>'str:255','notes'=>'text','source'=>'str:20','status'=>'str:20',
                           'followup_at'=>'dt','followup_by'=>'str:100','decided_at'=>'dt','decided_by'=>'str:100',
                           'order_id'=>'int','invoice_id'=>'int','price'=>'money','qty'=>'int','admin_note'=>'text',
                           'ip'=>'str:60','created_at'=>'dt','updated_at'=>'dt',
                           'ref_code'=>'str:12',
                           'trip_id'=>'int',     // v21: buku trip
                           'req_date'=>'date',   // v21: tanggal request (kapan customer meminta); tanggal input = created_at
                           // v30: kabar status terakhir yang sudah dikirim ke chat customer (cegah kabar dobel) + follow up via chat
                           'chat_kabar'=>'str:20','chat_fu_at'=>'dt','chat_fu_by'=>'str:100','photos_json'=>'text'],
                'idx'  => [['status'],['created_at'],['customer_id'],['ip','created_at'],['trip_id']],
            ],
            'import_batches' => [
                'cols' => ['id'=>'id','kind'=>'str:40','filename'=>'str:255','file_hash'=>'str:80','rows_total'=>'int',
                           'rows_new'=>'int','rows_dup'=>'int','created_by'=>'str:100','created_at'=>'dt'],
                'idx'  => [['kind'],['file_hash']],
            ],
            'expense_categories' => [
                // grup: modal (modal barang → laba kotor) / operasional (biaya → laba bersih)
                'cols' => ['id'=>'id','name'=>'str:120','grup'=>'str:20','active'=>'bool','sort'=>'int','created_at'=>'dt'],
                'uniq' => [['name']],
            ],
            'expenses' => [
                'cols' => ['id'=>'id','tx_date'=>'date','category_id'=>'int','description'=>'text','vendor'=>'str:190',
                           'currency'=>'str:10','amount_original'=>'rate','rate'=>'rate','rate_base'=>'int',
                           'amount_idr'=>'money','rate_status'=>'str:30','rate_source'=>'str:40','rate_note'=>'text',
                           'bank_actual'=>'bool','trip_id'=>'int','method'=>'str:60','receipt'=>'str:255',
                           'bank_tx_id'=>'int','note'=>'text','created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt',
                           // v12: sumber dana (pocket/cc/tunai/transfer) & pencocokan (mutasi, tagihan CC, file pocket)
                           'sumber'=>'str:20','match_status'=>'str:20','matched_at'=>'dt','matched_by'=>'str:100',
                           'posting_date'=>'date','estimate_idr'=>'money','recon_month'=>'str:7'],
                'idx'  => [['tx_date'],['currency'],['category_id'],['rate_status'],['trip_id'],['sumber','match_status'],['sumber','currency','tx_date']],
            ],
            // Isi Pocket Valas BCA: Rp dibayar → valas diterima. Kurs pocket = rata-rata tertimbang semua isi.
            'pocket_topups' => [
                'cols' => ['id'=>'id','currency'=>'str:10','tx_date'=>'date','amount_foreign'=>'rate','amount_idr'=>'money',
                           'bank_tx_id'=>'int','note'=>'text','created_by'=>'str:100','created_at'=>'dt','cancelled_at'=>'dt'],
                'idx'  => [['currency','tx_date'],['bank_tx_id']],
            ],
            // Cocok akhir bulan dengan file Pocket Valas dari BCA (baru tersedia bulan berikutnya)
            'pocket_recons' => [
                'cols' => ['id'=>'id','currency'=>'str:10','month'=>'str:7','saldo_bank'=>'rate','saldo_sistem'=>'rate',
                           'note'=>'text','created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt'],
                'uniq' => [['currency','month']],
            ],
            'currencies' => [
                'cols' => ['id'=>'id','code'=>'str:10','name'=>'str:80','symbol'=>'str:10','default_base'=>'int',
                           'active'=>'bool','sort'=>'int'],
                'uniq' => [['code']],
            ],
            'kalkulator_items' => [
                'cols' => ['id'=>'id','trip_id'=>'int','item_name'=>'str:255','detail'=>'str:255','mode_unit'=>'str:20','isi_pack'=>'int','valas_price'=>'rate','ccy'=>'str:10','kurs'=>'rate','weight_gr'=>'rate','beban_berat'=>'money','hpp_unit'=>'money','fee_unit'=>'money','sell_price'=>'money','ada_order'=>'bool','created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['trip_id','ada_order']],
            ],
            'fx_rates' => [
                'cols' => ['id'=>'id','rate_date'=>'date','currency'=>'str:10','rate'=>'rate','base'=>'int',
                           'note'=>'text','created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt'],
                'uniq' => [['rate_date','currency']],
                'idx'  => [['currency']],
            ],
            'shipments' => [
                'cols' => ['id'=>'id','invoice_id'=>'int','customer_id'=>'int','method'=>'str:40',
                           'recipient_name'=>'str:190','wa'=>'str:40','address'=>'text','province'=>'str:100',
                           'city'=>'str:100','district'=>'str:100','subdistrict'=>'str:100','postal'=>'str:20',
                           'packages'=>'int','weight'=>'rate','goods_name'=>'str:190','goods_category'=>'str:80',
                           'goods_value'=>'money','cod'=>'money','service'=>'str:60','insurance'=>'str:40',
                           'shipping_fee'=>'money','other_fee'=>'money','notes'=>'text','awb'=>'str:80',
                           'status'=>'str:40','export_batch'=>'str:80','exported_at'=>'dt',
                           'created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['invoice_id'],['customer_id'],['method'],['status'],['awb']],
            ],
            'store_credits' => [
                'cols' => ['id'=>'id','customer_id'=>'int','amount'=>'money','used_amount'=>'money',
                           'source_invoice_id'=>'int','target_invoice_id'=>'int','kind'=>'str:30','status'=>'str:30',
                           'note'=>'text','created_by'=>'str:100','created_at'=>'dt'],
                'idx'  => [['customer_id'],['status']],
            ],
            'wa_log' => [
                'cols' => ['id'=>'id','invoice_id'=>'int','customer_id'=>'int','mode'=>'str:30','phone'=>'str:40',
                           'message'=>'text','status'=>'str:30','response'=>'text','created_by'=>'str:100','created_at'=>'dt'],
                'idx'  => [['invoice_id']],
            ],
            // v1.7.11: barang yang sudah dibelanjakan tetapi ternyata berlebih (qty dikurangi / barang dihapus / kosong / takeout).
            // Satu baris terbuka (menunggu) per barang; setelah ditangani jadi 'selesai' dan jadi riwayat.
            'stok_lebih' => [
                'cols' => ['id'=>'id','order_id'=>'int','customer_id'=>'int','trip_id'=>'int','item_name'=>'str:255',
                           'qty_lebih'=>'int','sebab'=>'str:30','alasan'=>'text','status'=>'str:20',
                           'tindakan'=>'str:40','catatan'=>'text','created_by'=>'str:100','created_at'=>'dt',
                           'updated_at'=>'dt','selesai_by'=>'str:100','selesai_at'=>'dt'],
                'idx'  => [['status','trip_id'],['order_id'],['customer_id']],
            ],
            // v1.7.12: STOK FISIK (barang lebihan yang benar-benar ada di tangan). Satu baris per barang + satuan (PCS / PACK / ECER);
            // saldo dijaga lewat buku catatan stok_fisik_log. Kolom harga/foto/posting disiapkan untuk etalase Ready Stock.
            'stok_fisik' => [
                'cols' => ['id'=>'id','item_name'=>'str:255','name_norm'=>'str:150','satuan'=>'str:10','isi_per_pack'=>'int','qty'=>'int',
                           'photo'=>'str:255','deskripsi'=>'text','harga'=>'money','harga_coret'=>'money','posting'=>'bool',
                           'catatan'=>'text','active'=>'bool','created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt',
                           // v1.9.0: sale berakhir pada waktu ini (kosong = harga coret berlaku terus); setelah lewat harga kembali ke harga coret
                           'sale_sampai'=>'dt'],
                'idx'  => [['name_norm','satuan'],['posting','active']],
            ],
            'stok_fisik_log' => [
                'cols' => ['id'=>'id','stok_id'=>'int','delta'=>'int','saldo'=>'int','sumber'=>'str:30','ref_id'=>'int','trip_id'=>'int',
                           'catatan'=>'text','created_by'=>'str:100','created_at'=>'dt'],
                'idx'  => [['stok_id','id'],['sumber','ref_id']],
            ],
            // pilihan "Beli lebih?" di Daftar belanja: satu baris per barang per trip
            'beli_lebih' => [
                'cols' => ['id'=>'id','trip_id'=>'int','item_key'=>'str:150','item_name'=>'str:255','pilihan'=>'str:10',
                           'satuan'=>'str:10','mode'=>'str:10','jumlah_input'=>'rate','jumlah_dasar'=>'int','isi_per_pack'=>'int','stok_id'=>'int',
                           'created_by'=>'str:100','created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['trip_id','item_key']],
            ],
            // waitlist program Reseller (halaman Coming Soon)
            'reseller_waitlist' => [
                'cols' => ['id'=>'id','wa'=>'str:40','name'=>'str:150','status'=>'str:20','source'=>'str:60','ip'=>'str:60',
                           'note'=>'text','created_at'=>'dt','contacted_at'=>'dt'],
                'idx'  => [['wa'],['status','id']],
            ],
            // v1.7.13: riwayat tiap perubahan di Daftar belanja (siapa mencentang / mencabut / mengubah jumlah / tidak tersedia, kapan)
            'belanja_log' => [
                'cols' => ['id'=>'id','order_id'=>'int','invoice_id'=>'int','customer_id'=>'int','trip_id'=>'int',
                           'item_name'=>'str:255','customer_name'=>'str:150','aksi'=>'str:20','qty_dari'=>'int','qty_ke'=>'int',
                           'catatan'=>'str:255','oleh'=>'str:100','created_at'=>'dt'],
                'idx'  => [['order_id','id'],['trip_id','created_at'],['oleh','created_at'],['created_at']],
            ],
            // ================= v1.9.0 : READY STOCK =================
            // satu pesanan Ready Stock (keranjang yang di-checkout). mode 'trip' = ikut invoice trip berjalan; 'mandiri' = invoice sendiri (tanpa trip)
            'rs_orders' => [
                'cols' => ['id'=>'id','kode'=>'str:24','customer_id'=>'int','mode'=>'str:10','trip_id'=>'int','invoice_id'=>'int','status'=>'str:20',
                           'total'=>'money','catatan'=>'text','expires_at'=>'dt','admin_batas'=>'dt','dikonfirmasi_at'=>'dt','dikonfirmasi_by'=>'str:100',
                           'lunas_at'=>'dt','batal_at'=>'dt','batal_alasan'=>'str:255','ip'=>'str:60','created_at'=>'dt','updated_at'=>'dt'],
                'uniq' => [['kode']],
                'idx'  => [['status','created_at'],['customer_id'],['invoice_id'],['trip_id'],['expires_at']],
            ],
            'rs_items' => [
                'cols' => ['id'=>'id','rs_order_id'=>'int','stok_id'=>'int','order_id'=>'int','item_name'=>'str:255','satuan'=>'str:10','isi_per_pack'=>'int',
                           'qty'=>'int','harga'=>'money','harga_coret'=>'money','subtotal'=>'money','photo'=>'str:255','batal'=>'bool'],
                'idx'  => [['rs_order_id'],['stok_id'],['order_id']],
            ],
            // "kabari saya kalau ready lagi"
            'rs_peminat' => [
                'cols' => ['id'=>'id','stok_id'=>'int','customer_id'=>'int','nama'=>'str:150','wa'=>'str:40','created_at'=>'dt','diberi_tahu_at'=>'dt'],
                'idx'  => [['stok_id','diberi_tahu_at'],['customer_id']],
            ],
            // ================= v1.9.0 : SISTEM POIN =================
            // lot = satu bungkus poin dengan tanggal kedaluwarsa sendiri (dipakai urut yang paling cepat hangus). poin = sisa + terpakai + hangus + ditarik.
            // Baris 'utang' (sisa negatif) hanya ada bila poin ditarik melebihi saldo (mis. poin sudah dipakai lalu pembayaran dibatalkan).
            'poin_lot' => [
                'cols' => ['id'=>'id','customer_id'=>'int','poin'=>'int','sisa'=>'int','terpakai'=>'int','hangus'=>'int','ditarik'=>'int',
                           'sumber'=>'str:20','ref_type'=>'str:20','ref_id'=>'int','expires_at'=>'date','catatan'=>'str:255','created_at'=>'dt',
                           // rate = Rp per 1 poin yang berlaku saat poin ini diberikan (aturan baru tidak mengubah invoice lama)
                           'rate'=>'int'],
                'idx'  => [['customer_id','expires_at'],['ref_type','ref_id'],['expires_at']],
            ],
            'poin_log' => [
                'cols' => ['id'=>'id','customer_id'=>'int','delta'=>'int','jenis'=>'str:12','lot_id'=>'int','ref_type'=>'str:20','ref_id'=>'int',
                           'catatan'=>'str:255','oleh'=>'str:100','created_at'=>'dt',
                           // ref_delta = bagian perubahan ini yang dihitung untuk transaksi asalnya (sama dengan delta, kecuali baris 'bebas')
                           'ref_delta'=>'int'],
                'idx'  => [['customer_id','id'],['ref_type','ref_id'],['jenis','created_at']],
            ],
            'poin_hadiah' => [
                'cols' => ['id'=>'id','nama'=>'str:150','deskripsi'=>'text','foto'=>'str:255','poin'=>'int','jenis'=>'str:10','nilai'=>'money','nilai_tipe'=>'str:10',
                           'min_belanja'=>'money','maks_potongan'=>'money','berlaku_hari'=>'int','stok'=>'int','tertukar'=>'int','aktif'=>'bool','sort'=>'int',
                           'created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['aktif','sort']],
            ],
            'poin_tukar' => [
                'cols' => ['id'=>'id','customer_id'=>'int','hadiah_id'=>'int','hadiah_nama'=>'str:150','poin'=>'int','jenis'=>'str:10','status'=>'str:12',
                           'hasil'=>'text','catatan'=>'text','created_at'=>'dt','selesai_at'=>'dt','selesai_by'=>'str:100'],
                'idx'  => [['status','id'],['customer_id']],
            ],
            // ================= v1.9.0 : REFERRAL BERTINGKAT =================
            'referral_tier' => [
                'cols' => ['id'=>'id','min_belanja'=>'money','penerima'=>'str:10','jenis'=>'str:10','nilai'=>'money','nilai_tipe'=>'str:10',
                           'min_voucher'=>'money','maks_potongan'=>'money','berlaku_hari'=>'int','aktif'=>'bool','sort'=>'int','created_at'=>'dt'],
                'idx'  => [['aktif','min_belanja']],
            ],
            'referral_tier_cair' => [
                'cols' => ['id'=>'id','tier_id'=>'int','friend_id'=>'int','penerima_id'=>'int','jenis'=>'str:10','nilai'=>'money','ref_id'=>'int','invoice_id'=>'int','created_at'=>'dt'],
                'uniq' => [['tier_id','friend_id']],
                'idx'  => [['friend_id'],['penerima_id']],
            ],
            'portal_tokens' => [
                'cols' => ['id'=>'id','customer_id'=>'int','token'=>'str:120','expires_at'=>'dt','created_at'=>'dt'],
                'uniq' => [['token']],
            ],
            // ================= v29 : CHAT DUA ARAH =================
            // satu percakapan per customer; "versi" naik setiap ada perubahan (pesan, dibaca, mengetik, reaksi) supaya pengecekan murah
            'chat_threads' => [
                'cols' => ['id'=>'id','customer_id'=>'int','last_at'=>'dt','last_dari'=>'str:10','last_teks'=>'str:190',
                           'unread_admin'=>'int','unread_cust'=>'int','cust_baca_id'=>'int','admin_baca_id'=>'int','admin_baca_by'=>'str:100','admin_baca_at'=>'dt',
                           'cust_ketik_at'=>'dt','admin_ketik_at'=>'dt','admin_ketik_nama'=>'str:100','cust_aktif_at'=>'dt',
                           'email_at'=>'dt','versi'=>'int','created_at'=>'dt','updated_at'=>'dt',
                           // v30: urgent, tandai belum dibaca (manual), balasan admin manusia terakhir, label & catatan bot
                           'last_nama'=>'str:100','last_cust_at'=>'dt','email_admin_at'=>'dt',
                           'urgent_at'=>'dt','urgent_email_at'=>'dt','admin_balas_at'=>'dt','admin_balas_nama'=>'str:100','admin_ketik_uid'=>'int',
                           'manual_unread'=>'bool','manual_by'=>'str:100','manual_at'=>'dt','beres_at'=>'dt','beres_by'=>'str:100',
                           'bot_catatan_at'=>'dt','label_rs_at'=>'dt'],
                'uniq' => [['customer_id']],
                'idx'  => [['last_at'],['unread_admin'],['urgent_at']],
            ],
            'chat_messages' => [
                'cols' => ['id'=>'id','thread_id'=>'int','customer_id'=>'int','dari'=>'str:10','user_id'=>'int','nama'=>'str:100',
                           'isi'=>'text','foto'=>'str:255','balas_id'=>'int','jenis'=>'str:12','meta'=>'text',
                           'reaksi_cust'=>'str:16','reaksi_admin'=>'str:16','klien_id'=>'str:40','created_at'=>'dt','dihapus_at'=>'dt',
                           // v30: pesan customer yang sudah dijawab bot (id pesan bot), pesan otomatis (bot / kabar sistem), asal pengumuman
                           'bot_jawab_id'=>'int','otomatis'=>'bool','pengumuman_id'=>'int'],
                'uniq' => [['thread_id','klien_id']],
                'idx'  => [['thread_id','id'],['customer_id','created_at'],['dari','created_at'],['pengumuman_id']],
            ],
            // pertanyaan / komplain soal pesanan yang dikirim lewat chat (kartu barang)
            'chat_tanya' => [
                'cols' => ['id'=>'id','thread_id'=>'int','message_id'=>'int','customer_id'=>'int','invoice_id'=>'int','kategori'=>'str:30',
                           'order_ids'=>'text','status'=>'str:12','selesai_by'=>'str:100','selesai_at'=>'dt','created_at'=>'dt',
                           // v30: asal pertanyaan: invoice (bawaan) | request (request barang) | rs (pesanan Ready Stock yang belum masuk invoice)
                           'sumber'=>'str:12','ref_id'=>'int'],
                'idx'  => [['status','created_at'],['customer_id'],['invoice_id'],['message_id']],
            ],
            // langganan notifikasi browser (Web Push) admin & customer
            'push_langganan' => [
                'cols' => ['id'=>'id','pemilik'=>'str:10','pemilik_id'=>'int','endpoint'=>'text','endpoint_hash'=>'str:64','p256dh'=>'str:200','auth'=>'str:60',
                           'ua'=>'str:190','created_at'=>'dt','dipakai_at'=>'dt','gagal'=>'int'],
                'uniq' => [['endpoint_hash']],
                'idx'  => [['pemilik','pemilik_id']],
            ],
            // ================= v29 : EMAIL & KEAMANAN =================
            'email_antrean' => [
                'cols' => ['id'=>'id','jenis'=>'str:30','kepada'=>'str:190','subjek'=>'str:190','isi'=>'text','lampiran'=>'str:255','kunci'=>'str:120',
                           'kirim_setelah'=>'dt','terkirim_at'=>'dt','gagal'=>'int','error'=>'text','created_at'=>'dt'],
                'idx'  => [['terkirim_at','kirim_setelah'],['kunci']],
            ],
            'login_otp' => [
                'cols' => ['id'=>'id','user_id'=>'int','kode_hash'=>'str:255','berlaku_sampai'=>'dt','coba'=>'int','dipakai_at'=>'dt','ip'=>'str:60','created_at'=>'dt'],
                'idx'  => [['user_id','created_at']],
            ],
            'perangkat_tepercaya' => [
                'cols' => ['id'=>'id','user_id'=>'int','token_hash'=>'str:64','sig'=>'str:40','label'=>'str:190','ip'=>'str:60','created_at'=>'dt','dipakai_at'=>'dt',
                           'berlaku_sampai'=>'dt','dicabut_at'=>'dt'],
                'uniq' => [['token_hash']],
                'idx'  => [['user_id']],
            ],
            // ================= v30 : BALASAN OTOMATIS MinJi (kata kunci) =================
            'chat_bot' => [
                'cols' => ['id'=>'id','judul'=>'str:100','kata'=>'text','jenis'=>'str:20','jawaban'=>'text','aktif'=>'bool','sort'=>'int',
                           'dipakai'=>'int','dipakai_at'=>'dt','created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['aktif','sort']],
            ],
            // ================= v30 : PENGUMUMAN MinJi (broadcast) =================
            // disimpan SEKALI; daftar penerima dicatat saat dikirim, lalu pesan chat dibuat saat customer membuka website (hemat hosting)
            'chat_pengumuman' => [
                'cols' => ['id'=>'id','judul'=>'str:150','isi'=>'text','foto'=>'str:255','kartu_jenis'=>'str:20','kartu_ref'=>'int','kartu_url'=>'str:500','kartu_label'=>'str:60',
                           'segmen'=>'str:20','segmen_ref'=>'int','segmen_nilai'=>'str:60','penting'=>'bool','status'=>'str:12','kirim_at'=>'dt','terkirim_at'=>'dt','ditarik_at'=>'dt',
                           'penerima_n'=>'int','push_n'=>'int','dibuat_uid'=>'int','dibuat_nama'=>'str:100','created_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['status','kirim_at'],['segmen','terkirim_at']],
            ],
            'chat_pengumuman_penerima' => [
                'cols' => ['id'=>'id','pengumuman_id'=>'int','customer_id'=>'int','message_id'=>'int','push_at'=>'dt','dilihat_at'=>'dt','dibalas_at'=>'dt','created_at'=>'dt'],
                'uniq' => [['pengumuman_id','customer_id']],
                'idx'  => [['customer_id','message_id'],['pengumuman_id','push_at']],
            ],
            // ================= v30 : PERSETUJUAN (maker–checker) =================
            // aksi bernilai/berisiko dari admin non-Owner disimpan dulu di sini; data asli TIDAK berubah sampai Owner menyetujui
            'persetujuan' => [
                'cols' => ['id'=>'id','aksi'=>'str:40','judul'=>'str:190','ringkasan'=>'text','nominal'=>'money','alasan'=>'text',
                           'sebelum'=>'text','sesudah'=>'text','rute'=>'str:80','post'=>'text','get_json'=>'text','sidik'=>'str:64',
                           'ref_type'=>'str:30','ref_id'=>'int','customer_id'=>'int','invoice_id'=>'int',
                           'diajukan_uid'=>'int','diajukan_nama'=>'str:100','status'=>'str:12',
                           'diputus_uid'=>'int','diputus_nama'=>'str:100','diputus_at'=>'dt','catatan'=>'text','hasil'=>'text','dilihat_pengaju'=>'bool',
                           'created_at'=>'dt','expires_at'=>'dt','updated_at'=>'dt'],
                'idx'  => [['status','created_at'],['ref_type','ref_id','status'],['diajukan_uid','status'],['sidik','status'],['expires_at']],
            ],
            // v28: foto bukti barang saat proses packing (bisa lebih dari 1 foto per invoice)
            'invoice_packing_photos' => [
                'cols' => ['id'=>'id','invoice_id'=>'int','customer_id'=>'int','trip_id'=>'int',
                           'photo'=>'str:255','caption'=>'str:190','created_by'=>'str:100','created_at'=>'dt'],
                'idx'  => [['invoice_id'],['customer_id'],['trip_id']],
            ],
        ];
    }

    /** Penyesuaian data untuk v12 (aman dijalankan berulang). */
    private static function dataV12(array &$log): void
    {
        // kategori: modal barang vs biaya operasional
        $n = Db::run("UPDATE expense_categories SET grup = 'modal' WHERE (grup IS NULL OR grup = '') AND LOWER(name) LIKE '%belanja barang%'")->rowCount();
        $n += Db::run("UPDATE expense_categories SET grup = 'operasional' WHERE grup IS NULL OR grup = ''")->rowCount();
        if ($n) $log[] = "grup kategori pengeluaran diisi ($n)";
        // pengeluaran lama: sumber dari kolom metode
        Db::run("UPDATE expenses SET sumber = 'transfer', match_status = 'cocok' WHERE (sumber IS NULL OR sumber = '') AND bank_tx_id IS NOT NULL AND bank_tx_id > 0");
        Db::run("UPDATE expenses SET sumber = 'lama' WHERE sumber IS NULL OR sumber = ''");
        // CO Shopee dua arah: invoice yang punya baris CO aktif ikut tercentang "CO Shopee"
        $rows = Db::all("SELECT DISTINCT s.invoice_id, i.ship_method FROM shopee_checkouts s JOIN invoices i ON i.id = s.invoice_id
                         WHERE s.cancelled_at IS NULL AND s.invoice_id > 0");
        $c = 0;
        foreach ($rows as $r) {
            $daftar = array_filter(array_map('trim', explode(',', (string)$r['ship_method'])));
            if (in_array('co_resi', $daftar, true)) continue;
            $daftar[] = 'co_resi';
            Db::update('invoices', ['ship_method' => implode(',', array_unique($daftar))], 'id = :id', ['id' => (int)$r['invoice_id']]);
            $c++;
        }
        if ($c) $log[] = "$c invoice ditandai CO Shopee";
    }

    private static function type(string $t): string
    {
        $mysql = Db::isMysql();
        if (str_starts_with($t, 'str:')) {
            $len = (int)substr($t, 4);
            return $mysql ? "VARCHAR($len)" : "TEXT";
        }
        return match ($t) {
            'id'    => $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
            'int'   => $mysql ? 'BIGINT' : 'INTEGER',
            'bool'  => $mysql ? 'TINYINT(1) DEFAULT 0' : 'INTEGER DEFAULT 0',
            'money' => $mysql ? 'DECIMAL(18,2) DEFAULT 0' : 'NUMERIC DEFAULT 0',
            'rate'  => $mysql ? 'DECIMAL(20,6) DEFAULT 0' : 'NUMERIC DEFAULT 0',
            'date'  => 'DATE',
            'dt'    => 'DATETIME',
            'text'  => $mysql ? 'MEDIUMTEXT' : 'TEXT',
            default => 'TEXT',
        };
    }

    /** @param int $dari versi database sebelum migrasi (0 = tidak diketahui / database baru) */
    public static function migrate(int $dari = 0): array
    {
        $log = [];
        foreach (self::tables() as $table => $def) {
            if (!Db::tableExists($table)) {
                $parts = [];
                foreach ($def['cols'] as $col => $type) $parts[] = Db::q($col) . ' ' . self::type($type) . ($col === 'trip_id' ? ' NOT NULL DEFAULT 0' : '');
                foreach (($def['uniq'] ?? []) as $u) {
                    $name = 'uq_' . $table . '_' . implode('_', $u);
                    $parts[] = 'CONSTRAINT ' . Db::q(substr($name, 0, 60)) . ' UNIQUE (' . implode(',', array_map([Db::class,'q'], $u)) . ')';
                }
                $sql = 'CREATE TABLE ' . Db::q($table) . " (\n  " . implode(",\n  ", $parts) . "\n)";
                if (Db::isMysql()) $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
                // dua permintaan bisa menjalankan migrasi bersamaan tepat setelah update: yang kalah cukup dilewati
                try { Db::pdo()->exec($sql); $log[] = "buat tabel $table"; }
                catch (Throwable $e) { if (!Db::tableExists($table)) throw $e; }
            } else {
                $existing = Db::columns($table);
                foreach ($def['cols'] as $col => $type) {
                    if (!in_array($col, $existing, true) && $type !== 'id') {
                        try {
                            Db::pdo()->exec('ALTER TABLE ' . Db::q($table) . ' ADD COLUMN ' . Db::q($col) . ' ' . self::type($type) . ($col === 'trip_id' ? ' NOT NULL DEFAULT 0' : ''));
                            $log[] = "tambah kolom $table.$col";
                        } catch (Throwable $e) { if (!in_array($col, Db::columns($table), true)) throw $e; }
                    }
                }
            }
            foreach (($def['idx'] ?? []) as $ix) {
                $name = substr('ix_' . $table . '_' . implode('_', $ix), 0, 60);
                try {
                    if (Db::isMysql()) {
                        $exists = Db::val('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?', [$table, $name]);
                        if (!$exists) Db::pdo()->exec('CREATE INDEX ' . Db::q($name) . ' ON ' . Db::q($table) . ' (' . implode(',', array_map([Db::class,'q'], $ix)) . ')');
                    } else {
                        Db::pdo()->exec('CREATE INDEX IF NOT EXISTS ' . Db::q($name) . ' ON ' . Db::q($table) . ' (' . implode(',', array_map([Db::class,'q'], $ix)) . ')');
                    }
                } catch (Throwable $e) { /* index sudah ada */ }
            }
        }
        self::dataV12($log);
        self::normalkanTrip($log);
        try { $n = Db::run("UPDATE customers SET pin = '' WHERE pin_hash IS NOT NULL AND pin_hash <> '' AND pin IS NOT NULL AND pin <> ''")->rowCount(); if ($n) $log[] = "kode PIN teks-biasa dihapus untuk $n customer"; } catch (Throwable $e) { $log[] = 'Lewati hapus PIN teks-biasa: ' . $e->getMessage(); }
        self::indeksV27($log);
        // v1.7.11: barang yang sudah ditandai dibeli dianggap dibeli penuh (sebanyak qty-nya)
        try { $n = Db::run('UPDATE orders SET bought_qty = qty WHERE bought_at IS NOT NULL AND bought_qty IS NULL')->rowCount(); if ($n) $log[] = "jumlah pcs dibeli diisi ($n barang)"; } catch (Throwable $e) { $log[] = 'Lewati isi jumlah dibeli: ' . $e->getMessage(); }
        Konten::migrasiAwal($log);
        try { TripRepo::migrasi($log); } catch (Throwable $e) { $log[] = 'Lewati rapikan trip: ' . $e->getMessage(); }
        try { TripRepo::isiBukuLama($log); } catch (Throwable $e) { $log[] = 'Lewati pengisian buku trip: ' . $e->getMessage(); }
        try { Perawatan::amankanBerkasInvoice($log); } catch (Throwable $e) { $log[] = 'Lewati pengamanan berkas invoice: ' . $e->getMessage(); }
        // v28: satukan store credit lama ke saldo_trip (Saldo Lebih Bayar) & perbarui status invoice otomatis tanpa wajib finalisasi
        // v29: hanya dijalankan saat naik DARI versi di bawah 28 — tidak lagi diulang di setiap pembaruan berikutnya
        //      (perubahan status massal ini tidak melewati perhitungan invoice, jadi tidak boleh terulang).
        if ($dari < 28) try {
            Db::run("UPDATE store_credits SET kind = 'saldo_trip' WHERE kind = 'credit' AND status = 'aktif'");
            Db::run("UPDATE invoices SET item_total = 0, total = 0, balance = 0 WHERE status = 'batal' AND (balance <> 0 OR total <> 0)");
            Db::run("UPDATE invoices SET status = CASE
                WHEN paid > total + 0.5 THEN 'lebih_bayar'
                WHEN total <= 0.5 AND paid <= 0.5 THEN 'draft'
                WHEN paid <= 0.5 THEN 'belum_bayar'
                WHEN paid + 0.5 < total THEN 'sebagian'
                ELSE 'lunas' END
                WHERE status IN ('draft', 'siap_kirim') AND deleted_at IS NULL AND cancelled_at IS NULL");
        } catch (Throwable $e) { $log[] = 'Lewati migrasi v28: ' . $e->getMessage(); }
        if ($dari < 30) self::dataV30($log);
        if ($dari < 31) self::dataV31($log);
        if ($dari < 32) self::dataV32($log);
        if ($dari < 33) self::dataV33($log);
        if ($dari < 34) self::dataV34($log);
        if ($dari < 36) self::dataV36($log);
        Db::run('DELETE FROM schema_meta');
        Db::insert('schema_meta', ['version' => self::VERSION, 'applied_at' => Util::now()]);
        return $log;
    }

    /** v30: isi kolom baru dari data yang sudah ada (sekali saja, aman diulang). Tidak menyentuh angka uang. */
    private static function dataV30(array &$log): void
    {
        try {
            Db::run("UPDATE chat_threads t SET last_cust_at = (SELECT MAX(m.created_at) FROM chat_messages m WHERE m.thread_id = t.id AND m.dari = 'cust') WHERE t.last_cust_at IS NULL");
            // email "chat belum dibaca" yang sudah pernah terkirim tidak diulang
            Db::run("UPDATE chat_threads SET email_admin_at = email_at WHERE email_admin_at IS NULL AND email_at IS NOT NULL AND last_dari = 'cust'");
            Db::run("UPDATE chat_threads t SET last_nama = (SELECT m.nama FROM chat_messages m WHERE m.thread_id = t.id ORDER BY m.id DESC LIMIT 1) WHERE t.last_nama IS NULL");
            Db::run("UPDATE chat_threads t SET admin_balas_at = (SELECT MAX(m.created_at) FROM chat_messages m WHERE m.thread_id = t.id AND m.dari = 'admin') WHERE t.admin_balas_at IS NULL");
            // pilihan "Voucher & info promo" yang dimatikan customer berlaku juga untuk pengumuman promo MinJi
            Db::run("UPDATE customers SET promo_mati = 1 WHERE notif_prefs LIKE '%\"promo\":false%'");
        } catch (Throwable $e) { $log[] = 'Lewati isi data chat v30: ' . $e->getMessage(); }
        self::dataV30Kirim($log);
    }

    /**
     * v30 #31: daftar ekspedisi checkout Shopee diganti (JNE Reguler, POS Indonesia Reguler, J&T Cargo, JTR) dan pilihan
     * kurir customer di portal memakai kunci baru. Aman diulang: hanya berjalan sekali (penanda kirim_v30).
     */
    /**
     * v31:
     * 1) Matikan pengingat tagihan otomatis (ingat_aktif = 0) agar pengiriman tagihan/blast diatur manual oleh admin/owner.
     * 2) Bila pengaturan email masih memakai localhost:587 (none) yang menyebabkan timeout "SMTP: server tidak menjawab"
     *    di shared hosting Rumahweb, otomatis alihkan ke mode 'mail' (Email hosting cPanel) dan reset antrean yang gagal
     *    dalam 72 jam terakhir agar langsung terkirim.
     */
    /**
     * v32:
     * 1) Perbaikan Akurat Pengiriman Email di Rumahweb cPanel (mengatasi "Call to undefined function mail()"):
     *    Mengatur mode email ke 'smtp' dengan SSL port 465 otomatis dan mereset antrean email yang sempat gagal karena mail().
     * 2) Audit & Pembersihan Otomatis Duplikat Baris CO Shopee (KirimRepo::rapikanDobelCo).
     * 3) Audit & Sinkronisasi Rumus Subtotal Order, Total Invoice, dan Status Pengiriman.
     */
    /**
     * v33:
     * 1) Normalisasi otomatis seluruh Area Pengirim & Penerima ke 7.323 Kecamatan resmi J&T Express VIP (Informasi Area).
     * 2) Normalisasi Cara Pembayaran J&T ke TUNAI/BULANAN & Kategori Barang ke standar resmi J&T (MAKANAN LAINNYA, KAOS, KOSMETIK, AKSESORIS).
     * 3) Reset exported_at untuk paket J&T yang belum punya resi dari batch gagal sebelumnya agar langsung siap diekspor ulang.
     */
    /**
     * v34:
     * 1) Setel kembali konfigurasi SMTP produksi yang terbukti berhasil di niut.satu.rumahweb.net
     *    (localhost:587 plain TCP + fallback otomatis ke niut.satu.rumahweb.net:587 STARTTLS dengan verify_peer=false).
     * 2) Pastikan password SMTP notif@maujastipih.com terisi bila sempat kosong dan reset antrean email yang gagal.
     */
    private static function dataV36(array &$log): void
    {
        try {
            if (Settings::get('v36_migrasi', '') === '1') return;
            if (Db::tableExists('invoices') && Db::tableExists('orders')) {
                Db::run("UPDATE invoices SET preparing_at = COALESCE(updated_at, created_at), preparing_by = COALESCE(created_by, 'admin')
                         WHERE preparing_at IS NULL AND deleted_at IS NULL AND status <> 'batal'
                           AND EXISTS (SELECT 1 FROM orders o WHERE o.invoice_id = invoices.id AND o.deleted_at IS NULL AND o.prepared_at IS NOT NULL)");
                Db::run("UPDATE invoices SET ready_at = COALESCE(updated_at, created_at), ready_by = COALESCE(created_by, 'admin')
                         WHERE ready_at IS NULL AND deleted_at IS NULL AND status <> 'batal'
                           AND (
                             shipped_at IS NOT NULL
                             OR EXISTS (SELECT 1 FROM shipments sp WHERE sp.invoice_id = invoices.id AND sp.status <> 'batal' AND sp.awb IS NOT NULL AND sp.awb <> '')
                             OR EXISTS (SELECT 1 FROM shopee_checkouts sc WHERE sc.invoice_id = invoices.id AND sc.cancelled_at IS NULL AND sc.resi IS NOT NULL AND sc.resi <> '')
                           )");
            }
            Settings::set('v36_migrasi', '1');
            $log[] = 'Migrasi v36 (3 Mode Scan QR: Siapkan, Paket Ready, Kirim & 3 Tahap Progress Portal) diterapkan';
        } catch (Throwable $e) {
            $log[] = 'Lewati migrasi v36: ' . $e->getMessage();
        }
    }

    private static function dataV34(array &$log): void
    {
        try {
            if (Settings::get('v34_migrasi', '') === '1') return;
            Settings::set('email_mode', 'smtp');
            if (trim(Settings::get('email_dari', '')) === '') {
                Settings::set('email_dari', 'notif@maujastipih.com');
            }
            if (trim(Settings::get('smtp_user', '')) === '') {
                Settings::set('smtp_user', Settings::get('email_dari', 'notif@maujastipih.com'));
            }
            if (trim(Settings::get('smtp_pass', '')) === '' && strtolower(trim(Settings::get('email_dari', ''))) === 'notif@maujastipih.com') {
                Settings::set('smtp_pass', 'MJIBerjaya123!');
            }
            Settings::set('smtp_host', 'localhost');
            Settings::set('smtp_port', '587');
            Settings::set('smtp_enkripsi', 'none');
            Settings::set('smtp_jalur_sukses', '');

            if (Db::tableExists('email_antrean')) {
                Db::run("UPDATE email_antrean SET gagal = 0, error = NULL, kirim_setelah = ? WHERE terkirim_at IS NULL AND created_at >= ?",
                    [Util::now(), date('Y-m-d H:i:s', time() - 7 * 86400)]);
            }
            Settings::set('v34_migrasi', '1');
            $log[] = 'Perbaikan SMTP Rumahweb (v34) diterapkan';
        } catch (Throwable $e) {
            $log[] = 'Lewati migrasi v34: ' . $e->getMessage();
        }
    }

    private static function dataV33(array &$log): void
    {
        try {
            if (Settings::get('v33_migrasi', '') === '1') return;
            $h = Jnt::rapikanSemuaDataJnt();
            if (Db::tableExists('shipments')) {
                Db::run("UPDATE shipments SET exported_at = NULL, export_batch = NULL WHERE method = 'jnt' AND (awb IS NULL OR awb = '') AND exported_at IS NOT NULL");
            }
            Settings::set('v33_migrasi', '1');
            $log[] = "Standar J&T VIP v33 diterapkan ({$h['diperbarui']} paket disesuaikan)";
        } catch (Throwable $e) {
            $log[] = 'Lewati migrasi v33: ' . $e->getMessage();
        }
    }

    private static function dataV32(array &$log): void
    {
        try {
            if (Settings::get('v32_migrasi', '') === '1') return;
            Settings::set('ingat_aktif', '0');

            // 1. Pastikan mode email memakai SMTP (karena fungsi mail() dimatikan di php.ini Rumahweb)
            if (Settings::get('email_mode', 'mati') === 'mail' || (Settings::get('email_dari', '') !== '' && Settings::get('email_mode', 'mati') !== 'mati')) {
                Settings::set('email_mode', 'smtp');
            }
            if (in_array(strtolower(trim(Settings::get('smtp_host', ''))), ['', 'localhost', '127.0.0.1'], true)) {
                Settings::set('smtp_host', 'localhost');
                Settings::set('smtp_port', '465');
                Settings::set('smtp_enkripsi', 'ssl');
            }
            if (trim(Settings::get('smtp_user', '')) === '' && trim(Settings::get('email_dari', '')) !== '') {
                Settings::set('smtp_user', trim(Settings::get('email_dari', '')));
            }

            // Reset antrean email yang sempat gagal akibat "Call to undefined function mail()" agar langsung dikirim ulang via SMTP
            if (Db::tableExists('email_antrean')) {
                Db::run("UPDATE email_antrean SET gagal = 0, error = NULL, kirim_setelah = ? WHERE terkirim_at IS NULL AND created_at >= ?",
                    [Util::now(), date('Y-m-d H:i:s', time() - 7 * 86400)]);
            }

            // 2. Bersihkan baris CO Shopee ganda yang belum terisi saldo/resi padahal baris utamanya sudah terisi
            try {
                $nCo = KirimRepo::rapikanDobelCo(0);
                if ($nCo > 0) $log[] = "$nCo baris CO Shopee duplikat dibersihkan otomatis (v32)";
            } catch (Throwable $e) {}

            // 3. Audit & sinkronisasi otomatis rumus subtotal order dan kalkulasi ulang invoice yang selisih
            try {
                Konsistensi::perbaiki('invoice');
            } catch (Throwable $e) {}

            Settings::set('v32_migrasi', '1');
            $log[] = 'Audit menyeluruh & migrasi v32 selesai';
        } catch (Throwable $e) {
            $log[] = 'Lewati migrasi v32: ' . $e->getMessage();
        }
    }

    private static function dataV31(array &$log): void
    {
        try {
            if (Settings::get('v31_migrasi', '') === '1') return;
            Settings::set('ingat_aktif', '0');
            if (Settings::get('email_mode', '') === 'smtp'
                && in_array(strtolower(trim(Settings::get('smtp_host', ''))), ['localhost', '127.0.0.1'], true)
                && Settings::get('smtp_port', '') === '587'
                && Settings::get('smtp_enkripsi', '') === 'none') {
                Settings::set('email_mode', 'mail');
                $log[] = 'Mode email dialihkan dari localhost:587 (none) ke Email hosting cPanel (v31)';
            }
            if (Db::tableExists('email_antrean')) {
                Db::run("UPDATE email_antrean SET gagal = 0, error = NULL, kirim_setelah = ? WHERE terkirim_at IS NULL AND gagal >= 5 AND created_at >= ?",
                    [Util::now(), date('Y-m-d H:i:s', time() - 3 * 86400)]);
            }
            Settings::set('v31_migrasi', '1');
        } catch (Throwable $e) {
            $log[] = 'Lewati migrasi v31: ' . $e->getMessage();
        }
    }

    private static function dataV30Kirim(array &$log): void
    {
        try {
            if (Settings::get('kirim_v30', '') === '1') return;
            Settings::set('shopee_ekspedisi', 'JNE Reguler, POS Indonesia Reguler, J&T Cargo, JTR');
            $lama = trim((string)Settings::get('portal_kurir_aktif', ''));
            $daftar = $lama === '' ? ['jnt', 'co_resi', 'paxel'] : array_map('trim', explode(',', $lama));
            $baru = [];
            foreach ($daftar as $k) {
                if ($k === 'co_resi') array_push($baru, 'shopee_jne', 'shopee_pos', 'shopee_jtc', 'shopee_jtr');
                elseif ($k !== '') $baru[] = $k;
            }
            array_push($baru, 'ojek', 'ambil');
            Settings::set('portal_kurir_aktif', implode(',', array_values(array_unique($baru))));
            Settings::set('kirim_v30', '1');
            $log[] = 'Pilihan kurir & ekspedisi Shopee diperbarui (v30)';
        } catch (Throwable $e) { $log[] = 'Lewati pembaruan kurir v30: ' . $e->getMessage(); }
    }

    /** v1.9.3: trip_id tidak pernah NULL (0 = tanpa trip) supaya filter trip memakai indeks; kolom diberi DEFAULT 0 (MySQL). */
    private static function normalkanTrip(array &$log): void
    {
        foreach (self::tables() as $table => $def) {
            if (!isset($def['cols']['trip_id']) || !Db::tableExists($table)) continue;
            try {
                $n = Db::run('UPDATE ' . Db::q($table) . ' SET trip_id = 0 WHERE trip_id IS NULL')->rowCount();
                if ($n) $log[] = "trip_id kosong dinormalkan di $table ($n baris)";
                if (Db::isMysql()) {
                    $null = Db::val("SELECT is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = 'trip_id'", [$table], 'NO');
                    if ($null === 'YES') Db::pdo()->exec('ALTER TABLE ' . Db::q($table) . ' MODIFY ' . Db::q('trip_id') . ' BIGINT NOT NULL DEFAULT 0');
                }
            } catch (Throwable $e) { $log[] = "Lewati normalisasi trip_id $table: " . $e->getMessage(); }
        }
    }

    /** v1.9.3: indeks berawalan trip_id untuk halaman-halaman yang difilter per trip (aman diulang). */
    private static function indeksV27(array &$log): void
    {
        $daftar = [
            'orders' => [['trip_id','deleted_at','order_date','live_seq','id'], ['trip_id','deleted_at','status'], ['trip_id','deleted_at','invoice_id'], ['invoice_id','deleted_at']],
            'invoices' => [['trip_id','deleted_at','status'], ['customer_id','deleted_at','status']],
            'bank_transactions' => [['trip_id','direction','status','tx_date']],
            'payment_proofs' => [['trip_id','status']],
            'shopee_checkouts' => [['trip_id','mode']],
            'customer_requests' => [['trip_id','status']],
            'stok_lebih' => [['trip_id','status']],
            'expenses' => [['trip_id','tx_date']],
            'payments' => [['trip_id','voided_at']],
        ];
        foreach ($daftar as $table => $ixs) {
            if (!Db::tableExists($table)) continue;
            $ada = Db::columns($table);
            foreach ($ixs as $ix) {
                if (array_diff($ix, $ada)) continue;
                $name = substr('ix27_' . $table . '_' . implode('_', $ix), 0, 60);
                try {
                    if (Db::isMysql()) {
                        if (!Db::val('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?', [$table, $name], 0))
                            Db::pdo()->exec('CREATE INDEX ' . Db::q($name) . ' ON ' . Db::q($table) . ' (' . implode(',', array_map([Db::class, 'q'], $ix)) . ')');
                    } else {
                        Db::pdo()->exec('CREATE INDEX IF NOT EXISTS ' . Db::q($name) . ' ON ' . Db::q($table) . ' (' . implode(',', array_map([Db::class, 'q'], $ix)) . ')');
                    }
                } catch (Throwable $e) { $log[] = "Lewati indeks $name: " . $e->getMessage(); }
            }
        }
    }
}
