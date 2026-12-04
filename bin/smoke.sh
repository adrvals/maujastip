#!/usr/bin/env bash
# bin/smoke.sh — uji semua halaman lewat HTTP (server bawaan PHP) memakai data uji.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT="${PORT:-8899}"
BASE="http://127.0.0.1:$PORT"
JAR="$(mktemp)"
LOG="$ROOT/storage/logs/smoke-server.log"
mkdir -p "$ROOT/storage/logs"

php -S 127.0.0.1:$PORT -t "$ROOT/public" >"$LOG" 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null; rm -f "$JAR"' EXIT
for i in $(seq 1 40); do curl -s -o /dev/null "$BASE/index.php?r=login" && break; sleep 0.25; done

CSRF=$(curl -s -c "$JAR" "$BASE/index.php?r=login" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | cut -d'"' -f4)
LOGIN=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{http_code}' -X POST \
  -d "_csrf=$CSRF&username=owner&password=jastip12345" "$BASE/index.php?r=login")
echo "Login HTTP: $LOGIN"

FAIL=0; OK=0
cek () { # $1 = rute, $2 = teks yang harus ada (opsional)
  local url="$BASE/index.php?r=$1"
  local body code
  body=$(curl -s -b "$JAR" -c "$JAR" -w $'\n__CODE__%{http_code}' "$url")
  code=${body##*__CODE__}
  body=${body%$'\n'__CODE__*}
  local bad=""
  case "$code" in 200|302) ;; *) bad="HTTP $code";; esac
  echo "$body" | grep -qiE 'Fatal error|Parse error|Uncaught|Kesalahan Sistem|Warning</b>|Undefined (variable|array key|property)' && bad="${bad:+$bad; }PHP error/warning"
  [ -n "${2:-}" ] && ! echo "$body" | grep -q "$2" && bad="${bad:+$bad; }teks '$2' tidak ditemukan"
  if [ -n "$bad" ]; then
    printf '  \033[31m✘\033[0m %-46s %s\n' "$1" "$bad"
    echo "$body" | grep -iE 'Fatal error|Uncaught|Undefined' | head -2 | sed 's/^/       /'
    FAIL=$((FAIL+1))
  else
    printf '  \033[32m✔\033[0m %s\n' "$1"; OK=$((OK+1))
  fi
}

echo "--- Rute utama satu domain ---"
root_code=$(curl -s -o /tmp/root.html -w '%{http_code}' "$BASE/index.php")
if [ "$root_code" = "200" ] && grep -q "Cek invoice" /tmp/root.html; then
  printf '  \033[32m✔\033[0m halaman depan (/) menampilkan portal customer\n'; OK=$((OK+1))
else printf '  \033[31m✘\033[0m halaman depan (/) tidak menampilkan portal (HTTP %s)\n' "$root_code"; FAIL=$((FAIL+1)); fi
adm=$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/index.php?r=admin")
if echo "$adm" | grep -qE 'r=(login|dashboard)'; then
  printf '  \033[32m✔\033[0m /admin mengarah ke halaman admin\n'; OK=$((OK+1))
else printf '  \033[31m✘\033[0m /admin tidak mengarah ke admin (%s)\n' "$adm"; FAIL=$((FAIL+1)); fi

echo "--- Halaman admin ---"
cek "dashboard" "Dashboard"
cek "orders" "Order"
cek "orders/bulk" "Tulis Cepat"
cek "customers" "Customer"
cek "customers/create" "Customer Baru"
cek "customers/view&id=1"
cek "customers/edit&id=1"
cek "customers/merge&id=1" "Satukan"
cek "customers/search&q=ami"
cek "invoices" "Invoice"
cek "invoices/view&id=1" "Alur Kirim Invoice"
cek "invoices/preview&id=1" "Preview"
cek "packing" "Packing"
cek "packing/belanja" "Daftar Belanja"
cek "inbox" "Inbox"
cek "settings&tab=perawatan" "Perawatan"
cek "invoices&terhapus=1" "Invoice"
cek "shipping" "Pengiriman"
cek "shipping/edit&id=1"
cek "bank" "Mutasi"
cek "bank/import" "Import"
cek "bank/invoices&customer_id=1"
cek "payments" "Pembayaran"
cek "payments/create"
cek "expenses" "Pengeluaran"
cek "expenses/create"
cek "expenses/edit&id=1"
cek "rates" "Kurs"
cek "reports" "Laporan"
cek "reports&jenis=pengeluaran"
cek "reports&jenis=mata_uang"
cek "reports&jenis=order"
cek "reports&jenis=pembayaran"
cek "reports&jenis=pengiriman"
cek "users" "Akun"
cek "users/create"
cek "audit" "Audit"
cek "shopee" "CO Shopee"
cek "shopee/bulk" "Tulis Cepat"
cek "requests" "Request Customer"
cek "kirim" "Pengiriman"
cek "kirim&metode=lainnya&status=" "Lainnya"
cek "shipping&method=jnt" "J&amp;T"
cek "expenses/pocket" "Pocket"
cek "expenses/pocket&ccy=JPY&bulan=2026-08" "Cocok akhir bulan"
cek "expenses/cc" "kartu kredit"
cek "bank&direction=DB&status=unmatched" "Mutasi"
cek "refund" "Saldo Refund"
cek "bank/import&jenis=qris" "Laporan QRIS"
cek "orders&beli=belum" "Order"
cek "orders&beli=sudah" "Order"
cek "packing/belanja" "harus dibeli"
for t in umum invoice bayar wa portal kirim kategori mata_uang sumber trip backup; do cek "settings&tab=$t"; done

echo "--- Aksi POST (alur kerja utama) ---"
token () { curl -s -b "$JAR" -c "$JAR" "$BASE/index.php?r=$1" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
post () { # $1 rute, $2 halaman sumber token, $3.. data
  local rute="$1" src="$2"; shift 2
  local t; t=$(token "$src")
  local hdr; hdr=$(mktemp)
  local args=(-s -b "$JAR" -c "$JAR" -D "$hdr" -w $'\n__CODE__%{http_code}' --data-urlencode "_csrf=$t")
  for d in "$@"; do args+=(--data-urlencode "$d"); done
  local body code loc
  body=$(curl "${args[@]}" "$BASE/index.php?r=$rute")
  code=${body##*__CODE__}; body=${body%$'\n'__CODE__*}
  loc=$(grep -i '^location:' "$hdr" | tail -1 | tr -d '\r' | sed 's/^[Ll]ocation: *//')
  rm -f "$hdr"
  # ikuti redirect sebagai GET (seperti browser) untuk membaca pesan hasil
  # tujuan di luar sistem (mis. membuka WhatsApp) cukup dianggap berhasil
  if [ -n "$loc" ] && [[ "$loc" == http* ]] && [[ "$loc" != "$BASE"* ]]; then
    body="redirect ke $loc"; code=302; loc=""
  fi
  if [ -n "$loc" ]; then
    body=$(curl -s -b "$JAR" -c "$JAR" -w $'\n__CODE__%{http_code}' "$BASE${loc#$BASE}")
    code=${body##*__CODE__}; body=${body%$'\n'__CODE__*}
  fi
  local bad=""
  case "$code" in 200|302) ;; *) bad="HTTP $code";; esac
  echo "$body" | grep -qiE 'Fatal error|Uncaught|Kesalahan Sistem|token tidak valid|Undefined (variable|array key)' && bad="${bad:+$bad; }PHP error"
  echo "$body" | grep -q 'alert alert-error' && bad="${bad:+$bad; }pesan error"
  if [ -n "$bad" ]; then
    printf '  \033[31m✘\033[0m POST %-41s %s\n' "$rute" "$bad"
    echo "$body" | grep -oE 'alert alert-error">.{0,180}' | head -2 | sed 's/<[^>]*>//g;s/^/       /'
    FAIL=$((FAIL+1))
  else printf '  \033[32m✔\033[0m POST %s\n' "$rute"; OK=$((OK+1)); fi
}

post "customers/create" "customers/create" "invoice_name=UJI SMOKE $(date +%s)" "wa=081200000001" "real_name=Uji Smoke" "address=Jl. Uji 1" "province=DKI Jakarta" "city=Jakarta Pusat" "district=Menteng" "subdistrict=Gondangdia" "postal=10350"
post "orders/bulk" "orders/bulk" "step=preview" "teks=UJI SMOKE|BARANG SMOKE|2|50.000|TikTok Live|" "order_date=$(date +%Y-%m-%d)"
post "orders/add" "customers/view&id=1" "customer_id=1" "item_name=BARANG VIA FORM" "qty=1" "unit_price=75000" "source=Instagram" "order_date=$(date +%Y-%m-%d)"
post "invoices/extras" "invoices/view&id=1" "id=1" "extra_fee=15.000" "extra_note=ongkir" "discount=5.000" "discount_note=promo" "prev_balance=0"
post "packing/check" "settings&tab=umum" "order_id=1" "status=ada"
post "packing/beli" "settings&tab=umum" "order_id=1" "beli=1"
post "packing/beli" "settings&tab=umum" "order_id=1" "beli=0"
post "orders/bulk" "orders/bulk" "step=preview" "teks=UJI SPASI BARANG SPASI 30000 2" "order_date=$(date +%Y-%m-%d)" "source=TikTok Live"
post "orders/bulk" "orders/bulk" "step=preview" "mode=grid" "g_nama[]=UJI GRID" "g_barang[]=BARANG GRID" "g_harga[]=45.000" "g_qty[]=2" "g_sumber[]=TikTok Live" "g_catatan[]=" "order_date=$(date +%Y-%m-%d)"
post "invoices/finalize" "invoices/view&id=1" "id=1" "konfirmasi=1"
post "expenses/create" "expenses/create" "tx_date=$(date +%Y-%m-%d)" "category_id=1" "description=Uji smoke pengeluaran" "vendor=Toko Uji" "currency=SGD" "amount_original=25" "trip_id=0" "sumber=tunai"
post "rates" "rates" "rate_date=$(date +%Y-%m-%d)" "rate[SGD]=12.500" "base[SGD]=1" "rate[JPY]=10.800" "base[JPY]=100"
# pembayaran kini WAJIB memilih invoice — ambil invoice milik customer 1
INV_C1=$(curl -s -b "$JAR" "$BASE/index.php?r=bank/invoices&customer_id=1" | grep -oE '"id":[0-9]+' | grep -oE '[0-9]+' | head -1)
post "payments/create" "payments/create" "customer_id=1" "invoice_id=${INV_C1:-1}" "amount=25.000" "kind=dp" "method=Checkout Resi Shopee" "sender_name=UJI SMOKE" "paid_at=$(date +%Y-%m-%d)"
post "settings" "settings&tab=umum" "tab=umum" "business_name=@maujastipih" "business_legal_name=MAU JASTIP ID" "domain=maujastipih.com" "wa_admin=081234567800" "link_tiktok=https://tiktok.com/@maujastipih"
post "settings" "settings&tab=portal" "tab=portal" "portal_headline=Belanja dari mana pun, kami yang bawain pulang" "portal_badge=Your happy shopping partner" "portal_cta_wa=Chat WhatsApp" "portal_cari_judul=Cek invoice kamu" "portal_cari_tombol=Cari invoice" "portal_verify_mode=wa4" "portal_kanal_judul=Temukan kami di sini" "portal_wa_label=WhatsApp admin" "portal_faq1_t=Kapan invoice saya dikirim?"
post "settings" "settings&tab=invoice" "tab=invoice" "invoice_cycle_days=2" "invoice_anchor_date=2026-01-01" "invoice_cutoff_time=23:59" "invoice_number_format=INV-{TRIP}-{SEQ3}" "invoice_prefix=INV" "invoice_notes=Mohon koreksi bila ada kesalahan."
post "shipping/edit" "shipping/edit&id=1" "id=1" "method=jnt" "status=draft" "recipient_name=Amanda Giovani" "wa=081234567890" "address=Jl. Melati 10" "province=DKI Jakarta" "city=Jakarta Selatan" "district=Tebet" "subdistrict=Tebet Timur" "postal=12820" "packages=1" "weight=1.5" "service=EZ" "goods_name=Barang Titipan" "goods_category=Lainnya" "goods_value=500.000" "cod=0"
post "shipping/reset_export" "shipping" "id=1"
post "shipping/export" "shipping" "ids[]=1"
post "invoices/send" "invoices/view&id=1" "id=1"
post "customers/alias" "customers/view&id=1" "customer_id=1" "alias=UJI ALIAS SMOKE" "kind=bank"
# Uji hapus invoice memakai invoice yang sengaja dibuat bersih (tanpa pembayaran),
# karena invoice yang sudah menerima uang memang tidak boleh dihapus begitu saja.
post "customers/create" "customers/create" "invoice_name=UJI HAPUS INVOICE $(date +%s)" "wa=081200000009" "real_name=Uji Hapus" "address=Jl. Uji 9" "province=DKI Jakarta" "city=Jakarta Pusat" "district=Menteng" "subdistrict=Gondangdia" "postal=10350"
CUST_HAPUS=$(curl -s -b "$JAR" "$BASE/index.php?r=customers&q=UJI+HAPUS+INVOICE" | grep -oE 'customers(/|%2F)view&(amp;)?id=[0-9]+' | grep -oE '[0-9]+$' | sort -n | tail -1)
post "orders/add" "customers/view&id=${CUST_HAPUS:-1}" "customer_id=${CUST_HAPUS:-1}" "item_name=BARANG UNTUK DIHAPUS" "qty=1" "unit_price=30000" "source=Instagram" "order_date=$(date +%Y-%m-%d)"
INV_UJI=$(curl -s -b "$JAR" "$BASE/index.php?r=invoices" | grep -oE 'invoices(/|%2F)view&(amp;)?id=[0-9]+' | grep -oE '[0-9]+$' | sort -n | tail -1)
post "invoices/delete" "invoices" "id=${INV_UJI:-0}" "reason=uji smoke"
post "invoices/restore" "invoices&terhapus=1" "id=${INV_UJI:-0}"
post "orders/delete" "orders" "id=2" "reason=uji smoke"

# --- revisi terbaru ---
# edit cepat satu baris di daftar order (nama boleh nama baru maupun nama yang sudah ada)
ORD_UJI=$(curl -s -b "$JAR" "$BASE/index.php?r=orders" | grep -oE 'data-baris="[0-9]+"' | grep -oE '[0-9]+' | head -1)
post "orders/quick" "settings&tab=umum" "id=${ORD_UJI:-1}" "nama=UJI EDIT CEPAT" "barang=BARANG DIUBAH" "qty=3" "harga=42000"
# hapus massal: buat dua order sekali jalan lalu hapus keduanya
post "orders/add" "customers/view&id=1" "customer_id=1" "item_name=HAPUS MASSAL A" "qty=1" "unit_price=11000" "source=Instagram" "order_date=$(date +%Y-%m-%d)"
post "orders/add" "customers/view&id=1" "customer_id=1" "item_name=HAPUS MASSAL B" "qty=1" "unit_price=12000" "source=Instagram" "order_date=$(date +%Y-%m-%d)"
MASSAL=$(curl -s -b "$JAR" "$BASE/index.php?r=orders&q=HAPUS+MASSAL" | grep -oE 'data-baris="[0-9]+"' | grep -oE '[0-9]+' | head -2 | tr '\n' ' ')
post "orders/bulk_delete" "orders" $(for i in $MASSAL; do echo "ids[]=$i"; done) "reason=uji smoke massal"
# packing: satu ketukan (ADA / KURANG / KOSONG) lewat jalur ajax
post "packing/check" "settings&tab=umum" "order_id=1" "status=kurang" "qty_available=1" "ajax=1"
post "packing/check" "settings&tab=umum" "order_id=1" "status=ada" "ajax=1"
# daftar belanja: ubah pcs per baris
post "packing/qty" "settings&tab=umum" "order_id=1" "qty=1" "ajax=1"
# checkout Shopee: dua-duanya (memotong tagihan & khusus ongkir)
post "shopee/bulk" "shopee/bulk" 'tabel_json=[{"nama":"AMIGOSGIRL","ekspedisi":"SPX Express","saldo":"10000","resi":"SPXSMOKE001"}]' "paid_at=$(date +%Y-%m-%d)"
post "shopee/add" "settings&tab=umum" "customer_id=1" "invoice_id=${INV_C1:-1}" "amount=10.000" "mode=potong" "resi=SPXSMOKE$(date +%s)" "paid_at=$(date +%Y-%m-%d)"
post "shopee/add" "settings&tab=umum" "customer_id=1" "mode=ongkir" "resi=SPXONGKIR$(date +%s)"
SHP=$(curl -s -b "$JAR" "$BASE/index.php?r=shopee" | grep -oE 'name="id" value="[0-9]+"' | grep -oE '[0-9]+' | head -1)
post "shopee/cancel" "settings&tab=umum" "id=${SHP:-0}" "reason=uji smoke"
post "packing/kirim" "settings&tab=umum" "invoice_id=${INV_C1:-1}" "metode=co_resi" "nyala=1"
post "packing/kirim" "settings&tab=umum" "invoice_id=${INV_C1:-1}" "metode=jnt" "nyala=1"
SHP2=$(curl -s -b "$JAR" "$BASE/index.php?r=shopee" | grep -oE 'data-co-baris="[0-9]+"' | grep -oE '[0-9]+' | head -1)
post "shopee/ubah" "settings&tab=umum" "id=${SHP2:-0}" "saldo=30000"
post "shopee/tambah" "settings&tab=umum" "invoice_id=${INV_C1:-1}"
post "expenses/pocket_isi" "settings&tab=umum" "currency=JPY" "amount_foreign=10000" "amount_idr=1.050.000" "tx_date=$(date +%Y-%m-%d)"
post "expenses/create" "expenses/create" "tx_date=$(date +%Y-%m-%d)" "category_id=1" "description=Uji pocket" "currency=JPY" "amount_original=2000" "sumber=pocket"
post "expenses/create" "expenses/create" "tx_date=$(date +%Y-%m-%d)" "category_id=1" "description=Uji CC" "currency=USD" "amount_original=10" "rate=16000" "sumber=cc"
# pesan dari portal customer -> inbox admin
CID_UJI=$(curl -s -b "$JAR" "$BASE/index.php?r=customers" | grep -oE 'customers(/|%2F)view&(amp;)?id=[0-9]+' | grep -oE '[0-9]+$' | sort -n | head -1)
post "inbox/status" "settings&tab=umum" "id=1" "status=dibaca"
post "inbox/status" "settings&tab=umum" "id=1" "status=selesai"
post "settings" "settings&tab=perawatan" "tab=perawatan" "bagian[]=ekspor" "bagian[]=optimalkan"

echo "--- Portal customer (tanpa login) ---"
curl -s -o /dev/null -b /dev/null "$BASE/index.php?r=portal" >/dev/null
JAR2="$(mktemp)"
cek2 () {
  local body code
  body=$(curl -s -b "$JAR2" -c "$JAR2" -w $'\n__CODE__%{http_code}' "$BASE/index.php?r=$1")
  code=${body##*__CODE__}; body=${body%$'\n'__CODE__*}
  local bad=""
  case "$code" in 200|302) ;; *) bad="HTTP $code";; esac
  echo "$body" | grep -qiE 'Fatal error|Uncaught|Kesalahan Sistem|Undefined (variable|array key)' && bad="${bad:+$bad; }PHP error"
  if [ -n "$bad" ]; then printf '  \033[31m✘\033[0m %-46s %s\n' "$1" "$bad"; FAIL=$((FAIL+1));
  else printf '  \033[32m✔\033[0m %s\n' "$1"; OK=$((OK+1)); fi
}
cek2 "portal"
cek2 "portal&q=amigos"
cek2 "portal/verify&cid=1"
cek2 "portal/invoices&cid=1"
cek2 "portal/invoice&id=1"

# --- Portal: invoice bisa dibuka TANPA admin mencentang apa pun ---
# Ini pernah salah (dulu invoice baru muncul setelah difinalisasi), jadi dijaga di sini.
portal_teks () { # $1 rute, $2 teks yang harus ada, $3 keterangan
  local body; body=$(curl -s -b "$JAR2" -c "$JAR2" "$BASE/index.php?r=$1")
  if echo "$body" | grep -q "$2"; then printf '  \033[32m✔\033[0m %s\n' "$3"; OK=$((OK+1));
  else printf '  \033[31m✘\033[0m %s (teks "%s" tidak ada)\n' "$3" "$2"; FAIL=$((FAIL+1)); fi
}
# buat customer + order baru, lalu JANGAN disentuh lagi (tetap draft, belum dibeli, belum dipacking)
RT_NAMA="UJI PORTAL DRAFT $(date +%s)"
RT_HP="6281299887766"
post "customers/create" "customers/create" "invoice_name=$RT_NAMA" "wa=$RT_HP" "real_name=Uji Portal" "address=Jl. Uji 7" "province=DKI Jakarta" "city=Jakarta Pusat" "district=Menteng" "subdistrict=Gondangdia" "postal=10350"
RT_CID=$(curl -s -b "$JAR" "$BASE/index.php?r=customers&q=UJI+PORTAL+DRAFT" | grep -oE 'customers(/|%2F)view&(amp;)?id=[0-9]+' | grep -oE '[0-9]+$' | sort -n | tail -1)
post "orders/add" "customers/view&id=${RT_CID:-1}" "customer_id=${RT_CID:-1}" "item_name=BARANG REALTIME" "qty=1" "unit_price=50000" "source=Instagram" "order_date=$(date +%Y-%m-%d)"

# customer mencari namanya dulu (halaman verifikasi hanya terbuka dari hasil pencarian)
curl -s -b "$JAR2" -c "$JAR2" -o /dev/null "$BASE/index.php?r=portal&q=UJI+PORTAL+DRAFT"
RT_T=$(curl -s -b "$JAR2" -c "$JAR2" "$BASE/index.php?r=portal/verify&cid=$RT_CID" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | cut -d'"' -f4)
curl -s -b "$JAR2" -c "$JAR2" -o /dev/null -X POST -d "_csrf=$RT_T&cid=$RT_CID&kode=${RT_HP: -4}" "$BASE/index.php?r=portal/verify"
portal_teks "portal/invoices&cid=$RT_CID" "Lihat rincian invoice" "invoice draft tetap muncul di portal (tanpa dicentang admin)"
RT_INV=$(curl -s -b "$JAR2" "$BASE/index.php?r=portal/invoices&cid=$RT_CID" | grep -oE 'portal(/|%2F)invoice&(amp;)?id=[0-9]+' | grep -oE '[0-9]+$' | head -1)
portal_teks "portal/invoice&id=${RT_INV:-1}" "BARANG REALTIME" "rincian barang terbaca customer secara langsung"
portal_teks "portal/invoice&id=${RT_INV:-1}" "data-buka-minta" "tombol kirim pesan ada di halaman invoice"
portal_teks "portal/invoice&id=${RT_INV:-1}" "Tanya lewat WhatsApp" "tombol WhatsApp tetap tersedia"
# order baru langsung terlihat customer tanpa tindakan admin apa pun
post "orders/add" "customers/view&id=${RT_CID:-1}" "customer_id=${RT_CID:-1}" "item_name=BARANG SUSULAN" "qty=2" "unit_price=25000" "source=Instagram" "order_date=$(date +%Y-%m-%d)"
portal_teks "portal/invoice&id=${RT_INV:-1}" "BARANG SUSULAN" "order yang baru ditambah langsung terlihat customer"
portal_teks "portal/invoice&id=${RT_INV:-1}" "Rp 100.000" "total ikut diperbarui saat itu juga"
cek2 "install.php" 2>/dev/null || true
rm -f "$JAR2"

echo "--- Halaman bantuan hosting ---"
# tanpa login: hanya pesan singkat (info server tidak dibuka ke umum); dengan login admin: diagnosa lengkap
curl -s -o /tmp/cekpage0.html "$BASE/cek.php"
code=$(curl -s -b "$JAR" -o /tmp/cekpage.html -w '%{http_code}' "$BASE/cek.php")
if [ "$code" = "200" ] && grep -q "Pemeriksaan hosting" /tmp/cekpage.html && ! grep -q "Pemeriksaan hosting" /tmp/cekpage0.html; then
  printf '  \033[32m✔\033[0m cek.php (diagnosa hosting)\n'; OK=$((OK+1))
else printf '  \033[31m✘\033[0m cek.php (HTTP %s)\n' "$code"; FAIL=$((FAIL+1)); fi

echo "--- Aset statis ---"
for f in assets/app.css assets/app.js assets/portal.css assets/hero-jastip.svg; do
  code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/$f")
  if [ "$code" = "200" ]; then printf '  \033[32m✔\033[0m %s\n' "$f"; OK=$((OK+1));
  else printf '  \033[31m✘\033[0m %s (HTTP %s)\n' "$f" "$code"; FAIL=$((FAIL+1)); fi
done

echo
echo "=============================================="
echo "SMOKE TEST: $OK berhasil, $FAIL gagal"
echo "=============================================="
exit $([ "$FAIL" -eq 0 ] && echo 0 || echo 1)
